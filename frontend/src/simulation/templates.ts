/**
 * Ready-made simulations a teacher starts from. Opening one makes a new simulation of the teacher's
 * own (a copy): the template itself never changes. Each is built fresh, so every copy gets new ids.
 */
import { MORE_TEMPLATES } from './templatesMore'
import { TRADE_TEMPLATES } from './templatesTrade'
import { MODERN_TEMPLATES } from './templatesModern'
import { DIGITAL_TEMPLATES } from './templatesDigital'
import { emptyDoc, newId, type SimDoc, type SimObject, type SimVariable, type SimControl, type SimDerived, type SimRule, type PropValue } from './types'

export interface SimTemplate {
  key: string
  title: string
  subject: string
  /** a topic inside the subject (e.g. Geography: Trade); templates are grouped under it */
  topic?: string
  description: string
  build: () => SimDoc
}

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

function doc(parts: Partial<SimDoc>): SimDoc {
  const d = emptyDoc()
  return { ...d, ...parts, stage: { ...d.stage, ...(parts.stage || {}) }, settings: { ...d.settings, ...(parts.settings || {}) } }
}

const BASE_TEMPLATES: SimTemplate[] = [
  // ---------------- Physics ----------------
  {
    key: 'simple-pendulum', subject: 'physics', title: 'Simple pendulum',
    description: 'Change the string length, starting angle, gravity and mass, and watch how the period changes.',
    build: () => doc({
      variables: [V('L', 'String length', 60, 20, 100, 1, 'cm'), V('theta0', 'Starting angle', 20, 5, 80, 1, '°'), V('g', 'Gravity', 9.81, 1, 25, 0.01, 'm/s²'), V('m', 'Mass of the ball', 0.5, 0.1, 5, 0.1, 'kg')],
      derived: [D('T', 'Period (theory)', '2*pi*sqrt((L/100)/g)', 's'), D('f', 'Frequency', '1/T', 'Hz')],
      objects: [
        O('pendulum', 'bob', 230, 235, 300, 330, { pxPerCm: 3, showAngle: true, showTrail: true, bobSize: 16 }, { length: 'L', angle0: 'theta0', gravity: 'g', mass: 'm' }, { draggable: true }),
        readout('periodBox', 520, 50, 'Period (theory)', 'T', 's'),
        readout('swingBox', 700, 50, 'Full swings', 'bob.swings', '', 0, 150),
        O('stopwatch', 'clock', 430, 70, 80, 92, { formula: 't' }),
        O('graph', 'angleGraph', 600, 285, 360, 230, { title: 'Angle against time', mode: 'time', x: 't', y1: 'bob.angle', n1: 'Angle', c1: '#dc2626', xLabel: 'Time (s)', yLabel: 'Angle (°)', auto: true, maxPoints: 400 })
      ],
      controls: [slider('L'), slider('theta0'), slider('g'), slider('m')]
    })
  },
  {
    key: 'hookes-law', subject: 'physics', title: "Hooke's law",
    description: 'Hang different masses on springs of different stiffness, record the extension and see that force is proportional to extension.',
    build: () => doc({
      variables: [V('k', 'Spring constant', 40, 10, 100, 1, 'N/m'), V('m', 'Mass hung', 0.5, 0, 2, 0.05, 'kg')],
      derived: [D('F', 'Force (weight of the mass)', 'm*9.81', 'N'), D('ext', 'Extension at rest', 'F/k*100', 'cm')],
      objects: [
        O('spring', 'spring', 150, 230, 130, 410, { natural: 20, pxPerCm: 4, damping: 0.8, showScale: true }, { k: 'k', mass: 'm' }, { draggable: true }),
        readout('extBox', 345, 70, 'Extension now', 'spring.extension', 'cm', 1, 160),
        readout('forceBox', 345, 135, 'Force F = mg', 'F', 'N', 2, 160),
        O('table', 'results', 600, 80, 330, 140, { title: 'Results', h1: 'Mass (kg)', f1: 'm', h2: 'Force (N)', f2: 'F', h3: 'Extension (cm)', f3: 'ext', decimals: 2, maxRows: 5 }),
        O('cartesian', 'fe', 590, 330, 340, 220, { xMin: 0, xMax: 30, yMin: 0, yMax: 12, f1: 'k*x/100', fc1: '#2563eb', fl1: 'F = kx', xLabel: 'Extension (cm)', yLabel: 'Force (N)', numbers: true, grid: true }),
        O('point', 'now', 590, 330, 14, 14, { plane: 'fe', name: '', showCoords: false, color: '#dc2626', size: 6, guides: true }, { px: 'ext', py: 'F' })
      ],
      controls: [slider('k'), slider('m'), button('record', 'Record'), button('clear', 'Clear table')],
      // the spring sits at rest, so while it plays the mass changes by itself and the spring stretches
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true, sweep: 'm' }
    })
  },
  {
    key: 'electric-circuit', subject: 'physics', title: 'Electric circuits',
    description: 'A battery, switch, ammeter, bulb and resistor in series. Change the voltage and resistance and watch the current and the bulb.',
    build: () => {
      const objects = [
        O('battery', 'battery', 250, 100, 110, 50, { r: 0.1, cells: 3, showValue: true }, { emf: 'V' }),
        O('meter', 'ammeter', 402, 100, 120, 90, { kind: 'ammeter', symbol: 'A', min: 0, max: 2, unit: 'A', decimals: 2 }),
        O('switch', 'sw', 550, 100, 100, 40, {}, { closed: 'closed' }),
        O('bulb', 'bulb', 550, 330, 80, 80, { R: 6, rated: 2 }),
        O('resistor', 'resistor', 250, 330, 110, 36, { variable: true, showValue: true }, { R: 'R' })
      ]
      const wire = (name: string, from: string, fromEnd: string, to: string, toEnd: string) => O('wire', name, 0, 0, 10, 10, { from, fromEnd, to, toEnd, route: 'square', showFlow: true })
      objects.push(
        wire('w1', 'battery', 'b', 'ammeter', 'a'), wire('w2', 'ammeter', 'b', 'sw', 'a'), wire('w3', 'sw', 'b', 'bulb', 'b'),
        wire('w4', 'bulb', 'a', 'resistor', 'b'), wire('w5', 'resistor', 'a', 'battery', 'a'),
        readout('iBox', 700, 230, 'Current', 'ammeter.value', 'A', 2, 150),
        readout('pBox', 700, 300, 'Bulb power', 'bulb.power', 'W', 2, 150),
        readout('vBox', 700, 370, 'Voltage across bulb', 'bulb.voltage', 'V', 2, 150)
      )
      return doc({
        variables: [V('V', 'Battery voltage', 6, 1.5, 12, 0.5, 'V'), V('R', 'Resistance', 10, 1, 50, 1, 'Ω'), V('closed', 'Switch on', 1, 0, 1, 1)],
        derived: [D('I', 'Current (Ohm\'s law)', 'closed ? V/(R + 6 + 0.1) : 0', 'A')],
        objects,
        controls: [slider('V'), slider('R'), toggle('closed', 'Switch on')],
        settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
      })
    }
  },
  {
    key: 'reflection', subject: 'physics', title: 'Reflection of light',
    description: 'A ray of light meets a plane mirror. Change the angle of incidence and compare it with the angle of reflection.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('i', 'Angle of incidence', 30, 0, 80, 1, '°')],
      objects: [
        O('mirror', 'mirror', 520, 225, 14, 300, { color: '#38bdf8' }),
        O('ray', 'ray', 0, 0, 60, 26, { color: '#facc15', width: 3, showNormal: true, showAngles: true }, { x: '520 - 300*cosd(i)', y: '225 - 300*sind(i)', rotation: 'i' }),
        readout('incBox', 680, 60, 'Angle of incidence', 'ray.incidence', '°', 1, 170),
        readout('refBox', 680, 125, 'Angle of reflection', 'ray.outAngle', '°', 1, 170),
        text('law', 400, 420, 500, 'Angle of incidence = angle of reflection', 15, { color: '#e2e8f0', bold: true })
      ],
      controls: [slider('i')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'refraction', subject: 'physics', title: 'Refraction of light',
    description: 'Light passes from air into glass. Change the angle and the refractive index and test Snell\'s law.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#0f172a', grid: false, gridSize: 25 },
      variables: [V('i', 'Angle of incidence', 40, 0, 80, 1, '°'), V('n', 'Refractive index of the glass', 1.5, 1, 2.5, 0.01)],
      derived: [D('r', 'Angle of refraction (Snell)', 'asind(sind(i)/n)', '°', 1)],
      objects: [
        O('glassBlock', 'glass', 420, 300, 360, 200, { tint: 'rgba(147,197,253,0.35)', showN: true }, { n: 'n' }),
        O('ray', 'ray', 0, 0, 60, 26, { color: '#facc15', width: 3, showNormal: true, showAngles: true }, { x: '400 - 165*sind(i)', y: '200 - 165*cosd(i)', rotation: '90 - i' }),
        readout('incBox', 690, 50, 'Angle of incidence', 'ray.incidence', '°', 1, 170),
        readout('refBox', 690, 115, 'Angle of refraction', 'ray.outAngle', '°', 1, 170),
        text('law', 690, 175, 200, 'n = sin i / sin r', 14, { color: '#e2e8f0', bold: true })
      ],
      controls: [slider('i'), slider('n')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'projectile-motion', subject: 'physics', title: 'Projectile motion',
    description: 'Launch a ball at different speeds and angles. Find the angle that gives the greatest range.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('u', 'Launch speed', 20, 5, 30, 0.5, 'm/s'), V('angle', 'Launch angle', 45, 5, 85, 1, '°'), V('g', 'Gravity', 9.81, 1.6, 25, 0.01, 'm/s²')],
      objects: [
        O('projectile', 'ball', 400, 255, 780, 380, { pxPerM: 8, showPath: true, showVectors: true }, { speed: 'u', angle: 'angle', gravity: 'g' }),
        readout('rangeBox', 330, 40, 'Range', 'ball.range', 'm', 1, 140),
        readout('heightBox', 485, 40, 'Greatest height', 'ball.maxHeight', 'm', 1, 150),
        readout('timeBox', 645, 40, 'Time of flight', 'ball.flightTime', 's', 2, 150)
      ],
      controls: [slider('u'), slider('angle'), slider('g')],
      rules: [rule('ball.landed', 'pause')]
    })
  },

  // ---------------- Mathematics ----------------
  {
    key: 'linear-graphs', subject: 'mathematics', title: 'Linear graphs',
    description: 'See how the gradient m and the intercept c change the straight line y = mx + c.',
    build: () => doc({
      variables: [V('m', 'Gradient m', 1, -5, 5, 0.1), V('c', 'y-intercept c', 2, -8, 8, 0.5), V('xP', 'x of point P', 3, -10, 10, 0.5)],
      objects: [
        O('cartesian', 'plane', 330, 225, 600, 420, { xMin: -10, xMax: 10, yMin: -8, yMax: 8 }),
        O('mline', 'line', 330, 225, 14, 14, { plane: 'plane', showEquation: true, showIntercepts: true }, { m: 'm', c: 'c' }),
        O('point', 'P', 330, 225, 14, 14, { plane: 'plane', name: 'P', showCoords: true, guides: true, snap: 0.5 }, { px: 'xP', py: 'm*xP + c' }, { draggable: true }),
        readout('gradBox', 720, 60, 'Gradient', 'm', '', 2, 140),
        readout('intBox', 720, 125, 'y-intercept', 'c', '', 2, 140),
        readout('xiBox', 720, 190, 'Crosses x axis at', 'line.xIntercept', '', 2, 140)
      ],
      controls: [slider('m'), slider('c'), slider('xP')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'quadratic-graphs', subject: 'mathematics', title: 'Quadratic graphs',
    description: 'Change a, b and c in y = ax² + bx + c and watch the turning point and the roots move.',
    build: () => doc({
      variables: [V('a', 'a', 1, -3, 3, 0.1), V('b', 'b', 0, -6, 6, 0.5), V('c', 'c', -4, -8, 8, 0.5)],
      derived: [D('disc', 'Discriminant b² - 4ac', 'b^2 - 4*a*c'), D('xv', 'Turning point x', '-b/(2*a)'), D('yv', 'Turning point y', 'c - b^2/(4*a)'), D('x1', 'Root 1', '(-b + sqrt(disc))/(2*a)'), D('x2', 'Root 2', '(-b - sqrt(disc))/(2*a)')],
      objects: [
        O('cartesian', 'plane', 330, 225, 600, 420, { xMin: -8, xMax: 8, yMin: -10, yMax: 10, f1: 'a*x^2 + b*x + c', fc1: '#2563eb', fl1: '' }),
        O('point', 'V', 0, 0, 14, 14, { plane: 'plane', name: 'Turning point', showCoords: true, color: '#7c3aed' }, { px: 'xv', py: 'yv' }),
        O('point', 'R1', 0, 0, 14, 14, { plane: 'plane', name: '', showCoords: true, color: '#16a34a' }, { px: 'x1', py: '0', visible: 'disc >= 0' }),
        O('point', 'R2', 0, 0, 14, 14, { plane: 'plane', name: '', showCoords: true, color: '#16a34a' }, { px: 'x2', py: '0', visible: 'disc > 0' }),
        text('eq', 715, 50, 170, 'y = {a}x² + {b}x + {c}', 15, { bold: true }),
        readout('discBox', 715, 115, 'b² - 4ac', 'disc', '', 2, 150),
        text('roots', 715, 175, 170, 'Real roots: {disc > 0 ? 2 : disc == 0 ? 1 : 0}', 13, { bold: true }),
        text('help', 715, 230, 170, 'b² - 4ac > 0: two roots\nb² - 4ac = 0: one root\nb² - 4ac < 0: no real roots', 11)
      ],
      controls: [slider('a'), slider('b'), slider('c')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'simultaneous-equations', subject: 'mathematics', title: 'Simultaneous equations',
    description: 'Two straight lines: where they cross is the solution of the two equations.',
    build: () => doc({
      variables: [V('m1', 'Gradient of line 1', 1, -4, 4, 0.5), V('c1', 'Intercept of line 1', 1, -8, 8, 0.5), V('m2', 'Gradient of line 2', -1, -4, 4, 0.5), V('c2', 'Intercept of line 2', 5, -8, 8, 0.5)],
      derived: [D('xs', 'Solution x', '(c2 - c1)/(m1 - m2)'), D('ys', 'Solution y', 'm1*xs + c1')],
      objects: [
        O('cartesian', 'plane', 330, 225, 600, 420, { xMin: -10, xMax: 10, yMin: -8, yMax: 8 }),
        O('mline', 'line1', 0, 0, 14, 14, { plane: 'plane', color: '#2563eb', showEquation: true, showIntercepts: false }, { m: 'm1', c: 'c1' }),
        O('mline', 'line2', 0, 0, 14, 14, { plane: 'plane', color: '#dc2626', showEquation: true, showIntercepts: false }, { m: 'm2', c: 'c2' }),
        O('point', 'S', 0, 0, 14, 14, { plane: 'plane', name: 'Solution', showCoords: true, color: '#0f172a', guides: true }, { px: 'xs', py: 'ys', visible: 'm1 != m2' }),
        text('ans', 715, 70, 170, 'x = {xs}\ny = {ys}', 16, { bold: true }),
        { ...text('para', 715, 140, 170, 'Parallel lines: no solution', 12, { bold: true, color: '#b91c1c' }), bind: { visible: 'm1 == m2' } }
      ],
      controls: [slider('m1'), slider('c1'), slider('m2'), slider('c2')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'circle-geometry', subject: 'mathematics', title: 'Circle geometry',
    description: 'The angle at the centre is twice the angle at the circumference. P moves round the circle as it plays; pause and move A, B or P to test it.',
    build: () => doc({
      variables: [V('p', 'Position of P', 90, 0, 190, 1, '°'), V('aA', 'Position of A', 210, 195, 260, 1, '°'), V('aB', 'Position of B', 330, 280, 345, 1, '°')],
      derived: [
        // while it plays, P glides to and fro along the major arc from where the slider put it (paused, it stays)
        D('pnow', 'Where P is now', '95 + 95*sin(asin((p - 95)/95) + 0.6*t)', '°', 0),
        D('ax', 'A x', '5*cosd(aA)'), D('ay', 'A y', '5*sind(aA)'), D('bx', 'B x', '5*cosd(aB)'), D('by', 'B y', '5*sind(aB)'), D('px', 'P x', '5*cosd(pnow)'), D('py', 'P y', '5*sind(pnow)'),
        D('angO', 'Angle AOB', 'acosd((ax*bx + ay*by)/25)', '°', 1),
        D('angP', 'Angle APB', 'acosd(((ax-px)*(bx-px) + (ay-py)*(by-py))/(hypot(ax-px, ay-py)*hypot(bx-px, by-py)))', '°', 1)
      ],
      objects: [
        O('cartesian', 'plane', 260, 225, 420, 420, { xMin: -6.5, xMax: 6.5, yMin: -6.5, yMax: 6.5, grid: false, numbers: false, xLabel: '', yLabel: '' }),
        O('mcircle', 'circle', 0, 0, 20, 20, { plane: 'plane', cx: 0, cy: 0, r: 5, showRadius: false }),
        O('point', 'O', 0, 0, 14, 14, { plane: 'plane', name: 'O', showCoords: false, color: '#0f172a', size: 4 }, { px: '0', py: '0' }),
        O('point', 'A', 0, 0, 14, 14, { plane: 'plane', name: 'A', showCoords: false, color: '#2563eb' }, { px: 'ax', py: 'ay' }),
        O('point', 'B', 0, 0, 14, 14, { plane: 'plane', name: 'B', showCoords: false, color: '#2563eb' }, { px: 'bx', py: 'by' }),
        O('point', 'P', 0, 0, 14, 14, { plane: 'plane', name: 'P', showCoords: false, color: '#dc2626' }, { px: 'px', py: 'py' }),
        O('segment', 'OA', 0, 0, 10, 10, { from: 'O', to: 'A', color: '#2563eb', width: 2 }),
        O('segment', 'OB', 0, 0, 10, 10, { from: 'O', to: 'B', color: '#2563eb', width: 2 }),
        O('segment', 'PA', 0, 0, 10, 10, { from: 'P', to: 'A', color: '#dc2626', width: 2 }),
        O('segment', 'PB', 0, 0, 10, 10, { from: 'P', to: 'B', color: '#dc2626', width: 2 }),
        readout('oBox', 630, 80, 'Angle at the centre AOB', 'angO', '°', 1, 220),
        readout('pBox', 630, 150, 'Angle at the circumference APB', 'angP', '°', 1, 220),
        readout('ratioBox', 630, 220, 'AOB ÷ APB', 'angO/angP', '', 2, 220)
      ],
      controls: [slider('p'), slider('aA'), slider('aB')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },
  {
    key: 'trigonometry', subject: 'mathematics', title: 'Trigonometry: the unit circle',
    description: 'As the angle turns, the point on the unit circle traces the sine and cosine graphs.',
    build: () => doc({
      variables: [V('th', 'Angle', 30, 0, 360, 1, '°'), V('spin', 'Turning speed', 30, 0, 120, 5, '°/s')],
      derived: [D('ang', 'Angle now', 'mod(th + spin*t, 360)', '°', 0), D('s', 'sin', 'sind(ang)', '', 3), D('co', 'cos', 'cosd(ang)', '', 3)],
      objects: [
        O('cartesian', 'unit', 200, 225, 340, 340, { xMin: -1.4, xMax: 1.4, yMin: -1.4, yMax: 1.4, numbers: true }),
        O('mcircle', 'circle', 0, 0, 20, 20, { plane: 'unit', r: 1, showRadius: false, color: '#64748b' }),
        O('point', 'O', 0, 0, 14, 14, { plane: 'unit', name: '', showCoords: false, color: '#0f172a', size: 3 }, { px: '0', py: '0' }),
        O('point', 'F', 0, 0, 14, 14, { plane: 'unit', name: '', showCoords: false, color: '#2563eb', size: 3 }, { px: 'co', py: '0' }),
        O('point', 'P', 0, 0, 14, 14, { plane: 'unit', name: 'P', showCoords: true, color: '#7c3aed' }, { px: 'co', py: 's' }),
        O('segment', 'radius', 0, 0, 10, 10, { from: 'O', to: 'P', color: '#7c3aed', width: 2.5 }),
        O('segment', 'cosLine', 0, 0, 10, 10, { from: 'O', to: 'F', color: '#2563eb', width: 3 }),
        O('segment', 'sinLine', 0, 0, 10, 10, { from: 'F', to: 'P', color: '#dc2626', width: 3 }),
        O('cartesian', 'waves', 590, 260, 380, 260, { xMin: 0, xMax: 360, yMin: -1.4, yMax: 1.4, f1: 'sind(x)', fc1: '#dc2626', fl1: 'sin', f2: 'cosd(x)', fc2: '#2563eb', fl2: 'cos', xLabel: 'angle', yLabel: '' }),
        O('point', 'Q', 0, 0, 14, 14, { plane: 'waves', name: '', showCoords: false, color: '#dc2626', guides: true }, { px: 'ang', py: 's' }),
        text('vals', 590, 75, 360, 'angle = {ang}°   sin = {s}   cos = {co}', 15, { bold: true, decimals: 3 })
      ],
      controls: [slider('th'), slider('spin')]
    })
  },

  // ---------------- Geography ----------------
  {
    key: 'water-cycle', subject: 'geography', title: 'The water cycle',
    description: 'Warm the sea and change the wind: watch evaporation, condensation, rainfall and run-off change.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('temp', 'Temperature', 28, 0, 45, 1, '°C'), V('wind', 'Wind', 30, 0, 100, 1, '%')],
      derived: [D('evap', 'Evaporation', 'clamp((temp - 5)*2.5, 0, 100)', '%', 0), D('cloudy', 'Cloud cover', 'clamp(evap*0.8 + wind*0.2, 0, 100)', '%', 0), D('rain', 'Rainfall', 'clamp((cloudy - 30)*1.5, 0, 100)', '%', 0)],
      objects: [
        O('rect', 'land', 610, 428, 390, 50, { fill: '#86efac', stroke: '#16a34a', strokeWidth: 0, radius: 0 }),
        O('mountain', 'mountain', 640, 320, 320, 220, { peaks: 2, snow: true, seed: 4 }),
        O('lake', 'sea', 200, 415, 440, 100, { label: 'Sea', waves: true }),
        O('sun', 'sun', 80, 70, 100, 100, { spin: true }, { intensity: 'temp*2' }),
        O('evaporation', 'vapour', 220, 290, 200, 150, { color: '#60a5fa' }, { rate: 'evap' }),
        O('cloud', 'cloud1', 340, 100, 170, 85, { range: 160 }, { darkness: 'cloudy*0.5', drift: 'wind*0.4' }),
        O('cloud', 'cloud2', 600, 95, 190, 95, { range: 60 }, { darkness: 'cloudy*0.8', drift: 'wind*0.15' }),
        O('rain', 'rainfall', 600, 190, 170, 120, { speed: 260 }, { intensity: 'rain', slant: 'wind*0.3' }),
        O('arrow', 'a1', 115, 280, 120, 24, { color: '#0369a1', width: 3, flow: true, label: 'Evaporation' }, {}, { rotation: -90 }),
        O('arrow', 'a2', 470, 60, 140, 24, { color: '#0369a1', width: 3, flow: true, label: 'Condensation' }),
        O('arrow', 'a3', 730, 210, 110, 24, { color: '#0369a1', width: 3, flow: true, label: 'Precipitation' }, {}, { rotation: 90 }),
        O('arrow', 'a4', 470, 370, 150, 24, { color: '#0369a1', width: 3, flow: true, label: 'Run-off' }, {}, { rotation: 165 }),
        readout('evapBox', 400, 210, 'Evaporation', 'evap', '%', 0, 130),
        readout('rainBox', 400, 270, 'Rainfall', 'rain', '%', 0, 130)
      ],
      controls: [slider('temp'), slider('wind')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },
  {
    key: 'river-formation', subject: 'geography', title: 'River formation',
    description: 'From source to mouth: more rain and a steeper slope change how the river flows, erodes and bends.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#ecfccb', grid: false, gridSize: 25 },
      variables: [V('rain', 'Rainfall', 50, 0, 100, 1, '%'), V('slope', 'Slope of the land', 60, 0, 100, 1, '%')],
      derived: [D('power', 'Erosion power', 'rain*slope/100', '%', 0)],
      objects: [
        O('mountain', 'highland', 110, 300, 230, 240, { peaks: 2, snow: false, color: '#a8a29e', label: 'Source' }),
        O('cloud', 'cloud', 110, 80, 170, 85, { range: 0 }, { darkness: 'rain*0.8' }),
        O('rain', 'rainfall', 110, 175, 160, 110, {}, { intensity: 'rain' }),
        O('river', 'river', 470, 330, 560, 170, { labels: true, widthStart: 4, bends: 3 }, { meander: '100 - slope*0.8', widthEnd: '10 + rain*0.35', flow: 'rain*0.8 + slope*0.4' }),
        O('vegetation', 'trees', 470, 225, 520, 50, { kind: 'forest', density: 40 }),
        O('lake', 'sea', 770, 330, 70, 220, { label: 'Sea' }),
        readout('powerBox', 600, 70, 'Erosion power', 'power', '%', 0, 150),
        text('notes', 380, 90, 300, 'Upper: V-shaped valleys, waterfalls\nMiddle: meanders\nLower: ox-bow lakes, flood plains, deltas', 12, { align: 'left' })
      ],
      controls: [slider('rain'), slider('slope')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },
  {
    key: 'volcano-formation', subject: 'geography', title: 'Volcano formation',
    description: 'Magma pressure builds up under the crust. When it passes the limit, the volcano erupts.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#fef3c7', grid: false, gridSize: 25 },
      variables: [V('start', 'Pressure at the start', 30, 0, 100, 1, '%'), V('build', 'Pressure building per second', 5, 0, 20, 0.5, '%/s'), V('limit', 'Erupts above', 70, 20, 100, 1, '%')],
      derived: [D('p', 'Pressure now', 'min(100, start + build*t)', '%', 0)],
      objects: [
        O('rect', 'ground', 400, 425, 800, 50, { fill: '#a16207', strokeWidth: 0, radius: 0 }),
        O('volcano', 'volcano', 360, 255, 440, 320, { showInside: true, showLabels: true }, { pressure: 'p', threshold: 'limit' }),
        readout('pBox', 690, 70, 'Magma pressure', 'p', '%', 0, 170),
        { ...text('state', 690, 135, 200, 'ERUPTING!', 18, { bold: true, color: '#b91c1c' }), bind: { visible: 'volcano.erupting' } }
      ],
      controls: [slider('start'), slider('build'), slider('limit')],
      rules: [rule('volcano.erupting', 'message', 'The pressure has passed the limit: the volcano is erupting!')]
    })
  },
  {
    key: 'plate-tectonics', subject: 'geography', title: 'Plate tectonics',
    description: 'Plates moving together, apart or past each other, and the landforms each makes.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('kind', 'Boundary', 1, 1, 3, 1), V('speed', 'Plate speed', 40, 0, 100, 1)],
      objects: [
        O('plates', 'converge', 400, 250, 640, 320, { boundary: 'convergent', oceanic: true }, { speed: 'speed', visible: 'kind == 1' }),
        O('plates', 'diverge', 400, 250, 640, 320, { boundary: 'divergent', oceanic: true }, { speed: 'speed', visible: 'kind == 2' }),
        O('plates', 'transform', 400, 250, 640, 320, { boundary: 'transform', oceanic: false }, { speed: 'speed', visible: 'kind == 3' }),
        text('t1', 400, 40, 700, 'Convergent: the heavier oceanic plate sinks (subduction); fold mountains, volcanoes, earthquakes', 13, { bold: true }, ),
        text('t2', 400, 40, 700, 'Divergent: magma rises between the plates and makes new crust (rift valleys, ridges)', 13, { bold: true }),
        text('t3', 400, 40, 700, 'Transform: the plates slide past each other; stress builds up and is released as earthquakes', 13, { bold: true })
      ].map(o => (o.name === 't1' ? { ...o, bind: { visible: 'kind == 1' } } : o.name === 't2' ? { ...o, bind: { visible: 'kind == 2' } } : o.name === 't3' ? { ...o, bind: { visible: 'kind == 3' } } : o)),
      controls: [select('kind', 'Boundary', [['Convergent', 1], ['Divergent', 2], ['Transform', 3]]), slider('speed')]
    })
  },
  {
    key: 'rainfall-distribution', subject: 'geography', title: 'Relief rainfall and the rain shadow',
    description: 'Moist wind from the sea rises over a mountain: the windward side is wet, the leeward side dry.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#e0f2fe', grid: false, gridSize: 25 },
      variables: [V('humid', 'Moisture in the wind', 70, 0, 100, 1, '%'), V('height', 'Height of the mountain', 70, 20, 100, 1, '%')],
      derived: [D('wet', 'Windward rainfall', 'humid*height/100*25', 'mm', 0), D('dry', 'Leeward rainfall', 'wet*0.15', 'mm', 0)],
      objects: [
        O('lake', 'sea', 90, 420, 220, 70, { label: 'Sea' }),
        O('rect', 'land', 500, 428, 620, 45, { fill: '#a3e635', strokeWidth: 0, radius: 0 }),
        O('mountain', 'mountain', 450, 330, 300, 240, { peaks: 1, snow: true, seed: 2 }, { h: '100 + height*2.4', y: '410 - (100 + height*2.4)/2' }),
        O('wind', 'wind', 150, 300, 170, 70, { label: 'Moist wind from the sea' }, { speed: '40' }),
        O('cloud', 'c1', 320, 150, 160, 80, { range: 0 }, { darkness: 'humid*0.9' }),
        O('rain', 'r1', 320, 260, 140, 150, {}, { intensity: 'humid*height/100' }),
        O('vegetation', 'wetVeg', 300, 400, 160, 30, { kind: 'forest', density: 70 }, { health: '40 + humid*0.6' }),
        O('vegetation', 'dryVeg', 660, 400, 180, 30, { kind: 'grass', density: 25 }, { health: '20' }),
        O('raingauge', 'g1', 220, 360, 40, 100, { max: 2500, formula: 'wet' }),
        O('raingauge', 'g2', 760, 360, 40, 100, { max: 2500, formula: 'dry' }),
        text('ww', 300, 40, 260, 'Windward side: wet ({wet} mm)', 13, { bold: true }),
        text('lw', 640, 40, 280, 'Leeward side: rain shadow ({dry} mm)', 13, { bold: true })
      ],
      controls: [slider('humid'), slider('height')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },

  // ---------------- Economics ----------------
  {
    key: 'demand-supply', subject: 'economics', title: 'Demand and supply',
    description: 'Shift the demand and supply curves and see what happens to the equilibrium price and quantity.',
    build: () => doc({
      variables: [V('dShift', 'Demand shift', 0, -6, 6, 0.5), V('sShift', 'Supply shift', 0, -6, 6, 0.5)],
      objects: [
        O('cartesian', 'market', 330, 225, 580, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 20, xLabel: 'Quantity', yLabel: 'Price', grid: true }),
        O('demand', 'D', 0, 0, 14, 14, { plane: 'market', intercept: 16, slope: 1, name: 'D', color: '#2563eb' }, { shift: 'dShift' }),
        O('supply', 'S', 0, 0, 14, 14, { plane: 'market', intercept: 2, slope: 1, name: 'S', color: '#dc2626' }, { shift: 'sShift' }),
        O('equilibrium', 'E', 0, 0, 16, 16, { plane: 'market', demand: 'D', supply: 'S', showLines: true, showValues: true }),
        readout('pBox', 710, 70, 'Equilibrium price', 'E.price', '', 2, 150),
        readout('qBox', 710, 135, 'Equilibrium quantity', 'E.quantity', '', 2, 150),
        text('hint', 710, 210, 160, 'Demand right: price and quantity rise\nSupply right: price falls, quantity rises', 11)
      ],
      controls: [slider('dShift'), slider('sShift')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'market-equilibrium', subject: 'economics', title: 'Market equilibrium and price controls',
    description: 'Set a maximum or minimum price away from equilibrium and see the shortage or surplus it causes.',
    build: () => doc({
      variables: [V('a', 'Demand: highest price', 16, 8, 20, 0.5), V('c', 'Supply: lowest price', 2, 0, 8, 0.5), V('pc', 'Price set by government', 6, 0, 20, 0.5), V('control', 'Price control on', 1, 0, 1, 1)],
      objects: [
        O('cartesian', 'market', 330, 225, 580, 410, { xMin: 0, xMax: 20, yMin: 0, yMax: 20, xLabel: 'Quantity', yLabel: 'Price' }),
        O('demand', 'D', 0, 0, 14, 14, { plane: 'market', slope: 1, name: 'D', color: '#2563eb' }, { intercept: 'a' }),
        O('supply', 'S', 0, 0, 14, 14, { plane: 'market', slope: 1, name: 'S', color: '#dc2626' }, { intercept: 'c' }),
        O('equilibrium', 'E', 0, 0, 16, 16, { plane: 'market', demand: 'D', supply: 'S', showLines: true, showValues: true }),
        O('priceline', 'ceiling', 0, 0, 14, 14, { plane: 'market', demand: 'D', supply: 'S', name: 'Price set', showGap: true }, { price: 'pc', visible: 'control' }),
        readout('shortBox', 710, 70, 'Shortage', 'control ? ceiling.shortage : 0', '', 2, 150),
        readout('surplusBox', 710, 135, 'Surplus', 'control ? ceiling.surplus : 0', '', 2, 150),
        text('hint', 710, 205, 160, 'Below equilibrium: a ceiling makes a shortage\nAbove: a floor makes a surplus', 11)
      ],
      controls: [toggle('control', 'Price control on'), slider('pc'), slider('a'), slider('c')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'production-possibility', subject: 'economics', title: 'Production possibility curve',
    description: 'Choose how much of two goods to make. Points on, inside and outside the curve, opportunity cost and growth.',
    build: () => doc({
      variables: [V('A', 'Food produced', 50, 0, 140, 1), V('B', 'Machines produced', 50, 0, 120, 1), V('gr', 'Economic growth', 0, -30, 50, 1, '%')],
      objects: [
        O('ppc', 'ppc', 300, 225, 540, 410, { maxA: 100, maxB: 80, bow: 2, nameA: 'Food', nameB: 'Machines' }, { pointA: 'A', pointB: 'B', growth: 'gr' }),
        readout('maxBBox', 680, 70, 'Most machines with this food', 'ppc.bOnCurve', '', 1, 210),
        readout('ocBox', 680, 135, 'Opportunity cost of 1 more food', 'ppc.opportunityCost', 'machines', 2, 210),
        text('legend', 680, 210, 210, 'Green: on the curve (efficient)\nOrange: inside (resources unused)\nRed: outside (not possible yet)', 11)
      ],
      controls: [slider('A'), slider('B'), slider('gr')],
      settings: { autoplay: false, speed: 1, showTime: false, showToolbar: false }
    })
  },
  {
    key: 'circular-flow', subject: 'economics', title: 'Circular flow of income',
    description: 'Money flows between households and firms. Add government, banks and the rest of the world: injections and leakages.',
    build: () => doc({
      variables: [V('C', 'Consumer spending', 60, 0, 100, 1), V('I', 'Investment', 10, 0, 40, 1), V('G', 'Government spending', 15, 0, 40, 1), V('X', 'Exports', 10, 0, 40, 1), V('M', 'Imports', 8, 0, 40, 1), V('gov', 'Government', 0, 0, 1, 1), V('bank', 'Banks', 0, 0, 1, 1), V('world', 'Rest of the world', 0, 0, 1, 1)],
      derived: [D('Y', 'National income', 'C + I*bank + G*gov + (X - M)*world', '', 0)],
      objects: [
        O('circularflow', 'flow', 400, 250, 740, 330, { labels: true }, { income: 'clamp(Y, 0, 100)', speed: '20 + Y*0.4', government: 'gov', banks: 'bank', foreign: 'world' }),
        readout('yBox', 400, 45, 'National income Y = C + I + G + (X - M)', 'Y', '', 0, 330)
      ],
      controls: [slider('C'), toggle('bank', 'Banks'), slider('I'), toggle('gov', 'Government'), slider('G'), toggle('world', 'Rest of the world'), slider('X'), slider('M')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },

  // ---------------- Chemistry, Biology & Agriculture ----------------
  {
    key: 'kinetic-theory', subject: 'chemistry', title: 'Particles and temperature',
    description: 'Heat a gas: its particles move faster and hit the walls more often (higher pressure).',
    build: () => doc({
      variables: [V('T', 'Temperature', 300, 50, 1000, 10, 'K'), V('n', 'Particles', 40, 5, 120, 1)],
      objects: [
        O('particles', 'gas', 300, 220, 420, 300, { state: 'gas', size: 5, color: '#7c3aed' }, { temperature: 'T', count: 'n' }),
        O('thermometer', 'thermo', 560, 220, 44, 220, { min: 0, max: 1000, unit: ' K', formula: 'T' }),
        O('burner', 'burner', 300, 410, 70, 70, { on: true, airHole: true }, { flame: 'T/10' }),
        readout('speedBox', 700, 120, 'Particle speed (relative)', 'gas.avgSpeed', '', 1, 170),
        readout('hitsBox', 700, 190, 'Hits on walls per second', 'gas.pressure', '', 0, 170)
      ],
      controls: [slider('T'), slider('n')],
      settings: { autoplay: true, speed: 1, showTime: false, showToolbar: true }
    })
  },
  {
    key: 'plant-growth', subject: 'biology', title: 'Plant growth: water, light and fertiliser',
    description: 'Grow a crop with different amounts of water, light and fertiliser. Too little or too much water both harm it.',
    build: () => doc({
      stage: { width: 800, height: 450, background: '#f0f9ff', grid: false, gridSize: 25 },
      variables: [V('water', 'Water', 60, 0, 100, 1, '%'), V('light', 'Sunlight', 70, 0, 100, 1, '%'), V('fert', 'Fertiliser', 30, 0, 100, 1, '%')],
      derived: [
        D('health', 'Health', 'clamp(100 - abs(water - 60)*1.6, 0, 100)', '%', 0),
        D('rate', 'Growth possible', 'clamp(min(water*1.4, light)*0.8 + fert*0.25, 0, 100)*health/100', '%', 0),
        D('grown', 'Grown so far', 'rate*min(1, t/8)', '%', 0)
      ],
      objects: [
        O('sun', 'sun', 90, 70, 100, 100, { spin: true }, { intensity: 'light' }),
        O('cloud', 'cloud', 620, 70, 170, 80, { range: 0 }, { darkness: 'water*0.6' }),
        O('rain', 'rain', 620, 160, 150, 100, {}, { intensity: 'water*0.7' }),
        O('soil', 'soil', 400, 400, 800, 110, { layers: 2, names: 'Topsoil,Subsoil', showGrass: false, showLabels: false }),
        O('plant', 'p1', 280, 260, 120, 230, { roots: false, flowers: true }, { growth: 'grown', health: 'health' }),
        O('plant', 'p2', 400, 260, 120, 230, { roots: false, flowers: true }, { growth: 'grown*0.95', health: 'health' }),
        O('plant', 'p3', 520, 260, 120, 230, { roots: false, flowers: true }, { growth: 'grown*0.9', health: 'health' }),
        readout('growBox', 700, 260, 'Growth', 'grown', '%', 0, 150),
        readout('healthBox', 700, 325, 'Health', 'health', '%', 0, 150)
      ],
      controls: [slider('water'), slider('light'), slider('fert')]
    })
  }
]

export const TEMPLATES: SimTemplate[] = [...BASE_TEMPLATES, ...MORE_TEMPLATES, ...TRADE_TEMPLATES, ...MODERN_TEMPLATES, ...DIGITAL_TEMPLATES]

/** Templates in groups for showing: those with no topic first (no heading), then one group per subject topic */
export function groupTemplates(list: SimTemplate[]): { key: string; subject: string; topic: string; items: SimTemplate[] }[] {
  const groups: { key: string; subject: string; topic: string; items: SimTemplate[] }[] = []
  for (const t of list) {
    const key = t.topic ? `${t.subject}:${t.topic}` : ''
    let g = groups.find(x => x.key === key)
    if (!g) { g = { key, subject: t.subject, topic: t.topic || '', items: [] }; groups.push(g) }
    g.items.push(t)
  }
  return groups.sort((a, b) => Number(!!a.key) - Number(!!b.key))
}

export const templateByKey = (key: string): SimTemplate | undefined => TEMPLATES.find(t => t.key === key)
