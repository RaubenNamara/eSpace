<template>
  <LabUnsupported v-if="unsupported" />
  <div v-else class="relative w-full h-full rounded-xl overflow-hidden bg-slate-200 select-none">
    <div ref="labHost" class="absolute inset-0" :style="{ cursor: hoverCursor }" @pointerdown.capture="onPointerDown" @pointermove="onHover"></div>

    <!-- Apparatus tray -->
    <div v-if="trayItems.length > 0" :class="busy ? 'pointer-events-none opacity-60' : ''" class="absolute left-2 top-2 sm:left-3 sm:top-3 max-w-[11.5rem] bg-white/95 dark:bg-gray-800/95 backdrop-blur rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-2.5 max-h-[calc(100%-1rem)] sm:max-h-[calc(100%-1.5rem)] overflow-y-auto">
      <p class="text-[10px] font-bold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-1.5">Apparatus Tray</p>
      <div class="space-y-1">
        <button v-for="item in trayItems" :key="item.key" @click="pickFromTray(item.key)" :class="guideKey === `tray:${item.key}` ? 'ring-2 ring-amber-400 bg-amber-50 dark:bg-amber-900/30 animate-pulse' : ''" class="w-full flex items-center gap-1.5 px-2 py-1.5 text-xs font-medium rounded-lg bg-gray-50 dark:bg-gray-900/40 text-gray-700 dark:text-gray-200 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors text-left">
          <span>{{ catalogFor(item.object_type)?.icon || '\u{1F9EA}' }}</span>
          <span class="truncate">{{ item.props?.label || catalogFor(item.object_type)?.display_name || item.object_type }}</span>
          <span v-if="guideKey === `tray:${item.key}`" class="ml-auto text-[10px] font-bold text-amber-600">&larr; click</span>
        </button>
      </div>
    </div>

    <!-- Selection panel -->
    <div v-if="selectedKey" :class="busy ? 'pointer-events-none opacity-60' : ''" class="absolute right-2 top-2 sm:right-3 sm:top-3 bg-white/95 dark:bg-gray-800/95 backdrop-blur rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-3 w-56 max-h-[calc(100%-1rem)] sm:max-h-[calc(100%-1.5rem)] overflow-y-auto">
      <div class="flex items-center justify-between gap-2 mb-2">
        <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide truncate">{{ titleFor(selectedKey) }}</p>
        <button @click="deselect" class="flex-shrink-0 w-5 h-5 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs leading-none">&times;</button>
      </div>

      <div class="flex flex-wrap gap-1.5 mb-2">
        <LabButton v-if="selectedKey === 'burette1'" size="sm" :disabled="readOnly" @click="inspectBurette">Inspect</LabButton>
        <template v-if="selectedKey === 'burette1' && isGuided">
          <LabButton v-if="funnelInBurette" size="sm" class="w-full" :disabled="readOnly" @click="removeFunnel">Remove funnel</LabButton>
        </template>
        <LabButton v-if="selectedKey === 'burette1' && !pendingReading" size="sm" :disabled="readOnly || (isGuided && !buretteSolutionKey)" @click="armBuretteMeasure">Read Burette</LabButton>
        <LabButton v-if="selectedKey === 'pipette1' && !pendingReading" size="sm" :disabled="readOnly" @click="armPipetteMeasure">{{ isGuided ? `Fill from the beaker (${PIPETTE_CAPACITY_ML} cm³)` : 'Measure' }}</LabButton>
        <LabButton v-if="selectedKey === 'pipette1'" size="sm" variant="secondary" :disabled="readOnly || !isPlaced('flask1') || (pipetteFilledMl <= 0 && !flaskReadyToTitrate)" @click="beginPourToFlask">Pour into Flask</LabButton>
        <LabButton v-if="selectedKey === 'flask1'" size="sm" :disabled="readOnly" @click="inspectFlask">Inspect</LabButton>
        <LabButton v-if="selectedKey === 'flask1'" size="sm" variant="secondary" :disabled="readOnly || totalFlaskVolume <= 0" @click="swirlFlask">Swirl</LabButton>
        <LabButton v-if="selectedKey === 'flask1' && isGuided" size="sm" variant="secondary" class="w-full" :disabled="readOnly" @click="washFlask">Wash with distilled water</LabButton>
        <LabButton v-if="selectedKey === 'beaker1'" size="sm" class="w-full" :disabled="readOnly" @click="fillBeaker">Pour in {{ analyteName }}</LabButton>
        <LabButton v-if="selectedKey === 'funnel1' && funnelInBurette" size="sm" class="w-full" :disabled="readOnly" @click="removeFunnel">Remove from burette</LabButton>
      </div>

      <p v-if="selectedKey === 'beaker1'" class="mb-2 text-[11px] text-gray-500 dark:text-gray-400">{{ beakerMl > 0 ? `Holds ${beakerMl} cm³ of ${analyteName}` : 'Empty' }}</p>
      <div v-if="selectedKey === 'wash'" class="flex flex-col gap-1.5 mb-2">
        <LabButton size="sm" :variant="currentStep?.expected_value === 'rinse_water' ? 'primary' : 'secondary'" :disabled="readOnly" @click="rinseWater">Rinse the burette</LabButton>
        <LabButton size="sm" :variant="currentStep?.target_object_key === 'flask1' && currentStep?.expected_value === 'water' ? 'primary' : 'secondary'" :disabled="readOnly" @click="washFlask">Wash the conical flask</LabButton>
      </div>
      <div v-if="selectedKey === analyteBottleKey" class="flex flex-col gap-1.5 mb-2">
        <LabButton size="sm" :disabled="readOnly" @click="fillBeaker">Pour into the beaker</LabButton>
      </div>
      <template v-for="s in solutionOptions" :key="s.key">
        <div v-if="selectedKey === `bottle_${s.key}`" class="flex flex-col gap-1.5 mb-2">
          <LabButton size="sm" :variant="rinsedWith === s.key ? 'secondary' : 'primary'" :disabled="readOnly" @click="rinseBurette(s.key)">Rinse the burette with {{ s.label }}</LabButton>
          <LabButton size="sm" :variant="rinsedWith === s.key ? 'primary' : 'secondary'" :disabled="readOnly" @click="fillBurette(s.key)">{{ buretteSolutionKey === s.key ? 'Refill' : 'Fill' }} the burette (through the funnel)</LabButton>
        </div>
      </template>
      <p v-if="selectedKey && BOTTLE_INFO[selectedKey]" class="mb-2 text-[11px] text-gray-600 dark:text-gray-300">{{ BOTTLE_INFO[selectedKey] }}</p>
      <p v-if="selectedKey === 'pipette1'" class="mb-2 text-[11px] text-gray-500 dark:text-gray-400">Filled: {{ pipetteFilledMl.toFixed(1) }} / {{ PIPETTE_CAPACITY_ML.toFixed(1) }} {{ volUnit }}</p>

      <div v-if="measureSliderOpen" class="mb-2">
        <p class="text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-1">Fill to: {{ measureSliderValue.toFixed(1) }} ml</p>
        <input v-model.number="measureSliderValue" type="range" min="0" :max="PIPETTE_CAPACITY_ML" step="0.5" class="w-full accent-indigo-600">
        <LabButton size="sm" variant="success" class="mt-1.5 w-full" @click="confirmPipetteFill">Record</LabButton>
      </div>

      <p v-if="selectedKey === 'burette1' && isGuided" class="mb-2 text-[11px] text-gray-500 dark:text-gray-400">{{ buretteSolutionKey ? `Holds ${solutionLabel(buretteSolutionKey)}` : rinsedWith && rinsedWith !== 'water' ? `Rinsed with ${solutionLabel(rinsedWith)}: fill it from the ${solutionLabel(rinsedWith)} bottle.` : `Empty: rinse and fill it using the wash bottle and the ${isIndicator ? solutionLabel(solutionOptions[0]?.key ?? '') : titrantWord} bottle${solutionOptions.length > 1 ? 's' : ''}.` }}</p>
      <div v-if="selectedKey === 'burette1'" class="space-y-2 mb-2">
        <p class="text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wide">Tap</p>
        <div class="grid grid-cols-4 gap-1">
          <LabButton size="sm" :variant="tapRate === 0 ? 'primary' : 'secondary'" :disabled="tapLocked" @click="setTap(0)">Closed</LabButton>
          <LabButton size="sm" :variant="tapRate === TAP_SLOW ? 'primary' : 'secondary'" :disabled="tapLocked || dropsOnly" @click="setTap(TAP_SLOW)">Slight</LabButton>
          <LabButton size="sm" :variant="tapRate === TAP_MEDIUM ? 'primary' : 'secondary'" :disabled="tapLocked || dropsOnly" @click="setTap(TAP_MEDIUM)">Half</LabButton>
          <LabButton size="sm" :variant="tapRate === TAP_FAST ? 'primary' : 'secondary'" :disabled="tapLocked || dropsOnly" @click="setTap(TAP_FAST)">Full</LabButton>
        </div>
        <p v-if="dropsOnly && !endpointReached" class="text-[11px] font-semibold text-amber-600">{{ words.pale }}</p>
        <LabButton size="sm" :variant="dropsOnly ? 'primary' : 'secondary'" class="w-full" :disabled="tapLocked" @click="addDrop">Add Drop (0.05 {{ volUnit }})</LabButton>
      </div>

      <div v-if="inspectText" class="mt-2 pt-2 border-t border-gray-100 dark:border-gray-700 text-xs text-gray-600 dark:text-gray-300">{{ inspectText }}</div>

      <div v-if="pendingReading" class="mt-2 pt-2 border-t border-gray-100 dark:border-gray-700">
        <p class="text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-1">Reading</p>
        <div class="flex items-center gap-2">
          <span class="flex-1 text-base font-bold text-gray-900 dark:text-white">{{ pendingReading.value }}<span class="text-xs font-medium text-gray-400 ml-1">{{ volUnit }}</span></span>
          <LabButton size="sm" variant="success" @click="confirmReading">Record</LabButton>
        </div>
      </div>
    </div>

    <!-- Pipette -> flask pour amount -->
    <div v-if="pourArmed" class="absolute left-1/2 -translate-x-1/2 bottom-14 w-48 bg-white/95 dark:bg-gray-800/95 backdrop-blur rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-2.5 text-center">
      <p class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">Pour: {{ pourAmount.toFixed(1) }} {{ volUnit }}</p>
      <input v-model.number="pourAmount" type="range" min="0" :max="pourMax" step="0.5" class="w-full accent-indigo-600">
      <button @click="confirmPour" class="mt-1 px-3 py-1 text-[11px] font-semibold rounded-lg bg-emerald-600 text-white">Pour</button>
    </div>

    <button @click="room?.resetView()" class="absolute left-2 bottom-2 sm:left-3 sm:bottom-3 px-3 py-1.5 text-xs font-semibold rounded-lg bg-white/95 dark:bg-gray-800/95 shadow-lg border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Reset View</button>
    <p class="hidden sm:block absolute right-3 bottom-3 text-[10px] text-gray-500 bg-white/70 rounded px-2 py-1 pointer-events-none">Click apparatus to use it<template v-if="!isGuided || isIndicator"> &middot; click the dropper bottle to add indicator</template></p>

    <transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1" leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
      <div v-if="hint" class="absolute left-1/2 -translate-x-1/2 top-2 sm:top-3 bg-amber-500 text-white text-xs font-medium px-4 py-2 rounded-2xl shadow-lg text-center max-w-[calc(100vw-2rem)]">{{ hint }}</div>
    </transition>
    <transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1" leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
      <div v-if="warning" class="absolute left-1/2 -translate-x-1/2 bottom-14 bg-red-500 text-white text-xs sm:text-sm font-medium px-4 py-2.5 rounded-2xl shadow-lg text-center max-w-[calc(100vw-2rem)]">{{ warning }}</div>
    </transition>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import * as THREE from 'three'
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js'
import { canvasTexture, makeScreenLabel } from './lab3d/labRoom'
import { useLabScene } from './lab3d/useLabScene'
import { buildRetortStand, setHighlight } from './lab3d/apparatus'
import { buildGlovedHand, Choreo, originFor, type Seg } from './lab3d/handChoreo'
import { speak, dropSound, pourSound, stopSpeaking } from './lab3d/labVoice'
import LabUnsupported from './lab3d/LabUnsupported.vue'
import LabButton from './ui/LabButton.vue'
import type { SceneObjectConfig, LabObjectDef, LabAction } from '@/types/virtualLab'
import type { CameraView } from './VirtualLabScene.vue'

const props = defineProps<{
  sceneObjects: SceneObjectConfig[]
  objectCatalog: LabObjectDef[]
  connections?: { from: string; to: string }[]
  readOnly?: boolean
  /** The step the student is on: the decolourising practical points at what to click next */
  currentStep?: { required_action: string; target_object_key: string | null; expected_value: string | null } | null
}>()

const emit = defineEmits<{
  action: [{ objectKey: string | null; action: LabAction; value: string | null; unit?: string | null; label?: string | null; safetyIssue?: boolean; targetObjectKey?: string | null; springLoadG?: number }]
}>()

function catalogFor(objectType: string) { return props.objectCatalog.find(o => o.object_type === objectType) }
function mergedProps(key: string): Record<string, any> {
  const cfg = props.sceneObjects.find(o => o.key === key)
  const def = cfg ? catalogFor(cfg.object_type) : null
  return { ...(def?.default_props || {}), ...(cfg?.props || {}) }
}

// --- Decolourising titration -----------------------------------------------------------------------
// flask1.props.reaction === 'decolourise' (e.g. detergents A and B against purple potassium
// permanganate): no indicator; the pipette puts the purple solution in the flask, the burette is
// rinsed and then filled through the funnel (refilled for every trial) with one of
// burette1.props.solutions, and the purple fades as it runs in, gone at end_ml per 25 cm³ of purple.
// Only the moment the colour has gone is sent as the titration step ('decolourised'), so a slow,
// careful student is never marked wrong for the small amounts added on the way.
type TitrantSolution = { key: string; label: string; end_ml: number; color?: string }
// flask1.props.reaction === 'indicator' runs the same guided bench as an acid-base titration with an
// indicator (e.g. methyl orange, red in the acid turning yellow): the flask's solution is poured into
// the beaker from its own bottle (flask1 bottle_key / bottle_label / analyte_name), pipetted, the
// indicator added from the dropper bottle (step value 'indicator'), and the end point is sent as
// 'end_point' when the colour changes. flask1.props.indicator = { label, start_color, pale_color,
// end_color, start_name, pale_name, end_name }. pipette1.props.capacity_ml sets the pipette (25 by
// default); burette solutions' end_ml stay per 25 cm³ of the flask's solution.
const reaction = String(mergedProps('flask1').reaction || '')
/** The guided bench (decolourising or indicator titration): every step is pointed at and checked */
const isGuided = computed(() => reaction === 'decolourise' || reaction === 'indicator')
const isIndicator = computed(() => reaction === 'indicator')
const FLASK_P = mergedProps('flask1')
const IND = { label: 'Phenolphthalein', start_color: '#dc2626', pale_color: '#f97316', end_color: '#facc15', start_name: 'red', pale_name: 'orange', end_name: 'yellow', ...(FLASK_P.indicator || {}) } as Record<string, string>
const analyteKey = String(FLASK_P.bottle_key || 'kmno4')
const analyteBottleKey = `bottle_${analyteKey}`
const analyteName = String(FLASK_P.analyte_name || 'potassium permanganate')
const ANALYTE_COLOR = new THREE.Color(isIndicator.value ? (FLASK_P.color || '#e0f2fe') : '#7e22ce')
const END_VALUE = isIndicator.value ? 'end_point' : 'decolourised'
// what the burette's liquid is called in messages: burette1.props.titrant_word (e.g. 'chemical Q'),
// 'detergent' by default for the decolourising bench
const titrantWord = isIndicator.value ? String(mergedProps('burette1').liquid || 'solution') : String(mergedProps('burette1').titrant_word || 'detergent')
const words = isIndicator.value ? {
  pale: `The colour is turning ${IND.pale_name}: add one drop at a time.`,
  tapClosed: `The colour is turning ${IND.pale_name}: the tap has closed. Now press "Add Drop", one drop at a time, until it just turns ${IND.end_name}.`,
  gone: `The solution has turned ${IND.end_name}: close the tap now!`,
  near: `Keep swirling: watch for the first change from ${IND.start_name} to ${IND.pale_name}.`,
  over: `You went past the end point (too much ${titrantWord}). In the next trial add drop by drop once the colour starts to change.`,
  end: `The solution has just turned ${IND.end_name}: this is the end point. Now read the burette.`,
  fillFirst: `Fill the burette with ${titrantWord} first.`,
} : {
  pale: 'The purple is pale: add one drop at a time.',
  tapClosed: 'The purple is pale: the tap has closed. Now press "Add Drop", one drop at a time, until the colour just disappears.',
  gone: 'The purple colour has gone: close the tap now!',
  near: 'The purple is getting lighter: keep swirling.',
  over: `You went past the end point (too much ${titrantWord}). In the next trial add drop by drop once the colour turns pale.`,
  end: 'The purple colour has just disappeared: this is the end point. Now read the burette.',
  fillFirst: titrantWord === 'detergent' ? 'Fill the burette with a detergent first.' : `Fill the burette with ${titrantWord} first.`,
}
const solutionOptions = computed<TitrantSolution[]>(() => (mergedProps('burette1').solutions ?? []) as TitrantSolution[])
const buretteSolutionKey = ref<string | null>(null)
const solutionLabel = (k: string) => solutionOptions.value.find(s => s.key === k)?.label ?? k
const flaskSolutionName = computed(() => String(mergedProps('flask1').liquid || 'the purple solution'))
/** What is in the flask, as said in messages: "the purple solution" or e.g. "FA1" */
const flaskStuff = isIndicator.value ? analyteName : 'the purple solution'
const volUnit = computed(() => (isGuided.value ? 'cm³' : 'ml'))
const tapLocked = computed(() => !!props.readOnly || !isPlaced('flask1') || (isGuided.value && (!buretteSolutionKey.value || funnelInBurette.value)))
const PURPLE = new THREE.Color(0x7e22ce)
const CLEAR = new THREE.Color(0xe0f2fe)
/** Dilute permanganate (the last few drops' worth): a clear pink-purple, gone at once on the last drop */
const PALE_PURPLE = new THREE.Color(0xe879f9)
let nearAnnounced = false
let goneAnnounced = false
let endpointRecorded = false
/** Real set-up for the decolourising practical: the burette is rinsed with distilled water and then
 *  the detergent before it is filled through the funnel (removed again before reading); the pipette
 *  fills from potassium permanganate poured into a beaker; the flask is washed between trials. */
const hasObject = (key: string) => props.sceneObjects.some(o => o.key === key)
const rinsedWith = ref<string | null>(null)
const funnelInBurette = ref(false)
const beakerMl = ref(0)
const BEAKER_FILL_ML = 200
/** Burette volume run out when the flask's present contents started: what is in the flask now */
const flaskTitrantStart = ref(0)
const titrantInFlask = computed(() => Math.max(0, dispensedMl.value - flaskTitrantStart.value))
const BOTTLE_INFO = computed<Record<string, string>>(() => {
  const out: Record<string, string> = {}
  if (!isGuided.value) return out
  solutionOptions.value.forEach(s => { out[`bottle_${s.key}`] = `${s.label} solution: rinse the burette with a little of it first, then fill the burette.` })
  out[analyteBottleKey] = FLASK_P.bottle_info || 'Potassium permanganate (purple): the "dye water".'
  out.wash = 'Distilled water: used to rinse the burette and wash the conical flask.'
  out.waste = 'Rinsings from the burette and old flask contents are poured into it.'
  return out
})
function titleFor(key: string | null): string {
  if (!key) return ''
  const sol = solutionOptions.value.find(s => `bottle_${s.key}` === key)
  if (sol) return sol.label
  if (key === analyteBottleKey) return FLASK_P.bottle_title || 'Potassium permanganate'
  if (key === 'wash') return 'Wash bottle (distilled water)'
  if (key === 'waste') return 'Waste beaker'
  const cfg = props.sceneObjects.find(o => o.key === key)
  return cfg?.props?.label || catalogFor(cfg?.object_type || '')?.display_name || key
}
/** What the current step needs clicked: a scene object key, or 'tray:<key>' for the Apparatus Tray. */
const guideKey = computed<string | null>(() => {
  const st = props.currentStep
  if (!st || props.readOnly || !isGuided.value) return null
  const t = st.target_object_key, v = st.expected_value ?? ''
  if (st.required_action === 'move' && t && !isPlaced(t)) return `tray:${t}`
  if (t === 'funnel1' && funnelInBurette.value) return 'burette1' // the funnel is up out of view: the burette's panel removes it
  if (st.required_action === 'pour') {
    if (t === 'beaker1') return analyteBottleKey
    if (t === 'burette1') return v === 'rinse_water' ? 'wash' : `bottle_${v.replace('rinse_', '')}`
    if (t === 'flask1') return v === 'water' ? 'wash' : v === 'indicator' ? (indicatorAdded.value ? 'flask1' : 'indicator') : v === END_VALUE ? 'burette1' : 'pipette1'
  }
  return t
})
const tilts: Record<string, number> = {}
/** Below this much purple left the tap closes by itself and the end point is found drop by drop. */
/** One drop from the burette (cm³). As in a real titration the tap is closed a few drops before the end
 *  point (5 to 7, different each time) and the end point is then found one drop at a time. */
const DROP_ML = 0.05
const dropsAtClose = ref(6)
function newDropsAtClose() { dropsAtClose.value = 5 + Math.floor(Math.random() * 3) }
const mlToEnd = computed(() => endpointMl.value - titrantInFlask.value)
const dropsOnly = computed(() => isGuided.value && flaskNaohMl.value > 0 && endpointMl.value > 0 && mlToEnd.value <= dropsAtClose.value * DROP_ML + 1e-6)
const endpointReached = computed(() => isGuided.value && flaskNaohMl.value > 0 && purpleLeft.value <= 0)

/**
 * Rinsing, filling, pouring and washing are shown being done by a gloved hand: it picks the container
 * up, carries it round the front of the stand, tips it so the liquid pours, and puts it back. The
 * state changes at once (and the step is counted); the scene plays it out meanwhile ("vis" holds what
 * is shown until then) and the panels wait until the hand has finished.
 */
const choreo = new Choreo()
const busy = ref(false)
const vis: { reading?: number; buretteOn?: boolean; flaskMl?: number; flaskColor?: THREE.Color; beakerMl?: number; pipetteMl?: number; tapOpen?: boolean } = {}
let pourStreams: { x: number; z: number; top: number; bottom: number; color: THREE.Color }[] = []
/** Objects the hand is moving: their usual per-frame placement is left alone meanwhile */
const controlled = new Set<string>()
let hand: THREE.Group
let handHolding: { key: string; grip: THREE.Vector3 } | null = null
const V = (x: number, y: number, z: number) => new THREE.Vector3(x, y, z)
const HAND_ENTRY = V(0.12, 0.1, 0.28)
const FRONT_Z = 0.24
const LIFT = 0.1
function queue(...segs: Seg[]) { choreo.add(...segs); busy.value = true }


// --- Apparatus tray ---------------------------------------------------------------------------------
const placedKeys = reactive(new Set<string>())
const trayItems = computed(() => props.sceneObjects.filter(o => o.in_tray && !placedKeys.has(o.key)))
function isPlaced(key: string) { return placedKeys.has(key) }
function pickFromTray(key: string) {
  if (props.readOnly) return
  if (key === 'burette1' && hasObject('stand1') && !isPlaced('stand1')) { flash('Put the retort stand on the bench first, then clamp the burette to it.'); return }
  if (key === 'flask1' && hasObject('tile1') && !isPlaced('tile1')) { flash('Put the white tile under the burette first, then stand the flask on it.'); return }
  placedKeys.add(key)
  emit('action', { objectKey: key, action: 'move', value: key })
}

// --- Burette: real internal state on a fixed inverted scale (0.00 ml at the top) ---------------------
const buretteCapacityMl = computed(() => Number(mergedProps('burette1').capacity_ml ?? 50))
const buretteFillOffset = ref(0)
const dispensedMl = ref(0)
const currentPhysicalReadingMl = computed(() => Math.min(buretteCapacityMl.value, buretteFillOffset.value + dispensedMl.value))
const initialReadingMl = ref<number | null>(null)
const finalReadingMl = ref<number | null>(null)

const TAP_SLOW = 0.4, TAP_MEDIUM = 1.2, TAP_FAST = 3.5 // ml/s
const tapRate = ref(0)
let lastEmittedPourMl = 0

function recordPourIfChanged() {
  if (isGuided.value) { checkDecolourised(); return }
  if (dispensedMl.value === lastEmittedPourMl) return
  lastEmittedPourMl = dispensedMl.value
  emit('action', { objectKey: 'flask1', action: 'pour', value: String(Math.round(dispensedMl.value * 100) / 100) })
}

function setTap(rate: number) {
  if (tapLocked.value) {
    if (!isPlaced('flask1')) flash('Place the conical flask under the burette first.')
    else if (!props.readOnly && funnelInBurette.value) flash('Remove the funnel from the burette first.')
    else if (!props.readOnly) flash(words.fillFirst)
    return
  }
  const wasFlowing = tapRate.value > 0
  tapRate.value = rate
  if (wasFlowing && rate === 0) recordPourIfChanged()
}

function addDrop() {
  if (tapLocked.value) return
  const drop = Math.min(DROP_ML, 100 - totalFlaskVolume.value, buretteCapacityMl.value - currentPhysicalReadingMl.value)
  if (drop <= 0) return
  dispensedMl.value = Math.round((dispensedMl.value + drop) * 100) / 100
  singleDrop = 0
  dropsWanted++
  recordPourIfChanged()
}

function flowStep(dt: number) {
  if (tapRate.value <= 0) return
  const room_ = 100 - totalFlaskVolume.value
  const remaining = buretteCapacityMl.value - currentPhysicalReadingMl.value
  let increment = Math.min(tapRate.value * dt, Math.max(0, room_), Math.max(0, remaining))
  if (isGuided.value && flaskNaohMl.value > 0 && endpointMl.value > 0) {
    // Never run past "pale": from there the student goes on drop by drop
    const toPale = mlToEnd.value - dropsAtClose.value * DROP_ML
    if (toPale <= 1e-6) {
      tapRate.value = 0
      flash(words.tapClosed, true)
      return
    }
    increment = Math.min(increment, toPale)
  }
  if (increment <= 0) {
    tapRate.value = 0
    recordPourIfChanged()
    if (room_ <= 0) flashWarning('The flask is full - reagent has spilled. Stop and check your apparatus.')
    return
  }
  dispensedMl.value = Math.round((dispensedMl.value + increment) * 1000) / 1000
  if (isGuided.value && flaskNaohMl.value > 0) {
    if (purpleLeft.value <= 0 && !goneAnnounced) { goneAnnounced = nearAnnounced = true; flash(words.gone) }
    else if (purpleLeft.value < 0.4 && !nearAnnounced) { nearAnnounced = true; flash(words.near) }
  }
}

const endpointMl = computed(() => {
  const sol = solutionOptions.value.find(s => s.key === buretteSolutionKey.value)
  return sol ? (flaskNaohMl.value / 25) * Number(sol.end_ml) : 0
})
/** Fraction of the purple still in the flask: 1 = all of it, 0 = decolourised. */
const purpleLeft = computed(() => {
  if (flaskNaohMl.value <= 0) return 0
  if (endpointMl.value <= 0) return 1
  if (endpointMl.value - titrantInFlask.value <= 0.005) return 0 // the last drop (allowing for rounding)
  return Math.max(0, 1 - titrantInFlask.value / endpointMl.value)
})

function checkDecolourised() {
  if (endpointRecorded || flaskNaohMl.value <= 0 || purpleLeft.value > 0) return
  endpointRecorded = goneAnnounced = nearAnnounced = true
  emit('action', { objectKey: 'flask1', action: 'pour', value: END_VALUE, label: 'End point' })
  if (titrantInFlask.value - endpointMl.value > 1) flashWarning(words.over)
  else flash(words.end, true)
}

/** Empties/refills the burette to a new level while keeping what has already run into the flask. */
function resetBurette(offset: number) {
  const inFlask = titrantInFlask.value
  tapRate.value = 0
  dispensedMl.value = 0
  lastEmittedPourMl = 0
  flaskTitrantStart.value = -inFlask
  buretteFillOffset.value = offset
  initialReadingMl.value = null
  finalReadingMl.value = null
}

/**
 * Rinsing, filling and washing throw away what is in the burette or flask (and the readings taken),
 * so in a guided practical they only happen when they are the step being done: a stray click on
 * "Rinse the burette" in the middle of a trial would otherwise empty it and leave the student stuck.
 */
function notThisStep(target: string, value: string): boolean {
  const st = props.currentStep
  if (!st || !isGuided.value) return false
  if (st.required_action === 'pour' && st.target_object_key === target && st.expected_value === value) return false
  flashWarning('Not now: that would undo your work. Do the step shown on the right (the orange "Click here" shows where).')
  return true
}

function rinseWater() {
  if (props.readOnly || notThisStep('burette1', 'rinse_water')) return
  if (!isPlaced('burette1')) { flash('Clamp the burette on the stand first.'); return }
  rinseWith('water', 'distilled water', 0xe0f2fe, 'wash')
  emit('action', { objectKey: 'burette1', action: 'pour', value: 'rinse_water', label: 'Rinsed with distilled water' })
}

function rinseBurette(key: string) {
  if (props.readOnly || notThisStep('burette1', `rinse_${key}`)) return
  const sol = solutionOptions.value.find(s => s.key === key)
  if (!sol) return
  if (!isPlaced('burette1')) { flash('Clamp the burette on the stand first.'); return }
  rinseWith(key, sol.label, sol.color || '#bae6fd', `bottle_${key}`)
  emit('action', { objectKey: 'burette1', action: 'pour', value: `rinse_${key}`, label: `Rinsed with ${sol.label}` })
}

/** A little liquid is poured into the top of the burette, then run out through the tap into the waste beaker. */
function rinseWith(key: string, name: string, color: THREE.ColorRepresentation, bottleKey: string) {
  resetBurette(buretteCapacityMl.value) // the rinsings are run out and thrown away
  buretteSolutionKey.value = null
  rinsedWith.value = key
  const cap = buretteCapacityMl.value
  const rinseTop = 32
  if (buretteLiquid) (buretteLiquid.material as THREE.MeshStandardMaterial).color.set(color)
  vis.reading = cap
  vis.buretteOn = false
  flash(`Rinsing the burette with ${name}...`)
  queue(
    camTop(),
    ...pourFrom(bottleKey, {
      target: () => V(BURETTE_X, GRAD_TOP_Y + 0.05, 0), surfaceY: () => readingToY(vis.reading ?? cap), color: new THREE.Color(color), tilt: 1.7, dur: 1.3,
      onPour: (u) => { vis.buretteOn = true; vis.reading = cap - (cap - rinseTop) * u },
    }),
    camBench(),
    ...carry('flask1', () => ({ pos: FLASK_ASIDE.clone(), rot: 0 })),
    ...carry('waste', () => ({ pos: V(BURETTE_X, STAND_BASE_TOP + 0.006, 0), rot: 0 })),
    handToSeg(() => TAP_HAND_POS.clone(), 0.5),
    {
      dur: 1.8,
      tick: (u) => {
        vis.tapOpen = true
        const was = vis.reading ?? rinseTop
        vis.reading = rinseTop + (cap - rinseTop) * u
        addToWaste(vis.reading - was, new THREE.Color(color))
        pourStreams.push({ x: BURETTE_X, z: 0, top: TIP_Y, bottom: STAND_BASE_TOP + 0.006 + wasteLevel(), color: new THREE.Color(color) })
      },
      end: () => { vis.tapOpen = false; vis.buretteOn = false },
    },
    ...carry('waste', () => ({ pos: WASTE_HOME.clone(), rot: 0 })),
    ...carry('flask1', () => ({ pos: FLASK_HOME.clone(), rot: 0 })),
    awaySeg(),
    doneSeg(key === 'water' ? 'Burette rinsed with distilled water. The rinsings went into the waste beaker.' : `Burette rinsed with ${name}. The rinsings went into the waste beaker. Now fill it.`),
  )
}

function fillBurette(key: string) {
  if (props.readOnly || notThisStep('burette1', key)) return
  const sol = solutionOptions.value.find(s => s.key === key)
  if (!sol) return
  if (hasObject('funnel1') && !isPlaced('funnel1')) { flash('Put the funnel on the bench first: you fill the burette through it.'); return }
  if (rinsedWith.value !== key) { flashWarning(`Rinse the burette with a little ${sol.label} first, so the ${titrantWord} is not diluted or mixed.`); return }
  const funnelAlreadyIn = funnelInBurette.value
  resetBurette(Math.round(Math.random() * 40) / 100) // just below 0.00, as a freshly filled burette
  buretteSolutionKey.value = key
  if (hasObject('funnel1')) funnelInBurette.value = true
  const cap = buretteCapacityMl.value
  const final = currentPhysicalReadingMl.value
  const color = new THREE.Color(sol.color || '#bae6fd')
  if (buretteLiquid) (buretteLiquid.material as THREE.MeshStandardMaterial).color.copy(color)
  vis.reading = cap
  vis.buretteOn = false
  flash(`Filling the burette with ${sol.label} through the funnel...`)
  queue(
    camTop(),
    ...(hasObject('funnel1') && !funnelAlreadyIn ? carry('funnel1', () => ({ pos: FUNNEL_BURETTE_POS.clone(), rot: 0 })) : []),
    ...pourFrom(`bottle_${key}`, {
      target: () => V(BURETTE_X, FUNNEL_BURETTE_POS.y + 0.1, 0), surfaceY: () => FUNNEL_BURETTE_POS.y + 0.05, color, tilt: 1.8, dur: 1.8,
      onPour: (u) => { vis.buretteOn = true; vis.reading = cap - (cap - final) * u },
    }),
    camBench(),
    awaySeg(),
    doneSeg(`Burette filled with ${sol.label}. Remove the funnel before you read it.`),
  )
  emit('action', { objectKey: 'burette1', action: 'pour', value: key, label: sol.label })
}

function removeFunnel() {
  if (props.readOnly || !funnelInBurette.value) return
  funnelInBurette.value = false
  queue(
    camTop(),
    ...carry('funnel1', () => ({ pos: FUNNEL_BENCH_POS.clone(), rot: 0 })),
    camBench(),
    awaySeg(),
    doneSeg('Funnel removed and put back on the bench.'),
  )
  emit('action', { objectKey: 'funnel1', action: 'move', value: 'bench', label: 'Funnel removed' })
}

function washFlask() {
  if (props.readOnly || !isPlaced('flask1') || notThisStep('flask1', 'water')) return
  const fromMl = totalFlaskVolume.value
  const fromColor = flaskLiquidMat.color.clone()
  flaskNaohMl.value = 0
  indicatorAdded.value = false
  flaskTitrantStart.value = dispensedMl.value
  nearAnnounced = goneAnnounced = endpointRecorded = false
  vis.flaskMl = fromMl
  vis.flaskColor = fromColor
  const waterMl = 10
  const intoWaste = (from: () => number, color: () => THREE.Color, held: boolean) => pourFrom('flask1', {
    target: () => WASTE_HOME.clone().add(V(0, 0.075, 0)), surfaceY: () => WASTE_HOME.y + wasteLevel(), color: color(), tilt: 2.1, from: 1.1, dur: 1.1, held,
    onPour: (u) => { const was = vis.flaskMl ?? from(); vis.flaskMl = from() * (1 - u); addToWaste(was - vis.flaskMl, color()) },
  })
  flash('Emptying the flask into the waste beaker...')
  queue(
    ...(fromMl > 0 ? intoWaste(() => fromMl, () => fromColor, false) : []),
    ...pourFrom('wash', {
      target: () => V(BURETTE_X + 0.006, STAND_BASE_TOP + 0.006 + FLASK.hc + FLASK.neckH + 0.012, 0), surfaceY: () => STAND_BASE_TOP + 0.01, color: CLEAR.clone(), tilt: 1.3, dur: 1.1,
      onPour: (u) => { vis.flaskColor = CLEAR.clone(); vis.flaskMl = waterMl * u },
    }),
    handToSeg(() => gripWorld('flask1'), 0.5),
    grabSeg('flask1'),
    moveSeg('flask1', () => ({ pos: FLASK_HOME.clone().add(V(0, 0.06, 0.08)), rot: 0 }), 0.4),
    { dur: 1.0, tick: (u) => { groups.flask1.rotation.x = Math.sin(u * Math.PI * 6) * 0.14 }, end: () => { groups.flask1.rotation.x = 0 } },
    ...intoWaste(() => waterMl, () => CLEAR.clone(), true),
    awaySeg(),
    doneSeg('Flask washed with distilled water. It is ready for the next trial.'),
  )
  emit('action', { objectKey: 'flask1', action: 'pour', value: 'water', label: 'Washed with distilled water' })
}

function fillBeaker() {
  if (props.readOnly || !isPlaced('beaker1')) return
  if (beakerMl.value >= PIPETTE_CAPACITY_ML) {
    // Already poured (perhaps ahead of the step): count it, nothing to pour
    flash(`The beaker already has enough ${analyteName}.`)
    emit('action', { objectKey: 'beaker1', action: 'pour', value: analyteKey, label: `${analyteName} in beaker` })
    return
  }
  vis.beakerMl = beakerMl.value
  const from = beakerMl.value
  beakerMl.value = BEAKER_FILL_ML
  flash(`Pouring ${analyteName} into the beaker...`)
  queue(
    ...pourFrom(analyteBottleKey, {
      target: () => BEAKER_POS.clone().add(V(0, 0.088, 0)), surfaceY: () => BEAKER_POS.y + ((vis.beakerMl ?? 0) / 250) * 0.075, color: ANALYTE_COLOR.clone(), tilt: 1.9, dur: 1.6,
      onPour: (u) => { vis.beakerMl = from + (BEAKER_FILL_ML - from) * u },
    }),
    awaySeg(),
    doneSeg(`About ${BEAKER_FILL_ML} cm³ of ${analyteName} poured into the beaker.`),
  )
  emit('action', { objectKey: 'beaker1', action: 'pour', value: analyteKey, label: `${analyteName} in beaker` })
}

// --- Flask chemistry: simplified acid-base model driven by the configured concentrations ------------
const flaskNaohMl = ref(0)
const indicatorAdded = ref(false)
const totalFlaskVolume = computed(() => flaskNaohMl.value + titrantInFlask.value)
const analyteMmol = computed(() => flaskNaohMl.value * Number(mergedProps('flask1').analyte_concentration_m ?? 0.0992))
const titrantMmol = computed(() => titrantInFlask.value * Number(mergedProps('burette1').titrant_concentration_m ?? 0.1))
const deficitPct = computed(() => (analyteMmol.value > 0 ? (analyteMmol.value - titrantMmol.value) / analyteMmol.value : 1))

type ColorZone = 'colourless' | 'pink' | 'fading' | 'endpoint' | 'overshot'
const trueColorZone = computed<ColorZone>(() => {
  if (!indicatorAdded.value || flaskNaohMl.value <= 0) return 'colourless'
  const p = deficitPct.value
  if (p > 0.05) return 'pink'
  if (p > 0.01) return 'fading'
  if (p >= -0.01) return 'endpoint'
  return 'overshot'
})
/** Only updates when the flask is swirled - an unmixed flask keeps showing the last-seen colour. */
const displayedColorZone = ref<ColorZone>('colourless')
const ZONE_COLOR: Record<ColorZone, { color: number; opacity: number }> = {
  colourless: { color: 0xdbeafe, opacity: 0.35 },
  pink: { color: 0xf472b6, opacity: 0.75 },
  fading: { color: 0xf9a8d4, opacity: 0.6 },
  endpoint: { color: 0xfbcfe8, opacity: 0.5 },
  overshot: { color: 0xdb2777, opacity: 0.85 },
}

function addIndicator() {
  if ((isGuided.value && !isIndicator.value) || props.readOnly || !isPlaced('flask1')) return
  if (isIndicator.value) {
    if (busy.value) return
    if (indicatorAdded.value) { flash(`The ${IND.label.toLowerCase()} is already in the flask.`); return }
    if (flaskNaohMl.value <= 0) { flash(`Put ${analyteName} in the flask with the pipette first, then add the indicator.`); return }
    indicatorAdded.value = true
    flash(`Three drops of ${IND.label.toLowerCase()} added: the solution is ${IND.start_name}.`, true)
    emit('action', { objectKey: 'flask1', action: 'pour', value: 'indicator', label: `${IND.label} added` })
    return
  }
  if (indicatorAdded.value) return
  indicatorAdded.value = true
  displayedColorZone.value = trueColorZone.value
  flash('Two drops of phenolphthalein added.')
}

let swirlT = 0
function swirlFlask() {
  if (props.readOnly || totalFlaskVolume.value <= 0) return
  displayedColorZone.value = trueColorZone.value
  if (displayedColorZone.value === 'overshot') flashWarning('Overshot the endpoint - the colour is now strong and permanent.')
  swirlT = 0.8
}

// --- Pipette: fixed calibrated capacity, bounded fill, real transfer into the flask -----------------
const PIPETTE_CAPACITY_ML = Number(mergedProps('pipette1').capacity_ml ?? 25)
const pipetteFilledMl = ref(0)
const measureSliderOpen = ref(false)
const measureSliderValue = ref(0)
const pourArmed = ref(false)
const pourAmount = ref(0)
const pourMax = computed(() => Math.min(pipetteFilledMl.value, 100 - totalFlaskVolume.value))

function armPipetteMeasure() {
  if (props.readOnly) return
  if (isGuided.value) {
    // Filled straight to the 25 cm³ line with the pipette filler - no slider to get wrong
    if (hasObject('beaker1') && beakerMl.value < PIPETTE_CAPACITY_ML) { flash(`Pour some ${analyteName} into the beaker first, then fill the pipette from it.`); return }
    if (pipetteFilledMl.value >= PIPETTE_CAPACITY_ML) {
      // Filled ahead of the step: it already holds 25 cm³, so this step is done
      flash(`The pipette already holds ${PIPETTE_CAPACITY_ML} cm³. Next, run it into the conical flask.`)
      emit('action', { objectKey: 'pipette1', action: 'measure', value: String(PIPETTE_CAPACITY_ML), unit: 'ml', label: 'Pipette' })
      return
    }
    const beakerBefore = beakerMl.value
    if (hasObject('beaker1')) beakerMl.value -= PIPETTE_CAPACITY_ML
    pipetteFilledMl.value = PIPETTE_CAPACITY_ML
    vis.pipetteMl = 0
    vis.beakerMl = beakerBefore
    flash('Filling the pipette from the beaker...')
    const home = PIPETTE_POS.clone()
    const dip = V(BEAKER_POS.x, 0.012 - PIPETTE.tipY, BEAKER_POS.z)
    queue(
      handToSeg(() => gripWorld('pipette1'), 0.5),
      grabSeg('pipette1'),
      moveSeg('pipette1', () => ({ pos: home.clone().add(V(0, 0.1, 0)), rot: 0 }), 0.4),
      moveSeg('pipette1', () => ({ pos: dip.clone().add(V(0, 0.1, 0)), rot: 0 }), 0.5),
      moveSeg('pipette1', () => ({ pos: dip.clone(), rot: 0 }), 0.4),
      { dur: 1.4, tick: (u) => { vis.pipetteMl = PIPETTE_CAPACITY_ML * u; vis.beakerMl = beakerBefore - PIPETTE_CAPACITY_ML * u } },
      moveSeg('pipette1', () => ({ pos: dip.clone().add(V(0, 0.1, 0)), rot: 0 }), 0.4),
      moveSeg('pipette1', () => ({ pos: home.clone().add(V(0, 0.1, 0)), rot: 0 }), 0.5),
      moveSeg('pipette1', () => ({ pos: home.clone(), rot: 0 }), 0.4),
      releaseSeg(),
      awaySeg(),
      doneSeg(`Pipette filled to the line: ${PIPETTE_CAPACITY_ML} cm³ of ${flaskSolutionName.value}.`),
    )
    emit('action', { objectKey: 'pipette1', action: 'measure', value: String(PIPETTE_CAPACITY_ML), unit: 'ml', label: 'Pipette' })
    return
  }
  measureSliderOpen.value = true
  measureSliderValue.value = Math.min(PIPETTE_CAPACITY_ML, pipetteFilledMl.value || PIPETTE_CAPACITY_ML)
}
function confirmPipetteFill() {
  pipetteFilledMl.value = Math.round(measureSliderValue.value * 10) / 10
  measureSliderOpen.value = false
  emit('action', { objectKey: 'pipette1', action: 'measure', value: String(pipetteFilledMl.value), unit: 'ml', label: 'Pipette' })
}
/** The flask holds the purple solution with no detergent in it yet: ready to titrate. */
const flaskReadyToTitrate = computed(() => isGuided.value && flaskNaohMl.value > 0 && titrantInFlask.value === 0)
function beginPourToFlask() {
  if (props.readOnly || !isPlaced('flask1')) return
  if (flaskReadyToTitrate.value) {
    // Poured ahead of the step: the flask already has its 25 cm³, so this step is done
    flash(`The flask already holds ${flaskNaohMl.value} cm³ of ${flaskStuff}. Next, ${isIndicator.value && !indicatorAdded.value ? 'add the indicator' : 'titrate'}.`)
    emit('action', { objectKey: 'flask1', action: 'pour', value: String(flaskNaohMl.value) })
    return
  }
  if (pipetteFilledMl.value <= 0) return
  if (isGuided.value && totalFlaskVolume.value > 0) { flashWarning('The flask is not empty. Wash it with distilled water first to start a new trial.'); return }
  if (isGuided.value) {
    // The whole 25 cm³ is run in by the hand (no amount to choose)
    pourAmount.value = pipetteFilledMl.value
    const amount = pipetteFilledMl.value
    vis.pipetteMl = amount
    vis.flaskMl = 0
    vis.flaskColor = ANALYTE_COLOR.clone()
    const rot = -0.35
    const tipAt = V(BURETTE_X + 0.012, STAND_BASE_TOP + 0.006 + FLASK.hc + 0.02, 0)
    const inNeck = originFor(V(0, PIPETTE.tipY, 0), tipAt, rot)
    const home = PIPETTE_POS.clone()
    queue(
      handToSeg(() => gripWorld('pipette1'), 0.5),
      grabSeg('pipette1'),
      moveSeg('pipette1', () => ({ pos: home.clone().add(V(0, 0.16, 0)), rot: 0 }), 0.5),
      moveSeg('pipette1', () => ({ pos: inNeck.clone().add(V(0, 0.1, 0.06)), rot }), 0.7),
      moveSeg('pipette1', () => ({ pos: inNeck.clone(), rot }), 0.5),
      { dur: 1.6, tick: (u) => { vis.pipetteMl = amount * (1 - u); vis.flaskMl = amount * u } },
      moveSeg('pipette1', () => ({ pos: inNeck.clone().add(V(0, 0.1, 0.06)), rot }), 0.5),
      moveSeg('pipette1', () => ({ pos: home.clone().add(V(0, 0.16, 0)), rot: 0 }), 0.7),
      moveSeg('pipette1', () => ({ pos: home.clone(), rot: 0 }), 0.4),
      releaseSeg(),
      awaySeg(),
      doneSeg(`${amount} cm³ of ${flaskStuff} is in the conical flask.`),
    )
    confirmPour()
    return
  }
  pourArmed.value = true
  pourAmount.value = pourMax.value
}
function confirmPour() {
  const amount = Math.round(pourAmount.value * 10) / 10
  pipetteFilledMl.value = Math.max(0, Math.round((pipetteFilledMl.value - amount) * 10) / 10)
  if (isGuided.value && flaskNaohMl.value <= 0) {
    newDropsAtClose()
    flaskTitrantStart.value = dispensedMl.value
    nearAnnounced = goneAnnounced = endpointRecorded = false
  }
  flaskNaohMl.value = Math.round((flaskNaohMl.value + amount) * 10) / 10
  pourArmed.value = false
  emit('action', { objectKey: 'flask1', action: 'pour', value: String(amount) })
}

// --- Scene (metres, bench top y = 0) -------------------------------------------------------------------
const BURETTE_X = 0
const GRAD_TOP_Y = 0.7
const GRAD_SPAN = 0.4
const TAP_Y = 0.25
const TIP_Y = 0.2
const TUBE_R = 0.0065
const FLASK = { rb: 0.042, rn: 0.013, hc: 0.1, neckH: 0.035 }
const PIPETTE_POS = new THREE.Vector3(0.24, 0, 0.02)
const PIPETTE = { tipY: 0.03, markY: 0.4, topY: 0.46, bulbY: 0.2 }
const INDICATOR_POS = new THREE.Vector3(0.12, 0, 0.1)

const groups: Record<string, THREE.Group> = {}
const STAND_BASE_TOP_C = 0.022
const BEAKER_POS = new THREE.Vector3(0.38, 0, 0.05)
const FUNNEL_BENCH_POS = new THREE.Vector3(0.48, 0, -0.03)
const FUNNEL_BURETTE_POS = new THREE.Vector3(BURETTE_X, GRAD_TOP_Y + 0.02, 0)
const FLASK_HOME = V(BURETTE_X, STAND_BASE_TOP_C, 0)
const FLASK_ASIDE = V(0.15, 0, 0.17)
const WASTE_HOME = V(-0.25, 0, 0.08)
const TAP_HAND_POS = V(BURETTE_X + 0.03, TAP_Y - 0.01, 0.016)
/** Where the hand grips each thing it carries, in the thing's own coordinates */
const GRIPS: Record<string, THREE.Vector3> = {
  flask1: V(0, 0.07, 0.03), waste: V(0, 0.03, 0.036), funnel1: V(0, 0.062, 0.02), pipette1: V(0, 0.3, 0.008), wash: V(0, 0.035, 0.03),
}
/** Height of each container's mouth above its base (where the liquid comes out when tipped) */
const MOUTHS: Record<string, number> = { flask1: 0.006 + 0.135 + 0.002, wash: 0.12, waste: 0.06 }
/** Height of the liquid in the waste beaker */
const wasteLevel = () => (wasteMl / 209) * 0.065
const gripFor = (key: string) => GRIPS[key] ?? V(0, 0.032, 0.028)
function gripWorld(key: string) {
  groups[key].updateMatrixWorld()
  return groups[key].localToWorld(gripFor(key).clone())
}
function homeOf(key: string): { pos: THREE.Vector3; rot: number } {
  if (key === 'flask1') return { pos: FLASK_HOME.clone(), rot: 0 }
  if (key === 'waste') return { pos: WASTE_HOME.clone(), rot: 0 }
  if (key === 'funnel1') return { pos: (funnelInBurette.value ? FUNNEL_BURETTE_POS : FUNNEL_BENCH_POS).clone(), rot: 0 }
  return { pos: (groups[key].userData.home as THREE.Vector3).clone(), rot: 0 }
}
function moveSeg(key: string, to: () => { pos: THREE.Vector3; rot: number }, dur: number): Seg {
  let fromP = new THREE.Vector3(), fromR = 0, toP = new THREE.Vector3(), toR = 0
  return {
    dur,
    start: () => { const g = groups[key]; fromP = g.position.clone(); fromR = g.rotation.z; const t = to(); toP = t.pos; toR = t.rot },
    tick: (u) => { const g = groups[key]; g.position.lerpVectors(fromP, toP, u); g.rotation.z = fromR + (toR - fromR) * u },
  }
}
/** Lift, out to the front of the stand, across, then in to the end pose (lowered straight down onto the bench). */
function pathTo(key: string, end: () => { pos: THREE.Vector3; rot: number }): Seg[] {
  const g = () => groups[key]
  return [
    moveSeg(key, () => ({ pos: g().position.clone().add(V(0, LIFT, 0)), rot: g().rotation.z }), 0.35),
    moveSeg(key, () => { const p = g().position.clone(); p.z = FRONT_Z; return { pos: p, rot: g().rotation.z } }, 0.4),
    moveSeg(key, () => { const e = end(); const p = g().position.clone(); p.x = e.pos.x; p.y = Math.max(p.y, e.pos.y + LIFT); return { pos: p, rot: e.rot } }, 0.6),
    moveSeg(key, () => { const e = end(); return { pos: e.pos.clone().add(V(0, LIFT, 0)), rot: e.rot } }, 0.45),
    moveSeg(key, end, 0.35),
  ]
}
function handToSeg(getPos: () => THREE.Vector3, dur: number): Seg {
  let from = new THREE.Vector3()
  return {
    dur,
    start: () => {
      handHolding = null
      if (!hand.visible) { hand.position.copy(getPos()).add(HAND_ENTRY); hand.rotation.set(0, 0, 0); hand.visible = true }
      from = hand.position.clone()
    },
    tick: (u) => { hand.position.lerpVectors(from, getPos(), u); hand.rotation.z *= 1 - u },
  }
}
function grabSeg(key: string): Seg { return { dur: 0.15, start: () => { handHolding = { key, grip: gripFor(key) }; controlled.add(key) } } }
function releaseSeg(): Seg { return { dur: 0.12, start: () => { handHolding = null } } }
function awaySeg(): Seg {
  let from = new THREE.Vector3()
  return { dur: 0.4, start: () => { handHolding = null; from = hand.position.clone() }, tick: (u) => hand.position.lerpVectors(from, from.clone().add(HAND_ENTRY), u), end: () => { hand.visible = false } }
}
function doneSeg(msg?: string): Seg {
  return {
    dur: 0,
    start: () => {
      controlled.clear()
      for (const k of Object.keys(vis) as (keyof typeof vis)[]) delete vis[k]
      if (msg && !props.readOnly) flash(msg)
    },
  }
}
/** Pick a thing up, carry it round the front and set it down at the end pose. */
function carry(key: string, end: () => { pos: THREE.Vector3; rot: number }): Seg[] {
  return [handToSeg(() => gripWorld(key), 0.5), grabSeg(key), ...pathTo(key, end), releaseSeg()]
}
/**
 * Pick a container up, carry it to the target, tip it so it pours (liquid runs from its mouth down to
 * surfaceY), stand it up again and put it back where it came from.
 */
function pourFrom(key: string, o: { target: () => THREE.Vector3; surfaceY: () => number; color: THREE.Color; tilt: number; dur: number; from?: number; held?: boolean; onPour: (u: number) => void }): Seg[] {
  const mouth = V(0, MOUTHS[key] ?? 0.084, 0)
  const side = () => (o.target().x >= homeOf(key).pos.x ? 1 : -1)
  const pose = (theta: number) => { const rot = -side() * theta; return { pos: originFor(mouth, o.target(), rot), rot } }
  const tiltFrom = o.from ?? 0.45
  return [
    ...(o.held ? [] : [handToSeg(() => gripWorld(key), 0.5), grabSeg(key)]),
    ...pathTo(key, () => pose(tiltFrom)).slice(0, 4),
    moveSeg(key, () => pose(tiltFrom), 0.35),
    moveSeg(key, () => pose(o.tilt), 0.5),
    {
      dur: o.dur,
      tick: (u) => {
        const m = o.target()
        pourStreams.push({ x: m.x, z: m.z, top: m.y, bottom: o.surfaceY(), color: o.color })
        o.onPour(u)
      },
    },
    moveSeg(key, () => pose(tiltFrom), 0.4),
    ...pathTo(key, () => homeOf(key)),
    releaseSeg(),
  ]
}
function camTop(): Seg { return { dur: 0.9, start: () => room.value?.flyTo(V(0.1, 0.95, 0.85), V(BURETTE_X, 0.72, 0)) } }
function camBench(): Seg { return { dur: 0.9, start: () => goToView('bench') } }

let beakerLiquid: THREE.Mesh
let guideTag: THREE.Sprite
let pourStream: THREE.Mesh
let wasteLiquid: THREE.Mesh
const wasteLiquidMat = new THREE.MeshStandardMaterial({ color: 0xc4b5fd, transparent: true, opacity: 0.8, roughness: 0.1, depthWrite: false })
/** What has been poured into the waste beaker (shown only; capped at what the beaker holds) */
let wasteMl = 0
const WASTE_CAP_ML = 200
function addToWaste(ml: number, color: THREE.Color) {
  if (ml <= 0) return
  const before = wasteMl
  wasteMl = Math.min(WASTE_CAP_ML, wasteMl + ml)
  // the colours mix in proportion to the amounts
  const w = (wasteMl - before) / Math.max(1, wasteMl)
  if (before <= 0) wasteLiquidMat.color.copy(color)
  else wasteLiquidMat.color.lerp(color, w)
}
const pourStreamMat = new THREE.MeshStandardMaterial({ color: 0xbfdbfe, transparent: true, opacity: 0.92, roughness: 0.05, depthWrite: false })
let guideFor: string | null = null
let guideTopY = 0
let guideT = 0
let tileGroup: THREE.Group | null = null
let stand: THREE.Group
let buretteLiquid: THREE.Mesh
let tapHandle: THREE.Mesh
let flaskBody: THREE.Group
let flaskLiquid: THREE.Mesh
// Liquid with a wet, glossy surface (clear coat) that catches the room's light like real solution
const flaskLiquidMat = new THREE.MeshPhysicalMaterial({
  color: ZONE_COLOR.colourless.color, transparent: true, opacity: ZONE_COLOR.colourless.opacity, roughness: 0.04,
  clearcoat: 1, clearcoatRoughness: 0.03, ior: 1.33, specularIntensity: 0.9, depthWrite: false, side: THREE.DoubleSide,
})
/** Inside the flask liquid: turns while the flask is swirled, carrying the ripples and colour plumes round. */
let liquidSpin: THREE.Group
/** The flask and its white tile stand on the retort stand's base plate, as in a real titration. */
const STAND_BASE_TOP = 0.022
let pipetteStemLiquid: THREE.Mesh
let pipetteRack: THREE.Mesh
let pipetteBulbLiquid: THREE.Mesh
let builtLiquidH = -1
let builtVortex = 0
let singleDrop = 1

// --- Drops from the burette tip: each one swells on the tip, lets go, falls and lands with a ripple ---
/** A real burette drop (about 0.05 ml) is roughly 4.6 mm across. */
const DROP_R = 0.0023
const dropMat = new THREE.MeshPhysicalMaterial({
  color: 0xbfdbfe, transparent: true, opacity: 0.8, roughness: 0.02, clearcoat: 1, clearcoatRoughness: 0.05,
  ior: 1.33, specularIntensity: 1, depthWrite: false,
})
const rippleMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0, depthWrite: false, side: THREE.DoubleSide })
let hangDrop: THREE.Mesh
/** Size of the drop forming on the tip, 0..1 (it lets go at 1). */
let hangGrow = 0
/** Drops asked for with "Add Drop" that have not yet left the tip. */
let dropsWanted = 0
let dropClock = 0
let lastDropSound = -1
const falling: { m: THREE.Mesh; y: number; v: number }[] = []
const fallPool: THREE.Mesh[] = []
const ripples: { m: THREE.Mesh; t: number }[] = []
const plumes: { m: THREE.Mesh; mat: THREE.MeshStandardMaterial; t: number; life: number; peak: number; x: number; z: number }[] = []

/** A hanging drop: round at the bottom, drawn to a neck where it clings to the tip (top). */
function teardropGeometry() {
  const pts: THREE.Vector2[] = []
  for (let i = 0; i <= 24; i++) {
    const t = Math.PI * (1 - i / 24)
    pts.push(new THREE.Vector2(Math.sin(t) * Math.pow(Math.sin(t / 2), 0.9), Math.cos(t)))
  }
  return new THREE.LatheGeometry(pts, 24)
}

const readingToY = (ml: number) => GRAD_TOP_Y - (ml / buretteCapacityMl.value) * GRAD_SPAN

function glassMat(opacity = 0.22) {
  return new THREE.MeshStandardMaterial({ color: 0xf0f8ff, metalness: 0, roughness: 0.04, transparent: true, opacity, depthWrite: false, side: THREE.DoubleSide })
}

function buildBurette(): THREE.Group {
  const g = new THREE.Group()
  const tubeH = GRAD_TOP_Y + 0.04 - TAP_Y
  const tube = new THREE.Mesh(new THREE.CylinderGeometry(TUBE_R, TUBE_R, tubeH, 24, 1, true), glassMat(0.25))
  tube.position.set(BURETTE_X, TAP_Y + tubeH / 2, 0)
  const titrantColor = new THREE.Color(mergedProps('burette1').color || '#7dd3fc')
  buretteLiquid = new THREE.Mesh(new THREE.CylinderGeometry(TUBE_R * 0.86, TUBE_R * 0.86, 1, 20), new THREE.MeshStandardMaterial({ color: titrantColor, transparent: true, opacity: 0.92, roughness: 0.1, depthWrite: false }))

  // Graduations printed on the front of the tube: 0 at the top, increasing downwards
  const cap = buretteCapacityMl.value
  // A number at every millilitre (bold every 5 ml) and 0.1 ml ticks, on an orange strip
  const SCALE_W = 0.036
  const scaleH = GRAD_SPAN + 0.02
  const texH = 4096
  const texW = Math.round((texH * SCALE_W) / scaleH)
  const scale = new THREE.Mesh(
    new THREE.PlaneGeometry(SCALE_W, scaleH),
    new THREE.MeshBasicMaterial({
      transparent: true, depthWrite: false, toneMapped: false,
      map: canvasTexture(texW, texH, (ctx, w, h) => {
        ctx.clearRect(0, 0, w, h)
        ctx.fillStyle = 'rgba(249,115,22,0.92)' // solid orange strip: the scale stands out from the glass and the wall
        ctx.fillRect(0, 0, w, h)
        const top = h * (0.01 / scaleH)
        const pxPerMl = (h * (GRAD_SPAN / scaleH)) / cap
        ctx.fillStyle = '#0f172a'
        ctx.textBaseline = 'middle'
        ctx.textAlign = 'right'
        for (let t = 0; t <= cap * 10; t++) {
          const y = top + (t / 10) * pxPerMl
          const ml = t % 10 === 0, half = t % 5 === 0, five = t % 50 === 0
          const len = w * (five ? 0.5 : ml ? 0.4 : half ? 0.26 : 0.16)
          const thick = Math.max(1.5, pxPerMl * (five ? 0.06 : ml ? 0.045 : 0.022))
          ctx.fillRect(0, y - thick / 2, len, thick)
          if (ml) {
            ctx.font = `${five ? 900 : 700} ${Math.round(pxPerMl * (five ? 0.62 : 0.46))}px Arial, sans-serif`
            ctx.fillText(String(t / 10), w - w * 0.05, y)
          }
        }
      }),
    }),
  )
  // Beside the tube, not across it, so the liquid inside is always in view
  scale.position.set(BURETTE_X + TUBE_R + 0.0012 + SCALE_W / 2, GRAD_TOP_Y - GRAD_SPAN / 2, 0.0006)
  // Screen-size ml numbers beside the scale every 5 ml, legible from any distance
  let last10: THREE.Sprite | undefined
  for (let ml = 0; ml <= cap; ml += 5) {
    const label = makeScreenLabel(String(ml), 13, ml % 10 === 0 ? undefined : last10)
    label.center.set(0, 0.5)
    label.position.set(BURETTE_X + TUBE_R + 0.0012 + SCALE_W + 0.003, GRAD_TOP_Y - (ml / cap) * GRAD_SPAN, 0.001)
    g.add(label)
    if (ml % 10 === 0) last10 = label
  }

  // Stopcock and tip
  const tapBody = new THREE.Mesh(new THREE.CylinderGeometry(0.005, 0.005, 0.024, 16), glassMat(0.5))
  tapBody.rotation.z = Math.PI / 2
  tapBody.position.set(BURETTE_X, TAP_Y - 0.008, 0)
  tapHandle = new THREE.Mesh(new RoundedBoxGeometry(0.004, 0.022, 0.006, 1, 0.0015), new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.4 }))
  tapHandle.position.set(BURETTE_X + 0.015, TAP_Y - 0.008, 0)
  const tip = new THREE.Mesh(new THREE.CylinderGeometry(0.0035, 0.0012, TAP_Y - 0.016 - TIP_Y, 12, 1, true), glassMat(0.4))
  tip.position.set(BURETTE_X, (TAP_Y - 0.016 + TIP_Y) / 2, 0)

  g.add(tube, buretteLiquid, scale, tapBody, tapHandle, tip, grabZone(TIP_Y, GRAD_TOP_Y + 0.04, 0.02))
  return g
}

/** Invisible, raycastable cylinder - thin glassware is otherwise too hard to click. */
function grabZone(y0: number, y1: number, r: number) {
  const z = new THREE.Mesh(new THREE.CylinderGeometry(r, r, y1 - y0, 10), new THREE.MeshBasicMaterial({ visible: false }))
  z.position.y = (y0 + y1) / 2
  return z
}

function flaskProfile(inset = 0): THREE.Vector2[] {
  const { rb, rn, hc, neckH } = FLASK
  return [
    new THREE.Vector2(0, 0.001),
    new THREE.Vector2(rb - 0.004 - inset, 0.001),
    new THREE.Vector2(rb - inset, 0.006),
    new THREE.Vector2(rn - inset, hc),
    new THREE.Vector2(rn - inset, hc + neckH),
    new THREE.Vector2(rn + 0.002 - inset, hc + neckH + 0.002),
  ]
}

/** Liquid height in a truncated cone for a volume in ml (bisection on the frustum formula). */
function flaskLiquidHeight(ml: number): number {
  const { rb, rn, hc } = FLASK
  const r = (h: number) => rb - (rb - rn) * (h / hc)
  const vol = (h: number) => (Math.PI * h / 3) * (rb * rb + rb * r(h) + r(h) * r(h)) * 1e6
  let lo = 0, hi = hc
  for (let i = 0; i < 30; i++) { const mid = (lo + hi) / 2; if (vol(mid) < ml) lo = mid; else hi = mid }
  return lo
}

function liquidTopRadius(h: number) {
  const { rb, rn, hc } = FLASK
  return rb - (rb - rn) * (h / hc) - 0.0015
}

/** Liquid h deep: the surface creeps up the glass (meniscus) and dips in the middle by vortex while swirled. */
function rebuildFlaskLiquid(h: number, vortex = 0) {
  if (Math.abs(h - builtLiquidH) < 0.0004 && Math.abs(vortex - builtVortex) < 0.0002) return
  builtLiquidH = h
  builtVortex = vortex
  flaskLiquid.visible = h > 0.0008
  if (!flaskLiquid.visible) return
  const { rb } = FLASK
  const rTop = liquidTopRadius(h)
  const lip = Math.min(0.0011, h * 0.3)
  const flat = Math.max(0, rTop - 0.003)
  const pts = [new THREE.Vector2(0, 0.0015), new THREE.Vector2(rb - 0.0055, 0.0015), new THREE.Vector2(rTop, h + lip), new THREE.Vector2(rTop - 0.0009, h + lip * 0.35)]
  // The open surface, from the meniscus in to the middle; a swirled flask's surface sinks towards the centre
  const vx = Math.min(vortex, h * 0.45)
  for (let k = 0; k <= 8; k++) {
    const r = flat * (1 - k / 8)
    const f = flat > 0 ? r / flat : 0
    pts.push(new THREE.Vector2(r, h - vx * (1 - f * f) + vx * 0.25))
  }
  flaskLiquid.geometry.dispose()
  flaskLiquid.geometry = new THREE.LatheGeometry(pts, 48)
}

function buildFlask(): THREE.Group {
  const g = new THREE.Group()
  const tile = new THREE.Mesh(new RoundedBoxGeometry(0.15, 0.006, 0.15, 2, 0.002), new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.25 }))
  tile.position.y = 0.003
  tile.receiveShadow = true
  flaskBody = new THREE.Group()
  flaskBody.position.y = 0.006
  // Light blue tinted glass with darker rims at the mouth and base, so the flask is easy to see on
  // the white tile while the liquid inside still shows through
  const glass = new THREE.Mesh(new THREE.LatheGeometry(flaskProfile(), 48), new THREE.MeshStandardMaterial({
    color: 0x7dd3fc, metalness: 0, roughness: 0.05, transparent: true, opacity: 0.32, depthWrite: false, side: THREE.DoubleSide,
  }))
  const rimMat = new THREE.MeshStandardMaterial({ color: 0x0369a1, roughness: 0.3, transparent: true, opacity: 0.85 })
  const mouthRim = new THREE.Mesh(new THREE.TorusGeometry(FLASK.rn + 0.002, 0.0012, 8, 40), rimMat)
  mouthRim.rotation.x = Math.PI / 2
  mouthRim.position.y = FLASK.hc + FLASK.neckH + 0.002
  const baseRim = new THREE.Mesh(new THREE.TorusGeometry(FLASK.rb - 0.002, 0.0012, 8, 48), rimMat)
  baseRim.rotation.x = Math.PI / 2
  baseRim.position.y = 0.004
  flaskLiquid = new THREE.Mesh(new THREE.BufferGeometry(), flaskLiquidMat)
  flaskLiquid.visible = false
  liquidSpin = new THREE.Group()
  flaskBody.add(glass, mouthRim, baseRim, flaskLiquid, liquidSpin)
  if (hasObject('tile1')) {
    // The tile is its own piece of apparatus, placed before the flask
    tileGroup = new THREE.Group()
    tileGroup.add(tile)
    tileGroup.position.set(BURETTE_X, STAND_BASE_TOP, 0)
    g.add(flaskBody)
  } else {
    g.add(tile, flaskBody)
  }
  g.position.set(BURETTE_X, STAND_BASE_TOP, 0)
  return g
}

function buildBeaker(): THREE.Group {
  const g = new THREE.Group()
  const r = 0.032, h = 0.075
  const glass = new THREE.Mesh(new THREE.CylinderGeometry(r, r, h, 32, 1, true), new THREE.MeshStandardMaterial({ color: 0x7dd3fc, roughness: 0.05, transparent: true, opacity: 0.3, depthWrite: false, side: THREE.DoubleSide }))
  glass.position.y = h / 2
  const base = new THREE.Mesh(new THREE.CircleGeometry(r, 32), glass.material)
  base.rotation.x = -Math.PI / 2
  base.position.y = 0.001
  const rim = new THREE.Mesh(new THREE.TorusGeometry(r, 0.0012, 8, 40), new THREE.MeshStandardMaterial({ color: 0x0369a1, transparent: true, opacity: 0.85 }))
  rim.rotation.x = Math.PI / 2
  rim.position.y = h
  beakerLiquid = new THREE.Mesh(new THREE.CylinderGeometry(r - 0.002, r - 0.002, 1, 32), new THREE.MeshStandardMaterial({ color: ANALYTE_COLOR, transparent: true, opacity: 0.85, roughness: 0.1, depthWrite: false }))
  beakerLiquid.visible = false
  g.add(glass, base, rim, beakerLiquid, grabZone(0, h, r + 0.004))
  g.position.copy(BEAKER_POS)
  return g
}

/** Filter funnel; the group's origin is the tip of the stem. On the bench it sits in a wooden block. */
let funnelBlock: THREE.Mesh
function buildFunnel(): THREE.Group {
  const g = new THREE.Group()
  const mat = new THREE.MeshStandardMaterial({ color: 0x7dd3fc, roughness: 0.05, transparent: true, opacity: 0.45, depthWrite: false, side: THREE.DoubleSide })
  const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.004, 0.003, 0.05, 12, 1, true), mat)
  stem.position.y = 0.025
  const cone = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.004, 0.035, 32, 1, true), mat)
  cone.position.y = 0.05 + 0.0175
  const rim = new THREE.Mesh(new THREE.TorusGeometry(0.03, 0.0012, 8, 40), new THREE.MeshStandardMaterial({ color: 0x0369a1, transparent: true, opacity: 0.85 }))
  rim.rotation.x = Math.PI / 2
  rim.position.y = 0.085
  funnelBlock = new THREE.Mesh(new RoundedBoxGeometry(0.05, 0.02, 0.05, 2, 0.003), new THREE.MeshStandardMaterial({ color: 0x8a5a36, roughness: 0.7 }))
  funnelBlock.position.y = 0.01
  g.add(stem, cone, rim, grabZone(0, 0.09, 0.03))
  funnelBlock.position.copy(FUNNEL_BENCH_POS).add(V(0, 0.01, 0)) // the block stays on the bench
  return g
}

/** An amber "Click here" pointer that bobs above whatever the current step needs. */
function makeGuideTag(): THREE.Sprite {
  const c = document.createElement('canvas')
  c.width = 360; c.height = 110
  const x = c.getContext('2d')!
  x.fillStyle = '#f59e0b'
  x.beginPath(); x.roundRect(4, 4, 352, 70, 24); x.fill()
  x.beginPath(); x.moveTo(150, 72); x.lineTo(210, 72); x.lineTo(180, 106); x.closePath(); x.fill()
  x.fillStyle = '#ffffff'; x.font = '800 42px Arial, sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'
  x.fillText('Click here', 180, 40)
  const tex = new THREE.CanvasTexture(c)
  tex.colorSpace = THREE.SRGBColorSpace
  const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, sizeAttenuation: false, depthTest: false, depthWrite: false, transparent: true, toneMapped: false }))
  sp.center.set(0.5, 0)
  sp.scale.set(0.09, 0.0275, 1)
  sp.renderOrder = 20
  sp.raycast = () => {}
  sp.visible = false
  return sp
}

/** A labelled reagent bottle with its liquid showing; a name tag floats above it. */
function buildBottle(name: string, liquid: THREE.ColorRepresentation, pos: THREE.Vector3, washBottle = false, tagLift = 0): THREE.Group {
  const g = new THREE.Group()
  const r = washBottle ? 0.022 : 0.02, h = washBottle ? 0.09 : 0.07
  const body = new THREE.Mesh(new THREE.CylinderGeometry(r, r, h, 28), new THREE.MeshStandardMaterial({
    color: washBottle ? 0xf8fafc : 0xe0f2fe, roughness: washBottle ? 0.5 : 0.05, transparent: true, opacity: washBottle ? 0.9 : 0.35, depthWrite: false,
  }))
  body.position.y = h / 2
  const liq = new THREE.Mesh(new THREE.CylinderGeometry(r - 0.002, r - 0.002, h * 0.7, 28), new THREE.MeshStandardMaterial({ color: liquid, transparent: true, opacity: 0.85, roughness: 0.1 }))
  liq.position.y = h * 0.35 + 0.001
  liq.visible = !washBottle
  const label = new THREE.Mesh(new THREE.CylinderGeometry(r + 0.0004, r + 0.0004, h * 0.35, 28, 1, true), new THREE.MeshStandardMaterial({
    roughness: 0.7,
    map: canvasTexture(256, 64, (ctx, w, hh) => {
      ctx.fillStyle = '#f8fafc'; ctx.fillRect(0, 0, w, hh)
      ctx.fillStyle = '#111827'; ctx.font = 'bold 22px sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'
      ctx.fillText(name, w / 4, hh / 2)
    }),
  }))
  label.position.y = h * 0.5
  const cap = washBottle
    ? new THREE.Mesh(new THREE.CylinderGeometry(0.0015, 0.004, 0.04, 10), new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.5 }))
    : new THREE.Mesh(new THREE.CylinderGeometry(0.01, 0.011, 0.014, 16), new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.5 }))
  cap.position.y = h + (washBottle ? 0.02 : 0.007)
  if (washBottle) cap.rotation.z = -0.5
  const tag = makeScreenLabel(name, 12)
  tag.center.set(0.5, 0)
  tag.position.y = h + 0.035 + tagLift
  body.castShadow = true
  g.add(body, liq, label, cap, tag, grabZone(0, h + 0.02, r + 0.006))
  g.position.copy(pos)
  return g
}

function buildPipette(): THREE.Group {
  const g = new THREE.Group()
  const { tipY, markY, topY, bulbY } = PIPETTE
  const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.003, 0.003, topY - tipY, 12, 1, true), glassMat(0.45))
  stem.position.y = (topY + tipY) / 2
  const bulb = new THREE.Mesh(new THREE.SphereGeometry(0.012, 24, 16), glassMat(0.35))
  bulb.scale.y = 2.4
  bulb.position.y = bulbY
  const mark = new THREE.Mesh(new THREE.TorusGeometry(0.0032, 0.0004, 6, 20), new THREE.MeshBasicMaterial({ color: 0x0f172a }))
  mark.rotation.x = Math.PI / 2
  mark.position.y = markY
  const filler = new THREE.Mesh(new THREE.SphereGeometry(0.014, 20, 14), new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.55 }))
  filler.scale.y = 1.3
  filler.position.y = topY + 0.012
  const liquidMat = new THREE.MeshStandardMaterial({ color: isGuided.value ? ANALYTE_COLOR : 0xfbcfe8, transparent: true, opacity: 0.6, roughness: 0.1, depthWrite: false })
  pipetteStemLiquid = new THREE.Mesh(new THREE.CylinderGeometry(0.0024, 0.0024, 1, 10), liquidMat)
  pipetteBulbLiquid = new THREE.Mesh(new THREE.SphereGeometry(0.0105, 20, 14), liquidMat)
  pipetteBulbLiquid.scale.y = 2.4
  pipetteBulbLiquid.position.y = bulbY
  const rack = new THREE.Mesh(new RoundedBoxGeometry(0.05, 0.02, 0.04, 2, 0.003), new THREE.MeshStandardMaterial({ color: 0x8a5a36, roughness: 0.7 }))
  rack.position.y = 0.01
  rack.castShadow = filler.castShadow = true
  g.add(stem, bulb, mark, filler, pipetteStemLiquid, pipetteBulbLiquid, grabZone(tipY, topY + 0.03, 0.018))
  g.position.copy(PIPETTE_POS)
  // The rack stays on the bench when the pipette is lifted out of it
  pipetteRack = rack
  rack.position.copy(PIPETTE_POS).add(V(0, 0.01, 0))
  return g
}

function buildIndicator(): THREE.Group {
  const g = new THREE.Group()
  const bottle = new THREE.Mesh(new THREE.CylinderGeometry(0.014, 0.014, 0.05, 24), new THREE.MeshStandardMaterial({ color: 0x7c3f12, transparent: true, opacity: 0.85, roughness: 0.15 }))
  bottle.position.y = 0.025
  const label = new THREE.Mesh(new THREE.CylinderGeometry(0.0142, 0.0142, 0.022, 24, 1, true), new THREE.MeshStandardMaterial({
    roughness: 0.7,
    map: canvasTexture(256, 64, (ctx, w, h) => {
      ctx.fillStyle = '#f8fafc'; ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#111827'; ctx.font = 'bold 20px sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'
      ctx.fillText(IND.label, w / 4, h / 2)
    }),
  }))
  label.position.y = 0.025
  const capM = new THREE.Mesh(new THREE.CylinderGeometry(0.008, 0.009, 0.012, 16), new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.5 }))
  capM.position.y = 0.056
  const teat = new THREE.Mesh(new THREE.SphereGeometry(0.007, 16, 12), new THREE.MeshStandardMaterial({ color: 0x1f2937, roughness: 0.6 }))
  teat.scale.y = 1.4
  teat.position.y = 0.068
  bottle.castShadow = teat.castShadow = true
  g.add(bottle, label, capM, teat)
  g.position.copy(INDICATOR_POS)
  return g
}

function buildScene(scene: THREE.Scene) {
  stand = buildRetortStand({ pivot: new THREE.Vector3(BURETTE_X, 0.58, 0), rodX: -0.14, armZ: -0.05, armEnd: 0.02 })
  scene.add(stand)
  groups.burette1 = buildBurette()
  groups.flask1 = buildFlask()
  groups.pipette1 = buildPipette()
  groups.indicator = buildIndicator()
  if (hasObject('beaker1')) groups.beaker1 = buildBeaker()
  if (hasObject('funnel1')) groups.funnel1 = buildFunnel()
  if (isGuided.value) {
    const bottleColors = ['#38bdf8', '#4ade80', '#facc15']
    solutionOptions.value.forEach((sol, i) => { groups[`bottle_${sol.key}`] = buildBottle(sol.label, sol.color || bottleColors[i % 3], new THREE.Vector3(-0.41 + i * 0.085, 0, -0.12), false, (i % 2) * 0.03) })
    groups[analyteBottleKey] = buildBottle(String(FLASK_P.bottle_label || 'KMnO4'), ANALYTE_COLOR, new THREE.Vector3(-0.41 + solutionOptions.value.length * 0.085, 0, -0.12), false, (solutionOptions.value.length % 2) * 0.03)
    groups.wash = buildBottle('Distilled water', 0xe0f2fe, new THREE.Vector3(0.31, 0, -0.09), true)
  }
  if (tileGroup) scene.add(tileGroup)
  Object.values(groups).forEach(g => scene.add(g))
  guideTag = makeGuideTag()
  scene.add(guideTag)
  scene.add(pipetteRack)
  if (groups.funnel1) scene.add(funnelBlock)
  if (isGuided.value) {
    // A waste beaker on the bench: rinsings and old flask contents go into it
    const waste = new THREE.Group()
    const wr = 0.032, wh = 0.065
    const wGlass = new THREE.Mesh(new THREE.CylinderGeometry(wr, wr, wh, 28, 1, true), new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.1, transparent: true, opacity: 0.45, depthWrite: false, side: THREE.DoubleSide }))
    wGlass.position.y = wh / 2
    const wRim = new THREE.Mesh(new THREE.TorusGeometry(wr, 0.0012, 8, 36), new THREE.MeshStandardMaterial({ color: 0x475569 }))
    wRim.rotation.x = Math.PI / 2
    wRim.position.y = wh
    const wTag = makeScreenLabel('Waste', 11)
    wTag.center.set(0.5, 0)
    wTag.position.y = wh + 0.015
    wasteLiquid = new THREE.Mesh(new THREE.CylinderGeometry(wr - 0.002, wr - 0.002, 1, 28), wasteLiquidMat)
    wasteLiquid.visible = false
    waste.add(wGlass, wRim, wTag, wasteLiquid, grabZone(0, wh, wr + 0.004))
    waste.position.copy(WASTE_HOME)
    groups.waste = waste
    scene.add(waste)
  }
  for (const g of Object.values(groups)) g.userData.home = g.position.clone()
  hand = buildGlovedHand()
  scene.add(hand)
  pourStream = new THREE.Mesh(new THREE.CylinderGeometry(0.003, 0.0024, 1, 10), pourStreamMat)
  pourStream.visible = false
  scene.add(pourStream)
  hangDrop = new THREE.Mesh(teardropGeometry(), dropMat)
  hangDrop.visible = false
  scene.add(hangDrop)
}

/** The colour a drop makes where it lands, and how long that patch lasts before it mixes in. */
function plumeLook(): { color: THREE.Color; life: number; peak: number } | null {
  if (flaskNaohMl.value <= 0) return null
  if (isIndicator.value) {
    if (!indicatorAdded.value || purpleLeft.value <= 0) return null
    // Far from the end the patch goes at once; near it, it lingers and needs a swirl
    return { color: new THREE.Color(IND.end_color), life: dropsOnly.value ? 3.2 : 0.45 + 1.6 * (1 - purpleLeft.value) ** 3, peak: 0.85 }
  }
  if (isGuided.value) {
    if (purpleLeft.value <= 0) return null
    return { color: new THREE.Color(0xfdf4ff), life: 0.45 + 2.4 * (1 - purpleLeft.value) ** 3, peak: 0.6 }
  }
  if (!indicatorAdded.value) return null
  const p = deficitPct.value
  if (p <= 0.01) return null
  return { color: new THREE.Color(ZONE_COLOR.endpoint.color), life: p > 0.05 ? 0.6 : 2.2, peak: 0.7 }
}

function landDrop() {
  const h = builtLiquidH
  if (!flaskLiquid.visible || h <= 0.001) return
  // Two rings spreading out over the surface
  for (const delay of [0, 0.13]) {
    const m = new THREE.Mesh(new THREE.RingGeometry(0.82, 1, 40), rippleMat.clone())
    m.rotation.x = -Math.PI / 2
    m.renderOrder = 4
    liquidSpin.add(m)
    ripples.push({ m, t: -delay })
  }
  const look = plumeLook()
  if (look && h > 0.003) {
    const mat = new THREE.MeshStandardMaterial({ color: look.color, transparent: true, opacity: 0, roughness: 0.4, depthWrite: false })
    const m = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 12), mat)
    m.renderOrder = 3
    liquidSpin.add(m)
    const a = Math.random() * Math.PI * 2, d = Math.random() * 0.002
    plumes.push({ m, mat, t: 0, life: look.life, peak: look.peak, x: Math.cos(a) * d, z: Math.sin(a) * d })
  }
  if (isGuided.value && dropClock - lastDropSound > 0.12) { lastDropSound = dropClock; dropSound() }
}

function stepDrops(dt: number) {
  dropClock += dt
  const titrant = (buretteLiquid.material as THREE.MeshStandardMaterial).color
  dropMat.color.copy(titrant).lerp(new THREE.Color(0xffffff), 0.15)
  const canDrip = groups.burette1.visible && buretteLiquid.visible && !vis.tapOpen
  // Drops a second: a slightly open tap drips slowly, a fully open one fast, but always as drops
  const perSec = tapRate.value > 0 ? 2 + tapRate.value * 2.5 : dropsWanted > 0 ? 3 : hangGrow > 0 ? 3 : 0
  if (!canDrip) { hangGrow = 0; dropsWanted = 0 }
  else if (perSec > 0) {
    hangGrow += dt * perSec
    if (hangGrow >= 1) {
      const s = DROP_R
      const m = fallPool.pop() ?? new THREE.Mesh(new THREE.SphereGeometry(1, 16, 12), dropMat)
      m.scale.set(s * 0.95, s * 1.15, s * 0.95)
      m.visible = true
      if (!m.parent) hangDrop.parent?.add(m)
      falling.push({ m, y: TIP_Y - s * 1.6, v: 0.04 })
      hangGrow = 0
      if (dropsWanted > 0) dropsWanted--
    }
  }
  hangDrop.visible = canDrip && hangGrow > 0.02
  if (hangDrop.visible) {
    // It swells and sags, drawn out longer just before it lets go
    const s = DROP_R * (0.3 + 0.7 * Math.cbrt(hangGrow))
    const sy = s * (1.05 + 0.45 * hangGrow * hangGrow)
    hangDrop.scale.set(s, sy, s)
    hangDrop.position.set(BURETTE_X, TIP_Y + 0.0005 - sy, 0)
  }
  const surface = STAND_BASE_TOP + 0.006 + (flaskLiquid.visible ? builtLiquidH : 0.0015)
  for (let i = falling.length - 1; i >= 0; i--) {
    const d = falling[i]
    d.v += 6 * dt
    d.y -= d.v * dt
    // Round as it falls (it only looks like a teardrop while it hangs)
    const k = Math.max(0, 1 - d.v / 0.4)
    d.m.scale.set(DROP_R * 0.95, DROP_R * (1 + 0.15 * k), DROP_R * 0.95)
    d.m.position.set(BURETTE_X, d.y, 0)
    if (d.y - DROP_R <= surface) {
      d.m.visible = false
      fallPool.push(d.m)
      falling.splice(i, 1)
      if (isPlaced('flask1')) landDrop()
    }
  }
}

function stepRipplesAndPlumes(dt: number, swirlAmt: number) {
  const h = builtLiquidH
  const rMax = Math.max(0.003, liquidTopRadius(Math.max(0, h)) - 0.0012)
  for (let i = ripples.length - 1; i >= 0; i--) {
    const rp = ripples[i]
    rp.t += dt
    const life = 0.75
    if (rp.t >= life || !flaskLiquid.visible) {
      liquidSpin.remove(rp.m); rp.m.geometry.dispose(); (rp.m.material as THREE.Material).dispose()
      ripples.splice(i, 1)
      continue
    }
    rp.m.visible = rp.t > 0
    const r = Math.min(rMax, 0.0018 + Math.max(0, rp.t) * 0.034)
    rp.m.scale.set(r, r, 1)
    rp.m.position.set(0, h + 0.0004, 0)
    ;(rp.m.material as THREE.MeshBasicMaterial).opacity = 0.5 * (1 - rp.t / life) ** 2 * (r < rMax ? 1 : 0.6)
  }
  for (let i = plumes.length - 1; i >= 0; i--) {
    const pl = plumes[i]
    // Swirling breaks the patch up and mixes it in quickly
    pl.t += dt * (1 + swirlAmt * 4)
    if (pl.t >= pl.life || !flaskLiquid.visible) {
      liquidSpin.remove(pl.m); pl.m.geometry.dispose(); pl.mat.dispose()
      plumes.splice(i, 1)
      continue
    }
    const grow = 1 - Math.exp(-pl.t * 2.4)
    const r = Math.min(rMax * 0.9, 0.0022 + grow * 0.013 * (1 + swirlAmt))
    const depth = Math.min(h * 0.55, 0.0015 + grow * 0.006)
    pl.m.scale.set(r * (1 + swirlAmt * 0.8), Math.min(r * 0.5, h * 0.4), r)
    pl.m.position.set(pl.x * (1 + grow * 3), h - depth, pl.z * (1 + grow * 3))
    const rise = Math.min(1, pl.t / 0.08)
    pl.mat.opacity = pl.peak * rise * (1 - pl.t / pl.life) ** 1.4
  }
}

function syncScene(dt: number) {
  flowStep(dt)
  pourStreams = []
  choreo.update(dt)
  busy.value = choreo.busy
  if (handHolding) {
    const g = groups[handHolding.key]
    g.updateMatrixWorld()
    hand.position.copy(g.localToWorld(handHolding.grip.clone()))
    hand.rotation.set(0, 0, g.rotation.z)
    hand.visible = true
  } else if (!choreo.busy) {
    // A hand on the burette tap while it runs or a drop is being added
    const onTap = isGuided.value && (tapRate.value > 0 || singleDrop < 1 || dropsWanted > 0)
    hand.visible = onTap
    if (onTap) { hand.position.copy(TAP_HAND_POS); hand.rotation.set(0, 0, 0) }
  }
  pourStream.visible = pourStreams.length > 0
  // Liquid running: a pour by the hand, the burette tap open, or rinsings running out
  if (isGuided.value) pourSound(pourStreams.length > 0 || !!vis.tapOpen)
  if (pourStreams[0]) {
    const ps = pourStreams[0]
    const len = Math.max(0.002, ps.top - ps.bottom)
    pourStream.scale.y = len
    pourStream.position.set(ps.x, ps.bottom + len / 2, ps.z)
    pourStreamMat.color.copy(ps.color)
  }

  const buretteOn = isPlaced('burette1')
  groups.burette1.visible = buretteOn
  stand.visible = hasObject('stand1') ? isPlaced('stand1') : buretteOn
  if (tileGroup) tileGroup.visible = isPlaced('tile1')
  if (groups.beaker1) {
    groups.beaker1.visible = isPlaced('beaker1')
    const shownBeaker = vis.beakerMl ?? beakerMl.value
    const lh = (shownBeaker / 250) * 0.075
    beakerLiquid.visible = shownBeaker > 0
    beakerLiquid.scale.y = Math.max(0.0001, lh)
    beakerLiquid.position.y = lh / 2 + 0.001
  }
  if (groups.funnel1) {
    groups.funnel1.visible = isPlaced('funnel1')
    if (!controlled.has('funnel1')) groups.funnel1.position.copy(funnelInBurette.value ? FUNNEL_BURETTE_POS : FUNNEL_BENCH_POS)
    funnelBlock.visible = isPlaced('funnel1')
  }
  // Point at what the current step needs clicked (not while its panel is already open)
  const gk = guideKey.value
  const gg = gk && !gk.startsWith('tray:') ? groups[gk] : null
  guideTag.visible = !!gg && gg.visible && selectedKey.value !== gk && !choreo.busy
  if (guideTag.visible && gg) {
    if (guideFor !== gk) {
      guideFor = gk
      const box = new THREE.Box3()
      gg.traverse(o => { if (o instanceof THREE.Mesh && o.visible) box.expandByObject(o) })
      guideTopY = box.max.y + (gk?.startsWith('bottle_') || gk === 'wash' ? 0.075 : 0)
    }
    guideT += dt
    const pos = new THREE.Vector3()
    gg.getWorldPosition(pos)
    if (gk === 'funnel1' && funnelInBurette.value) guideTopY = FUNNEL_BURETTE_POS.y + 0.09
    guideTag.position.set(gk === 'burette1' || gk === 'funnel1' ? BURETTE_X : pos.x, Math.min(guideTopY, 0.78) + 0.015 + Math.abs(Math.sin(guideT * 3)) * 0.012, pos.z)
    if (gk === 'burette1') guideTag.position.y = TAP_Y + 0.025 + Math.abs(Math.sin(guideT * 3)) * 0.012
    if (gk === 'funnel1' && !funnelInBurette.value) guideTag.position.x = pos.x
  }
  for (const k of Object.keys(tilts)) {
    tilts[k] = Math.max(0, tilts[k] - dt * 0.9)
    if (groups[k] && !controlled.has(k)) groups[k].rotation.z = Math.sin(Math.PI * tilts[k]) * 0.7
  }
  groups.flask1.visible = isPlaced('flask1')
  groups.indicator.visible = isPlaced('flask1') && (!isGuided.value || isIndicator.value)
  groups.pipette1.visible = pipetteRack.visible = isPlaced('pipette1')
  if (groups.waste) {
    groups.waste.visible = isGuided.value
    const wl = wasteLevel()
    wasteLiquid.visible = wl > 0.0005
    wasteLiquid.scale.y = Math.max(0.0001, wl)
    wasteLiquid.position.y = wl / 2 + 0.001
  }

  const shownReading = vis.reading ?? currentPhysicalReadingMl.value
  const shownBuretteOn = vis.buretteOn ?? null
  const shownFlaskMl = vis.flaskMl ?? null
  const shownFlaskColor = vis.flaskColor ?? null
  const rinseStream = !!vis.tapOpen

  // Burette liquid from the meniscus down to the tap
  const topY = readingToY(shownReading)
  buretteLiquid.scale.y = Math.max(0.0001, topY - TAP_Y)
  buretteLiquid.position.set(BURETTE_X, (topY + TAP_Y) / 2, 0)
  buretteLiquid.visible = shownBuretteOn ?? (!isGuided.value || !!buretteSolutionKey.value)
  tapHandle.rotation.z = tapRate.value > 0 || rinseStream ? Math.PI / 2 : 0

  // Drops from the tip while the tap is open, or one after "Add Drop" (never a running stream)
  singleDrop = Math.min(1, singleDrop + dt * 1.5)
  stepDrops(dt)

  const swirlAmt = Math.min(1, swirlT / 0.5)
  const liquidH = flaskLiquidHeight(shownFlaskMl ?? totalFlaskVolume.value)
  rebuildFlaskLiquid(liquidH, swirlAmt * 0.004)
  // A decolourising titration shows its colour as it changes; acid-base only once swirled
  // Any purple left still shows as a clear pale purple; it goes at once on the last drop (a sharp end point)
  const tint = isGuided.value ? Math.sqrt(purpleLeft.value) : 0
  const purpleShowing = isGuided.value && purpleLeft.value > 0
  const zc = isIndicator.value
    ? (flaskNaohMl.value <= 0 || !indicatorAdded.value
      ? { color: ANALYTE_COLOR.clone(), opacity: 0.35 }
      : purpleLeft.value <= 0 ? { color: new THREE.Color(IND.end_color), opacity: 0.7 }
      : dropsOnly.value ? { color: new THREE.Color(IND.pale_color), opacity: 0.72 }
      : { color: new THREE.Color(IND.start_color), opacity: 0.75 })
    : isGuided.value
    ? (purpleShowing ? { color: PALE_PURPLE.clone().lerp(PURPLE, tint), opacity: 0.62 + 0.28 * tint } : { color: CLEAR.clone(), opacity: 0.35 })
    : { color: new THREE.Color(ZONE_COLOR[displayedColorZone.value].color), opacity: ZONE_COLOR[displayedColorZone.value].opacity }
  if (shownFlaskColor) zc.color = shownFlaskColor.clone()
  // The whole flask turns slowly as the drops mix in; swirling mixes it fast
  const mix = shownFlaskColor ? 6 : swirlT > 0 ? 5 : 1.6
  flaskLiquidMat.color.lerp(zc.color, 1 - Math.exp(-dt * mix))
  flaskLiquidMat.opacity += (zc.opacity - flaskLiquidMat.opacity) * (1 - Math.exp(-dt * mix))

  if (swirlT > 0) {
    swirlT = Math.max(0, swirlT - dt)
    flaskBody.rotation.x = Math.sin(swirlT * 18) * 0.08 * swirlT
    flaskBody.rotation.z = Math.cos(swirlT * 18) * 0.08 * swirlT
  }
  liquidSpin.rotation.y += dt * swirlAmt * 14
  stepRipplesAndPlumes(dt, swirlAmt)

  // Pipette liquid up to the filled volume (the calibration mark = full capacity)
  const frac = (vis.pipetteMl ?? pipetteFilledMl.value) / PIPETTE_CAPACITY_ML
  const level = PIPETTE.tipY + frac * (PIPETTE.markY - PIPETTE.tipY)
  pipetteStemLiquid.visible = frac > 0
  pipetteStemLiquid.scale.y = Math.max(0.0001, level - PIPETTE.tipY)
  pipetteStemLiquid.position.y = (level + PIPETTE.tipY) / 2
  pipetteBulbLiquid.visible = level > PIPETTE.bulbY

  ;(['burette1', 'flask1', 'pipette1', 'beaker1', 'funnel1'] as const).forEach(k => { if (groups[k]) setHighlight(groups[k], selectedKey.value === k) })
}

// --- Pointer: click apparatus to select it; click the bottle to add indicator ----------------------------
const hoverCursor = ref('grab')
function pickTarget(ev: PointerEvent): string | null {
  if (!groups.burette1) return null
  const keys = Object.keys(groups).filter(k => groups[k].visible)
  const hit = pick(ev, keys.map(k => groups[k]))
  return hit ? keys.find(k => groups[k] === hit)! : null
}
function onHover(ev: PointerEvent) { hoverCursor.value = pickTarget(ev) ? 'pointer' : 'grab' }
function onPointerDown(ev: PointerEvent) {
  if (handleFurnitureClick(ev)) return
  const t = pickTarget(ev)
  if (!t || !room.value) return
  room.value.controls.enabled = false
  window.addEventListener('pointerup', onPointerUp, { once: true })
  if (t === 'indicator') addIndicator()
  else selectObject(t)
}
function onPointerUp() { if (room.value) room.value.controls.enabled = true }

// --- Selection / inspect / measure ---------------------------------------------------------------------
const selectedKey = ref<string | null>(null)
const inspectText = ref<string | null>(null)
const pendingReading = ref<{ value: string } | null>(null)
const hint = ref<string | null>(null)
const warning = ref<string | null>(null)
function flash(text: string, say = false) {
  hint.value = text
  setTimeout(() => { if (hint.value === text) hint.value = null }, 3000)
  if (say && isGuided.value) speak(text)
}
/** Warnings are always read aloud in the guided practical: they tell the student something went wrong */
function flashWarning(text: string) {
  warning.value = text
  setTimeout(() => { if (warning.value === text) warning.value = null }, 4500)
  if (isGuided.value) speak(text)
}

function selectObject(key: string) {
  selectedKey.value = key
  inspectText.value = null
  pendingReading.value = null
  measureSliderOpen.value = false
}
function deselect() {
  selectedKey.value = null
  inspectText.value = null
  pendingReading.value = null
  measureSliderOpen.value = false
}

function inspectBurette() {
  inspectText.value = catalogFor('burette')?.description
    ? `${catalogFor('burette')!.description} ${isGuided.value ? (buretteSolutionKey.value ? `Currently filled with ${solutionLabel(buretteSolutionKey.value)}.` : 'It is empty.') : `Currently filled with ${mergedProps('burette1').liquid || 'a titrant'}.`}`
    : 'A graduated tube with a tap, used to dispense precise liquid volumes.'
  emit('action', { objectKey: 'burette1', action: 'inspect', value: null })
}
function inspectFlask() {
  if (isIndicator.value) {
    inspectText.value = flaskNaohMl.value <= 0 ? `The flask is empty. Use the pipette to put ${PIPETTE_CAPACITY_ML} cm³ of ${analyteName} in it.`
      : !indicatorAdded.value ? `${analyteName} is colourless. Add 2-3 drops of ${IND.label.toLowerCase()} from the dropper bottle.`
      : purpleLeft.value <= 0 ? `The solution is ${IND.end_name}: the end point has been reached.`
      : dropsOnly.value ? `The solution is ${IND.pale_name}: nearly there, add drop by drop.`
      : `The solution is ${IND.start_name}.`
    emit('action', { objectKey: 'flask1', action: 'inspect', value: null })
    return
  }
  if (isGuided.value) {
    const f = purpleLeft.value
    inspectText.value = flaskNaohMl.value <= 0 ? `The flask is empty. Use the pipette to put 25 cm³ of ${flaskSolutionName.value} in it.`
      : f > 0.5 ? 'The solution is deep purple.'
      : f > 0.15 ? 'The purple colour is getting lighter.'
      : f > 0 ? 'The solution is very pale purple: nearly there, add drop by drop.'
      : 'The solution is colourless: the purple colour has disappeared (end point).'
    emit('action', { objectKey: 'flask1', action: 'inspect', value: null })
    return
  }
  if (!indicatorAdded.value) inspectText.value = 'The solution is colourless - no indicator has been added yet.'
  else if (displayedColorZone.value === 'pink') inspectText.value = 'The solution is now pink in the alkaline flask.'
  else if (displayedColorZone.value === 'fading' || displayedColorZone.value === 'endpoint') inspectText.value = 'The pink colour is very pale - you are close to the endpoint.'
  else if (displayedColorZone.value === 'overshot') inspectText.value = 'The colour is strong and permanent - the endpoint has been overshot.'
  else inspectText.value = 'Add the indicator, then swirl the flask to see its true colour.'
  emit('action', { objectKey: 'flask1', action: 'inspect', value: null })
}

function armBuretteMeasure() {
  if (props.readOnly) return
  if (isGuided.value && funnelInBurette.value) { flashWarning('Remove the funnel first: drops still running out of it would change your reading.'); return }
  const noise = (Math.random() - 0.5) * 0.04
  // Chemistry practice: a burette is read to 2 decimal places with the last digit 0 or 5 (13.10, 13.15)
  pendingReading.value = { value: (Math.round((currentPhysicalReadingMl.value + noise) * 20) / 20).toFixed(2) }
}
function confirmReading() {
  if (!pendingReading.value) return
  const value = pendingReading.value.value
  const isInitial = initialReadingMl.value === null
  if (isInitial) initialReadingMl.value = Number(value)
  else finalReadingMl.value = Number(value)
  emit('action', {
    objectKey: 'burette1', action: 'measure', value, unit: 'ml',
    label: isInitial ? 'Initial Burette Reading' : 'Final Burette Reading', targetObjectKey: 'burette1',
  })
  pendingReading.value = null
}

const HOME_POS: THREE.Vector3Tuple = [0.32, 0.56, 1.12]
const HOME_TARGET: THREE.Vector3Tuple = [0.06, 0.36, 0]
const { room, unsupported, pick, handleFurnitureClick } = useLabScene(
  { cameraPosition: HOME_POS, target: HOME_TARGET, minDistance: 0.3, maxDistance: 12, cupboard: true, wallCabinets: true, shelfCatalog: () => props.objectCatalog, benchLength: 3 },
  (r) => {
    buildScene(r.scene)
    r.onFrame(syncScene)
    if (!props.readOnly) flash(isGuided.value ? 'Take each piece of apparatus from the tray and set it up on the bench.' : 'Take the apparatus from the tray, then set up the burette and flask to begin titrating.')
  },
)

onMounted(() => {
  props.sceneObjects.forEach((o) => { if (!o.in_tray) placedKeys.add(o.key) })
  // a fresh burette starts just below 0.00 ml; a decolourising titration starts with it empty
  buretteFillOffset.value = isGuided.value ? buretteCapacityMl.value : Math.round(Math.random() * 40) / 100
})
onBeforeUnmount(() => {
  window.removeEventListener('pointerup', onPointerUp)
  pourSound(false)
  stopSpeaking()
})

function setObjectState() {
  // No switchable apparatus in this experiment - kept for the renderer interface.
}

// Same room-navigation views as the Apparatus Playground / free-layout engine.
function goToView(view: CameraView) {
  const r = room.value
  if (!r) return
  if (view === 'bench') r.flyTo(new THREE.Vector3(...HOME_POS), new THREE.Vector3(...HOME_TARGET))
  else if (view === 'entrance') r.flyTo(new THREE.Vector3(2.4, 0.95, 2.4), new THREE.Vector3(0, 0.25, 7))
  else if (view === 'left') r.flyTo(new THREE.Vector3(-1.2, 1.0, 1.6), new THREE.Vector3(-7, 0.45, 1.6))
  else r.flyTo(new THREE.Vector3(1.2, 1.0, 1.6), new THREE.Vector3(7, 0.45, 1.6))
}

/** The hand is still doing something: the page waits for it before reading the next step aloud */
const isBusy = () => busy.value
defineExpose({ setObjectState, goToView, isBusy })
</script>
