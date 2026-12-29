<template>
  <!-- The teacher's marking guide, beside the answer being marked -->
  <details v-if="shown.length" open class="rounded-xl border border-violet-200 dark:border-violet-800 bg-violet-50/60 dark:bg-violet-900/15 px-3.5 py-2.5">
    <summary class="cursor-pointer text-sm font-bold text-violet-800 dark:text-violet-200">Marking guide</summary>
    <p v-for="(g, i) in shown" :key="i" class="mt-1.5 text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line break-words"><b v-if="g.label" class="font-semibold">{{ g.label }} </b>{{ g.text }}</p>
  </details>
</template>

<script setup lang="ts">
import { computed } from 'vue'

export interface Guide { label: string; text: string }
const props = defineProps<{ guides: (Guide | { label: string; text?: string | null })[] }>()
const shown = computed(() => props.guides.filter(g => (g.text || '').trim()))
</script>
