<template>
  <!-- The Daily 5: five questions a day from the student's own closed work and from questions their
       classmates and teachers wrote. What they miss comes back tomorrow. ?from=mistakes runs through
       the mistakes book instead. -->
  <div class="w-full max-w-3xl mx-auto">
    <PageHeader
      :title="mistakes ? 'Fix my mistakes' : 'Daily 5'"
      :description="mistakes ? 'Questions you missed before. Get one right twice in a row and it leaves your mistakes book.' : 'Five quick questions a day. Miss one and it comes back tomorrow.'"
      icon="bulb" accent="indigo"
    />

    <Skeleton v-if="loading" variant="cards" :count="1" />
    <EmptyState v-else-if="failed" icon="warning" tone="amber" title="Your questions could not load" message="Check your internet and try again.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="load()">Try again</button>
    </EmptyState>

    <template v-else-if="data">
      <!-- Streak, the week, and how it is going -->
      <section v-if="!mistakes && (data.pool || data.days_total)" class="sd-card mb-4 px-4 py-3 flex flex-wrap items-center gap-x-5 gap-y-3">
        <span class="flex items-center gap-2.5">
          <span class="w-10 h-10 rounded-full sd-t-peach flex items-center justify-center"><AppIcon name="flame" class="w-5 h-5 sd-i-peach" /></span>
          <span><span class="block text-lg font-extrabold font-brand leading-tight text-[#061a55] dark:text-white tabular-nums">{{ data.streak }} {{ data.streak === 1 ? 'day' : 'days' }}</span><span class="block text-xs text-gray-600 dark:text-gray-300">in a row</span></span>
        </span>
        <WeekDots :week="data.week" />
        <p class="text-xs text-gray-600 dark:text-gray-300 sm:ml-auto"><b class="text-[#061a55] dark:text-white">{{ data.known }}</b> known well · <b class="text-[#061a55] dark:text-white">{{ data.due_tomorrow }}</b> back tomorrow</p>
      </section>

      <CardRun v-if="data.cards.length && !finished" :key="run" :cards="data.cards" url="/api/student/revision/answer" comes-back @done="done" />

      <section v-else-if="finished || data.pool" class="sd-card p-6 sm:p-8 text-center">
        <span class="mx-auto w-16 h-16 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 flex items-center justify-center"><AppIcon :name="mistakes ? 'check' : 'flame'" class="w-8 h-8" /></span>
        <h2 class="mt-4 text-2xl font-extrabold font-brand text-[#061a55] dark:text-white">{{ finished ? `${finished.right} of ${finished.total} right` : mistakes ? 'No mistakes to practise' : 'Done for today' }}</h2>
        <p class="mt-1 text-[0.95rem] text-gray-600 dark:text-gray-300">{{ after }}</p>
        <div class="mt-5 flex flex-wrap justify-center gap-2">
          <button v-if="!mistakes" type="button" class="px-4 py-2.5 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700" @click="load(true)">5 more</button>
          <RouterLink :to="mistakes ? '/student/mistakes' : '/student/dashboard'" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700">{{ mistakes ? 'My mistakes book' : 'Back to my dashboard' }}</RouterLink>
        </div>
      </section>

      <EmptyState v-else icon="bulb" title="No questions yet" message="Your Daily 5 starts when an assessment with choice questions closes, or when a question from your class is approved. You can write the first one.">
        <RouterLink to="/student/made-by-us" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700">Write a question</RouterLink>
      </EmptyState>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import CardRun from '@/components/revise/CardRun.vue'
import WeekDots, { type WeekDay } from '@/components/revise/WeekDots.vue'
import type { Card } from '@/components/revise/types'

interface Revision { cards: Card[]; streak: number; done_today: boolean; days_total: number; week: WeekDay[]; due_tomorrow: number; known: number; pool: number }

const route = useRoute()
const mistakes = computed(() => route.query.from === 'mistakes')
const data = ref<Revision | null>(null)
const loading = ref(true)
const failed = ref(false)
const finished = ref<{ right: number; total: number } | null>(null)
const run = ref(0)

const load = async (more = false) => {
  loading.value = true
  failed.value = false
  finished.value = null
  try {
    const res = await axios.get('/api/student/revision', { params: { ...(more ? { more: 1 } : {}), ...(mistakes.value ? { from: 'mistakes' } : {}) } })
    data.value = res.data.data
    run.value++
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

const after = computed(() => {
  if (mistakes.value) return finished.value ? 'What you got right is on its way out of your mistakes book.' : 'Everything you can practise here is fixed. Well done!'
  const s = data.value?.streak ?? 0
  return s > 1 ? `${s} days in a row. Come back tomorrow to keep it going.` : 'Come back tomorrow to build your streak.'
})

const done = async (right: number, total: number) => {
  finished.value = { right, total }
  try {
    await axios.post('/api/student/revision/finish', { right, total })
    const res = await axios.get('/api/student/revision')
    if (data.value) data.value = { ...res.data.data, cards: [] }
  } catch { /* every answer is saved already; the streak catches up next time */ }
}

watch(mistakes, () => load(), { immediate: true })
</script>
