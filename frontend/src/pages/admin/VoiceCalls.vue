<template>
  <!-- Every voice call in Chats: who, when, how long, and its recording for 30 days where the
       school records calls. -->
  <div class="w-full">
    <PageHeader title="Voice calls" description="Every call made in Chats: who called whom, when, and for how long. Recordings are deleted after 30 days." icon="chat" accent="indigo">
      <StatStrip :items="stats" />
    </PageHeader>

    <section v-if="playing" class="mb-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4" aria-label="Recording">
      <div class="flex items-start justify-between gap-3">
        <p class="text-sm text-gray-700 dark:text-gray-200"><strong class="text-gray-900 dark:text-white">{{ playing.title }}</strong><br>{{ playing.when }}</p>
        <button type="button" class="text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:underline" @click="closePlayer">Close</button>
      </div>
      <audio ref="player" :src="playing.url" controls controlslist="nodownload" class="mt-3 w-full" @loadedmetadata="fixLength"></audio>
      <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Tusome keeps a note of who listened and when.</p>
    </section>

    <DataTable
      :columns="columns"
      :rows="rows"
      :loading="loading"
      :search-keys="[]"
      :page-size="PER_PAGE"
      empty-title="No calls in these days"
      empty-message="Voice calls made in Chats show here. They are switched on in Settings."
    >
      <template #toolbar>
        <input v-model.trim="search" type="search" placeholder="Search a name" aria-label="Search by name" class="voice-field w-full sm:w-56" />
        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">From<input v-model="from" type="date" :max="to" class="voice-field" /></label>
        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">To<input v-model="to" type="date" :min="from" class="voice-field" /></label>
        <a :href="csv" class="rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Download list</a>
      </template>
      <template #cell-outcome="{ row }">
        <span :class="row.outcome === 'answered' ? 'text-gray-900 dark:text-white font-medium' : 'text-gray-500 dark:text-gray-400'">{{ row.result }}</span>
      </template>
      <template #cell-recording="{ row }">
        <button v-if="row.has_recording" type="button" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="opening === row.id" @click="listen(row)">{{ opening === row.id ? 'Opening...' : 'Listen' }}</button>
        <button v-if="row.has_recording && isSuperAdmin" type="button" class="ml-2 rounded-lg border border-red-300 dark:border-red-500/60 px-3 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-500/10 disabled:opacity-50" :disabled="deleting === row.id" :aria-label="`Delete the recording: ${row.by} called ${row.called}`" @click="remove(row)">{{ deleting === row.id ? 'Deleting...' : 'Delete' }}</button>
        <span v-if="!row.has_recording" class="text-gray-500 dark:text-gray-400">{{ row.recording_deleted ? 'Deleted' : row.recorded && row.outcome === 'answered' ? 'None' : '-' }}</span>
      </template>
    </DataTable>

    <nav v-if="pages > 1" class="mt-4 flex items-center justify-center gap-3 text-sm text-gray-600 dark:text-gray-300" aria-label="Pages">
      <button type="button" class="voice-page" :disabled="page <= 1" @click="page--">Previous</button>
      <span>Page {{ page }} of {{ pages }}</span>
      <button type="button" class="voice-page" :disabled="page >= pages" @click="page++">Next</button>
    </nav>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import { niceName } from '@/components/dashboard/teacher/time'
import { clockText } from '@/composables/useCalls'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { useAuthStore } from '@/stores/auth'

interface CallRow {
  id: number
  seconds: number
  caller_role: keyof typeof KIND
  callee_role: keyof typeof KIND
  status: string
  outcome: string | null
  started: string
  caller: string | null
  callee: string | null
  class_name: string | null
  /** the school recorded this call */
  recorded: boolean
  /** and the recording is still kept */
  has_recording: boolean
  /** the super admin deleted it */
  recording_deleted: boolean
}
/** as many as the server sends at a time */
const PER_PAGE = 50
const KIND = { student: 'student', teacher: 'teacher', hod: 'HOD', admin: 'super admin' }
const OUTCOME: Record<string, string> = { missed: 'Not answered', declined: 'Declined', cancelled: 'Caller hung up', failed: 'Could not connect' }

const toast = useToastStore()
const confirmDialog = useConfirmStore()
const auth = useAuthStore()
const day = (ago: number) => new Date(Date.now() - ago * 864e5).toLocaleDateString('en-CA', { timeZone: 'Africa/Kampala' })
const from = ref(day(30))
const to = ref(day(0))
const search = ref('')
const page = ref(1)
const pages = ref(1)
const list = ref<CallRow[]>([])
const sum = ref({ total: 0, answered: 0, minutes: 0 })
const loading = ref(true)

const columns: Column[] = [
  { key: 'when', label: 'When' },
  { key: 'by', label: 'Called by', mobile: 'title' },
  { key: 'called', label: 'Called', mobile: 'subtitle' },
  { key: 'class_name', label: 'Class' },
  { key: 'outcome', label: 'Result' },
  { key: 'recording', label: 'Recording' },
]
const stats = computed<StatItem[]>(() => [
  { label: 'Calls', value: sum.value.total },
  { label: 'Answered', value: sum.value.answered },
  { label: 'Minutes talked', value: sum.value.minutes },
])
const rows = computed(() => list.value.map(c => {
  return {
    ...c,
    when: new Date(c.started.replace(' ', 'T')).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }),
    by: `${niceName(c.caller || 'Removed account')} (${KIND[c.caller_role]})`,
    called: `${niceName(c.callee || 'Removed account')} (${KIND[c.callee_role]})`,
    class_name: c.class_name || '-',
    result: c.status !== 'ended' ? 'Going on now' : c.outcome === 'answered' ? `Talked for ${clockText(c.seconds)}` : OUTCOME[c.outcome || ''] || '-',
  }
}))
const query = computed(() => ({ from: from.value, to: to.value, search: search.value }))
const csv = computed(() => `/api/admin/calls?${new URLSearchParams({ ...query.value, format: 'csv' })}`)

// ---- listening to a recording ----
const playing = ref<{ id: number; url: string; title: string; when: string } | null>(null)
const player = ref<HTMLAudioElement | null>(null)
const opening = ref<number | null>(null)
const closePlayer = () => {
  if (playing.value) URL.revokeObjectURL(playing.value.url)
  playing.value = null
}
const listen = async (row: Record<string, any>) => {
  opening.value = row.id
  try {
    const sound = (await axios.get(`/api/admin/calls/${row.id}/recording`, { responseType: 'blob' })).data as Blob
    closePlayer()
    playing.value = { id: row.id, url: URL.createObjectURL(sound), title: `${row.by} called ${row.called}`, when: row.when }
    await nextTick()
    player.value?.closest('section')?.scrollIntoView({ block: 'nearest' })
    void player.value?.play().catch(() => {})
  } catch (e: any) {
    toast.error(e.response?.status === 404 ? 'There is no recording of this call any more' : 'Could not open the recording')
  } finally {
    opening.value = null
  }
}
// ---- deleting one: the super admin only, at once and for good; the call stays in the list ----
const isSuperAdmin = computed(() => auth.userRole === 'super_admin')
const deleting = ref<number | null>(null)
const remove = async (row: Record<string, any>) => {
  if (!await confirmDialog.open({
    title: 'Delete this recording?',
    message: `${row.by} called ${row.called}, ${row.when}. The recording is deleted now and can't be brought back. The call stays in this list.`,
    confirmLabel: 'Delete',
    danger: true
  })) return
  deleting.value = row.id
  try {
    await axios.delete(`/api/admin/calls/${row.id}/recording`)
    if (playing.value?.id === row.id) closePlayer()
    toast.success('Recording deleted')
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not delete the recording')
  } finally {
    deleting.value = null
  }
  load()
}
/** a recording made live doesn't say how long it is; going to its end makes the browser work it out */
const fixLength = () => {
  const a = player.value
  if (!a || Number.isFinite(a.duration)) return
  a.addEventListener('durationchange', () => { a.currentTime = 0 }, { once: true })
  a.currentTime = 1e7
}
onBeforeUnmount(closePlayer)

let asked = 0
const load = async () => {
  const mine = ++asked
  loading.value = true
  try {
    const d = (await axios.get('/api/admin/calls', { params: { ...query.value, page: page.value } })).data.data
    if (mine !== asked) return
    list.value = d.calls
    pages.value = d.pages
    sum.value = d
  } catch (e: any) {
    if (mine === asked) toast.error(e.response?.data?.message || 'Could not load the calls')
  } finally {
    if (mine === asked) loading.value = false
  }
}
let typing: number | undefined
watch(query, () => {
  window.clearTimeout(typing)
  typing = window.setTimeout(() => { if (page.value === 1) load(); else page.value = 1 }, 300)
})
watch(page, load)
onMounted(load)
</script>

<style scoped>
.voice-field { @apply rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm px-3 py-2; }
.voice-page { @apply rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-1.5 font-semibold disabled:opacity-40; }
</style>
