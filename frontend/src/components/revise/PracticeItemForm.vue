<template>
  <!-- Write a question (with its answers and why) or a short explanation. The same form for students
       and teachers; a teacher also picks the class. -->
  <form class="p-4 sm:p-5 space-y-4" @submit.prevent="save">
    <div class="inline-flex p-1 rounded-xl bg-gray-100 dark:bg-gray-700" role="radiogroup" aria-label="What to write">
      <button v-for="k in KINDS" :key="k.v" type="button" role="radio" :aria-checked="f.kind === k.v" class="px-4 py-1.5 rounded-lg text-sm font-semibold" :class="f.kind === k.v ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200'" @click="f.kind = k.v">{{ k.l }}</button>
    </div>

    <div class="grid gap-3" :class="levels ? 'sm:grid-cols-2' : ''">
      <label class="block"><span class="pf-label">Subject</span>
        <select v-model.number="f.subject_id" class="pf-input" required><option :value="0" disabled>Choose a subject</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select>
      </label>
      <label v-if="levels" class="block"><span class="pf-label">Class</span>
        <select v-model="f.class_name" class="pf-input" required><option value="" disabled>Choose a class</option><option v-for="l in levels" :key="l" :value="l">{{ l }}</option></select>
      </label>
    </div>

    <label class="block"><span class="pf-label">{{ question ? 'Your question' : 'What is it about?' }}</span>
      <textarea v-if="question" v-model="f.title" rows="2" maxlength="400" class="pf-input resize-none" placeholder="For example: What is the unit of force?"></textarea>
      <input v-else v-model="f.title" maxlength="400" class="pf-input" placeholder="For example: Why the sky looks blue">
    </label>

    <fieldset v-if="question">
      <legend class="pf-label">The answers. Tap the circle beside the right one.</legend>
      <div class="space-y-2">
        <div v-for="(_, i) in f.options" :key="i" class="flex items-center gap-2">
          <button type="button" role="radio" :aria-checked="f.correct_option === i + 1" :aria-label="`Answer ${LETTERS[i]} is right`" class="w-10 h-10 flex-shrink-0 rounded-full flex items-center justify-center text-sm font-bold border-2" :class="f.correct_option === i + 1 ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300'" @click="f.correct_option = i + 1"><AppIcon v-if="f.correct_option === i + 1" name="check" class="w-5 h-5" /><template v-else>{{ LETTERS[i] }}</template></button>
          <input v-model="f.options[i]" maxlength="200" class="pf-input" :placeholder="`Answer ${LETTERS[i]}${i > 1 ? ' (you may leave this empty)' : ''}`" :aria-label="`Answer ${LETTERS[i]}`">
        </div>
      </div>
    </fieldset>

    <label class="block"><span class="pf-label">{{ question ? 'Why is it right? (helps those who miss it)' : 'Explain it in your own words' }}</span>
      <textarea v-model="f.body" :rows="question ? 2 : 6" maxlength="1500" class="pf-input"></textarea>
    </label>

    <p v-if="problem" class="text-sm font-semibold text-red-700 dark:text-red-300" role="alert">{{ problem }}</p>
    <div class="flex justify-end gap-2">
      <button type="button" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700" @click="$emit('close')">Cancel</button>
      <button type="submit" :disabled="saving" class="px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50">{{ saving ? 'Saving…' : levels ? 'Publish' : 'Send to my teacher' }}</button>
    </div>
  </form>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import axios from 'axios'
import AppIcon from '@/components/common/AppIcon.vue'
import type { PracticeItem } from './practiceItem'

const props = defineProps<{ url: string; subjects: { id: number; name: string }[]; levels?: string[]; item?: PracticeItem | null }>()
const emit = defineEmits<{ close: []; saved: [] }>()

const KINDS = [{ v: 'question', l: 'A question' }, { v: 'explanation', l: 'An explanation' }] as const
const LETTERS = 'ABCDE'
const it = props.item
const f = reactive({
  kind: (it?.kind ?? 'question') as 'question' | 'explanation',
  subject_id: it?.subject_id ?? (props.subjects.length === 1 ? props.subjects[0].id : 0),
  class_name: it?.class_name ?? '',
  title: it?.title ?? '',
  body: it?.body ?? '',
  options: [...(it?.options ?? []), '', '', '', ''].slice(0, Math.max(4, it?.options?.length ?? 0)),
  correct_option: it?.correct_option ?? 0
})
const question = computed(() => f.kind === 'question')
const saving = ref(false)
const problem = ref('')

const save = async () => {
  saving.value = true
  problem.value = ''
  try {
    await axios.post(props.url, { ...f, ...(it ? { id: it.id } : {}) })
    emit('saved')
  } catch (err: any) {
    problem.value = err.response?.data?.message || 'Could not save. Check your internet and try again.'
  } finally { saving.value = false }
}
</script>

<style scoped>
.pf-label { @apply block mb-1.5 text-sm font-semibold text-gray-800 dark:text-gray-100; }
.pf-input { @apply w-full px-3 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-[0.95rem] text-gray-900 dark:text-white; }
</style>
