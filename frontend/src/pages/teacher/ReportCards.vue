<template>
  <!-- Report cards of the learners in a teacher's departments (and their own class), or, at
       /hod/report-cards, of an HOD's department - only when the school has opened report cards to
       them. The class teacher writes the class teacher's comment here; HODs only read. -->
  <div class="w-full">
    <PageHeader title="Reports" description="The reports the school has released to you for learners in your department, term by term." icon="document" accent="indigo">
      <template #actions>
        <select v-if="terms.length" v-model.number="termId" class="py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" aria-label="Term">
          <option v-for="t in terms" :key="t.id" :value="t.id">{{ t.name }}{{ t.academic_year ? ` · ${t.academic_year}` : '' }}{{ Number(t.is_current) ? ' (current)' : '' }}</option>
        </select>
      </template>
    </PageHeader>

    <div v-if="closed" class="rounded-2xl border border-dashed border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 p-10 text-center">
      <p class="font-semibold text-gray-900 dark:text-white">No reports have been released to {{ role === 'hod' ? 'HODs' : 'teachers' }} yet</p>
      <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">The school's admin releases them from Reports.</p>
    </div>

    <template v-else>
      <div class="flex flex-wrap items-center gap-2 mb-3">
        <select v-model="classFilter" class="py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" aria-label="Class">
          <option value="">All classes ({{ learners.length }})</option>
          <option v-for="c in classes" :key="c.label" :value="c.label">{{ c.label }}{{ c.mine ? ' · my class' : '' }} ({{ c.count }})</option>
        </select>
        <input v-model="search" type="text" placeholder="Search a learner…" class="flex-1 min-w-[12rem] py-2 px-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
      </div>

      <div v-if="loading" class="space-y-2"><div v-for="i in 6" :key="i" class="h-12 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 animate-pulse"></div></div>
      <p v-else-if="error" class="rounded-xl bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 text-sm p-4">{{ error }}</p>
      <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700/60 overflow-hidden">
        <div v-for="l in shown" :key="l.id" class="w-full flex flex-wrap items-center gap-3 px-4 py-2.5">
          <span class="flex-1 min-w-0 basis-48">
            <span class="block text-sm font-semibold text-gray-900 dark:text-white truncate">{{ l.name }}</span>
            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ l.admission_number }} · {{ l.class_label }}<template v-if="l.types.includes('card')"> · {{ l.made ? 'card finalised' : 'card provisional' }}</template></span>
          </span>
          <span class="flex flex-wrap gap-1.5">
            <button v-for="t in l.types" :key="t" type="button" class="px-2.5 py-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-xs font-semibold text-gray-800 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50" :disabled="!!opening" @click="open(l.id, t)">{{ opening === `${l.id}:${t}` ? '…' : TYPE_LABEL[t] }}</button>
          </span>
        </div>
        <p v-if="!shown.length" class="px-4 py-10 text-center text-sm text-gray-500">{{ learners.length ? 'No learner matches.' : 'Nothing has been released to you for this term.' }}</p>
      </div>
    </template>

    <!-- The report, as the school sees it: its A4 PDF pages, with page view (where the class teacher
         types their comment), download and print -->
    <ReportViewer v-if="active" :title="viewerTitle" :filename="viewerFilename" :version="`${active.student?.id}:${termId}:${activeType}`" @close="active = null">
      <ReportCard v-if="activeType === 'card'" :report="active" :editable-class-teacher-comment="role === 'teacher' && !!active.can_comment" @save-class-teacher-comment="saveComment" />
      <CompetencyDetailReport v-else-if="activeType === 'LOA' || activeType === 'AOI' || activeType === 'EOC'" :report="active" />
      <MarksReport v-else :report="active" />
    </ReportViewer>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import ReportCard from '@/components/reportcard/ReportCard.vue'
import CompetencyDetailReport from '@/components/reportcard/CompetencyDetailReport.vue'
import MarksReport from '@/components/reportcard/MarksReport.vue'
import ReportViewer from '@/components/reportcard/ReportViewer.vue'
import { REPORT_TYPE_LABEL as TYPE_LABEL, type ReportType } from '@/utils/reportReleases'
import { sanitizeFilename } from '@/utils/reportCardPdf'
import { useToastStore } from '@/stores/toast'
import { useRoute } from 'vue-router'

interface Learner { id: number; name: string; admission_number: string; class_label: string; my_class: boolean; made: boolean; types: ReportType[] }

const toast = useToastStore()
// one page for both: /teacher/report-cards and /hod/report-cards
const role = useRoute().path.startsWith('/hod') ? 'hod' : 'teacher'
const terms = ref<{ id: number; name: string; academic_year: string | null; is_current: number | boolean }[]>([])
const termId = ref(0)
const learners = ref<Learner[]>([])
const loading = ref(true)
const closed = ref(false)
const error = ref('')
const classFilter = ref('')
const search = ref('')
const active = ref<any>(null)
const activeType = ref<ReportType>('card')
const opening = ref('')

const classes = computed(() => {
  const by = new Map<string, { label: string; mine: boolean; count: number }>()
  for (const l of learners.value) {
    const c = by.get(l.class_label) ?? { label: l.class_label, mine: l.my_class, count: 0 }
    c.count++
    by.set(l.class_label, c)
  }
  return [...by.values()].sort((a, b) => Number(b.mine) - Number(a.mine) || a.label.localeCompare(b.label, undefined, { numeric: true }))
})
const shown = computed(() => {
  const q = search.value.trim().toLowerCase()
  return learners.value.filter(l => (!classFilter.value || l.class_label === classFilter.value)
    && (!q || `${l.name} ${l.admission_number}`.toLowerCase().includes(q)))
})

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get(`/api/${role}/report-cards/learners`, { params: termId.value ? { term_id: termId.value } : {} })
    const d = res.data.data
    terms.value = d.terms
    learners.value = d.learners
    if (termId.value !== d.term_id) termId.value = d.term_id
  } catch (err: any) {
    if (err.response?.status === 403) closed.value = true
    else error.value = err.response?.data?.message || 'Could not load your learners'
  } finally {
    loading.value = false
  }
}

const open = async (studentId: number, type: ReportType) => {
  opening.value = `${studentId}:${type}`
  try {
    const res = await axios.get(`/api/${role}/report-cards/${studentId}/${termId.value}`, { params: { type } })
    activeType.value = type
    active.value = res.data.data
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not open the report')
  } finally {
    opening.value = ''
  }
}

const saveComment = async (comment: string) => {
  if (!active.value) return
  try {
    await axios.put(`/api/teacher/report-cards/${active.value.student.id}/${termId.value}/class-teacher-comment`, { comment })
    active.value.class_teacher_comment = comment
    toast.success('Comment saved')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not save the comment')
  }
}

const viewerTitle = computed(() => {
  const r = active.value
  if (!r) return ''
  const term = terms.value.find(t => t.id === termId.value)
  return `${r.student.first_name} ${r.student.last_name} · ${TYPE_LABEL[activeType.value]}${activeType.value === 'yearly' ? ` ${term?.academic_year || ''}` : ` · ${term?.name || ''}`}`
})
const viewerFilename = computed(() => {
  const r = active.value
  if (!r) return 'Report.pdf'
  const term = terms.value.find(t => t.id === termId.value)
  const what = activeType.value === 'card' ? 'ReportCard' : activeType.value === 'yearly' ? 'Yearly_Report' : `${activeType.value}_Report`
  return `${sanitizeFilename(`${r.student.first_name}_${r.student.last_name}_${activeType.value === 'yearly' ? term?.academic_year || '' : term?.name || ''}`)}_${what}.pdf`
})

const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') active.value = null }
watch(termId, (id, old) => { if (old && id !== old) load() })
onMounted(() => { window.addEventListener('keydown', onKey); load() })
onUnmounted(() => window.removeEventListener('keydown', onKey))
</script>
