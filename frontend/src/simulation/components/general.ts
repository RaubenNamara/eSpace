/** Shapes, text, arrows, connector lines, value displays, graphs, results tables and measuring tools */
import { registerCategory, registerComponent, num, str, bool, color, arrow, label, roundRect, fmt, type ObjRt, type SimCtx, type PropDef } from '../registry'
import { fillTemplate, formatNumber } from '../expr'

registerCategory({ key: 'basic', label: 'Shapes & labels' })
registerCategory({ key: 'tools', label: 'Graphs & measuring' })

const fillStroke: PropDef[] = [
  { key: 'fill', label: 'Fill', type: 'color' },
  { key: 'stroke', label: 'Outline', type: 'color' },
  { key: 'strokeWidth', label: 'Outline width', type: 'number', min: 0, max: 20, step: 0.5 },
  { key: 'label', label: 'Label', type: 'text', help: 'Use {formula} to show a value, e.g. {m} kg' }
]

const shapeLabel = (g: CanvasRenderingContext2D, rt: ObjRt, ctx: SimCtx) => {
  const text = fillTemplate(str(rt, 'label'), ctx.scope)
  if (text) label(g, text, 0, 0, { size: num(rt, 'fontSize', 14), color: color(rt, 'labelColor', '#0f172a'), bold: true })
}

registerComponent({
  type: 'rect', label: 'Rectangle', category: 'basic', size: [120, 80],
  icon: 'M4 6h16v12H4z',
  props: [...fillStroke, { key: 'radius', label: 'Corner radius', type: 'number', min: 0, max: 100 }],
  defaults: { fill: '#bfdbfe', stroke: '#1d4ed8', strokeWidth: 2, radius: 4, label: '' },
  draw(g, rt, ctx) {
    roundRect(g, -rt.w / 2, -rt.h / 2, rt.w, rt.h, num(rt, 'radius'))
    g.fillStyle = color(rt, 'fill', '#bfdbfe'); g.fill()
    if (num(rt, 'strokeWidth') > 0) { g.lineWidth = num(rt, 'strokeWidth'); g.strokeStyle = color(rt, 'stroke'); g.stroke() }
    shapeLabel(g, rt, ctx)
  }
})

registerComponent({
  type: 'ellipse', label: 'Circle / ellipse', category: 'basic', size: [90, 90],
  icon: 'M12 4a8 8 0 100 16 8 8 0 000-16z',
  props: fillStroke,
  defaults: { fill: '#fde68a', stroke: '#b45309', strokeWidth: 2, label: '' },
  draw(g, rt, ctx) {
    g.beginPath(); g.ellipse(0, 0, Math.abs(rt.w / 2), Math.abs(rt.h / 2), 0, 0, Math.PI * 2)
    g.fillStyle = color(rt, 'fill'); g.fill()
    if (num(rt, 'strokeWidth') > 0) { g.lineWidth = num(rt, 'strokeWidth'); g.strokeStyle = color(rt, 'stroke'); g.stroke() }
    shapeLabel(g, rt, ctx)
  }
})

registerComponent({
  type: 'triangle', label: 'Triangle', category: 'basic', size: [120, 100],
  icon: 'M12 4l9 16H3z',
  props: [...fillStroke, { key: 'apex', label: 'Top corner across (%)', type: 'number', min: 0, max: 100 }, { key: 'showAngles', label: 'Show angles', type: 'bool' }],
  defaults: { fill: '#c7d2fe', stroke: '#4338ca', strokeWidth: 2, apex: 50, showAngles: false, label: '' },
  outputs: [{ key: 'angleA', label: 'Angle at left corner', unit: '°' }, { key: 'angleB', label: 'Angle at right corner', unit: '°' }, { key: 'angleC', label: 'Angle at top', unit: '°' }, { key: 'area', label: 'Area', unit: 'px²' }],
  measure(rt) {
    const [A, B, C] = triPts(rt)
    const ang = (p: number[], q: number[], r: number[]) => {
      const a1 = Math.atan2(q[1] - p[1], q[0] - p[0]), a2 = Math.atan2(r[1] - p[1], r[0] - p[0])
      let d = Math.abs(a1 - a2) * 180 / Math.PI
      if (d > 180) d = 360 - d
      return d
    }
    rt.out.angleA = ang(A, B, C); rt.out.angleB = ang(B, A, C); rt.out.angleC = ang(C, A, B)
    rt.out.area = Math.abs(rt.w * rt.h) / 2
  },
  draw(g, rt, ctx) {
    const [A, B, C] = triPts(rt)
    g.beginPath(); g.moveTo(A[0], A[1]); g.lineTo(B[0], B[1]); g.lineTo(C[0], C[1]); g.closePath()
    g.fillStyle = color(rt, 'fill'); g.fill()
    if (num(rt, 'strokeWidth') > 0) { g.lineWidth = num(rt, 'strokeWidth'); g.strokeStyle = color(rt, 'stroke'); g.stroke() }
    if (bool(rt, 'showAngles')) {
      label(g, `${fmt(rt.out.angleA ?? 0, 1)}°`, A[0] + 22, A[1] - 10, { size: 12 })
      label(g, `${fmt(rt.out.angleB ?? 0, 1)}°`, B[0] - 22, B[1] - 10, { size: 12 })
      label(g, `${fmt(rt.out.angleC ?? 0, 1)}°`, C[0], C[1] + 22, { size: 12 })
    }
    shapeLabel(g, rt, ctx)
  }
})
function triPts(rt: ObjRt): number[][] {
  const apex = num(rt, 'apex', 50) / 100
  return [[-rt.w / 2, rt.h / 2], [rt.w / 2, rt.h / 2], [-rt.w / 2 + rt.w * apex, -rt.h / 2]]
}

registerComponent({
  type: 'polygon', label: 'Polygon', category: 'basic', size: [110, 110],
  icon: 'M12 3l8 6-3 10H7L4 9z',
  props: [...fillStroke, { key: 'sides', label: 'Sides', type: 'number', min: 3, max: 12, step: 1 }],
  defaults: { fill: '#bbf7d0', stroke: '#15803d', strokeWidth: 2, sides: 5, label: '' },
  outputs: [{ key: 'interior', label: 'Each interior angle', unit: '°' }, { key: 'sum', label: 'Sum of interior angles', unit: '°' }],
  measure(rt) {
    const n = Math.max(3, Math.round(num(rt, 'sides', 5)))
    rt.out.sum = (n - 2) * 180
    rt.out.interior = rt.out.sum / n
  },
  draw(g, rt, ctx) {
    const n = Math.max(3, Math.min(12, Math.round(num(rt, 'sides', 5))))
    g.beginPath()
    for (let i = 0; i < n; i++) {
      const a = -Math.PI / 2 + i * 2 * Math.PI / n
      const px = Math.cos(a) * rt.w / 2, py = Math.sin(a) * rt.h / 2
      if (i) g.lineTo(px, py); else g.moveTo(px, py)
    }
    g.closePath()
    g.fillStyle = color(rt, 'fill'); g.fill()
    if (num(rt, 'strokeWidth') > 0) { g.lineWidth = num(rt, 'strokeWidth'); g.strokeStyle = color(rt, 'stroke'); g.stroke() }
    shapeLabel(g, rt, ctx)
  }
})

registerComponent({
  type: 'text', label: 'Text / label', category: 'basic', size: [180, 36],
  icon: 'M5 6h14M12 6v13',
  props: [
    { key: 'text', label: 'Text', type: 'text', help: 'Use {formula} to show a value, e.g. Period = {T} s' },
    { key: 'fontSize', label: 'Size', type: 'number', min: 8, max: 72 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'bold', label: 'Bold', type: 'bool' },
    { key: 'align', label: 'Align', type: 'select', options: [{ value: 'center', label: 'Centre' }, { value: 'left', label: 'Left' }, { value: 'right', label: 'Right' }] },
    { key: 'background', label: 'Background', type: 'color' },
    { key: 'decimals', label: 'Decimal places', type: 'number', min: 0, max: 6, step: 1 }
  ],
  defaults: { text: 'Label', fontSize: 16, color: '#0f172a', bold: false, align: 'center', background: '', decimals: 2 },
  draw(g, rt, ctx) {
    const text = fillTemplate(str(rt, 'text'), ctx.scope, num(rt, 'decimals', 2))
    const align = (str(rt, 'align', 'center') as CanvasTextAlign)
    const x = align === 'left' ? -rt.w / 2 : align === 'right' ? rt.w / 2 : 0
    const bg = str(rt, 'background') ? color(rt, 'background', '') : ''
    if (bg) { roundRect(g, -rt.w / 2, -rt.h / 2, rt.w, rt.h, 6); g.fillStyle = bg; g.fill() }
    const size = num(rt, 'fontSize', 16)
    // words wrap to the box's width (a line break in the text starts a new line too)
    g.save()
    g.font = `${bool(rt, 'bold') ? '600 ' : ''}${size}px system-ui, -apple-system, "Segoe UI", sans-serif`
    const room = Math.max(20, rt.w - 8)
    const lines: string[] = []
    for (const para of text.split('\n')) {
      let cur = ''
      for (const word of para.split(' ')) {
        const next = cur ? `${cur} ${word}` : word
        if (cur && g.measureText(next).width > room) { lines.push(cur); cur = word } else cur = next
      }
      lines.push(cur)
    }
    g.restore()
    lines.forEach((ln, i) => label(g, ln, x + (align === 'left' ? 6 : align === 'right' ? -6 : 0), (i - (lines.length - 1) / 2) * size * 1.25, { size, color: color(rt, 'color', '#0f172a'), bold: bool(rt, 'bold'), align }))
  }
})

registerComponent({
  type: 'arrow', label: 'Arrow', category: 'basic', size: [140, 24],
  icon: 'M4 12h14m-4-4l4 4-4 4',
  props: [
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'width', label: 'Line width', type: 'number', min: 1, max: 16, step: 0.5 },
    { key: 'both', label: 'Head at both ends', type: 'bool' },
    { key: 'dashed', label: 'Dashed', type: 'bool' },
    { key: 'flow', label: 'Moving dashes (flow)', type: 'bool' },
    { key: 'flowSpeed', label: 'Flow speed', type: 'number', min: 0, max: 200 },
    { key: 'label', label: 'Label', type: 'text' }
  ],
  defaults: { color: '#0f172a', width: 3, both: false, dashed: false, flow: false, flowSpeed: 40, label: '' },
  draw(g, rt, ctx) {
    const col = color(rt, 'color', '#0f172a')
    const dashed = bool(rt, 'dashed') || bool(rt, 'flow')
    g.save()
    if (dashed) {
      g.setLineDash([10, 7])
      if (bool(rt, 'flow')) g.lineDashOffset = -(ctx.t * num(rt, 'flowSpeed', 40)) % 17
    }
    arrow(g, -rt.w / 2, 0, rt.w / 2, 0, col, num(rt, 'width', 3), 8 + num(rt, 'width', 3) * 2, bool(rt, 'both'))
    g.restore()
    const text = fillTemplate(str(rt, 'label'), ctx.scope)
    if (text) label(g, text, 0, -num(rt, 'width', 3) - 12, { size: 13, color: col, bold: true })
  }
})

// A line between two objects (or two points): chords, radii, connecting lines
registerComponent({
  type: 'segment', label: 'Connector line', category: 'basic', size: [120, 4], world: true,
  icon: 'M5 19L19 5M5 19a1 1 0 100-.01M19 5a1 1 0 100-.01',
  props: [
    { key: 'from', label: 'From object', type: 'object', fixed: true },
    { key: 'to', label: 'To object', type: 'object', fixed: true },
    { key: 'x1', label: 'Start x (no object)', type: 'number', group: 'Without objects' },
    { key: 'y1', label: 'Start y', type: 'number', group: 'Without objects' },
    { key: 'x2', label: 'End x', type: 'number', group: 'Without objects' },
    { key: 'y2', label: 'End y', type: 'number', group: 'Without objects' },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'width', label: 'Width', type: 'number', min: 1, max: 12, step: 0.5 },
    { key: 'dashed', label: 'Dashed', type: 'bool' },
    { key: 'arrowEnd', label: 'Arrow head', type: 'bool' },
    { key: 'showLength', label: 'Show its length', type: 'bool' },
    { key: 'scale', label: 'Stage units per length unit', type: 'number', min: 0.01 }
  ],
  defaults: { from: '', to: '', x1: 0, y1: 0, x2: 120, y2: 0, color: '#334155', width: 2, dashed: false, arrowEnd: false, showLength: false, scale: 1 },
  outputs: [{ key: 'length', label: 'Length' }, { key: 'angle', label: 'Direction', unit: '°' }],
  place(rt, ctx) {
    const e = segEnds(rt, ctx)
    rt.state.ends = e
    rt.x = (e[0] + e[2]) / 2; rt.y = (e[1] + e[3]) / 2
    rt.w = Math.max(8, Math.abs(e[2] - e[0])); rt.h = Math.max(8, Math.abs(e[3] - e[1])); rt.rotation = 0
    rt.out.length = Math.hypot(e[2] - e[0], e[3] - e[1]) / (num(rt, 'scale', 1) || 1)
    rt.out.angle = -Math.atan2(e[3] - e[1], e[2] - e[0]) * 180 / Math.PI
  },
  draw(g, rt) {
    const e: number[] = rt.state.ends || [0, 0, 0, 0]
    g.save()
    if (bool(rt, 'dashed')) g.setLineDash([7, 5])
    if (bool(rt, 'arrowEnd')) arrow(g, e[0], e[1], e[2], e[3], color(rt, 'color'), num(rt, 'width', 2))
    else { g.strokeStyle = color(rt, 'color'); g.lineWidth = num(rt, 'width', 2); g.lineCap = 'round'; g.beginPath(); g.moveTo(e[0], e[1]); g.lineTo(e[2], e[3]); g.stroke() }
    g.restore()
    if (bool(rt, 'showLength')) label(g, fmt(rt.out.length ?? 0, 2), (e[0] + e[2]) / 2, (e[1] + e[3]) / 2 - 12, { size: 12, bg: 'rgba(255,255,255,0.8)' })
  }
})
function segEnds(rt: ObjRt, ctx: SimCtx): number[] {
  const a = str(rt, 'from') ? ctx.byName.get(str(rt, 'from')) : undefined
  const b = str(rt, 'to') ? ctx.byName.get(str(rt, 'to')) : undefined
  return [a ? a.x : num(rt, 'x1'), a ? a.y : num(rt, 'y1'), b ? b.x : num(rt, 'x2'), b ? b.y : num(rt, 'y2')]
}

registerComponent({
  type: 'dimension', label: 'Measurement indicator', category: 'tools', size: [160, 30],
  icon: 'M4 8v8M20 8v8M4 12h16',
  props: [
    { key: 'text', label: 'Text', type: 'text', help: 'e.g. {L} cm' },
    { key: 'color', label: 'Colour', type: 'color' }
  ],
  defaults: { text: '{L} cm', color: '#7c3aed' },
  draw(g, rt, ctx) {
    const col = color(rt, 'color', '#7c3aed')
    g.strokeStyle = col; g.lineWidth = 1.5
    g.beginPath(); g.moveTo(-rt.w / 2, -8); g.lineTo(-rt.w / 2, 8); g.moveTo(rt.w / 2, -8); g.lineTo(rt.w / 2, 8); g.stroke()
    arrow(g, -rt.w / 2, 0, rt.w / 2, 0, col, 1.5, 7, true)
    label(g, fillTemplate(str(rt, 'text'), ctx.scope), 0, -12, { size: 13, color: col, bold: true, bg: 'rgba(255,255,255,0.85)' })
  }
})

registerComponent({
  type: 'readout', label: 'Value display', category: 'tools', size: [170, 52],
  icon: 'M4 6h16v12H4zM8 12h8',
  props: [
    { key: 'title', label: 'Title', type: 'text' },
    { key: 'formula', label: 'Value', type: 'formula' },
    { key: 'unit', label: 'Unit', type: 'text' },
    { key: 'decimals', label: 'Decimal places', type: 'number', min: 0, max: 6, step: 1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'background', label: 'Background', type: 'color' }
  ],
  defaults: { title: 'Value', formula: 't', unit: 's', decimals: 2, color: '#1e3a8a', background: '#eff6ff' },
  outputs: [{ key: 'value', label: 'Value' }],
  measure(rt, ctx) { rt.out.value = ctx.evaluate(str(rt, 'formula')) },
  draw(g, rt) {
    roundRect(g, -rt.w / 2, -rt.h / 2, rt.w, rt.h, 8)
    g.fillStyle = color(rt, 'background', '#eff6ff'); g.fill()
    g.strokeStyle = color(rt, 'color', '#1e3a8a'); g.globalAlpha = 0.35; g.lineWidth = 1.5; g.stroke(); g.globalAlpha = 1
    const t = str(rt, 'title')
    const v = `${formatNumber(rt.out.value ?? NaN, num(rt, 'decimals', 2), true)} ${str(rt, 'unit')}`.trim()
    if (t) {
      label(g, t, 0, -rt.h / 4, { size: 11, color: '#475569' })
      label(g, v, 0, rt.h / 6, { size: Math.min(22, rt.h * 0.36), color: color(rt, 'color'), bold: true })
    } else label(g, v, 0, 0, { size: Math.min(24, rt.h * 0.45), color: color(rt, 'color'), bold: true })
  }
})

registerComponent({
  type: 'stopwatch', label: 'Stopwatch', category: 'tools', size: [96, 110], keepRatio: true,
  icon: 'M12 8v4l2 2M12 3a9 9 0 100 18 9 9 0 000-18zM10 2h4',
  props: [{ key: 'formula', label: 'Time shown (s)', type: 'formula' }],
  defaults: { formula: 't' },
  outputs: [{ key: 'value', label: 'Time', unit: 's' }],
  measure(rt, ctx) { rt.out.value = ctx.evaluate(str(rt, 'formula')) },
  draw(g, rt) {
    const r = Math.min(rt.w, rt.h * 0.85) / 2
    const cy = rt.h * 0.08
    g.fillStyle = '#334155'; g.fillRect(-r * 0.18, cy - r - r * 0.25, r * 0.36, r * 0.2)
    g.beginPath(); g.arc(0, cy, r, 0, Math.PI * 2); g.fillStyle = '#f8fafc'; g.fill(); g.lineWidth = 4; g.strokeStyle = '#334155'; g.stroke()
    const tv = rt.out.value ?? 0
    g.strokeStyle = '#94a3b8'; g.lineWidth = 1.5
    for (let i = 0; i < 12; i++) { const a = i * Math.PI / 6; g.beginPath(); g.moveTo(Math.sin(a) * r * 0.82, cy - Math.cos(a) * r * 0.82); g.lineTo(Math.sin(a) * r * 0.92, cy - Math.cos(a) * r * 0.92); g.stroke() }
    const a = (tv % 60) / 60 * Math.PI * 2
    g.strokeStyle = '#dc2626'; g.lineWidth = 2.5; g.beginPath(); g.moveTo(0, cy); g.lineTo(Math.sin(a) * r * 0.78, cy - Math.cos(a) * r * 0.78); g.stroke()
    label(g, `${fmt(tv, 2)} s`, 0, cy + r * 0.42, { size: Math.max(10, r * 0.28), bold: true })
  }
})

registerComponent({
  type: 'meter', label: 'Meter (ammeter, voltmeter...)', category: 'tools', size: [120, 100],
  icon: 'M4 16a8 8 0 0116 0M12 16l4-5',
  props: [
    { key: 'kind', label: 'Works as', type: 'select', fixed: true, options: [{ value: 'formula', label: 'Shows a formula' }, { value: 'ammeter', label: 'Ammeter (wire it in line)' }, { value: 'voltmeter', label: 'Voltmeter (wire it across)' }] },
    { key: 'symbol', label: 'Symbol', type: 'text' },
    { key: 'formula', label: 'Reading (formula)', type: 'formula' },
    { key: 'min', label: 'Lowest', type: 'number' },
    { key: 'max', label: 'Highest', type: 'number' },
    { key: 'unit', label: 'Unit', type: 'text' },
    { key: 'decimals', label: 'Decimal places', type: 'number', min: 0, max: 4, step: 1 }
  ],
  defaults: { kind: 'formula', symbol: 'A', formula: '0', min: 0, max: 5, unit: 'A', decimals: 2 },
  terminals: true,
  outputs: [{ key: 'value', label: 'Reading' }],
  measure(rt, ctx) {
    const k = str(rt, 'kind', 'formula')
    rt.out.value = k === 'ammeter' ? (rt.out.current ?? 0) : k === 'voltmeter' ? (rt.out.voltage ?? 0) : ctx.evaluate(str(rt, 'formula'))
  },
  draw(g, rt) {
    roundRect(g, -rt.w / 2, -rt.h / 2, rt.w, rt.h, 10); g.fillStyle = '#f1f5f9'; g.fill(); g.strokeStyle = '#334155'; g.lineWidth = 2; g.stroke()
    const r = Math.min(rt.w * 0.42, rt.h * 0.6)
    const cy = rt.h * 0.22
    g.beginPath(); g.arc(0, cy, r, Math.PI * 1.15, Math.PI * 1.85); g.strokeStyle = '#64748b'; g.lineWidth = 2; g.stroke()
    const lo = num(rt, 'min'), hi = num(rt, 'max', 5)
    const v = rt.out.value ?? 0
    const k = Math.max(0, Math.min(1, (v - lo) / ((hi - lo) || 1)))
    const a = Math.PI * (1.15 + 0.7 * k)
    g.strokeStyle = '#dc2626'; g.lineWidth = 2.5; g.beginPath(); g.moveTo(0, cy); g.lineTo(Math.cos(a) * r * 0.95, cy + Math.sin(a) * r * 0.95); g.stroke()
    label(g, str(rt, 'symbol'), 0, cy - r * 0.35, { size: 14, bold: true, color: '#334155' })
    label(g, `${formatNumber(v, num(rt, 'decimals', 2), true)} ${str(rt, 'unit')}`, 0, rt.h / 2 - 12, { size: 12, bold: true })
  }
})

registerComponent({
  type: 'ruler', label: 'Ruler', category: 'tools', size: [300, 40],
  icon: 'M3 8h18v8H3zM7 8v3M11 8v4M15 8v3M19 8v4',
  props: [
    { key: 'pxPerUnit', label: 'Stage units per cm', type: 'number', min: 0.5, max: 100 },
    { key: 'unit', label: 'Unit', type: 'text' }
  ],
  defaults: { pxPerUnit: 10, unit: 'cm' },
  draw(g, rt) {
    roundRect(g, -rt.w / 2, -rt.h / 2, rt.w, rt.h, 3); g.fillStyle = '#fef3c7'; g.fill(); g.strokeStyle = '#a16207'; g.lineWidth = 1.5; g.stroke()
    const ppu = Math.max(0.5, num(rt, 'pxPerUnit', 10))
    const n = Math.floor(rt.w / ppu)
    const every = ppu < 6 ? 10 : ppu < 14 ? 5 : 1
    g.strokeStyle = '#78350f'; g.lineWidth = 1
    for (let i = 0; i <= n; i++) {
      const x = -rt.w / 2 + i * ppu
      const big = i % (every * (every === 1 ? 5 : 2)) === 0
      g.beginPath(); g.moveTo(x, -rt.h / 2); g.lineTo(x, -rt.h / 2 + (big ? rt.h * 0.45 : i % every === 0 ? rt.h * 0.3 : rt.h * 0.15)); g.stroke()
      if (big) label(g, String(i), x, rt.h / 4, { size: 10, color: '#78350f' })
    }
    label(g, str(rt, 'unit'), rt.w / 2 - 14, rt.h / 4, { size: 10, color: '#78350f' })
  }
})

registerComponent({
  type: 'protractor', label: 'Protractor', category: 'tools', size: [200, 105],
  icon: 'M3 18a9 9 0 0118 0zM12 18V9',
  props: [{ key: 'pointer', label: 'Pointer angle', type: 'number', min: 0, max: 180, unit: '°' }, { key: 'showPointer', label: 'Show pointer', type: 'bool' }],
  defaults: { pointer: 45, showPointer: true },
  draw(g, rt) {
    const r = Math.min(rt.w / 2, rt.h)
    const cy = rt.h / 2
    g.beginPath(); g.arc(0, cy, r, Math.PI, 0); g.closePath(); g.fillStyle = 'rgba(219,234,254,0.75)'; g.fill(); g.strokeStyle = '#1d4ed8'; g.lineWidth = 1.5; g.stroke()
    for (let d = 0; d <= 180; d += 5) {
      const a = Math.PI + d * Math.PI / 180
      const len = d % 30 === 0 ? 0.16 : d % 10 === 0 ? 0.1 : 0.05
      g.beginPath(); g.moveTo(Math.cos(a) * r, cy + Math.sin(a) * r); g.lineTo(Math.cos(a) * r * (1 - len), cy + Math.sin(a) * r * (1 - len)); g.stroke()
      if (d % 30 === 0) label(g, String(d), Math.cos(a) * r * 0.74, cy + Math.sin(a) * r * 0.74, { size: 10, color: '#1e3a8a' })
    }
    if (bool(rt, 'showPointer')) {
      const a = Math.PI + num(rt, 'pointer') * Math.PI / 180
      g.strokeStyle = '#dc2626'; g.lineWidth = 2; g.beginPath(); g.moveTo(0, cy); g.lineTo(Math.cos(a) * r, cy + Math.sin(a) * r); g.stroke()
    }
  }
})

// ---- A graph that draws itself as the simulation runs (or a function over a range) ----
const SERIES = [1, 2, 3]
registerComponent({
  type: 'graph', label: 'Dynamic graph', category: 'tools', size: [300, 200],
  icon: 'M4 4v16h16M7 15l4-5 3 3 5-7',
  props: [
    { key: 'title', label: 'Title', type: 'text' },
    { key: 'mode', label: 'Kind', type: 'select', fixed: true, options: [{ value: 'time', label: 'Draws as it runs' }, { value: 'function', label: 'y as a formula of x' }] },
    { key: 'x', label: 'x (as it runs)', type: 'formula', help: 'What goes along the bottom, e.g. t' },
    ...SERIES.flatMap(i => [
      { key: `y${i}`, label: `Line ${i}`, type: 'formula' as const, group: `Line ${i}`, help: i === 1 ? 'e.g. bob.angle, or in "formula of x" mode: a*x^2 + b' : undefined },
      { key: `c${i}`, label: 'Colour', type: 'color' as const, group: `Line ${i}` },
      { key: `n${i}`, label: 'Name', type: 'text' as const, group: `Line ${i}` }
    ]),
    { key: 'xLabel', label: 'x axis title', type: 'text', group: 'Axes' },
    { key: 'yLabel', label: 'y axis title', type: 'text', group: 'Axes' },
    { key: 'auto', label: 'Fit the axes to the data', type: 'bool', group: 'Axes' },
    { key: 'xMin', label: 'x from', type: 'number', group: 'Axes' },
    { key: 'xMax', label: 'x to', type: 'number', group: 'Axes' },
    { key: 'yMin', label: 'y from', type: 'number', group: 'Axes' },
    { key: 'yMax', label: 'y to', type: 'number', group: 'Axes' },
    { key: 'maxPoints', label: 'Points kept', type: 'number', min: 20, max: 2000, step: 10, group: 'Axes' }
  ],
  defaults: { title: '', mode: 'time', x: 't', y1: 'sin(t)', c1: '#2563eb', n1: '', y2: '', c2: '#dc2626', n2: '', y3: '', c3: '#16a34a', n3: '', xLabel: 't (s)', yLabel: '', auto: true, xMin: 0, xMax: 10, yMin: -1, yMax: 1, maxPoints: 600 },
  init(rt) { rt.state.pts = [[], [], []]; rt.state.acc = 0 },
  step(rt, dt, ctx) {
    if (str(rt, 'mode') === 'function') return
    rt.state.acc = (rt.state.acc ?? 0) + dt
    if (rt.state.acc < 1 / 30) return
    rt.state.acc = 0
    sampleGraph(rt, ctx)
  },
  record(rt, ctx) { if (str(rt, 'mode') !== 'function') sampleGraph(rt, ctx) },
  clear(rt) { rt.state.pts = [[], [], []] },
  draw(g, rt, ctx) { drawGraph(g, rt, ctx) }
})

function sampleGraph(rt: ObjRt, ctx: SimCtx): void {
  const x = ctx.evaluate(str(rt, 'x', 't'))
  const max = Math.max(20, Math.min(2000, num(rt, 'maxPoints', 600)))
  if (!rt.state.pts) rt.state.pts = [[], [], []]
  SERIES.forEach((i, k) => {
    const f = str(rt, `y${i}`)
    if (!f) return
    const y = ctx.evaluate(f)
    if (!Number.isFinite(x) || !Number.isFinite(y)) return
    const arr: number[][] = rt.state.pts[k]
    arr.push([x, y])
    if (arr.length > max) arr.splice(0, arr.length - max)
  })
}

function niceTicks(lo: number, hi: number, count = 5): number[] {
  const span = hi - lo
  if (!(span > 0) || !Number.isFinite(span)) return [lo]
  const raw = span / count
  const mag = Math.pow(10, Math.floor(Math.log10(raw)))
  const step = [1, 2, 2.5, 5, 10].map(m => m * mag).find(s => s >= raw) || raw
  const out: number[] = []
  for (let v = Math.ceil(lo / step) * step; v <= hi + step * 1e-6 && out.length < 50; v += step) out.push(Math.abs(v) < step * 1e-9 ? 0 : v)
  return out
}

function drawGraph(g: CanvasRenderingContext2D, rt: ObjRt, ctx: SimCtx): void {
  const W = rt.w, H = rt.h
  roundRect(g, -W / 2, -H / 2, W, H, 6); g.fillStyle = '#ffffff'; g.fill(); g.strokeStyle = '#cbd5e1'; g.lineWidth = 1; g.stroke()
  const title = str(rt, 'title')
  const padL = 42, padR = 10, padT = title ? 24 : 10, padB = 30
  const L = -W / 2 + padL, T = -H / 2 + padT, PW = W - padL - padR, PH = H - padT - padB
  if (PW < 20 || PH < 20) return
  const fn = str(rt, 'mode') === 'function'
  let xMin = num(rt, 'xMin', 0), xMax = num(rt, 'xMax', 10), yMin = num(rt, 'yMin', -1), yMax = num(rt, 'yMax', 1)
  const series: number[][][] = [[], [], []]
  if (fn) {
    const n = 160
    SERIES.forEach((i, k) => {
      const f = str(rt, `y${i}`)
      if (!f) return
      for (let j = 0; j <= n; j++) {
        const x = xMin + (xMax - xMin) * j / n
        const y = ctx.evaluate(f, { x })
        if (Number.isFinite(y)) series[k].push([x, y])
      }
    })
  } else {
    (rt.state.pts || [[], [], []]).forEach((arr: number[][], k: number) => { series[k] = arr })
  }
  if (bool(rt, 'auto')) {
    const all = series.flat()
    if (all.length) {
      if (!fn) { xMin = Math.min(...all.map(p => p[0])); xMax = Math.max(...all.map(p => p[0])); if (xMax - xMin < 1e-6) xMax = xMin + 1 }
      yMin = Math.min(...all.map(p => p[1])); yMax = Math.max(...all.map(p => p[1]))
      if (yMax - yMin < 1e-6) { yMin -= 1; yMax += 1 }
      const pad = (yMax - yMin) * 0.08
      yMin -= pad; yMax += pad
    }
  }
  const X = (x: number) => L + (x - xMin) / ((xMax - xMin) || 1) * PW
  const Y = (y: number) => T + PH - (y - yMin) / ((yMax - yMin) || 1) * PH
  g.save()
  g.strokeStyle = '#eef2f7'; g.lineWidth = 1
  g.font = '10px system-ui, sans-serif'; g.fillStyle = '#64748b'
  for (const v of niceTicks(xMin, xMax)) { const px = X(v); g.beginPath(); g.moveTo(px, T); g.lineTo(px, T + PH); g.stroke(); g.textAlign = 'center'; g.textBaseline = 'top'; g.fillText(fmt(v, 3), px, T + PH + 3) }
  for (const v of niceTicks(yMin, yMax, 4)) { const py = Y(v); g.beginPath(); g.moveTo(L, py); g.lineTo(L + PW, py); g.stroke(); g.textAlign = 'right'; g.textBaseline = 'middle'; g.fillText(fmt(v, 3), L - 4, py) }
  g.strokeStyle = '#475569'; g.lineWidth = 1.2
  g.beginPath(); g.moveTo(L, T); g.lineTo(L, T + PH); g.lineTo(L + PW, T + PH); g.stroke()
  if (yMin < 0 && yMax > 0) { g.strokeStyle = '#94a3b8'; g.beginPath(); g.moveTo(L, Y(0)); g.lineTo(L + PW, Y(0)); g.stroke() }
  g.beginPath(); g.rect(L, T, PW, PH); g.clip()
  SERIES.forEach((i, k) => {
    const arr = series[k]
    if (!arr.length) return
    g.strokeStyle = color(rt, `c${i}`, '#2563eb'); g.lineWidth = 2; g.lineJoin = 'round'
    g.beginPath()
    arr.forEach((p, j) => { const px = X(p[0]), py = Y(p[1]); if (j) g.lineTo(px, py); else g.moveTo(px, py) })
    g.stroke()
    if (!fn) { const p = arr[arr.length - 1]; g.fillStyle = g.strokeStyle; g.beginPath(); g.arc(X(p[0]), Y(p[1]), 3, 0, Math.PI * 2); g.fill() }
  })
  g.restore()
  if (title) label(g, title, 0, -H / 2 + 12, { size: 12, bold: true })
  label(g, str(rt, 'xLabel'), L + PW / 2, H / 2 - 7, { size: 10, color: '#334155' })
  const yl = str(rt, 'yLabel')
  if (yl) { g.save(); g.translate(-W / 2 + 9, T + PH / 2); g.rotate(-Math.PI / 2); label(g, yl, 0, 0, { size: 10, color: '#334155' }); g.restore() }
  let lx = L + 6
  SERIES.forEach(i => {
    const n = str(rt, `n${i}`)
    if (!n || !str(rt, `y${i}`)) return
    g.fillStyle = color(rt, `c${i}`); g.fillRect(lx, T + 4, 10, 3)
    label(g, n, lx + 14, T + 6, { size: 10, align: 'left' })
    g.font = '10px system-ui'; lx += 24 + g.measureText(n).width
  })
}

// ---- Results table: a row each time Record is pressed ----
const COLS = [1, 2, 3, 4]
registerComponent({
  type: 'table', label: 'Results table', category: 'tools', size: [300, 170],
  icon: 'M4 5h16v14H4zM4 10h16M10 5v14',
  props: [
    { key: 'title', label: 'Title', type: 'text' },
    ...COLS.flatMap(i => [
      { key: `h${i}`, label: `Column ${i} heading`, type: 'text' as const, group: `Column ${i}` },
      { key: `f${i}`, label: `Column ${i} value`, type: 'formula' as const, group: `Column ${i}` }
    ]),
    { key: 'decimals', label: 'Decimal places', type: 'number', min: 0, max: 6, step: 1 },
    { key: 'maxRows', label: 'Rows kept', type: 'number', min: 1, max: 50, step: 1 }
  ],
  defaults: { title: 'Results', h1: 'Length (cm)', f1: 'L', h2: 'Period (s)', f2: 'T', h3: '', f3: '', h4: '', f4: '', decimals: 2, maxRows: 12 },
  outputs: [{ key: 'rows', label: 'Rows recorded' }],
  init(rt) { if (!rt.state.rows) rt.state.rows = [] ; rt.out.rows = rt.state.rows.length },
  record(rt, ctx) {
    const row = COLS.filter(i => str(rt, `f${i}`)).map(i => ctx.evaluate(str(rt, `f${i}`)))
    if (!rt.state.rows) rt.state.rows = []
    rt.state.rows.push(row)
    const max = Math.max(1, Math.min(50, num(rt, 'maxRows', 12)))
    if (rt.state.rows.length > max) rt.state.rows.splice(0, rt.state.rows.length - max)
    rt.out.rows = rt.state.rows.length
  },
  clear(rt) { rt.state.rows = []; rt.out.rows = 0 },
  draw(g, rt) {
    const W = rt.w, H = rt.h
    roundRect(g, -W / 2, -H / 2, W, H, 6); g.fillStyle = '#ffffff'; g.fill(); g.strokeStyle = '#cbd5e1'; g.lineWidth = 1; g.stroke()
    const cols = COLS.filter(i => str(rt, `f${i}`) || str(rt, `h${i}`))
    const title = str(rt, 'title')
    let y = -H / 2 + 4
    if (title) { label(g, title, 0, y + 9, { size: 12, bold: true }); y += 20 }
    const cw = W / Math.max(1, cols.length)
    const rh = 20
    g.fillStyle = '#f1f5f9'; g.fillRect(-W / 2 + 1, y, W - 2, rh)
    cols.forEach((i, k) => label(g, str(rt, `h${i}`), -W / 2 + cw * (k + 0.5), y + rh / 2, { size: 11, bold: true }))
    y += rh
    const rows: number[][] = rt.state.rows || []
    const fit = Math.max(0, Math.floor((H / 2 - y - 2) / rh))
    const shown = rows.slice(-fit)
    shown.forEach((row, r) => {
      if (r % 2) { g.fillStyle = '#f8fafc'; g.fillRect(-W / 2 + 1, y, W - 2, rh) }
      cols.forEach((_i, k) => label(g, formatNumber(row[k] ?? NaN, num(rt, 'decimals', 2), true), -W / 2 + cw * (k + 0.5), y + rh / 2, { size: 11 }))
      y += rh
    })
    if (!rows.length) label(g, 'Press Record to add a row', 0, y + 14, { size: 11, color: '#94a3b8' })
    g.strokeStyle = '#e2e8f0'
    for (let k = 1; k < cols.length; k++) { g.beginPath(); g.moveTo(-W / 2 + cw * k, -H / 2 + (title ? 24 : 4)); g.lineTo(-W / 2 + cw * k, Math.min(H / 2, y)); g.stroke() }
  }
})

// ---- A picture the teacher uploaded (a map, a diagram to lay things over) ----
const imageCache = new Map<string, HTMLImageElement>()
export const isSafeImageSrc = (src: string): boolean => /^\/[A-Za-z0-9_\-./%]+\.(png|jpe?g|gif|webp|svg)$/i.test(src) && !src.includes('..')
registerComponent({
  type: 'image', label: 'Picture', category: 'basic', size: [200, 150],
  icon: 'M4 5h16v14H4zM8 11a2 2 0 100-4 2 2 0 000 4zM20 16l-5-5-9 8',
  props: [{ key: 'src', label: 'Picture', type: 'text', fixed: true, help: 'Upload a picture with the button below' }, { key: 'opacity', label: 'Opacity (%)', type: 'number', min: 0, max: 100 }],
  defaults: { src: '', opacity: 100 },
  draw(g, rt) {
    const src = str(rt, 'src')
    g.globalAlpha = Math.max(0, Math.min(1, num(rt, 'opacity', 100) / 100))
    if (src && isSafeImageSrc(src)) {
      let img = imageCache.get(src)
      if (!img) { img = new Image(); img.src = src; imageCache.set(src, img) }
      if (img.complete && img.naturalWidth) { g.drawImage(img, -rt.w / 2, -rt.h / 2, rt.w, rt.h); g.globalAlpha = 1; return }
    }
    g.globalAlpha = 1
    g.setLineDash([6, 4]); g.strokeStyle = '#94a3b8'; g.strokeRect(-rt.w / 2, -rt.h / 2, rt.w, rt.h); g.setLineDash([])
    label(g, 'Picture', 0, 0, { size: 12, color: '#64748b' })
  }
})
