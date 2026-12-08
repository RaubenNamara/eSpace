<!--
  One "Login help" message, open in the Messages page's right pane: what they wrote, which account
  the login they typed belongs to, how to reach them, and the two things to do - answer in Tusome
  (a direct chat that waits for them once they can sign in) and mark it sorted out.
-->
<template>
  <div class="flex-1 flex flex-col min-h-0">
    <header class="h-16 flex-shrink-0 px-2 sm:px-4 flex items-center gap-3 bg-[var(--wa-panel)] border-b border-[var(--wa-border)]">
      <button type="button" class="md:hidden w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-[var(--wa-hover)]" aria-label="Back" @click="emit('close')">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
      </button>
      <span class="w-10 h-10 flex-shrink-0 rounded-full bg-[var(--wa-chip-on)] text-[var(--wa-green)] flex items-center justify-center text-sm font-semibold">{{ initials(message.name) }}</span>
      <div class="min-w-0 flex-1">
        <h2 class="text-[16px] leading-[21px] text-[var(--wa-text)] truncate">{{ message.name }}</h2>
        <p class="text-[13px] leading-5 text-[var(--wa-muted)] truncate">Login help · {{ longWhen(message.created_at) }}</p>
      </div>
      <span
        class="hidden sm:inline-flex flex-shrink-0 items-center gap-1.5 px-2.5 py-1 rounded-full text-[12px] font-semibold"
        :class="message.handled_at ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300' : 'bg-[var(--wa-chip-on)] text-[var(--wa-chip-on-text)]'"
      >
        <span class="w-1.5 h-1.5 rounded-full" :class="message.handled_at ? 'bg-green-600 dark:bg-green-400' : 'bg-[var(--wa-green)]'"></span>
        {{ message.handled_at ? 'Sorted out' : 'Waiting for you' }}
      </span>
      <button type="button" class="hidden md:flex w-10 h-10 rounded-full items-center justify-center text-[var(--wa-icon)] hover:bg-[var(--wa-hover)]" aria-label="Close" title="Close" @click="emit('close')">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
      </button>
    </header>

    <div class="wa-scroll flex-1 overflow-y-auto bg-[var(--wa-welcome)]">
      <div class="max-w-2xl mx-auto px-4 sm:px-6 py-6 space-y-4">
        <!-- what they wrote -->
        <section class="rounded-2xl bg-[var(--wa-panel)] border border-[var(--wa-border)] p-5 shadow-sm">
          <p class="text-[12px] font-semibold uppercase tracking-wide text-[var(--wa-muted)]">Their message</p>
          <p class="mt-2 text-[15.5px] leading-relaxed text-[var(--wa-text)] whitespace-pre-line break-words">{{ message.message }}</p>
          <p class="mt-3 text-[12.5px] text-[var(--wa-muted)]">Sent from the login page, {{ longWhen(message.created_at) }}</p>
        </section>

        <div class="grid gap-4 sm:grid-cols-2">
          <!-- whose account -->
          <section class="rounded-2xl bg-[var(--wa-panel)] border border-[var(--wa-border)] p-5 shadow-sm">
            <p class="text-[12px] font-semibold uppercase tracking-wide text-[var(--wa-muted)]">Account</p>
            <template v-if="message.account_name">
              <p class="mt-2 text-[15px] font-semibold text-[var(--wa-text)]">{{ message.account_name }}</p>
              <p class="text-[13.5px] text-[var(--wa-muted)]">{{ roleLabel(message.user_role) }}<template v-if="message.class_label"> · {{ message.class_label }}</template></p>
              <p v-if="message.login" class="mt-2 text-[12.5px] text-[var(--wa-muted)]">Typed: <span class="font-mono text-[var(--wa-text)]">{{ message.login }}</span></p>
            </template>
            <template v-else>
              <p class="mt-2 text-[14px] text-[var(--wa-text)]">
                <template v-if="message.login">No account matches <span class="font-mono">"{{ message.login }}"</span>.</template>
                <template v-else>They didn't give a username.</template>
              </p>
              <p class="mt-1 text-[13px] text-[var(--wa-muted)]">Look them up by name in Students or Teachers, or ask them by phone or email.</p>
            </template>
          </section>

          <!-- how to reach them -->
          <section class="rounded-2xl bg-[var(--wa-panel)] border border-[var(--wa-border)] p-5 shadow-sm">
            <p class="text-[12px] font-semibold uppercase tracking-wide text-[var(--wa-muted)]">Reach them</p>
            <template v-if="message.contact">
              <p class="mt-2 text-[15px] text-[var(--wa-text)] break-all">{{ message.contact }}</p>
              <a :href="contactHref(message.contact)" class="mt-3 inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border border-[var(--wa-border)] text-[13.5px] font-medium text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">
                <svg v-if="isEmail(message.contact)" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0-9.75 6.5-9.75-6.5" /></svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106a1.125 1.125 0 0 0-1.173.417l-.97 1.293a1.125 1.125 0 0 1-1.21.38 12.035 12.035 0 0 1-7.143-7.143 1.125 1.125 0 0 1 .38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" /></svg>
                {{ isEmail(message.contact) ? 'Send an email' : 'Call' }}
              </a>
            </template>
            <template v-else>
              <p class="mt-2 text-[14px] text-[var(--wa-text)]">They didn't leave a phone or email.</p>
              <p v-if="canAnswer" class="mt-1 text-[13px] text-[var(--wa-muted)]">Answer in Tusome - they'll see it once they sign in.</p>
            </template>
          </section>
        </div>
      </div>
    </div>

    <!-- what to do -->
    <footer class="flex-shrink-0 px-4 py-3 bg-[var(--wa-panel)] border-t border-[var(--wa-border)]">
      <div class="max-w-2xl mx-auto flex flex-wrap items-center justify-end gap-2">
        <button
          type="button"
          class="px-4 py-2 rounded-full text-sm font-semibold border border-[var(--wa-border)] text-[var(--wa-text)] hover:bg-[var(--wa-hover)] disabled:opacity-60"
          :disabled="busy"
          @click="markDone(!message.handled_at)"
        >{{ message.handled_at ? 'Move back to waiting' : 'Mark sorted out' }}</button>
        <button
          v-if="canAnswer"
          type="button"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold bg-indigo-700 text-white hover:bg-indigo-800 disabled:opacity-60"
          :disabled="busy"
          @click="answer"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" /></svg>
          Answer in Tusome
        </button>
      </div>
    </footer>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import type { LoginHelpMessage } from './loginHelp'
import { initials, roleLabel, longWhen, contactHref, isEmail } from './loginHelp'

const props = defineProps<{ message: LoginHelpMessage }>()
const emit = defineEmits<{
  (e: 'close'): void
  (e: 'changed', handledAt: string | null): void
  (e: 'open-conversation', value: { id: number; name: string; userId: number; role: string }): void
}>()
const toast = useToastStore()
const busy = ref(false)

const canAnswer = computed(() => !!props.message.user_id && (props.message.user_role === 'student' || props.message.user_role === 'teacher'))

async function markDone(done: boolean) {
  busy.value = true
  try {
    await axios.post(`/api/admin/chat/inbox/login-help/${props.message.id}/done`, { done })
    emit('changed', done ? new Date().toISOString() : null)
    toast.success(done ? 'Marked as sorted out' : 'Moved back to waiting')
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not update it')
  } finally {
    busy.value = false
  }
}

async function answer() {
  busy.value = true
  try {
    const r = await axios.post(`/api/admin/chat/inbox/login-help/${props.message.id}/chat`)
    const m = props.message
    emit('open-conversation', { id: r.data.data.id, name: m.account_name || m.name, userId: m.user_id!, role: m.user_role! })
  } catch (e: any) {
    toast.error(e.response?.data?.message || 'Could not open a chat')
  } finally {
    busy.value = false
  }
}
</script>
