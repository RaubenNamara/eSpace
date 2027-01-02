<template>
  <!-- The class challenge: the streams of a class level play each other every week. A class's points
       are everybody's scores shared over the whole class, so every learner who plays helps. -->
  <div class="w-full">
    <PageHeader title="Class challenge" :description="data?.level ? `The ${data.level} classes play each other every week. Your score stays private.` : 'Your class plays the others every week.'" icon="trophy" accent="indigo" />

    <Skeleton v-if="loading" variant="cards" :count="1" />
    <EmptyState v-else-if="!data || !data.class_id" :icon="failed ? 'warning' : 'users'" :tone="failed ? 'amber' : 'indigo'" :title="failed ? 'The challenge could not load' : 'You are not in a class yet'" :message="failed ? 'Check your internet and try again.' : 'Ask the school office to put you in your class.'" />

    <ReviseLayout v-else-if="cards.length"><CardRun :key="cards[0].key" :cards="cards" :before="before" url="/api/student/challenge/answer" @done="finish" /></ReviseLayout>

    <ReviseLayout v-else>
      <!-- My go -->
      <section class="sd-card p-4 sm:p-5 flex flex-wrap items-center gap-4">
        <span class="w-14 h-14 rounded-full flex items-center justify-center flex-shrink-0" :class="data.mine?.finished ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'sd-t-blue sd-i-blue'"><AppIcon :name="data.mine?.finished ? 'check' : 'bolt'" class="w-7 h-7" /></span>
        <div class="min-w-0 flex-1 basis-52">
          <p class="text-lg font-extrabold font-brand text-[#061a55] dark:text-white">{{ headline }}</p>
          <p class="text-sm text-gray-600 dark:text-gray-300">{{ detail }}</p>
        </div>
        <button v-if="!data.mine?.finished && data.can_play" type="button" :disabled="starting" class="sd-continue !px-6 !py-3 disabled:opacity-50" @click="start"><AppIcon name="play" class="w-4 h-4" />{{ data.mine?.answered ? 'Carry on' : 'Play for my class' }}</button>
        <RouterLink v-else-if="!data.mine?.finished" to="/student/made-by-us" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700">Write a question</RouterLink>
      </section>

      <!-- The table -->
      <section class="sd-card">
        <header class="sd-card-head">
          <span class="sd-card-icon"><AppIcon name="trophy" class="w-4 h-4" /></span>
          <h2 class="sd-card-title">This week</h2>
          <span class="ml-auto text-xs font-semibold text-gray-600 dark:text-gray-300">{{ data.days_left === 1 ? 'Ends tonight' : `${data.days_left} days left` }}</span>
        </header>
        <ol class="p-3 sm:p-4 space-y-2.5">
          <li v-for="r in data.table" :key="r.class_id" class="rounded-xl px-3 py-2.5 flex items-center gap-3" :class="r.class_id === data.class_id ? 'bg-indigo-50 dark:bg-indigo-900/25 ring-1 ring-indigo-200 dark:ring-indigo-800' : ''">
            <span class="w-8 h-8 rounded-full flex-shrink-0 flex items-center justify-center text-sm font-bold tabular-nums" :class="r.played && r.place === 1 ? 'bg-gold-400 text-[#061a55]' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200'">{{ r.played ? r.place : '-' }}</span>
            <div class="min-w-0 flex-1">
              <p class="flex items-baseline gap-2 text-sm font-semibold text-[#061a55] dark:text-white"><span class="truncate">{{ r.label }}<template v-if="r.class_id === data.class_id"> (my class)</template></span><span class="ml-auto flex-shrink-0 text-base font-extrabold font-brand tabular-nums">{{ r.points }}</span></p>
              <div class="mt-1.5 h-2 rounded-full bg-blue-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full bg-indigo-600 dark:bg-indigo-400 transition-[width] duration-700" :style="{ width: `${top ? (r.points / top) * 100 : 0}%` }"></span></div>
              <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ r.played }} of {{ r.learners }} played</p>
            </div>
          </li>
        </ol>
      </section>

      <template #side>
      <section v-if="data.last.length" class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="medal" class="w-4 h-4" /></span><h2 class="sd-card-title">Last week</h2></header>
        <p class="p-4 text-sm leading-6 text-gray-700 dark:text-gray-200"><b>{{ data.last.filter(r => r.place === 1).map(r => r.label).join(' and ') }}</b> won with {{ data.last[0].points }} points.</p>
      </section>
      <section class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="bulb" class="w-4 h-4" /></span><h2 class="sd-card-title">How points work</h2></header>
        <p class="p-4 text-sm leading-6 text-gray-700 dark:text-gray-200">Points are everyone's scores shared over the whole class, so every person who plays lifts it, whatever they score.</p>
      </section>
      </template>
    </ReviseLayout>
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
import CardRun from '@/components/revise/CardRun.vue'
import type { Card } from '@/components/revise/types'
import { useToastStore } from '@/stores/toast'

interface Row { class_id: number; label: string; learners: number; played: number; points: number; place: number }
interface Mine { answered: number; right: number; total: number; finished: boolean }
interface Challenge { class_id: number | null; level: string | null; table: Row[]; last: Row[]; mine: Mine | null; can_play: boolean; days_left: number }

const toast = useToastStore()
const data = ref<Challenge | null>(null)
const loading = ref(true)
const failed = ref(false)
const starting = ref(false)
const cards = ref<Card[]>([])
const before = ref(0)
const top = computed(() => Math.max(0, ...(data.value?.table.map(r => r.points) ?? [])))

const headline = computed(() => {
  const d = data.value!
  if (d.mine?.finished) return `You got ${d.mine.right} of ${d.mine.total}. Your class has your points!`
  if (d.mine?.answered) return `You have answered ${d.mine.answered} of ${d.mine.total}`
  return d.can_play ? 'Your class needs you' : 'No questions for you yet'
})
const detail = computed(() => {
  const d = data.value!
  if (d.mine?.finished) return 'Ask a classmate to play too. A new challenge starts on Monday.'
  if (d.mine?.answered) return 'Finish it before Sunday night so it counts.'
  return d.can_play ? 'Up to ten questions from work you have done. One go a week.' : 'The challenge uses closed assessments and questions your class has written. You can write one.'
})

const load = async () => {
  try { data.value = (await axios.get('/api/student/challenge')).data.data; failed.value = false } catch { failed.value = true } finally { loading.value = false }
}
const start = async () => {
  starting.value = true
  try {
    const d = (await axios.post('/api/student/challenge/start')).data.data
    before.value = d.mine?.answered ?? 0
    cards.value = d.cards
    if (!d.cards.length) await load()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not start. Try again.')
  } finally { starting.value = false }
}
const finish = async () => { cards.value = []; loading.value = true; await load() }
onMounted(load)
</script>
