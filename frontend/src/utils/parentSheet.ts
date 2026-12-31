/**
 * Reading a school's own list of parents' contacts: which column is which, whatever it is called,
 * and the message a parent gets on WhatsApp. (What each row does is decided by the server,
 * Services\ParentImport.)
 */
export type ParentField = 'admission_number' | 'student_name' | 'guardian_name' | 'relationship' | 'phone' | 'email'
export type ParentSheetRow = { row: number } & Partial<Record<ParentField, string>>

const words = (v: unknown) => String(v ?? '').toLowerCase().replace(/[^a-z]+/g, ' ').trim()

/** Which field a column heading means, or null */
export const parentField = (heading: unknown): ParentField | null => {
  const h = words(heading)
  if (!h) return null
  if (/\be ?mail\b/.test(h)) return 'email'
  const adult = /\b(parents?|guardians?|father|mother|next of kin)\b/.test(h)
  if (/\b(phone|telephone|tel|mobile|contacts?|whats ?app|cell)\b/.test(h)) return 'phone'
  if (adult && /\b(no|number|numbers)\b/.test(h)) return 'phone'
  if (/\brelation(ship)?\b/.test(h)) return 'relationship'
  if (adult) return 'guardian_name'
  if (/\b(admission|adm|admn|reg|registration)\b/.test(h) || /\b(student|learner|pupil) (no|number|id)\b/.test(h)) return 'admission_number'
  if (/\b(student|learner|pupil)s?\b/.test(h) || h === 'name' || h === 'names' || h === 'full name') return 'student_name'
  return null
}

/**
 * The rows of a sheet (each an array of cells). The headings may be below a title, and a list may
 * have two phone columns: the second is kept after the first, for when the first isn't a number.
 * Null when no row has an admission number heading and a phone or email heading.
 */
export const readParentSheet = (cells: unknown[][]): ParentSheetRow[] | null => {
  let head = -1
  let fields: (ParentField | null)[] = []
  for (let i = 0; i < Math.min(cells.length, 15); i++) {
    const f = Array.from(cells[i] ?? [], parentField)
    if (f.includes('admission_number') && (f.includes('phone') || f.includes('email'))) { head = i; fields = f; break }
  }
  if (head < 0) return null
  const rows: ParentSheetRow[] = []
  cells.slice(head + 1).forEach((line, i) => {
    const r: ParentSheetRow = { row: head + i + 2 }
    fields.forEach((f, c) => {
      const v = String(line?.[c] ?? '').trim()
      if (!f || !v) return
      if (!r[f]) r[f] = v
      else if (f === 'phone') r.phone += ` / ${v}`
    })
    if (Object.keys(r).length > 1) rows.push(r)
  })
  return rows
}

/** "AMOS" and "amos" are both Amos */
const nice = (s: string) => s.trim().toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (_, a, b) => a + b.toUpperCase())

/**
 * The WhatsApp message. It names the school and the child but gives no marks: a wrong number must
 * not learn how a child is doing from the message itself.
 */
export const parentMessage = (o: {
  school: string | null
  guardian: string
  children: { first_name: string; link: string }[]
  term?: string | null
}): string => {
  const guardian = /^parent$/i.test(o.guardian.trim()) ? '' : ` ${o.guardian.trim()}`
  const school = o.school ? (o.school === o.school.toLowerCase() ? nice(o.school) : o.school) : 'the school'
  const what = (n: string) => (o.term ? `${nice(n)}'s report card for ${o.term} is ready.` : `${nice(n)}'s weekly update is ready: work handed in, results and what is due next.`)
  return [
    `Hello${guardian}, this is ${school}.`,
    ...o.children.map(c => `${what(c.first_name)}\n${c.link}`),
    `${o.children.length > 1 ? 'These links are private, so please don\'t share them.' : 'This link is private, so please don\'t share it.'} To stop these messages, reply STOP.`
  ].join('\n\n')
}

export const whatsappUrl = (number: string, text: string) => `https://wa.me/${number}?text=${encodeURIComponent(text)}`
