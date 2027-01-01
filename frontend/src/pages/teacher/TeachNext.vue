<template>
  <!-- Teach next: one page for the start of the week - pages learners are lost on, learners falling
       behind, questions the class missed, and work waiting. Each line has the one thing to do. -->
  <div class="w-full">
    <PageHeader title="Teach next" description="What your learners need from you this week, most useful first." icon="target" accent="indigo" />

    <Skeleton v-if="loading" variant="cards" :count="3" />
    <EmptyState v-else-if="!data" icon="warning" tone="amber" title="This page could not load" message="Check your internet and try again.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="load">Try again</button>
    </EmptyState>

    <template v-else>
      <div class="sd-tiles mb-4 grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
        <a v-for="t in tiles" :key="t.label" :href="`#${t.id}`" class="sd-tile transition hover:-translate-y-0.5" :class="t.tile" @click.prevent="jump(t.id)">
          <AppIcon :name="t.icon" class="w-6 h-6" :class="t.ink" />
          <span class="mt-1 text-xl font-extrabold font-brand text-[#061a55] dark:text-white tabular-nums leading-tight">{{ t.value }}</span>
          <span class="text-xs font-medium text-gray-700 dark:text-gray-200 text-center leading-tight">{{ t.label }}</span>
        </a>
      </div>

      <div class="grid gap-4 lg:grid-cols-2 items-start">
        <!-- two columns; on a phone they dissolve and the cards follow their own order -->
        <div class="contents lg:flex lg:flex-col lg:gap-4 min-w-0">
        <section id="tn-lost" class="sd-card scroll-mt-28 order-1 lg:order-none">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="hand" class="w-4 h-4" /></span><h2 class="sd-card-title">Pages they are lost on</h2></header>
          <p v-if="!data.lost.length" class="p-4 text-[0.95rem] text-gray-600 dark:text-gray-300">No page is marked. Learners tap <b>I'm lost</b> at the top of an eNote page; you see how many, not who.</p>
          <ul v-else class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="p in data.lost" :key="p.page_id" class="py-3">
              <p class="text-sm font-bold text-[#061a55] dark:text-white">{{ p.lost }} {{ p.lost === 1 ? 'learner is' : 'learners are' }} lost on page {{ p.page }}</p>
              <p class="text-xs text-gray-600 dark:text-gray-300 truncate">{{ [p.topic, p.class_label, `${p.readers} read it`].filter(Boolean).join(' · ') }}</p>
              <div class="mt-2 flex flex-wrap gap-2">
                <RouterLink :to="`/teacher/enotes/preview/${p.topic_id}?resumePage=${p.page_id}`" class="tn-do">Open the page</RouterLink>
                <button type="button" class="tn-quiet" :disabled="busy === p.page_id" @click="taught(p)">I have taught it again</button>
              </div>
            </li>
          </ul>
        </section>

        <section id="tn-hard" class="sd-card scroll-mt-28 order-3 lg:order-none">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="bulb" class="w-4 h-4" /></span><h2 class="sd-card-title">Questions most of them missed</h2></header>
          <p v-if="!data.hard.length" class="p-4 text-[0.95rem] text-gray-600 dark:text-gray-300">Nothing stands out in the work you have marked lately. A question shows here when at least 3 learners answered it and the average is below half.</p>
          <ul v-else class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="q in data.hard" :key="q.question_id" class="py-3 flex items-start gap-3">
              <span class="flex-shrink-0 w-12 py-1 rounded-lg text-center text-sm font-bold bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200 tabular-nums">{{ q.average }}%</span>
              <div class="min-w-0 flex-1"><p class="text-sm font-semibold text-[#061a55] dark:text-white line-clamp-2 break-words">{{ q.text || q.title }}</p><p class="text-xs text-gray-600 dark:text-gray-300 truncate">{{ q.title }} · {{ q.answers }} answers</p></div>
              <RouterLink :to="`/teacher/assignments/${q.assignment_id}/submissions`" class="tn-do flex-shrink-0">Go over it</RouterLink>
            </li>
          </ul>
        </section>
        </div>

        <div class="contents lg:flex lg:flex-col lg:gap-4 min-w-0">
        <section id="tn-behind" class="sd-card scroll-mt-28 order-2 lg:order-none">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="users" class="w-4 h-4" /></span><h2 class="sd-card-title">Falling behind</h2><RouterLink to="/teacher/early-warning" class="sd-card-link">See all <span aria-hidden="true">→</span></RouterLink></header>
          <p v-if="!behind.length" class="p-4 text-[0.95rem] text-gray-600 dark:text-gray-300">{{ behindFailed ? 'This list could not load. Open Early warning to see it.' : 'Nobody is slipping right now. Well done!' }}</p>
          <ul v-else class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="s in behind.slice(0, 6)" :key="s.id" class="py-3 flex items-center gap-3">
              <div class="min-w-0 flex-1"><p class="text-sm font-bold text-[#061a55] dark:text-white truncate">{{ s.name }} <span class="font-medium text-gray-600 dark:text-gray-300">{{ s.class_label }}</span></p><p class="text-xs text-gray-600 dark:text-gray-300">{{ s.signals.map(g => g.text).join(' · ') }}</p></div>
              <RouterLink :to="{ path: '/teacher/early-warning', query: { class: String(s.class_id) } }" class="tn-do flex-shrink-0">Help</RouterLink>
            </li>
          </ul>
        </section>

        <section id="tn-mark" class="sd-card scroll-mt-28 order-4 lg:order-none">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="pencil" class="w-4 h-4" /></span><h2 class="sd-card-title">Waiting for you</h2></header>
          <ul v-if="data.marking.length || data.to_check" class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-if="data.to_check" class="py-3 flex items-center gap-3">
              <div class="min-w-0 flex-1"><p class="text-sm font-bold text-[#061a55] dark:text-white">{{ data.to_check }} written by students</p><p class="text-xs text-gray-600 dark:text-gray-300">Questions and explanations to approve</p></div>
              <RouterLink to="/teacher/made-by-us" class="tn-do flex-shrink-0">Check</RouterLink>
            </li>
            <li v-for="m in data.marking" :key="m.assignment_id" class="py-3 flex items-center gap-3">
              <div class="min-w-0 flex-1"><p class="text-sm font-bold text-[#061a55] dark:text-white truncate">{{ m.title }}</p><p class="text-xs text-gray-600 dark:text-gray-300">{{ m.waiting }} to mark{{ m.days > 0 ? ` · oldest ${m.days} ${m.days === 1 ? 'day' : 'days'}` : '' }}</p></div>
              <RouterLink :to="`/teacher/assignments/${m.assignment_id}/submissions`" class="tn-do flex-shrink-0">Mark</RouterLink>
            </li>
          </ul>
          <p v-else class="p-4 text-[0.95rem] text-gray-600 dark:text-gray-300">Nothing to mark. You are all caught up.</p>
        </section>
        </div>

        <section v-if="data.helping.length" class="sd-card order-5 lg:order-none lg:col-span-2">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="users" class="w-4 h-4" /></span><h2 class="sd-card-title">Learners helping learners</h2></header>
          <ul class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
            <li v-for="h in data.helping" :key="h.id" class="py-3">
              <p class="text-sm font-bold text-[#061a55] dark:text-white break-words">{{ h.topic }} <span class="font-medium text-gray-600 dark:text-gray-300">{{ h.subject }}</span></p>
              <p class="text-sm" :class="h.status === 'open' && h.days >= 2 ? 'font-semibold text-amber-800 dark:text-amber-200' : 'text-gray-600 dark:text-gray-300'">{{ h.status === 'open' ? `${h.asker} is waiting for a helper${h.days >= 2 ? `, ${h.days} days now: it may need you` : ''}` : h.status === 'helped' ? `${h.helper} helped ${h.asker}` : `${h.helper} is helping ${h.asker}` }}</p>
            </li>
          </ul>
        </section>

        <section v-if="data.challenge.length" class="sd-card order-5 lg:order-none lg:col-span-2">
          <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="trophy" class="w-4 h-4" /></span><h2 class="sd-card-title">Class challenge this week</h2></header>
          <ul class="p-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><li v-for="c in data.challenge" :key="c.level" class="text-sm text-gray-700 dark:text-gray-200"><p class="font-bold text-[#061a55] dark:text-white">{{ c.level }}</p><p v-for="r in c.table" :key="r.class_id" class="flex justify-between gap-2"><span>{{ r.played ? `${r.place}.` : '-' }} {{ r.label }}</span><span class="tabular-nums">{{ r.points }} · {{ r.played }}/{{ r.learners }} played</span></p></li></ul>
        </section>
      </div>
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
import { useToastStore } from '@/stores/toast'

interface Lost { page_id: number; topic_id: number; topic: string; page: number; lost: number; readers: number; class_label: string }
interface TeachNext {
  lost: Lost[]
  hard: { question_id: number; text: string; assignment_id: number; title: string; answers: number; average: number }[]
  marking: { assignment_id: number; title: string; waiting: number; days: number }[]
  marking_total: number
  to_check: number
  helping: { id: number; topic: string; subject: string; status: string; asker: string; helper: string | null; days: number }[]
  challenge: { level: string; table: { class_id: number; label: string; learners: number; played: number; points: number; place: number }[] }[]
}
interface Behind { id: number; name: string; class_id: number; class_label: string; needs_teacher: boolean; signals: { key: string; text: string }[] }

const toast = useToastStore()
const data = ref<TeachNext | null>(null)
const behind = ref<Behind[]>([])
const behindFailed = ref(false)
const loading = ref(true)
const busy = ref(0)

const tiles = computed(() => [
  { id: 'tn-lost', label: 'Pages to teach again', value: data.value!.lost.length, icon: 'hand', tile: 'sd-t-peach', ink: 'sd-i-peach' },
  { id: 'tn-behind', label: 'Learners falling behind', value: behind.value.length, icon: 'users', tile: 'sd-t-rose', ink: 'sd-i-rose' },
  { id: 'tn-hard', label: 'Questions they missed', value: data.value!.hard.length, icon: 'bulb', tile: 'sd-t-violet', ink: 'sd-i-violet' },
  { id: 'tn-mark', label: 'Waiting for you', value: data.value!.marking_total + data.value!.to_check, icon: 'pencil', tile: 'sd-t-blue', ink: 'sd-i-blue' }
])
const jump = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })

const load = async () => {
  loading.value = true
  const [next, warn] = await Promise.allSettled([axios.get('/api/teacher/teach-next'), axios.get('/api/teacher/early-warning')])
  data.value = next.status === 'fulfilled' ? next.value.data.data : null
  behindFailed.value = warn.status === 'rejected'
  behind.value = warn.status === 'fulfilled' ? (warn.value.data.data.students || []).filter((s: Behind) => s.needs_teacher) : []
  loading.value = false
}
const taught = async (p: Lost) => {
  busy.value = p.page_id
  try {
    await axios.post(`/api/teacher/lost-pages/${p.page_id}/taught`)
    if (data.value) data.value.lost = data.value.lost.filter(x => x.page_id !== p.page_id)
    toast.success('Cleared. Learners can mark it again if they are still lost.')
  } catch (err: any) { toast.error(err.response?.data?.message || 'Could not save that. Try again.') } finally { busy.value = 0 }
}
onMounted(load)
</script>

<style scoped>
.tn-do { @apply inline-flex items-center px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700; }
.tn-quiet { @apply px-3 py-1.5 rounded-lg text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50; }
</style>
