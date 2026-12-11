/**
 * Runs a simulation: its variables, time, the objects' motion, formulas, rules, graphs and tables.
 * The same engine draws the editor's canvas (editing: nothing moves) and the students' player.
 */
import './components'
import { getComponent, allSystems, type ObjRt, type SimCtx } from './registry'
import { compile, type Scope } from './expr'
import type { SimDoc, SimObject, SimVariable, PropValue } from './types'

const BOX_KEYS = ['x', 'y', 'w', 'h', 'rotation'] as const

export class SimEngine {
  doc: SimDoc
  vars: Record<string, number> = {}
  t = 0
  playing = false
  editing: boolean
  rts: ObjRt[] = []
  byId = new Map<string, ObjRt>()
  byName = new Map<string, ObjRt>()
  scope: Scope = {}
  ctx: SimCtx
  /** a rule's message for the student ("The bulb is too bright!") */
  onMessage: ((text: string) => void) | null = null
  /** something students see changed (play state, a variable set by a rule or a drag) */
  onChange: (() => void) | null = null
  private ruleWas = new Map<string, boolean>()
  private varSet = new Set<string>()

  constructor(doc: SimDoc, opts: { editing?: boolean } = {}) {
    this.doc = doc
    this.editing = !!opts.editing
    const self = this
    this.ctx = {
      get t() { return self.t },
      get playing() { return self.playing },
      get editing() { return self.editing },
      get scope() { return self.scope },
      get stage() { return self.doc.stage },
      get rts() { return self.rts },
      get byName() { return self.byName },
      get byId() { return self.byId },
      evaluate: (f: string, extra?: Scope) => compile(f)(extra ? Object.assign(Object.create(null), self.scope, extra) : self.scope),
      setVar: (name: string, value: number) => self.setVar(name, value),
      isVar: (name: string) => self.varSet.has(name)
    } as SimCtx
    this.sync()
    this.reset()
  }

  /** Brings the objects in line with the document (the editor changes it as the teacher works) */
  sync(): void {
    this.stillCache = null
    const keep = new Map(this.rts.map(r => [r.obj.id, r]))
    const next: ObjRt[] = []
    for (const obj of this.doc.objects) {
      const def = getComponent(obj.type)
      if (!def) continue
      let rt = keep.get(obj.id)
      if (!rt || rt.def !== def) {
        rt = { obj, def, p: {}, x: obj.x, y: obj.y, w: obj.w, h: obj.h, rotation: obj.rotation, visible: obj.visible, state: {}, out: {}, resetSig: '', dragging: false }
        this.resolve(rt)
        rt.resetSig = this.resetSig(rt)
        def.init?.(rt, this.ctx)
      }
      rt.obj = obj
      next.push(rt)
    }
    this.rts = next
    this.byId = new Map(next.map(r => [r.obj.id, r]))
    this.byName = new Map(next.map(r => [r.obj.name, r]))
    this.varSet = new Set(this.doc.variables.map(v => v.name))
    for (const v of this.doc.variables) if (!(v.name in this.vars)) this.vars[v.name] = v.value
    for (const k of Object.keys(this.vars)) if (!this.varSet.has(k)) delete this.vars[k]
  }

  // ---- the slider that moves by itself while it plays ----
  private sweepPos: number | null = null
  private sweepDir = 1
  private sweepLast: number | null = null
  /** the student set that slider themselves: it stays theirs until Reset */
  private sweepTaken = false
  private stillCache: boolean | null = null

  /** nothing moves with time: no part with its own motion, no formula that uses t */
  isStill(): boolean {
    if (this.stillCache !== null) return this.stillCache
    const usesT = (f: unknown) => typeof f === 'string' && /(^|[^A-Za-z0-9_.])t([^A-Za-z0-9_(]|$)/.test(f)
    const d = this.doc
    const moving = this.rts.some(rt => !!rt.def.step) ||
      d.derived.some(x => usesT(x.expr)) ||
      d.rules.some(r => usesT(r.when) || usesT(r.expr)) ||
      d.objects.some(o => Object.values(o.bind || {}).some(usesT))
    this.stillCache = !moving
    return this.stillCache
  }

  /** which variable moves by itself while it plays, if any */
  sweepVariable(): SimVariable | null {
    const want = this.doc.settings.sweep
    if (want === '') return null
    let name = want
    if (name === undefined) {
      if (!this.isStill()) return null
      name = this.doc.controls.find(c => c.type === 'slider' && this.varSet.has(c.variable))?.variable
    }
    const v = name ? this.doc.variables.find(x => x.name === name) : undefined
    return v && v.max !== v.min ? v : null
  }

  /** a full sweep, one end to the other and back, takes about 8 s at 1x */
  private sweepStep(dt: number): void {
    const v = this.sweepVariable()
    if (!v || this.sweepTaken) return
    const lo = Math.min(v.min, v.max), hi = Math.max(v.min, v.max)
    const cur = this.vars[v.name]
    if (this.sweepLast !== null && cur !== this.sweepLast) { this.sweepTaken = true; return }
    if (this.sweepPos === null) this.sweepPos = cur
    let pos = this.sweepPos + this.sweepDir * ((hi - lo) / 4) * dt
    if (pos >= hi) { pos = hi; this.sweepDir = -1 }
    if (pos <= lo) { pos = lo; this.sweepDir = 1 }
    this.sweepPos = pos
    const st = v.step > 0 ? v.step : 0
    const shown = st ? Math.min(hi, Math.max(lo, Number((Math.round((pos - lo) / st) * st + lo).toFixed(6)))) : pos
    this.vars[v.name] = shown
    this.sweepLast = shown
  }

  /** Everything back to the start: variables, time, motion (recorded table rows are kept) */
  reset(): void {
    this.sweepPos = null
    this.sweepLast = null
    this.sweepDir = 1
    this.sweepTaken = false
    this.t = 0
    this.vars = {}
    for (const v of this.doc.variables) this.vars[v.name] = v.value
    this.ruleWas.clear()
    this.buildScope()
    for (const rt of this.rts) {
      const rows = rt.state.rows
      rt.state = rows ? { rows } : {}
      rt.out = {}
      this.resolve(rt)
      rt.resetSig = this.resetSig(rt)
      rt.def.init?.(rt, this.ctx)
    }
    this.frame(0)
    this.onChange?.()
  }

  setVar(name: string, value: number): void {
    const v = this.doc.variables.find(x => x.name === name)
    if (!v || !Number.isFinite(value)) return
    const lo = Math.min(v.min, v.max), hi = Math.max(v.min, v.max)
    this.vars[name] = Math.min(hi, Math.max(lo, value))
    this.onChange?.()
  }

  play(): void { if (!this.playing) { this.playing = true; this.onChange?.() } }
  pause(): void { if (this.playing) { this.playing = false; this.onChange?.() } }
  toggle(): void { if (this.playing) this.pause(); else this.play() }

  record(): void { for (const rt of this.rts) rt.def.record?.(rt, this.ctx) }
  clear(): void { for (const rt of this.rts) rt.def.clear?.(rt, this.ctx) }

  /** One moment: dt seconds of real time */
  frame(dt: number): void {
    const step = this.playing && !this.editing ? Math.min(0.1, Math.max(0, dt)) * Math.max(0.05, Math.min(5, this.doc.settings.speed || 1)) : 0
    if (step > 0) { this.t += step; this.sweepStep(step) }
    this.buildScope()
    for (const rt of this.rts) {
      this.resolve(rt)
      const sig = this.resetSig(rt)
      if (sig !== rt.resetSig) {
        rt.resetSig = sig
        rt.def.init?.(rt, this.ctx)
      }
    }
    for (const rt of this.rts) this.safe(() => rt.def.place?.(rt, this.ctx))
    for (const sys of allSystems()) this.safe(() => sys(this.ctx))
    if (step > 0) for (const rt of this.rts) this.safe(() => rt.def.step?.(rt, step, this.ctx))
    for (const rt of this.rts) this.safe(() => rt.def.measure?.(rt, this.ctx))
    this.buildScope()
    if (!this.editing) this.runRules()
  }

  private safe(fn: () => void): void {
    try { fn() } catch (e) { if (import.meta.env?.DEV) console.warn('Simulation component error', e) }
  }

  private buildScope(): void {
    const s: Scope = Object.create(null)
    s.t = this.t
    s.playing = this.playing ? 1 : 0
    for (const k in this.vars) s[k] = this.vars[k]
    for (const rt of this.rts) {
      const n = rt.obj.name
      for (const k in rt.out) s[`${n}.${k}`] = rt.out[k]
      s[`${n}.x`] = rt.x
      s[`${n}.y`] = rt.y
    }
    for (const d of this.doc.derived) {
      if (d.name) s[d.name] = compile(d.expr)(s)
    }
    this.scope = s
  }

  private resolve(rt: ObjRt): void {
    const o = rt.obj
    const p: Record<string, PropValue> = { ...rt.def.defaults, ...o.props }
    const bind = o.bind || {}
    for (const k in bind) {
      const f = bind[k]
      if (!f || !f.trim()) continue
      if ((BOX_KEYS as readonly string[]).includes(k) || k === 'visible') continue
      const v = compile(f)(this.scope)
      if (Number.isFinite(v)) p[k] = v
    }
    rt.p = p
    rt.x = this.boxVal(o, 'x'); rt.y = this.boxVal(o, 'y')
    rt.w = Math.max(1, this.boxVal(o, 'w')); rt.h = Math.max(1, this.boxVal(o, 'h'))
    rt.rotation = this.boxVal(o, 'rotation')
    rt.visible = o.visible !== false && (!bind.visible || !!compile(bind.visible)(this.scope))
  }

  private boxVal(o: SimObject, k: typeof BOX_KEYS[number]): number {
    const f = o.bind?.[k]
    if (f && f.trim()) {
      const v = compile(f)(this.scope)
      if (Number.isFinite(v)) return v
    }
    return Number(o[k]) || 0
  }

  private resetSig(rt: ObjRt): string {
    const keys = rt.def.resetKeys
    return keys ? keys.map(k => String(rt.p[k])).join('|') : ''
  }

  private runRules(): void {
    for (const r of this.doc.rules) {
      if (!r.when) continue
      const now = !!compile(r.when)(this.scope)
      const was = this.ruleWas.get(r.id) ?? false
      this.ruleWas.set(r.id, now)
      if (!now || was) continue
      switch (r.action) {
        case 'set': this.setVar(r.variable, compile(r.expr)(this.scope)); break
        case 'pause': this.pause(); break
        case 'reset': this.reset(); return
        case 'record': this.record(); break
        case 'message': if (r.message) this.onMessage?.(r.message); break
      }
    }
  }

  // ---- Drawing ----
  draw(g: CanvasRenderingContext2D, opts: { grid?: boolean; dark?: boolean } = {}): void {
    const st = this.doc.stage
    g.fillStyle = st.background || '#ffffff'
    g.fillRect(0, 0, st.width, st.height)
    if (opts.grid || st.grid) {
      const gs = Math.max(5, st.gridSize || 25)
      g.strokeStyle = opts.grid && !st.grid ? 'rgba(148,163,184,0.25)' : 'rgba(148,163,184,0.35)'
      g.lineWidth = 1
      g.beginPath()
      for (let x = gs; x < st.width; x += gs) { g.moveTo(x, 0); g.lineTo(x, st.height) }
      for (let y = gs; y < st.height; y += gs) { g.moveTo(0, y); g.lineTo(st.width, y) }
      g.stroke()
    }
    for (const rt of this.rts) {
      if (!rt.visible) continue
      g.save()
      try {
        if (!rt.def.world) {
          g.translate(rt.x, rt.y)
          if (rt.rotation) g.rotate(rt.rotation * Math.PI / 180)
        }
        rt.def.draw(g, rt, this.ctx)
      } catch (e) {
        if (import.meta.env?.DEV) console.warn('Simulation draw error', rt.obj.type, e)
      }
      g.restore()
    }
  }

  /** The object under a stage point (topmost first) */
  hitTest(x: number, y: number, filter?: (rt: ObjRt) => boolean, pad = 4): ObjRt | null {
    for (let i = this.rts.length - 1; i >= 0; i--) {
      const rt = this.rts[i]
      if (filter && !filter(rt)) continue
      if (!rt.visible && !this.editing) continue
      if (this.contains(rt, x, y, pad)) return rt
    }
    return null
  }

  contains(rt: ObjRt, x: number, y: number, pad = 4): boolean {
    if (rt.def.type === 'wire' || rt.def.type === 'segment') {
      const pts: { x: number; y: number }[] = rt.def.type === 'wire'
        ? (rt.state.pts || [])
        : (rt.state.ends ? [{ x: rt.state.ends[0], y: rt.state.ends[1] }, { x: rt.state.ends[2], y: rt.state.ends[3] }] : [])
      for (let i = 0; i < pts.length - 1; i++) if (distToSeg(x, y, pts[i], pts[i + 1]) <= pad + 4) return true
      return false
    }
    const a = -rt.rotation * Math.PI / 180
    const dx = x - rt.x, dy = y - rt.y
    const lx = dx * Math.cos(a) - dy * Math.sin(a), ly = dx * Math.sin(a) + dy * Math.cos(a)
    return Math.abs(lx) <= rt.w / 2 + pad && Math.abs(ly) <= rt.h / 2 + pad
  }
}

function distToSeg(px: number, py: number, a: { x: number; y: number }, b: { x: number; y: number }): number {
  const vx = b.x - a.x, vy = b.y - a.y
  const l2 = vx * vx + vy * vy
  const k = l2 ? Math.max(0, Math.min(1, ((px - a.x) * vx + (py - a.y) * vy) / l2)) : 0
  return Math.hypot(px - (a.x + vx * k), py - (a.y + vy * k))
}

/** A clean copy of a document with anything missing filled in (old or hand-made documents) */
export function normalizeDoc(raw: unknown): SimDoc {
  const d = (raw && typeof raw === 'object' ? raw : {}) as Partial<SimDoc>
  const num = (v: unknown, f: number) => (typeof v === 'number' && Number.isFinite(v) ? v : f)
  const s = (v: unknown, f = '') => (typeof v === 'string' ? v : f)
  const stage = (d.stage || {}) as Partial<SimDoc['stage']>
  const settings = (d.settings || {}) as Partial<SimDoc['settings']>
  return {
    schema: 1,
    stage: { width: Math.max(200, Math.min(2000, num(stage.width, 800))), height: Math.max(150, Math.min(1500, num(stage.height, 450))), background: s(stage.background, '#ffffff') || '#ffffff', grid: !!stage.grid, gridSize: num(stage.gridSize, 25) },
    settings: { autoplay: !!settings.autoplay, speed: num(settings.speed, 1), showTime: settings.showTime !== false, showToolbar: settings.showToolbar !== false, ...(typeof settings.sweep === 'string' ? { sweep: settings.sweep.slice(0, 40) } : {}) },
    variables: (Array.isArray(d.variables) ? d.variables : []).map(v => ({ name: s(v.name), label: s(v.label), value: num(v.value, 0), min: num(v.min, 0), max: num(v.max, 100), step: num(v.step, 1), unit: s(v.unit) })),
    derived: (Array.isArray(d.derived) ? d.derived : []).map(v => ({ name: s(v.name), label: s(v.label), expr: s(v.expr), unit: s(v.unit), decimals: num(v.decimals, 2) })),
    objects: (Array.isArray(d.objects) ? d.objects : []).filter(o => o && typeof o.type === 'string').map(o => ({
      id: s(o.id) || Math.random().toString(36).slice(2), type: o.type, name: s(o.name) || o.type,
      x: num(o.x, 100), y: num(o.y, 100), w: num(o.w, 100), h: num(o.h, 100), rotation: num(o.rotation, 0),
      visible: o.visible !== false, locked: !!o.locked, draggable: !!o.draggable,
      props: o.props && typeof o.props === 'object' ? { ...o.props } : {},
      bind: o.bind && typeof o.bind === 'object' ? { ...o.bind } : {}
    })),
    controls: (Array.isArray(d.controls) ? d.controls : []).map(c => ({ id: s(c.id) || Math.random().toString(36).slice(2), type: c.type || 'slider', label: s(c.label), variable: s(c.variable), action: c.action || 'set', value: num(c.value, 0), options: Array.isArray(c.options) ? c.options.map(o => ({ label: s(o.label), value: num(o.value, 0) })) : [] })),
    rules: (Array.isArray(d.rules) ? d.rules : []).map(r => ({ id: s(r.id) || Math.random().toString(36).slice(2), when: s(r.when), action: r.action || 'message', variable: s(r.variable), expr: s(r.expr), message: s(r.message) }))
  }
}
