<template>
  <!-- Shown over the assistant's frame when Tusome AI has not answered, instead of a blank or grey
       browser page. If it does answer later, the card goes away by itself. -->
  <div class="absolute inset-0 z-10 flex items-center justify-center p-4 bg-cream-100 dark:bg-gray-950" role="alert">
    <div class="clay-card w-full max-w-md rounded-2xl">
      <EmptyState
        :card="false"
        icon="warning"
        tone="amber"
        :title="`${name} is not answering`"
        message="Check your internet, then try again. If your internet is fine, the assistant may be resting for a few minutes. Your notes, books and assessments still work."
      >
        <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="$emit('retry')">Try again</button>
        <button v-if="closable" type="button" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600" @click="$emit('close')">Close</button>
      </EmptyState>
    </div>
  </div>
</template>

<script setup lang="ts">
import EmptyState from '@/components/ui/EmptyState.vue'

defineProps<{ name: string; closable?: boolean }>()
defineEmits<{ retry: []; close: [] }>()
</script>
