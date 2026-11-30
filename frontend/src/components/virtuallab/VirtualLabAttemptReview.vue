<template>
  <!-- One student's Virtual Lab work for the admin or a HOD, read only: their work with the
       teacher's canvas marking on it, and their answers with the marks and feedback given. -->
  <div class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-end sm:items-center justify-center z-[9999] p-0 sm:p-4 lg:p-6" @click.self="$emit('close')">
    <div class="bg-white dark:bg-gray-800 rounded-t-2xl sm:rounded-2xl shadow-2xl w-full sm:max-w-3xl lg:max-w-5xl xl:max-w-6xl h-[94dvh] sm:h-auto sm:max-h-[92vh] flex flex-col overflow-hidden">
      <div class="relative flex-shrink-0 px-4 sm:px-6 pt-4 sm:pt-5 pb-3.5 border-b border-gray-100 dark:border-gray-700 space-y-3">
        <button @click="$emit('close')" aria-label="Close" class="absolute right-3 top-3 sm:right-4 sm:top-4 w-8 h-8 flex items-center justify-center rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2.5 pr-9">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="w-9 h-9 flex-shrink-0 rounded-full bg-indigo-600 text-white text-sm font-bold flex items-center justify-center">{{ (attempt.student_name || '?').trim().charAt(0).toUpperCase() }}</span>
            <div class="min-w-0">
              <h2 class="text-sm sm:text-[15px] font-semibold text-gray-900 dark:text-white leading-tight truncate">{{ attempt.student_name }}</h2>
              <p class="text-[11px] sm:text-xs text-gray-500 dark:text-gray-400 truncate">{{ [attempt.admission_number, context].filter(Boolean).join(' · ') }}</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-1">
            <span class="inline-flex items-baseline gap-1 rounded-md bg-gray-50 dark:bg-gray-950/40 border border-gray-100 dark:border-gray-700 px-1.5 py-0.5"><strong class="text-[11px] font-bold text-gray-800 dark:text-gray-100">{{ attempt.steps_completed }}/{{ attempt.total_steps }}</strong><span class="text-[10px] text-gray-400">Steps</span></span>
            <span class="inline-flex items-baseline gap-1 rounded-md bg-gray-50 dark:bg-gray-950/40 border border-gray-100 dark:border-gray-700 px-1.5 py-0.5"><strong class="text-[11px] font-bold text-green-600 dark:text-green-400">{{ attempt.correct_actions }}</strong><span class="text-[10px] text-gray-400">Correct</span></span>
            <span class="inline-flex items-baseline gap-1 rounded-md bg-gray-50 dark:bg-gray-950/40 border border-gray-100 dark:border-gray-700 px-1.5 py-0.5"><strong class="text-[11px] font-bold text-red-500 dark:text-red-400">{{ attempt.wrong_actions }}</strong><span class="text-[10px] text-gray-400">Incorrect</span></span>
            <span class="inline-flex items-baseline gap-1 rounded-md bg-gray-50 dark:bg-gray-950/40 border border-gray-100 dark:border-gray-700 px-1.5 py-0.5"><strong class="text-[11px] font-bold text-gray-800 dark:text-gray-100">{{ Math.round((attempt.time_spent_seconds || 0) / 60) }}m</strong><span class="text-[10px] text-gray-400">Time</span></span>
          </div>
          <span class="sm:ml-auto inline-flex items-center rounded-full px-3 py-1 text-sm font-bold tabular-nums" :class="attempt.score !== null ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-100 dark:bg-rose-900/30 dark:text-rose-300 dark:ring-rose-800' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300'">
            {{ attempt.score !== null ? `${fmt(attempt.score)} / ${fmt(attempt.max_marks)}` : attempt.status === 'in_progress' ? 'Not handed in' : 'Not marked yet' }}
          </span>
        </div>
        <div class="flex gap-1 bg-gray-100 dark:bg-gray-900/40 rounded-lg p-1 w-full sm:w-auto sm:inline-flex" role="tablist" aria-label="Review">
          <button v-for="t in TABS" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" @click="tab = t.key" class="flex-1 sm:flex-none px-3 py-1.5 text-xs font-semibold rounded-md whitespace-nowrap transition-colors" :class="tab === t.key ? 'bg-white dark:bg-gray-700 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'">{{ t.label }}</button>
        </div>
      </div>

      <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-6 py-5">
        <!-- The student's work with the teacher's canvas marking on it -->
        <template v-if="tab === 'work'">
          <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
            {{ markedSheets ? `The teacher's marks (ticks, crosses and notes) are drawn on ${markedSheets} ${markedSheets === 1 ? 'sheet' : 'sheets'} below. View only.` : 'The teacher has not marked on this work with the pen yet. View only.' }}
          </p>
          <VirtualLabMarking :key="attempt.id" :attempt="attempt" :saved="attempt.marking_annotations || []" readonly>
            <template #aside="{ section }">
              <div v-if="section.questionId && answerFor(section.questionId)" class="flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 dark:bg-gray-950/40 border border-gray-100 dark:border-gray-700 px-3 py-2 text-sm">
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">Marks</span>
                <strong class="text-gray-900 dark:text-white">{{ answerFor(section.questionId)!.marks_awarded ?? '-' }}</strong>
                <span class="text-gray-500 dark:text-gray-400">/ {{ section.marks }}</span>
                <span v-if="answerFor(section.questionId)!.feedback" class="text-gray-700 dark:text-gray-200">· {{ answerFor(section.questionId)!.feedback }}</span>
              </div>
            </template>
          </VirtualLabMarking>
        </template>

        <!-- Answers, readings and the teacher's feedback in words -->
        <div v-else class="max-w-3xl mx-auto space-y-5 text-sm">
          <div class="rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 px-4 py-3">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-300 mb-1">Teacher's feedback</p>
            <p class="text-amber-900 dark:text-amber-100 whitespace-pre-line">{{ attempt.teacher_feedback || 'No overall feedback written yet.' }}</p>
          </div>

          <div v-if="measurements.length">
            <p class="font-semibold text-gray-700 dark:text-gray-300 mb-1">Measurements</p>
            <div class="flex flex-wrap gap-2">
              <span v-for="m in measurements" :key="m.id" class="px-2.5 py-1 text-xs font-medium rounded-full bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">{{ m.label }}: {{ m.value }}{{ m.unit }}</span>
            </div>
          </div>

          <div v-if="resultRows.length">
            <p class="font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Results table</p>
            <div class="overflow-x-auto">
              <table class="w-full text-sm border-collapse border border-gray-300 dark:border-gray-600">
                <thead>
                  <tr class="bg-indigo-50 dark:bg-indigo-900/30 text-left text-gray-800 dark:text-gray-100">
                    <th v-for="col in resultCols" :key="col" class="border border-gray-300 dark:border-gray-600 px-3 py-2 font-semibold" :class="RESULT_COLUMN_LABELS[col] ? '' : 'capitalize'">{{ resultColumnLabel(col) }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in resultRows" :key="row.id" class="odd:bg-white even:bg-gray-50 dark:odd:bg-gray-800 dark:even:bg-gray-900/40">
                    <td v-for="col in resultCols" :key="col" class="border border-gray-300 dark:border-gray-600 px-3 py-2 text-gray-800 dark:text-gray-100" :class="resultCellClass(col, row.extra?.[col])">{{ resultCell(col, row.extra?.[col]) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div v-if="attempt.observations.length">
            <p class="font-semibold text-gray-700 dark:text-gray-300 mb-1">Observations</p>
            <p v-for="(o, i) in attempt.observations" :key="i" class="text-gray-600 dark:text-gray-300 italic bg-gray-50 dark:bg-gray-950/40 rounded-lg p-2.5 mb-1.5">{{ o.text }}</p>
          </div>

          <div v-if="attempt.answers.length" class="space-y-2">
            <p class="font-semibold text-gray-700 dark:text-gray-300">Answers</p>
            <div v-for="a in attempt.answers" :key="a.question_id" class="bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3 space-y-1.5">
              <p class="text-xs text-gray-500 dark:text-gray-400">{{ a.question_text }} <span class="text-gray-400">({{ fmt(a.question_marks) }} marks)</span></p>
              <p class="text-gray-800 dark:text-gray-100 whitespace-pre-line">{{ a.answer_text || 'No answer' }}</p>
              <p class="text-xs">
                <span class="font-semibold text-gray-600 dark:text-gray-300">Marks: {{ a.marks_awarded ?? '-' }} / {{ fmt(a.question_marks) }}</span>
                <span v-if="a.feedback" class="text-gray-600 dark:text-gray-300"> · {{ a.feedback }}</span>
              </p>
            </div>
          </div>

          <div v-if="attempt.conclusion_text">
            <p class="font-semibold text-gray-700 dark:text-gray-300 mb-1">Conclusion</p>
            <p class="text-gray-700 dark:text-gray-200 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-2.5 whitespace-pre-line">{{ attempt.conclusion_text }}</p>
          </div>

          <p v-if="!measurements.length && !resultRows.length && !attempt.observations.length && !attempt.answers.length && !attempt.conclusion_text" class="text-center text-gray-400 py-6">Nothing written or recorded yet.</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import type { AttemptDetail } from '@/types/virtualLab'
import VirtualLabMarking from './VirtualLabMarking.vue'
import { RESULT_COLUMN_LABELS, resultColumnLabel, resultCell, resultCellClass } from './resultColumns'

const props = defineProps<{
  attempt: AttemptDetail
  /** class, department and who published it, shown under the name */
  context?: string
}>()
defineEmits<{ close: [] }>()

const TABS = [
  { key: 'work', label: 'Marked work' },
  { key: 'answers', label: 'Answers & feedback' },
] as const
const tab = ref<(typeof TABS)[number]['key']>('work')

const fmt = (n: number | string | null | undefined) => (n === null || n === undefined ? '-' : String(Number(n)))
const answerFor = (questionId: number) => props.attempt.answers.find(a => a.question_id === questionId)
const markedSheets = computed(() => (props.attempt.marking_annotations || []).filter(m => (m.annotation?.objects?.length || 0) > 0).length)
const measurements = computed(() => props.attempt.notebook.filter(n => n.entry_type === 'measurement'))
const resultRows = computed(() => props.attempt.notebook.filter(n => n.entry_type === 'result_row'))
const resultCols = computed(() => Object.keys(resultRows.value[0]?.extra || {}))
</script>
