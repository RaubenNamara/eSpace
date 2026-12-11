/**
 * Multiple-choice questions read from a Word (.docx) file as Word shows them - not as plain text:
 *
 *  - question numbers and choice letters from Word's own numbering (1. 2. 3. ... and A. B. C. D.),
 *    or typed ("11. Which ...", "A. Proton   B. Electron   C. Neutron   D. Nucleus");
 *  - a table whose rows are A, B, C, D (under one or more heading rows) is the question's choices:
 *    the table goes into the question as it is, and each choice is its row in short ("Nil · Negative");
 *  - tables, pictures, bold/italic, subscripts and superscripts stay (MCO₃, T²⁺, 100°C);
 *  - writing between questions (an instruction, a table "to answer questions 15 to 18") goes with
 *    the questions it names, or with the next question; when it holds lettered choices ("From
 *    question 41 to 45 select; A - If only 2 and 4 are correct ...") those are their choices.
 *
 * Pictures are referred to as `docx-media:<path in the file>`; `media` holds them, to show while
 * checking and to upload when the questions are added.
 */
import JSZip from 'jszip'
import type { ImportedMcq } from './mcqImport'

export interface DocxMcq extends ImportedMcq {
  number: number
  question_html: string
}
export interface DocxImport {
  questions: DocxMcq[]
  media: Map<string, Blob>
}

const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
const A = 'http://schemas.openxmlformats.org/drawingml/2006/main'
const WP = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing'
const MC = 'http://schemas.openxmlformats.org/markup-compatibility/2006'
const V = 'urn:schemas-microsoft-com:vml'

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
const attr = (el: Element, name: string, ns = W) => el.getAttributeNS(ns, name) ?? el.getAttribute(`w:${name}`)
const kids = (el: Element, local: string, ns = W) => Array.from(el.children).filter(c => c.localName === local && c.namespaceURI === ns)
const kid = (el: Element | null | undefined, local: string, ns = W) => (el ? kids(el, local, ns)[0] ?? null : null)

// Characters from the Symbol font (Word's w:sym): the ones exam papers use
const SYMBOL: Record<string, string> = {
  F02D: '−', F0AE: '→', F0AC: '←', F0AB: '↔', F0B0: '°', F0B4: '×', F0B1: '±', F0B8: '÷', F0A3: '≤', F0B3: '≥',
  F0B9: '≠', F0BB: '≈', F061: 'α', F062: 'β', F067: 'γ', F064: 'δ', F044: 'Δ', F06C: 'λ', F06D: 'μ', F070: 'π', F071: 'θ', F057: 'Ω', F0D6: '√'
}
const SUB: Record<string, string> = { 0: '₀', 1: '₁', 2: '₂', 3: '₃', 4: '₄', 5: '₅', 6: '₆', 7: '₇', 8: '₈', 9: '₉', '+': '₊', '-': '₋', '−': '₋' }
const SUP: Record<string, string> = { 0: '⁰', 1: '¹', 2: '²', 3: '³', 4: '⁴', 5: '⁵', 6: '⁶', 7: '⁷', 8: '⁸', 9: '⁹', '+': '⁺', '-': '⁻', '−': '⁻' }
const toScript = (s: string, map: Record<string, string>) => (Array.from(s).every(c => map[c] || c === ' ') ? Array.from(s).map(c => map[c] || c).join('') : null)

// ---- Word's numbering: the label a numbered paragraph shows ("13.", "B.") ----
type Level = { fmt: string; text: string; start: number }
function readNumbering(xml: Document | null) {
  const levels = new Map<string, Level[]>() // numId -> its levels
  if (!xml) return levels
  const abstract = new Map<string, Level[]>()
  for (const a of Array.from(xml.getElementsByTagNameNS(W, 'abstractNum'))) {
    const lv: Level[] = []
    for (const l of kids(a, 'lvl')) {
      const i = Number(attr(l, 'ilvl') || 0)
      lv[i] = {
        fmt: (kid(l, 'numFmt') ? attr(kid(l, 'numFmt')!, 'val') : '') || 'decimal',
        text: kid(l, 'lvlText') ? attr(kid(l, 'lvlText')!, 'val') || '' : '',
        start: Number(kid(l, 'start') ? attr(kid(l, 'start')!, 'val') : 1) || 1
      }
    }
    abstract.set(attr(a, 'abstractNumId') || '', lv)
  }
  for (const n of Array.from(xml.getElementsByTagNameNS(W, 'num'))) {
    const base = abstract.get(kid(n, 'abstractNumId') ? attr(kid(n, 'abstractNumId')!, 'val') || '' : '') || []
    const lv = base.map(l => ({ ...l }))
    for (const o of kids(n, 'lvlOverride')) {
      const i = Number(attr(o, 'ilvl') || 0)
      const so = kid(o, 'startOverride')
      if (so && lv[i]) lv[i].start = Number(attr(so, 'val')) || lv[i].start
    }
    levels.set(attr(n, 'numId') || '', lv)
  }
  return levels
}
const roman = (n: number) => {
  const t: [number, string][] = [[1000, 'm'], [900, 'cm'], [500, 'd'], [400, 'cd'], [100, 'c'], [90, 'xc'], [50, 'l'], [40, 'xl'], [10, 'x'], [9, 'ix'], [5, 'v'], [4, 'iv'], [1, 'i']]
  let s = ''
  for (const [v, r] of t) while (n >= v) { s += r; n -= v }
  return s
}
const letter = (n: number) => String.fromCharCode(64 + ((n - 1) % 26) + 1)
const fmtNum = (n: number, fmt: string) =>
  fmt === 'upperLetter' ? letter(n) : fmt === 'lowerLetter' ? letter(n).toLowerCase() : fmt === 'upperRoman' ? roman(n).toUpperCase() : fmt === 'lowerRoman' ? roman(n) : String(n)

// ---- The document as blocks: paragraphs (with their numbering) and tables ----
type Para = { kind: 'p'; html: string; text: string; hasImg: boolean; align?: string; num?: { fmt: string; value: number; ilvl: number; label: string } }
// none: the sides Word draws no line on (a heading spread over blank cells, "PHYSICAL STA" + "TES")
type Side = 'top' | 'right' | 'bottom' | 'left'
type Table = { kind: 't'; rows: { html: string; text: string; colspan: number; rowspan: number; align?: string; none: Side[] }[][] }
type Block = Para | Table

class Reader {
  counters = new Map<string, number[]>()
  constructor(public levels: Map<string, Level[]>, public rels: Map<string, string>) {}

  label(p: Element): Para['num'] {
    const np = kid(kid(p, 'pPr'), 'numPr')
    if (!np) return undefined
    const numId = kid(np, 'numId') ? attr(kid(np, 'numId')!, 'val') || '' : ''
    const ilvl = Number(kid(np, 'ilvl') ? attr(kid(np, 'ilvl')!, 'val') : 0) || 0
    const lv = this.levels.get(numId)
    if (!lv || !lv[ilvl] || numId === '0') return undefined
    let c = this.counters.get(numId)
    if (!c) { c = lv.map(l => (l ? l.start - 1 : 0)); this.counters.set(numId, c) }
    c[ilvl] = (c[ilvl] ?? 0) + 1
    for (let k = ilvl + 1; k < c.length; k++) c[k] = lv[k] ? lv[k].start - 1 : 0
    const { fmt, text } = lv[ilvl]
    if (fmt === 'bullet' || fmt === 'none') return undefined
    const label = text.replace(/%(\d)/g, (_, d) => fmtNum(c![Number(d) - 1] || 1, lv[Number(d) - 1]?.fmt || 'decimal'))
    return { fmt, value: c[ilvl], ilvl, label }
  }

  // The runs of a paragraph (and of any text box in it), in order, as HTML and as plain text
  runs(root: Element): { html: string; text: string; hasImg: boolean } {
    let html = ''
    let text = ''
    let hasImg = false
    const walk = (el: Element) => {
      for (const c of Array.from(el.children)) {
        if (c.namespaceURI === MC && c.localName === 'Fallback') continue
        if (c.namespaceURI === W && c.localName === 'r') { this.run(c, s => { html += s.html; text += s.text; if (s.img) hasImg = true }); continue }
        if (c.namespaceURI === W && c.localName === 'p' && c !== root) {
          // a paragraph inside a text box: on its own line
          const inner = this.runs(c)
          if (inner.text.trim() || inner.hasImg) {
            html += (html ? ' ' : '') + inner.html
            text += (text ? ' ' : '') + inner.text
            hasImg ||= inner.hasImg
          }
          continue
        }
        walk(c)
      }
    }
    walk(root)
    return { html, text, hasImg }
  }

  run(r: Element, out: (s: { html: string; text: string; img?: boolean }) => void) {
    const pr = kid(r, 'rPr')
    const on = (n: string) => { const e = kid(pr, n); return !!e && !['0', 'false'].includes(attr(e, 'val') || '') }
    const va = kid(pr, 'vertAlign') ? attr(kid(pr, 'vertAlign')!, 'val') : ''
    const wrap = (s: string) => {
      let h = s
      if (va === 'subscript') h = `<sub>${h}</sub>`
      if (va === 'superscript') h = `<sup>${h}</sup>`
      if (on('u')) h = `<u>${h}</u>`
      if (on('i')) h = `<em>${h}</em>`
      if (on('b')) h = `<strong>${h}</strong>`
      return h
    }
    const plain = (s: string) => (va === 'subscript' ? toScript(s, SUB) ?? s : va === 'superscript' ? toScript(s, SUP) ?? s : s)
    const walk = (el: Element) => {
      for (const c of Array.from(el.children)) {
        if (c.namespaceURI === MC && c.localName === 'Fallback') continue
        const name = c.namespaceURI === W ? c.localName : ''
        if (name === 't') {
          const s = c.textContent || ''
          if (va === 'superscript' && /^o$/i.test(s.trim())) { out({ html: '°', text: '°' }); continue } // 100 "o"C -> 100°C
          out({ html: wrap(esc(s)), text: plain(s) })
        } else if (name === 'tab') out({ html: ' ', text: '\t' })
        else if (name === 'br' || name === 'cr') out({ html: '<br>', text: '\n' })
        else if (name === 'sym') {
          const ch = SYMBOL[(attr(c, 'char') || '').toUpperCase()] || ''
          if (ch) out({ html: wrap(esc(ch)), text: ch })
        } else if (c.namespaceURI === A && c.localName === 'blip') {
          this.image(c.getAttributeNS(R, 'embed'), c, out)
        } else if (c.namespaceURI === V && c.localName === 'imagedata') {
          this.image(c.getAttributeNS(R, 'id'), c, out)
        } else if (name === 'p') {
          // a paragraph in a text box (a drawing in this run): on its own line
          const inner = this.runs(c)
          if (inner.text.trim() || inner.hasImg) out({ html: ' ' + inner.html, text: ' ' + inner.text, img: inner.hasImg })
        } else walk(c)
      }
    }
    walk(r)
  }

  image(rid: string | null, el: Element, out: (s: { html: string; text: string; img?: boolean }) => void) {
    const target = rid ? this.rels.get(rid) : null
    if (!target || !/\.(png|jpe?g|gif|bmp|webp)$/i.test(target)) return
    // its size in Word (EMU -> px), from the drawing around it
    let w = 0
    for (let p: Element | null = el; p; p = p.parentElement) {
      const ext = p.namespaceURI === WP && (p.localName === 'inline' || p.localName === 'anchor') ? kid(p, 'extent', WP) : null
      if (ext) { w = Math.round(Number(ext.getAttribute('cx')) / 9525); break }
    }
    const path = 'word/' + target.replace(/^\/?word\//, '').replace(/^\.\//, '')
    out({ html: `<img src="docx-media:${esc(path)}"${w ? ` width="${Math.min(w, 600)}"` : ''} alt="">`, text: '', img: true })
  }

  para(p: Element): Para {
    const num = this.label(p)
    const r = this.runs(p)
    // centred / right-aligned as in Word (a table's cells mostly)
    const jc = kid(kid(p, 'pPr'), 'jc')
    const jcVal = jc ? attr(jc, 'val') : ''
    const align = jcVal === 'center' ? 'center' : jcVal === 'right' || jcVal === 'end' ? 'right' : undefined
    return { kind: 'p', num, align, html: r.html.trim().replace(/^(?:<br>\s*)+/, ''), text: r.text.replace(/[  ]+/g, ' ').trim(), hasImg: r.hasImg }
  }

  table(t: Element): Table {
    const rows: Table['rows'] = []
    const open: (Table['rows'][number][number] | null)[] = [] // per grid column: the cell a vertical merge continues
    for (const tr of kids(t, 'tr')) {
      const row: Table['rows'][number] = []
      let col = 0
      for (const tc of kids(tr, 'tc')) {
        const pr = kid(tc, 'tcPr')
        const span = Number(kid(pr, 'gridSpan') ? attr(kid(pr, 'gridSpan')!, 'val') : 1) || 1
        const vm = kid(pr, 'vMerge')
        const vmVal = vm ? attr(vm, 'val') || 'continue' : ''
        const borders = kid(pr, 'tcBorders')
        const none = (['top', 'right', 'bottom', 'left'] as Side[]).filter(s => {
          const e = kid(borders, s) || kid(borders, s === 'left' ? 'start' : s === 'right' ? 'end' : '')
          return !!e && ['nil', 'none'].includes(attr(e, 'val') || '')
        })
        if (vmVal === 'continue' && open[col]) {
          const m = open[col]!
          m.rowspan++
          // the merged cell ends where this row does: its foot is this cell's
          m.none = m.none.filter(s => s !== 'bottom')
          if (none.includes('bottom')) m.none.push('bottom')
          col += span
          continue
        }
        const paras = kids(tc, 'p').map(p => this.para(p))
        // a nested table in a cell: its text only
        const cell = {
          html: paras.map(p => (p.num ? `${esc(p.num.label)} ` : '') + p.html).filter(Boolean).join('<br>'),
          text: paras.map(p => (p.num ? `${p.num.label} ` : '') + p.text).filter(Boolean).join(' / '),
          colspan: span,
          rowspan: 1,
          align: paras.find(p => p.text || p.hasImg)?.align,
          none
        }
        row.push(cell)
        for (let k = 0; k < span; k++) open[col + k] = vmVal === 'restart' ? cell : null
        col += span
      }
      rows.push(row)
    }
    return { kind: 't', rows }
  }
}

// ---- Tables as HTML, and whether a table is a question's choices ----
const OPTION_CELL = /^\(?([A-F])\)?\.?$/
function optionRows(t: Table): { head: number; letters: string[] } | null {
  // the rows whose first cell is just a letter A, B, C... in order, after heading rows
  const first = t.rows.map(r => (r[0]?.text || '').trim())
  const head = first.findIndex(s => OPTION_CELL.test(s))
  if (head < 0) return null
  const letters = first.slice(head).map(s => OPTION_CELL.exec(s)?.[1] || '')
  if (letters.length < 2 || letters.some((l, i) => l !== String.fromCharCode(65 + i))) return null
  return { head, letters }
}
// borders written on the cells, so the table is drawn with its lines wherever the question is shown
// (the import check, the editor, the learner's page, results) - the sanitizer keeps these properties
const CELL_STYLE = 'border:1px solid #6b7280;padding:4px 8px;text-align:left;vertical-align:top'
function tableHtml(t: Table, headRows: number): string {
  // a heading cell merged down ("Atoms" over "Proton | Electron ...") keeps the rows it covers in
  // the heading: a merge can't reach from the heading into the body, the columns would shift
  for (let i = 0; i < headRows && headRows < t.rows.length; i++) {
    for (const c of t.rows[i]) headRows = Math.max(headRows, Math.min(i + c.rowspan, t.rows.length))
  }
  const tr = (r: Table['rows'][number], th: boolean) =>
    `<tr>${r.map(c => { const tag = th ? 'th' : 'td'; return `<${tag}${c.colspan > 1 ? ` colspan="${c.colspan}"` : ''}${c.rowspan > 1 ? ` rowspan="${c.rowspan}"` : ''} style="${CELL_STYLE}${th ? ';font-weight:700' : ''}${c.align ? `;text-align:${c.align}` : ''}${c.none.map(s => `;border-${s}:none`).join('')}">${c.html || ''}</${tag}>` }).join('')}</tr>`
  const head = t.rows.slice(0, headRows)
  const body = t.rows.slice(headRows)
  return `<figure class="table"><table style="border-collapse:collapse">${head.length ? `<thead>${head.map(r => tr(r, true)).join('')}</thead>` : ''}<tbody>${body.map(r => tr(r, false)).join('')}</tbody></table></figure>`
}
const rowSummary = (r: Table['rows'][number]) => r.slice(1).map(c => c.text.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' · ')

// ---- Choices typed in a paragraph: "A. Proton   B. Electron ..." (letters in order) ----
function splitTypedOptions(html: string, expect: string): { before: string; parts: { letter: string; html: string }[] } | null {
  // positions of "X." / "X)" outside tags, at a word start, with X the next letter expected
  const found: { letter: string; at: number; end: number }[] = []
  let want = expect.charCodeAt(0)
  let inTag = false
  for (let i = 0; i < html.length; i++) {
    const ch = html[i]
    if (ch === '<') { inTag = true; continue }
    if (ch === '>') { inTag = false; continue }
    if (inTag || ch.charCodeAt(0) !== want) continue
    const prev = html.slice(0, i).replace(/<[^>]*>/g, '').slice(-1)
    if (prev && !/[\s ;:?.)]/.test(prev) && !/>$/.test(html.slice(0, i))) continue
    const m = /^([A-F])\s*[.)](?!\d)\s*/.exec(html.slice(i))
    if (!m) continue
    found.push({ letter: m[1], at: i, end: i + m[0].length })
    want++
    i += m[0].length - 1
  }
  if (!found.length) return null
  const parts = found.map((f, k) => ({ letter: f.letter, html: html.slice(f.end, k + 1 < found.length ? found[k + 1].at : html.length).trim() }))
  return { before: html.slice(0, found[0].at).trim(), parts }
}
const htmlText = (h: string) => {
  const d = new DOMParser().parseFromString(`<body>${h}</body>`, 'text/html')
  d.querySelectorAll('sub').forEach(s => { s.textContent = toScript(s.textContent || '', SUB) ?? s.textContent })
  d.querySelectorAll('sup').forEach(s => { s.textContent = toScript(s.textContent || '', SUP) ?? s.textContent })
  return (d.body.textContent || '').replace(/\s+/g, ' ').trim()
}
const stripNumber = (html: string) => html.replace(/^((?:\s|&nbsp;|<(?!\/?(?:sub|sup)\b)[^>]+>)*)(\d{1,3})\s*[.)]\s*/, '$1')
const TYPED_NUMBER = /^\s*(\d{1,3})\s*[.)]\s+\S/
const INNER_NUMBER = /(?:^|\s)(\d{1,3})\s*\.\s+[A-Z]/
// "37." taken out of a question's writing (the first time, outside tags)
const removeNumber = (html: string, n: number) => html.replace(new RegExp(`(^|[\\s>])${n}\\s*\\.\\s*`), '$1')
const INSTRUCTION = /^\s*instructions?\b|\bquestions?\s+\d{1,3}\s*(?:to|-|–|—|through)\s*\d{1,3}/i
// all capitals, a few words, no numbers or question mark
const isHeadingLine = (t: string) => {
  const s = t.trim()
  return s.length > 0 && s.length <= 40 && s === s.toUpperCase() && /[A-Z]{3}/.test(s) && !/[\d?]/.test(s) && !/^INSTRUCTIONS?\b/.test(s) && s.split(/\s+/).length <= 6
}

type Opt = { letter: string; html: string; text: string; hasImg: boolean }
type Q = { number: number; stem: string[]; options: Opt[]; optionsInStem: boolean; context: string[] }
type Pending = { html: string[]; options: Opt[]; text: string }

export async function parseDocxQuestions(data: ArrayBuffer): Promise<DocxImport> {
  const zip = await JSZip.loadAsync(data)
  const read = async (p: string) => (zip.file(p) ? new DOMParser().parseFromString(await zip.file(p)!.async('string'), 'application/xml') : null)
  const doc = await read('word/document.xml')
  if (!doc) throw new Error('Not a Word document')
  const relsXml = await read('word/_rels/document.xml.rels')
  const rels = new Map<string, string>()
  relsXml?.querySelectorAll('Relationship').forEach(r => rels.set(r.getAttribute('Id') || '', r.getAttribute('Target') || ''))
  const reader = new Reader(readNumbering(await read('word/numbering.xml')), rels)

  const body = doc.getElementsByTagNameNS(W, 'body')[0]
  const blocks: Block[] = []
  const collect = (el: Element) => {
    for (const c of Array.from(el.children)) {
      if (c.namespaceURI !== W) continue
      if (c.localName === 'p') blocks.push(reader.para(c))
      else if (c.localName === 'tbl') blocks.push(reader.table(c))
      else if (c.localName === 'sdt') { const content = kid(c, 'sdtContent'); if (content) collect(content) }
    }
  }
  collect(body)

  // ---- into questions ----
  const qs: Q[] = []
  let cur = null as Q | null
  let pending: Pending = { html: [], options: [], text: '' }
  const groups: { from: number; to: number; html: string[]; options: Opt[] }[] = []
  let lastNumber = 0
  const complete = (q: Q | null) => !!q && q.options.length >= 4
  const nextLetter = (q: Q) => String.fromCharCode(65 + q.options.length)

  const start = (number: number, html: string) => {
    // what came between the last question and this one goes with the questions it names, or this one
    if (pending.html.length || pending.options.length) {
      const m = /questions?\s+(\d{1,3})\s*(?:to|-|–|—|and|through)\s*(\d{1,3})/i.exec(pending.text)
      if (qs.length || m) {
        if (m) groups.push({ from: Number(m[1]), to: Number(m[2]), html: pending.html, options: pending.options })
        else groups.push({ from: number, to: number, html: pending.html, options: pending.options })
      }
    }
    pending = { html: [], options: [], text: '' }
    cur = { number, stem: html ? [html] : [], options: [], optionsInStem: false, context: [] }
    qs.push(cur)
    lastNumber = number
  }

  for (const b of blocks) {
    if (b.kind === 'p') {
      if (!b.text && !b.hasImg) continue
      const num = b.num
      // a question: Word's numbering (1. 2. ...) or a typed number
      if (num && num.ilvl === 0 && num.fmt === 'decimal' && /^\d+\.?$/.test(num.label) && !(cur && !complete(cur) && num.value <= lastNumber)) {
        start(num.value, b.html)
        continue
      }
      const typed = !num ? TYPED_NUMBER.exec(b.text) : null
      if (typed && Number(typed[1]) > lastNumber && Number(typed[1]) <= lastNumber + 5) {
        start(Number(typed[1]), stripNumber(b.html))
        continue
      }
      // the next number part-way into a text box ("of some 37. Figure 2 below shows..."), once the
      // question before is finished
      const inside = !num && (!cur || complete(cur)) ? INNER_NUMBER.exec(b.text) : null
      if (inside && Number(inside[1]) === lastNumber + 1) {
        start(lastNumber + 1, removeNumber(b.html, lastNumber + 1))
        continue
      }
      // "INSTRUCTION: ... question 46 to 50": writing for the questions after it, not for this one
      if (INSTRUCTION.test(b.text) && cur) cur = null
      // a heading or sign-off ("SECTION A:", "TO GOD BE THE GLORY") belongs to no question
      if (!num && !b.hasImg && isHeadingLine(b.text)) continue
      // a lettered choice (Word's numbering)
      const target = cur && !complete(cur) ? cur : null
      if (num && /Letter$/.test(num.fmt) && num.ilvl === 0) {
        const opt: Opt = { letter: num.label.replace(/[^A-Za-z]/g, '').toUpperCase(), html: b.html, text: b.text, hasImg: b.hasImg }
        if (target) {
          // "...? A. Atoms of ..." - the first choice typed at the end of the question, the rest numbered from B
          if (!target.options.length && opt.letter === 'B' && target.stem.length) {
            const last = target.stem[target.stem.length - 1]
            const sp = splitTypedOptions(last, 'A')
            if (sp && sp.parts.length === 1) {
              target.stem[target.stem.length - 1] = sp.before
              target.options.push({ letter: 'A', html: sp.parts[0].html, text: htmlText(sp.parts[0].html), hasImg: /<img/.test(sp.parts[0].html) })
            }
          }
          target.options.push({ ...opt, letter: nextLetter(target) })
        } else {
          pending.options.push({ ...opt, html: opt.html.replace(/^[\s–—-]+/, ''), text: opt.text.replace(/^[\s–—-]+/, '') })
          pending.text += ' ' + b.text
        }
        continue
      }
      // choices typed in the paragraph
      if (target) {
        const sp = splitTypedOptions(b.html, nextLetter(target))
        if (sp && (sp.parts.length >= 2 || (sp.parts.length === 1 && !sp.before && target.options.length))) {
          if (sp.before) target.stem.push(sp.before)
          for (const part of sp.parts) target.options.push({ letter: part.letter, html: part.html, text: htmlText(part.html), hasImg: /<img/.test(part.html) })
          continue
        }
        const label = num ? `${esc(num.label)} ` : ''
        target.stem.push(label + b.html)
        continue
      }
      pending.html.push(`<p>${num ? `${esc(num.label)} ` : ''}${b.html}</p>`)
      pending.text += ' ' + b.text
      continue
    }
    // a table
    const target = cur && !complete(cur) ? cur : null
    const opts = target ? optionRows(b) : null
    if (target && opts) {
      target.stem.push(tableHtml(b, opts.head))
      b.rows.slice(opts.head).forEach((r, i) => target.options.push({ letter: opts.letters[i], html: '', text: rowSummary(r) || opts.letters[i], hasImg: false }))
      target.optionsInStem = true
      continue
    }
    const headRows = Math.max(1, optionRows(b)?.head ?? 1)
    if (target) target.stem.push(tableHtml(b, headRows))
    else {
      pending.html.push(tableHtml(b, headRows))
      pending.text += ' ' + b.rows.map(r => r.map(c => c.text).join(' ')).join(' ')
    }
  }

  // writing shared by several questions
  for (const g of groups) {
    for (const q of qs) {
      if (q.number < g.from || q.number > g.to) continue
      q.context.push(...g.html)
      if (!q.options.length && g.options.length) {
        q.options = g.options.map((o, i) => ({ ...o, letter: String.fromCharCode(65 + i) }))
      }
    }
  }

  const questions: DocxMcq[] = qs.map(q => {
    // a choice with a picture can't be a plain-text choice: the choices are shown in the question
    // and each choice is its letter
    const pictureChoices = q.options.some(o => o.hasImg)
    const stem = q.stem.filter(s => s.trim()).map(s => (/^<(figure|table|p)\b/.test(s) ? s : `<p>${s}</p>`))
    // side by side as in Word (A. ³⁵₁₇Q   B. ¹⁸₁₇Q ...): a row of borderless cells, which every page
    // draws in one line (a picture on its own would stand on a line of its own)
    if (pictureChoices) {
      const cell = 'border:none;padding:2px 6px;vertical-align:middle'
      stem.push(`<figure class="table"><table style="border-collapse:collapse"><tbody><tr>${q.options.map(o => `<td style="${cell};text-align:right"><strong>${o.letter}.</strong></td><td style="${cell};padding-right:28px">${o.html}</td>`).join('')}</tr></tbody></table></figure>`)
    }
    const question_html = [...q.context, ...stem].join('')
    return {
      number: q.number,
      question_html,
      question_text: htmlText(question_html),
      options: q.options.map(o => ({
        option_text: pictureChoices ? o.letter : q.optionsInStem ? `${o.letter}: ${o.text}` : o.text || o.letter,
        is_correct: false
      })),
      marks: 1,
      multiple: false
    }
  })

  // the pictures the questions use
  const media = new Map<string, Blob>()
  const used = new Set<string>()
  for (const q of questions) for (const m of q.question_html.matchAll(/docx-media:([^"]+)/g)) used.add(m[1])
  for (const p of used) {
    const f = zip.file(p)
    if (!f) continue
    const ext = (p.split('.').pop() || 'png').toLowerCase()
    media.set(p, new Blob([await f.async('arraybuffer')], { type: ext === 'jpg' || ext === 'jpeg' ? 'image/jpeg' : `image/${ext}` }))
  }
  return { questions, media }
}
