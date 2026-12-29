<template>
  <!-- The optional marking guide of a question or one of its parts: closed until it's wanted -->
  <div class="rounded-lg border border-violet-200 dark:border-violet-800 bg-violet-50/50 dark:bg-violet-900/10">
    <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-left" :aria-expanded="open" @click="open = !open">
      <span class="flex-1 min-w-0 text-sm font-semibold text-violet-800 dark:text-violet-200">
        Marking guide <span class="font-normal text-gray-500 dark:text-gray-400">(optional{{ !open && hasText ? ', written' : '' }})</span>
      </span>
      <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
    </button>
    <div v-if="open" class="px-3 pb-3">
      <textarea
        :value="modelValue || ''"
        :rows="rows"
        maxlength="10000"
        :aria-label="label"
        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-violet-500 dark:bg-gray-700 dark:text-white text-sm resize-y"
        :placeholder="'What earns the marks, one point on each line. For example:\nNames two causes of soil erosion (2 marks)\nExplains how each one happens (2 marks)'"
        @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
      ></textarea>
      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Only teachers see this. It shows beside each answer while marking, and the AI can mark typed answers with it if you allow it.</p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'

const props = withDefaults(defineProps<{ modelValue?: string | null; label?: string; rows?: number }>(), { modelValue: '', label: 'Marking guide', rows: 5 })
defineEmits<{ 'update:modelValue': [value: string] }>()
const hasText = computed(() => !!(props.modelValue || '').trim())
const open = ref(hasText.value)
</script>
