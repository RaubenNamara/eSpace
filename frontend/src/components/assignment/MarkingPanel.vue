<template>
  <div class="marking-panel">
    <div class="marking-panel__release-header">
      <span class="marking-panel__eyebrow">Release feedback</span>
      <span
        class="marking-panel__visibility-badge"
        :class="status === 'returned' ? 'marking-panel__visibility-badge--visible' : 'marking-panel__visibility-badge--hidden'"
      >
        {{ status === 'returned' ? 'Visible to learner' : 'Not yet visible' }}
      </span>
    </div>

    <h3 class="marking-panel__title">{{ allPractical || inline ? 'Scores' : 'Score and comment' }}</h3>

    <!-- inline: each question's score and comment sit on its question in the answer sheet; here
         just the scores so far, a click away from the question -->
    <div v-if="inline" class="marking-panel__overview">
      <button
        v-for="(question, index) in questions"
        :key="question.id"
        type="button"
        class="marking-panel__overview-item"
        :class="{ 'marking-panel__overview-item--done': isScored(question), 'marking-panel__overview-item--missing': (showMissing && !isScored(question)) || !!marksError[question.id] }"
        :title="`Go to Q${index + 1}`"
        @click="goToQuestion(question.id)"
      >
        <span>Q{{ index + 1 }}</span>
        <strong>{{ marksError[question.id] ? '!' : marksInput[question.id] === null || marksInput[question.id] === undefined ? '-' : fmtMarks(marksInput[question.id]!) }}<span class="marking-panel__max">/{{ fmtMarks(questionMax(question)) }}</span></strong>
      </button>
    </div>

    <div class="marking-panel__questions" :class="{ 'marking-panel__questions--inline': inline }">
      <Teleport v-for="(question, index) in questions" :key="question.id" defer :to="`#mark-slot-${question.id}`" :disabled="!inline">
      <div
        class="marking-panel__question"
        :class="{ 'marking-panel__float': inline, 'marking-panel__question--missing': (showMissing && !isScored(question)) || !!marksError[question.id] }"
        :data-score-for="question.id"
      >
        <p v-if="!inline && curriculumLabel(question)" class="marking-panel__curriculum-label">{{ curriculumLabel(question) }}</p>
        <!-- An ICT practical is scored beside the work (Open and mark); here it only shows -->
        <template v-if="isPractical(question)">
          <div class="marking-panel__question-header">
            <span>{{ inline ? 'Score' : `Q${index + 1}` }} <span class="marking-panel__max">/ {{ fmtMarks(questionMax(question)) }}</span></span>
            <strong class="marking-panel__practical-score">{{ practicalScore(question) === null ? '-' : fmtMarks(practicalScore(question)!) }}</strong>
          </div>
          <p v-if="feedbackInput[question.id]" class="marking-panel__practical-comment">{{ feedbackInput[question.id] }}</p>
          <p class="marking-panel__practical-note">{{ practicalScore(question) === null ? 'Not scored yet - use Open and mark on the work.' : 'Scored in Open and mark.' }}</p>
        </template>
        <!-- inline: a small score box in the corner of the learner's sheet, with a comment if wanted -->
        <template v-else-if="inline">
          <div v-if="commentOpen[question.id]" class="marking-panel__float-comment">
            <div class="marking-panel__float-comment-head">
              <span>Comment</span>
              <button
                type="button"
                class="marking-panel__float-close"
                aria-label="Close the comment (what you wrote is kept)"
                title="Close"
                @click="commentOpen[question.id] = false"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
              </button>
            </div>
            <textarea
              v-model="feedbackInput[question.id]"
              :disabled="locked"
              class="marking-panel__question-feedback"
              rows="3"
              placeholder="Comment for this question..."
              @input="onQuestionFeedbackInput(question.id)"
            ></textarea>
            <CommentChips v-if="!locked" :current="feedbackInput[question.id] || ''" :show="2" @insert="t => addComment(question.id, t)" />
          </div>
          <div class="marking-panel__float-row">
            <span class="marking-panel__float-label">Score<span class="marking-panel__required" title="Required">*</span></span>
            <input
              type="number"
              min="0"
              :max="questionMax(question)"
              step="0.5"
              :value="marksInput[question.id]"
              :disabled="locked"
              required
              placeholder="-"
              :aria-invalid="!!marksError[question.id] || (showMissing && !isScored(question))"
              :aria-label="`Score for Q${index + 1}, out of ${fmtMarks(questionMax(question))}`"
              class="marking-panel__float-input bg-transparent"
              @input="onMarksInput(question.id, ($event.target as HTMLInputElement).value)"
            >
            <button
              type="button"
              class="marking-panel__float-comment-btn"
              :class="{ 'marking-panel__float-comment-btn--has': !!(feedbackInput[question.id] || '').trim() }"
              :aria-expanded="!!commentOpen[question.id]"
              :title="commentOpen[question.id] ? 'Hide the comment' : (feedbackInput[question.id] || '').trim() ? 'Edit the comment' : 'Add a comment'"
              @click="commentOpen[question.id] = !commentOpen[question.id]"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5M21 12a9 9 0 01-13.5 7.8L3 21l1.2-4.5A9 9 0 1121 12z" /></svg>
              <span>Comment</span>
            </button>
          </div>
          <p v-if="aiMark[question.id] && isScored(question)" class="marking-panel__ai">{{ aiNote(question.id) }}</p>
          <p v-if="marksError[question.id]" class="marking-panel__float-missing" role="alert">{{ marksError[question.id] }}</p>
          <p v-else-if="showMissing && !isScored(question)" class="marking-panel__float-missing">Required: give a score (0 if nothing is right)</p>
        </template>
        <template v-else>
        <div class="marking-panel__question-header">
          <span>{{ inline ? 'Score' : `Q${index + 1}` }} <span class="marking-panel__max">/ {{ fmtMarks(questionMax(question)) }}</span><span class="marking-panel__required" title="Required">*</span></span>
          <span v-if="marksError[question.id]" class="marking-panel__missing-note" role="alert">{{ marksError[question.id] }}</span>
          <span v-else-if="showMissing && !isScored(question)" class="marking-panel__missing-note">Give a score (0 if nothing is right)</span>
          <input
            type="number"
            min="0"
            :max="questionMax(question)"
            step="0.5"
            :value="marksInput[question.id]"
            :disabled="locked"
            required
            :aria-invalid="!!marksError[question.id] || (showMissing && !isScored(question))"
            :aria-label="`Score for Q${index + 1}, out of ${fmtMarks(questionMax(question))}`"
            class="marking-panel__marks-input"
            @input="onMarksInput(question.id, ($event.target as HTMLInputElement).value)"
          >
        </div>
        <textarea
          v-model="feedbackInput[question.id]"
          :disabled="locked"
          class="marking-panel__question-feedback"
          rows="2"
          placeholder="Feedback for this question..."
          @input="onQuestionFeedbackInput(question.id)"
        ></textarea>
        <CommentChips v-if="!locked" :current="feedbackInput[question.id] || ''" @insert="t => addComment(question.id, t)" />
        </template>
      </div>
      </Teleport>
    </div>

    <div class="marking-panel__summary">
      <div><span>Total</span><strong>{{ fmtMarks(summary.marks_awarded) }} / {{ fmtMarks(summary.total_marks) }}</strong></div>
      <div><span>Percentage</span><strong>{{ summary.percentage }}%</strong></div>
      <div><span>Grade</span><strong>{{ summary.grade }}</strong></div>
    </div>

    <h3 class="marking-panel__title">General Feedback</h3>
    <textarea
      v-model="generalFeedback"
      :disabled="locked"
      class="marking-panel__general-feedback"
      rows="2"
      placeholder="Overall feedback for the student..."
      @input="onGeneralFeedbackInput"
    ></textarea>
    <CommentChips v-if="!locked" :current="generalFeedback" :show="2" @insert="addGeneralComment" />
    <div v-if="saveStatus" class="marking-panel__status">{{ saveStatus }}</div>

    <div class="marking-panel__actions">
      <span class="marking-panel__status-badge" :class="`marking-panel__status-badge--${status}`">{{ formatStatus(status) }}</span>
      <p v-if="status !== 'returned' && unscored.length" class="marking-panel__unscored">
        Still to score: {{ unscored.map(u => u.label).join(', ') }}
      </p>

      <button
        v-if="status !== 'returned'"
        class="marking-panel__btn marking-panel__btn--success"
        :disabled="finishing"
        @click="finishAndReturn"
      >
        {{ finishing ? 'Saving…' : 'Finish & return to student' }}
      </button>
      <button v-else class="marking-panel__btn marking-panel__btn--secondary" @click="reopen">
        Reopen Submission
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { fmtMarks } from '@/utils/marks'
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import type { AssignmentQuestion } from '@/types'
import { computeGradeSummary } from '@/utils/grading'
import { useToastStore } from '@/stores/toast'
import CommentChips from './CommentChips.vue'
import { QUESTION_MARKED, type QuestionMarked } from '@/components/practical/apps'
import { onBeforeUnmount } from 'vue'

const toast = useToastStore()

// ICT practicals (Word, Excel, PowerPoint, Access) are scored in their viewer, not here
const isPractical = (q: any) => !!q?.practical_app
const practicalScore = (q: any): number | null => {
  const v = marksInput.value[q.id]
  return v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v)
}
const allPractical = computed(() => props.questions.length > 0 && props.questions.every(isPractical))

interface MarkableQuestion extends AssignmentQuestion {
  // ai_marked: given by the AI and not yet confirmed or changed by a teacher (2: it was not sure)
  question_mark?: { marks_awarded: number | null; feedback?: string; ai_marked?: number | string } | null
  // Read-only curriculum context (see Teacher\MarkingController::getSubmissionForMarking()) -
  // absent for any question not linked to LOA/AOI/EOC curriculum data.
  curriculum_theme_branch?: string | null
  curriculum_topic_name?: string | null
  curriculum_learning_outcome_text?: string | null
}

interface Props {
  questions: MarkableQuestion[]
  assignmentId: number
  submissionId: number
  status: string
  totalMarks: number
  initialFeedback?: string
  /**
   * Put each question's score and comment on the question itself, in a #mark-slot-<question id>
   * box the page gives every question; the panel keeps the totals, general feedback and Finish.
   */
  inline?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  initialFeedback: '',
  inline: false,
})

// Every question needs a score (0 counts) before the script can be finished
const isScored = (q: MarkableQuestion) => {
  const v = marksInput.value[q.id]
  return !marksError.value[q.id] && v !== null && v !== undefined && !Number.isNaN(Number(v))
}
const unscored = computed(() => props.questions.map((q, i) => ({ q, label: `Q${i + 1}` })).filter(x => !isScored(x.q)))
const showMissing = ref(false)
// inline: which questions have their comment box open (open from the start where one is written)
const commentOpen = ref<Record<number, boolean>>({})

function goToQuestion(questionId: number) {
  const slot = document.getElementById(`mark-slot-${questionId}`)
  const card = (slot?.closest('[data-mark-question]') as HTMLElement | null) || slot
  card?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const emit = defineEmits<{
  (e: 'status-changed', status: string): void
}>()

const API_BASE = '/api'

const marksInput = ref<Record<number, number | null>>({})
const feedbackInput = ref<Record<number, string>>({})
const aiMark = ref<Record<number, number>>({})
const aiNote = (id: number) => (aiMark.value[id] === 2 ? 'AI mark, not sure: please check' : 'AI mark: check it')
const generalFeedback = ref(props.initialFeedback)
const saveStatus = ref('')

const locked = computed(() => props.status === 'returned')

props.questions.forEach(q => {
  const awarded = q.question_mark?.marks_awarded
  marksInput.value[q.id] = awarded === null || awarded === undefined ? null : Number(awarded)
  feedbackInput.value[q.id] = q.question_mark?.feedback || ''
  aiMark.value[q.id] = Number(q.question_mark?.ai_marked) || 0
})
props.questions.forEach(q => { commentOpen.value[q.id] = !!(q.question_mark?.feedback || '').trim() })

// a practical marked in its viewer (TeacherMarkingCanvas), or a question marked by the AI (AiMarkingCard)
const onPracticalMarked = (e: Event) => {
  const d = (e as CustomEvent<QuestionMarked>).detail
  if (d.submissionId !== Number(props.submissionId)) return
  // typed here while the AI was reading, and about to be saved: the teacher's stands
  if (d.ai && pendingMarks.has(d.questionId)) return
  marksInput.value[d.questionId] = d.marks
  marksError.value[d.questionId] = ''
  feedbackInput.value[d.questionId] = d.feedback
  aiMark.value[d.questionId] = d.ai || 0
  if (d.ai && d.feedback) commentOpen.value[d.questionId] = true
}
window.addEventListener(QUESTION_MARKED, onPracticalMarked)
onBeforeUnmount(() => window.removeEventListener(QUESTION_MARKED, onPracticalMarked))

// Purely informational, never read by the grading/marking logic itself (section 24: labels only).
function curriculumLabel(question: MarkableQuestion): string {
  const parts: string[] = []
  if (question.curriculum_theme_branch) parts.push(`Theme: ${question.curriculum_theme_branch}`)
  if (question.curriculum_topic_name) parts.push(`Topic: ${question.curriculum_topic_name}`)
  if (question.curriculum_learning_outcome_text) parts.push(`LO: ${question.curriculum_learning_outcome_text}`)
  return parts.join(' · ')
}

function questionMax(question: MarkableQuestion): number {
  if (question.question_type === 'scenario' && (question as any).sub_questions?.length) {
    return (question as any).sub_questions.reduce((sum: number, sq: any) => sum + Number(sq.marks || 0), 0)
  }
  return question.marks
}

const summary = computed(() => {
  const awarded = Object.entries(marksInput.value).reduce((sum: number, [id, m]) => sum + (marksError.value[Number(id)] ? 0 : (Number(m) || 0)), 0)
  return computeGradeSummary(awarded, props.totalMarks)
})

function formatStatus(status: string): string {
  const map: Record<string, string> = {
    submitted: 'Submitted',
    marking: 'Marking',
    graded: 'Marked',
    returned: 'Returned'
  }
  return map[status] || status
}

let marksTimeout: number | null = null

// A score is from 0 to what the question is worth. One out of range is shown, kept out of the
// totals and not saved; finishing waits until it is put right.
const marksError = ref<Record<number, string>>({})
function rangeError(question: MarkableQuestion | undefined, value: number | null): string {
  if (value === null || !question) return ''
  const max = Number(questionMax(question)) || 0
  if (Number.isNaN(value)) return 'Type a number'
  if (value < 0) return 'Can\'t be below 0'
  if (value > max + 1e-9) return `Too high: this question is out of ${fmtMarks(max)}`
  return ''
}
// a score saved before the range was checked (more than the question is worth): shown to correct
props.questions.forEach(q => { marksError.value[q.id] = rangeError(q, marksInput.value[q.id] ?? null) })
function onMarksInput(questionId: number, value: string) {
  const n = value.trim() === '' ? null : Number(value)
  const err = rangeError(props.questions.find(q => q.id === questionId), n)
  marksError.value[questionId] = err
  if (err) return
  marksInput.value[questionId] = n
  scheduleMarksSave(questionId)
}

function onQuestionFeedbackInput(questionId: number) {
  scheduleMarksSave(questionId)
}

// A comment from the bank goes on the end of what's already written
const joinComment = (current: string, text: string) => (current.trim() ? `${current.trim()} ${text}` : text)
function addComment(questionId: number, text: string) {
  feedbackInput.value[questionId] = joinComment(feedbackInput.value[questionId] || '', text)
  scheduleMarksSave(questionId)
}
function addGeneralComment(text: string) {
  generalFeedback.value = joinComment(generalFeedback.value, text)
  onGeneralFeedbackInput()
}

const pendingMarks = new Set<number>()

/** save every question with unsaved marks or feedback */
async function saveMarksNow(): Promise<boolean> {
  if (marksTimeout) { clearTimeout(marksTimeout); marksTimeout = null }
  const ids = [...pendingMarks]
  pendingMarks.clear()
  if (!ids.length) return true
  saveStatus.value = 'Saving…'
  try {
    for (const questionId of ids) {
      await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/marks`, {
        question_id: questionId,
        marks_awarded: marksInput.value[questionId],
        feedback: feedbackInput.value[questionId]
      })
    }
    saveStatus.value = 'Saved'
    return true
  } catch {
    ids.forEach(id => pendingMarks.add(id))
    saveStatus.value = 'Save failed'
    return false
  }
}

function scheduleMarksSave(questionId: number) {
  aiMark.value[questionId] = 0 // the teacher's now
  saveStatus.value = 'Unsaved changes'
  pendingMarks.add(questionId)
  if (marksTimeout) clearTimeout(marksTimeout)
  marksTimeout = window.setTimeout(() => { saveMarksNow() }, 1500)
}

let feedbackTimeout: number | null = null

let feedbackPending = false

async function saveGeneralFeedbackNow(): Promise<boolean> {
  if (feedbackTimeout) { clearTimeout(feedbackTimeout); feedbackTimeout = null }
  if (!feedbackPending) return true
  feedbackPending = false
  saveStatus.value = 'Saving…'
  try {
    await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/general-feedback`, {
      feedback: generalFeedback.value
    })
    saveStatus.value = 'Saved'
    return true
  } catch {
    feedbackPending = true
    saveStatus.value = 'Save failed'
    return false
  }
}

function onGeneralFeedbackInput() {
  saveStatus.value = 'Unsaved changes'
  feedbackPending = true
  if (feedbackTimeout) clearTimeout(feedbackTimeout)
  feedbackTimeout = window.setTimeout(() => { saveGeneralFeedbackNow() }, 1500)
}

/**
 * The one button: save anything still waiting, complete the marking, and give the script back
 * to the learner (what "Complete Marking" then "Return to Student" used to do).
 */
const finishing = ref(false)
async function finishAndReturn() {
  if (finishing.value) return
  const wrong = props.questions.map((q, i) => ({ q, label: `Q${i + 1}` })).filter(x => marksError.value[x.q.id])
  if (wrong.length) {
    toast.error(`A score is more than the question is worth: ${wrong.map(w => w.label).join(', ')}. Correct it first.`)
    if (props.inline) goToQuestion(wrong[0].q.id)
    window.setTimeout(() => document.querySelector<HTMLInputElement>(`[data-score-for="${wrong[0].q.id}"] input[type=number]`)?.focus({ preventScroll: true }), 400)
    return
  }
  if (unscored.value.length) {
    showMissing.value = true
    toast.error(`Give a score for every question first. Not scored: ${unscored.value.map(u => u.label).join(', ')}`)
    const first = unscored.value[0].q
    if (props.inline) goToQuestion(first.id)
    else document.querySelector<HTMLElement>(`[data-score-for="${first.id}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    window.setTimeout(() => document.querySelector<HTMLInputElement>(`[data-score-for="${first.id}"] input[type=number]`)?.focus({ preventScroll: true }), 400)
    return
  }
  finishing.value = true
  try {
    if (!(await saveMarksNow()) || !(await saveGeneralFeedbackNow())) {
      toast.error('Some marks could not be saved. Check your connection and try again.')
      return
    }
    if (props.status !== 'graded') {
      await axios.post(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/complete-marking`)
      emit('status-changed', 'graded')
    }
    await axios.post(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/return`)
    emit('status-changed', 'returned')
    toast.success('Marking finished - the learner can now see their script')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not finish the marking')
  } finally {
    finishing.value = false
  }
}

async function reopen() {
  try {
    await axios.post(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/reopen`)
    emit('status-changed', 'submitted')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Failed to reopen submission')
  }
}

watch(() => props.initialFeedback, (val) => {
  generalFeedback.value = val
})
</script>

<style scoped>
.marking-panel__ai {
  margin-top: 4px;
  font-size: 11px;
  font-weight: 600;
  color: #7c3aed;
}
.dark .marking-panel__ai {
  color: #c4b5fd;
}
.marking-panel__overview {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(64px, 1fr));
  gap: 6px;
}
.marking-panel__overview-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1px;
  padding: 6px 4px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #f9fafb;
  font-size: 11px;
  font-weight: 600;
  color: #6b7280;
  transition: border-color 0.15s, background-color 0.15s;
}
.marking-panel__overview-item strong {
  font-size: 14px;
  color: #111827;
  font-variant-numeric: tabular-nums;
}
.marking-panel__overview-item:hover {
  border-color: #a5b4fc;
  background: #eef2ff;
}
.marking-panel__overview-item--done {
  border-color: #a7f3d0;
  background: #ecfdf5;
}
.dark .marking-panel__overview-item {
  border-color: #374151;
  background: #111827;
  color: #9ca3af;
}
.dark .marking-panel__overview-item strong {
  color: #f3f4f6;
}
.marking-panel__overview-item--missing {
  border-color: #f87171;
  background: #fef2f2;
}
.dark .marking-panel__overview-item--done {
  border-color: #065f46;
  background: rgba(6, 95, 70, 0.2);
}
/* every question's box has gone to its question: no empty gap left here */
.marking-panel__questions--inline {
  display: none;
}
/* inline: the score box floating in the bottom-right corner of the learner's sheet */
.marking-panel__question.marking-panel__float {
  pointer-events: auto;
  width: max-content;
  max-width: min(360px, calc(100vw - 48px));
  padding: 8px 10px;
  border: 1px solid #c7d2fe;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 10px 30px -10px rgba(30, 41, 99, 0.35), 0 2px 6px rgba(15, 23, 42, 0.08);
}
.dark .marking-panel__question.marking-panel__float {
  border-color: #3730a3;
  background: #1f2937;
}
.marking-panel__float-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.marking-panel__float-label {
  font-size: 12px;
  font-weight: 700;
  color: #374151;
}
.dark .marking-panel__float-label {
  color: #d1d5db;
}
.marking-panel__float-input {
  width: 64px;
  padding: 6px 8px;
  border: 2px solid #a5b4fc;
  border-radius: 10px;
  font-size: 18px;
  font-weight: 700;
  text-align: center;
  color: #dc2626;
  font-variant-numeric: tabular-nums;
}
.marking-panel__float-input:focus {
  outline: none;
  border-color: #4f46e5;
  box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.2);
}
.dark .marking-panel__float-input {
  border-color: #4338ca;
  color: #f87171;
}
.marking-panel__float-comment-btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-left: 4px;
  padding: 6px 8px;
  border-radius: 9px;
  font-size: 12px;
  font-weight: 600;
  color: #4f46e5;
}
.marking-panel__float-comment-btn:hover {
  background: #eef2ff;
}
.marking-panel__float-comment-btn--has {
  background: #eef2ff;
}
.dark .marking-panel__float-comment-btn {
  color: #a5b4fc;
}
.dark .marking-panel__float-comment-btn:hover,
.dark .marking-panel__float-comment-btn--has {
  background: rgba(67, 56, 202, 0.25);
}
.marking-panel__float-comment {
  width: min(320px, calc(100vw - 72px));
  margin-bottom: 8px;
}
.marking-panel__float-comment-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 6px;
  font-size: 12px;
  font-weight: 700;
  color: #374151;
}
.dark .marking-panel__float-comment-head {
  color: #d1d5db;
}
.marking-panel__float-close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  color: #6b7280;
}
.marking-panel__float-close:hover {
  background: #fee2e2;
  color: #b91c1c;
}
.dark .marking-panel__float-close {
  color: #9ca3af;
}
.dark .marking-panel__float-close:hover {
  background: rgba(127, 29, 29, 0.4);
  color: #fca5a5;
}
.marking-panel__float-missing {
  margin: 6px 0 0;
  font-size: 11px;
  font-weight: 600;
  color: #b91c1c;
}
.marking-panel__question--missing .marking-panel__float-input {
  border-color: #dc2626;
}
.marking-panel__required {
  margin-left: 3px;
  color: #dc2626;
  font-weight: 700;
}
.marking-panel__missing-note {
  flex: 1;
  font-size: 12px;
  font-weight: 600;
  color: #b91c1c;
}
.marking-panel__question.marking-panel__question--missing {
  border-color: #f87171;
  background: #fef2f2;
  box-shadow: 0 0 0 3px rgba(248, 113, 113, 0.25);
}
.marking-panel__question--missing .marking-panel__marks-input {
  border-color: #dc2626;
}
.dark .marking-panel__question.marking-panel__question--missing {
  border-color: #b91c1c;
  background: rgba(127, 29, 29, 0.25);
}
.marking-panel__unscored {
  margin: 0;
  font-size: 12px;
  font-weight: 600;
  color: #b91c1c;
}
.marking-panel {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
  background-color: white;
  border-left: 1px solid #e5e7eb;
  height: 100%;
  overflow-y: auto;
}

.dark .marking-panel {
  background-color: #1f2937;
  border-color: #374151;
}

@media (max-width: 1023px) {
  .marking-panel {
    border-left: none;
    border-top: 1px solid #e5e7eb;
    height: auto;
  }

  .dark .marking-panel {
    border-color: #374151;
  }
}

.marking-panel__release-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
}

.marking-panel__eyebrow {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #6366f1;
}

.dark .marking-panel__eyebrow {
  color: #a5b4fc;
}

.marking-panel__visibility-badge {
  padding: 2px 10px;
  font-size: 11px;
  font-weight: 500;
  border-radius: 999px;
  white-space: nowrap;
}

.marking-panel__visibility-badge--visible {
  background-color: #d1fae5;
  color: #065f46;
}

.marking-panel__visibility-badge--hidden {
  background-color: #f3f4f6;
  color: #6b7280;
}

.dark .marking-panel__visibility-badge--hidden {
  background-color: #374151;
  color: #9ca3af;
}

.marking-panel__title {
  font-size: 14px;
  font-weight: 600;
  color: #111827;
}

.dark .marking-panel__title {
  color: #f3f4f6;
}

.marking-panel__questions {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.marking-panel__question {
  padding: 8px;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
}

.dark .marking-panel__question {
  border-color: #374151;
}

.marking-panel__curriculum-label {
  font-size: 11px;
  font-weight: 600;
  color: #6366f1;
  margin: 0 0 4px;
}

.dark .marking-panel__curriculum-label {
  color: #a5b4fc;
}

.marking-panel__question-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  font-size: 13px;
  color: #374151;
  margin-bottom: 6px;
}

.dark .marking-panel__question-header {
  color: #d1d5db;
}

.marking-panel__max {
  color: #9ca3af;
}

/* an ICT practical: its score shown, given in Open and mark */
.marking-panel__practical-score {
  min-width: 64px;
  text-align: center;
  font-size: 16px;
  font-weight: 700;
  color: #111827;
}
.dark .marking-panel__practical-score {
  color: #f9fafb;
}
.marking-panel__practical-comment {
  margin-top: 4px;
  font-size: 13px;
  color: #374151;
  white-space: pre-line;
  word-break: break-word;
}
.dark .marking-panel__practical-comment {
  color: #d1d5db;
}
.marking-panel__practical-note {
  margin-top: 4px;
  font-size: 11px;
  color: #6b7280;
}

.marking-panel__marks-input {
  width: 64px;
  min-height: 36px;
  padding: 6px 8px;
  font-size: 14px;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  text-align: right;
}

.marking-panel__question-feedback,
.marking-panel__general-feedback {
  width: 100%;
  padding: 6px 8px;
  font-size: 13px;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  resize: vertical;
}

.marking-panel__summary {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  padding: 10px;
  background-color: #f9fafb;
  border-radius: 8px;
  font-size: 12px;
  text-align: center;
}

.dark .marking-panel__summary {
  background-color: #111827;
}

.marking-panel__summary strong {
  display: block;
  font-size: 15px;
  margin-top: 2px;
}

.marking-panel__status {
  font-size: 12px;
  color: #6b7280;
}

.marking-panel__actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid #e5e7eb;
}

.dark .marking-panel__actions {
  border-color: #374151;
}

.marking-panel__status-badge {
  align-self: flex-start;
  padding: 2px 10px;
  font-size: 12px;
  border-radius: 999px;
  background-color: #e5e7eb;
  color: #374151;
}

.marking-panel__status-badge--marking {
  background-color: #fef3c7;
  color: #92400e;
}

.marking-panel__status-badge--graded {
  background-color: #dbeafe;
  color: #1e40af;
}

.marking-panel__status-badge--returned {
  background-color: #d1fae5;
  color: #065f46;
}

.marking-panel__btn {
  width: 100%;
  min-height: 44px;
  padding: 10px 14px;
  font-size: 14px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  cursor: pointer;
}

.marking-panel__btn--primary {
  background-color: #6366f1;
  color: white;
  border-color: #6366f1;
}

.marking-panel__btn--success {
  background-color: #16a34a;
  color: white;
  border-color: #16a34a;
}

.marking-panel__btn--success:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.marking-panel__btn--secondary {
  background-color: white;
  color: #374151;
}
</style>
