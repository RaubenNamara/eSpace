// Ordering for the eNotes/eLibrary bookcases: newest books first on each shelf (eNotes: in
// syllabus order, see compareTopics), and the shelves
// holding the most recently added books first - so empty subject shelves sink to the end instead
// of leaving gaps between full ones.

type Dated = { published_at?: string | null; created_at?: string | null }

export const addedAt = (item: Dated): number =>
  new Date(item.published_at || item.created_at || 0).getTime() || 0

/**
 * Sorts each shelf's items (newest first, or by `compare` - eNotes use compareTopics), then the
 * shelves by their newest item (empty last).
 */
export function orderShelves<G extends { name: string }, T extends Dated>(
  groups: G[],
  itemsOf: (group: G) => T[],
  compare: (a: T, b: T) => number = (a, b) => addedAt(b) - addedAt(a)
): G[] {
  groups.forEach(group => itemsOf(group).sort(compare))
  const latest = (group: G) => {
    const items = itemsOf(group)
    return items.length ? Math.max(...items.map(addedAt)) : -1
  }
  return groups.sort((a, b) => latest(b) - latest(a) || a.name.localeCompare(b.name))
}

/** Added in the last `days` days - marked NEW on the shelf */
export const NEW_FOR_DAYS = 7
export const isRecent = (item: Dated, days = NEW_FOR_DAYS): boolean =>
  addedAt(item) > Date.now() - days * 24 * 60 * 60 * 1000

// eNotes on a shelf, left to right: the teacher's own order (Arrange) first, then the syllabus -
// the curriculum topic each eNote covers (backend Utils/ENoteShelf.php) - then oldest first.
type Shelved = Dated & { shelf_order?: number | string | null; curriculum_rank?: number | string | null; title?: string }
const num = (v: number | string | null | undefined): number | null => (v === null || v === undefined || v === '' ? null : Number(v))
const nullsLast = (a: number | null, b: number | null) => (a === null ? (b === null ? 0 : 1) : b === null ? -1 : a - b)
export function compareTopics(a: Shelved, b: Shelved): number {
  return nullsLast(num(a.shelf_order), num(b.shelf_order))
    || nullsLast(num(a.curriculum_rank), num(b.curriculum_rank))
    || new Date(a.created_at || a.published_at || 0).getTime() - new Date(b.created_at || b.published_at || 0).getTime()
    || String(a.title || '').localeCompare(String(b.title || ''), undefined, { numeric: true })
}
