import jsPDF from 'jspdf'

export interface MyNote {
  kind: 'enote' | 'book' | 'paper'
  kind_label: string
  id: string
  subject: string
  source_id: number
  source: string
  page: number
  page_title: string | null
  text: string
  updated_at: string
}

type Who = { name: string; class_label: string | null; admission_number: string | null }
type RGB = [number, number, number]
const BRAND: RGB = [27, 63, 160]

/**
 * A student's own notes as an A4 PDF they can keep: grouped by subject, then by the topic or book
 * each was written on, page by page. Plain text only - their words, not the school's content.
 * 'card' draws each note as a revision card: a royal-blue band, a red rule and blue lines.
 */
export function buildMyNotesPdf(notes: MyNote[], who: Who, school: string | null, variant: 'plain' | 'card' = 'plain'): jsPDF {
  const doc = new jsPDF({ unit: 'mm', format: 'a4' })
  const W = 210
  const M = 18
  const width = W - M * 2
  let y = 0

  const newPage = () => { doc.addPage(); y = M }
  const room = (h: number) => { if (y + h > 297 - 18) newPage() }
  const title = (s: string) => s.replace(/\b\w+/g, w => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase())

  // Header
  doc.setFillColor(...BRAND)
  doc.rect(0, 0, W, 34, 'F')
  doc.setFillColor(217, 165, 32)
  doc.rect(0, 34, W, 1.2, 'F')
  doc.setTextColor(255, 255, 255)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(20)
  doc.text('My notes', M, 16)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10)
  const line2 = [title(who.name), who.class_label, who.admission_number].filter(Boolean).join('  ·  ')
  doc.text(line2, M, 23)
  const line3 = [school ? title(school) : null, `Downloaded ${new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })}`].filter(Boolean).join('  ·  ')
  doc.text(line3, M, 28.5)
  y = 44

  doc.setTextColor(71, 85, 105)
  doc.setFontSize(9.5)
  doc.text(`${notes.length} ${notes.length === 1 ? 'note' : 'notes'} written while reading on Tusome.`, M, y)
  y += 8

  let subject = ''
  let source = ''
  for (const n of notes) {
    if (n.subject !== subject) {
      subject = n.subject
      source = ''
      room(16)
      y += 3
      doc.setDrawColor(226, 232, 240)
      doc.line(M, y, W - M, y)
      y += 7
      doc.setTextColor(15, 23, 42)
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(14)
      doc.text(subject, M, y)
      y += 6
    }
    const key = `${n.kind}:${n.source_id}`
    if (key !== source) {
      source = key
      room(12)
      y += 2
      doc.setTextColor(...BRAND)
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(11)
      const head = doc.splitTextToSize(`${title(n.source)}`, width - 22) as string[]
      doc.text(head, M, y)
      doc.setTextColor(148, 163, 184)
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(8)
      doc.text(n.kind_label.toUpperCase(), W - M, y, { align: 'right' })
      y += head.length * 5 + 1
    }
    // The note (measured in the size it's written in)
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(10.5)
    const label = `Page ${n.page}${n.page_title && n.page_title.toLowerCase() !== 'page' ? ` - ${n.page_title}` : ''}`
    if (variant === 'card') {
      const LH = 6.4 // the card's ruled lines
      const lines = doc.splitTextToSize(n.text.trim(), width - 12) as string[]
      const boxH = 13 + lines.length * LH + 3
      if (boxH < 297 - 36) room(boxH + 4)
      const top = y - 2
      const h = Math.min(boxH, 297 - 18 - top)
      doc.setFillColor(255, 255, 255)
      doc.setDrawColor(226, 232, 240)
      doc.setLineWidth(0.3)
      doc.roundedRect(M, top, width, h, 2, 2, 'FD')
      doc.setFillColor(...BRAND)
      doc.rect(M, top, width, 1.8, 'F')
      doc.setTextColor(...BRAND)
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(9.5)
      doc.text(doc.splitTextToSize(label, width - 12)[0], M + 6, top + 8)
      doc.setDrawColor(239, 120, 120)
      doc.setLineWidth(0.35)
      doc.line(M, top + 11, M + width, top + 11)
      let ly = top + 11 + LH
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(10.5)
      doc.setTextColor(30, 41, 59)
      for (const l of lines) {
        if (ly > 297 - 20) { newPage(); ly = y + 4 }
        doc.setDrawColor(210, 220, 245)
        doc.setLineWidth(0.2)
        doc.line(M + 3, ly + 1.6, M + width - 3, ly + 1.6)
        doc.text(l, M + 6, ly)
        ly += LH
      }
      y = ly + 6
      continue
    }
    const body = doc.splitTextToSize(n.text.trim(), width - 6) as string[]
    room(6 + Math.min(body.length, 6) * 4.8)
    doc.setTextColor(100, 116, 139)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(8.5)
    doc.text(label, M, y)
    y += 4.5
    doc.setTextColor(30, 41, 59)
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(10.5)
    for (const l of body) {
      room(5)
      doc.setDrawColor(190, 203, 240)
      doc.setLineWidth(0.6)
      doc.line(M + 0.3, y - 3.4, M + 0.3, y + 1)
      doc.text(l, M + 4, y)
      y += 4.8
    }
    y += 3
  }

  // Footer on every page
  const pages = doc.getNumberOfPages()
  for (let i = 1; i <= pages; i++) {
    doc.setPage(i)
    doc.setTextColor(148, 163, 184)
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8)
    doc.text(`${title(who.name)} - my notes from Tusome`, M, 297 - 9)
    doc.text(`${i} / ${pages}`, W - M, 297 - 9, { align: 'right' })
  }
  return doc
}

// ---- Notebook style: ruled A4 paper, a red margin, handwriting-style text, blue headings ----

let handFont: string | null = null
// Patrick Hand (SIL Open Font License - public/fonts/PatrickHand-OFL.txt), fetched once
async function loadHandFont(): Promise<string> {
  if (handFont) return handFont
  const res = await fetch('/fonts/PatrickHand-Regular.ttf')
  if (!res.ok) throw new Error('font')
  const bytes = new Uint8Array(await res.arrayBuffer())
  let bin = ''
  for (let i = 0; i < bytes.length; i += 0x8000) bin += String.fromCharCode(...bytes.subarray(i, i + 0x8000))
  handFont = btoa(bin)
  return handFont
}

export type HandPaper = 'notebook' | 'squared' | 'dotted' | 'sticky'

// Each handwritten paper: its colour, what is drawn on it, and the inks
const PAPERS: Record<HandPaper, { bg: RGB; ink: RGB; head: RGB; soft: RGB; margin: boolean }> = {
  notebook: { bg: [255, 253, 247], ink: [31, 41, 55], head: [29, 78, 216], soft: [100, 116, 139], margin: true },
  squared: { bg: [252, 253, 255], ink: [20, 48, 125], head: [27, 63, 160], soft: [100, 116, 139], margin: false },
  dotted: { bg: [250, 245, 232], ink: [20, 48, 125], head: [168, 122, 12], soft: [120, 110, 90], margin: false },
  sticky: { bg: [255, 243, 196], ink: [59, 47, 11], head: [20, 48, 125], soft: [120, 100, 50], margin: false }
}

/**
 * The same notes as buildMyNotesPdf(), written out by hand on the chosen paper: an exercise book
 * (ruled, red margin), squared maths paper, a dot-grid journal or a sticky-note yellow pad. Every
 * line of writing sits on the paper's rows; headings in colour, the page and date in the corner.
 */
export async function buildHandwrittenPdf(notes: MyNote[], who: Who, school: string | null, paperKind: HandPaper = 'notebook'): Promise<jsPDF> {
  const doc = new jsPDF({ unit: 'mm', format: 'a4' })
  doc.addFileToVFS('PatrickHand.ttf', await loadHandFont())
  doc.addFont('PatrickHand.ttf', 'PatrickHand', 'normal')
  doc.setFont('PatrickHand', 'normal')
  const P = PAPERS[paperKind] ?? PAPERS.notebook

  const W = 210
  const H = 297
  const LINE = 8 // mm between rules
  const TOP = 30 // first rule
  const MARGIN_X = P.margin ? 26 : 16 // the red margin (or just a left edge)
  const LEFT = MARGIN_X + 4
  const RIGHT = W - 14
  const width = RIGHT - LEFT
  const title = (s: string) => s.replace(/\b\w+/g, w => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase())
  const INK = P.ink
  const BLUE = P.head

  let row = 0 // which ruled line we're on
  const lastRow = Math.floor((H - 16 - TOP) / LINE)

  const paper = (pageNo: number) => {
    doc.setFillColor(...P.bg)
    doc.rect(0, 0, W, H, 'F')
    if (paperKind === 'notebook' || paperKind === 'sticky') {
      // ruled lines (fainter on the sticky pad)
      if (paperKind === 'sticky') doc.setDrawColor(236, 214, 140)
      else doc.setDrawColor(191, 219, 254)
      doc.setLineWidth(0.25)
      for (let yy = TOP; yy < H - 10; yy += LINE) doc.line(paperKind === 'sticky' ? 12 : 0, yy, paperKind === 'sticky' ? W - 12 : W, yy)
    } else if (paperKind === 'squared') {
      // 4 mm squares, a bolder line every 20 mm, lined up with the rows of writing
      const SQ = LINE / 2
      for (let i = 0, xx = 0; xx <= W; xx += SQ, i++) {
        doc.setDrawColor(...((i % 5 === 0 ? [196, 206, 236] : [226, 232, 248]) as RGB))
        doc.setLineWidth(i % 5 === 0 ? 0.25 : 0.15)
        doc.line(xx, 0, xx, H)
      }
      for (let i = 0, yy = TOP % SQ; yy <= H; yy += SQ, i++) {
        doc.setDrawColor(...((Math.round((yy - TOP) / SQ) % 5 === 0 ? [196, 206, 236] : [226, 232, 248]) as RGB))
        doc.setLineWidth(Math.round((yy - TOP) / SQ) % 5 === 0 ? 0.25 : 0.15)
        doc.line(0, yy, W, yy)
      }
    } else if (paperKind === 'dotted') {
      // a dot every 5 mm across, one on every row of writing
      doc.setFillColor(180, 170, 150)
      for (let yy = TOP; yy < H - 8; yy += LINE / 2) for (let xx = 10; xx < W - 6; xx += 5) doc.rect(xx - 0.22, yy - 0.22, 0.44, 0.44, 'F')
    }
    if (P.margin) {
      doc.setDrawColor(248, 113, 113)
      doc.setLineWidth(0.4)
      doc.line(MARGIN_X, 0, MARGIN_X, H)
    }
    if (paperKind === 'sticky') {
      // a strip of tape across the top
      doc.setFillColor(255, 250, 230)
      doc.rect(W / 2 - 22, 0, 44, 9, 'F')
    }
    // Corner, like the "DATE / PAGE" box of an exercise book
    doc.setTextColor(...BLUE)
    doc.setFontSize(10)
    doc.text(`Page ${pageNo}`, RIGHT, 12, { align: 'right' })
    doc.text(new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }), RIGHT, 17, { align: 'right' })
  }
  const yOf = (r: number) => TOP + r * LINE - 1.6
  const nextRow = (n = 1) => {
    row += n
    if (row > lastRow) {
      doc.addPage()
      paper(doc.getNumberOfPages())
      row = 1
    }
  }
  const write = (text: string, opts: { size?: number; color?: RGB; x?: number; align?: 'center' } = {}) => {
    doc.setFontSize(opts.size ?? 14)
    doc.setTextColor(...(opts.color ?? INK))
    if (opts.align === 'center') doc.text(text, W / 2 + MARGIN_X / 2, yOf(row), { align: 'center' })
    else doc.text(text, opts.x ?? LEFT, yOf(row))
  }

  paper(1)
  // Title, centred and underlined
  row = 1
  write('My notes', { size: 22, color: BLUE, align: 'center' })
  const tw = doc.getTextWidth('My notes')
  doc.setDrawColor(...BLUE)
  doc.setLineWidth(0.4)
  doc.line(W / 2 + MARGIN_X / 2 - tw / 2, yOf(row) + 1.4, W / 2 + MARGIN_X / 2 + tw / 2, yOf(row) + 1.4)
  nextRow()
  write([title(who.name), who.class_label, who.admission_number, school ? title(school) : null].filter(Boolean).join('  ·  '), { size: 11, color: P.soft, align: 'center' })
  nextRow(2)

  let subject = ''
  let source = ''
  let n = 0
  for (const note of notes) {
    if (note.subject !== subject) {
      subject = note.subject
      source = ''
      n++
      if (row > 3) nextRow()
      write(`${n}.  ${subject}`, { size: 17, color: BLUE })
      nextRow()
    }
    const key = `${note.kind}:${note.source_id}`
    if (key !== source) {
      source = key
      doc.setFontSize(14.5)
      for (const l of doc.splitTextToSize(`${title(note.source)} :`, width) as string[]) {
        write(l, { size: 14.5, color: BLUE })
        nextRow()
      }
    }
    const label = `Page ${note.page}${note.page_title && note.page_title.toLowerCase() !== 'page' ? ` - ${note.page_title}` : ''}`
    write(label, { size: 11, color: P.soft, x: LEFT + 4 })
    nextRow()
    doc.setFontSize(14)
    for (const para of note.text.trim().split(/\n+/)) {
      const lines = doc.splitTextToSize(para, width - 8) as string[]
      lines.forEach((l, i) => {
        if (i === 0) {
          write('•', { x: LEFT + 2 })
        }
        write(l, { x: LEFT + 7 })
        nextRow()
      })
    }
    nextRow()
  }

  return doc
}
