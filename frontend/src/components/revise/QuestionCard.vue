<template>
  <!-- One question with its answers: pick, check, see which was right and why, go on. Used by the
       Daily 5, the class challenge and the questions made by students. -->
  <div>
    <p class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><span class="px-2.5 py-1 rounded-full font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">{{ card.subject }}</span>{{ card.from }}</p>
    <div class="qc-text mt-3 text-lg sm:text-xl font-bold leading-snug text-[#061a55] dark:text-white break-words" v-html="safeHtml(card.text)"></div>
    <img v-if="card.image" :src="resolveAssetUrl(card.image)" alt="" class="mt-3 max-h-56 rounded-xl">
    <p v-if="card.multiple && !marked" class="mt-2 text-sm text-indigo-700 dark:text-indigo-300">Pick all that are right.</p>

    <div class="mt-5 grid gap-2.5" :class="short ? 'md:grid-cols-2' : ''" :role="card.multiple ? 'group' : 'radiogroup'" aria-label="Answers">
      <button
        v-for="(o, i) in card.options"
        :key="o.id"
        type="button"
        :role="card.multiple ? 'checkbox' : 'radio'"
        :aria-checked="chosen.includes(o.id)"
        :disabled="!!marked || sending"
        class="w-full min-h-[3.5rem] flex items-center gap-3 text-left px-3.5 py-2.5 rounded-xl border-2 text-[0.95rem] font-medium transition-colors"
        :class="look(o.id)"
        @click="choose(o.id)"
      >
        <span class="w-7 h-7 flex-shrink-0 rounded-full flex items-center justify-center text-xs font-bold" :class="badge(o.id)">{{ LETTERS[i] }}</span>
        <span class="flex-1 min-w-0 break-words">{{ o.text }}</span>
        <AppIcon v-if="marked && marked.correct_option_ids.includes(o.id)" name="check-circle" class="w-5 h-5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" />
      </button>
    </div>

    <div v-if="marked" class="mt-4 rounded-xl p-3.5 flex items-start gap-3" :class="marked.right ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'bg-amber-50 dark:bg-amber-900/20'" role="status">
      <AppIcon :name="marked.right ? 'check-circle' : 'bulb'" class="w-6 h-6 flex-shrink-0" :class="marked.right ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" />
      <div class="flex-1 min-w-0 text-gray-800 dark:text-gray-100">
        <p class="font-semibold">{{ marked.right ? 'Right!' : 'Not quite. The right answer is ticked.' }}</p>
        <p v-if="marked.why" class="mt-0.5 text-sm whitespace-pre-line break-words">{{ marked.why }}</p>
        <p v-if="line" class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">{{ line }}</p>
      </div>
    </div>

    <div class="mt-5 flex justify-end">
      <button v-if="!marked" type="button" :disabled="!chosen.length || sending" class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50" @click="check">{{ sending ? 'Checking…' : 'Check' }}</button>
      <button v-else-if="nextLabel" ref="nextButton" type="button" class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="$emit('next')">{{ nextLabel }}</button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import axios from 'axios'
import AppIcon from '@/components/common/AppIcon.vue'
import { safeHtml } from '@/utils/safeHtml'
import { resolveAssetUrl } from '@/utils/url'
import { useToastStore } from '@/stores/toast'
import type { Card, Marked } from './types'

// Give each card its own :key, so a new question starts clean
const props = withDefaults(defineProps<{ card: Card; url: string; nextLabel?: string; comesBack?: boolean }>(), { nextLabel: 'Next' })
const emit = defineEmits<{ marked: [m: any]; next: [] }>()

const LETTERS = 'ABCDEFGHIJ'
const toast = useToastStore()
const chosen = ref<number[]>([])
const marked = ref<Marked | null>(null)
const sending = ref(false)
const nextButton = ref<HTMLButtonElement | null>(null)

// short answers sit two by two on a wide screen; long ones each get a line
const short = computed(() => props.card.options.every(o => o.text.length <= 60))

const line = computed(() => {
  if (!marked.value || !props.comesBack) return ''
  const d = marked.value.next_in_days ?? 1
  return d === 1 ? 'It comes back tomorrow.' : `It comes back in ${d} days.`
})

const choose = (id: number) => {
  if (!props.card.multiple) chosen.value = [id]
  else chosen.value = chosen.value.includes(id) ? chosen.value.filter(x => x !== id) : [...chosen.value, id]
}
const look = (id: number) => {
  const m = marked.value
  if (!m) return chosen.value.includes(id) ? 'border-indigo-600 bg-indigo-50 text-indigo-900 dark:bg-indigo-900/30 dark:text-white' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 hover:border-indigo-300'
  if (m.correct_option_ids.includes(id)) return 'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-900/20 dark:text-emerald-100'
  if (chosen.value.includes(id)) return 'border-red-300 bg-red-50 text-red-900 dark:border-red-700 dark:bg-red-900/20 dark:text-red-100'
  return 'border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400'
}
const badge = (id: number) => (chosen.value.includes(id) && !marked.value ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200')

const check = async () => {
  if (!chosen.value.length || sending.value) return
  sending.value = true
  try {
    const res = await axios.post(props.url, { key: props.card.key, option_ids: chosen.value })
    marked.value = res.data.data
    emit('marked', res.data.data)
    await nextTick()
    nextButton.value?.focus({ preventScroll: true })
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not check that. Try again.')
  } finally {
    sending.value = false
  }
}
</script>

<style scoped>
.qc-text :deep(p) { margin: 0; }
.qc-text :deep(p + p) { margin-top: 0.4rem; }
.qc-text :deep(img) { max-width: 100%; height: auto; }
.qc-text :deep(table) { display: block; max-width: 100%; overflow-x: auto; }
</style>
