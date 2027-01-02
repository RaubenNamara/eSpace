<template>
  <!-- Made by us: students write questions and short explanations; a teacher approves them and they
       are published with the student's name. Approved questions feed the Daily 5 and the challenge. -->
  <div class="w-full">
    <PageHeader title="Made by us" description="Write a question or explain a topic. Once a teacher approves it, your class learns from it, with your name on it." icon="pencil" accent="indigo">
      <template v-if="!form && subjects.length" #actions><button type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="write(null)"><AppIcon name="pencil" class="w-4 h-4" />Write one</button></template>
    </PageHeader>

    <Skeleton v-if="loading" variant="list" :count="3" />
    <EmptyState v-else-if="failed" icon="warning" tone="amber" title="This page could not load" message="Check your internet and try again.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="load">Try again</button>
    </EmptyState>

    <template v-else>
      <ReviseLayout>
    <section v-if="form" class="sd-card">
      <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="pencil" class="w-4 h-4" /></span><h2 class="sd-card-title">{{ editing ? 'Change it and send again' : 'Write one' }}</h2></header>
      <PracticeItemForm :key="editing?.id ?? 0" url="/api/student/made-by-us" :subjects="subjects" :item="editing" @close="form = false" @saved="saved" />
    </section>

      <EmptyState v-if="!published.length && !form" icon="users" :title="subjects.length ? 'Be the first in your class' : 'You are not in a class yet'" :message="subjects.length ? 'Nothing is published for your class yet. Write a question about something you learnt this week.' : 'Ask the school office to put you in your class, then you can write here.'">
        <button v-if="subjects.length" type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="write(null)">Write a question</button>
      </EmptyState>

      <template v-else-if="published.length">
        <section>
        <h2 class="mb-2.5 text-base font-extrabold text-[#061a55] dark:text-white">From your class</h2>
        <ul class="grid gap-3 md:grid-cols-2">
          <li v-for="p in published" :key="p.id" class="sd-card p-4" :class="opened[p.id] ? 'md:col-span-2' : ''">
            <div class="flex items-center gap-2.5">
              <span class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center text-xs font-bold text-white bg-indigo-600">{{ p.author.split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase() }}</span>
              <p class="min-w-0 flex-1 text-xs text-gray-600 dark:text-gray-300 truncate"><b class="text-sm text-[#061a55] dark:text-white">{{ p.author }}</b><span v-if="p.by_teacher"> · Teacher</span><br>{{ p.subject }}</p>
            </div>
            <QuestionCard v-if="opened[p.id] && p.card" class="mt-3" :card="p.card" url="/api/student/revision/answer" next-label="" />
            <template v-else>
              <p class="mt-3 text-[0.95rem] font-semibold text-[#061a55] dark:text-white break-words">{{ p.title }}</p>
              <p v-if="p.kind === 'explanation'" class="mt-1.5 text-sm text-gray-700 dark:text-gray-200 whitespace-pre-line break-words" :class="opened[p.id] ? '' : 'line-clamp-4'">{{ p.body }}</p>
            </template>
            <button v-if="p.card || (p.body || '').length > 160" type="button" class="mb-link mt-2 -ml-2.5 text-indigo-700 dark:text-indigo-300" @click="opened[p.id] = !opened[p.id]">{{ opened[p.id] ? 'Close' : p.card ? 'Try it' : 'Read it all' }}</button>
          </li>
        </ul>
        </section>
      </template>

      <template v-if="mine.length" #side>
      <section v-if="mine.length" class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="star" class="w-4 h-4" /></span><h2 class="sd-card-title">Mine</h2><span class="ml-auto text-xs font-semibold text-gray-600 dark:text-gray-300">{{ mine.filter(m => m.status === 'approved').length }} published</span></header>
        <ul class="px-4 divide-y divide-gray-100 dark:divide-gray-700/60">
          <li v-for="m in mine" :key="m.id" class="py-3">
            <div class="flex items-start gap-3">
              <div class="min-w-0 flex-1"><p class="text-sm font-semibold text-[#061a55] dark:text-white break-words">{{ m.title }}</p><p class="text-xs text-gray-600 dark:text-gray-300">{{ m.subject }} · {{ m.kind === 'question' ? 'Question' : 'Explanation' }}</p></div>
              <span class="flex-shrink-0 px-2.5 py-1 rounded-full text-xs font-bold" :class="STATUS[m.status].look">{{ STATUS[m.status].label }}</span>
            </div>
            <p v-if="m.status === 'returned' && m.note" class="mt-2 rounded-xl bg-amber-50 dark:bg-amber-900/20 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100 break-words"><b>Your teacher:</b> {{ m.note }}</p>
            <div class="mt-1.5 flex gap-1">
              <button v-if="m.status !== 'approved'" type="button" class="mb-link text-indigo-700 dark:text-indigo-300" @click="write(m)">Change</button>
              <button type="button" class="mb-link text-red-700 dark:text-red-300" @click="remove(m)">{{ sure === m.id ? 'Tap again to delete' : 'Delete' }}</button>
            </div>
          </li>
        </ul>
      </section>
      </template>
      </ReviseLayout>
    </template>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import ReviseLayout from '@/components/revise/ReviseLayout.vue'
import PracticeItemForm from '@/components/revise/PracticeItemForm.vue'
import QuestionCard from '@/components/revise/QuestionCard.vue'
import type { PracticeItem } from '@/components/revise/practiceItem'
import { useToastStore } from '@/stores/toast'

const STATUS = {
  pending: { label: 'With your teacher', look: 'bg-indigo-50 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200' },
  approved: { label: 'Published', look: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' },
  returned: { label: 'Needs a change', look: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200' }
}
const toast = useToastStore()
const mine = ref<PracticeItem[]>([])
const published = ref<PracticeItem[]>([])
const subjects = ref<{ id: number; name: string }[]>([])
const loading = ref(true)
const failed = ref(false)
const form = ref(false)
const editing = ref<PracticeItem | null>(null)
const opened = reactive<Record<number, boolean>>({})
const sure = ref(0)

const load = async () => {
  failed.value = false
  try {
    const d = (await axios.get('/api/student/made-by-us')).data.data
    mine.value = d.mine
    published.value = d.published
    subjects.value = d.subjects
  } catch { failed.value = true } finally { loading.value = false }
}
const write = (m: PracticeItem | null) => { editing.value = m; form.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const saved = () => { form.value = false; toast.success('Sent to your teacher. You will be told when it is published.'); load() }
const remove = async (m: PracticeItem) => {
  if (sure.value !== m.id) { sure.value = m.id; return }
  sure.value = 0
  try { await axios.delete(`/api/student/made-by-us/${m.id}`); load() } catch (err: any) { toast.error(err.response?.data?.message || 'Could not delete it') }
}
onMounted(load)
</script>

<style scoped>
.mb-link { @apply px-2.5 py-1.5 rounded-lg text-sm font-semibold hover:bg-gray-100 dark:hover:bg-gray-700; }
</style>
