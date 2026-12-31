<template>
  <!-- The week, Monday to Sunday: a tick on each day the Daily 5 was finished -->
  <ol class="flex items-center gap-1 sm:gap-1.5" :aria-label="`${week.filter(d => d.done).length} days of revision this week`">
    <li v-for="(d, i) in week" :key="i" class="w-6 h-6 rounded-full flex items-center justify-center text-[10px] font-bold" :class="d.done ? 'bg-emerald-500 text-white' : d.today ? 'ring-2 ring-inset ring-indigo-600 text-indigo-700 dark:text-white' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300'">
      <AppIcon v-if="d.done" name="check" class="w-3.5 h-3.5" /><template v-else>{{ d.day }}</template>
    </li>
  </ol>
</template>

<script setup lang="ts">
import AppIcon from '@/components/common/AppIcon.vue'
export interface WeekDay { day: string; done: boolean; today: boolean }
defineProps<{ week: WeekDay[] }>()
</script>
