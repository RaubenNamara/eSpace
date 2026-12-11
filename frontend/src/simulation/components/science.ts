/** Chemistry, biology and agriculture: laboratory glassware, heat, particles, plants and cells */
import { registerCategory, registerComponent, num, str, bool, color, label, roundRect, seeded, fmt } from '../registry'

registerCategory({ key: 'chemistry', label: 'Chemistry' })
registerCategory({ key: 'biology', label: 'Biology & Agriculture' })

registerComponent({
  type: 'beaker', label: 'Beaker', category: 'chemistry', size: [120, 140],
  icon: 'M6 4h12M7 4v15a1 1 0 001 1h8a1 1 0 001-1V4M7 12h10',
  props: [
    { key: 'level', label: 'How full', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'liquid', label: 'Liquid colour', type: 'color' },
    { key: 'bubbles', label: 'Bubbling (boiling)', type: 'number', min: 0, max: 100 },
    { key: 'scale', label: 'Volume marks', type: 'bool' },
    { key: 'capacity', label: 'Holds', type: 'number', min: 1, max: 5000, unit: 'ml' },
    { key: 'label', label: 'Label', type: 'text' }
  ],
  defaults: { level: 60, liquid: '#60a5fa', bubbles: 0, scale: true, capacity: 250, label: '' },
  outputs: [{ key: 'volume', label: 'Volume of liquid', unit: 'ml' }],
  measure(rt) { rt.out.volume = num(rt, 'capacity', 250) * Math.max(0, Math.min(100, num(rt, 'level', 60))) / 100 },
  draw(g, rt, ctx) {
    const w = rt.w * 0.8, h = rt.h * 0.92, x = -w / 2, y = -rt.h / 2 + rt.h * 0.06
    const k = Math.max(0, Math.min(1, num(rt, 'level', 60) / 100))
    const ly = y + h * (1 - k * 0.9)
    g.fillStyle = color(rt, 'liquid', '#60a5fa'); g.globalAlpha = 0.75; g.fillRect(x + 2, ly, w - 4, y + h - ly - 2); g.globalAlpha = 1
    const nb = Math.round(num(rt, 'bubbles') / 8)
    if (nb > 0 && k > 0.05) {
      const rnd = seeded(9)
      g.strokeStyle = 'rgba(255,255,255,0.9)'; g.lineWidth = 1.2
      for (let i = 0; i < nb; i++) { const bx = x + 8 + rnd() * (w - 16); const ph = (rnd() + ctx.t * (0.6 + rnd())) % 1; const byy = y + h - 4 - ph * (y + h - ly - 6); g.beginPath(); g.arc(bx, byy, 2 + rnd() * 3, 0, Math.PI * 2); g.stroke() }
    }
    g.strokeStyle = '#475569'; g.lineWidth = 2.5
    g.beginPath(); g.moveTo(x - 6, y); g.lineTo(x, y + 6); g.lineTo(x, y + h); g.lineTo(x + w, y + h); g.lineTo(x + w, y); g.stroke()
    if (bool(rt, 'scale')) {
      g.lineWidth = 1; g.strokeStyle = '#64748b'
      for (let i = 1; i <= 4; i++) { const yy = y + h - h * 0.9 * i / 5; g.beginPath(); g.moveTo(x + w - 14, yy); g.lineTo(x + w, yy); g.stroke(); label(g, String(Math.round(num(rt, 'capacity', 250) * i / 5)), x + w - 18, yy, { size: 9, color: '#475569', align: 'right' }) }
    }
    if (str(rt, 'label')) label(g, str(rt, 'label'), 0, y + h * 0.35, { size: 12, bold: true })
  }
})

registerComponent({
  type: 'burner', label: 'Bunsen burner', category: 'chemistry', size: [70, 140],
  icon: 'M10 21h4M11 21V11h2v10M12 3c2 3 2 5 0 8-2-3-2-5 0-8z',
  props: [
    { key: 'on', label: 'Lit', type: 'bool' },
    { key: 'flame', label: 'Flame size', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'airHole', label: 'Air hole open (blue flame)', type: 'bool' }
  ],
  defaults: { on: true, flame: 60, airHole: true },
  outputs: [{ key: 'heat', label: 'Heat given (0 to 1)' }],
  measure(rt) { rt.out.heat = bool(rt, 'on') ? num(rt, 'flame', 60) / 100 * (bool(rt, 'airHole') ? 1 : 0.6) : 0 },
  draw(g, rt, ctx) {
    const W = rt.w, H = rt.h
    g.fillStyle = '#475569'; g.fillRect(-W / 2, H / 2 - 10, W, 10)
    g.fillStyle = '#94a3b8'; g.fillRect(-W * 0.12, -H * 0.05, W * 0.24, H / 2 + H * 0.05 - 10)
    g.fillStyle = '#334155'; g.fillRect(-W * 0.14, H * 0.2, W * 0.28, 8)
    if (bool(rt, 'on')) {
      const f = num(rt, 'flame', 60) / 100
      const fh = H * 0.5 * f * (1 + Math.sin(ctx.t * 20) * 0.04)
      const blue = bool(rt, 'airHole')
      g.beginPath(); g.moveTo(-W * 0.12, -H * 0.05); g.quadraticCurveTo(-W * 0.2, -H * 0.05 - fh * 0.6, 0, -H * 0.05 - fh); g.quadraticCurveTo(W * 0.2, -H * 0.05 - fh * 0.6, W * 0.12, -H * 0.05); g.closePath()
      g.fillStyle = blue ? 'rgba(59,130,246,0.75)' : 'rgba(251,146,60,0.85)'; g.fill()
      if (blue) { g.beginPath(); g.moveTo(-W * 0.06, -H * 0.05); g.quadraticCurveTo(0, -H * 0.05 - fh * 0.7, W * 0.06, -H * 0.05); g.fillStyle = 'rgba(165,243,252,0.9)'; g.fill() }
    }
  }
})

registerComponent({
  type: 'thermometer', label: 'Thermometer', category: 'chemistry', size: [44, 180],
  icon: 'M10 4a2 2 0 014 0v10a4 4 0 11-4 0z',
  props: [
    { key: 'formula', label: 'Temperature', type: 'formula' },
    { key: 'min', label: 'Lowest', type: 'number' },
    { key: 'max', label: 'Highest', type: 'number' },
    { key: 'unit', label: 'Unit', type: 'text' }
  ],
  defaults: { formula: '25', min: -10, max: 110, unit: '°C' },
  outputs: [{ key: 'value', label: 'Temperature' }],
  measure(rt, ctx) { rt.out.value = ctx.evaluate(str(rt, 'formula')) },
  draw(g, rt) {
    const tw = Math.min(14, rt.w * 0.35), br = tw * 1.1
    const top = -rt.h / 2 + 6, bot = rt.h / 2 - br * 2 - 4
    roundRect(g, -tw / 2, top, tw, bot - top + br, tw / 2); g.fillStyle = '#f8fafc'; g.fill(); g.strokeStyle = '#475569'; g.lineWidth = 1.5; g.stroke()
    const lo = num(rt, 'min', -10), hi = num(rt, 'max', 110)
    const k = Math.max(0, Math.min(1, ((rt.out.value ?? lo) - lo) / ((hi - lo) || 1)))
    const ly = bot - (bot - top - 4) * k
    g.fillStyle = '#dc2626'; g.fillRect(-tw / 4, ly, tw / 2, bot - ly + br)
    g.beginPath(); g.arc(0, bot + br, br, 0, Math.PI * 2); g.fill(); g.strokeStyle = '#475569'; g.stroke()
    for (let i = 0; i <= 4; i++) { const yy = bot - (bot - top - 4) * i / 4; g.fillStyle = '#475569'; g.fillRect(tw / 2, yy, 5, 1); label(g, fmt(lo + (hi - lo) * i / 4, 0), tw / 2 + 7, yy, { size: 9, align: 'left', color: '#475569' }) }
    label(g, `${fmt(rt.out.value ?? 0, 1)}${str(rt, 'unit')}`, 0, rt.h / 2 + 8, { size: 11, bold: true })
  }
})

registerComponent({
  type: 'particles', label: 'Particles in a box', category: 'chemistry', size: [260, 180],
  icon: 'M4 5h16v14H4zM8 9h.01M14 11h.01M10 15h.01M16 15h.01',
  props: [
    { key: 'count', label: 'Particles', type: 'number', min: 1, max: 150, step: 1 },
    { key: 'temperature', label: 'Temperature', type: 'number', min: 0, max: 1000, unit: 'K' },
    { key: 'size', label: 'Particle size', type: 'number', min: 2, max: 14 },
    { key: 'state', label: 'State', type: 'select', options: [{ value: 'gas', label: 'Gas' }, { value: 'liquid', label: 'Liquid' }, { value: 'solid', label: 'Solid' }] },
    { key: 'color', label: 'Colour', type: 'color' }
  ],
  defaults: { count: 40, temperature: 300, size: 5, state: 'gas', color: '#7c3aed' },
  outputs: [{ key: 'avgSpeed', label: 'Average speed (relative)' }, { key: 'pressure', label: 'Hits on the walls per second' }],
  resetKeys: ['count', 'state'],
  init(rt) {
    const n = Math.max(1, Math.min(150, Math.round(num(rt, 'count', 40))))
    const rnd = seeded(17)
    const st = str(rt, 'state', 'gas')
    const cols = Math.ceil(Math.sqrt(n * rt.w / Math.max(1, rt.h)))
    rt.state.p = Array.from({ length: n }, (_, i) => {
      const home = st === 'solid' ? { x: -rt.w / 2 + (i % cols + 0.5) * Math.min(rt.w / cols, 18), y: rt.h / 2 - (Math.floor(i / cols) + 0.5) * 18 } : null
      const a = rnd() * Math.PI * 2
      return { x: home ? home.x : (rnd() - 0.5) * (rt.w - 20), y: home ? home.y : st === 'liquid' ? rt.h / 2 - rnd() * rt.h * 0.45 : (rnd() - 0.5) * (rt.h - 20), vx: Math.cos(a), vy: Math.sin(a), hx: home?.x ?? 0, hy: home?.y ?? 0 }
    })
    rt.state.hits = 0; rt.state.hitT = 0; rt.state.rate = 0
  },
  step(rt, dt) {
    const T = Math.max(0, num(rt, 'temperature', 300))
    const sp = Math.sqrt(T) * 6
    const st = str(rt, 'state', 'gas')
    const r = num(rt, 'size', 5)
    for (const p of rt.state.p || []) {
      if (st === 'solid') {
        p.x = p.hx + Math.sin(p.vx * 40 + rt.state.hitT * 25 * p.vy) * sp * 0.03
        p.y = p.hy + Math.cos(p.vy * 40 + rt.state.hitT * 25 * p.vx) * sp * 0.03
        continue
      }
      p.x += p.vx * sp * dt; p.y += p.vy * sp * dt
      if (st === 'liquid') p.vy += 0.8 * dt
      const L = -rt.w / 2 + r, R = rt.w / 2 - r, Tp = st === 'liquid' ? rt.h / 2 - rt.h * 0.5 : -rt.h / 2 + r, B = rt.h / 2 - r
      if (p.x < L) { p.x = L; p.vx = Math.abs(p.vx); rt.state.hits++ }
      if (p.x > R) { p.x = R; p.vx = -Math.abs(p.vx); rt.state.hits++ }
      if (p.y < Tp) { p.y = Tp; p.vy = Math.abs(p.vy); rt.state.hits++ }
      if (p.y > B) { p.y = B; p.vy = -Math.abs(p.vy); rt.state.hits++ }
      const l = Math.hypot(p.vx, p.vy) || 1
      p.vx /= l; p.vy /= l
    }
    rt.state.hitT += dt
    if (rt.state.hitT > 1) { rt.state.rate = rt.state.hits / rt.state.hitT; rt.state.hits = 0; rt.state.hitT = 0 }
  },
  measure(rt) { rt.out.avgSpeed = Math.sqrt(Math.max(0, num(rt, 'temperature', 300))); rt.out.pressure = rt.state.rate ?? 0 },
  draw(g, rt) {
    g.fillStyle = '#f8fafc'; g.fillRect(-rt.w / 2, -rt.h / 2, rt.w, rt.h)
    g.strokeStyle = '#334155'; g.lineWidth = 3; g.strokeRect(-rt.w / 2, -rt.h / 2, rt.w, rt.h)
    const r = num(rt, 'size', 5)
    g.fillStyle = color(rt, 'color', '#7c3aed')
    for (const p of rt.state.p || []) { g.beginPath(); g.arc(p.x, p.y, r, 0, Math.PI * 2); g.fill() }
  }
})

registerComponent({
  type: 'plant', label: 'Plant', category: 'biology', size: [120, 200],
  icon: 'M12 21V9M12 13c-3 0-5-2-5-5 3 0 5 2 5 5zM12 11c0-3 2-5 5-5 0 3-2 5-5 5z',
  props: [
    { key: 'growth', label: 'Growth', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'health', label: 'Health (greenness)', type: 'number', min: 0, max: 100, unit: '%' },
    { key: 'flowers', label: 'Flowers', type: 'bool' },
    { key: 'roots', label: 'Show the roots', type: 'bool' },
    { key: 'pot', label: 'In a pot', type: 'bool' }
  ],
  defaults: { growth: 70, health: 90, flowers: true, roots: true, pot: false },
  outputs: [{ key: 'height', label: 'Height (relative)' }],
  measure(rt) { rt.out.height = num(rt, 'growth', 70) },
  draw(g, rt, ctx) {
    const grow = Math.max(0, Math.min(1, num(rt, 'growth', 70) / 100))
    const h = num(rt, 'health', 90) / 100
    const green = `rgb(${Math.round(150 - h * 110)},${Math.round(120 + h * 60)},${Math.round(40 + h * 10)})`
    const ground = rt.h / 2 - (bool(rt, 'roots') ? rt.h * 0.22 : 6)
    if (bool(rt, 'pot')) { g.fillStyle = '#c2410c'; g.beginPath(); g.moveTo(-rt.w * 0.32, ground); g.lineTo(rt.w * 0.32, ground); g.lineTo(rt.w * 0.24, rt.h / 2); g.lineTo(-rt.w * 0.24, rt.h / 2); g.closePath(); g.fill() }
    else { g.fillStyle = '#92400e'; g.fillRect(-rt.w / 2, ground, rt.w, rt.h / 2 - ground) }
    if (bool(rt, 'roots')) {
      g.strokeStyle = '#d6d3d1'; g.lineWidth = 1.5
      for (let i = -2; i <= 2; i++) { g.beginPath(); g.moveTo(0, ground); g.quadraticCurveTo(i * 10 * grow, ground + 20 * grow, i * 18 * grow, ground + (rt.h / 2 - ground - 4) * (0.5 + grow * 0.5)); g.stroke() }
    }
    const sh = (ground + rt.h / 2 - 20) * grow
    const sway = Math.sin(ctx.t * 1.2) * 3 * grow
    g.strokeStyle = green; g.lineWidth = 3 + grow * 2
    g.beginPath(); g.moveTo(0, ground); g.quadraticCurveTo(sway, ground - sh / 2, sway * 1.5, ground - sh); g.stroke()
    const leaves = Math.floor(grow * 6)
    for (let i = 1; i <= leaves; i++) {
      const k = i / 7, side = i % 2 ? 1 : -1
      const lx = sway * k * 1.5, ly = ground - sh * k
      g.fillStyle = green; g.beginPath(); g.ellipse(lx + side * 14, ly, 15, 6, side * -0.5, 0, Math.PI * 2); g.fill()
    }
    if (bool(rt, 'flowers') && grow > 0.75) {
      const fx = sway * 1.5, fy = ground - sh
      g.fillStyle = '#f472b6'
      for (let i = 0; i < 6; i++) { const a = i * Math.PI / 3; g.beginPath(); g.ellipse(fx + Math.cos(a) * 7, fy + Math.sin(a) * 7, 6, 4, a, 0, Math.PI * 2); g.fill() }
      g.fillStyle = '#facc15'; g.beginPath(); g.arc(fx, fy, 4, 0, Math.PI * 2); g.fill()
    }
  }
})

registerComponent({
  type: 'cell', label: 'Cell', category: 'biology', size: [240, 170],
  icon: 'M12 4c5 0 9 3.5 9 8s-4 8-9 8-9-3.5-9-8 4-8 9-8zM12 10a2 2 0 100 4 2 2 0 000-4z',
  props: [
    { key: 'kind', label: 'Kind', type: 'select', options: [{ value: 'animal', label: 'Animal cell' }, { value: 'plant', label: 'Plant cell' }] },
    { key: 'labels', label: 'Label the parts', type: 'bool' }
  ],
  defaults: { kind: 'animal', labels: true },
  draw(g, rt, ctx) {
    const plant = str(rt, 'kind', 'animal') === 'plant'
    const W = rt.w, H = rt.h
    if (plant) {
      roundRect(g, -W / 2, -H / 2, W, H, 10); g.fillStyle = '#bbf7d0'; g.fill(); g.strokeStyle = '#15803d'; g.lineWidth = 5; g.stroke()
      roundRect(g, -W / 2 + 7, -H / 2 + 7, W - 14, H - 14, 8); g.strokeStyle = '#16a34a'; g.lineWidth = 1.5; g.stroke()
      roundRect(g, -W * 0.2, -H * 0.3, W * 0.5, H * 0.55, 20); g.fillStyle = 'rgba(191,219,254,0.8)'; g.fill()
    } else {
      g.beginPath(); g.ellipse(0, 0, W / 2, H / 2, 0, 0, Math.PI * 2); g.fillStyle = '#fde2e4'; g.fill(); g.strokeStyle = '#db2777'; g.lineWidth = 2; g.stroke()
    }
    const nx = plant ? -W * 0.3 : -W * 0.05
    g.beginPath(); g.ellipse(nx, 0, W * 0.12, H * 0.16, 0, 0, Math.PI * 2); g.fillStyle = '#c4b5fd'; g.fill(); g.strokeStyle = '#6d28d9'; g.lineWidth = 1.5; g.stroke()
    g.beginPath(); g.arc(nx, 0, W * 0.035, 0, Math.PI * 2); g.fillStyle = '#6d28d9'; g.fill()
    const rnd = seeded(4)
    for (let i = 0; i < 5; i++) {
      const mx = (rnd() - 0.5) * W * 0.65, my = (rnd() - 0.5) * H * 0.6 + Math.sin(ctx.t + i) * 2
      g.beginPath(); g.ellipse(mx, my, 12, 6, rnd() * 3, 0, Math.PI * 2); g.fillStyle = '#fdba74'; g.fill()
    }
    if (plant) for (let i = 0; i < 6; i++) { const cx = (rnd() - 0.5) * W * 0.8, cy = (rnd() - 0.5) * H * 0.75; g.beginPath(); g.ellipse(cx, cy, 9, 5, rnd() * 3, 0, Math.PI * 2); g.fillStyle = '#22c55e'; g.fill() }
    if (bool(rt, 'labels')) {
      label(g, 'Nucleus', nx, H * 0.16 + 12, { size: 11, bold: true, bg: 'rgba(255,255,255,0.8)' })
      label(g, plant ? 'Cell wall' : 'Cell membrane', 0, -H / 2 - 10, { size: 11, bold: true })
      if (plant) label(g, 'Vacuole', W * 0.05, -H * 0.02, { size: 11, bold: true })
      label(g, 'Cytoplasm', W * 0.28, H * 0.32, { size: 10, color: '#475569' })
    }
  }
})
