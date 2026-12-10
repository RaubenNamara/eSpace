// eNote pages that behave like Word's: when a teacher's writing runs past the end of a page, the rest
// carries on at the top of the next page; when room appears, writing from a page that carried on
// (a continuation, flows_on) comes back. These helpers find where a page ends and split or join a
// page's HTML there - the builder (ENoteBuilder.vue) decides what moves where.
//
// A page is measured as it is drawn: the open page in the editor itself, any other page in a hidden
// copy of the reader's page (the same sheet, type and spacing - see assets/enote-sheet.css).
import { ENOTE_PAGE_W, ENOTE_PAGE_H, ENOTE_PAGE_PAD_BOTTOM } from './enotePage'

/** The part of a paragraph or list carried on from the page before (joins up with it again) */
export const CONT_CLASS = 'enote-cont'

/** Where writing must stop on a sheet (.enote-page-inner.enote-sheet), in the viewport's pixels:
 *  above the strip at the foot of the page and the running footer */
export function pageLimitY(sheet: HTMLElement): number {
  const r = sheet.getBoundingClientRect()
  const zoom = r.width / ENOTE_PAGE_W || 1
  let below = 0
  sheet.querySelectorAll<HTMLElement>(':scope > .enote-page-footer, :scope > .enote-page-extra').forEach(el => {
    below += el.getBoundingClientRect().height / zoom
  })
  return r.top + (ENOTE_PAGE_H - below - ENOTE_PAGE_PAD_BOTTOM) * zoom
}

// ---- A block's "units": each character, a line break, an inline picture ----
export interface Boundary { node: Node; offset: number; space: boolean }

export function boundaries(el: Element): Boundary[] {
  const out: Boundary[] = []
  const walker = el.ownerDocument.createTreeWalker(el, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT)
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    if (n.nodeType === Node.TEXT_NODE) {
      const t = (n as Text).data
      for (let i = 0; i < t.length; i++) {
        if (t[i] === '⁠') continue
        out.push({ node: n, offset: i + 1, space: /\s/.test(t[i]) })
      }
    } else {
      const e = n as Element
      if ((e.tagName === 'BR' && !e.hasAttribute('data-cke-filler')) || e.tagName === 'IMG') {
        const parent = e.parentNode!
        out.push({ node: parent, offset: Array.prototype.indexOf.call(parent.childNodes, e) + 1, space: e.tagName === 'BR' })
      }
    }
  }
  return out
}

/** How far down the block's first k units reach (the bottom of the line the k-th unit is on) */
function bottomOf(el: Element, bs: Boundary[], k: number): number {
  if (k <= 0) return -Infinity
  const r = el.ownerDocument.createRange()
  r.setStart(el, 0)
  r.setEnd(bs[k - 1].node, bs[k - 1].offset)
  let bottom = -Infinity
  for (const rc of Array.from(r.getClientRects())) {
    if (rc.width > 0 || rc.height > 0) bottom = Math.max(bottom, rc.bottom)
  }
  return bottom
}

/** How many of the block's units fit above `limit` (0: not even its first line) */
function unitsThatFit(el: Element, bs: Boundary[], limit: number): number {
  let lo = 0
  let hi = bs.length
  while (lo < hi) {
    const mid = (lo + hi + 1) >> 1
    if (bottomOf(el, bs, mid) <= limit + 0.5) lo = mid
    else hi = mid - 1
  }
  return lo
}

/**
 * Where to break a paragraph of which `k` units fit: between words (the space itself is dropped,
 * like a line end), or inside a word too long to break anywhere else. `cut` units stay on this
 * page; the next page's part starts at unit `move`.
 */
function textCut(bs: Boundary[], k: number): { cut: number; move: number } | null {
  if (k <= 0 || k >= bs.length) return null
  for (let m = k; m >= 1; m--) {
    if (bs[m - 1].space) {
      const cut = m - 1
      if (cut < 1 || m >= bs.length) return null
      return { cut, move: m }
    }
  }
  return { cut: k, move: k }
}

export type Split =
  /** inside paragraph i: `cut` units stay, the rest (from unit `move`) goes; `units` = its length */
  | { i: number; kind: 'text'; cut: number; move: number; units: number }
  /** list i, before its item `item` */
  | { i: number; kind: 'item'; item: number }
  /** table i (a figure.table, or a bare table), before its row `row` (never inside its header rows);
   *  with its columns' widths as drawn (TableSize), so both parts are drawn as one table */
  | ({ i: number; kind: 'row'; row: number } & Partial<TableSize>)
  /** block i and everything after it */
  | { i: number; kind: 'block' }
  /** the page's first block is taller than a whole page: nothing can move */
  | { i: number; kind: 'stuck' }

/** A table's size as drawn: each column's share of the table (%), and the table's share of the page's
 *  writing width (%). Written into both parts of a table split across pages, so the part carried on
 *  has the same columns and width as the first part - one table, as in Word. */
export type TableSize = { cols: number[]; width: number }

/** The size of a drawn table block (a figure.table or a bare table) - null when it can't be told */
export function measureTable(el: Element): TableSize | null {
  const table = tableOf(el)
  const area = el.parentElement?.getBoundingClientRect().width || 0
  const box = el.getBoundingClientRect().width
  if (!table || !area || !box) return null
  // each column's width, from a cell spanning just that column (rowspans and colspans counted)
  const widths: number[] = []
  const taken: boolean[][] = []
  Array.from(table.rows).forEach((row, r) => {
    let c = 0
    for (const cell of Array.from(row.cells)) {
      while (taken[r]?.[c]) c++
      const cs = Math.max(1, cell.colSpan || 1)
      const rs = Math.max(1, cell.rowSpan || 1)
      for (let dr = 0; dr < rs; dr++) for (let dc = 0; dc < cs; dc++) (taken[r + dr] ||= [])[c + dc] = true
      if (cs === 1 && widths[c] === undefined) widths[c] = cell.getBoundingClientRect().width
      c += cs
    }
  })
  const n = Math.max(0, ...taken.map(t => t.length))
  if (!n || widths.length !== n || widths.some(w => !(w > 0))) return null
  const sum = widths.reduce((a, b) => a + b, 0)
  const round = (v: number) => Math.round(v * 100) / 100
  return { cols: widths.map(w => round((w / sum) * 100)), width: Math.min(100, round((box / area) * 100)) }
}

/** Gives a table block (in an inert document) the size `m`, unless its columns are sized already */
function freezeTable(block: Element, m: TableSize): void {
  const table = tableOf(block)
  if (!table || table.querySelector(':scope > colgroup')) return
  const doc = table.ownerDocument
  const group = doc.createElement('colgroup')
  for (const c of m.cols) {
    const col = doc.createElement('col')
    col.setAttribute('style', `width:${c}%;`)
    group.appendChild(col)
  }
  table.insertBefore(group, table.firstChild)
  table.classList.add('ck-table-resized')
  const holder = block as HTMLElement
  if (!/(^|;)\s*width\s*:/.test(holder.getAttribute('style') || '')) {
    holder.setAttribute('style', `${holder.getAttribute('style') || ''}width:${m.width}%;`)
  }
}

/** A table already split across two pages (its second part marked as carried on) given the size of
 *  its first part as drawn, in both pages' HTML - for tables split before parts kept their size */
export function freezeSplitTable(prevHtml: string, nextHtml: string, m: TableSize): [string, string] | null {
  const A = parseBlocks(prevHtml)
  const B = parseBlocks(nextHtml)
  const last = A.blocks[A.blocks.length - 1]
  const first = B.blocks[0]
  if (!last || !first || !first.classList.contains(CONT_CLASS) || !tableOf(last) || !tableOf(first)) return null
  if (tableOf(first)!.querySelector(':scope > colgroup')) return null
  freezeTable(last, m)
  freezeTable(first, m)
  return [outer(A.blocks), outer(B.blocks)]
}

const isHeading = (el: Element) => /^H[1-6]$/.test(el.tagName)
/** The table a block is (a bare table) or holds (CKEditor's figure.table) */
export const tableOf = (el: Element): HTMLTableElement | null =>
  (el.tagName === 'TABLE' ? el : el.tagName === 'FIGURE' && el.classList.contains('table') ? el.querySelector('table') : null) as HTMLTableElement | null
// Two blocks that are one paragraph, list or table split across pages
const canJoin = (last: Element | undefined, first: Element | undefined): boolean =>
  !!last && !!first && first.classList.contains(CONT_CLASS) &&
  ((last.tagName === first.tagName && ['P', 'UL', 'OL'].includes(first.tagName)) || (!!tableOf(last) && !!tableOf(first)))
// A block's foot - a picture's or table's caption included (a table caption is drawn outside the
// table's own box)
const blockBottom = (el: Element): number => {
  let bottom = el.getBoundingClientRect().bottom
  el.querySelectorAll(':scope > figcaption, :scope > table > caption').forEach(c => { bottom = Math.max(bottom, c.getBoundingClientRect().bottom) })
  return bottom
}

/** Where a page's blocks (in reading order) pass `limit` - null when they all fit */
export function findSplit(blocks: Element[], limit: number): Split | null {
  for (let i = 0; i < blocks.length; i++) {
    const el = blocks[i]
    const r = el.getBoundingClientRect()
    if (r.width === 0 && r.height === 0) continue
    if (blockBottom(el) <= limit + 0.5) continue
    if (el.tagName === 'P') {
      const bs = boundaries(el)
      const c = textCut(bs, unitsThatFit(el, bs, limit))
      if (c) return { i, kind: 'text', ...c, units: bs.length }
    } else if (el.tagName === 'UL' || el.tagName === 'OL') {
      const items = Array.from(el.children).filter(c => c.tagName === 'LI')
      const j = items.findIndex(li => li.getBoundingClientRect().bottom > limit + 0.5)
      if (j > 0) return { i, kind: 'item', item: j }
    } else if (tableOf(el)) {
      // a table breaks between rows, as in Word (its header rows stay with its first part)
      const table = tableOf(el)!
      const rows = Array.from(table.rows)
      const head = table.tHead ? table.tHead.rows.length : 0
      const j = rows.findIndex(row => row.getBoundingClientRect().bottom > limit + 0.5)
      if (j > head) return { i, kind: 'row', row: j, ...(measureTable(el) ?? {}) }
    }
    // the whole block goes on - with the heading just above it, so a heading never ends a page
    let s = i
    while (s > 0 && isHeading(blocks[s - 1])) s--
    if (s === 0) s = i
    return s === 0 ? { i: 0, kind: 'stuck' } : { i: s, kind: 'block' }
  }
  return null
}

// ---- A page's HTML as blocks (an inert document: nothing in it loads or runs) ----
function parseBlocks(html: string): { doc: Document; blocks: Element[] } {
  const doc = new DOMParser().parseFromString(`<!doctype html><body>${html || ''}</body>`, 'text/html')
  return { doc, blocks: Array.from(doc.body.children) }
}
const outer = (els: Element[]) => els.map(e => e.outerHTML).join('')
export const blockCount = (html: string) => parseBlocks(html).blocks.length

const dropClass = (el: Element, cls: string) => {
  el.classList.remove(cls)
  if (!el.classList.length) el.removeAttribute('class')
}

/** A page's HTML split at `s` (found on the page as drawn): what stays, and what goes on */
export function splitHtml(html: string, s: Split): [string, string] | null {
  const { doc, blocks } = parseBlocks(html)
  if (s.kind === 'stuck' || s.i >= blocks.length) return null
  if (s.kind === 'block') return [outer(blocks.slice(0, s.i)), outer(blocks.slice(s.i))]
  const el = blocks[s.i]
  if (s.kind === 'row') {
    const table = tableOf(el)
    const rows = table ? Array.from(table.rows) : []
    if (!table || s.row <= 0 || s.row >= rows.length) return [outer(blocks.slice(0, s.i)), outer(blocks.slice(s.i))]
    // both parts keep the columns and width the table has as drawn (copied to the part that goes on)
    if (s.cols && s.width) freezeTable(el, { cols: s.cols, width: s.width })
    const tableCopy = table.cloneNode(false) as Element
    const cols = table.querySelector(':scope > colgroup')
    if (cols) tableCopy.appendChild(cols.cloneNode(true))
    const body = doc.createElement('tbody')
    rows.slice(s.row).forEach(row => body.appendChild(row))
    tableCopy.appendChild(body)
    table.querySelectorAll(':scope > tbody').forEach(b => { if (!b.children.length) b.remove() })
    let second: Element = tableCopy
    if (el !== table) {
      second = el.cloneNode(false) as Element
      second.appendChild(tableCopy)
    }
    second.classList.add(CONT_CLASS)
    return [outer([...blocks.slice(0, s.i), el]), outer([second, ...blocks.slice(s.i + 1)])]
  }
  if (s.kind === 'item') {
    const items = Array.from(el.children).filter(c => c.tagName === 'LI')
    if (s.item <= 0 || s.item >= items.length) return [outer(blocks.slice(0, s.i)), outer(blocks.slice(s.i))]
    const first = el.cloneNode(false) as Element
    const second = el.cloneNode(false) as Element
    items.forEach((li, j) => (j < s.item ? first : second).appendChild(li))
    second.classList.add(CONT_CLASS)
    if (el.tagName === 'OL') second.setAttribute('start', String((parseInt(el.getAttribute('start') || '1', 10) || 1) + s.item))
    return [outer([...blocks.slice(0, s.i), first]), outer([second, ...blocks.slice(s.i + 1)])]
  }
  // text: the same paragraph in the page's own HTML must have the same units as the one measured
  const bs = boundaries(el)
  if (el.tagName !== 'P' || bs.length !== s.units) return [outer(blocks.slice(0, s.i)), outer(blocks.slice(s.i))]
  const keep = doc.createRange()
  keep.setStart(el, 0)
  keep.setEnd(bs[s.cut - 1].node, bs[s.cut - 1].offset)
  const go = doc.createRange()
  go.setStart(bs[s.move - 1].node, bs[s.move - 1].offset)
  go.setEnd(el, el.childNodes.length)
  const first = el.cloneNode(false) as Element
  first.appendChild(keep.cloneContents())
  const second = el.cloneNode(false) as Element
  second.appendChild(go.cloneContents())
  second.classList.add(CONT_CLASS)
  return [outer([...blocks.slice(0, s.i), first]), outer([second, ...blocks.slice(s.i + 1)])]
}

/** `b` carried on after `a`: a paragraph or list split between them joins up again */
export function joinFlow(a: string, b: string): string {
  const A = parseBlocks(a)
  const B = parseBlocks(b)
  const first = B.blocks[0]
  const last = A.blocks[A.blocks.length - 1]
  if (first?.classList.contains(CONT_CLASS)) {
    const joins = canJoin(last, first)
    dropClass(first, CONT_CLASS)
    if (joins && tableOf(first)) {
      // the rows carried on go back into the table they came from
      const into = tableOf(last)!
      let body = into.querySelector(':scope > tbody:last-of-type')
      if (!body) body = into.appendChild(A.doc.createElement('tbody'))
      for (const row of Array.from(tableOf(first)!.rows)) {
        if (row.parentElement?.tagName === 'THEAD') continue
        body.appendChild(A.doc.importNode(row, true))
      }
      B.blocks.shift()
    } else if (joins) {
      if (first.tagName === 'P' && last.textContent && !/\s$/.test(last.textContent) && first.textContent && !/^\s/.test(first.textContent)) {
        last.appendChild(A.doc.createTextNode(' '))
      }
      for (const child of Array.from(first.childNodes)) last.appendChild(A.doc.importNode(child, true))
      B.blocks.shift()
    }
  }
  return outer(A.blocks) + outer(B.blocks)
}

/** Whether a page has anything on it (writing, a picture, a table, a video...) */
export function hasContent(html: string): boolean {
  const { doc } = parseBlocks(html)
  return !!(doc.body.textContent || '').trim() || !!doc.body.querySelector('img,video,iframe,oembed,table,hr')
}

/** The part that goes on to the next page: a split paragraph or list is marked as carried on */
export function markContinued(html: string, kind: 'text' | 'item' | 'row' | null, olStart = 1): string {
  const { blocks } = parseBlocks(html)
  const first = blocks[0]
  if (first && kind === 'text' && first.tagName === 'P') first.classList.add(CONT_CLASS)
  if (first && kind === 'row' && tableOf(first)) first.classList.add(CONT_CLASS)
  if (first && kind === 'item' && (first.tagName === 'UL' || first.tagName === 'OL')) {
    first.classList.add(CONT_CLASS)
    if (first.tagName === 'OL' && olStart > 1) first.setAttribute('start', String(olStart))
  }
  return outer(blocks)
}

/** Writing that comes back to the page before: its "carried on" mark taken off, and whether it
 *  starts with the rest of a paragraph that joins the page's last one */
export function takeContinued(html: string): { html: string; joinsParagraph: boolean; joinsTable: boolean; firstText: string } {
  const { blocks } = parseBlocks(html)
  const first = blocks[0]
  const cont = !!first && first.classList.contains(CONT_CLASS)
  if (cont) dropClass(first, CONT_CLASS)
  return { html: outer(blocks), joinsParagraph: cont && first.tagName === 'P', joinsTable: cont && !!tableOf(first), firstText: first?.textContent || '' }
}

const needsSpace = (last: Element, first: Element) =>
  !!last.textContent && !/\s$/.test(last.textContent) && !!first.textContent && !/^\s/.test(first.textContent)

/**
 * A split found on a page followed by the page that carries on from it (joinFlow(cur, next)),
 * as a split of `next` alone: 'all' (all of it fits), 'none' (nothing of it fits, or the page
 * itself does not), or where in `next` the part that fits ends.
 */
export function mapSplitToNext(cur: string, next: string, s: Split | null): Split | 'all' | 'none' {
  if (!s) return 'all'
  if (s.kind === 'stuck') return 'none'
  const C = parseBlocks(cur).blocks
  const N = parseBlocks(next).blocks
  const last = C[C.length - 1]
  const first = N[0]
  const merged = canJoin(last, first)
  const n = C.length
  if (merged && s.i === n - 1) {
    if (s.kind === 'row' && tableOf(last)) {
      const row = s.row - tableOf(last)!.rows.length
      return row < 1 ? 'none' : { i: 0, kind: 'row', row }
    }
    if (s.kind === 'text' && first.tagName === 'P') {
      const shift = boundaries(last).length + (needsSpace(last, first) ? 1 : 0)
      const cut = s.cut - shift
      const move = s.move - shift
      if (cut < 1 || move < 1) return 'none'
      return { i: 0, kind: 'text', cut, move, units: boundaries(first).length }
    }
    if (s.kind === 'item') {
      const item = s.item - Array.from(last.children).filter(c => c.tagName === 'LI').length
      return item < 1 ? 'none' : { i: 0, kind: 'item', item }
    }
    return 'none'
  }
  if (s.i < n) return 'none'
  const j = s.i - n + (merged ? 1 : 0)
  if (j <= 0 && s.kind === 'block') return 'none'
  return { ...s, i: j }
}
