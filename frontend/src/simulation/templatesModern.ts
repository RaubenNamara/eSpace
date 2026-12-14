/**
 * Physics: Modern physics. Ready-made simulations on the photoelectric effect, cathode rays, X-rays,
 * radioactivity (half-life, penetration, deflection, decay series), energy levels and spectra,
 * Millikan's oil drop, nuclear fission and fusion (E = mc²) and Rutherford's alpha scattering.
 * Every number shown is worked out from real physics (constants in handy units: E = 1240/λ eV·nm,
 * 1 u = 931.5 MeV); where a picture is not to scale the simulation says so.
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
const rect = (name: string, x: number, y: number, w: number, h: number, fill: string, stroke: string, label = '', bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject =>
  O('rect', name, x, y, w, h, { fill, stroke, strokeWidth: 2, radius: 6, label }, bind, extra)
const ball = (name: string, x: number, y: number, size: number, fill: string, label = '', bind: Record<string, string> = {}): SimObject =>
  O('ellipse', name, x, y, size, size, { fill, stroke: '#334155', strokeWidth: 1.5, label }, bind)
const arrow = (name: string, x: number, y: number, w: number, color: string, props: Record<string, PropValue> = {}, bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject =>
  O('arrow', name, x, y, w, 20, { color, width: 3, ...props }, bind, extra)
const plane = (name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue>, bind: Record<string, string> = {}): SimObject => O('cartesian', name, x, y, w, h, props, bind)
const pt = (name: string, planeName: string, px: string, py: string, props: Record<string, PropValue> = {}): SimObject =>
  O('point', name, 0, 0, 14, 14, { plane: planeName, name: '', showCoords: false, color: '#dc2626', size: 6, ...props }, { px, py })
const graph = (name: string, x: number, y: number, w: number, h: number, title: string, more: Record<string, PropValue>): SimObject =>
  O('graph', name, x, y, w, h, { title, mode: 'time', x: 't', auto: true, maxPoints: 500, ...more })
const still = { autoplay: false, speed: 1, showTime: false, showToolbar: false }
const running = { autoplay: true, speed: 1, showTime: false, showToolbar: true }

function doc(parts: Partial<SimDoc>): SimDoc {
  const d = emptyDoc()
  return { ...d, ...parts, stage: { ...d.stage, ...(parts.stage || {}) }, settings: { ...d.settings, ...(parts.settings || {}) } }
}
const stage = (background: string) => ({ width: 800, height: 450, background, grid: false, gridSize: 25 })
const P = { subject: 'physics', topic: 'Modern physics' } as const

/** atomic number -> symbol and name (for the decay series) */
const ELEMENTS: [number, string, string][] = [
  [74, 'W', 'Tungsten'], [75, 'Re', 'Rhenium'], [76, 'Os', 'Osmium'], [77, 'Ir', 'Iridium'], [78, 'Pt', 'Platinum'], [79, 'Au', 'Gold'],
  [80, 'Hg', 'Mercury'], [81, 'Tl', 'Thallium'], [82, 'Pb', 'Lead'], [83, 'Bi', 'Bismuth'], [84, 'Po', 'Polonium'], [85, 'At', 'Astatine'],
  [86, 'Rn', 'Radon'], [87, 'Fr', 'Francium'], [88, 'Ra', 'Radium'], [89, 'Ac', 'Actinium'], [90, 'Th', 'Thorium'], [91, 'Pa', 'Protactinium'],
  [92, 'U', 'Uranium'], [93, 'Np', 'Neptunium'], [94, 'Pu', 'Plutonium'], [95, 'Am', 'Americium'], [96, 'Cm', 'Curium'], [97, 'Bk', 'Berkelium'], [98, 'Cf', 'Californium']
]
/** colour bands of the spectrum: [from nm, to nm, fill, name] */
const BANDS: [number, number, string, string][] = [
  [0, 380, '#ddd6fe', 'Ultraviolet (cannot be seen)'], [380, 450, '#c4b5fd', 'Violet light'], [450, 495, '#93c5fd', 'Blue light'],
  [495, 570, '#86efac', 'Green light'], [570, 590, '#fde047', 'Yellow light'], [590, 620, '#fdba74', 'Orange light'],
  [620, 750, '#fca5a5', 'Red light'], [750, 1e9, '#fecaca', 'Infrared (cannot be seen)']
]
const SERIES = ['Lyman series (falls to n = 1): ultraviolet', 'Balmer series (falls to n = 2): visible light', 'Paschen series (falls to n = 3): infrared',
  'Brackett series (falls to n = 4): infrared', 'Pfund series (falls to n = 5): infrared', 'Humphreys series (falls to n = 6): infrared']

/** the order 100 atoms decay in: a fixed shuffle so it looks random but is the same every time */
const ORDER: number[] = (() => {
  const a = Array.from({ length: 100 }, (_, i) => i)
  let seed = 7
  for (let i = 99; i > 0; i--) { seed = (seed * 1103515245 + 12345) % 2147483648; const j = seed % (i + 1); [a[i], a[j]] = [a[j], a[i]] }
  return a
})()

const MODERN_ADVANCED: SimTemplate[] = [
  {
    key: 'modern-photoelectric', ...P, title: 'The photoelectric effect',
    description: 'Shine light on a metal. Electrons come out only if one photon has more energy than the work function, however bright the light. KE max = hf - φ.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [
        V('phi', 'Work function of the metal', 2.3, 1.5, 6, 0.05, 'eV'),
        V('lam', 'Wavelength of the light', 400, 150, 700, 5, 'nm'), V('bright', 'Brightness of the light', 5, 1, 10, 1)
      ],
      derived: [
        D('eph', 'Energy of one photon', '1240/lam', 'eV', 2),
        D('fr', 'Frequency of the light', '3000/lam', '× 10¹⁴ Hz', 2),
        D('f0', 'Threshold frequency', 'phi*2.418', '× 10¹⁴ Hz', 2),
        D('kmax', 'Most kinetic energy of an electron', 'max(0, 1240/lam - phi)', 'eV', 2),
        D('emit', 'Electrons come out', '1240/lam > phi ? 1 : 0', '', 0),
        D('vmax', 'Speed of the fastest electrons', '5.93*sqrt(max(0, 1240/lam - phi))', '× 10⁵ m/s', 2)
      ],
      objects: [
        rect('tube', 320, 255, 400, 230, '#ffffff', '#94a3b8'),
        text('vac', 320, 160, 200, 'Vacuum', 11, { color: '#64748b' }),
        rect('lamp', 105, 75, 110, 50, '#fef9c3', '#ca8a04', 'Light'),
        arrow('beam', 140, 165, 120, '#eab308', { width: 4, flow: true }, { flowSpeed: '20 + bright*8' }, { rotation: 72 }),
        rect('metal', 175, 255, 18, 170, '#94a3b8', '#334155'),
        rect('coll', 465, 255, 14, 170, '#cbd5e1', '#334155'),
        text('lm', 175, 355, 110, 'Metal plate', 11, { bold: true }), text('lc', 465, 355, 110, 'Collector', 11, { bold: true }),
        ...[0, 1, 2, 3, 4, 5, 6, 7, 8, 9].map(k => when(ball(`el${k}`, 190, 200, 11, '#2563eb', '', {
          x: `190 + mod(t*(30 + 70*sqrt(kmax)) + ${k * 29}, 265)`, y: `${185 + (k * 37) % 140}`
        }), `emit and ${k} < bright`)),
        when(text('yes', 320, 30, 600, 'Electrons come out at once. Brighter light gives more electrons, not faster ones', 13, { bold: true, color: '#15803d' }), 'emit'),
        when(text('no', 320, 30, 600, 'No electrons, however bright the light: one photon has less energy than the work function', 13, { bold: true, color: '#b91c1c' }), 'not emit'),
        plane('kg', 665, 150, 250, 220, { xMin: 0, xMax: 16, yMin: -6, yMax: 6, f1: '0.4136*x - phi', fc1: '#7c3aed', fl1: 'hf - φ', xLabel: 'f (× 10¹⁴ Hz)', yLabel: 'KE max (eV)', numbers: true, grid: true }),
        pt('now', 'kg', 'fr', '1240/lam - phi'),
        readout('frBox', 665, 300, 'Frequency of the light', 'fr', '× 10¹⁴ Hz', 2, 200),
        readout('f0Box', 665, 365, 'Threshold frequency f₀', 'f0', '× 10¹⁴ Hz', 2, 200),
        readout('ephBox', 105, 412, 'Energy of one photon', 'eph', 'eV', 2, 180),
        readout('kBox', 300, 412, 'KE of fastest electrons', 'kmax', 'eV', 2, 180),
        readout('vsBox', 495, 412, 'Stopping potential', 'kmax', 'V', 2, 180)
      ],
      controls: [
        select('phi', 'Metal', [['Caesium (2.1 eV)', 2.1], ['Sodium (2.3 eV)', 2.3], ['Calcium (2.9 eV)', 2.9], ['Zinc (4.3 eV)', 4.3], ['Copper (4.7 eV)', 4.7]]),
        slider('lam'), slider('bright')
      ],
      settings: running
    })
  },
  {
    key: 'modern-cathode-ray-tube', ...P, title: 'Cathode rays: the cathode ray tube',
    description: 'A hot cathode gives off electrons (thermionic emission). The anode speeds them up and the plates bend the beam. Spot movement = V_d L D / (2 d V_a).',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [
        V('heater', 'Heater on', 1, 0, 1, 1), V('va', 'Accelerating voltage (anode)', 2000, 500, 5000, 50, 'V'),
        V('vd', 'Voltage on the deflecting plates', 60, -200, 200, 5, 'V')
      ],
      derived: [
        D('spd', 'Electron speed', '0.0593*sqrt(va)', '× 10⁷ m/s', 2),
        D('defl', 'Spot moves up by', '20*vd/va', 'cm', 2),
        D('ys', 'Height of the spot on the stage', '220 - 360*vd/va', '', 0)
      ],
      objects: [
        rect('tube', 395, 220, 700, 260, '#f1f5f9', '#64748b', '', {}, { props: { fill: '#f1f5f9', stroke: '#64748b', strokeWidth: 2, radius: 30, label: '' } }),
        rect('cath', 70, 220, 26, 70, '#fb923c', '#9a3412', 'C'),
        when(text('hot', 70, 275, 120, 'Hot cathode', 11, { bold: true, color: '#c2410c' }), 'heater'),
        when(text('cold', 70, 275, 120, 'Cold cathode', 11, { bold: true, color: '#475569' }), 'not heater'),
        rect('an1', 170, 185, 12, 50, '#475569', '#1e293b'), rect('an2', 170, 255, 12, 50, '#475569', '#1e293b'),
        text('anT', 170, 310, 130, 'Anode +{va} V', 11, { bold: true }),
        rect('topP', 340, 180, 80, 10, '#dc2626', '#7f1d1d'), rect('botP', 340, 260, 80, 10, '#2563eb', '#1e3a8a'),
        text('topV', 340, 160, 120, 'Top plate {vd} V', 11, { bold: true }), text('botV', 340, 282, 120, 'Bottom plate 0 V', 11),
        rect('screen', 705, 220, 14, 250, '#bbf7d0', '#15803d'),
        text('scT', 705, 362, 120, 'Fluorescent screen', 11, { bold: true }),
        when(arrow('beam1', 212, 220, 250, '#16a34a', { flow: true, dashed: true }, { flowSpeed: '10 + spd*20' }), 'heater'),
        when(arrow('beam2', 520, 220, 360, '#16a34a', { flow: true, dashed: true }, { y: '(220 + ys)/2', w: 'hypot(360, ys - 220)', rotation: 'atand((ys - 220)/360)', flowSpeed: '10 + spd*20' }), 'heater'),
        when(ball('spot', 705, 220, 18, '#22c55e', '', { y: 'ys' }), 'heater'),
        when(text('mOn', 400, 32, 760, 'Electrons from the hot cathode are pulled to the anode and fly on to the screen, where they make it glow', 13, { bold: true, color: '#15803d' }), 'heater'),
        when(text('mOff', 400, 32, 760, 'Heater off: no electrons. The cathode must be hot to give off electrons (thermionic emission)', 13, { bold: true, color: '#b91c1c' }), 'not heater'),
        readout('vBox', 110, 405, 'Electron speed', 'spd', '× 10⁷ m/s', 2, 190),
        readout('dBox', 310, 405, 'Spot moves up by', 'defl', 'cm', 2, 190),
        readout('kBox', 510, 405, 'Energy of each electron', 'va', 'eV', 0, 190),
        text('n', 705, 410, 180, 'Plates 4 cm long, 2 cm apart, screen 20 cm away. Cathode rays are fast electrons: negative, straight lines, bent by fields', 9, { color: '#475569' })
      ],
      controls: [toggle('heater', 'Heater on'), slider('va'), slider('vd')],
      settings: running
    })
  },
  {
    key: 'modern-xray-tube', ...P, title: 'X-rays: the X-ray tube and its spectrum',
    description: 'Fast electrons hit a metal target. A higher voltage gives shorter wavelengths (λmin = hc/eV, harder X-rays); more current gives more X-rays. Most of the energy becomes heat.',
    build: () => doc({
      stage: stage('#faf5ff'),
      variables: [
        V('kv', 'Tube voltage', 50, 10, 150, 1, 'kV'), V('ima', 'Tube current', 10, 1, 30, 1, 'mA'),
        V('tgt', 'Target metal', 1, 1, 2, 1)
      ],
      derived: [
        D('zt', 'Atomic number of the target', 'tgt == 1 ? 74 : 42', '', 0),
        D('lmin', 'Shortest wavelength', '1.24/kv', 'nm', 4),
        D('pin', 'Electrical power in', 'kv*ima', 'W', 0),
        D('eff', 'Share that becomes X-rays', '0.0001*zt*kv', '%', 2),
        D('xp', 'X-ray power', '0.000001*zt*kv*kv*ima', 'W', 2),
        D('heat', 'Heat made in the target', 'kv*ima - 0.000001*zt*kv*kv*ima', 'W', 0),
        D('edge', 'Voltage needed for the line spectrum', 'tgt == 1 ? 69.5 : 20', 'kV', 1),
        D('la', 'K-alpha line', 'tgt == 1 ? 0.0209 : 0.0709', 'nm', 4),
        D('lb', 'K-beta line', 'tgt == 1 ? 0.0184 : 0.0632', 'nm', 4),
        D('pk', 'Height of the smooth curve', 'ima*zt*0.148/((1.24/kv)^3)', '', 0)
      ],
      objects: [
        text('top', 400, 24, 760, 'Higher voltage: shorter wavelengths, harder (more penetrating) X-rays. More current: more X-rays of the same wavelengths', 12, { bold: true }),
        rect('glass', 200, 150, 340, 120, '#ffffff', '#a78bfa', '', {}, { props: { fill: '#ffffff', stroke: '#a78bfa', strokeWidth: 2, radius: 50, label: '' } }),
        rect('fil', 60, 150, 16, 50, '#fb923c', '#9a3412'), text('filT', 60, 195, 100, 'Hot cathode', 10, { bold: true }),
        arrow('eBeam', 175, 150, 180, '#2563eb', { flow: true, dashed: true }, { flowSpeed: '10 + ima*3' }),
        rect('target', 300, 150, 18, 70, '#94a3b8', '#334155', '', {}, { rotation: 45 }),
        when(text('tW', 300, 75, 140, 'Tungsten target', 10, { bold: true }), 'tgt == 1'),
        when(text('tMo', 300, 75, 140, 'Molybdenum target', 10, { bold: true }), 'tgt == 2'),
        arrow('xr', 300, 270, 90, '#7c3aed', { flow: true, dashed: true, width: 4 }, { flowSpeed: '10 + xp*2' }, { rotation: 90 }),
        text('xrT', 380, 290, 100, 'X-rays', 12, { bold: true, color: '#7c3aed' }),
        text('effT', 200, 335, 380, 'Only {roundto(eff, 2)}% of the electrons\' energy becomes X-rays: the target needs cooling', 11),
        plane('spec', 600, 165, 360, 260, { xMin: 0, xMax: 0.15, yMin: 0, yMax: 100, f1: 'x > lmin ? ima*zt*(1/lmin - 1/x)/(x^2) + (kv > edge ? pk*(0.9*exp(-((x - la)/0.0012)^2) + 0.45*exp(-((x - lb)/0.0012)^2)) : 0) : 0', fc1: '#7c3aed', fl1: '', xLabel: 'Wavelength (nm)', yLabel: 'Intensity', numbers: false, grid: true }, { yMax: 'pk*2.4' }),
        when(text('lines', 600, 310, 360, 'Sharp peaks: the target\'s own line spectrum (needs over {edge} kV)', 11, { bold: true, color: '#7c3aed' }), 'kv > edge'),
        when(text('noLines', 600, 310, 360, 'No sharp peaks yet: the line spectrum needs over {edge} kV', 11, { color: '#475569' }), 'kv <= edge'),
        readout('lBox', 100, 405, 'Shortest wavelength', 'lmin', 'nm', 4, 185),
        readout('pBox', 300, 405, 'Power in', 'pin', 'W', 0, 185),
        readout('xBox', 500, 405, 'X-ray power', 'xp', 'W', 2, 185),
        readout('hBox', 700, 405, 'Heat in the target', 'heat', 'W', 0, 185)
      ],
      controls: [select('tgt', 'Target', [['Tungsten (Z = 74)', 1], ['Molybdenum (Z = 42)', 2]]), slider('kv'), slider('ima')],
      settings: running
    })
  },
  {
    key: 'modern-half-life', ...P, title: 'Radioactive decay and half-life',
    description: 'Start with 100 radioactive atoms. In every half-life, half of the atoms left decay. Watch the count, the activity and the decay curve. N = N₀ (½)^(t / T½).',
    build: () => doc({
      stage: stage('#fffbeb'),
      variables: [V('hl', 'Half-life', 5, 1, 20, 1, 'min')],
      derived: [
        D('nleft', 'Atoms not yet decayed', '100*0.5^(t/hl)', '', 1),
        D('halves', 'Half-lives gone by', 't/hl', '', 2),
        D('act', 'Activity', '100*0.5^(t/hl)*0.693/hl', 'decays/min', 1),
        D('mins', 'Time', 't', 'min', 1)
      ],
      objects: [
        text('title', 220, 40, 420, 'Parent atoms (orange) decay into daughter atoms (grey)', 13, { bold: true }),
        ...Array.from({ length: 100 }, (_, i) => {
          const r = ORDER[i], x = 58 + (i % 10) * 36, y = 85 + Math.floor(i / 10) * 29
          return [
            when(ball(`p${i}`, x, y, 22, '#f59e0b'), `${r} < nleft`),
            when(ball(`d${i}`, x, y, 22, '#cbd5e1'), `${r} >= nleft`)
          ]
        }).flat(),
        graph('curve', 610, 200, 360, 300, 'Atoms left against time', { y1: 'nleft', n1: 'Atoms left', c1: '#d97706', y2: 'act', n2: 'Activity (per min)', c2: '#2563eb', xLabel: 'Time (min)', yLabel: '' }),
        readout('tBox', 100, 405, 'Time', 'mins', 'min', 1, 170),
        readout('nBox', 280, 405, 'Atoms left', 'nleft', '', 1, 170),
        readout('hBox', 460, 405, 'Half-lives gone by', 'halves', '', 2, 170),
        readout('aBox', 660, 405, 'Activity', 'act', 'decays/min', 1, 200),
        text('n', 610, 368, 360, '1 second here = 1 minute. Real decay is random: this shows the average', 10, { color: '#475569' })
      ],
      controls: [slider('hl'), button('reset', 'Start again')],
      settings: running,
      rules: [rule('t >= 6*hl', 'pause')]
    })
  },
  {
    key: 'modern-penetration', ...P, title: 'Alpha, beta and gamma: how far they go',
    description: 'Put paper, aluminium or lead between a source and a counter. Alpha is stopped by paper or a few cm of air, beta by a few mm of aluminium; lead only reduces gamma.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [
        V('rad', 'Radiation', 1, 1, 3, 1), V('absb', 'Absorber', 0, 0, 3, 1),
        V('dist', 'Distance from the source to the counter', 3, 1, 30, 0.5, 'cm')
      ],
      derived: [
        D('detX', 'Where the counter is', '90 + dist*18', '', 0),
        D('absX', 'Where the absorber is', '90 + dist*9', '', 0),
        D('stopped', 'Stopped by the absorber', '(absb >= 1 and rad == 1) or (absb >= 2 and rad == 2) ? 1 : 0', '', 0),
        D('endX', 'How far it gets', 'min(rad == 1 ? 90 + 5*18 : 2000, stopped ? 90 + dist*9 : 90 + dist*18)', '', 0),
        D('reach', 'Reaches the counter', 'endX >= detX ? 1 : 0', '', 0),
        D('sp', 'Speed of the dots', 'rad == 1 ? 60 : (rad == 2 ? 160 : 320)', '', 0),
        D('rate', 'Count rate (example)', '25 + reach*(rad == 3 and absb == 3 ? 400 : 1600)', 'counts/min', 0)
      ],
      objects: [
        rect('src', 60, 200, 50, 60, '#fde68a', '#b45309', 'Source'),
        when(rect('paper', 140, 200, 5, 110, '#fef3c7', '#a16207', '', { x: 'absX' }), 'absb == 1'),
        when(rect('alu', 140, 200, 10, 110, '#cbd5e1', '#475569', '', { x: 'absX' }), 'absb == 2'),
        when(rect('lead', 140, 200, 26, 110, '#334155', '#0f172a', '', { x: 'absX' }), 'absb == 3'),
        when(text('pT', 140, 275, 90, 'Paper', 11, { bold: true }, ), 'absb == 1'),
        when(text('aT', 140, 275, 110, 'Aluminium 3 mm', 11, { bold: true }), 'absb == 2'),
        when(text('lT', 140, 275, 90, 'Lead 2 cm', 11, { bold: true }), 'absb == 3'),
        rect('gm', 160, 200, 70, 40, '#e0e7ff', '#4338ca', 'Counter', { x: 'detX + 35' }),
        ...[0, 1, 2, 3, 4, 5, 6, 7].flatMap(k => {
          const x = `90 + mod(t*sp + ${k * 47}, max(1, endX - 90))`, y = `${200 + ((k * 13) % 5 - 2) * 9}`
          return [
            when(ball(`al${k}`, 90, 200, 12, '#ef4444', '', { x, y }), 'rad == 1'),
            when(ball(`be${k}`, 90, 200, 8, '#2563eb', '', { x, y }), 'rad == 2'),
            when(ball(`ga${k}`, 90, 200, 6, '#16a34a', '', { x, y }), 'rad == 3')
          ]
        }),
        text('dT', 330, 250, 300, 'Source to counter: {dist} cm', 11, { color: '#475569' }),
        when(text('rY', 400, 40, 760, 'The radiation reaches the counter', 14, { bold: true, color: '#15803d' }), 'reach'),
        when(text('rN', 400, 40, 760, 'Stopped before the counter: only background radiation is counted', 14, { bold: true, color: '#b91c1c' }), 'not reach'),
        when(text('iA', 330, 345, 560, 'Alpha (α): a helium nucleus (2 protons + 2 neutrons), charge +2. Very strongly ionising. Stopped by paper or about 5 cm of air', 12, { background: '#ffffff' }), 'rad == 1'),
        when(text('iB', 330, 345, 560, 'Beta (β): a fast electron from the nucleus, charge -1. Ionising. Goes through paper; stopped by a few mm of aluminium', 12, { background: '#ffffff' }), 'rad == 2'),
        when(text('iG', 330, 345, 560, 'Gamma (γ): an electromagnetic wave, no charge and no mass. Weakly ionising. Only reduced by thick lead or concrete', 12, { background: '#ffffff' }), 'rad == 3'),
        readout('cBox', 700, 345, 'Count rate', 'rate', 'counts/min', 0, 170),
        text('n', 700, 400, 170, 'Example numbers: background is about 25 counts a minute', 10, { color: '#475569' })
      ],
      controls: [
        select('rad', 'Radiation', [['Alpha (α)', 1], ['Beta (β)', 2], ['Gamma (γ)', 3]]),
        select('absb', 'Absorber', [['Nothing (air only)', 0], ['Paper', 1], ['Aluminium 3 mm', 2], ['Lead 2 cm', 3]]),
        slider('dist')
      ],
      settings: running
    })
  },
  {
    key: 'modern-deflection', ...P, title: 'Alpha, beta and gamma in electric and magnetic fields',
    description: 'Alpha (positive) and beta (negative) bend opposite ways in a field; beta, being much lighter, bends far more. Gamma has no charge and goes straight.',
    build: () => doc({
      stage: stage('#ffffff'),
      variables: [V('fld', 'Field', 1, 0, 2, 1), V('strength', 'Field strength', 5, 0, 10, 0.5), V('flip', 'Turn the field round', 0, 0, 1, 1)],
      derived: [
        D('sg', 'Which way alpha bends', '(fld == 1 ? -1 : 1)*(flip ? -1 : 1)', '', 0),
        D('kf', 'Field used', 'fld == 0 ? 0 : strength', '', 1)
      ],
      objects: [
        plane('paths', 330, 230, 560, 360, { xMin: 0, xMax: 10, yMin: -5, yMax: 5, f1: 'sg*0.004*kf*x^2', fc1: '#dc2626', fl1: 'α', f2: '-sg*0.05*kf*x^2', fc2: '#2563eb', fl2: 'β', f3: '0', fc3: '#16a34a', fl3: 'γ', grid: false, numbers: false, xLabel: '', yLabel: '', background: '#f8fafc' }),
        when(rect('pTop', 330, 40, 560, 12, '#fecaca', '#dc2626', '+  +  +  +  +  +  +  +'), 'fld == 1 and not flip'),
        when(rect('nBot', 330, 420, 560, 12, '#bfdbfe', '#2563eb', '-  -  -  -  -  -  -  -'), 'fld == 1 and not flip'),
        when(rect('nTop', 330, 40, 560, 12, '#bfdbfe', '#2563eb', '-  -  -  -  -  -  -  -'), 'fld == 1 and flip'),
        when(rect('pBot', 330, 420, 560, 12, '#fecaca', '#dc2626', '+  +  +  +  +  +  +  +'), 'fld == 1 and flip'),
        ...[0, 1, 2, 3].map(r => when(text(`bIn${r}`, 330, 90 + r * 95, 520, '×              ×              ×              ×              ×', 16, { color: '#94a3b8' }), 'fld == 2 and not flip')),
        ...[0, 1, 2, 3].map(r => when(text(`bOut${r}`, 330, 90 + r * 95, 520, '•              •              •              •              •', 16, { color: '#94a3b8' }), 'fld == 2 and flip')),
        when(text('fE', 710, 40, 170, 'Electric field between charged plates', 12, { bold: true }), 'fld == 1'),
        when(text('fBi', 710, 40, 170, 'Magnetic field into the page (×)', 12, { bold: true }), 'fld == 2 and not flip'),
        when(text('fBo', 710, 40, 170, 'Magnetic field out of the page (•)', 12, { bold: true }), 'fld == 2 and flip'),
        when(text('fN', 710, 40, 170, 'No field: all go straight', 12, { bold: true }), 'fld == 0'),
        rect('src', 30, 230, 56, 44, '#fde68a', '#b45309', 'Source'),
        text('kA', 710, 130, 170, 'α: positive and heavy, bends a little', 12, { bold: true, color: '#dc2626' }),
        text('kB', 710, 190, 170, 'β: negative and very light, bends a lot, the other way', 12, { bold: true, color: '#2563eb' }),
        text('kG', 710, 250, 170, 'γ: no charge, goes straight on', 12, { bold: true, color: '#16a34a' }),
        when(text('rE', 710, 330, 170, 'In an electric field α bends towards the negative plate, β towards the positive plate', 11), 'fld == 1'),
        when(text('rB', 710, 330, 170, 'In a magnetic field the force is at right angles to the motion (Fleming\'s left-hand rule)', 11), 'fld == 2'),
        text('n', 710, 410, 170, 'Not to scale: β really bends far more than shown', 10, { color: '#475569' })
      ],
      controls: [select('fld', 'Field', [['No field', 0], ['Electric field', 1], ['Magnetic field', 2]]), slider('strength'), toggle('flip', 'Turn the field round')],
      settings: still
    })
  },
  {
    key: 'modern-decay-series', ...P, title: 'Radioactive decay series: uranium to lead',
    description: 'Each alpha decay takes 4 off the mass number and 2 off the atomic number; each beta decay adds 1 to the atomic number. Find how many of each turn U-238 into Pb-206.',
    build: () => doc({
      stage: stage('#f0fdf4'),
      variables: [V('par', 'Starting nucleus', 1, 1, 2, 1), V('na', 'Alpha decays', 0, 0, 8, 1), V('nb', 'Beta decays', 0, 0, 6, 1)],
      derived: [
        D('A0', 'Mass number at the start', 'par == 1 ? 238 : 232', '', 0),
        D('Z0', 'Atomic number at the start', 'par == 1 ? 92 : 90', '', 0),
        D('mA', 'Mass number A', 'A0 - 4*na', '', 0),
        D('zN', 'Atomic number Z', 'Z0 - 2*na + nb', '', 0),
        D('nN', 'Neutrons N', 'A0 - 4*na - (Z0 - 2*na + nb)', '', 0)
      ],
      objects: [
        rect('card', 200, 150, 300, 170, '#ffffff', '#15803d'),
        ...ELEMENTS.flatMap(([z, sym, name]) => [
          when(text(`s${z}`, 200, 125, 280, `${sym}-{mA}`, 40, { bold: true, color: '#14532d' }), `zN == ${z}`),
          when(text(`e${z}`, 200, 190, 280, `${name} (Z = ${z})`, 14), `zN == ${z}`)
        ]),
        text('nums', 200, 270, 360, 'A = {mA} · Z = {zN} · neutrons = {nN}', 14, { bold: true }),
        text('ruleA', 200, 330, 380, 'Alpha decay: A goes down 4, Z goes down 2 (the nucleus throws out ⁴₂He)', 12, { align: 'left' }),
        text('ruleB', 200, 370, 380, 'Beta decay: A stays the same, Z goes up 1 (a neutron becomes a proton and an electron)', 12, { align: 'left' }),
        when(text('endU', 400, 425, 760, 'Lead-206 is stable: the uranium-238 series ends here after 8 alpha and 6 beta decays', 13, { bold: true, color: '#15803d' }), 'par == 1 and na == 8 and nb == 6'),
        when(text('endTh', 400, 425, 760, 'Lead-208 is stable: the thorium-232 series ends here after 6 alpha and 4 beta decays', 13, { bold: true, color: '#15803d' }), 'par == 2 and na == 6 and nb == 4'),
        plane('chart', 600, 200, 330, 320, { xMin: 72, xMax: 100, yMin: 116, yMax: 150, grid: true, numbers: true, xLabel: 'Z (protons)', yLabel: 'N (neutrons)', f1: '', f2: '', f3: '' }),
        pt('start', 'chart', 'Z0', 'A0 - Z0', { color: '#94a3b8' }),
        pt('nuc', 'chart', 'zN', 'nN', { color: '#dc2626', size: 8 }),
        text('ch', 600, 30, 330, 'Grey: where it started · red: now', 11, { color: '#475569' })
      ],
      controls: [select('par', 'Start with', [['Uranium-238', 1], ['Thorium-232', 2]]), slider('na'), slider('nb')],
      settings: still
    })
  },
  {
    key: 'modern-energy-levels', ...P, title: 'Energy levels and line spectra of hydrogen',
    description: 'An electron falling from a higher to a lower level gives out one photon: E = E upper - E lower, λ = hc/E. See the Lyman, Balmer and Paschen series and the colour of each line.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('nU', 'Upper level n', 3, 2, 7, 1), V('nL', 'Lower level n', 2, 1, 6, 1)],
      derived: [
        D('ok', 'Upper is above lower', 'nU > nL ? 1 : 0', '', 0),
        D('dE', 'Photon energy', 'nU > nL ? 13.6*(1/nL^2 - 1/nU^2) : 0', 'eV', 2),
        D('wl', 'Wavelength', 'nU > nL ? 1240/(13.6*(1/nL^2 - 1/nU^2)) : 0', 'nm', 0),
        D('yU', 'Height of the upper level', '60 + 340/nU^2', '', 0),
        D('yL', 'Height of the lower level', '60 + 340/nL^2', '', 0)
      ],
      objects: [
        text('ttl', 230, 28, 400, 'Energy levels of the hydrogen atom', 14, { bold: true }),
        rect('inf', 260, 60, 300, 2, '#94a3b8', '#94a3b8'), text('infT', 60, 52, 110, 'n = ∞  0 eV', 10, { align: 'left' }),
        ...[1, 2, 3, 4, 5, 6, 7].map(n => rect(`lv${n}`, 260, 60 + 340 / (n * n), 300, 3, '#334155', '#334155')),
        ...[1, 2, 3, 4].map(n => text(`lt${n}`, 60, 60 + 340 / (n * n) + (n === 4 ? 6 : 0), 110, `n = ${n}  ${(-13.6 / (n * n)).toFixed(2)} eV`, 11, { align: 'left', bold: n === 1 })),
        text('lt5', 60, 72, 110, 'n = 5, 6, 7 …', 9, { align: 'left', color: '#475569' }),
        when(arrow('jump', 250, 200, 100, '#7c3aed', { width: 4 }, { y: '(yU + yL)/2', w: 'max(4, yL - yU)' }, { rotation: 90 }), 'ok'),
        when(arrow('photon', 470, 200, 95, '#7c3aed', { flow: true, dashed: true }, { y: '(yU + yL)/2' }), 'ok'),
        when(O('text', 'phT', 490, 200, 150, 26, { text: 'photon {round(wl)} nm', fontSize: 11, color: '#7c3aed', bold: true, align: 'center', background: '', decimals: 0 }, { y: '(yU + yL)/2 - 20' }), 'ok'),
        ...BANDS.map(([lo, hi, fill, name], i) => when(rect(`band${i}`, 650, 120, 240, 70, fill, '#334155', name), `ok and wl >= ${lo} and wl < ${hi}`)),
        when(text('bad', 650, 120, 240, 'Choose an upper level above the lower level', 13, { bold: true, color: '#b91c1c' }), 'not ok'),
        ...SERIES.map((s, i) => when(text(`ser${i}`, 650, 210, 240, s, 12, { bold: true }), `ok and nL == ${i + 1}`)),
        readout('eBox', 650, 280, 'Photon energy', 'dE', 'eV', 2, 220),
        readout('wBox', 650, 345, 'Wavelength', 'wl', 'nm', 0, 220),
        text('frm', 400, 425, 760, 'E = -13.6 / n² eV · photon energy = E upper - E lower · λ = 1240 / E (in nm)', 12, { color: '#334155' })
      ],
      controls: [slider('nU'), slider('nL')],
      settings: still
    })
  },
  {
    key: 'modern-millikan', ...P, title: "Millikan's oil drop: the charge on an electron",
    description: 'A charged oil drop between two plates. Change the voltage until the electric force balances the weight: q = mgd / V. Every charge is a whole number of e = 1.6 × 10⁻¹⁹ C.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [
        V('vp', 'Voltage across the plates', 300, 0, 1000, 5, 'V'), V('nq', 'Electrons on the drop', 3, 1, 6, 1),
        V('rr', 'Radius of the drop', 1, 0.6, 2, 0.05, 'µm'), V('gap', 'Distance between the plates', 5, 3, 10, 0.5, 'mm')
      ],
      derived: [
        D('mass15', 'Mass of the drop', '4/3*pi*rr^3*0.9', '× 10⁻¹⁵ kg', 2),
        D('wt', 'Weight of the drop', '4/3*pi*rr^3*0.9*0.981', '× 10⁻¹⁴ N', 2),
        D('fe', 'Electric force up', 'nq*1.6*vp/gap/100', '× 10⁻¹⁴ N', 2),
        D('vbal', 'Voltage that holds the drop still', '4/3*pi*rr^3*0.9*0.981*gap*100/(nq*1.6)', 'V', 0),
        D('vel', 'Drop speed (up is +)', '0.0295*(fe - wt)/rr', 'mm/s', 3),
        D('dy', 'Height of the drop on the stage', 'clamp(230 - 0.0295*(fe - wt)/rr*(240/gap)*t*5, 125, 335)', '', 0)
      ],
      objects: [
        text('spray', 300, 40, 300, 'Oil spray above: tiny drops pick up charge', 11, { color: '#475569' }),
        rect('topP', 300, 110, 360, 12, '#fecaca', '#dc2626', '+ {vp} V'),
        rect('botP', 300, 350, 360, 12, '#bfdbfe', '#2563eb', '0 V'),
        ball('drop', 300, 230, 16, '#f59e0b', '', { y: 'dy' }),
        arrow('fUp', 300, 230, 60, '#dc2626', { label: '' }, { w: 'clamp(60*fe/wt, 4, 110)', y: 'dy - 12 - clamp(60*fe/wt, 4, 110)/2' }, { rotation: -90 }),
        arrow('fDown', 300, 230, 60, '#334155', { label: '' }, { y: 'dy + 42' }, { rotation: 90 }),
        O('text', 'fUpT', 380, 200, 130, 24, { text: 'Electric force qV/d', fontSize: 10, color: '#dc2626', bold: true, align: 'left', background: '', decimals: 2 }, { y: 'dy - 30' }),
        O('text', 'fDnT', 380, 260, 130, 24, { text: 'Weight mg', fontSize: 10, color: '#0f172a', bold: true, align: 'left', background: '', decimals: 2 }, { y: 'dy + 42' }),
        when(text('bal', 300, 390, 560, 'Balanced: electric force = weight, the drop stays still. Then q = mgd / V', 13, { bold: true, color: '#15803d' }), 'abs(fe - wt) < 0.03*wt'),
        when(text('up', 300, 390, 560, 'Electric force is bigger than the weight: the drop rises', 13, { bold: true, color: '#b45309' }), 'fe - wt >= 0.03*wt'),
        when(text('down', 300, 390, 560, 'Weight is bigger than the electric force: the drop falls', 13, { bold: true, color: '#1d4ed8' }), 'wt - fe >= 0.03*wt'),
        text('n', 300, 428, 560, 'Charge is always a whole number × 1.6 × 10⁻¹⁹ C. Drop shown moving 5 times faster', 10, { color: '#475569' }),
        readout('wBox', 680, 50, 'Weight mg', 'wt', '× 10⁻¹⁴ N', 2, 200),
        readout('fBox', 680, 115, 'Electric force qV/d', 'fe', '× 10⁻¹⁴ N', 2, 200),
        readout('vBox', 680, 180, 'Drop speed (up is +)', 'vel', 'mm/s', 3, 200),
        readout('bBox', 680, 245, 'Voltage to hold it still', 'vbal', 'V', 0, 200),
        text('qT', 680, 315, 250, 'Charge on the drop: {nq} × 1.6 × 10⁻¹⁹ C', 12, { bold: true })
      ],
      controls: [slider('vp'), slider('nq'), slider('rr'), slider('gap'), button('reset', 'Start the drop again')],
      settings: running
    })
  },
  {
    key: 'modern-fission-fusion', ...P, title: 'Nuclear fission and fusion: E = mc²',
    description: 'Splitting uranium-235 or joining deuterium and tritium: the products weigh less than what went in, and the lost mass becomes energy (1 u = 931.5 MeV).',
    build: () => doc({
      stage: stage('#fefce8'),
      variables: [V('rx', 'Reaction', 1, 1, 2, 1), V('fuel', 'Fuel used', 1, 1, 1000, 1, 'g')],
      derived: [
        D('mBefore', 'Mass before', 'rx == 1 ? 235.04393 + 1.008665 : 2.014102 + 3.016049', 'u', 6),
        D('mAfter', 'Mass after', 'rx == 1 ? 140.914411 + 91.926156 + 3*1.008665 : 4.002602 + 1.008665', 'u', 6),
        D('dm', 'Mass lost', 'mBefore - mAfter', 'u', 6),
        D('qmev', 'Energy from one reaction', '(mBefore - mAfter)*931.5', 'MeV', 1),
        D('perg', 'Energy from 1 g of fuel', '(mBefore - mAfter)*931.5*96.47/(rx == 1 ? 235 : 5)', 'GJ', 1),
        D('total', 'Energy from the fuel', '(mBefore - mAfter)*931.5*96.47/(rx == 1 ? 235 : 5)*fuel', 'GJ', 0),
        D('coal', 'Coal giving the same heat', '(mBefore - mAfter)*931.5*96.47/(rx == 1 ? 235 : 5)*fuel/24', 'tonnes', 0),
        D('ph', 'Stage of the picture', 'mod(t, 4)', '', 2)
      ],
      objects: [
        when(text('eqF', 280, 30, 520, 'Fission: U-235 + n → Ba-141 + Kr-92 + 3 n + energy', 14, { bold: true }), 'rx == 1'),
        when(text('eqU', 280, 30, 520, 'Fusion: H-2 (deuterium) + H-3 (tritium) → He-4 + n + energy', 14, { bold: true }), 'rx == 2'),
        // fission
        when(ball('nIn', 100, 200, 14, '#64748b', '', { x: '100 + min(ph, 1.5)*170' }), 'rx == 1 and ph < 1.5'),
        when(ball('u235', 360, 200, 90, '#fbbf24', 'U-235'), 'rx == 1 and ph < 1.5'),
        when(ball('flash', 360, 200, 120, '#fef08a'), 'ph >= 1.5 and ph < 1.9'),
        when(ball('ba', 360, 200, 62, '#fca5a5', 'Ba-141', { x: '360 - (ph - 1.5)*70', y: '200 - (ph - 1.5)*35' }), 'rx == 1 and ph >= 1.5'),
        when(ball('kr', 360, 200, 52, '#93c5fd', 'Kr-92', { x: '360 + (ph - 1.5)*70', y: '200 + (ph - 1.5)*35' }), 'rx == 1 and ph >= 1.5'),
        ...[[-30, 70], [70, -60], [100, 10]].map(([dx, dy], i) => when(ball(`nOut${i}`, 360, 200, 14, '#64748b', '', { x: `360 + (ph - 1.5)*${dx}`, y: `200 + (ph - 1.5)*${dy}` }), 'rx == 1 and ph >= 1.5')),
        // fusion
        when(ball('deut', 165, 200, 30, '#93c5fd', 'D', { x: '165 + min(ph, 1.5)*120' }), 'rx == 2 and ph < 1.5'),
        when(ball('trit', 555, 200, 36, '#c4b5fd', 'T', { x: '555 - min(ph, 1.5)*120' }), 'rx == 2 and ph < 1.5'),
        when(ball('he4', 360, 200, 46, '#fcd34d', 'He-4', { x: '360 - (ph - 1.5)*30' }), 'rx == 2 and ph >= 1.5'),
        when(ball('nFu', 360, 200, 14, '#64748b', '', { x: '360 + (ph - 1.5)*80', y: '200 + (ph - 1.5)*25' }), 'rx == 2 and ph >= 1.5'),
        text('emc', 280, 330, 520, 'The mass lost becomes energy: E = mc². 1 u of mass = 931.5 MeV', 13, { bold: true, color: '#b45309' }),
        when(text('useF', 280, 360, 520, 'Used in nuclear power stations: the neutrons go on to split more uranium (a chain reaction)', 11), 'rx == 1'),
        when(text('useU', 280, 360, 520, 'This powers the Sun and stars; it needs a temperature of millions of degrees', 11), 'rx == 2'),
        readout('bBox', 680, 45, 'Mass before', 'mBefore', 'u', 6, 200),
        readout('aBox', 680, 110, 'Mass after', 'mAfter', 'u', 6, 200),
        readout('dBox', 680, 175, 'Mass lost', 'dm', 'u', 6, 200),
        readout('qBox', 680, 240, 'Energy from one reaction', 'qmev', 'MeV', 1, 200),
        readout('gBox', 680, 305, 'Energy from 1 g of fuel', 'perg', 'GJ', 1, 200),
        readout('tBox', 160, 410, 'Energy from the fuel', 'total', 'GJ', 0, 220),
        readout('cBox', 400, 410, 'Coal for the same heat', 'coal', 'tonnes', 0, 220),
        text('cn', 680, 400, 200, 'Coal taken as 24 MJ per kg. Atomic masses in u', 10, { color: '#475569' })
      ],
      controls: [select('rx', 'Reaction', [['Fission of uranium-235', 1], ['Fusion of deuterium and tritium', 2]]), slider('fuel')],
      settings: running
    })
  },
  {
    key: 'modern-rutherford', ...P, title: "Rutherford's alpha scattering: the nucleus",
    description: 'Alpha particles fired at gold. Most pass far from a nucleus and go nearly straight; the few that come close are turned through large angles. tan(θ/2) = d / 2b.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('bb', 'How far the alpha\'s line passes from the nucleus', 60, 0, 200, 2, 'fm'), V('ke', 'Energy of the alpha particle', 5, 2, 10, 0.5, 'MeV')],
      derived: [
        D('dmin', 'Closest approach (head-on)', '227.5/ke', 'fm', 1),
        D('th', 'Angle turned through', '2*atand(227.5/ke/(2*max(bb, 0.001)))', '°', 1)
      ],
      objects: [
        ball('nucleus', 400, 280, 16, '#facc15', ''),
        text('nT', 400, 310, 170, 'Gold nucleus (+79)', 11, { bold: true }),
        rect('src', 40, 280, 50, 40, '#fecaca', '#dc2626', 'α', { y: '280 - bb' }),
        arrow('inA', 235, 280, 300, '#dc2626', { flow: true, dashed: true }, { y: '280 - bb' }),
        arrow('outA', 530, 280, 260, '#dc2626', { flow: true, dashed: true }, { x: '400 + 130*cosd(th)', y: '280 - bb - 130*sind(th)', rotation: '-th' }),
        text('bT', 120, 280, 160, 'b = {bb} fm', 11, { color: '#475569' }, ),
        when(text('mBack', 400, 30, 760, 'Bounced back: only possible if the positive charge and mass sit in a tiny nucleus', 14, { bold: true, color: '#b91c1c' }), 'th > 90'),
        when(text('mBig', 400, 30, 760, 'Turned aside by the push of the positive nucleus', 14, { bold: true, color: '#b45309' }), 'th > 10 and th <= 90'),
        when(text('mStr', 400, 30, 760, 'Nearly straight on: most of the atom is empty space', 14, { bold: true, color: '#15803d' }), 'th <= 10'),
        readout('thBox', 150, 405, 'Angle turned through', 'th', '°', 1, 200),
        readout('dBox', 380, 405, 'Closest approach (head-on)', 'dmin', 'fm', 1, 220),
        text('n', 650, 405, 260, 'An atom is about 100 000 fm across, a nucleus about 10 fm: almost every alpha passes far from one. 1 fm = 10⁻¹⁵ m', 10, { color: '#475569' })
      ],
      controls: [slider('bb'), slider('ke')],
      settings: still
    })
  }
]

// ======================================================================= O level (simple)
const PO = { subject: 'physics', topic: 'Modern physics (O level)' } as const

const FIRST_20: [string, string][] = [
  ['H', 'Hydrogen'], ['He', 'Helium'], ['Li', 'Lithium'], ['Be', 'Beryllium'], ['B', 'Boron'], ['C', 'Carbon'], ['N', 'Nitrogen'],
  ['O', 'Oxygen'], ['F', 'Fluorine'], ['Ne', 'Neon'], ['Na', 'Sodium'], ['Mg', 'Magnesium'], ['Al', 'Aluminium'], ['Si', 'Silicon'],
  ['P', 'Phosphorus'], ['S', 'Sulphur'], ['Cl', 'Chlorine'], ['Ar', 'Argon'], ['K', 'Potassium'], ['Ca', 'Calcium']
]

/** a nucleus drawn as protons (red) and neutrons (grey) packed in a spiral; counts are formulas */
function nucleus(prefix: string, cx: number, cy: number, np: string, nn: string, maxK: number, show = '1'): SimObject[] {
  const m = `min(${np}, ${nn})`
  return Array.from({ length: maxK }, (_, k) => {
    const r = 7.5 * Math.sqrt(k), a = k * 137.508 * Math.PI / 180
    const x = Math.round((cx + r * Math.cos(a)) * 10) / 10, y = Math.round((cy + r * Math.sin(a)) * 10) / 10
    const inside = `${show} and ${k} < ${np} + ${nn}`
    return [
      when(ball(`${prefix}p${k}`, x, y, 13, '#ef4444'), `${inside} and ((${k} < 2*${m} and ${k % 2 === 0 ? 1 : 0}) or (${k} >= 2*${m} and ${np} > ${nn}))`),
      when(ball(`${prefix}n${k}`, x, y, 13, '#94a3b8'), `${inside} and ((${k} < 2*${m} and ${k % 2 === 1 ? 1 : 0}) or (${k} >= 2*${m} and ${nn} >= ${np}))`)
    ]
  }).flat().reverse()
}

const EM: [string, string, string, string, string][] = [
  ['Radio waves', '#fecaca', 'Longest waves: from about 10 cm to many kilometres', 'Uses: radio and TV broadcasting, walkie-talkies, communication', 'Dangers: none known at everyday levels'],
  ['Microwaves', '#fed7aa', 'About 1 mm to 30 cm long', 'Uses: microwave cooking, mobile phones, satellite TV, radar', 'Dangers: can heat (cook) body tissue'],
  ['Infrared', '#fef08a', 'About 700 nm to 1 mm long', 'Uses: TV remote controls, heaters, cooking, night-vision cameras', 'Dangers: too much burns the skin'],
  ['Visible light', '#bbf7d0', '400 nm (violet) to 700 nm (red)', 'Uses: seeing, photography, optical fibres', 'Dangers: very bright light (like the Sun) damages the eyes'],
  ['Ultraviolet', '#bfdbfe', 'About 10 nm to 400 nm', 'Uses: checking real bank notes, killing germs in water, sun tanning', 'Dangers: sunburn, skin cancer, eye damage'],
  ['X-rays', '#ddd6fe', 'About 0.01 nm to 10 nm', 'Uses: photographs of bones, checking bags at airports', 'Dangers: damage living cells and can cause cancer'],
  ['Gamma rays', '#f5d0fe', 'Shortest waves: less than about 0.01 nm', 'Uses: killing cancer cells, sterilising medical tools', 'Dangers: damage living cells and can cause cancer']
]

const MODERN_O_LEVEL: SimTemplate[] = [
  {
    key: 'modern-o-atom-builder', ...PO, title: 'Build an atom: protons, neutrons and electrons',
    description: 'Add protons, neutrons and electrons. The number of protons decides the element; protons + neutrons give the mass number; electrons fill shells 2, 8, 8.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('np', 'Protons', 6, 1, 20, 1), V('nn', 'Neutrons', 6, 0, 22, 1), V('ne', 'Electrons', 6, 0, 20, 1)],
      derived: [
        D('mass', 'Mass number (protons + neutrons)', 'np + nn', '', 0),
        D('charge', 'Charge', 'np - ne', '', 0),
        D('s1', 'Electrons in shell 1', 'min(ne, 2)', '', 0), D('s2', 'Electrons in shell 2', 'clamp(ne - 2, 0, 8)', '', 0),
        D('s3', 'Electrons in shell 3', 'clamp(ne - 10, 0, 8)', '', 0), D('s4', 'Electrons in shell 4', 'clamp(ne - 18, 0, 2)', '', 0)
      ],
      objects: [
        ...([[75, 2, 40, 's1'], [110, 8, 28, 's2'], [145, 8, 20, 's3'], [180, 2, 14, 's4']] as [number, number, number, string][]).flatMap(([R, cap, sp, s], i) => [
          when(O('ellipse', `shell${i}`, 230, 235, 2 * R, 2 * R, { fill: 'rgba(255,255,255,0)', stroke: '#cbd5e1', strokeWidth: 1.5, label: '' }), `${s} > 0`),
          ...Array.from({ length: cap }, (_, j) => when(ball(`el${i}_${j}`, 230, 235, 11, '#2563eb', '', {
            x: `230 + ${R}*cosd(${(j * 360) / cap} + t*${sp})`, y: `235 + ${R}*sind(${(j * 360) / cap} + t*${sp})`
          }), `${j} < ${s}`))
        ]),
        ...nucleus('a', 230, 235, 'np', 'nn', 42),
        ...FIRST_20.flatMap(([sym, name], i) => [
          when(text(`sym${i}`, 610, 60, 260, `${sym}`, 44, { bold: true, color: '#1e3a8a' }), `np == ${i + 1}`),
          when(text(`nm${i}`, 610, 112, 260, `${name}-{mass}`, 16, { bold: true }), `np == ${i + 1}`)
        ]),
        readout('pBox', 535, 175, 'Protons (+)', 'np', '', 0, 145),
        readout('nBox', 690, 175, 'Neutrons (no charge)', 'nn', '', 0, 145),
        readout('eBox', 535, 240, 'Electrons (-)', 'ne', '', 0, 145),
        readout('mBox', 690, 240, 'Mass number', 'mass', '', 0, 145),
        when(text('a1', 610, 300, 300, 'Electrons: {s1}', 14, { bold: true }), 's2 == 0'),
        when(text('a2', 610, 300, 300, 'Electrons: {s1}, {s2}', 14, { bold: true }), 's2 > 0 and s3 == 0'),
        when(text('a3', 610, 300, 300, 'Electrons: {s1}, {s2}, {s3}', 14, { bold: true }), 's3 > 0 and s4 == 0'),
        when(text('a4', 610, 300, 300, 'Electrons: {s1}, {s2}, {s3}, {s4}', 14, { bold: true }), 's4 > 0'),
        when(text('neu', 610, 340, 300, 'Neutral atom: protons = electrons', 13, { color: '#15803d', bold: true }), 'charge == 0'),
        when(text('pos', 610, 340, 300, 'Positive ion: it has lost {charge} electron(s)', 13, { color: '#b91c1c', bold: true }), 'charge > 0'),
        when(text('neg', 610, 340, 300, 'Negative ion: it has gained {-charge} electron(s)', 13, { color: '#1d4ed8', bold: true }), 'charge < 0'),
        text('key', 610, 400, 330, 'Red = proton, grey = neutron (both in the nucleus). Blue = electron, moving round in shells', 11, { color: '#475569' })
      ],
      controls: [slider('np'), slider('nn'), slider('ne')],
      settings: running
    })
  },
  {
    key: 'modern-o-isotopes', ...PO, title: 'Isotopes: same element, different neutrons',
    description: 'Isotopes of an element have the same number of protons but different numbers of neutrons. Compare hydrogen-1, 2, 3 and carbon-12, 13, 14.',
    build: () => doc({
      stage: stage('#f0fdf4'),
      variables: [V('el', 'Element', 1, 1, 2, 1)],
      derived: [
        D('zz', 'Protons', 'el == 1 ? 1 : 6', '', 0),
        D('n0', 'Neutrons in the first isotope', 'el == 1 ? 0 : 6', '', 0),
        D('n1', 'Neutrons in the second isotope', 'el == 1 ? 1 : 7', '', 0),
        D('n2', 'Neutrons in the third isotope', 'el == 1 ? 2 : 8', '', 0)
      ],
      objects: [
        text('top', 400, 30, 760, 'Isotopes: same number of protons (so the same element), different numbers of neutrons', 14, { bold: true }),
        ...[0, 1, 2].flatMap(k => {
          const cx = 150 + k * 250, nn = `n${k}`
          const namesH = ['Hydrogen-1 (ordinary hydrogen)', 'Hydrogen-2 (deuterium)', 'Hydrogen-3 (tritium)']
          const namesC = ['Carbon-12', 'Carbon-13', 'Carbon-14']
          return [
            rect(`card${k}`, cx, 225, 220, 300, '#ffffff', '#86efac'),
            ...nucleus(`i${k}`, cx, 160, 'zz', nn, 14),
            when(text(`hN${k}`, cx, 245, 210, namesH[k], 13, { bold: true }), 'el == 1'),
            when(text(`cN${k}`, cx, 245, 210, namesC[k], 13, { bold: true }), 'el == 2'),
            text(`cnt${k}`, cx, 285, 210, `{zz} proton(s) · {${nn}} neutron(s)`, 12),
            text(`ms${k}`, cx, 315, 210, `Mass number {zz + ${nn}} · {zz} electron(s)`, 12),
            k === 2
              ? rect(`badge${k}`, cx, 352, 150, 30, '#fee2e2', '#dc2626', 'Radioactive')
              : rect(`badge${k}`, cx, 352, 150, 30, '#dcfce7', '#15803d', 'Stable')
          ]
        }),
        when(text('useH', 400, 405, 760, 'Tritium is radioactive: it is used in glowing signs and watch dials', 12), 'el == 1'),
        when(text('useC', 400, 405, 760, 'Carbon-14 is radioactive: it is used to find the age of old wood and bones (carbon dating)', 12), 'el == 2'),
        text('same', 400, 432, 760, 'Isotopes of one element react in the same way in chemistry, because they have the same electrons', 11, { color: '#475569' })
      ],
      controls: [select('el', 'Element', [['Hydrogen', 1], ['Carbon', 2]])],
      settings: still
    })
  },
  {
    key: 'modern-o-halving', ...PO, title: 'Half-life step by step',
    description: 'Every half-life the count rate falls to half: 800, 400, 200, 100 ... Move the days slider and see how many half-lives have passed.',
    build: () => doc({
      stage: stage('#fffbeb'),
      variables: [
        V('days', 'Days gone by', 0, 0, 20, 1, 'days'), V('start', 'Count rate at the start', 800, 100, 1600, 100, 'counts/min'),
        V('hl', 'Half-life', 2, 1, 10, 1, 'days')
      ],
      derived: [
        D('halves', 'Half-lives gone by', 'days/hl', '', 2),
        D('now', 'Count rate now', 'start*0.5^(days/hl)', 'counts/min', 1)
      ],
      objects: [
        text('top', 300, 30, 560, 'Every {hl} days the count rate halves', 16, { bold: true }),
        ...[0, 1, 2, 3, 4, 5, 6].flatMap(k => {
          const x = 75 + k * 80, h = 260 * Math.pow(0.5, k)
          return [
            O('rect', `g${k}`, x, 360 - h / 2, 56, h, { fill: '#e5e7eb', stroke: '#9ca3af', strokeWidth: 1, radius: 3, label: '' }),
            when(O('rect', `o${k}`, x, 360 - h / 2, 56, h, { fill: '#f59e0b', stroke: '#b45309', strokeWidth: 1, radius: 3, label: '' }), `${k}*hl <= days`),
            text(`v${k}`, x, 360 - h - 14, 80, `{start/${Math.pow(2, k)}}`, 12, { bold: true }),
            text(`d${k}`, x, 380, 80, `{${k}*hl} days`, 11),
            text(`h${k}`, x, 400, 80, k === 0 ? 'start' : `${k} half-li${k === 1 ? 'fe' : 'ves'}`, 10, { color: '#475569' })
          ]
        }),
        readout('hBox', 690, 120, 'Half-lives gone by', 'halves', '', 2, 190),
        readout('nBox', 690, 190, 'Count rate now', 'now', 'counts/min', 2, 190),
        text('ex', 690, 280, 190, 'Worked out: {start} × ½ × ½ ... ({halves} times) = {roundto(now, 1)}', 12),
        text('n', 690, 380, 190, 'After 1 half-life ½ is left, after 2: ¼, after 3: ⅛', 12, { bold: true, color: '#b45309' })
      ],
      controls: [slider('days'), slider('start'), slider('hl')],
      settings: still
    })
  },
  {
    key: 'modern-o-carbon-dating', ...PO, title: 'Carbon dating: how old is it?',
    description: 'Living things take in carbon-14. After death it is not replaced and decays with a half-life of 5730 years. Measure how much is left to find the age.',
    build: () => doc({
      stage: stage('#fdf8f3'),
      variables: [V('left', 'Carbon-14 left (compared with a living thing)', 25, 1, 100, 1, '%')],
      derived: [
        D('age', 'Age', '5730*log(100/left)/log(2)', 'years', 0),
        D('halves', 'Half-lives gone by', 'log(100/left)/log(2)', '', 2)
      ],
      objects: [
        plane('cd', 300, 235, 520, 330, { xMin: 0, xMax: 40, yMin: 0, yMax: 100, f1: '100*0.5^(x/5.73)', fc1: '#b45309', fl1: '', xLabel: 'Age (thousand years)', yLabel: 'C-14 left (%)', numbers: true, grid: true }),
        pt('now', 'cd', 'age/1000', 'left', { guides: true }),
        text('top', 300, 30, 560, 'Carbon-14 left in old wood, bone or cloth', 15, { bold: true }),
        readout('aBox', 680, 80, 'Age', 'age', 'years', 0, 200),
        readout('hBox', 680, 150, 'Half-lives gone by', 'halves', '', 2, 200),
        text('ex', 680, 250, 210, 'Half left: 5730 years old\nA quarter left: 11 460 years\nAn eighth left: 17 190 years', 12, { bold: true, color: '#b45309' }),
        text('n', 680, 360, 210, 'A living plant or animal keeps taking in carbon-14. After it dies the carbon-14 is not replaced and slowly decays. Works up to about 50 000 years', 10, { color: '#475569' })
      ],
      controls: [slider('left')],
      settings: still
    })
  },
  {
    key: 'modern-o-thickness-gauge', ...PO, title: 'Using radiation: controlling paper thickness',
    description: 'A factory checks paper thickness with a beta source and a counter. Thicker paper lets less radiation through. See why alpha and gamma will not work.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('src', 'Source', 2, 1, 3, 1), V('thick', 'Thickness of the paper', 0.1, 0.04, 0.2, 0.005, 'mm')],
      derived: [
        D('cnt', 'Count rate (example)', '30 + (src == 1 ? 0 : (src == 2 ? 900*exp(-8*thick) : 900*exp(-0.05*thick)))', 'counts/min', 0)
      ],
      objects: [
        text('top', 400, 28, 760, 'Paper making: a counter measures the radiation that gets through the paper', 14, { bold: true }),
        O('rect', 'paper', 400, 230, 720, 8, { fill: '#fef3c7', stroke: '#a16207', strokeWidth: 1, radius: 0, label: '' }, { h: 'thick*80' }),
        arrow('move', 640, 262, 120, '#a16207', { flow: true, dashed: true }),
        text('moveT', 640, 282, 160, 'paper moving', 10, { color: '#a16207' }),
        ball('r1', 110, 205, 34, '#cbd5e1', '', { y: '230 - thick*40 - 17' }),
        ball('r2', 110, 255, 34, '#cbd5e1', '', { y: '230 + thick*40 + 17' }),
        text('rT', 110, 300, 100, 'Rollers', 11, { bold: true }),
        rect('det', 400, 120, 110, 44, '#e0e7ff', '#4338ca', 'Counter'),
        when(rect('srcA', 400, 345, 130, 44, '#fecaca', '#dc2626', 'Alpha source'), 'src == 1'),
        when(rect('srcB', 400, 345, 130, 44, '#bfdbfe', '#2563eb', 'Beta source'), 'src == 2'),
        when(rect('srcG', 400, 345, 130, 44, '#bbf7d0', '#16a34a', 'Gamma source'), 'src == 3'),
        arrow('up1', 400, 285, 90, '#7c3aed', { flow: true, dashed: true }, {}, { rotation: -90 }),
        when(arrow('up2', 400, 180, 70, '#7c3aed', { flow: true, dashed: true }, {}, { rotation: -90 }), 'src != 1'),
        readout('cBox', 650, 120, 'Count rate', 'cnt', 'counts/min', 0, 190),
        readout('tBox', 650, 360, 'Paper thickness', 'thick', 'mm', 3, 190),
        when(text('mA', 400, 410, 760, 'Alpha is stopped by paper: the counter reads only background, whatever the thickness. Useless here', 13, { bold: true, color: '#b91c1c' }), 'src == 1'),
        when(text('mG', 400, 410, 760, 'Gamma goes through almost unchanged: the count hardly changes with thickness. Useless here', 13, { bold: true, color: '#b91c1c' }), 'src == 3'),
        when(text('mOk', 400, 410, 760, 'Right thickness: the count rate is steady, the rollers stay where they are', 13, { bold: true, color: '#15803d' }), 'src == 2 and thick >= 0.09 and thick <= 0.11'),
        when(text('mThick', 400, 410, 760, 'Paper too thick: less beta gets through, the count falls, so the rollers press closer', 13, { bold: true, color: '#b45309' }), 'src == 2 and thick > 0.11'),
        when(text('mThin', 400, 410, 760, 'Paper too thin: more beta gets through, the count rises, so the rollers open up', 13, { bold: true, color: '#1d4ed8' }), 'src == 2 and thick < 0.09'),
        text('n', 400, 438, 760, 'Beta is used because paper absorbs only part of it. Count rates are example numbers', 10, { color: '#475569' })
      ],
      controls: [select('src', 'Source', [['Alpha', 1], ['Beta', 2], ['Gamma', 3]]), slider('thick')],
      settings: running
    })
  },
  {
    key: 'modern-o-radiation-safety', ...PO, title: 'Staying safe from radiation: distance, time and shielding',
    description: 'The radiation a person gets falls quickly with distance, grows with time spent near the source, and is cut by a lead screen.',
    build: () => doc({
      stage: stage('#fff7ed'),
      variables: [
        V('dist', 'Distance from the source', 1, 0.5, 5, 0.5, 'm'), V('mins', 'Time spent near it', 60, 1, 120, 1, 'min'),
        V('shield', 'Lead screen (3 cm)', 0, 0, 1, 1)
      ],
      derived: [
        D('dose', 'Radiation received', '100*(1/dist^2)*(mins/60)*(shield ? 0.125 : 1)', '%', 1),
        D('px', 'Where the person stands', '90 + dist*115', '', 0),
        D('sx', 'Where the screen stands', '90 + dist*57', '', 0)
      ],
      objects: [
        text('top', 400, 26, 760, 'Radiation received, compared with standing 1 m away for 1 hour with no screen (= 100%)', 13, { bold: true }),
        rect('src', 70, 210, 50, 50, '#fde68a', '#b45309', '☢'),
        text('srcT', 70, 250, 120, 'Gamma source', 11, { bold: true }),
        arrow('ray', 200, 210, 100, '#dc2626', { flow: true, dashed: true }, { x: '(100 + (shield ? sx - 12 : px - 20))/2', w: 'max(10, (shield ? sx - 12 : px - 20) - 100)' }),
        when(rect('lead', 200, 210, 18, 120, '#334155', '#0f172a', '', { x: 'sx' }), 'shield'),
        when(arrow('ray2', 200, 210, 100, '#fca5a5', { flow: true, dashed: true, width: 2 }, { x: '(sx + 12 + px - 20)/2', w: 'max(10, px - 20 - sx - 12)' }), 'shield'),
        ball('head', 600, 165, 28, '#fcd9b6', '', { x: 'px' }),
        rect('body', 600, 220, 34, 70, '#60a5fa', '#1d4ed8', '', { x: 'px' }),
        text('dT', 330, 285, 300, '{dist} m away for {mins} minutes', 12, { color: '#475569' }),
        readout('dBox', 120, 365, 'Radiation received', 'dose', '%', 1, 200),
        when(text('low', 320, 365, 180, 'Low', 18, { bold: true, color: '#15803d' }), 'dose < 10'),
        when(text('mid', 320, 365, 180, 'Take care', 18, { bold: true, color: '#b45309' }), 'dose >= 10 and dose < 60'),
        when(text('high', 320, 365, 180, 'Too much!', 18, { bold: true, color: '#b91c1c' }), 'dose >= 60'),
        { ...text('rules', 610, 360, 340, 'Safety rules: handle sources with long tongs · keep far away · spend little time near them · use lead screens · store them in lead boxes · never eat or drink in the lab · wear a badge that records radiation', 11, { background: '#ffffff' }), h: 80 },
        text('n', 400, 432, 760, 'Twice as far gets you a quarter of the radiation (inverse square). Twice as long gets you twice as much', 11, { color: '#475569' })
      ],
      controls: [slider('dist'), slider('mins'), toggle('shield', 'Lead screen')],
      settings: running
    })
  },
  {
    key: 'modern-o-xray-photo', ...PO, title: 'X-ray photographs: why bones show',
    description: 'X-rays pass easily through flesh but are absorbed by bone. The film goes dark where X-rays reach it, so bones show as white shadows; a break shows as a dark line.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('broken', 'The bone is broken', 0, 0, 1, 1)],
      objects: [
        rect('tube', 400, 45, 200, 44, '#ddd6fe', '#7c3aed', 'X-ray tube'),
        ...[0, 1, 2, 3, 4, 5, 6, 7, 8, 9].flatMap(i => {
          const x = 220 + i * 40, hitsBone = x >= 340 && x <= 460
          if (!hitsBone) return [arrow(`r${i}`, x, 200, 250, '#7c3aed', { flow: true, dashed: true, width: 2 }, {}, { rotation: 90 })]
          return [
            when(arrow(`r${i}`, x, 125, 100, '#7c3aed', { flow: true, dashed: true, width: 2 }, {}, { rotation: 90 }), x === 380 ? 'not broken' : '1'),
            ...(x === 380 ? [when(arrow(`rb${i}`, x, 200, 250, '#7c3aed', { flow: true, dashed: true, width: 2 }, {}, { rotation: 90 }), 'broken')] : [])
          ]
        }),
        rect('flesh', 400, 210, 380, 90, '#fecaca', '#f87171', ''),
        text('fleshT', 260, 240, 120, 'Flesh', 12, { bold: true, color: '#9f1239' }),
        rect('bone', 400, 210, 130, 46, '#f5f5f4', '#78716c', ''),
        text('boneT', 425, 210, 60, 'Bone', 12, { bold: true }),
        when(rect('crack', 380, 210, 8, 48, '#fecaca', '#fecaca'), 'broken'),
        rect('film', 400, 345, 420, 34, '#111827', '#111827'),
        rect('shadow', 400, 345, 130, 34, '#f8fafc', '#e5e7eb'),
        when(rect('line', 380, 345, 8, 34, '#111827', '#111827'), 'broken'),
        text('filmT', 400, 385, 520, 'Photographic film: goes dark where X-rays reach it', 12, { bold: true }),
        text('why', 690, 200, 190, 'Bone absorbs X-rays (it contains calcium). Flesh lets them pass', 12),
        when(text('ok', 400, 425, 760, 'The bone stops the X-rays, so its shadow on the film is white', 13, { bold: true, color: '#15803d' }), 'not broken'),
        when(text('bad', 400, 425, 760, 'X-rays pass through the crack: a dark line across the white bone shows the break', 13, { bold: true, color: '#b91c1c' }), 'broken'),
        text('safe', 105, 200, 180, 'X-rays damage cells: patients get only short exposures and workers stand behind lead screens', 10, { color: '#475569' })
      ],
      controls: [toggle('broken', 'Broken bone')],
      settings: running
    })
  },
  {
    key: 'modern-o-em-spectrum', ...PO, title: 'The electromagnetic spectrum: uses and dangers',
    description: 'Radio waves to gamma rays: the same kind of wave with different wavelengths. Pick a part to see its size, uses and dangers.',
    build: () => doc({
      stage: stage('#ffffff'),
      variables: [V('band', 'Part of the spectrum', 4, 1, 7, 1)],
      derived: [D('wv', 'Wavelength on the picture', 'band == 1 ? 8 : (band == 2 ? 5 : (band == 3 ? 3 : (band == 4 ? 2 : (band == 5 ? 1.2 : (band == 6 ? 0.7 : 0.4)))))', '', 1)],
      objects: [
        ...EM.flatMap(([name, fill], i) => [
          rect(`b${i}`, 62 + i * 113, 60, 106, 46, fill, '#cbd5e1', name),
          when(O('rect', `on${i}`, 62 + i * 113, 60, 110, 50, { fill, stroke: '#0f172a', strokeWidth: 4, radius: 6, label: name }), `band == ${i + 1}`)
        ]),
        arrow('dir', 400, 102, 700, '#475569', { width: 2 }),
        text('dirT', 400, 120, 760, 'Wavelength gets shorter → frequency and energy get higher →', 11, { color: '#475569' }),
        plane('wave', 400, 200, 740, 100, { xMin: 0, xMax: 16, yMin: -1.5, yMax: 1.5, f1: 'sin(2*pi*x/wv)', fc1: '#7c3aed', fl1: '', grid: false, numbers: false, xLabel: '', yLabel: '', background: '#faf5ff' }),
        ...EM.flatMap(([name, , size, uses, danger], i) => [
          when(text(`nm${i}`, 400, 280, 760, `${name}: ${size}`, 15, { bold: true }), `band == ${i + 1}`),
          when(text(`us${i}`, 400, 325, 760, uses, 13, { color: '#15803d', bold: true }), `band == ${i + 1}`),
          when(text(`dg${i}`, 400, 365, 760, danger, 13, { color: '#b91c1c', bold: true }), `band == ${i + 1}`)
        ]),
        text('n', 400, 425, 760, 'All of them travel at 3 × 10⁸ m/s in a vacuum and can pass through empty space', 12, { color: '#475569' })
      ],
      controls: [select('band', 'Part', EM.map(([n], i) => [n, i + 1] as [string, number])), slider('band')],
      settings: still
    })
  },
  {
    key: 'modern-o-control-rods', ...PO, title: 'Nuclear power: chain reaction and control rods',
    description: 'Each uranium fission gives out neutrons that split more uranium. Control rods soak up neutrons: push them in to slow the reaction, pull them out to speed it up.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('rods', 'Control rods pushed in', 50, 0, 100, 1, '%')],
      derived: [
        D('kk', 'Neutrons from each fission that split another nucleus', '1 + (50 - rods)/250', '', 2),
        D('pw', 'Power', 'clamp(100*(1 + (50 - rods)/250)^(t*2), 0, 1000)', '%', 0)
      ],
      objects: [
        rect('core', 150, 250, 230, 250, '#dbeafe', '#1d4ed8', ''),
        text('coreT', 150, 395, 220, 'Reactor core (in water)', 11, { bold: true }),
        ...[0, 1, 2, 3].map(i => rect(`fuel${i}`, 70 + i * 54, 260, 16, 200, '#facc15', '#a16207')),
        ...[0, 1, 2].map(i => rect(`rod${i}`, 97 + i * 54, 150, 12, 200, '#475569', '#0f172a', '', { y: '35 + rods*2.15' })),
        text('fk', 360, 100, 150, 'Yellow: uranium fuel', 11, { color: '#a16207', bold: true }),
        text('rk', 360, 125, 150, 'Grey: control rods', 11, { color: '#334155', bold: true }),
        graph('pg', 630, 200, 310, 260, 'Power of the reactor', { y1: 'pw', n1: 'Power (%)', c1: '#dc2626', xLabel: 'Time', yLabel: '%' }),
        readout('kBox', 360, 200, 'Neutrons that split another', 'kk', '', 2, 180),
        readout('pBox', 360, 270, 'Power', 'pw', '%', 0, 180),
        when(text('up', 400, 28, 760, 'Rods pulled out: each fission causes more than one new fission, so the power keeps rising', 13, { bold: true, color: '#b91c1c' }), 'kk > 1.005'),
        when(text('steady', 400, 28, 760, 'Steady: each fission causes exactly one new fission, so the power stays the same', 13, { bold: true, color: '#15803d' }), 'kk >= 0.995 and kk <= 1.005'),
        when(text('down', 400, 28, 760, 'Rods pushed in: they soak up neutrons, so the reaction slows and dies away', 13, { bold: true, color: '#1d4ed8' }), 'kk < 0.995'),
        { ...text('chain', 630, 375, 310, 'Heat from fission → boils water to steam → steam turns a turbine → turbine turns a generator → electricity', 11, { background: '#ffffff' }), h: 50 },
        text('n', 400, 432, 760, 'Simplified picture: real reactors are kept steady by moving the rods a little at a time. Press Start again after moving the rods', 10, { color: '#475569' })
      ],
      controls: [slider('rods'), button('reset', 'Start again')],
      settings: running,
      rules: [rule('t >= 12', 'pause')]
    })
  }
]

export const MODERN_TEMPLATES: SimTemplate[] = [...MODERN_O_LEVEL, ...MODERN_ADVANCED]
