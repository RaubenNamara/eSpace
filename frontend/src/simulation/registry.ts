/**
 * The component library. Each component type says what it is called, which category it is listed
 * under, the properties the inspector shows for it, the values it gives formulas (outputs: bob.angle),
 * how it moves (step) and how it is drawn (draw). New categories and components are added with
 * registerComponent() / registerCategory() - the editor lists whatever is registered.
 */
import type { PropValue, SimObject, SimStage } from './types'
import type { Scope } from './expr'

export interface PropDef {
  key: string
  label: string
  type: 'number' | 'color' | 'text' | 'bool' | 'select' | 'object' | 'formula'
  min?: number
  max?: number
  step?: number
  unit?: string
  options?: { value: string; label: string }[]
  /** for 'object': the component types that may be chosen */
  objectTypes?: string[]
  /** shown under its own heading in the inspector */
  group?: string
  /** can't be tied to a formula (text, colour and choice props can't anyway) */
  fixed?: boolean
  help?: string
}

export interface ObjRt {
  obj: SimObject
  def: ComponentDef
  /** the props as they are this moment: defaults, the teacher's values, then formulas */
  p: Record<string, PropValue>
  x: number
  y: number
  w: number
  h: number
  rotation: number
  visible: boolean
  state: Record<string, any>
  out: Record<string, number>
  resetSig: string
  /** a student is dragging it */
  dragging: boolean
}

export interface SimCtx {
  t: number
  playing: boolean
  editing: boolean
  scope: Scope
  stage: SimStage
  rts: ObjRt[]
  byName: Map<string, ObjRt>
  byId: Map<string, ObjRt>
  /** evaluate a formula against the current scope (graphs, tables, readouts) */
  evaluate: (formula: string, extra?: Scope) => number
  /** change one of the simulation's variables (a student dragging a point) */
  setVar: (name: string, value: number) => void
  isVar: (name: string) => boolean
}

/** Work done every frame across many objects (solving an electric circuit), after objects are placed */
type SystemFn = (ctx: SimCtx) => void
const SYSTEMS: SystemFn[] = []
export function registerSystem(fn: SystemFn): void {
  if (!SYSTEMS.includes(fn)) SYSTEMS.push(fn)
}
export const allSystems = (): SystemFn[] => SYSTEMS

export interface ComponentDef {
  type: string
  label: string
  category: string
  /** a short svg path (24x24 box) for the library */
  icon: string
  size: [number, number]
  props: PropDef[]
  defaults: Record<string, PropValue>
  outputs?: { key: string; label: string; unit?: string }[]
  /** changing one of these props starts its motion again (a pendulum's starting angle) */
  resetKeys?: string[]
  /** two ends (a and b) that wires connect to */
  terminals?: boolean
  /** drawn in stage coordinates (wires, rays, things placed on a coordinate plane) */
  world?: boolean
  /** keeps its proportions when resized */
  keepRatio?: boolean
  /** set state back to the start (also on Reset) */
  init?: (rt: ObjRt, ctx: SimCtx) => void
  /** after props are known and before step: may move the object (a point on a plane) */
  place?: (rt: ObjRt, ctx: SimCtx) => void
  /** dt seconds have passed (only while playing) */
  step?: (rt: ObjRt, dt: number, ctx: SimCtx) => void
  /** every frame, playing or not: outputs that don't need time */
  measure?: (rt: ObjRt, ctx: SimCtx) => void
  /** drawn centred on 0,0 with the object's rotation applied (unless world) */
  draw: (g: CanvasRenderingContext2D, rt: ObjRt, ctx: SimCtx) => void
  /** a student dragged it to stage point x, y (return true when handled) */
  drag?: (rt: ObjRt, x: number, y: number, ctx: SimCtx) => boolean
  /** a Record button / rule: take a reading (results tables) */
  record?: (rt: ObjRt, ctx: SimCtx) => void
  /** a Clear button: forget readings */
  clear?: (rt: ObjRt, ctx: SimCtx) => void
}

export interface CategoryDef {
  key: string
  label: string
}

const COMPONENTS = new Map<string, ComponentDef>()
const CATEGORIES: CategoryDef[] = []

export function registerCategory(cat: CategoryDef): void {
  if (!CATEGORIES.some(c => c.key === cat.key)) CATEGORIES.push(cat)
}

export function registerComponent(def: ComponentDef): void {
  COMPONENTS.set(def.type, def)
  if (!CATEGORIES.some(c => c.key === def.category)) CATEGORIES.push({ key: def.category, label: def.category })
}

export const getComponent = (type: string): ComponentDef | undefined => COMPONENTS.get(type)
export const allComponents = (): ComponentDef[] => [...COMPONENTS.values()]
export const allCategories = (): CategoryDef[] => [...CATEGORIES]

// ---- Reading props ----
export const num = (rt: ObjRt, key: string, fallback = 0): number => {
  const v = rt.p[key]
  const n = typeof v === 'number' ? v : typeof v === 'boolean' ? (v ? 1 : 0) : parseFloat(String(v))
  return Number.isFinite(n) ? n : fallback
}
export const str = (rt: ObjRt, key: string, fallback = ''): string => {
  const v = rt.p[key]
  return v === undefined || v === null ? fallback : String(v)
}
export const bool = (rt: ObjRt, key: string): boolean => {
  const v = rt.p[key]
  return typeof v === 'boolean' ? v : typeof v === 'number' ? v !== 0 : v === 'true' || v === '1'
}
export const color = (rt: ObjRt, key: string, fallback = '#334155'): string => {
  const v = String(rt.p[key] ?? '')
  return /^#[0-9a-f]{3,8}$/i.test(v) || /^rgba?\([\d\s.,%]+\)$/i.test(v) ? v : fallback
}

// ---- Geometry ----
/** a point given in the object's own frame (centred, unrotated) as a stage point */
export function toWorld(rt: ObjRt, lx: number, ly: number): { x: number; y: number } {
  const a = rt.rotation * Math.PI / 180
  const c = Math.cos(a), s = Math.sin(a)
  return { x: rt.x + lx * c - ly * s, y: rt.y + lx * s + ly * c }
}
export function toLocal(rt: ObjRt, wx: number, wy: number): { x: number; y: number } {
  const a = -rt.rotation * Math.PI / 180
  const c = Math.cos(a), s = Math.sin(a)
  const dx = wx - rt.x, dy = wy - rt.y
  return { x: dx * c - dy * s, y: dx * s + dy * c }
}
export function terminalPoint(rt: ObjRt, end: 'a' | 'b'): { x: number; y: number } {
  return toWorld(rt, end === 'a' ? -rt.w / 2 : rt.w / 2, 0)
}

/** a coordinate plane's mapping between its numbers and stage points */
export interface PlaneMap {
  toWorld: (x: number, y: number) => { x: number; y: number }
  toMath: (wx: number, wy: number) => { x: number; y: number }
  xMin: number; xMax: number; yMin: number; yMax: number
  left: number; top: number; width: number; height: number
}
export function planeMap(plane: ObjRt): PlaneMap {
  const xMin = num(plane, 'xMin', -10), xMax = num(plane, 'xMax', 10)
  const yMin = num(plane, 'yMin', -10), yMax = num(plane, 'yMax', 10)
  const left = plane.x - plane.w / 2, top = plane.y - plane.h / 2
  const sx = plane.w / ((xMax - xMin) || 1), sy = plane.h / ((yMax - yMin) || 1)
  return {
    toWorld: (x, y) => ({ x: left + (x - xMin) * sx, y: top + (yMax - y) * sy }),
    toMath: (wx, wy) => ({ x: xMin + (wx - left) / sx, y: yMax - (wy - top) / sy }),
    xMin, xMax, yMin, yMax, left, top, width: plane.w, height: plane.h
  }
}
/** the plane an object is placed on (its "plane" prop names it) */
export function planeOf(rt: ObjRt, ctx: SimCtx): PlaneMap | null {
  const name = str(rt, 'plane')
  const plane = name ? ctx.byName.get(name) : undefined
  return plane && plane.def.type === 'cartesian' ? planeMap(plane) : null
}

// ---- Drawing helpers ----
export function arrow(g: CanvasRenderingContext2D, x1: number, y1: number, x2: number, y2: number, col: string, width = 2, head = 10, both = false): void {
  g.save()
  g.strokeStyle = col
  g.fillStyle = col
  g.lineWidth = width
  g.lineCap = 'round'
  g.beginPath()
  g.moveTo(x1, y1)
  g.lineTo(x2, y2)
  g.stroke()
  const tip = (ax: number, ay: number, bx: number, by: number) => {
    const ang = Math.atan2(by - ay, bx - ax)
    g.beginPath()
    g.moveTo(bx, by)
    g.lineTo(bx - head * Math.cos(ang - 0.4), by - head * Math.sin(ang - 0.4))
    g.lineTo(bx - head * Math.cos(ang + 0.4), by - head * Math.sin(ang + 0.4))
    g.closePath()
    g.fill()
  }
  if (Math.hypot(x2 - x1, y2 - y1) > 1) {
    tip(x1, y1, x2, y2)
    if (both) tip(x2, y2, x1, y1)
  }
  g.restore()
}

export function label(g: CanvasRenderingContext2D, text: string, x: number, y: number, opts: { size?: number; color?: string; align?: CanvasTextAlign; base?: CanvasTextBaseline; bold?: boolean; bg?: string } = {}): void {
  if (!text) return
  g.save()
  g.font = `${opts.bold ? '600 ' : ''}${opts.size ?? 13}px system-ui, -apple-system, "Segoe UI", sans-serif`
  g.textAlign = opts.align ?? 'center'
  g.textBaseline = opts.base ?? 'middle'
  if (opts.bg) {
    const m = g.measureText(text)
    const hgt = (opts.size ?? 13) + 6
    const wid = m.width + 8
    const bx = opts.align === 'left' ? x - 4 : opts.align === 'right' ? x - wid + 4 : x - wid / 2
    const by = opts.base === 'top' ? y - 3 : opts.base === 'bottom' ? y - hgt + 3 : y - hgt / 2
    g.fillStyle = opts.bg
    roundRect(g, bx, by, wid, hgt, 4)
    g.fill()
  }
  g.fillStyle = opts.color ?? '#1f2937'
  g.fillText(text, x, y)
  g.restore()
}

export function roundRect(g: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number): void {
  const rr = Math.max(0, Math.min(r, Math.abs(w) / 2, Math.abs(h) / 2))
  g.beginPath()
  g.moveTo(x + rr, y)
  g.arcTo(x + w, y, x + w, y + h, rr)
  g.arcTo(x + w, y + h, x, y + h, rr)
  g.arcTo(x, y + h, x, y, rr)
  g.arcTo(x, y, x + w, y, rr)
  g.closePath()
}

/** a small deterministic random (the same "random" scenery every frame) */
export function seeded(seed: number): () => number {
  let s = (Math.abs(Math.floor(seed)) % 2147483646) + 1
  return () => (s = (s * 16807) % 2147483647) / 2147483647
}

export const fmt = (v: number, d = 2): string => (Number.isFinite(v) ? String(Number(v.toFixed(d))) : '-')

export const OUT_LABEL_COLOR = '#0f172a'
