<script setup lang="ts">
/**
 * Tusome AI inside Tusome. Tusome AI is a separate service (its own server); this page keeps the
 * Tusome menu and top bar and shows it in a frame. The frame starts at the backend hand-off
 * (TusomeAiController), which signs the person in to Tusome AI with a signed one-use pass;
 * `embed=1` tells Tusome AI to hide its own header since Tusome's surrounds it.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useThemeStore } from '../stores/theme'
import { useRouter } from 'vue-router'
import { keepAiQuestions, sendTusomeAiTheme, tusomeAiOrigin, tusomeAiSide } from '../utils/tusomeAi'

const NAMES: Record<string, string> = { student: 'Akili AI', teacher: 'Hekima AI', hod: 'Kiongozi AI', admin: 'Busara AI', super_admin: 'Busara AI' }

const authStore = useAuthStore()
const router = useRouter()
const name = computed(() => NAMES[String(authStore.userRole)] ?? 'Tusome AI')
const wrap = ref<HTMLElement | null>(null)
const height = ref('calc(100dvh - 5rem)')
const loaded = ref(false)
const themeStore = useThemeStore()
const frame = ref<HTMLIFrameElement | null>(null)
// Opens in Tusome's current theme; later switches (the sun/moon button) are sent to the frame
// without reloading it.
const src = `/api/integrations/tusome-ai/sso?embed=1&theme=${themeStore.isDarkMode ? 'dark' : 'light'}${tusomeAiSide(authStore)}`
watch(() => themeStore.isDarkMode, (dark) => sendTusomeAiTheme(frame.value, dark))

// The frame stays hidden behind "Opening..." until Tusome AI says the assistant is on screen, so
// its sign-in steps are never seen. If that message never comes (an old Tusome AI, a problem
// page), the frame is shown anyway after a while.
let fallback = 0
function onMessage(e: MessageEvent) {
  const d = e.data as { source?: string; type?: string; title?: unknown; text?: unknown } | null
  if (e.origin !== tusomeAiOrigin || !d || d.source !== 'tusome-ai') return
  if (d.type === 'ready') {
    loaded.value = true
    sendTusomeAiTheme(frame.value, themeStore.isDarkMode)
  } else if (d.type === 'send-questions' && typeof d.text === 'string' && d.text.trim() && canMakeAssessments.value) {
    // "Send to Tusome" on Tusome AI's Create page: a new assessment, its import box filled in
    keepAiQuestions({ title: typeof d.title === 'string' ? d.title : '', text: d.text, from: name.value })
    router.push({ name: 'AssignmentBuilder', query: { from: 'ai' } })
  }
}
// whoever may open the teacher's assessment builder (teachers, and HODs who also teach)
const canMakeAssessments = computed(() => authStore.hasRole('teacher'))
function frameLoaded() {
  sendTusomeAiTheme(frame.value, themeStore.isDarkMode)
  clearTimeout(fallback)
  fallback = window.setTimeout(() => (loaded.value = true), 8000)
}

// The frame fills exactly the space between Tusome's top bar and, on a phone, the students' tab bar
// along the bottom - which otherwise covered the message box. The page's own bottom padding (kept
// for that tab bar) is taken back, so the page itself never scrolls. Measured again when the
// screen turns, the window changes size or a phone's keyboard opens (visualViewport).
const bottomPull = ref('0px')
function fit() {
  if (!wrap.value) return
  const top = wrap.value.getBoundingClientRect().top + window.scrollY
  const tabs = document.querySelector<HTMLElement>('nav[aria-label="Main"]')
  const tabsHeight = tabs && getComputedStyle(tabs).display !== 'none' && getComputedStyle(tabs).position === 'fixed' ? tabs.offsetHeight : 0
  const viewHeight = window.visualViewport?.height ?? window.innerHeight
  height.value = `${Math.max(360, Math.round(viewHeight - top - tabsHeight))}px`
  const main = wrap.value.closest('main')
  const mainPad = main ? parseFloat(getComputedStyle(main).paddingBottom) || 0 : 0
  bottomPull.value = `-${mainPad}px`
}

onMounted(() => {
  nextTick(fit)
  setTimeout(fit, 300) // after the top bar and tab bar have settled
  window.addEventListener('resize', fit)
  window.addEventListener('orientationchange', fit)
  window.visualViewport?.addEventListener('resize', fit)
  window.addEventListener('message', onMessage)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', fit)
  window.removeEventListener('orientationchange', fit)
  window.visualViewport?.removeEventListener('resize', fit)
  window.removeEventListener('message', onMessage)
  clearTimeout(fallback)
})
</script>

<template>
  <div ref="wrap" class="relative -mx-4 -mt-4 sm:-mx-6 sm:-mt-6 overflow-hidden bg-cream-100 dark:bg-gray-950" :style="{ height, marginBottom: bottomPull }">
    <div v-if="!loaded" class="absolute inset-0 flex items-center justify-center gap-3 text-gray-500 dark:text-gray-400 text-sm">
      <span class="w-4 h-4 rounded-full border-2 border-indigo-200 border-t-indigo-600 animate-spin" aria-hidden="true"></span>
      Opening {{ name }}...
    </div>
    <iframe
      ref="frame"
      :src="src"
      :title="name"
      class="block w-full h-full border-0 transition-opacity duration-300"
      :class="loaded ? 'opacity-100' : 'opacity-0'"
      allow="clipboard-read; clipboard-write; autoplay; microphone; fullscreen"
      @load="frameLoaded"
    ></iframe>
  </div>
</template>
