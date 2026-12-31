<template>
  <!-- Zoom in the full screen (Read Mode), where the bar with the usual zoom buttons is hidden.
       A slim column under Exit, over the page's margin: the top of an eNote page has its own
       buttons. Tapping the percentage goes back to normal. -->
  <div class="fixed top-[3.25rem] right-2 sm:top-14 sm:right-4 z-50 flex flex-col items-center rounded-full bg-gray-900/55 text-white shadow-lg" role="group" aria-label="Zoom">
    <button type="button" class="zoom-btn" :disabled="zoom >= MAX_ZOOM" title="Zoom in" aria-label="Zoom in" @click="$emit('in')">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M12 5v14M5 12h14"></path></svg>
    </button>
    <button
      v-if="zoom > MIN_ZOOM"
      type="button"
      class="w-10 h-6 text-center text-[11px] font-semibold tabular-nums"
      title="Back to normal size"
      :aria-label="`${percent}%, back to normal size`"
      @click="$emit('reset')"
    >{{ percent }}%</button>
    <button type="button" class="zoom-btn" :disabled="zoom <= MIN_ZOOM" title="Zoom out" aria-label="Zoom out" @click="$emit('out')">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M5 12h14"></path></svg>
    </button>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { MAX_ZOOM, MIN_ZOOM } from '@/composables/useBookZoom'

const props = defineProps<{ zoom: number }>()
defineEmits<{ in: []; out: []; reset: [] }>()
const percent = computed(() => Math.round(props.zoom * 100))
</script>

<style scoped>
.zoom-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 36px;
  border-radius: 9999px;
}
.zoom-btn:hover:not(:disabled) { background-color: rgb(255 255 255 / 0.15); }
.zoom-btn:disabled { opacity: 0.4; }
</style>
