<template>
  <!-- Listen and learn: an eNote read aloud page after page, as written or in simple English, with the
       sentence being read lit up. The device's own voice reads, so it is free, and a topic saved for
       offline can be listened to without internet. -->
  <div class="w-full max-w-4xl mx-auto">
    <PageHeader :title="topic ? 'Now listening' : 'Listen'" :description="topic ? '' : 'Your eNotes read aloud, one page after another. Good for revising on the way home.'" icon="speaker" accent="indigo">
      <template v-if="topic" #actions><button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700" @click="leave">All topics</button></template>
    </PageHeader>

    <Skeleton v-if="loading" variant="list" :count="4" />
    <EmptyState v-else-if="failed" icon="warning" tone="amber" title="This could not load" message="Check your internet and try again. Topics you saved for offline still work.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="start">Try again</button>
    </EmptyState>

    <!-- The player -->
    <template v-else-if="topic">
      <section class="sd-card">
        <div class="p-4 flex flex-wrap items-center gap-3 border-b border-gray-100 dark:border-gray-700/60">
          <span class="sd-topic-art flex-shrink-0"><SubjectMonogram :code="code(topic.subject_name || 'eNotes')" :color="tint(topic.subject_name || 'eNotes')" /></span>
          <div class="min-w-0 flex-1 basis-40"><p class="font-bold text-[#061a55] dark:text-white line-clamp-2">{{ topic.title }}</p><p class="text-xs text-gray-600 dark:text-gray-300">Page {{ at + 1 }} of {{ topic.pages.length }}</p></div>
          <div class="flex w-full sm:w-auto p-1 rounded-xl bg-gray-100 dark:bg-gray-700 flex-shrink-0" role="radiogroup" aria-label="How to read it">
            <button v-for="m in MODES" :key="m.v" type="button" role="radio" :aria-checked="mode === m.v" class="flex-1 sm:flex-none px-3 py-1.5 rounded-lg text-sm font-semibold" :class="mode === m.v ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200'" @click="setMode(m.v)">{{ m.l }}</button>
          </div>
        </div>

        <div ref="words" class="p-4 sm:p-6 h-[calc(100dvh-34.5rem)] min-h-[170px] sm:h-[46vh] sm:min-h-[240px] overflow-y-auto text-[1.05rem] leading-8 text-gray-700 dark:text-gray-200" aria-live="off">
          <div v-if="preparing" class="space-y-3"><div v-for="i in 5" :key="i" class="h-5 rounded bg-gray-100 dark:bg-gray-700/50 animate-pulse"></div><p class="text-sm text-gray-600 dark:text-gray-300">{{ slow ? 'You are the first to ask for this page, so it takes a minute or two. After that it opens at once for everyone.' : 'Putting this page in simple English…' }}</p></div>
          <p v-else-if="!lines.length" class="text-gray-600 dark:text-gray-300">There are no words to read on this page.</p>
          <template v-else>
            <p v-if="fallback" class="mb-3 rounded-xl bg-amber-50 dark:bg-amber-900/20 px-3.5 py-2.5 text-sm leading-6 text-gray-800 dark:text-gray-100">{{ fallback }}</p>
            <button v-for="(s, i) in lines" :key="`${at}-${i}`" type="button" class="block w-full text-left rounded-lg px-2 py-0.5 break-words" :class="i === line ? 'bg-gold-200 dark:bg-gold-400/25 text-[#061a55] dark:text-white font-medium' : 'hover:bg-gray-50 dark:hover:bg-gray-700/40'" :data-on="i === line || undefined" @click="playFrom(i)">{{ s }}</button>
          </template>
        </div>

        <div class="px-4 py-3 border-t border-gray-100 dark:border-gray-700/60">
          <div class="h-1.5 rounded-full bg-blue-100 dark:bg-gray-700 overflow-hidden" aria-hidden="true"><span class="block h-full bg-indigo-600 dark:bg-indigo-400 transition-[width] duration-300" :style="{ width: `${lines.length ? ((line + 1) / lines.length) * 100 : 0}%` }"></span></div>
          <div class="mt-3 flex items-center justify-between gap-2">
            <button type="button" class="ls-small w-16" :aria-label="`Speed ${rate} times. Change`" @click="nextRate">{{ rate }}×</button>
            <div class="flex items-center gap-3">
              <button type="button" class="ls-round" :disabled="at === 0" aria-label="Page before" @click="goTo(at - 1)"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M6 5h2v14H6zM20 5v14L9 12z" /></svg></button>
              <button type="button" class="w-16 h-16 rounded-full bg-indigo-600 hover:bg-indigo-700 text-white flex items-center justify-center disabled:opacity-50" :disabled="preparing || !lines.length || !canSpeak" :aria-label="playing ? 'Pause' : 'Play'" @click="toggle">
                <svg class="w-7 h-7" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path v-if="playing" d="M7 5h4v14H7zM14 5h4v14h-4z" /><path v-else d="M8 5v14l11-7z" /></svg>
              </button>
              <button type="button" class="ls-round" :disabled="at + 1 >= topic.pages.length" aria-label="Next page" @click="goTo(at + 1)"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M16 5h2v14h-2zM4 5v14l11-7z" /></svg></button>
            </div>
            <RouterLink :to="`/student/enotes/${topic.id}?resumePage=${topic.pages[at].id}`" class="ls-small w-16 text-center">Read</RouterLink>
          </div>
        </div>
      </section>
      <p v-if="!canSpeak" class="mt-3 sd-card px-4 py-3 text-sm text-gray-700 dark:text-gray-200">This browser has no English voice to read with. On a phone, turn on Text-to-speech in the settings, or open Tusome in Chrome. You can still read the words here.</p>
    </template>

    <!-- Choose a topic -->
    <EmptyState v-else-if="!topics.length" icon="speaker" title="Nothing to listen to yet" message="Your eNotes appear here once a teacher publishes them to your class." />
    <template v-else>
      <input v-if="topics.length > 8" v-model="find" type="search" placeholder="Find a topic" aria-label="Find a topic" class="mb-3 w-full px-4 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white">
      <ul class="grid gap-3 sm:grid-cols-2">
        <li v-for="t in found" :key="t.id" class="sd-card p-3 flex flex-col">
          <RouterLink :to="{ path: '/student/listen', query: { topic: String(t.id) } }" class="flex flex-1 items-center gap-3">
            <span class="sd-topic-art flex-shrink-0"><SubjectMonogram :code="code(t.subject_name || 'eNotes')" :color="tint(t.subject_name || 'eNotes')" /></span>
            <span class="min-w-0 flex-1"><span class="block text-sm font-bold text-[#061a55] dark:text-white line-clamp-2">{{ t.title }}</span><span class="block text-xs text-gray-600 dark:text-gray-300 truncate">{{ [t.subject_name, place(t.id) ? `Stopped at page ${place(t.id)! + 1}` : ''].filter(Boolean).join(' · ') }}</span></span>
            <span class="w-10 h-10 rounded-full bg-indigo-600 text-white flex-shrink-0 flex items-center justify-center"><AppIcon name="play" class="w-5 h-5" /></span>
          </RouterLink>
          <SaveOfflineButton :item="t" />
        </li>
      </ul>
      <p v-if="!found.length" class="mt-4 text-center text-gray-600 dark:text-gray-300">No topic matches "{{ find }}".</p>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import SubjectMonogram from '@/components/dashboard/SubjectMonogram.vue'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { offline } from '@/utils/offline/enotes'
import SaveOfflineButton from '@/components/offline/SaveOfflineButton.vue'
import { pickVoice, sentencesOf, splitSentences } from '@/utils/speech'

interface TopicRow { id: number; title: string; subject_name?: string | null }
interface Topic extends TopicRow { pages: { id: number; content: string }[] }
type Mode = 'written' | 'simple'

const MODES: { v: Mode; l: string }[] = [{ v: 'written', l: 'As written' }, { v: 'simple', l: 'Simple English' }]
const RATES = [0.8, 1, 1.2, 1.5]
const route = useRoute()
const router = useRouter()

const TINTS = ['#0a8a5f', '#6d3fe0', '#1a6fe0', '#0d8177', '#c95f08', '#d02a7c', '#2f55d4', '#b34e0a']
const tint = (name: string) => TINTS[[...name].reduce((h, c) => h + c.charCodeAt(0), 0) % TINTS.length]
const code = (name: string) => name.replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase() || '?'

// ---- choosing
const topics = ref<TopicRow[]>([])
const topic = ref<Topic | null>(null)
const loading = ref(true)
const failed = ref(false)
const find = ref('')
const found = computed(() => { const q = find.value.trim().toLowerCase(); return q ? topics.value.filter(t => `${t.title} ${t.subject_name || ''}`.toLowerCase().includes(q)) : topics.value })
const placeKey = (id: number) => `tusome:listen:${id}`
const place = (id: number): number | null => Number(localStorage.getItem(placeKey(id))) || null

// ---- the page being read
const mode = usePersistedRef<Mode>('tusome:listen-mode', 'written')
const rate = usePersistedRef<number>('tusome:listen-rate', 1)
const at = ref(0)
const lines = ref<string[]>([])
const line = ref(0)
const playing = ref(false)
const preparing = ref(false)
const fallback = ref('')
const slow = ref(false)
const words = ref<HTMLElement | null>(null)
const simple = new Map<number, string>()
const simpleKey = (pageId: number) => `tusome:simple:${pageId}`

const synth = typeof window !== 'undefined' && 'speechSynthesis' in window ? window.speechSynthesis : null
const voice = ref<SpeechSynthesisVoice | null>(null)
const canSpeak = computed(() => !!synth && !!voice.value)
const findVoice = () => { if (synth) voice.value = pickVoice(synth.getVoices()) }

// Each start gets a number: what an older one says or ends afterwards is ignored
let turn = 0
const stop = () => { turn++; playing.value = false; synth?.cancel() }
const speak = () => {
  if (!synth || !lines.value[line.value]) return
  const mine = ++turn
  synth.cancel()
  playing.value = true
  const u = new SpeechSynthesisUtterance(lines.value[line.value])
  if (voice.value) { u.voice = voice.value; u.lang = voice.value.lang }
  u.rate = rate.value
  u.onend = () => {
    if (mine !== turn) return
    if (line.value + 1 < lines.value.length) { line.value++; speak() } else void nextPage()
  }
  u.onerror = () => { if (mine === turn) playing.value = false }
  synth.speak(u)
}
const nextPage = async () => {
  if (topic.value && at.value + 1 < topic.value.pages.length) {
    const mine = ++turn
    await open(at.value + 1)
    if (mine === turn) { if (lines.value.length) speak(); else await nextPage() }
  } else {
    stop()
    line.value = 0
  }
}
const toggle = () => { if (playing.value) stop(); else speak() }
const playFrom = (i: number) => { line.value = i; if (canSpeak.value) speak() }
const nextRate = () => { rate.value = RATES[(RATES.indexOf(rate.value) + 1) % RATES.length]; if (playing.value) speak() }

let opening = 0
async function open(i: number) {
  const t = topic.value
  if (!t) return
  const mine = ++opening
  at.value = i
  line.value = 0
  fallback.value = ''
  localStorage.setItem(placeKey(t.id), String(i))
  const page = t.pages[i]
  const written = sentencesOf(page.content || '')
  lines.value = written
  if (mode.value === 'simple' && written.length) {
    let text = simple.get(page.id)
    if (text === undefined) {
      preparing.value = true
      try {
        // a page nobody has asked for yet takes the AI a minute or so: a ticket comes back to look again with
        let ticket: string | undefined
        do {
          const d = (await axios.post(`/api/student/enotes/pages/${page.id}/simple`, ticket ? { ticket } : {})).data.data
          if (mine !== opening) return
          ticket = d.ticket
          slow.value = !!ticket
          text = d.text
        } while (ticket)
        text = String(text || '')
        simple.set(page.id, text)
        try { localStorage.setItem(simpleKey(page.id), text) } catch { /* the device is full: it is asked for again next time */ }
      } catch (err: any) {
        // heard before on this device: it works without internet
        text = localStorage.getItem(simpleKey(page.id)) || undefined
        if (!text && mine === opening) fallback.value = (offline.online && err.response?.data?.message) || 'Simple English needs the internet. This is the page as it is written.'
      }
      if (mine !== opening) return
      preparing.value = false
    }
    if (text) lines.value = splitSentences(text)
  } else {
    preparing.value = false
  }
  await nextTick()
  words.value?.scrollTo({ top: 0 })
}
const goTo = async (i: number) => { const go = playing.value; stop(); const mine = turn; await open(i); if (go && mine === turn) speak() }
const setMode = async (m: Mode) => { if (m === mode.value) return; mode.value = m; await goTo(at.value) }

// the sentence being read stays in view
watch(line, async () => {
  await nextTick()
  const box = words.value
  const on = box?.querySelector<HTMLElement>('[data-on]')
  if (box && on) box.scrollTo({ top: on.offsetTop - box.offsetTop - box.clientHeight / 3, behavior: 'smooth' })
})

const start = async () => {
  stop()
  const id = Number(route.query.topic) || 0
  loading.value = true
  failed.value = false
  topic.value = null
  try {
    if (id) {
      const t = (await axios.get(`/api/student/enotes/topics/${id}`)).data.data
      if (!t.pages?.length) throw new Error('empty')
      topic.value = t
      loading.value = false
      await open(Math.min(place(id) ?? 0, t.pages.length - 1))
    } else {
      topics.value = (await axios.get('/api/student/enotes/topics')).data.data.topics || []
    }
  } catch { failed.value = true } finally { loading.value = false }
}
const leave = () => { router.push('/student/listen') }

watch(() => route.query.topic, () => { if (route.path === '/student/listen') void start() })
onMounted(() => { findVoice(); synth?.addEventListener?.('voiceschanged', findVoice); void start() })
onBeforeUnmount(() => { stop(); opening++; synth?.removeEventListener?.('voiceschanged', findVoice) })
</script>

<style scoped>
.ls-round { @apply w-11 h-11 rounded-full flex items-center justify-center text-indigo-700 dark:text-indigo-200 bg-indigo-50 dark:bg-gray-700 disabled:opacity-40; }
.ls-small { @apply px-3 py-2 rounded-xl text-sm font-bold text-indigo-700 dark:text-indigo-200 bg-indigo-50 dark:bg-gray-700; }
</style>
