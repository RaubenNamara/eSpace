/**
 * One-click helpers for the Studio: the steps a teacher would otherwise do by hand in three places
 * (add a variable, bind a part's setting to it, add a slider) done at once, and undone at once.
 */
import { newId, type SimDoc, type SimObject, type SimVariable } from './types'
import type { PropDef } from './registry'

const RESERVED = new Set(['t', 'pi', 'PI', 'e', 'true', 'false', 'playing', 'and', 'or', 'not', 'x'])

/** a name not yet used by a part, variable or derived value: base, base2, base3 ... */
export function freeName(doc: SimDoc, base: string): string {
  const used = new Set([...doc.objects.map(o => o.name), ...doc.variables.map(v => v.name), ...doc.derived.map(d => d.name)])
  let b = base.replace(/[^A-Za-z0-9_]/g, '')
  if (!/^[A-Za-z_]/.test(b)) b = 'v' + b
  b = b.slice(0, 30) || 'v'
  if (!used.has(b) && !RESERVED.has(b)) return b
  let i = 2
  while (used.has(`${b}${i}`)) i++
  return `${b}${i}`
}

/** "String length" -> "stringLength" (short and readable in formulas) */
export function nameFromLabel(label: string): string {
  const words = label.replace(/\(.*?\)/g, '').toLowerCase().match(/[a-z0-9]+/g) || ['value']
  return words.slice(0, 3).map((w, i) => (i ? w[0].toUpperCase() + w.slice(1) : w)).join('')
}

/** a step that suits the range: 0.01 for 0..1, 1 for 0..100, 10 for 0..2000 */
export function niceStep(min: number, max: number): number {
  const span = Math.abs(max - min) || 1
  const raw = span / 100
  const p = Math.pow(10, Math.floor(Math.log10(raw)))
  const n = raw / p
  return Number(((n < 2 ? 1 : n < 5 ? 2 : 5) * p).toPrecision(3))
}

/** the variable a part's setting is tied to by a slider, when it is simply that variable's name */
export function sliderVariableOf(doc: SimDoc, obj: SimObject, key: string): SimVariable | null {
  const f = (obj.bind[key] || '').trim()
  if (!f) return null
  const v = doc.variables.find(x => x.name === f)
  if (!v) return null
  return doc.controls.some(c => c.variable === v.name && (c.type === 'slider' || c.type === 'number')) ? v : null
}

/** Let students change this: a variable with the setting's value and range, the setting tied to it, a slider for it */
export function addSliderFor(doc: SimDoc, obj: SimObject, p: PropDef, current: number): SimVariable {
  const existing = sliderVariableOf(doc, obj, p.key)
  if (existing) return existing
  const value = Number.isFinite(current) ? current : 0
  let min = p.min ?? (value >= 0 ? 0 : value * 2)
  let max = p.max ?? (value > 0 ? value * 2 : value < 0 ? 0 : 10)
  // a narrower range that still holds the value is easier to use than the part's whole range
  if (p.min !== undefined && p.max !== undefined && value > 0 && p.max > value * 4 && p.min <= value / 4) { min = Math.max(p.min, 0); max = Math.min(p.max, niceRound(value * 3)) }
  if (min > value) min = value
  if (max < value) max = value
  if (max === min) max = min + 10
  const step = p.step ?? niceStep(min, max)
  const v: SimVariable = { name: freeName(doc, nameFromLabel(p.label)), label: p.label, value, min, max, step, unit: p.unit || '' }
  doc.variables.push(v)
  obj.bind[p.key] = v.name
  doc.controls.push({ id: newId('c'), type: 'slider', label: '', variable: v.name, action: 'set', value: 0, options: [] })
  return v
}

/** back to a fixed value: the setting keeps the variable's value; the slider (and the variable, if nothing else uses it) go */
export function removeSliderFor(doc: SimDoc, obj: SimObject, key: string): void {
  const v = sliderVariableOf(doc, obj, key)
  if (!v) return
  obj.props[key] = v.value
  delete obj.bind[key]
  const re = new RegExp(`(^|[^A-Za-z0-9_.])${v.name}(?![A-Za-z0-9_])`)
  const stillUsed = doc.objects.some(o => Object.values(o.bind).some(f => re.test(f))) ||
    doc.derived.some(d => re.test(d.expr)) || doc.rules.some(r => r.variable === v.name || re.test(r.when) || re.test(r.expr))
  if (stillUsed) return
  doc.controls = doc.controls.filter(c => c.variable !== v.name)
  doc.variables = doc.variables.filter(x => x !== v)
}

function niceRound(n: number): number {
  const p = Math.pow(10, Math.floor(Math.log10(Math.abs(n) || 1)))
  return Math.ceil(n / p) * p
}

/** a free place on the stage for a new box of w x h: down the right-hand side, then the top */
export function freeSpot(doc: SimDoc, w: number, h: number): { x: number; y: number } {
  const W = doc.stage.width, H = doc.stage.height
  const boxes = doc.objects.filter(o => o.type !== 'wire').map(o => ({ l: o.x - o.w / 2, r: o.x + o.w / 2, t: o.y - o.h / 2, b: o.y + o.h / 2 }))
  const free = (x: number, y: number) => boxes.every(b => x + w / 2 + 6 < b.l || x - w / 2 - 6 > b.r || y + h / 2 + 6 < b.t || y - h / 2 - 6 > b.b)
  for (let x = W - w / 2 - 12; x >= w / 2 + 12; x -= Math.max(20, w / 2)) {
    for (let y = h / 2 + 12; y <= H - h / 2 - 12; y += Math.max(16, h / 2)) if (free(x, y)) return { x: Math.round(x), y: Math.round(y) }
  }
  return { x: Math.round(W - w / 2 - 12), y: Math.round(h / 2 + 12) }
}

/** a Value display on the stage showing one of a part's values (bob.period) */
export function addReadoutFor(doc: SimDoc, obj: SimObject, out: { key: string; label: string; unit?: string }): SimObject {
  const at = freeSpot(doc, 170, 52)
  const o: SimObject = {
    id: newId(), type: 'readout', name: freeName(doc, `${obj.name}_${out.key}`), x: at.x, y: at.y, w: 170, h: 52, rotation: 0,
    visible: true, locked: false, draggable: false,
    props: { title: out.label, formula: `${obj.name}.${out.key}`, unit: out.unit || '', decimals: 2, color: '#1e3a8a', background: '#eff6ff' }, bind: {}
  }
  doc.objects.push(o)
  return o
}

/** a graph of one of a part's values against time */
export function addGraphFor(doc: SimDoc, obj: SimObject, out: { key: string; label: string; unit?: string }): SimObject {
  const at = freeSpot(doc, 300, 200)
  const unit = out.unit ? ` (${out.unit})` : ''
  const o: SimObject = {
    id: newId(), type: 'graph', name: freeName(doc, `${obj.name}_graph`), x: at.x, y: at.y, w: 300, h: 200, rotation: 0,
    visible: true, locked: false, draggable: false,
    props: { title: `${out.label} against time`, mode: 'time', x: 't', y1: `${obj.name}.${out.key}`, n1: out.label, c1: '#dc2626', xLabel: 'Time (s)', yLabel: `${out.label}${unit}`, auto: true, maxPoints: 400 }, bind: {}
  }
  doc.objects.push(o)
  return o
}
