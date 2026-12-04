<template>
  <!-- A report opened in the system: the report itself, as the learner sees it (there the head
       teacher's comment can be typed), or with "PDF view" exactly as its PDF - A4 pages in the
       browser's own PDF viewer (pages, zoom, print). The learner's "View as PDF" opens as the PDF.
       Where the browser can't show a PDF in the page (most phones) it stays in page view. -->
  <div class="fixed inset-0 z-50 flex flex-col bg-gray-900/80 backdrop-blur-sm" role="dialog" aria-modal="true" :aria-label="title">
    <div class="flex flex-wrap items-center gap-2 px-3 sm:px-4 py-2 bg-gray-900 text-white shadow">
      <p class="min-w-0 flex-1 truncate text-sm font-semibold">{{ title }}</p>
      <button v-if="canShowPdf" type="button" class="viewer-btn" @click="toggleMode">{{ mode === 'pdf' ? 'Page view' : 'PDF view' }}</button>
      <button type="button" class="viewer-btn viewer-btn-main" :disabled="busy" @click="download">{{ busy && mode === 'page' ? 'Preparing PDF…' : 'Download PDF' }}</button>
      <button type="button" class="viewer-btn" :disabled="mode === 'pdf' && !url" @click="print">Print</button>
      <button type="button" class="viewer-btn" @click="emit('close')">Close</button>
    </div>

    <div class="relative flex-1 min-h-0">
      <template v-if="mode === 'pdf'">
        <iframe v-if="url" ref="frame" :src="`${url}#zoom=100`" class="block w-full h-full border-0 bg-gray-700" :title="title"></iframe>
        <div v-else class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-white">
          <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-white"></div>
          <p class="text-sm">{{ failed ? 'Could not prepare the PDF.' : 'Preparing the report…' }}</p>
          <button v-if="failed" type="button" class="viewer-btn" @click="mode = 'page'">Show page view</button>
        </div>
      </template>
      <!-- the report itself: on show in page view; off screen at print width in PDF view, where it is captured -->
      <div ref="pageWrap" :class="mode === 'page' ? 'absolute inset-0 overflow-y-auto p-3 sm:p-6' : 'offscreen'">
        <div :class="mode === 'page' ? 'max-w-5xl mx-auto' : ''">
          <slot />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, watch, nextTick, onMounted, onUnmounted } from 'vue'
import type jsPDF from 'jspdf'
import { elementToPdf } from '@/utils/reportCardPdf'

const props = defineProps<{
  title: string
  filename: string
  /** changes when the report shown changes (the PDF is made again) */
  version: unknown
  /** open as the PDF (the learner's "View as PDF"); otherwise the report opens as the page itself,
   *  as the learner sees it, with "PDF view" a click away */
  startInPdf?: boolean
}>()
const emit = defineEmits<{ close: [] }>()

// Chrome, Edge, Firefox and Safari on a computer show a PDF in the page; phones mostly don't
const canShowPdf = (navigator as Navigator & { pdfViewerEnabled?: boolean }).pdfViewerEnabled !== false && window.innerWidth >= 768
const mode = ref<'pdf' | 'page'>(canShowPdf && props.startInPdf ? 'pdf' : 'page')
const url = ref<string | null>(null)
const failed = ref(false)
const busy = ref(false)
const pageWrap = ref<HTMLElement | null>(null)
const frame = ref<HTMLIFrameElement | null>(null)
let pdf: jsPDF | null = null

const reportEl = () => pageWrap.value?.querySelector<HTMLElement>('.report-card') ?? null

const clearUrl = () => {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = null
}

/** the PDF of the report as it is now */
async function makePdf(): Promise<jsPDF | null> {
  await nextTick()
  await new Promise(r => setTimeout(r, 150)) // its QR code and pictures
  const el = reportEl()
  if (!el) return null
  return elementToPdf(el)
}

let seq = 0
async function showPdf() {
  const mine = ++seq
  clearUrl()
  failed.value = false
  pdf = null
  busy.value = true
  try {
    const made = await makePdf()
    if (mine !== seq || !made) return
    pdf = made
    made.setProperties({ title: props.title }) // the name the PDF viewer shows
    url.value = URL.createObjectURL(made.output('blob'))
  } catch {
    if (mine === seq) failed.value = true
  } finally {
    if (mine === seq) busy.value = false
  }
}

function toggleMode() {
  if (mode.value === 'pdf') {
    mode.value = 'page'
  } else {
    mode.value = 'pdf'
    showPdf() // made again: a comment may have been written in page view
  }
}

async function download() {
  if (mode.value === 'pdf' && pdf) {
    pdf.save(props.filename)
    return
  }
  busy.value = true
  try {
    ;(await makePdf())?.save(props.filename)
  } finally {
    busy.value = false
  }
}

function print() {
  if (mode.value === 'pdf') {
    try {
      frame.value?.contentWindow?.focus()
      frame.value?.contentWindow?.print()
      return
    } catch { /* falls back to the page */ }
  }
  window.print()
}

watch(() => props.version, () => { if (mode.value === 'pdf') showPdf() })

const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') emit('close') }
onMounted(() => {
  window.addEventListener('keydown', onKey)
  document.body.style.overflow = 'hidden'
  if (mode.value === 'pdf') showPdf()
})
onUnmounted(() => {
  seq++
  clearUrl()
  window.removeEventListener('keydown', onKey)
  document.body.style.overflow = ''
})
</script>

<style scoped>
.offscreen {
  position: fixed;
  left: -10000px;
  top: 0;
  width: 900px;
}
.viewer-btn {
  padding: 6px 12px;
  font-size: 12px;
  font-weight: 600;
  border-radius: 8px;
  background: #fff;
  color: #1f2937;
  border: 1px solid #d1d5db;
}
.viewer-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.viewer-btn-main { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.viewer-btn-main:hover:not(:disabled) { background: #4338ca; }
</style>
