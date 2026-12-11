/**
 * The Simulation Studio's expression language: what a teacher types to connect things
 * ("2*pi*sqrt(L/g)", "closed ? V/R : 0", "bob.angle"). Parsed here into small functions - never
 * eval() or new Function() - so a simulation can only do arithmetic on its own numbers.
 *
 * Numbers only (true = 1, false = 0). Names: the simulation's variables, derived values, t (time
 * in seconds) and objects' outputs ("bob.angle"). Unknown names give NaN, so a mistake shows as a
 * blank reading rather than breaking the page.
 */

export type Scope = Record<string, number>
export type Compiled = (scope: Scope) => number

const FUNCS: Record<string, (...a: number[]) => number> = Object.freeze({
  sin: Math.sin, cos: Math.cos, tan: Math.tan,
  asin: Math.asin, acos: Math.acos, atan: Math.atan, atan2: Math.atan2,
  sind: (d: number) => Math.sin(d * Math.PI / 180),
  cosd: (d: number) => Math.cos(d * Math.PI / 180),
  tand: (d: number) => Math.tan(d * Math.PI / 180),
  asind: (v: number) => Math.asin(v) * 180 / Math.PI,
  acosd: (v: number) => Math.acos(v) * 180 / Math.PI,
  atand: (v: number) => Math.atan(v) * 180 / Math.PI,
  atan2d: (y: number, x: number) => Math.atan2(y, x) * 180 / Math.PI,
  sqrt: Math.sqrt, cbrt: Math.cbrt, abs: Math.abs, sign: Math.sign,
  exp: Math.exp, ln: Math.log, log: Math.log10, log10: Math.log10, log2: Math.log2,
  floor: Math.floor, ceil: Math.ceil, round: Math.round, trunc: Math.trunc,
  pow: Math.pow, hypot: Math.hypot,
  min: (...a: number[]) => (a.length ? Math.min(...a) : NaN),
  max: (...a: number[]) => (a.length ? Math.max(...a) : NaN),
  clamp: (v: number, lo: number, hi: number) => Math.min(Math.max(v, lo), hi),
  mod: (a: number, b: number) => ((a % b) + b) % b,
  rad: (d: number) => d * Math.PI / 180,
  deg: (r: number) => r * 180 / Math.PI,
  lerp: (a: number, b: number, k: number) => a + (b - a) * k,
  step: (edge: number, v: number) => (v >= edge ? 1 : 0),
  between: (v: number, lo: number, hi: number) => (v >= lo && v <= hi ? 1 : 0),
  roundto: (v: number, d: number) => { const k = Math.pow(10, Math.max(0, Math.min(8, Math.round(d)))); return Math.round(v * k) / k },
  // if(condition, then, else) - the same as condition ? then : else
  if: (c: number, a: number, b: number) => (c ? a : b)
})

const CONSTS: Record<string, number> = Object.freeze({ pi: Math.PI, PI: Math.PI, e: Math.E, true: 1, false: 0 })

export const FUNCTION_NAMES = Object.keys(FUNCS)

type Tok =
  | { k: 'num'; v: number }
  | { k: 'id'; v: string }
  | { k: 'op'; v: string }

const MAX_LEN = 400

function tokenize(src: string): Tok[] {
  const out: Tok[] = []
  let i = 0
  while (i < src.length) {
    const c = src[i]
    if (c === ' ' || c === '\t' || c === '\n' || c === '\r') { i++; continue }
    if ((c >= '0' && c <= '9') || (c === '.' && src[i + 1] >= '0' && src[i + 1] <= '9')) {
      const m = /^(\d+\.?\d*|\.\d+)(e[+-]?\d+)?/i.exec(src.slice(i))!
      out.push({ k: 'num', v: parseFloat(m[0]) })
      i += m[0].length
      continue
    }
    if (/[A-Za-z_]/.test(c)) {
      const m = /^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*/.exec(src.slice(i))!
      const word = m[0]
      i += word.length
      if (word === 'and') out.push({ k: 'op', v: '&&' })
      else if (word === 'or') out.push({ k: 'op', v: '||' })
      else if (word === 'not') out.push({ k: 'op', v: '!' })
      else out.push({ k: 'id', v: word })
      continue
    }
    const two = src.slice(i, i + 2)
    if (['<=', '>=', '==', '!=', '&&', '||', '**'].includes(two)) {
      out.push({ k: 'op', v: two === '**' ? '^' : two })
      i += 2
      continue
    }
    if ('+-*/%^()<>!?:,'.includes(c)) {
      out.push({ k: 'op', v: c })
      i++
      continue
    }
    if (c === '=') { out.push({ k: 'op', v: '==' }); i++; continue }
    throw new Error(`"${c}" can't be used in a formula`)
  }
  return out
}

class Parser {
  private p = 0
  constructor(private toks: Tok[], private names: Set<string> | null) {}

  parse(): Compiled {
    if (!this.toks.length) throw new Error('Empty formula')
    const f = this.ternary()
    if (this.p < this.toks.length) throw new Error('Something is left over at the end of the formula')
    return f
  }

  private peek(v?: string): boolean {
    const t = this.toks[this.p]
    return !!t && t.k === 'op' && (v === undefined || t.v === v)
  }
  private eat(v: string): boolean {
    if (this.peek(v)) { this.p++; return true }
    return false
  }
  private expect(v: string) {
    if (!this.eat(v)) throw new Error(`Expected "${v}"`)
  }

  private ternary(): Compiled {
    const c = this.or()
    if (this.eat('?')) {
      const a = this.ternary()
      this.expect(':')
      const b = this.ternary()
      return s => (c(s) ? a(s) : b(s))
    }
    return c
  }
  private or(): Compiled {
    let l = this.and()
    while (this.eat('||')) { const a = l, b = this.and(); l = s => (a(s) || b(s) ? 1 : 0) }
    return l
  }
  private and(): Compiled {
    let l = this.cmp()
    while (this.eat('&&')) { const a = l, b = this.cmp(); l = s => (a(s) && b(s) ? 1 : 0) }
    return l
  }
  private cmp(): Compiled {
    const l = this.add()
    for (const op of ['<=', '>=', '<', '>', '==', '!=']) {
      if (this.eat(op)) {
        const r = this.add()
        switch (op) {
          case '<=': return s => (l(s) <= r(s) ? 1 : 0)
          case '>=': return s => (l(s) >= r(s) ? 1 : 0)
          case '<': return s => (l(s) < r(s) ? 1 : 0)
          case '>': return s => (l(s) > r(s) ? 1 : 0)
          case '==': return s => (Math.abs(l(s) - r(s)) < 1e-9 ? 1 : 0)
          default: return s => (Math.abs(l(s) - r(s)) >= 1e-9 ? 1 : 0)
        }
      }
    }
    return l
  }
  private add(): Compiled {
    let l = this.mul()
    for (;;) {
      if (this.eat('+')) { const a = l, b = this.mul(); l = s => a(s) + b(s) }
      else if (this.eat('-')) { const a = l, b = this.mul(); l = s => a(s) - b(s) }
      else return l
    }
  }
  private mul(): Compiled {
    let l = this.unary()
    for (;;) {
      if (this.eat('*')) { const a = l, b = this.unary(); l = s => a(s) * b(s) }
      else if (this.eat('/')) { const a = l, b = this.unary(); l = s => a(s) / b(s) }
      else if (this.eat('%')) { const a = l, b = this.unary(); l = s => a(s) % b(s) }
      else return l
    }
  }
  private unary(): Compiled {
    if (this.eat('-')) { const a = this.unary(); return s => -a(s) }
    if (this.eat('+')) return this.unary()
    if (this.eat('!')) { const a = this.unary(); return s => (a(s) ? 0 : 1) }
    return this.pow()
  }
  private pow(): Compiled {
    const base = this.atom()
    if (this.eat('^')) {
      const ex = this.unary()
      return s => Math.pow(base(s), ex(s))
    }
    return base
  }
  private atom(): Compiled {
    const t = this.toks[this.p]
    if (!t) throw new Error('The formula ends too soon')
    if (t.k === 'num') { this.p++; const v = t.v; return () => v }
    if (t.k === 'id') {
      this.p++
      const name = t.v
      if (this.eat('(')) {
        const fn = Object.prototype.hasOwnProperty.call(FUNCS, name) ? FUNCS[name] : null
        if (!fn) throw new Error(`Unknown function "${name}"`)
        const args: Compiled[] = []
        if (!this.eat(')')) {
          do { args.push(this.ternary()) } while (this.eat(','))
          this.expect(')')
        }
        if (name === 'if') {
          if (args.length !== 3) throw new Error('if needs three parts: if(condition, then, else)')
          const [c, a, b] = args
          return s => (c(s) ? a(s) : b(s))
        }
        if (args.length === 1) { const a = args[0]; return s => fn(a(s)) }
        if (args.length === 2) { const a = args[0], b = args[1]; return s => fn(a(s), b(s)) }
        return s => fn(...args.map(a => a(s)))
      }
      if (Object.prototype.hasOwnProperty.call(CONSTS, name)) { const v = CONSTS[name]; return () => v }
      if (this.names && !this.names.has(name)) throw new Error(`Unknown name "${name}"`)
      return s => (Object.prototype.hasOwnProperty.call(s, name) ? s[name] : NaN)
    }
    if (this.eat('(')) {
      const e = this.ternary()
      this.expect(')')
      return e
    }
    throw new Error(`Unexpected "${t.v}"`)
  }
}

const cache = new Map<string, Compiled | Error>()

/** The formula as a function of the scope; a broken formula gives NaN (never throws). */
export function compile(src: string | number | null | undefined): Compiled {
  if (typeof src === 'number') return () => src
  const text = String(src ?? '').trim()
  if (!text) return () => NaN
  let hit = cache.get(text)
  if (hit === undefined) {
    try {
      if (text.length > MAX_LEN) throw new Error('Formula is too long')
      hit = new Parser(tokenize(text), null).parse()
    } catch (e) {
      hit = e instanceof Error ? e : new Error(String(e))
    }
    if (cache.size > 2000) cache.clear()
    cache.set(text, hit)
  }
  return hit instanceof Error ? () => NaN : hit
}

export function evaluate(src: string | number | null | undefined, scope: Scope): number {
  return compile(src)(scope)
}

/** null when the formula is fine; otherwise what is wrong, in plain words. */
export function checkFormula(src: string, names?: Iterable<string>): string | null {
  const text = String(src ?? '').trim()
  if (!text) return 'Empty formula'
  if (text.length > MAX_LEN) return 'Formula is too long'
  try {
    new Parser(tokenize(text), names ? new Set(names) : null).parse()
    return null
  } catch (e) {
    return e instanceof Error ? e.message : String(e)
  }
}

/** The names a formula reads (to show what a value depends on). */
export function namesIn(src: string): string[] {
  try {
    return [...new Set(tokenize(String(src ?? '')).filter(t => t.k === 'id').map(t => (t as { v: string }).v))]
      .filter(n => !Object.prototype.hasOwnProperty.call(FUNCS, n) && !Object.prototype.hasOwnProperty.call(CONSTS, n))
  } catch {
    return []
  }
}

/** A number for display: up to `decimals` places, no trailing zeros unless fixed. */
export function formatNumber(v: number, decimals = 2, fixed = false): string {
  if (!Number.isFinite(v)) return '-'
  const r = Number(v.toFixed(Math.max(0, Math.min(6, decimals))))
  return fixed ? r.toFixed(Math.max(0, Math.min(6, decimals))) : String(r === 0 ? 0 : r)
}

/** "Period: {T} s" - each {formula} replaced by its value. */
export function fillTemplate(text: string, scope: Scope, decimals = 2): string {
  if (!text || text.indexOf('{') < 0) return text || ''
  return text.replace(/\{([^{}]{1,200})\}/g, (_m, f: string) => formatNumber(evaluate(f, scope), decimals))
}
