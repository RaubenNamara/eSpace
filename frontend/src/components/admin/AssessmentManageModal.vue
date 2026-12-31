<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" @click.self="$emit('close')">
      <div class="w-full sm:max-w-3xl max-h-[92vh] flex flex-col bg-white dark:bg-gray-800 rounded-t-2xl sm:rounded-2xl shadow-xl overflow-hidden" role="dialog" aria-modal="true" :aria-label="`Manage ${data?.assignment.title || 'assessment'}`">
        <!-- Head -->
        <div class="px-5 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700">
          <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
              <h2 class="text-base font-bold text-gray-900 dark:text-white leading-snug">{{ data?.assignment.title || 'Assessment' }}</h2>
              <p v-if="data" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                {{ data.assignment.teacher_name }}<template v-if="data.assignment.subject_name"> · {{ data.assignment.subject_name }}</template> · out of {{ fmtNum(data.assignment.total_marks) }}
              </p>
            </div>
            <button type="button" class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 text-xl leading-none" aria-label="Close" @click="$emit('close')">&times;</button>
          </div>

          <div v-if="data" class="mt-3 space-y-2">
            <div class="flex flex-wrap items-center gap-2">
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold" :class="visTone(data.assignment.visibility)">
                <span class="w-1.5 h-1.5 rounded-full bg-current"></span>{{ visLabel(data.assignment) }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
              <span class="font-semibold text-gray-500 dark:text-gray-400">Published to:</span>
              <span v-for="c in data.assignment.classes" :key="c" class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 font-medium">{{ c }}</span>
              <span v-if="!data.assignment.classes.length" class="text-gray-400">No class</span>
            </div>
          </div>

          <div class="mt-3 flex gap-1" role="tablist">
            <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key"
              class="px-3 py-1.5 text-sm font-semibold rounded-lg transition-colors"
              :class="tab === t.key ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'"
              @click="tab = t.key">{{ t.label }}</button>
          </div>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4">
          <div v-if="loading" class="py-12 text-center text-sm text-gray-400">Loading...</div>
          <p v-else-if="loadError" class="py-12 text-center text-sm text-red-600">{{ loadError }}</p>

          <!-- ===== Students ===== -->
          <div v-else-if="data && tab === 'students'">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-3">
              <button v-for="s in stateCards" :key="s.key" type="button"
                class="rounded-xl border px-3 py-2 text-left transition-colors"
                :class="stateFilter === s.key ? s.on : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                @click="stateFilter = stateFilter === s.key ? '' : s.key">
                <span class="block text-xl font-bold tabular-nums" :class="s.text">{{ counts[s.key] }}</span>
                <span class="block text-[11px] font-medium text-gray-600 dark:text-gray-300 leading-tight">{{ s.label }}</span>
              </button>
            </div>
            <p class="text-[11px] text-gray-500 dark:text-gray-400 mb-3">
              {{ data.learners.length }} students can get this assessment.
              "Opened" is recorded from this update on: a student who looked at it before then and never started shows as "Not opened".
            </p>
            <div class="flex flex-wrap gap-2 mb-3">
              <input v-model="q" type="text" placeholder="Search a name or admission number..." class="flex-1 min-w-[12rem] px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
              <select aria-label="Filter by classes" v-if="classOptions.length > 1" v-model="classFilter" class="px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <option value="">All classes</option>
                <option v-for="c in classOptions" :key="c" :value="c">{{ c }}</option>
              </select>
            </div>
            <p v-if="!shownLearners.length" class="py-8 text-center text-sm text-gray-400">No students here.</p>
            <ul v-else class="divide-y divide-gray-100 dark:divide-gray-700 border border-gray-100 dark:border-gray-700 rounded-xl">
              <li v-for="l in shownLearners.slice(0, limit)" :key="l.id" class="flex items-center gap-3 px-3 py-2">
                <div class="min-w-0 flex-1">
                  <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ l.name }}</p>
                  <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ l.admission_number || 'No adm. no.' }} · {{ l.class || 'No class' }}</p>
                </div>
                <div class="text-right flex-shrink-0">
                  <span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="stateCard(l.state).pill">{{ stateCard(l.state).short }}</span>
                  <p class="text-[10px] text-gray-400 mt-0.5">{{ learnerWhen(l) }}</p>
                </div>
              </li>
            </ul>
            <button v-if="shownLearners.length > limit" type="button" class="mt-2 w-full py-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" @click="limit += 100">
              Show more ({{ shownLearners.length - limit }} left)
            </button>
          </div>

          <!-- ===== Settings ===== -->
          <form v-else-if="data && tab === 'settings'" class="space-y-4" @submit.prevent="save">
            <div>
              <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Title</label>
              <input aria-label="Title" v-model="form.title" type="text" maxlength="200" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
              <p v-if="errors.title" class="mt-1 text-xs text-red-600">{{ errors.title }}</p>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Instructions to students</label>
              <textarea aria-label="Instructions to students" v-model="form.instructions" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Opens to students</label>
                <input aria-label="Opens to students" v-model="form.open_at" type="datetime-local" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ form.open_at ? 'Students see it from this time.' : 'Empty: students see it as soon as it is published.' }}</p>
                <button v-if="form.open_at" type="button" class="mt-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" @click="form.open_at = ''">Open it now</button>
                <p v-if="errors.open_at" class="mt-1 text-xs text-red-600">{{ errors.open_at }}</p>
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Deadline</label>
                <input aria-label="Deadline" v-model="form.due_date" type="datetime-local" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                  <button v-for="d in [1, 3, 7]" :key="d" type="button" class="px-2 py-1 text-[11px] font-semibold rounded-lg border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/30" @click="extend(d)">+{{ d === 7 ? '1 week' : d + (d === 1 ? ' day' : ' days') }}</button>
                  <button v-if="form.due_date" type="button" class="px-2 py-1 text-[11px] font-semibold rounded-lg border border-red-200 dark:border-red-900/60 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20" @click="form.due_date = ''">Remove deadline</button>
                </div>
                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ form.due_date ? '' : 'No deadline: students can hand it in any time.' }}</p>
                <p v-if="errors.due_date" class="mt-1 text-xs text-red-600">{{ errors.due_date }}</p>
              </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
              <input v-model="form.allow_late_submission" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
              Accept work handed in after the deadline
            </label>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Total marks</label>
                <input aria-label="Total marks" v-model="form.total_marks" type="number" min="1" max="999" step="0.5" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                  <template v-if="data.assignment.highest_score !== null">Highest score so far: {{ fmtNum(data.assignment.highest_score) }}. </template>
                  Changing it changes each question's marks by the same ratio, and marked scripts' percentages are worked out again.
                </p>
                <p v-if="errors.total_marks" class="mt-1 text-xs text-red-600">{{ errors.total_marks }}</p>
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Pass mark (optional)</label>
                <input aria-label="Pass mark (optional)" v-model="form.pass_mark" type="number" min="0" step="0.5" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <p v-if="errors.pass_mark" class="mt-1 text-xs text-red-600">{{ errors.pass_mark }}</p>
              </div>
            </div>

            <!-- What students (and every preview) see on each question -->
            <div v-if="data.questions.length" class="rounded-xl border border-gray-200 dark:border-gray-700">
              <div class="flex flex-wrap items-center gap-2 px-3 py-2 border-b border-gray-100 dark:border-gray-700">
                <p class="text-xs font-semibold text-gray-700 dark:text-gray-300 flex-1">Marks for each question</p>
                <span class="text-[11px] font-semibold" :class="qSumMatches ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'">
                  Add up to {{ fmtNum(qSum) }} of {{ fmtNum(Number(form.total_marks) || 0) }}
                </span>
                <button type="button" class="px-2 py-1 text-[11px] font-semibold rounded-lg border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/30" @click="shareTotal">Share the total among the questions</button>
              </div>
              <ul class="max-h-56 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700">
                <li v-for="qn in data.questions" :key="qn.id" class="flex items-center gap-3 px-3 py-1.5">
                  <span class="w-12 flex-shrink-0 text-xs font-bold text-gray-700 dark:text-gray-200">Q{{ qn.label }}</span>
                  <span class="flex-1 min-w-0 truncate text-xs text-gray-500 dark:text-gray-400" :title="qn.text">{{ qn.text || 'No wording' }}</span>
                  <input v-model="qMarks[qn.id]" type="number" min="0" max="999" step="0.5" :aria-label="`Marks for question ${qn.label}`" class="w-20 px-2 py-1 text-sm text-right rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                </li>
              </ul>
              <p v-if="!qSumMatches" class="px-3 py-2 text-[11px] text-amber-700 dark:text-amber-300 border-t border-gray-100 dark:border-gray-700">
                The questions do not add up to the total. That is right for a paper like "answer any 2 of 3"; otherwise press "Share the total among the questions".
              </p>
              <p v-if="errors.question_marks" class="px-3 pb-2 text-xs text-red-600">{{ errors.question_marks }}</p>
            </div>

            <p class="text-[11px] text-gray-500 dark:text-gray-400">Students and every preview (admin, HOD, teacher) show these marks and the deadline as soon as you save. The teacher who set it gets a notice saying what the school office changed. The wording of the questions is edited by the teacher in their builder.</p>

            <div class="flex justify-end gap-2 pt-1">
              <button type="button" class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="fillForm">Undo changes</button>
              <button type="submit" :disabled="saving" class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ saving ? 'Saving...' : 'Save changes' }}</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'

type State = 'handed_in' | 'started' | 'opened' | 'not_opened'
interface Learner {
  id: number
  name: string
  admission_number: string | null
  class: string | null
  state: State
  marked: boolean
  first_opened_at: string | null
  last_opened_at: string | null
  times_opened: number
  started_at: string | null
  submitted_at: string | null
  score: number | null
}
interface Monitor {
  assignment: {
    id: number
    title: string
    instructions: string | null
    status: string
    subject_name: string | null
    teacher_name: string
    classes: string[]
    open_at: string | null
    due_date: string | null
    deadline: string | null
    allow_late_submission: boolean
    total_marks: number
    pass_mark: number | null
    question_marks: number
    highest_score: number | null
    visibility: string
    server_now: string
  }
  questions: { id: number; label: string; text: string; marks: number }[]
  learners: Learner[]
  views_tracked: boolean
}

const props = defineProps<{ assessmentId: number; startTab?: 'students' | 'settings' }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'saved'): void }>()
const toast = useToastStore()

const tabs = [{ key: 'students', label: 'Students' }, { key: 'settings', label: 'Settings' }] as const
const tab = ref<'students' | 'settings'>(props.startTab || 'students')
const data = ref<Monitor | null>(null)
const loading = ref(true)
const loadError = ref('')

const load = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const res = await axios.get(`/api/admin/assignments/${props.assessmentId}/monitor`)
    data.value = res.data.data
    fillForm()
  } catch (e: any) {
    loadError.value = e.response?.data?.message || 'Could not load this assessment'
  } finally {
    loading.value = false
  }
}

// ---- dates: the server's local time, shown and edited as is ----
const toInput = (s: string | null) => (s ? s.replace(' ', 'T').slice(0, 16) : '')
const parseLocal = (s: string) => {
  const [d, t = '00:00'] = s.replace('T', ' ').split(' ')
  const [y, m, day] = d.split('-').map(Number)
  const [h, min] = t.split(':').map(Number)
  return new Date(y, m - 1, day, h, min)
}
const pad = (n: number) => String(n).padStart(2, '0')
const fromDate = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
const nice = (s: string | null) => {
  if (!s) return ''
  const d = parseLocal(s)
  return d.toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}
const fmtNum = (n: number | null) => (n === null ? '' : String(Math.round(n * 100) / 100))

// ---- what students can do with it now ----
const visTone = (v: string) => ({
  open: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
  late: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300',
  scheduled: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
  closed: 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300',
}[v] || 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300')
const visLabel = (a: Monitor['assignment']) => {
  switch (a.visibility) {
    case 'open': return a.deadline ? `Open: students can see and do it until ${nice(a.deadline)}` : 'Open: students can see and do it (no deadline)'
    case 'late': return `Deadline passed (${nice(a.deadline)}): students can still hand it in late`
    case 'closed': return `Closed: the deadline passed on ${nice(a.deadline)}, late work is not accepted`
    case 'scheduled': return `Not open yet: students see it from ${nice(a.open_at)}`
    case 'archived': return 'Archived: students cannot see it'
    default: return 'Draft: not published, students cannot see it'
  }
}

// ---- students ----
const STATES: { key: State; label: string; short: string; text: string; on: string; pill: string }[] = [
  { key: 'handed_in', label: 'Handed in', short: 'Handed in', text: 'text-emerald-600 dark:text-emerald-400', on: 'border-emerald-300 bg-emerald-50 dark:bg-emerald-900/20 dark:border-emerald-700', pill: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' },
  { key: 'started', label: 'Started, not handed in', short: 'Started', text: 'text-amber-600 dark:text-amber-400', on: 'border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700', pill: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' },
  { key: 'opened', label: 'Opened, not started', short: 'Opened', text: 'text-sky-600 dark:text-sky-400', on: 'border-sky-300 bg-sky-50 dark:bg-sky-900/20 dark:border-sky-700', pill: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300' },
  { key: 'not_opened', label: 'Not opened', short: 'Not opened', text: 'text-gray-700 dark:text-gray-200', on: 'border-gray-400 bg-gray-50 dark:bg-gray-700/40 dark:border-gray-500', pill: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' },
]
const stateCards = STATES
const stateCard = (k: State) => STATES.find(s => s.key === k)!
const stateFilter = ref<State | ''>('')
const classFilter = ref('')
const q = ref('')
const limit = ref(100)
const counts = computed(() => {
  const c: Record<State, number> = { handed_in: 0, started: 0, opened: 0, not_opened: 0 }
  for (const l of data.value?.learners || []) if (!classFilter.value || l.class === classFilter.value) c[l.state]++
  return c
})
const classOptions = computed(() => [...new Set((data.value?.learners || []).map(l => l.class).filter((c): c is string => !!c))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true })))
const shownLearners = computed(() => {
  const s = q.value.trim().toLowerCase()
  return (data.value?.learners || []).filter(l =>
    (!stateFilter.value || l.state === stateFilter.value)
    && (!classFilter.value || l.class === classFilter.value)
    && (!s || l.name.toLowerCase().includes(s) || (l.admission_number || '').toLowerCase().includes(s)))
})
const learnerWhen = (l: Learner) => {
  if (l.state === 'handed_in') return `${nice(l.submitted_at)}${l.score !== null ? ` · ${fmtNum(l.score)}/${fmtNum(data.value!.assignment.total_marks)}` : l.marked ? '' : ' · not marked yet'}`
  if (l.state === 'started') return `started ${nice(l.started_at)}`
  if (l.state === 'opened') return `opened ${nice(l.last_opened_at)}${l.times_opened > 1 ? ` (${l.times_opened} times)` : ''}`
  return ''
}

// ---- settings ----
const form = reactive({ title: '', instructions: '', open_at: '', due_date: '', allow_late_submission: false, total_marks: '' as string | number, pass_mark: '' as string | number })
const errors = reactive<Record<string, string>>({})
const saving = ref(false)

// ---- each question's marks ----
const qMarks = reactive<Record<number, string | number>>({})
const r2 = (n: number) => Math.round(n * 100) / 100
const qSum = computed(() => r2((data.value?.questions || []).reduce((t, q) => t + (Number(qMarks[q.id]) || 0), 0)))
const qSumMatches = computed(() => Math.abs(qSum.value - (Number(form.total_marks) || 0)) < 0.001)
// a new total moves every question's marks by the same ratio (as the server does), so what is
// shown is what will be saved
let lastTotal = 0
watch(() => form.total_marks, nv => {
  const n = Number(nv)
  if (n > 0 && lastTotal > 0 && n !== lastTotal) {
    for (const q of data.value?.questions || []) qMarks[q.id] = r2((Number(qMarks[q.id]) || 0) * n / lastTotal)
  }
  if (n > 0) lastTotal = n
})
/** the total shared among the questions in their present proportions (equally if all are 0) */
const shareTotal = () => {
  const qs = data.value?.questions || []
  const total = Number(form.total_marks) || 0
  if (!qs.length || total <= 0) return
  const sum = qs.reduce((t, q) => t + (Number(qMarks[q.id]) || 0), 0)
  const next = qs.map(q => r2(sum > 0 ? (Number(qMarks[q.id]) || 0) * total / sum : total / qs.length))
  const diff = r2(total - next.reduce((t, x) => t + x, 0))
  if (diff !== 0) { const i = next.indexOf(Math.max(...next)); next[i] = r2(next[i] + diff) }
  qs.forEach((q, i) => { qMarks[q.id] = next[i] })
}

function fillForm() {
  const a = data.value?.assignment
  if (!a) return
  Object.keys(qMarks).forEach(k => delete qMarks[Number(k)])
  for (const q of data.value!.questions || []) qMarks[q.id] = q.marks
  lastTotal = a.total_marks // (set first: filling the form below is then no change of total)
  form.title = a.title
  form.instructions = a.instructions || ''
  form.open_at = toInput(a.open_at)
  form.due_date = toInput(a.due_date || a.deadline)
  form.allow_late_submission = a.allow_late_submission
  form.total_marks = a.total_marks
  form.pass_mark = a.pass_mark ?? ''
  Object.keys(errors).forEach(k => delete errors[k])
}
/** a later deadline: from the current one, or from now when it has already passed */
const extend = (days: number) => {
  const now = data.value ? parseLocal(data.value.assignment.server_now) : new Date()
  let base = form.due_date ? parseLocal(form.due_date) : now
  if (base < now) base = now
  base.setDate(base.getDate() + days)
  if (!form.due_date) base.setHours(17, 0, 0, 0)
  form.due_date = fromDate(base)
}
const save = async () => {
  if (!data.value) return
  Object.keys(errors).forEach(k => delete errors[k])
  saving.value = true
  try {
    const res = await axios.put(`/api/admin/assignments/${props.assessmentId}`, {
      title: form.title,
      instructions: form.instructions,
      open_at: form.open_at,
      due_date: form.due_date,
      allow_late_submission: form.allow_late_submission,
      total_marks: form.total_marks,
      pass_mark: form.pass_mark,
      question_marks: Object.fromEntries((data.value.questions || []).map(q => [q.id, qMarks[q.id]])),
    })
    toast.success(res.data?.message || 'Saved')
    emit('saved')
    await load()
  } catch (e: any) {
    const errs = e.response?.data?.errors
    if (errs && typeof errs === 'object') Object.assign(errors, errs)
    toast.error(e.response?.data?.message === 'Validation failed' ? 'Check the highlighted fields' : (e.response?.data?.message || 'Could not save'))
  } finally {
    saving.value = false
  }
}

const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') emit('close') }
onMounted(() => { load(); window.addEventListener('keydown', onKey) })
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>
