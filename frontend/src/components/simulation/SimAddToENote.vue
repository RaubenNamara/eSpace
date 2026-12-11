<template>
  <div class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" @click.self="$emit('close')" @keydown.esc="$emit('close')">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-2xl max-h-[88vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="sim-add-title">
      <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-gray-200 dark:border-gray-700">
        <div class="min-w-0">
          <h2 id="sim-add-title" class="text-base font-bold text-gray-900 dark:text-white">{{ movePlacementId ? 'Move to another page' : 'Add to eNote' }}</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 truncate">"{{ simulationTitle }}" · step {{ step }} of 3: {{ ['choose an eNote', 'choose a page', 'confirm'][step - 1] }}</p>
        </div>
        <button type="button" class="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="$emit('close')">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </div>

      <!-- 1: the eNote -->
      <template v-if="step === 1">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
          <input v-model="search" type="search" placeholder="Search your eNotes..." class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white" />
        </div>
        <div class="flex-1 overflow-y-auto px-5 py-3 space-y-2">
          <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400">Loading your eNotes...</p>
          <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
          <p v-else-if="!enoteList.length" class="text-sm text-gray-600 dark:text-gray-300">No eNote found.</p>
          <button
            v-for="e in enoteList"
            :key="e.id"
            type="button"
            class="w-full text-left rounded-lg border border-gray-200 dark:border-gray-700 hover:border-blue-400 px-3 py-2 flex items-center gap-3"
            @click="chooseEnote(e)"
          >
            <div class="min-w-0 flex-1">
              <div class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ e.title }}</div>
              <div class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ [e.owner_name, e.subject_name, e.class_label, `${e.pages} page${e.pages === 1 ? '' : 's'}`].filter(Boolean).join(' · ') }}</div>
            </div>
            <span class="text-[11px] px-1.5 py-0.5 rounded" :class="e.status === 'published' ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'">{{ e.status === 'published' ? 'Published' : e.status === 'archived' ? 'Archived' : 'Draft' }}</span>
          </button>
        </div>
      </template>

      <!-- 2: the page -->
      <template v-else-if="step === 2 && enote">
        <div class="flex-1 overflow-y-auto px-5 py-3 space-y-2">
          <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ enote.title }}</p>
          <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400">Loading its pages...</p>
          <p v-else-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
          <p v-else-if="!pages.length" class="text-sm text-gray-600 dark:text-gray-300">This eNote has no pages yet. Add one in the eNote builder first.</p>
          <button
            v-for="p in pages"
            :key="p.id"
            type="button"
            class="w-full text-left rounded-lg border border-gray-200 dark:border-gray-700 hover:border-blue-400 px-3 py-2 flex gap-3"
            @click="page = p; step = 3"
          >
            <span class="flex-none w-9 h-9 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-bold text-sm flex items-center justify-center">{{ p.page_number }}</span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-gray-900 dark:text-white truncate">{{ p.title && p.title !== 'Page' ? p.title : `Page ${p.page_number}` }}</span>
              <span class="block text-xs text-gray-500 dark:text-gray-400 truncate">{{ p.excerpt || 'Empty page' }}</span>
            </span>
            <span v-if="p.simulations" class="self-center text-[11px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">{{ p.simulations }} simulation{{ p.simulations === 1 ? '' : 's' }}</span>
          </button>
        </div>
      </template>

      <!-- 3: confirm -->
      <template v-else-if="step === 3 && enote && page">
        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-3">
          <p class="text-sm text-gray-800 dark:text-gray-200">
            {{ movePlacementId ? 'Move' : 'Add' }} <b>"{{ simulationTitle }}"</b> to the end of <b>page {{ page.page_number }}</b> of <b>"{{ enote.title }}"</b>.
            Anything already on the page stays as it is. In the eNote builder you can move it up the page, size it or take it off.
          </p>
          <div v-if="!movePlacementId" class="flex flex-wrap gap-3">
            <label class="text-xs font-semibold text-gray-700 dark:text-gray-300">Height on the page
              <select v-model.number="height" class="block mt-1 px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
                <option :value="300">Small (300 px)</option><option :value="380">Medium (380 px)</option><option :value="460">Large (460 px)</option><option :value="560">Very large (560 px)</option>
              </select>
            </label>
          </div>
          <p class="text-xs text-gray-500 dark:text-gray-400">If the page is open in the eNote builder, reopen it there after adding, so you work on the page as it now is.</p>
          <p v-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        </div>
      </template>

      <div class="px-5 py-3 border-t border-gray-200 dark:border-gray-700 flex justify-between gap-2">
        <button v-if="step > 1" type="button" class="px-3 py-2 text-sm font-semibold rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200" @click="step--; error = ''">Back</button>
        <span v-else></span>
        <button v-if="step === 3" type="button" class="px-4 py-2 text-sm font-bold rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="saving" @click="confirm">{{ saving ? 'Saving...' : movePlacementId ? 'Move it here' : 'Add to this page' }}</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { simApi } from '@/simulation/api'

interface Enote { id: number; title: string; status: string; pages: number; subject_name: string | null; class_label: string | null; owner_name?: string | null }
interface Page { id: number; page_number: number; title: string; excerpt: string; simulations: number }

const props = defineProps<{ simulationId: number; simulationTitle: string; movePlacementId?: number | null }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'added', v: { message: string }): void }>()

const step = ref(1)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const search = ref('')
const enotes = ref<Enote[]>([])
const enote = ref<Enote | null>(null)
const pages = ref<Page[]>([])
const page = ref<Page | null>(null)
const height = ref(380)
const autoplay = ref(true) // every simulation plays by itself; students can pause it

const enoteList = computed(() => {
  const q = search.value.trim().toLowerCase()
  return enotes.value.filter(e => !q || `${e.title} ${e.subject_name || ''} ${e.class_label || ''} ${e.owner_name || ''}`.toLowerCase().includes(q))
})

onMounted(async () => {
  loading.value = true
  try {
    const res = await axios.get(`${simApi()}/enotes`)
    enotes.value = res.data?.data?.enotes || []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load your eNotes'
  } finally {
    loading.value = false
  }
})

async function chooseEnote(e: Enote) {
  enote.value = e
  step.value = 2
  pages.value = []
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get(`${simApi()}/enotes/${e.id}/pages`)
    pages.value = res.data?.data?.pages || []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not load the pages'
  } finally {
    loading.value = false
  }
}

async function confirm() {
  if (!page.value) return
  saving.value = true
  error.value = ''
  try {
    if (props.movePlacementId) {
      const r = await axios.post(`${simApi()}/placements/${props.movePlacementId}/move`, { page_id: page.value.id })
      emit('added', { message: r.data?.message || 'Moved' })
      return
    }
    const res = await axios.post(`${simApi()}/${props.simulationId}/placements`, {
      page_id: page.value.id, height: height.value, width: 100, append: true,
      settings: { showTitle: true, autoplay: autoplay.value, showControls: true }
    })
    emit('added', { message: res.data?.message || 'Added' })
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Could not add it'
  } finally {
    saving.value = false
  }
}
</script>
