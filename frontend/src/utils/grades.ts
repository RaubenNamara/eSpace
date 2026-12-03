/**
 * The one set of grade colours used everywhere a grade is shown - marksheets, results, report
 * cards, the Learning Map and dashboards - so an A looks the same on every page. Gold marks the
 * top grades (a seal on results); red only the lowest.
 */
export const GRADE_HEX: Record<string, string> = {
  A: '#059669', // emerald - excellent
  B: '#1b3fa0', // brand blue - very good
  C: '#d97706', // amber - satisfactory
  D: '#ea580c', // orange - basic
  E: '#dc2626', // red - elementary
  F: '#b91c1c'
}

export const GRADE_BG: Record<string, string> = {
  A: 'bg-emerald-600',
  B: 'bg-indigo-600',
  C: 'bg-amber-600',
  D: 'bg-orange-600',
  E: 'bg-red-600',
  F: 'bg-red-700'
}

/** Tailwind background class for a grade badge (grey when there is no grade) */
export const gradeBg = (grade?: string | null) => (grade ? GRADE_BG[grade] || 'bg-gray-400' : 'bg-gray-300')

/** Hex colour for a grade, for SVG and canvas drawing */
export const gradeHex = (grade?: string | null) => (grade ? GRADE_HEX[grade] || '#6b7280' : '#9ca3af')

/** The top grades earn the gold seal */
export const isHonours = (grade?: string | null) => grade === 'A' || grade === 'B'

/** "ENVIRONMENT AND POLLUTION" / "Atomic and Electronic Structure" -> "Environment and pollution" (report topic column). */
export function sentenceCase(s: string | null | undefined): string {
  const t = (s ?? '').trim().toLowerCase()
  return t ? t.charAt(0).toUpperCase() + t.slice(1) : ''
}

/**
 * A subject's progress for a parent: this average against an earlier one, in percentage points.
 * A move of less than 3 points is "steady". Null when either average is missing.
 */
export function progressBetween(now: number | null | undefined, before: number | null | undefined): { dir: 'up' | 'down' | 'steady'; points: number } | null {
  if (now === null || now === undefined || before === null || before === undefined) return null
  const d = Math.round((now - before) * 10) / 10
  return { dir: d >= 3 ? 'up' : d <= -3 ? 'down' : 'steady', points: Math.abs(d) }
}

/** The hover text of a progress cell: "52% this term, 47% in Term 2". */
export function progressTitle(now: number | null | undefined, before: number | null | undefined, beforeName?: string | null): string | undefined {
  if (now === null || now === undefined) return undefined
  return `${now}% this term${before !== null && before !== undefined ? `, ${before}% in ${beforeName || 'the term before'}` : ', nothing to compare with from the term before'}`
}
