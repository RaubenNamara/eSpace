<template>
  <!-- Parent links: give a parent or guardian a private, read-only link to their child's weekly
       update - no account needed - sent by email, or by WhatsApp with one tap each. Numbers come
       in from the school's Excel list. Turning a link off stops everything. Super admin only. -->
  <div class="w-full">
    <PageHeader title="Parents" description="Private weekly updates for parents and guardians - sent by email or WhatsApp, with no account needed." icon="users" accent="indigo">
      <template #actions>
        <button type="button" class="inline-flex items-center px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="importing = true">Import from Excel</button>
        <button type="button" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="openNew">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
          Add a parent
        </button>
      </template>
      <StatStrip v-if="links.length" v-model="filter" :items="statItems" />
      <template #filters>
        <div class="relative w-full sm:w-72">
          <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"></path></svg>
          <input v-model="search" type="search" aria-label="Search parents" placeholder="Search learner, parent, phone or email" class="w-full pl-8 pr-3 py-2 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500">
        </div>
      </template>
    </PageHeader>

    <!-- Sending: by email in one go, and by WhatsApp one tap at a time -->
    <section v-if="active.length" class="clay-card mb-5 p-4 sm:p-5">
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="mr-auto font-bold text-gray-900 dark:text-white">Send to parents</h2>
        <template v-if="report">
          <button v-for="k in (['week', 'report'] as const)" :key="k" type="button" :aria-pressed="kind === k" class="px-3 py-1.5 rounded-xl text-sm font-semibold border"
            :class="kind === k ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200'" @click="kind = k">{{ k === 'week' ? 'Weekly update' : `Report card, ${report.name}` }}</button>
        </template>
      </div>
      <div class="mt-3 grid sm:grid-cols-2 gap-3">
        <div class="rounded-2xl border border-gray-200 dark:border-gray-700 p-4 flex flex-col gap-3">
          <p class="flex-1 text-sm text-gray-700 dark:text-gray-200"><b class="text-gray-900 dark:text-white">Email: {{ toEmail.length }} to send.</b> {{ kind === 'week' ? 'These go out every week by themselves once the server\'s weekly job is set up, or you can send them now.' : 'Tells each parent the report card is ready, with their private link.' }}</p>
          <button type="button" :disabled="sending || !toEmail.length" class="self-start px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" @click="sendNow">{{ sending ? `Sending… ${sentSoFar}` : 'Send the emails' }}</button>
        </div>
        <div class="rounded-2xl border border-gray-200 dark:border-gray-700 p-4 flex flex-col gap-3">
          <p class="flex-1 text-sm text-gray-700 dark:text-gray-200"><b class="text-gray-900 dark:text-white">WhatsApp: {{ toWhatsApp.length }} to send.</b> {{ alsoEmailed ? 'Everyone with a phone number, even if they get the email.' : 'Parents with a phone number and no email.' }} The message is written for you.
            <label class="mt-2 flex items-center gap-2"><input v-model="alsoEmailed" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">Include parents who get the email</label>
          </p>
          <button type="button" :disabled="!toWhatsApp.length" class="self-start px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" @click="whatsAppList = toWhatsApp">Open the WhatsApp list</button>
        </div>
      </div>
    </section>

    <Skeleton v-if="loading" variant="list" :count="4" />
    <EmptyState v-else-if="!links.length" icon="users" tone="indigo" title="No parents added yet" message="Add a parent or guardian to a learner: they get a private link to a weekly update - what was read and handed in, results, and what's due - by email or WhatsApp. Import the school's Excel list, or add them one by one.">
      <button type="button" class="inline-flex px-4 py-2 mr-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200" @click="importing = true">Import from Excel</button>
      <button type="button" class="inline-flex px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="openNew">Add a parent</button>
    </EmptyState>
    <EmptyState v-else-if="!shown.length" compact icon="users" title="No one matches" message="Try another search or filter." />

    <ul v-else class="space-y-2.5">
      <li v-for="l in shown.slice(0, limit)" :key="l.id" class="clay-card p-4 flex flex-col lg:flex-row lg:items-center gap-3" :class="l.revoked_at && 'opacity-60'">
        <div class="min-w-0 flex-1">
          <p class="font-semibold text-gray-900 dark:text-white">
            {{ l.guardian_name }}<span v-if="l.relationship" class="font-normal text-gray-500 dark:text-gray-400"> · {{ l.relationship }}</span>
            <span v-if="l.revoked_at" class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">Turned off</span>
          </p>
          <p class="text-sm text-gray-600 dark:text-gray-300">For <b>{{ niceName(l.student_name) }}</b><span v-if="l.class_label"> · {{ l.class_label }}</span><span v-if="l.admission_number" class="text-gray-400"> · {{ l.admission_number }}</span></p>
          <p class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-gray-500 dark:text-gray-400">
            <span v-if="l.guardian_email">{{ l.guardian_email }}</span>
            <span v-if="l.guardian_phone">{{ l.guardian_phone }}<span v-if="l.not_on_whatsapp" class="text-amber-700 dark:text-amber-300"> (not on WhatsApp)</span><span v-else-if="!l.whatsapp_number" class="text-amber-700 dark:text-amber-300"> (check this number)</span></span>
            <span v-if="!l.send_digest">No weekly update</span>
            <span>{{ l.last_viewed_at ? `Opened ${timeAgo(l.last_viewed_at)}` : 'Not opened yet' }}</span>
            <span v-if="l.last_digest_at">Last email {{ timeAgo(l.last_digest_at) }}</span>
            <span v-if="l.last_whatsapp_at">Last WhatsApp {{ timeAgo(l.last_whatsapp_at) }}</span>
            <span v-if="l.report_sent_at">Report card sent {{ timeAgo(l.report_sent_at) }}</span>
          </p>
        </div>
        <div v-if="!l.revoked_at" class="flex flex-wrap items-center gap-2">
          <button type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="copy(l)">
            <AppIcon name="paperclip" class="w-4 h-4" />{{ copiedId === l.id ? 'Copied' : 'Copy link' }}
          </button>
          <a :href="linkFor(l)" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700">Preview</a>
          <ActionMenu :items="[{ label: 'Edit', icon: 'pencil', run: () => openEdit(l) }, ...(l.not_on_whatsapp ? [{ label: 'Try WhatsApp again', icon: 'send', run: () => backOnWhatsApp(l) }] : []), { label: 'Turn off this link', icon: 'trash', danger: true, divider: true, run: () => revoke(l) }]" />
        </div>
      </li>
      <li v-if="shown.length > limit" class="text-center"><button type="button" class="px-4 py-2 text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="limit += 100">Show more ({{ shown.length - limit }} left)</button></li>
    </ul>

    <ImportParentsModal v-if="importing" @close="importing = false" @imported="importing = false; load()" />
    <ParentWhatsAppList v-if="whatsAppList" :links="whatsAppList" :school="school" :term="kind === 'report' ? report?.name : null" :term-id="kind === 'report' ? report?.id : null" :link-for="linkFor" @close="whatsAppList = null; load()" />

    <!-- Add / edit -->
    <div v-if="editing" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4" role="dialog" aria-modal="true">
      <div class="absolute inset-0 bg-black/50" @click="editing = null"></div>
      <form class="relative w-full sm:max-w-lg max-h-[90dvh] overflow-y-auto rounded-t-3xl sm:rounded-3xl bg-white dark:bg-gray-800 p-6" @submit.prevent="save">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ editing.id ? 'Edit parent' : 'Add a parent or guardian' }}</h2>

        <!-- The learner -->
        <div v-if="!editing.id" class="mt-5">
          <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Learner</label>
          <div v-if="editing.student" class="flex items-center gap-3 rounded-xl border border-indigo-300 dark:border-indigo-700 bg-indigo-50 dark:bg-indigo-900/20 px-3 py-2">
            <span class="flex-1 text-sm"><b>{{ niceName(editing.student.name) }}</b><span class="text-gray-500"> · {{ editing.student.class_label || 'No class' }}</span></span>
            <button type="button" class="text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="editing.student = null">Change</button>
          </div>
          <template v-else>
            <input v-model="studentQuery" type="search" placeholder="Type a name or admission number" class="w-full px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white" @input="findStudents">
            <ul v-if="studentResults.length" class="mt-2 max-h-48 overflow-y-auto rounded-xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
              <li v-for="s in studentResults" :key="s.id">
                <button type="button" class="w-full text-left px-3 py-2 text-sm hover:bg-gray-50 dark:hover:bg-gray-700" @click="editing.student = s">
                  <b class="text-gray-900 dark:text-white">{{ niceName(s.name) }}</b><span class="text-gray-500"> · {{ s.class_label || 'No class' }}<template v-if="s.admission_number"> · {{ s.admission_number }}</template></span>
                </button>
              </li>
            </ul>
            <p v-if="errors.student_id" class="mt-1 text-xs text-rose-600">{{ errors.student_id }}</p>
          </template>
        </div>

        <div class="mt-4 grid sm:grid-cols-2 gap-3">
          <label class="block sm:col-span-2">
            <span class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Parent or guardian's name *</span>
            <input v-model="editing.guardian_name" type="text" maxlength="120" class="w-full px-3 py-2.5 rounded-xl border bg-white dark:bg-gray-900 text-gray-900 dark:text-white" :class="errors.guardian_name ? 'border-rose-400' : 'border-gray-300 dark:border-gray-600'">
            <span v-if="errors.guardian_name" class="mt-1 block text-xs text-rose-600">{{ errors.guardian_name }}</span>
          </label>
          <label class="block">
            <span class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Relationship</span>
            <input v-model="editing.relationship" type="text" maxlength="40" placeholder="e.g. Mother, Uncle" class="w-full px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white">
          </label>
          <label class="block">
            <span class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">WhatsApp number</span>
            <input v-model="editing.guardian_phone" type="tel" maxlength="40" placeholder="e.g. 0772 123456" class="w-full px-3 py-2.5 rounded-xl border bg-white dark:bg-gray-900 text-gray-900 dark:text-white" :class="errors.guardian_phone ? 'border-rose-400' : 'border-gray-300 dark:border-gray-600'">
            <span v-if="errors.guardian_phone" class="mt-1 block text-xs text-rose-600">{{ errors.guardian_phone }}</span>
          </label>
          <label class="block sm:col-span-2">
            <span class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Email</span>
            <input v-model="editing.guardian_email" type="email" maxlength="150" class="w-full px-3 py-2.5 rounded-xl border bg-white dark:bg-gray-900 text-gray-900 dark:text-white" :class="errors.guardian_email ? 'border-rose-400' : 'border-gray-300 dark:border-gray-600'">
            <span v-if="errors.guardian_email" class="mt-1 block text-xs text-rose-600">{{ errors.guardian_email }}</span>
          </label>
          <label class="sm:col-span-2 flex items-center gap-2.5 text-sm text-gray-700 dark:text-gray-200">
            <input v-model="editing.send_digest" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Send the weekly update
          </label>
        </div>

        <div class="mt-6 flex justify-end gap-2">
          <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700" @click="editing = null">Cancel</button>
          <button type="submit" :disabled="saving" class="px-5 py-2 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60">{{ saving ? 'Saving…' : editing.id ? 'Save' : 'Create link' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useConfirmStore } from '@/stores/confirm'
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import ActionMenu from '@/components/ui/ActionMenu.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import { niceName, timeAgo } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import ImportParentsModal from '@/components/admin/ImportParentsModal.vue'
import ParentWhatsAppList from '@/components/admin/ParentWhatsAppList.vue'
const confirmDialog = useConfirmStore()

interface ParentLink {
  id: number
  student_id: number
  student_name: string
  admission_number: string | null
  class_label: string | null
  token: string
  guardian_name: string
  relationship: string | null
  guardian_email: string | null
  guardian_phone: string | null
  send_digest: boolean
  created_at: string
  revoked_at: string | null
  last_viewed_at: string | null
  last_digest_at: string | null
  whatsapp_number: string | null
  not_on_whatsapp: boolean
  last_whatsapp_at: string | null
  week_sent: boolean
  report_term_id: number | null
  report_sent_at: string | null
}
interface StudentHit { id: number; name: string; admission_number: string | null; class_label: string | null }
interface Draft {
  id?: number
  student: StudentHit | null
  guardian_name: string
  relationship: string
  guardian_email: string
  guardian_phone: string
  send_digest: boolean
}

const toast = useToastStore()
const links = ref<ParentLink[]>([])
const loading = ref(true)
const search = ref('')
const filter = ref<string | null>(null)
const sending = ref(false)
const copiedId = ref<number | null>(null)

const limit = ref(100)
const importing = ref(false)
const whatsAppList = ref<ParentLink[] | null>(null)
const school = ref<string | null>(null)
const schoolCode = ref<string | null>(null)
const report = ref<{ id: number; name: string; student_ids: number[] } | null>(null)
const kind = ref<'week' | 'report'>('week')
const alsoEmailed = ref(false)
const sentSoFar = ref(0)

const active = computed(() => links.value.filter(l => !l.revoked_at))
const emailCount = computed(() => active.value.filter(l => l.guardian_email && l.send_digest).length)
// Who still has to hear: the weekly update (unless switched off for them), or the finished report card
const waiting = computed(() => {
  if (kind.value === 'week') return active.value.filter(l => l.send_digest)
  const made = new Set(report.value?.student_ids)
  return active.value.filter(l => made.has(l.student_id) && l.report_term_id !== report.value?.id)
})
const today = (at: string | null) => !!at && Date.now() - new Date(at.replace(' ', 'T') + 'Z').getTime() < 20 * 3600_000
const toEmail = computed(() => waiting.value.filter(l => l.guardian_email && (kind.value === 'report' || !today(l.last_digest_at))))
const toWhatsApp = computed(() => waiting.value.filter(l => l.whatsapp_number && !l.not_on_whatsapp
  && (kind.value === 'report' || (alsoEmailed.value ? !isRecent(l.last_whatsapp_at) : !l.week_sent))
  && (alsoEmailed.value || !l.guardian_email)))
const isRecent = (at: string | null) => !!at && Date.now() - new Date(at.replace(' ', 'T') + 'Z').getTime() < 6 * 86400_000

const statItems = computed<StatItem[]>(() => [
  { label: 'Active links', value: active.value.length, key: 'active', tone: 'indigo' },
  { label: 'Opened', value: active.value.filter(l => l.last_viewed_at).length, key: 'opened', tone: 'indigo', hint: 'at least once' },
  { label: 'Weekly email', value: emailCount.value, key: 'email', tone: 'sky' },
  { label: 'Turned off', value: links.value.length - active.value.length, key: 'off', tone: 'gray' }
])
const shown = computed(() => {
  const q = search.value.trim().toLowerCase()
  return links.value.filter(l => {
    if (filter.value === 'active' && l.revoked_at) return false
    if (filter.value === 'opened' && (l.revoked_at || !l.last_viewed_at)) return false
    if (filter.value === 'email' && (l.revoked_at || !l.guardian_email || !l.send_digest)) return false
    if (filter.value === 'off' && !l.revoked_at) return false
    return !q || [l.student_name, l.guardian_name, l.guardian_email, l.guardian_phone, l.whatsapp_number, l.admission_number].join(' ').toLowerCase().includes(q)
  })
})

const linkFor = (l: ParentLink) => `${window.location.origin}/parent/${l.token}${schoolCode.value ? `?school=${encodeURIComponent(schoolCode.value)}` : ''}`

const load = async () => {
  try {
    const res = await axios.get('/api/admin/parent-links')
    const d = res.data.data
    links.value = d.links || []
    school.value = d.school_name
    schoolCode.value = d.school_code
    report.value = d.report
    if (!d.report) kind.value = 'week'
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not load parent links')
  } finally {
    loading.value = false
  }
}

const backOnWhatsApp = async (l: ParentLink) => {
  try {
    await axios.post('/api/admin/parent-links/whatsapp', { ids: [l.id], state: 'on_whatsapp' })
    l.not_on_whatsapp = false
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not save')
  }
}

const copy = async (l: ParentLink) => {
  try {
    await navigator.clipboard.writeText(linkFor(l))
    copiedId.value = l.id
    setTimeout(() => { if (copiedId.value === l.id) copiedId.value = null }, 2000)
  } catch {
    // No clipboard access (an older browser, or not https): show the link to copy by hand
    await confirmDialog.ask({ title: 'Copy this link', message: 'Select the link and copy it.', value: linkFor(l), optional: true, confirmLabel: 'Done', cancelLabel: 'Close' })
  }
}

// Add / edit
const editing = ref<Draft | null>(null)
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const studentQuery = ref('')
const studentResults = ref<StudentHit[]>([])
let searchTimer: number | undefined

const openNew = () => {
  errors.value = {}
  studentQuery.value = ''
  studentResults.value = []
  editing.value = { student: null, guardian_name: '', relationship: '', guardian_email: '', guardian_phone: '', send_digest: true }
}
const openEdit = (l: ParentLink) => {
  errors.value = {}
  editing.value = {
    id: l.id,
    student: { id: l.student_id, name: l.student_name, admission_number: l.admission_number, class_label: l.class_label },
    guardian_name: l.guardian_name,
    relationship: l.relationship ?? '',
    guardian_email: l.guardian_email ?? '',
    guardian_phone: l.guardian_phone ?? '',
    send_digest: l.send_digest
  }
}
const findStudents = () => {
  window.clearTimeout(searchTimer)
  searchTimer = window.setTimeout(async () => {
    if (studentQuery.value.trim().length < 2) { studentResults.value = []; return }
    try {
      const res = await axios.get('/api/admin/parent-links/students', { params: { q: studentQuery.value.trim() } })
      studentResults.value = res.data.data.students || []
    } catch { studentResults.value = [] }
  }, 250)
}

const save = async () => {
  const d = editing.value
  if (!d) return
  errors.value = {}
  saving.value = true
  const body = { student_id: d.student?.id ?? 0, guardian_name: d.guardian_name, relationship: d.relationship, guardian_email: d.guardian_email, guardian_phone: d.guardian_phone, send_digest: d.send_digest }
  try {
    const res = d.id ? await axios.put(`/api/admin/parent-links/${d.id}`, body) : await axios.post('/api/admin/parent-links', body)
    const link: ParentLink = res.data.data.link
    const i = links.value.findIndex(l => l.id === link.id)
    if (i >= 0) links.value[i] = link
    else links.value.unshift(link)
    editing.value = null
    toast.success(d.id ? 'Saved' : 'Link created - copy it and send it to the parent')
    if (!d.id) copy(link)
  } catch (err: any) {
    if (err.response?.data?.errors) errors.value = err.response.data.errors
    else toast.error(err.response?.data?.message || 'Could not save')
  } finally {
    saving.value = false
  }
}

const revoke = async (l: ParentLink) => {
  if (!await confirmDialog.open({ title: 'Turn off this link', message: `Turn off ${l.guardian_name}'s link? It stops working at once, and nothing more is sent to them.`, confirmLabel: 'Turn off', danger: true })) return
  try {
    await axios.delete(`/api/admin/parent-links/${l.id}`)
    l.revoked_at = new Date().toISOString()
    toast.success('Link turned off')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not turn it off')
  }
}

const sendNow = async () => {
  sending.value = true
  sentSoFar.value = 0
  try {
    // a batch at a time, so a big school never runs out of time
    const r = { sent: 0, failed: 0 }
    let after: number | null = 0
    while (after !== null) {
      const res: any = await axios.post('/api/admin/parent-links/send', { site_url: window.location.origin, kind: kind.value, term_id: report.value?.id, after })
      const d: { sent: number; failed: number; next: number | null } = res.data.data
      r.sent += d.sent
      r.failed += d.failed
      sentSoFar.value = r.sent
      after = d.next
    }
    if (r.failed && !r.sent) toast.error(`${r.failed} could not be sent - check the server's email settings`)
    else toast.success(`${r.sent} sent${r.failed ? `, ${r.failed} failed` : ''}`)
    await load()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not send')
  } finally {
    sending.value = false
  }
}

watch([search, filter], () => { limit.value = 100 })
watch(() => editing.value?.student, s => { if (s && editing.value && !editing.value.id) studentResults.value = [] })
onMounted(load)
</script>
