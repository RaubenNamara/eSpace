/**
 * Light: a ray box whose beam is traced through mirrors (reflection), lenses (thin-lens rule) and
 * glass blocks / prisms (Snell's law, with total internal reflection). Everything is worked out in
 * stage coordinates each frame.
 */
import { registerComponent, num, str, bool, color, label, toWorld, fmt, type ObjRt, type SimCtx } from '../registry'

type V = { x: number; y: number }
const sub = (a: V, b: V): V => ({ x: a.x - b.x, y: a.y - b.y })
const dot = (a: V, b: V) => a.x * b.x + a.y * b.y
const norm = (a: V): V => { const l = Math.hypot(a.x, a.y) || 1; return { x: a.x / l, y: a.y / l } }

/** the reflecting / bending line of a mirror or lens: along its own height */
function vline(rt: ObjRt): [V, V] {
  return [toWorld(rt, 0, -rt.h / 2), toWorld(rt, 0, rt.h / 2)]
}
function polyOf(rt: ObjRt): V[] {
  const w = rt.w / 2, h = rt.h / 2
  if (rt.def.type === 'prism') return [toWorld(rt, 0, -h), toWorld(rt, w, h), toWorld(rt, -w, h)]
  if (rt.def.type === 'semicircle') {
    const pts: V[] = []
    for (let i = 0; i <= 24; i++) { const a = Math.PI + i * Math.PI / 24; pts.push(toWorld(rt, Math.cos(a) * w, h + Math.sin(a) * rt.h)) }
    return pts
  }
  return [toWorld(rt, -w, -h), toWorld(rt, w, -h), toWorld(rt, w, h), toWorld(rt, -w, h)]
}

/** where a ray from p going d meets segment ab: distance along the ray and position along ab (0..1) */
function hit(p: V, d: V, a: V, b: V): { t: number; u: number } | null {
  const e = sub(b, a)
  const den = d.x * e.y - d.y * e.x
  if (Math.abs(den) < 1e-12) return null
  const w = sub(a, p)
  const t = (w.x * e.y - w.y * e.x) / den
  const u = (w.x * d.y - w.y * d.x) / den
  if (t < 1e-6 || u < 0 || u > 1) return null
  return { t, u }
}

export interface RayPath { pts: V[]; first: { point: V; normal: V; inc: number; out: number; kind: string } | null; tir: boolean }

function trace(ray: ObjRt, ctx: SimCtx): RayPath {
  const start = toWorld(ray, ray.w / 2, 0)
  const ang = ray.rotation * Math.PI / 180
  let p: V = start
  let d: V = { x: Math.cos(ang), y: Math.sin(ang) }
  const pts: V[] = [p]
  let first: RayPath['first'] = null
  let tir = false
  const optics = ctx.rts.filter(r => r.visible && r !== ray && ['mirror', 'curvedMirror', 'lens', 'glassBlock', 'prism', 'semicircle'].includes(r.def.type))
  for (let bounce = 0; bounce < 40; bounce++) {
    let best: { t: number; rt: ObjRt; a: V; b: V; u: number } | null = null
    for (const o of optics) {
      if (o.def.type === 'mirror' || o.def.type === 'curvedMirror' || o.def.type === 'lens') {
        const [a, b] = vline(o)
        const h = hit(p, d, a, b)
        if (h && (!best || h.t < best.t)) best = { t: h.t, rt: o, a, b, u: h.u }
      } else {
        const poly = polyOf(o)
        for (let i = 0; i < poly.length; i++) {
          const a = poly[i], b = poly[(i + 1) % poly.length]
          const h = hit(p, d, a, b)
          if (h && (!best || h.t < best.t)) best = { t: h.t, rt: o, a, b, u: h.u }
        }
      }
    }
    if (!best) {
      const far = 4000
      pts.push({ x: p.x + d.x * far, y: p.y + d.y * far })
      break
    }
    const q = { x: p.x + d.x * best.t, y: p.y + d.y * best.t }
    pts.push(q)
    const e = norm(sub(best.b, best.a))
    let n: V = { x: -e.y, y: e.x }
    if (dot(n, d) > 0) n = { x: -n.x, y: -n.y } // n faces the incoming ray
    const inc = Math.acos(Math.min(1, Math.abs(dot(d, n)))) * 180 / Math.PI
    const kind = best.rt.def.type
    let nd: V
    if (kind === 'mirror' || kind === 'curvedMirror') {
      nd = norm({ x: d.x - 2 * dot(d, n) * n.x, y: d.y - 2 * dot(d, n) * n.y })
      if (kind === 'curvedMirror') {
        // a concave mirror brings rays parallel to its axis together at its focus (f), a convex one spreads them
        const f = num(best.rt, 'focal', 100) * (str(best.rt, 'shape', 'concave') === 'convex' ? -1 : 1)
        const hgt = (best.u - 0.5) * best.rt.h
        nd = bend(nd, e, hgt, f)
      }
    } else if (kind === 'lens') {
      const f = num(best.rt, 'focal', 120) * (str(best.rt, 'shape', 'convex') === 'concave' ? -1 : 1)
      const hgt = (best.u - 0.5) * best.rt.h
      nd = bend(d, e, hgt, f)
    } else {
      const nGlass = Math.max(1, num(best.rt, 'n', 1.5))
      // inside the glass when the ray leaves through this edge
      const poly = polyOf(best.rt)
      const centre = poly.reduce((s, v) => ({ x: s.x + v.x / poly.length, y: s.y + v.y / poly.length }), { x: 0, y: 0 })
      const outward = dot(sub(q, centre), { x: -e.y, y: e.x }) >= 0 ? { x: -e.y, y: e.x } : { x: e.y, y: -e.x }
      const entering = dot(d, outward) < 0
      const eta = entering ? 1 / nGlass : nGlass
      const cosi = -dot(d, n)
      const k = 1 - eta * eta * (1 - cosi * cosi)
      if (k < 0) {
        tir = true
        nd = norm({ x: d.x + 2 * cosi * n.x, y: d.y + 2 * cosi * n.y })
      } else {
        nd = norm({ x: eta * d.x + (eta * cosi - Math.sqrt(k)) * n.x, y: eta * d.y + (eta * cosi - Math.sqrt(k)) * n.y })
      }
    }
    if (!first) {
      const out = Math.acos(Math.min(1, Math.abs(dot(nd, n)))) * 180 / Math.PI
      first = { point: q, normal: n, inc, out, kind }
    }
    p = q
    d = nd
  }
  return { pts, first, tir }
}

/** thin-lens bending: the slope across the lens changes by -h/f */
function bend(d: V, along: V, h: number, f: number): V {
  const axis: V = { x: -along.y, y: along.x }
  const da = dot(d, axis), dl = dot(d, along)
  if (Math.abs(da) < 1e-9 || !Number.isFinite(f) || Math.abs(f) < 1e-6) return d
  const s = Math.sign(da)
  const slope = dl / Math.abs(da) - h / f
  return norm({ x: axis.x * s + along.x * slope, y: axis.y * s + along.y * slope })
}

registerComponent({
  type: 'ray', label: 'Light ray box', category: 'physics', size: [60, 26], world: true,
  icon: 'M3 9h6v6H3zM9 12h12',
  props: [
    { key: 'color', label: 'Light colour', type: 'color' },
    { key: 'width', label: 'Beam width', type: 'number', min: 1, max: 8, step: 0.5 },
    { key: 'showNormal', label: 'Show the normal', type: 'bool' },
    { key: 'showAngles', label: 'Show the angles', type: 'bool' }
  ],
  defaults: { color: '#f59e0b', width: 2.5, showNormal: true, showAngles: true },
  outputs: [
    { key: 'incidence', label: 'Angle of incidence', unit: '°' },
    { key: 'outAngle', label: 'Angle of reflection / refraction', unit: '°' },
    { key: 'hits', label: 'Surfaces met' },
    { key: 'tir', label: 'Total internal reflection (1/0)' }
  ],
  measure(rt, ctx) {
    const path = trace(rt, ctx)
    rt.state.path = path
    rt.out.incidence = path.first ? path.first.inc : NaN
    rt.out.outAngle = path.first ? path.first.out : NaN
    rt.out.hits = path.pts.length - 2
    rt.out.tir = path.tir ? 1 : 0
  },
  draw(g, rt) {
    const path: RayPath | undefined = rt.state.path
    if (path && path.pts.length > 1) {
      g.save()
      g.strokeStyle = color(rt, 'color', '#f59e0b'); g.lineWidth = num(rt, 'width', 2.5); g.lineJoin = 'round'
      g.shadowColor = color(rt, 'color', '#f59e0b'); g.shadowBlur = 6
      g.beginPath(); path.pts.forEach((p, i) => (i ? g.lineTo(p.x, p.y) : g.moveTo(p.x, p.y))); g.stroke()
      g.restore()
      // little arrows along the beam
      for (let i = 0; i < path.pts.length - 1; i++) {
        const a = path.pts[i], b = path.pts[i + 1]
        const L = Math.min(Math.hypot(b.x - a.x, b.y - a.y), 1200)
        const dir = norm(sub(b, a))
        const m = { x: a.x + dir.x * Math.min(L / 2, 80), y: a.y + dir.y * Math.min(L / 2, 80) }
        g.fillStyle = color(rt, 'color', '#f59e0b')
        g.beginPath(); g.moveTo(m.x + dir.x * 7, m.y + dir.y * 7); g.lineTo(m.x - dir.y * 5, m.y + dir.x * 5); g.lineTo(m.x + dir.y * 5, m.y - dir.x * 5); g.closePath(); g.fill()
      }
      const f = path.first
      if (f && bool(rt, 'showNormal')) {
        g.save(); g.setLineDash([5, 4]); g.strokeStyle = '#64748b'; g.lineWidth = 1.2
        g.beginPath(); g.moveTo(f.point.x - f.normal.x * 70, f.point.y - f.normal.y * 70); g.lineTo(f.point.x + f.normal.x * 70, f.point.y + f.normal.y * 70); g.stroke(); g.restore()
      }
      if (f && bool(rt, 'showAngles')) {
        label(g, `i = ${fmt(f.inc, 1)}°`, f.point.x + f.normal.x * 50 + 34, f.point.y + f.normal.y * 50 - 10, { size: 12, color: '#b45309', bold: true, bg: 'rgba(255,255,255,0.85)' })
        label(g, `${f.kind === 'mirror' || f.kind === 'curvedMirror' ? 'r' : 'r'} = ${fmt(f.out, 1)}°`, f.point.x - f.normal.x * 50 + 34, f.point.y - f.normal.y * 50 + 10, { size: 12, color: '#1d4ed8', bold: true, bg: 'rgba(255,255,255,0.85)' })
      }
    }
    // the ray box itself
    g.save(); g.translate(rt.x, rt.y); g.rotate(rt.rotation * Math.PI / 180)
    g.fillStyle = '#334155'; g.fillRect(-rt.w / 2, -rt.h / 2, rt.w, rt.h)
    g.fillStyle = color(rt, 'color', '#f59e0b'); g.fillRect(rt.w / 2 - 4, -3, 4, 6)
    g.restore()
  }
})

registerComponent({
  type: 'mirror', label: 'Plane mirror', category: 'physics', size: [14, 180],
  icon: 'M12 3v18M14 5l3-2M14 9l3-2M14 13l3-2M14 17l3-2',
  props: [{ key: 'color', label: 'Colour', type: 'color' }],
  defaults: { color: '#0ea5e9' },
  draw(g, rt) {
    g.strokeStyle = color(rt, 'color', '#0ea5e9'); g.lineWidth = 4
    g.beginPath(); g.moveTo(0, -rt.h / 2); g.lineTo(0, rt.h / 2); g.stroke()
    g.strokeStyle = '#64748b'; g.lineWidth = 1
    for (let y = -rt.h / 2; y < rt.h / 2; y += 10) { g.beginPath(); g.moveTo(2, y); g.lineTo(8, y - 6); g.stroke() }
  }
})

registerComponent({
  type: 'curvedMirror', label: 'Curved mirror', category: 'physics', size: [24, 200],
  icon: 'M10 3c6 4 6 14 0 18',
  props: [
    { key: 'shape', label: 'Kind', type: 'select', options: [{ value: 'concave', label: 'Concave' }, { value: 'convex', label: 'Convex' }] },
    { key: 'focal', label: 'Focal length', type: 'number', min: 10, max: 1000, unit: 'units' },
    { key: 'showFocus', label: 'Show focus (F)', type: 'bool' }
  ],
  defaults: { shape: 'concave', focal: 120, showFocus: true },
  draw(g, rt) {
    const concave = str(rt, 'shape', 'concave') !== 'convex'
    const bulge = concave ? 8 : -8
    g.strokeStyle = '#0ea5e9'; g.lineWidth = 4
    g.beginPath(); g.moveTo(bulge, -rt.h / 2); g.quadraticCurveTo(-bulge, 0, bulge, rt.h / 2); g.stroke()
    if (bool(rt, 'showFocus')) {
      const f = num(rt, 'focal', 120)
      g.save(); g.setLineDash([3, 4]); g.strokeStyle = '#94a3b8'; g.beginPath(); g.moveTo(-f * 2.2, 0); g.lineTo(f * 0.3, 0); g.stroke(); g.restore()
      const fx = concave ? -f : f
      g.fillStyle = '#0f172a'; g.beginPath(); g.arc(fx, 0, 3, 0, Math.PI * 2); g.fill()
      label(g, 'F', fx, 12, { size: 11, bold: true })
    }
  }
})

registerComponent({
  type: 'lens', label: 'Lens', category: 'physics', size: [30, 180],
  icon: 'M12 3c4 5 4 13 0 18c-4-5-4-13 0-18z',
  props: [
    { key: 'shape', label: 'Kind', type: 'select', options: [{ value: 'convex', label: 'Converging (convex)' }, { value: 'concave', label: 'Diverging (concave)' }] },
    { key: 'focal', label: 'Focal length', type: 'number', min: 10, max: 1000, unit: 'units' },
    { key: 'showFocus', label: 'Show the foci and axis', type: 'bool' }
  ],
  defaults: { shape: 'convex', focal: 120, showFocus: true },
  outputs: [{ key: 'power', label: 'Power (1/f)' }],
  measure(rt) { rt.out.power = 1 / (num(rt, 'focal', 120) * (str(rt, 'shape') === 'concave' ? -1 : 1)) },
  draw(g, rt) {
    const convex = str(rt, 'shape', 'convex') !== 'concave'
    const w = rt.w / 2, h = rt.h / 2
    g.beginPath()
    if (convex) { g.moveTo(0, -h); g.quadraticCurveTo(w * 1.6, 0, 0, h); g.quadraticCurveTo(-w * 1.6, 0, 0, -h) }
    else { g.moveTo(-w, -h); g.lineTo(w, -h); g.quadraticCurveTo(0, 0, w, h); g.lineTo(-w, h); g.quadraticCurveTo(0, 0, -w, -h) }
    g.fillStyle = 'rgba(125,211,252,0.45)'; g.fill(); g.strokeStyle = '#0284c7'; g.lineWidth = 1.5; g.stroke()
    if (bool(rt, 'showFocus')) {
      const f = num(rt, 'focal', 120)
      g.save(); g.setLineDash([3, 4]); g.strokeStyle = '#94a3b8'; g.beginPath(); g.moveTo(-f * 2.4, 0); g.lineTo(f * 2.4, 0); g.stroke(); g.restore()
      for (const s of [-1, 1]) { g.fillStyle = '#0f172a'; g.beginPath(); g.arc(s * f, 0, 3, 0, Math.PI * 2); g.fill(); label(g, 'F', s * f, 12, { size: 11, bold: true }) }
    }
  }
})

const glassProps = [
  { key: 'n', label: 'Refractive index', type: 'number' as const, min: 1, max: 3, step: 0.01 },
  { key: 'tint', label: 'Colour', type: 'color' as const },
  { key: 'showN', label: 'Show n', type: 'bool' as const }
]
const drawGlass = (g: CanvasRenderingContext2D, rt: ObjRt, path: () => void) => {
  path()
  g.fillStyle = color(rt, 'tint', 'rgba(147,197,253,0.4)'); g.fill()
  g.strokeStyle = '#2563eb'; g.lineWidth = 1.5; g.stroke()
  if (bool(rt, 'showN')) label(g, `n = ${fmt(num(rt, 'n', 1.5), 2)}`, 0, rt.def.type === 'prism' ? rt.h / 4 : 0, { size: 12, color: '#1e3a8a' })
}

registerComponent({
  type: 'glassBlock', label: 'Glass block', category: 'physics', size: [200, 120],
  icon: 'M4 7h16v10H4z',
  props: glassProps,
  defaults: { n: 1.5, tint: 'rgba(147,197,253,0.4)', showN: true },
  draw(g, rt) { drawGlass(g, rt, () => { g.beginPath(); g.rect(-rt.w / 2, -rt.h / 2, rt.w, rt.h) }) }
})

registerComponent({
  type: 'prism', label: 'Prism', category: 'physics', size: [160, 140],
  icon: 'M12 4l9 16H3z',
  props: glassProps,
  defaults: { n: 1.5, tint: 'rgba(196,181,253,0.4)', showN: true },
  draw(g, rt) { drawGlass(g, rt, () => { g.beginPath(); g.moveTo(0, -rt.h / 2); g.lineTo(rt.w / 2, rt.h / 2); g.lineTo(-rt.w / 2, rt.h / 2); g.closePath() }) }
})

registerComponent({
  type: 'semicircle', label: 'Semicircular block', category: 'physics', size: [200, 100],
  icon: 'M3 17a9 9 0 0118 0z',
  props: glassProps,
  defaults: { n: 1.5, tint: 'rgba(147,197,253,0.4)', showN: true },
  draw(g, rt) { drawGlass(g, rt, () => { g.beginPath(); g.ellipse(0, rt.h / 2, rt.w / 2, rt.h, 0, Math.PI, Math.PI * 2); g.closePath() }) }
})
