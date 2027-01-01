<template>
  <!-- The place to answer one question of a paper against the clock: nothing is checked here -->
  <div>
    <div v-if="q.answer_type === 'single' || q.answer_type === 'multiple'" class="space-y-2" :role="q.answer_type === 'single' ? 'radiogroup' : 'group'" aria-label="Answers">
      <p v-if="q.answer_type === 'multiple'" class="text-xs font-semibold text-gray-600 dark:text-gray-300">Choose all that are right</p>
      <button v-for="(o, i) in q.options" :key="i" type="button" :role="q.answer_type === 'single' ? 'radio' : 'checkbox'" :aria-checked="has(i)" class="w-full flex items-center gap-3 rounded-xl border-2 px-3 py-2.5 text-left text-[0.95rem]" :class="tone(has(i))" @click="pick(i)">
        <span class="w-7 h-7 flex-shrink-0 rounded-full border-2 flex items-center justify-center text-xs font-bold" :class="has(i) ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 dark:border-gray-500'">{{ 'ABCDEFGHIJ'[i] }}</span><span class="min-w-0 break-words">{{ o }}</span>
      </button>
    </div>
    <div v-else-if="q.answer_type === 'true_false'" class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="True or false">
      <button v-for="v in [true, false]" :key="String(v)" type="button" role="radio" :aria-checked="model === v" class="rounded-xl border-2 px-3 py-2.5 font-semibold" :class="tone(model === v)" @click="model = v">{{ v ? 'True' : 'False' }}</button>
    </div>
    <input v-else-if="q.answer_type === 'short'" :value="model ?? ''" maxlength="500" class="pa-in" placeholder="Your answer" aria-label="Your answer" @input="model = ($event.target as HTMLInputElement).value">
    <textarea v-else-if="q.answer_type === 'written'" :value="(model as string) ?? ''" rows="7" maxlength="6000" class="pa-in" placeholder="Write your answer here" aria-label="Your answer" @input="model = ($event.target as HTMLTextAreaElement).value"></textarea>
  </div>
</template>

<script setup lang="ts">
import type { PaperQuestion } from '@/components/itembank/PracticeQuestion.vue'

const props = defineProps<{ q: PaperQuestion }>()
const model = defineModel<any>()
const has = (i: number) => (Array.isArray(model.value) ? model.value.includes(i) : model.value === i)
const pick = (i: number) => {
  if (props.q.answer_type === 'single') { model.value = i; return }
  const now: number[] = Array.isArray(model.value) ? model.value : []
  model.value = now.includes(i) ? now.filter(x => x !== i) : [...now, i]
}
const tone = (on: boolean) => on ? 'border-indigo-600 bg-indigo-50 text-[#061a55] dark:bg-indigo-900/30 dark:text-white' : 'border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-100 hover:border-indigo-300'
</script>

<style scoped>
.pa-in { @apply w-full px-3.5 py-3 rounded-xl border-2 border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-[0.95rem] text-gray-900 dark:text-white focus:border-indigo-500; }
</style>
