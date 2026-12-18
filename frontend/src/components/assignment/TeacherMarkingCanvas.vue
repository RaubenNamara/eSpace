<template>
  <div class="teacher-marking-canvas">
    <!-- An ICT practical: the learner's work opens in the app it was made in, view only -->
    <PracticalWorkView
      v-if="(props.question as any).practical_app"
      :app="(props.question as any).practical_app"
      :path="props.question.answer?.student_attachment_path || null"
      :files="(props.question as any).practical_files || null"
      :student-name="props.studentName || null"
      :title="(props.question as any).practical_title || 'Practical'"
      :instructions="(props.question as any).question_text || null"
      :marking="practicalMarking"
    />
    <template v-else>
    <!-- The student's answer as one document, in the order they arranged it (typed answer, the
         page they wrote on, each uploaded file). Every part keeps its own marking surface; a file
         part opens for marking where it sits (one open at a time, so only one heavy canvas is
         mounted). -->
    <template v-for="(part, index) in orderedParts" :key="part.key">
      <!-- the part's name (a picture has none: the pictures run down the page one under another)
           and, when it is open for marking, its tools on the same line. All the pictures share one
           toolbar, at the head of the first picture. -->
      <div
        v-if="!isImagePart(part) || part.key === firstImageKey"
        class="teacher-marking-canvas__part-head"
        :class="{
          'teacher-marking-canvas__section-label--spaced': index > 0,
          'teacher-marking-canvas__part-head--tools': (part.key === 'typed' && typedAnswerLayerInfo) || part.key === firstImageKey || (part.file && part.file.fileType === 'pdf' && part.key === selectedKey && selectedFile),
        }"
      >
        <p v-if="part.key === 'typed'" class="teacher-marking-canvas__section-label">Mark sheet</p>
        <p v-else-if="part.key === firstImageKey" class="teacher-marking-canvas__section-label">{{ imageCount > 1 ? `Pictures (${imageCount})` : 'Picture' }}</p>
        <p v-else class="teacher-marking-canvas__section-label">{{ part.label }}</p>
        <AnnotationToolbar
          v-if="part.key === 'typed' && typedAnswerLayerInfo"
          variant="marking"
          :tool="typedTool"
          :color="typedColor"
          :stroke-width="typedStrokeWidth"
          @update:tool="typedTool = $event"
          @update:color="typedColor = $event"
          @update:stroke-width="typedStrokeWidth = $event"
          @undo="typedRef?.undo()"
          @redo="typedRef?.redo()"
          @clear-all="typedRef?.clearAll()"
          @clear-selected="typedRef?.clearSelected()"
        />
        <AnnotationToolbar
          v-else-if="part.key === firstImageKey"
          variant="marking"
          :tool="evidenceTool"
          :color="evidenceColor"
          :stroke-width="evidenceStrokeWidth"
          @update:tool="evidenceTool = $event"
          @update:color="evidenceColor = $event"
          @update:stroke-width="evidenceStrokeWidth = $event"
          @undo="activeImageRef()?.undo()"
          @redo="activeImageRef()?.redo()"
          @clear-all="activeImageRef()?.clearAll()"
          @clear-selected="activeImageRef()?.clearSelected()"
        />
        <AnnotationToolbar
          v-else-if="part.file && part.file.fileType === 'pdf' && part.key === selectedKey && selectedFile"
          variant="marking"
          :tool="evidenceTool"
          :color="evidenceColor"
          :stroke-width="evidenceStrokeWidth"
          @update:tool="evidenceTool = $event"
          @update:color="evidenceColor = $event"
          @update:stroke-width="evidenceStrokeWidth = $event"
          @undo="evidenceRef?.undo()"
          @redo="evidenceRef?.redo()"
          @clear-all="evidenceRef?.clearAll()"
          @clear-selected="evidenceRef?.clearSelected()"
        />
      </div>
      <!-- a page photographed sideways: turn it upright (the learner's photo only); each picture its own -->
      <div v-if="isImagePart(part) && canRotate" class="teacher-marking-canvas__image-rotate" :class="{ 'teacher-marking-canvas__image-rotate--next': part.key !== firstImageKey }">
        <RotateFileButtons
          :busy="rotating === part.key"
          compact
          @rotate="(dir: 'left' | 'right') => rotateFile(part.file!, dir)"
        />
      </div>
      <template v-if="part.key === 'typed' && typedAnswerLayerInfo">
        <div class="teacher-marking-canvas__workspace teacher-marking-canvas__workspace--typed">
          <div class="teacher-marking-canvas__paper" :class="{ 'teacher-marking-canvas__paper--wide': answerLook(props.question.answer?.answer_style).wide }">
          <AnnotationCanvas
            :ref="(el: any) => { typedRef = el }"
            :width="sheetWidth(props.question.answer?.answer_style)"
            stretch
            :height="typedAnswerLayerInfo.height"
            :readonly-layers="typedAnswerReadonlyLayers"
            :editable-layer="markingLayer[TYPED_ANSWER_PAGE] || { objects: [] }"
            mode="teacher-marking"
            :tool="typedTool"
            :color="typedColor"
            :stroke-width="typedStrokeWidth"
            @update:editable-layer="onTypedAnswerLayerChange"
          />
          </div>
        </div>
      </template>
      <!-- ICT: a Word, Excel or PowerPoint file opens here, as Office shows it -->
      <div v-else-if="part.file && part.file.fileType === 'document' && part.key === selectedKey" class="teacher-marking-canvas__workspace">
        <OfficeViewer :url="part.file.url" :name="part.label" />
      </div>
      <!-- every picture open at once, one under another -->
      <div v-else-if="isImagePart(part)" class="teacher-marking-canvas__workspace teacher-marking-canvas__workspace--image" @pointerdown="activeImageKey = part.key">
        <AnnotationCanvas
          v-if="imageDims[part.key]"
          :key="`${part.key}-${rotateTicks[part.key] || 0}`"
          :ref="(el: any) => { if (el) imageRefs[part.key] = el; else delete imageRefs[part.key] }"
          :background="part.file!.url"
          :width="imageDims[part.key].width"
          :height="imageDims[part.key].height"
          :readonly-layers="part.file!.isPrimary ? primaryReadonlyLayer : noLayers"
          :editable-layer="markingLayersByKey[part.key]?.[1] || { objects: [] }"
          mode="teacher-marking"
          :tool="evidenceTool"
          :color="evidenceColor"
          :stroke-width="evidenceStrokeWidth"
          @update:editable-layer="(layer: AnnotationLayerJSON) => onImageLayerChange(part.file!, layer)"
        />
        <div v-else class="teacher-marking-canvas__image-loading">Loading picture…</div>
      </div>
      <template v-else-if="part.file && part.key === selectedKey && selectedFile">
        <div class="teacher-marking-canvas__workspace">
          <PdfAnnotationViewer
            :key="selectedFile.key"
            :ref="(el: any) => { evidenceRef = el }"
            :pdf-url="selectedFile.url"
            :readonly-layers-by-page="selectedFile.isPrimary ? pdfReadonlyLayersByPage : {}"
            :editable-layer-by-page="markingLayersByKey[selectedFile.key] || {}"
            mode="teacher-marking"
            :tool="evidenceTool"
            :color="evidenceColor"
            :stroke-width="evidenceStrokeWidth"
            @update:editable-layer-by-page="onEvidencePdfLayersChange"
          />
        </div>
      </template>
      <button
        v-else-if="part.file"
        type="button"
        class="teacher-marking-canvas__part-closed"
        @click="selectedKey = part.key"
      >
        <img v-if="part.file.fileType === 'image'" :src="part.file.url" alt="" class="teacher-marking-canvas__gallery-thumb-img">
        <span v-else class="teacher-marking-canvas__gallery-thumb-icon" aria-hidden="true"><AppIcon name="document" class="w-6 h-6" /></span>
        <span class="teacher-marking-canvas__part-closed-label">{{ part.label }}</span>
        <span class="teacher-marking-canvas__part-closed-action">Open to mark</span>
      </button>
    </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { useToastStore } from '@/stores/toast'
import AppIcon from '@/components/common/AppIcon.vue'
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import PracticalWorkView from '@/components/practical/PracticalWorkView.vue'
import { announceQuestionMarked } from '@/components/practical/apps'
import axios from 'axios'
import type { AnnotationLayerJSON, AnnotationTool, AssignmentQuestion } from '@/types'
import { TYPED_ANSWER_PAGE } from '@/types'
import AnnotationToolbar from './AnnotationToolbar.vue'
import AnnotationCanvas from './AnnotationCanvas.vue'
import PdfAnnotationViewer from './PdfAnnotationViewer.vue'
import OfficeViewer from './OfficeViewer.vue'
import RotateFileButtons from './RotateFileButtons.vue'
import { createTypedAnswerLayer, htmlToPlainText, handwritingFontReady, answerLook, sheetWidth, typedSheetKind } from '@/composables/useAnnotationCanvas'
import { resolveAssetUrl } from '@/utils/url'
import { lastMarkingTool, rememberMarkingTool } from '@/composables/markingToolMemory'
import { isPlaceholderAttachmentName, answerImageView, fitDrawingSize } from '@/utils/answerAttachment'

const IMAGE_EXTENSIONS = ['.jpg', '.jpeg', '.png', '.webp']

interface Props {
  question: AssignmentQuestion & {
    question_annotations?: Record<number, AnnotationLayerJSON>
    answer_annotations?: Record<number, AnnotationLayerJSON>
    marking_annotations?: Record<number, AnnotationLayerJSON>
    answer?: { answer_mode?: 'typed' | 'canvas' | 'pdf_upload' | 'image_upload'; student_attachment_path?: string; student_attachment_original_name?: string; answer_text?: string; parts_order?: string | null; answer_style?: string | null } | null
    answer_attachments?: { id: number; path: string; original_name: string; file_type: 'pdf' | 'image' | 'document'; marking_annotations?: Record<number, AnnotationLayerJSON> }[]
  }
  assignmentId: number
  submissionId: number
  /** whose script it is, to head an ICT practical's files */
  studentName?: string | null
}

const props = defineProps<Props>()

// saving is automatic; a short pop-up confirms it rather than a status line under the tools
const toast = useToastStore()
let savedToast: number | null = null
function notifySaved() {
  // one at a time: each autosave replaces the last "saved" pop-up instead of stacking them
  if (savedToast !== null) toast.dismiss(savedToast)
  savedToast = toast.success('Marks saved', 1500)
}

// Rasterized as a read-only Fabric layer (not shown as plain HTML) so the marking canvas stacked
// on top of it gives the teacher a real annotation surface directly over the student's own words.
// the sheet as long as the answer (plus the score box's strip), unless it was already marked at
// another size (its marks sit at fractions of that height). Decided once: remade for every script.
const typedSheet = typedSheetKind(props.question.marking_annotations?.[TYPED_ANSWER_PAGE])
const typedAnswerLayerInfo = computed(() => {
  const text = props.question.answer?.answer_text
  // Typed answers are now Tiptap-authored HTML - an "empty" editor still serializes to a
  // non-empty string like "<p></p>", so a plain truthy check would show this section for a
  // student who never typed anything. Strip tags before deciding whether there's real content.
  if (!text || !htmlToPlainText(text).trim()) return null
  // the learner's mark sheet: ruled paper, in handwriting if they chose it
  const look = answerLook(props.question.answer?.answer_style)
  if ((look.handwriting || look.modern) && !handwritingFontReady.value) return null
  return createTypedAnswerLayer(text, sheetWidth(props.question.answer?.answer_style), { ...look, sheet: typedSheet })
})

// Stable array reference (not a fresh array literal in the template) - AnnotationCanvas re-runs
// its readonly-layer setup whenever this reference changes, which raced with itself badly enough
// on this exact layer during development that the text never actually finished loading.
const typedAnswerReadonlyLayers = computed(() => (typedAnswerLayerInfo.value ? [typedAnswerLayerInfo.value.layer] : []))

const API_BASE = '/api'

const typedRef = ref<any>(null)
// opens with the tool used last (on the previous script too), not always the Pen
const startTool = lastMarkingTool()
const typedTool = ref<AnnotationTool>(startTool.tool)
const typedColor = ref(startTool.color)
const typedStrokeWidth = ref(startTool.strokeWidth)
watch([typedTool, typedColor, typedStrokeWidth], ([tool, color, strokeWidth]) => rememberMarkingTool({ tool, color, strokeWidth }))

const markingLayer = ref<Record<number, AnnotationLayerJSON>>({ ...(props.question.marking_annotations || {}) })

function combinedReadonlyLayer(page: number): AnnotationLayerJSON[] {
  return [
    props.question.question_annotations?.[page] || { objects: [] },
    props.question.answer_annotations?.[page] || { objects: [] }
  ]
}

const pdfReadonlyLayersByPage = computed(() => {
  const pages = new Set([
    ...Object.keys(props.question.question_annotations || {}),
    ...Object.keys(props.question.answer_annotations || {})
  ].map(Number).filter(p => p >= 1))
  const result: Record<number, AnnotationLayerJSON[]> = {}
  for (const page of pages) {
    result[page] = [
      props.question.question_annotations?.[page] || { objects: [] },
      props.question.answer_annotations?.[page] || { objects: [] }
    ]
  }
  return result
})

// An ICT practical is marked beside the work, in its viewer; the mark saves like any other and the
// page around (MarkingPanel, Mark by question) hears about it (announceQuestionMarked)
const practicalMarking = computed(() => {
  const q = props.question as any
  if (!q.practical_app) return null
  return {
    max: Number(q.marks) || 0,
    mark: q.question_mark?.marks_awarded ?? null,
    comment: q.question_mark?.feedback || '',
    save: async (mark: number | null, comment: string) => {
      await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/marks`, { question_id: q.id, marks_awarded: mark, feedback: comment || null })
      q.question_mark = { ...(q.question_mark || {}), marks_awarded: mark, feedback: comment }
      announceQuestionMarked({ submissionId: Number(props.submissionId), questionId: Number(q.id), marks: mark, feedback: comment })
    },
    // pen marks on the work, saved like the marks on any other script
    layers: q.marking_annotations || {},
    saveLayer: async (page: number, layer: AnnotationLayerJSON) => {
      await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/marking-annotations`, { question_id: q.id, page_number: page, annotation_data: layer })
      q.marking_annotations = { ...(q.marking_annotations || {}), [page]: layer }
    }
  }
})

let typedSaveTimeout: number | null = null
// the save the timer is waiting to send, kept so closing the sheet can send it at once
let pendingTypedSave: (() => Promise<void>) | null = null

function onTypedAnswerLayerChange(changed: AnnotationLayerJSON) {
  const layer = typedSheet ? { ...changed, sheet: typedSheet } : changed
  markingLayer.value = { ...markingLayer.value, [TYPED_ANSWER_PAGE]: layer }
  if (typedSaveTimeout) clearTimeout(typedSaveTimeout)
  pendingTypedSave = async () => {
    pendingTypedSave = null
    try {
      await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/marking-annotations`, {
        question_id: props.question.id,
        page_number: TYPED_ANSWER_PAGE,
        annotation_data: layer
      })
      notifySaved()
    } catch {
      toast.error('Your marks could not be saved. Check your connection and mark again.')
    }
  }
  typedSaveTimeout = window.setTimeout(() => { pendingTypedSave?.() }, 1500)
}

// Submitted evidence: every file the student provided - the single primary upload (the one Write
// mode bootstraps from, "attachmentId: null" server-side) plus any supplementary files from
// migration 084 - merged into one selectable list so the teacher marks them all in one canvas
// instead of two separate sections. Only one Fabric canvas is ever mounted here at once.
interface EvidenceFile {
  key: string
  attachmentId: number | null
  url: string
  fileType: 'pdf' | 'image' | 'document'
  label: string
  isPrimary: boolean
}

// Teacher-locked pdf_annotation questions use the teacher's own attachment; a student's own
// uploaded PDF/image (from a free-response question) uses the file the student uploaded.
const primaryUrl = computed(() =>
  resolveAssetUrl(props.question.response_type === 'pdf_annotation' ? props.question.attachment_path : props.question.answer?.student_attachment_path)
)
// FreeResponseAnswer.vue silently auto-uploads a blank placeholder (named "Assignment file.*" or
// "Blank canvas.png") for every free-response question on mount, purely so the student's Write-
// mode canvas is ready immediately - a student who only typed their answer still ends up with
// this attachment on record. Showing it here as "Submitted evidence" makes it look like the
// student uploaded something they never touched - only treat a placeholder-named attachment as
// real evidence if the student actually drew/wrote on it (real annotation objects), matching the
// same signal used on the student's own result page.
const hasAnswerAnnotations = computed(() => {
  const pages = props.question.answer_annotations || {}
  return Object.values(pages).some(layer => (layer?.objects?.length || 0) > 0)
})
const hasPrimary = computed(() => {
  if (props.question.response_type === 'pdf_annotation') return true
  if (!props.question.answer?.student_attachment_path) return false
  if (!isPlaceholderAttachmentName(props.question.answer?.student_attachment_original_name)) return true
  return hasAnswerAnnotations.value
})
const isPrimaryImage = computed(() => IMAGE_EXTENSIONS.some(ext => primaryUrl.value.toLowerCase().endsWith(ext)))

const allFiles = computed<EvidenceFile[]>(() => {
  const files: EvidenceFile[] = []
  if (hasPrimary.value) {
    files.push({
      key: 'primary',
      attachmentId: null,
      url: isPrimaryImage.value ? answerImageView(primaryUrl.value) : primaryUrl.value,
      fileType: isPrimaryImage.value ? 'image' : 'pdf',
      label: props.question.answer?.student_attachment_original_name || 'Submitted file',
      isPrimary: true
    })
  }
  for (const f of props.question.answer_attachments || []) {
    files.push({ key: `af-${f.id}`, attachmentId: f.id, url: f.file_type === 'image' ? answerImageView(resolveAssetUrl(f.path)) : resolveAssetUrl(f.path), fileType: f.file_type, label: f.original_name, isPrimary: false })
  }
  return files
})

// The order the student arranged their answer in (answer.parts_order: part keys - 'typed',
// 'primary', 'af-<id>'); parts they didn't place keep the default order after the placed ones
const partsOrder = computed<string[]>(() => {
  try {
    const value = JSON.parse(String(props.question.answer?.parts_order || '[]'))
    return Array.isArray(value) ? value.map(String) : []
  } catch {
    return []
  }
})
const orderedParts = computed(() => {
  const parts: { key: string; label: string; file: EvidenceFile | null }[] = []
  if (typedAnswerLayerInfo.value) parts.push({ key: 'typed', label: 'Mark sheet', file: null })
  for (const f of allFiles.value) {
    const written = f.isPrimary && isPlaceholderAttachmentName(props.question.answer?.student_attachment_original_name)
    parts.push({ key: f.key, label: written ? 'Written page' : f.label, file: f })
  }
  const rank = (key: string, fallback: number) => {
    const i = partsOrder.value.indexOf(key)
    return i < 0 ? 1000 + fallback : i
  }
  return parts.map((p, i) => ({ p, r: rank(p.key, i) })).sort((a, b) => a.r - b.r).map(x => x.p)
})

type Part = { key: string; label: string; file: EvidenceFile | null }
const isImagePart = (part: Part) => part.file?.fileType === 'image'
const firstImageKey = computed(() => orderedParts.value.find(isImagePart)?.key ?? null)
const imageCount = computed(() => orderedParts.value.filter(isImagePart).length)

// The PDF or Office file open for marking (one at a time: a PDF is heavy) - the first one in the
// student's order to begin with. Pictures are always open, one under another.
const selectedKey = ref<string | null>(orderedParts.value.find(p => p.file && !isImagePart(p))?.key ?? null)
const selectedFile = computed(() => allFiles.value.find(f => f.key === selectedKey.value) || null)

const evidenceRef = ref<any>(null)
const evidenceTool = ref<AnnotationTool>(startTool.tool)
const evidenceColor = ref(startTool.color)
const evidenceStrokeWidth = ref(startTool.strokeWidth)
watch([evidenceTool, evidenceColor, evidenceStrokeWidth], ([tool, color, strokeWidth]) => rememberMarkingTool({ tool, color, strokeWidth }))
// each picture's canvas, its size, and the one marked last (undo/redo/clear on the shared toolbar act on it)
const imageRefs: Record<string, any> = {}
const imageDims = ref<Record<string, { width: number; height: number }>>({})
const activeImageKey = ref<string | null>(null)
function activeImageRef() {
  const key = activeImageKey.value && imageRefs[activeImageKey.value] ? activeImageKey.value : firstImageKey.value
  return key ? imageRefs[key] : null
}
// stable arrays (a fresh one each render makes the canvas reload the learner's layer)
const primaryReadonlyLayer = computed(() => combinedReadonlyLayer(1))
const noLayers: AnnotationLayerJSON[] = []

// Keyed the same way as `allFiles` above - 'primary' holds the legacy page-numbered layer
// (unchanged shape/meaning), each 'af-<id>' holds that one supplementary file's own pages.
const markingLayersByKey = ref<Record<string, Record<number, AnnotationLayerJSON>>>({
  primary: { ...(props.question.marking_annotations || {}) },
  ...Object.fromEntries((props.question.answer_attachments || []).map(f => [`af-${f.id}`, { ...(f.marking_annotations || {}) }]))
})

const measuredUrl: Record<string, string> = {}
function measureImages() {
  for (const f of allFiles.value) {
    if (f.fileType !== 'image' || !f.url || measuredUrl[f.key] === f.url) continue
    measuredUrl[f.key] = f.url
    const img = new Image()
    img.onload = () => {
      imageDims.value = { ...imageDims.value, [f.key]: fitDrawingSize(img.naturalWidth, img.naturalHeight) }
    }
    img.src = f.url
  }
}
watch(() => allFiles.value.map(f => f.url).join('|'), measureImages, { immediate: true })

// one save waiting per file and page, so marking two pictures quickly loses neither
const evidenceSaveTimers: Record<string, number> = {}
const pendingEvidenceSaves: Record<string, () => Promise<void>> = {}

function persistEvidence(attachmentId: number | null, pageNumber: number, layer: AnnotationLayerJSON) {
  const slot = `${attachmentId ?? 'p'}:${pageNumber}`
  if (evidenceSaveTimers[slot]) clearTimeout(evidenceSaveTimers[slot])
  pendingEvidenceSaves[slot] = async () => {
    delete pendingEvidenceSaves[slot]
    delete evidenceSaveTimers[slot]
    try {
      await axios.put(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/marking-annotations`, {
        question_id: props.question.id,
        page_number: pageNumber,
        attachment_id: attachmentId,
        annotation_data: layer
      })
      notifySaved()
    } catch {
      toast.error('Your marks could not be saved. Check your connection and mark again.')
    }
  }
  evidenceSaveTimers[slot] = window.setTimeout(() => { pendingEvidenceSaves[slot]?.() }, 1500)
}

// send a file's waiting saves now (before turning it, or when the sheet closes)
function flushEvidence(attachmentId?: number | null): Promise<unknown> {
  const prefix = attachmentId === undefined ? null : `${attachmentId ?? 'p'}:`
  const runs: Promise<void>[] = []
  for (const slot of Object.keys(pendingEvidenceSaves)) {
    if (prefix && !slot.startsWith(prefix)) continue
    if (evidenceSaveTimers[slot]) clearTimeout(evidenceSaveTimers[slot])
    runs.push(pendingEvidenceSaves[slot]())
  }
  return Promise.all(runs)
}

// Moving on (the next student, another question) closes this sheet: whatever was drawn in the last
// moment is saved now rather than after the timer, so going back finds it there
onBeforeUnmount(() => {
  if (typedSaveTimeout) clearTimeout(typedSaveTimeout)
  pendingTypedSave?.()
  flushEvidence()
})

function onImageLayerChange(file: EvidenceFile, layer: AnnotationLayerJSON) {
  activeImageKey.value = file.key
  markingLayersByKey.value = {
    ...markingLayersByKey.value,
    [file.key]: { ...(markingLayersByKey.value[file.key] || {}), 1: layer }
  }
  persistEvidence(file.attachmentId, 1, layer)
}

// Turning a photographed page upright. Only the learner's own picture (a question the teacher
// set on their own PDF/picture is never turned here). The server saves the picture turned and
// turns every mark on it - the learner's writing and the teacher's marks - so the marks saved
// so far are sent first, then this view takes the turned picture and marks from the reply.
const canRotate = computed(() => props.question.response_type !== 'pdf_annotation')
const rotating = ref<string | null>(null)
const rotateTicks = ref<Record<string, number>>({})

async function rotateFile(file: EvidenceFile, direction: 'left' | 'right') {
  if (file.fileType !== 'image' || rotating.value) return
  rotating.value = file.key
  try {
    await flushEvidence(file.attachmentId)
    const { data } = await axios.post(`${API_BASE}/teacher/assignments/${props.assignmentId}/submissions/${props.submissionId}/rotate-answer-file`, {
      question_id: props.question.id,
      attachment_id: file.attachmentId,
      direction
    })
    const r = data.data as { path: string; width: number; height: number; answer_layer: AnnotationLayerJSON | null; marking_layer: AnnotationLayerJSON | null }
    const q = props.question as any
    if (file.isPrimary) {
      if (q.answer) q.answer.student_attachment_path = r.path
      if (r.answer_layer) q.answer_annotations = { ...(q.answer_annotations || {}), 1: r.answer_layer }
      if (r.marking_layer) q.marking_annotations = { ...(q.marking_annotations || {}), 1: r.marking_layer }
    } else {
      const extra = (q.answer_attachments || []).find((a: any) => a.id === file.attachmentId)
      if (extra) {
        extra.path = r.path
        if (r.marking_layer) extra.marking_annotations = { ...(extra.marking_annotations || {}), 1: r.marking_layer }
      }
    }
    if (r.marking_layer) {
      markingLayersByKey.value = { ...markingLayersByKey.value, [file.key]: { ...(markingLayersByKey.value[file.key] || {}), 1: r.marking_layer } }
    }
    imageDims.value = { ...imageDims.value, [file.key]: fitDrawingSize(r.width, r.height) }
    rotateTicks.value = { ...rotateTicks.value, [file.key]: (rotateTicks.value[file.key] || 0) + 1 }
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'The picture could not be turned. Try again.')
  } finally {
    rotating.value = null
  }
}

function onEvidencePdfLayersChange(pages: Record<number, AnnotationLayerJSON>) {
  const file = selectedFile.value
  if (!file) return
  const prev = markingLayersByKey.value[file.key] || {}
  const changedPage = Number(Object.keys(pages).find(p => pages[Number(p)] !== prev[Number(p)]) || 1)
  markingLayersByKey.value = { ...markingLayersByKey.value, [file.key]: { ...prev, ...pages } }
  persistEvidence(file.attachmentId, changedPage, pages[changedPage] || { objects: [] })
}
</script>

<style scoped>
.teacher-marking-canvas__section-label {
  padding: 0 0 6px;
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #6b7280;
  overflow-wrap: anywhere;
}

.teacher-marking-canvas__section-label--spaced {
  margin-top: 16px;
}

/* label and tools on one line, with a clear gap between them; the tools drop below on a phone */
.teacher-marking-canvas__part-head {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  column-gap: 20px;
  row-gap: 4px;
}
/* laptop and wider (a 14" screen included): always one line - a long label is shortened with "…" */
@media (min-width: 1024px) {
  .teacher-marking-canvas__part-head {
    flex-wrap: nowrap;
  }
  .teacher-marking-canvas__part-head .teacher-marking-canvas__section-label {
    flex-shrink: 1;
    min-width: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .teacher-marking-canvas__part-head :deep(.annotation-toolbar) {
    flex-shrink: 0;
  }
}
/* each picture's turn buttons, at its top right; pictures after the first sit a gap below the last */
.teacher-marking-canvas__image-rotate {
  display: flex;
  justify-content: flex-end;
  margin: 6px 0 4px;
}
.teacher-marking-canvas__image-rotate--next {
  margin-top: 20px;
}
.teacher-marking-canvas__image-loading {
  padding: 40px 0;
  text-align: center;
  font-size: 13px;
  color: #6b7280;
}
.teacher-marking-canvas__part-head--tools {
  border-bottom: 1px solid #e5e7eb;
  /* the tools stay in view, just under the app's top bars, while the page scrolls under them */
  position: sticky;
  top: var(--app-chrome-top, 0px);
  z-index: 20;
  margin: 0 -8px;
  padding: 0 8px;
  background: #fff;
  border-radius: 10px 10px 0 0;
  transition: top 0.3s;
}
.dark .teacher-marking-canvas__part-head--tools {
  border-color: #374151;
  background: #1f2937;
}
.teacher-marking-canvas__part-head .teacher-marking-canvas__section-label {
  padding: 0;
}
.teacher-marking-canvas__part-head :deep(.annotation-toolbar) {
  padding: 6px 0;
  border-bottom: none;
  background: transparent;
  /* may shrink, so on a phone the tools wrap onto a second line instead of running off the screen */
  min-width: 0;
  max-width: 100%;
}

.dark .teacher-marking-canvas__section-label {
  color: #9ca3af;
}

.teacher-marking-canvas__workspace {
  /* explicit height (not max-height) so percentage-height children like
     PdfAnnotationViewer's internal layout can size against it reliably,
     including before any page has rendered */
  height: min(600px, 70vh);
  min-height: 320px;
  overflow: auto;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
}

.dark .teacher-marking-canvas__workspace {
  border-color: #374151;
}

@media (max-width: 640px) {
  .teacher-marking-canvas__workspace {
    height: min(420px, 60vh);
    min-height: 260px;
  }
}

/* The typed-answer canvas is sized to fit its text exactly (see createTypedAnswerLayer), so it
   should never scroll/clip internally like the fixed-height evidence workspaces above it. */
.teacher-marking-canvas__workspace--typed {
  height: auto;
  min-height: 0;
  overflow: hidden;
  max-width: 1216px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 8px 24px -12px rgba(15, 23, 42, 0.18);
}

.teacher-marking-canvas__paper {
  min-width: 0;
}

.teacher-marking-canvas__part-closed {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  width: 100%;
  padding: 0.5rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.75rem;
  background: #fff;
  text-align: left;
  transition: border-color 0.15s, background-color 0.15s;
}
.teacher-marking-canvas__part-closed:hover {
  border-color: #a5b4fc;
  background: #eef2ff;
}
.dark .teacher-marking-canvas__part-closed {
  border-color: #374151;
  background: #1f2937;
}
.teacher-marking-canvas__part-closed .teacher-marking-canvas__gallery-thumb-img,
.teacher-marking-canvas__part-closed .teacher-marking-canvas__gallery-thumb-icon {
  width: 3.5rem;
  height: 3.5rem;
  flex-shrink: 0;
}
.teacher-marking-canvas__part-closed-label {
  flex: 1;
  min-width: 0;
  font-size: 0.875rem;
  font-weight: 600;
  color: #111827;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.dark .teacher-marking-canvas__part-closed-label {
  color: #f3f4f6;
}
.teacher-marking-canvas__part-closed-action {
  flex-shrink: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: #4f46e5;
}

.teacher-marking-canvas__gallery {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(90px, 1fr));
  gap: 10px;
}

.teacher-marking-canvas__gallery-thumb {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 6px;
  border: 2px solid #e5e7eb;
  border-radius: 8px;
  background: #f9fafb;
  cursor: pointer;
  overflow: hidden;
}

.dark .teacher-marking-canvas__gallery-thumb {
  border-color: #4b5563;
  background: #1f2937;
}

.teacher-marking-canvas__gallery-thumb--active {
  border-color: #dc2626;
  background: #fef2f2;
}

.dark .teacher-marking-canvas__gallery-thumb--active {
  background: rgba(220, 38, 38, 0.12);
}

.teacher-marking-canvas__gallery-thumb-img {
  width: 100%;
  aspect-ratio: 1 / 1;
  object-fit: cover;
  border-radius: 4px;
}

.teacher-marking-canvas__gallery-thumb-icon {
  width: 100%;
  aspect-ratio: 1 / 1;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 24px;
}

.teacher-marking-canvas__gallery-thumb-name {
  font-size: 11px;
  color: #6b7280;
  width: 100%;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  text-align: center;
}

.dark .teacher-marking-canvas__gallery-thumb-name {
  color: #9ca3af;
}

/* a PDF shows every page one under the other: the box grows with it instead of scrolling inside */
.teacher-marking-canvas__workspace:has(.pdf-viewer) {
  height: auto;
  min-height: 0;
  overflow: visible;
}
</style>
