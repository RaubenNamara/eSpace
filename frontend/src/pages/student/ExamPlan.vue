<template>
  <!-- My exam plan: the days left, today's topics with what to do for each, and the week ahead -->
  <div class="w-full">
    <PageHeader title="My exam plan" description="What to study each day before your exams, starting with what you find hardest." icon="target" accent="indigo" />

    <Skeleton v-if="loading" variant="list" :count="4" />
    <EmptyState v-else-if="!d" icon="warning" tone="amber" title="Your plan could not load" message="Check your internet and try again.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="load">Try again</button>
    </EmptyState>

    <template v-else>
      <section class="ep-hero mb-4">
        <span class="ep-crest" aria-hidden="true"><AppIcon name="target" class="w-full h-full" /></span>
        <template v-if="d.exam">
          <p class="flex items-baseline gap-2"><span class="text-5xl sm:text-6xl font-extrabold font-brand tabular-nums leading-none">{{ d.exam.days }}</span><span class="text-lg font-bold">{{ d.exam.days === 1 ? 'day left' : 'days left' }}</span></p>
          <p class="mt-1.5 text-[0.95rem] text-blue-100">to {{ d.exam.title }} · {{ day(d.exam.starts_on, true) }}</p>
        </template>
        <template v-else>
          <p class="text-2xl font-extrabold font-brand">A topic a day</p>
          <p class="mt-1.5 text-[0.95rem] text-blue-100">No exam dates are set yet. When your school adds them, the days left show here.</p>
        </template>
        <p v-if="d.topics" class="mt-3 flex flex-wrap gap-2 text-sm font-semibold">
          <span v-if="d.studied" class="ep-chip">{{ d.studied }} {{ d.studied === 1 ? 'topic' : 'topics' }} studied lately</span>
          <span v-if="d.weak" class="ep-chip">{{ d.weak }} weak {{ d.weak === 1 ? 'topic' : 'topics' }} first</span>
        </p>
      </section>

      <ReviseLayout>
      <EmptyState v-if="!d.today.length" icon="book" title="Nothing to plan yet" message="Your plan is made from the topics set for your class, your eNotes and your marked work. It starts when your teachers add them." />

      <template v-else>
        <section class="sd-card">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="target" class="w-4 h-4" /></span><h2 class="sd-card-title">Study today</h2><span class="ml-auto text-xs font-bold text-gray-600 dark:text-gray-300">{{ doneCount }} of {{ d.today.length }} done</span></header>
          <ul class="divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="t in d.today" :key="t.id" class="p-4">
              <div class="flex items-start gap-3">
                <span class="w-10 h-10 rounded-full flex-shrink-0 flex items-center justify-center" :class="t.done ? 'bg-emerald-500 text-white' : `${WHY[t.why].tile} ${WHY[t.why].ink}`"><AppIcon :name="t.done ? 'check' : WHY[t.why].icon" class="w-5 h-5" /></span>
                <div class="min-w-0 flex-1">
                  <p class="font-bold text-[#061a55] dark:text-white break-words">{{ t.topic }}</p>
                  <p class="text-sm text-gray-600 dark:text-gray-300">{{ t.subject }} · {{ why(t) }}</p>
                </div>
              </div>
              <div class="mt-3 flex flex-wrap gap-2">
                <RouterLink v-if="t.enote_id" :to="`/student/enotes/${t.enote_id}`" class="ep-do">Read</RouterLink>
                <RouterLink v-if="t.enote_id" :to="{ path: '/student/listen', query: { topic: String(t.enote_id) } }" class="ep-quiet">Listen</RouterLink>
                <RouterLink to="/student/mistakes" class="ep-quiet">My mistakes</RouterLink>
                <button type="button" :disabled="busy === t.id" class="ml-auto px-3.5 py-2 rounded-xl text-sm font-semibold border disabled:opacity-50" :class="t.done ? 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200' : 'border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-900/20'" @click="setDone(t)">{{ t.done ? 'Not done yet' : 'I studied it' }}</button>
              </div>
            </li>
          </ul>
          <p v-if="doneCount === d.today.length" class="px-4 pb-4 text-sm font-semibold text-emerald-700 dark:text-emerald-300">Today's plan is done. Well done! New topics come tomorrow.</p>
        </section>

      </template>
      <template v-if="d.today.length && d.ahead.length" #side>
        <section class="sd-card">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="clock" class="w-4 h-4" /></span><h2 class="sd-card-title">Coming next</h2></header>
          <ol class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="a in d.ahead" :key="a.day" class="py-3 flex gap-4">
              <span class="w-12 flex-shrink-0 text-center"><span class="block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ weekday(a.day) }}</span><span class="block text-lg font-extrabold font-brand text-[#061a55] dark:text-white leading-tight">{{ Number(a.day.slice(8)) }}</span></span>
              <ul class="min-w-0 flex-1 space-y-1 self-center"><li v-for="t in a.topics" :key="t.id" class="text-sm break-words"><b class="text-[#061a55] dark:text-white">{{ t.topic }}</b> <span class="text-gray-600 dark:text-gray-300">{{ t.subject }}</span></li></ul>
            </li>
          </ol>
          <p class="px-4 pb-4 text-xs text-gray-600 dark:text-gray-300">{{ d.later ? `${d.later} more ${d.later === 1 ? 'topic' : 'topics'} after that. ` : '' }}The plan changes as your marks come in.</p>
        </section>
      </template>
      </ReviseLayout>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import ReviseLayout from '@/components/revise/ReviseLayout.vue'
import { useToastStore } from '@/stores/toast'

type Why = 'weak' | 'nearly' | 'new' | 'unfinished' | 'again'
interface Topic { id: number; topic: string; subject: string; why: Why; percentage: number | null; enote_id: number | null; done?: boolean }
interface Plan { exam: { title: string; starts_on: string; days: number; term_end: boolean } | null; today: Topic[]; ahead: { day: string; topics: Topic[] }[]; later: number; studied: number; weak: number; topics: number }

const WHY: Record<Why, { tile: string; ink: string; icon: string }> = {
  weak: { tile: 'sd-t-rose', ink: 'sd-i-rose', icon: 'target' },
  nearly: { tile: 'sd-t-peach', ink: 'sd-i-peach', icon: 'trend' },
  new: { tile: 'sd-t-blue', ink: 'sd-i-blue', icon: 'book' },
  unfinished: { tile: 'sd-t-violet', ink: 'sd-i-violet', icon: 'book' },
  again: { tile: 'sd-t-mint', ink: 'sd-i-mint', icon: 'star' }
}
const why = (t: Topic) => ({
  weak: `you have ${Math.round(t.percentage ?? 0)}% here`, nearly: `${Math.round(t.percentage ?? 0)}%, nearly there`, new: 'you have not read it yet',
  unfinished: 'finish reading it', again: t.percentage !== null ? `${Math.round(t.percentage)}%, go over it again` : 'go over it again'
}[t.why])

const toast = useToastStore()
const d = ref<Plan | null>(null)
const loading = ref(true)
const busy = ref(0)
const doneCount = computed(() => d.value?.today.filter(t => t.done).length ?? 0)
const at = (s: string) => new Date(`${s}T12:00:00`)
const day = (s: string, year = false) => at(s).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', ...(year ? { year: 'numeric' } : {}) })
const weekday = (s: string) => at(s).toLocaleDateString('en-GB', { weekday: 'short' })

const load = async () => {
  loading.value = true
  try { d.value = (await axios.get('/api/student/exam-plan')).data.data } catch { d.value = null } finally { loading.value = false }
}
const setDone = async (t: Topic) => {
  busy.value = t.id
  try {
    t.done = (await axios.post('/api/student/exam-plan/done', { topic_id: t.id, done: !t.done })).data.data.done
  } catch (err: any) { toast.error(err.response?.data?.message || 'Could not save that. Try again.') } finally { busy.value = 0 }
}
onMounted(load)
</script>

<style scoped>
.ep-hero { @apply relative overflow-hidden rounded-2xl p-5 sm:p-6 text-white; background: #1b3fa0; border-bottom: 4px solid #d9a520; }
.ep-crest { @apply absolute -right-4 -bottom-6 w-36 h-36 sm:w-44 sm:h-44; color: rgba(255, 255, 255, 0.1); }
.ep-chip { @apply px-3 py-1 rounded-full; background: rgba(255, 255, 255, 0.16); }
.ep-do { @apply px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700; }
.ep-quiet { @apply px-4 py-2 rounded-xl text-sm font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-200 dark:bg-indigo-900/40; }
</style>
