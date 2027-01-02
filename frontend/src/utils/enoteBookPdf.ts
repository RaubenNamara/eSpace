// A whole eNote topic (chapter) as a PDF: a cover (title, teacher, learning outcomes), then every
// page drawn as the reader draws it (assets/enote-sheet.css), one page per A4 sheet - the page is A4's
// shape, so it fills the sheet. Videos and embedded players become clickable links. A page longer
// than a page (written before pages flowed on)
// carries on onto further sheets. Teachers (the builder) and admins download it.
import jsPDF from 'jspdf'
import html2canvas from 'html2canvas'
import { atNormalSize } from '@/stores/reading'
import { ENOTE_PAGE_W, ENOTE_PAGE_H, hasMeaningfulPageTitle } from './enotePage'
import { withLightMode } from './reportCardPdf'

export interface BookPdfPage { title?: string | null; content: string }
export interface BookPdfOptions {
  title: string
  author?: string | null
  subject?: string | null
  outcomes?: string[]
  pages: BookPdfPage[]
  notebook?: boolean
  /** the page's HTML as the reader shows it (sanitised, pictures' addresses fixed) */
  format: (html: string) => string
}

const esc = (s: string) => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c] as string))

export function videoLinkUrl(value: string): string | null {
  try {
    const url = new URL(value, document.baseURI)
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return null

    const host = url.hostname.toLowerCase()
    let videoId: string | null = null
    if (host === 'youtu.be') {
      videoId = url.pathname.split('/').filter(Boolean)[0] || null
    } else if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtube-nocookie.com' || host.endsWith('.youtube-nocookie.com')) {
      videoId = url.searchParams.get('v')
        || url.pathname.match(/^\/(?:embed|shorts|live)\/([^/?#]+)/)?.[1]
        || null
    }

    if (videoId && /^[a-zA-Z0-9_-]{6,}$/.test(videoId)) {
      const watch = new URL('https://www.youtube.com/watch')
      watch.searchParams.set('v', videoId)
      const start = url.searchParams.get('t') || url.searchParams.get('start')
      if (start) watch.searchParams.set('t', start)
      return watch.toString()
    }

    return url.href
  } catch {
    return null
  }
}

function mediaVideoUrl(el: Element): string | null {
  const source = el.matches('oembed')
    ? el
    : el.querySelector('iframe, video, source, oembed, a[href]') || el
  const raw = source.getAttribute('url') || source.getAttribute('src') || source.getAttribute('href')
  return raw ? videoLinkUrl(raw) : null
}

/** Replace embedded players with visible links that can also receive PDF link annotations. */
function printable(html: string): string {
  const tpl = document.createElement('template')
  tpl.innerHTML = html
  const media = Array.from(tpl.content.querySelectorAll('video, iframe, .yt-embed, figure.media, oembed'))
    .filter(el => !el.parentElement?.closest('.yt-embed, figure.media'))
  media.forEach(el => {
    const url = mediaVideoUrl(el)
    const box = document.createElement(url ? 'a' : 'div')
    box.className = 'enote-pdf-video'
    if (url) {
      box.setAttribute('href', url)
      box.setAttribute('target', '_blank')
      box.setAttribute('rel', 'noopener noreferrer')
      box.textContent = new URL(url).hostname.endsWith('youtube.com') ? '▶  Watch on YouTube' : '▶  Watch video'
    } else {
      box.textContent = '▶  Video: open it from the original eNote'
    }
    el.replaceWith(box)
  })
  tpl.content.querySelectorAll('img').forEach(img => {
    img.removeAttribute('loading')
    img.setAttribute('crossorigin', 'anonymous')
  })
  const div = document.createElement('div')
  div.appendChild(tpl.content)
  return div.innerHTML
}

function addPdfLinks(pdf: jsPDF, sheet: HTMLElement, sliceStart: number, sliceHeight: number): void {
  const sheetRect = sheet.getBoundingClientRect()
  const pageW = pdf.internal.pageSize.getWidth()
  const pageH = pdf.internal.pageSize.getHeight()
  const pdfPerCssPixel = pageW / ENOTE_PAGE_W
  const sliceEnd = sliceStart + sliceHeight

  sheet.querySelectorAll<HTMLAnchorElement>('a[href]').forEach(anchor => {
    const url = videoLinkUrl(anchor.href)
    if (!url) return

    Array.from(anchor.getClientRects()).forEach(rect => {
      const left = Math.max(0, rect.left - sheetRect.left)
      const right = Math.min(ENOTE_PAGE_W, rect.right - sheetRect.left)
      const top = Math.max(sliceStart, rect.top - sheetRect.top)
      const bottom = Math.min(sliceEnd, rect.bottom - sheetRect.top)
      if (right <= left || bottom <= top) return

      pdf.link(
        left * pdfPerCssPixel,
        (top - sliceStart) * (pageH / sliceHeight),
        (right - left) * pdfPerCssPixel,
        (bottom - top) * (pageH / sliceHeight),
        { url }
      )
    })
  })
}

async function imagesLoaded(el: HTMLElement, timeout = 8000): Promise<void> {
  const waits = Array.from(el.querySelectorAll('img')).filter(i => !i.complete).map(i => new Promise<void>(res => {
    i.addEventListener('load', () => res(), { once: true })
    i.addEventListener('error', () => res(), { once: true })
  }))
  await Promise.race([Promise.all(waits), new Promise(res => setTimeout(res, timeout))])
}

export const downloadENoteBookPdf = (opts: BookPdfOptions): Promise<void> => atNormalSize(() => makeENoteBookPdf(opts))

async function makeENoteBookPdf(opts: BookPdfOptions): Promise<void> {
  await withLightMode(async () => {
    if ('fonts' in document) await (document as Document & { fonts: FontFaceSet }).fonts.ready
    const host = document.createElement('div')
    host.className = 'enote-pdf-host'
    host.style.cssText = 'position:fixed;left:-20000px;top:0;width:' + ENOTE_PAGE_W + 'px;'
    document.body.appendChild(host)
    try {
      const sheets: HTMLElement[] = []
      const total = opts.pages.length
      // the cover
      const cover = document.createElement('div')
      cover.className = 'enote-page-inner enote-sheet enote-pdf-sheet enote-pdf-cover'
      cover.innerHTML =
        `<div class="enote-fit">` +
        (opts.subject ? `<p class="enote-pdf-kicker">${esc(opts.subject)}</p>` : '') +
        `<h1 class="enote-pdf-title">${esc(opts.title)}</h1>` +
        (opts.author ? `<p class="enote-pdf-author">${esc(opts.author)}</p>` : '') +
        ((opts.outcomes || []).length
          ? `<div class="enote-pdf-outcomes"><p>In this topic you will</p><ul>${opts.outcomes!.map(o => `<li>${esc(o)}</li>`).join('')}</ul></div>`
          : '') +
        `<p class="enote-pdf-count">${total} page${total === 1 ? '' : 's'}</p></div>`
      host.appendChild(cover)
      sheets.push(cover)
      // the pages, as the reader draws them
      opts.pages.forEach((page, i) => {
        const sheet = document.createElement('div')
        sheet.className = 'enote-page-inner enote-sheet enote-pdf-sheet'
        sheet.innerHTML =
          `<div class="enote-fit">` +
          (hasMeaningfulPageTitle(page.title) ? `<h2 class="paper-title">${esc(page.title || '')}</h2>` : '') +
          `<div class="prose max-w-none enote-doc${opts.notebook ? ' notebook-paper rounded-lg' : ''}"><div>${printable(opts.format(page.content || ''))}</div></div>` +
          `</div>` +
          `<div class="enote-page-footer"><div class="enote-footer-tools"></div><span class="enote-footer-title truncate">${esc(opts.title)}</span><span class="flex-shrink-0">${i + 1}</span></div>`
        host.appendChild(sheet)
        sheets.push(sheet)
      })
      await imagesLoaded(host)
      await new Promise(res => requestAnimationFrame(() => requestAnimationFrame(res)))

      const pdf = new jsPDF({ unit: 'pt', format: 'a4', orientation: 'portrait' })
      const pageW = pdf.internal.pageSize.getWidth()
      const pageH = pdf.internal.pageSize.getHeight()
      let first = true
      for (const sheet of sheets) {
        const canvas = await html2canvas(sheet, { scale: 2, useCORS: true, backgroundColor: '#ffffff', logging: false, scrollX: 0, scrollY: 0 })
        // one A4 sheet per page's height; a longer (old) page carries on onto further sheets
        const sliceH = Math.round(canvas.width * (ENOTE_PAGE_H / ENOTE_PAGE_W))
        const canvasScale = canvas.width / ENOTE_PAGE_W
        const sliceCssH = sliceH / canvasScale
        for (let y = 0; y < canvas.height - 2; y += sliceH) {
          const h = Math.min(sliceH, canvas.height - y)
          const part = document.createElement('canvas')
          part.width = canvas.width
          part.height = sliceH
          const ctx = part.getContext('2d')!
          ctx.fillStyle = '#ffffff'
          ctx.fillRect(0, 0, part.width, part.height)
          ctx.drawImage(canvas, 0, y, canvas.width, h, 0, 0, canvas.width, h)
          if (!first) pdf.addPage()
          first = false
          pdf.addImage(part.toDataURL('image/jpeg', 0.88), 'JPEG', 0, 0, pageW, pageH)
          addPdfLinks(pdf, sheet, y / canvasScale, sliceCssH)
        }
      }
      const safe = opts.title.replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'eNote'
      pdf.save(`${safe}.pdf`)
    } finally {
      host.remove()
    }
  })
}
