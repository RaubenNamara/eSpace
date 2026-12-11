<template>
  <div
    ref="root"
    class="sim-player"
    :class="{ 'sim-player--narrow': narrow, 'sim-player--dark': dark }"
    @mousedown.stop
    @touchstart.stop
    @pointerdown.stop
    @keydown.stop
    @wheel.stop
  >
    <div v-if="showBar" class="sim-player__bar">
      <!-- on an eNote page in the builder the teacher renames it here (the page keeps the name) -->
      <input
        v-if="showTitle && titleEditable"
        class="sim-player__title sim-player__title-input"
        v-model="titleDraft"
        maxlength="60"
        placeholder="Name this simulation"
        aria-label="Simulation name"
        title="Click to change the name students see"
        @keydown.enter.prevent="($event.target as HTMLInputElement).blur()"
        @keydown.esc="titleDraft = title; ($event.target as HTMLInputElement).blur()"
        @change="onTitle(titleDraft)"
      />
      <span v-else-if="showTitle && title" class="sim-player__title" :title="title">{{ title }}</span>
      <span class="sim-player__spacer"></span>
      <span v-if="engine.doc.settings.showTime" class="sim-player__time" aria-live="off">t = {{ timeText }} s</span>
      <button type="button" class="sim-player__btn sim-player__btn--main" :aria-label="playing ? 'Pause' : 'Start'" @click="toggle">
        <svg v-if="playing" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><rect x="5" y="4" width="3.5" height="12" rx="1" fill="currentColor" /><rect x="11.5" y="4" width="3.5" height="12" rx="1" fill="currentColor" /></svg>
        <svg v-else viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M6 4l10 6-10 6z" fill="currentColor" /></svg>
        <span>{{ playing ? 'Pause' : 'Start' }}</span>
      </button>
      <button type="button" class="sim-player__btn" aria-label="Reset" title="Back to the start" @click="reset">
        <svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M4 10a6 6 0 1 0 2-4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /><path d="M3.5 3v4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
        <span v-if="!narrow">Reset</span>
      </button>
      <!-- the sliders and live values start hidden on every simulation: this shows / hides them -->
      <button v-if="hasPanel" type="button" class="sim-player__btn" :class="{ 'sim-player__btn--on': panelOpen }" :aria-pressed="panelOpen" :title="panelOpen ? 'Hide the controls' : 'Show the controls (sliders and live values)'" @click="panelOpen = !panelOpen">
        <svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M3 6h8M15 6h2M3 14h2M9 14h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /><circle cx="13" cy="6" r="2" fill="none" stroke="currentColor" stroke-width="1.8" /><circle cx="7" cy="14" r="2" fill="none" stroke="currentColor" stroke-width="1.8" /></svg>
        <span>{{ panelOpen ? 'Hide' : 'Controls' }}</span>
      </button>
    </div>

    <div class="sim-player__body">
      <div ref="area" class="sim-player__stage">
        <canvas
          ref="canvas"
          class="sim-player__canvas"
          :style="{ width: cssW + 'px', height: cssH + 'px', cursor }"
          role="img"
          :aria-label="title ? 'Simulation: ' + title : 'Simulation'"
          @pointerdown="onDown"
          @pointermove="onMove"
          @pointerup="onUp"
          @pointercancel="onUp"
          @pointerleave="onLeave"
        ></canvas>
        <transition name="sim-msg">
          <div v-if="message" class="sim-player__msg" role="status">{{ message }}</div>
        </transition>
      </div>

      <div v-if="hasPanel && panelOpen" class="sim-player__panel">
        <template v-for="c in engine.doc.controls" :key="c.id">
          <div v-if="c.type === 'slider' && varOf(c.variable)" class="sim-ctl">
            <label class="sim-ctl__label" :for="uid + c.id">
              <span>{{ c.label || varOf(c.variable)!.label || c.variable }}</span>
              <b>{{ show(c.variable) }}</b>
            </label>
            <input
              :id="uid + c.id"
              type="range"
              class="sim-ctl__range"
              :min="varOf(c.variable)!.min"
              :max="varOf(c.variable)!.max"
              :step="varOf(c.variable)!.step || 'any'"
              :value="vals[c.variable]"
              :style="{ '--p': fill(c.variable) }"
              @input="setVar(c.variable, ($event.target as HTMLInputElement).valueAsNumber)"
            />
          </div>
          <div v-else-if="c.type === 'number' && varOf(c.variable)" class="sim-ctl">
            <label class="sim-ctl__label" :for="uid + c.id"><span>{{ c.label || varOf(c.variable)!.label || c.variable }}</span><small>{{ varOf(c.variable)!.unit }}</small></label>
            <input
              :id="uid + c.id"
              type="number"
              class="sim-ctl__num"
              :min="varOf(c.variable)!.min"
              :max="varOf(c.variable)!.max"
              :step="varOf(c.variable)!.step || 'any'"
              :value="vals[c.variable]"
              @change="setVar(c.variable, ($event.target as HTMLInputElement).valueAsNumber)"
            />
          </div>
          <label v-else-if="c.type === 'toggle' && varOf(c.variable)" class="sim-ctl sim-ctl--toggle">
            <input type="checkbox" :checked="!!vals[c.variable]" @change="setVar(c.variable, ($event.target as HTMLInputElement).checked ? 1 : 0)" />
            <span>{{ c.label || varOf(c.variable)!.label || c.variable }}</span>
          </label>
          <div v-else-if="c.type === 'select' && varOf(c.variable)" class="sim-ctl">
            <label class="sim-ctl__label" :for="uid + c.id"><span>{{ c.label || varOf(c.variable)!.label || c.variable }}</span></label>
            <select :id="uid + c.id" class="sim-ctl__num" :value="vals[c.variable]" @change="setVar(c.variable, Number(($event.target as HTMLSelectElement).value))">
              <option v-for="(o, i) in c.options" :key="i" :value="o.value">{{ o.label }}</option>
            </select>
          </div>
          <button v-else-if="c.type === 'button'" type="button" class="sim-ctl sim-ctl__button" @click="press(c)">{{ c.label || buttonLabel(c.action) }}</button>
        </template>

        <div v-if="readouts.length" class="sim-values">
          <div class="sim-values__head">Live values</div>
          <div v-for="r in readouts" :key="r.name" class="sim-values__row">
            <span>{{ r.label || r.name }}</span>
            <b>{{ r.text }}</b>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue'
import { SimEngine, normalizeDoc } from '@/simulation/engine'
import { formatNumber } from '@/simulation/expr'
import type { ObjRt } from '@/simulation/registry'
import type { SimControl, SimDoc } from '@/simulation/types'

const props = withDefaults(defineProps<{
  doc: SimDoc | Record<string, unknown>
  title?: string
  showTitle?: boolean
  showControls?: boolean
  autoplay?: boolean
  /** the editor's Preview: runs while the page is hidden too */
  alwaysRun?: boolean
  /** how big the parts are drawn in the box, % of fitted (the eNote page's zoom) */
  zoom?: number
  /** the eNote builder: the name in the bar can be changed */
  titleEditable?: boolean
}>(), { title: '', showTitle: true, showControls: true, autoplay: false, alwaysRun: false, zoom: 100, titleEditable: false })
// fit: the box height (px) at which the drawing fills the box's width (no empty bands), the
// controls panel closed: the page sizes its box to it
const emit = defineEmits<{ (e: 'title', v: string): void; (e: 'fit', height: number): void }>()
let lastFit = 0
// its own copy while typed: the player redraws many times a second (the clock), which would put
// :value back over what is being typed
const titleDraft = ref(props.title)
watch(() => props.title, v => { titleDraft.value = v })
const onTitle = (v: string) => {
  const t = v.replace(/\s+/g, ' ').trim().slice(0, 60)
  if (t && t !== props.title) emit('title', t)
}

// Each player has its own copy: dragging and rules change it, never the teacher's document
const engine = shallowRef(new SimEngine(normalizeDoc(JSON.parse(JSON.stringify(props.doc)))))
const uid = 'sim' + Math.random().toString(36).slice(2, 8) + '-'

const root = ref<HTMLElement | null>(null)
const area = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const cssW = ref(10)
const cssH = ref(10)
const narrow = ref(false)
const panelOpen = ref(false)
const playing = ref(false)
const message = ref('')
const cursor = ref('default')
const tick = ref(0)
const dark = ref(false)
let themeWatch: MutationObserver | null = null
const vals = reactive<Record<string, number>>({})

// students' players play by themselves; the bar (Pause) is then always there, so they can stop it
const autoRun = computed(() => props.autoplay || !!engine.value.doc.settings.autoplay)
// shown whenever there are controls too: the button that opens them is on it
const showBar = computed(() => autoRun.value || engine.value.doc.settings.showToolbar !== false || props.showTitle || hasPanel.value)
// paused by the student (not by scrolling away): it then stays paused until they press Start
let userPaused = false
const hasPanel = computed(() => props.showControls && (engine.value.doc.controls.length > 0 || engine.value.doc.derived.some(d => d.label)))
const timeText = computed(() => { void tick.value; return engine.value.t.toFixed(1) })

const varOf = (name: string) => engine.value.doc.variables.find(v => v.name === name) || null
const show = (name: string) => {
  const v = varOf(name)
  if (!v) return ''
  const decimals = v.step && v.step < 1 ? Math.min(4, Math.max(0, Math.ceil(-Math.log10(v.step)))) : 0
  return formatNumber(vals[name], decimals, true) + (v.unit ? ' ' + v.unit : '')
}
const readouts = computed(() => {
  void tick.value
  return engine.value.doc.derived.filter(d => d.label).map(d => {
    const v = Number(engine.value.scope[d.name])
    return { name: d.name, label: d.label, text: (Number.isFinite(v) ? formatNumber(v, d.decimals, false) : '-') + (d.unit ? ' ' + d.unit : '') }
  })
})
const buttonLabel = (a: string) => ({ start: 'Start', pause: 'Pause', toggle: 'Start / pause', reset: 'Reset', record: 'Record', clear: 'Clear table', set: 'Set' } as Record<string, string>)[a] || 'Go'

let dirty = true
const syncVals = () => {
  for (const v of engine.value.doc.variables) vals[v.name] = engine.value.vars[v.name]
  playing.value = engine.value.playing
}
let msgTimer: ReturnType<typeof setTimeout> | null = null
engine.value.onChange = () => { dirty = true; syncVals() }
engine.value.onMessage = (text: string) => {
  message.value = text
  if (msgTimer) clearTimeout(msgTimer)
  msgTimer = setTimeout(() => { message.value = '' }, 4500)
}
syncVals()

function setVar(name: string, v: number) {
  if (!Number.isFinite(v)) return
  engine.value.setVar(name, v)
  dirty = true
}
function toggle() { engine.value.toggle(); userPaused = !engine.value.playing; dirty = true }
function reset() {
  engine.value.pause(); engine.value.reset(); message.value = ''; dirty = true; tick.value++
  if (autoRun.value && !userPaused) engine.value.play()
}
function press(c: SimControl) {
  const e = engine.value
  switch (c.action) {
    case 'start': e.play(); userPaused = false; break
    case 'pause': e.pause(); userPaused = true; break
    case 'toggle': e.toggle(); userPaused = !e.playing; break
    case 'reset': reset(); break
    case 'record': e.record(); break
    case 'clear': e.clear(); break
    case 'set': if (c.variable) e.setVar(c.variable, c.value); break
  }
  dirty = true
}

// how far along its slider a value sits, for the blue part of the thin track
function fill(name: string): string {
  const v = varOf(name)
  if (!v) return '0%'
  const span = v.max - v.min
  const p = span > 0 ? ((Number(vals[name]) - v.min) / span) * 100 : 0
  return Math.max(0, Math.min(100, p)).toFixed(1) + '%'
}

// ---- size: the stage letterboxed in the space it has, sharp on high-density screens ----
let ro: ResizeObserver | null = null
function layout() {
  const el = area.value
  const rootEl = root.value
  if (!el || !rootEl) return
  narrow.value = rootEl.clientWidth < 460
  const st = engine.value.doc.stage
  const aw = Math.max(40, el.clientWidth - 4)
  const ah = Math.max(40, el.clientHeight - 4)
  // fitted to the box, then the page's zoom (bigger parts are cut at the box's edges)
  const k = Math.min(aw / st.width, ah / st.height) * Math.max(0.5, Math.min(2, (props.zoom || 100) / 100))
  cssW.value = Math.max(10, Math.floor(st.width * k))
  cssH.value = Math.max(10, Math.floor(st.height * k))
  const c = canvas.value
  if (c) {
    const dpr = Math.min(2.5, window.devicePixelRatio || 1)
    c.width = Math.round(cssW.value * dpr)
    c.height = Math.round(cssH.value * dpr)
  }
  dirty = true
  if (!(hasPanel.value && panelOpen.value)) {
    const fit = Math.round(rootEl.offsetHeight - el.clientHeight + aw * (st.height / st.width) + 4)
    if (fit > 0 && Math.abs(fit - lastFit) > 1) { lastFit = fit; emit('fit', fit) }
  }
}

// ---- running: only while it is on screen ----
let raf = 0
let last = 0
let visible = false
let lastTick = 0
let io: IntersectionObserver | null = null
function loop(now: number) {
  raf = requestAnimationFrame(loop)
  if (!visible && !props.alwaysRun) { last = now; return }
  const dt = last ? (now - last) / 1000 : 0
  last = now
  const e = engine.value
  if (!e.playing && !dirty && !dragRt) return
  e.frame(e.playing ? dt : 0)
  draw()
  dirty = false
  if (now - lastTick > 100) { lastTick = now; tick.value++; if (e.playing) syncVals() }
}
function draw() {
  const c = canvas.value
  const g = c?.getContext('2d')
  if (!c || !g) return
  const st = engine.value.doc.stage
  g.setTransform(c.width / st.width, 0, 0, c.height / st.height, 0, 0)
  engine.value.draw(g)
}

// ---- dragging objects the teacher made draggable ----
let dragRt: ObjRt | null = null
let grab = { dx: 0, dy: 0 }
function stagePoint(ev: PointerEvent) {
  const c = canvas.value!
  const r = c.getBoundingClientRect()
  const st = engine.value.doc.stage
  return { x: ((ev.clientX - r.left) / r.width) * st.width, y: ((ev.clientY - r.top) / r.height) * st.height }
}
const draggableAt = (x: number, y: number) => engine.value.hitTest(x, y, rt => rt.obj.draggable && rt.visible, 8)
function onDown(ev: PointerEvent) {
  const p = stagePoint(ev)
  const rt = draggableAt(p.x, p.y)
  if (!rt) return
  ev.preventDefault()
  dragRt = rt
  rt.dragging = true
  grab = { dx: rt.obj.x - p.x, dy: rt.obj.y - p.y }
  canvas.value?.setPointerCapture?.(ev.pointerId)
  cursor.value = 'grabbing'
  moveTo(p)
}
function moveTo(p: { x: number; y: number }) {
  const rt = dragRt
  if (!rt) return
  const st = engine.value.doc.stage
  const x = Math.max(0, Math.min(st.width, p.x)), y = Math.max(0, Math.min(st.height, p.y))
  const handled = rt.def.drag?.(rt, x, y, engine.value.ctx)
  if (!handled && !rt.obj.bind.x && !rt.obj.bind.y) {
    rt.obj.x = Math.max(0, Math.min(st.width, x + grab.dx))
    rt.obj.y = Math.max(0, Math.min(st.height, y + grab.dy))
  }
  dirty = true
  syncVals()
}
function onMove(ev: PointerEvent) {
  const p = stagePoint(ev)
  if (dragRt) { ev.preventDefault(); moveTo(p); return }
  if (ev.pointerType === 'mouse') cursor.value = draggableAt(p.x, p.y) ? 'grab' : 'default'
}
function onUp(ev: PointerEvent) {
  if (!dragRt) return
  dragRt.dragging = false
  dragRt = null
  cursor.value = 'default'
  canvas.value?.releasePointerCapture?.(ev.pointerId)
  dirty = true
}
function onLeave() { if (!dragRt) cursor.value = 'default' }

onMounted(() => {
  dark.value = document.documentElement.classList.contains('dark')
  // the site's light / dark switch can change while it is open
  themeWatch = new MutationObserver(() => { dark.value = document.documentElement.classList.contains('dark') })
  themeWatch.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
  layout()
  ro = new ResizeObserver(() => layout())
  if (root.value) ro.observe(root.value)
  if (area.value) ro.observe(area.value)
  if ('IntersectionObserver' in window && root.value) {
    io = new IntersectionObserver(entries => {
      visible = entries.some(e => e.isIntersecting)
      // off screen it stops (a page turned away, or scrolled past)
      if (!visible && engine.value.playing && !props.alwaysRun) { engine.value.pause(); syncVals() }
      if (visible) {
        dirty = true
        // back on screen: carries on by itself, unless the student had paused it
        if (autoRun.value && !userPaused && !engine.value.playing) { engine.value.play(); syncVals() }
      }
    }, { threshold: 0.05 })
    io.observe(root.value)
  } else {
    visible = true
  }
  if (props.autoplay || engine.value.doc.settings.autoplay) engine.value.play()
  syncVals()
  raf = requestAnimationFrame(loop)
})
onBeforeUnmount(() => {
  themeWatch?.disconnect()
  cancelAnimationFrame(raf)
  ro?.disconnect()
  io?.disconnect()
  if (msgTimer) clearTimeout(msgTimer)
  engine.value.onChange = null
  engine.value.onMessage = null
})

defineExpose({ reset, engine })
</script>

<style scoped>
.sim-player {
  position: relative;
  display: flex;
  flex-direction: column;
  width: 100%;
  height: 100%;
  min-height: 0;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  overflow: hidden;
  font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  font-size: 12px;
  line-height: 1.3;
  color: #0f172a;
  text-align: left;
  user-select: none;
  -webkit-user-select: none;
}
.sim-player__bar {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 5px 8px;
  background: #fff;
  border-bottom: 1px solid #e2e8f0;
  flex: none;
}
.sim-player__title { font-weight: 700; font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.sim-player__title-input { flex: 0 1 260px; font: inherit; font-weight: 700; font-size: 12.5px; color: inherit; background: transparent; border: 1px dashed transparent; border-radius: 6px; padding: 3px 6px; margin-left: -6px; outline: none; }
.sim-player__title-input:hover { border-color: #94a3b8; }
.sim-player__title-input:focus { border: 1px solid #3b82f6; background: #fff; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.18); }
.sim-player--dark .sim-player__title-input:focus { background: #0f172a; }
.sim-player__spacer { flex: 1; }
.sim-player__time { font-variant-numeric: tabular-nums; color: #475569; white-space: nowrap; }
.sim-player__btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  background: #fff;
  color: #1e293b;
  font: inherit;
  font-weight: 600;
  cursor: pointer;
  min-height: 28px;
  white-space: nowrap;
}
.sim-player__btn:hover { background: #f1f5f9; }
.sim-player__btn--main { background: #2563eb; border-color: #2563eb; color: #fff; }
.sim-player__btn--main:hover { background: #1d4ed8; }
/* Controls while the panel is open */
.sim-player__btn--on { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
.sim-player__body { flex: 1; min-height: 0; display: flex; }
.sim-player--narrow .sim-player__body { flex-direction: column; }
.sim-player__stage { position: relative; flex: 1; min-width: 0; min-height: 0; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.sim-player__canvas { flex: none; display: block; touch-action: none; border-radius: 4px; box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.06); }
.sim-player__msg {
  position: absolute;
  left: 50%;
  top: 10px;
  transform: translateX(-50%);
  max-width: 90%;
  background: #1e293b;
  color: #fff;
  padding: 6px 12px;
  border-radius: 8px;
  font-weight: 600;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
  pointer-events: none;
}
.sim-msg-enter-active, .sim-msg-leave-active { transition: opacity 0.2s; }
.sim-msg-enter-from, .sim-msg-leave-to { opacity: 0; }
.sim-player__panel {
  flex: none;
  width: 150px;
  overflow-y: auto;
  padding: 6px 8px;
  border-left: 1px solid #e2e8f0;
  background: #fff;
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 11px;
}
.sim-player--narrow .sim-player__panel { width: auto; max-height: 45%; border-left: 0; border-top: 1px solid #e2e8f0; }
.sim-ctl { display: flex; flex-direction: column; gap: 0; }
.sim-ctl__label { display: flex; justify-content: space-between; gap: 6px; font-weight: 600; color: #334155; }
.sim-ctl__label span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
.sim-ctl__label b { color: #1d4ed8; font-variant-numeric: tabular-nums; white-space: nowrap; }
.sim-ctl__label small { color: #64748b; font-weight: 500; }
/* thin slider: a 3px track, blue up to the value, with a small round knob */
.sim-ctl__range {
  -webkit-appearance: none;
  appearance: none;
  width: 100%;
  height: 14px;
  margin: 0;
  background: transparent;
  cursor: pointer;
  touch-action: pan-y;
}
.sim-ctl__range:focus { outline: none; }
.sim-ctl__range::-webkit-slider-runnable-track { height: 3px; border-radius: 2px; background: linear-gradient(to right, #2563eb var(--p, 0%), #dbe3ee var(--p, 0%)); }
.sim-ctl__range::-moz-range-track { height: 3px; border-radius: 2px; background: #dbe3ee; }
.sim-ctl__range::-moz-range-progress { height: 3px; border-radius: 2px; background: #2563eb; }
.sim-ctl__range::-webkit-slider-thumb { -webkit-appearance: none; width: 11px; height: 11px; margin-top: -4px; border-radius: 50%; background: #2563eb; border: 2px solid #fff; box-shadow: 0 0 0 1px #2563eb; }
.sim-ctl__range::-moz-range-thumb { width: 9px; height: 9px; border-radius: 50%; background: #2563eb; border: 2px solid #fff; box-shadow: 0 0 0 1px #2563eb; }
.sim-ctl__range:focus-visible::-webkit-slider-thumb { box-shadow: 0 0 0 1px #2563eb, 0 0 0 4px rgba(37, 99, 235, 0.25); }
.sim-ctl__num { width: 100%; padding: 4px 6px; border: 1px solid #cbd5e1; border-radius: 6px; font: inherit; background: #fff; color: inherit; }
.sim-ctl--toggle { flex-direction: row; align-items: center; gap: 6px; font-weight: 600; color: #334155; cursor: pointer; }
.sim-ctl--toggle input { width: 16px; height: 16px; accent-color: #2563eb; }
.sim-ctl__button { padding: 6px 8px; border: 1px solid #2563eb; color: #1d4ed8; background: #eff6ff; border-radius: 6px; font: inherit; font-weight: 700; cursor: pointer; }
.sim-ctl__button:hover { background: #dbeafe; }
.sim-values { border-top: 1px solid #e2e8f0; padding-top: 6px; display: flex; flex-direction: column; gap: 3px; }
.sim-values__head { font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; font-weight: 700; }
.sim-values__row { display: flex; justify-content: space-between; gap: 6px; }
.sim-values__row b { font-variant-numeric: tabular-nums; color: #0f172a; white-space: nowrap; }

.sim-player--dark { background: #0f172a; border-color: #334155; color: #e2e8f0; }
.sim-player--dark .sim-player__bar, .sim-player--dark .sim-player__panel { background: #1e293b; border-color: #334155; }
.sim-player--dark .sim-player__btn { background: #1e293b; color: #e2e8f0; border-color: #475569; }
.sim-player--dark .sim-player__btn--main { background: #2563eb; border-color: #2563eb; color: #fff; }
.sim-player--dark .sim-player__btn--on { background: #1e3a8a; border-color: #3b82f6; color: #dbeafe; }
.sim-player--dark .sim-player__time, .sim-player--dark .sim-ctl__label, .sim-player--dark .sim-ctl--toggle { color: #cbd5e1; }
.sim-player--dark .sim-ctl__label b { color: #93c5fd; }
.sim-player--dark .sim-values__row b { color: #f1f5f9; }
.sim-player--dark .sim-ctl__num { background: #0f172a; border-color: #475569; }
.sim-player--dark .sim-ctl__range::-webkit-slider-runnable-track { background: linear-gradient(to right, #3b82f6 var(--p, 0%), #475569 var(--p, 0%)); }
.sim-player--dark .sim-ctl__range::-moz-range-track { background: #475569; }
.sim-player--dark .sim-ctl__range::-webkit-slider-thumb, .sim-player--dark .sim-ctl__range::-moz-range-thumb { border-color: #1e293b; }
</style>
