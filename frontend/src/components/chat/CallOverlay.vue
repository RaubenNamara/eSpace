<template>
  <!-- A voice call, over whatever page is open (App.vue). Ringing and dialling take the middle of
       the screen; once people are talking it can be made small, so they can open the notes or the
       assessment they are talking about. -->
  <Teleport to="body">
    <div v-if="calls.phase !== 'idle'" class="fixed z-[10500] print:hidden" :class="small ? 'left-1/2 -translate-x-1/2 top-[4.75rem]' : 'inset-0 flex items-center justify-center p-4 bg-gray-950/60'">
      <!-- small -->
      <section v-if="small" class="flex items-center gap-2 rounded-full bg-indigo-700 text-white pl-4 pr-1.5 py-1.5 shadow-lg" :aria-label="`Call with ${name}`">
        <button type="button" class="flex items-center gap-2 text-sm font-semibold max-w-[45vw]" title="Show the call" @click="small = false">
          <span v-if="calls.call?.recorded" class="w-2 h-2 flex-shrink-0 rounded-full bg-rose-500" title="This call is recorded" role="img" aria-label="Recorded"></span>
          <span class="truncate">{{ firstName }}</span>
          <span class="tabular-nums font-normal">{{ calls.phase === 'reconnecting' ? 'Reconnecting...' : clockText(calls.seconds) }}</span>
        </button>
        <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center" :class="calls.muted ? 'bg-white text-indigo-700' : 'hover:bg-white/15'" :title="calls.muted ? 'Unmute' : 'Mute'" :aria-label="calls.muted ? 'Unmute' : 'Mute'" :aria-pressed="calls.muted" @click="toggleMute"><CallIcon :name="calls.muted ? 'mic-off' : 'mic'" class="w-5 h-5" /></button>
        <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center bg-rose-600 hover:bg-rose-700" title="End call" aria-label="End call" @click="hangUp()"><CallIcon name="end" class="w-5 h-5" /></button>
      </section>

      <!-- full -->
      <section v-else ref="card" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" class="relative w-full max-w-sm rounded-3xl bg-white dark:bg-gray-900 px-6 pt-8 pb-7 text-center shadow-xl outline-none">
        <button v-if="talking" type="button" class="absolute top-3 right-3 w-10 h-10 rounded-full flex items-center justify-center text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800" title="Make small" aria-label="Make the call small" @click="small = true"><CallIcon name="small" class="w-5 h-5" /></button>

        <div class="mx-auto w-24 h-24 rounded-full bg-indigo-700 text-white text-3xl font-bold flex items-center justify-center" :class="{ 'call-ringing': ringing }" aria-hidden="true">{{ initials }}</div>
        <h2 class="mt-5 text-xl font-bold text-gray-900 dark:text-white break-words">{{ name }}</h2>
        <p class="mt-1 text-[15px] text-gray-600 dark:text-gray-300 tabular-nums" role="status">{{ title }}</p>
        <p v-if="calls.phase === 'connected' && calls.muted" class="mt-1 text-sm font-semibold text-rose-600 dark:text-rose-400">You are muted</p>

        <button v-if="calls.tapToHear" type="button" class="mt-4 w-full rounded-xl bg-amber-400 text-gray-950 font-semibold py-3" @click="hearNow">Tap to hear {{ firstName }}</button>
        <label v-if="talking && outputs.length" class="mt-5 block text-left text-xs font-semibold text-gray-500 dark:text-gray-400">
          Speaker
          <select v-model="output" class="mt-1 w-full rounded-xl border px-3 py-2 border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" @change="useSpeaker(output)">
            <option v-for="o in outputs" :key="o.id" :value="o.id">{{ o.label }}</option>
          </select>
        </label>

        <!-- incoming -->
        <div v-if="calls.phase === 'incoming'" class="mt-8 grid grid-cols-2 gap-3">
          <button type="button" class="flex items-center justify-center gap-2 rounded-2xl bg-rose-600 hover:bg-rose-700 text-white font-semibold py-3.5" @click="hangUp()"><CallIcon name="end" class="w-5 h-5" />Decline</button>
          <button type="button" class="flex items-center justify-center gap-2 rounded-2xl bg-indigo-700 hover:bg-indigo-800 text-white font-semibold py-3.5" @click="answer"><CallIcon name="phone" class="w-5 h-5" />Answer</button>
        </div>
        <!-- dialling or talking -->
        <div v-else-if="calls.phase !== 'ended'" class="mt-8 flex items-start justify-center gap-8">
          <button v-if="calls.phase !== 'calling'" type="button" class="group w-16 text-xs font-medium text-gray-600 dark:text-gray-300" :aria-pressed="calls.muted" @click="toggleMute">
            <span class="mx-auto mb-1.5 w-14 h-14 rounded-full flex items-center justify-center" :class="calls.muted ? 'bg-indigo-700 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-white group-hover:bg-gray-200 dark:group-hover:bg-gray-700'"><CallIcon :name="calls.muted ? 'mic-off' : 'mic'" class="w-6 h-6" /></span>
            {{ calls.muted ? 'Unmute' : 'Mute' }}
          </button>
          <button type="button" class="w-16 text-xs font-medium text-gray-600 dark:text-gray-300" @click="hangUp()">
            <span class="mx-auto mb-1.5 w-14 h-14 rounded-full bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center"><CallIcon name="end" class="w-6 h-6" /></span>
            {{ calls.phase === 'calling' ? 'Cancel' : 'End' }}
          </button>
        </div>
        <button v-else type="button" class="mt-6 text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:underline" @click="toIdle">Close</button>

        <p v-if="calls.call?.recorded && calls.phase !== 'ended'" class="mt-6 flex items-start justify-center gap-2 text-[13px] text-gray-700 dark:text-gray-200">
          <span class="mt-1.5 w-2 h-2 flex-shrink-0 rounded-full bg-rose-600" aria-hidden="true"></span>
          <span>This call is recorded. The school can listen to it, and it is deleted after 30 days.</span>
        </p>
        <p v-else-if="calls.call && (calls.phase === 'incoming' || calls.phase === 'calling')" class="mt-6 text-xs text-gray-500 dark:text-gray-400">The school can see that this call took place. It is not recorded.</p>
      </section>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import CallIcon from './CallIcon.vue'
import { niceName } from '@/components/dashboard/teacher/time'
import { useToastStore } from '@/stores/toast'
import { answerCall, calls, clockText, hangUp, hearNow, setQuiet, speakers, startListening, stopListening, toggleMute, toIdle, useSpeaker } from '@/composables/useCalls'

const props = defineProps<{ quiet?: boolean }>()
watch(() => props.quiet, q => setQuiet(!!q), { immediate: true })

const toast = useToastStore()
const CALLER = { student: 'a student', teacher: 'a teacher', hod: 'an HOD', admin: 'the super admin' }
const small = ref(false)
const card = ref<HTMLElement | null>(null)
const outputs = ref<{ id: string; label: string }[]>([])
const output = ref('default')

const name = computed(() => niceName(calls.name || ''))
const firstName = computed(() => name.value.split(' ')[0] || 'them')
const initials = computed(() => name.value.split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase())
const ringing = computed(() => calls.phase === 'incoming' || (calls.phase === 'calling' && !calls.note))
const talking = computed(() => calls.phase === 'connected' || calls.phase === 'reconnecting')
const title = computed(() => {
  switch (calls.phase) {
    case 'incoming': return `Voice call from ${CALLER[calls.call?.role ?? 'student']}`
    case 'calling': return calls.note || 'Calling...'
    case 'connecting': return 'Connecting...'
    case 'connected': return clockText(calls.seconds)
    case 'reconnecting': return 'Reconnecting...'
    default: return calls.note
  }
})

const answer = async () => {
  const problem = await answerCall()
  if (problem) toast.error(problem)
}

watch(() => calls.phase, async (phase, before) => {
  if (phase === 'connected' && before !== 'reconnecting') outputs.value = await speakers().catch(() => [])
  if (!['connected', 'reconnecting'].includes(phase)) small.value = false
  if (before === 'idle') { await nextTick(); card.value?.focus() }
})

onMounted(startListening)
onBeforeUnmount(stopListening)
</script>

<style scoped>
.call-ringing { animation: call-ring 1.6s ease-out infinite; }
@keyframes call-ring {
  0% { box-shadow: 0 0 0 0 rgb(59 63 201 / 0.45); }
  100% { box-shadow: 0 0 0 22px rgb(59 63 201 / 0); }
}
@media (prefers-reduced-motion: reduce) { .call-ringing { animation: none; } }
</style>
