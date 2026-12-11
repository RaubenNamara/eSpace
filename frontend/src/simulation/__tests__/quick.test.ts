import { describe, it, expect } from 'vitest'
import { emptyDoc, newId, type SimObject } from '../types'
import { addSliderFor, removeSliderFor, sliderVariableOf, nameFromLabel, niceStep, addReadoutFor, addGraphFor, freeName } from '../quick'
import type { PropDef } from '../registry'

const bob = (): SimObject => ({ id: newId(), type: 'pendulum', name: 'bob', x: 200, y: 200, w: 260, h: 300, rotation: 0, visible: true, locked: false, draggable: false, props: {}, bind: {} })
const LEN: PropDef = { key: 'length', label: 'String length', type: 'number', min: 5, max: 300, unit: 'cm' }

describe('quick helpers', () => {
  it('names from labels', () => {
    expect(nameFromLabel('String length')).toBe('stringLength')
    expect(nameFromLabel('Mass of bob (kg)')).toBe('massOfBob')
    expect(niceStep(0, 100)).toBe(1)
    expect(niceStep(0, 1)).toBe(0.01)
  })

  it('adds a slider: variable + binding + control, once', () => {
    const d = emptyDoc(); const o = bob(); d.objects.push(o)
    const v = addSliderFor(d, o, LEN, 60)
    expect(v).toMatchObject({ name: 'stringLength', value: 60, unit: 'cm' })
    expect(v.min).toBeLessThanOrEqual(60); expect(v.max).toBeGreaterThanOrEqual(60)
    expect(o.bind.length).toBe('stringLength')
    expect(d.controls).toHaveLength(1)
    expect(sliderVariableOf(d, o, 'length')).toBe(v)
    addSliderFor(d, o, LEN, 60)
    expect(d.variables).toHaveLength(1)
    expect(d.controls).toHaveLength(1)
  })

  it('removes the slider and keeps the value', () => {
    const d = emptyDoc(); const o = bob(); d.objects.push(o)
    const v = addSliderFor(d, o, LEN, 60)
    v.value = 80
    removeSliderFor(d, o, 'length')
    expect(o.bind.length).toBeUndefined()
    expect(o.props.length).toBe(80)
    expect(d.variables).toHaveLength(0)
    expect(d.controls).toHaveLength(0)
  })

  it('keeps a variable another formula still uses', () => {
    const d = emptyDoc(); const o = bob(); d.objects.push(o)
    addSliderFor(d, o, LEN, 60)
    d.derived.push({ name: 'T', label: 'Period', expr: '2*pi*sqrt(stringLength/100/9.8)', unit: 's', decimals: 2 })
    removeSliderFor(d, o, 'length')
    expect(d.variables).toHaveLength(1)
  })

  it('adds a readout and a graph of a value, with free names', () => {
    const d = emptyDoc(); const o = bob(); d.objects.push(o)
    const r = addReadoutFor(d, o, { key: 'period', label: 'Period', unit: 's' })
    expect(r.props.formula).toBe('bob.period')
    const g = addGraphFor(d, o, { key: 'angle', label: 'Angle', unit: '°' })
    expect(g.props.y1).toBe('bob.angle')
    expect(freeName(d, 'bob')).toBe('bob2')
    expect(r.x + r.w / 2).toBeLessThanOrEqual(d.stage.width)
  })
})
