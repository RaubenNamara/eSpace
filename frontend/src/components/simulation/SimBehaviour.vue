<template>
  <div class="sim-beh">
    <!-- Variables -->
    <section>
      <div class="sim-beh__head">
        <h3>Variables</h3>
        <button type="button" @click="addVariable">+ Variable</button>
      </div>
      <p class="sim-beh__tip">Numbers students change with sliders and inputs. Use them in any ƒ field: <code>L</code>, <code>theta0</code>...</p>
      <div v-for="(v, i) in doc.variables" :key="i" class="sim-beh__card">
        <div class="sim-beh__line">
          <input class="sim-beh__name" :value="v.name" title="Name used in formulas" spellcheck="false" @change="renameVar(v, ($event.target as HTMLInputElement))" />
          <input class="flex-1" :value="v.label" placeholder="Label students see" @change="v.label = ($event.target as HTMLInputElement).value; commit()" />
          <button type="button" class="sim-beh__x" title="Remove" @click="removeVar(i)">×</button>
        </div>
        <div class="sim-beh__nums">
          <label>Start<input type="number" step="any" :value="v.value" @change="setNum(v, 'value', $event)" /></label>
          <label>Min<input type="number" step="any" :value="v.min" @change="setNum(v, 'min', $event)" /></label>
          <label>Max<input type="number" step="any" :value="v.max" @change="setNum(v, 'max', $event)" /></label>
          <label>Step<input type="number" step="any" min="0" :value="v.step" @change="setNum(v, 'step', $event)" /></label>
          <label>Unit<input :value="v.unit" maxlength="20" @change="v.unit = ($event.target as HTMLInputElement).value; commit()" /></label>
        </div>
        <div class="sim-beh__line sim-beh__line--small">
          <span>Now: <b>{{ fmt(engine.vars[v.name]) }}</b></span>
          <button v-if="!doc.controls.some(c => c.variable === v.name)" type="button" class="sim-beh__link" @click="addControl('slider', v.name)">+ add a slider for it</button>
        </div>
      </div>
      <p v-if="varError" class="sim-beh__err">{{ varError }}</p>
    </section>

    <!-- Derived -->
    <section>
      <div class="sim-beh__head">
        <h3>Calculated values</h3>
        <button type="button" @click="addDerived">+ Value</button>
      </div>
      <p class="sim-beh__tip">Worked out from a formula every moment, e.g. <code>T = 2*pi*sqrt(L/100/g)</code>. With a label they show under "Live values" in the player.</p>
      <div v-for="(d, i) in doc.derived" :key="i" class="sim-beh__card">
        <div class="sim-beh__line">
          <input class="sim-beh__name" :value="d.name" spellcheck="false" @change="renameDerived(d, ($event.target as HTMLInputElement))" />
          <input class="flex-1" :value="d.label" placeholder="Label (empty: hidden)" @change="d.label = ($event.target as HTMLInputElement).value; commit()" />
          <button type="button" class="sim-beh__x" title="Remove" @click="doc.derived.splice(i, 1); commit()">×</button>
        </div>
        <div class="sim-beh__line">
          <span class="sim-beh__eq">=</span>
          <input class="flex-1 sim-beh__formula" :class="{ 'is-bad': check(d.expr, d.name) }" :value="d.expr" spellcheck="false" placeholder="formula" @change="d.expr = ($event.target as HTMLInputElement).value.trim(); commit()" />
        </div>
        <div class="sim-beh__line sim-beh__line--small">
          <label>Unit <input class="w-16" :value="d.unit" maxlength="20" @change="d.unit = ($event.target as HTMLInputElement).value; commit()" /></label>
          <label>Decimals <input class="w-12" type="number" min="0" max="6" :value="d.decimals" @change="setNum(d, 'decimals', $event, 0, 6)" /></label>
          <span class="ml-auto">= <b>{{ fmt(engine.scope[d.name], d.decimals) }}</b></span>
        </div>
        <p v-if="check(d.expr, d.name)" class="sim-beh__err">{{ check(d.expr, d.name) }}</p>
      </div>
    </section>

    <!-- Controls -->
    <section>
      <div class="sim-beh__head">
        <h3>Controls</h3>
        <select class="sim-beh__add" :value="''" @change="addControl(($event.target as HTMLSelectElement).value as ControlType); ($event.target as HTMLSelectElement).value = ''">
          <option value="" disabled>+ Control</option>
          <option value="slider">Slider</option>
          <option value="number">Number box</option>
          <option value="toggle">Checkbox (0 / 1)</option>
          <option value="select">Drop-down</option>
          <option value="button">Button</option>
        </select>
      </div>
      <p class="sim-beh__tip">What students use beside the stage. Start, Pause and Reset are always in the player's bar.</p>
      <div v-for="(c, i) in doc.controls" :key="c.id" class="sim-beh__card">
        <div class="sim-beh__line">
          <span class="sim-beh__badge">{{ CONTROL_LABELS[c.type] }}</span>
          <input class="flex-1" :value="c.label" placeholder="Label (empty: the variable's)" @change="c.label = ($event.target as HTMLInputElement).value; commit()" />
          <button type="button" class="sim-beh__x" title="Up" :disabled="i === 0" @click="moveControl(i, -1)">↑</button>
          <button type="button" class="sim-beh__x" title="Remove" @click="doc.controls.splice(i, 1); commit()">×</button>
        </div>
        <div v-if="c.type !== 'button' || c.action === 'set'" class="sim-beh__line">
          <span class="sim-beh__lbl">Changes</span>
          <select class="flex-1" :value="c.variable" @change="c.variable = ($event.target as HTMLSelectElement).value; commit()">
            <option value="">(choose a variable)</option>
            <option v-for="v in doc.variables" :key="v.name" :value="v.name">{{ v.label || v.name }} ({{ v.name }})</option>
          </select>
        </div>
        <div v-if="c.type === 'button'" class="sim-beh__line">
          <span class="sim-beh__lbl">Does</span>
          <select class="flex-1" :value="c.action" @change="c.action = ($event.target as HTMLSelectElement).value as ControlAction; commit()">
            <option value="start">Start</option><option value="pause">Pause</option><option value="toggle">Start / pause</option><option value="reset">Reset</option>
            <option value="record">Record a row in tables</option><option value="clear">Clear tables</option><option value="set">Set a variable to a value</option>
          </select>
          <input v-if="c.action === 'set'" class="w-20" type="number" step="any" :value="c.value" @change="setNum(c, 'value', $event)" />
        </div>
        <div v-if="c.type === 'select'" class="sim-beh__line sim-beh__line--col">
          <span class="sim-beh__lbl">Choices, one a line: <code>label = value</code></span>
          <textarea rows="3" :value="c.options.map(o => `${o.label} = ${o.value}`).join('\n')" @change="setOptions(c, ($event.target as HTMLTextAreaElement).value)"></textarea>
        </div>
      </div>
    </section>

    <!-- Rules -->
    <section>
      <div class="sim-beh__head">
        <h3>Rules</h3>
        <button type="button" @click="addRule">+ Rule</button>
      </div>
      <p class="sim-beh__tip">When something becomes true, the simulation acts: pause when the ball lands (<code>ball.landed</code>), warn when <code>I &gt; 2</code>...</p>
      <div v-for="(r, i) in doc.rules" :key="r.id" class="sim-beh__card">
        <div class="sim-beh__line">
          <span class="sim-beh__lbl">When</span>
          <input class="flex-1 sim-beh__formula" :class="{ 'is-bad': check(r.when) }" :value="r.when" spellcheck="false" placeholder="e.g. t >= 10" @change="r.when = ($event.target as HTMLInputElement).value.trim(); commit()" />
          <button type="button" class="sim-beh__x" title="Remove" @click="doc.rules.splice(i, 1); commit()">×</button>
        </div>
        <p v-if="check(r.when)" class="sim-beh__err">{{ check(r.when) }}</p>
        <div class="sim-beh__line">
          <span class="sim-beh__lbl">Then</span>
          <select class="flex-1" :value="r.action" @change="r.action = ($event.target as HTMLSelectElement).value as RuleAction; commit()">
            <option value="pause">Pause</option><option value="message">Show a message</option><option value="set">Set a variable</option>
            <option value="record">Record a row in tables</option><option value="reset">Reset</option>
          </select>
        </div>
        <div v-if="r.action === 'message' || r.action === 'pause'" class="sim-beh__line">
          <input class="flex-1" :value="r.message" maxlength="200" placeholder="Message (optional for Pause)" @change="r.message = ($event.target as HTMLInputElement).value; commit()" />
        </div>
        <div v-if="r.action === 'set'" class="sim-beh__line">
          <select class="w-28" :value="r.variable" @change="r.variable = ($event.target as HTMLSelectElement).value; commit()">
            <option value="">(variable)</option>
            <option v-for="v in doc.variables" :key="v.name" :value="v.name">{{ v.name }}</option>
          </select>
          <span class="sim-beh__eq">=</span>
          <input class="flex-1 sim-beh__formula" :class="{ 'is-bad': r.expr && check(r.expr) }" :value="r.expr" spellcheck="false" placeholder="formula" @change="r.expr = ($event.target as HTMLInputElement).value.trim(); commit()" />
        </div>
      </div>
    </section>

    <details class="sim-beh__help">
      <summary>Formula help</summary>
      <p>Numbers, variables, calculated values, <code>t</code> (seconds since Start), <code>playing</code>, and parts' values like <code>bob.angle</code>, <code>bob.x</code>.</p>
      <p>Operators: <code>+ - * / ^ %</code>, comparisons <code>&lt; &lt;= &gt; &gt;= == !=</code>, <code>and or not</code>, <code>cond ? a : b</code>.</p>
      <p>Functions: <code>{{ FUNCTION_NAMES.join(', ') }}</code>. Constants: <code>pi</code>, <code>e</code>. Angles in sin/cos are radians; <code>sind</code>, <code>cosd</code> take degrees.</p>
      <p>Text parts can show values: <code>Period = {T} s</code>.</p>
    </details>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import type { SimEngine } from '@/simulation/engine'
import { getComponent } from '@/simulation/registry'
import { checkFormula, formatNumber, FUNCTION_NAMES } from '@/simulation/expr'
import { newId, type ControlAction, type ControlType, type RuleAction, type SimControl, type SimDerived, type SimDoc, type SimVariable } from '@/simulation/types'

const props = defineProps<{ doc: SimDoc; engine: SimEngine; names: string[]; tick: number }>()
const emit = defineEmits<{ (e: 'commit'): void }>()
const commit = () => emit('commit')

const CONTROL_LABELS: Record<ControlType, string> = { slider: 'Slider', number: 'Number', toggle: 'Checkbox', select: 'Drop-down', button: 'Button' }
const RESERVED = new Set(['t', 'pi', 'PI', 'e', 'true', 'false', 'playing', 'and', 'or', 'not', 'x'])
const varError = ref('')

const fmt = (v: unknown, d = 3) => { void props.tick; return formatNumber(Number(v), d) }
const check = (f: string, self?: string) => {
  if (!f) return 'Empty formula'
  if (self && new RegExp(`(^|[^A-Za-z0-9_.])${self}([^A-Za-z0-9_]|$)`).test(f)) return 'A value cannot use itself'
  return checkFormula(f, props.names)
}
function setNum(o: any, k: string, ev: Event, lo = -1e12, hi = 1e12) {
  const v = (ev.target as HTMLInputElement).valueAsNumber
  if (!Number.isFinite(v)) return
  o[k] = Math.max(lo, Math.min(hi, v))
  commit()
}
function freeName(base: string) {
  const used = new Set([...props.doc.variables.map(v => v.name), ...props.doc.derived.map(d => d.name), ...props.doc.objects.map(o => o.name)])
  if (!used.has(base) && !RESERVED.has(base)) return base
  let i = 2
  while (used.has(base + i)) i++
  return base + i
}
function validName(name: string, self: object): string | null {
  if (!/^[A-Za-z_][A-Za-z0-9_]{0,39}$/.test(name)) return 'Names are letters, digits and _, starting with a letter'
  if (RESERVED.has(name)) return `"${name}" is kept for formulas`
  if (props.doc.variables.some(v => v !== self && v.name === name) || props.doc.derived.some(d => d !== self && d.name === name) || props.doc.objects.some(o => o.name === name)) return `"${name}" is already used`
  return null
}
function replaceName(oldName: string, name: string) {
  const re = new RegExp(`(^|[^A-Za-z0-9_.])${oldName}(?![A-Za-z0-9_])`, 'g')
  const swap = (f: string) => f.replace(re, `$1${name}`)
  for (const o of props.doc.objects) {
    for (const k of Object.keys(o.bind)) o.bind[k] = swap(o.bind[k])
    const def = getComponent(o.type)
    for (const [k, v] of Object.entries(o.props)) {
      if (typeof v !== 'string') continue
      const type = def?.props.find(p => p.key === k)?.type
      // formula props, and {formula} parts of text
      if (type === 'formula') o.props[k] = swap(v)
      else if (type === 'text' && v.includes('{')) o.props[k] = v.replace(/\{([^}]*)\}/g, (_m, inner: string) => `{${swap(inner)}}`)
    }
  }
  for (const d of props.doc.derived) d.expr = swap(d.expr)
  for (const r of props.doc.rules) { r.when = swap(r.when); r.expr = swap(r.expr); if (r.variable === oldName) r.variable = name }
  for (const c of props.doc.controls) if (c.variable === oldName) c.variable = name
}
function renameVar(v: SimVariable, el: HTMLInputElement) {
  const name = el.value.trim()
  varError.value = ''
  if (name === v.name) return
  const err = validName(name, v)
  if (err) { varError.value = err; el.value = v.name; return }
  const old = v.name
  v.name = name
  replaceName(old, name)
  commit()
}
function renameDerived(d: SimDerived, el: HTMLInputElement) {
  const name = el.value.trim()
  if (name === d.name) return
  const err = validName(name, d)
  if (err) { varError.value = err; el.value = d.name; return }
  const old = d.name
  d.name = name
  replaceName(old, name)
  commit()
}
function addVariable() {
  props.doc.variables.push({ name: freeName('k'), label: 'New variable', value: 1, min: 0, max: 10, step: 0.1, unit: '' })
  commit()
}
function removeVar(i: number) {
  const v = props.doc.variables[i]
  props.doc.variables.splice(i, 1)
  props.doc.controls = props.doc.controls.filter(c => c.variable !== v.name || (c.type === 'button' && c.action !== 'set'))
  commit()
}
function addDerived() {
  props.doc.derived.push({ name: freeName('result'), label: 'Result', expr: props.doc.variables[0]?.name ? `${props.doc.variables[0].name} * 2` : '1 + 1', unit: '', decimals: 2 })
  commit()
}
function addControl(type: ControlType, variable = '') {
  if (!type) return
  const c: SimControl = { id: newId('c'), type, label: '', variable: variable || (type === 'button' ? '' : props.doc.variables[0]?.name || ''), action: type === 'button' ? 'record' : 'set', value: 0, options: [] }
  if (type === 'select') c.options = [{ label: 'Low', value: 1 }, { label: 'High', value: 2 }]
  if (type === 'button') c.label = 'Record'
  props.doc.controls.push(c)
  commit()
}
function moveControl(i: number, d: number) {
  const j = i + d
  if (j < 0 || j >= props.doc.controls.length) return
  const [c] = props.doc.controls.splice(i, 1)
  props.doc.controls.splice(j, 0, c)
  commit()
}
function setOptions(c: SimControl, text: string) {
  c.options = text.split('\n').map(l => l.trim()).filter(Boolean).slice(0, 30).map(l => {
    const m = l.split('=')
    const value = Number((m[1] ?? m[0]).trim())
    return { label: m[0].trim().slice(0, 60), value: Number.isFinite(value) ? value : 0 }
  })
  commit()
}
function addRule() {
  props.doc.rules.push({ id: newId('r'), when: 't >= 10', action: 'pause', variable: '', expr: '', message: '' })
  commit()
}
</script>

<style scoped>
.sim-beh { display: flex; flex-direction: column; gap: 14px; font-size: 12.5px; color: var(--se-text, #1f2937); }
.sim-beh section { display: flex; flex-direction: column; gap: 6px; }
.sim-beh__head { display: flex; align-items: center; justify-content: space-between; }
.sim-beh__head h3 { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: var(--se-muted, #6b7280); }
.sim-beh__head button, .sim-beh__add { padding: 2px 8px; border: 1px solid #2563eb; color: var(--se-accent-text, #1d4ed8); border-radius: 8px; font-weight: 700; font-size: 12px; background: var(--se-input, #fff); }
.sim-beh__tip { color: var(--se-muted, #6b7280); font-size: 11.5px; }
.sim-beh__tip code, .sim-beh__help code { color: #7c3aed; }
.sim-beh__card { border: 1px solid var(--se-border, #e5e7eb); border-radius: 8px; padding: 6px; display: flex; flex-direction: column; gap: 5px; background: var(--se-panel2, #fafafa); }
.sim-beh__line { display: flex; align-items: center; gap: 4px; }
.sim-beh__line--small { font-size: 11.5px; color: var(--se-muted, #6b7280); gap: 8px; }
.sim-beh__line--col { flex-direction: column; align-items: stretch; }
.sim-beh input, .sim-beh select, .sim-beh textarea { min-width: 0; padding: 3px 5px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 5px; background: var(--se-input, #fff); color: var(--se-text, #111827); font: inherit; }
.sim-beh__name { width: 92px; font-family: ui-monospace, monospace; color: #7c3aed !important; font-weight: 700; }
.sim-beh__formula { font-family: ui-monospace, monospace; }
.sim-beh__formula.is-bad { border-color: #f87171 !important; background: var(--se-bad-bg, #fef2f2) !important; }
.sim-beh__nums { display: grid; grid-template-columns: repeat(5, 1fr); gap: 3px; }
.sim-beh__nums input { width: 100%; }
.sim-beh__nums label { min-width: 0; display: flex; flex-direction: column; font-size: 10.5px; font-weight: 600; color: var(--se-muted, #6b7280); }
.sim-beh__x { width: 22px; height: 22px; border-radius: 5px; color: var(--se-muted, #6b7280); font-weight: 700; }
.sim-beh__x:hover:not(:disabled) { background: var(--se-bad-bg, #fee2e2); color: var(--se-danger, #b91c1c); }
.sim-beh__x:disabled { opacity: 0.3; }
.sim-beh__link { color: #2563eb; font-weight: 600; }
.sim-beh__badge { font-size: 10.5px; font-weight: 700; padding: 1px 6px; border-radius: 6px; background: #e0e7ff; color: #3730a3; white-space: nowrap; }
.sim-beh__lbl { font-size: 11.5px; font-weight: 600; color: var(--se-muted, #6b7280); white-space: nowrap; }
.sim-beh__eq { font-weight: 800; color: var(--se-muted, #6b7280); }
.sim-beh__err { color: var(--se-danger, #b91c1c); font-size: 11.5px; font-weight: 600; }
.sim-beh__help { font-size: 11.5px; color: var(--se-text2, #4b5563); }
.sim-beh__help summary { cursor: pointer; font-weight: 700; color: var(--se-text2, #374151); }
.sim-beh__help p { margin-top: 4px; }

/* modern fields: a calm border, a blue ring when typing */
.sim-beh :deep(input:not([type='checkbox']):not([type='color']):not([type='range']):focus), .sim-beh :deep(select:focus), .sim-beh :deep(textarea:focus) {
  outline: none; border-color: var(--se-accent, #2563eb) !important; box-shadow: var(--se-ring, 0 0 0 3px rgba(37, 99, 235, 0.18));
}
.sim-beh :deep(input[type='checkbox']) { accent-color: var(--se-accent, #2563eb); width: 15px; height: 15px; }
</style>
