<template>
  <Teleport to="body">
    <div v-if="reading.open" class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center bg-black/40 sm:p-4" @click.self="reading.open = false" @keydown.esc="reading.open = false">
      <div ref="box" role="dialog" aria-modal="true" aria-labelledby="reading-title" tabindex="-1" class="w-full sm:max-w-md max-h-[88vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 outline-none">
        <div class="flex items-center justify-between gap-3 mb-4">
          <h2 id="reading-title" class="text-base font-bold text-gray-900 dark:text-white">Easy reading</h2>
          <button type="button" class="px-3 py-1.5 -mr-2 rounded-lg text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-gray-100 dark:hover:bg-gray-700" @click="reading.open = false">Done</button>
        </div>
        <ReadingPanel />
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import ReadingPanel from '@/components/common/ReadingPanel.vue'
import { useReadingStore } from '@/stores/reading'

const reading = useReadingStore()
const box = ref<HTMLElement | null>(null)
watch(() => reading.open, async open => { if (open) { await nextTick(); box.value?.focus() } })
</script>
