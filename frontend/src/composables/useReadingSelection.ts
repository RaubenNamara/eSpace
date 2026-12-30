import { onBeforeUnmount, onMounted, shallowRef } from 'vue'

/**
 * Follows the words a reader selects on a page (eNotes, eLibrary), with a mouse, a finger or the
 * keyboard, for the little box that offers to explain or highlight them (SelectionAiPopup).
 *
 * `selectionchange` is what a phone reports: a long press selects a word without any mouse event.
 * It fires many times while the ends are being dragged, so the box waits until it settles, and
 * while a mouse button is still down.
 */
export interface ReadingSelection {
  /** which page (whatever pageOf() gave) */
  page: number
  text: string
  range: Range
  /** where the words are on the screen */
  rect: DOMRect
}

const SETTLE_MS = 250

export function useReadingSelection(options: {
  /** the page the words are on and the element holding its text, or null when it isn't a page */
  pageOf: (node: Node) => { page: number; el: HTMLElement } | null
  enabled?: () => boolean
}) {
  const selected = shallowRef<ReadingSelection | null>(null)
  let timer = 0
  let pressing = false

  function read() {
    timer = 0
    if (pressing || options.enabled?.() === false) return
    const selection = window.getSelection()
    if (!selection || selection.isCollapsed || !selection.rangeCount) {
      selected.value = null
      return
    }
    const range = selection.getRangeAt(0).cloneRange()
    const start = options.pageOf(range.startContainer)
    const end = options.pageOf(range.endContainer)
    const home = start ?? end
    if (!home) {
      selected.value = null
      return
    }
    // A triple click, or a drag past the last line, ends outside the page: keep the part on it
    let text = selection.toString()
    if (!start || !end || start.el !== end.el) {
      if (start) range.setEnd(home.el, home.el.childNodes.length)
      else range.setStart(home.el, 0)
      text = range.toString()
    }
    text = text.trim()
    const rect = range.getBoundingClientRect()
    if (!text || (!rect.width && !rect.height)) {
      selected.value = null
      return
    }
    selected.value = { page: home.page, text, range, rect }
  }
  const readSoon = (wait = SETTLE_MS) => {
    clearTimeout(timer)
    timer = window.setTimeout(read, wait)
  }

  const onChange = () => readSoon()
  const onDown = (e: PointerEvent) => { if (e.pointerType === 'mouse') pressing = true }
  const onUp = () => { pressing = false; readSoon(30) }
  // The page scrolled under the box: it moves with the words
  const onScroll = () => {
    const s = selected.value
    if (s) selected.value = { ...s, rect: s.range.getBoundingClientRect() }
  }

  function clear() {
    clearTimeout(timer)
    selected.value = null
    window.getSelection()?.removeAllRanges()
  }

  onMounted(() => {
    document.addEventListener('selectionchange', onChange)
    window.addEventListener('pointerdown', onDown, true)
    window.addEventListener('pointerup', onUp, true)
    window.addEventListener('pointercancel', onUp, true)
    window.addEventListener('scroll', onScroll, true)
    window.addEventListener('resize', onScroll)
  })
  onBeforeUnmount(() => {
    clearTimeout(timer)
    document.removeEventListener('selectionchange', onChange)
    window.removeEventListener('pointerdown', onDown, true)
    window.removeEventListener('pointerup', onUp, true)
    window.removeEventListener('pointercancel', onUp, true)
    window.removeEventListener('scroll', onScroll, true)
    window.removeEventListener('resize', onScroll)
  })

  return { selected, clear }
}

/** The words around a selection on its page, sent with it so the AI explains the sense used there */
export function textAround(pageText: string, selection: string, reach = 1500): string {
  const full = pageText.replace(/\s+/g, ' ')
  const at = Math.max(0, full.indexOf(selection.slice(0, 60)))
  return full.slice(Math.max(0, at - reach), at + selection.length + reach)
}

/** One to three words: a term to define rather than a statement to explain */
export const isTerm = (text: string) => text.length <= 40 && text.trim().split(/\s+/).length <= 3
