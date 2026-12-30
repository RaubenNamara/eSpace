import axios from 'axios'
import { resolveAssetUrl } from '@/utils/url'

/**
 * Fast eNote pictures (the server side is backend/app/Support/ENoteImages.php). A page's pictures
 * are drawn from small WebP copies (the right width for the screen, via srcset), with a tiny
 * blurred preview painted in their place at once, so the page never shows an empty box while a
 * picture comes in; an animated GIF plays as a short looping video (often a tenth of the size) when
 * the server could make one. Pictures teachers linked from other websites come from Tusome's own
 * copy. The eNote's saved content is untouched: this only changes how a page is drawn.
 */
export interface PictureFacts {
  path: string
  w: number
  h: number
  alpha: boolean
  ph: string | null
  widths: number[]
  video: boolean
}
export type PictureMap = Record<string, PictureFacts>

const decode = (s: string) => s.replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#39;/g, "'")

/** one key for a picture however its address is written ("/eSpace/uploads/...", "&amp;"...) */
export function pictureKey(src: string): string {
  const s = decode(src.trim())
  const m = s.match(/\/uploads\/enotes\/([^?#"\s]+)/)
  return m ? `u:${m[1]}` : s
}

/** the picture addresses in these pages' content, as written */
export function pictureSrcs(htmls: string[]): string[] {
  const out = new Set<string>()
  for (const html of htmls) {
    if (!html || !html.includes('<img')) continue
    for (const m of html.matchAll(/<img\b[^>]*?\ssrc="([^"]+)"/gi)) {
      const src = decode(m[1])
      if (/^(data|blob):/i.test(src)) continue
      if (/\/uploads\/enotes\//.test(src) || /^https?:\/\//i.test(src)) out.add(src)
    }
  }
  return [...out].slice(0, 400)
}

export async function loadPictureFacts(srcs: string[]): Promise<PictureMap> {
  if (!srcs.length) return {}
  const res = await axios.post('/api/enote-images/meta', { srcs }, { timeout: 15000 })
  const images = (res.data?.data?.images || {}) as Record<string, PictureFacts>
  const map: PictureMap = {}
  for (const [src, facts] of Object.entries(images)) map[pictureKey(src)] = facts
  return map
}

const attr = (tag: string, name: string): string | null => {
  const m = tag.match(new RegExp(`\\s${name}="([^"]*)"`, 'i'))
  return m ? m[1] : null
}

// what the reader shows on a phone, and on a bigger screen (one page of the open book)
const SIZES = '(max-width: 768px) 92vw, 46vw'

/** a page's <img> tags, drawn from the fast copies where the server has them */
export function fastPictures(html: string, map: PictureMap): string {
  if (!html || !html.includes('<img')) return html
  return html.replace(/<img\b[^>]*>/gi, (tag) => {
    const src = attr(tag, 'src')
    const f = src ? map[pictureKey(src)] : undefined
    if (!f) return tag
    const base = resolveAssetUrl(f.path)
    const copy = (v: string) => `${base}?v=${v}`
    const wAttr = Number(attr(tag, 'width')) || 0
    const hAttr = Number(attr(tag, 'height')) || 0
    // the size it is shown at: the teacher's, or the picture's own (keeps the page from jumping
    // while it loads, and srcset from changing how big it is drawn)
    const width = wAttr || f.w
    const height = hAttr || (wAttr ? Math.round((f.h * wAttr) / f.w) : f.h)
    const alt = attr(tag, 'alt') ?? ''
    const cls = attr(tag, 'class') ?? ''
    const style = attr(tag, 'style') ?? ''
    const preview = f.ph ? `background-image:url(${f.ph});background-size:100% 100%;background-repeat:no-repeat;` : ''
    const common = `width="${width}" height="${height}" data-orig="${base}" style="${preview}${style}"`

    if (f.video) {
      // a GIF as a looping video: played while its page is open (see watchPictureVideos)
      return `<video class="enote-gif enote-ph ${cls}" src="${copy('mp4')}" poster="${copy('poster')}" muted loop playsinline preload="none" aria-label="${alt}" title="${alt}" ${common}></video>`
    }
    const lazy = `loading="${attr(tag, 'loading') ?? 'lazy'}" decoding="async"`
    if (!f.widths.length) {
      // no smaller copy (an animated GIF without video, or a small file): the picture itself,
      // from Tusome - with its preview
      return `<img src="${base}" alt="${alt}" class="enote-ph ${cls}" ${common} ${lazy}>`
    }
    const srcset = f.widths.map(w => `${copy(`w${w}`)} ${w}w`).join(', ')
    const sizes = wAttr ? `${wAttr}px` : SIZES
    return `<img src="${copy(`w${Math.max(...f.widths)}`)}" srcset="${srcset}" sizes="${sizes}" alt="${alt}" class="enote-ph ${cls}" ${common} ${lazy}>`
  })
}

/** a picture has come in: its preview goes (a transparent picture would show it through) */
export function onPictureLoaded(e: Event): void {
  const el = e.target as HTMLElement | null
  if (el && (el.tagName === 'IMG' || el.tagName === 'VIDEO') && el.classList.contains('enote-ph')) el.classList.add('enote-ph-done')
}

/**
 * A fast copy that failed: back to the picture itself (true = handled). Without this the reader's
 * broken-picture handler would hide it.
 */
export function onPictureError(e: Event): boolean {
  const el = e.target as HTMLElement | null
  const orig = el?.getAttribute('data-orig')
  if (!el || !orig) return false
  el.removeAttribute('data-orig')
  if (el instanceof HTMLImageElement) {
    el.removeAttribute('srcset')
    el.removeAttribute('sizes')
    el.src = orig
    return true
  }
  if (el instanceof HTMLVideoElement) {
    const img = document.createElement('img')
    img.src = orig
    img.alt = el.getAttribute('aria-label') || ''
    for (const a of ['width', 'height', 'style']) {
      const v = el.getAttribute(a)
      if (v !== null) img.setAttribute(a, v)
    }
    img.className = el.className.replace(/\benote-gif\b/, '')
    el.replaceWith(img)
    return true
  }
  return false
}

/**
 * The pictures of the pages around the open one start coming in now, so a page is ready before
 * it is turned to. `pages` are the book's page elements in order; shown ones have a size.
 */
export function warmNearPictures(pages: HTMLElement[], ahead = 4, behind = 1): void {
  const shown = pages.map((el, i) => (el.clientHeight > 50 ? i : -1)).filter(i => i >= 0)
  if (!shown.length) return
  const from = Math.max(0, shown[0] - behind)
  const to = Math.min(pages.length - 1, shown[shown.length - 1] + ahead)
  for (let i = from; i <= to; i++) {
    pages[i].querySelectorAll<HTMLImageElement>('img[loading="lazy"]').forEach(img => { img.loading = 'eager' })
    pages[i].querySelectorAll<HTMLVideoElement>('video.enote-gif[preload="none"]').forEach(v => { v.preload = 'auto' })
  }
}

/** GIF videos play while they can be seen, and stop when their page is turned */
export function watchPictureVideos(root: HTMLElement, io: IntersectionObserver): void {
  root.querySelectorAll<HTMLVideoElement>('video.enote-gif').forEach(v => io.observe(v))
}
export function pictureVideoObserver(): IntersectionObserver {
  const io = new IntersectionObserver((entries) => {
    for (const e of entries) {
      const v = e.target as HTMLVideoElement
      if (e.isIntersecting) {
        if (v.preload === 'none') v.preload = 'auto'
        v.muted = true
        v.play().catch((err: unknown) => {
          // Phones saving battery or data refuse to start videos, which left the GIF standing still.
          // A GIF itself always plays. (AbortError only means its page was turned first.)
          if ((err as DOMException | null)?.name === 'AbortError') return
          io.unobserve(v)
          onPictureError({ target: v } as unknown as Event)
        })
      } else {
        v.pause()
      }
    }
  })
  return io
}
