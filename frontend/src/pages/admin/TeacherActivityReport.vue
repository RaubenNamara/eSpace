<template>
  <!-- The teacher report for a day, a week or a month: the teachers who did work on Tusome and what they did (with
       the topics they covered), ranked by percentage against the most active one, then a summary
       table of each teacher's figures; to download or print as a PDF. From the admin dashboard. -->
  <div class="w-full max-w-6xl">
    <PageHeader :title="reportTitle(period)" description="The teachers who did work on Tusome in a day, a week or a month, ranked, with the topics they covered and a summary for each. Download it as a PDF or print it." icon="document" accent="indigo" :active-filters="departmentFilter ? 1 : 0">
      <template #actions>
        <button type="button" class="btn-secondary" :disabled="!data || building" @click="makePdf('print')">Print</button>
        <button type="button" class="btn-primary inline-flex items-center gap-2" :disabled="!data || building" @click="makePdf('download')">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16" /></svg>
          {{ building ? 'Making the PDF...' : 'Download PDF' }}
        </button>
      </template>
      <template #filters>
        <div class="flex flex-wrap items-center gap-2">
          <!-- a day, the week (Monday to Sunday) or the month around the chosen date -->
          <div class="inline-flex rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 overflow-hidden" role="radiogroup" aria-label="Report period">
            <button
              v-for="pr in PERIODS"
              :key="pr.value"
              type="button"
              role="radio"
              :aria-checked="period === pr.value"
              class="px-3 py-1.5 text-sm font-semibold"
              :class="period === pr.value ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700'"
              @click="period = pr.value"
            >{{ pr.label }}</button>
          </div>
          <!-- any past date; never after the school's today -->
          <div class="inline-flex items-center rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 overflow-hidden">
            <button type="button" class="px-2.5 py-1.5 text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700" :title="`The ${periodNoun(period)} before`" @click="shiftDay(-1)">‹</button>
            <input v-model="day" type="date" :max="today || undefined" aria-label="Day" class="border-0 bg-transparent text-sm py-1.5 px-1 text-gray-900 dark:text-white focus:ring-0">
            <button type="button" class="px-2.5 py-1.5 text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-30" :title="`The ${periodNoun(period)} after`" :disabled="!today || !!data && data.to >= today" @click="shiftDay(1)">›</button>
          </div>
          <button v-if="today && !isCurrent" type="button" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300 hover:underline" @click="day = today">{{ period === 'day' ? 'Today' : `This ${period}` }}</button>
          <select v-if="departments.length > 1" v-model="departmentFilter" aria-label="Department" class="input-field !py-1.5 text-sm w-auto">
            <option value="">All departments</option>
            <option v-for="dpt in departments" :key="dpt" :value="dpt">{{ dpt }}</option>
          </select>
        </div>
      </template>
    </PageHeader>

    <div v-if="loading && !data" class="space-y-3">
      <div class="h-24 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      <div v-for="i in 4" :key="i" class="h-14 rounded-xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
    </div>
    <p v-else-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl p-4 text-sm text-red-700 dark:text-red-300">{{ error }}</p>

    <template v-else-if="data">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3" :class="loading ? 'opacity-50' : ''">{{ period === 'day' && isCurrent ? 'Today, ' : '' }}{{ periodLong(data) }}<span class="ml-2 text-sm font-medium text-gray-500 dark:text-gray-400">{{ scope }}</span></h2>

      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5" :class="loading ? 'opacity-50' : ''">
        <div v-for="tile in tiles" :key="tile.label" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ tile.label }}</p>
          <p class="mt-1 flex items-baseline gap-1.5"><span class="text-2xl font-bold tabular-nums" :class="tile.warn ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-white'">{{ tile.big }}</span><span class="text-xs text-gray-500 dark:text-gray-400">{{ tile.small }}</span></p>
        </div>
      </div>

      <!-- ranking: who did what, with the topics -->
      <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden mb-5" :class="loading ? 'opacity-50' : ''">
        <header class="px-4 sm:px-5 py-3 border-b border-gray-100 dark:border-gray-700">
          <h3 class="font-bold text-gray-900 dark:text-white">Who did what</h3>
        </header>
        <p v-if="!ranked.length" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">No teacher did any work on Tusome {{ isCurrent ? `this ${periodNoun(period)} yet` : `in this ${periodNoun(period)}` }}.</p>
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
              <!-- the curriculum topics they worked on, and how -->
              <div v-if="t.topics.length" class="mt-1.5 flex flex-wrap items-center gap-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Topics</span>
                <span v-for="(x, i) in t.topics" :key="i" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs bg-indigo-50 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-200" :title="howText(x.how)">
                  {{ x.topic }}<span v-if="x.class" class="text-indigo-500 dark:text-indigo-300">· {{ x.class }}</span><span v-if="x.how.includes('taught')" class="ml-0.5 px-1 rounded bg-emerald-600 text-white text-[9px] font-bold">TAUGHT</span>
                </span>
              </div>
              <p class="text-xs text-gray-400 mt-1">
                {{ signinLine(t, period) }}<template v-if="t.unmarked"> · <span class="text-rose-600 dark:text-rose-400 font-semibold">{{ t.unmarked }} script{{ t.unmarked === 1 ? '' : 's' }} waiting to be marked</span></template>
              </p>
            </div>
          </li>
        </ol>
        <p class="px-4 sm:px-5 py-3 border-t border-gray-100 dark:border-gray-700 text-[11px] text-gray-500 dark:text-gray-400">{{ percentNote(period) }}</p>
      </section>

      <!-- summary: each teacher's figures, one column per kind of work -->
      <section v-if="ranked.length" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden mb-5" :class="loading ? 'opacity-50' : ''">
        <header class="px-4 sm:px-5 py-3 border-b border-gray-100 dark:border-gray-700">
          <h3 class="font-bold text-gray-900 dark:text-white">Summary for each teacher</h3>
          <p class="text-xs text-gray-500 dark:text-gray-400">What each teacher did {{ period === 'day' && isCurrent ? 'today' : `in this ${periodNoun(period)}` }}. Unmarked scripts are the ones waiting now, on all their assessments.</p>
        </header>
        <div class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead>
              <tr class="bg-gray-50 dark:bg-gray-900/40 text-[11px] uppercase tracking-wider text-gray-500 dark:text-gray-400">
                <th class="sticky left-0 z-10 bg-gray-50 dark:bg-gray-900 text-left font-bold px-4 py-2 min-w-[11rem]">Teacher</th>
                <th v-for="c in sCols" :key="c.key" class="px-2 py-2 font-bold text-center align-bottom leading-tight min-w-[4.5rem]" :title="c.long">{{ c.short }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
              <tr v-for="t in ranked" :key="t.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/40">
                <td class="sticky left-0 z-10 bg-white dark:bg-gray-800 px-4 py-2">
                  <p class="font-semibold text-gray-900 dark:text-white whitespace-nowrap">{{ t.name }}<span v-if="t.is_hod" class="ml-1 text-[10px] font-bold text-indigo-600 dark:text-indigo-300">HOD</span></p>
                  <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ t.department }}</p>
                </td>
                <td v-for="c in sCols" :key="c.key" class="px-2 py-2 text-center tabular-nums" :class="cellClass(c.key, c.value(t))">{{ c.value(t) || '-' }}</td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="bg-indigo-50 dark:bg-indigo-900/30 font-bold text-indigo-900 dark:text-indigo-100">
                <td class="sticky left-0 z-10 bg-indigo-50 dark:bg-indigo-950 px-4 py-2 whitespace-nowrap">Total ({{ ranked.length }})</td>
                <td v-for="c in sCols" :key="c.key" class="px-2 py-2 text-center tabular-nums">{{ ranked.reduce((s, t) => s + c.value(t), 0) || '-' }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import { resolveAssetUrl } from '@/utils/url'
import { useToastStore } from '@/stores/toast'
import {
  buildTeacherActivityPdf, loadImage, percentTone, workSummary, summaryColumns, percentNote, periodLong, periodNoun, reportTitle, signinLine,
  type ReportData, type ReportPeriod, type ReportTeacher, type ReportTotals, type ReportCounts,
} from '@/utils/teacherActivityPdf'

const toast = useToastStore()

const departmentFilter = ref('')
/** the day shown (YYYY-MM-DD) and the school's today, both from the server */
const day = ref('')
const today = ref('')
/** day, week or month (remembered on this device) */
const PERIODS: { value: ReportPeriod; label: string }[] = [
  { value: 'day', label: 'Day' },
  { value: 'week', label: 'Week' },
  { value: 'month', label: 'Month' },
]
const PERIOD_KEY = 'admin.teacherReport.period'
const period = ref<ReportPeriod>((() => {
  try { const v = localStorage.getItem(PERIOD_KEY); return v === 'week' || v === 'month' ? v : 'day' } catch { return 'day' }
})())
/** the period shown takes in today (a week or month still running) */
const isCurrent = computed(() => !!data.value && !!today.value && data.value.to === today.value)

const data = ref<ReportData | null>(null)
const loading = ref(true)
const error = ref('')
let request = 0

async function load() {
  const mine = ++request
  loading.value = true
  error.value = ''
  try {
    // no date the first time: the server's today, as the school's clock has it
    const res = await axios.get('/api/admin/teacher-activity-report', { params: { period: period.value, ...(day.value ? { date: day.value } : {}) } })
    if (mine !== request) return
    data.value = res.data.data
    // the first answer's last day is the school's today (a period still running ends today)
    if (!today.value) today.value = res.data.data.to
    if (!day.value) day.value = res.data.data.to
  } catch (err: any) {
    if (mine !== request) return
    error.value = err.response?.data?.message || 'Could not load the report'
  } finally {
    if (mine === request) loading.value = false
  }
}
// a new date loads unless it falls inside the period already shown
watch(day, (v, old) => { if (old && v && data.value && (v < data.value.from || v > data.value.to)) load() })
watch(period, v => {
  try { localStorage.setItem(PERIOD_KEY, v) } catch { /* private mode */ }
  load()
})

/** one day, week or month back or forward */
function shiftDay(n: number) {
  if (!day.value || !data.value) return
  const d = new Date(`${n < 0 ? data.value.from : data.value.to}T12:00:00`)
  if (period.value === 'month') {
    d.setDate(1)
    d.setMonth(d.getMonth() + n)
  } else {
    d.setDate(d.getDate() + n)
  }
  const next = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  if (today.value && next > today.value) return
  day.value = next
}

const departments = computed(() => [...new Set((data.value?.teachers || []).map(t => t.department).filter((x): x is string => !!x))].sort())

/** the department's teachers (or all), for the "of N" count */
const inScope = computed(() => (data.value?.teachers || []).filter(t => !departmentFilter.value || t.department === departmentFilter.value))
/** the teachers who signed in or did work that day, ranked again within a department when one is chosen */
const teachers = computed<ReportTeacher[]>(() => {
  const list = inScope.value.filter(t => t.things_done > 0 || t.signins > 0)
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
const sCols = computed(() => summaryColumns(ranked.value))

const totals = computed<ReportTotals>(() => {
  const list = ranked.value
  const counts = { assessments: 0, marked: 0, enotes: 0, live: 0, labs: 0, item_bank: 0, elibrary: 0 } as ReportCounts
  list.forEach(t => (Object.keys(counts) as (keyof ReportCounts)[]).forEach(k => { counts[k] += t.counts[k] }))
  return {
    teachers: inScope.value.length,
    active: list.length,
    signed_in: list.filter(t => t.signins > 0).length,
    signins: list.reduce((s, t) => s + t.signins, 0),
    things_done: list.reduce((s, t) => s + t.things_done, 0),
    topics: list.reduce((s, t) => s + t.topics.length, 0),
    unmarked: list.reduce((s, t) => s + t.unmarked, 0),
    counts,
  }
})
const scope = computed(() => (departmentFilter.value ? `${departmentFilter.value} department` : 'All departments'))
const tiles = computed(() => [
  { label: 'Teachers active', big: totals.value.active, small: `of ${totals.value.teachers}` },
  { label: 'Things done', big: totals.value.things_done, small: 'pieces of work' },
  { label: 'Topics covered', big: totals.value.topics, small: 'topics' },
  { label: 'Assessments', big: totals.value.counts.assessments, small: 'set or published' },
  { label: 'Marked', big: totals.value.counts.marked, small: 'scripts and labs' },
  { label: 'Unmarked', big: totals.value.unmarked, small: 'waiting now', warn: totals.value.unmarked > 0 },
])

const HOW: Record<string, string> = { taught: 'ticked as taught in the Scheme', eNote: 'eNote written or edited', assessment: 'assessment set', practical: 'practical exam set' }
const howText = (how: string[]) => how.map(h => HOW[h] || h).join(', ')
const cellClass = (key: string, v: number) => !v
  ? 'text-gray-300 dark:text-gray-600'
  : key === 'unmarked' ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-gray-900 dark:text-white font-semibold'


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
      doc.save(`${reportTitle(period.value).toLowerCase().replace(/ /g, '-')}-${data.value.from}${period.value === 'day' ? '' : `-to-${data.value.to}`}${dept}.pdf`)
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
