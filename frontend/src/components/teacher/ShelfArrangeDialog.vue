<!--
  Arrange a shelf of the teacher's eNotes: move each book up or down (top = first on the shelf,
  left), then Save - students see the same order. "Use topic order" goes back to the default, which
  follows the syllabus (backend Utils/ENoteShelf.php).
-->
<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-slate-900/50 p-0 sm:p-4" @click.self="$emit('close')">
      <div class="w-full sm:max-w-lg max-h-[90dvh] flex flex-col rounded-t-3xl sm:rounded-2xl bg-white dark:bg-gray-800 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="arrange-title">
        <div class="px-5 pt-5 pb-3 border-b border-gray-100 dark:border-gray-700">
          <h2 id="arrange-title" class="text-base font-semibold text-gray-900 dark:text-white">Arrange {{ shelfName }}</h2>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">The top one stands first on the shelf, on the left. Students see the same order.</p>
        </div>

        <ol class="flex-1 overflow-y-auto px-3 py-2">
          <li
            v-for="(book, i) in list"
            :key="book.topic.id"
            class="flex items-center gap-3 px-2 py-2 rounded-xl"
            :class="moved === book.topic.id ? 'bg-indigo-50 dark:bg-indigo-900/30' : ''"
          >
            <span class="w-7 h-7 flex-shrink-0 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-semibold flex items-center justify-center">{{ i + 1 }}</span>
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ book.topic.title }}</p>
              <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ book.copies.length > 1 ? `${book.copies.length} streams` : classLabel(book.topic) }}</p>
            </div>
            <button type="button" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700 disabled:opacity-30" :disabled="i === 0" :aria-label="`Move ${book.topic.title} up`" @click="move(i, -1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 15 7-7 7 7" /></svg>
            </button>
            <button type="button" class="w-8 h-8 rounded-lg flex items-center justify-center text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700 disabled:opacity-30" :disabled="i === list.length - 1" :aria-label="`Move ${book.topic.title} down`" @click="move(i, 1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" /></svg>
            </button>
          </li>
        </ol>

        <div class="px-5 py-4 border-t border-gray-100 dark:border-gray-700 flex flex-wrap items-center gap-2">
          <button type="button" class="mr-auto text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:underline disabled:opacity-50" :disabled="saving" title="Put this shelf back in the order of the syllabus topics" @click="save(true)">Use topic order</button>
          <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="$emit('close')">Cancel</button>
          <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-60" :disabled="saving" @click="save(false)">{{ saving ? 'Saving…' : 'Save order' }}</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import type { ENoteTopic } from '@/types/enotes'

interface Book { topic: ENoteTopic; copies: ENoteTopic[] }

const props = defineProps<{ shelfName: string; books: Book[]; classLabel: (t: ENoteTopic) => string }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'saved'): void }>()
const toast = useToastStore()

const list = ref<Book[]>([...props.books])
const moved = ref<number | null>(null)
const saving = ref(false)

function move(i: number, by: number) {
  const j = i + by
  if (j < 0 || j >= list.value.length) return
  const next = [...list.value]
  ;[next[i], next[j]] = [next[j], next[i]]
  list.value = next
  moved.value = next[j].topic.id
}

async function save(reset: boolean) {
  saving.value = true
  try {
    const r = await axios.post('/api/teacher/enotes/topics/shelf-order', {
      books: list.value.map(b => b.copies.map(c => c.id)),
      reset,
    })
    toast.success(r.data?.message || 'Saved')
    emit('saved')
    emit('close')
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not save the order')
  } finally {
    saving.value = false
  }
}
</script>
