<template>
  <!-- Today: the three most useful things to do now, each ticked when done, and the week's streak -->
  <section class="sd-card">
    <header class="sd-card-head">
      <span class="sd-card-icon"><AppIcon name="flame" class="w-4 h-4" /></span>
      <h2 class="sd-card-title">Today</h2>
      <span v-if="d" class="ml-auto flex items-center gap-2.5">
        <WeekDots class="hidden min-[420px]:flex" :week="d.week" />
        <span class="text-xs font-bold text-[#061a55] dark:text-white whitespace-nowrap">{{ d.streak }} {{ d.streak === 1 ? 'day' : 'days' }}</span>
      </span>
    </header>
    <RouterLink v-if="d?.exam || d?.plan" to="/student/exam-plan" class="tc-exam">
      <span v-if="d.exam" class="text-center flex-shrink-0"><b class="block text-xl font-extrabold font-brand leading-none tabular-nums">{{ d.exam.days }}</b><span class="text-[0.65rem] font-semibold">{{ d.exam.days === 1 ? 'day' : 'days' }}</span></span>
      <span class="min-w-0 flex-1"><span class="block text-sm font-bold truncate">{{ planLine }}</span><span class="block text-xs text-blue-100 truncate">{{ d.exam ? `to ${d.exam.title}` : 'My exam plan' }}</span></span>
      <span aria-hidden="true">→</span>
    </RouterLink>
    <div v-if="!ready || (!d && !failed)" class="p-3 space-y-2"><div v-for="i in 3" :key="i" class="h-11 rounded-xl bg-gray-100 dark:bg-gray-700/50 animate-pulse"></div></div>
    <ul v-else class="px-3 py-1 divide-y divide-gray-100 dark:divide-gray-700/60">
      <li v-for="t in tasks" :key="t.key">
        <RouterLink :to="t.to" class="flex items-center gap-3 py-2.5 group">
          <span class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center" :class="t.done ? 'bg-emerald-500 text-white' : [t.tile, t.ink]"><AppIcon :name="t.done ? 'check' : t.icon" class="w-5 h-5" /></span>
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-bold text-[#061a55] dark:text-white truncate">{{ t.title }}</span>
            <span class="block text-xs truncate" :class="t.alert ? 'font-semibold text-red-700 dark:text-red-300' : 'text-gray-600 dark:text-gray-300'">{{ t.line }}</span>
          </span>
          <span v-if="!t.done" class="flex-shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold" :class="t.key === first ? 'text-white bg-indigo-600 group-hover:bg-indigo-700' : 'text-indigo-700 bg-indigo-50 dark:text-indigo-200 dark:bg-indigo-900/40'">{{ t.action }}</span>
        </RouterLink>
      </li>
    </ul>
    <div v-if="d && (d.mistakes || d.challenge)" class="grid divide-x divide-gray-100 dark:divide-gray-700/60 border-t border-gray-100 dark:border-gray-700/60" :class="d.mistakes && d.challenge ? 'grid-cols-2' : ''">
      <RouterLink v-if="d.mistakes" to="/student/mistakes" class="tc-foot"><AppIcon name="book" class="w-4 h-4 sd-i-violet" /><span class="min-w-0 truncate"><b>{{ d.mistakes }}</b> {{ d.mistakes === 1 ? 'mistake' : 'mistakes' }} to fix</span></RouterLink>
      <RouterLink v-if="d.challenge" to="/student/challenge" class="tc-foot"><AppIcon name="trophy" class="w-4 h-4 sd-i-peach" /><span class="min-w-0 truncate">{{ challengeLine }}</span></RouterLink>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import AppIcon from '@/components/common/AppIcon.vue'
import WeekDots, { type WeekDay } from '@/components/revise/WeekDots.vue'
import { useLiveRefresh } from '@/composables/useLiveRefresh'

interface Today {
  streak: number; done_today: boolean; week: WeekDay[]; ready: number; mistakes: number
  exam: { title: string; days: number } | null
  plan: { topic: string; done: boolean }[] | null
  challenge: { can_play: boolean; played: boolean; label: string; place: number | null; of: number } | null
}
const props = defineProps<{
  reading: { title: string; to: string; progress: number; doneToday: boolean } | null
  work: { title: string; line: string; to: string; action: string; alert: boolean } | null
  /** the reading and the work are known */
  ready: boolean
}>()

const d = ref<Today | null>(null)
const failed = ref(false)
const load = async () => {
  try { d.value = (await axios.get('/api/student/today')).data.data } catch { failed.value = !d.value }
}

const tasks = computed(() => {
  const t = d.value
  const revise = t && (t.ready || t.done_today)
    ? { key: 'five', icon: 'bulb', tile: 'sd-t-peach', ink: 'sd-i-peach', title: 'Daily 5', line: t.done_today ? 'Done. See you tomorrow!' : `${t.ready} quick ${t.ready === 1 ? 'question' : 'questions'}`, to: '/student/revision', action: 'Start', done: t.done_today, alert: false }
    : { key: 'five', icon: 'pencil', tile: 'sd-t-peach', ink: 'sd-i-peach', title: 'Write a question for your class', line: 'Teach others and see your name on it', to: '/student/made-by-us', action: 'Write', done: false, alert: false }
  const r = props.reading
  const read = r
    ? { key: 'read', icon: 'book', tile: 'sd-t-blue', ink: 'sd-i-blue', title: r.title, line: r.doneToday ? 'You have read today' : r.progress ? `Carry on reading · ${r.progress}% done` : 'Start reading', to: r.to, action: 'Read', done: r.doneToday, alert: false }
    : { key: 'read', icon: 'book', tile: 'sd-t-blue', ink: 'sd-i-blue', title: 'Read an eNote', line: 'Choose one from your shelf', to: '/student/enotes', action: 'Read', done: false, alert: false }
  const w = props.work
  const work = w
    ? { key: 'work', icon: 'document', tile: 'sd-t-violet', ink: 'sd-i-violet', title: w.title, line: w.line, to: w.to, action: w.action, done: false, alert: w.alert }
    : { key: 'work', icon: 'document', tile: 'sd-t-violet', ink: 'sd-i-violet', title: 'Assessments', line: 'Nothing waiting. Well done!', to: '/student/assignments', action: '', done: true, alert: false }
  return [revise, read, work]
})
const first = computed(() => tasks.value.find(t => !t.done)?.key)
const planLine = computed(() => {
  const p = d.value?.plan
  if (!p) return 'See what to study today'
  const next = p.find(t => !t.done)
  return next ? `Study today: ${next.topic}` : "Today's study is done"
})
const challengeLine = computed(() => {
  const c = d.value?.challenge
  if (!c) return ''
  if (!c.played && c.can_play) return 'Play for your class'
  return c.place && c.of > 1 ? `${c.label} is number ${c.place} of ${c.of}` : 'Class challenge'
})
useLiveRefresh(load)
onMounted(load)
</script>

<style scoped>
.tc-exam { @apply mx-3 mt-3 flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-white; background: #1b3fa0; }
.tc-exam:hover { background: #16348a; }
.tc-foot { @apply flex items-center justify-center gap-2 px-3 py-2.5 text-xs sm:text-[0.82rem] text-[#061a55] dark:text-gray-100 hover:bg-indigo-50 dark:hover:bg-gray-700 min-w-0; }
.tc-foot svg { flex-shrink: 0; }
</style>
