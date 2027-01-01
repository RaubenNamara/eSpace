<template>
  <!-- "I'm lost" at the top of an eNote page: the teacher sees how many learners, never who -->
  <button
    type="button"
    class="lost-btn"
    :class="{ 'lost-btn-on': on }"
    :aria-pressed="on"
    :title="on ? 'Your teacher knows someone is lost here. Tap again when you understand it.' : 'Tell your teacher this page is hard. They see how many, not who.'"
    @mousedown.stop
    @touchstart.stop
    @click.stop="tap"
  >{{ on ? 'Teacher told' : "I'm lost" }}</button>
  <Teleport v-if="offer" :to="offer">
    <div class="lost-ask" role="dialog" aria-label="Ask a classmate">
      <p class="font-bold">Your teacher has been told.</p>
      <p class="mt-0.5 text-sm">Would you like a classmate to explain it? Only the one who agrees to help sees your name.</p>
      <div class="mt-3 flex gap-2"><button type="button" class="lost-yes" :disabled="busy" @click="ask">Ask a classmate</button><button type="button" class="lost-no" @click="offer = null">No, thank you</button></div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import { useLostPages } from '@/composables/useLostPages'

const props = defineProps<{ topicId: number; pageId: number }>()
const store = useLostPages(props.topicId)
const on = computed(() => store.has(props.pageId))
// shown over the reader, also when the reader fills the screen
const offer = ref<Element | null>(null)
const busy = ref(false)
const tap = async () => {
  const lost = !on.value
  offer.value = null
  await store.set(props.pageId, lost)
  if (lost && on.value) offer.value = document.fullscreenElement || document.body
}
const ask = async () => {
  busy.value = true
  const toast = useToastStore()
  try {
    const n = (await axios.post('/api/student/helpers/requests', { page_id: props.pageId })).data.data.helpers
    toast.success(n === null ? 'You have asked about this already. Look in Revise, then Helpers.' : n ? `${n} ${n === 1 ? 'classmate has' : 'classmates have'} been told` : 'Asked. Nobody helps in this subject yet, so ask your teacher too.')
  } catch (err: any) { toast.error(err.response?.data?.message || 'Could not send that. Check your internet.') } finally { busy.value = false; offer.value = null }
}
onBeforeUnmount(() => { offer.value = null })
</script>

<style scoped>
.lost-btn { pointer-events: auto; padding: 0 8px; border-radius: 999px; background: #fffaf0; box-shadow: inset 0 0 0 1px #d3a02a; color: #7a5200; font-size: 10px; font-weight: 600; line-height: 16px; white-space: nowrap; }
.lost-btn:hover { background: #faeec6; }
.lost-btn-on, .lost-btn-on:hover { background: #d9a520; box-shadow: none; color: #061a55; }
.dark .lost-btn:not(.lost-btn-on) { background: #1e293b; color: #edc95a; }
.lost-ask { position: fixed; z-index: 90; left: 50%; bottom: 84px; transform: translateX(-50%); width: min(400px, calc(100vw - 24px)); padding: 16px; border-radius: 16px; background: #fff; color: #061a55; border: 1px solid #d5def5; border-bottom: 4px solid #d9a520; }
.dark .lost-ask { background: #1e293b; color: #fff; border-color: #334155; border-bottom-color: #d9a520; }
.lost-yes { padding: 9px 16px; border-radius: 12px; background: #1b3fa0; color: #fff; font-size: 14px; font-weight: 600; }
.lost-no { padding: 9px 12px; font-size: 14px; font-weight: 600; }
</style>
