<template>
  <!-- "What people use": which parts of Tusome are used most, hardly, or not at all, and where people
       get stuck. Counted as they move around (composables/useModuleUse); the rules that turn numbers
       into words are in utils/moduleUse. Nobody is named. -->
  <div class="w-full max-w-5xl space-y-5">
    <PageHeader title="What people use" icon="target" description="What is used most, what is not, and where people get stuck. Nobody is named.">
      <template #actions>
        <span class="print:hidden inline-flex p-1 rounded-xl bg-gray-100 dark:bg-gray-800" role="tablist" aria-label="Daily, weekly or monthly"><button v-for="s in SPANS" :key="s.key" type="button" role="tab" :aria-selected="span === s.key" class="px-3 py-1.5 rounded-lg text-sm font-semibold" :class="span === s.key ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200'" @click="setSpan(s.key)">{{ s.label }}</button></span>
        <select v-model="date" class="print:hidden py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" :aria-label="`Which ${span}`">
          <option v-for="o in choices" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <button type="button" class="btn-primary print:hidden" :disabled="!data" @click="print">Print / save PDF</button>
      </template>
    </PageHeader>

    <div class="print:hidden inline-flex max-w-full overflow-x-auto p-1 rounded-xl bg-gray-100 dark:bg-gray-800" role="tablist" aria-label="Whose use">
      <button
        v-for="a in AREAS" :key="a.key" type="button" role="tab" :aria-selected="area === a.key"
        class="px-3 sm:px-3.5 py-1.5 rounded-lg text-sm font-semibold whitespace-nowrap"
        :class="area === a.key ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200'" @click="area = a.key"
      >{{ a.label }}</button>
    </div>

    <Skeleton v-if="loading && !data" variant="list" :count="6" />
    <p v-else-if="error" class="rounded-xl bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 text-sm p-4">{{ error }}</p>

    <template v-else-if="data">
      <p class="hidden print:block text-sm text-gray-700">{{ areaLabel }}, {{ shortDate(data.from) }}{{ data.to !== data.from ? ` to ${shortDate(data.to)}` : '' }}</p>

      <section class="clay-card p-4 sm:p-5">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">In short</h2>
        <ul class="mt-2 space-y-1.5 text-sm sm:text-[15px] text-gray-800 dark:text-gray-100">
          <li v-for="(s, i) in story" :key="i" class="flex gap-2.5"><span class="mt-2 w-1.5 h-1.5 rounded-full bg-indigo-600 dark:bg-indigo-300 flex-shrink-0" aria-hidden="true"></span><span>{{ s }}</span></li>
        </ul>
        <p v-if="span === 'day'" class="mt-3 text-xs text-gray-600 dark:text-gray-300">One day shows what happened, not what is useful. Judge a part by the week or the month.</p>
        <p v-if="isEarly" class="mt-3 text-xs text-gray-600 dark:text-gray-300">{{ !data.since ? 'Counting has just started.' : data.since > data.from ? `Counting started on ${shortDate(data.since)}.` : counted < need ? `Only ${counted} ${counted === 1 ? 'day' : 'days'} of this ${span} so far.` : '' }} The results are fair with at least 5 {{ whoText }} using Tusome{{ span === 'day' ? '' : ' over 5 days or more' }}.</p>
      </section>

      <StatStrip v-model="filter" class="print:hidden" :items="tiles" />

      <section v-if="look.length && !filter">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">Worth looking at</h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 mt-0.5">The report shows where to look. Ask the people who use it before you decide.</p>
        <ul class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
          <li v-for="r in look.slice(0, all ? undefined : 6)" :key="r.path" class="clay-card p-4 flex gap-3" style="break-inside: avoid">
            <span class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-200 flex items-center justify-center flex-shrink-0"><AppIcon :name="ICON[r.icon] || 'collection'" class="w-5 h-5" /></span>
            <div class="min-w-0">
              <p class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="text-sm font-bold text-gray-900 dark:text-white">{{ r.label }}</span><span class="chip" :class="CHIP[r.verdict]">{{ WORDS[r.verdict] }}</span></p>
              <p class="text-sm text-gray-700 dark:text-gray-200 mt-1">{{ r.advice.why }}</p>
              <p class="text-xs text-gray-600 dark:text-gray-300 mt-1">{{ r.advice.todo }}</p>
            </div>
          </li>
        </ul>
        <button v-if="look.length > 6" type="button" class="print:hidden mt-3 text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="all = !all">{{ all ? 'Show fewer' : `Show all ${look.length}` }}</button>
      </section>

      <section v-if="parts.length && !filter">
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-2">{{ span === 'week' ? 'Day by day' : 'Week by week' }}</h2>
        <div class="clay-card overflow-hidden">
          <table class="w-full text-sm text-gray-800 dark:text-gray-100">
            <thead><tr class="text-left text-[11px] uppercase tracking-wider text-gray-600 dark:text-gray-300"><th class="px-4 py-2.5 font-semibold">{{ span === 'week' ? 'Day' : 'Week from' }}</th><th class="px-2 py-2.5 font-semibold">{{ areaLabel }}</th><th class="px-4 py-2.5 font-semibold">Used most</th></tr></thead>
            <tbody>
              <tr v-for="p in parts" :key="p.from" class="border-t border-gray-100 dark:border-gray-700">
                <td class="px-4 py-2.5 font-semibold whitespace-nowrap">{{ partName(p.from) }}</td>
                <td class="px-2 py-2.5"><span class="inline-flex items-center gap-2"><span class="w-14 sm:w-28 h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden print-exact" aria-hidden="true"><i class="block h-full rounded-full bg-indigo-600 dark:bg-indigo-400" :style="{ width: `${pct(p.people, mostInPart)}%` }"></i></span><span class="tabular-nums">{{ p.people }}</span></span></td>
                <td class="px-4 py-2.5">{{ nameOf(p.top) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section>
        <h2 class="text-base font-bold text-gray-900 dark:text-white mb-2">{{ filter ? WORDS[filter as Verdict] : 'Every part' }}</h2>
        <DataTable :rows="shown" :columns="columns" row-key="path" :search-keys="['label', 'hub']" search-placeholder="Find a part of Tusome" :page-size="60" empty-title="Nothing here">
          <template #cell-label="{ row }"><span class="font-semibold text-gray-900 dark:text-white">{{ row.label }}</span></template>
          <template #cell-people="{ row }">
            <span class="inline-flex items-center gap-2 whitespace-nowrap">
              <span class="w-16 h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden print-exact" aria-hidden="true"><i class="block h-full rounded-full bg-indigo-600 dark:bg-indigo-400" :style="{ width: `${row.reach}%` }"></i></span>
              <span class="tabular-nums">{{ row.people }}<span v-if="row.change" class="ml-1 text-xs text-gray-600 dark:text-gray-300">({{ row.change > 0 ? '+' : '' }}{{ row.change }})</span></span>
            </span>
          </template>
          <template #cell-stay="{ row }">{{ row.visits ? stayText(row.stay) : '-' }}</template>
          <template #cell-back="{ row }">{{ row.people ? `${row.back}%` : '-' }}</template>
          <template #cell-trouble="{ row }">{{ row.visits ? `${row.trouble}%` : '-' }}</template>
          <template #cell-order="{ row }"><span class="chip" :class="CHIP[row.verdict as Verdict]">{{ WORDS[row.verdict as Verdict] }}</span></template>
        </DataTable>
        <dl class="mt-3 grid sm:grid-cols-2 gap-x-6 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
          <div><dt class="inline font-semibold">People:</dt> <dd class="inline">how many opened it, and the change from {{ beforeText }}.</dd></div>
          <div v-if="span !== 'day'"><dt class="inline font-semibold">Came back:</dt> <dd class="inline">opened it on more than one day.</dd></div>
          <div><dt class="inline font-semibold">Had trouble:</dt> <dd class="inline">visits with an error message, a call for help, or repeated taps on something that did nothing.</dd></div>
          <div><dt class="inline font-semibold">Needed sometimes:</dt> <dd class="inline">used a few times a year, so few visits are normal.</dd></div>
        </dl>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import DataTable from '@/components/ui/DataTable.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import { apiService } from '@/services/api'
import { adviceFor, modulesOf, verdictOf, type UseNumbers, type Verdict } from '@/utils/moduleUse'

interface Report { from: string; to: string; before_from: string; before_to: string; since: string | null; active: Record<string, number>; active_before: Record<string, number>; parts: { area: string; from: string; people: number; top: string }[]; modules: Record<string, UseNumbers> }

const AREAS = [{ key: 'student', label: 'Students' }, { key: 'teacher', label: 'Teachers' }, { key: 'hod', label: 'HODs' }, { key: 'admin', label: 'Admins' }]
const WORDS: Record<Verdict, string> = { hard: 'Hard to use', little: 'Hardly used', unused: 'Not used', top: 'Used a lot', fair: 'Used by some', sometimes: 'Needed sometimes', early: 'Too early to say' }
const ORDER: Verdict[] = ['hard', 'top', 'fair', 'little', 'unused', 'sometimes', 'early']
const CHIP: Record<Verdict, string> = {
  hard: 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-100',
  little: 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-100',
  unused: 'bg-gray-200 text-gray-800 dark:bg-gray-600 dark:text-white',
  top: 'bg-indigo-600 text-white',
  fair: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-100',
  sometimes: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-100',
  early: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-100'
}
// the menu's icons, in the page kit's set
const ICON: Record<string, string> = {
  NoteIcon: 'book', BookOpenIcon: 'book', BookIcon: 'book', LibraryIcon: 'collection', FlaskIcon: 'beaker', ComputerIcon: 'keyboard', VideoCameraIcon: 'video', SpeakerIcon: 'speaker',
  ChatIcon: 'chat', ChatQuestionIcon: 'chat', BoltIcon: 'bolt', TargetIcon: 'target', TrophyIcon: 'trophy', BulbIcon: 'bulb', MapIcon: 'map', ChartIcon: 'chart', ChartBarIcon: 'chart',
  UsersIcon: 'users', UserGroupIcon: 'users', AcademicCapIcon: 'teacher', DocumentTextIcon: 'document', DocumentIcon: 'document', ClipboardListIcon: 'clipboard', CheckCircleIcon: 'check-circle', KeyIcon: 'key'
}
const COLUMNS = [
  { key: 'label', label: 'Part of Tusome', sortable: true, mobile: 'title' as const },
  { key: 'hub', label: 'Menu', sortable: true, mobile: 'subtitle' as const },
  { key: 'people', label: 'People', sortable: true },
  { key: 'visits', label: 'Visits', sortable: true },
  { key: 'stay', label: 'Usual stay', sortable: true },
  { key: 'back', label: 'Came back', sortable: true },
  { key: 'trouble', label: 'Had trouble', sortable: true },
  { key: 'order', label: 'Result', sortable: true }
]

const data = ref<Report | null>(null)
const loading = ref(true)
const error = ref('')
type Span = 'day' | 'week' | 'month'
const SPANS: { key: Span; label: string }[] = [{ key: 'day', label: 'Daily' }, { key: 'week', label: 'Weekly' }, { key: 'month', label: 'Monthly' }]
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const at = (d: string) => new Date(`${d}T12:00:00`)
const today = iso(new Date())
const span = ref<Span>('week')
// what can be picked, the newest first: 14 days, 12 weeks (from Monday) or 12 months, none from before counting began
const choices = computed(() => {
  const d = new Date()
  const list = Array.from({ length: span.value === 'day' ? 14 : 12 }, (_, i) => {
    if (span.value === 'day') {
      const v = iso(new Date(d.getFullYear(), d.getMonth(), d.getDate() - i))
      return { value: v, end: v, label: i === 0 ? 'Today' : i === 1 ? 'Yesterday' : at(v).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short' }) }
    }
    if (span.value === 'week') {
      const monday = d.getDate() - ((d.getDay() + 6) % 7) - i * 7
      const v = iso(new Date(d.getFullYear(), d.getMonth(), monday))
      return { value: v, end: iso(new Date(d.getFullYear(), d.getMonth(), monday + 6)), label: i === 0 ? 'This week' : i === 1 ? 'Last week' : `Week from ${at(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}` }
    }
    const first = new Date(d.getFullYear(), d.getMonth() - i, 1)
    return { value: iso(first), end: iso(new Date(d.getFullYear(), d.getMonth() - i + 1, 0)), label: i === 0 ? 'This month' : first.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }) }
  })
  return list.filter((o, i) => i === 0 || (data.value?.since && o.end >= data.value.since))
})
const date = ref(choices.value[0].value)
const setSpan = (s: Span) => { span.value = s; filter.value = ''; date.value = choices.value[0].value }
const area = ref('student')
const filter = ref<string | null>('')
const all = ref(false)

const areaLabel = computed(() => AREAS.find(a => a.key === area.value)!.label)
const whoText = computed(() => (area.value === 'hod' ? 'HODs' : areaLabel.value.toLowerCase()))
const active = computed(() => data.value?.active[area.value] || 0)
const DAY = 86_400_000
// days really counted: no more than since counting began
const counted = computed(() => (data.value?.since ? Math.max(0, Math.round((Date.parse(data.value.to) - Math.max(Date.parse(data.value.since), Date.parse(data.value.from))) / DAY) + 1) : 0))
const need = computed(() => (span.value === 'day' ? 1 : 5))
const isEarly = computed(() => active.value < 5 || counted.value < need.value)
const pct = (a: number, b: number) => (b ? Math.min(100, Math.round((a / b) * 100)) : 0)

const rows = computed(() => modulesOf(area.value).map(m => {
  const n = data.value?.modules[m.path]
  const verdict = verdictOf(m.path, n, active.value, counted.value, need.value)
  return {
    ...m, verdict, order: ORDER.indexOf(verdict), advice: adviceFor(verdict, n, active.value),
    people: n?.people || 0, visits: n?.visits || 0, reach: pct(n?.people || 0, active.value),
    // no change is shown until the days before were counted too
    change: data.value?.since && data.value.since <= data.value.before_from && n ? n.people - n.people_before : 0,
    stay: n?.visits ? n.seconds / n.visits : 0, back: pct(n?.returned || 0, n?.people || 0), trouble: pct(n?.trouble || 0, n?.visits || 0)
  }
}).sort((a, b) => b.people - a.people || b.visits - a.visits))
const of = (v: Verdict) => rows.value.filter(r => r.verdict === v)
const shown = computed(() => (filter.value ? of(filter.value as Verdict) : rows.value))
// one day is too short to call a part useless
const look = computed(() => (span.value === 'day' ? of('hard') : [...of('hard'), ...of('little'), ...of('unused')]))
const columns = computed(() => COLUMNS.filter(c => span.value !== 'day' || c.key !== 'back'))

const parts = computed(() => (data.value?.parts || []).filter(p => p.area === area.value))
const mostInPart = computed(() => Math.max(1, ...parts.value.map(p => p.people)))
const partName = (d: string) => at(d).toLocaleDateString('en-GB', span.value === 'week' ? { weekday: 'long' } : { day: 'numeric', month: 'short' })
const nameOf = (path: string) => rows.value.find(r => r.path === path)?.label || '-'
const beforeText = computed(() => (span.value === 'day' ? 'the day before' : data.value && data.value.to < today ? `the ${span.value} before` : `the same days of the ${span.value} before`))

const tiles = computed<StatItem[]>(() => [
  { label: 'All', value: rows.value.length, key: '' },
  { label: WORDS.top, value: of('top').length, key: 'top' },
  { label: WORDS.hard, value: of('hard').length, key: 'hard', tone: 'rose' },
  // a day is too short to call a part hardly used
  ...(span.value === 'day' ? [] : [{ label: WORDS.little, value: of('little').length, key: 'little', tone: 'amber' as const }]),
  { label: WORDS.unused, value: of('unused').length, key: 'unused' }
])

const list = (r: { label: string }[], max = 3) => {
  const names = r.slice(0, max).map(x => x.label)
  const more = r.length - names.length
  return more > 0 ? `${names.join(', ')} and ${more} more` : names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names.at(-1)}` : names[0]
}
const story = computed(() => {
  const who = whoText.value
  if (!active.value) return [`No ${who} have been counted in this period yet.`]
  const before = data.value!.active_before[area.value] || 0
  const was = before && data.value!.since! <= data.value!.before_from ? (before === active.value ? `, the same as ${beforeText.value}` : `, ${active.value > before ? 'up' : 'down'} from ${before} in ${beforeText.value}`).replace('in the day before', 'the day before') : ''
  const lines = [`${active.value} ${active.value === 1 ? who.slice(0, -1) : who} used Tusome${was}.`]
  const used = rows.value.filter(r => r.visits && r.verdict !== 'little' && !/\/dashboard$/.test(r.path))
  if (used.length) lines.push(`Used most: ${list(used.slice(0, 3))}.`)
  const long = [...used].filter(r => r.visits >= 10).sort((a, b) => b.stay - a.stay)[0]
  if (long && long.stay >= 60) lines.push(`People stay longest in ${long.label}: about ${stayText(long.stay)} a visit.`)
  if (of('hard').length) lines.push(`Hard to use: ${list(of('hard'))}.`)
  if (of('little').length) lines.push(`Hardly used: ${list(of('little'))}.`)
  if (of('unused').length) lines.push(`Not used at all: ${list(of('unused'), 5)}.`)
  return lines
})

const shortDate = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const stayText = (s: number) => (s < 60 ? `${Math.round(s)} sec` : `${Math.round(s / 60)} min`)
const print = () => window.print()

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    data.value = (await apiService.get('/admin/module-use', { span: span.value, date: date.value })).data.data
  } catch (err: any) {
    data.value = null
    error.value = err.response?.data?.message || 'Could not open the report. Check your internet and try again.'
  } finally { loading.value = false }
}
watch([span, date], load)
watch(area, () => { filter.value = ''; all.value = false })
onMounted(load)
</script>

<style scoped>
.chip { @apply inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.print-exact, .print-exact i { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
@media print { @page { size: A4; margin: 12mm; } }
</style>
