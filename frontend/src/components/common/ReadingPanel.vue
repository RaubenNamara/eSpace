<template>
  <!-- Easy reading: larger text, stronger contrast, more space. Used in Settings and in the window
       that opens from the profile menu. Every choice shows at once. -->
  <div>
    <fieldset>
      <legend class="text-sm font-semibold text-gray-900 dark:text-white">Text size</legend>
      <div class="mt-2 grid grid-cols-3 gap-2">
        <button
          v-for="s in SIZES" :key="s.key" type="button" :aria-pressed="reading.settings.text_size === s.key"
          class="min-w-0 rounded-xl border-2 px-2 py-3 flex flex-col items-center justify-end gap-1"
          :class="reading.settings.text_size === s.key ? 'border-indigo-600 bg-indigo-50 dark:bg-indigo-900/40 dark:border-indigo-400' : 'border-gray-200 dark:border-gray-600'"
          @click="save({ text_size: s.key })"
        >
          <!-- fixed on purpose: each shows its own size -->
          <span class="font-bold leading-none text-gray-900 dark:text-white" :style="{ fontSize: s.px }" aria-hidden="true">Aa</span>
          <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">{{ s.label }}</span>
        </button>
      </div>
    </fieldset>

    <label v-for="o in SWITCHES" :key="o.key" class="mt-4 flex items-start gap-3 cursor-pointer">
      <input type="checkbox" role="switch" class="mt-0.5 w-5 h-5 rounded border-gray-400 text-indigo-600 focus:ring-indigo-500 flex-shrink-0" :checked="reading.settings[o.key]" @change="save({ [o.key]: ($event.target as HTMLInputElement).checked })">
      <span><span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ o.label }}</span><span class="block text-sm text-gray-600 dark:text-gray-300">{{ o.hint }}</span></span>
    </label>

    <p class="mt-4 rounded-xl border border-gray-200 dark:border-gray-600 p-3 text-sm text-gray-700 dark:text-gray-200">Plants make their own food from sunlight, water and air. This is how your text looks now.</p>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
      <p class="text-xs text-gray-600 dark:text-gray-300" role="status">{{ note }}</p>
      <button v-if="isChanged" type="button" class="text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="save({ text_size: 'normal', contrast: false, spacing: false })">Back to normal</button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useReadingStore, type Reading, type TextSize } from '@/stores/reading'

const reading = useReadingStore()
const SIZES: { key: TextSize; label: string; px: string }[] = [{ key: 'normal', label: 'Normal', px: '16px' }, { key: 'large', label: 'Large', px: '22px' }, { key: 'largest', label: 'Largest', px: '29px' }]
const SWITCHES: { key: 'contrast' | 'spacing'; label: string; hint: string }[] = [
  { key: 'contrast', label: 'Stronger contrast', hint: 'Darker words, plain backgrounds and clear edges.' },
  { key: 'spacing', label: 'More space', hint: 'Letters, words and lines sit further apart.' }
]
const isChanged = computed(() => reading.settings.text_size !== 'normal' || reading.settings.contrast || reading.settings.spacing)
const note = ref('Saved to your account, so it follows you to any phone or computer.')
const save = async (change: Partial<Reading>) => {
  note.value = (await reading.set(change)) ? 'Saved to your account.' : 'Works on this device, but it could not be saved to your account. Try again when you have internet.'
}
</script>
