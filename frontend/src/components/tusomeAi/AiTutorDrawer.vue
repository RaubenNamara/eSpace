<script setup lang="ts">
/**
 * The Tusome AI tutor beside a reader (eNotes, eLibrary). A drawer on the right holds Tusome AI's
 * tutor panel in a frame; it is signed in through the backend hand-off (TusomeAiController,
 * to=tutor). The reader calls explain() with what the person is reading; that is sent to the
 * frame with postMessage, to Tusome AI's address only, and answers come from Tusome AI.
 * The frame is loaded once and kept while the reader is open, so follow-up questions continue.
 * It is loaded quietly a moment after the reader opens, so the first Explain answers (and starts
 * speaking) at once instead of waiting for the sign-in.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { sendTusomeAiTheme, tusomeAiName, tusomeAiOrigin, tusomeAiSide } from '@/utils/tusomeAi'
import { useThemeStore } from '@/stores/theme'
import AiNotAnswering from './AiNotAnswering.vue'

export interface TutorRequest {
  // listen: read the page aloud as written, without explaining it
  mode?: 'explain' | 'simpler' | 'example' | 'quiz' | 'teach' | 'wholepage' | 'listen'
  selection: string
  context?: string
  // page_id: the eNote page's id, so Tusome AI can give everyone the same saved explanation
  meta: { kind: 'enote' | 'library'; title?: string; subject?: string | null; class_level?: string | null; page?: number | null; page_id?: number | null }
  // a picture of the page (data: URL), when the page has no text of its own; Tusome AI reads it
  image?: string
}

const authStore = useAuthStore()
const name = computed(() => tusomeAiName(authStore.userRole))
const open = ref(false)
const started = ref(false) // the frame is created shortly after the reader opens, or on first use
const ready = ref(false)
const frame = ref<HTMLIFrameElement | null>(null)
let pending: TutorRequest | null = null

function send(req: TutorRequest) {
  frame.value?.contentWindow?.postMessage({ source: 'tusome', type: 'explain', ...req }, tusomeAiOrigin)
}

/** Opens the drawer and asks the tutor about this text. */
function explain(req: TutorRequest) {
  open.value = true
  started.value = true
  if (ready.value) send(req)
  else {
    pending = req // sent when the tutor says it is ready
    waitForTutor()
  }
}

// No answer from Tusome AI: say so, with Try again and Close. The panel's own close button is inside
// the frame, so without this a phone (the panel fills the screen) had no way back to the page.
const silent = ref(false)
const attempt = ref(0)
let silentTimer = 0
function waitForTutor() {
  clearTimeout(silentTimer)
  silent.value = false
  silentTimer = window.setTimeout(() => (silent.value = !ready.value), 20000)
}
function tryAgain() {
  attempt.value++
  waitForTutor()
}
function closePanel() {
  open.value = false
  pending = null
}

// The panel follows Tusome's light or dark theme, now and when it is switched.
const themeStore = useThemeStore()
const frameSrc = `/api/integrations/tusome-ai/sso?embed=1&to=tutor&theme=${themeStore.isDarkMode ? 'dark' : 'light'}${tusomeAiSide(authStore)}`
watch(() => themeStore.isDarkMode, (dark) => sendTusomeAiTheme(frame.value, dark))

function onMessage(e: MessageEvent) {
  if (e.origin !== tusomeAiOrigin) return
  const d = e.data as { source?: string; type?: string } | null
  if (!d || d.source !== 'tusome-ai') return
  if (d.type === 'ready') {
    ready.value = true
    silent.value = false
    clearTimeout(silentTimer)
    sendTusomeAiTheme(frame.value, themeStore.isDarkMode)
    if (pending) {
      send(pending)
      pending = null
    }
  } else if (d.type === 'close') {
    open.value = false
  }
}

let preloadTimer = 0
onMounted(() => {
  window.addEventListener('message', onMessage)
  preloadTimer = window.setTimeout(() => (started.value = true), 1500)
})
onBeforeUnmount(() => {
  window.removeEventListener('message', onMessage)
  clearTimeout(preloadTimer)
  clearTimeout(silentTimer)
})

defineExpose({ explain, close: () => (open.value = false) })
</script>

<template>
  <!-- slides in from the right -->
  <Transition
    enter-active-class="transition duration-300 ease-out"
    enter-from-class="translate-x-full opacity-0"
    leave-active-class="transition duration-200 ease-in"
    leave-to-class="translate-x-full opacity-0"
  >
  <div
    v-if="started"
    v-show="open"
    class="fixed top-0 right-0 bottom-0 z-[70] w-full sm:w-[440px] bg-white dark:bg-gray-900 shadow-[-16px_0_40px_-12px_rgba(15,37,99,0.35)] sm:rounded-l-2xl overflow-hidden flex flex-col"
    role="complementary"
    :aria-label="name"
  >
    <div v-if="!ready" class="absolute inset-0 flex items-center justify-center gap-3 text-gray-500 dark:text-gray-400 text-sm">
      <span class="w-4 h-4 rounded-full border-2 border-indigo-200 border-t-indigo-600 animate-spin" aria-hidden="true"></span>
      Opening {{ name }}...
    </div>
    <AiNotAnswering v-if="silent && !ready" :name="name" closable @retry="tryAgain" @close="closePanel" />
    <button
      v-if="!ready"
      type="button"
      class="absolute top-3 right-3 z-20 w-10 h-10 rounded-xl flex items-center justify-center text-gray-600 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700"
      :aria-label="`Close ${name}`"
      @click="closePanel"
    >
      <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
    </button>
    <iframe
      ref="frame"
      :key="attempt"
      :src="frameSrc"
      :title="name"
      class="block w-full h-full border-0"
      allow="clipboard-read; clipboard-write; autoplay; fullscreen"
    ></iframe>
  </div>
  </Transition>
</template>
