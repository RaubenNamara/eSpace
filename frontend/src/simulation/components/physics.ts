/** Mechanics: pendulum, spring, mass, pulley, inclined plane, projectile, magnet */
import { registerCategory, registerComponent, num, bool, color, arrow, label, roundRect, toLocal, fmt } from '../registry'

registerCategory({ key: 'physics', label: 'Physics' })

const SUB = 1 / 240
/** fixed small steps, so the motion is the same on a slow phone and a fast computer */
function substep(dt: number, fn: (h: number) => void): void {
  let left = Math.min(dt, 0.25)
  while (left > 1e-9) {
    const h = Math.min(SUB, left)
    fn(h)
    left -= h
  }
}

// ---- Simple pendulum ----
registerComponent({
  type: 'pendulum', label: 'Pendulum', category: 'physics', size: [260, 300],
  icon: 'M12 3v11M12 14a3 3 0 100 6 3 3 0 000-6zM6 3h12',
  props: [
    { key: 'length', label: 'String length', type: 'number', min: 5, max: 300, unit: 'cm' },
    { key: 'angle0', label: 'Starting angle', type: 'number', min: -89, max: 89, unit: '°' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0.1, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'mass', label: 'Mass of the ball', type: 'number', min: 0.01, max: 100, step: 0.01, unit: 'kg' },
    { key: 'damping', label: 'Air resistance', type: 'number', min: 0, max: 2, step: 0.01 },
    { key: 'pxPerCm', label: 'Stage units per cm', type: 'number', min: 0.2, max: 20, step: 0.1, group: 'Look' },
    { key: 'bobColor', label: 'Bob colour', type: 'color', group: 'Look' },
    { key: 'bobSize', label: 'Bob size', type: 'number', min: 4, max: 60, group: 'Look' },
    { key: 'showAngle', label: 'Show the angle', type: 'bool', group: 'Look' },
    { key: 'showTrail', label: 'Show its path', type: 'bool', group: 'Look' },
    { key: 'showForces', label: 'Show forces', type: 'bool', group: 'Look' }
  ],
  defaults: { length: 60, angle0: 20, gravity: 9.81, mass: 0.5, damping: 0, pxPerCm: 3, bobColor: '#dc2626', bobSize: 16, showAngle: true, showTrail: false, showForces: false },
  outputs: [
    { key: 'angle', label: 'Angle now', unit: '°' },
    { key: 'speed', label: 'Speed of bob', unit: 'm/s' },
    { key: 'period', label: 'Period (small swings)', unit: 's' },
    { key: 'height', label: 'Height above lowest point', unit: 'cm' },
    { key: 'ke', label: 'Kinetic energy', unit: 'J' },
    { key: 'pe', label: 'Potential energy', unit: 'J' },
    { key: 'swings', label: 'Full swings so far' }
  ],
  resetKeys: ['angle0'],
  init(rt) {
    rt.state.th = num(rt, 'angle0', 20) * Math.PI / 180
    rt.state.om = 0
    rt.state.trail = []
    rt.state.cross = 0
    rt.state.lastSign = Math.sign(rt.state.th)
  },
  step(rt, dt) {
    if (rt.dragging) return
    const L = Math.max(0.01, num(rt, 'length', 60) / 100)
    const g = num(rt, 'gravity', 9.81)
    const c = num(rt, 'damping', 0)
    substep(dt, h => {
      // semi-implicit Euler: stable for a swinging pendulum
      rt.state.om += (-(g / L) * Math.sin(rt.state.th) - c * rt.state.om) * h
      rt.state.th += rt.state.om * h
    })
    const s = Math.sign(rt.state.th)
    if (s !== 0 && s !== rt.state.lastSign) { rt.state.cross++; rt.state.lastSign = s }
    if (bool(rt, 'showTrail')) {
      rt.state.trail.push(rt.state.th)
      if (rt.state.trail.length > 240) rt.state.trail.shift()
    }
  },
  measure(rt) {
    const L = Math.max(0.01, num(rt, 'length', 60) / 100)
    const g = num(rt, 'gravity', 9.81)
    const m = num(rt, 'mass', 0.5)
    const th = rt.state.th ?? 0, om = rt.state.om ?? 0
    rt.out.angle = th * 180 / Math.PI
    rt.out.speed = Math.abs(om) * L
    rt.out.period = 2 * Math.PI * Math.sqrt(L / g)
    rt.out.height = L * (1 - Math.cos(th)) * 100
    rt.out.ke = 0.5 * m * (om * L) ** 2
    rt.out.pe = m * g * L * (1 - Math.cos(th))
    rt.out.swings = Math.floor((rt.state.cross ?? 0) / 2)
  },
  drag(rt, x, y) {
    const pivot = { x: rt.x, y: rt.y - rt.h / 2 }
    const loc = toLocal(rt, x, y)
    const piv = toLocal(rt, pivot.x, pivot.y)
    const th = Math.atan2(loc.x - piv.x, loc.y - piv.y)
    rt.state.th = Math.max(-Math.PI * 0.95, Math.min(Math.PI * 0.95, th))
    rt.state.om = 0
    rt.state.trail = []
    return true
  },
  draw(g, rt) {
    const scale = num(rt, 'pxPerCm', 3)
    const Lpx = num(rt, 'length', 60) * scale
    const th = rt.state.th ?? 0
    const px = 0, py = -rt.h / 2
    const bx = px + Lpx * Math.sin(th), by = py + Lpx * Math.cos(th)
    const r = num(rt, 'bobSize', 16)
    // support
    g.fillStyle = '#475569'; g.fillRect(-Math.min(60, rt.w / 2), py - 8, Math.min(120, rt.w), 8)
    g.strokeStyle = '#94a3b8'; g.lineWidth = 1
    for (let i = -Math.min(60, rt.w / 2); i < Math.min(60, rt.w / 2); i += 10) { g.beginPath(); g.moveTo(i, py - 8); g.lineTo(i + 8, py - 16); g.stroke() }
    if (bool(rt, 'showAngle')) {
      g.save(); g.setLineDash([5, 5]); g.strokeStyle = '#94a3b8'; g.beginPath(); g.moveTo(px, py); g.lineTo(px, py + Lpx + r); g.stroke(); g.restore()
      if (Math.abs(th) > 0.01) {
        g.strokeStyle = '#7c3aed'; g.lineWidth = 1.5; g.beginPath()
        const ar = Math.min(50, Lpx * 0.35)
        g.arc(px, py, ar, Math.PI / 2, Math.PI / 2 - th, th > 0); g.stroke()
        label(g, `${fmt(Math.abs(th * 180 / Math.PI), 1)}°`, px + Math.sin(th / 2) * (ar + 16), py + Math.cos(th / 2) * (ar + 16), { size: 12, color: '#6d28d9', bold: true })
      }
    }
    if (bool(rt, 'showTrail') && rt.state.trail?.length > 1) {
      g.strokeStyle = 'rgba(220,38,38,0.25)'; g.lineWidth = 2; g.beginPath()
      rt.state.trail.forEach((a: number, i: number) => { const x = px + Lpx * Math.sin(a), y = py + Lpx * Math.cos(a); if (i) g.lineTo(x, y); else g.moveTo(x, y) })
      g.stroke()
    }
    g.strokeStyle = '#1f2937'; g.lineWidth = 1.5; g.beginPath(); g.moveTo(px, py); g.lineTo(bx, by); g.stroke()
    g.fillStyle = '#1f2937'; g.beginPath(); g.arc(px, py, 3, 0, Math.PI * 2); g.fill()
    if (bool(rt, 'showForces')) {
      arrow(g, bx, by, bx, by + 50, '#2563eb', 2.5)
      label(g, 'W', bx + 12, by + 46, { size: 12, color: '#2563eb', bold: true })
      arrow(g, bx, by, bx - Math.sin(th) * 45, by - Math.cos(th) * 45, '#16a34a', 2.5)
      label(g, 'T', bx - Math.sin(th) * 52, by - Math.cos(th) * 52, { size: 12, color: '#16a34a', bold: true })
    }
    g.beginPath(); g.arc(bx, by, r, 0, Math.PI * 2); g.fillStyle = color(rt, 'bobColor', '#dc2626'); g.fill()
    g.beginPath(); g.arc(bx - r * 0.3, by - r * 0.3, r * 0.3, 0, Math.PI * 2); g.fillStyle = 'rgba(255,255,255,0.35)'; g.fill()
  }
})

// ---- Spring with a mass (Hooke's law) ----
registerComponent({
  type: 'spring', label: 'Spring', category: 'physics', size: [120, 320],
  icon: 'M12 2v3l-4 2 8 2-8 2 8 2-8 2 4 2v5',
  props: [
    { key: 'k', label: 'Spring constant', type: 'number', min: 1, max: 5000, unit: 'N/m' },
    { key: 'mass', label: 'Mass hung on it', type: 'number', min: 0, max: 100, step: 0.01, unit: 'kg' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'natural', label: 'Unstretched length', type: 'number', min: 2, max: 200, unit: 'cm' },
    { key: 'pull', label: 'Extra pull to start', type: 'number', min: -50, max: 50, unit: 'cm' },
    { key: 'damping', label: 'Damping', type: 'number', min: 0, max: 10, step: 0.05 },
    { key: 'pxPerCm', label: 'Stage units per cm', type: 'number', min: 0.2, max: 20, step: 0.1, group: 'Look' },
    { key: 'coils', label: 'Coils', type: 'number', min: 3, max: 40, step: 1, group: 'Look' },
    { key: 'color', label: 'Spring colour', type: 'color', group: 'Look' },
    { key: 'showMass', label: 'Show the mass', type: 'bool', group: 'Look' },
    { key: 'showScale', label: 'Show a scale', type: 'bool', group: 'Look' }
  ],
  defaults: { k: 40, mass: 0.5, gravity: 9.81, natural: 20, pull: 0, damping: 0.3, pxPerCm: 4, coils: 12, color: '#475569', showMass: true, showScale: true },
  outputs: [
    { key: 'extension', label: 'Extension now', unit: 'cm' },
    { key: 'equilibrium', label: 'Extension at rest (mg/k)', unit: 'cm' },
    { key: 'force', label: 'Spring force', unit: 'N' },
    { key: 'period', label: 'Period', unit: 's' },
    { key: 'length', label: 'Length now', unit: 'cm' }
  ],
  resetKeys: ['pull', 'mass', 'k'],
  init(rt) {
    const eq = num(rt, 'k', 40) > 0 ? num(rt, 'mass') * num(rt, 'gravity', 9.81) / num(rt, 'k', 40) : 0
    rt.state.y = eq + num(rt, 'pull') / 100
    rt.state.v = 0
  },
  step(rt, dt) {
    if (rt.dragging) return
    const k = num(rt, 'k', 40), m = Math.max(0.001, num(rt, 'mass', 0.5)), g = num(rt, 'gravity', 9.81), c = num(rt, 'damping', 0.3)
    substep(dt, h => {
      rt.state.v += (g - (k / m) * rt.state.y - (c / m) * rt.state.v) * h
      rt.state.y += rt.state.v * h
      const minY = -num(rt, 'natural', 20) / 100 * 0.9
      if (rt.state.y < minY) { rt.state.y = minY; rt.state.v = 0 }
    })
  },
  measure(rt) {
    const k = num(rt, 'k', 40), m = num(rt, 'mass', 0.5), g = num(rt, 'gravity', 9.81)
    const y = rt.state.y ?? 0
    rt.out.extension = y * 100
    rt.out.equilibrium = k > 0 ? m * g / k * 100 : 0
    rt.out.force = k * y
    rt.out.period = k > 0 && m > 0 ? 2 * Math.PI * Math.sqrt(m / k) : 0
    rt.out.length = num(rt, 'natural', 20) + y * 100
  },
  drag(rt, x, y) {
    const loc = toLocal(rt, x, y)
    const top = -rt.h / 2 + 10
    const scale = num(rt, 'pxPerCm', 4)
    rt.state.y = Math.max(-0.5, ((loc.y - top) / scale - num(rt, 'natural', 20)) / 100)
    rt.state.v = 0
    return true
  },
  draw(g, rt) {
    const scale = num(rt, 'pxPerCm', 4)
    const top = -rt.h / 2 + 10
    const len = (num(rt, 'natural', 20) + (rt.state.y ?? 0) * 100) * scale
    const coils = Math.round(num(rt, 'coils', 12))
    const amp = Math.min(18, rt.w * 0.18)
    g.fillStyle = '#475569'; g.fillRect(-rt.w / 2, top - 10, rt.w, 10)
    if (bool(rt, 'showScale')) {
      const sx = rt.w / 2 - 14
      g.strokeStyle = '#94a3b8'; g.lineWidth = 1
      g.beginPath(); g.moveTo(sx, top); g.lineTo(sx, rt.h / 2); g.stroke()
      for (let cm = 0; cm * scale < rt.h - 10; cm += 5) {
        const yy = top + cm * scale
        g.beginPath(); g.moveTo(sx - (cm % 10 === 0 ? 8 : 4), yy); g.lineTo(sx, yy); g.stroke()
        if (cm % 10 === 0) label(g, String(cm), sx + 8, yy, { size: 9, color: '#64748b' })
      }
    }
    g.strokeStyle = color(rt, 'color', '#475569'); g.lineWidth = 2; g.lineJoin = 'round'
    g.beginPath(); g.moveTo(0, top)
    const lead = Math.min(10, len * 0.1)
    g.lineTo(0, top + lead)
    const body = Math.max(4, len - lead * 2)
    for (let i = 0; i <= coils * 2; i++) {
      const yy = top + lead + body * i / (coils * 2)
      g.lineTo(i === 0 || i === coils * 2 ? 0 : (i % 2 ? amp : -amp), yy)
    }
    g.lineTo(0, top + len)
    g.stroke()
    if (bool(rt, 'showMass')) {
      const m = num(rt, 'mass', 0.5)
      const s = 26 + Math.min(30, Math.sqrt(m) * 14)
      roundRect(g, -s / 2, top + len, s, s, 4); g.fillStyle = '#64748b'; g.fill()
      label(g, `${fmt(m, 2)} kg`, 0, top + len + s / 2, { size: 11, color: '#ffffff', bold: true })
    }
  }
})

// ---- A mass (block) ----
registerComponent({
  type: 'mass', label: 'Mass', category: 'physics', size: [70, 60],
  icon: 'M6 9h12l2 11H4zM9 9a3 3 0 016 0',
  props: [
    { key: 'mass', label: 'Mass', type: 'number', min: 0, max: 10000, step: 0.01, unit: 'kg' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'color', label: 'Colour', type: 'color' },
    { key: 'showWeight', label: 'Show its weight', type: 'bool' }
  ],
  defaults: { mass: 1, gravity: 9.81, color: '#64748b', showWeight: false },
  outputs: [{ key: 'weight', label: 'Weight', unit: 'N' }],
  measure(rt) { rt.out.weight = num(rt, 'mass', 1) * num(rt, 'gravity', 9.81) },
  draw(g, rt) {
    const w = rt.w, h = rt.h
    g.beginPath(); g.moveTo(-w * 0.32, -h / 2 + h * 0.2); g.lineTo(w * 0.32, -h / 2 + h * 0.2); g.lineTo(w / 2, h / 2); g.lineTo(-w / 2, h / 2); g.closePath()
    g.fillStyle = color(rt, 'color', '#64748b'); g.fill()
    g.strokeStyle = '#334155'; g.lineWidth = 2; g.beginPath(); g.arc(0, -h / 2 + h * 0.2, w * 0.14, Math.PI, 0); g.stroke()
    label(g, `${fmt(num(rt, 'mass', 1), 2)} kg`, 0, h * 0.12, { size: 12, color: '#fff', bold: true })
    if (bool(rt, 'showWeight')) {
      arrow(g, 0, h / 2, 0, h / 2 + 40, '#2563eb', 2.5)
      label(g, `${fmt(rt.out.weight ?? 0, 1)} N`, 26, h / 2 + 30, { size: 11, color: '#2563eb', bold: true })
    }
  }
})

// ---- Pulley with two masses (Atwood machine) ----
registerComponent({
  type: 'pulley', label: 'Pulley', category: 'physics', size: [200, 320],
  icon: 'M12 3a4 4 0 100 8 4 4 0 000-8zM8 7v12M16 7v8M6 19h4M14 15h4',
  props: [
    { key: 'm1', label: 'Left mass', type: 'number', min: 0.01, max: 100, step: 0.01, unit: 'kg' },
    { key: 'm2', label: 'Right mass', type: 'number', min: 0.01, max: 100, step: 0.01, unit: 'kg' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'pxPerM', label: 'Stage units per metre', type: 'number', min: 10, max: 1000, group: 'Look' }
  ],
  defaults: { m1: 2, m2: 1.5, gravity: 9.81, pxPerM: 200 },
  outputs: [
    { key: 'acceleration', label: 'Acceleration', unit: 'm/s²' },
    { key: 'tension', label: 'Tension in the string', unit: 'N' },
    { key: 'speed', label: 'Speed', unit: 'm/s' },
    { key: 'distance', label: 'Distance moved', unit: 'm' }
  ],
  init(rt) { rt.state.s = 0; rt.state.v = 0 },
  step(rt, dt) {
    const m1 = num(rt, 'm1', 2), m2 = num(rt, 'm2', 1.5), g = num(rt, 'gravity', 9.81)
    const a = (m1 - m2) * g / (m1 + m2)
    const lim = Math.max(0.05, (rt.h * 0.36) / num(rt, 'pxPerM', 200))
    substep(dt, h => {
      rt.state.v += a * h
      rt.state.s += rt.state.v * h
      if (Math.abs(rt.state.s) > lim) { rt.state.s = Math.sign(rt.state.s) * lim; rt.state.v = 0 }
    })
  },
  measure(rt) {
    const m1 = num(rt, 'm1', 2), m2 = num(rt, 'm2', 1.5), g = num(rt, 'gravity', 9.81)
    rt.out.acceleration = Math.abs((m1 - m2) * g / (m1 + m2))
    rt.out.tension = 2 * m1 * m2 * g / (m1 + m2)
    rt.out.speed = Math.abs(rt.state.v ?? 0)
    rt.out.distance = Math.abs(rt.state.s ?? 0)
  },
  draw(g, rt) {
    const R = Math.min(rt.w * 0.22, 40)
    const top = -rt.h / 2 + 14
    const cy = top + R + 6
    const ds = (rt.state.s ?? 0) * num(rt, 'pxPerM', 200)
    const baseY = cy + rt.h * 0.42
    g.fillStyle = '#475569'; g.fillRect(-rt.w / 2, top - 14, rt.w, 8)
    g.strokeStyle = '#475569'; g.lineWidth = 3; g.beginPath(); g.moveTo(0, top - 6); g.lineTo(0, cy); g.stroke()
    g.beginPath(); g.arc(0, cy, R, 0, Math.PI * 2); g.fillStyle = '#cbd5e1'; g.fill(); g.strokeStyle = '#334155'; g.lineWidth = 2; g.stroke()
    g.beginPath(); g.arc(0, cy, 4, 0, Math.PI * 2); g.fillStyle = '#334155'; g.fill()
    // the wheel turns with the string
    const turn = ds / R
    g.strokeStyle = '#64748b'; g.lineWidth = 1.5
    for (let i = 0; i < 3; i++) { const a = turn + i * Math.PI * 2 / 3; g.beginPath(); g.moveTo(0, cy); g.lineTo(Math.cos(a) * R * 0.85, cy + Math.sin(a) * R * 0.85); g.stroke() }
    const y1 = baseY + ds, y2 = baseY - ds
    g.strokeStyle = '#1f2937'; g.lineWidth = 1.5
    g.beginPath(); g.moveTo(-R, cy); g.lineTo(-R, y1); g.moveTo(R, cy); g.lineTo(R, y2); g.stroke()
    const box = (x: number, y: number, m: number, col: string) => {
      const s = 24 + Math.min(26, Math.sqrt(m) * 12)
      roundRect(g, x - s / 2, y, s, s, 4); g.fillStyle = col; g.fill()
      label(g, `${fmt(m, 2)} kg`, x, y + s / 2, { size: 10, color: '#fff', bold: true })
    }
    box(-R, y1, num(rt, 'm1', 2), '#2563eb')
    box(R, y2, num(rt, 'm2', 1.5), '#dc2626')
  }
})

// ---- Inclined plane with a block ----
registerComponent({
  type: 'incline', label: 'Inclined plane', category: 'physics', size: [340, 220],
  icon: 'M3 20h18L3 8zM9 13l3 2',
  props: [
    { key: 'angle', label: 'Angle of the slope', type: 'number', min: 0, max: 80, unit: '°' },
    { key: 'mu', label: 'Friction (μ)', type: 'number', min: 0, max: 2, step: 0.01 },
    { key: 'mass', label: 'Mass of block', type: 'number', min: 0.01, max: 1000, step: 0.01, unit: 'kg' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'pxPerM', label: 'Stage units per metre', type: 'number', min: 10, max: 1000, group: 'Look' },
    { key: 'showForces', label: 'Show forces', type: 'bool', group: 'Look' },
    { key: 'color', label: 'Slope colour', type: 'color', group: 'Look' }
  ],
  defaults: { angle: 30, mu: 0.2, mass: 2, gravity: 9.81, pxPerM: 100, showForces: true, color: '#d6d3d1' },
  outputs: [
    { key: 'acceleration', label: 'Acceleration down the slope', unit: 'm/s²' },
    { key: 'normal', label: 'Normal force', unit: 'N' },
    { key: 'friction', label: 'Friction force', unit: 'N' },
    { key: 'parallel', label: 'Weight along the slope', unit: 'N' },
    { key: 'speed', label: 'Speed', unit: 'm/s' },
    { key: 'distance', label: 'Distance slid', unit: 'm' }
  ],
  resetKeys: ['angle'],
  init(rt) { rt.state.s = 0; rt.state.v = 0 },
  step(rt, dt) {
    const th = num(rt, 'angle', 30) * Math.PI / 180, mu = num(rt, 'mu', 0.2), g = num(rt, 'gravity', 9.81)
    const a = g * (Math.sin(th) - mu * Math.cos(th))
    const slopeLen = (rt.w / Math.cos(th) - 60) / num(rt, 'pxPerM', 100)
    substep(dt, h => {
      if (rt.state.v <= 0 && a <= 0) { rt.state.v = 0; return }
      rt.state.v = Math.max(0, rt.state.v + a * h)
      rt.state.s += rt.state.v * h
      if (rt.state.s > slopeLen) { rt.state.s = slopeLen; rt.state.v = 0 }
    })
  },
  measure(rt) {
    const th = num(rt, 'angle', 30) * Math.PI / 180, mu = num(rt, 'mu', 0.2), g = num(rt, 'gravity', 9.81), m = num(rt, 'mass', 2)
    const par = m * g * Math.sin(th), N = m * g * Math.cos(th)
    const fmax = mu * N
    rt.out.parallel = par
    rt.out.normal = N
    rt.out.friction = par > fmax ? fmax : par
    rt.out.acceleration = Math.max(0, g * (Math.sin(th) - mu * Math.cos(th)))
    rt.out.speed = rt.state.v ?? 0
    rt.out.distance = rt.state.s ?? 0
  },
  draw(g, rt) {
    const th = num(rt, 'angle', 30) * Math.PI / 180
    const W = rt.w
    const H = Math.min(rt.h, W * Math.tan(th))
    const left = -W / 2, bottom = rt.h / 2
    const runW = th > 0.001 ? Math.min(W, H / Math.tan(th)) : W
    g.beginPath(); g.moveTo(left, bottom); g.lineTo(left + runW, bottom); g.lineTo(left, bottom - H); g.closePath()
    g.fillStyle = color(rt, 'color', '#d6d3d1'); g.fill(); g.strokeStyle = '#57534e'; g.lineWidth = 2; g.stroke()
    g.strokeStyle = '#57534e'; g.beginPath(); g.moveTo(left - 10, bottom); g.lineTo(rt.w / 2, bottom); g.stroke()
    if (th > 0.01) {
      g.strokeStyle = '#7c3aed'; g.lineWidth = 1.5; g.beginPath(); g.arc(left + runW, bottom, 34, Math.PI, Math.PI + th); g.stroke()
      label(g, `${fmt(th * 180 / Math.PI, 0)}°`, left + runW - 50, bottom - 12, { size: 12, color: '#6d28d9', bold: true })
    }
    // block: slides from the top down the slope
    const s = (rt.state.s ?? 0) * num(rt, 'pxPerM', 100)
    const bs = 34
    const sx = left + 20 * Math.cos(th) + s * Math.cos(th), sy = bottom - H + 20 * Math.sin(th) + s * Math.sin(th)
    g.save(); g.translate(sx, sy); g.rotate(th)
    roundRect(g, -bs / 2, -bs, bs, bs, 3); g.fillStyle = '#2563eb'; g.fill()
    label(g, `${fmt(num(rt, 'mass', 2), 1)}kg`, 0, -bs / 2, { size: 9, color: '#fff', bold: true })
    if (bool(rt, 'showForces')) {
      arrow(g, 0, -bs / 2, 0, -bs / 2 - 46, '#16a34a', 2)
      label(g, 'N', 10, -bs / 2 - 44, { size: 11, color: '#16a34a', bold: true })
      if ((rt.out.friction ?? 0) > 0.001) { arrow(g, -bs / 2, -bs / 2, -bs / 2 - 40, -bs / 2, '#ea580c', 2); label(g, 'F', -bs / 2 - 44, -bs / 2 - 10, { size: 11, color: '#ea580c', bold: true }) }
    }
    g.restore()
    if (bool(rt, 'showForces')) {
      const cx = sx + Math.sin(th) * -bs / 2, cy = sy - Math.cos(th) * bs / 2
      arrow(g, cx, cy, cx, cy + 50, '#2563eb', 2)
      label(g, 'W', cx + 10, cy + 48, { size: 11, color: '#2563eb', bold: true })
    }
  }
})

// ---- Projectile launcher ----
registerComponent({
  type: 'projectile', label: 'Projectile launcher', category: 'physics', size: [560, 300],
  icon: 'M3 20h18M5 18c4-12 10-12 14 0',
  props: [
    { key: 'speed', label: 'Launch speed', type: 'number', min: 0, max: 200, step: 0.1, unit: 'm/s' },
    { key: 'angle', label: 'Launch angle', type: 'number', min: -89, max: 90, unit: '°' },
    { key: 'gravity', label: 'Gravity', type: 'number', min: 0.1, max: 50, step: 0.01, unit: 'm/s²' },
    { key: 'height', label: 'Launch height', type: 'number', min: 0, max: 500, step: 0.1, unit: 'm' },
    { key: 'pxPerM', label: 'Stage units per metre', type: 'number', min: 0.5, max: 200, step: 0.5, group: 'Look' },
    { key: 'showPath', label: 'Show the expected path', type: 'bool', group: 'Look' },
    { key: 'showVectors', label: 'Show velocity arrows', type: 'bool', group: 'Look' },
    { key: 'ballColor', label: 'Ball colour', type: 'color', group: 'Look' }
  ],
  defaults: { speed: 20, angle: 45, gravity: 9.81, height: 0, pxPerM: 12, showPath: true, showVectors: true, ballColor: '#dc2626' },
  outputs: [
    { key: 'x', label: 'Distance across', unit: 'm' },
    { key: 'y', label: 'Height', unit: 'm' },
    { key: 'vx', label: 'Speed across', unit: 'm/s' },
    { key: 'vy', label: 'Speed upwards', unit: 'm/s' },
    { key: 'range', label: 'Range', unit: 'm' },
    { key: 'maxHeight', label: 'Greatest height', unit: 'm' },
    { key: 'flightTime', label: 'Time of flight', unit: 's' },
    { key: 'landed', label: 'Has landed (1/0)' }
  ],
  resetKeys: ['speed', 'angle', 'height', 'gravity'],
  init(rt) {
    const a = num(rt, 'angle', 45) * Math.PI / 180, u = num(rt, 'speed', 20)
    rt.state.x = 0; rt.state.y = num(rt, 'height', 0)
    rt.state.vx = u * Math.cos(a); rt.state.vy = u * Math.sin(a)
    rt.state.landed = false; rt.state.trail = [[0, rt.state.y]]
  },
  step(rt, dt) {
    if (rt.state.landed) return
    const g = num(rt, 'gravity', 9.81)
    substep(dt, h => {
      if (rt.state.landed) return
      rt.state.vy -= g * h
      rt.state.x += rt.state.vx * h
      rt.state.y += rt.state.vy * h
      if (rt.state.y <= 0 && rt.state.vy < 0) { rt.state.y = 0; rt.state.landed = true }
    })
    const tr: number[][] = rt.state.trail
    const last = tr[tr.length - 1]
    if (!last || Math.hypot(rt.state.x - last[0], rt.state.y - last[1]) > 0.15) tr.push([rt.state.x, rt.state.y])
    if (tr.length > 1500) tr.shift()
  },
  measure(rt) {
    const a = num(rt, 'angle', 45) * Math.PI / 180, u = num(rt, 'speed', 20), g = num(rt, 'gravity', 9.81), h0 = num(rt, 'height', 0)
    const uy = u * Math.sin(a), ux = u * Math.cos(a)
    const T = (uy + Math.sqrt(uy * uy + 2 * g * h0)) / g
    rt.out.flightTime = T
    rt.out.range = ux * T
    rt.out.maxHeight = h0 + (uy > 0 ? uy * uy / (2 * g) : 0)
    rt.out.x = rt.state.x ?? 0; rt.out.y = rt.state.y ?? 0
    rt.out.vx = rt.state.vx ?? 0; rt.out.vy = rt.state.vy ?? 0
    rt.out.landed = rt.state.landed ? 1 : 0
  },
  draw(g, rt) {
    const S = num(rt, 'pxPerM', 12)
    const ox = -rt.w / 2 + 30, gy = rt.h / 2 - 16
    const X = (x: number) => ox + x * S, Y = (y: number) => gy - y * S
    g.fillStyle = '#86efac'; g.fillRect(-rt.w / 2, gy, rt.w, 16)
    g.strokeStyle = '#15803d'; g.lineWidth = 2; g.beginPath(); g.moveTo(-rt.w / 2, gy); g.lineTo(rt.w / 2, gy); g.stroke()
    g.fillStyle = '#64748b'; g.font = '10px system-ui'; g.textAlign = 'center'; g.textBaseline = 'top'
    const every = S > 20 ? 5 : S > 6 ? 10 : S > 2 ? 50 : 100
    for (let m = 0; X(m) < rt.w / 2; m += every) { g.fillRect(X(m), gy, 1, 5); g.fillText(`${m}`, X(m), gy + 5) }
    const h0 = num(rt, 'height', 0)
    if (h0 > 0) { g.fillStyle = '#a8a29e'; g.fillRect(ox - 20, Y(h0), 40, h0 * S) }
    const a = num(rt, 'angle', 45) * Math.PI / 180, u = num(rt, 'speed', 20), gr = num(rt, 'gravity', 9.81)
    if (bool(rt, 'showPath')) {
      g.save(); g.setLineDash([4, 5]); g.strokeStyle = '#94a3b8'; g.lineWidth = 1.5; g.beginPath()
      const T = rt.out.flightTime ?? 0
      for (let i = 0; i <= 80; i++) { const t = T * i / 80; const x = u * Math.cos(a) * t, y = h0 + u * Math.sin(a) * t - gr * t * t / 2; if (i) g.lineTo(X(x), Y(y)); else g.moveTo(X(x), Y(y)) }
      g.stroke(); g.restore()
    }
    const tr: number[][] = rt.state.trail || []
    if (tr.length > 1) { g.strokeStyle = 'rgba(220,38,38,0.6)'; g.lineWidth = 2; g.beginPath(); tr.forEach((p, i) => (i ? g.lineTo(X(p[0]), Y(p[1])) : g.moveTo(X(p[0]), Y(p[1])))); g.stroke() }
    g.save(); g.translate(ox, Y(h0)); g.rotate(-a)
    roundRect(g, -6, -7, 40, 14, 4); g.fillStyle = '#334155'; g.fill()
    g.restore()
    g.beginPath(); g.arc(ox, Y(h0), 9, 0, Math.PI * 2); g.fillStyle = '#475569'; g.fill()
    const bx = X(rt.state.x ?? 0), by = Y(rt.state.y ?? h0)
    if (bool(rt, 'showVectors') && !rt.state.landed) {
      const k = 2.2
      arrow(g, bx, by, bx + (rt.state.vx ?? 0) * k, by, '#2563eb', 2, 8)
      arrow(g, bx, by, bx, by - (rt.state.vy ?? 0) * k, '#16a34a', 2, 8)
    }
    g.beginPath(); g.arc(bx, by, 7, 0, Math.PI * 2); g.fillStyle = color(rt, 'ballColor', '#dc2626'); g.fill()
  }
})

// ---- Bar magnet with field lines ----
registerComponent({
  type: 'magnet', label: 'Bar magnet', category: 'physics', size: [180, 50],
  icon: 'M3 9h18v6H3zM12 9v6',
  props: [
    { key: 'showField', label: 'Show field lines', type: 'bool' },
    { key: 'lines', label: 'Field lines', type: 'number', min: 1, max: 8, step: 1 },
    { key: 'flip', label: 'North on the right', type: 'bool' }
  ],
  defaults: { showField: true, lines: 4, flip: false },
  draw(g, rt) {
    const w = rt.w, h = rt.h
    const nLeft = !bool(rt, 'flip')
    if (bool(rt, 'showField')) {
      g.save(); g.strokeStyle = 'rgba(100,116,139,0.6)'; g.lineWidth = 1.2
      const n = Math.round(num(rt, 'lines', 4))
      for (let i = 1; i <= n; i++) {
        const ry = h * 0.6 * i
        for (const side of [-1, 1]) {
          g.beginPath(); g.ellipse(0, side * (h / 2), w / 2 + i * 6, ry, 0, side < 0 ? Math.PI : 0, side < 0 ? Math.PI * 2 : Math.PI); g.stroke()
          // direction: out of north, into south
          const ax = 0, ay = side * (h / 2 + ry)
          const dir = nLeft ? 1 : -1
          arrow(g, ax - dir * 5 * side, ay, ax + dir * 5 * side, ay, 'rgba(100,116,139,0.9)', 1.2, 7)
        }
      }
      g.restore()
    }
    g.fillStyle = nLeft ? '#dc2626' : '#2563eb'; g.fillRect(-w / 2, -h / 2, w / 2, h)
    g.fillStyle = nLeft ? '#2563eb' : '#dc2626'; g.fillRect(0, -h / 2, w / 2, h)
    g.strokeStyle = '#1f2937'; g.lineWidth = 1.5; g.strokeRect(-w / 2, -h / 2, w, h)
    label(g, nLeft ? 'N' : 'S', -w / 4, 0, { size: 18, color: '#fff', bold: true })
    label(g, nLeft ? 'S' : 'N', w / 4, 0, { size: 18, color: '#fff', bold: true })
  }
})

