import { describe, it, expect } from 'vitest'
import { compile, checkFormula, fillTemplate } from '../expr'
import { SimEngine, normalizeDoc } from '../engine'
import { TEMPLATES, templateByKey } from '../templates'

const run = (key: string, seconds: number, setup?: (e: SimEngine) => void) => {
  const e = new SimEngine(normalizeDoc(JSON.parse(JSON.stringify(templateByKey(key)!.build()))))
  setup?.(e)
  e.play()
  const dt = 1 / 60
  for (let i = 0; i < Math.round(seconds / dt); i++) e.frame(dt)
  return e
}

describe('expressions', () => {
  it('does arithmetic, functions, comparisons and the conditional', () => {
    expect(compile('2 + 3*4^2')({})).toBe(50)
    expect(compile('-2^2')({})).toBe(-4)
    expect(compile('2*pi*sqrt(L/g)')({ L: 1, g: 9.81 })).toBeCloseTo(2.006, 3)
    expect(compile('a > 1 ? 10 : 20')({ a: 2 })).toBe(10)
    expect(compile('if(a == 1, 5, 6)')({ a: 1 })).toBe(5)
    expect(compile('bob.angle + 1')({ 'bob.angle': 4 })).toBe(5)
    expect(compile('sind(30)')({})).toBeCloseTo(0.5)
    expect(compile('not 0 and 1')({})).toBe(1)
  })
  it('never reaches outside its own numbers', () => {
    expect(compile('constructor')({})).toBeNaN()
    expect(compile('__proto__')({})).toBeNaN()
    expect(checkFormula('alert(1)')).toMatch(/Unknown function/)
    expect(checkFormula('a["x"]')).toBeTruthy()
    expect(checkFormula('x; y')).toBeTruthy()
    expect(checkFormula('L', ['L'])).toBeNull()
    expect(checkFormula('Q', ['L'])).toMatch(/Unknown name/)
  })
  it('fills {formula} templates', () => {
    expect(fillTemplate('T = {2*x} s', { x: 1.234 })).toBe('T = 2.47 s')
  })
})

describe('templates', () => {
  it('every template runs without errors', () => {
    for (const t of TEMPLATES) {
      const e = new SimEngine(normalizeDoc(t.build()))
      e.play()
      for (let i = 0; i < 90; i++) e.frame(1 / 60)
      expect(e.rts.length, t.key).toBe(t.build().objects.length)
      for (const c of t.build().controls) if (c.variable) expect(t.build().variables.some(v => v.name === c.variable), `${t.key}: ${c.variable}`).toBe(true)
    }
  })

  it('pendulum: the measured period matches 2π√(L/g)', () => {
    const e = run('simple-pendulum', 0, x => { x.setVar('theta0', 5); x.setVar('L', 100) })
    const bob = e.byName.get('bob')!
    const dt = 1 / 240
    let last = Math.sign(bob.state.th), crossings: number[] = []
    for (let i = 0; i < 240 * 8; i++) {
      e.frame(dt)
      const s = Math.sign(bob.state.th)
      if (s > 0 && last < 0) crossings.push(e.t)
      last = s
    }
    const measured = (crossings[crossings.length - 1] - crossings[0]) / (crossings.length - 1)
    expect(measured).toBeCloseTo(2 * Math.PI * Math.sqrt(1 / 9.81), 1)
    expect(e.scope.T).toBeCloseTo(2.006, 2)
  })

  it('pendulum: changing the starting angle restarts the swing from the new angle', () => {
    const e = run('simple-pendulum', 1)
    e.setVar('theta0', 60)
    e.frame(0)
    expect(e.byName.get('bob')!.out.angle).toBeCloseTo(60, 5)
  })

  it('circuit: the current follows Ohm\'s law and the switch breaks it', () => {
    const e = run('electric-circuit', 0.1)
    // the voltage slider moves by itself while it plays: read V as it is now
    expect(e.byName.get('ammeter')!.out.value).toBeCloseTo(e.vars.V / (10 + 6 + 0.1), 3)
    expect(e.byName.get('bulb')!.out.brightness).toBeGreaterThan(0)
    e.setVar('closed', 0); e.frame(0.02)
    expect(e.byName.get('ammeter')!.out.value).toBeCloseTo(0, 6)
    expect(e.byName.get('bulb')!.out.brightness).toBe(0)
  })

  it('reflection: angle of incidence equals angle of reflection', () => {
    const e = run('reflection', 0, x => x.setVar('i', 35))
    e.frame(0)
    const ray = e.byName.get('ray')!
    expect(ray.out.incidence).toBeCloseTo(35, 1)
    expect(ray.out.outAngle).toBeCloseTo(35, 1)
  })

  it('refraction: Snell\'s law', () => {
    const e = run('refraction', 0, x => { x.setVar('i', 40); x.setVar('n', 1.5) })
    e.frame(0)
    const ray = e.byName.get('ray')!
    expect(ray.out.incidence).toBeCloseTo(40, 1)
    expect(ray.out.outAngle).toBeCloseTo(Math.asin(Math.sin(40 * Math.PI / 180) / 1.5) * 180 / Math.PI, 1)
  })

  it('market: equilibrium where demand meets supply', () => {
    const e = run('demand-supply', 0)
    const E = e.byName.get('E')!
    expect(E.out.quantity).toBeCloseTo(7, 6)
    expect(E.out.price).toBeCloseTo(9, 6)
    e.setVar('dShift', 2); e.frame(0)
    expect(E.out.quantity).toBeGreaterThan(7)
  })

  it('simultaneous equations: the point is the solution', () => {
    const e = run('simultaneous-equations', 0)
    expect(e.scope.xs).toBeCloseTo(2)
    expect(e.scope.ys).toBeCloseTo(3)
  })

  it('projectile: lands at the range in theory and the rule pauses it', () => {
    const e = run('projectile-motion', 5)
    const ball = e.byName.get('ball')!
    expect(ball.out.landed).toBe(1)
    expect(ball.out.x).toBeCloseTo(ball.out.range, 0)
    expect(e.playing).toBe(false)
  })
})
