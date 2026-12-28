<template>
  <div class="w-full">
    <PageHeader title="Data checks" description="Things to put right before releasing reports, when setting up a term, and in accounts." icon="check-circle" accent="indigo">
      <button type="button" class="px-4 py-2 rounded-lg text-sm font-semibold border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 disabled:opacity-50" :disabled="loading" @click="load">
        {{ loading ? 'Checking...' : 'Check again' }}
      </button>
    </PageHeader>

    <div v-if="loading && !checks.length" class="p-12 text-center">
      <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-indigo-600 border-t-transparent"></div>
    </div>
    <p v-else-if="failed" class="text-sm text-rose-700 dark:text-rose-300">The checks could not be run. Try again in a moment.</p>

    <template v-else>
      <p class="mb-5 text-sm text-gray-600 dark:text-gray-400">
        <b class="text-gray-900 dark:text-white">{{ needingAttention }}</b> of {{ checks.length }} checks found something.
        <span v-if="checkedAt"> Checked at {{ new Date(checkedAt).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) }}.</span>
      </p>

      <section v-for="g in groups" :key="g.key" class="mb-8">
        <h2 class="text-base font-semibold text-gray-900 dark:text-white mb-3">{{ g.title }}</h2>
        <div class="space-y-3">
          <article
            v-for="c in checks.filter(c => c.group === g.key)"
            :key="c.key"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm"
          >
            <button type="button" class="w-full flex items-start gap-3 p-4 text-left" :aria-expanded="open === c.key" :disabled="!c.count" @click="open = open === c.key ? null : c.key">
              <span
                class="mt-0.5 flex-shrink-0 min-w-[2.25rem] px-2 py-0.5 rounded-full text-xs font-bold text-center"
                :class="c.error ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' : c.count ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'"
              >{{ c.error ? '!' : c.count ? c.count.toLocaleString() : 'OK' }}</span>
              <span class="flex-1 min-w-0">
                <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ c.title }}</span>
                <span class="block text-sm text-gray-600 dark:text-gray-400">{{ c.error ? 'This check could not run.' : c.why }}</span>
              </span>
              <span v-if="c.count" class="text-xs font-semibold text-indigo-700 dark:text-indigo-300 whitespace-nowrap">{{ open === c.key ? 'Hide' : 'Show' }}</span>
            </button>
            <div v-if="open === c.key && c.count" class="px-4 pb-4">
              <p class="mb-2 text-sm text-gray-700 dark:text-gray-300"><b>To fix:</b> {{ c.fix }}</p>
              <div class="overflow-x-auto max-h-96 overflow-y-auto border border-gray-100 dark:border-gray-700 rounded-lg">
                <table class="min-w-full text-sm">
                  <thead class="bg-gray-50 dark:bg-gray-950 sticky top-0">
                    <tr>
                      <th v-for="(label, k) in c.columns" :key="k" class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 whitespace-nowrap">{{ label }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="(row, i) in c.rows" :key="i">
                      <td v-for="(_, k) in c.columns" :key="k" class="px-3 py-2 text-gray-800 dark:text-gray-200">{{ row[k] ?? '' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p v-if="c.count > c.rows.length" class="mt-2 text-xs text-gray-500 dark:text-gray-400">Showing the first {{ c.rows.length }} of {{ c.count.toLocaleString() }}.</p>
            </div>
          </article>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { apiService } from '@/services/api'

interface Check {
  key: string
  group: string
  title: string
  why: string
  fix: string
  count: number
  columns: Record<string, string>
  rows: Record<string, string | number | null>[]
  error?: boolean
}

const groups = [
  { key: 'reports', title: 'Before releasing reports' },
  { key: 'term', title: 'Term setup' },
  { key: 'accounts', title: 'Accounts' },
  { key: 'fairness', title: 'Exam fairness' }
]

const checks = ref<Check[]>([])
const checkedAt = ref<string | null>(null)
const loading = ref(false)
const failed = ref(false)
const open = ref<string | null>(null)
const needingAttention = computed(() => checks.value.filter(c => c.count > 0 || c.error).length)

const load = async () => {
  loading.value = true
  failed.value = false
  try {
    const res = await apiService.get('/admin/checks')
    checks.value = res.data.data.checks || []
    checkedAt.value = res.data.data.checked_at || null
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>
