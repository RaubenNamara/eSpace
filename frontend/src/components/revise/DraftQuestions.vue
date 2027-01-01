<template>
  <!-- The school's own AI reads an eNote and drafts ten questions. The teacher corrects or drops
       each one; only what they publish reaches learners. -->
  <section class="sd-card mb-4">
    <header class="sd-card-head">
      <span class="sd-card-icon"><AppIcon name="bulb" class="w-4 h-4" /></span><h2 class="sd-card-title">Draft from my eNotes</h2>
      <button type="button" class="sd-card-link ml-auto" @click="$emit('close')">Close</button>
    </header>

    <div v-if="loading" class="p-4"><Skeleton variant="list" :count="2" /></div>
    <p v-else-if="!available" class="p-4 text-sm text-gray-700 dark:text-gray-200">The AI is not available now. You can still write questions with "Add my own".</p>
    <p v-else-if="!topics.length" class="p-4 text-sm text-gray-700 dark:text-gray-200">There are no eNotes for your subjects yet. Write one first, then come back.</p>

    <template v-else>
      <form class="p-4 flex flex-wrap items-end gap-3" @submit.prevent="draft">
        <label class="block flex-1 min-w-[14rem]"><span class="block mb-1.5 text-sm font-semibold text-gray-800 dark:text-gray-100">Which eNote?</span>
          <select v-model.number="topicId" :disabled="working" class="dq-input" required>
            <option :value="0" disabled>Choose an eNote</option>
            <option v-for="t in topics" :key="t.id" :value="t.id">{{ t.class_name }} · {{ t.subject }} · {{ t.title }}</option>
          </select>
        </label>
        <button type="submit" :disabled="!topicId || working" class="w-full sm:w-auto px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50">{{ working ? 'Drafting…' : drafts.length || done ? 'Draft more' : 'Draft questions' }}</button>
      </form>

      <div v-if="working" class="px-4 pb-4" role="status">
        <div class="h-2 rounded-full bg-indigo-100 dark:bg-gray-700 overflow-hidden"><span class="dq-bar block h-full w-1/3 rounded-full bg-indigo-600 dark:bg-indigo-400"></span></div>
        <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">{{ ahead ? `${ahead} ${ahead === 1 ? 'request is' : 'requests are'} ahead of yours. ` : 'Reading the eNote and writing questions. ' }}This takes a few minutes. Stay on this page; you can check the first ones while the rest come.</p>
      </div>
      <p v-if="problem" class="px-4 pb-4 text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>

      <div v-if="drafts.length" class="border-t border-gray-100 dark:border-gray-700/60">
        <p class="mx-4 mt-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100"><b>Check every one.</b> The AI can be wrong. Make sure the green answer is right before you publish.</p>
        <TransitionGroup tag="ul" name="dash-pop" class="p-4 space-y-4">
          <li v-for="q in drafts" :key="q.key" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-4">
            <textarea v-model="q.title" rows="2" maxlength="400" class="dq-input resize-none font-semibold" aria-label="The question"></textarea>
            <div class="mt-2 grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Which answer is right">
              <div v-for="(_, i) in q.options" :key="i" class="flex items-center gap-2">
                <button type="button" role="radio" :aria-checked="q.correct_option === i + 1" :aria-label="`Answer ${LETTERS[i]} is right`" class="w-9 h-9 flex-shrink-0 rounded-full flex items-center justify-center text-sm font-bold border-2" :class="q.correct_option === i + 1 ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300'" @click="q.correct_option = i + 1"><AppIcon v-if="q.correct_option === i + 1" name="check" class="w-5 h-5" /><template v-else>{{ LETTERS[i] }}</template></button>
                <input v-model="q.options[i]" maxlength="200" class="dq-input" :aria-label="`Answer ${LETTERS[i]}`">
              </div>
            </div>
            <label class="block mt-2"><span class="block mb-1 text-xs font-semibold text-gray-600 dark:text-gray-300">Why it is right</span><textarea v-model="q.body" rows="2" maxlength="1500" class="dq-input resize-none"></textarea></label>
            <p v-if="q.problem" class="mt-2 text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ q.problem }}</p>
            <div class="mt-3 flex gap-2">
              <button type="button" :disabled="q.saving" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" @click="publish(q)">{{ q.saving ? 'Publishing…' : 'Publish' }}</button>
              <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100" @click="drop(q)">Drop</button>
            </div>
          </li>
        </TransitionGroup>
      </div>
      <p v-else-if="done && !working" class="px-4 pb-4 text-sm text-gray-700 dark:text-gray-200">{{ published ? `You published ${published} ${published === 1 ? 'question' : 'questions'} for ${from?.class_name}. They are in the Daily 5 now.` : 'All checked.' }}</p>
    </template>
  </section>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import axios from 'axios'
import AppIcon from '@/components/common/AppIcon.vue'
import Skeleton from '@/components/ui/Skeleton.vue'

interface TopicRow { id: number; title: string; subject_id: number; subject: string; class_name: string }
interface Draft { key: number; topic: TopicRow; title: string; options: string[]; correct_option: number; body: string; saving: boolean; problem: string }

const emit = defineEmits<{ close: []; published: [] }>()
const LETTERS = 'ABCDE'
const loading = ref(true)
const available = ref(false)
const topics = ref<TopicRow[]>([])
const topicId = ref(0)
const from = ref<TopicRow>()
const working = ref(false)
const ahead = ref(0)
const problem = ref('')
const drafts = ref<Draft[]>([])
const done = ref(false)
const published = ref(0)
let n = 0
let gone = false

const draft = async () => {
  const topic = topics.value.find(t => t.id === topicId.value)
  if (!topic) return
  from.value = topic
  working.value = true
  problem.value = ''
  done.value = false
  published.value = 0
  let got = 0
  try {
    const { tickets } = (await axios.post('/api/teacher/question-drafts', { topic_id: topic.id })).data.data as { tickets: string[] }
    for (const ticket of tickets) {
      let d: { state: string; ahead: number; questions: Pick<Draft, 'title' | 'options' | 'correct_option' | 'body'>[] }
      do {
        d = (await axios.get('/api/teacher/question-drafts/result', { params: { topic_id: topic.id, ticket } })).data.data
        if (gone) return
        ahead.value = d.ahead
      } while (d.state === 'waiting' || d.state === 'working')
      for (const q of d.questions) {
        if (drafts.value.some(x => x.title.toLowerCase() === q.title.toLowerCase())) continue
        drafts.value.push({ ...q, key: ++n, topic, saving: false, problem: '' })
        got++
      }
    }
    if (!got) problem.value = 'The AI could not write questions from this eNote now. Try again in a few minutes.'
    done.value = got > 0
  } catch (err: any) {
    problem.value = err.response?.data?.message || 'Could not reach the AI. Check your internet and try again.'
  } finally { working.value = false }
}
const drop = (q: Draft) => { drafts.value = drafts.value.filter(x => x !== q) }
const publish = async (q: Draft) => {
  q.saving = true
  q.problem = ''
  try {
    await axios.post('/api/teacher/made-by-us', { kind: 'question', subject_id: q.topic.subject_id, class_name: q.topic.class_name, title: q.title, options: q.options, correct_option: q.correct_option, body: q.body })
    published.value++
    drop(q)
    emit('published')
  } catch (err: any) {
    q.problem = err.response?.data?.message || 'Could not publish. Check your internet and try again.'
  } finally { q.saving = false }
}
onMounted(async () => {
  try {
    const d = (await axios.get('/api/teacher/question-drafts/topics')).data.data
    available.value = d.available
    topics.value = d.topics
  } catch { available.value = false } finally { loading.value = false }
})
onBeforeUnmount(() => { gone = true })
</script>

<style scoped>
.dq-input { @apply w-full min-w-0 px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-[0.95rem] text-gray-900 dark:text-white; }
.dq-bar { animation: dq-run 1.6s ease-in-out infinite; }
@keyframes dq-run { from { transform: translateX(-100%); } to { transform: translateX(300%); } }
@media (prefers-reduced-motion: reduce) { .dq-bar { animation: none; width: 100%; opacity: .6; } }
</style>
