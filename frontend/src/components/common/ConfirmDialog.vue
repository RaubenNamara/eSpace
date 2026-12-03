<template>
  <Transition name="confirm-fade">
    <div
      v-if="confirmStore.visible && confirmStore.options"
      class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-[9999] p-4"
      @click.self="confirmStore.resolve(false)"
      @keydown.esc="confirmStore.resolve(false)"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full p-6" :class="confirmStore.input?.multiline ? 'max-w-md' : 'max-w-sm'">
        <div class="flex items-start gap-3 mb-4">
          <div
            class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0"
            :class="confirmStore.options.danger ? 'bg-red-100 dark:bg-red-900/30' : 'bg-indigo-100 dark:bg-indigo-900/30'"
          >
            <svg
              class="w-5 h-5"
              :class="confirmStore.options.danger ? 'text-red-600 dark:text-red-400' : 'text-indigo-600 dark:text-indigo-400'"
              fill="none" stroke="currentColor" viewBox="0 0 24 24"
            >
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"></path>
            </svg>
          </div>
          <div class="min-w-0 pt-1">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ confirmStore.options.title }}</h3>
          </div>
        </div>

        <p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line" :class="confirmStore.input ? 'mb-3' : 'mb-6'">{{ confirmStore.options.message }}</p>
        <textarea
          v-if="confirmStore.input?.multiline"
          v-model="confirmStore.text"
          rows="4"
          maxlength="500"
          :placeholder="confirmStore.input.placeholder"
          class="w-full mb-6 px-3 py-2 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 resize-none"
          autofocus
        ></textarea>
        <input
          v-else-if="confirmStore.input"
          v-model="confirmStore.text"
          type="text"
          :placeholder="confirmStore.input.placeholder"
          class="w-full mb-6 px-3 py-2 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
          autofocus
          @keydown.enter="(confirmStore.input.optional || confirmStore.text.trim()) && confirmStore.resolve(true)"
        >

        <div class="flex justify-end gap-3">
          <!-- an empty cancelLabel makes it a plain message with one button -->
          <button
            v-if="confirmStore.options.cancelLabel"
            @click="confirmStore.resolve(false)"
            class="btn-secondary"
          >
            {{ confirmStore.options.cancelLabel }}
          </button>
          <button
            @click="confirmStore.resolve(true)"
            :class="confirmStore.options.danger ? 'btn-danger' : 'btn-primary'"
            :disabled="!!confirmStore.input && !confirmStore.input.optional && !confirmStore.text.trim()"
            :autofocus="!confirmStore.input"
          >
            {{ confirmStore.options.confirmLabel }}
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>

<script setup lang="ts">
import { useConfirmStore } from '@/stores/confirm'

const confirmStore = useConfirmStore()
</script>

<style scoped>
.confirm-fade-enter-active,
.confirm-fade-leave-active {
  transition: opacity 0.15s ease;
}
.confirm-fade-enter-from,
.confirm-fade-leave-to {
  opacity: 0;
}
</style>
