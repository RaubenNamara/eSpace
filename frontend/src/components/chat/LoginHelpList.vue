<!--
  The super admin's "Login help" inbox: messages written on the login page by people who could not
  sign in (LoginHelpController). Rows look like the chat list; picking one opens it in the right
  pane (LoginHelpDetail). Waiting ones first, then the sorted-out ones.
-->
<template>
  <div class="pb-2">
    <div v-if="loading && !messages.length" class="text-center py-10 text-[var(--wa-muted)] text-sm">Loading…</div>

    <div v-else-if="!messages.length" class="flex flex-col items-center text-center py-14 px-8">
      <span class="w-14 h-14 rounded-full bg-[var(--wa-chip-on)] text-[var(--wa-green)] flex items-center justify-center mb-4">
        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
      </span>
      <p class="text-[15px] font-semibold text-[var(--wa-text)]">No login help messages</p>
      <p class="mt-1 text-sm text-[var(--wa-muted)]">When someone who can't sign in writes from the login page, their message shows here.</p>
    </div>

    <template v-else>
      <template v-for="group in groups" :key="group.key">
        <p v-if="group.items.length" class="px-4 pt-3 pb-1 text-[12px] font-semibold uppercase tracking-wide text-[var(--wa-muted)]">
          {{ group.label }} <span class="font-medium">· {{ group.items.length }}</span>
        </p>
        <button
          v-for="m in group.items"
          :key="m.id"
          type="button"
          class="w-full flex items-center gap-3 pl-3 pr-3 py-2.5 text-left rounded-xl transition-colors"
          :class="selectedId === m.id ? 'bg-[var(--wa-active)]' : 'hover:bg-[var(--wa-hover)]'"
          @click="emit('select', m)"
        >
          <span
            class="w-[46px] h-[46px] flex-shrink-0 rounded-full flex items-center justify-center text-[15px] font-semibold"
            :class="m.handled_at ? 'bg-[var(--wa-hover)] text-[var(--wa-muted)]' : 'bg-[var(--wa-chip-on)] text-[var(--wa-green)]'"
          >{{ initials(m.name) }}</span>
          <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
              <span class="text-[15.5px] leading-[21px] text-[var(--wa-text)] truncate" :class="m.handled_at ? '' : 'font-semibold'">{{ m.name }}</span>
              <span class="text-[12px] flex-shrink-0" :class="m.handled_at ? 'text-[var(--wa-muted)]' : 'text-[var(--wa-green)] font-semibold'">{{ shortWhen(m.created_at) }}</span>
            </span>
            <span class="flex items-center justify-between gap-2 mt-0.5">
              <span class="text-[14px] leading-5 text-[var(--wa-muted)] truncate">{{ m.message }}</span>
              <span v-if="!m.handled_at" class="w-2.5 h-2.5 flex-shrink-0 rounded-full bg-[var(--wa-green)]" aria-label="Waiting"></span>
              <svg v-else class="w-4 h-4 flex-shrink-0 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-label="Sorted out"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
            </span>
            <span class="block mt-0.5 text-[12px] text-[var(--wa-muted)] truncate">
              <template v-if="m.account_name">{{ roleLabel(m.user_role) }}{{ sameName(m) ? ' account' : ` · ${m.account_name}` }}<template v-if="m.class_label"> · {{ m.class_label }}</template></template>
              <template v-else>No matching account<template v-if="m.login"> for "{{ m.login }}"</template></template>
            </span>
          </span>
        </button>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'
import type { LoginHelpMessage } from './loginHelp'
import { initials, roleLabel, shortWhen } from './loginHelp'

defineProps<{ selectedId?: number | null }>()
const emit = defineEmits<{
  (e: 'select', value: LoginHelpMessage): void
  (e: 'changed', open: number): void
  (e: 'loaded', messages: LoginHelpMessage[]): void
}>()
const toast = useToastStore()
const messages = ref<LoginHelpMessage[]>([])
const loading = ref(false)
const sameName = (m: LoginHelpMessage) => (m.account_name || '').trim().toLowerCase() === m.name.trim().toLowerCase()

const groups = computed(() => [
  { key: 'open', label: 'Waiting for you', items: messages.value.filter(m => !m.handled_at) },
  { key: 'done', label: 'Sorted out', items: messages.value.filter(m => m.handled_at) },
])

async function load() {
  loading.value = true
  try {
    const r = await axios.get('/api/admin/chat/inbox/login-help')
    messages.value = r.data?.data?.messages || []
    emit('changed', Number(r.data?.data?.open || 0))
    emit('loaded', messages.value)
  } catch {
    toast.error('Could not load the login help messages')
  } finally {
    loading.value = false
  }
}

onMounted(load)
defineExpose({ load })
</script>
