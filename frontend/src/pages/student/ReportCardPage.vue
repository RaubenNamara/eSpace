<template>
  <!-- The learner's own reports, term by term: only the ones the school has released to them
       (the report card, LOA, AOI, EOC and yearly report - ReportRelease). -->
  <div class="w-full max-w-5xl mx-auto">
    <PageHeader title="My reports" description="The reports your school has released to you: your report card and your LOA, AOI, EOC and yearly reports." icon="document" accent="indigo" class="print:hidden">
      <template #actions>
        <select v-if="terms.length" v-model.number="termId" class="py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" aria-label="Term">
          <option v-for="t in terms" :key="t.id" :value="t.id">{{ t.name }}{{ t.academic_year ? ` · ${t.academic_year}` : '' }}{{ t.is_current ? ' (current)' : '' }}</option>
        </select>
        <button type="button" class="px-3 py-2 rounded-xl border border-indigo-300 dark:border-indigo-700 bg-white dark:bg-gray-800 text-sm font-semibold text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 disabled:opacity-50" :disabled="!report" @click="viewing = true">View as PDF</button>
        <button type="button" class="btn-primary" :disabled="!report || downloading" @click="download">{{ downloading ? 'Preparing…' : 'Download PDF' }}</button>
      </template>
    </PageHeader>

    <div v-if="closed" class="rounded-2xl border border-dashed border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 p-10 text-center">
      <p class="font-semibold text-gray-900 dark:text-white">No reports have been released to you yet</p>
      <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Your school will let you know when they are ready.</p>
    </div>
    <template v-else>
      <!-- the reports open in this term -->
      <div v-if="types.length > 1" class="mb-4 inline-flex flex-wrap rounded-xl bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 p-1 print:hidden" role="tablist">
        <button v-for="t in types" :key="t" type="button" role="tab" :aria-selected="type === t" class="px-4 py-1.5 rounded-lg text-sm font-bold transition" :class="type === t ? 'bg-indigo-800 text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40'" @click="type = t">{{ TYPE_LABEL[t] }}</button>
      </div>
      <div v-if="loading" class="h-[32rem] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 animate-pulse"></div>
      <p v-else-if="error" class="rounded-xl bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 text-sm p-4">{{ error }}</p>
      <template v-else-if="report">
        <ReportCard v-if="type === 'card'" ref="cardRef" :report="(report as any)" />
        <CompetencyDetailReport v-else-if="type === 'LOA' || type === 'AOI' || type === 'EOC'" ref="cardRef" :report="(report as any)" />
        <MarksReport v-else ref="cardRef" :report="(report as any)" />
      </template>
    </template>

    <!-- the same view the school has: the report as its A4 PDF pages, with page view, download and print -->
    <ReportViewer v-if="viewing && report" start-in-pdf :title="viewerTitle" :filename="viewerFilename" :version="`${termId}:${type}`" @close="viewing = false">
      <ReportCard v-if="type === 'card'" :report="(report as any)" />
      <CompetencyDetailReport v-else-if="type === 'LOA' || type === 'AOI' || type === 'EOC'" :report="(report as any)" />
      <MarksReport v-else :report="(report as any)" />
    </ReportViewer>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useRoute } from 'vue-router'
import PageHeader from '@/components/ui/PageHeader.vue'
import ReportCard from '@/components/reportcard/ReportCard.vue'
import CompetencyDetailReport from '@/components/reportcard/CompetencyDetailReport.vue'
import MarksReport from '@/components/reportcard/MarksReport.vue'
import ReportViewer from '@/components/reportcard/ReportViewer.vue'
import { downloadElementAsPdf, sanitizeFilename } from '@/utils/reportCardPdf'
import { REPORT_TYPE_LABEL as TYPE_LABEL, type ReportType } from '@/utils/reportReleases'

interface TermOpen { id: number; name: string; academic_year: string | null; is_current: boolean; types: ReportType[] }

const route = useRoute()
const terms = ref<TermOpen[]>([])
const termId = ref(0)
const type = ref<ReportType>('card')
const report = ref<any>(null)
const loading = ref(true)
const closed = ref(false)
const error = ref('')
const downloading = ref(false)
const cardRef = ref<{ rootEl?: HTMLElement | null } | null>(null)
const viewing = ref(false)
const viewerTitle = computed(() => {
  const r = report.value
  const term = terms.value.find(t => t.id === termId.value)
  return r ? `${r.student.first_name} ${r.student.last_name} · ${TYPE_LABEL[type.value]}${type.value === 'yearly' ? ` ${term?.academic_year || ''}` : ` · ${term?.name || ''}`}` : ''
})
const viewerFilename = computed(() => {
  const r = report.value
  const term = terms.value.find(t => t.id === termId.value)
  const period = type.value === 'yearly' ? `${term?.academic_year || 'Year'}_Yearly` : `${term?.name || 'Term'}_${type.value === 'card' ? 'ReportCard' : `${type.value}_Report`}`
  return r ? `${sanitizeFilename(`${r.student.first_name}_${r.student.last_name}_${period}`)}.pdf` : 'Report.pdf'
})

const types = computed(() => terms.value.find(t => t.id === termId.value)?.types ?? [])

const load = async () => {
  if (!termId.value || !types.value.includes(type.value)) return
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get(`/api/student/report-cards/${termId.value}`, { params: { type: type.value } })
    report.value = res.data.data
  } catch (err: any) {
    report.value = null
    error.value = err.response?.data?.message || 'Could not open the report'
  } finally {
    loading.value = false
  }
}

const download = async () => {
  const el = (cardRef.value as any)?.rootEl as HTMLElement | undefined
  if (!el || !report.value) return
  downloading.value = true
  try {
    const r = report.value
    const term = terms.value.find(t => t.id === termId.value)
    const period = type.value === 'yearly' ? `${term?.academic_year || 'Year'}_Yearly` : `${term?.name || 'Term'}_${type.value === 'card' ? 'ReportCard' : `${type.value}_Report`}`
    await downloadElementAsPdf(el, `${sanitizeFilename(`${r.student.first_name}_${r.student.last_name}_${period}`)}.pdf`)
  } finally {
    downloading.value = false
  }
}

// a new term keeps the same kind of report when it is open there, else the first one open
watch(termId, () => {
  if (!types.value.includes(type.value)) type.value = types.value[0] ?? 'card'
  load()
})
watch(type, () => load())

onMounted(async () => {
  try {
    const res = await axios.get('/api/student/report-cards')
    terms.value = res.data.data.terms
    // ?term= and ?type= from the "your report is ready" notice open that report
    const askedTerm = Number(route.query.term) || 0
    const askedType = String(route.query.type || '') as ReportType
    const t = terms.value.find(x => x.id === askedTerm) ?? terms.value.find(x => x.is_current) ?? terms.value[0]
    if (!t) { closed.value = true; loading.value = false; return }
    type.value = t.types.includes(askedType) ? askedType : t.types[0]
    termId.value = t.id // the watcher loads it
  } catch (err: any) {
    loading.value = false
    if (err.response?.status === 403) closed.value = true
    else error.value = err.response?.data?.message || 'Could not open your reports'
  }
})
</script>
