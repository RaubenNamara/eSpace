<template>
  <!-- A past paper against the clock. Start, answer like in the exam room, then mark the written
       answers with the guide. What was missed goes into the mistakes book. -->
  <div class="w-full max-w-3xl mx-auto">
    <RouterLink v-if="!run" to="/student/itembank" class="mb-3 inline-flex items-center gap-1.5 text-sm font-semibold text-indigo-700 dark:text-indigo-300"><span aria-hidden="true">←</span> Item Bank</RouterLink>

    <Skeleton v-if="loading" variant="cards" :count="1" />
    <EmptyState v-else-if="failed" icon="clipboard" title="This paper is not available" message="It may have been taken down, or there is no internet.">
      <button type="button" class="pt-do" @click="load">Try again</button>
    </EmptyState>

    <!-- Answering -->
    <template v-else-if="run">
      <div class="pt-bar" :class="left <= 300 ? 'pt-bar-low' : ''">
        <div class="min-w-0"><p class="text-xs font-semibold truncate">{{ info?.paper.title }}</p><p class="text-xs opacity-80">{{ answeredCount }} of {{ asked.length }} answered · {{ saveNote }}</p></div>
        <p class="ml-auto text-2xl font-extrabold font-brand tabular-nums" role="timer" :aria-label="`${Math.ceil(left / 60)} minutes left`">{{ clock }}</p>
      </div>
      <div class="mt-3 flex flex-wrap gap-1.5" aria-label="Questions">
        <button v-for="(p, i) in run.pages" :key="p.id" type="button" :aria-label="`Question ${i + 1}${isAnswered(p.id) ? ', answered' : ''}`" :aria-current="i === at" class="w-9 h-9 rounded-full text-sm font-bold border-2" :class="[isAnswered(p.id) ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200', i === at ? 'ring-2 ring-offset-2 ring-gold-400 dark:ring-offset-gray-900' : '']" @click="at = i">{{ i + 1 }}</button>
      </div>
      <article class="sd-card mt-3 p-4 sm:p-6">
        <p class="flex justify-between text-xs font-semibold text-gray-600 dark:text-gray-300"><span>Question {{ at + 1 }} of {{ run.pages.length }}</span><span v-if="page.answer_type !== 'none'">{{ page.marks || 1 }} {{ (page.marks || 1) === 1 ? 'mark' : 'marks' }}</span></p>
        <div class="my-3 prose prose-sm sm:prose-base dark:prose-invert max-w-none break-words" v-html="html(page.content)"></div>
        <PaperAnswer :key="page.id" v-model="answers[page.id]" :q="page" />
      </article>
      <div class="mt-4 flex items-center gap-2">
        <button type="button" class="pt-quiet" :disabled="at === 0" @click="at--">Back</button>
        <button v-if="at + 1 < run.pages.length" type="button" class="pt-do ml-auto" @click="at++">Next</button>
        <button v-else type="button" class="pt-do ml-auto" :disabled="busy" @click="askEnd = true">Finish</button>
      </div>
      <button v-if="at + 1 < run.pages.length" type="button" class="mt-4 mx-auto block text-sm font-semibold text-gray-600 dark:text-gray-300 underline underline-offset-2" @click="askEnd = true">Finish now</button>
      <div v-if="askEnd" class="sd-card mt-4 p-4" role="alertdialog" aria-label="Finish the paper?">
        <p class="font-bold text-[#061a55] dark:text-white">Finish the paper?</p>
        <p class="mt-1 text-sm text-gray-700 dark:text-gray-200">{{ asked.length - answeredCount ? `${asked.length - answeredCount} ${asked.length - answeredCount === 1 ? 'question has' : 'questions have'} no answer yet.` : 'You answered every question.' }} You cannot change your answers after this.</p>
        <div class="mt-3 flex gap-2"><button type="button" class="pt-do" :disabled="busy" @click="finish">{{ busy ? 'Finishing…' : 'Yes, finish' }}</button><button type="button" class="pt-quiet" @click="askEnd = false">Keep working</button></div>
      </div>
      <p v-if="problem" class="mt-3 text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>
    </template>

    <!-- Marking and the result -->
    <template v-else-if="done">
      <section class="sd-card p-5 sm:p-6 text-center">
        <p class="text-sm font-semibold text-gray-600 dark:text-gray-300">{{ done.paper.title }}</p>
        <template v-if="done.got !== null">
          <p class="mt-2 text-5xl font-extrabold font-brand text-[#061a55] dark:text-white tabular-nums">{{ done.total ? Math.round((done.got / done.total) * 100) : 0 }}%</p>
          <p class="mt-1 text-[0.95rem] text-gray-700 dark:text-gray-200">{{ num(done.got) }} of {{ num(done.total) }} marks. {{ missed ? `${missed} ${missed === 1 ? 'question is' : 'questions are'} in your mistakes book.` : 'You missed nothing. Well done!' }}</p>
          <div class="mt-4 flex flex-wrap justify-center gap-2"><RouterLink v-if="missed" to="/student/mistakes" class="pt-do">Open my mistakes</RouterLink><button type="button" class="pt-quiet" @click="again">Do it again</button></div>
        </template>
        <template v-else>
          <h2 class="mt-2 text-xl font-extrabold font-brand text-[#061a55] dark:text-white">Now mark your own answers</h2>
          <p class="mt-1 text-[0.95rem] text-gray-700 dark:text-gray-200">{{ toMark }} {{ toMark === 1 ? 'answer needs' : 'answers need' }} your mark. Compare each with the guide and be honest: it is how you find what to study.</p>
        </template>
      </section>
      <ol class="mt-4 space-y-3">
        <li v-for="p in done.pages.filter(x => x.answer_type !== 'none')" :key="p.id" class="sd-card p-4">
          <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1 prose prose-sm dark:prose-invert max-w-none break-words"><p class="!mb-1 text-xs font-semibold text-gray-600 dark:text-gray-300">Question {{ nth(p) }}</p><div v-html="html(p.content)"></div></div>
            <span v-if="p.mark !== null" class="flex-shrink-0 px-2.5 py-1 rounded-full text-xs font-bold tabular-nums" :class="p.mark >= p.worth ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200'">{{ num(p.mark) }} / {{ num(p.worth) }}</span>
          </div>
          <p class="mt-3 text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line break-words"><b>You wrote:</b> {{ say(p, p.answer) || 'Nothing' }}</p>
          <div v-if="p.mark === null || p.mark < p.worth || p.own" class="mt-2 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100 break-words"><b>The guide:</b> <span v-if="say(p, p.correct)">{{ say(p, p.correct) }}</span><div v-if="p.model_answer" v-html="html(p.model_answer)"></div><span v-if="!p.model_answer && !say(p, p.correct)">No guide was written for this one. Ask your teacher, or check your eNotes.</span></div>
          <div v-if="p.own" class="mt-3 flex flex-wrap items-center gap-2" role="radiogroup" :aria-label="`Your mark for question ${nth(p)}`">
            <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">My mark</span>
            <template v-if="p.worth <= 6"><button v-for="m in p.worth + 1" :key="m" type="button" role="radio" :aria-checked="own[p.id] === m - 1" class="w-10 h-10 rounded-xl border-2 text-sm font-bold" :class="own[p.id] === m - 1 ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100'" @click="own[p.id] = m - 1">{{ m - 1 }}</button></template>
            <input v-else v-model.number="own[p.id]" type="number" min="0" :max="p.worth" step="0.5" class="w-24 px-3 py-2 rounded-xl border-2 border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white" :aria-label="`Out of ${p.worth}`">
            <span class="text-sm text-gray-600 dark:text-gray-300">of {{ num(p.worth) }}</span>
          </div>
        </li>
      </ol>
      <div v-if="ownChanged && allOwn" class="sticky bottom-20 lg:bottom-4 mt-4"><button type="button" class="pt-do w-full !py-3" :disabled="busy" @click="saveMarks">{{ busy ? 'Saving…' : 'See my result' }}</button></div>
      <p v-if="problem" class="mt-3 text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>
    </template>

    <!-- Before starting -->
    <template v-else-if="info">
      <PageHeader :title="info.paper.title" :description="info.paper.subject || ''" icon="clock" accent="indigo" />
      <section class="sd-card p-5">
        <div class="sd-tiles grid grid-cols-3 gap-2.5">
          <div class="sd-tile sd-t-blue"><AppIcon name="clipboard" class="w-6 h-6 sd-i-blue" /><span class="text-xl font-extrabold font-brand text-[#061a55] dark:text-white">{{ info.questions }}</span><span class="text-xs">questions</span></div>
          <div class="sd-tile sd-t-peach"><AppIcon name="star" class="w-6 h-6 sd-i-peach" /><span class="text-xl font-extrabold font-brand text-[#061a55] dark:text-white">{{ num(info.total) }}</span><span class="text-xs">marks</span></div>
          <div class="sd-tile sd-t-violet"><AppIcon name="clock" class="w-6 h-6 sd-i-violet" /><span class="text-xl font-extrabold font-brand text-[#061a55] dark:text-white">{{ minutes }}</span><span class="text-xs">minutes</span></div>
        </div>
        <label v-if="!info.running" class="mt-5 block"><span class="block mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">How much time?</span>
          <select v-model.number="minutes" class="w-full px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white"><option v-for="m in times" :key="m" :value="m">{{ m }} minutes{{ m === info.minutes ? ' (fair for this paper)' : '' }}</option></select>
        </label>
        <p class="mt-4 text-sm text-gray-700 dark:text-gray-200">Sit somewhere quiet and put your books away. The clock keeps going if you close the page. At the end you see the answers and mark your written work with the guide.</p>
        <button type="button" class="pt-do w-full mt-4 !py-3 !text-base" :disabled="busy || !info.questions" @click="begin">{{ busy ? 'Starting…' : info.running ? 'Carry on' : 'Start the clock' }}</button>
        <p v-if="problem" class="mt-3 text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>
      </section>
      <section v-if="info.past.length" class="sd-card mt-4">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="trend" class="w-4 h-4" /></span><h2 class="sd-card-title">Your past tries</h2></header>
        <ul class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60"><li v-for="r in info.past" :key="r.id" class="py-3 flex items-center gap-3 text-sm"><span class="text-gray-700 dark:text-gray-200">{{ new Date(r.on.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) }}</span><b class="ml-auto text-[#061a55] dark:text-white tabular-nums">{{ r.got !== null ? `${num(r.got)} of ${num(r.total)}` : 'Not marked yet' }}</b><RouterLink :to="{ path: route.path, query: { sitting: String(r.id) } }" class="font-semibold text-indigo-700 dark:text-indigo-300">{{ r.got !== null ? 'Look' : 'Mark it' }}</RouterLink></li></ul>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import PaperAnswer from '@/components/itembank/PaperAnswer.vue'
import type { PaperQuestion } from '@/components/itembank/PracticeQuestion.vue'
import { resolveContentAssetUrls } from '@/utils/richContent'
import { safeHtml } from '@/utils/safeHtml'

interface Running { id: number; seconds_left: number; answers: Record<number, any>; pages: PaperQuestion[] }
interface Info { paper: { id: number; title: string; subject: string | null }; questions: number; total: number; minutes: number; running: Running | null; past: { id: number; on: string; got: number | null; total: number }[] }
type Marked = PaperQuestion & { worth: number; answer: any; mark: number | null; own: boolean }
interface Done { id: number; paper: Info['paper']; got: number | null; total: number; pages: Marked[] }

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const failed = ref(false)
const busy = ref(false)
const problem = ref('')
const info = ref<Info | null>(null)
const run = ref<Running | null>(null)
const done = ref<Done | null>(null)
const minutes = ref(30)
const times = computed(() => [...new Set([info.value?.minutes ?? 30, 10, 20, 30, 45, 60, 90, 120, 150, 180])].sort((a, b) => a - b))
const at = ref(0)
const askEnd = ref(false)
const answers = reactive<Record<number, any>>({})
const own = reactive<Record<number, number>>({})

const html = (s: string) => safeHtml(resolveContentAssetUrls(s || ''))
const num = (n: number) => String(Math.round(n * 10) / 10)
const page = computed(() => run.value!.pages[at.value])
const asked = computed(() => run.value?.pages.filter(p => p.answer_type !== 'none') ?? [])
const isAnswered = (id: number) => { const a = answers[id]; return typeof a === 'string' ? a.trim() !== '' : Array.isArray(a) ? a.length > 0 : a !== undefined && a !== null }
const answeredCount = computed(() => asked.value.filter(p => isAnswered(p.id)).length)

// ---- the clock: counted from when the page heard from the server, so a sleeping phone catches up
const left = ref(0)
let ends = 0
let tick: ReturnType<typeof setInterval> | undefined
const clock = computed(() => { const s = left.value, h = Math.floor(s / 3600); return `${h ? `${h}:` : ''}${String(Math.floor((s % 3600) / 60)).padStart(h ? 2 : 1, '0')}:${String(s % 60).padStart(2, '0')}` })
const setClock = (seconds: number) => { ends = Date.now() + seconds * 1000; left.value = seconds }
const beat = () => {
  left.value = Math.max(0, Math.round((ends - Date.now()) / 1000))
  if (left.value === 0 && !busy.value) void finish()
}

// ---- keeping the answers: on this device at once, on the server a moment later
const key = () => `tusome:sitting:${run.value?.id}`
const saveNote = ref('saved')
let saver: ReturnType<typeof setTimeout> | undefined
const send = async () => {
  if (!run.value) return
  saveNote.value = 'saving…'
  try { await axios.put(`/api/student/paper-sittings/${run.value.id}`, { answers }); saveNote.value = 'saved' } catch { saveNote.value = 'kept on this device' }
}
watch(answers, () => {
  if (!run.value) return
  try { localStorage.setItem(key(), JSON.stringify(answers)) } catch { /* the server has them */ }
  clearTimeout(saver)
  saver = setTimeout(send, 1500)
}, { deep: true })

const open = (r: Running) => {
  Object.keys(answers).forEach(k => delete answers[Number(k)])
  run.value = r
  let here = {}
  try { here = JSON.parse(localStorage.getItem(key()) || '{}') } catch { /* nothing kept */ }
  Object.assign(answers, r.answers, here)
  at.value = 0
  askEnd.value = false
  setClock(r.seconds_left)
  clearInterval(tick)
  tick = setInterval(beat, 1000)
}
const begin = async () => {
  busy.value = true
  problem.value = ''
  try { open((await axios.post(`/api/student/itembank/${route.params.id}/sitting`, { minutes: minutes.value })).data.data) } catch (err: any) { problem.value = err.response?.data?.message || 'Could not start. Check your internet and try again.' } finally { busy.value = false }
}
const show = (d: Done) => {
  done.value = d
  Object.keys(own).forEach(k => delete own[Number(k)])
  for (const p of d.pages) if (p.own && p.mark !== null) own[p.id] = p.mark
}
const finish = async () => {
  if (!run.value) return
  busy.value = true
  problem.value = ''
  clearTimeout(saver)
  try {
    const d = (await axios.post(`/api/student/paper-sittings/${run.value.id}/finish`, { answers })).data.data
    clearInterval(tick)
    try { localStorage.removeItem(key()) } catch { /* nothing to clear */ }
    run.value = null
    show(d)
    scrollTo({ top: 0 })
  } catch (err: any) {
    problem.value = err.response?.data?.message || 'Could not send your answers. They are safe on this device. Get internet and press Finish again.'
    if (left.value === 0) { clearInterval(tick); askEnd.value = true }
  } finally { busy.value = false }
}

const nth = (p: Marked) => done.value!.pages.indexOf(p) + 1
const toMark = computed(() => done.value?.pages.filter(p => p.own && p.mark === null).length ?? 0)
const missed = computed(() => done.value?.pages.filter(p => p.answer_type !== 'none' && p.mark !== null && p.mark < p.worth / 2).length ?? 0)
const ownOnes = computed(() => done.value?.pages.filter(p => p.own) ?? [])
const allOwn = computed(() => ownOnes.value.every(p => typeof own[p.id] === 'number'))
const ownChanged = computed(() => ownOnes.value.some(p => p.mark === null || own[p.id] !== p.mark))
const saveMarks = async () => {
  busy.value = true
  problem.value = ''
  try { show((await axios.put(`/api/student/paper-sittings/${done.value!.id}/marks`, { marks: own })).data.data); scrollTo({ top: 0, behavior: 'smooth' }) } catch (err: any) { problem.value = err.response?.data?.message || 'Could not save. Try again.' } finally { busy.value = false }
}
const say = (p: PaperQuestion, a: any): string => {
  if (a === null || a === undefined) return ''
  if (p.answer_type === 'single' || p.answer_type === 'multiple') return (Array.isArray(a) ? a : [a]).map(i => p.options[i]).filter(Boolean).join(', ')
  if (p.answer_type === 'true_false') return a ? 'True' : 'False'
  return Array.isArray(a) ? String(a[0] ?? '') : String(a)
}
const again = async () => { done.value = null; if (route.query.sitting) await router.replace({ path: route.path }); else await load() }

const load = async () => {
  loading.value = true
  failed.value = false
  done.value = null
  try {
    if (route.query.sitting) {
      show((await axios.get(`/api/student/paper-sittings/${route.query.sitting}`)).data.data)
    } else {
      info.value = (await axios.get(`/api/student/itembank/${route.params.id}/sitting`)).data.data
      minutes.value = info.value!.minutes
      if (info.value!.running) open(info.value!.running)
    }
  } catch { failed.value = true } finally { loading.value = false }
}
watch(() => [route.params.id, route.query.sitting], () => { if (route.path.endsWith('/timed')) void load() })
onMounted(load)
onBeforeUnmount(() => { clearInterval(tick); if (run.value) { clearTimeout(saver); void send() } })
</script>

<style scoped>
.pt-do { @apply px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50; }
.pt-quiet { @apply px-4 py-2.5 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 disabled:opacity-40; }
.pt-bar { @apply sticky top-16 z-20 flex items-center gap-3 rounded-2xl px-4 py-2.5 text-white; background: #1b3fa0; }
.pt-bar-low { background: #b91c1c; }
</style>
