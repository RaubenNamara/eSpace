import type { AnnotationTool } from '@/types'

/**
 * The marking tool the teacher used last (tool, colour and size; the Pencil is the pen at its
 * thin width), so the next script opens with the same one instead of going back to the Pen.
 * Kept in this browser only; a blocked storage just means the default.
 */
export interface MarkingToolChoice {
  tool: AnnotationTool
  color: string
  strokeWidth: number
}

const KEY = 'tusome.markingTool'
const DEFAULT: MarkingToolChoice = { tool: 'pen', color: '#dc2626', strokeWidth: 2 }

export function lastMarkingTool(): MarkingToolChoice {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || 'null')
    if (saved && typeof saved.tool === 'string' && typeof saved.color === 'string' && Number(saved.strokeWidth) > 0) {
      return { tool: saved.tool, color: saved.color, strokeWidth: Number(saved.strokeWidth) }
    }
  } catch {
    // no storage: the default
  }
  return { ...DEFAULT }
}

export function rememberMarkingTool(choice: MarkingToolChoice): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(choice))
  } catch {
    // no storage: nothing to remember
  }
}
