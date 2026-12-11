// A Simulation Studio simulation placed on an eNote page sits in the page's writing as
//   <figure class="media"><oembed url="/tusome-sim/{placementId}?h=380&amp;w=100&amp;t=Title"></oembed></figure>
// (a relative url: the cleaners on both sides keep it, CKEditor's media embed and Position menu
// work on it). Wherever the page is drawn the figure becomes a box of exactly h px - the editor's
// preview, the builder's other sheets and measuring copy, and the reader's live player - so the
// page flows the same everywhere.

// zoom: how big the simulation's parts are drawn in its box, % (100 = fitted); set by the teacher on the page
export interface SimEmbed { id: number; height: number; width: number; title: string; zoom?: number }

// CKEditor's media embed writes "https://" before an address without one: url="https:///tusome-sim/5.."
// is read as /tusome-sim/5.. (the server writes it back so when the page is saved)
const URL_RE = /^(?:https?:\/\/)?\/tusome-sim\/(\d+)(?:\?(.*))?$/

export function parseSimUrl(url: string): SimEmbed | null {
  const m = URL_RE.exec((url || '').trim().replace(/&amp;/g, '&'))
  if (!m) return null
  const q = new URLSearchParams(m[2] || '')
  const clamp = (v: number, lo: number, hi: number, d: number) => (Number.isFinite(v) && v > 0 ? Math.max(lo, Math.min(hi, Math.round(v))) : d)
  let title = ''
  try { title = q.get('t') || '' } catch { title = '' }
  const e: SimEmbed = {
    id: Number(m[1]),
    height: clamp(Number(q.get('h')), 120, 900, 380),
    width: clamp(Number(q.get('w')), 30, 100, 100),
    title: title.slice(0, 60)
  }
  if (q.has('z')) e.zoom = clamp(Number(q.get('z')), 50, 200, 100)
  return e
}

export function simUrl(e: SimEmbed): string {
  const z = e.zoom && e.zoom !== 100 ? `&z=${Math.round(e.zoom)}` : ''
  return `/tusome-sim/${e.id}?h=${e.height}&w=${e.width}&t=${encodeURIComponent(e.title.slice(0, 60))}${z}`
}

export function simFigureHtml(e: SimEmbed): string {
  return `<figure class="media"><oembed url="${simUrl(e).replace(/&/g, '&amp;')}"></oembed></figure>`
}

const esc = (s: string) => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string))

const ICON = '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><rect x="2.5" y="4" width="19" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 4v4" stroke="currentColor" stroke-width="1.6"/><path d="M12 8l3.5 4.5" stroke="currentColor" stroke-width="1.4"/><circle cx="15.8" cy="13" r="2" fill="currentColor"/><path d="M8 20.5h8" stroke="currentColor" stroke-width="1.6"/></svg>'

function box(e: SimEmbed, extraClass: string, inner: string, attrs = ''): string {
  return `<div class="tusome-sim-box ${extraClass}" data-sim-id="${e.id}" data-w="${e.width}" data-h="${e.height}" data-title="${esc(e.title)}" data-zoom="${e.zoom || 100}"${attrs} style="height:${e.height}px;width:${e.width}%">${inner}</div>`
}

function placeholderInner(e: SimEmbed, note: string): string {
  return `<div class="tusome-sim-ph">${ICON}<strong>${esc(e.title || 'Simulation')}</strong><span>${esc(note)}</span></div>`
}

/** inside CKEditor (the media provider's preview) */
export function simEditorPreview(url: string): string {
  const e = parseSimUrl(url)
  if (!e) return ''
  return box(e, 'tusome-sim-editor', placeholderInner(e, `Interactive simulation · ${e.height}px high · students can use it here`))
}

const FIGURE_RE = /<figure\b([^>]*)>\s*<oembed\b[^>]*\burl="((?:https?:\/\/)?\/tusome-sim\/[^"]*)"[^>]*>\s*<\/oembed>\s*<\/figure>/gi

export function hasSimEmbeds(html: string): boolean {
  return !!html && html.includes('/tusome-sim/')
}

/** placement ids in a page's writing, in order */
export function simIdsIn(html: string): number[] {
  const out: number[] = []
  if (!hasSimEmbeds(html)) return out
  for (const m of html.matchAll(/\burl="(?:https?:\/\/)?\/tusome-sim\/(\d+)/gi)) {
    const id = Number(m[1])
    if (!out.includes(id)) out.push(id)
  }
  return out
}

/** the builder's sheets that are not being edited, and its measuring copy: a still box */
export function simStaticHtml(html: string): string {
  if (!hasSimEmbeds(html)) return html
  return html.replace(FIGURE_RE, (all, attrs: string, url: string) => {
    const e = parseSimUrl(url)
    if (!e) return all
    return `<figure${attrs}>${box(e, 'tusome-sim-static', placeholderInner(e, 'Interactive simulation'))}</figure>`
  })
}

/** the reader: a slot the live player is mounted into when the page is reached (simulation/mount.ts) */
export function simSlotHtml(html: string, pageId: number | string | null | undefined): string {
  if (!hasSimEmbeds(html)) return html
  return html.replace(FIGURE_RE, (all, attrs: string, url: string) => {
    const e = parseSimUrl(url)
    if (!e) return all
    const inner = placeholderInner(e, 'Loading the simulation...')
    return `<figure${attrs}>${box(e, 'tusome-sim-slot', inner, ` data-page-id="${esc(String(pageId ?? ''))}"`)}</figure>`
  })
}

/** the figure's url changed (size, title, zoom), the rest of it kept, and its place and Position classes */
export function updateSimInHtml(html: string, id: number, change: Partial<Omit<SimEmbed, 'id'>>): string {
  const re = new RegExp(`(\\burl=")((?:https?:\\/\\/)?\\/tusome-sim\\/${id}(?:\\?[^"]*)?)"`, 'g')
  return html.replace(re, (all, pre: string, url: string) => {
    const was = parseSimUrl(url)
    if (!was) return all
    return `${pre}${simUrl({ ...was, ...change, id }).replace(/&/g, '&amp;')}"`
  })
}

/** the figure's url with a new size (keeps its zoom, place and Position classes) */
export function resizeSimInHtml(html: string, id: number, height: number, width: number, title: string): string {
  return updateSimInHtml(html, id, { height, width, title })
}

export function removeSimFromHtml(html: string, id: number): string {
  return html.replace(FIGURE_RE, (all, _attrs: string, url: string) => (parseSimUrl(url)?.id === id ? '' : all))
}
