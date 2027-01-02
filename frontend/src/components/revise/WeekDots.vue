<template>
  <!-- The week, Monday to Sunday: a tick on each day the Daily 5 was finished -->
  <ol :class="big ? 'grid grid-cols-7 gap-1.5 max-w-sm' : 'flex items-center gap-1 sm:gap-1.5'" :aria-label="`${week.filter(d => d.done).length} days of revision this week`">
    <li v-for="(d, i) in week" :key="i" class="rounded-full flex items-center justify-center font-bold" :class="[big ? 'aspect-square w-full max-w-[2.5rem] mx-auto text-xs' : 'w-6 h-6 text-[10px]', d.done ? 'bg-emerald-500 text-white' : d.today ? 'ring-2 ring-inset ring-indigo-600 text-indigo-700 dark:text-white' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300']">
      <AppIcon v-if="d.done" name="check" :class="big ? 'w-4 h-4' : 'w-3.5 h-3.5'" /><template v-else>{{ d.day }}</template>
    </li>
  </ol>
</template>

<script setup lang="ts">
import AppIcon from '@/components/common/AppIcon.vue'
export interface WeekDay { day: string; done: boolean; today: boolean }
/** big: fills its card (the Daily 5); small: one line on the dashboard */
defineProps<{ week: WeekDay[]; big?: boolean }>()
</script>
