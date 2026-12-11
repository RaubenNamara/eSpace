/** Geography: relief, water, weather, soils, vegetation, contours, volcanoes and plates */
import { registerCategory, registerComponent, num, str, bool, color, arrow, label, seeded, fmt } from '../registry'

registerCategory({ key: 'geography', label: 'Geography' })

const wrap = (v: number, lo: number, hi: number) => { const s = hi - lo; return ((((v - lo) % s) + s) % s) + lo }

registerComponent({
  type: 'mountain', label: 'Mountain', category: 'geography', size: [260, 160],
  icon: 'M3 20l6-10 4 6 3-4 5 8z',
  props: [
    { key: 'peaks', label: 'Peaks', type: 'number', min: 1, max: 4, step: 1 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'snow', label: 'Snow on top', type: 'bool' },
    { key: 'seed', label: 'Shape (any number)', type: 'number', step: 1 },
    { key: 'label', label: 'Label', type: 'text' }
  ],
  defaults: { peaks: 2, color: '#78716c', snow: true, seed: 3, label: '' },
  draw(g, rt) {
    const n = Math.max(1, Math.min(4, Math.round(num(rt, 'peaks', 2))))
    const rnd = seeded(num(rt, 'seed', 3))
    const W = rt.w, H = rt.h
    for (let i = 0; i < n; i++) {
      const cx = -W / 2 + W * (i + 0.5) / n + (rnd() - 0.5) * W / n * 0.3
      const ph = H * (0.65 + rnd() * 0.35)
      const half = W / n * (0.7 + rnd() * 0.3)
      const top = H / 2 - ph
      g.beginPath(); g.moveTo(cx - half, H / 2); g.lineTo(cx - half * 0.15, top + ph * 0.05); g.lineTo(cx, top); g.lineTo(cx + half * 0.2, top + ph * 0.08); g.lineTo(cx + half, H / 2); g.closePath()
      g.fillStyle = color(rt, 'color', '#78716c'); g.fill()
      g.beginPath(); g.moveTo(cx, top); g.lineTo(cx + half * 0.2, top + ph * 0.08); g.lineTo(cx + half, H / 2); g.lineTo(cx + half * 0.1, H / 2); g.closePath()
      g.fillStyle = 'rgba(0,0,0,0.12)'; g.fill()
      if (bool(rt, 'snow')) {
        g.beginPath(); g.moveTo(cx - half * 0.27, top + ph * 0.25); g.lineTo(cx - half * 0.15, top + ph * 0.05); g.lineTo(cx, top); g.lineTo(cx + half * 0.2, top + ph * 0.08); g.lineTo(cx + half * 0.3, top + ph * 0.24)
        g.lineTo(cx + half * 0.12, top + ph * 0.2); g.lineTo(cx, top + ph * 0.28); g.lineTo(cx - half * 0.12, top + ph * 0.2); g.closePath()
        g.fillStyle = '#f8fafc'; g.fill()
      }
    }
    if (str(rt, 'label')) label(g, str(rt, 'label'), 0, H / 2 - 14, { size: 13, bold: true, color: '#fff' })
  }
})

registerComponent({
  type: 'river', label: 'River', category: 'geography', size: [420, 140],
  icon: 'M3 8c4 0 4 8 8 8s4-8 8-8',
  props: [
    { key: 'meander', label: 'How much it bends', type: 'number', min: 0, max: 100 },
    { key: 'bends', label: 'Bends', type: 'number', min: 1, max: 8, step: 0.5 },
    { key: 'widthStart', label: 'Width at the source', type: 'number', min: 1, max: 80 },
    { key: 'widthEnd', label: 'Width at the mouth', type: 'number', min: 1, max: 120 },
    { key: 'flow', label: 'Flow speed', type: 'number', min: 0, max: 100 },
    { key: 'color', label: 'Water colour', type: 'color' },
    { key: 'labels', label: 'Label the courses', type: 'bool' }
  ],
  defaults: { meander: 45, bends: 3, widthStart: 4, widthEnd: 26, flow: 30, color: '#3b82f6', labels: true },
  outputs: [{ key: 'flow', label: 'Flow speed' }],
  measure(rt) { rt.out.flow = num(rt, 'flow', 30) },
  draw(g, rt, ctx) {
    const W = rt.w, H = rt.h
    const amp = H / 2 * num(rt, 'meander', 45) / 100
    const bends = num(rt, 'bends', 3)
    const n = 80
    const pt = (k: number) => {
      // the bends grow downstream, like a river reaching its lower course
      const x = -W / 2 + W * k
      const y = Math.sin(k * bends * Math.PI * 2) * amp * (0.25 + 0.75 * k)
      return { x, y }
    }
    const w0 = num(rt, 'widthStart', 4), w1 = num(rt, 'widthEnd', 26)
    const left: { x: number; y: number }[] = [], right: { x: number; y: number }[] = []
    for (let i = 0; i <= n; i++) {
      const k = i / n, p = pt(k), q = pt(Math.min(1, k + 1 / n)), p0 = pt(Math.max(0, k - 1 / n))
      const dx = q.x - p0.x, dy = q.y - p0.y, l = Math.hypot(dx, dy) || 1
      const hw = (w0 + (w1 - w0) * k) / 2
      left.push({ x: p.x - dy / l * hw, y: p.y + dx / l * hw }); right.push({ x: p.x + dy / l * hw, y: p.y - dx / l * hw })
    }
    g.beginPath(); left.forEach((p, i) => (i ? g.lineTo(p.x, p.y) : g.moveTo(p.x, p.y))); right.reverse().forEach(p => g.lineTo(p.x, p.y)); g.closePath()
    g.fillStyle = color(rt, 'color', '#3b82f6'); g.fill()
    // ripples moving downstream
    const speed = num(rt, 'flow', 30) / 100
    g.strokeStyle = 'rgba(255,255,255,0.7)'; g.lineWidth = 1.5
    for (let j = 0; j < 14; j++) {
      const k = wrap(j / 14 + ctx.t * speed * 0.08, 0, 1)
      const p = pt(k), q = pt(Math.min(1, k + 0.015))
      g.beginPath(); g.moveTo(p.x, p.y); g.lineTo(q.x, q.y); g.stroke()
    }
    if (bool(rt, 'labels')) {
      label(g, 'Upper course', -W / 2 + W * 0.15, H / 2 - 8, { size: 11, color: '#1e3a8a', bold: true })
      label(g, 'Middle course', 0, H / 2 - 8, { size: 11, color: '#1e3a8a', bold: true })
      label(g, 'Lower course', W / 2 - W * 0.15, H / 2 - 8, { size: 11, color: '#1e3a8a', bold: true })
    }
  }
})

registerComponent({
  type: 'lake', label: 'Lake / sea', category: 'geography', size: [260, 90],
  icon: 'M3 14c3-3 6 3 9 0s6 3 9 0M4 18h16',
  props: [
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'waves', label: 'Waves', type: 'bool' },
    { key: 'label', label: 'Label', type: 'text' }
  ],
  defaults: { color: '#2563eb', waves: true, label: 'Sea' },
  draw(g, rt, ctx) {
    g.beginPath(); g.ellipse(0, 0, rt.w / 2, rt.h / 2, 0, 0, Math.PI * 2); g.fillStyle = color(rt, 'color', '#2563eb'); g.fill()
    if (bool(rt, 'waves')) {
      g.save(); g.beginPath(); g.ellipse(0, 0, rt.w / 2, rt.h / 2, 0, 0, Math.PI * 2); g.clip()
      g.strokeStyle = 'rgba(255,255,255,0.5)'; g.lineWidth = 1.5
      for (let r = -rt.h / 3; r <= rt.h / 3; r += rt.h / 5) {
        g.beginPath()
        for (let x = -rt.w / 2; x <= rt.w / 2; x += 6) { const y = r + Math.sin(x / 14 + ctx.t * 2 + r) * 3; if (x === -rt.w / 2) g.moveTo(x, y); else g.lineTo(x, y) }
        g.stroke()
      }
      g.restore()
    }
    if (str(rt, 'label')) label(g, str(rt, 'label'), 0, 0, { size: 14, color: '#fff', bold: true })
  }
})

registerComponent({
  type: 'rain', label: 'Rainfall', category: 'geography', size: [160, 140],
  icon: 'M8 14l-2 4M12 14l-2 4M16 14l-2 4M6 11a4 4 0 010-8 5 5 0 019 1 3 3 0 011 7z',
  props: [
    { key: 'intensity', label: 'Amount of rain', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'speed', label: 'Fall speed', type: 'number', min: 10, max: 600 },
    { key: 'slant', label: 'Slant (wind)', type: 'number', min: -60, max: 60, unit: '°' },
    { key: 'color', label: 'Colour', type: 'color' }
  ],
  defaults: { intensity: 60, speed: 220, slant: 10, color: '#60a5fa' },
  draw(g, rt, ctx) {
    const n = Math.round(num(rt, 'intensity', 60) * 0.8)
    const rnd = seeded(7)
    const sp = num(rt, 'speed', 220)
    const sl = Math.tan(num(rt, 'slant', 10) * Math.PI / 180)
    g.save(); g.beginPath(); g.rect(-rt.w / 2, -rt.h / 2, rt.w, rt.h); g.clip()
    g.strokeStyle = color(rt, 'color', '#60a5fa'); g.lineWidth = 1.6; g.lineCap = 'round'
    for (let i = 0; i < n; i++) {
      const x0 = -rt.w / 2 + rnd() * rt.w * 1.3 - rt.w * 0.15
      const phase = rnd()
      const y = wrap(-rt.h / 2 + (phase * rt.h + ctx.t * sp), -rt.h / 2, rt.h / 2)
      const x = x0 + (y + rt.h / 2) * sl
      g.beginPath(); g.moveTo(x, y); g.lineTo(x + 8 * sl, y + 8); g.stroke()
    }
    g.restore()
  }
})

registerComponent({
  type: 'cloud', label: 'Cloud', category: 'geography', size: [150, 80],
  icon: 'M7 18a4 4 0 010-8 5 5 0 019.6-1A4 4 0 1117 18z',
  props: [
    { key: 'darkness', label: 'Darkness', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'drift', label: 'Drift speed (wind)', type: 'number', min: -200, max: 200 },
    { key: 'range', label: 'Drift distance', type: 'number', min: 0, max: 1000 },
    { key: 'label', label: 'Label', type: 'text' }
  ],
  defaults: { darkness: 10, drift: 0, range: 200, label: '' },
  draw(g, rt, ctx) {
    const d = num(rt, 'darkness', 10) / 100
    const range = num(rt, 'range', 200)
    const off = range > 0 ? wrap(ctx.t * num(rt, 'drift'), -range / 2, range / 2) : 0
    const shade = Math.round(255 - d * 150)
    g.fillStyle = `rgb(${shade},${shade},${Math.min(255, shade + 8)})`
    const w = rt.w, h = rt.h
    g.beginPath()
    g.ellipse(off - w * 0.22, h * 0.12, w * 0.26, h * 0.32, 0, 0, Math.PI * 2)
    g.ellipse(off + w * 0.02, -h * 0.1, w * 0.3, h * 0.42, 0, 0, Math.PI * 2)
    g.ellipse(off + w * 0.26, h * 0.12, w * 0.24, h * 0.3, 0, 0, Math.PI * 2)
    g.fill()
    g.fillRect(off - w * 0.42, h * 0.1, w * 0.84, h * 0.32)
    if (str(rt, 'label')) label(g, str(rt, 'label'), off, h * 0.1, { size: 12, bold: true, color: d > 0.5 ? '#fff' : '#334155' })
  }
})

registerComponent({
  type: 'sun', label: 'Sun', category: 'geography', size: [100, 100], keepRatio: true,
  icon: 'M12 8a4 4 0 100 8 4 4 0 000-8zM12 2v2M12 20v2M4 12H2M22 12h-2M5 5l1.5 1.5M17.5 17.5L19 19M5 19l1.5-1.5M17.5 6.5L19 5',
  props: [
    { key: 'intensity', label: 'Heat / brightness', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'spin', label: 'Rays turn', type: 'bool' }
  ],
  defaults: { intensity: 70, spin: true },
  draw(g, rt, ctx) {
    const k = num(rt, 'intensity', 70) / 100
    const r = Math.min(rt.w, rt.h) * 0.28
    g.save(); g.rotate(bool(rt, 'spin') ? ctx.t * 0.3 : 0)
    g.strokeStyle = '#f59e0b'; g.lineWidth = 3; g.lineCap = 'round'
    for (let i = 0; i < 12; i++) { const a = i * Math.PI / 6; g.beginPath(); g.moveTo(Math.cos(a) * r * 1.25, Math.sin(a) * r * 1.25); g.lineTo(Math.cos(a) * r * (1.4 + k * 0.4), Math.sin(a) * r * (1.4 + k * 0.4)); g.stroke() }
    g.restore()
    g.beginPath(); g.arc(0, 0, r, 0, Math.PI * 2)
    g.fillStyle = `rgb(250,${Math.round(204 - k * 60)},${Math.round(21 + (1 - k) * 60)})`; g.shadowColor = '#fbbf24'; g.shadowBlur = 10 + k * 25; g.fill(); g.shadowBlur = 0
  }
})

registerComponent({
  type: 'soil', label: 'Soil layers', category: 'geography', size: [220, 240],
  icon: 'M4 5h16v14H4zM4 9h16M4 13h16',
  props: [
    { key: 'layers', label: 'Layers', type: 'number', min: 2, max: 5, step: 1 },
    { key: 'names', label: 'Layer names (comma between)', type: 'text' },
    { key: 'showGrass', label: 'Grass on top', type: 'bool' },
    { key: 'showLabels', label: 'Label the layers', type: 'bool' }
  ],
  defaults: { layers: 4, names: 'Topsoil (humus),Subsoil,Weathered rock,Bedrock', showGrass: true, showLabels: true },
  draw(g, rt) {
    const n = Math.max(2, Math.min(5, Math.round(num(rt, 'layers', 4))))
    const names = str(rt, 'names').split(',').map(s => s.trim())
    const cols = ['#3f2a1d', '#7c4a26', '#a8875f', '#8d8a85', '#5f5a55']
    const top = -rt.h / 2 + (bool(rt, 'showGrass') ? 12 : 0)
    const lh = (rt.h / 2 - top) / n
    const rnd = seeded(11)
    for (let i = 0; i < n; i++) {
      const y = top + i * lh
      g.fillStyle = cols[i]; g.fillRect(-rt.w / 2, y, rt.w, lh + 0.5)
      // stones grow bigger with depth
      g.fillStyle = 'rgba(255,255,255,0.18)'
      for (let s = 0; s < 10; s++) { g.beginPath(); g.ellipse(-rt.w / 2 + rnd() * rt.w, y + rnd() * lh, 1 + i * 2.5 * rnd(), 1 + i * 1.8 * rnd(), rnd() * 3, 0, Math.PI * 2); g.fill() }
      if (bool(rt, 'showLabels') && names[i]) label(g, names[i], 0, y + lh / 2, { size: 12, color: '#fff', bold: true, bg: 'rgba(0,0,0,0.25)' })
    }
    if (bool(rt, 'showGrass')) {
      g.fillStyle = '#16a34a'; g.fillRect(-rt.w / 2, -rt.h / 2 + 6, rt.w, 6)
      g.strokeStyle = '#15803d'; g.lineWidth = 1.5
      for (let x = -rt.w / 2 + 3; x < rt.w / 2; x += 6) { g.beginPath(); g.moveTo(x, -rt.h / 2 + 8); g.lineTo(x + 2, -rt.h / 2); g.stroke() }
    }
  }
})

registerComponent({
  type: 'vegetation', label: 'Vegetation', category: 'geography', size: [200, 90],
  icon: 'M12 3l5 8h-3l4 6H6l4-6H7zM12 17v4',
  props: [
    { key: 'kind', label: 'Kind', type: 'select', options: [{ value: 'forest', label: 'Forest' }, { value: 'savanna', label: 'Savanna' }, { value: 'grass', label: 'Grassland' }, { value: 'crops', label: 'Crops' }] },
    { key: 'density', label: 'How thick', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'health', label: 'Greenness', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'sway', label: 'Sways in the wind', type: 'number', min: 0, max: 100 }
  ],
  defaults: { kind: 'forest', density: 60, health: 85, sway: 20 },
  draw(g, rt, ctx) {
    const kind = str(rt, 'kind', 'forest')
    const dens = num(rt, 'density', 60) / 100
    const h = num(rt, 'health', 85) / 100
    const green = `rgb(${Math.round(120 - h * 90)},${Math.round(100 + h * 70)},${Math.round(40 + h * 20)})`
    const rnd = seeded(5)
    const n = Math.round(3 + dens * (kind === 'grass' || kind === 'crops' ? 40 : 14))
    const sway = num(rt, 'sway', 20) / 100
    const items = Array.from({ length: n }, () => ({ x: -rt.w / 2 + rnd() * rt.w, s: 0.6 + rnd() * 0.5, p: rnd() * 6 })).sort((a, b) => a.s - b.s)
    for (const it of items) {
      const lean = Math.sin(ctx.t * 1.5 + it.p) * sway * 4
      const base = rt.h / 2
      if (kind === 'forest') {
        const th = rt.h * 0.9 * it.s
        g.fillStyle = '#78350f'; g.fillRect(it.x - 2, base - th * 0.3, 4, th * 0.3)
        g.fillStyle = green; g.beginPath(); g.moveTo(it.x + lean, base - th); g.lineTo(it.x + th * 0.28, base - th * 0.25); g.lineTo(it.x - th * 0.28, base - th * 0.25); g.closePath(); g.fill()
      } else if (kind === 'savanna') {
        const th = rt.h * 0.75 * it.s
        g.strokeStyle = '#78350f'; g.lineWidth = 3; g.beginPath(); g.moveTo(it.x, base); g.lineTo(it.x + lean, base - th); g.stroke()
        g.fillStyle = green; g.beginPath(); g.ellipse(it.x + lean, base - th, th * 0.5, th * 0.14, 0, 0, Math.PI * 2); g.fill()
      } else {
        const th = rt.h * (kind === 'crops' ? 0.55 : 0.35) * it.s
        g.strokeStyle = green; g.lineWidth = kind === 'crops' ? 2.5 : 1.8
        g.beginPath(); g.moveTo(it.x, base); g.quadraticCurveTo(it.x, base - th * 0.6, it.x + lean * 2, base - th); g.stroke()
        if (kind === 'crops') { g.fillStyle = '#eab308'; g.beginPath(); g.ellipse(it.x + lean * 2, base - th, 2.5, 6, 0, 0, Math.PI * 2); g.fill() }
      }
    }
  }
})

const WEATHER = [
  { value: 'sunny', label: 'Sunny' }, { value: 'cloudy', label: 'Cloudy' }, { value: 'partly', label: 'Partly cloudy' },
  { value: 'rain', label: 'Rain' }, { value: 'storm', label: 'Thunderstorm' }, { value: 'snow', label: 'Snow' }, { value: 'wind', label: 'Windy' }, { value: 'fog', label: 'Fog' }
]
registerComponent({
  type: 'weather', label: 'Weather symbol', category: 'geography', size: [70, 70], keepRatio: true,
  icon: 'M12 5a4 4 0 100 8M7 19a3 3 0 010-6h8a3 3 0 010 6z',
  props: [{ key: 'kind', label: 'Symbol', type: 'select', options: WEATHER }, { key: 'showName', label: 'Show its name', type: 'bool' }],
  defaults: { kind: 'rain', showName: false },
  draw(g, rt) {
    const s = Math.min(rt.w, rt.h) / 70
    g.save(); g.scale(s, s)
    const k = str(rt, 'kind', 'rain')
    const cloud = (dx: number, dy: number, col = '#94a3b8') => { g.fillStyle = col; g.beginPath(); g.ellipse(dx - 10, dy + 4, 12, 9, 0, 0, Math.PI * 2); g.ellipse(dx + 4, dy - 3, 14, 12, 0, 0, Math.PI * 2); g.ellipse(dx + 16, dy + 5, 10, 8, 0, 0, Math.PI * 2); g.fill() }
    const sun = (dx: number, dy: number, r: number) => { g.fillStyle = '#f59e0b'; g.beginPath(); g.arc(dx, dy, r, 0, Math.PI * 2); g.fill(); g.strokeStyle = '#f59e0b'; g.lineWidth = 2.5; for (let i = 0; i < 8; i++) { const a = i * Math.PI / 4; g.beginPath(); g.moveTo(dx + Math.cos(a) * (r + 4), dy + Math.sin(a) * (r + 4)); g.lineTo(dx + Math.cos(a) * (r + 9), dy + Math.sin(a) * (r + 9)); g.stroke() } }
    if (k === 'sunny') sun(0, 0, 14)
    else if (k === 'partly') { sun(-8, -8, 11); cloud(4, 6, '#cbd5e1') }
    else if (k === 'cloudy') cloud(0, 0)
    else if (k === 'rain' || k === 'storm' || k === 'snow') {
      cloud(0, -8, k === 'storm' ? '#64748b' : '#94a3b8')
      if (k === 'rain') { g.strokeStyle = '#3b82f6'; g.lineWidth = 2.5; for (const x of [-10, 0, 10]) { g.beginPath(); g.moveTo(x, 12); g.lineTo(x - 4, 24); g.stroke() } }
      if (k === 'storm') { g.fillStyle = '#facc15'; g.beginPath(); g.moveTo(2, 8); g.lineTo(-6, 22); g.lineTo(0, 22); g.lineTo(-4, 32); g.lineTo(8, 16); g.lineTo(2, 16); g.closePath(); g.fill() }
      if (k === 'snow') { g.fillStyle = '#93c5fd'; for (const [x, y] of [[-10, 16], [2, 22], [12, 15]]) { g.beginPath(); g.arc(x, y, 3, 0, Math.PI * 2); g.fill() } }
    } else if (k === 'wind') {
      g.strokeStyle = '#64748b'; g.lineWidth = 3; g.lineCap = 'round'
      for (const [y, l] of [[-10, 26], [0, 32], [10, 20]]) { g.beginPath(); g.moveTo(-20, y); g.lineTo(-20 + l, y); g.arc(-20 + l, y - 5, 5, Math.PI / 2, -Math.PI / 2, true); g.stroke() }
    } else if (k === 'fog') { g.strokeStyle = '#94a3b8'; g.lineWidth = 3; for (const y of [-12, -4, 4, 12]) { g.beginPath(); g.moveTo(-22, y); g.lineTo(22, y); g.stroke() } }
    g.restore()
    if (bool(rt, 'showName')) label(g, WEATHER.find(w => w.value === k)?.label || '', 0, rt.h / 2 + 8, { size: 11, bold: true })
  }
})

registerComponent({
  type: 'contours', label: 'Contour lines', category: 'geography', size: [260, 200],
  icon: 'M12 4c5 0 8 3 8 8s-3 8-8 8-8-3-8-8 3-8 8-8zM12 8c3 0 4 2 4 4s-1 4-4 4-4-2-4-4 1-4 4-4z',
  props: [
    { key: 'count', label: 'Lines', type: 'number', min: 2, max: 14, step: 1 },
    { key: 'interval', label: 'Height between lines', type: 'number', min: 1, max: 1000, unit: 'm' },
    { key: 'base', label: 'Height of the outer line', type: 'number', min: 0, max: 5000, unit: 'm' },
    { key: 'steep', label: 'Steep side (lines closer)', type: 'number', min: 0, max: 90 },
    { key: 'wobble', label: 'Irregular', type: 'number', min: 0, max: 40 },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'shade', label: 'Layer colours', type: 'bool' },
    { key: 'labels', label: 'Height labels', type: 'bool' }
  ],
  defaults: { count: 6, interval: 100, base: 200, steep: 40, wobble: 14, color: '#a16207', shade: true, labels: true },
  outputs: [{ key: 'summit', label: 'Height of the top line', unit: 'm' }],
  measure(rt) { rt.out.summit = num(rt, 'base', 200) + (Math.round(num(rt, 'count', 6)) - 1) * num(rt, 'interval', 100) },
  draw(g, rt) {
    const n = Math.max(2, Math.min(14, Math.round(num(rt, 'count', 6))))
    const steep = num(rt, 'steep', 40) / 100
    const wob = num(rt, 'wobble', 14) / 100
    const rnd = seeded(21)
    const harm = [rnd(), rnd(), rnd(), rnd()].map(v => v * Math.PI * 2)
    const ring = (k: number) => {
      const pts: { x: number; y: number }[] = []
      for (let i = 0; i <= 72; i++) {
        const a = i / 72 * Math.PI * 2
        const r = 1 + wob * (Math.sin(a * 2 + harm[0]) * 0.6 + Math.sin(a * 3 + harm[1]) * 0.4)
        // the summit sits off-centre towards the steep side
        const cx = steep * rt.w * 0.25 * k, cy = -steep * rt.h * 0.08 * k
        pts.push({ x: cx + Math.cos(a) * rt.w / 2 * (1 - k) * r * 0.92, y: cy + Math.sin(a) * rt.h / 2 * (1 - k) * r * 0.92 })
      }
      return pts
    }
    for (let i = 0; i < n; i++) {
      const k = i / n
      const pts = ring(k)
      g.beginPath(); pts.forEach((p, j) => (j ? g.lineTo(p.x, p.y) : g.moveTo(p.x, p.y))); g.closePath()
      if (bool(rt, 'shade')) { const t = i / Math.max(1, n - 1); g.fillStyle = `rgb(${Math.round(190 + t * 50)},${Math.round(225 - t * 70)},${Math.round(160 - t * 100)})`; g.fill() }
      g.strokeStyle = color(rt, 'color', '#a16207'); g.lineWidth = i % 5 === 4 ? 2.4 : 1.4; g.stroke()
      if (bool(rt, 'labels')) {
        const p = pts[54]
        label(g, String(num(rt, 'base', 200) + i * num(rt, 'interval', 100)), p.x, p.y, { size: 10, color: '#713f12', bg: 'rgba(255,255,255,0.75)' })
      }
    }
    const top = ring((n - 0.4) / n)[0]
    g.fillStyle = '#713f12'; g.beginPath(); g.moveTo(top.x - 8, top.y + 4); g.lineTo(top.x, top.y - 8); g.lineTo(top.x + 8, top.y + 4); g.closePath(); g.fill()
  }
})

registerComponent({
  type: 'volcano', label: 'Volcano', category: 'geography', size: [300, 260],
  icon: 'M4 20l6-10h4l6 10zM10 10l-1-4M14 10l1-4M12 10V5',
  props: [
    { key: 'pressure', label: 'Pressure of the magma', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'threshold', label: 'Erupts above', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'showInside', label: 'Show the inside (cross-section)', type: 'bool' },
    { key: 'showLabels', label: 'Labels', type: 'bool' }
  ],
  defaults: { pressure: 40, threshold: 70, showInside: true, showLabels: true },
  outputs: [{ key: 'erupting', label: 'Erupting (1/0)' }],
  measure(rt) { rt.out.erupting = num(rt, 'pressure', 40) >= num(rt, 'threshold', 70) ? 1 : 0 },
  draw(g, rt, ctx) {
    const W = rt.w, H = rt.h
    const base = H / 2, top = -H / 2 + H * 0.3
    const crater = W * 0.08
    g.beginPath(); g.moveTo(-W / 2, base); g.lineTo(-crater, top); g.lineTo(crater, top); g.lineTo(W / 2, base); g.closePath()
    g.fillStyle = '#78716c'; g.fill()
    const inside = bool(rt, 'showInside')
    const p = num(rt, 'pressure', 40) / 100
    if (inside) {
      // layers of ash and lava, the vent and the magma chamber
      for (let i = 1; i < 4; i++) { const k = i / 4; g.strokeStyle = 'rgba(41,37,36,0.35)'; g.lineWidth = 1.2; g.beginPath(); g.moveTo(-W / 2 + (W / 2 - crater) * k * 0.2, base - (base - top) * k * 0.2); g.lineTo(-crater - (W / 2 - crater) * (1 - k), top + (base - top) * k); g.stroke() }
      const level = base - (base - top) * Math.min(1, p * 1.05)
      g.fillStyle = '#ea580c'
      g.fillRect(-crater * 0.45, level, crater * 0.9, base + H * 0.05 - level)
      g.beginPath(); g.ellipse(0, base + H * 0.02, W * 0.18, H * 0.07, 0, 0, Math.PI * 2); g.fillStyle = '#dc2626'; g.fill()
    }
    if ((rt.out.erupting ?? 0) > 0) {
      const rnd = seeded(3)
      const k = (p - num(rt, 'threshold', 70) / 100 + 0.2)
      for (let i = 0; i < 40; i++) {
        const ph = wrap(rnd() + ctx.t * (0.5 + rnd()), 0, 1)
        const vx = (rnd() - 0.5) * W * 0.6 * k, vy = H * (0.5 + rnd() * 0.6) * k
        const x = vx * ph, y = top - vy * ph + H * 0.9 * ph * ph
        g.fillStyle = i % 3 ? 'rgba(239,68,68,0.85)' : 'rgba(250,204,21,0.9)'
        g.beginPath(); g.arc(x, y, 2 + rnd() * 3, 0, Math.PI * 2); g.fill()
      }
      g.fillStyle = 'rgba(71,85,105,0.5)'
      for (let i = 0; i < 6; i++) { const r = 14 + i * 7; g.beginPath(); g.arc(Math.sin(ctx.t + i) * 10, top - 30 - i * 18 - (ctx.t * 12 % 18), r, 0, Math.PI * 2); g.fill() }
      g.strokeStyle = '#ea580c'; g.lineWidth = 4
      g.beginPath(); g.moveTo(-crater, top); g.lineTo(-crater - W * 0.12, top + (base - top) * 0.45); g.moveTo(crater, top); g.lineTo(crater + W * 0.15, top + (base - top) * 0.55); g.stroke()
    }
    if (bool(rt, 'showLabels')) {
      label(g, 'Crater', crater + 30, top - 6, { size: 11, bold: true, align: 'left' })
      if (inside) { label(g, 'Vent', crater + 4, (top + base) / 2, { size: 11, color: '#fff', bold: true, align: 'left' }); label(g, 'Magma chamber', 0, base + H * 0.02, { size: 11, color: '#fff', bold: true }) }
    }
  }
})

registerComponent({
  type: 'plates', label: 'Tectonic plates', category: 'geography', size: [420, 220],
  icon: 'M3 14h8l-2-3M21 14h-8l2-3M3 18h18',
  props: [
    { key: 'boundary', label: 'Boundary', type: 'select', options: [{ value: 'convergent', label: 'Convergent (moving together)' }, { value: 'divergent', label: 'Divergent (moving apart)' }, { value: 'transform', label: 'Transform (sliding past)' }] },
    { key: 'speed', label: 'Speed', type: 'number', min: 0, max: 100 },
    { key: 'oceanic', label: 'Left plate is oceanic', type: 'bool' },
    { key: 'showLabels', label: 'Labels', type: 'bool' }
  ],
  defaults: { boundary: 'convergent', speed: 30, oceanic: true, showLabels: true },
  init(rt) { rt.state.d = 0 },
  step(rt, dt) { rt.state.d = Math.min(1, (rt.state.d ?? 0) + dt * num(rt, 'speed', 30) / 100 * 0.08) },
  outputs: [{ key: 'progress', label: 'How far it has gone (0 to 1)' }],
  measure(rt) { rt.out.progress = rt.state.d ?? 0 },
  draw(g, rt) {
    const W = rt.w, H = rt.h
    const b = str(rt, 'boundary', 'convergent')
    const d = rt.state.d ?? 0
    const crustY = -H * 0.05, crustH = H * 0.2
    g.fillStyle = '#fb923c'; g.fillRect(-W / 2, crustY + crustH, W, H / 2 - crustY - crustH) // mantle
    g.strokeStyle = 'rgba(194,65,12,0.5)'; g.lineWidth = 2
    for (const s of [-1, 1]) { g.beginPath(); g.ellipse(s * W * 0.25, H * 0.3, W * 0.18, H * 0.12, 0, 0, Math.PI * 2); g.stroke(); arrow(g, s * W * 0.25 - s * 6, H * 0.3 - H * 0.12, s * W * 0.25 + s * 6, H * 0.3 - H * 0.12, 'rgba(194,65,12,0.7)', 2, 7) }
    const shift = d * W * 0.12
    const leftCol = bool(rt, 'oceanic') ? '#475569' : '#a3a3a3'
    if (b === 'convergent') {
      g.fillStyle = leftCol; g.beginPath(); g.moveTo(-W / 2, crustY); g.lineTo(-shift * 0 + shift, crustY); g.lineTo(shift + W * 0.12, crustY + crustH + H * 0.25 * (0.3 + d)); g.lineTo(shift - W * 0.02, crustY + crustH + H * 0.2 * (0.3 + d)); g.lineTo(-W / 2, crustY + crustH); g.closePath(); g.fill()
      g.fillStyle = '#a3a3a3'; g.beginPath(); g.moveTo(shift, crustY); g.lineTo(W / 2, crustY); g.lineTo(W / 2, crustY + crustH); g.lineTo(shift + W * 0.08, crustY + crustH); g.closePath(); g.fill()
      const mh = H * 0.28 * (0.2 + d)
      g.fillStyle = '#78716c'; g.beginPath(); g.moveTo(shift + 10, crustY); g.lineTo(shift + W * 0.12, crustY - mh); g.lineTo(shift + W * 0.24, crustY); g.closePath(); g.fill()
      arrow(g, -W * 0.35, crustY - 18, -W * 0.2, crustY - 18, '#1f2937', 2.5); arrow(g, W * 0.4, crustY - 18, W * 0.3, crustY - 18, '#1f2937', 2.5)
      if (bool(rt, 'showLabels')) { label(g, 'Fold mountains', shift + W * 0.12, crustY - mh - 12, { size: 11, bold: true }); label(g, 'Subduction', shift + W * 0.02, crustY + crustH + H * 0.2, { size: 11, bold: true, color: '#fff' }) }
    } else if (b === 'divergent') {
      g.fillStyle = leftCol; g.fillRect(-W / 2, crustY, W / 2 - shift, crustH)
      g.fillStyle = '#a3a3a3'; g.fillRect(shift, crustY, W / 2 - shift, crustH)
      g.fillStyle = '#dc2626'; g.beginPath(); g.moveTo(-shift, crustY + crustH); g.lineTo(0, crustY - 4 - d * 10); g.lineTo(shift, crustY + crustH); g.closePath(); g.fill()
      arrow(g, -W * 0.2, crustY - 18, -W * 0.35, crustY - 18, '#1f2937', 2.5); arrow(g, W * 0.2, crustY - 18, W * 0.35, crustY - 18, '#1f2937', 2.5)
      if (bool(rt, 'showLabels')) label(g, 'Rift / new crust', 0, crustY - 30, { size: 11, bold: true })
    } else {
      g.fillStyle = leftCol; g.fillRect(-W / 2, crustY, W / 2, crustH)
      g.fillStyle = '#a3a3a3'; g.fillRect(0, crustY, W / 2, crustH)
      g.strokeStyle = '#1f2937'; g.lineWidth = 2; g.setLineDash([6, 4]); g.beginPath(); g.moveTo(0, crustY - 10); g.lineTo(0, crustY + crustH); g.stroke(); g.setLineDash([])
      const off = (d * 60) % 30
      for (let y = 0; y < 3; y++) { g.fillStyle = '#1f2937'; g.fillRect(-W * 0.2, crustY + 10 + y * 14 - off * 0, 30, 3); g.fillRect(W * 0.1, crustY + 10 + y * 14, 30, 3) }
      label(g, '⇧', -W * 0.15, crustY - 18, { size: 22, bold: true }); label(g, '⇩', W * 0.15, crustY - 18, { size: 22, bold: true })
      if (bool(rt, 'showLabels')) label(g, 'Plates slide past: earthquakes', 0, crustY - 34, { size: 11, bold: true })
    }
    if (bool(rt, 'showLabels')) { label(g, 'Mantle', 0, H / 2 - 14, { size: 12, bold: true, color: '#7c2d12' }); label(g, bool(rt, 'oceanic') ? 'Oceanic plate' : 'Continental plate', -W * 0.33, crustY + crustH / 2, { size: 11, color: '#fff', bold: true }); label(g, 'Continental plate', W * 0.33, crustY + crustH / 2, { size: 11, color: '#1f2937', bold: true }) }
  }
})

registerComponent({
  type: 'evaporation', label: 'Evaporation', category: 'geography', size: [140, 140],
  icon: 'M8 20c-2-3 2-5 0-8s2-5 0-8M16 20c-2-3 2-5 0-8s2-5 0-8',
  props: [{ key: 'rate', label: 'How fast', type: 'number', min: 0, max: 100, unit: '%' }, { key: 'color', label: 'Colour', type: 'color' }],
  defaults: { rate: 50, color: '#93c5fd' },
  draw(g, rt, ctx) {
    const n = Math.round(num(rt, 'rate', 50) / 10)
    const rnd = seeded(13)
    g.strokeStyle = color(rt, 'color', '#93c5fd'); g.lineWidth = 2; g.lineCap = 'round'
    for (let i = 0; i < n; i++) {
      const x = -rt.w / 2 + rt.w * (i + 0.5) / n + (rnd() - 0.5) * 10
      const ph = wrap(rnd() + ctx.t * 0.25 * (0.6 + num(rt, 'rate', 50) / 100), 0, 1)
      const y = rt.h / 2 - ph * rt.h
      g.globalAlpha = Math.sin(ph * Math.PI)
      g.beginPath()
      for (let k = 0; k <= 10; k++) { const yy = y + k * 3; const xx = x + Math.sin((yy + ctx.t * 30) / 8) * 4; if (k) g.lineTo(xx, yy); else g.moveTo(xx, yy) }
      g.stroke()
    }
    g.globalAlpha = 1
  }
})

registerComponent({
  type: 'wind', label: 'Wind', category: 'geography', size: [180, 70],
  icon: 'M3 8h10a3 3 0 10-3-3M3 16h14a3 3 0 11-3 3M3 12h7',
  props: [{ key: 'speed', label: 'Wind speed', type: 'number', min: -100, max: 100 }, { key: 'label', label: 'Label', type: 'text' }],
  defaults: { speed: 40, label: '' },
  draw(g, rt, ctx) {
    const sp = num(rt, 'speed', 40)
    const dir = sp >= 0 ? 1 : -1
    for (let i = 0; i < 3; i++) {
      const y = -rt.h / 3 + i * rt.h / 3
      const len = rt.w * 0.4
      const x = wrap(ctx.t * sp * 2 + i * 60, -rt.w / 2, rt.w / 2) * dir
      g.globalAlpha = 0.85
      arrow(g, x - dir * len / 2, y, x + dir * len / 2, y, '#64748b', 2.5, 9)
    }
    g.globalAlpha = 1
    if (str(rt, 'label')) label(g, str(rt, 'label'), 0, rt.h / 2 + 8, { size: 11, bold: true })
  }
})

registerComponent({
  type: 'raingauge', label: 'Rain gauge', category: 'geography', size: [50, 130],
  icon: 'M8 3h8l-1 4H9zM9 7h6v14H9z',
  props: [
    { key: 'formula', label: 'Rainfall (mm)', type: 'formula' },
    { key: 'max', label: 'Most it shows', type: 'number', min: 1, max: 5000, unit: 'mm' }
  ],
  defaults: { formula: '50', max: 200 },
  outputs: [{ key: 'value', label: 'Rainfall', unit: 'mm' }],
  measure(rt, ctx) { rt.out.value = ctx.evaluate(str(rt, 'formula')) },
  draw(g, rt) {
    const w = rt.w * 0.55, h = rt.h - 30
    g.fillStyle = '#334155'; g.beginPath(); g.moveTo(-rt.w / 2, -rt.h / 2); g.lineTo(rt.w / 2, -rt.h / 2); g.lineTo(w / 2, -rt.h / 2 + 18); g.lineTo(-w / 2, -rt.h / 2 + 18); g.closePath(); g.fill()
    const top = -rt.h / 2 + 18
    g.fillStyle = '#f1f5f9'; g.fillRect(-w / 2, top, w, h); g.strokeStyle = '#334155'; g.lineWidth = 1.5; g.strokeRect(-w / 2, top, w, h)
    const k = Math.max(0, Math.min(1, (rt.out.value ?? 0) / Math.max(1, num(rt, 'max', 200))))
    g.fillStyle = '#3b82f6'; g.fillRect(-w / 2 + 1, top + h * (1 - k), w - 2, h * k)
    label(g, `${fmt(rt.out.value ?? 0, 0)} mm`, 0, rt.h / 2 - 6, { size: 11, bold: true })
  }
})

