import { describe, it, expect } from 'vitest'
import { TEMPLATES } from '../templates'
import { MORE_TEMPLATES } from '../templatesMore'
import { TRADE_TEMPLATES } from '../templatesTrade'
import { MODERN_TEMPLATES } from '../templatesModern'
import { DIGITAL_TEMPLATES } from '../templatesDigital'
import { SimEngine, normalizeDoc } from '../engine'
import { getComponent } from '../registry'
import { checkFormula } from '../expr'
import { SUBJECTS } from '../types'
import '../components'

const BOX = new Set(['x', 'y', 'w', 'h', 'rotation', 'visible'])
const RESERVED = new Set(['t', 'pi', 'PI', 'e', 'true', 'false', 'playing', 'and', 'or', 'not', 'x'])

describe('more templates', () => {
  it('are many, with unique keys, in known subjects', () => {
    expect(MORE_TEMPLATES.length).toBeGreaterThanOrEqual(40)
    const keys = TEMPLATES.map(t => t.key)
    expect(new Set(keys).size).toBe(keys.length)
    for (const t of TEMPLATES) expect(SUBJECTS.some(s => s.key === t.subject), t.key).toBe(true)
  })

  for (const t of [...MORE_TEMPLATES, ...TRADE_TEMPLATES, ...MODERN_TEMPLATES, ...DIGITAL_TEMPLATES]) {
    it(`${t.key}: parts, settings and formulas are all valid, and it runs`, () => {
      const d = t.build()
      const names = ['t', 'playing', ...d.variables.map(v => v.name), ...d.derived.map(x => x.name)]
      const all = [...d.variables.map(v => v.name), ...d.derived.map(x => x.name), ...d.objects.map(o => o.name)]
      expect(new Set(all).size, `duplicate names in ${t.key}: ${all.filter((n, i) => all.indexOf(n) !== i)}`).toBe(all.length)
      for (const n of all) {
        expect(RESERVED.has(n), `${t.key}: reserved name ${n}`).toBe(false)
        expect(/^[A-Za-z_][A-Za-z0-9_]{0,39}$/.test(n), `${t.key}: bad name ${n}`).toBe(true)
      }
      for (const o of d.objects) {
        const def = getComponent(o.type)
        expect(def, `${t.key}: unknown part ${o.type}`).toBeTruthy()
        names.push(`${o.name}.x`, `${o.name}.y`, ...(def!.outputs || []).map(k => `${o.name}.${k.key}`))
      }
      const check = (f: string, where: string) => { const err = checkFormula(f, names); expect(err, `${t.key} ${where}: ${f} -> ${err}`).toBeNull() }
      for (const x of d.derived) check(x.expr, x.name)
      for (const o of d.objects) {
        const def = getComponent(o.type)!
        const keys = new Set(def.props.map(p => p.key))
        for (const k of Object.keys(o.props)) expect(keys.has(k), `${t.key} ${o.name}: no setting "${k}" on ${o.type}`).toBe(true)
        for (const [k, f] of Object.entries(o.bind)) {
          expect(keys.has(k) || BOX.has(k), `${t.key} ${o.name}: cannot bind "${k}"`).toBe(true)
          check(f, `${o.name}.${k}`)
        }
        for (const p of def.props) {
          const v = o.props[p.key]
          if (typeof v !== 'string') continue
          // a plane's curves and a graph's lines are formulas of x
          if (p.type === 'formula' && v.trim()) { const err = checkFormula(v, [...names, 'x']); expect(err, `${t.key} ${o.name}.${p.key}: ${v} -> ${err}`).toBeNull() }
          if (p.type === 'text') for (const m of v.matchAll(/\{([^{}]+)\}/g)) check(m[1], `${o.name}.${p.key} text`)
          if (p.type === 'select') expect(p.options?.some(op => op.value === v), `${t.key} ${o.name}: ${p.key}=${v}`).toBe(true)
          if (p.type === 'object' && v) expect(d.objects.some(x => x.name === v), `${t.key} ${o.name}: ${p.key} -> ${v}`).toBe(true)
        }
      }
      for (const r of d.rules) { check(r.when, 'rule') ; if (r.action === 'set') check(r.expr, 'rule set') }
      for (const c of d.controls) {
        if (c.variable) expect(d.variables.some(v => v.name === c.variable), `${t.key}: control for ${c.variable}`).toBe(true)
        for (const op of c.options) { const v = d.variables.find(x => x.name === c.variable)!; expect(op.value >= v.min && op.value <= v.max, `${t.key}: option ${op.label} outside ${v.name}'s range`).toBe(true) }
      }
      for (const v of d.variables) expect(v.value >= v.min && v.value <= v.max, `${t.key}: ${v.name} starts outside its range`).toBe(true)
      const e = new SimEngine(normalizeDoc(JSON.parse(JSON.stringify(d))))
      e.play()
      for (let i = 0; i < 180; i++) e.frame(1 / 60)
      for (const rt of e.rts) for (const [k, val] of Object.entries(rt.out)) expect(Number.isFinite(val) || Number.isNaN(val), `${t.key} ${rt.def.type}.${k}`).toBe(true)
    })
  }
})
