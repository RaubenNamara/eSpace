<template>
  <div class="space-y-6">
    <!-- The question itself, when the teacher uploaded a PDF instead of typing it out - shown
         plainly (not as an editable canvas) so the student reads it like a normal PDF, separate
         from their own answer/drawing workspace further down. -->
    <div v-if="questionPdfUrl">
      <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">Question (PDF)</label>
      <div class="w-full">
        <PdfAnnotationViewer :pdf-url="questionPdfUrl" mode="readonly" readonly />
      </div>
    </div>

    <!-- Answer method selector -->
    <div>
      <p class="text-sm font-semibold text-gray-900 dark:text-white mb-3">
        Answer the Question <span class="font-normal text-gray-500 dark:text-gray-400">(Choose how you want to answer:)</span>
      </p>
      <AnswerModeSelector v-model="answerMode" :readonly="readonly" />
    </div>

    <!-- Unified answer workspace - only the selected mode is shown at a time, but nothing in the
         other two modes' data is ever cleared, so switching modes never loses work. -->
    <div>
      <template v-if="answerMode === 'type'">
        <TypedAnswerEditor
          :model-value="modelValue"
          :readonly="readonly"
          :placeholder="placeholder"
          :handwriting="(answerStyle || '').startsWith('handwriting')"
          :question-id="question?.id ?? null"
          @update:model-value="$emit('update:modelValue', $event)"
          @update:handwriting="$emit('update:answer-style', $event ? 'handwriting_wide' : 'print_wide')"
        />
      </template>

      <template v-else-if="answerMode === 'write'">
        <p v-if="autoCreating" class="text-sm text-gray-500 dark:text-gray-400">Preparing your workspace…</p>
        <div v-else-if="attachment" class="free-response-answer__panel">
          <AnnotationToolbar
            v-if="!readonly"
            variant="answer"
            simplified
            :tool="pdfTool"
            :color="pdfColor"
            :stroke-width="pdfStrokeWidth"
            :status-label="pdfSaveStatus"
            @update:tool="pdfTool = $event"
            @update:color="pdfColor = $event"
            @update:stroke-width="pdfStrokeWidth = $event"
            @undo="pdfRef?.undo()"
            @redo="pdfRef?.redo()"
            @clear-all="pdfRef?.clearAll()"
            @clear-selected="pdfRef?.clearSelected()"
          />
          <div class="free-response-answer__workspace">
            <StudentAnswerCanvas
              v-if="isImageAttachment"
              ref="pdfRef"
              :assignment-id="assignmentId"
              :question-id="question.id"
              :background="answerImageView(resolveAssetUrl(attachment.path))"
              :width="imageDims.width"
              :height="imageDims.height"
              :page-number="1"
              :initial-layer="pdfLayers[1] || { objects: [] }"
              :tool="pdfTool"
              :color="pdfColor"
              :stroke-width="pdfStrokeWidth"
              :readonly="readonly"
              hide-status
              @submission-id="$emit('submission-id', $event)"
              @locked="$emit('locked')"
              @status-change="pdfSaveStatus = $event"
            />
            <PdfAnnotationViewer
              v-else
              ref="pdfRef"
              :pdf-url="resolveAssetUrl(attachment.path)"
              :editable-layer-by-page="pdfLayers"
              mode="student-answer"
              :tool="pdfTool"
              :color="pdfColor"
              :stroke-width="pdfStrokeWidth"
              :readonly="readonly"
              @update:editable-layer-by-page="onPdfLayersChange"
              @loaded="pdfPageCount = $event"
            />
          </div>
        </div>
        <p v-else-if="readonly" class="text-sm text-gray-500 dark:text-gray-400">No answer provided.</p>
        <p v-else class="text-sm text-gray-500 dark:text-gray-400">Use the tools above to write or draw your answer.</p>
      </template>

      <template v-else>
        <p class="text-sm font-semibold text-gray-900 dark:text-white mb-2 flex items-center gap-1.5">
          <AppIcon name="paperclip" class="w-4 h-4" /> Upload your completed work
        </p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">Upload one or more files - photos, scans, or documents.</p>

        <p v-if="uploading" class="text-sm text-gray-500 dark:text-gray-400 mb-2">Uploading…</p>
        <p v-if="uploadError" class="text-sm text-red-600 dark:text-red-400 mb-2">{{ uploadError }}</p>

        <div v-if="galleryFiles.length" class="grid grid-cols-3 sm:grid-cols-4 gap-3 mb-3">
          <div v-for="file in galleryFiles" :key="file.key" class="relative">
            <button
              type="button"
              class="free-response-answer__thumb free-response-answer__thumb--tile"
              :title="`Preview ${file.originalName}`"
              @click="file.fileType === 'document' ? downloadFile(file) : openPreview(file)"
            >
              <span v-if="file.fileType === 'document'" class="free-response-answer__thumb-icon flex-col gap-0.5" aria-hidden="true"><AppIcon name="document" class="w-6 h-6" /><span class="text-[10px] font-bold uppercase">{{ extOf(file.originalName) }}</span></span>
              <img v-else-if="file.fileType === 'image'" :src="answerImageView(resolveAssetUrl(file.path))" alt="" class="free-response-answer__thumb-img">
              <span v-else class="free-response-answer__thumb-icon" aria-hidden="true"><AppIcon name="document" class="w-6 h-6" /></span>
            </button>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400 truncate" :title="file.originalName">{{ file.originalName }}</p>
            <button
              v-if="!readonly"
              type="button"
              class="free-response-answer__thumb-remove"
              :title="`Remove ${file.originalName}`"
              :disabled="removingFileKey === file.key"
              @click="removeGalleryFile(file)"
            >
              ✕
            </button>
          </div>

          <label v-if="!readonly" class="free-response-answer__add-tile">
            <span class="free-response-answer__add-tile-icon" aria-hidden="true">＋</span>
            <span class="free-response-answer__add-tile-label">Add files</span>
            <input type="file" multiple :accept="acceptTypes" class="hidden" :disabled="uploading" @change="onFilesSelected">
          </label>
        </div>

        <div
          v-else-if="!readonly"
          class="free-response-answer__dropzone"
          :class="{ 'free-response-answer__dropzone--active': isDragging }"
          @click="fileInputRef?.click()"
          @dragover.prevent="isDragging = true"
          @dragleave.prevent="isDragging = false"
          @drop.prevent="onDrop"
        >
          <input ref="fileInputRef" type="file" multiple :accept="acceptTypes" class="hidden" :disabled="uploading" @change="onFilesSelected">
          <span class="free-response-answer__dropzone-icon"><AppIcon name="upload" class="w-6 h-6" /></span>
          <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Choose Files</span>
          <span class="text-xs text-gray-500 dark:text-gray-400">{{ officeUploads ? 'PDF, pictures, or Word, PowerPoint, Excel, Publisher and Access files.' : 'PDF, JPG, PNG, or WEBP files are supported.' }}</span>
        </div>
        <p v-else class="text-sm text-gray-500 dark:text-gray-400 mb-2">No file uploaded yet.</p>
      </template>
    </div>


    <!-- One answer from several methods: every part the student made (typed text, the page they
         wrote on, each uploaded file), in the order their teacher will mark them - which they can
         change. Saved with the answer and handed in with it. -->
    <div v-if="orderedParts.length > 1" class="rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50/50 dark:bg-indigo-900/10 p-3 sm:p-4">
      <p class="text-sm font-semibold text-gray-900 dark:text-white flex items-center gap-1.5"><AppIcon name="clipboard" class="w-4 h-4" /> {{ readonly ? 'Your answer, in order' : 'Arrange your answer' }}</p>
      <p class="text-xs text-gray-500 dark:text-gray-400 mb-2.5">{{ readonly ? 'Your teacher marked these parts in this order.' : 'Your teacher sees these parts in this order, as one answer. Move them to the order you want.' }}</p>
      <ol class="space-y-1.5">
        <li v-for="(part, i) in orderedParts" :key="part.key" class="flex items-center gap-2.5 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 px-2.5 py-2">
          <span class="w-6 h-6 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center flex-shrink-0">{{ i + 1 }}</span>
          <AppIcon :name="part.icon" class="w-4 h-4 text-gray-500 dark:text-gray-400" />
          <span class="flex-1 min-w-0">
            <span class="block text-sm font-medium text-gray-900 dark:text-white truncate">{{ part.label }}</span>
            <span v-if="part.detail" class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ part.detail }}</span>
          </span>
          <template v-if="!readonly">
            <button type="button" class="p-1 rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-900 disabled:opacity-30 dark:hover:bg-gray-700" :disabled="i === 0" :title="`Move ${part.label} up`" @click="movePart(i, -1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
            </button>
            <button type="button" class="p-1 rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-900 disabled:opacity-30 dark:hover:bg-gray-700" :disabled="i === orderedParts.length - 1" :title="`Move ${part.label} down`" @click="movePart(i, 1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
            </button>
          </template>
        </li>
      </ol>
    </div>
    <FilePreviewModal
      v-if="previewFile"
      :url="answerImageView(resolveAssetUrl(previewFile.path))"
      :file-type="previewFile.fileType"
      :title="previewFile.originalName"
      @close="previewFile = null"
    />
  </div>
</template>

<script setup lang="ts">
import AppIcon from '@/components/common/AppIcon.vue'
import { ref, computed, watch, onMounted } from 'vue'
import axios from 'axios'
import type { AnnotationLayerJSON, AnnotationTool, AssignmentQuestion } from '@/types'
import AnnotationToolbar from './AnnotationToolbar.vue'
import StudentAnswerCanvas from './StudentAnswerCanvas.vue'
import PdfAnnotationViewer from './PdfAnnotationViewer.vue'
import AnswerModeSelector, { type AnswerMode } from './AnswerModeSelector.vue'
import TypedAnswerEditor from './TypedAnswerEditor.vue'
import FilePreviewModal from './FilePreviewModal.vue'
import { resolveAssetUrl } from '@/utils/url'
import { isPlaceholderAttachmentName, answerImageView, fitDrawingSize } from '@/utils/answerAttachment'
import { useConfirmStore } from '@/stores/confirm'

const confirmDialog = useConfirmStore()

const IMAGE_EXTENSIONS = ['.jpg', '.jpeg', '.png', '.webp']

export interface AdditionalAnswerFile {
  id: number
  path: string
  originalName: string
  fileType: 'pdf' | 'image' | 'document'
}

interface Props {
  question: AssignmentQuestion
  assignmentId: number
  modelValue: string
  initialAnnotations?: Record<number, AnnotationLayerJSON>
  initialAttachment?: { path: string; originalName?: string } | null
  initialAdditionalFiles?: AdditionalAnswerFile[]
  readonly?: boolean
  // ICT assessments: Word, PowerPoint, Excel, Publisher and Access files may be handed in too
  officeUploads?: boolean
  rows?: number
  placeholder?: string
  // The order the student arranged their answer's parts in ('typed', 'primary', 'af-<id>')
  partsOrder?: string[]
  /** 'handwriting' when the learner writes their mark sheet in handwriting */
  answerStyle?: string | null
}

const props = withDefaults(defineProps<Props>(), {
  initialAnnotations: () => ({}),
  initialAttachment: null,
  initialAdditionalFiles: () => [],
  readonly: false,
  officeUploads: false,
  rows: 6,
  placeholder: 'Type your answer here...',
  partsOrder: () => [],
  answerStyle: null
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void
  (e: 'submission-id', id: number): void
  (e: 'locked'): void
  // Lets the parent's own "is this question answered" tracking (progress dots, submit
  // confirmation) react to an Upload-mode file the moment it's chosen, instead of only after
  // the next full page load re-fetches answerAttachmentByQuestion from the server.
  (e: 'update:attachment', value: { path: string; originalName?: string } | null): void
  (e: 'update:additional-files', value: AdditionalAnswerFile[]): void
  (e: 'update:parts-order', value: string[]): void
  (e: 'update:answer-style', value: string | null): void
}>()

const API_BASE = '/api'

const attachment = ref(props.initialAttachment)
const uploading = ref(false)
const uploadError = ref('')
const isDragging = ref(false)
const autoCreating = ref(!props.readonly && !attachment.value)

// Supplementary "additional files" - stored separately from the single primary `attachment`
// below (a different backend table entirely, since the primary slot is also what Write mode
// bootstraps its canvas from and the only file the teacher can fully annotate) - but the two are
// merged into one unified gallery for display, so the student never sees "two upload areas".
const additionalFiles = ref<AdditionalAnswerFile[]>([...props.initialAdditionalFiles])
const removingFileKey = ref<string | null>(null)
const previewFile = ref<{ path: string; originalName: string; fileType: 'pdf' | 'image' } | null>(null)

interface GalleryFile {
  key: string
  path: string
  originalName: string
  fileType: 'pdf' | 'image' | 'document'
  isPrimary: boolean
}

// What the file pickers offer - Office files only on ICT assessments
const OFFICE = ['.doc', '.docx', '.xls', '.xlsx', '.ppt', '.pptx', '.pub', '.mdb', '.accdb']
const acceptTypes = computed(() => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', ...(props.officeUploads ? OFFICE : [])].join(','))
const isOfficeFile = (name: string) => OFFICE.some(ext => name.toLowerCase().endsWith(ext))
const extOf = (name: string) => (name.split('.').pop() || '').slice(0, 5)
// A handed-in document can't be previewed here: open it (the browser downloads it)
function downloadFile(file: { path: string; originalName: string }) {
  const a = document.createElement('a')
  a.href = resolveAssetUrl(file.path)
  a.download = file.originalName
  a.click()
}

// The primary file (if a real one has been chosen, not the silent auto-created placeholder)
// always shows first, followed by every additional file in upload order.
const galleryFiles = computed<GalleryFile[]>(() => {
  const files: GalleryFile[] = []
  if (attachment.value?.originalName && !isPlaceholderAttachmentName(attachment.value.originalName)) {
    files.push({
      key: 'primary',
      path: attachment.value.path,
      originalName: attachment.value.originalName,
      fileType: isImageAttachment.value ? 'image' : 'pdf',
      isPrimary: true
    })
  }
  for (const f of additionalFiles.value) {
    files.push({ key: `af-${f.id}`, path: f.path, originalName: f.originalName, fileType: f.fileType, isPrimary: false })
  }
  return files
})

// The parts of this answer - typed text, the page written on (or the uploaded file it was written
// on), each extra file - in the student's chosen order; parts not yet placed follow in the default
// order
const hasWriting = computed(() => Object.values(pdfLayers.value || {}).some(layer => (layer?.objects?.length || 0) > 0))
const answerParts = computed(() => {
  const parts: { key: string; label: string; detail: string; icon: string }[] = []
  const text = (props.modelValue || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim()
  if (text) parts.push({ key: 'typed', label: 'Mark sheet', detail: text.length > 70 ? `${text.slice(0, 70)}…` : text, icon: 'keyboard' })
  if (attachment.value) {
    const uploaded = !!attachment.value.originalName && !isPlaceholderAttachmentName(attachment.value.originalName)
    if (uploaded) parts.push({ key: 'primary', label: attachment.value.originalName!, detail: hasWriting.value ? 'With your writing on it' : 'Uploaded file', icon: isImageAttachment.value ? 'photo' : 'document' })
    else if (hasWriting.value) parts.push({ key: 'primary', label: 'Written page', detail: 'What you wrote or drew', icon: 'pencil' })
  }
  for (const f of additionalFiles.value) {
    parts.push({ key: `af-${f.id}`, label: f.originalName, detail: 'Uploaded file', icon: f.fileType === 'image' ? 'photo' : 'document' })
  }
  return parts
})
const orderedParts = computed(() => {
  const rank = (key: string, fallback: number) => {
    const i = props.partsOrder.indexOf(key)
    return i < 0 ? 1000 + fallback : i
  }
  return answerParts.value.map((p, i) => ({ p, r: rank(p.key, i) })).sort((a, b) => a.r - b.r).map(x => x.p)
})
function movePart(index: number, step: number) {
  const keys = orderedParts.value.map(p => p.key)
  const target = index + step
  if (target < 0 || target >= keys.length) return
  ;[keys[index], keys[target]] = [keys[target], keys[index]]
  emit('update:parts-order', keys)
}

function openPreview(file: { path: string; originalName: string; fileType: 'pdf' | 'image' | 'document' }) {
  // documents are downloaded instead (downloadFile) - only a PDF or a picture is previewed
  if (file.fileType === 'document') return downloadFile(file)
  previewFile.value = { path: file.path, originalName: file.originalName, fileType: file.fileType }
}

const pdfTool = ref<AnnotationTool>('pen')
const pdfColor = ref('#000000')
const pdfStrokeWidth = ref(3)

const pdfRef = ref<InstanceType<typeof PdfAnnotationViewer> | InstanceType<typeof StudentAnswerCanvas> | null>(null)
const fileInputRef = ref<HTMLInputElement | null>(null)
const pdfLayers = ref<Record<number, AnnotationLayerJSON>>({ ...props.initialAnnotations })
const pdfSaveStatus = ref('Ready to save')
const pdfPageCount = ref(0)
const imageDims = ref({ width: 800, height: 1000 })

// Which of the three answer channels is shown - purely a client-side UI preference, recomputed
// fresh on every load (not persisted), inferred from whichever channel already has real content
// so a returning student lands back on the view that matches their existing work.
function inferInitialMode(): AnswerMode {
  // A real (non-placeholder) upload is the most explicit, unambiguous signal - a student can
  // only end up with one by deliberately choosing a file, so it wins over the other channels.
  if (props.initialAttachment && !isPlaceholderAttachmentName(props.initialAttachment.originalName)) return 'upload'
  if ((props.question as any).response_type === 'pdf_annotation') return 'write'
  const plainText = (props.modelValue || '').replace(/<[^>]*>/g, '').trim()
  if (plainText.length > 0) return 'type'
  const hasDrawnContent = Object.values(props.initialAnnotations || {}).some(layer => (layer?.objects?.length || 0) > 0)
  if (hasDrawnContent) return 'write'
  return 'type'
}

const answerMode = ref<AnswerMode>(inferInitialMode())

const isImageAttachment = computed(() => {
  const path = attachment.value?.path || ''
  return IMAGE_EXTENSIONS.some(ext => path.toLowerCase().endsWith(ext))
})

// Every free-response question gets this blank sheet by default unless the teacher uploads
// their own - it isn't a real question document, so it's never shown as "the question" here.
const DEFAULT_ANSWER_DOCUMENT_PATH = '/uploads/defaults/default_answer_sheet.pdf'

const questionPdfUrl = computed(() => {
  const path = props.question.attachment_path
  if (!path || path === DEFAULT_ANSWER_DOCUMENT_PATH) return null
  if ((props.question as any).attachment_type !== 'pdf') return null
  return resolveAssetUrl(path)
})

function measureAttachmentImage() {
  if (!isImageAttachment.value || !attachment.value) return
  const img = new Image()
  img.onload = () => {
    imageDims.value = fitDrawingSize(img.naturalWidth, img.naturalHeight)
  }
  img.src = answerImageView(resolveAssetUrl(attachment.value.path))
}

watch(() => attachment.value?.path, measureAttachmentImage, { immediate: true })

async function uploadFile(file: File) {
  uploading.value = true
  uploadError.value = ''

  const formData = new FormData()
  formData.append('file', file)
  formData.append('assignment_id', String(props.assignmentId))

  try {
    const response = await axios.post(
      `${API_BASE}/student/assignments/questions/${props.question.id}/upload-answer-pdf`,
      formData,
      { headers: { 'Content-Type': 'multipart/form-data' } }
    )
    attachment.value = { path: response.data.data.path, originalName: response.data.data.original_name }
    emit('update:attachment', attachment.value)
    pdfLayers.value = {}
    if (response.data.data.submission_id) {
      emit('submission-id', response.data.data.submission_id)
    }
  } catch (err: any) {
    if (err.response?.status === 403) {
      emit('locked')
    }
    uploadError.value = err.response?.data?.message || 'Failed to upload file'
  } finally {
    uploading.value = false
  }
}

// The question itself (questionPdfUrl) is shown separately above when the teacher uploaded one -
// this workspace always starts from the plain default answer sheet instead, never a copy of the
// question PDF, so the two don't show the same document twice.
const startingDocPath = computed(() => questionPdfUrl.value ? DEFAULT_ANSWER_DOCUMENT_PATH : props.question.attachment_path)

// Builds and uploads the placeholder starting document - either a copy of the teacher's own
// starting doc (question.attachment_path), or a blank white page if the teacher didn't set one.
// Used both to seed a brand-new question (autoCreateBlankCanvas) and to restore a clean slate
// when the student removes their own upload (removeUpload).
async function uploadStartingDocument() {
  if (startingDocPath.value) {
    const response = await fetch(resolveAssetUrl(startingDocPath.value))
    const blob = await response.blob()
    const ext = startingDocPath.value.split('.').pop()?.split(/[?#]/)[0] || 'pdf'
    const mime = blob.type || (ext === 'pdf' ? 'application/pdf' : `image/${ext}`)
    const file = new File([blob], `Assignment file.${ext}`, { type: mime })
    await uploadFile(file)
    return
  }

  const canvas = document.createElement('canvas')
  canvas.width = 800
  canvas.height = 1000
  const ctx = canvas.getContext('2d')
  if (!ctx) return
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)

  const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/png'))
  if (!blob) return

  const file = new File([blob], 'Blank canvas.png', { type: 'image/png' })
  await uploadFile(file)
}

// A question offers a drawing surface even before the student uploads their own file - rather
// than a separate always-blank canvas section (removed per an earlier request), a starting file
// is auto-uploaded into this same "PDF or image" slot the first time the student opens a question
// with nothing here yet, so the toolbar/canvas are ready to write or draw on immediately. Either
// way the student can still replace it via "Replace file", and since it becomes a real uploaded
// attachment, the teacher sees and can mark it exactly like any other uploaded evidence - no
// separate handling needed on the marking side.
async function autoCreateBlankCanvas() {
  if (props.readonly) {
    // Preview/oversight mode (teacher previewing before publish, HOD/admin reviewing) has no
    // real submission to upload into - just point straight at the starting document (if any) so
    // it's actually visible here, instead of silently showing "No file uploaded."
    if (!attachment.value && startingDocPath.value) {
      attachment.value = { path: startingDocPath.value }
    }
    autoCreating.value = false
    return
  }

  if (attachment.value) {
    autoCreating.value = false
    return
  }

  try {
    await uploadStartingDocument()
  } finally {
    autoCreating.value = false
  }
}

onMounted(autoCreateBlankCanvas)

async function removeUpload() {
  if (props.readonly || uploading.value) return
  await uploadStartingDocument()
}

async function uploadAdditionalFile(file: File) {
  const formData = new FormData()
  formData.append('file', file)
  formData.append('assignment_id', String(props.assignmentId))

  const response = await axios.post(
    `${API_BASE}/student/assignments/questions/${props.question.id}/answer-attachments`,
    formData,
    { headers: { 'Content-Type': 'multipart/form-data' } }
  )
  const added: AdditionalAnswerFile = {
    id: response.data.data.id,
    path: response.data.data.path,
    originalName: response.data.data.original_name,
    fileType: response.data.data.kind
  }
  additionalFiles.value = [...additionalFiles.value, added]
  emit('update:additional-files', additionalFiles.value)
  if (response.data.data.submission_id) {
    emit('submission-id', response.data.data.submission_id)
  }
}

// Unified "add files" entry point for the merged gallery - as long as there's no real primary
// file yet, the first file added fills that slot (so there's always exactly one annotatable
// primary file once at least one real file exists, and Write mode always has something to draw
// on); every file after that goes into the additional-files table. Removing the primary file
// later naturally "reopens" the slot for the next upload to fill.
async function addFiles(files: File[]) {
  if (!files.length) return
  uploading.value = true
  uploadError.value = ''

  try {
    for (const file of files) {
      const hasRealPrimary = attachment.value?.originalName && !isPlaceholderAttachmentName(attachment.value.originalName)
      // A page the student has already written on stays - the upload is added alongside it, so
      // one answer can combine writing and uploaded work
      if (!hasRealPrimary && !hasWriting.value && !isOfficeFile(file.name)) {
        await uploadFile(file)
      } else {
        await uploadAdditionalFile(file)
      }
    }
  } catch (err: any) {
    if (err.response?.status === 403) {
      emit('locked')
    }
    uploadError.value = err.response?.data?.message || 'Failed to upload file'
  } finally {
    uploading.value = false
  }
}

function onFilesSelected(e: Event) {
  const input = e.target as HTMLInputElement
  const files = input.files ? Array.from(input.files) : []
  input.value = ''
  addFiles(files)
}

function onDrop(e: DragEvent) {
  isDragging.value = false
  const files = e.dataTransfer?.files ? Array.from(e.dataTransfer.files) : []
  addFiles(files)
}

async function removeAdditionalFile(fileId: number) {
  await axios.delete(`${API_BASE}/student/assignments/questions/${props.question.id}/answer-attachments/${fileId}`)
  additionalFiles.value = additionalFiles.value.filter(f => f.id !== fileId)
  emit('update:additional-files', additionalFiles.value)
}

async function removeGalleryFile(file: GalleryFile) {
  if (props.readonly || removingFileKey.value) return
  if (!await confirmDialog.open({ title: 'Remove file', message: `Remove ${file.originalName}? This cannot be undone.`, confirmLabel: 'Remove', danger: true })) return

  removingFileKey.value = file.key
  try {
    if (file.isPrimary) {
      await removeUpload()
    } else {
      const id = Number(file.key.replace('af-', ''))
      await removeAdditionalFile(id)
    }
  } catch (err: any) {
    uploadError.value = err.response?.data?.message || 'Failed to remove file'
  } finally {
    removingFileKey.value = null
  }
}

let saveTimeout: number | null = null

function onPdfLayersChange(pages: Record<number, AnnotationLayerJSON>) {
  const changedPage = Number(
    Object.keys(pages).find(p => pages[Number(p)] !== pdfLayers.value[Number(p)]) || 1
  )
  pdfLayers.value = pages
  pdfSaveStatus.value = 'Unsaved changes'

  if (saveTimeout) clearTimeout(saveTimeout)
  saveTimeout = window.setTimeout(async () => {
    pdfSaveStatus.value = 'Saving…'
    try {
      const response = await axios.post(`${API_BASE}/student/assignments/questions/${props.question.id}/answer-annotations`, {
        assignment_id: props.assignmentId,
        page_number: changedPage,
        annotation_data: pages[changedPage] || { objects: [] }
      })
      if (response.data.data?.submission_id) {
        emit('submission-id', response.data.data.submission_id)
      }
      pdfSaveStatus.value = 'Saved'
    } catch (err: any) {
      if (err.response?.status === 403) {
        pdfSaveStatus.value = 'This attempt is already submitted - not saved'
        emit('locked')
      } else {
        pdfSaveStatus.value = 'Save failed'
      }
    }
  }, 1500)
}
</script>

<style scoped>
.free-response-answer__panel {
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  overflow: hidden;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.dark .free-response-answer__panel {
  border-color: #374151;
}

.free-response-answer__workspace {
  height: min(500px, 65vh);
  min-height: 280px;
  overflow: auto;
  background-image: linear-gradient(#e5e7eb 1px, transparent 1px), linear-gradient(90deg, #e5e7eb 1px, transparent 1px);
  background-size: 24px 24px;
}

.dark .free-response-answer__workspace {
  background-image: linear-gradient(#374151 1px, transparent 1px), linear-gradient(90deg, #374151 1px, transparent 1px);
}

@media (max-width: 640px) {
  .free-response-answer__workspace {
    height: min(360px, 55vh);
    min-height: 240px;
  }
}

.free-response-answer__dropzone {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 28px 16px;
  border: 2px dashed #c7d2fe;
  border-radius: 10px;
  background-color: #eef2ff;
  cursor: pointer;
  transition: border-color 0.15s, background-color 0.15s;
}

.dark .free-response-answer__dropzone {
  border-color: #4338ca;
  background-color: rgba(99, 102, 241, 0.08);
}

.free-response-answer__dropzone--active {
  border-color: #6366f1;
  background-color: #e0e7ff;
}

.dark .free-response-answer__dropzone--active {
  background-color: rgba(99, 102, 241, 0.18);
}

.free-response-answer__dropzone-icon {
  font-size: 20px;
  color: #4f46e5;
}

.dark .free-response-answer__dropzone-icon {
  color: #a5b4fc;
}

.free-response-answer__thumb {
  flex-shrink: 0;
  width: 48px;
  height: 48px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #f9fafb;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  cursor: zoom-in;
  padding: 0;
}

.dark .free-response-answer__thumb {
  border-color: #4b5563;
  background: #1f2937;
}

.free-response-answer__thumb--tile {
  width: 100%;
  aspect-ratio: 1 / 1;
  height: auto;
}

.free-response-answer__thumb-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.free-response-answer__thumb-icon {
  font-size: 20px;
}

.free-response-answer__thumb-remove {
  position: absolute;
  top: -6px;
  right: -6px;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: #dc2626;
  color: #fff;
  font-size: 11px;
  line-height: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #fff;
  cursor: pointer;
}

.dark .free-response-answer__thumb-remove {
  border-color: #1f2937;
}

.free-response-answer__thumb-remove:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.free-response-answer__add-tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  width: 100%;
  aspect-ratio: 1 / 1;
  border: 1px dashed #c7d2fe;
  border-radius: 8px;
  background-color: #eef2ff;
  color: #4f46e5;
  cursor: pointer;
  text-align: center;
}

.dark .free-response-answer__add-tile {
  border-color: #4338ca;
  background-color: rgba(99, 102, 241, 0.08);
  color: #a5b4fc;
}

.free-response-answer__add-tile-icon {
  font-size: 20px;
  line-height: 1;
}

.free-response-answer__add-tile-label {
  font-size: 11px;
  font-weight: 500;
  padding: 0 4px;
}

/* a PDF shows every page one under the other: the box grows with it instead of scrolling inside */
.free-response-answer__workspace:has(.pdf-viewer) {
  height: auto;
  min-height: 0;
  overflow: visible;
}
</style>
