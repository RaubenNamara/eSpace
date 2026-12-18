// Word-like side handles for pictures, videos and online media (YouTube, Vimeo) in CKEditor: when
// one is selected, a small bar sits in the middle of each of its four sides. Dragging one changes
// that side only:
//   right / left  - the picture gets wider or narrower (its height stays)
//   bottom / top  - the picture gets taller or shorter (its width stays)
// so a picture can be stretched or squeezed on any side. CKEditor's own corner handles still resize
// it keeping its shape, and its size menu (Original, 25%, 50%, 75%) puts the shape back.
//
// The size is a width (a share of the line, %) and a height (page px), saved so the reader shows it
// at the size it was given. One drag is one undo step.
//   picture        - CKEditor's own resizedWidth / resizedHeight
//   uploaded video - style="width; height" on the <video> (General HTML Support)
//   online media   - style="width; height" on its figure.media (General HTML Support); the player
//                    inside fills it (style.css / enote-sheet.css). A video's picture keeps its shape
//                    inside the frame (black bars), it is never stretched.
// A Simulation Studio simulation (also online media) keeps its own resizing (simulation/mount.ts).
//
// Works under CSS zoom (the eNote builder zooms its pages): sizes are measured on screen and turned
// back into the page's own pixels.

type Side = 'top' | 'right' | 'bottom' | 'left'

const SIDES: Side[] = ['top', 'right', 'bottom', 'left']
const MIN_PX = 24 // smallest side, page px
const MAX_H = 600 // tallest a picture may be (enote-sheet.css: pictures never pass one page's writing)

type Kind = 'image' | 'video' | 'media'

export function attachImageSideResize(editor: any): () => void {
  const imageUtils = editor?.plugins?.has?.('ImageUtils') ? editor.plugins.get('ImageUtils') : null
  const ghs = editor?.plugins?.has?.('GeneralHtmlSupport') ? editor.plugins.get('GeneralHtmlSupport') : null
  if (!imageUtils && !ghs) return () => {}

  const handles = {} as Record<Side, HTMLDivElement>
  for (const side of SIDES) {
    const h = document.createElement('div')
    h.className = `ck-image-side-handle ck-image-side-handle--${side}`
    const across = side === 'left' || side === 'right'
    h.title = across ? 'Drag to make it wider or narrower' : 'Drag to make it taller or shorter'
    Object.assign(h.style, {
      position: 'fixed',
      width: across ? '8px' : '22px',
      height: across ? '22px' : '8px',
      marginLeft: across ? '-4px' : '-11px',
      marginTop: across ? '-11px' : '-4px',
      background: '#fff',
      border: '2px solid #185abd',
      borderRadius: '3px',
      boxShadow: '0 1px 3px rgba(0,0,0,.35)',
      cursor: across ? 'ew-resize' : 'ns-resize',
      zIndex: '61',
      display: 'none',
      touchAction: 'none',
      boxSizing: 'border-box'
    } as Partial<CSSStyleDeclaration>)
    document.body.appendChild(h)
    handles[side] = h
  }

  let model: any = null // the selected imageBlock / imageInline / htmlVideo / media
  let kind: Kind | null = null
  // what carries the size: a block picture's figure, an inline picture's img, the media's figure.
  // A video's widget (an inline-block span in the line) carries its width as the teacher edits, the
  // <video> its height (the widget has a label band on top); saved, both sit on the <video>, which
  // is in the line itself (CKEditor.vue shows the width on the widget again)
  let box: HTMLElement | null = null
  let hBox: HTMLElement | null = null
  let dragging: Side | null = null
  let raf = 0

  const kindOf = (el: any): Kind | null => {
    if (!el) return null
    if (imageUtils?.isImage(el)) return 'image'
    if (!ghs) return null
    if (el.is('element', 'htmlVideo')) return 'video'
    // a simulation sizes itself (simulation/mount.ts)
    if (el.is('element', 'media') && !String(el.getAttribute('url') || '').trim().startsWith('/tusome-sim')) return 'media'
    return null
  }
  const sizeBox = (el: any): HTMLElement | null => {
    const viewEl = editor.editing.mapper.toViewElement(el)
    const dom = viewEl ? editor.editing.view.domConverter.mapViewToDom(viewEl) : null
    if (!(dom instanceof HTMLElement)) return null
    // an inline picture's size sits on its img
    return el.is('element', 'imageInline') ? (dom.querySelector('img') ?? dom) : dom
  }
  // the line the width is a share of
  const lineOf = (b: HTMLElement) => b.parentElement ?? b

  const hide = () => { for (const s of SIDES) handles[s].style.display = 'none' }
  const show = (r: DOMRect) => {
    const mx = r.left + r.width / 2
    const my = r.top + r.height / 2
    const at = { top: [mx, r.top], right: [r.right, my], bottom: [mx, r.bottom], left: [r.left, my] } as Record<Side, number[]>
    for (const s of SIDES) {
      handles[s].style.display = 'block'
      handles[s].style.left = `${at[s][0]}px`
      handles[s].style.top = `${at[s][1]}px`
    }
  }

  const place = () => {
    raf = 0
    if (dragging) return
    const focused = editor.editing.view.document.isFocused
    const el = !editor.isReadOnly && focused ? editor.model.document.selection.getSelectedElement?.() : null
    kind = kindOf(el)
    model = kind ? el : null
    box = model ? sizeBox(model) : null
    hBox = kind === 'video' ? (box?.querySelector('video') ?? null) : box
    if (!hBox) box = null
    const r = box?.getBoundingClientRect()
    if (!box || !r || !r.width || r.bottom < 0 || r.top > window.innerHeight) { hide(); return }
    show(r)
  }
  const schedule = () => { if (!raf) raf = requestAnimationFrame(place) }

  // ---- dragging ----
  let startX = 0, startY = 0, startW = 0, startH = 0, areaW = 0, zoom = 1
  let newWidth: string | null = null
  let newHeight: string | null = null
  let oldStyleW = '', oldStyleH = ''

  const onMove = (e: PointerEvent) => {
    if (!dragging || !box || !hBox) return
    e.preventDefault()
    const dx = e.clientX - startX
    const dy = e.clientY - startY
    if (dragging === 'left' || dragging === 'right') {
      const w = Math.max(MIN_PX * zoom, Math.min(areaW, startW + (dragging === 'right' ? dx : -dx)))
      const pct = Math.round((w / areaW) * 10000) / 100
      newWidth = pct >= 99.5 ? '100%' : `${pct}%`
      box.style.width = newWidth
    } else {
      const h = Math.round(Math.max(MIN_PX, Math.min(MAX_H, (startH + (dragging === 'bottom' ? dy : -dy)) / zoom)))
      newHeight = `${h}px`
      hBox.style.height = newHeight
    }
    show(box.getBoundingClientRect())
  }

  const onUp = () => {
    if (!dragging) return
    dragging = null
    window.removeEventListener('pointermove', onMove)
    window.removeEventListener('pointerup', onUp)
    window.removeEventListener('pointercancel', onUp)
    document.body.style.cursor = ''
    const el = model
    if (el && box && hBox && (newWidth || newHeight)) {
      // the side not dragged keeps the size it had on screen, so only the dragged side changes
      const width = newWidth ?? `${Math.round((startW / areaW) * 10000) / 100}%`
      const height = newHeight ?? `${Math.round(startH / zoom)}px`
      // back to what the editor drew, then the model redraws it (one undo step)
      box.style.width = oldStyleW
      hBox.style.height = oldStyleH
      editor.model.change((writer: any) => {
        if (kind === 'image') {
          writer.setAttribute('resizedWidth', width, el)
          writer.setAttribute('resizedHeight', height, el)
        } else {
          ghs.setModelHtmlStyles(kind === 'video' ? 'video' : 'figure', { width, height }, el)
        }
      })
    }
    editor.editing.view.focus()
    schedule()
  }

  const onDown = (side: Side) => (e: PointerEvent) => {
    if (!box || !hBox || !model || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    const r = box.getBoundingClientRect()
    const rh = hBox.getBoundingClientRect()
    zoom = hBox.offsetHeight ? rh.height / hBox.offsetHeight : 1
    // the line the picture sits in: its width is a share of that
    const area = lineOf(box).getBoundingClientRect()
    startX = e.clientX
    startY = e.clientY
    startW = r.width
    startH = rh.height
    areaW = area.width || r.width
    oldStyleW = box.style.width
    oldStyleH = hBox.style.height
    // fix both sides as they are now, so the picture doesn't jump when its shape is freed
    box.style.width = `${Math.round((startW / areaW) * 10000) / 100}%`
    hBox.style.height = `${Math.round(startH / zoom)}px`
    newWidth = null
    newHeight = null
    dragging = side
    document.body.style.cursor = handles[side].style.cursor
    window.addEventListener('pointermove', onMove)
    window.addEventListener('pointerup', onUp)
    window.addEventListener('pointercancel', onUp)
  }
  const downs = {} as Record<Side, (e: PointerEvent) => void>
  const keepSelection = (e: MouseEvent) => e.preventDefault()
  for (const s of SIDES) {
    downs[s] = onDown(s)
    handles[s].addEventListener('pointerdown', downs[s])
    // keeps the picture selected while a handle is pressed
    handles[s].addEventListener('mousedown', keepSelection)
  }

  const sel = editor.model.document.selection
  sel.on('change:range', schedule)
  editor.model.document.on('change', schedule)
  editor.editing.view.document.on('change:isFocused', schedule)
  editor.ui.on('update', schedule)
  window.addEventListener('scroll', schedule, true)
  window.addEventListener('resize', schedule)

  return () => {
    if (raf) cancelAnimationFrame(raf)
    onUp()
    sel.off('change:range', schedule)
    editor.model.document.off('change', schedule)
    editor.editing.view.document.off('change:isFocused', schedule)
    editor.ui.off('update', schedule)
    window.removeEventListener('scroll', schedule, true)
    window.removeEventListener('resize', schedule)
    for (const s of SIDES) handles[s].remove()
  }
}
