import { computed, nextTick, ref, watch, type Ref } from 'vue'

export const MIN_ZOOM = 1
export const MAX_ZOOM = 2.5
const ZOOM_STEP = 0.25

/**
 * Zoom for the book readers (eLibrary and eNotes). page-flip has no zoom of its own, so the reader
 * scales the whole book with a CSS transform inside a box that scrolls.
 *
 * The transform must start from the top LEFT: a box can't be scrolled to the left of its start, so
 * a book scaled from its middle had its left edge pushed where nobody could reach it.
 *
 * @param scroller the box the book scrolls in
 * @param page     changes when the reader turns to another page: that page is shown from its top
 */
export function useBookZoom(scroller: Ref<HTMLElement | null>, page: () => unknown) {
  const zoomLevel = ref(MIN_ZOOM)
  const isZoomed = computed(() => zoomLevel.value > MIN_ZOOM)
  const setZoom = (z: number) => { zoomLevel.value = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, Math.round(z * 100) / 100)) }
  const zoomIn = () => setZoom(zoomLevel.value + ZOOM_STEP)
  const zoomOut = () => setZoom(zoomLevel.value - ZOOM_STEP)
  const resetZoom = () => setZoom(MIN_ZOOM)

  // What is in the middle of the screen stays in the middle
  watch(zoomLevel, async (now, before) => {
    const el = scroller.value
    if (!el) return
    const x = (el.scrollLeft + el.clientWidth / 2) / before
    const y = (el.scrollTop + el.clientHeight / 2) / before
    await nextTick()
    // Chromium can keep the scroll size of the zoom before (the far edge then can't be reached):
    // changing the overflow for a moment makes it measure again, and keeps the scroll positions
    el.style.overflow = 'hidden'
    void el.scrollWidth
    el.style.overflow = ''
    void el.scrollWidth
    el.scrollLeft = x * now - el.clientWidth / 2
    el.scrollTop = y * now - el.clientHeight / 2
  })

  watch(page, () => {
    if (isZoomed.value) scroller.value?.scrollTo({ left: 0, top: 0 })
  })

  /** + - 0 on the keyboard; true when the key was one of them */
  const zoomKey = (e: KeyboardEvent): boolean => {
    if (e.ctrlKey || e.metaKey || e.altKey) return false
    // typing a note in the book is not zooming
    if ((e.target as HTMLElement | null)?.closest?.('input, textarea, select, [contenteditable="true"]')) return false
    if (e.key === '+' || e.key === '=') zoomIn()
    else if (e.key === '-') zoomOut()
    else if (e.key === '0') resetZoom()
    else return false
    return true
  }

  return { zoomLevel, isZoomed, zoomIn, zoomOut, resetZoom, zoomKey }
}
