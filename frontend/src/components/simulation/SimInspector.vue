<template>
  <div class="sim-insp">
    <!-- nothing chosen: the stage -->
    <template v-if="!objs.length">
      <h3 class="sim-insp__h">Stage</h3>
      <div class="sim-insp__grid">
        <label>Width<input type="number" min="200" max="2000" step="10" :value="doc.stage.width" @change="setStage('width', clampNum($event, 200, 2000))" /></label>
        <label>Height<input type="number" min="150" max="1500" step="10" :value="doc.stage.height" @change="setStage('height', clampNum($event, 150, 1500))" /></label>
      </div>
      <label class="sim-insp__row">Background<input type="color" :value="doc.stage.background" @change="setStage('background', ($event.target as HTMLInputElement).value)" /></label>
      <label class="sim-insp__check"><input type="checkbox" :checked="doc.stage.grid" @change="setStage('grid', ($event.target as HTMLInputElement).checked)" /> Show a grid to students</label>
      <label class="sim-insp__row">Grid size<input type="number" min="5" max="200" :value="doc.stage.gridSize" @change="setStage('gridSize', clampNum($event, 5, 200))" /></label>
      <h3 class="sim-insp__h">Playing</h3>
      <p class="sim-insp__hint">On the eNote page it plays by itself. Students press Pause to stop it and Start to carry on.</p>
      <label class="sim-insp__row sim-insp__row--col">Moves by itself while it plays
        <select :value="doc.settings.sweep === undefined ? '__auto' : doc.settings.sweep" @change="setSweep(($event.target as HTMLSelectElement).value)">
          <option value="__auto">Automatic: the first slider, if nothing else moves</option>
          <option value="">Nothing: students move the sliders</option>
          <option v-for="v in doc.variables" :key="v.name" :value="v.name">The {{ v.label || v.name }} slider</option>
        </select>
      </label>
      <label class="sim-insp__check"><input type="checkbox" :checked="doc.settings.showTime" @change="setSetting('showTime', ($event.target as HTMLInputElement).checked)" /> Show the time</label>
      <label class="sim-insp__row">Speed<select :value="doc.settings.speed" @change="setSetting('speed', Number(($event.target as HTMLSelectElement).value))"><option :value="0.25">¼ ×</option><option :value="0.5">½ ×</option><option :value="1">1 ×</option><option :value="2">2 ×</option><option :value="4">4 ×</option></select></label>
      <p class="sim-insp__tip">Click a part on the stage to change it. Drag parts in from the library on the left.</p>
    </template>

    <!-- several -->
    <template v-else-if="objs.length > 1">
      <h3 class="sim-insp__h">{{ objs.length }} parts chosen</h3>
      <div class="sim-insp__btns">
        <button type="button" title="Line up left edges" @click="align('left')">⇤ Left</button>
        <button type="button" title="Line up centres" @click="align('centre')">↔ Centre</button>
        <button type="button" title="Line up right edges" @click="align('right')">⇥ Right</button>
        <button type="button" title="Line up tops" @click="align('top')">⤒ Top</button>
        <button type="button" title="Line up middles" @click="align('middle')">↕ Middle</button>
        <button type="button" title="Line up bottoms" @click="align('bottom')">⤓ Bottom</button>
      </div>
      <div class="sim-insp__btns">
        <button type="button" @click="$emit('action', 'duplicate')">Duplicate</button>
        <button type="button" class="is-danger" @click="$emit('action', 'delete')">Delete</button>
      </div>
    </template>

    <!-- one -->
    <template v-else-if="obj && def">
      <div class="sim-insp__title">
        <span class="sim-insp__type">{{ def.label }}</span>
        <div class="sim-insp__btns sim-insp__btns--tight">
          <button type="button" title="Duplicate (Ctrl+D)" @click="$emit('action', 'duplicate')">⧉</button>
          <button type="button" title="Bring to front" @click="$emit('action', 'front')">⇈</button>
          <button type="button" title="Bring forward" @click="$emit('action', 'forward')">↑</button>
          <button type="button" title="Send backward" @click="$emit('action', 'backward')">↓</button>
          <button type="button" title="Send to back" @click="$emit('action', 'back')">⇊</button>
          <button type="button" class="is-danger" title="Delete (Del)" @click="$emit('action', 'delete')">🗑</button>
        </div>
      </div>
      <p v-if="hasSliderable" class="sim-insp__hint">Press <b>Slider</b> next to a number to let students change it while it runs.</p>
      <label class="sim-insp__row">Name
        <input :value="obj.name" maxlength="40" spellcheck="false" @change="rename(($event.target as HTMLInputElement))" />
      </label>
      <p v-if="nameError" class="sim-insp__err">{{ nameError }}</p>

      <template v-if="!def.world">
        <div class="sim-insp__grid">
          <BindField v-for="k in BOX" :key="k.key" :label="k.label" :value="obj[k.key]" :formula="obj.bind[k.key]" :names="names" @set="v => setBox(k.key, v)" @bind="f => setBind(k.key, f)" />
        </div>
      </template>
      <div class="sim-insp__checks">
        <label class="sim-insp__check"><input type="checkbox" :checked="obj.visible" @change="setField('visible', ($event.target as HTMLInputElement).checked)" /> Visible</label>
        <label class="sim-insp__check"><input type="checkbox" :checked="obj.locked" @change="setField('locked', ($event.target as HTMLInputElement).checked)" /> Locked</label>
        <label class="sim-insp__check" title="Students can drag it with the mouse or a finger"><input type="checkbox" :checked="obj.draggable" @change="setField('draggable', ($event.target as HTMLInputElement).checked)" /> Students can drag it</label>
      </div>
      <div v-if="obj.bind.visible !== undefined || showVisibleFormula" class="sim-insp__row sim-insp__row--col">
        <span>Visible when (formula)</span>
        <input :value="obj.bind.visible || ''" placeholder="e.g. playing and t > 2" spellcheck="false" @change="setBind('visible', ($event.target as HTMLInputElement).value.trim() || null)" />
        <p v-if="obj.bind.visible && check(obj.bind.visible)" class="sim-insp__err">{{ check(obj.bind.visible) }}</p>
      </div>
      <button v-else type="button" class="sim-insp__link" @click="showVisibleFormula = true">Show it only when a formula is true...</button>

      <template v-for="grp in groups" :key="grp.name">
        <h3 class="sim-insp__h">{{ grp.name }}</h3>
        <template v-for="p in grp.props" :key="p.key">
          <!-- choose another part (wire ends, demand curve, ...) -->
          <label v-if="p.type === 'object'" class="sim-insp__row">{{ p.label }}
            <select :value="obj.props[p.key] ?? def.defaults[p.key] ?? ''" @change="setProp(p.key, ($event.target as HTMLSelectElement).value)">
              <option value="">(none)</option>
              <option v-for="o in objectChoices(p)" :key="o.id" :value="o.name">{{ o.name }} ({{ labelOf(o.type) }})</option>
            </select>
          </label>
          <label v-else-if="p.type === 'select'" class="sim-insp__row">{{ p.label }}
            <select :value="String(propVal(p))" @change="setProp(p.key, ($event.target as HTMLSelectElement).value)">
              <option v-for="o in p.options || []" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
          </label>
          <label v-else-if="p.type === 'color'" class="sim-insp__row">{{ p.label }}
            <span class="sim-insp__color">
              <input type="color" :value="colourOf(propVal(p))" @change="setProp(p.key, ($event.target as HTMLInputElement).value)" />
              <button v-if="propVal(p) === ''" type="button" class="sim-insp__link" disabled>none</button>
              <button v-else-if="def.defaults[p.key] === ''" type="button" class="sim-insp__link" @click="setProp(p.key, '')">clear</button>
            </span>
          </label>
          <div v-else-if="p.type === 'text' || p.type === 'formula'" class="sim-insp__row sim-insp__row--col">
            <span>{{ p.label }}<small v-if="p.type === 'formula'" class="sim-insp__f">ƒ</small></span>
            <template v-if="p.key === 'src'">
              <div class="flex gap-1">
                <input :value="String(propVal(p))" placeholder="/uploads/..." spellcheck="false" class="flex-1" @change="setProp(p.key, ($event.target as HTMLInputElement).value.trim())" />
                <label class="sim-insp__upload">{{ uploading ? '...' : 'Upload' }}<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden @change="upload($event, p.key)" /></label>
              </div>
            </template>
            <textarea v-else-if="p.key === 'text'" rows="2" :value="String(propVal(p))" @change="setProp(p.key, ($event.target as HTMLTextAreaElement).value)"></textarea>
            <input v-else :value="String(propVal(p))" spellcheck="false" @change="setProp(p.key, ($event.target as HTMLInputElement).value)" />
            <p v-if="p.type === 'formula' && String(propVal(p)).trim() && check(String(propVal(p)))" class="sim-insp__err">{{ check(String(propVal(p))) }}</p>
            <p v-if="p.help" class="sim-insp__tip">{{ p.help }}</p>
          </div>
          <BindField
            v-else-if="p.type === 'number'"
            :label="p.label + (p.unit ? ` (${p.unit})` : '')"
            :value="Number(propVal(p))"
            :min="p.min" :max="p.max" :step="p.step"
            :formula="p.fixed ? undefined : obj.bind[p.key]"
            :can-bind="!p.fixed"
            :can-slider="!p.fixed && !p.group"
            :slider-text="sliderText(p.key)"
            :names="names"
            wide
            @set="v => setProp(p.key, v)"
            @bind="f => setBind(p.key, f)"
            @slider="toggleSlider(p)"
          />
          <div v-else-if="p.type === 'bool'" class="sim-insp__boolrow">
            <label class="sim-insp__check"><input type="checkbox" :disabled="obj.bind[p.key] !== undefined" :checked="!!propVal(p)" @change="setProp(p.key, ($event.target as HTMLInputElement).checked)" /> {{ p.label }}</label>
            <button v-if="!p.fixed" type="button" class="sim-insp__fbtn" :class="{ on: obj.bind[p.key] !== undefined }" title="Decide it with a formula (true when not 0)" @click="setBind(p.key, obj.bind[p.key] !== undefined ? null : (propVal(p) ? '1' : '0'))">ƒ</button>
            <input v-if="obj.bind[p.key] !== undefined" class="sim-insp__bindin" :value="obj.bind[p.key]" spellcheck="false" @change="setBind(p.key, ($event.target as HTMLInputElement).value)" />
          </div>
        </template>
      </template>

      <template v-if="def.outputs?.length">
        <h3 class="sim-insp__h">Its live values</h3>
        <p class="sim-insp__tip">Show one on the stage, draw it on a graph, or copy its name for a formula.</p>
        <div class="sim-insp__outs">
          <div v-for="o in def.outputs" :key="o.key" class="sim-insp__out">
            <button type="button" class="sim-insp__outname" :title="`Copy ${obj.name}.${o.key} for a formula`" @click="copy(`${obj.name}.${o.key}`)">
              <span>{{ o.label }}{{ o.unit ? ` (${o.unit})` : '' }}</span><b>{{ live(o.key) }}</b>
            </button>
            <button type="button" class="sim-insp__mini" title="Put a box showing this value on the stage" @click="showValue(o)">Show</button>
            <button type="button" class="sim-insp__mini" title="Add a graph of this value against time" @click="graphValue(o)">Graph</button>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, defineComponent, h, ref, watch } from 'vue'
import axios from 'axios'
import { simUploadUrl } from '@/simulation/api'
import type { SimEngine } from '@/simulation/engine'
import { getComponent, type PropDef } from '@/simulation/registry'
import { checkFormula, formatNumber } from '@/simulation/expr'
import type { PropValue, SimDoc, SimObject } from '@/simulation/types'
import { addSliderFor, removeSliderFor, sliderVariableOf, addReadoutFor, addGraphFor } from '@/simulation/quick'
import { useToastStore } from '@/stores/toast'

const props = defineProps<{ doc: SimDoc; selected: string[]; engine: SimEngine; names: string[]; tick: number }>()
const emit = defineEmits<{ (e: 'commit'): void; (e: 'action', a: string): void }>()
const toast = useToastStore()

// A number with an ƒ button: a fixed value, or a formula worked out every moment
const BindField = defineComponent({
  props: {
    label: { type: String, required: true }, value: { type: Number, default: 0 }, formula: { type: String, default: undefined },
    names: { type: Array as () => string[], default: () => [] }, min: Number, max: Number, step: Number,
    canBind: { type: Boolean, default: true }, wide: Boolean,
    canSlider: Boolean, sliderText: { type: String, default: '' }
  },
  emits: ['set', 'bind', 'slider'],
  setup(p, { emit: em }) {
    return () => {
      const bound = p.formula !== undefined
      if (p.sliderText) {
        // on a slider: say so plainly, the formula is just the variable's name
        return h('div', { class: ['sim-bind', p.wide ? 'sim-bind--wide' : ''] }, [
          h('span', { class: 'sim-bind__label' }, p.label),
          h('div', { class: 'sim-bind__row' }, [
            h('span', { class: 'sim-bind__slider', title: 'Students change it with a slider (Behaviour tab for its range)' }, [h('b', 'Slider'), ' ' + p.sliderText]),
            h('button', { type: 'button', class: 'sim-insp__mini', title: 'Take the slider away (keeps the value it has now)', onClick: () => em('slider') }, 'Remove')
          ])
        ])
      }
      const err = bound ? checkFormula(p.formula as string, p.names) : null
      return h('div', { class: ['sim-bind', p.wide ? 'sim-bind--wide' : ''] }, [
        h('span', { class: 'sim-bind__label' }, p.label),
        h('div', { class: 'sim-bind__row' }, [
          bound
            ? h('input', { class: ['sim-bind__in', err ? 'is-bad' : ''], value: p.formula, spellcheck: false, placeholder: 'formula', onChange: (e: Event) => em('bind', (e.target as HTMLInputElement).value) })
            : h('input', { class: 'sim-bind__in', type: 'number', value: Number.isFinite(p.value) ? Math.round(p.value * 1000) / 1000 : 0, min: p.min, max: p.max, step: p.step ?? 'any', onChange: (e: Event) => { const v = (e.target as HTMLInputElement).valueAsNumber; if (Number.isFinite(v)) em('set', v) } }),
          p.canBind ? h('button', { type: 'button', class: ['sim-insp__fbtn', bound ? 'on' : ''], title: bound ? 'Back to a fixed value' : 'Work it out with a formula (variables, other parts\' values, t for time)', onClick: () => em('bind', bound ? null : String(Math.round(p.value * 1000) / 1000)) }, 'ƒ') : null,
          p.canSlider && !bound ? h('button', { type: 'button', class: 'sim-insp__sbtn', title: 'Let students change this with a slider', onClick: () => em('slider') }, 'Slider') : null
        ]),
        err ? h('p', { class: 'sim-insp__err' }, err) : null
      ])
    }
  }
})

const BOX: { key: 'x' | 'y' | 'w' | 'h' | 'rotation'; label: string }[] = [
  { key: 'x', label: 'X' }, { key: 'y', label: 'Y' }, { key: 'w', label: 'Width' }, { key: 'h', label: 'Height' }, { key: 'rotation', label: 'Turn (°)' }
]
const RESERVED = new Set(['t', 'pi', 'PI', 'e', 'true', 'false', 'playing', 'and', 'or', 'not', 'x'])

const objs = computed(() => props.selected.map(id => props.doc.objects.find(o => o.id === id)).filter((o): o is SimObject => !!o))
const obj = computed(() => (objs.value.length === 1 ? objs.value[0] : null))
const def = computed(() => (obj.value ? getComponent(obj.value.type) : undefined))
const nameError = ref('')
const showVisibleFormula = ref(false)
const uploading = ref(false)
watch(() => props.selected.join(','), () => { nameError.value = ''; showVisibleFormula.value = false })

const groups = computed(() => {
  const out: { name: string; props: PropDef[] }[] = []
  for (const p of def.value?.props || []) {
    const name = p.group || 'Properties'
    let g = out.find(x => x.name === name)
    if (!g) out.push(g = { name, props: [] })
    g.props.push(p)
  }
  return out
})

const labelOf = (type: string) => getComponent(type)?.label || type
const propVal = (p: PropDef): PropValue => {
  const o = obj.value!
  return o.props[p.key] ?? def.value?.defaults[p.key] ?? (p.type === 'number' ? 0 : p.type === 'bool' ? false : '')
}
const colourOf = (v: PropValue) => (typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v) ? v : '#ffffff')
const objectChoices = (p: PropDef) => props.doc.objects.filter(o => o.id !== obj.value?.id && (!p.objectTypes?.length || p.objectTypes.includes(o.type)))
const check = (f: string) => checkFormula(f, props.names)
const live = (key: string) => {
  void props.tick
  const rt = obj.value ? props.engine.byId.get(obj.value.id) : null
  const v = rt?.out[key]
  return v === undefined ? '' : formatNumber(v, 3)
}
const clampNum = (ev: Event, lo: number, hi: number) => {
  const v = (ev.target as HTMLInputElement).valueAsNumber
  return Math.max(lo, Math.min(hi, Number.isFinite(v) ? Math.round(v) : lo))
}

function setStage<K extends keyof SimDoc['stage']>(k: K, v: SimDoc['stage'][K]) { props.doc.stage[k] = v; emit('commit') }
function setSetting<K extends keyof SimDoc['settings']>(k: K, v: SimDoc['settings'][K]) { props.doc.settings[k] = v; emit('commit') }
function setSweep(v: string) {
  if (v === '__auto') delete props.doc.settings.sweep
  else props.doc.settings.sweep = v
  emit('commit')
}
function setField(k: 'visible' | 'locked' | 'draggable', v: boolean) { if (obj.value) { obj.value[k] = v; emit('commit') } }
function setBox(k: 'x' | 'y' | 'w' | 'h' | 'rotation', v: number) {
  if (!obj.value) return
  obj.value[k] = k === 'w' || k === 'h' ? Math.max(4, v) : v
  emit('commit')
}
function setProp(k: string, v: PropValue) { if (obj.value) { obj.value.props[k] = v; emit('commit') } }
function setBind(k: string, f: string | null) {
  const o = obj.value
  if (!o) return
  if (f === null || f === undefined) delete o.bind[k]
  else o.bind[k] = String(f).slice(0, 400)
  emit('commit')
}
function rename(el: HTMLInputElement) {
  const o = obj.value
  if (!o) return
  const name = el.value.trim()
  nameError.value = ''
  if (name === o.name) return
  if (!/^[A-Za-z_][A-Za-z0-9_]{0,39}$/.test(name)) { nameError.value = 'Letters, digits and _ only, starting with a letter (it is used in formulas: name.value)'; el.value = o.name; return }
  if (RESERVED.has(name)) { nameError.value = `"${name}" is kept for formulas`; el.value = o.name; return }
  if (props.doc.objects.some(x => x !== o && x.name === name) || props.doc.variables.some(v => v.name === name) || props.doc.derived.some(d => d.name === name)) {
    nameError.value = `"${name}" is already used`; el.value = o.name; return
  }
  const old = o.name
  o.name = name
  // other parts that point at it (wire ends, a demand curve, ...) follow the new name
  for (const x of props.doc.objects) {
    const d = getComponent(x.type)
    for (const p of d?.props || []) if (p.type === 'object' && x.props[p.key] === old) x.props[p.key] = name
  }
  const uses = props.doc.objects.some(x => Object.values(x.bind).some(f => new RegExp(`\\b${old}\\.`).test(f))) ||
    props.doc.derived.some(d => new RegExp(`\\b${old}\\.`).test(d.expr)) || props.doc.rules.some(r => new RegExp(`\\b${old}\\.`).test(r.when + ' ' + r.expr))
  if (uses) toast.info(`Formulas that use ${old}.something need changing to ${name}.something`)
  emit('commit')
}
function align(how: 'left' | 'centre' | 'right' | 'top' | 'middle' | 'bottom') {
  const list = objs.value.filter(o => !o.locked)
  if (list.length < 2) return
  const L = Math.min(...list.map(o => o.x - o.w / 2)), R = Math.max(...list.map(o => o.x + o.w / 2))
  const T = Math.min(...list.map(o => o.y - o.h / 2)), B = Math.max(...list.map(o => o.y + o.h / 2))
  for (const o of list) {
    if (how === 'left') o.x = L + o.w / 2
    if (how === 'right') o.x = R - o.w / 2
    if (how === 'centre') o.x = (L + R) / 2
    if (how === 'top') o.y = T + o.h / 2
    if (how === 'bottom') o.y = B - o.h / 2
    if (how === 'middle') o.y = (T + B) / 2
  }
  emit('commit')
}
async function upload(ev: Event, key: string) {
  const input = ev.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  if (file.size > 5 * 1024 * 1024) { toast.error('The picture is too large (5 MB at most)'); return }
  uploading.value = true
  try {
    const fd = new FormData()
    fd.append('upload', file)
    const res = await axios.post(simUploadUrl(), fd)
    const url = String(res.data?.url || res.data?.data?.url || '')
    const path = url.replace(/^https?:\/\/[^/]+/i, '')
    if (!path) throw new Error('no url')
    setProp(key, path)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || err?.response?.data?.error?.message || 'The picture could not be uploaded')
  } finally {
    uploading.value = false
  }
}
// ---- one-click helpers ----
const hasSliderable = computed(() => !!def.value?.props.some(p => p.type === 'number' && !p.fixed && !p.group))
function sliderText(key: string): string {
  void props.tick
  const o = obj.value
  const v = o ? sliderVariableOf(props.doc, o, key) : null
  return v ? `${v.min} to ${v.max}${v.unit ? ' ' + v.unit : ''}` : ''
}
function toggleSlider(p: PropDef) {
  const o = obj.value
  if (!o) return
  if (sliderVariableOf(props.doc, o, p.key)) {
    removeSliderFor(props.doc, o, p.key)
    emit('commit')
    return
  }
  const v = addSliderFor(props.doc, o, p, Number(propVal(p)))
  emit('commit')
  toast.success(`Students get a "${v.label}" slider (${v.min} to ${v.max}). Preview to try it.`)
}
function showValue(out: { key: string; label: string; unit?: string }) {
  const o = obj.value
  if (!o) return
  addReadoutFor(props.doc, o, out)
  emit('commit')
  toast.success(`"${out.label}" is shown on the stage`)
}
function graphValue(out: { key: string; label: string; unit?: string }) {
  const o = obj.value
  if (!o) return
  addGraphFor(props.doc, o, out)
  emit('commit')
  toast.success(`A graph of "${out.label}" was added. It draws when you press Start.`)
}
function copy(text: string) {
  navigator.clipboard?.writeText(text).then(() => toast.success(`Copied ${text}`)).catch(() => {})
}
</script>

<style scoped>
/* colours come from the Studio (--se-*), so the panel follows its light or dark look */
.sim-insp { font-size: 12.5px; color: var(--se-text, #1f2937); display: flex; flex-direction: column; gap: 7px; }
.sim-insp__h { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--se-muted, #6b7280); }
.sim-insp__h::after { content: ''; flex: 1; height: 1px; background: var(--se-border, #e6eaf0); }
.sim-insp__title { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.sim-insp__type { font-weight: 800; font-size: 15px; letter-spacing: -0.01em; }
.sim-insp__grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
.sim-insp__row { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-weight: 600; color: var(--se-text2, #374151); }
.sim-insp__row--col { flex-direction: column; align-items: stretch; gap: 3px; }
.sim-insp__row input:not([type='color']):not([type='checkbox']), .sim-insp__row select, .sim-insp__row textarea, .sim-insp__grid input {
  width: 100%; min-width: 0; padding: 6px 9px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 8px; background: var(--se-input, #fff); color: var(--se-text, #111827); font: inherit; font-weight: 500;
}
.sim-insp__row > input:not([type='color']), .sim-insp__row > select { max-width: 60%; }
.sim-insp__row--col > input, .sim-insp__row--col > select { max-width: none !important; }
.sim-insp__grid label { display: flex; flex-direction: column; gap: 2px; font-weight: 600; color: var(--se-text2, #374151); }
.sim-insp__check { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: var(--se-text2, #374151); cursor: pointer; }
.sim-insp__checks { display: flex; flex-wrap: wrap; gap: 4px 12px; }
.sim-insp__boolrow { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.sim-insp__bindin { flex: 1 1 100%; padding: 6px 9px; border: 1px solid #a78bfa; border-radius: 8px; font: inherit; font-family: ui-monospace, monospace; background: var(--se-formula-bg, #f5f3ff); color: var(--se-text, #111827); }
.sim-insp__btns { display: flex; flex-wrap: wrap; gap: 4px; }
.sim-insp__btns button { padding: 3px 8px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 8px; background: var(--se-input, #fff); font-weight: 600; color: var(--se-text2, #374151); }
.sim-insp__btns button:hover { background: var(--se-hover, #f3f4f6); }
.sim-insp__btns--tight button { padding: 2px 6px; }
.sim-insp__btns .is-danger { color: var(--se-danger, #b91c1c); border-color: #fca5a5; }
.sim-insp__err { color: var(--se-danger, #b91c1c); font-size: 11.5px; font-weight: 600; }
.sim-insp__tip { color: var(--se-muted, #6b7280); font-size: 11.5px; }
.sim-insp__hint { font-size: 11.5px; line-height: 1.45; padding: 8px 10px; border-radius: 10px; background: var(--se-accent-soft, #eff6ff); color: var(--se-accent-text, #1d4ed8); }
.sim-insp__link { color: #2563eb; font-weight: 600; font-size: 12px; text-align: left; }
.sim-insp__link:disabled { color: var(--se-faint, #9ca3af); }
.sim-insp__color { display: inline-flex; align-items: center; gap: 6px; }
.sim-insp__color input { width: 36px; height: 24px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 6px; padding: 0; background: var(--se-input, #fff); }
.sim-insp__f { margin-left: 4px; color: #7c3aed; font-weight: 800; }
.sim-insp__upload { padding: 4px 8px; border: 1px solid #2563eb; color: var(--se-accent-text, #1d4ed8); border-radius: 8px; font-weight: 700; cursor: pointer; white-space: nowrap; }
.sim-insp__outs { display: flex; flex-direction: column; gap: 3px; }
.sim-insp__out { display: flex; align-items: center; gap: 4px; }
.sim-insp__outname { flex: 1; min-width: 0; display: flex; justify-content: space-between; gap: 6px; text-align: left; padding: 3px 6px; border-radius: 8px; }
.sim-insp__outname:hover { background: var(--se-hover, #f3f4f6); }
.sim-insp__outname span { color: var(--se-muted, #6b7280); font-size: 11.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sim-insp__outname b { font-variant-numeric: tabular-nums; font-size: 11.5px; }
:deep(.sim-insp__mini) { flex: none; padding: 2px 7px; font-size: 11px; font-weight: 700; border: 1px solid var(--se-border2, #d1d5db); border-radius: 8px; background: var(--se-input, #fff); color: var(--se-text2, #374151); }
:deep(.sim-insp__mini:hover) { border-color: #2563eb; color: #2563eb; }
:deep(.sim-bind) { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
:deep(.sim-bind--wide) { grid-column: 1 / -1; }
:deep(.sim-bind__label) { font-weight: 600; color: var(--se-text2, #374151); }
:deep(.sim-bind__row) { display: flex; gap: 4px; align-items: stretch; }
:deep(.sim-bind__in) { flex: 1; min-width: 0; padding: 6px 9px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 8px; background: var(--se-input, #fff); color: var(--se-text, #111827); font: inherit; }
:deep(.sim-bind__in:not([type='number'])) { font-family: ui-monospace, monospace; border-color: #a78bfa; background: var(--se-formula-bg, #f5f3ff); }
:deep(.sim-bind__in.is-bad) { border-color: #f87171; background: var(--se-bad-bg, #fef2f2); }
:deep(.sim-bind__slider) { flex: 1; min-width: 0; padding: 4px 8px; border-radius: 8px; font-size: 12px; background: var(--se-ok-bg, #dcfce7); color: var(--se-ok-text, #166534); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
:deep(.sim-insp__fbtn) { flex: none; width: 24px; border: 1px solid var(--se-border2, #d1d5db); border-radius: 8px; font-weight: 800; font-style: italic; color: var(--se-muted, #6b7280); background: var(--se-input, #fff); }
:deep(.sim-insp__fbtn.on) { background: #7c3aed; border-color: #7c3aed; color: #fff; }
:deep(.sim-insp__sbtn) { flex: none; padding: 0 7px; border: 1px solid #16a34a; border-radius: 8px; font-size: 11px; font-weight: 800; color: #15803d; background: var(--se-input, #fff); }
:deep(.sim-insp__sbtn:hover) { background: #16a34a; color: #fff; }

/* modern fields: a calm border, a blue ring when typing */
.sim-insp :deep(input:not([type='checkbox']):not([type='color']):not([type='range']):focus), .sim-insp :deep(select:focus), .sim-insp :deep(textarea:focus) {
  outline: none; border-color: var(--se-accent, #2563eb) !important; box-shadow: var(--se-ring, 0 0 0 3px rgba(37, 99, 235, 0.18));
}
.sim-insp :deep(input[type='checkbox']) { accent-color: var(--se-accent, #2563eb); width: 15px; height: 15px; }
</style>
