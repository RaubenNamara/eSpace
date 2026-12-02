<template>
  <div class="flex items-center gap-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-2.5 py-1.5">
    <button
      type="button"
      role="switch"
      :aria-checked="voiceOn"
      :title="voiceOn ? 'Steps are read aloud, with lab sounds. Click to turn off.' : 'Voice and lab sounds are off. Click to turn on.'"
      class="flex flex-1 items-center gap-2 min-w-0 text-left"
      @click="setVoiceOn(!voiceOn)"
    >
      <span class="text-base leading-none" aria-hidden="true">{{ voiceOn ? '&#128266;' : '&#128263;' }}</span>
      <span class="flex-1 min-w-0">
        <span class="block text-xs font-semibold text-gray-700 dark:text-gray-200">Voice</span>
        <span class="block text-[10px] text-gray-500 dark:text-gray-400 truncate">{{ voiceOn ? 'Reading steps aloud' : 'Off' }}</span>
      </span>
      <span
        class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors"
        :class="voiceOn ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'"
      >
        <span
          class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform"
          :class="voiceOn ? 'translate-x-[18px]' : 'translate-x-0.5'"
        ></span>
      </span>
    </button>
    <button
      v-if="voiceOn && canRepeat"
      type="button"
      title="Read this step again"
      class="flex-shrink-0 px-2 py-1 rounded-lg text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-900/30 hover:bg-indigo-100 dark:hover:bg-indigo-900/50"
      @click="$emit('repeat')"
    >&#8635; Repeat</button>
  </div>
</template>

<script setup lang="ts">
import { voiceOn, setVoiceOn } from '../lab3d/labVoice'

defineProps<{ canRepeat?: boolean }>()
defineEmits<{ repeat: [] }>()
</script>
