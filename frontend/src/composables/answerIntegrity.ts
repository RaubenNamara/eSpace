import type { InjectionKey, Ref } from 'vue'

/**
 * How a typed answer got into the box (Utils\AnswerIntegrity on the server): characters typed,
 * characters pasted, the largest single paste, how many pastes, seconds spent writing, and times
 * the learner left the page while writing. Running totals per question, sent with each save.
 */
export interface TypingStats {
  typed?: number
  pasted?: number
  largest?: number
  pastes?: number
  seconds?: number
  away?: number
}

/** Given by the answer page (AssignmentAnswer.vue) to every typed answer box on it */
export interface AnswerIntegrityContext {
  /** the teacher turned pasting off for this assessment */
  noPaste: Ref<boolean>
  /** add to a question's counts (largest is kept as the biggest, the rest are added up) */
  add: (questionId: number, part: TypingStats) => void
}

export const ANSWER_INTEGRITY: InjectionKey<AnswerIntegrityContext> = Symbol('answerIntegrity')

/** Whether the counts say the answer came in mostly by pasting (same rule as the server) */
export function mostlyPasted(s: TypingStats | null | undefined): boolean {
  return !!s && (s.pasted ?? 0) >= 150 && (s.pasted ?? 0) > (s.typed ?? 0)
}

export function parseTypingStats(raw: unknown): TypingStats | null {
  if (!raw) return null
  if (typeof raw === 'object') return raw as TypingStats
  try { return JSON.parse(String(raw)) as TypingStats } catch { return null }
}
