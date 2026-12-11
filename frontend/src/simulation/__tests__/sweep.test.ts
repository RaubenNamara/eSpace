import { describe, it, expect } from 'vitest'
import { SimEngine, normalizeDoc } from '../engine'
import { TEMPLATES } from '../templates'

const build = (key: string) => normalizeDoc(JSON.parse(JSON.stringify(TEMPLATES.find(t => t.key === key)!.build())))
const run = (e: SimEngine, s: number) => { for (let i = 0; i < s * 60; i++) e.frame(1 / 60) }

describe('a slider that moves by itself while it plays', () => {
  it('moves the first slider of a still simulation, to and fro within its range', () => {
    const e = new SimEngine(build('ohms-law'))
    const v = e.sweepVariable()!
    expect(v).toBeTruthy()
    const start = e.vars[v.name]
    e.play(); run(e, 1)
    expect(e.vars[v.name]).not.toBe(start)
    const seen: number[] = []
    for (let i = 0; i < 20; i++) { run(e, 0.5); seen.push(e.vars[v.name]) }
    expect(Math.min(...seen)).toBeGreaterThanOrEqual(Math.min(v.min, v.max))
    expect(Math.max(...seen)).toBeLessThanOrEqual(Math.max(v.min, v.max))
  })
  it('does nothing while paused, and leaves simulations that move with time alone', () => {
    const e = new SimEngine(build('ohms-law'))
    const v = e.sweepVariable()!
    const start = e.vars[v.name]
    run(e, 1)
    expect(e.vars[v.name]).toBe(start)
    expect(new SimEngine(build('simple-pendulum')).sweepVariable()).toBeNull()
  })
  it('stops when the student sets the slider, until Reset', () => {
    const e = new SimEngine(build('ohms-law'))
    const v = e.sweepVariable()!
    e.play(); run(e, 0.5)
    e.setVar(v.name, v.min)
    run(e, 1)
    expect(e.vars[v.name]).toBe(v.min)
    e.reset(); e.play(); run(e, 0.5)
    expect(e.vars[v.name]).not.toBe(v.value)
  })
  it("can be turned off ('') or pointed at another slider", () => {
    const d = build('ohms-law')
    expect(new SimEngine({ ...d, settings: { ...d.settings, sweep: '' } }).sweepVariable()).toBeNull()
    const other = d.variables[d.variables.length - 1].name
    expect(new SimEngine({ ...d, settings: { ...d.settings, sweep: other } }).sweepVariable()?.name).toBe(other)
  })
})
