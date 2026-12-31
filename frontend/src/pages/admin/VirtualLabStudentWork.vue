<template>
  <div class="min-h-full">
    <!-- Every student's work on one Virtual Lab experiment, for the admin (whole school) or a HOD
         (their department): who handed in, the mark, whether the teacher has marked on it -->
    <button type="button" class="mb-3 inline-flex items-center gap-1.5 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white" @click="router.push(`/${role}/virtual-lab`)">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
      Virtual Lab
    </button>
    <div class="flex flex-wrap items-start gap-3 mb-4">
      <div class="min-w-0 flex-1">
        <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Student work</p>
        <h1 class="font-heading text-xl sm:text-2xl font-bold text-gray-900 dark:text-white leading-tight">{{ title || 'Virtual Lab experiment' }}</h1>
        <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">Each student's answers, readings and mark, with the teacher's feedback and pen marking. View only: teachers do the marking.</p>
      </div>
      <button type="button" class="inline-flex items-center gap-1 px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="router.push(`/${role}/virtual-lab/practice/${experimentId}`)">Try it like a student</button>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
      <div v-for="c in counts" :key="c.label" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-3">
        <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight">{{ c.value }}</p>
        <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ c.label }}</p>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 mb-4">
      <div class="inline-flex gap-1 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-1">
        <button v-for="f in FILTERS" :key="f.key" type="button" @click="filter = f.key" class="px-3 py-1.5 text-xs font-semibold rounded-lg whitespace-nowrap transition-colors" :class="filter === f.key ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'">{{ f.label }}</button>
      </div>
      <input v-model="search" type="text" placeholder="Search a student..." class="input-field text-sm flex-1 min-w-[10rem]">
      <select aria-label="Filter by classes" v-if="classOptions.length > 1" v-model="classFilter" class="input-field text-sm w-auto">
        <option value="">All classes</option>
        <option v-for="c in classOptions" :key="c" :value="c">{{ c }}</option>
      </select>
    </div>

    <div v-if="loading" class="space-y-2">
      <div v-for="i in 5" :key="i" class="h-14 rounded-xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
    </div>
    <p v-else-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl p-4 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
    <div v-else-if="!visible.length" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-10 text-center text-sm text-gray-500 dark:text-gray-400">
      {{ attempts.length ? 'No student matches these filters.' : 'No student has started this experiment yet.' }}
    </div>
    <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden divide-y divide-gray-100 dark:divide-gray-700">
      <div v-for="a in visible" :key="a.id" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-1.5 px-4 py-3">
        <span class="w-8 h-8 flex-shrink-0 rounded-full bg-indigo-50 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 text-xs font-bold flex items-center justify-center">{{ a.student_name.charAt(0).toUpperCase() }}</span>
        <div class="min-w-0 flex-1">
          <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ a.student_name }}</p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ contextOf(a) }}</p>
        </div>
        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap" :class="statusOf(a).cls">{{ statusOf(a).label }}</span>
        <span v-if="a.marked_sheets" class="hidden md:inline text-[11px] text-gray-500 dark:text-gray-400 whitespace-nowrap" title="Sheets the teacher marked on with the pen">✎ {{ a.marked_sheets }}</span>
        <span class="w-16 text-right text-sm font-bold tabular-nums text-gray-800 dark:text-gray-100">{{ a.score !== null ? `${num(a.score)}/${num(a.max_marks)}` : '-' }}</span>
        <span class="hidden lg:inline w-28 text-right text-[11px] text-gray-500 dark:text-gray-400">{{ a.submitted_at ? formatDate(a.submitted_at) : `${a.steps_completed}/${a.total_steps} steps` }}</span>
        <button type="button" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" :disabled="opening === a.id" @click="open(a)">{{ opening === a.id ? 'Opening...' : 'View work' }}</button>
      </div>
    </div>

    <VirtualLabAttemptReview v-if="viewing" :attempt="viewing.detail" :context="contextOf(viewing.row)" @close="viewing = null" />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import type { AttemptDetail } from '@/types/virtualLab'
import VirtualLabAttemptReview from '@/components/virtuallab/VirtualLabAttemptReview.vue'
import { useToastStore } from '@/stores/toast'

interface AttemptRow {
  id: number
  student_name: string
  admission_number: string | null
  status: 'in_progress' | 'submitted' | 'graded' | string
  submitted_at: string | null
  steps_completed: number
  total_steps: number
  score: number | null
  max_marks: number
  marked_sheets: number
  class_label: string
  department_name: string | null
  term_name: string | null
  published_by: string
}

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
// the admin's page, or a HOD's (their department only) - see meta.labRole
const role = route.meta.labRole === 'hod' ? 'hod' : 'admin'
const API = `/api/${role}/virtual-lab`
const experimentId = Number(route.params.experimentId)

const title = ref('')
const attempts = ref<AttemptRow[]>([])
const loading = ref(true)
const error = ref('')

const FILTERS = [
  { key: 'handed', label: 'Handed in' },
  { key: 'progress', label: 'Still doing it' },
  { key: 'all', label: 'All' },
] as const
const filter = ref<(typeof FILTERS)[number]['key']>('handed')
const search = ref('')
const classFilter = ref('')

const handedIn = (a: AttemptRow) => a.status === 'submitted' || a.status === 'graded'
const classOptions = computed(() => [...new Set(attempts.value.map(a => a.class_label))].sort((x, y) => x.localeCompare(y, undefined, { numeric: true })))
const visible = computed(() => {
  const q = search.value.trim().toLowerCase()
  return attempts.value
    .filter(a => filter.value === 'all' || (filter.value === 'handed' ? handedIn(a) : !handedIn(a)))
    .filter(a => !classFilter.value || a.class_label === classFilter.value)
    .filter(a => !q || a.student_name.toLowerCase().includes(q) || (a.admission_number || '').toLowerCase().includes(q))
})
const counts = computed(() => {
  const list = attempts.value
  const marked = list.filter(a => a.score !== null)
  return [
    { label: 'Started', value: list.length },
    { label: 'Handed in', value: list.filter(handedIn).length },
    { label: 'Marked', value: marked.length },
    { label: 'Average mark', value: marked.length ? `${Math.round(marked.reduce((s, a) => s + (a.max_marks ? (a.score! / a.max_marks) * 100 : 0), 0) / marked.length)}%` : '-' },
  ]
})

const num = (n: number) => String(Number(n))
const formatDate = (d: string) => new Date(d.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
const contextOf = (a: AttemptRow) => [a.class_label, role === 'admin' ? a.department_name : null, a.term_name, `by ${a.published_by}`].filter(Boolean).join(' · ')
const statusOf = (a: AttemptRow) =>
  a.score !== null
    ? { label: 'Marked', cls: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' }
    : handedIn(a)
      ? { label: 'Handed in, not marked', cls: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }
      : { label: 'Still doing it', cls: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }

const viewing = ref<{ row: AttemptRow; detail: AttemptDetail } | null>(null)
const opening = ref<number | null>(null)
async function open(a: AttemptRow) {
  opening.value = a.id
  try {
    const res = await axios.get(`${API}/attempts/${a.id}`)
    viewing.value = { row: a, detail: res.data.data }
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not open this work')
  } finally {
    opening.value = null
  }
}

onMounted(async () => {
  try {
    const [exp, list] = await Promise.all([
      axios.get(`${API}/experiments/${experimentId}`).catch(() => null),
      axios.get(`${API}/experiments/${experimentId}/attempts`),
    ])
    title.value = exp?.data?.data?.title || ''
    attempts.value = list.data.data.attempts
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Could not load the students\' work'
  } finally {
    loading.value = false
  }
})
</script>
