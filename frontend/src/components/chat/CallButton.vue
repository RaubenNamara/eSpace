<template>
  <!-- The call button of an open one-to-one chat with a teacher or a student. Not there at all when the
       school has calls off or the chat is with someone else; when a call isn't possible just now it
       says why, and a student can send a call request instead. -->
  <button
    v-if="options.show"
    type="button"
    class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-black/5 dark:hover:bg-white/5"
    :class="{ 'opacity-50': !options.can_call }"
    :title="options.can_call ? `Call ${name}` : options.reason || 'Call'"
    :aria-label="`Call ${name}`"
    :disabled="busy"
    @click="press"
  >
    <CallIcon name="phone" class="w-5 h-5" />
  </button>
</template>

<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import CallIcon from './CallIcon.vue'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { callOptions, calls, CALL_ENDED_EVENT, requestCall, startCall, type CallOptions } from '@/composables/useCalls'

const props = defineProps<{ conversationId: number; name: string; blocked?: boolean }>()
/** the chat has something new to show: a finished call, or a call request */
const emit = defineEmits<{ changed: [] }>()

const toast = useToastStore()
const confirm = useConfirmStore()
const NONE: CallOptions = { show: false, can_call: false, can_request: false, reason: null }
const options = ref<CallOptions>(NONE)
const busy = ref(false)

const load = async () => {
  const id = props.conversationId
  const got = calls.enabled ? await callOptions(id).catch(() => NONE) : NONE
  if (id === props.conversationId) options.value = got
}
watch(() => [props.conversationId, props.blocked, calls.enabled], (now, before) => {
  if (now[0] !== before?.[0]) options.value = NONE
  void load()
}, { immediate: true })

const press = async () => {
  if (busy.value) return
  busy.value = true
  try {
    // asked again: the teacher may have switched calls on, or the hour may have passed
    await load()
    if (options.value.can_call) {
      const problem = await startCall(props.conversationId, props.name)
      if (problem) toast.error(problem)
    } else if (options.value.can_request) {
      if (await confirm.open({ title: 'Send a call request?', message: `${props.name} does not take calls from students right now. Tusome can send a message asking them to call you when they have time.`, confirmLabel: 'Send request' })) {
        await requestCall(props.conversationId)
        toast.success('Call request sent')
        emit('changed')
      }
    } else if (options.value.reason) toast.info(options.value.reason)
  } catch (e) {
    toast.error((e as { response?: { data?: { message?: string } } })?.response?.data?.message || 'Could not send the request')
  } finally {
    busy.value = false
  }
}

// Call back, on a missed call in the messages
defineExpose({ press })

const onEnded = () => emit('changed')
window.addEventListener(CALL_ENDED_EVENT, onEnded)
onBeforeUnmount(() => window.removeEventListener(CALL_ENDED_EVENT, onEnded))
</script>
