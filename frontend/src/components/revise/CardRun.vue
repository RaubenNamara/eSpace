<template>
  <!-- A run of questions, one at a time, with a bar on top showing how it is going -->
  <section class="sd-card">
    <header class="sd-card-head">
      <span class="sd-card-icon"><AppIcon name="bulb" class="w-4 h-4" /></span>
      <h2 class="sd-card-title">Question {{ index + before + 1 }} of {{ cards.length + before }}</h2>
      <span v-if="results.length" class="ml-auto text-xs font-semibold text-gray-600 dark:text-gray-300">{{ results.filter(Boolean).length }} right so far</span>
    </header>
    <div class="flex items-center gap-1.5 px-4 sm:px-6 pt-4" role="progressbar" :aria-valuenow="index + before + 1" :aria-valuemax="cards.length + before" aria-label="Question">
      <span v-for="n in before" :key="`b${n}`" class="h-1.5 flex-1 rounded-full bg-indigo-300 dark:bg-indigo-700"></span>
      <span v-for="(c, i) in cards" :key="c.key" class="h-1.5 flex-1 rounded-full" :class="i in results ? (results[i] ? 'bg-emerald-500' : 'bg-amber-400') : i === index ? 'bg-indigo-600' : 'bg-gray-200 dark:bg-gray-700'"></span>
    </div>
    <Transition name="run" mode="out-in">
      <div :key="card.key" class="p-4 sm:p-6">
        <QuestionCard :card="card" :url="url" :comes-back="comesBack" :next-label="index + 1 >= cards.length ? 'Finish' : 'Next'" @marked="onMarked" @next="next" />
      </div>
    </Transition>
  </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/common/AppIcon.vue'
import QuestionCard from './QuestionCard.vue'
import type { Card } from './types'

/** before: how many were answered in an earlier sitting */
const props = withDefaults(defineProps<{ cards: Card[]; url: string; before?: number; comesBack?: boolean }>(), { before: 0 })
const emit = defineEmits<{ marked: [m: any]; done: [right: number, total: number] }>()

const index = ref(0)
const results = ref<boolean[]>([])
const card = computed(() => props.cards[index.value])
const onMarked = (m: any) => { results.value[index.value] = m.right; emit('marked', m) }
const next = () => {
  if (index.value + 1 < props.cards.length) index.value++
  else emit('done', results.value.filter(Boolean).length, results.value.length)
}
</script>

<style scoped>
.run-enter-active, .run-leave-active { transition: opacity 0.18s ease, transform 0.18s ease; }
.run-enter-from { opacity: 0; transform: translateX(14px); }
.run-leave-to { opacity: 0; transform: translateX(-14px); }
@media (prefers-reduced-motion: reduce) { .run-enter-active, .run-leave-active { transition: none; } }
</style>
