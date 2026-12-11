/** Mathematics: the Cartesian plane and things placed on it (points, lines, curves, circles) */
import { registerCategory, registerComponent, num, str, bool, color, label, planeMap, planeOf, fmt, type SimCtx, type PropDef } from '../registry'

registerCategory({ key: 'mathematics', label: 'Mathematics' })

function niceStep(span: number, px: number): number {
  const target = span / Math.max(2, px / 50)
  const mag = Math.pow(10, Math.floor(Math.log10(target)))
  return [1, 2, 5, 10].map(m => m * mag).find(s => s >= target) || target
}

const FN = [1, 2, 3]
registerComponent({
  type: 'cartesian', label: 'Cartesian plane', category: 'mathematics', size: [420, 320],
  icon: 'M12 3v18M3 12h18M7 8l2 2M15 16l2 2',
  props: [
    { key: 'xMin', label: 'x from', type: 'number', group: 'Range' },
    { key: 'xMax', label: 'x to', type: 'number', group: 'Range' },
    { key: 'yMin', label: 'y from', type: 'number', group: 'Range' },
    { key: 'yMax', label: 'y to', type: 'number', group: 'Range' },
    ...FN.flatMap(i => [
      { key: `f${i}`, label: `y${i} =`, type: 'formula' as const, group: 'Functions', help: i === 1 ? 'A formula of x, e.g. m*x + c or a*x^2 + b*x + c' : undefined },
      { key: `fc${i}`, label: `Colour of y${i}`, type: 'color' as const, group: 'Functions' },
      { key: `fl${i}`, label: `Label of y${i}`, type: 'text' as const, group: 'Functions' }
    ]),
    { key: 'grid', label: 'Grid', type: 'bool', group: 'Look' },
    { key: 'numbers', label: 'Numbers on the axes', type: 'bool', group: 'Look' },
    { key: 'xLabel', label: 'x axis name', type: 'text', group: 'Look' },
    { key: 'yLabel', label: 'y axis name', type: 'text', group: 'Look' },
    { key: 'background', label: 'Background', type: 'color', group: 'Look' }
  ],
  defaults: { xMin: -10, xMax: 10, yMin: -8, yMax: 8, f1: '', fc1: '#2563eb', fl1: '', f2: '', fc2: '#dc2626', fl2: '', f3: '', fc3: '#16a34a', fl3: '', grid: true, numbers: true, xLabel: 'x', yLabel: 'y', background: '#ffffff' },
  world: true,
  draw(g, rt, ctx) {
    const m = planeMap(rt)
    const { left, top, width, height } = m
    g.save()
    g.fillStyle = color(rt, 'background', '#ffffff'); g.fillRect(left, top, width, height)
    g.beginPath(); g.rect(left, top, width, height); g.clip()
    const sx = niceStep(m.xMax - m.xMin, width), sy = niceStep(m.yMax - m.yMin, height)
    if (bool(rt, 'grid')) {
      g.strokeStyle = '#e5e7eb'; g.lineWidth = 1
      for (let x = Math.ceil(m.xMin / sx) * sx; x <= m.xMax; x += sx) { const p = m.toWorld(x, 0); g.beginPath(); g.moveTo(p.x, top); g.lineTo(p.x, top + height); g.stroke() }
      for (let y = Math.ceil(m.yMin / sy) * sy; y <= m.yMax; y += sy) { const p = m.toWorld(0, y); g.beginPath(); g.moveTo(left, p.y); g.lineTo(left + width, p.y); g.stroke() }
    }
    const o = m.toWorld(0, 0)
    const ax = Math.max(left, Math.min(left + width, o.x)), ay = Math.max(top, Math.min(top + height, o.y))
    g.strokeStyle = '#334155'; g.lineWidth = 1.6
    g.beginPath(); g.moveTo(left, ay); g.lineTo(left + width, ay); g.moveTo(ax, top); g.lineTo(ax, top + height); g.stroke()
    if (bool(rt, 'numbers')) {
      g.fillStyle = '#475569'; g.font = '10px system-ui, sans-serif'
      g.textAlign = 'center'; g.textBaseline = 'top'
      for (let x = Math.ceil(m.xMin / sx) * sx; x <= m.xMax; x += sx) { if (Math.abs(x) < sx / 2) continue; const p = m.toWorld(x, 0); g.fillRect(p.x, ay - 3, 1, 6); g.fillText(fmt(x, 3), p.x, Math.min(ay + 4, top + height - 12)) }
      g.textAlign = 'right'; g.textBaseline = 'middle'
      for (let y = Math.ceil(m.yMin / sy) * sy; y <= m.yMax; y += sy) { if (Math.abs(y) < sy / 2) continue; const p = m.toWorld(0, y); g.fillRect(ax - 3, p.y, 6, 1); g.fillText(fmt(y, 3), Math.max(ax - 5, left + 22), p.y) }
    }
    FN.forEach(i => {
      const f = str(rt, `f${i}`)
      if (!f) return
      plot(g, m, x => ctx.evaluate(f, { x }), color(rt, `fc${i}`, '#2563eb'), 2.2)
    })
    g.restore()
    g.strokeStyle = '#cbd5e1'; g.lineWidth = 1; g.strokeRect(left, top, width, height)
    label(g, str(rt, 'xLabel'), left + width - 8, ay - 10, { size: 12, bold: true, align: 'right' })
    label(g, str(rt, 'yLabel'), ax + 10, top + 10, { size: 12, bold: true, align: 'left' })
    FN.forEach(i => {
      const f = str(rt, `f${i}`), name = str(rt, `fl${i}`)
      if (!f || !name) return
      const x = m.xMax - (m.xMax - m.xMin) * 0.12
      const y = ctx.evaluate(f, { x })
      if (!Number.isFinite(y)) return
      const p = m.toWorld(x, Math.max(m.yMin, Math.min(m.yMax, y)))
      label(g, ctxFill(name, ctx), p.x, p.y - 14, { size: 12, color: color(rt, `fc${i}`), bold: true, bg: 'rgba(255,255,255,0.85)' })
    })
  }
})

const ctxFill = (text: string, ctx: SimCtx) => text.replace(/\{([^{}]{1,200})\}/g, (_m, f: string) => fmt(ctx.evaluate(f), 2))

/** a curve y = f(x) across the plane, broken where it jumps (tan x, 1/x) */
function plot(g: CanvasRenderingContext2D, m: ReturnType<typeof planeMap>, f: (x: number) => number, col: string, width: number, from?: number, to?: number): void {
  const a = from ?? m.xMin, b = to ?? m.xMax
  const n = Math.max(60, Math.min(800, Math.round(m.width)))
  g.strokeStyle = col; g.lineWidth = width; g.lineJoin = 'round'
  g.beginPath()
  let pen = false
  let prevY = NaN
  const span = m.yMax - m.yMin
  for (let i = 0; i <= n; i++) {
    const x = a + (b - a) * i / n
    const y = f(x)
    if (!Number.isFinite(y) || (Number.isFinite(prevY) && Math.abs(y - prevY) > span * 2)) { pen = false; prevY = y; continue }
    const p = m.toWorld(x, Math.max(m.yMin - span, Math.min(m.yMax + span, y)))
    if (pen) g.lineTo(p.x, p.y); else g.moveTo(p.x, p.y)
    pen = true
    prevY = y
  }
  g.stroke()
}

const onPlane: PropDef = { key: 'plane', label: 'On the plane', type: 'object', objectTypes: ['cartesian'], fixed: true, help: 'Choose a Cartesian plane; its numbers are used' }

registerComponent({
  type: 'point', label: 'Point', category: 'mathematics', size: [16, 16], world: true,
  icon: 'M12 9a3 3 0 100 6 3 3 0 000-6z',
  props: [
    onPlane,
    { key: 'px', label: 'x', type: 'number', step: 0.1 },
    { key: 'py', label: 'y', type: 'number', step: 0.1 },
    { key: 'name', label: 'Name', type: 'text' },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'size', label: 'Size', type: 'number', min: 2, max: 20 },
    { key: 'showCoords', label: 'Show (x, y)', type: 'bool' },
    { key: 'guides', label: 'Dashed lines to the axes', type: 'bool' },
    { key: 'snap', label: 'Snap to (when dragged)', type: 'number', min: 0, max: 10, step: 0.1, help: '0.5 snaps to halves; 0 does not snap' }
  ],
  defaults: { plane: '', px: 2, py: 3, name: 'A', color: '#dc2626', size: 6, showCoords: true, guides: false, snap: 0.5 },
  outputs: [{ key: 'x', label: 'x' }, { key: 'y', label: 'y' }],
  place(rt, ctx) {
    const m = planeOf(rt, ctx)
    const px = num(rt, 'px'), py = num(rt, 'py')
    rt.out.x = px; rt.out.y = py
    if (m) { const p = m.toWorld(px, py); rt.x = p.x; rt.y = p.y } else { rt.out.x = rt.x; rt.out.y = rt.y }
    rt.w = rt.h = Math.max(14, num(rt, 'size', 6) * 2 + 6); rt.rotation = 0
  },
  drag(rt, x, y, ctx) {
    const m = planeOf(rt, ctx)
    if (!m) return false
    const snap = num(rt, 'snap', 0.5)
    const q = m.toMath(x, y)
    const sn = (v: number) => (snap > 0 ? Math.round(v / snap) * snap : v)
    const vx = sn(Math.max(m.xMin, Math.min(m.xMax, q.x))), vy = sn(Math.max(m.yMin, Math.min(m.yMax, q.y)))
    // a coordinate tied to a variable: dragging changes the variable (and so everything that uses it)
    const bx = (rt.obj.bind.px || '').trim(), by = (rt.obj.bind.py || '').trim()
    let moved = false
    if (bx && ctx.isVar(bx)) { ctx.setVar(bx, vx); moved = true }
    if (by && ctx.isVar(by)) { ctx.setVar(by, vy); moved = true }
    if (!bx) { rt.obj.props.px = vx; moved = true }
    if (!by) { rt.obj.props.py = vy; moved = true }
    return moved
  },
  draw(g, rt, ctx) {
    const m = planeOf(rt, ctx)
    const col = color(rt, 'color', '#dc2626')
    if (m && bool(rt, 'guides')) {
      const o = m.toWorld(0, 0)
      g.save(); g.setLineDash([4, 4]); g.strokeStyle = col; g.globalAlpha = 0.6; g.lineWidth = 1.2
      g.beginPath(); g.moveTo(rt.x, rt.y); g.lineTo(rt.x, Math.max(m.top, Math.min(m.top + m.height, o.y))); g.moveTo(rt.x, rt.y); g.lineTo(Math.max(m.left, Math.min(m.left + m.width, o.x)), rt.y); g.stroke(); g.restore()
    }
    const r = num(rt, 'size', 6)
    g.beginPath(); g.arc(rt.x, rt.y, r, 0, Math.PI * 2); g.fillStyle = col; g.fill(); g.strokeStyle = '#fff'; g.lineWidth = 2; g.stroke()
    const name = str(rt, 'name')
    const coords = bool(rt, 'showCoords') ? `(${fmt(rt.out.x ?? 0, 2)}, ${fmt(rt.out.y ?? 0, 2)})` : ''
    const text = [name, coords].filter(Boolean).join(' ')
    if (text) label(g, text, rt.x + r + 4, rt.y - r - 8, { size: 12, color: '#0f172a', bold: true, align: 'left', bg: 'rgba(255,255,255,0.85)' })
  }
})

registerComponent({
  type: 'mline', label: 'Straight line (y = mx + c)', category: 'mathematics', size: [200, 10], world: true,
  icon: 'M4 20L20 4',
  props: [
    onPlane,
    { key: 'm', label: 'Gradient m', type: 'number', step: 0.1 },
    { key: 'c', label: 'y-intercept c', type: 'number', step: 0.1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'width', label: 'Width', type: 'number', min: 1, max: 8, step: 0.5 },
    { key: 'showEquation', label: 'Show the equation', type: 'bool' },
    { key: 'showIntercepts', label: 'Mark where it crosses the axes', type: 'bool' }
  ],
  defaults: { plane: '', m: 1, c: 0, color: '#7c3aed', width: 2.5, showEquation: true, showIntercepts: true },
  outputs: [{ key: 'xIntercept', label: 'Crosses the x axis at' }, { key: 'yIntercept', label: 'Crosses the y axis at' }, { key: 'angle', label: 'Angle with the x axis', unit: '°' }],
  place(rt, ctx) {
    const pm = planeOf(rt, ctx)
    const mm = num(rt, 'm', 1), c = num(rt, 'c')
    rt.out.yIntercept = c
    rt.out.xIntercept = mm !== 0 ? -c / mm : NaN
    rt.out.angle = Math.atan(mm) * 180 / Math.PI
    if (pm) { const p = pm.toWorld(0, c); rt.x = Math.max(pm.left, Math.min(pm.left + pm.width, p.x)); rt.y = Math.max(pm.top, Math.min(pm.top + pm.height, p.y)) }
    rt.w = rt.h = 14; rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const pm = planeOf(rt, ctx)
    if (!pm) { label(g, 'Choose a plane for this line', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const mm = num(rt, 'm', 1), c = num(rt, 'c')
    g.save(); g.beginPath(); g.rect(pm.left, pm.top, pm.width, pm.height); g.clip()
    plot(g, pm, x => mm * x + c, color(rt, 'color', '#7c3aed'), num(rt, 'width', 2.5))
    if (bool(rt, 'showIntercepts')) {
      g.fillStyle = color(rt, 'color', '#7c3aed')
      const yi = pm.toWorld(0, c); g.beginPath(); g.arc(yi.x, yi.y, 4, 0, Math.PI * 2); g.fill()
      if (mm !== 0) { const xi = pm.toWorld(-c / mm, 0); g.beginPath(); g.arc(xi.x, xi.y, 4, 0, Math.PI * 2); g.fill() }
    }
    g.restore()
    if (bool(rt, 'showEquation')) {
      const sgn = c < 0 ? '-' : '+'
      const text = `y = ${fmt(mm, 2)}x ${sgn} ${fmt(Math.abs(c), 2)}`
      const x = pm.xMin + (pm.xMax - pm.xMin) * 0.78
      const p = pm.toWorld(x, Math.max(pm.yMin, Math.min(pm.yMax, mm * x + c)))
      label(g, text, p.x, p.y - 16, { size: 12, color: color(rt, 'color'), bold: true, bg: 'rgba(255,255,255,0.9)' })
    }
  }
})

registerComponent({
  type: 'curve', label: 'Curve y = f(x)', category: 'mathematics', size: [200, 10], world: true,
  icon: 'M3 18c4-14 8-14 9-6s5 8 9-6',
  props: [
    onPlane,
    { key: 'f', label: 'y =', type: 'formula', help: 'A formula of x, e.g. a*x^2 + b*x + c' },
    { key: 'from', label: 'x from (blank: all)', type: 'number' },
    { key: 'to', label: 'x to', type: 'number' },
    { key: 'limit', label: 'Only between from and to', type: 'bool' },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'width', label: 'Width', type: 'number', min: 1, max: 8, step: 0.5 },
    { key: 'shade', label: 'Shade the area under it', type: 'bool' },
    { key: 'name', label: 'Label', type: 'text' }
  ],
  defaults: { plane: '', f: 'x^2', from: -5, to: 5, limit: false, color: '#0891b2', width: 2.5, shade: false, name: '' },
  outputs: [{ key: 'area', label: 'Area under it (between from and to)' }],
  place(rt, ctx) {
    const f = str(rt, 'f')
    const a = num(rt, 'from', -5), b = num(rt, 'to', 5)
    let area = 0
    const n = 200
    for (let i = 0; i < n; i++) { const x0 = a + (b - a) * i / n, x1 = a + (b - a) * (i + 1) / n; area += (ctx.evaluate(f, { x: x0 }) + ctx.evaluate(f, { x: x1 })) / 2 * (x1 - x0) }
    rt.out.area = area
    const pm = planeOf(rt, ctx)
    if (pm) { rt.x = pm.left + 10; rt.y = pm.top + 10 }
    rt.w = rt.h = 14; rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const pm = planeOf(rt, ctx)
    if (!pm) { label(g, 'Choose a plane for this curve', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    const f = str(rt, 'f')
    const lim = bool(rt, 'limit') || bool(rt, 'shade')
    const a = lim ? num(rt, 'from', -5) : undefined, b = lim ? num(rt, 'to', 5) : undefined
    g.save(); g.beginPath(); g.rect(pm.left, pm.top, pm.width, pm.height); g.clip()
    if (bool(rt, 'shade') && a !== undefined && b !== undefined) {
      g.beginPath()
      const z = pm.toWorld(a, 0); g.moveTo(z.x, z.y)
      for (let i = 0; i <= 120; i++) { const x = a + (b - a) * i / 120; const y = ctx.evaluate(f, { x }); const p = pm.toWorld(x, Number.isFinite(y) ? y : 0); g.lineTo(p.x, p.y) }
      const e = pm.toWorld(b, 0); g.lineTo(e.x, e.y); g.closePath()
      g.fillStyle = color(rt, 'color', '#0891b2'); g.globalAlpha = 0.18; g.fill(); g.globalAlpha = 1
    }
    plot(g, pm, x => ctx.evaluate(f, { x }), color(rt, 'color', '#0891b2'), num(rt, 'width', 2.5), a, b)
    g.restore()
    const name = str(rt, 'name')
    if (name) {
      const x = (b ?? pm.xMax) - ((b ?? pm.xMax) - (a ?? pm.xMin)) * 0.15
      const y = ctx.evaluate(f, { x })
      if (Number.isFinite(y)) { const p = pm.toWorld(x, Math.max(pm.yMin, Math.min(pm.yMax, y))); label(g, ctxFill(name, ctx), p.x, p.y - 14, { size: 12, color: color(rt, 'color'), bold: true, bg: 'rgba(255,255,255,0.85)' }) }
    }
  }
})

registerComponent({
  type: 'mcircle', label: 'Circle on the plane', category: 'mathematics', size: [20, 20], world: true,
  icon: 'M12 4a8 8 0 100 16 8 8 0 000-16zM12 12h8',
  props: [
    onPlane,
    { key: 'cx', label: 'Centre x', type: 'number', step: 0.1 },
    { key: 'cy', label: 'Centre y', type: 'number', step: 0.1 },
    { key: 'r', label: 'Radius', type: 'number', min: 0, step: 0.1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'fill', label: 'Fill', type: 'color' },
    { key: 'showRadius', label: 'Draw a radius', type: 'bool' },
    { key: 'showEquation', label: 'Show the equation', type: 'bool' }
  ],
  defaults: { plane: '', cx: 0, cy: 0, r: 4, color: '#ea580c', fill: '', showRadius: true, showEquation: false },
  outputs: [{ key: 'area', label: 'Area' }, { key: 'circumference', label: 'Circumference' }],
  place(rt, ctx) {
    const r = Math.max(0, num(rt, 'r', 4))
    rt.out.area = Math.PI * r * r
    rt.out.circumference = 2 * Math.PI * r
    const pm = planeOf(rt, ctx)
    if (pm) {
      const c = pm.toWorld(num(rt, 'cx'), num(rt, 'cy'))
      const e = pm.toWorld(num(rt, 'cx') + r, num(rt, 'cy') + r)
      rt.x = c.x; rt.y = c.y; rt.w = Math.abs(e.x - c.x) * 2; rt.h = Math.abs(e.y - c.y) * 2
    }
    rt.rotation = 0
  },
  draw(g, rt, ctx) {
    const pm = planeOf(rt, ctx)
    if (!pm) { label(g, 'Choose a plane for this circle', rt.x, rt.y, { size: 11, color: '#94a3b8' }); return }
    g.save(); g.beginPath(); g.rect(pm.left, pm.top, pm.width, pm.height); g.clip()
    g.beginPath(); g.ellipse(rt.x, rt.y, rt.w / 2, rt.h / 2, 0, 0, Math.PI * 2)
    if (str(rt, 'fill')) { g.fillStyle = color(rt, 'fill', 'transparent'); g.fill() }
    g.strokeStyle = color(rt, 'color', '#ea580c'); g.lineWidth = 2.2; g.stroke()
    g.fillStyle = color(rt, 'color', '#ea580c'); g.beginPath(); g.arc(rt.x, rt.y, 3, 0, Math.PI * 2); g.fill()
    if (bool(rt, 'showRadius')) {
      g.strokeStyle = color(rt, 'color', '#ea580c'); g.lineWidth = 1.5; g.beginPath(); g.moveTo(rt.x, rt.y); g.lineTo(rt.x + rt.w / 2, rt.y); g.stroke()
      label(g, `r = ${fmt(num(rt, 'r', 4), 2)}`, rt.x + rt.w / 4, rt.y - 10, { size: 11, bold: true, color: color(rt, 'color') })
    }
    g.restore()
    if (bool(rt, 'showEquation')) {
      const s = (v: number) => (v === 0 ? 'x' : v > 0 ? `(x - ${fmt(v, 2)})` : `(x + ${fmt(-v, 2)})`)
      const sy = (v: number) => (v === 0 ? 'y' : v > 0 ? `(y - ${fmt(v, 2)})` : `(y + ${fmt(-v, 2)})`)
      label(g, `${s(num(rt, 'cx'))}² + ${sy(num(rt, 'cy'))}² = ${fmt(num(rt, 'r', 4) ** 2, 2)}`, rt.x, rt.y - rt.h / 2 - 14, { size: 12, bold: true, bg: 'rgba(255,255,255,0.9)' })
    }
  }
})

