/**
 * Electric circuits: batteries, switches, resistors, bulbs, meters and the wires between their ends.
 * Solved every frame by nodal analysis (node voltages from Kirchhoff's current law), so series and
 * parallel circuits both work. Each part gives current, voltage and power to formulas.
 */
import { registerComponent, registerSystem, num, str, bool, color, label, terminalPoint, fmt, type ObjRt, type SimCtx } from '../registry'

const TWO_ENDS = (g: CanvasRenderingContext2D, rt: ObjRt, gap: number) => {
  g.strokeStyle = '#1f2937'; g.lineWidth = 2.5
  g.beginPath(); g.moveTo(-rt.w / 2, 0); g.lineTo(-gap, 0); g.moveTo(gap, 0); g.lineTo(rt.w / 2, 0); g.stroke()
  g.fillStyle = '#1f2937'
  for (const x of [-rt.w / 2, rt.w / 2]) { g.beginPath(); g.arc(x, 0, 3.5, 0, Math.PI * 2); g.fill() }
}

const elecOut = [
  { key: 'current', label: 'Current', unit: 'A' },
  { key: 'voltage', label: 'Voltage across it', unit: 'V' },
  { key: 'power', label: 'Power', unit: 'W' }
]

registerComponent({
  type: 'battery', label: 'Battery', category: 'physics', size: [110, 50], terminals: true,
  icon: 'M3 12h6M9 7v10M13 9v6M13 12h8',
  props: [
    { key: 'emf', label: 'Voltage (e.m.f.)', type: 'number', min: 0, max: 1000, step: 0.1, unit: 'V' },
    { key: 'r', label: 'Internal resistance', type: 'number', min: 0.001, max: 100, step: 0.01, unit: 'Ω' },
    { key: 'cells', label: 'Cells drawn', type: 'number', min: 1, max: 6, step: 1 },
    { key: 'showValue', label: 'Show the voltage', type: 'bool' }
  ],
  defaults: { emf: 6, r: 0.1, cells: 2, showValue: true },
  outputs: elecOut,
  draw(g, rt) {
    const n = Math.max(1, Math.min(6, Math.round(num(rt, 'cells', 2))))
    const gap = n * 9
    TWO_ENDS(g, rt, gap)
    // each cell: short thick plate (-) then long thin plate (+); the + end is the right-hand end (b)
    for (let i = 0; i < n; i++) {
      const x = -gap + i * 18 + 4
      g.strokeStyle = '#1f2937'
      g.lineWidth = 5; g.beginPath(); g.moveTo(x, -8); g.lineTo(x, 8); g.stroke()
      g.lineWidth = 2; g.beginPath(); g.moveTo(x + 9, -16); g.lineTo(x + 9, 16); g.stroke()
    }
    label(g, '+', gap + 6, -16, { size: 12, color: '#dc2626', bold: true })
    label(g, '-', -gap - 6, -16, { size: 13, color: '#1f2937', bold: true })
    if (bool(rt, 'showValue')) label(g, `${fmt(num(rt, 'emf', 6), 2)} V`, 0, rt.h / 2 + 2, { size: 12, bold: true })
  }
})

registerComponent({
  type: 'switch', label: 'Switch', category: 'physics', size: [100, 40], terminals: true,
  icon: 'M3 14h6l8-6M17 14h4',
  props: [{ key: 'closed', label: 'Closed (on)', type: 'bool', help: 'Tie it to a variable that a Toggle control changes' }],
  defaults: { closed: true },
  outputs: [{ key: 'closed', label: 'Closed (1/0)' }, ...elecOut],
  measure(rt) { rt.out.closed = bool(rt, 'closed') ? 1 : 0 },
  draw(g, rt) {
    const gap = rt.w * 0.22
    TWO_ENDS(g, rt, gap)
    g.strokeStyle = '#1f2937'; g.lineWidth = 2.5
    g.beginPath(); g.moveTo(-gap, 0)
    if (bool(rt, 'closed')) g.lineTo(gap, 0); else g.lineTo(gap * 0.8, -gap * 0.9)
    g.stroke()
    for (const x of [-gap, gap]) { g.beginPath(); g.arc(x, 0, 4, 0, Math.PI * 2); g.fillStyle = '#fff'; g.fill(); g.stroke() }
  }
})

registerComponent({
  type: 'resistor', label: 'Resistor', category: 'physics', size: [110, 36], terminals: true,
  icon: 'M3 12h4l2-4 3 8 3-8 2 4h4',
  props: [
    { key: 'R', label: 'Resistance', type: 'number', min: 0.01, max: 1e6, step: 0.1, unit: 'Ω' },
    { key: 'variable', label: 'Variable (rheostat)', type: 'bool' },
    { key: 'showValue', label: 'Show the value', type: 'bool' }
  ],
  defaults: { R: 10, variable: false, showValue: true },
  outputs: elecOut,
  draw(g, rt) {
    const bw = Math.min(56, rt.w * 0.55)
    TWO_ENDS(g, rt, bw / 2)
    g.strokeStyle = '#1f2937'; g.lineWidth = 2.5; g.fillStyle = '#fef3c7'
    g.beginPath(); g.rect(-bw / 2, -9, bw, 18); g.fill(); g.stroke()
    if (bool(rt, 'variable')) {
      g.lineWidth = 2; g.beginPath(); g.moveTo(-bw / 2 - 4, 14); g.lineTo(bw / 2 + 4, -14); g.stroke()
      g.beginPath(); g.moveTo(bw / 2 + 4, -14); g.lineTo(bw / 2 - 4, -12); g.moveTo(bw / 2 + 4, -14); g.lineTo(bw / 2 + 2, -6); g.stroke()
    }
    if (bool(rt, 'showValue')) label(g, `${fmt(num(rt, 'R', 10), 2)} Ω`, 0, rt.h / 2 + 4, { size: 12, bold: true })
  }
})

registerComponent({
  type: 'bulb', label: 'Bulb', category: 'physics', size: [80, 80], terminals: true,
  icon: 'M9 18h6M10 21h4M12 3a6 6 0 00-3 11v2h6v-2a6 6 0 00-3-11z',
  props: [
    { key: 'R', label: 'Resistance', type: 'number', min: 0.1, max: 10000, step: 0.1, unit: 'Ω' },
    { key: 'rated', label: 'Power at full brightness', type: 'number', min: 0.01, max: 1000, step: 0.01, unit: 'W' },
    { key: 'glow', label: 'Glow colour', type: 'color' }
  ],
  defaults: { R: 6, rated: 6, glow: '#facc15' },
  outputs: [...elecOut, { key: 'brightness', label: 'Brightness (0 to 1)' }],
  draw(g, rt) {
    const r = Math.min(rt.w, rt.h) * 0.32
    TWO_ENDS(g, rt, r)
    const b = Math.max(0, Math.min(1, rt.out.brightness ?? 0))
    if (b > 0.01) {
      g.save(); g.globalAlpha = 0.25 + 0.5 * b
      g.fillStyle = color(rt, 'glow', '#facc15'); g.shadowColor = color(rt, 'glow', '#facc15'); g.shadowBlur = 30 * b
      g.beginPath(); g.arc(0, 0, r * (1 + b * 0.6), 0, Math.PI * 2); g.fill(); g.restore()
    }
    g.beginPath(); g.arc(0, 0, r, 0, Math.PI * 2)
    g.fillStyle = b > 0.01 ? `rgba(254,240,138,${0.4 + 0.6 * b})` : '#f8fafc'; g.fill()
    g.strokeStyle = '#1f2937'; g.lineWidth = 2.5; g.stroke()
    const k = r * 0.7
    g.lineWidth = 2; g.beginPath(); g.moveTo(-k, -k); g.lineTo(k, k); g.moveTo(-k, k); g.lineTo(k, -k); g.stroke()
  }
})

// A wire from one end of a part to an end of another (made with the editor's Connect tool)
registerComponent({
  type: 'wire', label: 'Wire', category: 'physics', size: [100, 6], world: true,
  icon: 'M4 18c4-10 12-2 16-12',
  props: [
    { key: 'from', label: 'From', type: 'object', fixed: true },
    { key: 'fromEnd', label: 'From end', type: 'select', fixed: true, options: [{ value: 'a', label: 'Left end' }, { value: 'b', label: 'Right end' }] },
    { key: 'to', label: 'To', type: 'object', fixed: true },
    { key: 'toEnd', label: 'To end', type: 'select', fixed: true, options: [{ value: 'a', label: 'Left end' }, { value: 'b', label: 'Right end' }] },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'route', label: 'Route', type: 'select', options: [{ value: 'square', label: 'Square corners' }, { value: 'straight', label: 'Straight' }] },
    { key: 'showFlow', label: 'Show the current flowing', type: 'bool' }
  ],
  defaults: { from: '', fromEnd: 'b', to: '', toEnd: 'a', color: '#1f2937', route: 'square', showFlow: true },
  place(rt, ctx) {
    const pts = wirePts(rt, ctx)
    rt.state.pts = pts
    if (pts.length) {
      const xs = pts.map(p => p.x), ys = pts.map(p => p.y)
      rt.x = (Math.min(...xs) + Math.max(...xs)) / 2; rt.y = (Math.min(...ys) + Math.max(...ys)) / 2
      rt.w = Math.max(8, Math.max(...xs) - Math.min(...xs)); rt.h = Math.max(8, Math.max(...ys) - Math.min(...ys))
    }
    rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const pts: { x: number; y: number }[] = rt.state.pts || []
    if (pts.length < 2) return
    g.strokeStyle = color(rt, 'color', '#1f2937'); g.lineWidth = 2.5; g.lineJoin = 'round'
    g.beginPath(); pts.forEach((p, i) => (i ? g.lineTo(p.x, p.y) : g.moveTo(p.x, p.y))); g.stroke()
    const I = rt.state.current ?? 0
    if (bool(rt, 'showFlow') && Math.abs(I) > 1e-4) {
      // dots moving along the wire, faster for a bigger current (conventional current, + to -)
      let total = 0
      const segs = pts.slice(1).map((p, i) => { const L = Math.hypot(p.x - pts[i].x, p.y - pts[i].y); total += L; return L })
      const off = ((ctx.t * Math.min(120, 25 + Math.abs(I) * 30)) % 24) * Math.sign(I)
      g.fillStyle = '#f59e0b'
      for (let d = ((off % 24) + 24) % 24; d < total; d += 24) {
        let left = d, i = 0
        while (i < segs.length && left > segs[i]) { left -= segs[i]; i++ }
        if (i >= segs.length) break
        const a = pts[i], b = pts[i + 1], k = left / (segs[i] || 1)
        g.beginPath(); g.arc(a.x + (b.x - a.x) * k, a.y + (b.y - a.y) * k, 2.5, 0, Math.PI * 2); g.fill()
      }
    }
  }
})

function wirePts(rt: ObjRt, ctx: SimCtx): { x: number; y: number }[] {
  const a = ctx.byName.get(str(rt, 'from')), b = ctx.byName.get(str(rt, 'to'))
  if (!a || !b || !a.def.terminals || !b.def.terminals) return []
  const p = terminalPoint(a, str(rt, 'fromEnd', 'b') === 'a' ? 'a' : 'b')
  const q = terminalPoint(b, str(rt, 'toEnd', 'a') === 'a' ? 'a' : 'b')
  if (str(rt, 'route', 'square') === 'straight') return [p, q]
  return Math.abs(q.x - p.x) > Math.abs(q.y - p.y) ? [p, { x: q.x, y: p.y }, q] : [p, { x: p.x, y: q.y }, q]
}

// ---- Solving ----
type Edge = { rt: ObjRt; a: number; b: number; g: number; src: number; kind: string }

function solveCircuits(ctx: SimCtx): void {
  const parts = ctx.rts.filter(r => r.def.terminals)
  if (!parts.length) return
  for (const p of parts) { p.out.current = 0; p.out.voltage = 0; p.out.power = 0; if (p.def.type === 'bulb') p.out.brightness = 0 }
  const wires = ctx.rts.filter(r => r.def.type === 'wire')
  // union-find over part ends: a wire joins two ends into one node
  const parent = new Map<string, string>()
  const find = (k: string): string => { let r = k; while (parent.get(r) && parent.get(r) !== r) r = parent.get(r)!; parent.set(k, r); return r }
  const union = (x: string, y: string) => { const a = find(x), b = find(y); if (a !== b) parent.set(a, b) }
  for (const p of parts) { parent.set(`${p.obj.id}:a`, `${p.obj.id}:a`); parent.set(`${p.obj.id}:b`, `${p.obj.id}:b`) }
  const wireEnds: { rt: ObjRt; ka: string; kb: string }[] = []
  for (const w of wires) {
    const a = ctx.byName.get(str(w, 'from')), b = ctx.byName.get(str(w, 'to'))
    if (!a || !b || !a.def.terminals || !b.def.terminals) continue
    const ka = `${a.obj.id}:${str(w, 'fromEnd', 'b') === 'a' ? 'a' : 'b'}`, kb = `${b.obj.id}:${str(w, 'toEnd', 'a') === 'a' ? 'a' : 'b'}`
    union(ka, kb)
    wireEnds.push({ rt: w, ka, kb })
  }
  const nodeIdx = new Map<string, number>()
  const idx = (k: string) => { const r = find(k); if (!nodeIdx.has(r)) nodeIdx.set(r, nodeIdx.size); return nodeIdx.get(r)! }
  const edges: Edge[] = []
  for (const p of parts) {
    const a = idx(`${p.obj.id}:a`), b = idx(`${p.obj.id}:b`)
    const t = p.def.type
    if (t === 'battery') edges.push({ rt: p, a, b, g: 1 / Math.max(0.001, num(p, 'r', 0.1)), src: num(p, 'emf', 6), kind: t })
    else if (t === 'switch') { if (bool(p, 'closed')) edges.push({ rt: p, a, b, g: 1e4, src: 0, kind: t }) }
    else if (t === 'resistor' || t === 'bulb') edges.push({ rt: p, a, b, g: 1 / Math.max(0.001, num(p, 'R', 10)), src: 0, kind: t })
    else if (t === 'meter') {
      const k = str(p, 'kind', 'formula')
      if (k === 'ammeter') edges.push({ rt: p, a, b, g: 1e4, src: 0, kind: 'ammeter' })
      else if (k === 'voltmeter') edges.push({ rt: p, a, b, g: 1e-7, src: 0, kind: 'voltmeter' })
    }
  }
  const N = nodeIdx.size
  if (N < 2 || N > 200 || !edges.length) return
  // G v = I, with each battery as its Norton equivalent (emf/r pushed into its + end, b)
  const G: number[][] = Array.from({ length: N }, () => new Array(N).fill(0))
  const I = new Array(N).fill(0)
  for (const e of edges) {
    G[e.a][e.a] += e.g; G[e.b][e.b] += e.g; G[e.a][e.b] -= e.g; G[e.b][e.a] -= e.g
    if (e.src) { I[e.b] += e.src * e.g; I[e.a] -= e.src * e.g }
  }
  // a tiny leak to ground keeps parts not connected to anything solvable
  for (let i = 0; i < N; i++) G[i][i] += 1e-9
  G[0][0] += 1
  const v = gauss(G, I)
  if (!v) return
  for (const e of edges) {
    const vab = v[e.b] - v[e.a]
    const cur = e.kind === 'battery' ? (e.src - vab) * e.g : -vab * e.g
    const p = e.rt
    p.out.current = Math.abs(cur) < 1e-9 ? 0 : Math.abs(cur)
    p.out.voltage = Math.abs(vab) < 1e-9 ? 0 : Math.abs(vab)
    const pw = e.kind === 'battery' ? Math.abs(cur * e.src) : Math.abs(cur * vab)
    p.out.power = pw < 1e-9 ? 0 : pw
    p.state.signedCurrent = cur
    if (e.kind === 'bulb') p.out.brightness = Math.min(1, p.out.power / Math.max(0.01, num(p, 'rated', 6)))
  }
  // each wire carries the current of the part at its start end (flow direction only - shown as moving dots)
  for (const w of wireEnds) {
    const part = ctx.byName.get(str(w.rt, 'from'))
    const sc = part?.state.signedCurrent ?? 0
    const end = str(w.rt, 'fromEnd', 'b')
    w.rt.state.current = end === 'b' ? sc : -sc
  }
}

function gauss(A: number[][], b: number[]): number[] | null {
  const n = b.length
  const M = A.map((row, i) => [...row, b[i]])
  for (let c = 0; c < n; c++) {
    let p = c
    for (let r = c + 1; r < n; r++) if (Math.abs(M[r][c]) > Math.abs(M[p][c])) p = r
    if (Math.abs(M[p][c]) < 1e-14) return null
    if (p !== c) { const t = M[p]; M[p] = M[c]; M[c] = t }
    for (let r = c + 1; r < n; r++) {
      const f = M[r][c] / M[c][c]
      if (f) for (let k = c; k <= n; k++) M[r][k] -= f * M[c][k]
    }
  }
  const x = new Array(n).fill(0)
  for (let r = n - 1; r >= 0; r--) {
    let s = M[r][n]
    for (let k = r + 1; k < n; k++) s -= M[r][k] * x[k]
    x[r] = s / M[r][r]
  }
  return x.every(Number.isFinite) ? x : null
}

registerSystem(solveCircuits)
