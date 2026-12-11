<template>
  <!-- The Tusome Assistant: a chat about using Tusome. It answers from the knowledge base (the user
       manual, backend KnowledgeBase) for your role only, like a person at the help desk. The chat is
       kept for this browser tab, so closing and reopening the panel carries on where you were. -->
  <Teleport to="body">
    <Transition name="as-fade">
      <div v-if="open" class="fixed inset-0 z-[70] bg-gray-900/30 dark:bg-black/50" @click="$emit('close')"></div>
    </Transition>
    <Transition name="as-slide">
      <aside
        v-if="open"
        class="fixed z-[71] inset-0 sm:inset-y-3 sm:right-3 sm:left-auto sm:w-[420px] flex flex-col bg-white dark:bg-gray-900 sm:rounded-2xl shadow-2xl overflow-hidden"
        role="dialog"
        aria-modal="true"
        aria-labelledby="as-title"
        @keydown.esc="$emit('close')"
      >
        <header class="as-head flex items-center gap-3 px-5 py-4 text-white">
          <span class="relative w-10 h-10 rounded-full bg-white/15 flex items-center justify-center flex-shrink-0" aria-hidden="true">
            <svg class="w-5 h-5 text-amber-300" viewBox="0 0 24 24" fill="currentColor"><path d="M11 2.5a1 1 0 0 1 2 0l.6 3.2a6 6 0 0 0 4.7 4.7l3.2.6a1 1 0 0 1 0 2l-3.2.6a6 6 0 0 0-4.7 4.7l-.6 3.2a1 1 0 0 1-2 0l-.6-3.2a6 6 0 0 0-4.7-4.7l-3.2-.6a1 1 0 0 1 0-2l3.2-.6a6 6 0 0 0 4.7-4.7l.6-3.2Z"/></svg>
            <span class="absolute bottom-0 right-0 w-2.5 h-2.5 rounded-full bg-emerald-400 ring-2 ring-[#14307d]"></span>
          </span>
          <div class="min-w-0 flex-1">
            <h2 id="as-title" class="text-base font-semibold leading-tight">Tusome Assistant</h2>
            <p class="text-xs text-indigo-100">{{ busy ? 'thinking…' : 'Online · answers in seconds' }}</p>
          </div>
          <button v-if="turns.length" type="button" class="text-xs px-2.5 py-1 rounded-full bg-white/10 hover:bg-white/20" @click="restart">New chat</button>
          <button type="button" class="w-9 h-9 rounded-full flex items-center justify-center hover:bg-white/10" aria-label="Close the assistant" @click="$emit('close')">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" /></svg>
          </button>
        </header>

        <div ref="scroller" class="flex-1 min-h-0 overflow-y-auto px-4 py-5 space-y-3 bg-gray-50 dark:bg-gray-950/40" aria-live="polite">
          <!-- the assistant opens the chat, like a person would -->
          <div class="flex gap-2.5">
            <Avatar />
            <div class="as-bubble">
              <p>Hi{{ info?.name ? ' ' + info.name : '' }}! I'm the Tusome Assistant. Ask me anything about using Tusome and I'll take you through it step by step.</p>
            </div>
          </div>
          <div v-if="!turns.length && suggestions.length" class="pl-[2.375rem] flex flex-col gap-2 items-start">
            <button v-for="s in suggestions" :key="s" type="button" class="as-chip" @click="ask(s)">{{ s }}</button>
          </div>

          <template v-for="(t, i) in turns" :key="i">
            <div class="flex justify-end">
              <p class="max-w-[85%] rounded-2xl rounded-br-md bg-indigo-600 text-white text-sm px-3.5 py-2.5 whitespace-pre-wrap break-words">{{ t.q }}</p>
            </div>
            <div class="flex gap-2.5">
              <Avatar :thinking="!!t.pending" />
              <div class="as-bubble">
                <!-- while it works: a thinking face, and a line that changes as the wait goes on -->
                <div v-if="t.pending" class="flex items-center gap-2.5 py-0.5" role="status">
                  <span class="as-think" aria-hidden="true">🤔</span>
                  <span class="as-thinking text-gray-500 dark:text-gray-400">{{ thinkingText }}</span>
                  <span class="flex items-center gap-1" aria-hidden="true">
                    <span class="as-dot"></span><span class="as-dot" style="animation-delay: .15s"></span><span class="as-dot" style="animation-delay: .3s"></span>
                  </span>
                </div>
                <div v-else-if="t.answer" class="as-answer" :class="t.typing && 'is-typing'" v-html="format(t.typing ? (t.shown ?? '') : t.answer)"></div>
                <p v-else-if="t.error" class="text-rose-600 dark:text-rose-400">{{ t.error }}</p>
              </div>
            </div>
          </template>
        </div>

        <form class="flex-shrink-0 border-t border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 px-3 pt-3 pb-3" @submit.prevent="ask(draft)">
          <div class="flex items-end gap-2">
            <textarea
              ref="input"
              v-model="draft"
              rows="1"
              maxlength="300"
              placeholder="Type your question…"
              class="flex-1 resize-none max-h-32 rounded-xl border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white px-3.5 py-2.5 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
              aria-label="Your message"
              @keydown.enter.exact.prevent="ask(draft)"
              @input="grow"
            ></textarea>
            <button type="submit" class="w-10 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white flex items-center justify-center flex-shrink-0 disabled:opacity-40" :disabled="busy || draft.trim().length < 2" aria-label="Send">
              <svg class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3.1 2.3a.8.8 0 0 1 .9-.1l13.5 7.1a.8.8 0 0 1 0 1.4L4 17.8a.8.8 0 0 1-1.1-1l2-6.1h5.4a.7.7 0 0 0 0-1.4H4.9l-2-6.1a.8.8 0 0 1 .2-.9Z"/></svg>
            </button>
          </div>
          <p class="text-[11px] text-gray-400 dark:text-gray-500 mt-2 px-1">The assistant helps with using Tusome, not schoolwork. For your account, message the super admin.</p>
        </form>
      </aside>
    </Transition>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, defineComponent, h, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { apiService } from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const props = defineProps<{ open: boolean }>()
defineEmits<{ close: [] }>()

interface Turn { q: string; answer: string | null; error?: string; pending?: boolean; typing?: boolean; shown?: string }

// the assistant's small round picture beside each of its messages; it pulses softly while it thinks
const Avatar = defineComponent({
  props: { thinking: { type: Boolean, default: false } },
  setup: p => () => h('span', { class: ['as-avatar w-7 h-7 rounded-full bg-indigo-100 dark:bg-indigo-500/20 flex items-center justify-center flex-shrink-0 mt-0.5', p.thinking && 'is-thinking'], 'aria-hidden': 'true' }, [
    h('svg', { class: 'as-star w-3.5 h-3.5 text-indigo-700 dark:text-indigo-300', viewBox: '0 0 24 24', fill: 'currentColor' }, [
      h('path', { d: 'M11 2.5a1 1 0 0 1 2 0l.6 3.2a6 6 0 0 0 4.7 4.7l3.2.6a1 1 0 0 1 0 2l-3.2.6a6 6 0 0 0-4.7 4.7l-.6 3.2a1 1 0 0 1-2 0l-.6-3.2a6 6 0 0 0-4.7-4.7l-3.2-.6a1 1 0 0 1 0-2l3.2-.6a6 6 0 0 0 4.7-4.7l.6-3.2Z' })
    ])
  ])
})

// the line beside the turning ring moves on as the wait grows, so a slow answer never looks stuck
const THINKING = ['Thinking', 'Looking through the Tusome manual', 'Finding the right steps', 'Writing your answer', 'Almost there']
const thinkingStep = ref(0)
const thinkingText = computed(() => THINKING[Math.min(thinkingStep.value, THINKING.length - 1)])
let thinkingTimer: ReturnType<typeof setInterval> | null = null
function startThinking() {
  thinkingStep.value = 0
  stopThinking()
  thinkingTimer = setInterval(() => { thinkingStep.value++ }, 1800)
}
function stopThinking() {
  if (thinkingTimer) clearInterval(thinkingTimer)
  thinkingTimer = null
}
onBeforeUnmount(stopThinking)

// Each signed-in person has their own saved chat, so the next person on a shared
// computer never sees it (logout also wipes all of them, see stores/auth.ts)
const auth = useAuthStore()
const owner = computed(() => auth.user ? `${auth.user.id}:${auth.user.username}:${auth.userRole}` : '')
const storeKey = () => `tusome-assistant-chat:${owner.value}`
const info = ref<{ name: string; ai: boolean; left: number; suggestions: string[] } | null>(null)
const turns = ref<Turn[]>(readSaved())
watch(owner, () => {
  turns.value = readSaved()
  info.value = null
  draft.value = ''
})
const draft = ref('')
const busy = ref(false)
const scroller = ref<HTMLElement | null>(null)
const input = ref<HTMLTextAreaElement | null>(null)
const suggestions = computed(() => info.value?.suggestions ?? [])

function readSaved(): Turn[] {
  try {
    if (!owner.value) return []
    const raw = sessionStorage.getItem(storeKey())
    const list = raw ? JSON.parse(raw) : []
    return Array.isArray(list) ? list.filter((t: Turn) => t && typeof t.q === 'string' && !t.pending).slice(-30) : []
  } catch { return [] }
}
function save() {
  if (!owner.value) return
  try { sessionStorage.setItem(storeKey(), JSON.stringify(turns.value.filter(t => !t.pending).map(t => ({ q: t.q, answer: t.answer, error: t.error })).slice(-30))) } catch { /* private mode */ }
}

watch(() => props.open, async on => {
  if (!on) return
  if (!info.value) {
    try { info.value = (await apiService.get('/assistant')).data.data } catch { /* the greeting works without it */ }
  }
  await nextTick()
  scrollDown()
  input.value?.focus()
})

function scrollDown() {
  nextTick(() => { if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight })
}
function grow(e: Event) {
  const el = e.target as HTMLTextAreaElement
  el.style.height = 'auto'
  el.style.height = Math.min(el.scrollHeight, 128) + 'px'
}
function restart() {
  turns.value = []
  draft.value = ''
  save()
  input.value?.focus()
}

async function ask(text: string) {
  const q = text.trim()
  if (q.length < 2 || busy.value) return
  // the last few answered messages go along, so a follow-up ("and on a phone?") makes sense
  const history = turns.value.filter(t => t.answer).slice(-4).map(t => ({ q: t.q, a: t.answer as string }))
  turns.value.push({ q, answer: null, pending: true })
  const t = turns.value[turns.value.length - 1] // the reactive copy, so changes show
  draft.value = ''
  if (input.value) input.value.style.height = 'auto'
  busy.value = true
  startThinking()
  scrollDown()
  // a person takes a moment to think: even an answer that comes back at once waits a little,
  // so the thinking face is seen - then the answer is typed out word by word
  const started = Date.now()
  const thinkFor = 1400 + Math.random() * 900
  let answer: string | null = null
  try {
    const d = (await apiService.post('/assistant/ask', { question: q, history })).data.data
    answer = d.answer
    if (info.value) info.value.left = d.left
  } catch (err: any) {
    t.error = err.response?.data?.errors?.question || err.response?.data?.message || 'Sorry, I could not answer just now. Please try again.'
  }
  const wait = thinkFor - (Date.now() - started)
  if (wait > 0) await sleep(wait)
  t.pending = false
  stopThinking()
  if (answer) await typeOut(t, answer)
  busy.value = false
  save()
  scrollDown()
}

const sleep = (ms: number) => new Promise(r => setTimeout(r, ms))
const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

/** Shows the answer a few words at a time, like someone typing - about 2 seconds whatever its length */
async function typeOut(t: Turn, answer: string) {
  t.answer = answer
  if (reducedMotion()) return
  const pieces = answer.match(/\S+\s*/g) ?? [answer]
  const step = Math.max(1, Math.ceil(pieces.length / 70)) // words per tick
  t.typing = true
  t.shown = ''
  for (let i = 0; i < pieces.length; i += step) {
    t.shown += pieces.slice(i, i + step).join('')
    if (i % (step * 6) === 0) scrollDown()
    await sleep(28)
  }
  t.typing = false
  t.shown = undefined
}

/** The answer's light formatting: **bold**, numbered steps and "- " lists, everything else as plain text */
function format(s: string): string {
  const esc = (x: string) => x.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
  const inline = (x: string) => esc(x).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
  const out: string[] = []
  let list: string[] = []
  let numbered = false
  const flush = () => {
    if (!list.length) return
    const tag = numbered ? 'ol' : 'ul'
    out.push(`<${tag}>` + list.map(l => `<li>${inline(l)}</li>`).join('') + `</${tag}>`)
    list = []
  }
  for (const raw of s.split(/\r?\n/)) {
    const line = raw.trim()
    const item = line.match(/^([-*•]|\d+[.)])\s+(.*)$/)
    if (item) {
      const isNum = /\d/.test(item[1])
      if (list.length && isNum !== numbered) flush()
      numbered = isNum
      list.push(item[2])
      continue
    }
    flush()
    if (/^tip:/i.test(line)) out.push(`<p class="as-tip">${inline(line)}</p>`)
    else if (line) out.push(`<p>${inline(line)}</p>`)
  }
  flush()
  return out.join('')
}
</script>

<style scoped>
.as-head { background: #14307d; }
.as-bubble { @apply min-w-0 max-w-[85%] rounded-2xl rounded-tl-md bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100; }
.as-chip { @apply text-left text-sm px-3.5 py-2 rounded-2xl bg-white dark:bg-gray-800 border border-indigo-200 dark:border-indigo-500/40 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-colors; }
.as-answer :deep(p + p), .as-answer :deep(p + ul), .as-answer :deep(ul + p), .as-answer :deep(p + ol), .as-answer :deep(ol + p) { margin-top: 0.5rem; }
.as-answer :deep(ul) { @apply list-disc pl-5 space-y-1 mt-1.5; }
.as-answer :deep(ol) { @apply list-decimal pl-5 space-y-1.5 mt-1.5; }
.as-answer :deep(li)::marker { @apply text-indigo-600 dark:text-indigo-400 font-semibold; }
.as-answer :deep(b) { @apply font-semibold text-gray-900 dark:text-white; }
.as-answer.is-typing::after { content: ''; display: inline-block; width: 2px; height: 1em; margin-left: 2px; vertical-align: -0.15em; background: currentColor; opacity: .6; animation: as-caret .8s steps(1) infinite; }
@keyframes as-caret { 50% { opacity: 0; } }
.as-answer :deep(.as-tip) { @apply text-xs text-gray-500 dark:text-gray-400; }
.as-dot { @apply w-1 h-1 rounded-full bg-indigo-400; animation: as-bounce 1s infinite ease-in-out; }
/* thinking: a turning ring in the bubble, and the avatar's star spinning with a soft pulse */
.as-think { @apply text-xl leading-none flex-shrink-0 inline-block; transform-origin: 50% 80%; animation: as-ponder 1.6s ease-in-out infinite; }
.as-thinking { animation: as-fade-text 1.8s ease-in-out infinite; }
:deep(.as-avatar.is-thinking) { animation: as-pulse 1.4s ease-in-out infinite; }
@keyframes as-ponder { 0%, 100% { transform: rotate(-10deg) translateY(0); } 50% { transform: rotate(10deg) translateY(-1px); } }
@keyframes as-pulse { 0%, 100% { box-shadow: 0 0 0 0 rgba(79, 70, 229, .35); } 50% { box-shadow: 0 0 0 5px rgba(79, 70, 229, 0); } }
@keyframes as-fade-text { 0%, 100% { opacity: 1; } 50% { opacity: .55; } }
@keyframes as-bounce { 0%, 80%, 100% { opacity: .3; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-3px); } }
.as-fade-enter-active, .as-fade-leave-active { transition: opacity .2s ease; }
.as-fade-enter-from, .as-fade-leave-to { opacity: 0; }
.as-slide-enter-active, .as-slide-leave-active { transition: transform .25s ease, opacity .25s ease; }
.as-slide-enter-from, .as-slide-leave-to { transform: translateX(24px); opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .as-slide-enter-active, .as-slide-leave-active, .as-fade-enter-active, .as-fade-leave-active { transition: none; }
  .as-dot, .as-thinking { animation: none; opacity: .7; }
  .as-think, :deep(.as-avatar.is-thinking) { animation: none; }
}
</style>
