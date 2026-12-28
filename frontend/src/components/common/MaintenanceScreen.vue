<template>
  <!-- Tusome is suspended from the developer portal while the team updates it (utils/maintenance.ts).
       Covers the app until it is open again, then the page reloads by itself. -->
  <div class="fixed inset-0 z-[11000] flex items-center justify-center overflow-y-auto bg-cream-100 dark:bg-gray-950 px-4 py-10 font-sans" role="alertdialog" aria-labelledby="maintenance-title" aria-describedby="maintenance-text">
    <div class="w-full max-w-md text-center">
      <p class="text-sm font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Tusome</p>
      <div class="mx-auto mt-6 flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-600 text-white" aria-hidden="true">
        <svg class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437 1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008Z" />
        </svg>
      </div>
      <h1 id="maintenance-title" class="mt-6 text-2xl font-bold text-gray-900 dark:text-white">Tusome is being updated</h1>
      <p id="maintenance-text" class="mt-3 text-base text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ state.message || 'We are making Tusome better. It will be back shortly - nothing you have saved is lost.' }}</p>
      <p v-if="backBy" class="mt-4 inline-block rounded-lg bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 px-4 py-2 text-sm font-semibold text-gray-900 dark:text-white">Expected back by {{ backBy }}</p>
      <p class="mt-6 text-sm text-gray-500 dark:text-gray-400">This page opens by itself when Tusome is ready. You will not need to sign in again.</p>
      <button type="button" :disabled="checking" class="mt-4 px-4 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" @click="checkNow">
        {{ checking ? 'Checking...' : 'Check now' }}
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { checkMaintenance, type MaintenanceState } from '@/utils/maintenance'

const props = defineProps<{ state: MaintenanceState }>()

const backBy = computed(() => {
  if (!props.state.until) return ''
  const at = new Date(props.state.until)
  if (Number.isNaN(at.getTime())) return ''
  const today = at.toDateString() === new Date().toDateString()
  return at.toLocaleString(undefined, today
    ? { hour: 'numeric', minute: '2-digit' }
    : { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })
})

const checking = ref(false)
async function checkNow() {
  checking.value = true
  await checkMaintenance()
  checking.value = false
}
</script>
