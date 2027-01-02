<template>
  <!-- The mistakes book: every question the student got wrong, with the teacher's words, until they
       have fixed it - by getting it right twice, or (written work) by saying they understand it now -->
  <div class="w-full">
    <PageHeader title="Mistakes book" description="Every question you missed, kept in one place until you have fixed it." icon="book" accent="indigo">
      <template v-if="canPractise" #actions>
        <RouterLink to="/student/revision?from=mistakes" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700"><AppIcon name="play" class="w-4 h-4" />Practise {{ canPractise }}</RouterLink>
      </template>
    </PageHeader>

    <Skeleton v-if="loading" variant="list" :count="4" />
    <EmptyState v-else-if="failed" icon="warning" tone="amber" title="Your mistakes book could not load" message="Check your internet and try again.">
      <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="load">Try again</button>
    </EmptyState>
    <ReviseLayout v-else-if="!all.length"><EmptyState icon="book" title="Nothing here yet" message="When marked work comes back or you do a past paper, the questions you missed are kept here so you can fix them before the exam."><RouterLink to="/student/revision" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700">Do today's Daily 5</RouterLink></EmptyState></ReviseLayout>

    <template v-else>
      <StatStrip class="mb-3" :items="stats" />
      <div class="mb-4 h-2 rounded-full bg-blue-100 dark:bg-gray-700 overflow-hidden" role="progressbar" aria-label="Mistakes fixed" :aria-valuenow="fixedCount" :aria-valuemax="all.length"><span class="block h-full rounded-full bg-emerald-500 transition-[width] duration-500" :style="{ width: `${(fixedCount / all.length) * 100}%` }"></span></div>

      <ReviseLayout>
      <div class="flex flex-wrap items-center gap-2">
        <button v-for="s in ['', ...subjects]" :key="s" type="button" class="px-3 py-1.5 rounded-full text-sm font-semibold border" :aria-pressed="subject === s" :class="subject === s ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:border-indigo-300'" @click="subject = s">{{ s || 'All subjects' }}</button>
        <label class="ml-auto inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input v-model="showFixed" type="checkbox" class="w-4 h-4 rounded text-indigo-600">Show fixed</label>
      </div>

      <p v-if="!shown.length" class="sd-card p-6 text-center text-[0.95rem] text-gray-600 dark:text-gray-300">Nothing left to fix here.</p>
      <TransitionGroup v-else tag="ul" name="dash-pop" class="grid gap-3 xl:grid-cols-2">
        <li v-for="m in shown.slice(0, limit)" :key="m.key" class="sd-card" :class="open[m.key] ? 'xl:col-span-2' : ''">
          <div class="p-4">
            <div class="flex items-start gap-3">
              <div class="min-w-0 flex-1">
                <p class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><span class="px-2.5 py-1 rounded-full font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">{{ m.subject }}</span>{{ m.from }}</p>
                <div class="mk-text mt-2 text-[0.95rem] font-semibold text-[#061a55] dark:text-white break-words" :class="open[m.key] ? '' : 'line-clamp-3'" v-html="safeHtml(m.text)"></div>
              </div>
              <span v-if="m.fixed" class="flex-shrink-0 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">Fixed</span>
              <span v-else-if="m.marks" class="flex-shrink-0 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200 tabular-nums">{{ m.mark }} / {{ m.marks }}</span>
            </div>
            <div v-if="m.answer && open[m.key]" class="mt-3 text-sm text-gray-700 dark:text-gray-200"><b>You wrote:</b> <span class="whitespace-pre-line break-words">{{ m.answer }}</span></div>
            <p v-if="m.model && open[m.key]" class="mt-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line break-words"><b>The guide:</b> {{ m.model }}</p>
            <p v-if="m.feedback" class="mt-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 px-3.5 py-2.5 text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line break-words"><b>Your teacher:</b> {{ m.feedback }}</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
              <button v-if="m.text.length > 180 || m.answer || m.model" type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/20" :aria-expanded="!!open[m.key]" @click="open[m.key] = !open[m.key]">{{ open[m.key] ? 'Show less' : 'Show all' }}</button>
              <RouterLink v-if="m.result" :to="m.result" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/20">See my work</RouterLink>
              <span v-if="m.practise" class="ml-auto text-xs text-gray-600 dark:text-gray-300">{{ m.fixed ? '' : 'Comes back in your practice' }}</span>
              <button v-else type="button" :disabled="busy === m.key" class="ml-auto px-3.5 py-1.5 rounded-lg text-sm font-semibold border disabled:opacity-50" :class="m.fixed ? 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200' : 'border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-900/20'" @click="setFixed(m)">{{ m.fixed ? 'Put it back' : 'I understand it now' }}</button>
            </div>
          </div>
        </li>
      </TransitionGroup>
      <button v-if="shown.length > limit" type="button" class="dash-more" @click="limit += 20">Show {{ Math.min(20, shown.length - limit) }} more</button>
      </ReviseLayout>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import ReviseLayout from '@/components/revise/ReviseLayout.vue'
import StatStrip from '@/components/ui/StatStrip.vue'
import { safeHtml } from '@/utils/safeHtml'
import { useToastStore } from '@/stores/toast'

interface Mistake { key: string; practise: boolean; text: string; subject: string; from: string; mark: number | null; marks: number | null; answer: string | null; feedback: string | null; model?: string | null; result: string | null; fixed: boolean }

const toast = useToastStore()
const all = ref<Mistake[]>([])
const loading = ref(true)
const failed = ref(false)
const subject = ref('')
const showFixed = ref(false)
const open = reactive<Record<string, boolean>>({})
const busy = ref('')
const limit = ref(20)

const subjects = computed(() => [...new Set(all.value.map(m => m.subject))].sort())
const fixedCount = computed(() => all.value.filter(m => m.fixed).length)
const canPractise = computed(() => all.value.filter(m => m.practise && !m.fixed).length)
const stats = computed(() => [
  { label: 'To fix', value: all.value.length - fixedCount.value, hint: all.value.length > fixedCount.value ? 'Still waiting for you' : 'All fixed. Well done!', tone: 'amber' as const },
  { label: 'Fixed', value: fixedCount.value, hint: `of ${all.value.length} in your book`, tone: 'emerald' as const },
  { label: 'To practise', value: canPractise.value, hint: 'Questions you can try again now' }
])
const shown = computed(() => all.value.filter(m => (!subject.value || m.subject === subject.value) && (showFixed.value || !m.fixed)))

const load = async () => {
  loading.value = true
  failed.value = false
  try { all.value = (await axios.get('/api/student/mistakes')).data.data.mistakes } catch { failed.value = true } finally { loading.value = false }
}
const setFixed = async (m: Mistake) => {
  busy.value = m.key
  try {
    const res = await axios.post('/api/student/mistakes/fixed', { key: m.key, fixed: !m.fixed })
    m.fixed = res.data.data.fixed
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not save that. Try again.')
  } finally { busy.value = '' }
}
onMounted(load)
</script>

<style scoped>
.mk-text :deep(p) { margin: 0; }
.mk-text :deep(img) { max-width: 100%; max-height: 14rem; }
</style>
