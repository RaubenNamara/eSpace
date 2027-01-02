// "What people use" (pages/admin/ModuleUse.vue): what counts as a module, and what its numbers mean.
// A module is a page of the menu (data/navHubs): every page under it counts as that module.
import { HUBS } from '@/data/navHubs'

export interface UseLine { module: string; visits: number; seconds: number; quick: number; stuck: number; errors: number; help: number; trouble: number }
export interface UseNumbers extends Omit<UseLine, 'module'> { people: number; returned: number; people_before: number }
export interface Module { path: string; label: string; hub: string; icon: string }
export type Verdict = 'top' | 'fair' | 'hard' | 'little' | 'unused' | 'sometimes' | 'early'

// Opened from inside another page, so they have no menu label to take
const ALSO: Record<string, string> = {
  search: 'Search', notices: 'Noticeboard', settings: 'My settings', planner: 'Planner', downloads: 'Downloads', 'study-groups': 'Study groups', constructs: 'Constructs', reports: 'Reports',
  'enote-questions': 'Questions on eNotes', 'live-quiz': 'Live quiz', 'term-copy': 'Copy from last term', approvals: 'Approvals', subjects: 'Subjects', classes: 'My classes'
}
// Used a few times a year, or by one person: few visits say nothing against them
const SOMETIMES = /^\/(student|teacher|hod)\/(report-cards?|settings|search|term-report|term-copy|publications|downloads|reports|cases|case-records)$|^\/admin\/(promotion|bulk-enrol|terms|academic-years|exam-dates|end-of-term|departments|subjects|classes|assign-teachers|cases|cases\/new|demo-requests|privacy-reports|feedback|constructs|permissions|backup|audit-logs|rewards|users|settings|search|parent-links|enotes-curriculum|hods|student-sign-ins|checks|reports|impact|module-use|charts)$/
// A look is enough here: leaving quickly is not a bad sign
const GLANCE = /\/(dashboard|chat|notices|messages|live-classes|stream-chats|planner|search|settings|early-warning|voice-calls)$/

/** The modules of one menu (student, teacher, hod, admin) */
export const modulesOf = (area: string): Module[] => (HUBS[area] || []).flatMap(h => [
  ...h.tabs.map(t => ({ path: t.path, label: t.label, hub: h.label, icon: t.icon })),
  ...(h.also || []).filter(p => ALSO[p.split('/')[2]]).map(p => ({ path: p, label: ALSO[p.split('/')[2]], hub: h.label, icon: h.icon }))
])

const paths: Record<string, string[]> = {}
/** The module an address belongs to (the longest menu page it sits under), or null */
export const moduleOf = (path: string): string | null => {
  const area = path.split('/')[1]
  const all = paths[area] ??= modulesOf(area).map(m => m.path).sort((a, b) => b.length - a.length)
  return all.find(p => path === p || path.startsWith(`${p}/`)) ?? null
}

/** Two tabs of one menu item */
export const sameMenu = (a: string, b: string): boolean => (HUBS[a.split('/')[1]] || []).some(h => [a, b].every(p => h.tabs.some(t => t.path === p)))

const share = (a: number, b: number) => (b ? a / b : 0)

/**
 * What the numbers say about a module.
 * @param active people who used this menu at all in the period
 * @param days days counted so far in the period
 * @param need days needed before "not used" is fair: 1 when the report is about one day
 */
export const verdictOf = (path: string, n: UseNumbers | undefined, active: number, days: number, need = 5): Verdict => {
  const enough = active >= 5 && days >= need
  if (!n?.visits) return SOMETIMES.test(path) ? 'sometimes' : enough ? 'unused' : 'early'
  if (n.visits >= 10 && n.people >= 3) {
    if (share(n.trouble, n.visits) >= 0.25) return 'hard'
    if (!GLANCE.test(path) && share(n.quick, n.visits) >= 0.5) return 'hard'
  }
  if (!enough) return 'early'
  const reach = share(n.people, active)
  if (reach >= 0.4) return 'top'
  if (SOMETIMES.test(path)) return 'sometimes'
  if (need === 1) return 'fair' // one day is too short to call it hardly used
  return reach < 0.1 || (reach < 0.2 && share(n.returned, n.people) < 0.25) ? 'little' : 'fair'
}

const pct = (a: number, b: number) => { const s = share(a, b) * 100; return s > 0 && s < 1 ? 'under 1%' : `${Math.round(s)}%` }

/** Why, in one plain sentence, and what the school can do about it */
export const adviceFor = (v: Verdict, n: UseNumbers | undefined, active: number): { why: string; todo: string } => {
  if (v === 'hard' && n) {
    const signs = ([
      [n.quick, 'left at once without doing anything'], [n.errors, 'met an error message'],
      [n.stuck, 'kept tapping something that did nothing'], [n.help, 'had to ask the Assistant for help']
    ] as [number, string][]).filter(s => s[0] / n.visits >= 0.08).sort((a, b) => b[0] - a[0]).slice(0, 2)
    const worst = signs[0]?.[1] || ''
    return {
      why: signs.map(([k, words], i) => `${i ? 'in' : 'In'} ${pct(k, n.visits)} of visits people ${words}`).join('; ') + '.',
      todo: worst.startsWith('left') ? 'Ask two or three people what they came for. The page may be empty for them, or unclear.'
        : worst.startsWith('had') ? 'Show people how it works once, in class or in a staff meeting.'
          : 'Open it yourself and try it, then tell the Tusome team what went wrong.'
    }
  }
  if (v === 'unused') return { why: 'Nobody opened it.', todo: 'Tell people it is there and what it is for. If it still is not opened after a month, it may not be needed.' }
  if (v === 'little' && n) return {
    why: `Only ${n.people} of ${active} people opened it${n.people ? `, and ${n.returned ? `${n.returned} came back another day` : 'nobody came back another day'}` : ''}.`,
    todo: n.returned / n.people >= 0.5 ? 'Those who try it come back, so it is worth showing to more people.' : 'Those who try it do not return. Ask them why before you spend more time on it.'
  }
  return { why: '', todo: '' }
}
