<template>
  <!-- AI marking against the teacher's marking guides (Teacher\AiMarkingController). Nothing is
       marked until the teacher who set the assessment allows it; then only when asked, only
       answers with a guide, and never over a mark a teacher gave. A photo or scan is first read by the
       school's own AI; the words are shown beside it for the teacher to check and correct. -->
  <section v-if="show" class="rounded-2xl border border-violet-200 dark:border-violet-800 bg-white dark:bg-gray-800 p-4" aria-label="AI marking">
    <div class="flex items-start gap-3">
      <div class="flex-1 min-w-0">
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">AI marking</h3>
        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300">
          <template v-if="!status!.available">Not set up on this server yet.</template>
          <template v-else-if="status!.allowed">Compares each answer with your marking guide and gives a draft mark. {{ status!.can_read ? 'Photos and scans are read first, which takes about a minute a page. ' : '' }}Check it before you return the work.</template>
          <template v-else-if="guided.length">Off. Allow it and the AI can give draft marks by comparing answers with your marking guide. Learners' names are not sent.</template>
          <template v-else>
            To use it, write a marking guide on a question first.
            <RouterLink :to="`/teacher/assignments/${assignmentId}/edit`" class="font-semibold text-violet-700 dark:text-violet-300 underline underline-offset-2">Open the questions</RouterLink>
          </template>
        </p>
      </div>
      <button
        v-if="status!.owner && status!.available && (guided.length || status!.allowed)"
        type="button"
        role="switch"
        :aria-checked="status!.allowed"
        aria-label="Allow the AI to mark this assessment"
        :disabled="switching || running"
        class="relative mt-0.5 h-6 w-11 flex-shrink-0 rounded-full transition-colors disabled:opacity-50"
        :class="status!.allowed ? 'bg-violet-600' : 'bg-gray-300 dark:bg-gray-600'"
        @click="toggle"
      >
        <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform" :class="{ 'translate-x-5': status!.allowed }"></span>
      </button>
    </div>

    <template v-if="status!.available && status!.allowed">
      <p v-if="withoutGuide.length" class="mt-2 text-xs text-amber-800 dark:text-amber-200">No marking guide, so you mark these yourself: {{ withoutGuide.map(q => `Q${q.number}`).join(', ') }}</p>
      <div v-if="running" class="mt-3">
        <div class="flex items-center justify-between text-xs text-gray-600 dark:text-gray-300" role="status">
          <span>{{ reading ? `Reading the handwriting, ${reading}` : 'Marking' }} ({{ Math.min(done + 1, total) }} of {{ total }})…</span>
          <button v-if="total > 1" type="button" class="font-semibold text-rose-600 hover:underline" :disabled="stopping" @click="stopping = true">{{ stopping ? 'Stopping…' : 'Stop' }}</button>
        </div>
        <span class="mt-1.5 block h-1.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full bg-violet-500 transition-all" :style="{ width: `${total ? (done / total) * 100 : 0}%` }"></span></span>
      </div>
      <div v-else-if="canMarkHere" class="mt-3 flex flex-wrap gap-2">
        <button type="button" class="px-3 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="!scripts.length" @click="run(false)">{{ label }}</button>
        <button v-if="hasAiMarks" type="button" class="px-3 py-2 rounded-lg text-sm font-semibold border border-violet-300 dark:border-violet-700 text-violet-700 dark:text-violet-200 hover:bg-violet-50 dark:hover:bg-violet-900/20" title="For example after changing the marking guide. Marks you gave or confirmed are kept." @click="run(true)">Redo the AI's marks</button>
      </div>
      <div v-if="summary" class="mt-2 text-xs text-gray-700 dark:text-gray-200" role="status">
        <p class="font-semibold">{{ summary.text }}</p>
        <p v-for="l in summary.left" :key="l">{{ l }}</p>
      </div>

      <!-- What was read on the photos of this script -->
      <div v-if="readings.length" class="mt-4 space-y-3">
        <p class="text-sm font-bold text-[#061a55] dark:text-white">What the AI read on the photos</p>
        <p class="text-xs text-gray-700 dark:text-gray-200">Compare it with the learner's work. Correct what was read wrongly, then save: the answer is marked again from your words.</p>
        <div v-for="r in readings" :key="r.question_id">
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">{{ r.label }}<span v-if="r.checked" class="text-emerald-700 dark:text-emerald-300"> · checked by you</span>
            <textarea v-model="r.text" rows="5" class="mt-1 w-full px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm font-normal text-gray-900 dark:text-white"></textarea>
          </label>
          <button v-if="r.text.trim() && r.text !== r.body" type="button" class="mt-1 px-3 py-1.5 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="running" @click="correct(r)">Save and mark again</button>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import { announceQuestionMarked } from '@/components/practical/apps'

interface AiQuestion { id: number; number: number; has_guide: boolean; markable: boolean }
interface AiStatus { available: boolean; allowed: boolean; owner: boolean; questions: AiQuestion[]; can_read?: boolean }
interface Reading { question_id: number; root_id: number; label: string; body: string; text: string; checked: boolean }
interface Left { question_id: number; number: number; reason: string }

const props = defineProps<{
  assignmentId: number
  /** the handed-in scripts the button marks */
  scripts: number[]
  label: string
  /** mark only this question of each script */
  questionId?: number
  /** there are marks from the AI here that no teacher has confirmed */
  hasAiMarks?: boolean
}>()
const emit = defineEmits<{ marked: [] }>()

const toast = useToastStore()
const status = ref<AiStatus | null>(null)
const switching = ref(false)
const running = ref(false)
const stopping = ref(false)
const done = ref(0)
const total = ref(0)
const summary = ref<{ text: string; left: string[] } | null>(null)

const guided = computed(() => (status.value?.questions || []).filter(q => q.markable))
const withoutGuide = computed(() => (status.value?.questions || []).filter(q => !q.has_guide))
const canMarkHere = computed(() => (props.questionId ? guided.value.some(q => q.id === props.questionId) : guided.value.length > 0))
// nothing to say about an assessment with no written questions, or to a colleague who can't use it
const show = computed(() => !!status.value?.questions.length && (status.value.owner || (status.value.available && status.value.allowed)))

const api = computed(() => `/api/teacher/assignments/${props.assignmentId}`)
const load = async () => {
  try {
    status.value = (await axios.get(`${api.value}/ai-marking`)).data.data
  } catch {
    status.value = null // marking works without it
  }
}

const toggle = async () => {
  switching.value = true
  try {
    const res = await axios.put(`${api.value}/ai-marking`, { allowed: !status.value!.allowed })
    status.value!.allowed = res.data.data.allowed
    toast.success(res.data.message)
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'That could not be changed')
  } finally {
    switching.value = false
  }
}

const REASONS: Record<string, string> = {
  not_typed: 'has a drawing or a file the AI cannot read',
  not_read: 'has a photo or scan that was not read',
  practical: 'is a practical',
  no_guide: 'has no marking guide',
  too_long: 'is too long for the AI',
  no_result: 'got no clear mark from the AI',
}

// ---- photos and scans
const reading = ref('')
const readings = ref<Reading[]>([])
const one = computed(() => (props.scripts.length === 1 ? props.scripts[0] : 0))
const loadReadings = async () => {
  const id = one.value
  if (!id || !status.value?.allowed || !status.value.can_read) { readings.value = []; return }
  try {
    const rows = (await axios.get(`${api.value}/submissions/${id}/readings`)).data.data.answers as Reading[]
    if (id === one.value) readings.value = rows.filter(r => r.body && (!props.questionId || r.root_id === props.questionId)).map(r => ({ ...r, text: r.body }))
  } catch { readings.value = [] }
}
/** Has the photos of a script read; answers that could not be read are left for the teacher by ai-mark */
const readPhotos = async (id: number) => {
  const { work } = (await axios.post(`${api.value}/submissions/${id}/read`, { question_id: props.questionId }, { timeout: 120000 })).data.data as { work: { question_id: number; label: string; tickets: string[] }[] }
  for (const w of work) {
    reading.value = w.label
    let state = 'waiting'
    while ((state === 'waiting' || state === 'working') && !stopping.value) {
      state = (await axios.post(`${api.value}/submissions/${id}/read/${w.question_id}`, { tickets: w.tickets }, { timeout: 60000 })).data.data.state
    }
  }
  reading.value = ''
}
const NOTHING = 'Nothing new was marked.'
const correct = async (r: Reading) => {
  try {
    await axios.put(`${api.value}/submissions/${one.value}/readings/${r.question_id}`, { body: r.text })
    r.body = r.text
    r.checked = true
  } catch (err: any) { toast.error(err.response?.data?.message || 'Could not save that'); return }
  await run(true, r.root_id)
  if (summary.value?.text === NOTHING) summary.value.text = 'Your words are saved. The mark stays: you gave or changed it yourself.'
}

const run = async (again: boolean, questionId = props.questionId) => {
  if (running.value) return
  running.value = true
  stopping.value = false
  summary.value = null
  const ids = [...props.scripts]
  total.value = ids.length
  done.value = 0
  let marks = 0
  let unsure = 0
  let problem = ''
  const left = new Map<string, number>()
  for (const id of ids) {
    if (stopping.value) break
    try {
      if (status.value?.can_read) await readPhotos(id)
      if (stopping.value) break
      // a long script takes several goes: each picks up what the AI finished since the last. Marks it
      // already gave in this run are not asked for again.
      const marked: { question_id: number; marks: number; feedback: string; ai_marked: number }[] = []
      let res
      let goes = 0
      do {
        res = await axios.post(`${api.value}/submissions/${id}/ai-mark`, { question_id: questionId, again, skip: marked.map(m => m.question_id) }, { timeout: 150000 })
        marked.push(...res.data.data.marked)
      } while (res.data.data.working && !stopping.value && ++goes < 60)
      for (const m of marked as { question_id: number; marks: number; feedback: string; ai_marked: number }[]) {
        marks++
        if (m.ai_marked === 2) unsure++
        announceQuestionMarked({ submissionId: id, questionId: m.question_id, marks: m.marks, feedback: m.feedback, ai: m.ai_marked })
      }
      for (const l of res.data.data.left as Left[]) {
        const key = `Q${l.number} ${REASONS[l.reason] || 'was left'}`
        left.set(key, (left.get(key) || 0) + 1)
      }
    } catch (err: any) {
      // finished meanwhile: the others can still be marked. Anything else would only repeat.
      if (err.response?.status !== 409) {
        problem = err.response?.data?.message || 'The AI could not be reached'
        break
      }
    }
    done.value++
  }
  running.value = false
  reading.value = ''
  void loadReadings()
  if (problem) toast.error(problem)
  summary.value = {
    text: `${marks ? `${marks} ${marks === 1 ? 'answer' : 'answers'} marked. Check ${marks === 1 ? 'it' : 'them'} before returning the work${unsure ? `, first the ${unsure} the AI was not sure of` : ''}.` : NOTHING}${problem ? ` Stopped: ${problem}` : ''}`,
    left: [...left].map(([what, n]) => `Left for you: ${what}${ids.length > 1 ? ` (${n} ${n === 1 ? 'script' : 'scripts'})` : ''}`),
  }
  if (marks) emit('marked')
}

onMounted(async () => { await load(); await loadReadings() })
// leaving the page ends the run after the script being marked
onBeforeUnmount(() => { stopping.value = true })
watch(() => props.assignmentId, load)
watch(() => [props.questionId, props.scripts.length === 1 ? props.scripts[0] : 0], () => { if (!running.value) { summary.value = null; void loadReadings() } })
</script>
