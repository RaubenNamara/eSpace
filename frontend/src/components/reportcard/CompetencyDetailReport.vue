<template>
  <!-- One learner's LOA / AOI / EOC report for a term, in the report card's design (ReportCard.vue) -->
  <div ref="rootEl" :data-pdf-title="pdfTitle" class="report-card relative bg-white dark:bg-gray-800 rounded-2xl shadow-md border-2 border-gray-300 dark:border-gray-700 overflow-hidden">

    <!-- Watermark -->
    <div v-if="report.school?.logo_path" class="pointer-events-none select-none absolute inset-0 flex items-center justify-center overflow-hidden z-0">
      <img :src="resolveAssetUrl(report.school.logo_path)" alt="" class="w-2/3 max-w-sm opacity-[0.07] dark:opacity-[0.05]">
    </div>

    <div class="relative z-10 p-5 sm:p-8">
      <ReportHeader
        :school="report.school"
        :student="report.student"
        :class-name="report.student.class_name"
        :stream-name="report.student.stream_name"
        :class-level="report.class_level"
        :title="CATEGORY_TITLES[report.category]"
        :subtitle="termLabel"
        :period="termLabel.replace(' · ', ' ')"
        side-title="Report"
        :side-rows="[
          { label: 'Type', value: report.category },
          { label: 'Assessments', value: report.summary.assessment_count },
          { label: `${report.category === 'EOC' ? 'Elements' : 'Topics'} assessed`, value: report.rows.length },
        ]"
      />

      <!-- Assessed items -->
      <p class="rc-band">Assessed Items &middot; {{ report.category === 'EOC' ? 'Elements' : 'Topics' }} &amp; Descriptors</p>
      <div class="rc-frame">
        <div class="overflow-x-auto">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-3 py-2 text-left whitespace-nowrap">Subject</th>
                <th class="border border-indigo-600 px-3 py-2 text-left">{{ report.category === 'EOC' ? 'Element' : 'Topic' }}</th>
                <th class="border border-indigo-600 px-3 py-2 text-left min-w-[200px] sm:min-w-[260px]">Descriptor / Remark</th>
                <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Score</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Grade</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!report.available">
                <td colspan="5" class="rc-cell px-3 py-8 text-center italic text-gray-500 dark:text-gray-400">
                  Not yet assessed this term &middot; no completed {{ report.category }} assessments for this learner.
                </td>
              </tr>
              <template v-else>
                <tr v-for="(row, idx) in report.rows" :key="`${row.subject_id}-${row.topic_id}`">
                  <td v-if="subjectRowSpan(idx) > 0" :rowspan="subjectRowSpan(idx)" class="rc-cell rc-subject px-3 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap align-top">{{ row.subject_name }}</td>
                  <td class="rc-cell px-3 py-2 text-gray-700 dark:text-gray-300">{{ row.topic_name }}</td>
                  <td class="rc-cell px-3 py-2 text-gray-600 dark:text-gray-300">{{ row.descriptor_text }}</td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums whitespace-nowrap" :class="scoreClass(row.percentage)">{{ row.percentage }}%</td>
                  <td class="rc-cell px-2 py-2 text-center">
                    <span class="grade-badge font-bold text-white shadow-sm print-color-exact" :class="gradeBg(row.status)">{{ row.status }}</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Totals bar -->
      <div v-if="report.available" class="totals-bar mt-4 print-color-exact text-white text-xs sm:text-sm rounded-xl px-5 py-3 flex flex-wrap items-center gap-x-8 gap-y-2 shadow-sm">
        <div><span class="block text-[10px] uppercase tracking-wide text-blue-200">Assessments</span><span class="font-bold text-base">{{ report.summary.assessment_count }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Average Score</span><span class="font-bold text-base">{{ report.summary.percentage }}%</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Performance Level</span><span class="font-bold text-base">{{ report.summary.performance_descriptor || '-' }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Grade</span><span class="font-bold text-base">{{ report.summary.status || '-' }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Weight</span><span class="font-bold text-base">{{ report.summary.weight ?? '-' }} / {{ report.max_weight }}</span></div>
      </div>

      <!-- Definitions & Result Key -->
      <div class="pdf-keep grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5 text-[11px] sm:text-xs">
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl p-4 space-y-2 text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-900/40">
          <p class="text-xs font-semibold text-gray-700 dark:text-gray-200 uppercase tracking-wide mb-1">Definitions</p>
          <p><strong class="text-gray-800 dark:text-gray-200">{{ report.category }}:</strong> {{ CATEGORY_DEFINITIONS[report.category] }}</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Score:</strong> the learner's average on the {{ report.category }} work in that {{ report.category === 'EOC' ? 'element' : 'topic' }}.</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Weight:</strong> a 1-{{ report.max_weight }} competency rating derived from the average score{{ report.class_level ? ` (${report.class_level} scale)` : '' }}.</p>
        </div>
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl overflow-hidden self-start">
          <table class="w-full text-[11px] sm:text-xs border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Score Range</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Level</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-center">Grade</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in STATUS_KEY" :key="row.grade" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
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
        <span>Generated {{ formatDate(report.generated_at) }}</span>
        <span class="tusome-sign">Prepared on <b>Tusome<span class="tusome-dot">.</span></b> &middot; Online learning platform</span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { gradeBg } from '@/utils/grades'
import { ref, computed } from 'vue'
import type { CompetencyDetailReport } from '@/types/reportCard'
import { resolveAssetUrl } from '@/utils/url'
import ReportHeader from './ReportHeader.vue'

const props = defineProps<{ report: CompetencyDetailReport }>()

// Consecutive rows sharing a subject (already grouped by CompetencyReportService's
// `ORDER BY subject, topic`) render the subject cell once via rowspan instead of repeating it
// on every topic row. Returns the span for the first row of a group, 0 for the rest (skip cell).
function subjectRowSpan(idx: number): number {
  const rows = props.report.rows
  if (idx > 0 && rows[idx - 1].subject_id === rows[idx].subject_id) return 0
  let span = 1
  while (idx + span < rows.length && rows[idx + span].subject_id === rows[idx].subject_id) span++
  return span
}

const CATEGORY_TITLES: Record<string, string> = {
  LOA: 'Learning Outcome Assessment Report',
  AOI: 'Activity of Integration Report',
  EOC: 'Elements of Construct Report',
}

const CATEGORY_DEFINITIONS: Record<string, string> = {
  LOA: 'an assessment of specific learning outcomes the learner is expected to demonstrate for a topic.',
  AOI: 'an assessment of how well the learner integrates and applies what was learned to a competence.',
  EOC: 'an end-of-cycle assessment analysing the learner\'s strengths and weaknesses across topics.',
}

// Direct percentage bands (ReportCardGradingService::getPerformanceLevel), not the report card's
// weight-averaged scale - LOA/AOI/EOC grade from the raw average percentage.
const STATUS_KEY = [
  { range: '80-100%', level: 'Exceptional', grade: 'A' },
  { range: '70-79.99%', level: 'Outstanding', grade: 'B' },
  { range: '60-69.99%', level: 'Satisfactory', grade: 'C' },
  { range: '50-59.99%', level: 'Basic', grade: 'D' },
  { range: '0-49.99%', level: 'Elementary', grade: 'E' },
]

const termLabel = computed(() => `${props.report.term.name}${props.report.term.academic_year ? ` · ${props.report.term.academic_year}` : ''}`)
const formatDate = (dateString: string) => new Date(dateString).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const scoreClass = (v: number | null) => (v === null ? 'text-gray-400' : v < 50 ? 'font-semibold text-rose-700 dark:text-rose-300' : 'font-semibold text-gray-900 dark:text-white')
// the running line on every PDF page
const pdfTitle = computed(() => `${props.report.student.first_name} ${props.report.student.last_name} · ${props.report.category} · ${termLabel.value.replace(' · ', ' ')} · ${props.report.school?.school_name || ''}`)

const rootEl = ref<HTMLElement | null>(null)
defineExpose({ rootEl })
</script>

<style scoped src="./reportShared.css"></style>
