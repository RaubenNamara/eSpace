// A whole eNote topic (chapter) as a PDF: a cover (title, teacher, learning outcomes), then every
// page drawn as the reader draws it (assets/enote-sheet.css), one page per A4 sheet - the page is A4's
// shape, so it fills the sheet. Videos and embedded players cannot be printed: each becomes a box
// saying it is watched in Tusome. A page longer than a page (written before pages flowed on)
// carries on onto further sheets. Teachers (the builder) and admins download it.
import jsPDF from 'jspdf'
import html2canvas from 'html2canvas'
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

/** what cannot be printed (videos, players) becomes a box saying so */
function printable(html: string): string {
  const tpl = document.createElement('template')
  tpl.innerHTML = html
  tpl.content.querySelectorAll('video, iframe, .yt-embed, figure.media, oembed').forEach(el => {
    const box = document.createElement('div')
    box.className = 'enote-pdf-video'
    box.textContent = '▶  Video: watch it on this page in Tusome'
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

async function imagesLoaded(el: HTMLElement, timeout = 8000): Promise<void> {
  const waits = Array.from(el.querySelectorAll('img')).filter(i => !i.complete).map(i => new Promise<void>(res => {
    i.addEventListener('load', () => res(), { once: true })
    i.addEventListener('error', () => res(), { once: true })
  }))
  await Promise.race([Promise.all(waits), new Promise(res => setTimeout(res, timeout))])
}

export async function downloadENoteBookPdf(opts: BookPdfOptions): Promise<void> {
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
        }
      }
      const safe = opts.title.replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'eNote'
      pdf.save(`${safe}.pdf`)
    } finally {
      host.remove()
    }
  })
}
