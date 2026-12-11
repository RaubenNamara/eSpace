/**
 * More ready-made simulations for secondary school subjects (O and A level): Physics, Chemistry,
 * Biology, Agriculture, Mathematics, Geography, Economics / Entrepreneurship and ICT.
 * Each is built fresh from the Studio's parts, so a copy a teacher makes is theirs to change.
 * Every number shown is worked out from the formulas here (no made-up data).
 */
import { emptyDoc, newId, type SimDoc, type SimObject, type SimVariable, type SimControl, type SimDerived, type SimRule, type PropValue } from './types'
import type { SimTemplate } from './templates'

const O = (type: string, name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue> = {}, bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject => ({
  id: newId(), type, name, x, y, w, h, rotation: 0, visible: true, locked: false, draggable: false, props, bind, ...extra
})
const V = (name: string, label: string, value: number, min: number, max: number, step: number, unit = ''): SimVariable => ({ name, label, value, min, max, step, unit })
const D = (name: string, label: string, expr: string, unit = '', decimals = 2): SimDerived => ({ name, label, expr, unit, decimals })
const slider = (variable: string, label = ''): SimControl => ({ id: newId('c'), type: 'slider', label, variable, action: 'set', value: 0, options: [] })
const toggle = (variable: string, label: string): SimControl => ({ id: newId('c'), type: 'toggle', label, variable, action: 'set', value: 0, options: [] })
const select = (variable: string, label: string, options: [string, number][]): SimControl => ({ id: newId('c'), type: 'select', label, variable, action: 'set', value: 0, options: options.map(([l, v]) => ({ label: l, value: v })) })
const button = (action: SimControl['action'], label: string): SimControl => ({ id: newId('c'), type: 'button', label, variable: '', action, value: 0, options: [] })
const rule = (when: string, action: SimRule['action'], message = '', variable = '', expr = ''): SimRule => ({ id: newId('r'), when, action, variable, expr, message })
const readout = (name: string, x: number, y: number, title: string, formula: string, unit: string, decimals = 2, w = 170): SimObject =>
  O('readout', name, x, y, w, 52, { title, formula, unit, decimals, color: '#1e3a8a', background: '#eff6ff' })
const text = (name: string, x: number, y: number, w: number, t: string, size = 14, extra: Record<string, PropValue> = {}): SimObject =>
  O('text', name, x, y, w, size * 2.2, { text: t, fontSize: size, color: '#0f172a', bold: false, align: 'center', background: '', decimals: 2, ...extra })
const when = (o: SimObject, visible: string): SimObject => ({ ...o, bind: { ...o.bind, visible } })
/** a bar standing on a base line: its height is a formula (for bar charts) */
const bar = (name: string, x: number, base: number, w: number, hFormula: string, fill: string, label = ''): SimObject =>
  O('rect', name, x, base - 50, w, 100, { fill, stroke: fill, strokeWidth: 0, radius: 3, label }, { h: `max(1, ${hFormula})`, y: `${base} - max(1, ${hFormula})/2` })
const plane = (name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue>): SimObject => O('cartesian', name, x, y, w, h, props)
const pt = (name: string, planeName: string, px: string, py: string, props: Record<string, PropValue> = {}, extra: Partial<SimObject> = {}): SimObject =>
  O('point', name, 0, 0, 14, 14, { plane: planeName, name, showCoords: false, color: '#dc2626', size: 6, ...props }, { px, py }, extra)
const seg = (name: string, from: string, to: string, color = '#334155', props: Record<string, PropValue> = {}): SimObject =>
  O('segment', name, 0, 0, 10, 10, { from, to, color, width: 2, ...props })
const graph = (name: string, x: number, y: number, w: number, h: number, title: string, y1: string, n1: string, yLabel: string, more: Record<string, PropValue> = {}): SimObject =>
  O('graph', name, x, y, w, h, { title, mode: 'time', x: 't', y1, n1, c1: '#dc2626', xLabel: 'Time (s)', yLabel, auto: true, maxPoints: 500, ...more })
const still = { autoplay: false, speed: 1, showTime: false, showToolbar: false }
const running = { autoplay: true, speed: 1, showTime: false, showToolbar: true }

function doc(parts: Partial<SimDoc>): SimDoc {
  const d = emptyDoc()
  return { ...d, ...parts, stage: { ...d.stage, ...(parts.stage || {}) }, settings: { ...d.settings, ...(parts.settings || {}) } }
}

export const MORE_TEMPLATES: SimTemplate[] = [
  // ======================= PHYSICS =======================
  {
    key: 'motion-graphs', subject: 'physics', title: 'Motion: speed and distance-time graphs',
    description: 'A car starts with speed u and speeds up at a. Watch v = u + at and s = ut + ½at² on the graphs as it moves.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('u', 'Starting speed u', 2, 0, 10, 0.5, 'm/s'), V('a', 'Acceleration a', 1, -1, 4, 0.1, 'm/s²')],
      derived: [D('v', 'Speed now v = u + at', 'max(0, u + a*t)', 'm/s'), D('s', 'Distance s = ut + ½at²', 'a < 0 and t > -u/a ? u*(-u/a) + 0.5*a*(u/a)^2 : u*t + 0.5*a*t^2', 'm')],
      objects: [
        O('rect', 'road', 400, 128, 780, 22, { fill: '#475569', strokeWidth: 0, radius: 2 }),
        O('rect', 'car', 40, 104, 46, 24, { fill: '#2563eb', stroke: '#1e3a8a', radius: 6, label: 'car' }, { x: '40 + mod(s*6, 720)' }),
        readout('vBox', 110, 40, 'Speed v', 'v', 'm/s', 1, 150),
        readout('sBox', 280, 40, 'Distance s', 's', 'm', 1, 150),
        readout('tBox', 450, 40, 'Time', 't', 's', 1, 130),
        graph('vt', 210, 310, 380, 230, 'Speed against time', 'v', 'v', 'Speed (m/s)', { c1: '#2563eb' }),
        graph('st', 600, 310, 380, 230, 'Distance against time', 's', 's', 'Distance (m)')
      ],
      controls: [slider('u'), slider('a')],
      rules: [rule('t >= 20', 'pause')]
    })
  },
  {
    key: 'free-fall', subject: 'physics', title: 'Free fall on the Earth, Moon and Jupiter',
    description: 'Drop a ball from a height on different planets. Compare the time it takes to land: t = √(2h/g).',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('g', 'Gravity', 9.81, 1.6, 25, 0.01, 'm/s²'), V('h', 'Height dropped', 20, 5, 50, 1, 'm')],
      derived: [D('fall', 'Fallen so far', 'min(h, 0.5*g*t^2)', 'm'), D('vNow', 'Speed now', 'fall < h ? g*t : sqrt(2*g*h)', 'm/s'), D('tLand', 'Time to land √(2h/g)', 'sqrt(2*h/g)', 's')],
      objects: [
        O('rect', 'ground', 300, 430, 600, 30, { fill: '#78716c', strokeWidth: 0, radius: 0 }),
        O('rect', 'tower', 120, 245, 30, 340, { fill: '#334155', strokeWidth: 0, radius: 2 }, { h: 'h*8', y: '415 - h*4' }),
        O('ellipse', 'ball', 160, 80, 26, 26, { fill: '#f97316', stroke: '#fff', strokeWidth: 1 }, { y: '402 - h*8 + fall*8' }),
        O('ruler', 'ruler', 60, 245, 340, 30, { pxPerUnit: 8, unit: 'm' }, {}, { rotation: 90 }),
        readout('tBox', 620, 70, 'Time to land', 'tLand', 's', 2, 200),
        readout('vBox', 620, 135, 'Speed now', 'vNow', 'm/s', 1, 200),
        readout('fBox', 620, 200, 'Fallen so far', 'fall', 'm', 1, 200),
        text('note', 620, 280, 260, 'Earth 9.81 · Moon 1.6 · Mars 3.7 · Jupiter 24.8 m/s²\nMass does not change the time (no air)', 12, { color: '#e2e8f0' })
      ],
      controls: [select('g', 'Planet', [['Earth (9.81)', 9.81], ['Moon (1.6)', 1.6], ['Mars (3.7)', 3.7], ['Jupiter (24.8)', 24.8]]), slider('h')],
      rules: [rule('fall >= h', 'pause')]
    })
  },
  {
    key: 'newtons-second-law', subject: 'physics', title: "Newton's second law: F = ma",
    description: 'Push a trolley with a force on a smooth track. Change the force and the mass and see the acceleration a = F/m.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('F', 'Force', 10, 0, 40, 1, 'N'), V('m', 'Mass of the trolley', 2, 0.5, 10, 0.5, 'kg'), V('fr', 'Friction force', 0, 0, 10, 0.5, 'N')],
      derived: [D('net', 'Resultant force', 'max(0, F - fr)', 'N'), D('acc', 'Acceleration a = F/m', 'net/m', 'm/s²'), D('dist', 'Distance moved', '0.5*acc*t^2', 'm'), D('vel', 'Speed', 'acc*t', 'm/s')],
      objects: [
        O('rect', 'track', 400, 182, 780, 12, { fill: '#94a3b8', strokeWidth: 0, radius: 2 }),
        O('rect', 'trolley', 80, 150, 90, 50, { fill: '#16a34a', stroke: '#14532d', radius: 6, label: '{m} kg' }, { x: '80 + min(640, dist*12)' }),
        O('arrow', 'push', 20, 150, 80, 20, { color: '#dc2626', width: 4, label: 'F = {F} N' }, { x: '80 + min(640, dist*12) - 45 - 40', w: '20 + F*2' }),
        readout('aBox', 140, 60, 'Acceleration', 'acc', 'm/s²', 2, 160),
        readout('vBox', 320, 60, 'Speed', 'vel', 'm/s', 1, 140),
        readout('nBox', 490, 60, 'Resultant force', 'net', 'N', 1, 160),
        graph('vt', 400, 330, 600, 200, 'Speed against time (the gradient is the acceleration)', 'vel', 'speed', 'Speed (m/s)', { c1: '#16a34a' })
      ],
      controls: [slider('F'), slider('m'), slider('fr')],
      rules: [rule('dist*12 >= 640', 'pause')]
    })
  },
  {
    key: 'inclined-plane', subject: 'physics', title: 'Inclined plane and friction',
    description: 'A block on a slope: change the angle and the friction. Find the angle at which it starts to slide (tan θ = μ).',
    build: () => doc({
      variables: [V('ang', 'Angle of the slope', 30, 0, 70, 1, '°'), V('mu', 'Coefficient of friction μ', 0.3, 0, 1, 0.01), V('m', 'Mass of block', 2, 0.5, 10, 0.5, 'kg')],
      derived: [D('slip', 'Angle it starts to slide atan(μ)', 'atand(mu)', '°', 1)],
      objects: [
        O('incline', 'slope', 320, 260, 560, 330, { pxPerM: 60, showForces: true }, { angle: 'ang', mu: 'mu', mass: 'm' }),
        readout('aBox', 680, 60, 'Acceleration', 'slope.acceleration', 'm/s²', 2, 190),
        readout('fBox', 680, 125, 'Friction force', 'slope.friction', 'N', 1, 190),
        readout('pBox', 680, 190, 'Weight along the slope', 'slope.parallel', 'N', 1, 190),
        readout('sBox', 680, 255, 'Slides when angle >', 'slip', '°', 1, 190)
      ],
      controls: [slider('ang'), slider('mu'), slider('m'), button('reset', 'Start again')]
    })
  },
  {
    key: 'atwood-pulley', subject: 'physics', title: 'Pulley with two masses',
    description: 'Two masses over a pulley. The heavier one falls: a = (m1 - m2)g / (m1 + m2) and the string tension.',
    build: () => doc({
      variables: [V('m1', 'Left mass', 2, 0.1, 10, 0.1, 'kg'), V('m2', 'Right mass', 1.5, 0.1, 10, 0.1, 'kg')],
      derived: [D('aTh', 'Acceleration (theory)', 'abs(m1 - m2)*9.81/(m1 + m2)', 'm/s²'), D('Tth', 'Tension (theory)', '2*m1*m2*9.81/(m1 + m2)', 'N')],
      objects: [
        O('pulley', 'pulley', 280, 225, 300, 420, { pxPerM: 120 }, { m1: 'm1', m2: 'm2' }),
        readout('aBox', 620, 70, 'Acceleration', 'pulley.acceleration', 'm/s²', 2, 200),
        readout('tBox', 620, 135, 'Tension', 'pulley.tension', 'N', 2, 200),
        readout('thBox', 620, 200, 'a = (m1 - m2)g / (m1 + m2)', 'aTh', 'm/s²', 2, 200),
        text('n', 620, 270, 220, 'Equal masses: no acceleration', 12, { bold: true })
      ],
      controls: [slider('m1'), slider('m2'), button('reset', 'Start again')],
      rules: [rule('pulley.distance > 1.4', 'pause')]
    })
  },
  {
    key: 'moments-lever', subject: 'physics', title: 'Moments: balancing a see-saw',
    description: 'Hang masses at distances from the pivot. It balances when the clockwise moment equals the anticlockwise moment.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('m1', 'Left mass', 3, 0, 10, 0.5, 'kg'), V('d1', 'Left distance from pivot', 1, 0.2, 2, 0.1, 'm'), V('m2', 'Right mass', 2, 0, 10, 0.5, 'kg'), V('d2', 'Right distance from pivot', 1.2, 0.2, 2, 0.1, 'm')],
      derived: [D('acw', 'Anticlockwise moment', 'm1*9.81*d1', 'N m', 1), D('cw', 'Clockwise moment', 'm2*9.81*d2', 'N m', 1), D('tilt', 'Tilt', 'clamp((acw - cw)*0.6, -18, 18)', '°', 1)],
      objects: [
        O('triangle', 'pivot', 400, 290, 60, 50, { fill: '#64748b', stroke: '#334155', apex: 50 }),
        O('rect', 'beam', 400, 260, 560, 12, { fill: '#a16207', stroke: '#713f12', radius: 3 }, { rotation: '-tilt' }),
        O('rect', 'load1', 300, 230, 40, 40, { fill: '#2563eb', stroke: '#1e3a8a', radius: 4, label: '{m1} kg' }, { x: '400 - d1*130*cosd(tilt)', y: '238 + d1*130*sind(tilt)', w: '20 + m1*4', h: '20 + m1*4', rotation: '-tilt' }),
        O('rect', 'load2', 500, 230, 40, 40, { fill: '#dc2626', stroke: '#7f1d1d', radius: 4, label: '{m2} kg' }, { x: '400 + d2*130*cosd(tilt)', y: '238 - d2*130*sind(tilt)', w: '20 + m2*4', h: '20 + m2*4', rotation: '-tilt' }),
        readout('aBox', 150, 60, 'Anticlockwise moment', 'acw', 'N m', 1, 200),
        readout('cBox', 650, 60, 'Clockwise moment', 'cw', 'N m', 1, 200),
        when(text('bal', 400, 380, 400, 'Balanced: clockwise = anticlockwise', 16, { bold: true, color: '#15803d' }), 'abs(acw - cw) < 0.5'),
        text('law', 400, 420, 500, 'Moment = force × perpendicular distance from the pivot', 13)
      ],
      controls: [slider('m1'), slider('d1'), slider('m2'), slider('d2')],
      settings: still
    })
  },
  {
    key: 'ohms-law', subject: 'physics', title: "Ohm's law: the V-I graph",
    description: 'Change the voltage across a resistor and plot the current. The gradient of the V-I graph gives the resistance.',
    build: () => {
      const wire = (name: string, from: string, fromEnd: string, to: string, toEnd: string) => O('wire', name, 0, 0, 10, 10, { from, fromEnd, to, toEnd, route: 'square', showFlow: true })
      return doc({
        variables: [V('V', 'Supply voltage', 6, 0, 12, 0.5, 'V'), V('R', 'Resistance', 10, 2, 50, 1, 'Ω')],
        derived: [D('I', 'Current I = V/R', 'V/R', 'A', 3)],
        objects: [
          O('battery', 'battery', 140, 80, 110, 50, { r: 0, cells: 2, showValue: true }, { emf: 'V' }),
          O('meter', 'ammeter', 300, 80, 110, 84, { kind: 'formula', symbol: 'A', min: 0, max: 3, unit: 'A', decimals: 2, formula: 'I' }),
          O('resistor', 'res', 220, 250, 110, 36, { variable: true, showValue: true }, { R: 'R' }),
          O('meter', 'voltmeter', 220, 340, 110, 84, { kind: 'formula', symbol: 'V', min: 0, max: 12, unit: 'V', decimals: 1, formula: 'V' }),
          wire('w1', 'battery', 'b', 'res', 'b'), wire('w2', 'res', 'a', 'battery', 'a'),
          plane('vi', 590, 230, 360, 300, { xMin: 0, xMax: 12, yMin: 0, yMax: 3, f1: 'x/R', fc1: '#2563eb', fl1: 'I = V/R', xLabel: 'Voltage (V)', yLabel: 'Current (A)' }),
          pt('now', 'vi', 'V', 'I', { guides: true, name: '' }),
          readout('iBox', 590, 40, 'Current', 'I', 'A', 3, 160)
        ],
        controls: [slider('V'), slider('R')],
        settings: still
      })
    }
  },
  {
    key: 'resistors-series-parallel', subject: 'physics', title: 'Resistors in series and in parallel',
    description: 'Compare two resistors joined in series (R1 + R2) and in parallel (1/R = 1/R1 + 1/R2), and the current each draws.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('R1', 'R1', 10, 1, 50, 1, 'Ω'), V('R2', 'R2', 20, 1, 50, 1, 'Ω'), V('V', 'Battery voltage', 6, 1, 12, 0.5, 'V')],
      derived: [D('Rs', 'Series R1 + R2', 'R1 + R2', 'Ω', 1), D('Rp', 'Parallel R1R2/(R1 + R2)', 'R1*R2/(R1 + R2)', 'Ω', 2), D('Is', 'Series current', 'V/Rs', 'A', 3), D('Ip', 'Parallel current (total)', 'V/Rp', 'A', 3)],
      objects: [
        text('h1', 200, 40, 300, 'Series', 18, { bold: true }),
        O('resistor', 's1', 130, 110, 100, 34, { showValue: true }, { R: 'R1' }),
        O('resistor', 's2', 270, 110, 100, 34, { showValue: true }, { R: 'R2' }),
        O('arrow', 'sArrow', 200, 160, 260, 16, { color: '#94a3b8', width: 2 }),
        readout('rsBox', 200, 215, 'Total resistance', 'Rs', 'Ω', 1, 200),
        readout('isBox', 200, 280, 'Current from the battery', 'Is', 'A', 3, 200),
        text('h2', 600, 40, 300, 'Parallel', 18, { bold: true }),
        O('resistor', 'p1', 600, 95, 100, 34, { showValue: true }, { R: 'R1' }),
        O('resistor', 'p2', 600, 145, 100, 34, { showValue: true }, { R: 'R2' }),
        O('rect', 'lbar', 535, 120, 4, 54, { fill: '#1f2937', strokeWidth: 0 }),
        O('rect', 'rbar', 665, 120, 4, 54, { fill: '#1f2937', strokeWidth: 0 }),
        readout('rpBox', 600, 215, 'Total resistance', 'Rp', 'Ω', 2, 200),
        readout('ipBox', 600, 280, 'Current from the battery', 'Ip', 'A', 3, 200),
        text('rule', 400, 380, 640, 'In parallel the total is always smaller than the smallest resistor, so more current flows', 13, { bold: true })
      ],
      controls: [slider('R1'), slider('R2'), slider('V')],
      settings: still
    })
  },
  {
    key: 'convex-lens', subject: 'physics', title: 'Convex lens: forming an image',
    description: 'Move the object along the axis of a converging lens. See where the image forms, its size, and when it is real or virtual (1/f = 1/u + 1/v).',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('f', 'Focal length', 40, 20, 70, 1, 'cm'), V('u', 'Object distance', 100, 25, 140, 1, 'cm')],
      derived: [D('v', 'Image distance v', '1/(1/f - 1/u)', 'cm', 1), D('mag', 'Magnification m = v/u', 'v/u', '', 2)],
      objects: [
        O('rect', 'axis', 400, 225, 800, 1.5, { fill: '#64748b', strokeWidth: 0, radius: 0 }),
        O('lens', 'lens', 400, 225, 30, 300, { shape: 'convex', showFocus: true }, { focal: 'f*2.5' }),
        O('arrow', 'object', 100, 185, 80, 20, { color: '#22c55e', width: 4, label: '' }, { x: '400 - u*2.5', rotation: '-90' }),
        when(O('arrow', 'image', 600, 265, 80, 20, { color: '#f472b6', width: 4, dashed: false }, { x: '400 + v*2.5', y: '225 + 40*mag', w: 'min(380, abs(mag)*80)', rotation: 'mag > 0 ? 90 : -90' }), 'u > f and v*2.5 < 420'),
        when(O('arrow', 'vimage', 300, 185, 80, 20, { color: '#f472b6', width: 3, dashed: true }, { x: '400 + v*2.5', y: '225 + 40*mag', w: 'min(380, abs(mag)*80)', rotation: 'mag > 0 ? 90 : -90' }), 'u < f'),
        O('ray', 'r1', 100, 145, 60, 26, { color: '#facc15', width: 2, showNormal: false, showAngles: false }, { x: '400 - u*2.5 - 30', y: '145', rotation: '0' }),
        O('ray', 'r2', 100, 145, 60, 26, { color: '#38bdf8', width: 2, showNormal: false, showAngles: false }, { x: '400 - u*2.5 - 30*cosd(atand(80/(u*2.5)))', y: '145 - 30*sind(atand(80/(u*2.5)))', rotation: 'atand(80/(u*2.5))' }),
        readout('vBox', 690, 50, 'Image distance v', 'abs(v)', 'cm', 1, 190),
        readout('mBox', 690, 115, 'Magnification', 'abs(mag)', '×', 2, 190),
        when(text('real', 690, 175, 200, 'Real and upside down', 13, { bold: true, color: '#e2e8f0' }), 'u > f'),
        when(text('virt', 690, 175, 200, 'Virtual, upright (a magnifying glass)', 13, { bold: true, color: '#e2e8f0' }), 'u < f')
      ],
      controls: [slider('u'), slider('f')],
      settings: still
    })
  },
  {
    key: 'concave-mirror', subject: 'physics', title: 'Concave and convex mirrors',
    description: 'Rays parallel to the axis meet a curved mirror. A concave mirror brings them to the focus; a convex mirror spreads them out.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('f', 'Focal length', 160, 60, 300, 5, 'units'), V('kind', 'Kind of mirror', 1, 1, 2, 1), V('spread', 'Gap between rays', 40, 10, 70, 1, 'units')],
      objects: [
        O('rect', 'axis', 400, 225, 800, 1.5, { fill: '#64748b', strokeWidth: 0, radius: 0 }),
        when(O('curvedMirror', 'cave', 620, 225, 24, 300, { shape: 'concave', showFocus: true }, { focal: 'f' }), 'kind == 1'),
        when(O('curvedMirror', 'vex', 620, 225, 24, 300, { shape: 'convex', showFocus: true }, { focal: 'f' }), 'kind == 2'),
        O('ray', 'r1', 60, 225, 60, 26, { color: '#facc15', width: 2, showNormal: false, showAngles: false }, { y: '225 - spread*2' }),
        O('ray', 'r2', 60, 225, 60, 26, { color: '#facc15', width: 2, showNormal: false, showAngles: false }, { y: '225 - spread' }),
        O('ray', 'r3', 60, 225, 60, 26, { color: '#facc15', width: 2, showNormal: false, showAngles: false }, { y: '225 + spread' }),
        O('ray', 'r4', 60, 225, 60, 26, { color: '#facc15', width: 2, showNormal: false, showAngles: false }, { y: '225 + spread*2' }),
        text('note', 280, 410, 500, 'Concave: rays meet at the focus F (real). Convex: rays spread as if from F behind it.', 12, { color: '#e2e8f0' })
      ],
      controls: [select('kind', 'Mirror', [['Concave (converging)', 1], ['Convex (diverging)', 2]]), slider('f'), slider('spread')],
      settings: still
    })
  },
  {
    key: 'total-internal-reflection', subject: 'physics', title: 'Critical angle and total internal reflection',
    description: 'Light inside a glass semicircle meets the flat face. Above the critical angle it is all reflected (how optical fibres work).',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('i', 'Angle inside the glass', 30, 0, 80, 0.5, '°'), V('n', 'Refractive index', 1.5, 1.1, 2.4, 0.01)],
      derived: [D('c', 'Critical angle sin c = 1/n', 'asind(1/n)', '°', 1), D('r', 'Angle in air', 'sind(i)*n <= 1 ? asind(sind(i)*n) : 0', '°', 1)],
      objects: [
        O('semicircle', 'glass', 360, 200, 300, 150, { tint: 'rgba(147,197,253,0.35)', showN: true }, { n: 'n' }),
        O('ray', 'ray', 0, 0, 60, 26, { color: '#facc15', width: 3, showNormal: true, showAngles: false }, { x: '360 - 240*sind(i)', y: '275 - 240*cosd(i)', rotation: '90 - i' }),
        O('rect', 'normal', 360, 340, 1.5, 130, { fill: '#94a3b8', strokeWidth: 0, radius: 0 }),
        readout('iBox', 680, 60, 'Angle inside the glass', 'i', '°', 1, 190),
        readout('cBox', 680, 125, 'Critical angle', 'c', '°', 1, 190),
        when(readout('rBox', 680, 190, 'Angle in air', 'r', '°', 1, 190), 'i < c'),
        when(text('tir', 680, 195, 220, 'Total internal reflection!', 15, { bold: true, color: '#f87171' }), 'i >= c'),
        text('fib', 680, 270, 220, 'Glass n = 1.5: c ≈ 42°\nDiamond n = 2.42: c ≈ 24° (why it sparkles)', 11, { color: '#e2e8f0' })
      ],
      controls: [slider('i'), slider('n')],
      settings: still
    })
  },
  {
    key: 'prism-refraction', subject: 'physics', title: 'Refraction through a prism',
    description: 'A ray passes through a triangular glass prism and is bent towards its base. Change the angle and the refractive index.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('ang', 'Angle of the ray', -15, -40, 10, 1, '°'), V('n', 'Refractive index', 1.5, 1, 2.2, 0.01)],
      objects: [
        O('prism', 'prism', 420, 240, 260, 230, { tint: 'rgba(196,181,253,0.4)', showN: true }, { n: 'n' }),
        O('ray', 'ray', 120, 300, 60, 26, { color: '#f8fafc', width: 3, showNormal: true, showAngles: true }, { rotation: 'ang' }),
        readout('iBox', 690, 60, 'Angle of incidence', 'ray.incidence', '°', 1, 180),
        readout('rBox', 690, 125, 'Angle of refraction', 'ray.outAngle', '°', 1, 180),
        text('note', 690, 200, 200, 'White light splits into colours because each colour has a slightly different n (dispersion).', 11, { color: '#e2e8f0' })
      ],
      controls: [slider('ang'), slider('n')],
      settings: still
    })
  },
  {
    key: 'transverse-waves', subject: 'physics', title: 'Waves: wavelength, frequency and speed',
    description: 'A wave travels along. Change its amplitude, wavelength and frequency; its speed is v = fλ.',
    build: () => doc({
      variables: [V('A', 'Amplitude', 2, 0.5, 4, 0.1, 'm'), V('lam', 'Wavelength λ', 6, 2, 12, 0.5, 'm'), V('f', 'Frequency', 0.5, 0.1, 2, 0.05, 'Hz')],
      derived: [D('v', 'Wave speed v = fλ', 'f*lam', 'm/s'), D('T', 'Period T = 1/f', '1/f', 's')],
      objects: [
        plane('wave', 320, 230, 600, 300, { xMin: 0, xMax: 24, yMin: -5, yMax: 5, f1: 'A*sin(2*pi*(x/lam - f*t))', fc1: '#2563eb', fl1: '', xLabel: 'Distance (m)', yLabel: 'Displacement (m)' }),
        pt('P', 'wave', '6', 'A*sin(2*pi*(6/lam - f*t))', { name: 'particle', guides: true }),
        readout('vBox', 720, 70, 'Wave speed v = fλ', 'v', 'm/s', 2, 150),
        readout('tBox', 720, 135, 'Period T', 'T', 's', 2, 150),
        text('n', 720, 240, 150, 'The red particle only moves up and down: the wave carries energy, not the medium', 11)
      ],
      controls: [slider('A'), slider('lam'), slider('f')],
      settings: running
    })
  },
  {
    key: 'pendulum-energy', subject: 'physics', title: 'Energy in a swinging pendulum',
    description: 'Kinetic and potential energy change places as the pendulum swings; their total stays the same (without air resistance).',
    build: () => doc({
      variables: [V('L', 'String length', 80, 20, 120, 1, 'cm'), V('th', 'Starting angle', 35, 5, 80, 1, '°'), V('m', 'Mass', 1, 0.1, 5, 0.1, 'kg'), V('air', 'Air resistance', 0, 0, 0.5, 0.01)],
      objects: [
        O('pendulum', 'bob', 200, 220, 330, 400, { pxPerCm: 2.6, showAngle: true, showTrail: true, bobSize: 16 }, { length: 'L', angle0: 'th', mass: 'm', damping: 'air' }),
        graph('eg', 590, 230, 380, 300, 'Energy against time', 'bob.ke', 'Kinetic', 'Energy (J)', { y2: 'bob.pe', n2: 'Potential', c2: '#2563eb', y3: 'bob.ke + bob.pe', n3: 'Total', c3: '#16a34a' }),
        readout('keBox', 480, 40, 'Kinetic energy', 'bob.ke', 'J', 3, 150),
        readout('peBox', 650, 40, 'Potential energy', 'bob.pe', 'J', 3, 150)
      ],
      controls: [slider('L'), slider('th'), slider('m'), slider('air')]
    })
  },
  {
    key: 'spring-shm', subject: 'physics', title: 'A mass on a spring: simple harmonic motion',
    description: 'Pull the mass down and let go. It oscillates with period T = 2π√(m/k). Change the mass and the spring constant.',
    build: () => doc({
      variables: [V('k', 'Spring constant', 40, 10, 150, 1, 'N/m'), V('m', 'Mass', 0.5, 0.1, 2, 0.05, 'kg'), V('pull', 'Pulled down by', 8, 0, 15, 0.5, 'cm')],
      derived: [D('T', 'Period T = 2π√(m/k)', '2*pi*sqrt(m/k)', 's')],
      objects: [
        O('spring', 'spring', 140, 225, 130, 420, { natural: 20, pxPerCm: 4, damping: 0, showScale: true }, { k: 'k', mass: 'm', pull: 'pull' }),
        graph('xt', 520, 260, 480, 280, 'Extension against time', 'spring.extension', 'extension', 'Extension (cm)', { c1: '#7c3aed' }),
        readout('tBox', 400, 50, 'Period (theory)', 'T', 's', 2, 160),
        readout('mBox', 600, 50, 'Period (measured)', 'spring.period', 's', 2, 160)
      ],
      controls: [slider('k'), slider('m'), slider('pull')]
    })
  },
  {
    key: 'density-floating', subject: 'physics', title: 'Density: floating and sinking',
    description: 'Drop blocks of different densities into a liquid. Less dense than the liquid floats; more dense sinks. How much floats above?',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('rho', 'Density of the block', 600, 100, 3000, 10, 'kg/m³'), V('rhoL', 'Density of the liquid', 1000, 700, 1600, 10, 'kg/m³')],
      derived: [D('under', 'Fraction under the surface', 'min(1, rho/rhoL)', '', 2), D('sinks', 'Sinks', 'rho > rhoL ? 1 : 0', '', 0)],
      objects: [
        O('rect', 'tank', 300, 290, 400, 260, { fill: 'rgba(96,165,250,0.35)', stroke: '#1e40af', strokeWidth: 3, radius: 0 }),
        O('rect', 'surface', 300, 180, 400, 3, { fill: '#2563eb', strokeWidth: 0, radius: 0 }),
        O('rect', 'block', 300, 160, 90, 90, { fill: '#b45309', stroke: '#78350f', radius: 4, label: '{rho}' }, { y: 'sinks ? 375 : 180 + 90*under - 45' }),
        readout('uBox', 650, 80, 'Part under the surface', 'under*100', '%', 0, 200),
        when(text('f', 650, 150, 240, 'It floats (less dense than the liquid)', 13, { bold: true, color: '#15803d' }), 'not sinks'),
        when(text('s', 650, 150, 240, 'It sinks (denser than the liquid)', 13, { bold: true, color: '#b91c1c' }), 'sinks'),
        text('d', 650, 230, 240, 'Wood ≈ 600 · Ice 920 · Water 1000\nSea water 1025 · Aluminium 2700 kg/m³', 11)
      ],
      controls: [slider('rho'), select('rhoL', 'Liquid', [['Water (1000)', 1000], ['Sea water (1025)', 1025], ['Paraffin (800)', 800], ['Glycerine (1260)', 1260]])],
      settings: still
    })
  },
  {
    key: 'liquid-pressure', subject: 'physics', title: 'Pressure in liquids: P = hρg',
    description: 'Lower a pressure gauge into a liquid. Pressure grows with depth and with the density of the liquid.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('h', 'Depth', 2, 0, 10, 0.1, 'm'), V('rho', 'Density of the liquid', 1000, 700, 13600, 100, 'kg/m³')],
      derived: [D('P', 'Pressure P = hρg', 'h*rho*9.81', 'Pa', 0), D('Pt', 'Total with air pressure', 'P + 101325', 'Pa', 0)],
      objects: [
        O('rect', 'tank', 260, 255, 300, 340, { fill: 'rgba(96,165,250,0.35)', stroke: '#1e40af', strokeWidth: 3, radius: 0 }),
        O('ellipse', 'gauge', 260, 100, 22, 22, { fill: '#dc2626', stroke: '#7f1d1d' }, { y: '90 + h*32' }),
        O('ruler', 'depth', 450, 255, 340, 30, { pxPerUnit: 32, unit: 'm' }, {}, { rotation: 90 }),
        readout('pBox', 640, 80, 'Liquid pressure', 'P/1000', 'kPa', 1, 200),
        readout('tBox', 640, 145, 'Total (with air above)', 'Pt/1000', 'kPa', 1, 200),
        O('cartesian', 'ph', 640, 320, 260, 180, { xMin: 0, xMax: 10, yMin: 0, yMax: 200, f1: 'x*rho*9.81/1000', fc1: '#2563eb', xLabel: 'Depth (m)', yLabel: 'kPa', numbers: true }),
        pt('now', 'ph', 'h', 'P/1000', { guides: true, name: '' })
      ],
      controls: [slider('h'), select('rho', 'Liquid', [['Water (1000)', 1000], ['Sea water (1025)', 1025], ['Paraffin (800)', 800], ['Mercury (13600)', 13600]])],
      settings: still
    })
  },
  {
    key: 'bar-magnet-field', subject: 'physics', title: 'Magnetic field of a bar magnet',
    description: 'Field lines leave the north pole and enter the south pole. Change the number of lines and turn the magnet round.',
    build: () => doc({
      variables: [V('lines', 'Field lines', 4, 1, 8, 1), V('flip', 'North on the right', 0, 0, 1, 1)],
      objects: [
        O('magnet', 'magnet', 400, 225, 220, 60, { showField: true }, { lines: 'lines', flip: 'flip' }),
        text('n', 400, 410, 600, 'Like poles repel, unlike poles attract. The field is strongest where the lines are closest (at the poles).', 13)
      ],
      controls: [slider('lines'), toggle('flip', 'North on the right')],
      settings: still
    })
  },

  // ======================= CHEMISTRY =======================
  {
    key: 'states-of-matter', subject: 'chemistry', title: 'States of matter: melting and boiling',
    description: 'Heat a substance: its particles go from vibrating in a solid, to moving past each other in a liquid, to flying apart in a gas.',
    build: () => doc({
      variables: [V('T', 'Temperature', 20, -40, 140, 1, '°C')],
      derived: [D('state', 'State', 'T < 0 ? 1 : T < 100 ? 2 : 3', '', 0)],
      objects: [
        when(O('particles', 'solid', 300, 220, 400, 300, { state: 'solid', count: 49, size: 9, color: '#2563eb' }, { temperature: 'T + 273' }), 'state == 1'),
        when(O('particles', 'liquid', 300, 220, 400, 300, { state: 'liquid', count: 49, size: 9, color: '#0891b2' }, { temperature: 'T + 273' }), 'state == 2'),
        when(O('particles', 'gas', 300, 220, 400, 300, { state: 'gas', count: 49, size: 7, color: '#7c3aed' }, { temperature: '(T + 273)*2' }), 'state == 3'),
        O('thermometer', 'thermo', 560, 220, 44, 260, { min: -40, max: 140, unit: '°C', formula: 'T' }),
        when(text('s1', 700, 150, 180, 'SOLID (ice)\nParticles vibrate in fixed places', 13, { bold: true }), 'state == 1'),
        when(text('s2', 700, 150, 180, 'LIQUID (water)\nParticles slide past each other', 13, { bold: true }), 'state == 2'),
        when(text('s3', 700, 150, 180, 'GAS (steam)\nParticles move fast and far apart', 13, { bold: true }), 'state == 3'),
        text('mp', 700, 260, 180, 'Water melts at 0 °C and boils at 100 °C', 11)
      ],
      controls: [slider('T')],
      settings: running
    })
  },
  {
    key: 'heating-curve', subject: 'chemistry', title: 'Heating curve of water',
    description: 'Ice is heated steadily. The temperature stops rising while it melts and while it boils: the heat goes into changing state.',
    build: () => doc({
      variables: [V('P', 'Heater power', 3, 1, 6, 0.5, 'units')],
      derived: [
        D('q', 'Heat given', 'P*t*10', '', 0),
        D('T', 'Temperature', 'q < 40 ? -20 + q/2 : q < 120 ? 0 : q < 220 ? (q - 120) : q < 420 ? 100 : 100 + (q - 420)/2', '°C', 0)
      ],
      objects: [
        O('beaker', 'beaker', 120, 280, 140, 170, { level: 55, scale: false, liquid: '#bfdbfe' }, { bubbles: 'T >= 100 ? 80 : 0' }),
        O('burner', 'burner', 120, 410, 70, 70, { on: true, airHole: true }, { flame: 'P*15' }),
        O('thermometer', 'thermo', 250, 230, 40, 240, { min: -20, max: 130, unit: '°C', formula: 'T' }),
        graph('curve', 540, 230, 440, 320, 'Temperature against time', 'T', 'temperature', 'Temperature (°C)', { c1: '#dc2626', auto: false, yMin: -25, yMax: 130, xMin: 0, xMax: 60 }),
        when(text('melt', 540, 30, 300, 'Melting: temperature stays at 0 °C', 13, { bold: true, color: '#2563eb' }), 'q >= 40 and q < 120'),
        when(text('boil', 540, 30, 300, 'Boiling: temperature stays at 100 °C', 13, { bold: true, color: '#dc2626' }), 'q >= 220 and q < 420')
      ],
      controls: [slider('P')],
      rules: [rule('T > 125', 'pause')]
    })
  },
  {
    key: 'rates-of-reaction', subject: 'chemistry', title: 'Rates of reaction',
    description: 'Raise the temperature, the concentration or the surface area: particles collide more often and the product forms faster.',
    build: () => doc({
      variables: [V('T', 'Temperature', 30, 10, 80, 1, '°C'), V('c', 'Concentration', 1, 0.2, 2, 0.1, 'mol/dm³'), V('sa', 'Surface area (powder = high)', 1, 1, 3, 1)],
      derived: [D('k', 'Rate constant', '0.04*c*sa*pow(2, (T - 30)/10)', '', 3), D('prod', 'Product formed', '100*(1 - exp(-k*t))', '%', 0)],
      objects: [
        O('particles', 'mix', 220, 210, 340, 260, { state: 'gas', size: 5, color: '#dc2626' }, { temperature: '(T + 273)*1.5', count: '20 + c*30' }),
        O('beaker', 'beaker', 220, 395, 110, 70, { scale: false, liquid: '#86efac' }, { level: 'prod', bubbles: 'k*400' }),
        graph('pg', 580, 230, 380, 300, 'Product against time', 'prod', 'product', 'Product formed (%)', { c1: '#16a34a', auto: false, yMin: 0, yMax: 100, xMin: 0, xMax: 60 }),
        readout('kBox', 580, 40, 'Rate (relative)', 'k*100', '', 1, 160),
        text('n', 220, 40, 360, 'Every 10 °C rise roughly doubles the rate', 12, { bold: true })
      ],
      controls: [slider('T'), slider('c'), select('sa', 'Solid', [['Large lumps', 1], ['Small pieces', 2], ['Powder', 3]]), button('reset', 'Start again')],
      rules: [rule('t > 60', 'pause')]
    })
  },
  {
    key: 'boyles-law', subject: 'chemistry', title: "Gas laws: Boyle's law (pV = constant)",
    description: 'Squeeze a gas into a smaller volume at the same temperature: the particles hit the walls more often and the pressure rises.',
    build: () => doc({
      variables: [V('Vol', 'Volume', 50, 15, 100, 1, 'cm³'), V('T', 'Temperature', 300, 200, 500, 10, 'K')],
      derived: [D('p', 'Pressure p = k/V', '30*T/Vol', 'kPa', 1)],
      objects: [
        O('particles', 'gas', 200, 225, 300, 300, { state: 'gas', count: 40, size: 5, color: '#7c3aed' }, { temperature: 'T', w: 'Vol*3', x: '50 + Vol*1.5' }),
        O('rect', 'piston', 360, 225, 14, 300, { fill: '#475569', strokeWidth: 0, radius: 2 }, { x: '57 + Vol*3' }),
        plane('pv', 600, 250, 330, 280, { xMin: 0, xMax: 100, yMin: 0, yMax: 1000, f1: '30*T/x', fc1: '#7c3aed', xLabel: 'Volume (cm³)', yLabel: 'Pressure (kPa)' }),
        pt('now', 'pv', 'Vol', 'p', { guides: true, name: '' }),
        readout('pBox', 600, 50, 'Pressure', 'p', 'kPa', 0, 150),
        readout('pvBox', 760, 50, 'p × V', 'p*Vol', '', 0, 80)
      ],
      controls: [slider('Vol'), slider('T')],
      settings: running
    })
  },
  {
    key: 'charles-law', subject: 'chemistry', title: "Gas laws: Charles's law (V ∝ T)",
    description: 'Heat a gas at constant pressure: it expands. Volume is proportional to the absolute temperature (in kelvin).',
    build: () => doc({
      variables: [V('T', 'Temperature', 300, 100, 600, 10, 'K')],
      derived: [D('Vol', 'Volume', 'T/6', 'cm³', 1), D('C', 'In °C', 'T - 273', '°C', 0)],
      objects: [
        O('particles', 'gas', 200, 225, 300, 300, { state: 'gas', count: 40, size: 5, color: '#ea580c' }, { temperature: 'T', w: 'Vol*3', x: '50 + Vol*1.5' }),
        O('rect', 'piston', 360, 225, 14, 300, { fill: '#475569', strokeWidth: 0, radius: 2 }, { x: '57 + Vol*3' }),
        O('burner', 'burner', 200, 410, 60, 60, { on: true, airHole: true }, { flame: 'T/6' }),
        plane('vt', 600, 250, 330, 280, { xMin: 0, xMax: 600, yMin: 0, yMax: 110, f1: 'x/6', fc1: '#ea580c', xLabel: 'Temperature (K)', yLabel: 'Volume (cm³)' }),
        pt('now', 'vt', 'T', 'Vol', { guides: true, name: '' }),
        readout('vBox', 520, 50, 'Volume', 'Vol', 'cm³', 1, 140),
        readout('cBox', 680, 50, 'Temperature', 'C', '°C', 0, 140),
        text('z', 600, 410, 330, 'The line passes through 0 K (-273 °C): absolute zero', 11)
      ],
      controls: [slider('T')],
      settings: running
    })
  },
  {
    key: 'acid-alkali-titration', subject: 'chemistry', title: 'Neutralisation: titration curve',
    description: 'Add alkali to an acid drop by drop. The pH jumps near the end point; the indicator changes colour there.',
    build: () => doc({
      variables: [V('vol', 'Alkali added', 0, 0, 50, 0.5, 'cm³'), V('end', 'End point at', 25, 15, 35, 0.5, 'cm³')],
      derived: [D('pH', 'pH', '7 + 6*atan((vol - end)*1.2)/(pi/2)', '', 1)],
      objects: [
        O('rect', 'burette', 120, 120, 26, 200, { fill: 'rgba(147,197,253,0.4)', stroke: '#334155', strokeWidth: 2, radius: 2 }),
        O('rect', 'alkali', 120, 120, 22, 196, { fill: '#93c5fd', strokeWidth: 0, radius: 0 }, { h: '196*(1 - vol/50)', y: '22 + 196*(1 - vol/50)/2' }),
        when(O('beaker', 'acidB', 120, 330, 130, 130, { level: 40, scale: false, liquid: '#fde68a', label: 'Acid' }), 'pH < 6'),
        when(O('beaker', 'neutB', 120, 330, 130, 130, { level: 50, scale: false, liquid: '#bbf7d0', label: 'Neutral' }), 'pH >= 6 and pH <= 8'),
        when(O('beaker', 'alkB', 120, 330, 130, 130, { level: 60, scale: false, liquid: '#f9a8d4', label: 'Alkaline' }), 'pH > 8'),
        plane('curve', 540, 240, 400, 330, { xMin: 0, xMax: 50, yMin: 0, yMax: 14, f1: '7 + 6*atan((x - end)*1.2)/(pi/2)', fc1: '#7c3aed', xLabel: 'Alkali added (cm³)', yLabel: 'pH' }),
        pt('now', 'curve', 'vol', 'pH', { guides: true, name: '' }),
        readout('pBox', 250, 60, 'pH', 'pH', '', 1, 110),
        text('ind', 250, 150, 140, 'Indicator: phenolphthalein turns pink above pH 8', 11)
      ],
      controls: [slider('vol'), slider('end')],
      settings: still
    })
  },
  {
    key: 'solubility-curve', subject: 'chemistry', title: 'Solubility curves',
    description: 'How much salt dissolves in 100 g of water at each temperature. Cool a hot saturated solution and crystals form.',
    build: () => doc({
      variables: [V('T', 'Temperature', 40, 0, 100, 1, '°C'), V('added', 'Salt added to 100 g water', 60, 0, 200, 1, 'g')],
      derived: [D('sol', 'Solubility of potassium nitrate', '13.3*exp(0.0262*T)*1.05 + T*0.4', 'g', 0), D('crystals', 'Not dissolved', 'max(0, added - sol)', 'g', 0)],
      objects: [
        plane('sc', 300, 230, 520, 360, { xMin: 0, xMax: 100, yMin: 0, yMax: 250, f1: '13.3*exp(0.0262*x)*1.05 + x*0.4', fc1: '#2563eb', fl1: 'KNO₃', f2: '35.7 + x*0.04', fc2: '#16a34a', fl2: 'NaCl', xLabel: 'Temperature (°C)', yLabel: 'g per 100 g water' }),
        pt('now', 'sc', 'T', 'added', { guides: true, name: 'mixture' }),
        O('beaker', 'beaker', 680, 260, 140, 160, { level: 60, scale: false, liquid: '#bfdbfe' }),
        O('rect', 'solid', 680, 330, 100, 10, { fill: '#f8fafc', stroke: '#94a3b8', strokeWidth: 1, radius: 2 }, { h: 'min(60, crystals/2)', y: '336 - min(60, crystals/2)/2', visible: 'crystals > 0' }),
        readout('sBox', 680, 60, 'Dissolves at this temperature', 'sol', 'g', 0, 200),
        readout('cBox', 680, 125, 'Crystals at the bottom', 'crystals', 'g', 0, 200)
      ],
      controls: [slider('T'), slider('added')],
      settings: still
    })
  },
  {
    key: 'moles-concentration', subject: 'chemistry', title: 'Moles and concentration',
    description: 'Dissolve a mass of a substance in water: moles = mass ÷ molar mass, concentration = moles ÷ volume.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('mass', 'Mass dissolved', 5.85, 0.5, 40, 0.05, 'g'), V('Mr', 'Molar mass', 58.5, 18, 260, 0.5, 'g/mol'), V('vol', 'Volume of solution', 250, 50, 1000, 10, 'cm³')],
      derived: [D('n', 'Moles = mass ÷ Mr', 'mass/Mr', 'mol', 3), D('conc', 'Concentration = moles ÷ volume', 'n/(vol/1000)', 'mol/dm³', 3)],
      objects: [
        O('beaker', 'flask', 170, 260, 200, 260, { scale: true, capacity: 1000, liquid: '#bfdbfe' }, { level: 'vol/10' }),
        readout('nBox', 520, 80, 'Moles', 'n', 'mol', 3, 220),
        readout('cBox', 520, 150, 'Concentration', 'conc', 'mol/dm³', 3, 220),
        readout('gBox', 520, 220, 'Mass concentration', 'mass/(vol/1000)', 'g/dm³', 2, 220),
        text('eg', 520, 310, 300, 'NaCl Mr = 58.5 · NaOH 40 · HCl 36.5\nCuSO₄·5H₂O 249.5', 12)
      ],
      controls: [slider('mass'), select('Mr', 'Substance', [['Sodium chloride (58.5)', 58.5], ['Sodium hydroxide (40)', 40], ['Glucose (180)', 180], ['Copper(II) sulfate crystals (249.5)', 249.5]]), slider('vol')],
      settings: still
    })
  },

  // ======================= BIOLOGY =======================
  {
    key: 'photosynthesis-limiting', subject: 'biology', title: 'Photosynthesis and limiting factors',
    description: 'Light, carbon dioxide and temperature control the rate of photosynthesis. Whichever is in shortest supply limits it.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0fdf4', grid: false, gridSize: 25 },
      variables: [V('light', 'Light intensity', 50, 0, 100, 1, '%'), V('co2', 'Carbon dioxide', 40, 0, 100, 1, '%'), V('temp', 'Temperature', 25, 0, 50, 1, '°C')],
      derived: [
        D('tf', 'Temperature factor', 'clamp(1 - abs(temp - 30)/20, 0, 1)', '', 2),
        D('rate', 'Rate of photosynthesis', 'min(light, co2)*tf', '', 0),
        D('limit', 'Limiting factor', 'tf < 0.5 ? 3 : light < co2 ? 1 : 2', '', 0)
      ],
      objects: [
        O('sun', 'sun', 80, 70, 100, 100, { spin: true }, { intensity: 'light' }),
        O('plant', 'plant', 220, 300, 160, 260, { flowers: false, roots: true, pot: true }, { growth: '30 + rate*0.7', health: '40 + rate*0.6' }),
        O('evaporation', 'bubbles', 320, 200, 80, 160, { color: '#86efac' }, { rate: 'rate' }),
        plane('lg', 590, 230, 360, 280, { xMin: 0, xMax: 100, yMin: 0, yMax: 100, f1: 'min(x, co2)*tf', fc1: '#16a34a', fl1: 'rate', xLabel: 'Light intensity (%)', yLabel: 'Rate' }),
        pt('now', 'lg', 'light', 'rate', { guides: true, name: '' }),
        readout('rBox', 470, 40, 'Rate', 'rate', '', 0, 120),
        when(text('l1', 680, 40, 220, 'Limited by LIGHT', 13, { bold: true, color: '#b45309' }), 'limit == 1'),
        when(text('l2', 680, 40, 220, 'Limited by CARBON DIOXIDE', 13, { bold: true, color: '#b45309' }), 'limit == 2'),
        when(text('l3', 680, 40, 220, 'Limited by TEMPERATURE', 13, { bold: true, color: '#b45309' }), 'limit == 3'),
        text('eq', 590, 420, 380, 'carbon dioxide + water → glucose + oxygen (light, chlorophyll)', 12)
      ],
      controls: [slider('light'), slider('co2'), slider('temp')],
      settings: running
    })
  },
  {
    key: 'enzyme-activity', subject: 'biology', title: 'Enzymes: temperature and pH',
    description: 'Enzyme activity rises with temperature to an optimum, then falls as the enzyme is denatured. Each enzyme has an optimum pH.',
    build: () => doc({
      variables: [V('temp', 'Temperature', 30, 0, 70, 1, '°C'), V('pH', 'pH', 7, 1, 13, 0.1), V('opt', 'Optimum pH of the enzyme', 7, 2, 10, 0.5)],
      derived: [
        D('ft', 'Temperature effect', 'temp <= 37 ? temp/37 : max(0, 1 - (temp - 37)/18)', '', 2),
        D('fp', 'pH effect', 'exp(-((pH - opt)^2)/2)', '', 2),
        D('act', 'Activity', '100*ft*fp', '%', 0)
      ],
      objects: [
        plane('tg', 210, 230, 380, 300, { xMin: 0, xMax: 70, yMin: 0, yMax: 110, f1: '100*(x <= 37 ? x/37 : max(0, 1 - (x - 37)/18))*fp', fc1: '#dc2626', fl1: '', xLabel: 'Temperature (°C)', yLabel: 'Activity (%)' }),
        pt('t1', 'tg', 'temp', 'act', { guides: true, name: '' }),
        plane('pg', 600, 230, 360, 300, { xMin: 0, xMax: 14, yMin: 0, yMax: 110, f1: '100*ft*exp(-((x - opt)^2)/2)', fc1: '#2563eb', fl1: '', xLabel: 'pH', yLabel: 'Activity (%)' }),
        pt('p1', 'pg', 'pH', 'act', { guides: true, name: '', color: '#2563eb' }),
        readout('aBox', 400, 40, 'Enzyme activity', 'act', '%', 0, 180),
        text('eg', 400, 420, 700, 'Amylase in the mouth: pH 7 · Pepsin in the stomach: pH 2 · Above about 45 °C most human enzymes are denatured', 12)
      ],
      controls: [slider('temp'), slider('pH'), select('opt', 'Enzyme', [['Amylase (pH 7)', 7], ['Pepsin (pH 2)', 2], ['Trypsin (pH 8)', 8]])],
      settings: still
    })
  },
  {
    key: 'osmosis', subject: 'biology', title: 'Osmosis in potato strips',
    description: 'Put potato strips in sugar solutions. Water moves from a dilute to a concentrated solution through the cell membranes.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('c', 'Sugar solution', 0.2, 0, 1, 0.05, 'mol/dm³'), V('cell', 'Concentration inside the cells', 0.3, 0.1, 0.6, 0.05, 'mol/dm³')],
      derived: [D('change', 'Change in length', 'clamp((cell - c)*40, -25, 15)*min(1, t/10)', '%', 1)],
      objects: [
        O('beaker', 'beaker', 220, 270, 220, 240, { level: 70, scale: false, liquid: '#e0f2fe', label: 'Sugar solution' }),
        O('rect', 'strip', 220, 270, 160, 24, { fill: '#fde68a', stroke: '#a16207', radius: 4 }, { w: '160*(1 + change/100)' }),
        O('ruler', 'ruler', 220, 410, 220, 30, { pxPerUnit: 32, unit: 'cm' }),
        readout('chBox', 560, 80, 'Change in length', 'change', '%', 1, 200),
        when(text('in', 560, 150, 260, 'Water moves IN: the cells swell (turgid)', 13, { bold: true, color: '#15803d' }), 'cell > c + 0.01'),
        when(text('out', 560, 150, 260, 'Water moves OUT: the cells shrink (flaccid)', 13, { bold: true, color: '#b91c1c' }), 'cell < c - 0.01'),
        when(text('eq', 560, 150, 260, 'No overall movement of water', 13, { bold: true }), 'abs(cell - c) <= 0.01'),
        graph('g', 560, 320, 300, 180, 'Change in length', 'change', 'change', '%', { c1: '#a16207' })
      ],
      controls: [slider('c'), slider('cell'), button('reset', 'Start again')],
      rules: [rule('t > 15', 'pause')]
    })
  },
  {
    key: 'population-growth', subject: 'biology', title: 'Population growth curve',
    description: 'A population grows slowly, then fast, then levels off at the carrying capacity of its environment (an S-shaped curve).',
    build: () => doc({
      variables: [V('N0', 'Starting population', 10, 2, 100, 1), V('r', 'Growth rate', 0.5, 0.1, 1.5, 0.05, 'per day'), V('K', 'Carrying capacity', 800, 200, 1000, 10)],
      derived: [D('N', 'Population', 'K/(1 + (K - N0)/N0*exp(-r*t))', '', 0)],
      objects: [
        graph('ng', 330, 230, 600, 360, 'Population against time', 'N', 'population', 'Number of organisms', { c1: '#16a34a', auto: false, yMin: 0, yMax: 1050, xMin: 0, xMax: 30, y2: 'K', n2: 'carrying capacity', c2: '#94a3b8' }),
        readout('nBox', 710, 70, 'Population', 'N', '', 0, 150),
        readout('dBox', 710, 135, 'Day', 't', '', 0, 150),
        text('ph', 710, 230, 170, 'Lag → exponential (log) → stationary phase', 11, { bold: true }),
        text('lim', 710, 300, 170, 'Limits: food, space, disease, predators', 11)
      ],
      controls: [slider('N0'), slider('r'), slider('K'), button('reset', 'Start again')],
      rules: [rule('t > 30', 'pause')]
    })
  },
  {
    key: 'monohybrid-cross', subject: 'biology', title: 'Genetics: a monohybrid cross',
    description: 'Choose the genotype of each parent (T tall, t short). See the chances of each genotype and phenotype in the offspring.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('p1', 'Parent 1', 1, 0, 2, 1), V('p2', 'Parent 2', 1, 0, 2, 1)],
      derived: [
        D('a1', 'Chance parent 1 gives T', 'p1/2', '', 2), D('a2', 'Chance parent 2 gives T', 'p2/2', '', 2),
        D('TT', 'TT', 'a1*a2*100', '%', 0), D('Tt', 'Tt', '(a1*(1 - a2) + (1 - a1)*a2)*100', '%', 0), D('tt', 'tt', '(1 - a1)*(1 - a2)*100', '%', 0)
      ],
      objects: [
        text('cross', 220, 40, 360, 'Parent 1  ×  Parent 2', 16, { bold: true }),
        when(text('a1TT', 160, 75, 60, 'TT', 18, { bold: true, color: '#15803d' }), 'p1 == 2'), when(text('a1Tt', 160, 75, 60, 'Tt', 18, { bold: true, color: '#15803d' }), 'p1 == 1'), when(text('a1tt', 160, 75, 60, 'tt', 18, { bold: true, color: '#15803d' }), 'p1 == 0'),
        when(text('a2TT', 285, 75, 60, 'TT', 18, { bold: true, color: '#15803d' }), 'p2 == 2'), when(text('a2Tt', 285, 75, 60, 'Tt', 18, { bold: true, color: '#15803d' }), 'p2 == 1'), when(text('a2tt', 285, 75, 60, 'tt', 18, { bold: true, color: '#15803d' }), 'p2 == 0'),
        bar('bTT', 120, 360, 70, 'TT*2.5', '#16a34a', 'TT'),
        bar('bTt', 220, 360, 70, 'Tt*2.5', '#65a30d', 'Tt'),
        bar('btt', 320, 360, 70, 'tt*2.5', '#ca8a04', 'tt'),
        text('l1', 120, 385, 90, 'TT {TT}%', 12, { bold: true }),
        text('l2', 220, 385, 90, 'Tt {Tt}%', 12, { bold: true }),
        text('l3', 320, 385, 90, 'tt {tt}%', 12, { bold: true }),
        readout('tall', 620, 100, 'Tall offspring (TT or Tt)', 'TT + Tt', '%', 0, 230),
        readout('short', 620, 165, 'Short offspring (tt)', 'tt', '%', 0, 230),
        text('n', 620, 250, 260, 'T (tall) is dominant over t (short).\nTt × Tt gives 3 tall : 1 short.', 12)
      ],
      controls: [select('p1', 'Parent 1', [['TT (tall)', 2], ['Tt (tall)', 1], ['tt (short)', 0]]), select('p2', 'Parent 2', [['TT (tall)', 2], ['Tt (tall)', 1], ['tt (short)', 0]])],
      settings: still
    })
  },
  {
    key: 'surface-area-volume', subject: 'biology', title: 'Surface area to volume ratio',
    description: 'As a cube (an organism) gets bigger, its volume grows faster than its surface area. Why large animals need lungs and blood.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('s', 'Side of the cube', 2, 1, 10, 0.5, 'cm')],
      derived: [D('SA', 'Surface area 6s²', '6*s^2', 'cm²', 1), D('Vol', 'Volume s³', 's^3', 'cm³', 1), D('ratio', 'SA : V', 'SA/Vol', '', 2)],
      objects: [
        O('rect', 'cube', 200, 230, 60, 60, { fill: '#a5b4fc', stroke: '#3730a3', strokeWidth: 2, radius: 2, label: '{s} cm' }, { w: 's*28', h: 's*28' }),
        readout('saBox', 560, 70, 'Surface area', 'SA', 'cm²', 1, 200),
        readout('vBox', 560, 135, 'Volume', 'Vol', 'cm³', 1, 200),
        readout('rBox', 560, 200, 'Surface area ÷ volume', 'ratio', '', 2, 200),
        plane('rg', 560, 340, 300, 160, { xMin: 0, xMax: 10, yMin: 0, yMax: 7, f1: '6/x', fc1: '#4338ca', xLabel: 'Side (cm)', yLabel: 'SA : V' }),
        pt('now', 'rg', 's', 'ratio', { name: '' })
      ],
      controls: [slider('s')],
      settings: still
    })
  },
  {
    key: 'transpiration', subject: 'biology', title: 'Transpiration: water loss from leaves',
    description: 'A potometer measures water taken up by a shoot. Wind, heat and light speed it up; humid air slows it down.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0f9ff', grid: false, gridSize: 25 },
      variables: [V('temp', 'Temperature', 25, 5, 40, 1, '°C'), V('wind', 'Wind', 20, 0, 100, 1, '%'), V('hum', 'Humidity', 50, 10, 95, 1, '%'), V('light', 'Light', 70, 0, 100, 1, '%')],
      derived: [D('rate', 'Transpiration rate', '(temp*1.5 + wind*0.5)*(1 - hum/100)*(0.3 + light/140)', 'mm/min', 1), D('moved', 'Bubble moved', 'min(300, rate*t*0.8)', 'mm', 0)],
      objects: [
        O('plant', 'shoot', 160, 210, 140, 260, { flowers: false, roots: false, pot: false }, { health: '90' }),
        O('wind', 'breeze', 160, 120, 160, 60, { label: '' }, { speed: 'wind' }),
        O('rect', 'tube', 480, 330, 400, 12, { fill: 'rgba(147,197,253,0.6)', stroke: '#334155', strokeWidth: 1.5, radius: 6 }),
        O('ellipse', 'bubble', 290, 330, 16, 10, { fill: '#ffffff', stroke: '#334155', strokeWidth: 1.5 }, { x: '290 + moved*1.2' }),
        O('ruler', 'scale', 480, 360, 400, 28, { pxPerUnit: 12, unit: 'cm' }),
        readout('rBox', 600, 70, 'Transpiration rate', 'rate', 'mm/min', 1, 200),
        readout('mBox', 600, 135, 'Bubble moved', 'moved', 'mm', 0, 200)
      ],
      controls: [slider('temp'), slider('wind'), slider('hum'), slider('light'), button('reset', 'Start again')]
    })
  },
  {
    key: 'cell-structure', subject: 'biology', title: 'Animal and plant cells',
    description: 'Compare the parts of an animal cell and a plant cell. Plant cells have a cell wall, chloroplasts and a large vacuole.',
    build: () => doc({
      variables: [V('kind', 'Cell', 1, 1, 2, 1)],
      objects: [
        when(O('cell', 'animal', 300, 225, 420, 330, { kind: 'animal', labels: true }), 'kind == 1'),
        when(O('cell', 'plant', 300, 225, 420, 330, { kind: 'plant', labels: true }), 'kind == 2'),
        when(text('a', 660, 200, 240, 'Animal cell:\nnucleus, cytoplasm, cell membrane, mitochondria\nNo cell wall, no chloroplasts', 12, { align: 'left' }), 'kind == 1'),
        when(text('p', 660, 200, 240, 'Plant cell:\nall of the animal cell parts plus a cellulose cell wall, chloroplasts and a large permanent vacuole', 12, { align: 'left' }), 'kind == 2')
      ],
      controls: [select('kind', 'Cell', [['Animal cell', 1], ['Plant cell', 2]])],
      settings: still
    })
  },

  // ======================= AGRICULTURE =======================
  {
    key: 'fertiliser-yield', subject: 'agriculture', title: 'Fertiliser and crop yield',
    description: 'Each extra bag of fertiliser adds less to the yield (diminishing returns), and too much harms the crop. Find the most profitable amount.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f7fee7', grid: false, gridSize: 25 },
      variables: [V('N', 'Fertiliser', 100, 0, 300, 5, 'kg/ha'), V('price', 'Price of maize', 1000, 500, 2000, 50, 'UGX/kg'), V('cost', 'Cost of fertiliser', 3000, 1000, 6000, 100, 'UGX/kg')],
      derived: [
        D('yieldKg', 'Yield', '1500 + 3000*(1 - exp(-N/90)) - max(0, N - 200)*8', 'kg/ha', 0),
        D('profit', 'Profit from fertiliser', '(yieldKg - 1500)*price - N*cost', 'UGX/ha', 0)
      ],
      objects: [
        O('soil', 'soil', 200, 400, 400, 90, { layers: 2, names: 'Topsoil,Subsoil', showGrass: false, showLabels: false }),
        O('vegetation', 'maize', 200, 300, 380, 110, { kind: 'crops', sway: 20 }, { density: '30 + min(60, N/3)', health: 'N > 220 ? 50 : 60 + N/6' }),
        plane('yg', 590, 220, 360, 300, { xMin: 0, xMax: 300, yMin: 0, yMax: 5000, f1: '1500 + 3000*(1 - exp(-x/90)) - max(0, x - 200)*8', fc1: '#65a30d', xLabel: 'Fertiliser (kg/ha)', yLabel: 'Yield (kg/ha)' }),
        pt('now', 'yg', 'N', 'yieldKg', { guides: true, name: '' }),
        readout('yBox', 120, 50, 'Yield', 'yieldKg', 'kg/ha', 0, 170),
        readout('pBox', 320, 50, 'Extra profit', 'profit/1000', 'k UGX', 0, 190)
      ],
      controls: [slider('N'), slider('price'), slider('cost')],
      settings: still
    })
  },
  {
    key: 'soil-erosion', subject: 'agriculture', title: 'Soil erosion on a slope',
    description: 'Heavy rain on a steep, bare slope washes soil away. Plant cover and terraces protect the soil.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('rain', 'Rainfall', 60, 0, 100, 1, '%'), V('slope', 'Slope', 15, 2, 30, 1, '°'), V('cover', 'Plant cover', 30, 0, 100, 1, '%'), V('terr', 'Terraces', 0, 0, 1, 1)],
      derived: [D('loss', 'Soil lost', 'rain*sind(slope)*3*(1 - cover/110)*(terr ? 0.25 : 1)', 't/ha/yr', 1)],
      objects: [
        O('cloud', 'cloud', 300, 60, 200, 90, { range: 0 }, { darkness: 'rain*0.8' }),
        O('rain', 'r', 300, 150, 200, 110, {}, { intensity: 'rain' }),
        O('triangle', 'hill', 330, 330, 560, 200, { fill: '#a16207', stroke: '#713f12', strokeWidth: 2, apex: 100 }, { h: 'max(10, 560*tand(slope))', y: '440 - max(10, 560*tand(slope))/2' }),
        O('vegetation', 'veg', 330, 330, 520, 36, { kind: 'grass', sway: 20 }, { density: 'cover', rotation: '-slope', y: '440 - max(10, 560*tand(slope))/2 - 18*cosd(slope)', x: '330 - 18*sind(slope)', health: '80' }),
        O('arrow', 'runoff', 150, 425, 150, 20, { color: '#78350f', width: 4, flow: true, label: '' }, { width: '2 + loss/6', visible: 'loss > 3' }, { rotation: 180 }),
        when(text('runoffLbl', 150, 400, 170, 'Soil washed away', 12, { bold: true, color: '#78350f' }), 'loss > 3'),
        readout('lBox', 680, 60, 'Soil lost', 'loss', 't/ha/yr', 1, 190),
        text('n', 680, 140, 200, 'Control: cover crops, mulching, contour ploughing, terraces, grass strips', 11)
      ],
      controls: [slider('rain'), slider('slope'), slider('cover'), toggle('terr', 'Terraces')],
      settings: running
    })
  },
  {
    key: 'soil-profile', subject: 'agriculture', title: 'Soil profile',
    description: 'The layers (horizons) of a soil from the topsoil down to the bedrock. Change how many layers are shown.',
    build: () => doc({
      variables: [V('n', 'Layers', 4, 2, 5, 1)],
      objects: [
        O('soil', 'soil', 300, 240, 440, 380, { names: 'Topsoil (humus),Subsoil,Weathered rock,Bedrock,Parent rock', showGrass: true, showLabels: true }, { layers: 'n' }),
        text('n1', 640, 160, 240, 'Topsoil: dark, rich in humus and living things; most roots grow here', 12, { align: 'left' }),
        text('n2', 640, 240, 240, 'Subsoil: lighter, fewer nutrients, minerals washed down (leaching)', 12, { align: 'left' }),
        text('n3', 640, 320, 240, 'Weathered and bed rock: the parent material soil forms from', 12, { align: 'left' })
      ],
      controls: [slider('n')],
      settings: still
    })
  },
  {
    key: 'farm-break-even', subject: 'agriculture', title: 'Farm enterprise: break-even',
    description: 'A poultry project: fixed costs, the cost of each bird, and the selling price. How many birds must be sold to break even?',
    build: () => doc({
      variables: [V('FC', 'Fixed costs (house, equipment)', 2000, 500, 5000, 100, 'k UGX'), V('VC', 'Cost per bird (chick, feed, drugs)', 15, 5, 30, 1, 'k UGX'), V('P', 'Selling price per bird', 25, 10, 50, 1, 'k UGX'), V('q', 'Birds sold', 150, 0, 500, 5)],
      derived: [D('BE', 'Break-even number', 'P > VC ? FC/(P - VC) : 0', 'birds', 0), D('profit', 'Profit', 'q*P - (FC + q*VC)', 'k UGX', 0)],
      objects: [
        plane('be', 320, 230, 600, 400, { xMin: 0, xMax: 500, yMin: 0, yMax: 15000, f1: 'FC + VC*x', fc1: '#dc2626', fl1: 'Total cost', f2: 'P*x', fc2: '#16a34a', fl2: 'Revenue', xLabel: 'Birds sold', yLabel: 'k UGX' }),
        when(pt('BEP', 'be', 'BE', 'P*BE', { name: 'Break-even', color: '#0f172a', guides: true }), 'P > VC'),
        pt('now', 'be', 'q', 'P*q', { name: '', color: '#2563eb' }),
        readout('beBox', 700, 70, 'Break-even', 'BE', 'birds', 0, 170),
        readout('pBox', 700, 135, 'Profit at this number', 'profit', 'k UGX', 0, 170)
      ],
      controls: [slider('FC'), slider('VC'), slider('P'), slider('q')],
      settings: still
    })
  },

  // ======================= MATHEMATICS =======================
  {
    key: 'pythagoras', subject: 'mathematics', title: "Pythagoras' theorem",
    description: 'Change the two shorter sides of a right-angled triangle. The squares on them always add up to the square on the hypotenuse.',
    build: () => doc({
      variables: [V('a', 'Side a (across)', 4, 1, 8, 0.5), V('b', 'Side b (up)', 3, 1, 6, 0.5)],
      derived: [D('c', 'Hypotenuse c = √(a² + b²)', 'sqrt(a^2 + b^2)', '', 2)],
      objects: [
        plane('pl', 280, 225, 520, 420, { xMin: -1, xMax: 10, yMin: -1, yMax: 8, grid: true, numbers: true }),
        pt('A', 'pl', '0', '0', { name: 'A', color: '#0f172a' }),
        pt('B', 'pl', 'a', '0', { name: 'B', color: '#0f172a' }),
        pt('C', 'pl', 'a', 'b', { name: 'C', color: '#0f172a' }),
        seg('ab', 'A', 'B', '#2563eb', { width: 3 }), seg('bc', 'B', 'C', '#dc2626', { width: 3 }), seg('ca', 'C', 'A', '#7c3aed', { width: 3 }),
        text('sq', 670, 70, 240, 'a² + b² = c²', 20, { bold: true }),
        text('nums', 670, 130, 240, '{a}² + {b}² = {a^2 + b^2}', 16),
        readout('cBox', 670, 200, 'Hypotenuse c', 'c', '', 3, 200),
        text('tr', 670, 280, 240, 'Try 3, 4 (c = 5) and 6, 8 (c = 10)', 12)
      ],
      controls: [slider('a'), slider('b')],
      settings: still
    })
  },
  {
    key: 'polygon-angles', subject: 'mathematics', title: 'Angles in polygons',
    description: 'Add sides to a regular polygon. The interior angles add up to (n - 2) × 180°; the exterior angles always add up to 360°.',
    build: () => doc({
      variables: [V('n', 'Number of sides', 5, 3, 12, 1)],
      derived: [D('sum', 'Sum of interior angles', '(n - 2)*180', '°', 0), D('each', 'Each interior angle', '(n - 2)*180/n', '°', 1), D('ext', 'Each exterior angle', '360/n', '°', 1)],
      objects: [
        O('polygon', 'shape', 260, 225, 320, 320, { fill: '#bbf7d0', stroke: '#15803d', strokeWidth: 3 }, { sides: 'n' }),
        readout('sBox', 620, 80, 'Sum of interior angles', 'sum', '°', 0, 230),
        readout('eBox', 620, 145, 'Each interior angle', 'each', '°', 1, 230),
        readout('xBox', 620, 210, 'Each exterior angle', 'ext', '°', 1, 230),
        text('f', 620, 290, 260, 'Sum = (n - 2) × 180°\nExterior angles always total 360°', 13, { bold: true })
      ],
      controls: [slider('n')],
      settings: still
    })
  },
  {
    key: 'circle-measures', subject: 'mathematics', title: 'Circle: circumference, area, arc and sector',
    description: 'Change the radius and the angle of a sector. Circumference 2πr, area πr², arc length and sector area.',
    build: () => doc({
      variables: [V('r', 'Radius', 4, 1, 6, 0.1, 'cm'), V('th', 'Angle of the sector', 90, 10, 360, 5, '°')],
      derived: [D('C', 'Circumference 2πr', '2*pi*r', 'cm'), D('A', 'Area πr²', 'pi*r^2', 'cm²'), D('arc', 'Arc length', 'th/360*2*pi*r', 'cm'), D('sec', 'Sector area', 'th/360*pi*r^2', 'cm²')],
      objects: [
        plane('pl', 240, 225, 420, 420, { xMin: -7, xMax: 7, yMin: -7, yMax: 7, grid: true, numbers: false, xLabel: '', yLabel: '' }),
        O('mcircle', 'circle', 0, 0, 20, 20, { plane: 'pl', cx: 0, cy: 0, showRadius: false }, { r: 'r' }),
        pt('O', 'pl', '0', '0', { name: 'O', color: '#0f172a', size: 4 }),
        pt('P', 'pl', 'r', '0', { name: '', color: '#2563eb', size: 4 }),
        pt('Q', 'pl', 'r*cosd(th)', 'r*sind(th)', { name: '', color: '#2563eb', size: 4 }),
        seg('OP', 'O', 'P', '#2563eb', { width: 2.5 }), seg('OQ', 'O', 'Q', '#2563eb', { width: 2.5 }),
        readout('cBox', 610, 50, 'Circumference', 'C', 'cm', 2, 200),
        readout('aBox', 610, 115, 'Area', 'A', 'cm²', 2, 200),
        readout('arcBox', 610, 180, 'Arc length (θ/360 × 2πr)', 'arc', 'cm', 2, 200),
        readout('secBox', 610, 245, 'Sector area (θ/360 × πr²)', 'sec', 'cm²', 2, 200)
      ],
      controls: [slider('r'), slider('th')],
      settings: still
    })
  },
  {
    key: 'transformations', subject: 'mathematics', title: 'Transformations: translation, reflection, rotation, enlargement',
    description: 'Move a triangle with each transformation and see where its image goes. Change the vector, the angle or the scale factor.',
    build: () => doc({
      variables: [V('kind', 'Transformation', 1, 1, 4, 1), V('dx', 'Move across', 3, -6, 6, 1), V('dy', 'Move up', 2, -6, 6, 1), V('ang', 'Rotation (about the origin)', 90, -180, 180, 15, '°'), V('k', 'Scale factor (from the origin)', 2, -2, 3, 0.5)],
      derived: [
        D('ax', "A' x", 'kind == 1 ? 1 + dx : kind == 2 ? -1 : kind == 3 ? 1*cosd(ang) - 1*sind(ang) : k*1'),
        D('ay', "A' y", 'kind == 1 ? 1 + dy : kind == 2 ? 1 : kind == 3 ? 1*sind(ang) + 1*cosd(ang) : k*1'),
        D('bx', "B' x", 'kind == 1 ? 4 + dx : kind == 2 ? -4 : kind == 3 ? 4*cosd(ang) - 1*sind(ang) : k*4'),
        D('by', "B' y", 'kind == 1 ? 1 + dy : kind == 2 ? 1 : kind == 3 ? 4*sind(ang) + 1*cosd(ang) : k*1'),
        D('cx', "C' x", 'kind == 1 ? 1 + dx : kind == 2 ? -1 : kind == 3 ? 1*cosd(ang) - 3*sind(ang) : k*1'),
        D('cy', "C' y", 'kind == 1 ? 3 + dy : kind == 2 ? 3 : kind == 3 ? 1*sind(ang) + 3*cosd(ang) : k*3')
      ],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -10, xMax: 10, yMin: -8, yMax: 8 }),
        pt('A', 'pl', '1', '1', { name: 'A', color: '#2563eb', size: 4 }), pt('B', 'pl', '4', '1', { name: 'B', color: '#2563eb', size: 4 }), pt('C', 'pl', '1', '3', { name: 'C', color: '#2563eb', size: 4 }),
        seg('ab', 'A', 'B', '#2563eb', { width: 2.5 }), seg('bc', 'B', 'C', '#2563eb', { width: 2.5 }), seg('ca', 'C', 'A', '#2563eb', { width: 2.5 }),
        pt('A2', 'pl', 'ax', 'ay', { name: "A'", color: '#dc2626', size: 4 }), pt('B2', 'pl', 'bx', 'by', { name: "B'", color: '#dc2626', size: 4 }), pt('C2', 'pl', 'cx', 'cy', { name: "C'", color: '#dc2626', size: 4 }),
        seg('ab2', 'A2', 'B2', '#dc2626', { width: 2.5 }), seg('bc2', 'B2', 'C2', '#dc2626', { width: 2.5 }), seg('ca2', 'C2', 'A2', '#dc2626', { width: 2.5 }),
        when(text('t1', 690, 60, 200, 'Translation by the vector ({dx}, {dy})', 13, { bold: true }), 'kind == 1'),
        when(text('t2', 690, 60, 200, 'Reflection in the y-axis', 13, { bold: true }), 'kind == 2'),
        when(text('t3', 690, 60, 200, 'Rotation of {ang}° about the origin', 13, { bold: true }), 'kind == 3'),
        when(text('t4', 690, 60, 200, 'Enlargement, scale factor {k}, centre the origin', 13, { bold: true }), 'kind == 4'),
        text('key', 690, 140, 200, 'Blue: the object ABC\nRed: the image A\'B\'C\'', 12)
      ],
      controls: [select('kind', 'Transformation', [['Translation', 1], ['Reflection (y-axis)', 2], ['Rotation', 3], ['Enlargement', 4]]), slider('dx'), slider('dy'), slider('ang'), slider('k')],
      settings: still
    })
  },
  {
    key: 'tangent-gradient', subject: 'mathematics', title: 'Gradient of a curve: the tangent',
    description: 'Slide a point along y = x². The tangent there has gradient 2x: the idea behind differentiation.',
    build: () => doc({
      variables: [V('x0', 'x at the point', 1, -4, 4, 0.1)],
      derived: [D('m', 'Gradient of the tangent dy/dx = 2x', '2*x0', '', 2), D('y0', 'y at the point', 'x0^2', '', 2)],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -5, xMax: 5, yMin: -3, yMax: 17, f1: 'x^2', fc1: '#2563eb', fl1: 'y = x²' }),
        O('mline', 'tangent', 0, 0, 14, 14, { plane: 'pl', color: '#dc2626', showEquation: true, showIntercepts: false }, { m: 'm', c: '-x0^2' }),
        pt('P', 'pl', 'x0', 'y0', { name: 'P', showCoords: true, guides: true }),
        readout('mBox', 690, 80, 'Gradient at P', 'm', '', 2, 180),
        text('f', 690, 150, 200, 'For y = x², dy/dx = 2x', 15, { bold: true }),
        text('tip', 690, 210, 200, 'Where is the gradient 0? Where is it negative?', 12)
      ],
      controls: [slider('x0')],
      settings: still
    })
  },
  {
    key: 'area-under-curve', subject: 'mathematics', title: 'Area under a curve (integration)',
    description: 'Shade the area under a curve between two values of x and read it off: the definite integral.',
    build: () => doc({
      variables: [V('a', 'From x =', 0, -3, 3, 0.1), V('b', 'To x =', 2, -3, 4, 0.1), V('kind', 'Curve', 1, 1, 3, 1)],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -4, xMax: 5, yMin: -2, yMax: 10 }),
        when(O('curve', 'c1', 0, 0, 14, 14, { plane: 'pl', f: 'x^2', limit: true, shade: true, color: '#0891b2', name: 'y = x²' }, { from: 'a', to: 'b' }), 'kind == 1'),
        when(O('curve', 'c2', 0, 0, 14, 14, { plane: 'pl', f: '2*x + 3', limit: true, shade: true, color: '#7c3aed', name: 'y = 2x + 3' }, { from: 'a', to: 'b' }), 'kind == 2'),
        when(O('curve', 'c3', 0, 0, 14, 14, { plane: 'pl', f: '4*sin(x) + 4', limit: true, shade: true, color: '#16a34a', name: 'y = 4 sin x + 4' }, { from: 'a', to: 'b' }), 'kind == 3'),
        readout('aBox', 690, 80, 'Area (definite integral)', 'kind == 1 ? c1.area : kind == 2 ? c2.area : c3.area', 'units²', 3, 190),
        when(text('ex', 690, 150, 190, 'Exact: (b³ - a³)/3 = {(b^3 - a^3)/3}', 12), 'kind == 1')
      ],
      controls: [select('kind', 'Curve', [['y = x²', 1], ['y = 2x + 3', 2], ['y = 4 sin x + 4', 3]]), slider('a'), slider('b')],
      settings: still
    })
  },
  {
    key: 'vectors-addition', subject: 'mathematics', title: 'Adding vectors',
    description: 'Two vectors a and b, joined end to start, add up to the resultant a + b. See its size and direction.',
    build: () => doc({
      variables: [V('ax', 'a across', 3, -6, 6, 0.5), V('ay', 'a up', 1, -6, 6, 0.5), V('bx', 'b across', 1, -6, 6, 0.5), V('by', 'b up', 4, -6, 6, 0.5)],
      derived: [D('rx', 'a + b across', 'ax + bx'), D('ry', 'a + b up', 'ay + by'), D('mag', 'Size |a + b|', 'hypot(rx, ry)'), D('dir', 'Direction', 'atan2d(ry, rx)', '°', 1)],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -10, xMax: 10, yMin: -8, yMax: 8 }),
        pt('O', 'pl', '0', '0', { name: 'O', color: '#0f172a', size: 3 }),
        pt('A', 'pl', 'ax', 'ay', { name: '', color: '#2563eb', size: 3 }),
        pt('R', 'pl', 'rx', 'ry', { name: '', color: '#dc2626', size: 3 }),
        seg('va', 'O', 'A', '#2563eb', { width: 3, arrowEnd: true }),
        seg('vb', 'A', 'R', '#16a34a', { width: 3, arrowEnd: true }),
        seg('vr', 'O', 'R', '#dc2626', { width: 3, arrowEnd: true, dashed: true }),
        text('col', 690, 70, 200, 'a = ({ax}, {ay})\nb = ({bx}, {by})\na + b = ({rx}, {ry})', 14, { bold: true }),
        readout('mBox', 690, 160, 'Size of a + b', 'mag', '', 2, 180),
        readout('dBox', 690, 225, 'Direction from the x axis', 'dir', '°', 1, 180)
      ],
      controls: [slider('ax'), slider('ay'), slider('bx'), slider('by')],
      settings: still
    })
  },
  {
    key: 'simple-compound-interest', subject: 'mathematics', title: 'Simple and compound interest',
    description: 'Save money at a rate of interest. Compare simple interest (a straight line) with compound interest (a curve that grows faster).',
    build: () => doc({
      variables: [V('P', 'Amount saved', 1000, 100, 5000, 100, 'k UGX'), V('r', 'Rate of interest', 10, 1, 25, 0.5, '% a year'), V('n', 'Years', 5, 0, 20, 1)],
      derived: [D('S', 'With simple interest', 'P*(1 + r*n/100)', 'k UGX', 0), D('Cp', 'With compound interest', 'P*(1 + r/100)^n', 'k UGX', 0)],
      objects: [
        plane('pl', 300, 230, 560, 400, { xMin: 0, xMax: 20, yMin: 0, yMax: 20000, f1: 'P*(1 + r*x/100)', fc1: '#2563eb', fl1: 'Simple', f2: 'P*(1 + r/100)^x', fc2: '#dc2626', fl2: 'Compound', xLabel: 'Years', yLabel: 'k UGX' }),
        pt('s', 'pl', 'n', 'S', { name: '', color: '#2563eb' }),
        pt('c', 'pl', 'n', 'Cp', { name: '', color: '#dc2626', guides: true }),
        readout('sBox', 690, 80, 'Simple: P(1 + rn/100)', 'S', 'k UGX', 0, 190),
        readout('cBox', 690, 145, 'Compound: P(1 + r/100)ⁿ', 'Cp', 'k UGX', 0, 190),
        readout('dBox', 690, 210, 'Extra from compounding', 'Cp - S', 'k UGX', 0, 190)
      ],
      controls: [slider('P'), slider('r'), slider('n')],
      settings: still
    })
  },
  {
    key: 'cubic-graphs', subject: 'mathematics', title: 'Cubic graphs and their roots',
    description: 'y = (x - p)(x - q)(x - r): move the three roots and see where the curve crosses the x axis and turns.',
    build: () => doc({
      variables: [V('p', 'Root p', -2, -5, 5, 0.5), V('q', 'Root q', 1, -5, 5, 0.5), V('r', 'Root r', 3, -5, 5, 0.5), V('a', 'Stretch a', 0.5, -2, 2, 0.1)],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -6, xMax: 6, yMin: -12, yMax: 12, f1: 'a*(x - p)*(x - q)*(x - r)', fc1: '#7c3aed', fl1: '' }),
        pt('P', 'pl', 'p', '0', { name: '', color: '#16a34a', size: 5 }), pt('Q', 'pl', 'q', '0', { name: '', color: '#16a34a', size: 5 }), pt('R', 'pl', 'r', '0', { name: '', color: '#16a34a', size: 5 }),
        text('eq', 690, 60, 200, 'y = a(x - p)(x - q)(x - r)', 14, { bold: true }),
        text('rts', 690, 95, 200, 'Roots: x = {p}, {q}, {r}', 13),
        readout('yBox', 690, 140, 'Crosses the y axis at', '-a*p*q*r', '', 2, 180),
        text('n', 690, 210, 190, 'a > 0: rises to the right\na < 0: falls to the right', 12)
      ],
      controls: [slider('p'), slider('q'), slider('r'), slider('a')],
      settings: still
    })
  },
  {
    key: 'exponential-log', subject: 'mathematics', title: 'Exponential and logarithm graphs',
    description: 'y = aˣ and its inverse y = logₐ x are reflections of each other in the line y = x.',
    build: () => doc({
      variables: [V('a', 'Base a', 2, 1.2, 5, 0.1)],
      objects: [
        plane('pl', 300, 225, 560, 420, { xMin: -5, xMax: 8, yMin: -5, yMax: 8, f1: 'pow(a, x)', fc1: '#dc2626', fl1: 'y = aˣ', f2: 'x > 0 ? ln(x)/ln(a) : 0/0', fc2: '#2563eb', fl2: 'y = logₐ x', f3: 'x', fc3: '#94a3b8', fl3: 'y = x' }),
        text('n', 690, 80, 200, 'aˣ always passes (0, 1)\nlogₐ x always passes (1, 0)', 13, { bold: true }),
        readout('two', 690, 160, 'a² =', 'a^2', '', 2, 160)
      ],
      controls: [slider('a')],
      settings: still
    })
  },
  {
    key: 'triangle-angle-sum', subject: 'mathematics', title: 'Angles in a triangle',
    description: 'Change the shape of a triangle. Its three angles always add up to 180°.',
    build: () => doc({
      variables: [V('apex', 'Top corner across', 50, 0, 100, 1, '%'), V('h', 'Height', 220, 60, 320, 5)],
      objects: [
        O('triangle', 'tri', 280, 240, 380, 220, { fill: '#c7d2fe', stroke: '#4338ca', strokeWidth: 3, showAngles: true }, { apex: 'apex', h: 'h' }),
        readout('aBox', 650, 70, 'Angle A', 'tri.angleA', '°', 1, 170),
        readout('bBox', 650, 135, 'Angle B', 'tri.angleB', '°', 1, 170),
        readout('cBox', 650, 200, 'Angle C', 'tri.angleC', '°', 1, 170),
        readout('sBox', 650, 265, 'A + B + C', 'tri.angleA + tri.angleB + tri.angleC', '°', 1, 170)
      ],
      controls: [slider('apex'), slider('h')],
      settings: still
    })
  },

  // ======================= GEOGRAPHY =======================
  {
    key: 'contour-relief', subject: 'geography', title: 'Contours and relief',
    description: 'Contour lines join places of the same height. Close lines mean a steep slope; far apart, a gentle one.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#fefce8', grid: false, gridSize: 25 },
      variables: [V('count', 'Contour lines', 6, 3, 12, 1), V('interval', 'Vertical interval', 100, 20, 200, 10, 'm'), V('steep', 'Steepness', 40, 0, 100, 1, '%'), V('base', 'Lowest contour', 200, 0, 1000, 50, 'm')],
      objects: [
        O('contours', 'map', 300, 225, 520, 400, { shade: true, labels: true, wobble: 14 }, { count: 'count', interval: 'interval', steep: 'steep', base: 'base' }),
        readout('sBox', 670, 80, 'Height of the top', 'map.summit', 'm', 0, 190),
        text('n', 670, 170, 220, 'Close together: steep\nFar apart: gentle\nThe numbers give the height above sea level', 12, { align: 'left' })
      ],
      controls: [slider('count'), slider('interval'), slider('steep'), slider('base')],
      settings: still
    })
  },
  {
    key: 'land-sea-breeze', subject: 'geography', title: 'Land and sea breezes',
    description: 'By day the land heats faster and the breeze blows from the sea; at night the land cools faster and it blows from the land.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('day', 'Daytime', 1, 0, 1, 1), V('sun', 'Strength of the sun', 70, 10, 100, 1, '%')],
      derived: [D('landT', 'Land temperature', 'day ? 22 + sun*0.12 : 16', '°C', 0), D('seaT', 'Sea temperature', 'day ? 22 : 20', '°C', 0)],
      objects: [
        when(O('sun', 'sunOb', 120, 70, 100, 100, { spin: true }, { intensity: 'sun' }), 'day'),
        when(O('ellipse', 'moon', 120, 70, 60, 60, { fill: '#e2e8f0', stroke: '#94a3b8' }), 'not day'),
        O('lake', 'sea', 200, 400, 400, 100, { label: 'Sea', waves: true }),
        O('rect', 'land', 600, 400, 400, 100, { fill: '#a3e635', stroke: '#4d7c0f', radius: 0 }),
        O('vegetation', 'trees', 640, 330, 300, 60, { kind: 'forest', density: 50, sway: 20 }),
        when(O('arrow', 'seaBreeze', 400, 300, 220, 26, { color: '#0369a1', width: 4, flow: true, label: 'Sea breeze' }), 'day'),
        when(O('arrow', 'landBreeze', 400, 300, 220, 26, { color: '#0369a1', width: 4, flow: true, label: 'Land breeze' }, {}, { rotation: 180 }), 'not day'),
        O('arrow', 'upper', 400, 130, 220, 20, { color: '#94a3b8', width: 3, flow: true, dashed: true }, { rotation: 'day ? 180 : 0' }),
        readout('lBox', 640, 60, 'Land', 'landT', '°C', 0, 130),
        readout('sBox', 470, 60, 'Sea', 'seaT', '°C', 0, 130),
        text('n', 400, 200, 360, 'Warm air rises over the warmer surface; cooler air moves in to replace it', 12)
      ],
      controls: [toggle('day', 'Daytime'), slider('sun')],
      settings: running
    })
  },
  {
    key: 'weather-station', subject: 'geography', title: 'A weather station',
    description: 'Read the instruments: thermometer, rain gauge and wind. The weather symbol changes with the readings.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0f9ff', grid: false, gridSize: 25 },
      variables: [V('temp', 'Temperature', 26, 5, 40, 1, '°C'), V('rain', 'Rainfall today', 10, 0, 100, 1, 'mm'), V('wind', 'Wind speed', 15, 0, 80, 1, 'km/h'), V('cloud', 'Cloud cover', 4, 0, 8, 1, 'oktas')],
      objects: [
        O('thermometer', 'thermo', 100, 240, 44, 260, { min: 0, max: 45, unit: '°C', formula: 'temp' }),
        O('raingauge', 'gauge', 220, 270, 60, 200, { max: 100, formula: 'rain' }),
        O('wind', 'windsock', 380, 150, 180, 70, { label: 'Wind' }, { speed: 'wind' }),
        text('wv', 380, 200, 160, '{wind} km/h', 13, { bold: true }),
        O('cloud', 'clouds', 380, 300, 180, 90, { range: 40 }, { darkness: 'cloud*10', drift: 'wind*0.3' }),
        when(O('weather', 'sunny', 640, 120, 90, 90, { kind: 'sunny', showName: true }), 'cloud <= 2 and rain < 1'),
        when(O('weather', 'cloudy', 640, 120, 90, 90, { kind: 'cloudy', showName: true }), 'cloud > 2 and rain < 1'),
        when(O('weather', 'rainy', 640, 120, 90, 90, { kind: 'rain', showName: true }), 'rain >= 1 and rain < 50'),
        when(O('weather', 'storm', 640, 120, 90, 90, { kind: 'storm', showName: true }), 'rain >= 50'),
        text('n', 640, 260, 240, 'Stevenson screen: thermometers in the shade, 1.2 m above the ground', 11)
      ],
      controls: [slider('temp'), slider('rain'), slider('wind'), slider('cloud')],
      settings: running
    })
  },
  {
    key: 'longitude-time', subject: 'geography', title: 'Longitude and time',
    description: 'The Earth turns 15° every hour. Find the local time anywhere from its longitude and the time at Greenwich.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('gmt', 'Time at Greenwich (0°)', 12, 0, 23, 1, 'h'), V('lon', 'Longitude of the place', 32.5, -180, 180, 0.5, '°')],
      derived: [D('local', 'Local sun time', 'mod(gmt + lon/15, 24)', 'h', 2), D('hh', 'Hours', 'floor(local)', '', 0), D('mm', 'Minutes', 'round((local - floor(local))*60)', '', 0)],
      objects: [
        O('rect', 'world', 400, 170, 720, 200, { fill: '#bae6fd', stroke: '#0369a1', radius: 6 }),
        O('rect', 'prime', 400, 170, 2, 200, { fill: '#0f172a', strokeWidth: 0, radius: 0, label: '' }),
        text('gw', 400, 285, 140, '0° Greenwich', 11, { bold: true }),
        O('ellipse', 'place', 400, 170, 16, 16, { fill: '#dc2626', stroke: '#7f1d1d' }, { x: '400 + lon*2' }),
        text('east', 700, 285, 120, '180° E', 11), text('west', 100, 285, 120, '180° W', 11),
        readout('lBox', 250, 360, 'Local time', 'hh + mm/100', 'h', 2, 200),
        readout('gBox', 550, 360, 'Hours ahead of Greenwich', 'lon/15', 'h', 2, 200),
        text('n', 400, 425, 640, '15° = 1 hour · 1° = 4 minutes · East is ahead, west is behind (Kampala ≈ 32.5° E)', 12)
      ],
      controls: [slider('gmt'), slider('lon')],
      settings: still
    })
  },
  {
    key: 'population-change', subject: 'geography', title: 'Population change: birth and death rates',
    description: 'Natural increase = birth rate - death rate. See how fast a population grows and its doubling time.',
    build: () => doc({
      variables: [V('br', 'Birth rate', 40, 5, 50, 1, 'per 1000'), V('dr', 'Death rate', 12, 2, 40, 1, 'per 1000'), V('P0', 'Population now', 45, 1, 100, 1, 'million')],
      derived: [D('ni', 'Natural increase', '(br - dr)/10', '%', 1), D('Pt', 'Population after the years run', 'P0*exp((br - dr)/1000*t)', 'million', 1), D('dbl', 'Doubling time (70 ÷ %)', 'br > dr ? 70/((br - dr)/10) : 0', 'years', 0)],
      objects: [
        graph('pg', 330, 240, 600, 360, 'Population against years', 'Pt', 'population', 'Million people', { c1: '#7c3aed', xLabel: 'Years' }),
        readout('nBox', 710, 70, 'Natural increase', 'ni', '%', 1, 150),
        readout('dBox', 710, 135, 'Doubling time', 'dbl', 'years', 0, 150),
        readout('pBox', 710, 200, 'Population', 'Pt', 'million', 1, 150)
      ],
      controls: [slider('br'), slider('dr'), slider('P0'), button('reset', 'Start again')],
      settings: { autoplay: false, speed: 4, showTime: true, showToolbar: true },
      rules: [rule('t > 50', 'pause')]
    })
  },

  // ======================= ECONOMICS / ENTREPRENEURSHIP =======================
  {
    key: 'price-elasticity', subject: 'economics', title: 'Price elasticity of demand',
    description: 'Change the price and the steepness of the demand curve. Elastic demand: revenue falls when price rises; inelastic: it rises.',
    build: () => doc({
      variables: [V('a', 'Highest price on the curve', 16, 8, 20, 0.5), V('b', 'Steepness', 1, 0.3, 3, 0.1), V('P', 'Price', 8, 1, 15, 0.5)],
      derived: [D('Q', 'Quantity demanded', 'max(0, (a - P)/b)', '', 2), D('PED', 'Price elasticity', 'Q > 0 ? (1/b)*P/Q : 0', '', 2), D('TR', 'Total revenue P × Q', 'P*Q', '', 1)],
      objects: [
        plane('market', 300, 225, 540, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 20, xLabel: 'Quantity', yLabel: 'Price' }),
        O('demand', 'D', 0, 0, 14, 14, { plane: 'market', name: 'D', color: '#2563eb' }, { intercept: 'a', slope: 'b' }),
        pt('now', 'market', 'Q', 'P', { name: '', guides: true }),
        readout('eBox', 680, 60, 'Elasticity (|PED|)', 'PED', '', 2, 190),
        readout('rBox', 680, 125, 'Total revenue', 'TR', '', 1, 190),
        when(text('el', 680, 190, 210, 'Elastic (> 1): cut the price to raise revenue', 12, { bold: true, color: '#15803d' }), 'PED > 1'),
        when(text('in', 680, 190, 210, 'Inelastic (< 1): raise the price to raise revenue', 12, { bold: true, color: '#b45309' }), 'PED < 1'),
        when(text('un', 680, 190, 210, 'Unit elastic: revenue is at its highest', 12, { bold: true }), 'abs(PED - 1) < 0.02')
      ],
      controls: [slider('P'), slider('a'), slider('b')],
      settings: still
    })
  },
  {
    key: 'break-even', subject: 'economics', title: 'Break-even analysis',
    description: 'A business with fixed and variable costs. Where total revenue meets total cost is the break-even point; beyond it is profit.',
    build: () => doc({
      variables: [V('FC', 'Fixed costs', 300, 50, 800, 10, 'k UGX'), V('AVC', 'Variable cost per item', 4, 1, 15, 0.5, 'k UGX'), V('P', 'Selling price', 10, 2, 25, 0.5, 'k UGX'), V('q', 'Items sold', 60, 0, 200, 1)],
      derived: [D('BE', 'Break-even output', 'P > AVC ? FC/(P - AVC) : 0', 'items', 0), D('profit', 'Profit', 'P*q - FC - AVC*q', 'k UGX', 0), D('mos', 'Margin of safety', 'max(0, q - BE)', 'items', 0)],
      objects: [
        plane('pl', 300, 230, 560, 400, { xMin: 0, xMax: 200, yMin: 0, yMax: 3000, f1: 'FC + AVC*x', fc1: '#dc2626', fl1: 'Total cost', f2: 'P*x', fc2: '#16a34a', fl2: 'Revenue', f3: 'FC', fc3: '#94a3b8', fl3: 'Fixed cost', xLabel: 'Output', yLabel: 'k UGX' }),
        when(pt('BEP', 'pl', 'BE', 'P*BE', { name: 'Break-even', color: '#0f172a', guides: true }), 'P > AVC'),
        pt('now', 'pl', 'q', 'P*q', { name: '', color: '#2563eb' }),
        readout('beBox', 690, 60, 'Break-even', 'BE', 'items', 0, 190),
        readout('pBox', 690, 125, 'Profit (loss if negative)', 'profit', 'k UGX', 0, 190),
        readout('mBox', 690, 190, 'Margin of safety', 'mos', 'items', 0, 190),
        text('f', 690, 260, 200, 'Break-even = fixed costs ÷ (price - variable cost per item)', 11, { bold: true })
      ],
      controls: [slider('FC'), slider('AVC'), slider('P'), slider('q')],
      settings: still
    })
  },
  {
    key: 'indirect-tax', subject: 'economics', title: 'Effect of an indirect tax',
    description: 'A tax on each item shifts the supply curve up. Price rises, quantity falls; buyers and sellers share the tax.',
    build: () => doc({
      variables: [V('tax', 'Tax per item', 2, 0, 6, 0.5)],
      derived: [D('P0', 'Price before tax', '(16 + 2)/2', '', 2), D('Q0', 'Quantity before tax', '16 - P0', '', 2), D('P1', 'Price after tax', '(16 + 2 + tax)/2', '', 2), D('Q1', 'Quantity after tax', '16 - P1', '', 2), D('rev', 'Tax revenue', 'tax*Q1', '', 1)],
      objects: [
        plane('market', 300, 225, 540, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 20, xLabel: 'Quantity', yLabel: 'Price', f1: '16 - x', fc1: '#2563eb', fl1: 'D', f2: '2 + x', fc2: '#dc2626', fl2: 'S', f3: '2 + tax + x', fc3: '#f97316', fl3: 'S + tax' }),
        pt('E0', 'market', 'Q0', 'P0', { name: 'before', color: '#64748b', guides: true }),
        pt('E1', 'market', 'Q1', 'P1', { name: 'after', color: '#0f172a', guides: true }),
        readout('pBox', 680, 60, 'Price rises by', 'P1 - P0', '', 2, 190),
        readout('qBox', 680, 125, 'Quantity falls by', 'Q0 - Q1', '', 2, 190),
        readout('rBox', 680, 190, 'Government tax revenue', 'rev', '', 1, 190),
        readout('bBox', 680, 255, 'Share paid by buyers', 'tax > 0 ? (P1 - P0)/tax*100 : 0', '%', 0, 190)
      ],
      controls: [slider('tax')],
      settings: still
    })
  },
  {
    key: 'cost-curves', subject: 'economics', title: 'Short-run cost curves',
    description: 'Average cost and marginal cost of a firm. Marginal cost cuts average cost at its lowest point (the most efficient output).',
    build: () => doc({
      variables: [V('FC', 'Fixed cost', 100, 20, 300, 10), V('q', 'Output', 8, 1, 20, 0.5)],
      derived: [D('TC', 'Total cost', 'FC + 10*q - 0.9*q^2 + 0.06*q^3', '', 1), D('AC', 'Average cost', 'TC/q', '', 2), D('MC', 'Marginal cost', '10 - 1.8*q + 0.18*q^2', '', 2)],
      objects: [
        plane('pl', 300, 225, 560, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 60, f1: '(FC + 10*x - 0.9*x^2 + 0.06*x^3)/x', fc1: '#2563eb', fl1: 'AC', f2: '10 - 1.8*x + 0.18*x^2', fc2: '#dc2626', fl2: 'MC', f3: '(10*x - 0.9*x^2 + 0.06*x^3)/x', fc3: '#16a34a', fl3: 'AVC', xLabel: 'Output', yLabel: 'Cost per unit' }),
        pt('a', 'pl', 'q', 'AC', { name: '', color: '#2563eb', guides: true }),
        pt('m', 'pl', 'q', 'MC', { name: '', color: '#dc2626' }),
        readout('acBox', 690, 70, 'Average cost', 'AC', '', 2, 180),
        readout('mcBox', 690, 135, 'Marginal cost', 'MC', '', 2, 180),
        readout('tcBox', 690, 200, 'Total cost', 'TC', '', 1, 180)
      ],
      controls: [slider('q'), slider('FC')],
      settings: still
    })
  },
  {
    key: 'inflation-money', subject: 'economics', title: 'Inflation and the value of money',
    description: 'Prices rise every year by the inflation rate. See what the same money can buy after some years.',
    build: () => doc({
      variables: [V('rate', 'Inflation rate', 6, 0, 30, 0.5, '% a year'), V('money', 'Money kept', 100, 10, 1000, 10, 'k UGX')],
      derived: [D('price', 'Price index (year 0 = 100)', '100*(1 + rate/100)^t', '', 1), D('real', 'What the money is worth (year 0 prices)', 'money*100/price', 'k UGX', 1)],
      objects: [
        graph('g', 330, 240, 600, 360, 'Over the years', 'price', 'price index', 'Index', { c1: '#dc2626', y2: 'real', n2: 'real value of the money', c2: '#2563eb', xLabel: 'Years' }),
        readout('pBox', 710, 70, 'Price index', 'price', '', 0, 160),
        readout('rBox', 710, 135, 'Real value of the money', 'real', 'k UGX', 1, 160),
        readout('yBox', 710, 200, 'Years', 't', '', 0, 160)
      ],
      controls: [slider('rate'), slider('money'), button('reset', 'Start again')],
      settings: { autoplay: false, speed: 2, showTime: false, showToolbar: true },
      rules: [rule('t > 20', 'pause')]
    })
  },

  // ======================= ICT =======================
  {
    key: 'binary-numbers', subject: 'ict', title: 'Binary numbers',
    description: 'Switch the 8 bits of a byte on and off. See the number in denary (base 10) and in hexadecimal.',
    build: () => {
      const bits = [7, 6, 5, 4, 3, 2, 1, 0]
      const objects: SimObject[] = []
      bits.forEach((b, i) => {
        const x = 110 + i * 80
        objects.push(
          when(O('rect', `on${b}`, x, 170, 64, 64, { fill: '#2563eb', stroke: '#1e3a8a', radius: 8, label: '1' }), `b${b}`),
          when(O('rect', `off${b}`, x, 170, 64, 64, { fill: '#e2e8f0', stroke: '#94a3b8', radius: 8, label: '0' }), `not b${b}`),
          text(`v${b}`, x, 110, 70, String(Math.pow(2, b)), 14, { bold: true })
        )
      })
      objects.push(
        readout('dec', 250, 300, 'Denary (base 10)', 'n', '', 0, 220),
        text('hx', 550, 300, 240, 'Hex digits: {floor(n/16)} and {mod(n, 16)} (10 = A ... 15 = F)', 13, { bold: true }),
        text('note', 400, 400, 680, 'Each place is worth twice the one on its right. 8 bits make a byte (0 to 255).', 13)
      )
      return doc({
        stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
        variables: bits.map(b => V(`b${b}`, `Bit ${Math.pow(2, b)}`, b === 0 || b === 2 ? 1 : 0, 0, 1, 1)),
        derived: [D('n', 'Denary', bits.map(b => `b${b}*${Math.pow(2, b)}`).join(' + '), '', 0)],
        objects,
        controls: bits.map(b => toggle(`b${b}`, `${Math.pow(2, b)}`)),
        settings: still
      })
    }
  },
  {
    key: 'logic-gates', subject: 'ict', title: 'Logic gates',
    description: 'Switch inputs A and B on and off. See the output of AND, OR, NOT, NAND, NOR and XOR gates and their truth tables.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('A', 'Input A', 1, 0, 1, 1), V('B', 'Input B', 0, 0, 1, 1), V('gate', 'Gate', 1, 1, 6, 1)],
      derived: [D('out', 'Output', 'gate == 1 ? A*B : gate == 2 ? max(A, B) : gate == 3 ? 1 - A : gate == 4 ? 1 - A*B : gate == 5 ? 1 - max(A, B) : mod(A + B, 2)', '', 0)],
      objects: [
        O('rect', 'gateBox', 400, 200, 160, 120, { fill: '#e0e7ff', stroke: '#3730a3', strokeWidth: 3, radius: 18, label: '' }),
        when(text('g1', 400, 200, 150, 'AND', 24, { bold: true, color: '#3730a3' }), 'gate == 1'),
        when(text('g2', 400, 200, 150, 'OR', 24, { bold: true, color: '#3730a3' }), 'gate == 2'),
        when(text('g3', 400, 200, 150, 'NOT', 24, { bold: true, color: '#3730a3' }), 'gate == 3'),
        when(text('g4', 400, 200, 150, 'NAND', 24, { bold: true, color: '#3730a3' }), 'gate == 4'),
        when(text('g5', 400, 200, 150, 'NOR', 24, { bold: true, color: '#3730a3' }), 'gate == 5'),
        when(text('g6', 400, 200, 150, 'XOR', 24, { bold: true, color: '#3730a3' }), 'gate == 6'),
        O('arrow', 'inA', 240, 170, 160, 16, { color: '#334155', width: 3 }),
        when(O('arrow', 'inB', 240, 230, 160, 16, { color: '#334155', width: 3 }), 'gate != 3'),
        O('arrow', 'outLine', 560, 200, 160, 16, { color: '#334155', width: 3 }),
        text('la', 130, 170, 80, 'A = {A}', 16, { bold: true }),
        when(text('lb', 130, 230, 80, 'B = {B}', 16, { bold: true }), 'gate != 3'),
        when(O('ellipse', 'lampOn', 690, 200, 60, 60, { fill: '#facc15', stroke: '#a16207', strokeWidth: 3, label: '1' }), 'out'),
        when(O('ellipse', 'lampOff', 690, 200, 60, 60, { fill: '#cbd5e1', stroke: '#64748b', strokeWidth: 3, label: '0' }), 'not out'),
        text('tt', 400, 360, 680, 'AND: 1 only if both are 1 · OR: 1 if either is 1 · NOT: the opposite of A\nNAND = NOT AND · NOR = NOT OR · XOR: 1 if they are different', 13)
      ],
      controls: [select('gate', 'Gate', [['AND', 1], ['OR', 2], ['NOT', 3], ['NAND', 4], ['NOR', 5], ['XOR', 6]]), toggle('A', 'Input A'), toggle('B', 'Input B')],
      settings: still
    })
  },
  {
    key: 'data-transfer', subject: 'ict', title: 'File size and download time',
    description: 'How long does a file take to send? Time = file size ÷ speed. Remember 1 byte = 8 bits.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f8fafc', grid: false, gridSize: 25 },
      variables: [V('size', 'File size', 50, 1, 1000, 1, 'MB'), V('speed', 'Internet speed', 10, 1, 100, 1, 'Mbps')],
      derived: [D('secs', 'Time = (size × 8) ÷ speed', 'size*8/speed', 's', 1), D('done', 'Downloaded', 'min(100, t/secs*100)', '%', 0)],
      objects: [
        O('rect', 'barBg', 400, 180, 600, 40, { fill: '#e2e8f0', stroke: '#94a3b8', radius: 8 }),
        O('rect', 'barFill', 100, 180, 10, 40, { fill: '#16a34a', strokeWidth: 0, radius: 8 }, { w: 'max(2, done*6)', x: '100 + max(2, done*6)/2' }),
        text('pct', 400, 180, 200, '{done}%', 16, { bold: true }),
        readout('tBox', 250, 290, 'Time to download', 'secs', 's', 1, 200),
        readout('mBox', 550, 290, 'In minutes', 'secs/60', 'min', 2, 200),
        text('n', 400, 390, 640, '8 bits = 1 byte · 1 MB ≈ 8 megabits · 1 GB = 1024 MB', 13)
      ],
      controls: [slider('size'), slider('speed'), button('reset', 'Start again')],
      settings: { autoplay: false, speed: 1, showTime: true, showToolbar: true },
      rules: [rule('done >= 100', 'pause')]
    })
  }
]
