<template>
  <!-- Messages to send by hand: each tap opens WhatsApp with the message written, and the super
       admin presses send there. One message per phone number, even for a parent of three. -->
  <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4" role="dialog" aria-modal="true" aria-label="Send on WhatsApp">
    <div class="absolute inset-0 bg-black/50" @click="$emit('close')"></div>
    <div class="relative w-full sm:max-w-2xl h-[92dvh] sm:h-[85dvh] flex flex-col rounded-t-3xl sm:rounded-3xl bg-white dark:bg-gray-800">
      <div class="p-5 pb-3">
        <div class="flex items-start gap-3">
          <div class="flex-1">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">Send on WhatsApp</h2>
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ term ? `Report card, ${term}` : 'Weekly update' }} · {{ done }} of {{ groups.length }} done</p>
          </div>
          <button type="button" aria-label="Close" class="px-2 text-2xl leading-none text-gray-500 hover:text-gray-700 dark:text-gray-300 dark:hover:text-white" @click="$emit('close')">&times;</button>
        </div>
        <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">Tap <b>Open WhatsApp</b>, press send there, then come back for the next parent.</p>
        <label class="mt-3 block">
          <span class="sr-only">Class</span>
          <select v-model="klass" class="w-full sm:w-60 px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm text-gray-900 dark:text-white">
            <option value="">All classes</option>
            <option v-for="c in classes" :key="c" :value="c">{{ c }}</option>
          </select>
        </label>
      </div>
      <ul class="px-5 flex-1 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700">
        <li v-for="g in listed" :key="g.number" class="py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
          <div class="min-w-0 flex-1 basis-52">
            <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ g.name }} <span class="font-normal text-gray-500 dark:text-gray-400">+{{ g.number }}</span></p>
            <p class="text-xs text-gray-600 dark:text-gray-300">{{ g.links.map(l => niceName(l.student_name) + (l.class_label ? ` (${l.class_label})` : '')).join(', ') }}</p>
          </div>
          <template v-if="state[g.number] === 'sent'">
            <span class="inline-flex items-center gap-1 text-sm font-semibold text-emerald-700 dark:text-emerald-300"><AppIcon name="check" class="w-4 h-4" />Opened</span>
            <button type="button" class="px-2.5 py-1.5 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700" @click="mark(g, 'undo')">Not sent</button>
            <button type="button" class="px-2.5 py-1.5 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700" @click="mark(g, 'not_on_whatsapp')">Not on WhatsApp</button>
          </template>
          <span v-else-if="state[g.number] === 'not_on_whatsapp'" class="text-sm text-amber-700 dark:text-amber-300">Not on WhatsApp</span>
          <button v-else type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="open(g)">Open WhatsApp</button>
        </li>
        <li v-if="inClass.length > listed.length" class="py-4 text-center"><button type="button" class="text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="limit += 60">Show more</button></li>
      </ul>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import axios from 'axios'
import AppIcon from '@/components/common/AppIcon.vue'
import { niceName } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { parentMessage, whatsappUrl } from '@/utils/parentSheet'

interface Link { id: number; student_name: string; class_label: string | null; guardian_name: string; whatsapp_number: string | null }
interface Group { number: string; name: string; links: Link[] }
type State = 'sent' | 'undo' | 'not_on_whatsapp'

const props = defineProps<{ links: Link[]; school: string | null; term?: string | null; termId?: number | null; linkFor: (l: any) => string }>()
defineEmits<{ close: [] }>()
const toast = useToastStore()

// Taken once, as the list opens: a parent who is done stays in place instead of jumping away
const groups: Group[] = (() => {
  const by = new Map<string, Group>()
  for (const l of props.links) {
    if (!l.whatsapp_number) continue
    const g = by.get(l.whatsapp_number)
    if (g) g.links.push(l)
    else by.set(l.whatsapp_number, { number: l.whatsapp_number, name: l.guardian_name, links: [l] })
  }
  const label = (g: Group) => g.links[0].class_label ?? '~'
  return [...by.values()].sort((a, b) => label(a).localeCompare(label(b), undefined, { numeric: true }) || a.name.localeCompare(b.name))
})()
const classes = [...new Set(groups.flatMap(g => g.links.map(l => l.class_label)).filter((c): c is string => !!c))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }))
const klass = ref('')
const limit = ref(60)
const inClass = computed(() => groups.filter(g => !klass.value || g.links.some(l => l.class_label === klass.value)))
const listed = computed(() => inClass.value.slice(0, limit.value))
const state = reactive<Record<string, State | undefined>>({})
const done = computed(() => groups.filter(g => state[g.number]).length)

const mark = async (g: Group, s: State) => {
  const before = state[g.number]
  state[g.number] = s === 'undo' ? undefined : s
  try {
    await axios.post('/api/admin/parent-links/whatsapp', { ids: g.links.map(l => l.id), state: s, kind: props.term ? 'report' : 'week', term_id: props.termId })
  } catch (err: any) {
    state[g.number] = before
    toast.error(err.response?.data?.message || 'That was not saved. Check your connection.')
  }
}

const open = (g: Group) => {
  const text = parentMessage({
    school: props.school,
    guardian: g.name,
    term: props.term,
    children: g.links.map(l => ({ first_name: l.student_name.split(' ')[0], link: props.linkFor(l) }))
  })
  // the same tab every time, so fifty parents don't leave fifty tabs
  const w = window.open(whatsappUrl(g.number, text), 'tusome-whatsapp')
  if (!w) { toast.error('Your browser blocked WhatsApp. Allow pop-ups for Tusome and try again.'); return }
  try { w.opener = null } catch { /* already on WhatsApp's site */ }
  mark(g, 'sent')
}
</script>
