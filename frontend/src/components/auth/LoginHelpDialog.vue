<!--
  "Message the super admin" from the login page: someone who can't sign in writes to the school's
  super admin without an account (POST /api/login-help). The message lands in the super admin's
  Messages page under "Login help".
-->
<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-slate-900/50 backdrop-blur-[2px] p-0 sm:p-4" @click.self="$emit('close')">
      <div class="w-full sm:max-w-md max-h-[92dvh] overflow-y-auto rounded-t-3xl sm:rounded-3xl bg-white dark:bg-slate-800 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="login-help-title">
        <div class="sm:hidden flex justify-center pt-2.5"><span class="w-10 h-1 rounded-full bg-slate-300 dark:bg-slate-600"></span></div>

        <div class="relative px-6 pt-5 sm:pt-6 pb-1">
          <button type="button" class="absolute right-3 top-3 sm:top-4 p-2 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700 dark:hover:text-slate-200" aria-label="Close" @click="$emit('close')">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
          </button>
          <span class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 flex items-center justify-center">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
            </svg>
          </span>
          <h2 id="login-help-title" class="mt-4 text-lg font-semibold text-slate-900 dark:text-white">{{ message ? 'Forgot your password?' : "Can't sign in?" }}</h2>
          <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Write to your school's super admin. They'll reset your password or fix your account and get back to you.</p>
        </div>

        <div v-if="sent" class="px-6 pt-4 pb-7 text-center">
          <span class="mx-auto w-14 h-14 rounded-full bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 flex items-center justify-center">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
          </span>
          <p class="mt-4 text-base font-semibold text-slate-900 dark:text-white">Message sent</p>
          <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The super admin will get back to you - in Tusome once you can sign in, or by the phone or email you gave.</p>
          <button type="button" class="mt-6 w-full rounded-xl bg-indigo-700 px-4 py-3 text-sm font-semibold text-white hover:bg-indigo-800" @click="$emit('close')">Done</button>
        </div>

        <form v-else class="px-6 pb-6 pt-4 space-y-4" @submit.prevent="send">
          <div>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5" for="lh-name">Your name</label>
            <input id="lh-name" v-model="form.name" type="text" maxlength="120" required autocomplete="name" placeholder="e.g. Amos Okello" :class="field" />
          </div>
          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5" for="lh-login">Username or Reg No <span class="font-normal text-slate-400">(if you know it)</span></label>
              <input id="lh-login" v-model="form.login" type="text" maxlength="150" autocomplete="username" :class="field" />
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5" for="lh-contact">Phone or email</label>
              <input id="lh-contact" v-model="form.contact" type="text" maxlength="150" required autocomplete="tel" placeholder="e.g. 0772 123456 or you@example.com" :class="field" />
              <p class="mt-1 text-xs text-slate-400">So the super admin can reach you while you can't sign in.</p>
            </div>
          </div>
          <div>
            <div class="flex items-baseline justify-between mb-1.5">
              <label class="block text-sm font-medium text-slate-700 dark:text-slate-300" for="lh-message">What's wrong?</label>
              <span class="text-xs text-slate-400">{{ form.message.length }}/2000</span>
            </div>
            <textarea id="lh-message" v-model="form.message" rows="4" maxlength="2000" required placeholder="e.g. I forgot my password" :class="[field, 'resize-none']"></textarea>
            <div class="mt-2 flex flex-wrap gap-1.5">
              <button
                v-for="q in quick"
                :key="q"
                type="button"
                class="px-2.5 py-1 rounded-full border text-xs transition-colors"
                :class="form.message === q ? 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
                @click="form.message = q"
              >{{ q }}</button>
            </div>
          </div>
          <!-- people never see this; bots fill it in -->
          <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
          <p v-if="error" class="rounded-xl bg-red-50 dark:bg-red-900/30 px-3 py-2 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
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

const props = defineProps<{ login?: string; message?: string }>()
defineEmits<{ (e: 'close'): void }>()

const form = reactive({ name: '', login: props.login || '', contact: '', message: props.message || '', website: '' })
const sending = ref(false)
const sent = ref(false)
const error = ref('')
const field = 'w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 dark:text-white px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500'
const quick = ['I forgot my password', 'My account is locked', "I don't know my username", 'I am in the wrong class']

// a phone number (at least 9 digits) or an email address - the same check as the server
const contactOk = (c: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(c.trim()) || (c.replace(/\D/g, '').length >= 9 && !/[A-Za-z]/.test(c))

async function send() {
  error.value = ''
  if (!contactOk(form.contact)) {
    error.value = 'Please give a phone number or an email address so the super admin can reach you.'
    return
  }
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
