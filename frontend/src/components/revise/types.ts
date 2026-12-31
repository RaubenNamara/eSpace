/** A question to answer outside an assessment (PracticeService on the server) */
export interface Card {
  key: string
  multiple: boolean
  /** HTML: put through safeHtml before showing */
  text: string
  image: string | null
  options: { id: number; text: string }[]
  subject: string
  from: string
}
export interface Marked {
  right: boolean
  correct_option_ids: number[]
  why: string | null
  next_in_days?: number
}
