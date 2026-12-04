import jsPDF from 'jspdf'

/**
 * The daily teacher report as a one-day A4 summary: a header band with the school and the day,
 * four figures, every teacher who did something ranked with their percentage and what they did,
 * then the teachers with nothing recorded. Drawn with jsPDF, so it is sharp and prints cleanly.
 */

export interface ReportActivity {
  type: string
  label: string
  title: string | null
  count: number
  at: string
}

export interface ReportCounts {
  assessments: number
  marked: number
  enotes: number
  live: number
  labs: number
  item_bank: number
  elibrary: number
}

export interface ReportTopic {
  topic: string
  class: string | null
  /** taught (ticked in the Scheme), eNote, assessment, practical */
  how: string[]
}

export interface ReportTeacher {
  id: number
  name: string
  employee_number: string | null
  department: string | null
  is_hod: boolean
  signins: number
  days_signed_in: number
  first_signin: string | null
  last_signin: string | null
  counts: ReportCounts
  /** every kind of work counted on its own (PHP sends [] when there is none) */
  tally: Record<string, number> | []
  topics: ReportTopic[]
  /** scripts handed in on their assessments and still waiting to be marked, now */
  unmarked: number
  /** assessments published in the period */
  published?: number
  things_done: number
  score: number
  /** share of the kinds of work (areas) done: 100 = all of them */
  percent: number
  /** how much of each kind of work: assessments, marked, enotes, topics, live, labs, item_bank, elibrary, logins */
  areas?: Record<string, number>
  areas_done?: number
  areas_total?: number
  rank: number | null
  activities: ReportActivity[]
}

export type ReportPeriod = 'day' | 'week' | 'month'

export interface ReportData {
  period?: ReportPeriod
  from: string
  to: string
  days: number
  generated_at: string
  school: { name: string | null; logo_path: string | null; motto: string | null }
  weights: Record<string, number>
  teachers: ReportTeacher[]
}

export interface ReportTotals {
  teachers: number
  active: number
  signed_in: number
  signins: number
  things_done: number
  topics: number
  unmarked: number
  counts: ReportCounts
}

export const COLUMNS: { key: keyof ReportCounts | 'signins'; short: string; long: string }[] = [
  { key: 'signins', short: 'Logins', long: 'Sign-ins' },
  { key: 'assessments', short: 'Assess.', long: 'Assessments set or published' },
  { key: 'marked', short: 'Marked', long: 'Scripts and lab attempts marked' },
  { key: 'enotes', short: 'eNotes', long: 'eNotes written, published or edited' },
  { key: 'live', short: 'Live', long: 'Videos, live classes and quizzes' },
  { key: 'labs', short: 'Labs', long: 'Virtual labs set' },
  { key: 'item_bank', short: 'Q-bank', long: 'Item bank questions' },
  { key: 'elibrary', short: 'Books', long: 'eLibrary books' },
]

const tallyOf = (t: ReportTeacher, ...types: string[]) =>
  types.reduce((sum, k) => sum + (Number((t.tally as Record<string, number>)[k]) || 0), 0)

/**
 * The summary at the bottom of the report: each teacher's figures, one column per kind of work.
 * `always` columns show even when nobody did that today; the others only when someone did.
 */
export const SUMMARY_COLUMNS: { key: string; short: string; long: string; always?: boolean; value: (t: ReportTeacher) => number }[] = [
  { key: 'signins', short: 'Logins', long: 'Times signed in', always: true, value: t => t.signins },
  { key: 'published', short: 'Assess. published', long: 'Assessments published', always: true, value: t => t.published ?? 0 },
  { key: 'topics', short: 'Topics covered', long: 'Curriculum topics in eNotes and assessments published in this period', always: true, value: t => t.topics.length },
  { key: 'marked', short: 'Scripts marked', long: 'Scripts marked', always: true, value: t => tallyOf(t, 'scripts_marked') },
  { key: 'unmarked', short: 'Unmarked scripts', long: 'Handed in, still waiting to be marked (now)', always: true, value: t => t.unmarked },
  { key: 'edits', short: 'eNote page edits', long: 'eNote page edits', value: t => tallyOf(t, 'enote_pages_edited') },
  { key: 'item_bank', short: 'Item bank qns', long: 'Item bank questions added', always: true, value: t => tallyOf(t, 'questions_added') },
  { key: 'books', short: 'Books', long: 'eLibrary books uploaded', always: true, value: t => tallyOf(t, 'book_uploaded') },
  { key: 'live', short: 'Live', long: 'Live classes scheduled or held', always: true, value: t => tallyOf(t, 'live_class_scheduled', 'live_class_held') },
  { key: 'quizzes', short: 'Live quizzes', long: 'Live quizzes run', value: t => tallyOf(t, 'live_quiz_run') },
  { key: 'videos', short: 'Videos', long: 'Videos added', value: t => tallyOf(t, 'video_added') },
  { key: 'labs', short: 'Labs set', long: 'Virtual labs set', value: t => tallyOf(t, 'virtual_lab_set') },
  { key: 'labs_graded', short: 'Labs graded', long: 'Virtual lab attempts graded', value: t => tallyOf(t, 'virtual_lab_graded') },
  { key: 'answers', short: 'Student qns answered', long: "Students' eNote questions answered", value: t => tallyOf(t, 'questions_answered') },
  { key: 'practicals', short: 'Practical exams', long: 'Practical exams set', value: t => tallyOf(t, 'physical_assessment_created') },
  { key: 'practical_marks', short: 'Practical marks', long: 'Practical marks entered', value: t => tallyOf(t, 'physical_marks_entered') },
  { key: 'register', short: 'Register', long: 'Students updated in the register', value: t => tallyOf(t, 'attendance_updated') },
]

/** the summary's columns for these teachers: the core ones, plus any kind of work someone did */
export const summaryColumns = (teachers: ReportTeacher[]) =>
  SUMMARY_COLUMNS.filter(c => c.always || teachers.some(t => c.value(t) > 0))

/** the one-line explanation of the percentage, on the page and in the PDF */
export const PERCENT_NOTE =
  'Score: 100% means every kind of work was done.'

/** "Daily" / "Weekly" / "Monthly" teacher report */
export const reportTitle = (p: ReportPeriod = 'day') =>
  `${p === 'week' ? 'Weekly' : p === 'month' ? 'Monthly' : 'Daily'} teacher report`
/** "of the day" / "of the week" / "of the month" */
export const periodNoun = (p: ReportPeriod = 'day') => (p === 'week' ? 'week' : p === 'month' ? 'month' : 'day')
export const percentNote = (p: ReportPeriod = 'day') =>
  `Score: 100% means all ${AREA_CELLS.length} kinds of work were done in the ${periodNoun(p)} (${AREA_CELLS.map(a => a.long).join(', ')}). `
  + 'Each kind not done takes its share off (shown as a grey 0). Teachers on the same percentage are ranked by how much they did.'

type RGB = [number, number, number]
const INK: RGB = [17, 24, 39]
const MUTED: RGB = [100, 116, 139]
const FAINT: RGB = [148, 163, 184]
const LINE: RGB = [226, 232, 240]
const SOFT: RGB = [248, 250, 252]
const BRAND: RGB = [253, 246, 227] // cream band
const BRAND_SOFT: RGB = [146, 100, 30] // warm brown for small text on the cream
const BRAND_INK: RGB = [55, 40, 15]
const BRAND_LINE: RGB = [230, 208, 150]
const CELL_LINE: RGB = [203, 213, 225]
const ACCENT: RGB = [79, 70, 229]

const W = 210
const H = 297
const M = 14
const FOOT = 12

/** the colour of a percentage: strong, steady, some, little */
export function percentTone(p: number): { rgb: RGB; css: string } {
  if (p >= 70) return { rgb: [5, 150, 105], css: '#059669' }
  if (p >= 40) return { rgb: [79, 70, 229], css: '#4f46e5' }
  if (p >= 15) return { rgb: [217, 119, 6], css: '#d97706' }
  return { rgb: [225, 29, 72], css: '#e11d48' }
}

const asDate = (s: string) => new Date(s.replace(' ', 'T'))
export const dayLong = (s: string) => asDate(s).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
/** "Mon 30 Nov", or "Fri 4 Dec 2026" with the year */
const dayShort = (s: string, year = false) => {
  const d = asDate(s)
  const part = (o: Intl.DateTimeFormatOptions) => d.toLocaleDateString('en-GB', o)
  return `${part({ weekday: 'short' })} ${d.getDate()} ${part({ month: 'short' })}${year ? ` ${d.getFullYear()}` : ''}`
}

/**
 * The period in words: "Monday, 7 December 2026", "Mon 7 Dec - Sun 13 Dec 2026" for a week,
 * "December 2026" for a month ("December 2026 (1 to 4 so far)" while it is still running).
 */
export function periodLong(data: Pick<ReportData, 'period' | 'from' | 'to'>): string {
  const p = data.period || 'day'
  if (p === 'day' || data.from === data.to) return dayLong(data.from)
  if (p === 'week') return `${dayShort(data.from)} - ${dayShort(data.to, true)}`
  const month = asDate(data.from).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })
  const end = asDate(data.to)
  const last = new Date(end.getFullYear(), end.getMonth() + 1, 0).getDate()
  return end.getDate() === last ? month : `${month} (1 to ${end.getDate()} so far)`
}

/** "Signed in 3 times, first at 09:05" for a day; "Signed in 12 times on 4 days" for longer */
export function signinLine(t: ReportTeacher, period: ReportPeriod = 'day'): string {
  if (!t.signins) return period === 'day' ? 'Signed in earlier (session still open)' : 'Signed in before this period (session still open)'
  const times = `Signed in ${t.signins} time${t.signins === 1 ? '' : 's'}`
  return period === 'day'
    ? `${times}, first at ${asDate(t.first_signin!).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}`
    : `${times} on ${t.days_signed_in} day${t.days_signed_in === 1 ? '' : 's'}`
}

/** "Marked 8 scripts, made 3 eNote page edits" - what a teacher did, in a few words */
export function workSummary(t: ReportTeacher): string {
  if (!t.activities.length) return 'Signed in, no work recorded'
  const byLabel = new Map<string, number>()
  t.activities.forEach(a => byLabel.set(a.type, (byLabel.get(a.type) || 0) + a.count))
  const words: Record<string, (n: number) => string> = {
    assignment_created: n => `set ${n} assessment${n === 1 ? '' : 's'}`,
    assignment_published: n => `published ${n} assessment${n === 1 ? '' : 's'}`,
    scripts_marked: n => `marked ${n} script${n === 1 ? '' : 's'}`,
    virtual_lab_graded: n => `graded ${n} lab attempt${n === 1 ? '' : 's'}`,
    enote_created: n => `wrote ${n} eNote${n === 1 ? '' : 's'}`,
    enote_published: n => `published ${n} eNote${n === 1 ? '' : 's'}`,
    enote_pages_edited: n => `${n} eNote page edit${n === 1 ? '' : 's'}`,
    video_added: n => `added ${n} video${n === 1 ? '' : 's'}`,
    live_class_scheduled: n => `scheduled ${n} live class${n === 1 ? '' : 'es'}`,
    live_quiz_run: n => `ran ${n} live quiz${n === 1 ? '' : 'zes'}`,
    virtual_lab_set: n => `set ${n} virtual lab${n === 1 ? '' : 's'}`,
    questions_added: n => `added ${n} item bank question${n === 1 ? '' : 's'}`,
    book_uploaded: n => `uploaded ${n} library book${n === 1 ? '' : 's'}`,
    topic_taught: n => `ticked ${n} topic${n === 1 ? '' : 's'} as taught`,
    live_class_held: n => `held ${n} live class${n === 1 ? '' : 'es'}`,
    questions_answered: n => `answered ${n} student question${n === 1 ? '' : 's'}`,
    physical_assessment_created: n => `set ${n} practical exam${n === 1 ? '' : 's'}`,
    physical_marks_entered: n => `entered ${n} practical mark${n === 1 ? '' : 's'}`,
    attendance_updated: n => `updated the register for ${n} student${n === 1 ? '' : 's'}`,
  }
  const parts = [...byLabel.entries()].map(([type, n]) => (words[type] ? words[type](n) : `${n} ${type.replace(/_/g, ' ')}`))
  const text = parts.join(', ')
  return text.charAt(0).toUpperCase() + text.slice(1)
}

export interface WorkCell { label: string; value: string; title: string; warn?: boolean; percent?: number; missing?: boolean }

/**
 * The kinds of work every teacher is expected to do, in the order of the small table. The score is
 * the share of these done (the server works it out from the same `areas`).
 */
export const AREA_CELLS: { key: string; label: string; long: string }[] = [
  { key: 'assessments', label: 'Assess pub.', long: 'assessments published' },
  { key: 'marked', label: 'Marked', long: 'scripts marked' },
  { key: 'enotes', label: 'Pg edits', long: 'eNote pages written' },
  { key: 'topics', label: 'Topics', long: 'topics covered' },
  { key: 'live', label: 'Live', long: 'live classes or videos' },
  { key: 'labs', label: 'Labs set', long: 'virtual labs set' },
  { key: 'item_bank', label: 'Q-bank', long: 'item bank questions' },
  { key: 'elibrary', label: 'Books', long: 'books uploaded' },
  { key: 'logins', label: 'Logins', long: 'signing in' },
]

/** other work, shown when done; it adds to the points that order equal percentages */
const EXTRA_CELLS: Record<string, string> = {
  topic_taught: 'Taught',
  questions_answered: 'Qns ans.',
  physical_assessment_created: 'Pract.',
  physical_marks_entered: 'Pract. mks',
  attendance_updated: 'Register',
}

/**
 * What a teacher did as a small table: every kind of work that counts towards the score (a grey 0
 * when not done), any other work, then the score ("Assess pub. 7 | Marked 75 | ... | Score (8/9) 89%").
 */
export function workCells(t: ReportTeacher, period: ReportPeriod = 'day'): WorkCell[] {
  const areas = t.areas || {}
  const cells: WorkCell[] = AREA_CELLS.map(a => {
    const n = Number(areas[a.key]) || 0
    let value = String(n)
    let title = n ? `${a.long[0].toUpperCase()}${a.long.slice(1)}: ${n}` : `Not done: ${a.long}`
    if (a.key === 'logins') {
      value = !t.signins
        ? '0'
        : period === 'day'
          ? `${t.signins} (${asDate(t.first_signin!).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })})`
          : `${t.signins}/${t.days_signed_in}d`
      title = signinLine(t, period)
    } else if (a.key === 'topics' && n) {
      title = 'Topics in eNotes and assessments published in this period'
    }
    return { label: a.label, value, title, missing: n === 0 }
  })
  // unmarked scripts sit next to the marked ones (not part of the score)
  if (t.unmarked) {
    const at = cells.findIndex(c => c.label === 'Marked')
    cells.splice(at + 1, 0, { label: 'Unmarked', value: String(t.unmarked), title: 'Scripts waiting to be marked (now)', warn: true })
  }
  for (const [type, label] of Object.entries(EXTRA_CELLS)) {
    const n = tallyOf(t, type)
    if (n) cells.push({ label, value: String(n), title: workSummary({ ...t, activities: [{ type, label: '', title: null, count: n, at: '' }] }) })
  }
  const done = t.areas_done ?? 0
  const total = t.areas_total ?? AREA_CELLS.length
  cells.push({ label: `Score (${done}/${total})`, value: `${t.percent}%`, title: `${done} of the ${total} kinds of work done`, percent: t.percent })
  return cells
}

/** Shortens text with "..." until it fits the width (mm) at the current font. */
function fit(doc: jsPDF, text: string, width: number): string {
  if (doc.getTextWidth(text) <= width) return text
  let t = text
  while (t.length > 1 && doc.getTextWidth(t + '...') > width) t = t.slice(0, -1)
  return t.trimEnd() + '...'
}

/** jsPDF's built-in fonts only cover Latin-1: anything else would print as gibberish */
const clean = (s: string | null | undefined) =>
  (s || '')
    .replace(/[‘’]/g, "'")
    .replace(/[“”]/g, '"')
    .replace(/[–—]/g, '-')
    .replace(/…/g, '...')
    .replace(/[^\x20-\x7E -ÿ]/g, '')
    .replace(/\s+/g, ' ')
    .trim()

/** Loads an image as a data URL for the PDF; null when it can't be read (the report goes on without it). */
export async function loadImage(url: string): Promise<{ data: string; format: 'PNG' | 'JPEG' } | null> {
  try {
    const res = await fetch(url, { credentials: 'include' })
    if (!res.ok) return null
    const blob = await res.blob()
    if (!/^image\/(png|jpe?g)$/.test(blob.type)) return null
    const data = await new Promise<string>((resolve, reject) => {
      const r = new FileReader()
      r.onload = () => resolve(String(r.result))
      r.onerror = reject
      r.readAsDataURL(blob)
    })
    return { data, format: blob.type === 'image/png' ? 'PNG' : 'JPEG' }
  } catch {
    return null
  }
}

export function buildTeacherActivityPdf(
  data: ReportData,
  teachers: ReportTeacher[],
  totals: ReportTotals,
  opts: { scope: string; logo: { data: string; format: 'PNG' | 'JPEG' } | null }
): jsPDF {
  const doc = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' })
  const period = data.period || 'day'
  const day = periodLong(data)
  const title = reportTitle(period)
  const noun = periodNoun(period)
  const school = clean(data.school.name) || 'School'
  const ranked = teachers.filter(t => t.rank !== null)
  const quiet = teachers.filter(t => t.rank === null)
  let y = 0

  const fill = (c: RGB) => doc.setFillColor(c[0], c[1], c[2])
  const draw = (c: RGB) => doc.setDrawColor(c[0], c[1], c[2])
  const font = (style: 'normal' | 'bold', size: number, c: RGB = INK) => {
    doc.setFont('helvetica', style)
    doc.setFontSize(size)
    doc.setTextColor(c[0], c[1], c[2])
  }

  // ---- header band on the first page, a slim strip on the others
  fill(BRAND)
  doc.rect(0, 0, W, 25, 'F')
  fill(BRAND_LINE)
  doc.rect(0, 25, W, 0.9, 'F')
  let x = M
  if (opts.logo) {
    fill([255, 255, 255])
    doc.roundedRect(M, 5, 15, 15, 2.5, 2.5, 'F')
    try {
      doc.addImage(opts.logo.data, opts.logo.format, M + 1.2, 6.2, 12.6, 12.6)
    } catch {
      // an image jsPDF can't read: the white tile stays
    }
    x = M + 19
  }
  font('bold', 6.5, BRAND_SOFT)
  doc.text(title.toUpperCase(), x, 9, { charSpace: 0.3 })
  const room = W - x - 66
  let size = 11.5
  font('bold', size, BRAND_INK)
  while (size > 8 && doc.getTextWidth(school.toUpperCase()) > room) {
    size -= 0.5
    doc.setFontSize(size)
  }
  doc.text(fit(doc, school.toUpperCase(), room), x, 14.3)
  font('normal', 7, BRAND_SOFT)
  doc.text(fit(doc, clean(opts.scope), room), x, 19)
  font('bold', 8.5, BRAND_INK)
  const dayLines = doc.splitTextToSize(day, 58) as string[]
  doc.text(dayLines, W - M, 13, { align: 'right' })
  y = 33

  const smallHeader = (pw = W) => {
    fill(BRAND)
    doc.rect(0, 0, pw, 11, 'F')
    fill(BRAND_LINE)
    doc.rect(0, 11, pw, 0.6, 'F')
    font('bold', 8.5, BRAND_INK)
    doc.text(fit(doc, `${school}  ·  ${title}`, 120), M, 7.2)
    font('normal', 8.5, BRAND_SOFT)
    doc.text(day, pw - M, 7.2, { align: 'right' })
    y = 19
  }
  const ensure = (h: number) => {
    if (y + h > H - FOOT - 4) {
      doc.addPage()
      smallHeader()
    }
  }

  // ---- the day's figures
  const tiles: [string, string, string][] = [
    [`${totals.active}`, `of ${totals.teachers}`, 'Teachers active'],
    [`${totals.things_done}`, 'pieces', 'Things done'],
    [`${totals.topics}`, 'topics', 'Topics covered'],
    [`${totals.counts.assessments}`, 'set/published', 'Assessments'],
    [`${totals.counts.marked}`, 'scripts, labs', 'Marked'],
    [`${totals.unmarked}`, 'now', 'Unmarked'],
  ]
  const tileW = (W - 2 * M - (tiles.length - 1) * 3) / tiles.length
  tiles.forEach(([big, small, label], i) => {
    const tx = M + i * (tileW + 3)
    fill(SOFT)
    draw(LINE)
    doc.setLineWidth(0.25)
    doc.roundedRect(tx, y, tileW, 19, 2.5, 2.5, 'FD')
    font('bold', 6.2, MUTED)
    doc.text(fit(doc, label.toUpperCase(), tileW - 6), tx + 3, y + 5.8)
    font('bold', 15, INK)
    doc.text(big, tx + 3, y + 14.2)
    const bw = doc.getTextWidth(big)
    font('normal', 6.8, MUTED)
    doc.text(fit(doc, small, tileW - bw - 7), tx + 4.5 + bw, y + 14.2)
  })
  y += 27

  // ---- the ranking: rank, teacher, percentage, then what they did in a few words
  font('bold', 12, INK)
  doc.text('Teachers who did work', M, y)
  y += 5

  const cols = { rank: M, name: M + 9 }
  draw(LINE)
  doc.setLineWidth(0.3)
  doc.line(M, y, W - M, y)
  y += 1
  if (!ranked.length) {
    font('normal', 9, MUTED)
    doc.text(`No teacher did any work on Tusome this ${noun}.`, M + 2, y + 5)
    y += 10
  }
  ranked.forEach((t, i) => {
    // the small table of what they did: cells wrap onto a second line when they don't fit
    const cells = workCells(t, period)
    const room = W - M - cols.name - 1
    const sized = cells.map(c => {
      font('normal', 6.6)
      const lw = doc.getTextWidth(clean(c.label))
      font('bold', 9)
      const vw = doc.getTextWidth(clean(c.value))
      return { ...c, w: Math.max(11, lw, vw + (c.percent !== undefined ? 12 : 0)) + 3.5 }
    })
    const cellLines: (typeof sized)[] = [[]]
    let used = 0
    sized.forEach(c => {
      if (used + c.w > room && cellLines[cellLines.length - 1].length) {
        cellLines.push([])
        used = 0
      }
      cellLines[cellLines.length - 1].push(c)
      used += c.w
    })
    const CELL_H = 8.6
    const rowH = 12 + cellLines.length * (CELL_H + 1)
    if (y + rowH > H - FOOT - 4) {
      doc.addPage()
      smallHeader()
    }
    const tone = percentTone(t.percent)
    if (i % 2 === 0) {
      fill(SOFT)
      doc.rect(M, y, W - 2 * M, rowH, 'F')
    }
    font('bold', 9, t.rank! <= 3 ? ACCENT : MUTED)
    doc.text(String(t.rank), cols.rank + 3, y + 5.2)
    // name and department on one line
    const nameRoom = W - M - 3 - cols.name
    font('bold', 9, INK)
    const nm = fit(doc, clean(t.name), nameRoom * 0.7)
    doc.text(nm, cols.name, y + 5.2)
    const nmW = doc.getTextWidth(nm)
    font('normal', 7.2, MUTED)
    doc.text(fit(doc, clean(t.department) || 'No department', nameRoom - nmW - 3), cols.name + nmW + 2.5, y + 5.2)
    doc.setLineWidth(0.2)
    cellLines.forEach((line, li) => {
      let cx = cols.name
      const cy = y + 8.4 + li * (CELL_H + 1)
      line.forEach(c => {
        draw(CELL_LINE)
        fill([255, 255, 255])
        doc.rect(cx, cy, c.w, CELL_H, 'FD')
        fill(c.missing ? SOFT : BRAND)
        doc.rect(cx, cy, c.w, 3.5, 'FD')
        font('bold', 6.6, c.missing ? FAINT : BRAND_INK)
        doc.text(clean(c.label), cx + c.w / 2, cy + 2.55, { align: 'center' })
        if (c.percent !== undefined) {
          // the score: a small bar and the percentage, inside the cell
          const bw = 10
          const bx = cx + 1.8
          fill([226, 232, 240])
          doc.roundedRect(bx, cy + 5.75, bw, 0.6, 0.3, 0.3, 'F')
          fill(tone.rgb)
          doc.roundedRect(bx, cy + 5.75, Math.max(0.6, bw * c.percent / 100), 0.6, 0.3, 0.3, 'F')
          font('bold', 9, tone.rgb)
          doc.text(clean(c.value), cx + c.w - 1.8, cy + 7.2, { align: 'right' })
        } else {
          font('bold', 9, c.warn ? [225, 29, 72] : c.missing ? [203, 213, 225] : INK)
          doc.text(clean(c.value), cx + c.w / 2, cy + 7.2, { align: 'center' })
        }
        cx += c.w
      })
    })
    y += rowH
  })
  draw(LINE)
  doc.setLineWidth(0.3)
  doc.line(M, y, W - M, y)
  y += 4
  font('normal', 7, MUTED)
  const note = doc.splitTextToSize(percentNote(period), W - 2 * M) as string[]
  ensure(note.length * 3.2 + 2)
  doc.text(note, M, y + 2)
  y += note.length * 3.2 + 8

  // ---- nothing recorded
  if (quiet.length) {
    ensure(16)
    font('bold', 12, INK)
    doc.text(`No activity recorded (${quiet.length})`, M, y)
    y += 5
    font('normal', 8, MUTED)
    doc.text(`Did not sign in or do any work on Tusome this ${noun}.`, M, y)
    y += 6
    const ncols = 3
    const colW = (W - 2 * M) / ncols
    for (let i = 0; i < quiet.length; i += ncols) {
      ensure(5.2)
      for (let j = 0; j < ncols && i + j < quiet.length; j++) {
        const t = quiet[i + j]
        const qx = M + j * colW
        fill(FAINT)
        doc.circle(qx + 1.5, y - 1.1, 0.7, 'F')
        font('normal', 8, INK)
        const nm = fit(doc, clean(t.name), colW - 22)
        doc.text(nm, qx + 4, y)
        const nw = doc.getTextWidth(nm)
        font('normal', 7, MUTED)
        doc.text(fit(doc, clean(t.department) || '', colW - nw - 7), qx + 5.5 + nw, y)
      }
      y += 5
    }
  }

  // ---- the summary for each teacher, on landscape pages: one column per kind of work, a total row
  const people = teachers.filter(t => t.rank !== null)
  if (people.length) {
    const sCols = summaryColumns(people)
    const LW = 297
    const LH = 210
    const nameW = 48
    const cw = (LW - 2 * M - nameW) / sCols.length
    const headH = 11
    const rowH = 7.6
    const head = () => {
      fill(BRAND)
      doc.roundedRect(M, y, LW - 2 * M, headH, 1.5, 1.5, 'F')
      font('bold', 6.6, BRAND_INK)
      doc.text('TEACHER', M + 2, y + 6.8)
      font('bold', 5.8, BRAND_INK)
      sCols.forEach((c, i) => {
        const ls = (doc.splitTextToSize(c.short, cw - 1.2) as string[]).slice(0, 3)
        const top = y + headH / 2 - (ls.length * 2.3) / 2 + 1.7
        doc.text(ls, M + nameW + cw * i + cw / 2, top, { align: 'center' })
      })
      y += headH + 1
    }
    const newPage = () => {
      doc.addPage('a4', 'landscape')
      smallHeader(LW)
    }
    newPage()
    font('bold', 12, INK)
    doc.text('Summary for each teacher', M, y)
    font('normal', 7.5, MUTED)
    doc.text(clean(`What each teacher did ${period === 'day' ? 'on' : 'in'} ${day}. Unmarked scripts are the ones waiting now, on all their assessments.`), M, y + 5)
    y += 9
    head()
    const cell = (v: number, i: number, bold: boolean, warn = false) => {
      const c: RGB = v ? (warn ? [225, 29, 72] : INK) : FAINT
      font(v && bold ? 'bold' : 'normal', 7.8, c)
      doc.text(v ? String(v) : '-', M + nameW + cw * i + cw / 2, y + 4.9, { align: 'center' })
    }
    people.forEach((t, r) => {
      if (y + rowH > LH - FOOT - 4) {
        newPage()
        head()
      }
      if (r % 2 === 0) {
        fill(SOFT)
        doc.rect(M, y, LW - 2 * M, rowH, 'F')
      }
      font('bold', 7.6, INK)
      doc.text(fit(doc, clean(t.name), nameW - 14), M + 2, y + 4.9)
      font('normal', 6.2, MUTED)
      doc.text(fit(doc, clean(t.department) || '', 12), M + nameW - 2, y + 4.9, { align: 'right' })
      sCols.forEach((c, i) => cell(c.value(t), i, true, c.key === 'unmarked'))
      y += rowH
    })
    if (y + rowH + 1 > LH - FOOT - 4) {
      newPage()
      head()
    }
    fill([246, 233, 200])
    doc.rect(M, y, LW - 2 * M, rowH, 'F')
    font('bold', 7.6, BRAND_INK)
    doc.text(`Total (${people.length} teacher${people.length === 1 ? '' : 's'})`, M + 2, y + 4.9)
    sCols.forEach((c, i) => cell(people.reduce((sum, t) => sum + c.value(t), 0), i, true))
    y += rowH + 4
  }

  // ---- footer on every page (portrait or landscape)
  const pages = doc.getNumberOfPages()
  const made = `Printed ${new Date().toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}`
  for (let p = 1; p <= pages; p++) {
    doc.setPage(p)
    const pw = doc.internal.pageSize.getWidth()
    const ph = doc.internal.pageSize.getHeight()
    draw(LINE)
    doc.setLineWidth(0.3)
    doc.line(M, ph - FOOT, pw - M, ph - FOOT)
    font('bold', 7.5, ACCENT)
    doc.text('Tusome', M, ph - FOOT + 5)
    font('normal', 7.5, MUTED)
    doc.text(`·  ${title}  ·  ${day}  ·  ${made}`, M + doc.getTextWidth('Tusome') + 1.6, ph - FOOT + 5)
    doc.text(`Page ${p} of ${pages}`, pw - M, ph - FOOT + 5, { align: 'right' })
  }
  return doc
}
