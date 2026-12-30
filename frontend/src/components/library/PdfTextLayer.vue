<template>
  <!-- The page's words, invisible, laid exactly over its picture so they can be selected. A
       scanned page has no words of its own, so nothing can be selected on it. -->
  <div class="pdf-text-clip" :style="clip">
    <div ref="layer" class="pdf-text" :data-page="page" :style="{ left: `${offset.x}px`, top: `${offset.y}px`, '--scale-factor': String(shown) }"></div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { TextLayer } from 'pdfjs-dist/legacy/build/pdf.mjs'
import type { PageTrim } from '@/utils/pdfMargins'

const props = defineProps<{
  doc: any
  page: number
  /** the sheet it lies on, in CSS pixels */
  width: number
  height: number
  /** the margins cut off the page's picture (phones) */
  trim?: PageTrim | null
}>()

const layer = ref<HTMLElement | null>(null)
const natural = ref({ w: 0, h: 0 })
const cut = computed(() => props.trim ?? { left: 0, top: 0, right: 0, bottom: 0 })

// The picture keeps its shape, centred on the sheet (BookFlipbook draws it so) - and so do the words
const picture = computed(() => ({
  w: natural.value.w * (1 - cut.value.left - cut.value.right),
  h: natural.value.h * (1 - cut.value.top - cut.value.bottom),
}))
const shown = computed(() => (picture.value.w ? Math.min(props.width / picture.value.w, props.height / picture.value.h) : 1))
const clip = computed(() => {
  const w = picture.value.w * shown.value
  const h = picture.value.h * shown.value
  return { width: `${w}px`, height: `${h}px`, left: `${(props.width - w) / 2}px`, top: `${(props.height - h) / 2}px` }
})
const offset = computed(() => ({
  x: -natural.value.w * cut.value.left * shown.value,
  y: -natural.value.h * cut.value.top * shown.value,
}))

let task: InstanceType<typeof TextLayer> | null = null
let run = 0
async function draw() {
  const mine = ++run
  task?.cancel()
  task = null
  const el = layer.value
  if (!el || !props.doc) return
  el.replaceChildren()
  try {
    const page = await props.doc.getPage(props.page)
    if (mine !== run) return
    const viewport = page.getViewport({ scale: 1 })
    natural.value = { w: viewport.width, h: viewport.height }
    task = new TextLayer({ textContentSource: page.streamTextContent(), container: el, viewport })
    await task.render()
    if (mine !== run) return
    end = document.createElement('div')
    end.className = 'pdf-text-end'
    el.append(end)
  } catch {
    // the page still reads as a picture
  }
}

// Dragging across the gap between two lines would otherwise jump the selection to the end of the
// page: while selecting, an unselectable sheet sits right behind the words last reached (the way
// pdf.js's own viewer does it).
let end: HTMLElement | null = null
let before: Range | null = null
function onDown(e: PointerEvent) {
  if (layer.value?.contains(e.target as Node)) layer.value.classList.add('selecting')
}
function onUp() {
  const el = layer.value
  if (!el?.classList.contains('selecting')) return
  el.classList.remove('selecting')
  before = null
  if (end) el.append(end)
}
function onChange() {
  const el = layer.value
  const s = document.getSelection()
  if (!el || !end || !el.classList.contains('selecting') || !s?.rangeCount) return
  const range = s.getRangeAt(0)
  if (!range.intersectsNode(el)) return
  const movedStart = !!before && (range.compareBoundaryPoints(Range.END_TO_END, before) === 0 || range.compareBoundaryPoints(Range.START_TO_END, before) === 0)
  let anchor: Node | null = movedStart ? range.startContainer : range.endContainer
  if (anchor.nodeType === Node.TEXT_NODE) anchor = anchor.parentNode
  if (anchor && anchor !== el && anchor !== end && el.contains(anchor) && anchor.parentNode) {
    anchor.parentNode.insertBefore(end, movedStart ? anchor : anchor.nextSibling)
  }
  before = range.cloneRange()
}

onMounted(() => {
  void draw()
  document.addEventListener('pointerdown', onDown)
  document.addEventListener('pointerup', onUp)
  document.addEventListener('pointercancel', onUp)
  document.addEventListener('selectionchange', onChange)
})
watch(() => [props.doc, props.page], () => void draw())
onBeforeUnmount(() => {
  run++
  task?.cancel()
  document.removeEventListener('pointerdown', onDown)
  document.removeEventListener('pointerup', onUp)
  document.removeEventListener('pointercancel', onUp)
  document.removeEventListener('selectionchange', onChange)
})
</script>

<style scoped>
.pdf-text-clip {
  position: absolute;
  overflow: hidden;
  pointer-events: none;
}
.pdf-text {
  position: absolute;
  line-height: 1;
  text-align: initial;
  text-size-adjust: none;
  -webkit-text-size-adjust: none;
  forced-color-adjust: none;
  transform-origin: 0 0;
}
/* pdf.js makes these, so they carry no scope of ours. Only the words take the pointer: a press
   between them still reaches the book. */
.pdf-text :deep(span),
.pdf-text :deep(br) {
  position: absolute;
  color: transparent;
  white-space: pre;
  cursor: text;
  transform-origin: 0% 0%;
  pointer-events: auto;
  user-select: text;
  -webkit-user-select: text;
}
.pdf-text :deep(span.markedContent) {
  top: 0;
  height: 0;
}
.pdf-text :deep(::selection) {
  color: transparent;
  background: rgb(27 63 160 / 0.28);
}
.pdf-text :deep(.pdf-text-end) {
  display: none;
  position: absolute;
  inset: 0;
  z-index: 0;
  cursor: default;
  user-select: none;
  -webkit-user-select: none;
}
.pdf-text.selecting :deep(.pdf-text-end) {
  display: block;
  pointer-events: auto;
}
.pdf-text :deep(> span) {
  z-index: 1;
}
</style>
