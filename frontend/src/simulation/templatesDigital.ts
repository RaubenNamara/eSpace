/**
 * Physics: Digital electronics (S.4). Ready-made simulations on analogue and digital signals, binary
 * numbers, logic gates and truth tables, combining gates, adding binary numbers (half and full adder),
 * logic in daily life (a car safety buzzer, an automatic security light) and the transistor as a switch.
 * Every truth table is worked out from the gate rules here, so it always matches the circuit.
 */
import { emptyDoc, newId, type SimDoc, type SimObject, type SimVariable, type SimControl, type SimDerived, type PropValue } from './types'
import type { SimTemplate } from './templates'

const O = (type: string, name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue> = {}, bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject => ({
  id: newId(), type, name, x, y, w, h, rotation: 0, visible: true, locked: false, draggable: false, props, bind, ...extra
})
const V = (name: string, label: string, value: number, min: number, max: number, step: number, unit = ''): SimVariable => ({ name, label, value, min, max, step, unit })
const D = (name: string, label: string, expr: string, unit = '', decimals = 2): SimDerived => ({ name, label, expr, unit, decimals })
const slider = (variable: string, label = ''): SimControl => ({ id: newId('c'), type: 'slider', label, variable, action: 'set', value: 0, options: [] })
const toggle = (variable: string, label: string): SimControl => ({ id: newId('c'), type: 'toggle', label, variable, action: 'set', value: 0, options: [] })
const select = (variable: string, label: string, options: [string, number][]): SimControl => ({ id: newId('c'), type: 'select', label, variable, action: 'set', value: 0, options: options.map(([l, v]) => ({ label: l, value: v })) })
const readout = (name: string, x: number, y: number, title: string, formula: string, unit: string, decimals = 2, w = 170): SimObject =>
  O('readout', name, x, y, w, 52, { title, formula, unit, decimals, color: '#1e3a8a', background: '#eff6ff' })
const text = (name: string, x: number, y: number, w: number, t: string, size = 14, extra: Record<string, PropValue> = {}): SimObject =>
  O('text', name, x, y, w, size * 2.2, { text: t, fontSize: size, color: '#0f172a', bold: false, align: 'center', background: '', decimals: 2, ...extra })
const when = (o: SimObject, visible: string): SimObject => ({ ...o, bind: { ...o.bind, visible } })
const rect = (name: string, x: number, y: number, w: number, h: number, fill: string, stroke: string, label = '', bind: Record<string, string> = {}): SimObject =>
  O('rect', name, x, y, w, h, { fill, stroke, strokeWidth: 2, radius: 6, label }, bind)
const ball = (name: string, x: number, y: number, size: number, fill: string, label = '', bind: Record<string, string> = {}): SimObject =>
  O('ellipse', name, x, y, size, size, { fill, stroke: '#334155', strokeWidth: 1.5, label }, bind)
const arrow = (name: string, x: number, y: number, w: number, color: string, props: Record<string, PropValue> = {}, bind: Record<string, string> = {}, extra: Partial<SimObject> = {}): SimObject =>
  O('arrow', name, x, y, w, 20, { color, width: 3, ...props }, bind, extra)
const plane = (name: string, x: number, y: number, w: number, h: number, props: Record<string, PropValue>): SimObject => O('cartesian', name, x, y, w, h, props)
const still = { autoplay: false, speed: 1, showTime: false, showToolbar: false }
const running = { autoplay: true, speed: 1, showTime: false, showToolbar: true }

function doc(parts: Partial<SimDoc>): SimDoc {
  const d = emptyDoc()
  return { ...d, ...parts, stage: { ...d.stage, ...(parts.stage || {}) }, settings: { ...d.settings, ...(parts.settings || {}) } }
}
const stage = (background: string) => ({ width: 800, height: 450, background, grid: false, gridSize: 25 })
const P = { subject: 'physics', topic: 'Digital electronics (S.4)' } as const

/** a wire: a thin grey bar from (x1, y1) to (x2, y2), only straight across or straight down */
const wire = (name: string, x1: number, y1: number, x2: number, y2: number): SimObject =>
  O('rect', name, (x1 + x2) / 2, (y1 + y2) / 2, Math.max(3, Math.abs(x2 - x1)), Math.max(3, Math.abs(y2 - y1)), { fill: '#64748b', stroke: '#64748b', strokeWidth: 0, radius: 0, label: '' })
/** a lamp: grey when off, yellow when the condition is true */
const lamp = (name: string, x: number, y: number, on: string, size = 34, label = ''): SimObject[] => [
  ball(`${name}Off`, x, y, size, '#e5e7eb', label),
  when(ball(`${name}On`, x, y, size, '#facc15', label), on)
]
/** a logic gate drawn as a labelled box */
const gate = (name: string, x: number, y: number, w: number, h: number, label: string): SimObject => rect(name, x, y, w, h, '#e0e7ff', '#4338ca', label)
/** an input switch with its 0/1 shown */
const input = (name: string, x: number, y: number, variable: string, label: string, show = ''): SimObject[] => [
  show ? when(rect(`${name}Box`, x, y, 46, 34, '#ffffff', '#334155', label), show) : rect(`${name}Box`, x, y, 46, 34, '#ffffff', '#334155', label),
  when(rect(`${name}One`, x, y, 46, 34, '#dcfce7', '#15803d', `${label} = 1`), show ? `${show} and ${variable} == 1` : `${variable} == 1`)
]

/** a truth table: header cells and rows; the row that matches the inputs now is lit */
function truthTable(prefix: string, x0: number, y0: number, colW: number, rowH: number, heads: string[], rows: { cells: (string | number)[], lit: string }[], show = '1'): SimObject[] {
  const width = colW * heads.length, cx = x0 + width / 2 - colW / 2
  const vis = (o: SimObject) => (show === '1' ? o : when(o, show))
  return [
    vis(rect(`${prefix}Head`, cx, y0, width + 8, rowH, '#e2e8f0', '#94a3b8')),
    ...rows.map((r, i) => when(rect(`${prefix}Lit${i}`, cx, y0 + (i + 1) * rowH, width + 8, rowH - 2, '#fef08a', '#eab308'), show === '1' ? r.lit : `${show} and ${r.lit}`)),
    ...heads.map((h, j) => vis(text(`${prefix}H${j}`, x0 + j * colW, y0, colW, h, 12, { bold: true }))),
    ...rows.flatMap((r, i) => r.cells.map((c, j) => vis(text(`${prefix}C${i}_${j}`, x0 + j * colW, y0 + (i + 1) * rowH, colW, String(c), 12, { bold: j === r.cells.length - 1 }))))
  ]
}
const bits2 = [[0, 0], [0, 1], [1, 0], [1, 1]]
const bits3 = [[0, 0, 0], [0, 0, 1], [0, 1, 0], [0, 1, 1], [1, 0, 0], [1, 0, 1], [1, 1, 0], [1, 1, 1]]

/** the seven gates: name, Boolean expression, rule in words, the formula for Q, and the rule as a function */
const GATES: [string, string, string, string, (a: number, b: number) => number][] = [
  ['AND', 'Q = A · B', 'AND: the output is 1 only when A AND B are both 1', 'a == 1 and b == 1', (a, b) => a & b],
  ['OR', 'Q = A + B', 'OR: the output is 1 when A OR B (or both) is 1', 'a == 1 or b == 1', (a, b) => a | b],
  ['NOT', 'Q = NOT A', 'NOT: the output is the opposite of the input (it has only one input)', 'a == 0', a => 1 - a],
  ['NAND', 'Q = NOT (A · B)', 'NAND (NOT AND): the output is 0 only when both inputs are 1', 'a == 0 or b == 0', (a, b) => 1 - (a & b)],
  ['NOR', 'Q = NOT (A + B)', 'NOR (NOT OR): the output is 1 only when both inputs are 0', 'a == 0 and b == 0', (a, b) => 1 - (a | b)],
  ['XOR', 'Q = A ⊕ B', 'XOR (exclusive OR): the output is 1 when the inputs are different', 'a != b', (a, b) => a ^ b],
  ['XNOR', 'Q = NOT (A ⊕ B)', 'XNOR: the output is 1 when the inputs are the same', 'a == b', (a, b) => 1 - (a ^ b)]
]
const gateOut = GATES.reduceRight((rest, [, , , cond], i) => `gate == ${i + 1} ? (${cond} ? 1 : 0) : (${rest})`, '0')

/** circuits made of two gates: title, Q in words, P formula, Q formula, P and Q as functions, gate names */
const CIRCUITS: [string, string, string, string, (a: number, b: number, c: number) => number, (p: number, c: number) => number, string, string][] = [
  ['Q = (A AND B) OR C', 'Q is 1 when both A and B are 1, or when C is 1', 'a == 1 and b == 1', 'p == 1 or c == 1', (a, b) => a & b, (p, c) => p | c, 'AND', 'OR'],
  ['Q = (A OR B) AND (NOT C)', 'Q is 1 when A or B is 1 and C is 0', 'a == 1 or b == 1', 'p == 1 and c == 0', (a, b) => a | b, (p, c) => p & (1 - c), 'OR', 'AND'],
  ['Q = (A NAND B) AND C', 'Q is 1 when C is 1 and A, B are not both 1', 'a == 0 or b == 0', 'p == 1 and c == 1', (a, b) => 1 - (a & b), (p, c) => p & c, 'NAND', 'AND']
]

export const DIGITAL_TEMPLATES: SimTemplate[] = [
  {
    key: 'digital-signals', ...P, title: 'Analogue and digital signals',
    description: 'An analogue signal changes smoothly and can take any value. A digital signal has only a few fixed levels; with 1 bit only two: 0 (off) and 1 (on).',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('bits', 'Number of bits', 1, 1, 4, 1)],
      derived: [D('levels', 'Levels the digital signal can have', '2^bits', '', 0)],
      objects: [
        plane('sig', 400, 170, 740, 230, {
          xMin: 0, xMax: 10, yMin: -1.3, yMax: 1.3, grid: true, numbers: false, xLabel: 'Time', yLabel: 'Voltage',
          f1: 'sin(x*1.3)', fc1: '#2563eb', fl1: '',
          f2: 'round((sin(floor(x*4)/4*1.3) + 1)/2*(2^bits - 1))/(2^bits - 1)*2 - 1', fc2: '#dc2626', fl2: '', f3: ''
        }),
        text('key', 400, 30, 760, 'Blue: analogue signal · Red: digital signal', 14, { bold: true }),
        readout('lBox', 120, 330, 'Levels the digital signal can have', 'levels', '', 0, 210),
        when(text('one', 470, 330, 520, 'With 1 bit there are only 2 levels: 0 (off, low voltage) and 1 (on, high voltage)', 13, { bold: true, color: '#dc2626' }), 'bits == 1'),
        when(text('more', 470, 330, 520, 'With {bits} bits there are {levels} levels: the steps follow the smooth wave more closely', 13, { bold: true, color: '#dc2626' }), 'bits > 1'),
        text('an', 200, 400, 360, 'Analogue (smooth, any value): a microphone signal, a liquid thermometer, a clock with hands', 12, { background: '#ffffff' }),
        text('dg', 600, 400, 360, 'Digital (fixed steps, 0 and 1): computers, phones, calculators, digital watches. Noise does not spoil it', 12, { background: '#ffffff' })
      ],
      controls: [slider('bits')],
      settings: still
    })
  },
  {
    key: 'digital-binary', ...P, title: 'Binary numbers: counting with 0 and 1',
    description: 'Switch the 8 bits on and off. Each place is worth twice the place on its right: 128, 64, 32, 16, 8, 4, 2, 1. Add the places that are 1.',
    build: () => {
      const places = [128, 64, 32, 16, 8, 4, 2, 1]
      const names = places.map(p => `b${p}`)
      return doc({
        stage: stage('#f8fafc'),
        variables: places.map(p => V(`b${p}`, `The ${p}s bit`, p === 8 || p === 4 || p === 1 ? 1 : 0, 0, 1, 1)),
        derived: [D('dec', 'Number in decimal', places.map(p => `b${p}*${p}`).join(' + '), '', 0)],
        objects: [
          text('top', 400, 40, 760, 'Each bit (binary digit) is 0 or 1. Lamps that are on count their place value', 14, { bold: true }),
          ...places.flatMap((p, i) => {
            const x = 85 + i * 90
            return [
              text(`pv${p}`, x, 100, 80, `${p}`, 16, { bold: true, color: '#1e3a8a' }),
              ...lamp(`lp${p}`, x, 160, `${names[i]} == 1`, 46),
              text(`bit${p}`, x, 220, 60, `{${names[i]}}`, 26, { bold: true })
            ]
          }),
          readout('dBox', 400, 300, 'Number in decimal', 'dec', '', 0, 240),
          text('sum', 400, 360, 760, 'Add the place values of the lamps that are on: ' + places.map((p, i) => `{${names[i]}*${p}}`).join(' + ') + ' = {dec}', 12),
          text('n', 400, 410, 760, 'Computers store everything as binary. 8 bits = 1 byte, which can hold any number from 0 to 255', 12, { color: '#475569' })
        ],
        controls: places.map(p => toggle(`b${p}`, `${p}`)),
        settings: still
      })
    }
  },
  {
    key: 'digital-logic-gates', ...P, title: 'Logic gates and truth tables',
    description: 'Pick a gate (AND, OR, NOT, NAND, NOR, XOR, XNOR) and switch the inputs A and B. The lamp shows the output and the truth table lights the row you are on.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('gate', 'Gate', 1, 1, 7, 1), V('a', 'Input A', 0, 0, 1, 1), V('b', 'Input B', 0, 0, 1, 1)],
      derived: [D('out', 'Output Q', gateOut, '', 0)],
      objects: [
        wire('wA', 95, 140, 300, 140), when(wire('wB', 95, 230, 300, 230), 'gate != 3'),
        wire('wQ', 400, 185, 520, 185),
        ...input('inA', 70, 140, 'a', 'A'),
        ...input('inB', 70, 230, 'b', 'B', 'gate != 3'),
        ...GATES.map(([name], i) => when(gate(`g${i}`, 350, 185, 100, 120, name), `gate == ${i + 1}`)),
        text('va', 200, 122, 60, '{a}', 14, { bold: true }), when(text('vb', 200, 212, 60, '{b}', 14, { bold: true }), 'gate != 3'),
        text('vq', 460, 167, 60, '{out}', 14, { bold: true }),
        ...lamp('lq', 550, 185, 'out == 1', 46, 'Q'),
        ...GATES.flatMap(([, expr, rule], i) => [
          when(text(`ex${i}`, 300, 290, 520, expr, 18, { bold: true, color: '#4338ca' }), `gate == ${i + 1}`),
          when(text(`ru${i}`, 300, 340, 560, rule, 13), `gate == ${i + 1}`)
        ]),
        text('n', 300, 410, 560, '1 = high voltage (on), 0 = low voltage (off)', 11, { color: '#475569' }),
        ...GATES.flatMap(([name, , , , f], i) => name === 'NOT'
          ? truthTable(`t${i}`, 660, 70, 55, 30, ['A', 'Q'], [0, 1].map(a => ({ cells: [a, f(a, 0)], lit: `a == ${a}` })), `gate == ${i + 1}`)
          : truthTable(`t${i}`, 650, 70, 50, 30, ['A', 'B', 'Q'], bits2.map(([a, b]) => ({ cells: [a, b, f(a, b)], lit: `a == ${a} and b == ${b}` })), `gate == ${i + 1}`))
      ],
      controls: [select('gate', 'Gate', GATES.map(([n], i) => [n, i + 1] as [string, number])), toggle('a', 'A'), toggle('b', 'B')],
      settings: still
    })
  },
  {
    key: 'digital-combined-gates', ...P, title: 'Combining logic gates',
    description: 'Two gates joined together. The first gate gives P; P and C go into the second gate to give Q. Work out P first, then Q, and check with the truth table.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('circ', 'Circuit', 1, 1, 3, 1), V('a', 'Input A', 0, 0, 1, 1), V('b', 'Input B', 0, 0, 1, 1), V('c', 'Input C', 0, 0, 1, 1)],
      derived: [
        D('p', 'P (after the first gate)', CIRCUITS.reduceRight((rest, [, , pf], i) => `circ == ${i + 1} ? (${pf} ? 1 : 0) : (${rest})`, '0'), '', 0),
        D('q', 'Q (output)', CIRCUITS.reduceRight((rest, [, , , qf], i) => `circ == ${i + 1} ? (${qf} ? 1 : 0) : (${rest})`, '0'), '', 0)
      ],
      objects: [
        wire('wA', 75, 125, 175, 125), wire('wB', 75, 175, 175, 175), wire('wC', 75, 255, 385, 255),
        wire('wP1', 265, 150, 330, 150), wire('wP2', 330, 150, 330, 205), wire('wP3', 330, 205, 385, 205),
        wire('wQ', 475, 230, 555, 230),
        ...input('inA', 52, 125, 'a', 'A'), ...input('inB', 52, 175, 'b', 'B'), ...input('inC', 52, 255, 'c', 'C'),
        ...CIRCUITS.flatMap(([title, words, , , , , g1, g2], i) => [
          when(gate(`g1_${i}`, 220, 150, 90, 80, g1), `circ == ${i + 1}`),
          when(gate(`g2_${i}`, 430, 230, 90, 90, g2), `circ == ${i + 1}`),
          when(text(`ti${i}`, 300, 40, 560, title, 18, { bold: true, color: '#4338ca' }), `circ == ${i + 1}`),
          when(text(`wo${i}`, 300, 340, 560, words, 13), `circ == ${i + 1}`)
        ]),
        when(rect('notC', 250, 255, 56, 28, '#fee2e2', '#dc2626', 'NOT'), 'circ == 2'),
        text('va', 120, 110, 40, '{a}', 12, { bold: true }), text('vb', 120, 160, 40, '{b}', 12, { bold: true }), text('vc', 120, 240, 40, '{c}', 12, { bold: true }),
        text('vp', 298, 132, 70, 'P = {p}', 13, { bold: true, color: '#7c3aed' }),
        text('vq', 515, 212, 70, 'Q = {q}', 13, { bold: true, color: '#7c3aed' }),
        ...lamp('lq', 585, 230, 'q == 1', 42, 'Q'),
        text('n', 300, 400, 560, 'Tip: fill in the P column first, then use P and C to find Q', 12, { color: '#475569' }),
        ...CIRCUITS.flatMap(([, , , , fp, fq], i) => truthTable(`t${i}`, 668, 60, 27, 26, ['A', 'B', 'C', 'P', 'Q'],
          bits3.map(([a, b, c]) => ({ cells: [a, b, c, fp(a, b, c), fq(fp(a, b, c), c)], lit: `a == ${a} and b == ${b} and c == ${c}` })), `circ == ${i + 1}`))
      ],
      controls: [select('circ', 'Circuit', CIRCUITS.map(([t], i) => [t, i + 1] as [string, number])), toggle('a', 'A'), toggle('b', 'B'), toggle('c', 'C')],
      settings: still
    })
  },
  {
    key: 'digital-adder', ...P, title: 'Adding binary numbers: half adder and full adder',
    description: 'Logic gates can add. A half adder adds two bits: Sum = A XOR B, Carry = A AND B. A full adder also adds a carry coming in from the column before.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('full', 'Full adder (with carry in)', 0, 0, 1, 1), V('a', 'Input A', 1, 0, 1, 1), V('b', 'Input B', 1, 0, 1, 1), V('cin', 'Carry in', 0, 0, 1, 1)],
      derived: [
        D('total', 'Total', 'a + b + (full ? cin : 0)', '', 0),
        D('sum', 'Sum bit', 'mod(a + b + (full ? cin : 0), 2)', '', 0),
        D('carry', 'Carry bit', 'floor((a + b + (full ? cin : 0))/2)', '', 0)
      ],
      objects: [
        wire('wA', 75, 120, 185, 120), wire('wB', 75, 200, 185, 200), when(wire('wC', 75, 280, 185, 280), 'full'),
        wire('wS', 315, 140, 420, 140), wire('wK', 315, 240, 420, 240),
        ...input('inA', 52, 120, 'a', 'A'), ...input('inB', 52, 200, 'b', 'B'),
        ...input('inC', 52, 280, 'cin', 'Cin', 'full'),
        when(gate('half', 250, 190, 130, 200, 'Half adder'), 'not full'),
        when(gate('fullB', 250, 190, 130, 200, 'Full adder'), 'full'),
        when(text('hIn', 250, 255, 120, 'Sum = A XOR B\nCarry = A AND B', 10), 'not full'),
        when(text('fIn', 250, 255, 120, 'Two half adders and an OR gate', 10), 'full'),
        ...lamp('ls', 450, 140, 'sum == 1', 42, 'Sum'), ...lamp('lk', 450, 240, 'carry == 1', 42, 'Carry'),
        text('vs', 368, 122, 40, '{sum}', 13, { bold: true }), text('vk', 368, 222, 40, '{carry}', 13, { bold: true }),
        when(text('eqH', 300, 40, 560, '{a} + {b} = {carry}{sum} in binary  (= {total} in decimal)', 18, { bold: true, color: '#4338ca' }), 'not full'),
        when(text('eqF', 300, 40, 560, '{a} + {b} + {cin} = {carry}{sum} in binary  (= {total} in decimal)', 18, { bold: true, color: '#4338ca' }), 'full'),
        text('n1', 300, 345, 560, 'In binary 1 + 1 = 10 (say "one zero"): write 0 as the sum and carry 1, just like 5 + 5 = 10 in decimal', 12),
        text('n2', 300, 400, 560, 'Many full adders in a row add long binary numbers: this is how a calculator adds', 11, { color: '#475569' }),
        ...truthTable('th', 640, 70, 40, 30, ['A', 'B', 'Carry', 'Sum'], bits2.map(([a, b]) => ({ cells: [a, b, (a + b) >> 1, (a + b) & 1], lit: `a == ${a} and b == ${b}` })), 'not full'),
        ...truthTable('tf', 628, 60, 36, 26, ['A', 'B', 'Cin', 'Carry', 'Sum'], bits3.map(([a, b, c]) => ({ cells: [a, b, c, (a + b + c) >> 1, (a + b + c) & 1], lit: `a == ${a} and b == ${b} and cin == ${c}` })), 'full')
      ],
      controls: [toggle('full', 'Full adder'), toggle('a', 'A'), toggle('b', 'B'), toggle('cin', 'Carry in')],
      settings: still
    })
  },
  {
    key: 'digital-car-buzzer', ...P, title: 'Logic in daily life: a car safety buzzer',
    description: 'The buzzer sounds when the engine is on AND (a door is open OR the seat belt is not on). Build it from a NAND gate and an AND gate.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('eng', 'Engine on', 1, 0, 1, 1), V('door', 'Door closed', 1, 0, 1, 1), V('belt', 'Seat belt on', 0, 0, 1, 1)],
      derived: [
        D('p', 'Door open or belt off', 'door == 1 and belt == 1 ? 0 : 1', '', 0),
        D('buzz', 'Buzzer', 'eng == 1 and (door == 0 or belt == 0) ? 1 : 0', '', 0)
      ],
      objects: [
        wire('wE', 75, 150, 385, 150), wire('wD', 75, 235, 185, 235), wire('wS', 75, 285, 185, 285),
        wire('wP1', 275, 260, 340, 260), wire('wP2', 340, 190, 340, 260), wire('wP3', 340, 190, 385, 190),
        wire('wO', 475, 170, 550, 170),
        ...input('inE', 52, 150, 'eng', 'E'), ...input('inD', 52, 235, 'door', 'D'), ...input('inS', 52, 285, 'belt', 'S'),
        text('lE', 52, 120, 120, 'Engine on', 10, { bold: true }), text('lD', 52, 205, 120, 'Door closed', 10, { bold: true }), text('lS', 52, 315, 120, 'Seat belt on', 10, { bold: true }),
        gate('gNand', 230, 260, 90, 70, 'NAND'), gate('gAnd', 430, 170, 90, 80, 'AND'),
        text('vp', 300, 240, 60, '{p}', 13, { bold: true, color: '#7c3aed' }),
        text('vb', 510, 152, 60, '{buzz}', 13, { bold: true, color: '#7c3aed' }),
        ball('bzOff', 590, 170, 50, '#e5e7eb', 'Buzzer'),
        when(ball('bzOn', 590, 170, 50, '#f87171', 'BUZZ', { w: '56 + 8*sin(t*25)', h: '56 + 8*sin(t*25)' }), 'buzz == 1'),
        when(text('mOn', 300, 40, 560, 'Buzzer on: the engine is running and a door is open or the seat belt is off', 14, { bold: true, color: '#b91c1c' }), 'buzz == 1'),
        when(text('mOk', 300, 40, 560, 'Quiet: the car is safe to drive (or the engine is off)', 14, { bold: true, color: '#15803d' }), 'buzz == 0'),
        text('eq', 300, 370, 560, 'Buzzer = E AND NOT (D AND S) = E AND (D NAND S)', 14, { bold: true, color: '#4338ca' }),
        text('n', 300, 410, 560, '1 = yes, 0 = no. The NAND gate gives 1 when the door is open or the belt is off', 11, { color: '#475569' }),
        ...truthTable('t', 660, 60, 33, 26, ['E', 'D', 'S', 'Buzz'], bits3.map(([e, d, s]) => ({ cells: [e, d, s, e & (1 - (d & s))], lit: `eng == ${e} and door == ${d} and belt == ${s}` })))
      ],
      controls: [toggle('eng', 'Engine on'), toggle('door', 'Door closed'), toggle('belt', 'Seat belt on')],
      settings: running
    })
  },
  {
    key: 'digital-security-light', ...P, title: 'Logic in daily life: an automatic security light',
    description: 'A light sensor (LDR) says when it is dark. The lamp comes on when it is dark AND someone moves, OR when the manual switch is on.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [V('light', 'Light level outside', 70, 0, 100, 1, '%'), V('move', 'Someone moving', 0, 0, 1, 1), V('manual', 'Manual switch on', 0, 0, 1, 1)],
      derived: [
        D('dark', 'Dark (from the LDR)', 'light < 30 ? 1 : 0', '', 0),
        D('p', 'Dark and moving', 'light < 30 and move == 1 ? 1 : 0', '', 0),
        D('lampOn', 'Lamp', '(light < 30 and move == 1) or manual == 1 ? 1 : 0', '', 0)
      ],
      objects: [
        wire('wL', 95, 140, 215, 140), wire('wM', 75, 190, 215, 190), wire('wW', 75, 280, 400, 280),
        wire('wW2', 400, 245, 400, 280), wire('wW3', 400, 245, 425, 245),
        wire('wP1', 305, 165, 380, 165), wire('wP2', 380, 165, 380, 200), wire('wP3', 380, 200, 425, 200),
        wire('wO', 515, 220, 646, 220),
        rect('ldr', 62, 140, 66, 34, '#fef3c7', '#a16207', 'LDR'),
        text('ld', 62, 112, 140, 'Dark = {dark}', 11, { bold: true }),
        ...input('inM', 52, 190, 'move', 'M'), ...input('inW', 52, 280, 'manual', 'W'),
        text('lM', 52, 216, 120, 'Movement sensor', 9), text('lW', 52, 306, 120, 'Manual switch', 9),
        gate('gAnd', 260, 165, 90, 80, 'AND'), gate('gOr', 470, 220, 90, 80, 'OR'),
        text('vp', 342, 148, 40, '{p}', 12, { bold: true, color: '#7c3aed' }),
        text('vo', 560, 202, 40, '{lampOn}', 12, { bold: true, color: '#7c3aed' }),
        when(rect('day', 690, 200, 200, 260, '#bae6fd', '#7dd3fc'), 'dark == 0'),
        when(rect('night', 690, 200, 200, 260, '#1e293b', '#0f172a'), 'dark == 1'),
        when(ball('sun', 750, 110, 40, '#fde047'), 'dark == 0'),
        when(ball('moon', 750, 110, 30, '#e2e8f0'), 'dark == 1'),
        rect('pole', 650, 250, 8, 160, '#475569', '#334155'),
        ...lamp('bulb', 650, 160, 'lampOn == 1', 36),
        when(text('mOn', 300, 40, 560, 'Lamp on', 16, { bold: true, color: '#b45309' }), 'lampOn == 1'),
        when(text('mOff', 300, 40, 560, 'Lamp off', 16, { bold: true, color: '#475569' }), 'lampOn == 0'),
        text('eq', 300, 360, 560, 'Lamp = (Dark AND Movement) OR Manual', 15, { bold: true, color: '#4338ca' }),
        text('n', 300, 405, 560, 'The LDR\'s resistance rises in the dark; the circuit turns this into a 1 when the light level is below 30%', 11, { color: '#475569' })
      ],
      controls: [slider('light'), toggle('move', 'Someone moving'), toggle('manual', 'Manual switch')],
      settings: still
    })
  },
  {
    key: 'digital-transistor-switch', ...P, title: 'The transistor as a switch',
    description: 'A small base current switches on a much bigger collector current. Below about 0.7 V at the base the transistor is off; with enough base current it is fully on and the LED lights.',
    build: () => doc({
      stage: stage('#f8fafc'),
      variables: [
        V('ldr', 'Input from a light sensor (LDR)', 0, 0, 1, 1),
        V('vset', 'Input voltage', 2, 0, 5, 0.1, 'V'), V('light', 'Light on the LDR', 50, 0, 100, 1, '%'),
        V('rb', 'Base resistor', 10, 1, 100, 1, 'kΩ'), V('beta', 'Current gain of the transistor', 100, 50, 300, 10)
      ],
      derived: [
        D('rl', 'Resistance of the LDR', '200/(1 + light)', 'kΩ', 1),
        D('vin', 'Voltage into the base resistor', 'ldr ? 5*(200/(1 + light))/(200/(1 + light) + 47) : vset', 'V', 2),
        D('ib', 'Base current', 'max(0, vin - 0.7)/rb', 'mA', 3),
        D('ic', 'Collector current', 'min(beta*max(0, vin - 0.7)/rb, 19)', 'mA', 1),
        D('fullOn', 'Fully on', 'beta*max(0, vin - 0.7)/rb >= 19 ? 1 : 0', '', 0)
      ],
      objects: [
        rect('vcc', 470, 80, 300, 10, '#fecaca', '#dc2626', ''), text('vccT', 640, 80, 80, '+6 V', 12, { bold: true, color: '#b91c1c' }),
        rect('gnd', 400, 410, 500, 10, '#cbd5e1', '#475569', ''), text('gndT', 670, 410, 60, '0 V', 12, { bold: true }),
        wire('cw1', 500, 85, 500, 115), rect('rc', 500, 130, 70, 30, '#ffffff', '#334155', '200 Ω'),
        wire('cw2', 500, 145, 500, 185), ball('ledOff', 500, 205, 34, '#e5e7eb', 'LED'),
        when(ball('ledDim', 500, 205, 34, '#fde68a', 'LED'), 'ic > 1 and ic < 10'),
        when(ball('ledOn', 500, 205, 42, '#facc15', 'LED'), 'ic >= 10'),
        wire('cw3', 500, 222, 500, 262),
        O('ellipse', 'tr', 500, 300, 76, 76, { fill: '#e0e7ff', stroke: '#4338ca', strokeWidth: 2, label: 'NPN' }),
        text('tC', 525, 262, 30, 'C', 12, { bold: true }), text('tB', 448, 285, 30, 'B', 12, { bold: true }), text('tE', 525, 342, 30, 'E', 12, { bold: true }),
        wire('ew', 500, 338, 500, 405),
        wire('bw1', 380, 300, 462, 300), rect('rbBox', 330, 300, 90, 30, '#ffffff', '#334155', 'Rb'), text('rbT', 330, 330, 120, '{rb} kΩ', 11, { bold: true }),
        wire('bw0', 200, 300, 285, 300),
        when(rect('srcV', 150, 300, 110, 44, '#dbeafe', '#2563eb', 'Input'), 'not ldr'), when(text('srcVT', 150, 345, 160, '{vset} V', 12, { bold: true }), 'not ldr'),
        when(rect('srcL', 150, 300, 110, 44, '#fef3c7', '#a16207', 'LDR + 47 kΩ'), 'ldr'),
        when(text('ldT', 150, 345, 180, 'Dark: LDR resistance high, input voltage high', 10, { color: '#a16207' }), 'ldr'),
        when(arrow('flow', 540, 160, 120, '#dc2626', { flow: true, dashed: true }, { flowSpeed: '5 + ic*4' }, { rotation: 90 }), 'ic > 0.5'),
        readout('vBox', 690, 120, 'Voltage in', 'vin', 'V', 2, 190),
        readout('bBox', 690, 185, 'Base current (small)', 'ib', 'mA', 3, 190),
        readout('cBox', 690, 250, 'Collector current (big)', 'ic', 'mA', 1, 190),
        when(text('off', 300, 40, 560, 'OFF: the base voltage is below about 0.7 V, no current flows. Like an open switch', 14, { bold: true, color: '#475569' }), 'vin <= 0.7'),
        when(text('part', 300, 40, 560, 'Partly on: collector current = gain × base current', 14, { bold: true, color: '#b45309' }), 'vin > 0.7 and fullOn == 0'),
        when(text('on', 300, 40, 560, 'Fully ON: the transistor acts like a closed switch and the LED is bright', 14, { bold: true, color: '#15803d' }), 'vin > 0.7 and fullOn == 1'),
        text('n', 690, 345, 200, 'A tiny base current controls a big collector current. With the LDR this makes a light that comes on in the dark', 10, { color: '#475569' })
      ],
      controls: [toggle('ldr', 'Use the light sensor'), slider('vset'), slider('light'), slider('rb'), slider('beta')],
      settings: running
    })
  }
]
