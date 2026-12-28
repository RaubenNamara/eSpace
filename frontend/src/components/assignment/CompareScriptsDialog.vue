<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-[70] bg-black/50 flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="emit('close')">
      <div
        class="w-full sm:max-w-5xl max-h-[92vh] flex flex-col bg-white dark:bg-gray-900 rounded-t-2xl sm:rounded-2xl shadow-xl"
        role="dialog"
        aria-modal="true"
        aria-labelledby="compare-title"
      >
        <div class="flex items-start gap-3 px-5 pt-5 pb-3 border-b border-gray-100 dark:border-gray-800">
          <div class="min-w-0 flex-1">
            <h2 id="compare-title" class="text-lg font-bold text-gray-900 dark:text-white">
              {{ data ? `${data.a.student_name} and ${data.b.student_name}` : 'Comparing scripts' }}
            </h2>
            <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">
              <template v-if="data?.typed.length">Wording both wrote is <mark class="shared px-1 rounded">marked</mark>. </template>These are signs, not proof: read both and judge. Copying a definition from the notes word for word is not cheating.
            </p>
          </div>
          <button type="button" class="p-2 -m-1 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="Close" @click="emit('close')">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
          </button>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
          <p v-if="loading" class="text-sm text-gray-500 dark:text-gray-400">Loading both scripts…</p>
          <p v-else-if="error" class="text-sm text-rose-700 dark:text-rose-300">{{ error }}</p>

          <template v-else-if="data">
            <!-- Multiple choice: the same wrong option -->
            <section v-if="data.same_wrong.length">
              <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                The same wrong answer on {{ data.same_wrong.length }} multiple-choice {{ data.same_wrong.length === 1 ? 'question' : 'questions' }}
              </h3>
              <div class="mt-2 overflow-x-auto rounded-xl ring-1 ring-gray-200 dark:ring-gray-700">
                <table class="w-full text-sm">
                  <thead class="bg-gray-50 dark:bg-gray-800/60 text-left text-xs font-semibold text-gray-600 dark:text-gray-300">
                    <tr>
                      <th class="px-3 py-2">Question</th>
                      <th class="px-3 py-2">Both chose</th>
                      <th class="px-3 py-2">Right answer</th>
                      <th class="px-3 py-2">Classmates who chose it too</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <tr v-for="q in data.same_wrong" :key="q.question_id">
                      <td class="px-3 py-2 font-semibold text-gray-900 dark:text-white">{{ q.label }}</td>
                      <td class="px-3 py-2 text-rose-700 dark:text-rose-300">{{ q.chosen }}</td>
                      <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ q.correct }}</td>
                      <td class="px-3 py-2 text-gray-600 dark:text-gray-300">{{ q.others === 0 ? 'None' : `${q.others} of ${Math.max(0, q.answered - 2)}` }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <!-- Typed answers side by side -->
            <section v-for="q in data.typed" :key="q.question_id">
              <div class="flex items-baseline gap-2">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">{{ q.label }}</h3>
                <span class="text-xs font-semibold px-1.5 py-0.5 rounded-md" :class="q.percent >= 50 ? 'bg-amber-50 text-amber-800 dark:bg-amber-900/25 dark:text-amber-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'">
                  {{ q.percent }}% the same
                </span>
              </div>
              <p v-if="q.question" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400 line-clamp-2">{{ q.question }}</p>
              <div class="mt-2 grid gap-3 sm:grid-cols-2">
                <div v-for="side in (['a', 'b'] as const)" :key="side" class="rounded-xl ring-1 ring-gray-200 dark:ring-gray-700 p-3">
                  <p class="text-xs font-semibold text-gray-500 dark:text-gray-400">{{ data[side].student_name }}</p>
                  <p class="mt-1 text-sm leading-relaxed text-gray-800 dark:text-gray-100 whitespace-pre-wrap break-words">
                    <template v-for="(p, i) in marked[q.question_id]?.[side] || []" :key="i"><mark v-if="p.shared" class="shared rounded">{{ p.text }}</mark><template v-else>{{ p.text }}</template></template>
                  </p>
                </div>
              </div>
            </section>

            <p v-if="!data.typed.length && !data.same_wrong.length" class="text-sm text-gray-600 dark:text-gray-300">
              No typed answers or wrong multiple-choice answers in common.
            </p>
          </template>
        </div>

        <div class="flex flex-wrap justify-end gap-2 px-5 py-3 border-t border-gray-100 dark:border-gray-800">
          <button type="button" class="px-3 py-2 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-800" @click="emit('close')">Close</button>
          <button v-if="data" type="button" class="px-3 py-2 rounded-lg text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800" @click="emit('open', data.b.submission_id)">
            Open {{ data.b.student_name }}'s script
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { sharedWording, type Piece } from '@/utils/sharedWording'

/**
 * Two learners' scripts side by side for an own-work sign (Teacher\MarkingController::compareScripts):
 * typed answers with the wording they share marked, and multiple-choice questions where both
 * chose the same wrong option.
 */
const props = defineProps<{ assignmentId: number | string; a: number; b: number }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'open', submissionId: number): void }>()

interface Typed { question_id: number; label: string; question: string; percent: number; a: string; b: string }
interface SameWrong { question_id: number; label: string; chosen: string; correct: string; others: number; answered: number }
interface Compare {
  a: { submission_id: number; student_name: string }
  b: { submission_id: number; student_name: string }
  typed: Typed[]
  same_wrong: SameWrong[]
}

const data = ref<Compare | null>(null)
const loading = ref(true)
const error = ref('')

const marked = computed<Record<number, { a: Piece[]; b: Piece[] }>>(() => {
  const out: Record<number, { a: Piece[]; b: Piece[] }> = {}
  for (const q of data.value?.typed || []) out[q.question_id] = sharedWording(q.a, q.b)
  return out
})

onMounted(async () => {
  try {
    const res = await axios.get(`/api/teacher/assignments/${props.assignmentId}/integrity/compare`, { params: { a: props.a, b: props.b } })
    data.value = res.data?.data || null
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'The two scripts could not be loaded. Try again.'
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.shared {
  background: rgb(253 230 138 / 0.75);
  color: inherit;
}
.dark .shared {
  background: rgb(180 83 9 / 0.45);
}
</style>
