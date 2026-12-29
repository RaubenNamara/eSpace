<template>
  <!-- Optional: a Word document with notes already written, opened into this topic's pages -->
  <div class="rounded-lg border border-dashed border-indigo-300 dark:border-indigo-700 bg-indigo-50/50 dark:bg-indigo-900/10 p-4">
    <p class="text-sm font-medium text-gray-800 dark:text-gray-100">Already have these notes in Word?</p>
    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
      Upload the Word document (.docx). Its notes open in the editor for this topic, ready for you to check and edit.
    </p>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-indigo-300 dark:border-indigo-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-medium text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-900/30">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" /></svg>
        {{ modelValue ? 'Choose another' : 'Upload Word document' }}
        <input type="file" :accept="WORD_ACCEPT" class="sr-only" @change="onPick">
      </label>
      <span v-if="modelValue" class="inline-flex min-w-0 items-center gap-1.5 text-sm text-gray-700 dark:text-gray-200">
        <span class="truncate max-w-[16rem]">{{ modelValue.name }}</span>
        <button type="button" class="p-1 text-gray-400 hover:text-red-600" title="Don't use this document" @click="clear">
          <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
      </span>
    </div>
    <p v-if="problem" class="mt-2 text-xs text-red-600 dark:text-red-400">{{ problem }}</p>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { WORD_ACCEPT, wordFileProblem } from '@/utils/wordImport'

defineProps<{ modelValue: File | null }>()
const emit = defineEmits<{ 'update:modelValue': [File | null] }>()
const problem = ref('')

const onPick = (e: Event) => {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  problem.value = wordFileProblem(file) || ''
  emit('update:modelValue', problem.value ? null : file)
}
const clear = () => {
  problem.value = ''
  emit('update:modelValue', null)
}
</script>
