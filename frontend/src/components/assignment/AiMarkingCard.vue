<template>
  <!-- AI marking against the teacher's marking guides (Teacher\AiMarkingController). Nothing is
       marked until the teacher who set the assessment allows it; then only when asked, only typed
       answers with a guide, and never over a mark a teacher gave. -->
  <section v-if="show" class="rounded-2xl border border-violet-200 dark:border-violet-800 bg-white dark:bg-gray-800 p-4" aria-label="AI marking">
    <div class="flex items-start gap-3">
      <div class="flex-1 min-w-0">
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">AI marking</h3>
        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300">
          <template v-if="!status!.available">Not set up on this server yet.</template>
          <template v-else-if="status!.allowed">Compares each typed answer with your marking guide and gives a draft mark. Check it before you return the work.</template>
          <template v-else-if="guided.length">Off. Allow it and the AI can give draft marks by comparing typed answers with your marking guide. Learners' names are not sent.</template>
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
          <span>Marking {{ Math.min(done + 1, total) }} of {{ total }}…</span>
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
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import { announceQuestionMarked } from '@/components/practical/apps'

interface AiQuestion { id: number; number: number; has_guide: boolean; markable: boolean }
interface AiStatus { available: boolean; allowed: boolean; owner: boolean; questions: AiQuestion[] }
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
  not_typed: 'has a drawing, photo or file',
  practical: 'is a practical',
  no_guide: 'has no marking guide',
  too_long: 'is too long for the AI',
  no_result: 'got no clear mark from the AI',
}

const run = async (again: boolean) => {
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
      const res = await axios.post(`${api.value}/submissions/${id}/ai-mark`, { question_id: props.questionId, again }, { timeout: 150000 })
      for (const m of res.data.data.marked as { question_id: number; marks: number; feedback: string; ai_marked: number }[]) {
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
  if (problem) toast.error(problem)
  summary.value = {
    text: `${marks ? `${marks} ${marks === 1 ? 'answer' : 'answers'} marked. Check ${marks === 1 ? 'it' : 'them'} before returning the work${unsure ? `, first the ${unsure} the AI was not sure of` : ''}.` : 'Nothing new was marked.'}${problem ? ` Stopped: ${problem}` : ''}`,
    left: [...left].map(([what, n]) => `Left for you: ${what}${ids.length > 1 ? ` (${n} ${n === 1 ? 'script' : 'scripts'})` : ''}`),
  }
  if (marks) emit('marked')
}

onMounted(load)
// leaving the page ends the run after the script being marked
onBeforeUnmount(() => { stopping.value = true })
watch(() => props.assignmentId, load)
watch(() => [props.questionId, props.scripts.length === 1 ? props.scripts[0] : 0], () => { if (!running.value) summary.value = null })
</script>
