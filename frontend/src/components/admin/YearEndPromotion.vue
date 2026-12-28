<template>
  <div class="space-y-6 mb-8">
    <!-- 1. The whole school, one button -->
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-lg p-6 border border-gray-100 dark:border-gray-700">
      <h3 class="text-lg font-semibold text-gray-900 dark:text-white">End of year: promote the whole school</h3>
      <p class="text-sm text-gray-600 dark:text-gray-400 mt-1 mb-4">
        S.1, S.2, S.3 and S.5 move up to the next class in the same stream. S.4 and S.6 finish: they are grayed, which means they can still sign in
        and open all their work but cannot hand anything in. Every learner keeps their past work, assessments and eNotes. If SMIS has already
        promoted someone, the SMIS sync moved them, and this button leaves them where they are.
      </p>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
        <label class="block">
          <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Year ending</span>
          <select v-model="fromYear" @change="preview = null" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
            <option value="">Choose</option>
            <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}{{ y.is_current ? ' (current)' : '' }}</option>
          </select>
        </label>
        <label class="block">
          <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">New year</span>
          <select v-model="toYear" @change="preview = null" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
            <option value="">Choose</option>
            <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Term they join (optional)</span>
          <select v-model="termId" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
            <option value="">No specific term</option>
            <option v-for="t in terms.filter(t => !toYear || t.academic_year_id === Number(toYear))" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
        </label>
      </div>

      <p v-if="fromYear && !years.some(y => y.name > yearName(Number(fromYear)))" class="mb-4 text-sm text-amber-700 dark:text-amber-300">
        There is no academic year after {{ yearName(Number(fromYear)) }} yet. Add it under School setup, Academic Years, then come back.
      </p>
      <div class="flex flex-wrap gap-3">
        <button type="button" class="px-5 py-2.5 border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-900/20 font-medium disabled:opacity-50" :disabled="!fromYear || !toYear || checking" @click="check">
          {{ checking ? 'Checking...' : 'Check what will happen' }}
        </button>
        <button type="button" class="btn-primary" :disabled="!preview || moving || totalMoving === 0" @click="promoteAll">
          {{ moving ? 'Promoting...' : `Promote the whole school (${totalMoving})` }}
        </button>
      </div>

      <div v-if="preview" class="mt-5">
        <p v-if="!preview.standing_ready" class="mb-3 text-sm text-amber-700 dark:text-amber-300">This school needs its database updates before it can promote. Ask the developers to run them.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
          <div class="rounded-lg bg-indigo-50 dark:bg-indigo-900/20 p-3">
            <p class="text-xs text-indigo-700 dark:text-indigo-300">Move up a class</p>
            <p class="text-2xl font-bold text-indigo-900 dark:text-indigo-100">{{ preview.totals.up }}</p>
          </div>
          <div class="rounded-lg bg-gray-100 dark:bg-gray-700/50 p-3">
            <p class="text-xs text-gray-600 dark:text-gray-300">Finish S.4 (grayed until given S.5 subjects)</p>
            <p class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ preview.totals.complete_o }}</p>
          </div>
          <div class="rounded-lg bg-gray-100 dark:bg-gray-700/50 p-3">
            <p class="text-xs text-gray-600 dark:text-gray-300">Finish S.6 (grayed)</p>
            <p class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ preview.totals.complete_a }}</p>
          </div>
        </div>
        <p v-if="preview.classes.length === 0" class="text-sm text-gray-500 dark:text-gray-400">No learners are left in that year's classes. They have all moved on already.</p>
        <div v-else class="overflow-x-auto max-h-80 overflow-y-auto border border-gray-100 dark:border-gray-700 rounded-lg">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-950 sticky top-0">
              <tr>
                <th class="px-4 py-2 text-left font-semibold text-gray-600 dark:text-gray-300">Class</th>
                <th class="px-4 py-2 text-left font-semibold text-gray-600 dark:text-gray-300">Learners</th>
                <th class="px-4 py-2 text-left font-semibold text-gray-600 dark:text-gray-300">What happens</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
              <tr v-for="c in preview.classes" :key="c.class_id">
                <td class="px-4 py-2 text-gray-900 dark:text-white">{{ c.name }} {{ c.stream_name || '' }}</td>
                <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ c.learners }}</td>
                <td class="px-4 py-2 text-gray-700 dark:text-gray-300">
                  <template v-if="c.step === 'up' && c.destination">
                    Move to {{ c.destination.name }} {{ c.destination.stream_name || '' }}
                    <span v-if="!c.destination.exists" class="text-xs text-gray-500 dark:text-gray-400">(class will be made)</span>
                  </template>
                  <template v-else-if="c.step === 'complete_o'">Finish O Level: grayed, waiting for S.5</template>
                  <template v-else-if="c.step === 'complete_a'">Finish A Level: grayed</template>
                  <template v-else>Left where they are (not an S.1 to S.6 class)</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="runs.length" class="mt-5">
        <h4 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Earlier runs</h4>
        <ul class="text-sm text-gray-600 dark:text-gray-400 space-y-1">
          <li v-for="r in runs" :key="r.id">
            {{ formatDate(r.run_at) }}, {{ r.from_year }} to {{ r.to_year }}: {{ r.promoted }} moved up, {{ r.completed_o }} finished S.4, {{ r.completed_a }} finished S.6<span v-if="r.run_by"> (by {{ r.run_by }})</span>
          </li>
        </ul>
      </div>
    </section>

    <!-- 2. Finished S.4s staying on: bulk assign to S.5 with their subjects -->
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-lg p-6 border border-gray-100 dark:border-gray-700">
      <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Finished S.4: put them in S.5</h3>
      <p class="text-sm text-gray-600 dark:text-gray-400 mt-1 mb-4">
        Choose the learners joining A Level, the S.5 class and the subjects they take. They become active again in that class and still keep everything from O Level.
      </p>

      <div v-if="finishedO.length === 0" class="text-sm text-gray-500 dark:text-gray-400">No finished S.4 learners are waiting.</div>
      <template v-else>
        <div class="flex flex-wrap items-center gap-3 mb-3">
          <input v-model="search" type="search" placeholder="Search name or admission number" class="flex-1 min-w-[12rem] px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white text-sm">
          <span class="text-sm text-gray-600 dark:text-gray-400">{{ chosen.length }} of {{ finishedO.length }} chosen</span>
        </div>
        <div class="max-h-72 overflow-y-auto border border-gray-100 dark:border-gray-700 rounded-lg p-2 mb-4">
          <label class="flex items-center gap-3 p-2 border-b border-gray-100 dark:border-gray-700 cursor-pointer">
            <input type="checkbox" :checked="filteredO.length > 0 && filteredO.every(s => chosen.includes(s.id))" @change="toggleAll(($event.target as HTMLInputElement).checked)" class="w-4 h-4 text-indigo-600 rounded">
            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Choose all shown</span>
          </label>
          <label v-for="s in filteredO" :key="s.id" class="flex items-center justify-between gap-3 p-2 rounded hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer">
            <span class="flex items-center gap-3">
              <input v-model="chosen" type="checkbox" :value="s.id" class="w-4 h-4 text-indigo-600 rounded">
              <span class="text-sm text-gray-800 dark:text-gray-200">{{ s.first_name }} {{ s.last_name }} <span class="text-gray-500">({{ s.admission_number }})</span></span>
            </span>
            <span class="text-xs text-gray-500 dark:text-gray-400">{{ s.class_name }} {{ s.stream_name || '' }} {{ s.academic_year || '' }}</span>
          </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
          <label class="block">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">S.5 class</span>
            <select v-model="toClass" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
              <option value="">Choose the class</option>
              <option v-for="c in aLevelClasses" :key="c.id" :value="c.id">{{ c.name }} {{ c.stream_name || '' }} ({{ yearName(c.academic_year_id) }})</option>
            </select>
          </label>
          <div>
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Subjects they take ({{ chosenDepts.length }})</span>
            <div class="max-h-40 overflow-y-auto border border-gray-200 dark:border-gray-600 rounded-lg p-2 grid grid-cols-2 gap-1">
              <label v-for="d in departments" :key="d.id" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="chosenDepts" type="checkbox" :value="d.id" class="w-4 h-4 text-indigo-600 rounded">
                {{ d.name }}
              </label>
            </div>
          </div>
        </div>
        <button type="button" class="btn-primary" :disabled="!chosen.length || !toClass || !chosenDepts.length || assigning" @click="assign">
          {{ assigning ? 'Putting them in...' : `Put ${chosen.length} learner(s) in S.5` }}
        </button>
      </template>
    </section>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { apiService } from '@/services/api'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

const emit = defineEmits<{ (e: 'changed'): void }>()
const toast = useToastStore()
const confirmDialog = useConfirmStore()

interface Year { id: number; name: string; is_current?: number | boolean }
interface Term { id: number; name: string; academic_year_id: number }
interface ClassItem { id: number; name: string; stream_name?: string; academic_year_id: number }
interface Dept { id: number; name: string }
interface PreviewClass { class_id: number; name: string; stream_name: string | null; learners: number; step: string; destination: { name: string; stream_name: string | null; exists: boolean } | null }
interface Preview { classes: PreviewClass[]; totals: Record<string, number>; standing_ready: boolean; runs: Run[] }
interface Run { id: number; promoted: number; completed_o: number; completed_a: number; run_at: string; from_year: string; to_year: string; run_by: string | null }
interface Finished { id: number; admission_number: string; first_name: string; last_name: string; class_name: string; stream_name: string | null; academic_year: string | null }

const props = defineProps<{ years: Year[]; terms: Term[]; classes: ClassItem[] }>()
const years = computed(() => props.years)
const terms = computed(() => props.terms)

const fromYear = ref<number | ''>('')
const toYear = ref<number | ''>('')
const termId = ref<number | ''>('')
const preview = ref<Preview | null>(null)
const runs = ref<Run[]>([])
const checking = ref(false)
const moving = ref(false)

const totalMoving = computed(() => preview.value ? (preview.value.totals.up || 0) + (preview.value.totals.complete_o || 0) + (preview.value.totals.complete_a || 0) : 0)
const formatDate = (v: string) => new Date(v.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const yearName = (id: number) => props.years.find(y => y.id === id)?.name || ''

/** Year ending = the current one; new year = the next by name */
const pickYears = () => {
  if (fromYear.value || !props.years.length) return
  const current = props.years.find(y => Number(y.is_current) === 1)
  if (!current) return
  fromYear.value = current.id
  const next = [...props.years].filter(y => y.name > current.name).sort((a, b) => a.name.localeCompare(b.name))[0]
  if (next) toYear.value = next.id
}

const check = async () => {
  checking.value = true
  try {
    const res = await apiService.get('/admin/promotion/school', { from_academic_year_id: fromYear.value, to_academic_year_id: toYear.value })
    preview.value = res.data.data
    runs.value = res.data.data.runs || []
  } catch (e: any) {
    toast.error(e.response?.data?.errors?.academic_year || e.response?.data?.message || 'Could not check the promotion')
  } finally {
    checking.value = false
  }
}

const promoteAll = async () => {
  if (!preview.value) return
  const t = preview.value.totals
  const ok = await confirmDialog.open({
    title: 'Promote the whole school',
    message: `${t.up} learner(s) move up a class, ${t.complete_o} finish S.4 and ${t.complete_a} finish S.6. Finished learners can still sign in and see their work, but cannot hand anything in. Go ahead?`,
    confirmLabel: 'Promote'
  })
  if (!ok) return
  moving.value = true
  try {
    const res = await apiService.post('/admin/promotion/school', { from_academic_year_id: fromYear.value, to_academic_year_id: toYear.value, term_id: termId.value || null })
    toast.success(res.data.message || 'Promotion done')
    await Promise.all([check(), loadFinished()])
    emit('changed')
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'The promotion failed and nothing was changed')
  } finally {
    moving.value = false
  }
}

// finished S.4 -> S.5
const finishedO = ref<Finished[]>([])
const departments = ref<Dept[]>([])
const search = ref('')
const chosen = ref<number[]>([])
const chosenDepts = ref<number[]>([])
const toClass = ref<number | ''>('')
const assigning = ref(false)

const filteredO = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return finishedO.value
  return finishedO.value.filter(s => `${s.first_name} ${s.last_name} ${s.admission_number}`.toLowerCase().includes(q))
})
const aLevelClasses = computed(() => props.classes
  .filter(c => /^S\.?\s*5$/i.test(c.name.trim()))
  .sort((a, b) => yearName(b.academic_year_id).localeCompare(yearName(a.academic_year_id)) || (a.stream_name || '').localeCompare(b.stream_name || '')))

const toggleAll = (on: boolean) => {
  const ids = filteredO.value.map(s => s.id)
  chosen.value = on ? [...new Set([...chosen.value, ...ids])] : chosen.value.filter(id => !ids.includes(id))
}

const loadFinished = async () => {
  try {
    const res = await apiService.get('/admin/promotion/grayed', { standing: 'completed_o' })
    finishedO.value = res.data.data.students || []
    chosen.value = chosen.value.filter(id => finishedO.value.some(s => s.id === id))
  } catch {
    finishedO.value = []
  }
}

const loadDepartments = async () => {
  try {
    const res = await apiService.get('/admin/departments')
    departments.value = (res.data.data || []).map((d: any) => ({ id: d.id, name: d.name })).sort((a: Dept, b: Dept) => a.name.localeCompare(b.name))
    // General Paper is compulsory at A Level
    const gp = departments.value.find(d => d.name.toUpperCase().replace(/[^A-Z]/g, '') === 'GP')
    if (gp && !chosenDepts.value.length) chosenDepts.value = [gp.id]
  } catch {
    departments.value = []
  }
}

const assign = async () => {
  const cls = props.classes.find(c => c.id === Number(toClass.value))
  const ok = await confirmDialog.open({
    title: 'Put learners in S.5',
    message: `Put ${chosen.value.length} learner(s) in ${cls?.name || ''} ${cls?.stream_name || ''} with ${chosenDepts.value.length} subject(s)?`,
    confirmLabel: 'Put them in'
  })
  if (!ok) return
  assigning.value = true
  try {
    const res = await apiService.post('/admin/promotion/assign', { student_ids: chosen.value, to_class_id: toClass.value, department_ids: chosenDepts.value })
    toast.success(res.data.message || 'Done')
    chosen.value = []
    await loadFinished()
    emit('changed')
  } catch (e: any) {
    const errs = e.response?.data?.errors
    toast.error((errs && Object.values(errs)[0]) || e.response?.data?.message || 'Nothing was changed')
  } finally {
    assigning.value = false
  }
}

onMounted(async () => {

  await Promise.all([loadFinished(), loadDepartments()])
})

watch(() => props.years, pickYears, { immediate: true })
</script>
