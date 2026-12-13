<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 py-6">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
      <div>
      <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Simulations</h1>
      <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">Every teacher's Simulation Studio work, in all departments and subjects, and the ready-made templates teachers start from. Open one to try it.</p>
      </div>
      <button type="button" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-blue-600 text-white font-bold text-sm hover:bg-blue-700 shadow-sm" @click="openCreate()">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
        Create New
      </button>
    </div>

    <div class="flex gap-1 border-b border-gray-200 dark:border-gray-700 mb-4" role="tablist">
      <button
        v-for="t in [{ key: 'all', label: 'All', n: loading ? null : sims.length + shownTemplates.length }, { key: 'teachers', label: `Teachers' simulations`, n: loading ? null : sims.length }, { key: 'templates', label: 'Templates', n: shownTemplates.length }]"
        :key="t.key"
        type="button"
        role="tab"
        :aria-selected="tab === t.key"
        class="px-3.5 py-2 text-sm font-semibold border-b-2 -mb-px"
        :class="tab === t.key ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'"
        @click="tab = t.key as 'all' | 'teachers' | 'templates'"
      >{{ t.label }}<span v-if="t.n !== null" class="ml-1.5 text-xs font-medium text-gray-400">{{ t.n }}</span></button>
    </div>

    <div v-if="tab !== 'templates'">
      <h2 v-if="tab === 'all'" class="text-lg font-bold text-gray-900 dark:text-white mb-2">Teachers' simulations</h2>

    <div class="flex flex-wrap gap-2 mb-4">
      <input v-model="search" type="search" placeholder="Search by name or teacher..." class="flex-1 min-w-[200px] max-w-sm px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" @keyup.enter="load" @search="load" />
      <select v-model.number="departmentId" class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" aria-label="Department" @change="subjectId = 0; load()">
        <option :value="0">All departments</option>
        <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
      </select>
      <select v-model.number="subjectId" class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" aria-label="Subject" @change="load">
        <option :value="0">All subjects</option>
        <option v-for="s in subjectChoices" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
      <select v-model="status" class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" aria-label="Status" @change="load">
        <option value="">Published and drafts</option>
        <option value="published">Published</option>
        <option value="draft">Drafts</option>
      </select>
    </div>

    <p v-if="!loading && !error" class="text-sm text-gray-500 dark:text-gray-400 mb-3">{{ sims.length }} simulation{{ sims.length === 1 ? '' : 's' }}</p>
    <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400 py-8 text-center">Loading...</p>
    <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400 py-8 text-center">{{ error }}</p>
    <p v-else-if="!sims.length" class="text-center py-12 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">No simulations found.</p>
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
      <button
        v-for="s in sims"
        :key="s.id"
        type="button"
        class="group relative text-left rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden flex flex-col hover:border-blue-400"
        @click="s.is_mine ? router.push(`/admin/simulations/${s.id}`) : open(s.id)"
      >
        <span
          role="button"
          tabindex="0"
          class="absolute top-2 right-2 z-10 inline-flex items-center justify-center w-8 h-8 rounded-lg bg-white/95 dark:bg-gray-800/95 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-900 shadow-sm hover:bg-red-600 hover:text-white hover:border-red-600"
          :title="`Delete ${s.title}`"
          :aria-label="`Delete ${s.title}`"
          @click.stop="removeSim(s)"
          @keydown.enter.stop.prevent="removeSim(s)"
        >
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18" /><path d="M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2" /><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6" /><path d="M10 11v6M14 11v6" /></svg>
        </span>
        <div class="aspect-[16/9] bg-gray-100 dark:bg-gray-900 w-full">
          <img v-if="s.thumbnail" :src="s.thumbnail" alt="" class="w-full h-full object-cover" loading="lazy" />
        </div>
        <div class="p-3">
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ s.subject_name || s.department_name || 'No subject' }}</span>
            <span v-if="s.status === 'published'" class="text-[11px] px-1.5 py-0.5 rounded bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300">v{{ s.version_number }}</span>
            <span v-else class="text-[11px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Draft</span>
            <span v-if="s.by_school" class="text-[11px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300">School</span>
          </div>
          <div class="font-bold text-gray-900 dark:text-white mt-0.5">{{ s.title }}</div>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            {{ s.owner_name }}<template v-if="s.department_name"> · {{ s.department_name }}</template>
            <template v-if="s.placements"> · on {{ s.placements }} page{{ s.placements === 1 ? '' : 's' }}</template>
            · {{ timeAgo(s.updated_at) }}
          </p>
          <span role="button" tabindex="0" class="mt-2 inline-flex items-center gap-1 px-2.5 py-1 text-xs font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20" title="Play it the way a student does on an eNote page" @click.stop="playSim(s.id)" @keydown.enter.stop.prevent="playSim(s.id)">
            <svg viewBox="0 0 20 20" width="11" height="11" aria-hidden="true"><path d="M6 4l10 6-10 6z" fill="currentColor" /></svg>{{ playLoading === s.id ? 'Opening...' : 'Play as student' }}
          </span>
        </div>
      </button>
    </div>

    </div>

    <!-- the built-in templates (in the code, the same for every school) -->
    <div v-if="tab !== 'teachers'" :class="tab === 'all' ? 'mt-10' : ''">
      <h2 v-if="tab === 'all'" class="text-lg font-bold text-gray-900 dark:text-white mb-1">Templates <span class="text-sm font-medium text-gray-400">{{ shownTemplates.length }}</span></h2>
      <p v-if="tab === 'all'" class="text-sm text-gray-600 dark:text-gray-400 mb-3">Ready-made simulations teachers copy and change. Click one to try it.<template v-if="templateKeys"> Showing only those for {{ filterLabel }}.</template></p>
      <p v-if="templateKeys && !shownTemplates.length" class="text-center py-10 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-400 text-sm">There are no ready-made templates for {{ filterLabel }} yet. Use Create New to build one.</p>
      <div v-if="templateSubjects.length > 2" class="flex flex-wrap gap-2 mb-4">
        <button
          v-for="s in templateSubjects"
          :key="s.key"
          type="button"
          class="px-3 py-1.5 rounded-full text-sm font-semibold border"
          :class="templateSubject === s.key ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:border-blue-400'"
          @click="templateSubject = s.key"
        >{{ s.label }}</button>
      </div>
      <div v-for="grp in groupTemplates(templateList)" :key="grp.key" :class="grp.key ? 'mt-6' : ''">
      <h3 v-if="grp.key" class="text-base font-bold text-gray-900 dark:text-white mb-3">{{ subjectLabel(grp.subject) }}: {{ grp.topic }} <span class="text-sm font-medium text-gray-400">{{ grp.items.length }}</span></h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <button
          v-for="t in grp.items"
          :key="t.key"
          type="button"
          class="text-left rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden flex flex-col hover:border-blue-400"
          @click="openTemplate(t)"
        >
          <div class="aspect-[16/9] bg-gray-100 dark:bg-gray-900 w-full"><img :src="templateThumb(t.key, t.build)" alt="" class="w-full h-full object-cover" loading="lazy" /></div>
          <div class="p-3">
            <div class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ subjectLabel(t.subject) }}<template v-if="t.topic"> · {{ t.topic }}</template> · template</div>
            <div class="font-bold text-gray-900 dark:text-white">{{ t.title }}</div>
            <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">{{ t.description }}</p>
            <span class="mt-2 inline-block px-3 py-1 text-xs font-bold rounded-lg bg-blue-600 text-white" @click.stop="useTemplate(t)">Use template</span>
          </div>
        </button>
      </div>
      </div>
    </div>


    <!-- a template, running -->
    <div v-if="templateView" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/60 p-4" @click.self="templateView = null">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-5xl p-4 flex flex-col gap-3">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ subjectLabel(templateView.t.subject) }}<template v-if="templateView.t.topic"> · {{ templateView.t.topic }}</template> template</div>
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ templateView.t.title }}</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ templateView.t.description }}</p>
          </div>
          <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="templateView = null">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </div>
        <div class="flex justify-end -mt-1">
          <button type="button" class="mr-2 px-3 py-2 text-sm font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20" @click="playing = { doc: templateView.t.build(), title: templateView.t.title, subject: subjectLabel(templateView.t.subject), note: 'A template. Use it to make a school copy, then publish it and put it on an eNote page for students.' }">Play as student</button>
          <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="creating" @click="useTemplate(templateView.t)">Use this template</button>
        </div>
        <div class="h-[min(62vh,560px)]"><SimPlayer :key="templateView.t.key" :doc="templateView.doc" :title="templateView.t.title" :show-title="false" always-run /></div>
      </div>
    </div>

    <!-- Create New -->
    <div v-if="createOpen" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="createOpen = false">
      <form class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-md p-5 space-y-3" @submit.prevent="create">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ createTemplate ? `New from "${createTemplate.title}"` : 'New simulation' }}</h2>
        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Name
          <input v-model="createForm.title" required maxlength="160" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" />
        </label>
        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Subject (its department's teachers get it)
          <select v-model.number="createForm.subject_id" required class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
            <option v-for="s in studioSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
          </select>
        </label>
        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">What students do with it (optional)
          <textarea v-model="createForm.description" rows="2" maxlength="1000" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white"></textarea>
        </label>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="createOpen = false">Cancel</button>
          <button type="submit" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="creating || !createForm.title.trim() || !createForm.subject_id">{{ creating ? 'Creating...' : 'Create and open the Studio' }}</button>
        </div>
      </form>
    </div>

    <div v-if="detail" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/60 p-4" @click.self="detail = null">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-5xl max-h-[92vh] flex flex-col">
        <div class="flex items-start justify-between gap-3 px-5 py-3 border-b border-gray-200 dark:border-gray-700">
          <div class="min-w-0">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white truncate">{{ detail.simulation.title }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              By {{ detail.simulation.owner_name }} · {{ [detail.simulation.department_name, detail.simulation.subject_name].filter(Boolean).join(' · ') }}
              · {{ detail.simulation.showing === 'published' ? `showing version ${detail.versions[0]?.version_number}` : 'draft (not published)' }}
              · {{ detail.simulation.visibility === 'department' ? 'shared with the department' : 'private to the teacher' }}
            </p>
          </div>
          <button type="button" class="px-3 py-1.5 text-sm font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 whitespace-nowrap" title="Play it the way a student does on an eNote page" @click="playing = { doc: detail.doc, title: detail.simulation.title, subject: detail.simulation.subject_name || '', note: detail.simulation.showing === 'published' ? '' : 'Not published yet: students see it only after it is published and put on an eNote page.' }">Play as student</button>
          <button type="button" class="px-3 py-1.5 text-sm font-semibold rounded-lg border border-blue-400 text-blue-700 dark:text-blue-300 whitespace-nowrap" title="A school copy you can change and place on eNote pages" @click="copyToSchool(detail.simulation.id)">Copy to edit</button>
          <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="detail = null">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </div>
        <div class="flex-1 overflow-y-auto p-5 space-y-4">
          <div class="h-[min(56vh,520px)]"><SimPlayer :key="detail.simulation.id" :doc="detail.doc" :title="detail.simulation.title" :show-title="false" always-run /></div>
          <p v-if="detail.simulation.description" class="text-sm text-gray-700 dark:text-gray-300">{{ detail.simulation.description }}</p>
          <div class="grid md:grid-cols-2 gap-4 text-sm">
            <section>
              <h3 class="font-bold text-gray-900 dark:text-white mb-1">On eNote pages</h3>
              <p v-if="!detail.placements.length" class="text-gray-500 dark:text-gray-400">Not on any page.</p>
              <div v-for="p in detail.placements" :key="p.id" class="py-1 border-b border-gray-100 dark:border-gray-700">
                Page {{ p.page_number }} of "{{ p.topic_title }}"
                <small class="text-gray-500 dark:text-gray-400">· {{ p.enote_owner }} · version {{ p.version_number }}</small>
              </div>
            </section>
            <section>
              <h3 class="font-bold text-gray-900 dark:text-white mb-1">Versions</h3>
              <p v-if="!detail.versions.length" class="text-gray-500 dark:text-gray-400">Not published yet.</p>
              <div v-for="v in detail.versions" :key="v.id" class="py-1 border-b border-gray-100 dark:border-gray-700">
                Version {{ v.version_number }} <small class="text-gray-500 dark:text-gray-400">· {{ timeAgo(v.published_at) }}<template v-if="v.notes"> · {{ v.notes }}</template></small>
              </div>
            </section>
          </div>
        </div>
      </div>
    </div>
    <SimStudentView v-if="playing" :doc="playing.doc" :title="playing.title" :subject="playing.subject" :note="playing.note" @close="playing = null" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { emptyDoc } from '@/simulation/types'
import { renderThumb } from '@/simulation/thumb'
import axios from 'axios'
import SimPlayer from '@/components/simulation/SimPlayer.vue'
import SimStudentView from '@/components/simulation/SimStudentView.vue'
import { normalizeDoc } from '@/simulation/engine'
import { SUBJECTS, subjectLabel, type SimDoc } from '@/simulation/types'
import { TEMPLATES, groupTemplates, type SimTemplate } from '@/simulation/templates'
import { templateThumb } from '@/simulation/thumb'
import { timeAgo } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

interface Row { is_mine: boolean; by_school: boolean; id: number; title: string; thumbnail: string | null; status: string; version_number: number | null; owner_name: string; department_name: string | null; subject_name: string | null; placements: number; updated_at: string }
interface Detail {
  simulation: { id: number; title: string; description: string; owner_name: string; department_name: string | null; subject_name: string | null; visibility: string; showing: string }
  doc: SimDoc
  versions: { id: number; version_number: number; notes: string | null; published_at: string }[]
  placements: { id: number; page_number: number | null; topic_title: string | null; version_number: number; enote_owner: string }[]
}

const API_BASE = '/api'
const toast = useToastStore()
const confirmStore = useConfirmStore()
const sims = ref<Row[]>([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const departmentId = ref(0)
const subjectId = ref(0)
const status = ref('')
const departments = ref<{ id: number; name: string }[]>([])
const subjects = ref<{ id: number; name: string; department_id: number | null }[]>([])
const detail = ref<Detail | null>(null)
const router = useRouter()
const studioSubjects = ref<{ id: number; name: string; key: string; department_id: number | null }[]>([])
const createOpen = ref(false)
const creating = ref(false)
const createTemplate = ref<SimTemplate | null>(null)
const createForm = ref({ title: '', subject_id: 0, description: '' })

function openCreate(t: SimTemplate | null = null) {
  createTemplate.value = t
  const match = t ? studioSubjects.value.find(s => s.key === t.subject) : null
  createForm.value = { title: t?.title || '', subject_id: match?.id || subjectId.value || 0, description: t?.description || '' }
  createOpen.value = true
}
const useTemplate = (t: SimTemplate) => { templateView.value = null; openCreate(t) }
async function create() {
  creating.value = true
  try {
    const t = createTemplate.value
    const doc = t ? t.build() : emptyDoc()
    const res = await axios.post(`${API_BASE}/admin/simulations`, {
      ...createForm.value, doc, template_key: t?.key, thumbnail: t ? renderThumb(doc, 320, 0.6) : undefined
    })
    router.push(`/admin/simulations/${res.data.data.id}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not create it')
  } finally {
    creating.value = false
  }
}
async function copyToSchool(id: number) {
  try {
    const res = await axios.post(`${API_BASE}/admin/simulations/${id}/duplicate`, {})
    router.push(`/admin/simulations/${res.data.data.id}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not copy it')
  }
}
const tab = ref<'all' | 'teachers' | 'templates'>('all')
const templateSubject = ref('all')
const templateView = ref<{ t: SimTemplate; doc: SimDoc } | null>(null)
// a department or subject picked above narrows the templates to that department's subjects too
// (null: no filter; [] : nothing fits, e.g. History has no simulation subject yet)
const templateKeys = computed<string[] | null>(() => {
  if (!departmentId.value && !subjectId.value) return null
  const keys = studioSubjects.value
    .filter(s => (subjectId.value ? s.id === subjectId.value : s.department_id === departmentId.value))
    .map(s => s.key)
    .filter(k => k && k !== 'other')
  return [...new Set(keys)]
})
const filterLabel = computed(() => {
  if (subjectId.value) return subjects.value.find(s => s.id === subjectId.value)?.name || 'this subject'
  return departments.value.find(d => d.id === departmentId.value)?.name || 'this department'
})
const shownTemplates = computed(() => (templateKeys.value ? TEMPLATES.filter(t => templateKeys.value!.includes(t.subject)) : TEMPLATES))
const templateSubjects = computed(() => [{ key: 'all', label: 'All' }, ...SUBJECTS.filter(s => shownTemplates.value.some(t => t.subject === s.key))])
const templateList = computed(() => shownTemplates.value.filter(t => templateSubject.value === 'all' || t.subject === templateSubject.value))
watch(templateKeys, () => { templateSubject.value = 'all' })
const openTemplate = (t: SimTemplate) => { templateView.value = { t, doc: t.build() } }

const subjectChoices = computed(() => subjects.value.filter(s => !departmentId.value || s.department_id === departmentId.value))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params: Record<string, unknown> = {}
    if (departmentId.value) params.department_id = departmentId.value
    if (subjectId.value) params.subject_id = subjectId.value
    if (status.value) params.status = status.value
    if (search.value.trim()) params.q = search.value.trim()
    const res = await axios.get(`${API_BASE}/admin/simulations`, { params })
    sims.value = res.data?.data?.simulations || []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load the simulations'
  } finally {
    loading.value = false
  }
}

// ---- play as a student: the version students are shown (the published one, else the draft) ----
const playing = ref<{ doc: SimDoc; title: string; subject: string; note: string } | null>(null)
const playLoading = ref(0)
async function playSim(id: number) {
  if (playLoading.value) return
  playLoading.value = id
  try {
    const d = (await axios.get(`${API_BASE}/admin/simulations/${id}`)).data.data
    playing.value = {
      doc: normalizeDoc(d.doc), title: d.simulation.title, subject: d.simulation.subject_name || '',
      note: d.simulation.showing === 'published' ? '' : 'Not published yet: students see it only after it is published and put on an eNote page.'
    }
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not open it')
  } finally {
    playLoading.value = 0
  }
}

// ---- delete (any simulation: the school's own or a teacher's) ----
async function removeSim(s: Row) {
  const whose = s.is_mine || s.by_school ? '' : ` It belongs to ${s.owner_name}; it goes from their Studio too.`
  const ok = await confirmStore.open({ title: 'Delete simulation?', message: `"${s.title}" will be deleted.${whose}`, confirmLabel: 'Delete', danger: true })
  if (!ok) return
  const done = async (msg: string) => {
    toast.success(msg)
    if (detail.value?.simulation.id === s.id) detail.value = null
    await load()
  }
  try {
    await axios.delete(`${API_BASE}/admin/simulations/${s.id}`)
    await done('Simulation deleted')
  } catch (err: any) {
    if (err?.response?.status === 409 && err.response.data?.code === 'in_use') {
      const n = err.response.data.data?.placements?.length || 0
      const again = await confirmStore.open({
        title: 'It is on eNote pages',
        message: `"${s.title}" is on ${n} eNote page${n === 1 ? '' : 's'}. Delete it and take it off ${n === 1 ? 'that page' : 'those pages'}? The rest of each page stays as it is.`,
        confirmLabel: 'Delete and take off', danger: true
      })
      if (!again) return
      try {
        await axios.delete(`${API_BASE}/admin/simulations/${s.id}`, { params: { remove_placements: 1 } })
        await done('Simulation deleted and taken off its pages')
      } catch (e2: any) {
        toast.error(e2?.response?.data?.message || 'Could not delete it')
      }
    } else {
      toast.error(err?.response?.data?.message || 'Could not delete it')
    }
  }
}

async function open(id: number) {
  try {
    const res = await axios.get(`${API_BASE}/admin/simulations/${id}`)
    const d = res.data.data
    detail.value = { ...d, doc: normalizeDoc(d.doc) }
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not open it')
  }
}

onMounted(async () => {
  try {
    axios.get(`${API_BASE}/admin/simulations/subjects`).then(r => { studioSubjects.value = r.data?.data?.subjects || [] }).catch(() => {})
    const m = await axios.get(`${API_BASE}/admin/simulations/meta`)
    departments.value = m.data?.data?.departments || []
    subjects.value = m.data?.data?.subjects || []
  } catch { /* filters stay empty */ }
  await load()
})
</script>
