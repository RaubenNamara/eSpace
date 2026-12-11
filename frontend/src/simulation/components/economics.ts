/**
 * Economics: demand and supply curves on a Cartesian plane (quantity across, price up), their
 * equilibrium, price controls, the production possibility curve and the circular flow of income.
 *
 * Demand:  P = a - b(Q - shift)    Supply:  P = c + d(Q - shift)   (a shift moves a curve to the right)
 */
import { registerCategory, registerComponent, num, str, bool, color, arrow, label, planeOf, roundRect, fmt, type ObjRt, type SimCtx, type PlaneMap } from '../registry'

registerCategory({ key: 'economics', label: 'Economics' })

const onPlane = { key: 'plane', label: 'On the plane', type: 'object' as const, objectTypes: ['cartesian'], fixed: true, help: 'A Cartesian plane with quantity across and price up' }

interface Line { a: number; b: number; s: number }
const demandOf = (rt: ObjRt): Line => ({ a: num(rt, 'intercept', 10), b: Math.max(1e-6, num(rt, 'slope', 1)), s: num(rt, 'shift') })
const supplyOf = (rt: ObjRt): Line => ({ a: num(rt, 'intercept', 1), b: Math.max(1e-6, num(rt, 'slope', 1)), s: num(rt, 'shift') })
const dP = (d: Line, q: number) => d.a - d.b * (q - d.s)
const sP = (s: Line, q: number) => s.a + s.b * (q - s.s)
const dQ = (d: Line, p: number) => d.s + (d.a - p) / d.b
const sQ = (s: Line, p: number) => s.s + (p - s.a) / s.b

function drawLine(g: CanvasRenderingContext2D, m: PlaneMap, f: (q: number) => number, col: string, name: string): void {
  g.save(); g.beginPath(); g.rect(m.left, m.top, m.width, m.height); g.clip()
  g.strokeStyle = col; g.lineWidth = 2.8; g.lineCap = 'round'
  const q0 = Math.max(0, m.xMin), q1 = m.xMax
  const a = m.toWorld(q0, f(q0)), b = m.toWorld(q1, f(q1))
  g.beginPath(); g.moveTo(a.x, a.y); g.lineTo(b.x, b.y); g.stroke()
  g.restore()
  // the curve's name near its right-hand end, inside the plane
  for (let k = 0.92; k > 0.1; k -= 0.04) {
    const q = m.xMin + (m.xMax - m.xMin) * k, p = f(q)
    if (p >= m.yMin && p <= m.yMax) { const w = m.toWorld(q, p); label(g, name, w.x + 6, w.y - 12, { size: 14, color: col, bold: true }); break }
  }
}

const curveProps = (intercept: number, slope: number, col: string, name: string) => ({ plane: '', intercept, slope, shift: 0, color: col, name })

registerComponent({
  type: 'demand', label: 'Demand curve', category: 'economics', size: [20, 20], world: true,
  icon: 'M5 5l14 14',
  props: [
    onPlane,
    { key: 'intercept', label: 'Price when nothing is bought (a)', type: 'number', step: 0.1 },
    { key: 'slope', label: 'Steepness (b)', type: 'number', min: 0.01, step: 0.05 },
    { key: 'shift', label: 'Shift right (+) or left (-)', type: 'number', step: 0.1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'name', label: 'Name', type: 'text' }
  ],
  defaults: curveProps(10, 1, '#2563eb', 'D'),
  place(rt, ctx) { const m = planeOf(rt, ctx); if (m) { const d = demandOf(rt); const p = m.toWorld(Math.max(0, m.xMin), dP(d, Math.max(0, m.xMin))); rt.x = p.x; rt.y = Math.max(m.top, Math.min(m.top + m.height, p.y)) } rt.w = rt.h = 14; rt.rotation = 0 },
  draw(g, rt, ctx) {
    const m = planeOf(rt, ctx)
    if (!m) { label(g, 'Choose a plane for this curve', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const d = demandOf(rt)
    drawLine(g, m, q => dP(d, q), color(rt, 'color', '#2563eb'), str(rt, 'name', 'D'))
  }
})

registerComponent({
  type: 'supply', label: 'Supply curve', category: 'economics', size: [20, 20], world: true,
  icon: 'M5 19L19 5',
  props: [
    onPlane,
    { key: 'intercept', label: 'Lowest price sellers accept (c)', type: 'number', step: 0.1 },
    { key: 'slope', label: 'Steepness (d)', type: 'number', min: 0.01, step: 0.05 },
    { key: 'shift', label: 'Shift right (+) or left (-)', type: 'number', step: 0.1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'name', label: 'Name', type: 'text' }
  ],
  defaults: curveProps(1, 1, '#dc2626', 'S'),
  place(rt, ctx) { const m = planeOf(rt, ctx); if (m) { const s = supplyOf(rt); const p = m.toWorld(Math.max(0, m.xMin), sP(s, Math.max(0, m.xMin))); rt.x = p.x; rt.y = Math.max(m.top, Math.min(m.top + m.height, p.y)) } rt.w = rt.h = 14; rt.rotation = 0 },
  draw(g, rt, ctx) {
    const m = planeOf(rt, ctx)
    if (!m) { label(g, 'Choose a plane for this curve', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const s = supplyOf(rt)
    drawLine(g, m, q => sP(s, q), color(rt, 'color', '#dc2626'), str(rt, 'name', 'S'))
  }
})

function curves(rt: ObjRt, ctx: SimCtx): { d: Line; s: Line } | null {
  const D = ctx.byName.get(str(rt, 'demand')), S = ctx.byName.get(str(rt, 'supply'))
  if (!D || !S || D.def.type !== 'demand' || S.def.type !== 'supply') return null
  return { d: demandOf(D), s: supplyOf(S) }
}

registerComponent({
  type: 'equilibrium', label: 'Equilibrium point', category: 'economics', size: [16, 16], world: true,
  icon: 'M5 5l14 14M5 19L19 5M12 10a2 2 0 100 4 2 2 0 000-4z',
  props: [
    onPlane,
    { key: 'demand', label: 'Demand curve', type: 'object', objectTypes: ['demand'], fixed: true },
    { key: 'supply', label: 'Supply curve', type: 'object', objectTypes: ['supply'], fixed: true },
    { key: 'showLines', label: 'Dashed lines to the axes', type: 'bool' },
    { key: 'showValues', label: 'Show P* and Q*', type: 'bool' },
    { key: 'color', label: 'Colour', type: 'color' }
  ],
  defaults: { plane: '', demand: '', supply: '', showLines: true, showValues: true, color: '#0f172a' },
  outputs: [{ key: 'price', label: 'Equilibrium price (P*)' }, { key: 'quantity', label: 'Equilibrium quantity (Q*)' }, { key: 'revenue', label: 'Total revenue (P* x Q*)' }],
  place(rt, ctx) {
    const c = curves(rt, ctx)
    const m = planeOf(rt, ctx)
    if (c) {
      const q = (c.d.a - c.s.a + c.d.b * c.d.s + c.s.b * c.s.s) / (c.d.b + c.s.b)
      const p = dP(c.d, q)
      rt.out.quantity = q; rt.out.price = p; rt.out.revenue = p * q
      if (m) { const w = m.toWorld(q, p); rt.x = w.x; rt.y = w.y }
    } else { rt.out.quantity = NaN; rt.out.price = NaN; rt.out.revenue = NaN }
    rt.w = rt.h = 16; rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const m = planeOf(rt, ctx)
    if (!m || !curves(rt, ctx)) { label(g, 'Choose the plane, demand and supply', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const q = rt.out.quantity, p = rt.out.price
    const col = color(rt, 'color', '#0f172a')
    if (bool(rt, 'showLines')) {
      const o = m.toWorld(Math.max(0, m.xMin), Math.max(0, m.yMin))
      g.save(); g.setLineDash([5, 4]); g.strokeStyle = col; g.lineWidth = 1.3
      g.beginPath(); g.moveTo(rt.x, rt.y); g.lineTo(rt.x, o.y); g.moveTo(rt.x, rt.y); g.lineTo(o.x, rt.y); g.stroke(); g.restore()
      if (bool(rt, 'showValues')) {
        label(g, `Q* = ${fmt(q, 2)}`, rt.x, o.y + 14, { size: 11, bold: true, bg: 'rgba(255,255,255,0.9)' })
        label(g, `P* = ${fmt(p, 2)}`, o.x + 4, rt.y - 10, { size: 11, bold: true, align: 'left', bg: 'rgba(255,255,255,0.9)' })
      }
    }
    g.beginPath(); g.arc(rt.x, rt.y, 6, 0, Math.PI * 2); g.fillStyle = col; g.fill(); g.strokeStyle = '#fff'; g.lineWidth = 2; g.stroke()
    label(g, 'E', rt.x + 12, rt.y - 10, { size: 13, bold: true, color: col })
  }
})

registerComponent({
  type: 'priceline', label: 'Price control line', category: 'economics', size: [20, 20], world: true,
  icon: 'M3 12h18M3 8h3M18 8h3',
  props: [
    onPlane,
    { key: 'demand', label: 'Demand curve', type: 'object', objectTypes: ['demand'], fixed: true },
    { key: 'supply', label: 'Supply curve', type: 'object', objectTypes: ['supply'], fixed: true },
    { key: 'price', label: 'Price set', type: 'number', step: 0.1 },
    { key: 'name', label: 'Name', type: 'text' },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'showGap', label: 'Show the shortage / surplus', type: 'bool' }
  ],
  defaults: { plane: '', demand: '', supply: '', price: 4, name: 'Price ceiling', color: '#7c3aed', showGap: true },
  outputs: [{ key: 'qd', label: 'Quantity demanded' }, { key: 'qs', label: 'Quantity supplied' }, { key: 'shortage', label: 'Shortage (0 if none)' }, { key: 'surplus', label: 'Surplus (0 if none)' }],
  place(rt, ctx) {
    const c = curves(rt, ctx)
    const p = num(rt, 'price', 4)
    if (c) {
      rt.out.qd = Math.max(0, dQ(c.d, p)); rt.out.qs = Math.max(0, sQ(c.s, p))
      rt.out.shortage = Math.max(0, rt.out.qd - rt.out.qs); rt.out.surplus = Math.max(0, rt.out.qs - rt.out.qd)
    }
    const m = planeOf(rt, ctx)
    if (m) { const w = m.toWorld(m.xMax, p); rt.x = w.x - 10; rt.y = w.y }
    rt.w = rt.h = 14; rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const m = planeOf(rt, ctx)
    if (!m) { label(g, 'Choose a plane for this line', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const p = num(rt, 'price', 4)
    const col = color(rt, 'color', '#7c3aed')
    const a = m.toWorld(Math.max(0, m.xMin), p), b = m.toWorld(m.xMax, p)
    g.strokeStyle = col; g.lineWidth = 2.2; g.beginPath(); g.moveTo(a.x, a.y); g.lineTo(b.x, b.y); g.stroke()
    label(g, `${str(rt, 'name')} (${fmt(p, 2)})`, b.x - 6, b.y - 12, { size: 11, bold: true, color: col, align: 'right', bg: 'rgba(255,255,255,0.9)' })
    if (bool(rt, 'showGap') && curves(rt, ctx)) {
      const q1 = Math.min(rt.out.qd, rt.out.qs), q2 = Math.max(rt.out.qd, rt.out.qs)
      if (q2 - q1 > 1e-6) {
        const w1 = m.toWorld(q1, p), w2 = m.toWorld(q2, p)
        arrow(g, w1.x, w1.y + 14, w2.x, w2.y + 14, col, 1.8, 7, true)
        label(g, `${rt.out.shortage > 0 ? 'Shortage' : 'Surplus'} = ${fmt(q2 - q1, 2)}`, (w1.x + w2.x) / 2, w1.y + 28, { size: 11, bold: true, color: col, bg: 'rgba(255,255,255,0.9)' })
      }
    }
  }
})

registerComponent({
  type: 'ppc', label: 'Production possibility curve', category: 'economics', size: [340, 280],
  icon: 'M4 4v16h16M4 6c8 0 14 6 14 14',
  props: [
    { key: 'maxA', label: 'Most of good A (across)', type: 'number', min: 1, step: 1 },
    { key: 'maxB', label: 'Most of good B (up)', type: 'number', min: 1, step: 1 },
    { key: 'bow', label: 'Bowed out (increasing cost)', type: 'number', min: 1, max: 4, step: 0.1 },
    { key: 'growth', label: 'Growth (curve moves out)', type: 'number', min: -50, max: 100, unit: '%' },
    { key: 'pointA', label: 'Point: amount of A', type: 'number', min: 0, step: 0.1 },
    { key: 'pointB', label: 'Point: amount of B', type: 'number', min: 0, step: 0.1 },
    { key: 'nameA', label: 'Good A', type: 'text' },
    { key: 'nameB', label: 'Good B', type: 'text' },
    { key: 'color', label: 'Colour', type: 'color' }
  ],
  defaults: { maxA: 100, maxB: 80, bow: 2, growth: 0, pointA: 50, pointB: 50, nameA: 'Food', nameB: 'Machines', color: '#2563eb' },
  outputs: [{ key: 'bOnCurve', label: 'Most B possible with this much A' }, { key: 'state', label: '1 efficient, 0 inside (unused), 2 outside (unattainable)' }, { key: 'opportunityCost', label: 'B given up for one more A' }],
  measure(rt) {
    const { A, B, k } = ppcParams(rt)
    const a = num(rt, 'pointA', 50), b = num(rt, 'pointB', 50)
    const onCurve = a >= A ? 0 : B * Math.pow(1 - Math.pow(a / A, k), 1 / k)
    rt.out.bOnCurve = onCurve
    rt.out.state = Math.abs(b - onCurve) < Math.max(0.5, B * 0.015) ? 1 : b < onCurve ? 0 : 2
    const a2 = Math.min(A, a + 1)
    rt.out.opportunityCost = onCurve - (a2 >= A ? 0 : B * Math.pow(1 - Math.pow(a2 / A, k), 1 / k))
  },
  draw(g, rt) {
    const { A, B, k, A0, B0 } = ppcParams(rt)
    const L = -rt.w / 2 + 40, Bt = rt.h / 2 - 34, W = rt.w - 56, H = rt.h - 50
    const top = Math.max(A, A0) * 1.15, rgt = Math.max(B, B0) * 1.15
    const X = (a: number) => L + a / top * W, Y = (b: number) => Bt - b / rgt * H
    g.strokeStyle = '#334155'; g.lineWidth = 1.6
    arrow(g, L, Bt, L + W, Bt, '#334155', 1.6, 8); arrow(g, L, Bt, L, Bt - H, '#334155', 1.6, 8)
    label(g, str(rt, 'nameA'), L + W - 4, Bt + 16, { size: 12, bold: true, align: 'right' })
    g.save(); g.translate(L - 22, Bt - H / 2); g.rotate(-Math.PI / 2); label(g, str(rt, 'nameB'), 0, 0, { size: 12, bold: true }); g.restore()
    const curve = (AA: number, BB: number, col: string, dash: boolean) => {
      g.save(); if (dash) g.setLineDash([5, 5]); g.strokeStyle = col; g.lineWidth = 2.6; g.beginPath()
      for (let i = 0; i <= 80; i++) { const a = AA * i / 80; const b = BB * Math.pow(Math.max(0, 1 - Math.pow(a / AA, k)), 1 / k); if (i) g.lineTo(X(a), Y(b)); else g.moveTo(X(a), Y(b)) }
      g.stroke(); g.restore()
    }
    if (Math.abs(num(rt, 'growth')) > 0.01) curve(A0, B0, '#94a3b8', true)
    curve(A, B, color(rt, 'color', '#2563eb'), false)
    const a = num(rt, 'pointA', 50), b = num(rt, 'pointB', 50)
    const st = rt.out.state ?? 1
    const pc = st === 1 ? '#16a34a' : st === 0 ? '#f59e0b' : '#dc2626'
    g.save(); g.setLineDash([3, 4]); g.strokeStyle = pc; g.lineWidth = 1.2; g.beginPath(); g.moveTo(X(a), Y(b)); g.lineTo(X(a), Bt); g.moveTo(X(a), Y(b)); g.lineTo(L, Y(b)); g.stroke(); g.restore()
    g.beginPath(); g.arc(X(a), Y(b), 7, 0, Math.PI * 2); g.fillStyle = pc; g.fill(); g.strokeStyle = '#fff'; g.lineWidth = 2; g.stroke()
    label(g, st === 1 ? 'Efficient' : st === 0 ? 'Inside: resources unused' : 'Outside: not possible yet', X(a) + 10, Y(b) - 14, { size: 11, bold: true, color: pc, align: 'left', bg: 'rgba(255,255,255,0.9)' })
  }
})
function ppcParams(rt: ObjRt) {
  const k = Math.max(1, num(rt, 'bow', 2))
  const gr = 1 + num(rt, 'growth') / 100
  const A0 = Math.max(1, num(rt, 'maxA', 100)), B0 = Math.max(1, num(rt, 'maxB', 80))
  return { k, A0, B0, A: A0 * gr, B: B0 * gr }
}

registerComponent({
  type: 'circularflow', label: 'Circular flow of income', category: 'economics', size: [460, 300],
  icon: 'M5 12a7 7 0 0114 0M19 12a7 7 0 01-14 0M17 9l2 3 2-3M7 15l-2-3-2 3',
  props: [
    { key: 'income', label: 'Spending in the flow', type: 'number', min: 0, max: 100 },
    { key: 'speed', label: 'Flow speed', type: 'number', min: 0, max: 100 },
    { key: 'government', label: 'Show government', type: 'bool' },
    { key: 'banks', label: 'Show banks (savings and investment)', type: 'bool' },
    { key: 'foreign', label: 'Show the rest of the world', type: 'bool' },
    { key: 'labels', label: 'Label the flows', type: 'bool' }
  ],
  defaults: { income: 60, speed: 40, government: false, banks: false, foreign: false, labels: true },
  draw(g, rt, ctx) {
    const W = rt.w, H = rt.h
    const bw = 120, bh = 46
    const hx = -W / 2 + 20, fx = W / 2 - 20 - bw, by = -bh / 2
    const box = (x: number, y: number, text: string, col: string) => { roundRect(g, x, y, bw, bh, 8); g.fillStyle = col; g.fill(); label(g, text, x + bw / 2, y + bh / 2, { size: 13, bold: true, color: '#fff' }) }
    const thick = 1.5 + num(rt, 'income', 60) / 100 * 5
    const loop = (y: number, rev: boolean, col: string, text: string) => {
      const x1 = hx + bw / 2, x2 = fx + bw / 2
      g.strokeStyle = col; g.lineWidth = thick
      g.beginPath(); g.moveTo(x1, by + (y < 0 ? 0 : bh)); g.lineTo(x1, y); g.lineTo(x2, y); g.lineTo(x2, by + (y < 0 ? 0 : bh)); g.stroke()
      const n = 9
      for (let i = 0; i < n; i++) {
        let k = ((i / n + ctx.t * num(rt, 'speed', 40) / 400) % 1)
        if (rev) k = 1 - k
        const segs = [Math.abs(y - by), x2 - x1, Math.abs(y - by)]
        const tot = segs[0] + segs[1] + segs[2]
        let d = k * tot
        let px = x1, py = y
        if (d < segs[0]) { px = x1; py = (y < 0 ? by : by + bh) + (y < 0 ? -d : d) } else if ((d -= segs[0]) < segs[1]) { px = x1 + d; py = y } else { d -= segs[1]; px = x2; py = y - (y < 0 ? -d : d) }
        g.fillStyle = '#f59e0b'; g.beginPath(); g.arc(px, py, 3.5, 0, Math.PI * 2); g.fill()
      }
      if (bool(rt, 'labels')) label(g, text, 0, y + (y < 0 ? -12 : 12), { size: 11, bold: true, color: col })
    }
    loop(-H * 0.36, false, '#2563eb', 'Spending on goods and services')
    loop(H * 0.36, true, '#16a34a', 'Wages, rent, interest and profit')
    box(hx, by, 'Households', '#0f766e')
    box(fx, by, 'Firms', '#7c3aed')
    const extra: [string, string, string][] = []
    if (bool(rt, 'government')) extra.push(['Government', 'Taxes', 'Gov. spending'])
    if (bool(rt, 'banks')) extra.push(['Banks', 'Savings', 'Investment'])
    if (bool(rt, 'foreign')) extra.push(['Rest of world', 'Imports', 'Exports'])
    extra.forEach(([name, out, inn], i) => {
      const n = extra.length
      const x = -bw / 2 + (i - (n - 1) / 2) * (bw * 0.9)
      const y = -bh / 2
      roundRect(g, x + bw * 0.1, y, bw * 0.8, bh, 8); g.fillStyle = '#475569'; g.fill()
      label(g, name, x + bw / 2, y + bh / 2, { size: 11, bold: true, color: '#fff' })
      g.save(); g.setLineDash([5, 4]); g.lineDashOffset = -ctx.t * 20
      arrow(g, hx + bw, by + bh * 0.3 - i * 4, x + bw * 0.1, y + bh * 0.3, '#ef4444', 1.8, 7)
      arrow(g, x + bw * 0.9, y + bh * 0.7, fx, by + bh * 0.7 + i * 4, '#22c55e', 1.8, 7)
      g.restore()
      if (bool(rt, 'labels')) { label(g, out, (hx + bw + x) / 2 + 10, by + bh * 0.3 - 10 - i * 12, { size: 10, color: '#b91c1c', bold: true }); label(g, inn, (x + bw + fx) / 2, by + bh * 0.7 + 14 + i * 12, { size: 10, color: '#15803d', bold: true }) }
    })
  }
})
