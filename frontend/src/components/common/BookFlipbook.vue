<template>
  <div ref="rootRef" class="relative isolate w-full h-full" :class="{ 'mx-auto max-w-[560px]': capWidthForToggle }">
    <!-- The book's hard cover: a board a little bigger than the pages, lying under them, with the
         book's shadow on the desk - so the pages read as a real, thick book rather than flat pictures -->
    <div
      v-if="box"
      class="book-board"
      :style="{ left: `${box.left - 9}px`, top: `${box.top - 7}px`, width: `${box.width + 18}px`, height: `${box.height + 16}px` }"
    ></div>
    <!-- v-if (not just a :key bump) forces Vue to fully unmount and later remount this element on
         every rebuild - StPageFlip's own destroy() calls `this.block.remove()` on this exact node
         (raw DOM removal, entirely outside Vue's reconciliation), permanently detaching it from
         the document. Without this, Vue has no reason to know the element it's still holding a
         reference to (hostRef) is no longer actually in the page, and happily keeps reusing that
         orphaned node forever after - the book silently renders into a detached DOM subtree
         nobody can see. destroy() awaits a tick with showHost false before build() flips it back
         true and awaits another - two full reactivity flushes, not one :key bump processed in the
         same pass as StPageFlip's own removal, which raced Vue's own patch for the same node and
         threw ("insertBefore" on the now-parentless old element) rather than reliably recovering. -->
    <div v-if="showHost" ref="hostRef" class="book-flipbook-host w-full h-full"></div>

    <!-- Page edges along the book's outer edges (drawn just inside them, over the page margins, since
         the book usually fills its space), thick where most of the pages are - thin on the left and
         thick on the right near the start, the other way round near the end. Click-through. -->
    <template v-if="box && pageTotal > 1">
      <div v-if="stackLeft" class="page-stack page-stack--left" :style="{ left: `${box.left}px`, top: `${box.top}px`, height: `${box.height}px`, width: `${stackLeft}px` }"></div>
      <div v-if="stackRight" class="page-stack page-stack--right" :style="{ left: `${box.left + box.width - stackRight}px`, top: `${box.top}px`, height: `${box.height}px`, width: `${stackRight}px` }"></div>
    </template>

    <!-- The fold at the spine of an open two-page spread: the paper curving down into the binding -->
    <div
      v-if="box && spread"
      class="book-spine"
      :style="{ left: `${box.left + box.width / 2 - 28}px`, top: `${box.top}px`, height: `${box.height}px` }"
    ></div>

    <!-- Image mode: something laid exactly over each page on show (the eLibrary's selectable
         words). Gone while a page is turning. -->
    <template v-if="mode === 'image' && $slots['over-page'] && !turning && !bundle">
      <div
        v-for="slot in pagesOnShow"
        :key="slot.index"
        class="book-over-page"
        :style="{ left: `${slot.left}px`, top: `${slot.top}px`, width: `${slot.width}px`, height: `${slot.height}px` }"
        @mousedown.capture="passEdgePress"
        @touchstart.capture.passive="passEdgePress"
      >
        <slot name="over-page" :index="slot.index" :width="slot.width" :height="slot.height" />
      </div>
    </template>

    <!-- A far jump turns a whole bundle of pages at once: several sheets hinged at the spine swing
         over together, slightly fanned, instead of the new page just appearing. -->
    <div v-if="bundle" class="page-bundle" :style="bundle.frame">
      <div
        v-for="i in bundle.sheets"
        :key="i"
        ref="bundleSheetRefs"
        class="bundle-sheet"
        :style="{ transformOrigin: bundle.origin, zIndex: bundle.sheets - i }"
      ></div>
    </div>
    <!-- HTML mode's staging area: the parent renders one element per page into this slot, and
         `loadFromHTML` physically moves (not clones) each one into the host above - Vue keeps
         patching them normally afterward since they're still the same DOM nodes, just relocated. -->
    <div v-if="mode === 'html'" ref="stagingRef" class="book-flipbook-staging">
      <slot name="pages" />
    </div>
  </div>
</template>

<script setup lang="ts">
/**
 * A real page-turning book (drag a corner to curl the page, or click near an edge), powered by
 * the `page-flip` (StPageFlip) engine - the same kind of effect as heyzine.com/flip-book, rather
 * than a scripted CSS rotation. Two modes: `image` (every page a pre-rendered picture, e.g. PDF
 * pages already rasterized by pdf.js) and `html` (every page a live DOM element, e.g. rich text
 * content that should stay interactive/reactive rather than being flattened to a bitmap).
 */
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { PageFlip } from 'page-flip'
import { playPageFlipSound } from '@/utils/pageFlipSound'

const props = withDefaults(
  defineProps<{
    mode?: 'image' | 'html'
    images?: string[]
    /** The base page pixel size used as the book's fixed aspect ratio. */
    pageWidth: number
    pageHeight: number
    startPage?: number
    showCover?: boolean
    muted?: boolean
    /** A reader's own choice to always see one page at a time, even where there'd be room for
     *  two - a prop (like `muted`), not this component's own persisted ref, so the parent's
     *  header toggle takes effect immediately instead of only after a reload: two independent
     *  usePersistedRef() calls reading the same localStorage key are still two unrelated reactive
     *  values, and only re-sync on a fresh read (i.e. a reload) - they don't watch each other. */
    preferSinglePage?: boolean
    /** Only the book's extreme outer corners turn the page with a mouse (hover curls it, click or
     *  drag turns it), and a finger only from near the outer left/right edge - like reaching for
     *  the corner of a real page. Anywhere else on the page (reading, scrolling, selecting text)
     *  never flips it. The Prev/Next buttons are unaffected. */
    edgeFlipOnly?: boolean
    /** How far the reader has zoomed the book in with a CSS transform (1 = not zoomed). In image
     *  mode the page canvas is drawn with that many more pixels, so a zoomed page stays sharp
     *  instead of being a small drawing stretched up. */
    zoom?: number
  }>(),
  { mode: 'image', images: () => [], startPage: 0, showCover: true, muted: false, preferSinglePage: false, edgeFlipOnly: true, zoom: 1 }
)

// orientation: 'portrait' shows one page at a time, 'landscape' a two-page spread - readers
// place things per visible page (e.g. each page's note tab)
const emit = defineEmits<{ flip: [page: number]; orientation: [value: 'portrait' | 'landscape'] }>()

const rootRef = ref<HTMLElement | null>(null)
const hostRef = ref<HTMLElement | null>(null)
const showHost = ref(true)
const stagingRef = ref<HTMLElement | null>(null)
let flip: PageFlip | null = null
let resizeObserver: ResizeObserver | null = null
let canvasResizeObserver: ResizeObserver | null = null
// Re-sizes the image-mode canvas's bitmap (set in build()) - called again when the zoom changes,
// which a ResizeObserver never sees (a CSS transform leaves the element's own size alone)
let refreshCanvasResolution: (() => void) | null = null
// The most pixels the page canvas may have (zoomed in on a sharp phone it would otherwise ask for
// more than phones allow - iOS refuses canvases over about 16.7 million - and redraw slowly)
const MAX_CANVAS_PIXELS = 12_000_000
// Shared debounce timer between the host resizeObserver (below, in build()) and the
// pageWidth/pageHeight watcher further down - both ultimately want the same thing (a rebuild
// once the container/aspect-ratio has actually settled), and coalescing both sources through one
// timer avoids two overlapping rebuilds firing back to back for the same underlying size change.
let pageSizeRebuildTimer: ReturnType<typeof setTimeout> | null = null

// How long one flip's turning animation takes - also passed to PageFlip's own `flippingTime`
// setting below, so the two stay in sync.
const FLIPPING_TIME = 450

// The flip sound only plays when a page is actually seen turning - a drag, a click on the page's
// edge, the Prev/Next buttons, or a bundle of pages turning on a far jump. Page changes with no
// turning paper (a direct jump, reopening at a saved page, the book rebuilding after a resize)
// stay quiet: page-flip only reports 'flipping'/'user_fold' while a turn is animating.
// silentUntil: a programmatic turn the app asked to keep quiet (e.g. Read Aloud auto-advancing to
// the next page) - any turn landing before this time makes no sound.
let silentUntil = 0
const keepQuiet = () => { silentUntil = Date.now() + FLIPPING_TIME + 300 }

// StPageFlip fires its own 'flip' event twice per single page turn - once as the turn starts and
// again when the page finishes landing on the other side - so playing a sound on every event
// doubles up. Only the first one (the actual turn) should make a sound; anything else firing
// before one flip's animation would even be done landing is that same turn's second event, not a
// new flip, so it's ignored.
let lastFlipSoundAt = 0

// Below this width, force single-page-at-a-time flipping instead of StPageFlip's two-page
// spread, which gets cramped not just on phones but on tablets too - two 700px-reference pages
// side by side need real desktop width to not feel cramped. Matches Tailwind's `lg` breakpoint,
// so phones and tablets (portrait and most landscape) get single-page, and only laptop/desktop
// widths get the two-page spread.
const MOBILE_QUERY = '(max-width: 1023px)'
const mq = typeof window !== 'undefined' ? window.matchMedia(MOBILE_QUERY) : null
const isMobile = ref(mq?.matches ?? false)
// A phone (or small tablet) held sideways: wide but short, so one page would be a narrow strip in
// the middle. It opens like a real book instead - two pages side by side - which needs page-flip
// to allow a spread on a much narrower book than its usual 2 x 300px.
const SIDEWAYS_QUERY = '(max-width: 1023px) and (orientation: landscape)'
const sidewaysMq = typeof window !== 'undefined' ? window.matchMedia(SIDEWAYS_QUERY) : null
const isSideways = ref(sidewaysMq?.matches ?? false)

// A phone/tablet is already narrower than the natural single/two-page threshold below (minWidth
// 300 * 2 = 600px), so StPageFlip already renders it single-page at its own full natural width -
// nothing extra needed there. Only a *manual* toggle on an actually-wide desktop screen needs
// help, since the screen being wider than 600px is exactly why it wasn't already single-page.
// This caps the container's own CSS width in that one case only, rather than trying to inflate
// StPageFlip's `minWidth` setting to trick its internal threshold check: minWidth doubles as
// literal CSS min-width on the book's own container (see page-flip's UI.ts), so an inflated
// value forces the container itself that wide - overflowing it to thousands of pixels wide on a
// desktop window, and (when this was mistakenly also applied to the already-narrow phone case)
// shrinking a phone's book down to a fraction of its actual screen width for no reason.
const capWidthForToggle = computed(() => props.preferSinglePage && !isMobile.value)

// Width of the strip along each outer edge of the book where a finger can start a page turn (a
// swipe from the edge on a phone)
function edgeZone(bookWidth: number) {
  return Math.min(90, Math.max(36, bookWidth * 0.08))
}

// With a mouse, only the book's extreme outer corners: hovering one curls the page, and a click or
// drag from it turns the page. page-flip's own corner reaches a fifth of the page's diagonal in,
// so the curl sprang up while reading near the edge.
function cornerSize(bookWidth: number) {
  return Math.min(72, Math.max(44, bookWidth * 0.05))
}
function inCorner(x: number, y: number, left: number, top: number, width: number, height: number) {
  const c = cornerSize(width)
  return x >= left && x <= left + width && y >= top && y <= top + height &&
    (x - left <= c || left + width - x <= c) && (y - top <= c || top + height - y <= c)
}

function pointX(e: MouseEvent | TouchEvent): number | null {
  if ('touches' in e) return e.touches[0]?.clientX ?? null
  return e.clientX
}

// The book's visible page area in viewport coordinates. page-flip's own bounds are relative to its
// drawing element - the <canvas> in image mode, the .stf__block in html mode - and in portrait
// (single-page) mode the visible page is the right half of that rect.
function bookBounds(): DOMRect | null {
  const el = hostRef.value?.querySelector('.stf__canvas, .stf__block') as HTMLElement | null
  if (!el || !flip) return null
  try {
    const base = el.getBoundingClientRect()
    const r = (flip as any).getRender().getRect()
    const portrait = flip.getOrientation() === 'portrait'
    // page-flip measures without the reader's zoom (a CSS transform); the screen has it
    const zoomed = el.offsetWidth ? base.width / el.offsetWidth : 1
    const left = base.left + (r.left + (portrait ? r.pageWidth : 0)) * zoomed
    const width = (portrait ? r.pageWidth : r.pageWidth * 2) * zoomed
    return new DOMRect(left, base.top + r.top * zoomed, width, r.height * zoomed)
  } catch {
    return el.getBoundingClientRect()
  }
}

// Capture-phase guard on the host: page-flip's own mousedown/touchstart listeners live further
// down the tree, so stopping a press here (anywhere but the outer edges) means page-flip never
// registers it and can't start a drag or a click-to-flip from it. Not preventDefault - text
// selection, focusing the summary box, links and buttons inside the page all still work.
function guardFlipStart(e: MouseEvent | TouchEvent) {
  if (!props.edgeFlipOnly) return
  const r = bookBounds()
  const x = pointX(e)
  if (!r || x === null) return
  if (!('touches' in e)) {
    // Mouse: only from a corner
    if (!inCorner(x, e.clientY, r.left, r.top, r.width, r.height)) e.stopPropagation()
    return
  }
  const zone = edgeZone(r.width)
  if (x - r.left > zone && r.right - x > zone) e.stopPropagation()
}

// A pointer cursor on the turnable corners, so readers can find them
function markEdgeHover(e: MouseEvent) {
  const host = hostRef.value
  if (!host || !props.edgeFlipOnly) return
  const r = bookBounds()
  if (!r) return
  host.classList.toggle('near-flip-edge', inCorner(e.clientX, e.clientY, r.left, r.top, r.width, r.height))
}

// ---- Real-book touches: side page stacks and bundle flips for far jumps ----

// Where the book sits inside this component (not the viewport), for the overlays above
const box = ref<{ left: number; top: number; width: number; height: number } | null>(null)
// Two pages side by side (an open book) rather than one page at a time
const spread = ref(false)
const pageTotal = ref(0)
const pageCurrent = ref(0)
const MAX_STACK = 14

function measure() {
  const root = rootRef.value
  const b = bookBounds()
  if (!root || !b || !b.width) {
    box.value = null
    return
  }
  const rr = root.getBoundingClientRect()
  // in this component's own pixels: what is placed with it is zoomed along with the book
  const z = root.offsetWidth ? rr.width / root.offsetWidth : 1
  box.value = { left: (b.left - rr.left) / z, top: (b.top - rr.top) / z, width: b.width / z, height: b.height / z }
  try {
    pageTotal.value = flip?.getPageCount() ?? 0
    pageCurrent.value = flip?.getCurrentPageIndex() ?? 0
  } catch {
    // not ready yet
  }
}
// A page is being turned (or folded by its corner)
const turning = ref(false)

// The pages in view and where each one lies. In a spread the cover stands alone on the right, and
// a lone last page on the left; page-flip reports a spread by its left page.
const pagesOnShow = computed(() => {
  const b = box.value
  const total = pageTotal.value
  if (!b || !total) return []
  const at = pageCurrent.value
  if (!spread.value) return [{ index: at, left: b.left, top: b.top, width: b.width, height: b.height }]
  const half = b.width / 2
  const on = (index: number, right: boolean) => ({ index, left: b.left + (right ? half : 0), top: b.top, width: half, height: b.height })
  if (props.showCover && at === 0) return [on(0, true)]
  return at + 1 < total ? [on(at, false), on(at + 1, true)] : [on(at, false)]
})

// What lies over a page must not take the presses that turn it: one on a corner (or a finger at
// the outer edge) is passed on to the book underneath.
function passEdgePress(e: MouseEvent | TouchEvent) {
  const canvas = hostRef.value?.querySelector('.stf__canvas')
  const r = bookBounds()
  const x = pointX(e)
  if (!canvas || !r || x === null) return
  if ('touches' in e) {
    const zone = edgeZone(r.width)
    if (x - r.left > zone && r.right - x > zone) return
    try {
      canvas.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, cancelable: true, touches: [...e.touches], targetTouches: [...e.targetTouches], changedTouches: [...e.changedTouches] }))
    } catch { /* a browser that can't make one: the Next button still turns the page */ }
    return
  }
  if (e.button !== 0 || !inCorner(x, e.clientY, r.left, r.top, r.width, r.height)) return
  e.preventDefault()
  e.stopPropagation()
  canvas.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: x, clientY: e.clientY, button: 0 }))
}

const measureSoon = () => requestAnimationFrame(() => requestAnimationFrame(measure))

const stackWidth = (share: number) => (!box.value || share <= 0 ? 0 : Math.max(2, Math.round(share * MAX_STACK)))
const stackLeft = computed(() => pageTotal.value ? stackWidth(pageCurrent.value / pageTotal.value) : 0)
const stackRight = computed(() => pageTotal.value ? stackWidth((pageTotal.value - 1 - pageCurrent.value) / pageTotal.value) : 0)

interface Bundle {
  frame: Record<string, string>
  origin: string
  sheets: number
}
const bundle = ref<Bundle | null>(null)
const bundleSheetRefs = ref<HTMLElement[]>([])
const BUNDLE_TIME = 720
const reducedMotion = typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

// Swing a fanned bundle of sheets over the spine, landing the reader on `target` underneath it
async function bundleFlip(from: number, target: number, quiet = false) {
  const b = box.value
  if (!b || !flip) return false
  const forward = target > from
  const portrait = flip.getOrientation() === 'portrait'
  const pw = portrait ? b.width : b.width / 2
  // Landscape: the bundle lifts off the right page (forward) or the left page (back), hinged at
  // the spine. Portrait: hinged at the page's left edge, swinging away (forward) or back in.
  const left = portrait ? b.left : forward ? b.left + pw : b.left
  const origin = portrait || forward ? 'left center' : 'right center'
  const distance = Math.abs(target - from)
  bundle.value = {
    frame: { left: `${left}px`, top: `${b.top}px`, width: `${pw}px`, height: `${b.height}px` },
    origin,
    sheets: Math.min(8, Math.max(3, Math.ceil(distance / 12)))
  }
  await nextTick()
  const sheets = bundleSheetRefs.value
  const endAngle = forward ? -180 : 180
  const [a0, a1] = portrait && !forward ? [-180, 0] : [0, endAngle]
  if (!props.muted && !quiet) {
    playPageFlipSound()
    setTimeout(() => playPageFlipSound(0.4), 140)
  }
  const animations = sheets.map((sheet, i) =>
    sheet.animate(
      [
        { transform: `rotateY(${a0}deg)` },
        { transform: `rotateY(${a1}deg)` }
      ],
      { duration: BUNDLE_TIME, delay: i * 22, easing: 'cubic-bezier(0.45, 0.05, 0.25, 1)', fill: 'forwards' }
    )
  )
  // Put the destination underneath while the bundle is up in the air, so it's there as it lands
  setTimeout(() => {
    flip?.turnToPage(target)
    measureSoon()
  }, BUNDLE_TIME * 0.45)
  await Promise.all(animations.map(a => a.finished.catch(() => undefined)))
  bundle.value = null
  return true
}

// html mode: pages' own scroll positions across a rebuild (see destroy()). Restored once page-flip
// has shown them again - a hidden (display:none) page can't hold a scrollTop.
const savedScroll = new Map<HTMLElement, number>()
function restoreScroll() {
  if (!savedScroll.size) return
  const entries = Array.from(savedScroll.entries())
  savedScroll.clear()
  const apply = () => entries.forEach(([el, top]) => { if (el.isConnected) el.scrollTop = top })
  requestAnimationFrame(() => requestAnimationFrame(apply))
}

function build() {
  const host = hostRef.value
  if (!host || !props.pageWidth || !props.pageHeight) return
  if (props.mode === 'image' && props.images.length === 0) return
  if (props.mode === 'html' && !stagingRef.value?.children.length) return

  flip = new PageFlip(host, {
    width: props.pageWidth,
    height: props.pageHeight,
    size: 'stretch',
    // In stretch mode page-flip shows one page when the book is narrower than 2 x minWidth, and
    // minWidth does nothing else here (its CSS min-width is stripped below). So the single-page
    // choice forces it with a minWidth no screen reaches - the max-w-[560px] cap alone failed
    // wherever the parent sizes the book itself (the eLibrary reader's max-w-full beat it).
    minWidth: props.preferSinglePage ? 5000 : isSideways.value ? 120 : 300,
    maxWidth: 2000,
    minHeight: 120,
    maxHeight: 2800,
    showCover: props.showCover,
    maxShadowOpacity: 0.5,
    flippingTime: FLIPPING_TIME,
    mobileScrollSupport: true,
    startPage: props.startPage,
    // A click turns the page only on a corner (see the corner check below)
    disableFlipByClick: props.edgeFlipOnly,
  })

  // page-flip's corner (where hovering curls the page, and where a click turns it) is a fifth of
  // the page's diagonal - narrowed to the extreme outer corners, the same ones the guard allows
  if (props.edgeFlipOnly) {
    const controller = (flip as any).getFlipController?.()
    if (controller) {
      controller.isPointOnCorners = function (this: any, globalPos: { x: number; y: number }) {
        const rect = this.getBoundsRect()
        const p = this.render.convertToBook(globalPos)
        return inCorner(p.x, p.y, 0, 0, rect.width, rect.height)
      }
    }
  }

  // StPageFlip's constructor also applies minWidth/minHeight as this container's own inline CSS
  // min-width/min-height (so it never gets squeezed smaller than one page in a normal fluid
  // layout) - but on a genuinely narrow phone, the *actual* available width (screen width minus
  // padding/sidebars) can be less than even this small 300px floor, forcing the container wider
  // than its real space and breaking the layout entirely. The single/two-page decision is
  // already handled by our own container sizing (the template's max-w-[560px] binding) and
  // "stretch" mode's own self-fitting (via the ResizeObserver below), so this floor serves no
  // purpose here - strip it back off unconditionally.
  host.style.minWidth = ''
  host.style.minHeight = ''

  host.addEventListener('mousedown', guardFlipStart, true)
  host.addEventListener('touchstart', guardFlipStart, { capture: true, passive: true })
  host.addEventListener('mousemove', markEdgeHover)

  if (props.mode === 'html') {
    flip.loadFromHTML(Array.from(stagingRef.value!.children) as HTMLElement[])
    restoreScroll()
  } else {
    flip.loadFromImages(props.images)
    // page-flip paints its whole canvas white before every frame, which would hide the book's
    // cover board and the desk around it - clear it to transparent instead, so only the pages show
    const canvasRender = (flip as any).getRender?.()
    if (canvasRender?.ctx && canvasRender?.canvas) {
      canvasRender.clear = function (this: { ctx: CanvasRenderingContext2D; canvas: HTMLCanvasElement }) {
        this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height)
      }
      // page-flip stretches each page's picture to the page size. A page wider (or taller) than
      // its picture - the reader widens pages to fill the screen in Read Mode, and scanned books
      // mix page sizes - would squash the text, so the picture keeps its own shape, centred on a
      // white sheet. Pictures already the page's shape are drawn exactly as before.
      const ctx = canvasRender.ctx as CanvasRenderingContext2D
      const drawRaw = ctx.drawImage.bind(ctx) as (...args: any[]) => void
      ;(ctx as any).drawImage = (img: CanvasImageSource, ...at: number[]) => {
        if (at.length === 4 && img instanceof HTMLImageElement && img.naturalWidth && img.naturalHeight) {
          const [x, y, w, h] = at
          const scale = Math.min(w / img.naturalWidth, h / img.naturalHeight)
          const dw = img.naturalWidth * scale
          const dh = img.naturalHeight * scale
          if (w - dw > 1 || h - dh > 1) {
            ctx.fillStyle = '#ffffff'
            ctx.fillRect(x, y, w, h)
            return drawRaw(img, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
          }
        }
        return drawRaw(img, ...at)
      }
    }
    // Image mode draws every page onto one <canvas>, and page-flip only ever sets that canvas's
    // actual bitmap resolution (not just its CSS box) once, during its own internal construction -
    // at a point that, empirically (verified with headless-browser measurements taken at several
    // points after construction, including a full animation frame and a macrotask later), can
    // still read stale/constrained dimensions rather than this container's real, current size.
    // No fixed delay reliably outlasts that: how long it takes depends on what triggered the
    // resize (a real Fullscreen API transition can easily take longer than a synthetic CSS toggle
    // does), so guessing one just trades an unreliable early read for a slower, still-unreliable
    // one. A canvas has no ResizeObserver-adjacent API of its own to report bitmap staleness, but
    // its own on-screen box size is exactly the thing that needs to eventually stay in sync with
    // it, so watching that directly (rather than the host, which merely contains this canvas)
    // catches the moment it actually finishes changing - and correcting it while re-running that
    // check on every future resize besides makes the fix self-healing for as long as this book
    // exists, not just at construction. Left uncorrected, later drawing happens in the wrong pixel
    // space while CSS stretches the result to the canvas's real (correct) size, showing up as the
    // book being gapped, cut off, or both, depending on which way the two sizes disagree.
    const canvasEl = host.querySelector('.stf__canvas') as HTMLCanvasElement | null
    if (canvasEl) {
      // Sharp on phones: the canvas's bitmap has as many pixels as the screen really shows
      // (devicePixelRatio - 2 to 3 on phones), not one per CSS pixel, which left pages drawn at a
      // third of the phone's resolution and stretched up blurry. page-flip keeps working in CSS
      // pixels (its layout and pointer maths read the element's CSS size), so every frame is
      // drawn through a matching scale, with high-quality smoothing for the page pictures.
      // Zoomed in, the canvas is shown that many times bigger, so it gets that many more pixels
      const pixelRatio = () => Math.min(3, Math.max(1, window.devicePixelRatio || 1)) * Math.max(1, props.zoom || 1)
      const wantedSize = () => {
        const cw = canvasEl.clientWidth
        const ch = canvasEl.clientHeight
        let ratio = pixelRatio()
        if (cw * ch * ratio * ratio > MAX_CANVAS_PIXELS) ratio = Math.max(1, Math.sqrt(MAX_CANVAS_PIXELS / (cw * ch)))
        return { w: Math.round(cw * ratio), h: Math.round(ch * ratio) }
      }
      // page-flip re-sizes the canvas to its CSS size on every update(); on this book it sizes it
      // at the screen's real pixel density instead
      const ui = (flip as any).getUI()
      if (ui) {
        ui.resizeCanvas = () => {
          const { w, h } = wantedSize()
          if (w && h) {
            canvasEl.width = w
            canvasEl.height = h
          }
        }
        ui.resizeCanvas()
      }
      canvasResizeObserver = new ResizeObserver(() => {
        const { w, h } = wantedSize()
        // PageFlip.update() only re-lays out the pages - it never re-sizes the canvas (that's the
        // UI's resizeCanvas), so a book that grew without a rebuild (going into Read Mode) kept
        // its old, smaller bitmap and drew part of the spread as a black patch
        if (canvasEl.width !== w || canvasEl.height !== h) {
          ui?.resizeCanvas()
          flip?.update()
        }
      })
      canvasResizeObserver.observe(canvasEl)
      refreshCanvasResolution = () => {
        const { w, h } = wantedSize()
        if (canvasEl.width !== w || canvasEl.height !== h) {
          ui?.resizeCanvas()
          flip?.update()
        }
      }
      const ctx = canvasEl.getContext('2d')
      const render = (flip as any).getRender() as { drawFrame: () => void }
      const drawFrame = render.drawFrame.bind(render)
      render.drawFrame = () => {
        if (ctx) {
          const scale = canvasEl.clientWidth ? canvasEl.width / canvasEl.clientWidth : 1
          ctx.setTransform(scale, 0, 0, scale, 0, 0)
          ctx.imageSmoothingEnabled = true
          ctx.imageSmoothingQuality = 'high'
        }
        drawFrame()
      }
    }
  }
  if (pendingPage !== null) {
    const target = pendingPage
    pendingPage = null
    flip.turnToPage(target)
    emit('flip', target)
  }

  spread.value = flip.getOrientation() !== 'portrait'
  emit('orientation', spread.value ? 'landscape' : 'portrait')
  flip.on('changeOrientation', (e) => {
    spread.value = e.data !== 'portrait'
    emit('orientation', e.data === 'portrait' ? 'portrait' : 'landscape')
    measureSoon()
  })
  turning.value = false
  flip.on('changeState', (e) => {
    // resting on a corner only lifts it (fold_corner)
    turning.value = (e.data as unknown as string) === 'flipping' || (e.data as unknown as string) === 'user_fold'
  })
  measureSoon()
  setTimeout(measure, 400)
  flip.on('flip', (e) => {
    const now = Date.now()
    const state = flip?.getState()
    const paperTurning = state === 'flipping' || state === 'user_fold'
    if (paperTurning && !props.muted && now >= silentUntil && now - lastFlipSoundAt >= FLIPPING_TIME) {
      playPageFlipSound()
      lastFlipSoundAt = now
    }
    pageCurrent.value = e.data as number
    emit('flip', e.data)
  })

  // "stretch" mode fits the book to its container, but only recalculates on PageFlip's own
  // internal resize listener - toggling fullscreen (or any container resize outside a window
  // resize event) needs an explicit nudge to actually re-fit. calculateBoundsRect() (what this
  // recomputes) always reads the container's live CSS size, so a plain update() - no rebuild
  // needed - keeps it correctly positioned; image mode's separate canvas-bitmap staleness (see
  // the canvasResizeObserver above) is a different problem, handled independently of this.
  resizeObserver = new ResizeObserver(() => {
    flip?.update()
    measureSoon()
  })
  resizeObserver.observe(host)
}

async function destroy() {
  resizeObserver?.disconnect()
  resizeObserver = null
  canvasResizeObserver?.disconnect()
  canvasResizeObserver = null
  refreshCanvasResolution = null

  // In html mode, loadFromHTML() moved our page elements into StPageFlip's own internal
  // ".stf__block" wrapper - its destroy() below detaches that whole wrapper (taking our page
  // elements with it) without ever handing them back anywhere. Without rescuing them first, the
  // staging area is empty on the next build(), which bails out immediately (see its guard
  // clause) - the reader then silently keeps showing the old layout until a full page reload
  // re-renders the #pages slot from scratch. Move them back into the staging area ourselves so
  // every subsequent rebuild (a preference toggle, a breakpoint change, ...) has pages to load.
  // Done *before* hostRef unmounts below, while it's still genuinely attached and queryable.
  if (flip && props.mode === 'html' && stagingRef.value) {
    const block = hostRef.value?.querySelector(':scope > .stf__wrapper > .stf__block')
    if (block) {
      Array.from(block.children).forEach((el) => {
        // Remember how far each page was scrolled - the rebuild re-parents it, which resets it
        if ((el as HTMLElement).scrollTop > 0) savedScroll.set(el as HTMLElement, (el as HTMLElement).scrollTop)
        stagingRef.value!.appendChild(el)
      })
    }
  }

  // Unmount hostRef through Vue's own reconciliation *first*, while it's still genuinely attached
  // - only *then* let StPageFlip's own destroy() run its raw `.remove()` calls against a subtree
  // Vue has already cleanly detached (harmless no-ops at that point). The reverse order is what
  // actually broke: StPageFlip's `this.block.remove()` sets hostRef's parentNode to null, and
  // Vue's own v-if-driven unmount - which needs that parentNode to know where to insert the
  // comment-node placeholder v-if leaves behind - throws instead of recovering when it runs after.
  showHost.value = false
  await nextTick()

  flip?.destroy()
  flip = null
}

function handleMqChange(e: MediaQueryListEvent) {
  if (e.matches === isMobile.value) return
  isMobile.value = e.matches
  rebuild()
}
function handleSidewaysChange(e: MediaQueryListEvent) {
  if (e.matches === isSideways.value) return
  isSideways.value = e.matches
  rebuild()
}

onMounted(() => {
  nextTick(build)
  mq?.addEventListener('change', handleMqChange)
  sidewaysMq?.addEventListener('change', handleSidewaysChange)
})
onBeforeUnmount(() => {
  mq?.removeEventListener('change', handleMqChange)
  sidewaysMq?.removeEventListener('change', handleSidewaysChange)
  if (pageSizeRebuildTimer) clearTimeout(pageSizeRebuildTimer)
  destroy()
})

// After the DOM update: a parent that re-sizes the book for the new choice (LibraryPdfViewer) must
// have its new size on screen before page-flip measures it
watch(() => props.preferSinglePage, () => nextTick(rebuild))
// Zooming in or out re-draws the page canvas at the new sharpness (image mode)
watch(() => props.zoom, () => refreshCanvasResolution?.())

// PageFlip captures width/height once at construction (`new PageFlip(...)`) and never re-reads
// them - the host's own resizeObserver below only re-fits the *existing* aspect ratio to a
// resized container, it doesn't pick up a genuinely different ratio. A parent computing a
// dynamic pageWidth/pageHeight (e.g. to match its container's own aspect ratio exactly, avoiding
// letterboxing) needs a real rebuild for a changed ratio to actually take effect.
//
// Guarded and debounced: a parent measuring its own container via ResizeObserver (as
// ENotePreview/LibraryPdfViewer both do) can report several changes in quick succession while a
// layout transition (e.g. entering/exiting Read Mode) settles, or - transiently, mid-measurement -
// an invalid value. rebuild() tears the whole book down and reconstructs it from scratch
// (destroy() removes PageFlip's DOM subtree entirely, and html mode's build() aborts without
// content if the staging area briefly disagrees with what destroy() just rescued into it), so
// firing it repeatedly for values that were never meant to stick risks a genuine race between
// overlapping destroy/build cycles - filtering bad values and coalescing bursts into one rebuild
// after things settle avoids that outright, rather than trying to reason about the interleaving.
watch(() => [props.pageWidth, props.pageHeight], ([w, h]) => {
  if (!w || !h || w <= 0 || h <= 0) return
  // html mode: the book is re-shaped where it stands - page-flip's settings object is the one its
  // layout reads, so a new page size plus update() re-lays it out with no rebuild. A rebuild
  // (everything torn down and made again) is what made the book shake whenever its space changed
  // (the bars tucking away on scroll, going into Read Mode).
  if (flip && props.mode === 'html') {
    if (pageSizeRebuildTimer) { clearTimeout(pageSizeRebuildTimer); pageSizeRebuildTimer = null }
    const settings = (flip as any).getSettings() as { width: number; height: number }
    settings.width = w
    settings.height = h
    // after the DOM update, so the host already has its new size when page-flip measures it
    nextTick(() => {
      if (!flip) return
      // page-flip sets its frame's height from the page shape only when the orientation changes
      // (setOrientationStyle) - so it is set again here, which also re-lays the book out
      const ui = (flip as any).getUI?.()
      if (ui?.setOrientationStyle) ui.setOrientationStyle(flip.getOrientation())
      else flip.update()
      measureSoon()
    })
    return
  }
  if (pageSizeRebuildTimer) clearTimeout(pageSizeRebuildTimer)
  pageSizeRebuildTimer = setTimeout(rebuild, 50)
})

// A different book (new document/topic) replaces pages wholesale - rebuild rather than
// updateFrom*, since the aspect ratio (pageWidth/pageHeight) may have changed too. Image mode
// reacts to its own prop; html mode has no single prop to watch (content arrives via slot), so
// the parent calls `rebuild()` explicitly once its new pages have rendered.
watch(() => props.images, () => {
  if (props.mode !== 'image') return
  rebuild()
})

// destroy() unmounts hostRef (v-if="showHost" -> false) rather than just clearing PageFlip's own
// state, since StPageFlip's own destroy() rips that exact DOM node out from under Vue via a raw
// .remove() call - see destroy()'s and the template's comments. Bringing it back needs its own
// separate reactivity flush (an awaited nextTick) before build() can use a genuinely fresh
// hostRef.value, the same way destroy() needs its own flush before letting StPageFlip loose.
async function rebuild() {
  // Keep the reader's place: a rebuild (page-size change, resize, single/two-page toggle) would
  // otherwise restart the book at `startPage`, undoing an "open on this page" jump made just before
  if (flip && pendingPage === null) {
    const current = flip.getCurrentPageIndex()
    if (current > 0) pendingPage = current
  }
  await destroy()
  showHost.value = true
  await nextTick()
  build()
}

/**
 * A turn asked for by code (Next/Prev buttons, auto-advance) always turns. page-flip aims it at a
 * point 1px from the book's top, measured as if the book filled its box - when the book sits lower
 * (a box taller than the book's shape), that point is above the page, fails the corners-only click
 * check, and nothing turns. The check is about where a hand presses, so it is off for this turn.
 */
function turnByCode(turn: () => void) {
  const settings = (flip as any)?.getSettings?.()
  if (!flip || !settings) return
  const was = settings.disableFlipByClick
  settings.disableFlipByClick = false
  try { turn() } finally { settings.disableFlipByClick = was }
}
function flipNext(opts?: { silent?: boolean }) {
  if (opts?.silent) keepQuiet()
  turnByCode(() => flip?.flipNext())
}
function flipPrev(opts?: { silent?: boolean }) {
  if (opts?.silent) keepQuiet()
  turnByCode(() => flip?.flipPrev())
}
/**
 * Jump to a page. A jump of more than a couple of spreads turns a fanned bundle of pages at once
 * (bundleFlip), like thumbing a real book open further on; nearby jumps, `animate: false` (e.g.
 * resuming where a reader left off on open), or a reader who prefers reduced motion jump directly.
 */
// A jump asked for before the book has finished building (e.g. "open on the page I was editing" /
// "resume where I left off" right after load) - applied as soon as build() has the pages in place
let pendingPage: number | null = null

async function turnToPage(page: number, opts?: { silent?: boolean; animate?: boolean }) {
  if (!flip) {
    pendingPage = page
    return
  }
  const from = flip.getCurrentPageIndex()
  const spread = flip.getOrientation() === 'portrait' ? 1 : 2
  const far = Math.abs(page - from) > spread * 2
  if (far && opts?.animate !== false && !reducedMotion && !bundle.value && box.value) {
    if (await bundleFlip(from, page, !!opts?.silent)) return
  }
  flip.turnToPage(page)
  measureSoon()
}
function getCurrentPageIndex(): number { return flip?.getCurrentPageIndex() ?? 0 }

/**
 * Image mode: swap one page's picture in place (e.g. a page that was still a loading placeholder
 * has finished rendering) without rebuilding the book or moving the reader. page-flip's ImagePage
 * draws its own spinner until its image's onload fires, and its render loop repaints every frame,
 * so resetting the image and its loaded flag is all it takes. Returns false if the page couldn't be
 * updated in place (the caller's images array still has the new picture for the next rebuild).
 */
function setPageImage(index: number, src: string): boolean {
  if (props.mode !== 'image' || !flip) return false
  // getPage() exists at runtime (PageFlip.ts) but is missing from the published type definitions
  const page = (() => { try { return (flip as any).getPage(index) } catch { return null } })()
  const image: HTMLImageElement | undefined = page?.image
  if (!image) return false
  page.isLoad = false
  image.onload = () => { page.isLoad = true }
  image.src = src
  return true
}

defineExpose({ flipNext, flipPrev, turnToPage, getCurrentPageIndex, rebuild, setPageImage })
</script>

<style scoped>
.book-flipbook-host :deep(*) {
  box-sizing: border-box;
}

/* page-flip's own injected stylesheet has a typo - ".sft__wrapper" instead of ".stf__wrapper" -
   so its position:relative/width:100%/height:100% never actually reaches the real element. Its
   child .stf__block (position:absolute, sized to 100% of that) then has no correctly-positioned
   ancestor to size itself against, which is what was producing the wrong-sized, cut-off book.
   Reapplying the same rule here under the correct class name, scoped to just this component. */
.book-flipbook-host :deep(.stf__wrapper) {
  position: relative;
  width: 100%;
  height: 100%;
  box-sizing: border-box;
}

/* page-flip writes min-width/min-height (300 x 400px) on its own block. On a short screen - a
   phone held sideways is about 260px tall - that made the pages taller than the space given to
   the book, cutting off the bottom of every page. The book is sized by its parent, so no floor. */
.book-flipbook-host :deep(.stf__parent),
.book-flipbook-host.stf__parent {
  min-width: 0 !important;
  min-height: 0 !important;
}

.book-flipbook-host.near-flip-edge,
.book-flipbook-host.near-flip-edge :deep(*) {
  cursor: pointer;
}

/* The hard cover under the pages, and the book's shadow on the desk */
.book-board {
  position: absolute;
  z-index: -1;
  pointer-events: none;
  border-radius: 6px;
  background: #1f2f5c;
  border: 1px solid #16224a;
  box-shadow:
    inset 0 0 0 3px rgba(255, 255, 255, 0.06),
    0 2px 4px rgba(0, 0, 0, 0.25),
    0 18px 28px -6px rgba(0, 0, 0, 0.45),
    0 34px 60px -18px rgba(0, 0, 0, 0.5);
  /* no slide: when the book's space changes (Read Mode, the bars tucking away) the board is
     already where the pages are, rather than catching up with them */
}

.dark .book-board {
  background: #141b33;
  border-color: #0b1024;
}

.book-over-page {
  position: absolute;
  z-index: 4;
  pointer-events: none;
}

/* The fold at the spine: the pages darken as they curve into the binding */
.book-spine {
  position: absolute;
  z-index: 6;
  width: 56px;
  pointer-events: none;
  background: linear-gradient(to right,
    rgba(0, 0, 0, 0) 0%,
    rgba(0, 0, 0, 0.05) 30%,
    rgba(0, 0, 0, 0.2) 47%,
    rgba(0, 0, 0, 0.32) 50%,
    rgba(0, 0, 0, 0.2) 53%,
    rgba(0, 0, 0, 0.05) 70%,
    rgba(0, 0, 0, 0) 100%);
  mix-blend-mode: multiply;
}

/* Page edges beside the book: fine cream lines, shaded toward the book */
.page-stack {
  position: absolute;
  z-index: 5;
  pointer-events: none;
  background: repeating-linear-gradient(to right, #f5f1e6 0 1px, #d8d0bc 1px 2px);
}

.page-stack--left {
  border-radius: 10px 0 0 10px;
  box-shadow: inset -3px 0 4px rgba(0, 0, 0, 0.18), -1px 1px 3px rgba(0, 0, 0, 0.15);
}

.page-stack--right {
  border-radius: 0 10px 10px 0;
  box-shadow: inset 3px 0 4px rgba(0, 0, 0, 0.18), 1px 1px 3px rgba(0, 0, 0, 0.15);
}

.dark .page-stack {
  background: repeating-linear-gradient(to right, #9a978c 0 1px, #6b6858 1px 2px);
}

/* The bundle of sheets turning over on a far jump */
.page-bundle {
  position: absolute;
  z-index: 30;
  pointer-events: none;
  perspective: 1800px;
}

.bundle-sheet {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  background:
    linear-gradient(to right, rgba(0, 0, 0, 0.08), transparent 12%, transparent 88%, rgba(0, 0, 0, 0.06)),
    #fbf9f3;
  border: 1px solid rgba(0, 0, 0, 0.06);
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
}

.dark .bundle-sheet {
  background:
    linear-gradient(to right, rgba(0, 0, 0, 0.3), transparent 12%, transparent 88%, rgba(0, 0, 0, 0.2)),
    #2a2a2e;
}

.book-flipbook-staging {
  position: absolute;
  top: 0;
  left: 0;
  visibility: hidden;
  pointer-events: none;
  z-index: -1;
}
</style>
