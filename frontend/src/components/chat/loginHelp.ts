// Shared bits of the super admin's "Login help" inbox (LoginHelpList, LoginHelpDetail)

export interface LoginHelpMessage {
  id: number
  name: string
  login: string | null
  contact: string | null
  message: string
  user_id: number | null
  user_role: string | null
  account_name: string | null
  class_label: string | null
  created_at: string
  handled_at: string | null
}

const toDate = (s: string) => new Date(s.replace(' ', 'T'))

export const initials = (name: string) =>
  name.trim().split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase() || '?'

export const roleLabel = (role: string | null) => (role === 'teacher' ? 'Teacher' : role === 'student' ? 'Learner' : 'Account')

/** "10:40" today, "Yesterday", or "8 Dec" */
export function shortWhen(s: string): string {
  const d = toDate(s)
  if (isNaN(d.getTime())) return s
  const now = new Date()
  if (d.toDateString() === now.toDateString()) return d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
  const y = new Date(now)
  y.setDate(now.getDate() - 1)
  if (d.toDateString() === y.toDateString()) return 'Yesterday'
  return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

/** "Mon 8 Dec, 10:40" */
export function longWhen(s: string): string {
  const d = toDate(s)
  return isNaN(d.getTime()) ? s : d.toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

export const isEmail = (c: string) => c.includes('@')
export const contactHref = (c: string) => (isEmail(c) ? `mailto:${c}` : `tel:${c.replace(/[^\d+]/g, '')}`)
