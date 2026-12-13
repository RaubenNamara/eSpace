<template>
  <div class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="$emit('close')" @keydown.esc="$emit('close')">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-3xl max-h-[88vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="sim-picker-title">
      <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 dark:border-gray-700">
        <div class="min-w-0">
          <h2 id="sim-picker-title" class="text-base font-bold text-gray-900 dark:text-white">Insert Simulation</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 truncate">Into page {{ pageNumber }}{{ topicTitle ? ` of "${topicTitle}"` : '' }} · students use it right on the page</p>
        </div>
        <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="$emit('close')">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </div>

      <div class="flex flex-wrap gap-2 px-5 py-3 border-b border-gray-100 dark:border-gray-700">
        <input
          ref="searchEl"
          v-model="search"
          type="search"
          placeholder="Search simulations..."
          class="flex-1 min-w-[180px] px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white"
        />
        <span v-if="locked" class="self-center text-sm font-semibold text-gray-700 dark:text-gray-300">{{ subjectName || subjectLabel(subjectHint || '') }} simulations only</span>
        <select v-else-if="deptSubjects.length > 1" v-model.number="subject" class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" aria-label="Subject">
          <option :value="0">All subjects</option>
          <option v-for="s in deptSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
        </select>
      </div>

      <div class="flex-1 overflow-y-auto px-5 py-3">
        <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400">Loading your simulations...</p>
        <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        <div v-else-if="!list.length && !templateGroups.length" class="text-sm text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-900/40 rounded-lg p-4">
          <template v-if="search || subject">No simulation matches.</template>
          <template v-else-if="locked">There are no {{ subjectName || 'subject' }} simulations yet. Make one in the Simulation Studio, publish it, then insert it here.</template>
          <template v-else>You have no simulations yet. Make one in the Simulation Studio (from a ready-made template or from scratch), publish it, then insert it here.</template>
          <div class="mt-3"><a :href="studioHref" target="_blank" rel="noopener" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline">Open the Simulation Studio</a></div>
        </div>
        <template v-else>
        <h3 v-if="locked && templateGroups.length && list.length" class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">Made by you and your department</h3>
        <div v-if="list.length" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button
            v-for="s in list"
            :key="s.id"
            type="button"
            class="text-left rounded-lg border p-2 flex gap-3 items-start transition"
            :class="chosen?.id === s.id ? 'border-blue-500 ring-2 ring-blue-200 dark:ring-blue-900 bg-blue-50/60 dark:bg-blue-900/20' : 'border-gray-200 dark:border-gray-700 hover:border-blue-300'"
            @click="chosen = s; chosenTpl = null"
          >
            <div class="w-24 h-14 flex-none rounded bg-gray-100 dark:bg-gray-900 overflow-hidden flex items-center justify-center">
              <img v-if="s.thumbnail" :src="s.thumbnail" alt="" class="w-full h-full object-cover" />
              <svg v-else class="w-7 h-7 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2.5" y="4" width="19" height="13" rx="2" /><path d="M12 4v4l3.5 4.5" /><circle cx="15.8" cy="13" r="2" fill="currentColor" /></svg>
            </div>
            <div class="min-w-0 flex-1">
              <div class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ s.title }}</div>
              <div class="text-xs text-gray-500 dark:text-gray-400">{{ s.subject_name || subjectLabel(s.subject) }}<template v-if="!s.is_mine && s.owner_name"> · by {{ s.owner_name }}</template></div>
              <div class="mt-1 flex flex-wrap gap-1">
                <span v-if="s.status === 'published'" class="text-[11px] px-1.5 py-0.5 rounded bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300">Version {{ s.version_number }}</span>
                <span v-else class="text-[11px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Draft: publish it first</span>
                <span v-if="s.placements" class="text-[11px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">On {{ s.placements }} page{{ s.placements === 1 ? '' : 's' }}</span>
              </div>
            </div>
          </button>
        </div>
        <!-- the ready-made templates of this subject: inserting one makes the teacher's own published copy -->
        <div v-for="grp in templateGroups" :key="grp.key" class="mt-4">
          <h3 class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">{{ grp.key ? `${subjectLabel(grp.subject)}: ${grp.topic}` : `Ready-made ${subjectLabel(grp.subject)} simulations` }} <span class="font-medium">({{ grp.items.length }})</span></h3>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <button
              v-for="t in grp.items"
              :key="t.key"
              type="button"
              class="text-left rounded-lg border p-2 flex gap-3 items-start transition"
              :class="chosenTpl?.key === t.key ? 'border-blue-500 ring-2 ring-blue-200 dark:ring-blue-900 bg-blue-50/60 dark:bg-blue-900/20' : 'border-gray-200 dark:border-gray-700 hover:border-blue-300'"
              :title="t.description"
              @click="chosenTpl = t; chosen = null"
            >
              <div class="w-24 h-14 flex-none rounded bg-gray-100 dark:bg-gray-900 overflow-hidden"><img :src="templateThumb(t.key, t.build)" alt="" class="w-full h-full object-cover" loading="lazy" /></div>
              <div class="min-w-0 flex-1">
                <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ t.title }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ subjectLabel(t.subject) }}<template v-if="t.topic"> · {{ t.topic }}</template></div>
                <span class="mt-1 inline-block text-[11px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300">Ready-made</span>
              </div>
            </button>
          </div>
        </div>
        </template>
      </div>

      <div v-if="chosen || chosenTpl" class="px-5 py-3 border-t border-gray-200 dark:border-gray-700 flex flex-wrap items-end gap-3">
        <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Height on the page
          <select v-model.number="height" class="block mt-1 px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
            <option v-for="h in HEIGHTS" :key="h.v" :value="h.v">{{ h.label }}</option>
          </select>
        </label>
        <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Width
          <select v-model.number="width" class="block mt-1 px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
            <option :value="100">Full page width</option>
            <option :value="80">80%</option>
            <option :value="60">60%</option>
          </select>
        </label>
        <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300 pb-2"><input v-model="showTitle" type="checkbox" class="rounded" /> Show its name</label>
        <span class="flex-1"></span>
        <a v-if="chosen && chosen.status !== 'published' && chosen.is_mine" :href="`${studioHref}/${chosen.id}`" target="_blank" rel="noopener" class="px-3 py-2 text-sm font-semibold rounded-lg border border-amber-400 text-amber-800 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/20">Open to publish</a>
        <button
          type="button"
          class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50"
          :disabled="saving || (!!chosen && chosen.status !== 'published')"
          @click="insert"
        >{{ saving ? 'Inserting...' : 'Insert into This Page' }}</button>
      </div>
      <p v-if="saveError" class="px-5 pb-3 text-sm text-red-600 dark:text-red-400">{{ saveError }}</p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'
import { subjectLabel } from '@/simulation/types'
import { TEMPLATES, groupTemplates, type SimTemplate } from '@/simulation/templates'
import { templateThumb, renderThumb } from '@/simulation/thumb'

interface PickerSim { template_key?: string | null; id: number; title: string; subject: string; subject_id: number | null; subject_name: string | null; thumbnail: string | null; status: string; version_number: number | null; placements: number; owner_name: string | null; is_mine: boolean }

// subjectId: the eNote's subject. When given, only that subject's simulations (and its ready-made templates) are offered
const props = defineProps<{ pageId: number; pageNumber: number; topicTitle?: string; subjectHint?: string; subjectId?: number | null; subjectName?: string }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'inserted', v: { url: string; placementId: number; title: string }): void }>()

const API_BASE = '/api'
const HEIGHTS = [
  { v: 300, label: 'Small (300 px)' },
  { v: 380, label: 'Medium (380 px)' },
  { v: 460, label: 'Large (460 px)' },
  { v: 560, label: 'Very large (560 px)' }
]
const router = useRouter()
const studioHref = computed(() => router.resolve('/teacher/simulations').href)

const sims = ref<PickerSim[]>([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const subject = ref(0)
const deptSubjects = ref<{ id: number; name: string }[]>([])
const chosen = ref<PickerSim | null>(null)
const chosenTpl = ref<SimTemplate | null>(null)
const locked = computed(() => !!props.subjectId)
const height = ref(380)
const width = ref(100)
const showTitle = ref(true)
const autoplay = ref(true) // every simulation plays by itself; students can pause it
const saving = ref(false)
const saveError = ref('')
const searchEl = ref<HTMLInputElement | null>(null)

const list = computed(() => {
  const q = search.value.trim().toLowerCase()
  return sims.value
    .filter(s => (locked.value ? s.subject_id === props.subjectId : !subject.value || s.subject_id === subject.value) && (!q || s.title.toLowerCase().includes(q)))
    // published first (they can go in now), then this subject's
    .sort((a, b) => Number(b.status === 'published') - Number(a.status === 'published') || Number(b.subject === props.subjectHint) - Number(a.subject === props.subjectHint))
})
const templateGroups = computed(() => {
  if (!locked.value || !props.subjectHint) return []
  const q = search.value.trim().toLowerCase()
  return groupTemplates(TEMPLATES.filter(t => t.subject === props.subjectHint && (!q || `${t.title} ${t.topic || ''}`.toLowerCase().includes(q))))
})
watch(subject, () => { if (chosen.value && subject.value && chosen.value.subject_id !== subject.value) chosen.value = null })

onMounted(async () => {
  searchEl.value?.focus()
  try {
    const [res, subj] = await Promise.all([
      axios.get(`${API_BASE}/teacher/simulations/picker`),
      axios.get(`${API_BASE}/teacher/simulations/subjects`).catch(() => null)
    ])
    sims.value = res.data?.data?.simulations || []
    deptSubjects.value = subj?.data?.data?.subjects || []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load your simulations'
  } finally {
    loading.value = false
  }
})

/** a template: reuse the teacher's own published copy of it, else make one and publish it */
async function simFromTemplate(t: SimTemplate): Promise<{ id: number; title: string }> {
  const had = sims.value.find(s => s.is_mine && s.template_key === t.key && s.subject_id === props.subjectId && s.status === 'published')
  if (had) return had
  const doc = t.build()
  const res = await axios.post(`${API_BASE}/teacher/simulations`, {
    title: t.title, subject_id: props.subjectId, description: t.description, doc, template_key: t.key, thumbnail: renderThumb(doc, 320, 0.6)
  })
  const id = Number(res.data?.data?.id)
  await axios.post(`${API_BASE}/teacher/simulations/${id}/publish`, { notes: 'From the ready-made template' })
  return { id, title: t.title }
}

async function insert() {
  saving.value = true
  saveError.value = ''
  try {
    const s = chosen.value || (chosenTpl.value ? await simFromTemplate(chosenTpl.value) : null)
    if (!s) return
    const res = await axios.post(`${API_BASE}/teacher/simulations/${s.id}/placements`, {
      page_id: props.pageId,
      height: height.value,
      width: width.value,
      settings: { showTitle: showTitle.value, autoplay: autoplay.value, showControls: true }
    })
    const d = res.data?.data
    emit('inserted', { url: d.embed_url, placementId: d.placement?.id, title: s.title })
  } catch (err: any) {
    saveError.value = err?.response?.data?.message || 'Could not insert the simulation'
  } finally {
    saving.value = false
  }
}
</script>
