<template>
  <!-- Every Revise page: what you do on the left, and beside it (under it on a phone) what goes with
       it - the page's own cards (#side), then the other ways to revise -->
  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_19rem] xl:grid-cols-[minmax(0,1fr)_22rem] items-start">
    <div class="min-w-0 space-y-4"><slot /></div>
    <aside class="min-w-0 grid gap-4 sm:grid-cols-2 lg:grid-cols-1 items-start" aria-label="More for revising">
      <slot name="side" />
      <section class="sd-card">
        <header class="sd-card-head"><span class="sd-card-icon"><AppIcon name="sparkles" class="w-4 h-4" /></span><h2 class="sd-card-title">More ways to revise</h2></header>
        <ul class="p-2">
          <li v-for="w in others" :key="w.to">
            <RouterLink :to="w.to" class="flex items-center gap-3 rounded-xl px-2.5 py-2.5 hover:bg-indigo-50 dark:hover:bg-gray-700/50">
              <span class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0" :class="[w.tile, w.ink]"><AppIcon :name="w.icon" class="w-5 h-5" /></span>
              <span class="min-w-0 flex-1"><span class="block text-sm font-bold text-[#061a55] dark:text-white">{{ w.label }}</span><span class="block text-xs text-gray-600 dark:text-gray-300">{{ w.hint }}</span></span>
              <svg class="w-4 h-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
            </RouterLink>
          </li>
        </ul>
      </section>
    </aside>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/common/AppIcon.vue'

const WAYS = [
  { to: '/student/revision', label: 'Daily 5', hint: 'Five quick questions a day', icon: 'bulb', tile: 'sd-t-peach', ink: 'sd-i-peach' },
  { to: '/student/exam-plan', label: 'Exam plan', hint: 'What to study each day', icon: 'target', tile: 'sd-t-blue', ink: 'sd-i-blue' },
  { to: '/student/mistakes', label: 'Mistakes book', hint: 'Fix what you got wrong', icon: 'book', tile: 'sd-t-rose', ink: 'sd-i-rose' },
  { to: '/student/challenge', label: 'Class challenge', hint: 'Score points for your class', icon: 'trophy', tile: 'sd-t-violet', ink: 'sd-i-violet' },
  { to: '/student/made-by-us', label: 'Made by us', hint: 'Write a question for your class', icon: 'pencil', tile: 'sd-t-mint', ink: 'sd-i-mint' },
  { to: '/student/helpers', label: 'Helpers', hint: 'Get help, or give it', icon: 'users', tile: 'sd-t-blue', ink: 'sd-i-blue' }
]
const route = useRoute()
const others = computed(() => WAYS.filter(w => w.to !== route.path))
</script>
