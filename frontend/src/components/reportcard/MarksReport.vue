<template>
  <!-- One learner's marks for a term or a whole year, in the report card's design. The grades and
       weights come from each term's report card (MarksReportService), so they agree with it. -->
  <div ref="rootEl" :data-pdf-title="pdfTitle" class="report-card relative bg-white dark:bg-gray-800 rounded-2xl shadow-md border-2 border-gray-300 dark:border-gray-700 overflow-hidden">

    <!-- Watermark -->
    <div v-if="report.school?.logo_path" class="pointer-events-none select-none absolute inset-0 flex items-center justify-center overflow-hidden z-0">
      <img :src="resolveAssetUrl(report.school.logo_path)" alt="" class="w-2/3 max-w-sm opacity-[0.07] dark:opacity-[0.05]">
    </div>

    <div class="relative z-10 p-5 sm:p-8">
      <ReportHeader
        :school="report.school"
        :student="report.student"
        :class-name="report.class_name"
        :stream-name="report.stream_name"
        :class-level="report.class_level"
        :title="isYear ? 'End of Year Report' : 'Marks Report'"
        :subtitle="subtitle"
        :period="isYear ? yearName : report.title.replace(' · ', ' ')"
        :period-label="isYear ? 'Year' : 'Term'"
        side-title="Summary"
        :side-rows="[
          { label: 'Marks recorded', value: report.summary.assessments },
          { label: 'Missed', value: report.summary.missed },
          { label: 'Average score', value: report.summary.avg_pct !== null ? `${report.summary.avg_pct}%` : '-' },
        ]"
      />

      <!-- The year in plain words, for the parent -->
      <div v-if="isYear && parentNotes.length" class="pdf-keep parent-box mt-5">
        <p class="parent-title">The year at a glance</p>
        <ul class="parent-list">
          <li v-for="(n, i) in parentNotes" :key="i"><b>{{ n.label }}</b> {{ n.text }}</li>
        </ul>
      </div>

      <!-- Subject summary -->
      <p class="rc-band">{{ isYear ? 'Subject by Subject, Term by Term' : 'Subject Summary' }}</p>
      <div class="rc-frame">
        <div class="overflow-x-auto">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-3 py-2 text-left whitespace-nowrap">Subject</th>
                <template v-if="isYear">
                  <th v-for="t in report.terms" :key="t.id" class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">{{ t.name }}</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Year Av. %</th>
                  <th v-if="report.terms.length > 1" class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Progress</th>
                </template>
                <template v-else>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Marks</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Average %</th>
                </template>
                <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Av. Weight (/{{ report.max_weight }})</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Grade</th>
                <th class="border border-indigo-600 px-3 py-2 text-left" :class="isYear ? 'min-w-[110px]' : 'min-w-[160px]'">Remark</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Tr</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in report.subjects" :key="s.subject_id">
                <td class="rc-cell px-3 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ s.subject_name }}</td>
                <template v-if="isYear">
                  <td v-for="t in report.terms" :key="t.id" class="rc-cell px-2 py-2 text-center whitespace-nowrap">
                    <template v-if="s.terms[t.id]?.avg_pct != null">
                      <span class="tabular-nums" :class="scoreClass(s.terms[t.id].avg_pct)">{{ s.terms[t.id].avg_pct }}%</span>
                      <span v-if="!s.terms[t.id].graded && s.terms[t.id].missed" class="block text-[10px] text-rose-700 dark:text-rose-300">missed {{ s.terms[t.id].missed }}</span>
                    </template>
                    <span v-else class="text-gray-400">-</span>
                  </td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums" :class="scoreClass(s.year?.avg_pct ?? null)">{{ s.year ? `${s.year.avg_pct}%` : '-' }}</td>
                  <td v-if="report.terms.length > 1" class="rc-cell px-2 py-2 text-center whitespace-nowrap text-[11px]">
                    <template v-if="progressOf(s) !== null">
                      <span v-if="progressOf(s)! >= 3" class="font-semibold text-emerald-700 dark:text-emerald-300">&#9650; {{ progressOf(s) }}%</span>
                      <span v-else-if="progressOf(s)! <= -3" class="font-semibold text-gray-700 dark:text-gray-300">&#9660; {{ -progressOf(s)! }}%</span>
                      <span v-else class="text-gray-500 dark:text-gray-400">steady</span>
                    </template>
                    <span v-else class="text-gray-400">-</span>
                  </td>
                  <td class="rc-cell px-2 py-2 text-center font-semibold text-gray-900 dark:text-white">{{ s.year ? s.year.avg_weight : '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center">
                    <span v-if="s.year" class="font-semibold text-gray-900 dark:text-white">{{ s.year.grade }}</span>
                    <span v-else class="text-gray-400">-</span>
                  </td>
                  <td class="rc-cell px-3 py-2 text-gray-700 dark:text-gray-300">{{ s.year ? (LEVEL[s.year.grade] || '-') : '-' }}</td>
                </template>
                <template v-else>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums text-gray-700 dark:text-gray-300">{{ termOf(s).count || '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums" :class="scoreClass(termOf(s).avg_pct)">{{ termOf(s).avg_pct !== null ? `${termOf(s).avg_pct}%` : '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center font-semibold text-gray-900 dark:text-white">{{ termOf(s).graded ? termOf(s).avg_weight : '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center">
                    <span v-if="termOf(s).graded && termOf(s).grade" class="font-semibold text-gray-900 dark:text-white">{{ termOf(s).grade }}</span>
                    <span v-else-if="termOf(s).missed" class="text-[10px] font-semibold text-rose-700 dark:text-rose-300 leading-tight whitespace-nowrap">Not graded</span>
                    <span v-else class="text-gray-400">-</span>
                  </td>
                  <td class="rc-cell px-3 py-2" :class="termOf(s).missed ? 'text-rose-700 dark:text-rose-300' : 'text-gray-600 dark:text-gray-300'">
                    <template v-if="termOf(s).missed"><b>Missed {{ termOf(s).missed }} assessment{{ termOf(s).missed === 1 ? '' : 's' }}</b></template>
                    <template v-else-if="termOf(s).grade">{{ LEVEL[termOf(s).grade!] || '-' }}</template>
                    <template v-else><span class="italic text-gray-500 dark:text-gray-400">Not yet assessed this term</span></template>
                  </td>
                </template>
                <td class="rc-cell px-2 py-2 text-center text-gray-500 dark:text-gray-400">{{ s.teacher_initials || '-' }}</td>
              </tr>
              <tr v-if="!report.subjects.length">
                <td :colspan="isYear ? report.terms.length + (report.terms.length > 1 ? 7 : 6) : 7" class="rc-cell px-3 py-8 text-center italic text-gray-500 dark:text-gray-400">No subjects on record for this {{ isYear ? 'year' : 'term' }}.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Totals bar -->
      <div class="totals-bar mt-4 print-color-exact text-white text-xs sm:text-sm rounded-xl px-5 py-3 flex flex-wrap items-center gap-x-8 gap-y-2 shadow-sm">
        <div><span class="block text-[10px] uppercase tracking-wide text-blue-200">Marks recorded</span><span class="font-bold text-base">{{ report.summary.assessments }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Average Score</span><span class="font-bold text-base">{{ report.summary.avg_pct !== null ? `${report.summary.avg_pct}%` : '-' }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">{{ isYear ? 'Year' : 'Overall' }} Av. Weight</span><span class="font-bold text-base">{{ headline.weight ?? '-' }} / {{ report.max_weight }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Performance Level</span><span class="font-bold text-base">{{ headline.level || '-' }}</span></div>
      </div>

      <!-- Term by term (a year) -->
      <template v-if="isYear && report.terms.length">
        <p class="rc-band">Term by Term</p>
        <div class="rc-frame">
          <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm border-collapse">
              <thead>
                <tr class="bg-indigo-500 text-white print-color-exact">
                  <th class="border border-indigo-600 px-3 py-2 text-left">Term</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Marks</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Overall Av. Weight</th>
                  <th class="border border-indigo-600 px-2 py-2 text-left">Performance Level</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Subjects graded</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="t in report.terms" :key="t.id">
                  <td class="rc-cell px-3 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ t.name }}</td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums text-gray-700 dark:text-gray-300">{{ marksIn(t.id) || '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center font-semibold text-gray-900 dark:text-white">{{ t.overall_avg_weight ?? '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-gray-700 dark:text-gray-300">{{ t.performance_level || '-' }}</td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums text-gray-700 dark:text-gray-300">{{ t.graded_subjects }} of {{ subjectsIn(t.id) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>

      <!-- Every mark -->
      <p class="rc-band">All Marks</p>
      <div class="rc-frame">
        <div class="overflow-x-auto">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-left whitespace-nowrap">Date</th>
                <th v-if="isYear" rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-left whitespace-nowrap">Term</th>
                <th colspan="2" class="border border-indigo-600 px-2 py-1 text-center">Assessment</th>
                <th rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-center whitespace-nowrap">Type</th>
                <th rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-center whitespace-nowrap">Score</th>
                <th rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-center whitespace-nowrap">%</th>
                <th rowspan="2" class="border border-indigo-600 px-2 py-1.5 text-left whitespace-nowrap">Remark</th>
              </tr>
              <tr class="bg-indigo-600 text-white text-[11px] print-color-exact">
                <th class="border border-indigo-700 px-2 py-1 text-left font-semibold">Subject</th>
                <th class="border border-indigo-700 px-2 py-1 text-left font-semibold">Topic</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="s in subjectsWithMarks" :key="s.subject_id">
                <tr v-for="(r, i) in s.items" :key="i">
                  <td class="rc-cell px-2 py-1 whitespace-nowrap text-gray-600 dark:text-gray-400 tabular-nums">{{ shortDate(r.date) }}</td>
                  <td v-if="isYear" class="rc-cell px-2 py-1 whitespace-nowrap text-gray-600 dark:text-gray-400">{{ termName(r.term_id) }}</td>
                  <td v-if="i === 0" :rowspan="s.items.length" class="rc-cell rc-subject px-2 py-1 align-top">
                    <span class="block font-semibold text-gray-900 dark:text-white whitespace-nowrap">{{ s.subject_name }}</span>
                    <span class="block text-[10px] leading-snug text-gray-500 dark:text-gray-400">{{ doneIn(s) }} assessment{{ doneIn(s) === 1 ? '' : 's' }} done{{ s.items.length > doneIn(s) ? `, ${s.items.length - doneIn(s)} missed` : '' }}<template v-if="avgOf(s) !== null"><br>average score {{ avgOf(s) }}%</template></span>
                  </td>
                  <td class="rc-cell px-2 py-1 text-[11.5px] leading-snug text-gray-800 dark:text-gray-200">
                    <template v-if="r.topic">
                      <span class="block">{{ listCase(r.topic) }}</span>
                    </template>
                    <span v-else class="italic text-gray-600 dark:text-gray-400">{{ r.title }}</span>
                  </td>
                  <td class="rc-cell px-2 py-1 text-center whitespace-nowrap text-gray-600 dark:text-gray-400">{{ r.kind }}</td>
                  <td class="rc-cell px-2 py-1 text-center whitespace-nowrap tabular-nums text-gray-700 dark:text-gray-300">{{ r.score !== null && r.out_of ? `${+r.score.toFixed(1)}/${+r.out_of.toFixed(1)}` : '-' }}</td>
                  <td class="rc-cell px-2 py-1 text-center tabular-nums" :class="scoreClass(r.percentage)">{{ r.percentage !== null ? `${r.percentage}%` : '-' }}</td>
                  <td class="rc-cell px-2 py-1 whitespace-nowrap" :class="r.missed || r.percentage === null ? 'font-semibold text-rose-700 dark:text-rose-300' : 'text-gray-700 dark:text-gray-300'">
                    {{ r.missed || r.percentage === null ? 'Missed' : levelOfPct(r.percentage) }}
                  </td>
                </tr>
              </template>
              <tr v-if="!subjectsWithMarks.length">
                <td :colspan="isYear ? 8 : 7" class="rc-cell px-3 py-8 text-center italic text-gray-500 dark:text-gray-400">No marks recorded for this {{ isYear ? 'year' : 'term' }} yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <p class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">Remark: the level each mark reaches (80% or more Exceptional, 70% Outstanding, 60% Satisfactory, 50% Basic, below 50% Elementary). Online work counts once it is marked and returned. Exams (written in class, with the marks typed in by the teacher) count once their marks are entered.</p>

      <!-- Definitions & Result Key -->
      <div class="pdf-keep grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5 text-[11px] sm:text-xs">
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl p-4 space-y-2 text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-900/40">
          <p class="text-xs font-semibold text-gray-700 dark:text-gray-200 uppercase tracking-wide mb-1">Definitions</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Weight:</strong> a 1-{{ report.max_weight }} competency rating derived from the score on each assessment{{ report.class_level ? ` (${report.class_level} scale)` : '' }}.</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Av. Weight:</strong> the average of a subject's assessment weights{{ isYear ? ' over the whole year' : '' }}, as on the report card.</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Not graded:</strong> a subject with a missed assessment in the term is not graded on that term's report card.</p>
          <p v-if="isYear && report.terms.length > 1"><strong class="text-gray-800 dark:text-gray-200">Progress:</strong> how the subject's average moved from the first term with marks to the latest one: &#9650; up, &#9660; down. A change of less than 3% is shown as steady.</p>
        </div>
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl overflow-hidden self-start">
          <table class="w-full text-[11px] sm:text-xs border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Weight Range</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Level</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-center">Grade</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in resultKey" :key="row.grade" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
                <td class="rc-cell px-2 py-1.5 text-gray-600 dark:text-gray-300">{{ row.range }}</td>
                <td class="rc-cell px-2 py-1.5 text-gray-600 dark:text-gray-300">{{ row.level }}</td>
                <td class="rc-cell px-2 py-1.5 text-center font-semibold text-gray-900 dark:text-white">{{ row.grade }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Footer -->
      <div class="flex flex-wrap items-center justify-between gap-2 mt-6 pt-3 border-t-2 border-dashed border-gray-300 dark:border-gray-600 text-[11px] text-gray-500 dark:text-gray-500">
        <span>As at {{ formatDate(report.generated_at) }}</span>
        <span class="tusome-sign">Prepared on <b>Tusome<span class="tusome-dot">.</span></b> &middot; Online learning platform</span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import type { MarksReport, MarksReportSubject, MarksReportTermResult } from '@/types/reportCard'
import { resolveAssetUrl } from '@/utils/url'
import ReportHeader from './ReportHeader.vue'
import { sentenceCase } from '@/utils/grades'
// "AIR; ENVIRONMENT AND POLLUTION" -> "Air; Environment and pollution"
const listCase = (s: string) => s.split('; ').map(sentenceCase).join('; ')

const props = defineProps<{ report: MarksReport }>()

const isYear = computed(() => props.report.scope === 'year')
const yearName = computed(() => props.report.terms[0]?.academic_year || props.report.title.replace(/^Academic year\s*/, ''))
const subtitle = computed(() => isYear.value
  ? `Academic year ${yearName.value}${props.report.terms.length ? ` · ${props.report.terms.map(t => t.name).join(', ')}` : ''}`
  : props.report.title)

const BLANK: MarksReportTermResult = { count: 0, missed: 0, avg_pct: null, avg_weight: null, grade: null, graded: false }
const termOf = (s: MarksReportSubject): MarksReportTermResult => s.terms[props.report.terms[0]?.id] ?? BLANK
const LEVEL: Record<string, string> = { A: 'Exceptional', B: 'Outstanding', C: 'Satisfactory', D: 'Basic', E: 'Elementary' }

// the headline: a term's overall result as on its report card; a year's from every mark
const headline = computed(() => isYear.value
  ? { weight: props.report.summary.avg_weight, level: props.report.summary.performance_level }
  : { weight: props.report.terms[0]?.overall_avg_weight ?? null, level: props.report.terms[0]?.performance_level ?? null })

const subjectsWithMarks = computed(() => props.report.subjects.filter(s => s.items.length))
const avgOf = (s: MarksReportSubject) => {
  const done = s.items.filter(i => !i.missed && i.percentage !== null)
  return done.length ? Math.round((done.reduce((a, i) => a + (i.percentage as number), 0) / done.length) * 10) / 10 : null
}
const doneIn = (s: MarksReportSubject) => s.items.filter(i => !i.missed && i.percentage !== null).length
const marksIn = (termId: number) => props.report.subjects.reduce((a, s) => a + (s.terms[termId]?.count ?? 0), 0)
const subjectsIn = (termId: number) => props.report.subjects.filter(s => (s.terms[termId]?.count ?? 0) > 0 || (s.terms[termId]?.missed ?? 0) > 0).length
const termName = (id: number) => props.report.terms.find(t => t.id === id)?.name || ''

// Mirrors ReportCardGradingService::GRADE_BANDS (as ReportCard.vue's result key)
const RESULT_KEYS: Record<number, { range: string; level: string; grade: string }[]> = {
  5: [
    { range: '4.6-5.0', level: 'Exceptional', grade: 'A' },
    { range: '3.7-4.5', level: 'Outstanding', grade: 'B' },
    { range: '2.8-3.6', level: 'Satisfactory', grade: 'C' },
    { range: '1.9-2.7', level: 'Basic', grade: 'D' },
    { range: '1.0-1.8', level: 'Elementary', grade: 'E' },
  ],
  3: [
    { range: '2.8-3.0', level: 'Exceptional', grade: 'A' },
    { range: '2.2-2.7', level: 'Outstanding', grade: 'B' },
    { range: '1.7-2.1', level: 'Satisfactory', grade: 'C' },
    { range: '1.1-1.6', level: 'Basic', grade: 'D' },
    { range: '0.0-1.0', level: 'Elementary', grade: 'E' },
  ],
}
const resultKey = computed(() => RESULT_KEYS[props.report.max_weight] || RESULT_KEYS[5])

// The new curriculum has no "failed": every mark gets the level it reaches (the score bands of
// ReportCardGradingService::getPerformanceLevel, as on the LOA / AOI / EOC reports)
const levelOfPct = (p: number) => (p >= 80 ? 'Exceptional' : p >= 70 ? 'Outstanding' : p >= 60 ? 'Satisfactory' : p >= 50 ? 'Basic' : 'Elementary')

// a subject's move from the first term with marks to the latest one, in percentage points
const progressOf = (s: MarksReportSubject): number | null => {
  const pcts = props.report.terms.map(t => s.terms[t.id]?.avg_pct).filter((v): v is number => v !== null && v !== undefined)
  return pcts.length >= 2 ? Math.round((pcts[pcts.length - 1] - pcts[0]) * 10) / 10 : null
}

// The year told the way a parent asks about it, from the figures on this report only
const learnerFirst = computed(() => {
  const n = String(props.report.student.first_name || '').trim()
  return n ? n.charAt(0).toUpperCase() + n.slice(1).toLowerCase() : 'The learner'
})
const parentNotes = computed(() => {
  const r = props.report
  const out: { label: string; text: string }[] = []
  if (r.summary.performance_level) {
    out.push({ label: 'Overall:', text: `${learnerFirst.value} worked at the ${r.summary.performance_level} level over the year${r.summary.avg_weight !== null ? ` (average weight ${r.summary.avg_weight} of ${r.max_weight})` : ''}.` })
  }
  const weighed = r.terms.filter(t => t.overall_avg_weight !== null)
  if (weighed.length >= 2) {
    const a = weighed[0], b = weighed[weighed.length - 1]
    const d = (b.overall_avg_weight as number) - (a.overall_avg_weight as number)
    out.push({
      label: 'Across the terms:',
      text: d >= 0.1
        ? `improved from ${a.overall_avg_weight} in ${a.name} to ${b.overall_avg_weight} in ${b.name}. Well done; keep it up.`
        : d <= -0.1
          ? `went from ${a.overall_avg_weight} in ${a.name} to ${b.overall_avg_weight} in ${b.name}. More revision at home and talking with the teachers will help.`
          : `stayed steady, about ${b.overall_avg_weight} each term.`,
    })
  }
  const withYear = r.subjects.filter(s => s.year)
  const best = [...withYear].sort((x, y) => y.year!.avg_pct - x.year!.avg_pct).slice(0, 2).filter(s => s.year!.avg_pct >= 50)
  if (best.length) out.push({ label: 'Strongest:', text: `${best.map(s => `${s.subject_name} (${s.year!.avg_pct}%)`).join(' and ')}.` })
  const support = withYear.filter(s => s.year!.grade === 'D' || s.year!.grade === 'E').sort((x, y) => x.year!.avg_pct - y.year!.avg_pct).slice(0, 3)
  if (support.length) out.push({ label: 'Needs more support:', text: `${support.map(s => `${s.subject_name} (${s.year!.avg_pct}%)`).join(', ')}. Regular revision of the notes and asking the teacher about what is not clear will help.` })
  if (r.summary.missed > 0) out.push({ label: 'Missed work:', text: `${r.summary.missed} assessment${r.summary.missed === 1 ? ' was' : 's were'} missed this year. Every assessment must be done for a subject to be graded.` })
  return out
})

const scoreClass = (v: number | null) => (v === null ? 'text-gray-400' : 'font-semibold text-gray-900 dark:text-white')
const shortDate = (d: string) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '-')
const formatDate = (s: string) => new Date(s).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
// the running line on every PDF page
const pdfTitle = computed(() => `${props.report.student.first_name} ${props.report.student.last_name} · Marks · ${isYear.value ? `Year ${yearName.value}` : props.report.title.replace(' · ', ' ')} · ${props.report.school?.school_name || ''}`)

const rootEl = ref<HTMLElement | null>(null)
defineExpose({ rootEl })
</script>

<style scoped src="./reportShared.css"></style>
<style scoped>
/* the parent's summary: flat colours, no gradients */
.parent-box { border: 2px solid #c7d2fe; background: #f5f7ff; border-radius: 0.75rem; padding: 0.75rem 1rem; }
.parent-title { font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #3730a3; margin-bottom: 0.35rem; }
.parent-list { display: grid; gap: 0.25rem; font-size: 12px; color: #374151; line-height: 1.45; }
.parent-list b { color: #111827; }
.dark .parent-box { border-color: #3730a3; background: rgb(30 27 75 / 0.35); }
.dark .parent-title { color: #c7d2fe; }
.dark .parent-list { color: #d1d5db; }
.dark .parent-list b { color: #fff; }
</style>
