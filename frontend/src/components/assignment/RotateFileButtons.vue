<template>
  <!-- Turn a learner's handed-in photo a quarter turn (a page photographed sideways). The picture
       is saved turned, with every mark on it, so everyone sees it upright from then on. -->
  <div class="rotate-file-buttons" :class="{ 'rotate-file-buttons--compact': compact }" role="group" aria-label="Turn the picture">
    <button type="button" class="rotate-file-buttons__btn" :disabled="busy" title="Turn left" aria-label="Turn the picture left" @click="emit('rotate', 'left')">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4v6h6" /><path d="M3.5 15a9 9 0 1 0 2.1-9.4L3 10" /></svg>
      <span v-if="!compact">Turn left</span>
    </button>
    <button type="button" class="rotate-file-buttons__btn" :disabled="busy" title="Turn right" aria-label="Turn the picture right" @click="emit('rotate', 'right')">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 4v6h-6" /><path d="M20.5 15a9 9 0 1 1-2.1-9.4L21 10" /></svg>
      <span v-if="!compact">Turn right</span>
    </button>
    <span v-if="busy && !compact" class="rotate-file-buttons__busy">Turning...</span>
  </div>
</template>

<script setup lang="ts">
defineProps<{ busy?: boolean; compact?: boolean }>()
const emit = defineEmits<{ (e: 'rotate', direction: 'left' | 'right'): void }>()
</script>

<style scoped>
.rotate-file-buttons {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.rotate-file-buttons--compact {
  flex-wrap: nowrap;
  gap: 4px;
}
.rotate-file-buttons--compact .rotate-file-buttons__btn {
  padding: 6px;
}
.rotate-file-buttons__btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  border-radius: 8px;
  border: 1px solid #d1d5db;
  background: #fff;
  color: #374151;
  font-size: 12px;
  font-weight: 600;
  line-height: 1;
}
.rotate-file-buttons__btn:hover:not(:disabled) {
  background: #f3f4f6;
}
.rotate-file-buttons__btn:disabled {
  opacity: 0.5;
  cursor: wait;
}
.rotate-file-buttons__btn svg {
  width: 15px;
  height: 15px;
}
.rotate-file-buttons__busy {
  font-size: 12px;
  color: #6b7280;
}
:global(html.dark) .rotate-file-buttons__btn {
  background: #1f2937;
  border-color: #4b5563;
  color: #e5e7eb;
}
:global(html.dark) .rotate-file-buttons__btn:hover:not(:disabled) {
  background: #374151;
}
</style>
