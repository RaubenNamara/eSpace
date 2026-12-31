<template>
  <!-- Parents' numbers and emails from the school's own Excel list. The list is checked first, and
       nothing is saved until the super admin has seen what each row will do. -->
  <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4" role="dialog" aria-modal="true" aria-label="Import parents">
    <div class="absolute inset-0 bg-black/50" @click="!busy && $emit('close')"></div>
    <div class="relative w-full sm:max-w-3xl max-h-[92dvh] flex flex-col rounded-t-3xl sm:rounded-3xl bg-white dark:bg-gray-800">
      <div class="p-5 pb-3 flex items-start gap-3">
        <div class="flex-1">
          <h2 class="text-lg font-bold text-gray-900 dark:text-white">Import parents from Excel</h2>
          <p class="text-sm text-gray-600 dark:text-gray-300">{{ rows ? `${fileName} · ${rows.length} rows` : 'One row for each parent. Nothing is saved until you confirm.' }}</p>
        </div>
        <button type="button" aria-label="Close" class="px-2 text-2xl leading-none text-gray-500 hover:text-gray-700 dark:text-gray-300 dark:hover:text-white" :disabled="busy" @click="$emit('close')">&times;</button>
      </div>

      <div class="px-5 overflow-y-auto flex-1">
        <template v-if="!rows">
          <ul class="list-disc pl-5 space-y-1 text-sm text-gray-700 dark:text-gray-200">
            <li>The list must have the learner's <b>admission number</b>, and a <b>phone number</b> or an <b>email</b>.</li>
            <li>The parent's name, relationship and learner's name are optional. With the learner's name, Tusome also checks that the number belongs to that learner.</li>
            <li>You can use your own list: the columns can be in any order.</li>
          </ul>
          <div class="mt-4 rounded-2xl border-2 border-dashed border-gray-300 dark:border-gray-600 p-8 text-center" @dragover.prevent @drop.prevent="onDrop">
            <label class="inline-flex cursor-pointer px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 focus-within:ring-2 focus-within:ring-indigo-400">
              {{ busy ? 'Checking the list…' : 'Choose the Excel file' }}
              <input type="file" accept=".xlsx,.xls,.csv" class="sr-only" :disabled="busy" @change="onPick">
            </label>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">or drop it here</p>
            <button type="button" class="mt-3 text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:underline" @click="template">Download an empty list to fill in</button>
          </div>
          <p v-if="error" class="mt-3 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ error }}</p>
        </template>

        <template v-else>
          <div class="flex flex-wrap gap-2">
            <button v-for="t in tabs" :key="t.key" type="button" class="px-3 py-1.5 rounded-xl text-sm font-semibold border" :aria-pressed="tab === t.key"
              :class="tab === t.key ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200'" @click="tab = t.key">{{ t.label }} {{ counts[t.key] }}</button>
          </div>
          <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-700">
            <li v-for="r in listed" :key="r.row" class="py-2.5 flex gap-3 text-sm">
              <span class="w-14 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400 pt-0.5">Row {{ r.row }}</span>
              <span class="min-w-0 flex-1">
                <span class="block text-gray-900 dark:text-white"><b>{{ r.guardian_name || 'Parent' }}</b> for {{ r.student_name ? niceName(r.student_name) : r.admission_number || 'nobody' }}<template v-if="r.class_label"> · {{ r.class_label }}</template></span>
                <span class="block text-xs text-gray-600 dark:text-gray-300 break-words">{{ [r.admission_number, r.phone, r.email].filter(Boolean).join(' · ') }}</span>
                <span v-if="r.note" class="block text-xs" :class="r.status === 'error' ? 'text-rose-700 dark:text-rose-300' : 'text-amber-700 dark:text-amber-300'">{{ r.note }}</span>
              </span>
            </li>
          </ul>
          <p v-if="!listed.length" class="py-6 text-center text-sm text-gray-600 dark:text-gray-300">None.</p>
          <p v-else-if="inTab.length > listed.length" class="py-3 text-xs text-gray-600 dark:text-gray-300">Showing the first {{ listed.length }} of {{ inTab.length }}.</p>
        </template>
      </div>

      <div class="p-5 flex flex-wrap justify-end gap-2">
        <button v-if="rows && counts.error" type="button" class="mr-auto px-4 py-2 rounded-xl text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-gray-100 dark:hover:bg-gray-700" @click="downloadProblems">Download the problems</button>
        <button v-if="rows" type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700" :disabled="busy" @click="rows = null">Choose another file</button>
        <button v-if="rows" type="button" class="px-5 py-2 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60" :disabled="busy || !toSave" @click="confirm">{{ busy ? 'Saving…' : `Save ${toSave} ${toSave === 1 ? 'parent' : 'parents'}` }}</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import axios from 'axios'
import { niceName } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { readParentSheet, type ParentSheetRow } from '@/utils/parentSheet'

type Status = 'new' | 'update' | 'same' | 'error'
interface PlanRow { row: number; admission_number: string; student_name: string; class_label: string | null; guardian_name: string; phone: string | null; email: string | null; status: Status; note: string }

const emit = defineEmits<{ close: []; imported: [] }>()
const toast = useToastStore()
const busy = ref(false)
const error = ref('')
const fileName = ref('')
const rows = ref<ParentSheetRow[] | null>(null)
const plan = ref<PlanRow[]>([])
const counts = ref<Record<Status, number>>({ new: 0, update: 0, same: 0, error: 0 })
const tab = ref<Status>('new')
const tabs: { key: Status; label: string }[] = [
  { key: 'new', label: 'New' }, { key: 'update', label: 'Changed' }, { key: 'same', label: 'No change' }, { key: 'error', label: 'Problems' }
]
const inTab = computed(() => plan.value.filter(r => r.status === tab.value))
const listed = computed(() => inTab.value.slice(0, 200))
const toSave = computed(() => counts.value.new + counts.value.update)

const onDrop = (e: DragEvent) => { const f = e.dataTransfer?.files?.[0]; if (f && !busy.value) read(f) }
const onPick = (e: Event) => {
  const input = e.target as HTMLInputElement
  const f = input.files?.[0]
  input.value = ''
  if (f) read(f)
}

const read = async (file: File) => {
  error.value = ''
  busy.value = true
  try {
    let found: ParentSheetRow[] | null = null
    try {
      const XLSX = await import('xlsx')
      const wb = XLSX.read(await file.arrayBuffer(), { type: 'array' })
      for (const name of wb.SheetNames) {
        // raw: a phone number stays 772123456 instead of becoming 7.72E+08; blankrows keeps the row numbers right
        found = readParentSheet(XLSX.utils.sheet_to_json<unknown[]>(wb.Sheets[name], { header: 1, raw: true, defval: '', blankrows: true }))
        if (found) break
      }
    } catch {
      error.value = 'That file could not be opened. Save it as an Excel file (.xlsx) and try again.'
      return
    }
    if (!found) { error.value = 'No list was found. One row must have the headings: Admission number, and Phone or Email.'; return }
    if (!found.length) { error.value = 'The list has headings but no rows under them.'; return }
    const res = await axios.post('/api/admin/parent-links/import', { rows: found, confirm: false })
    plan.value = res.data.data.rows
    counts.value = res.data.data.counts
    tab.value = counts.value.error ? 'error' : counts.value.new ? 'new' : counts.value.update ? 'update' : 'same'
    fileName.value = file.name
    rows.value = found
  } catch (err: any) {
    error.value = err.response?.data?.message || 'The list could not be checked. Check your connection and try again.'
  } finally {
    busy.value = false
  }
}

const confirm = async () => {
  busy.value = true
  try {
    const res = await axios.post('/api/admin/parent-links/import', { rows: rows.value, confirm: true })
    const d = res.data.data.done
    toast.success(`${d.new} added, ${d.update} updated`)
    emit('imported')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'The list was not saved. Try again.')
  } finally {
    busy.value = false
  }
}

const save = async (cells: (string | number)[][], name: string) => {
  const XLSX = await import('xlsx')
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(cells), 'Parents')
  XLSX.writeFile(wb, name)
}
const template = () => save([['Admission number', 'Student name', 'Parent name', 'Relationship', 'Phone', 'Email']], 'parents.xlsx')
const downloadProblems = () => save([
  ['Row', 'Admission number', 'Student name', 'Parent name', 'Problem'],
  ...plan.value.filter(r => r.status === 'error').map(r => [r.row, r.admission_number, r.student_name, r.guardian_name, r.note])
], 'parents-problems.xlsx')
</script>
