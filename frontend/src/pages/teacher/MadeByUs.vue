<template>
  <!-- Questions and explanations students wrote: approve them, or send them back with a note. A
       teacher's own are published at once. Approved questions feed the Daily 5 and the challenge. -->
  <div class="w-full max-w-4xl">
    <PageHeader title="Made by students" description="Check what students wrote for your subjects. Approved questions go into the Daily 5 and the class challenge." icon="pencil" accent="indigo">
      <template #actions>
        <button v-if="!drafting && subjects.length" type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold border border-indigo-200 dark:border-gray-600 text-indigo-700 dark:text-indigo-200 bg-white dark:bg-gray-800 hover:bg-indigo-50 dark:hover:bg-gray-700" @click="drafting = true"><AppIcon name="bulb" class="w-4 h-4" />Draft from eNotes</button>
        <button v-if="!form && subjects.length" type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="form = true"><AppIcon name="pencil" class="w-4 h-4" />Add my own</button>
      </template>
    </PageHeader>

    <section v-if="form" class="sd-card mb-4">
      <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="pencil" class="w-4 h-4" /></span><h2 class="sd-card-title">Add my own</h2></header>
      <PracticeItemForm url="/api/teacher/made-by-us" :subjects="subjects" :levels="levels" @close="form = false" @saved="saved" />
    </section>

    <DraftQuestions v-if="drafting" @close="drafting = false" @published="refresh" />

    <div class="mb-4 inline-flex p-1 rounded-xl bg-gray-100 dark:bg-gray-800" role="tablist" aria-label="Which ones">
      <button v-for="t in TABS" :key="t.v" type="button" role="tab" :aria-selected="status === t.v" class="px-3 sm:px-4 py-1.5 rounded-lg text-sm font-semibold" :class="status === t.v ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200'" @click="status = t.v">{{ t.l }} ({{ counts[t.v] }})</button>
    </div>

    <Skeleton v-if="loading" variant="list" :count="3" />
    <EmptyState v-else-if="failed" icon="warning" tone="amber" title="This page could not load" message="Check your internet and try again." />
    <EmptyState v-else-if="!items.length" icon="check-circle" :title="status === 'pending' ? 'Nothing waiting' : 'Nothing here yet'" message="Students write from Revise, then Made by us. You can add your own questions too: five per topic gives a class a good Daily 5." />

    <TransitionGroup v-else tag="ul" name="dash-pop" class="space-y-3">
      <li v-for="p in items" :key="p.id" class="sd-card p-4">
        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">{{ p.author }}{{ p.by_teacher ? ' (teacher)' : '' }} · {{ p.class_name }} · {{ p.subject }}</p>
        <p class="mt-1 text-[0.95rem] font-semibold text-[#061a55] dark:text-white whitespace-pre-line break-words">{{ p.title }}</p>
        <ol v-if="p.options?.length" class="mt-2.5 grid gap-1.5 sm:grid-cols-2">
          <li v-for="(o, i) in p.options" :key="i" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm break-words min-w-0" :class="i + 1 === p.correct_option ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-900/20 dark:text-emerald-100 font-semibold' : 'bg-gray-50 text-gray-700 dark:bg-gray-700/40 dark:text-gray-200'"><AppIcon v-if="i + 1 === p.correct_option" name="check" class="w-4 h-4 flex-shrink-0" /><span class="min-w-0">{{ o }}</span></li>
        </ol>
        <p v-if="p.body" class="mt-2.5 text-sm text-gray-700 dark:text-gray-200 whitespace-pre-line break-words">{{ p.body }}</p>
        <p v-if="p.note" class="mt-2.5 text-sm text-gray-600 dark:text-gray-300 break-words"><b>Your note:</b> {{ p.note }}</p>

        <form v-if="returning === p.id" class="mt-3 flex flex-wrap gap-2" @submit.prevent="review(p, 'returned')">
          <input v-model="note" maxlength="300" class="flex-1 min-w-[12rem] px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm text-gray-900 dark:text-white" placeholder="What should they change?" aria-label="What should they change?">
          <button type="submit" :disabled="!note.trim() || busy" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 disabled:opacity-50">Send back</button>
          <button type="button" class="px-3 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300" @click="returning = 0">Cancel</button>
        </form>
        <div v-else class="mt-3 flex flex-wrap items-center gap-2">
          <template v-if="p.status === 'pending'">
            <button type="button" :disabled="busy" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" @click="review(p, 'approved')">Approve</button>
            <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100" @click="returning = p.id; note = ''">Send back</button>
          </template>
          <button type="button" class="ml-auto px-3 py-2 rounded-lg text-sm font-semibold text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/20" @click="remove(p)">{{ sure === p.id ? 'Tap again to delete' : 'Delete' }}</button>
        </div>
      </li>
    </TransitionGroup>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import PracticeItemForm from '@/components/revise/PracticeItemForm.vue'
import DraftQuestions from '@/components/revise/DraftQuestions.vue'
import type { PracticeItem } from '@/components/revise/practiceItem'
import { useToastStore } from '@/stores/toast'

const TABS = [{ v: 'pending', l: 'To check' }, { v: 'approved', l: 'Published' }, { v: 'returned', l: 'Sent back' }] as const
const toast = useToastStore()
const status = ref<'pending' | 'approved' | 'returned'>('pending')
const items = ref<PracticeItem[]>([])
const counts = ref<Record<string, number>>({ pending: 0, approved: 0, returned: 0 })
const subjects = ref<{ id: number; name: string }[]>([])
const levels = ref<string[]>([])
const loading = ref(true)
const failed = ref(false)
const form = ref(false)
const drafting = ref(useRoute().query.draft === '1')
const returning = ref(0)
const note = ref('')
const busy = ref(false)
const sure = ref(0)

const load = async () => {
  failed.value = false
  const want = status.value
  try {
    const d = (await axios.get('/api/teacher/made-by-us', { params: { status: want } })).data.data
    if (want !== status.value) return
    items.value = d.items
    counts.value = d.counts
    subjects.value = d.subjects
    levels.value = d.levels
  } catch { failed.value = true } finally { loading.value = false }
}
const act = async (fn: () => Promise<unknown>, said: string) => {
  busy.value = true
  try { await fn(); toast.success(said); returning.value = 0; await load() } catch (err: any) { toast.error(err.response?.data?.message || 'Could not save that. Try again.') } finally { busy.value = false }
}
const refresh = () => { void load() }
const review = (p: PracticeItem, to: 'approved' | 'returned') => act(() => axios.put(`/api/teacher/made-by-us/${p.id}/review`, { status: to, note: to === 'returned' ? note.value : '' }), to === 'approved' ? `Published. ${p.author} has been told.` : `Sent back to ${p.author}`)
const remove = (p: PracticeItem) => {
  if (sure.value !== p.id) { sure.value = p.id; return }
  sure.value = 0
  act(() => axios.delete(`/api/teacher/made-by-us/${p.id}`), 'Deleted')
}
const saved = () => { form.value = false; toast.success('Published for the class'); status.value === 'approved' ? load() : (status.value = 'approved') }
watch(status, () => { loading.value = true; load() })
onMounted(load)
</script>
