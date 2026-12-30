<template>
  <!-- A new version of Tusome is ready (utils/appUpdate.ts): it loads on the next page change by
       itself; this bar lets someone who stays on one page take it now. -->
  <Transition name="update-bar">
    <div v-if="updateReady && calls.phase === 'idle'" class="fixed left-1/2 -translate-x-1/2 bottom-4 z-[10000] max-w-[calc(100vw-2rem)] print:hidden" role="status">
      <div class="flex items-center gap-3 pl-4 pr-1.5 py-1.5 rounded-full bg-gray-900 text-white shadow-lg ring-1 ring-white/10 text-sm">
        <span class="truncate">Tusome has been updated</span>
        <button type="button" class="flex-shrink-0 px-3 py-1 rounded-full bg-white text-gray-900 text-xs font-bold hover:bg-indigo-50" @click="applyUpdate()">Refresh</button>
      </div>
    </div>
  </Transition>
</template>

<script setup lang="ts">
import { updateReady, applyUpdate } from '@/utils/appUpdate'
import { calls } from '@/composables/useCalls'
</script>

<style scoped>
.update-bar-enter-active, .update-bar-leave-active { transition: opacity 0.25s ease, transform 0.25s ease; }
.update-bar-enter-from, .update-bar-leave-to { opacity: 0; transform: translate(-50%, 12px); }
</style>
