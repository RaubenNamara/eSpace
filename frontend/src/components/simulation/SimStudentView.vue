<template>
  <Teleport to="body">
    <div class="sim-sv" :class="{ 'is-dark': dark }" role="dialog" aria-modal="true" :aria-label="`Playing ${title || 'the simulation'} as a student`">
      <header class="sim-sv__bar">
        <span class="sim-sv__badge">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 10L12 5 2 10l10 5 10-5z" /><path d="M6 12v5c3 2 9 2 12 0v-5" /></svg>
          Playing as a student
        </span>
        <strong class="sim-sv__title">{{ title || 'Simulation' }}</strong>
        <div class="sim-sv__group" role="group" aria-label="Screen size">
          <button v-for="d in DEVICES" :key="d.key" type="button" class="sim-sv__seg" :class="{ on: device === d.key }" :title="d.tip" @click="device = d.key">{{ d.label }}</button>
        </div>
        <label class="sim-sv__height" title="How tall the simulation is on the page">
          Height
          <select v-model.number="height">
            <option v-for="h in HEIGHTS" :key="h" :value="h">{{ h }} px</option>
          </select>
        </label>
        <button type="button" class="sim-sv__btn" title="Start again, as when the page opens" @click="restart">
          <svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M4 10a6 6 0 1 0 2-4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /><path d="M3.5 3v4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          Start again
        </button>
        <button type="button" class="sim-sv__btn sim-sv__btn--close" title="Close (Esc)" @click="emit('close')">{{ closeLabel }}</button>
      </header>

      <div class="sim-sv__desk">
        <div v-if="note" class="sim-sv__note">{{ note }}</div>
        <article class="sim-sv__page" :style="{ width: pageWidth + 'px' }">
          <div class="sim-sv__head">
            <span class="sim-sv__topic">{{ topicLabel }}</span>
            <h1>{{ title || 'Simulation' }}</h1>
          </div>
          <p class="sim-sv__text">Students read the page as usual. When they reach the simulation it plays by itself; they can Pause it, use the controls and buttons, and drag what can be dragged.</p>
          <div class="sim-sv__box" :style="{ height: height + 'px' }">
            <SimPlayer :key="runKey" :doc="runDoc" :title="title" :show-title="showTitle" :show-controls="showControls" autoplay />
          </div>
          <div class="sim-sv__lines" aria-hidden="true"><span /><span /><span style="width:62%" /></div>
        </article>
        <p class="sim-sv__foot">Nothing a student does here is kept. Press Esc to go back.</p>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
// The simulation exactly as a student meets it on an eNote page: the reader's page, the player
// with the student's settings (it starts on its own only if the simulation says so), at a chosen
// height and screen width. Used by the editor ("Play as student") and the Studio's cards.
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import SimPlayer from './SimPlayer.vue'
import type { SimDoc } from '@/simulation/types'

const props = withDefaults(defineProps<{
  doc: SimDoc
  title?: string
  subject?: string
  note?: string
  closeLabel?: string
  showTitle?: boolean
  showControls?: boolean
}>(), { title: '', subject: '', note: '', closeLabel: 'Close', showTitle: true, showControls: true })

const emit = defineEmits<{ (e: 'close'): void }>()

const DEVICES = [
  { key: 'computer', label: 'Computer', tip: 'A computer or laptop: the full eNote page', width: 660 },
  { key: 'tablet', label: 'Tablet', tip: 'A tablet held upright', width: 520 },
  { key: 'phone', label: 'Phone', tip: 'A phone: a narrow screen, controls go under the picture', width: 360 }
] as const
const HEIGHTS = [300, 380, 480, 600]

const device = ref<(typeof DEVICES)[number]['key']>('computer')
const height = ref(380)
const runKey = ref(0)
// a fresh copy each start, so a run never changes the teacher's work
const copy = () => JSON.parse(JSON.stringify(props.doc)) as SimDoc
const runDoc = shallowRef<SimDoc>(copy())

const pageWidth = computed(() => {
  const w = DEVICES.find(d => d.key === device.value)!.width
  return Math.min(w, Math.max(300, window.innerWidth - 32))
})
const topicLabel = computed(() => (props.subject ? `${props.subject} · eNote page` : 'eNote page'))

function restart() {
  runDoc.value = copy()
  runKey.value++
}

const dark = ref(document.documentElement.classList.contains('dark'))
const watcher = new MutationObserver(() => { dark.value = document.documentElement.classList.contains('dark') })

function onKey(ev: KeyboardEvent) {
  if (ev.key === 'Escape' && !document.fullscreenElement) { ev.stopPropagation(); emit('close') }
}

onMounted(() => {
  watcher.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
  window.addEventListener('keydown', onKey, true)
})
onBeforeUnmount(() => {
  watcher.disconnect()
  window.removeEventListener('keydown', onKey, true)
})
</script>

<style scoped>
.sim-sv {
  --sv-desk: #e9edf2; --sv-bar: #ffffff; --sv-line: #d7dde5; --sv-text: #1f2937; --sv-soft: #6b7280;
  --sv-page: #ffffff; --sv-seg: #f1f5f9;
  position: fixed; inset: 0; z-index: 90; display: flex; flex-direction: column; background: var(--sv-desk); color: var(--sv-text);
}
.sim-sv.is-dark { --sv-desk: #0b1220; --sv-bar: #111827; --sv-line: #273244; --sv-text: #e5e7eb; --sv-soft: #9ca3af; --sv-page: #1f2937; --sv-seg: #1e293b; }
.sim-sv__bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 8px 14px; background: var(--sv-bar); border-bottom: 1px solid var(--sv-line); }
.sim-sv__badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #16a34a; color: #fff; font-size: 12px; font-weight: 700; white-space: nowrap; }
.sim-sv__title { flex: 1; min-width: 120px; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sim-sv__group { display: inline-flex; background: var(--sv-seg); border: 1px solid var(--sv-line); border-radius: 8px; padding: 2px; }
.sim-sv__seg { padding: 4px 10px; font-size: 12px; font-weight: 600; border-radius: 6px; color: var(--sv-soft); }
.sim-sv__seg.on { background: #2563eb; color: #fff; }
.sim-sv__height { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: var(--sv-soft); }
.sim-sv__height select { padding: 3px 6px; font-size: 12px; border-radius: 6px; border: 1px solid var(--sv-line); background: var(--sv-page); color: var(--sv-text); }
.sim-sv__btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; font-size: 13px; font-weight: 600; border-radius: 8px; border: 1px solid var(--sv-line); background: var(--sv-page); color: var(--sv-text); }
.sim-sv__btn:hover { border-color: #2563eb; }
.sim-sv__btn--close { background: #2563eb; border-color: #2563eb; color: #fff; font-weight: 700; }
.sim-sv__desk { flex: 1; min-height: 0; overflow: auto; padding: 18px 16px 28px; display: flex; flex-direction: column; align-items: center; }
.sim-sv__note { max-width: 660px; width: 100%; margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: #fef3c7; color: #78350f; font-size: 13px; }
.sim-sv__page { max-width: 100%; box-sizing: border-box; background: var(--sv-page); border-radius: 6px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.12); padding: 28px 28px 34px; transition: width 0.2s; }
.sim-sv__head { margin-bottom: 10px; }
.sim-sv__topic { font-size: 11px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #2563eb; }
.sim-sv__head h1 { margin: 2px 0 0; font-size: 20px; font-weight: 800; line-height: 1.25; }
.sim-sv__text { font-size: 14px; line-height: 1.6; color: var(--sv-soft); margin: 0 0 12px; }
.sim-sv__box { position: relative; width: 100%; overflow: hidden; border-radius: 10px; }
.sim-sv__lines { margin-top: 14px; display: flex; flex-direction: column; gap: 9px; }
.sim-sv__lines span { display: block; height: 9px; width: 100%; border-radius: 4px; background: var(--sv-line); opacity: 0.6; }
.sim-sv__foot { margin-top: 12px; font-size: 12px; color: var(--sv-soft); }
@media (max-width: 640px) { .sim-sv__page { padding: 18px 14px 22px; } }
</style>
