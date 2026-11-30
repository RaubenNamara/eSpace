<template>
  <!-- The daily teacher report: today's teachers who did work on Tusome and what they did, ranked by
       percentage against the most active one, to download or print as a PDF. From the admin dashboard. -->
  <div class="w-full max-w-5xl">
    <PageHeader title="Daily teacher report" description="The teachers who did work on Tusome today, ranked. Download it as a PDF or print it." icon="document" accent="indigo" :active-filters="departmentFilter ? 1 : 0">
      <template #actions>
        <button type="button" class="btn-secondary" :disabled="!data || building" @click="makePdf('print')">Print</button>
        <button type="button" class="btn-primary inline-flex items-center gap-2" :disabled="!data || building" @click="makePdf('download')">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16" /></svg>
          {{ building ? 'Making the PDF...' : 'Download PDF' }}
        </button>
      </template>
      <template #filters>
        <div class="flex flex-wrap items-center gap-2">
          <select v-if="departments.length > 1" v-model="departmentFilter" aria-label="Department" class="input-field !py-1.5 text-sm w-auto">
            <option value="">All departments</option>
            <option v-for="dpt in departments" :key="dpt" :value="dpt">{{ dpt }}</option>
          </select>
        </div>
      </template>
    </PageHeader>

    <div v-if="loading" class="space-y-3">
      <div class="h-24 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      <div v-for="i in 4" :key="i" class="h-14 rounded-xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
    </div>
    <p v-else-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl p-4 text-sm text-red-700 dark:text-red-300">{{ error }}</p>

    <template v-else-if="data">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">Today, {{ dayLong(data.from) }}<span class="ml-2 text-sm font-medium text-gray-500 dark:text-gray-400">{{ scope }}</span></h2>

      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
        <div v-for="tile in tiles" :key="tile.label" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ tile.label }}</p>
          <p class="mt-1 flex items-baseline gap-1.5"><span class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ tile.big }}</span><span class="text-xs text-gray-500 dark:text-gray-400">{{ tile.small }}</span></p>
        </div>
      </div>

      <!-- ranking -->
      <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden mb-5">
        <header class="px-4 sm:px-5 py-3 border-b border-gray-100 dark:border-gray-700">
          <h3 class="font-bold text-gray-900 dark:text-white">Teachers who did work today</h3>        </header>
        <p v-if="!ranked.length" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">No teacher has done any work on Tusome today yet.</p>
        <ol v-else class="divide-y divide-gray-100 dark:divide-gray-700">
          <li v-for="t in ranked" :key="t.id" class="px-4 sm:px-5 py-3 flex items-start gap-3">
            <span class="mt-0.5 inline-flex w-7 h-7 flex-shrink-0 rounded-full items-center justify-center text-xs font-bold" :class="t.rank! <= 3 ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'">{{ t.rank }}</span>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p class="font-semibold text-gray-900 dark:text-white">{{ t.name }}<span v-if="t.is_hod" class="ml-1.5 text-[10px] font-bold text-indigo-600 dark:text-indigo-300">HOD</span> <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ t.department }}</span></p>
                <div class="ml-auto flex items-center gap-2 w-40">
                  <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                    <div class="h-full rounded-full" :style="{ width: `${Math.max(3, t.percent)}%`, background: percentTone(t.percent).css }"></div>
                  </div>
                  <span class="w-10 text-right text-sm font-bold tabular-nums" :style="{ color: percentTone(t.percent).css }">{{ t.percent }}%</span>
                </div>
              </div>
              <p class="text-sm text-gray-600 dark:text-gray-300 mt-0.5">{{ workSummary(t) }}.</p>
              <p class="text-xs text-gray-400">{{ t.signins ? `Signed in ${t.signins} time${t.signins === 1 ? '' : 's'}, first at ${timeOf(t.first_signin!)}` : 'Signed in earlier (session still open)' }}</p>
            </div>
          </li>
        </ol>
        <p class="px-4 sm:px-5 py-3 border-t border-gray-100 dark:border-gray-700 text-[11px] text-gray-500 dark:text-gray-400">{{ PERCENT_NOTE }}</p>
      </section>

    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import { resolveAssetUrl } from '@/utils/url'
import { useToastStore } from '@/stores/toast'
import {
  buildTeacherActivityPdf, loadImage, percentTone, dayLong, workSummary, PERCENT_NOTE,
  type ReportData, type ReportTeacher, type ReportTotals, type ReportCounts,
} from '@/utils/teacherActivityPdf'

const toast = useToastStore()

const departmentFilter = ref('')

const data = ref<ReportData | null>(null)
const loading = ref(true)
const error = ref('')
let request = 0

async function load() {
  const mine = ++request
  loading.value = true
  error.value = ''
  try {
    // today, as the school's clock has it (the server decides)
    const res = await axios.get('/api/admin/teacher-activity-report')
    if (mine !== request) return
    data.value = res.data.data
  } catch (err: any) {
    if (mine !== request) return
    error.value = err.response?.data?.message || 'Could not load the report'
  } finally {
    if (mine === request) loading.value = false
  }
}

const departments = computed(() => [...new Set((data.value?.teachers || []).map(t => t.department).filter((x): x is string => !!x))].sort())

/** the department's teachers (or all), for the "of N" count */
const inScope = computed(() => (data.value?.teachers || []).filter(t => !departmentFilter.value || t.department === departmentFilter.value))
/** only the teachers who did work today, ranked again within a department when one is chosen */
const teachers = computed<ReportTeacher[]>(() => {
  const list = inScope.value.filter(t => t.things_done > 0)
  const sorted = [...list].sort((a, b) => b.score - a.score || a.name.localeCompare(b.name))
  const top = sorted[0]?.score || 0
  let rank = 0
  let prev: number | null = null
  return sorted.map((t, i) => {
    if (t.score <= 0) return { ...t, percent: 0, rank: null }
    if (t.score !== prev) {
      rank = i + 1
      prev = t.score
    }
    return { ...t, percent: top > 0 ? Math.round((t.score / top) * 100) : 0, rank }
  })
})
const ranked = computed(() => teachers.value.filter(t => t.rank !== null))

const totals = computed<ReportTotals>(() => {
  const list = teachers.value
  const counts = { assessments: 0, marked: 0, enotes: 0, live: 0, labs: 0, item_bank: 0, elibrary: 0 } as ReportCounts
  list.forEach(t => (Object.keys(counts) as (keyof ReportCounts)[]).forEach(k => { counts[k] += t.counts[k] }))
  return {
    teachers: inScope.value.length,
    active: list.length,
    signed_in: list.filter(t => t.signins > 0).length,
    signins: list.reduce((s, t) => s + t.signins, 0),
    things_done: list.reduce((s, t) => s + t.things_done, 0),
    counts,
  }
})
const scope = computed(() => (departmentFilter.value ? `${departmentFilter.value} department` : 'All departments'))
const tiles = computed(() => [
  { label: 'Teachers who did work', big: totals.value.active, small: `of ${totals.value.teachers}` },
  { label: 'Things done', big: totals.value.things_done, small: 'pieces of work' },
  { label: 'Marked', big: totals.value.counts.marked, small: 'scripts and labs' },
  { label: 'Assessments set', big: totals.value.counts.assessments, small: 'set or published' },
])

const timeOf = (s: string) => new Date(s.replace(' ', 'T')).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })

const building = ref(false)
async function makePdf(mode: 'download' | 'print') {
  if (!data.value) return
  building.value = true
  // a window opened straight from the click, so the browser doesn't block it
  const win = mode === 'print' ? window.open('', '_blank') : null
  try {
    const logo = data.value.school.logo_path ? await loadImage(resolveAssetUrl(data.value.school.logo_path)) : null
    const doc = buildTeacherActivityPdf(data.value, teachers.value, totals.value, { scope: scope.value, logo })
    const dept = departmentFilter.value ? `-${departmentFilter.value.replace(/[^A-Za-z0-9]+/g, '-')}` : ''
    if (mode === 'download') {
      doc.save(`daily-teacher-report-${data.value.from}${dept}.pdf`)
    } else {
      doc.autoPrint()
      const url = doc.output('bloburl') as unknown as string
      if (win) win.location.href = url
      else window.open(url, '_blank')
    }
  } catch (e) {
    console.error(e)
    win?.close()
    toast.error('Could not make the PDF')
  } finally {
    building.value = false
  }
}

onMounted(load)
</script>
