<!--
  "Message the super admin" from the login page: someone who can't sign in writes to the school's
  super admin without an account (POST /api/login-help). The message lands in the super admin's
  Messages page under "Login help".
-->
<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" @click.self="$emit('close')">
      <div class="w-full sm:max-w-md max-h-[92dvh] overflow-y-auto rounded-t-2xl sm:rounded-2xl bg-white dark:bg-slate-800 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="login-help-title">
        <div class="flex items-start justify-between gap-3 px-5 pt-5">
          <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 flex items-center justify-center flex-shrink-0">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
              </svg>
            </span>
            <div>
              <h2 id="login-help-title" class="text-base font-semibold text-slate-900 dark:text-white">Message the super admin</h2>
              <p class="text-xs text-slate-500 dark:text-slate-400">Can't sign in? Tell the super admin and they will help you.</p>
            </div>
          </div>
          <button type="button" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700" aria-label="Close" @click="$emit('close')">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
          </button>
        </div>

        <div v-if="sent" class="px-5 py-8 text-center">
          <p class="text-sm font-semibold text-slate-900 dark:text-white">Your message has been sent.</p>
          <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The super admin will get back to you - in Tusome once you can sign in, or by the phone or email you gave.</p>
          <button type="button" class="mt-5 px-4 py-2 rounded-xl bg-indigo-700 text-white text-sm font-semibold hover:bg-indigo-800" @click="$emit('close')">Close</button>
        </div>

        <form v-else class="px-5 pb-5 pt-4 space-y-3" @submit.prevent="send">
          <div>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="lh-name">Your name *</label>
            <input id="lh-name" v-model="form.name" type="text" maxlength="120" required class="w-full rounded-xl border border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-white px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="lh-login">Your username or Reg No</label>
            <input id="lh-login" v-model="form.login" type="text" maxlength="150" autocomplete="username" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-white px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="lh-contact">Phone or email (to reach you)</label>
            <input id="lh-contact" v-model="form.contact" type="text" maxlength="150" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-white px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="lh-message">Message *</label>
            <textarea id="lh-message" v-model="form.message" rows="4" maxlength="2000" required placeholder="e.g. I forgot my password" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-white px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"></textarea>
          </div>
          <!-- people never see this; bots fill it in -->
          <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
          <p v-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
          <button type="submit" :disabled="sending" class="w-full rounded-xl bg-indigo-700 px-4 py-3 text-sm font-semibold text-white hover:bg-indigo-800 disabled:opacity-60">
            {{ sending ? 'Sending…' : 'Send to the super admin' }}
          </button>
        </form>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import axios from 'axios'

const props = defineProps<{ login?: string }>()
defineEmits<{ (e: 'close'): void }>()

const form = reactive({ name: '', login: props.login || '', contact: '', message: '', website: '' })
const sending = ref(false)
const sent = ref(false)
const error = ref('')

async function send() {
  error.value = ''
  sending.value = true
  try {
    await axios.post('/api/login-help', form)
    sent.value = true
  } catch (e: any) {
    const errors = e.response?.data?.errors
    error.value = (errors && Object.values(errors)[0]) as string || e.response?.data?.message || 'Could not send your message. Please try again.'
  } finally {
    sending.value = false
  }
}
</script>
