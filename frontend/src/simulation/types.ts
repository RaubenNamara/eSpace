/**
 * A simulation as it is saved (simulations.draft_doc / simulation_versions.doc): plain data,
 * checked again by the server (Services/SimulationDoc.php). Nothing in it is code - behaviour is
 * the component types' own (simulation/components) plus the teacher's formulas (simulation/expr.ts).
 */

export type PropValue = number | string | boolean

export interface SimVariable {
  name: string
  label: string
  value: number
  min: number
  max: number
  step: number
  unit: string
}

export interface SimDerived {
  name: string
  label: string
  expr: string
  unit: string
  decimals: number
}

export interface SimObject {
  id: string
  type: string
  /** the object's name in formulas: bob.angle */
  name: string
  /** centre of the object, in stage units (px at 100%) */
  x: number
  y: number
  w: number
  h: number
  /** degrees, clockwise */
  rotation: number
  visible: boolean
  locked: boolean
  /** students may drag it in the player */
  draggable: boolean
  props: Record<string, PropValue>
  /** prop (or x, y, w, h, rotation, visible) -> formula */
  bind: Record<string, string>
}

export type ControlType = 'slider' | 'number' | 'toggle' | 'select' | 'button'
export type ControlAction = 'start' | 'pause' | 'toggle' | 'reset' | 'record' | 'clear' | 'set'

export interface SimControl {
  id: string
  type: ControlType
  label: string
  /** the variable it changes (slider, number, toggle, select, a "set" button) */
  variable: string
  action: ControlAction
  /** a "set" button's value */
  value: number
  options: { label: string; value: number }[]
}

export type RuleAction = 'set' | 'pause' | 'message' | 'reset' | 'record'

export interface SimRule {
  id: string
  /** when this becomes true (it is checked every moment; it acts as it turns true) */
  when: string
  action: RuleAction
  variable: string
  expr: string
  message: string
}

export interface SimStage {
  width: number
  height: number
  background: string
  grid: boolean
  gridSize: number
}

export interface SimSettings {
  autoplay: boolean
  speed: number
  showTime: boolean
  showToolbar: boolean
  /**
   * The slider that moves to and fro by itself while it plays, so a simulation changed only by its
   * sliders still shows what happens: a variable's name, '' for none; missing = automatic (the
   * first slider, when nothing else moves with time)
   */
  sweep?: string
}

export interface SimDoc {
  schema: 1
  stage: SimStage
  settings: SimSettings
  variables: SimVariable[]
  derived: SimDerived[]
  objects: SimObject[]
  controls: SimControl[]
  rules: SimRule[]
}

export const SUBJECTS: { key: string; label: string }[] = [
  { key: 'physics', label: 'Physics' },
  { key: 'mathematics', label: 'Mathematics' },
  { key: 'geography', label: 'Geography' },
  { key: 'economics', label: 'Economics' },
  { key: 'chemistry', label: 'Chemistry' },
  { key: 'biology', label: 'Biology' },
  { key: 'agriculture', label: 'Agriculture' },
  { key: 'ict', label: 'ICT' },
  { key: 'other', label: 'Other' }
]

export const subjectLabel = (key: string | null | undefined): string =>
  SUBJECTS.find(s => s.key === key)?.label || 'Other'

export function emptyDoc(): SimDoc {
  return {
    schema: 1,
    stage: { width: 800, height: 450, background: '#ffffff', grid: false, gridSize: 25 },
    settings: { autoplay: true, speed: 1, showTime: true, showToolbar: true },
    variables: [],
    derived: [],
    objects: [],
    controls: [],
    rules: []
  }
}

let seq = 0
export const newId = (prefix = 'o'): string =>
  `${prefix}${Date.now().toString(36)}${(seq++).toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`
