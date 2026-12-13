<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 py-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
      <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Simulation Studio</h1>
        <p class="text-sm text-gray-600 dark:text-gray-400 mt-1 max-w-2xl">Build interactive simulations by dragging parts onto a stage and tying them to sliders and formulas (no code), then place them on your eNote pages for students to use.</p>
      </div>
      <button type="button" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-blue-600 text-white font-bold text-sm hover:bg-blue-700 shadow-sm" @click="openCreate()">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
        Create New
      </button>
    </div>

    <div class="flex flex-wrap items-center gap-1 border-b border-gray-200 dark:border-gray-700 mb-4" role="tablist">
      <button
        v-for="t in TABS"
        :key="t.key"
        type="button"
        role="tab"
        :aria-selected="tab === t.key"
        class="px-3.5 py-2 text-sm font-semibold border-b-2 -mb-px transition"
        :class="tab === t.key ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'"
        @click="setTab(t.key)"
      >{{ t.label }}<span v-if="t.count() !== null" class="ml-1.5 text-xs font-medium text-gray-400">{{ t.count() }}</span></button>
    </div>

    <div v-if="tab !== 'templates'" class="flex flex-wrap gap-2 mb-4">
      <input v-model="search" type="search" placeholder="Search..." class="flex-1 min-w-[200px] max-w-sm px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" />
      <!-- only the department's subjects (most departments have one, then there is nothing to choose) -->
      <select v-if="deptSubjects.length > 1" v-model.number="subject" class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white" aria-label="Subject">
        <option :value="0">All {{ department || 'department' }} subjects</option>
        <option v-for="s in deptSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
    </div>

    <!-- Templates -->
    <div v-if="tab === 'templates'">
      <div class="flex flex-wrap items-center gap-2 mb-4">
        <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">{{ showAllTemplates ? 'All subjects' : `For ${department || 'your department'}` }}</span>
        <button type="button" class="text-sm font-semibold text-blue-600 dark:text-blue-400 hover:underline" @click="showAllTemplates = !showAllTemplates; templateSubject = 'all'">{{ showAllTemplates ? 'Only my department' : 'Templates from other subjects, to adapt' }}</button>
      </div>
      <div v-if="showAllTemplates" class="flex flex-wrap gap-2 mb-4">
        <button
          v-for="s in templateSubjects"
          :key="s.key"
          type="button"
          class="px-3 py-1.5 rounded-full text-sm font-semibold border"
          :class="templateSubject === s.key ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:border-blue-400'"
          @click="templateSubject = s.key"
        >{{ s.label }}</button>
      </div>
      <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">Opening a template makes a simulation of your own from it: change anything, the template itself stays as it is.</p>
      <div v-if="!templateList.length" class="text-center py-10 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-300">
        No ready-made templates for {{ department || 'your department' }} yet. Start a blank simulation, or adapt one from another subject.
        <div class="mt-3 flex justify-center gap-2">
          <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700" @click="openCreate()">Blank simulation</button>
          <button type="button" class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 dark:border-gray-600" @click="showAllTemplates = true">See other subjects' templates</button>
        </div>
      </div>
      <div v-for="grp in groupTemplates(templateList)" :key="grp.key" :class="grp.key ? 'mt-6' : ''">
      <h3 v-if="grp.key" class="text-base font-bold text-gray-900 dark:text-white mb-3">{{ subjectLabel(grp.subject) }}: {{ grp.topic }} <span class="text-sm font-medium text-gray-400">{{ grp.items.length }}</span></h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <div v-for="t in grp.items" :key="t.key" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden flex flex-col">
          <button type="button" class="block aspect-[16/9] bg-gray-100 dark:bg-gray-900" :aria-label="`Try ${t.title}`" @click="previewTemplate = t">
            <img v-if="thumbOf(t)" :src="thumbOf(t)" alt="" class="w-full h-full object-cover" loading="lazy" />
          </button>
          <div class="p-3 flex-1 flex flex-col">
            <div class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ subjectLabel(t.subject) }}<template v-if="t.topic"> · {{ t.topic }}</template></div>
            <div class="font-bold text-gray-900 dark:text-white">{{ t.title }}</div>
            <p class="text-xs text-gray-600 dark:text-gray-400 mt-1 flex-1">{{ t.description }}</p>
            <div class="mt-3 flex gap-2">
              <button type="button" class="flex-1 px-3 py-1.5 text-sm font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="previewTemplate = t">Try it</button>
              <button type="button" class="flex-1 px-3 py-1.5 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="creating" @click="useTemplate(t)">Use template</button>
            </div>
          </div>
        </div>
      </div>
      </div>
    </div>

    <!-- Simulations -->
    <div v-else>
      <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400 py-8 text-center">Loading...</p>
      <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400 py-8 text-center">{{ error }}</p>
      <div v-else-if="!shown.length" class="text-center py-12 rounded-xl border border-dashed border-gray-300 dark:border-gray-600">
        <p class="text-gray-700 dark:text-gray-300 font-semibold">{{ emptyText }}</p>
        <div v-if="tab !== 'shared'" class="mt-4 flex justify-center gap-2">
          <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700" @click="setTab('templates')">Start from a template</button>
          <button type="button" class="px-4 py-2 text-sm font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200" @click="openCreate()">Blank simulation</button>
        </div>
      </div>
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <div v-for="s in shown" :key="s.id" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden flex flex-col">
          <button type="button" class="block aspect-[16/9] bg-gray-100 dark:bg-gray-900" :aria-label="`Open ${s.title}`" @click="open(s)">
            <img v-if="s.thumbnail" :src="s.thumbnail" alt="" class="w-full h-full object-cover" loading="lazy" />
          </button>
          <div class="p-3 flex-1 flex flex-col">
            <div class="flex items-center gap-1.5 flex-wrap">
              <span class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ s.subject_name || subjectLabel(s.subject) }}</span>
              <span v-if="s.status === 'published'" class="text-[11px] px-1.5 py-0.5 rounded bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300">v{{ s.version_number }}</span>
              <span v-else class="text-[11px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Draft</span>
              <span v-if="s.is_mine && s.status === 'published' && s.has_unpublished_changes" class="text-[11px] px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300">Changes not published</span>
              <span v-if="s.visibility === 'department' && s.is_mine" class="text-[11px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300">Shared</span>
            </div>
            <button type="button" class="text-left font-bold text-gray-900 dark:text-white mt-0.5 hover:underline" @click="open(s)">{{ s.title }}</button>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
              <template v-if="!s.is_mine && s.owner_name">By {{ s.owner_name }} · </template>
              <template v-if="s.placements">On {{ s.placements }} eNote page{{ s.placements === 1 ? '' : 's' }} · </template>
              Edited {{ timeAgo(s.updated_at) }}
            </p>
            <div class="mt-3 flex flex-wrap gap-1.5">
              <button type="button" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20 disabled:opacity-50" :disabled="playLoading === s.id" title="Play it the way a student does on an eNote page" @click="playAsStudent(s)">
                <svg viewBox="0 0 20 20" width="11" height="11" aria-hidden="true"><path d="M6 4l10 6-10 6z" fill="currentColor" /></svg>{{ playLoading === s.id ? 'Opening...' : 'Play' }}
              </button>
              <button type="button" class="px-2.5 py-1 text-xs font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700" @click="open(s)">{{ s.is_mine ? 'Edit' : 'View' }}</button>
              <button v-if="s.status === 'published'" type="button" class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-blue-400 text-blue-700 dark:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-900/20" @click="addTo = s">Add to eNote</button>
              <button type="button" class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="duplicate(s)">{{ s.is_mine ? 'Duplicate' : 'Copy to mine' }}</button>
              <button v-if="s.is_mine" type="button" class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-red-300 text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20" @click="remove(s)">Delete</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Create New -->
    <div v-if="createOpen" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="createOpen = false">
      <form class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-md p-5 space-y-3" @submit.prevent="createBlank">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white">New simulation</h2>
        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Name
          <input v-model="createForm.title" required maxlength="160" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" placeholder="e.g. Forces on an inclined plane" />
        </label>
        <label v-if="deptSubjects.length > 1" class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Subject
          <select v-model.number="createForm.subject_id" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
            <option v-for="s in deptSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
          </select>
        </label>
        <p v-else-if="deptSubjects.length" class="text-sm text-gray-700 dark:text-gray-300">Subject: <b>{{ deptSubjects[0].name }}</b></p>
        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">What students do with it (optional)
          <textarea v-model="createForm.description" rows="2" maxlength="1000" class="mt-1 w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white"></textarea>
        </label>
        <p class="text-xs text-gray-500 dark:text-gray-400">Or <button type="button" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline" @click="createOpen = false; setTab('templates')">start from a template</button>.</p>
        <p v-if="createError" class="text-sm text-red-600 dark:text-red-400">{{ createError }}</p>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="createOpen = false">Cancel</button>
          <button type="submit" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="creating || !createForm.title.trim()">{{ creating ? 'Creating...' : 'Create' }}</button>
        </div>
      </form>
    </div>

    <!-- A template, running -->
    <div v-if="previewTemplate" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/60 p-4" @click.self="previewTemplate = null">
      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-5xl p-4 flex flex-col gap-3">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="text-xs font-semibold text-blue-700 dark:text-blue-300">{{ subjectLabel(previewTemplate.subject) }}<template v-if="previewTemplate.topic"> · {{ previewTemplate.topic }}</template> template</div>
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ previewTemplate.title }}</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ previewTemplate.description }}</p>
          </div>
          <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="previewTemplate = null">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
        </div>
        <div class="h-[min(62vh,560px)]">
          <SimPlayer :key="previewTemplate.key" :doc="previewDoc!" :title="previewTemplate.title" :show-title="false" always-run />
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="previewTemplate = null">Close</button>
          <button type="button" class="px-3 py-2 text-sm font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20" @click="playTemplate(previewTemplate)">Play as student</button>
          <button type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="creating" @click="useTemplate(previewTemplate)">Use this template</button>
        </div>
      </div>
    </div>

    <SimStudentView v-if="playing" :doc="playing.doc" :title="playing.title" :subject="playing.subject" :note="playing.note" @close="playing = null" />

    <SimAddToENote v-if="addTo" :simulation-id="addTo.id" :simulation-title="addTo.title" @close="addTo = null" @added="onAdded" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import SimPlayer from '@/components/simulation/SimPlayer.vue'
import SimAddToENote from '@/components/simulation/SimAddToENote.vue'
import SimStudentView from '@/components/simulation/SimStudentView.vue'
import { normalizeDoc } from '@/simulation/engine'
import { loadForStudentPlay } from '@/simulation/api'
import { SUBJECTS, subjectLabel, emptyDoc, type SimDoc } from '@/simulation/types'

interface DeptSubject { id: number; name: string; key: string }
import { TEMPLATES, groupTemplates, type SimTemplate } from '@/simulation/templates'
import { templateThumb, renderThumb } from '@/simulation/thumb'
import { timeAgo } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

interface Sim {
  id: number; title: string; description: string; subject: string; subject_id: number | null; subject_name: string | null; thumbnail: string | null; visibility: string; status: string
  version_number: number | null; has_unpublished_changes: boolean; placements: number; owner_name: string | null; is_mine: boolean; updated_at: string
}
type Tab = 'mine' | 'templates' | 'published' | 'recent' | 'shared'

const API_BASE = '/api'
const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const confirmStore = useConfirmStore()

const mine = ref<Sim[]>([])
const shared = ref<Sim[]>([])
const loading = ref(true)
const error = ref('')
const tab = ref<Tab>((['mine', 'templates', 'published', 'recent', 'shared'].includes(String(route.query.tab)) ? route.query.tab : 'mine') as Tab)
const search = ref('')
const subject = ref(0)
const templateSubject = ref('all')
const showAllTemplates = ref(false)
const deptSubjects = ref<DeptSubject[]>([])
const department = ref('')
const previewTemplate = ref<SimTemplate | null>(null)
const previewDoc = ref<SimDoc | null>(null)
watch(previewTemplate, t => { previewDoc.value = t ? t.build() : null })

// ---- play as a student ----
const playing = ref<{ doc: SimDoc; title: string; subject: string; note: string } | null>(null)
const playLoading = ref(0)
async function playAsStudent(s: Sim) {
  playLoading.value = s.id
  try {
    const r = await loadForStudentPlay(s.id)
    playing.value = { doc: normalizeDoc(r.doc as SimDoc), title: r.title, subject: s.subject_name || r.subject || subjectLabel(s.subject), note: r.note }
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not open it')
  } finally {
    playLoading.value = 0
  }
}
function playTemplate(t: SimTemplate) {
  playing.value = { doc: t.build(), title: t.title, subject: subjectLabel(t.subject), note: 'A template. Use it to make your own copy, then publish it and put it on an eNote page for students.' }
}
const addTo = ref<Sim | null>(null)
const createOpen = ref(false)
const creating = ref(false)
const createError = ref('')
const createForm = ref({ title: '', subject_id: 0, description: '' })

const TABS: { key: Tab; label: string; count: () => number | null }[] = [
  { key: 'mine', label: 'My Simulations', count: () => (loading.value ? null : mine.value.length) },
  { key: 'templates', label: 'Templates', count: () => TEMPLATES.filter(t => deptKeys.value.has(t.subject)).length },
  { key: 'published', label: 'Published', count: () => (loading.value ? null : mine.value.filter(s => s.status === 'published').length) },
  { key: 'recent', label: 'Recently Edited', count: () => null },
  { key: 'shared', label: 'Shared', count: () => (loading.value ? null : shared.value.length) }
]
const setTab = (t: Tab) => {
  tab.value = t
  router.replace({ query: { ...route.query, tab: t === 'mine' ? undefined : t } })
}

const shown = computed(() => {
  const q = search.value.trim().toLowerCase()
  let list = tab.value === 'shared' ? shared.value : mine.value
  if (tab.value === 'published') list = list.filter(s => s.status === 'published')
  if (tab.value === 'recent') {
    const weekAgo = Date.now() - 14 * 864e5
    list = [...list].filter(s => new Date(s.updated_at.replace(' ', 'T')).getTime() >= weekAgo).slice(0, 12)
  }
  return list.filter(s => (!subject.value || s.subject_id === subject.value) && (!q || `${s.title} ${s.description}`.toLowerCase().includes(q)))
})
const emptyText = computed(() => {
  if (search.value || subject.value) return 'Nothing matches.'
  return {
    mine: 'You have not made a simulation yet.',
    published: 'None of your simulations is published yet. Publish one to put it on eNote pages.',
    recent: 'Nothing edited in the last two weeks.',
    shared: 'No colleague in your department has shared a simulation yet.',
    templates: ''
  }[tab.value]
})

const templateSubjects = computed(() => [{ key: 'all', label: 'All' }, ...SUBJECTS.filter(s => TEMPLATES.some(t => t.subject === s.key))])
// the department's own subjects' templates; the rest only when asked for
const deptKeys = computed(() => new Set(deptSubjects.value.map(s => s.key)))
const templateList = computed(() => TEMPLATES.filter(t => showAllTemplates.value
  ? templateSubject.value === 'all' || t.subject === templateSubject.value
  : deptKeys.value.has(t.subject)))
const thumbOf = (t: SimTemplate) => templateThumb(t.key, t.build)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [a, b, c] = await Promise.all([
      axios.get(`${API_BASE}/teacher/simulations`),
      axios.get(`${API_BASE}/teacher/simulations`, { params: { scope: 'shared' } }),
      axios.get(`${API_BASE}/teacher/simulations/subjects`)
    ])
    deptSubjects.value = c.data?.data?.subjects || []
    department.value = c.data?.data?.department?.name || ''
    mine.value = a.data?.data?.simulations || []
    shared.value = b.data?.data?.simulations || []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load your simulations'
  } finally {
    loading.value = false
  }
}
onMounted(load)

function openCreate() {
  createForm.value = { title: '', subject_id: subject.value || deptSubjects.value[0]?.id || 0, description: '' }
  createError.value = ''
  createOpen.value = true
}
async function createBlank() {
  creating.value = true
  createError.value = ''
  try {
    const doc = emptyDoc()
    const res = await axios.post(`${API_BASE}/teacher/simulations`, { ...createForm.value, doc })
    router.push(`/teacher/simulations/${res.data.data.id}`)
  } catch (err: any) {
    createError.value = err?.response?.data?.message || 'Could not create it'
  } finally {
    creating.value = false
  }
}
async function useTemplate(t: SimTemplate) {
  creating.value = true
  try {
    const doc = t.build()
    const res = await axios.post(`${API_BASE}/teacher/simulations`, {
      title: t.title, subject_id: (deptSubjects.value.find(s => s.key === t.subject) || deptSubjects.value[0])?.id, description: t.description, doc, template_key: t.key, thumbnail: renderThumb(doc, 320, 0.6)
    })
    router.push(`/teacher/simulations/${res.data.data.id}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not make a copy of the template')
  } finally {
    creating.value = false
  }
}
const open = (s: Sim) => router.push(`/teacher/simulations/${s.id}`)

async function duplicate(s: Sim) {
  try {
    const res = await axios.post(`${API_BASE}/teacher/simulations/${s.id}/duplicate`, {})
    toast.success(res.data?.message || 'Copied')
    await load()
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not copy it')
  }
}
async function remove(s: Sim) {
  const ok = await confirmStore.open({ title: 'Delete simulation?', message: `"${s.title}" will be deleted.`, confirmLabel: 'Delete', danger: true })
  if (!ok) return
  try {
    await axios.delete(`${API_BASE}/teacher/simulations/${s.id}`)
    toast.success('Simulation deleted')
    await load()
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
        await axios.delete(`${API_BASE}/teacher/simulations/${s.id}`, { params: { remove_placements: 1 } })
        toast.success('Simulation deleted and taken off its pages')
        await load()
      } catch (e2: any) {
        toast.error(e2?.response?.data?.message || 'Could not delete it')
      }
    } else {
      toast.error(err?.response?.data?.message || 'Could not delete it')
    }
  }
}
function onAdded(v: { message: string }) {
  addTo.value = null
  toast.success(v.message)
  load()
}
</script>
