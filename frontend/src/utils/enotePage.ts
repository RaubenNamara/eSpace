// One eNote book page, the same for the teacher writing it and everyone reading it - see the top of
// assets/enote-sheet.css (--enote-page-w / --enote-page-h there must match these).
export const ENOTE_PAGE_W = 660
export const ENOTE_PAGE_H = 934
// The sheet's own padding at the foot of the page (.enote-sheet .enote-fit): writing stops above it
export const ENOTE_PAGE_PAD_BOTTOM = 16
// The reader scales a page up to fill the screen, up to this (a 27" monitor), then draws it with
// wider margins rather than ever bigger writing
export const ENOTE_MAX_READER_ZOOM = 1.8

// A learning outcome as typed, without a stray full stop, dash or bullet in front (". use a word
// processor" -> "use a word processor"); empty ones are dropped
export const cleanOutcomes = (outcomes: unknown): string[] =>
  (Array.isArray(outcomes) ? outcomes : [])
    .map(o => String(o ?? '').replace(/^[\s.,;:\-–—•·*]+/, '').trim())
    .filter(Boolean)

// Untitled pages carry a placeholder title ("Page", "New page", "Page (Copy)") that is not shown
const GENERIC_PAGE_TITLES = ['page', 'new page']
export const hasMeaningfulPageTitle = (title: string | null | undefined): boolean => {
  if (!title) return false
  const normalized = title.trim().toLowerCase().replace(/\s*\(copy\)$/, '')
  return !GENERIC_PAGE_TITLES.includes(normalized)
}
