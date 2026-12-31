import type { Card } from './types'

/** A question or explanation written by a student or teacher (PracticeItemController) */
export interface PracticeItem {
  id: number
  kind: 'question' | 'explanation'
  title: string
  subject_id: number
  subject: string
  class_name: string
  author: string
  by_teacher: boolean
  status: 'pending' | 'approved' | 'returned'
  note: string | null
  body?: string | null
  options?: string[]
  correct_option?: number
  /** a published question, to answer on the page */
  card?: Card | null
}
