<!--
  The super admin's "Login help": messages written on the login page by people who could not sign
  in (LoginHelpController). Open ones first. Each can be answered in Tusome when the login matched
  an account (the chat is waiting when they sign in), or by the phone/email they gave, and marked
  as sorted out.
-->
<template>
  <div class="px-2 pb-2">
    <div v-if="loading && !messages.length" class="text-center py-10 text-[var(--wa-muted)] text-sm">Loading…</div>
    <div v-else-if="!messages.length" class="text-center py-12 px-6 text-sm text-[var(--wa-muted)]">
      No login help messages. When someone who can't sign in writes from the login page, it shows here.
    </div>
    <div
      v-for="m in messages"
      :key="m.id"
      class="mx-1 my-2 rounded-xl border border-[var(--wa-border)] p-3"
      :class="m.handled_at ? 'opacity-60' : 'bg-[var(--wa-hover)]'"
    >
      <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
          <p class="text-[15px] font-semibold text-[var(--wa-text)] truncate">{{ m.name }}</p>
          <p class="text-xs text-[var(--wa-muted)]">
            {{ when(m.created_at) }}<template v-if="m.login"> · login: {{ m.login }}</template>
          </p>
        </div>
        <span v-if="m.handled_at" class="flex-shrink-0 text-[11px] font-semibold text-green-700 dark:text-green-400">Sorted out</span>
        <span v-else class="flex-shrink-0 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">New</span>
      </div>
      <p class="mt-2 text-sm text-[var(--wa-text)] whitespace-pre-line break-words">{{ m.message }}</p>
      <p class="mt-2 text-xs text-[var(--wa-muted)]">
        <template v-if="m.account_name">Account: {{ m.account_name }} ({{ m.user_role }}<template v-if="m.class_label">, {{ m.class_label }}</template>)</template>
        <template v-else>No account matches that login</template>
        <template v-if="m.contact"> · reach them: <a :href="contactHref(m.contact)" class="underline">{{ m.contact }}</a></template>
      </p>
      <div class="mt-2 flex flex-wrap gap-2">
        <button
          v-if="m.user_id && (m.user_role === 'student' || m.user_role === 'teacher')"
          type="button"
          class="px-3 py-1 rounded-full text-xs font-semibold bg-indigo-700 text-white hover:bg-indigo-800 disabled:opacity-60"
          :disabled="busy === m.id"
          @click="answer(m)"
        >Answer in Tusome</button>
        <button
          type="button"
          class="px-3 py-1 rounded-full text-xs font-semibold border border-[var(--wa-border)] text-[var(--wa-text)] hover:bg-[var(--wa-hover)] disabled:opacity-60"
          :disabled="busy === m.id"
          @click="markDone(m, !m.handled_at)"
        >{{ m.handled_at ? 'Move back to open' : 'Mark sorted out' }}</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'

interface LoginHelpMessage {
  id: number
  name: string
  login: string | null
  contact: string | null
  message: string
  user_id: number | null
  user_role: string | null
  account_name: string | null
  class_label: string | null
  created_at: string
  handled_at: string | null
}

const emit = defineEmits<{ (e: 'open-conversation', value: { id: number; name: string; userId: number; role: string }): void; (e: 'changed', open: number): void }>()
const toast = useToastStore()
const messages = ref<LoginHelpMessage[]>([])
const loading = ref(false)
const busy = ref<number | null>(null)

async function load() {
  loading.value = true
  try {
    const r = await axios.get('/api/admin/chat/inbox/login-help')
    messages.value = r.data?.data?.messages || []
    emit('changed', Number(r.data?.data?.open || 0))
  } catch {
    toast.error('Could not load the login help messages')
  } finally {
    loading.value = false
  }
}

async function markDone(m: LoginHelpMessage, done: boolean) {
  busy.value = m.id
  try {
    await axios.post(`/api/admin/chat/inbox/login-help/${m.id}/done`, { done })
    await load()
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not update it')
  } finally {
    busy.value = null
  }
}

async function answer(m: LoginHelpMessage) {
  busy.value = m.id
  try {
    const r = await axios.post(`/api/admin/chat/inbox/login-help/${m.id}/chat`)
    emit('open-conversation', { id: r.data.data.id, name: m.account_name || m.name, userId: m.user_id!, role: m.user_role! })
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not open a chat')
  } finally {
    busy.value = null
  }
}

const contactHref = (c: string) => (c.includes('@') ? `mailto:${c}` : `tel:${c.replace(/[^\d+]/g, '')}`)
const when = (s: string) => {
  const d = new Date(s.replace(' ', 'T'))
  return isNaN(d.getTime()) ? s : d.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

onMounted(load)
defineExpose({ load })
</script>
