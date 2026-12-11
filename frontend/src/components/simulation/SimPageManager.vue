<template>
  <div class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="$emit('close')" @keydown.esc="$emit('close')">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-xl max-h-[85vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="sim-mgr-title">
      <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 dark:border-gray-700">
        <h2 id="sim-mgr-title" class="text-base font-bold text-gray-900 dark:text-white">Simulations on page {{ pageNumber }}</h2>
        <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="$emit('close')">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </div>
      <div class="flex-1 overflow-y-auto px-5 py-3 space-y-3">
        <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400">Loading...</p>
        <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        <p v-else-if="!rows.length" class="text-sm text-gray-600 dark:text-gray-300">No simulation on this page yet.</p>
        <div v-for="r in rows" :key="r.id" class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <div class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ r.simulation_title }}</div>
              <div class="text-xs text-gray-500 dark:text-gray-400">
                Shows version {{ r.version_number }}
                <template v-if="r.latest_version_number && r.latest_version_number !== r.version_number"> · version {{ r.latest_version_number }} is out</template>
              </div>
            </div>
            <a :href="studioHref(r.simulation_id)" target="_blank" rel="noopener" class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline whitespace-nowrap">Open in Studio</a>
          </div>
          <div class="mt-2 flex flex-wrap items-end gap-2">
            <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Height
              <input v-model.number="r.height" type="number" min="200" max="900" step="20" class="block mt-1 w-24 px-2 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" />
            </label>
            <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Width
              <select v-model.number="r.width" class="block mt-1 px-2 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <option :value="100">Full</option><option :value="80">80%</option><option :value="60">60%</option><option :value="50">50%</option>
              </select>
            </label>
            <label class="inline-flex items-center gap-1 text-xs font-semibold text-gray-700 dark:text-gray-300 pb-1.5"><input v-model="r.settings.showTitle" type="checkbox" class="rounded" /> Name</label>
            <label class="inline-flex items-center gap-1 text-xs font-semibold text-gray-700 dark:text-gray-300 pb-1.5"><input v-model="r.settings.showControls" type="checkbox" class="rounded" /> Controls</label>
          </div>
          <div class="mt-2 flex flex-wrap gap-2">
            <button type="button" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="busy === r.id" @click="save(r)">Save</button>
            <button
              v-if="r.latest_version_number && r.latest_version_number !== r.version_number"
              type="button"
              class="px-3 py-1.5 text-xs font-bold rounded-lg border border-green-600 text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20 disabled:opacity-50"
              :disabled="busy === r.id"
              @click="toLatest(r)"
            >Show version {{ r.latest_version_number }}</button>
            <span class="flex-1"></span>
            <button type="button" class="px-3 py-1.5 text-xs font-bold rounded-lg border border-red-300 text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 disabled:opacity-50" :disabled="busy === r.id" @click="remove(r)">Take off this page</button>
          </div>
        </div>
      </div>
      <div class="px-5 py-3 border-t border-gray-200 dark:border-gray-700 flex justify-between gap-2">
        <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg border border-blue-500 text-blue-700 dark:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-900/20" @click="$emit('insert')">Insert another</button>
        <button type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="$emit('close')">Done</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'
import { useToastStore } from '@/stores/toast'

interface Row {
  id: number; simulation_id: number; simulation_title: string; version_number: number; latest_version_number: number | null
  width: number; height: number; settings: { showTitle: boolean; autoplay: boolean; showControls: boolean }
}

const props = defineProps<{ pageId: number; pageNumber: number; placementIds: number[] }>()
const emit = defineEmits<{
  (e: 'close'): void
  (e: 'insert'): void
  /** the page's writing must change: the builder changes its copy and saves it */
  (e: 'resize', v: { id: number; height: number; width: number; title: string }): void
  (e: 'remove', id: number): void
}>()

const API_BASE = '/api'
const toast = useToastStore()
const router = useRouter()
const studioHref = (id: number) => router.resolve(`/teacher/simulations/${id}`).href
const rows = ref<Row[]>([])
const loading = ref(true)
const error = ref('')
const busy = ref<number | null>(null)
const was = new Map<number, { h: number; w: number }>()

onMounted(async () => {
  try {
    const res = await axios.get(`${API_BASE}/teacher/simulations/pages/${props.pageId}`)
    // as they are in the builder's copy (it may hold changes not saved yet)
    const all: Row[] = res.data?.data?.placements || []
    rows.value = all.filter(r => !props.placementIds.length || props.placementIds.includes(r.id))
    for (const r of rows.value) was.set(r.id, { h: r.height, w: r.width })
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load the simulations'
  } finally {
    loading.value = false
  }
})

async function save(r: Row) {
  busy.value = r.id
  try {
    r.height = Math.max(200, Math.min(900, Math.round(r.height || 380)))
    await axios.put(`${API_BASE}/teacher/simulations/placements/${r.id}`, { height: r.height, width: r.width, settings: r.settings })
    const before = was.get(r.id)
    if (!before || before.h !== r.height || before.w !== r.width) {
      emit('resize', { id: r.id, height: r.height, width: r.width, title: r.simulation_title })
      was.set(r.id, { h: r.height, w: r.width })
    }
    toast.success('Saved')
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not save')
  } finally {
    busy.value = null
  }
}

async function toLatest(r: Row) {
  busy.value = r.id
  try {
    const res = await axios.put(`${API_BASE}/teacher/simulations/placements/${r.id}`, { version: 'latest' })
    const p = res.data?.data?.placement
    if (p) r.version_number = p.version_number
    toast.success(`Students now see version ${r.version_number}`)
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not update it')
  } finally {
    busy.value = null
  }
}

async function remove(r: Row) {
  busy.value = r.id
  try {
    await axios.delete(`${API_BASE}/teacher/simulations/placements/${r.id}`, { params: { keep_content: 1 } })
    emit('remove', r.id)
    rows.value = rows.value.filter(x => x.id !== r.id)
    toast.success('Taken off the page (the simulation itself is kept)')
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not take it off')
  } finally {
    busy.value = null
  }
}
</script>
