<template>
  <div>
    <PageHeader title="Settings" description="The school's profile - its name, logo and contact details, shown on report cards and other documents." icon="wrench" accent="indigo" />

    <!-- Toast -->
    <transition name="toast">
      <div
        v-if="successMessage"
        class="fixed top-6 right-6 z-50 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-green-200 dark:border-green-800 p-4 flex items-center gap-4 min-w-[280px] max-w-[calc(100vw-3rem)]"
      >
        <div class="flex-shrink-0 w-10 h-10 bg-green-100 dark:bg-green-900/40 rounded-full flex items-center justify-center">
          <svg class="w-6 h-6 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
          </svg>
        </div>
        <p class="text-sm text-gray-700 dark:text-gray-300">{{ successMessage }}</p>
      </div>
    </transition>

    <!-- the admin's own view, not the school's -->
    <div class="card max-w-3xl rounded-2xl mb-6">
      <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">Easy reading</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">How Tusome looks for you only.</p>
      <ReadingPanel class="max-w-md" />
    </div>

    <div class="card max-w-3xl rounded-2xl">
      <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">School Profile</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">
        Shown on every report card header and other school-branded documents.
      </p>

      <!-- Logo -->
      <div class="flex items-center gap-5 mb-6 pb-6 border-b border-gray-100 dark:border-gray-700">
        <div class="w-20 h-20 rounded-xl bg-gray-100 dark:bg-gray-700 flex items-center justify-center overflow-hidden flex-shrink-0 border border-gray-200 dark:border-gray-600">
          <img v-if="settings.logo_path && !logoBroken" :src="resolveAssetUrl(settings.logo_path)" alt="School logo" class="w-full h-full object-contain" @error="logoBroken = true">
          <svg v-else class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M14 8h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
          </svg>
        </div>
        <div>
          <input ref="logoInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="handleLogoSelect">
          <button
            type="button"
            @click="logoInput?.click()"
            :disabled="uploadingLogo"
            class="px-4 py-2 text-sm font-medium border border-gray-300 dark:border-gray-600 dark:text-gray-200 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50"
          >
            {{ uploadingLogo ? 'Uploading...' : 'Change Logo' }}
          </button>
          <p class="text-xs text-gray-400 dark:text-gray-500 mt-1.5">PNG, JPEG, or WebP - up to 2MB</p>
        </div>
      </div>

      <!-- Form -->
      <form @submit.prevent="saveSettings" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">School Name</label>
            <input aria-label="School Name" v-model="settings.school_name" type="text" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">P.O. Box</label>
            <input aria-label="P.O. Box" v-model="settings.box_number" type="text" placeholder="P. O. Box, 212 Kampala" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Website</label>
            <input aria-label="Website" v-model="settings.website" type="text" placeholder="www.example.net" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Email</label>
            <input aria-label="Email" v-model="settings.email" type="email" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Contact Phone</label>
            <input aria-label="Contact Phone" v-model="settings.phone" type="text" placeholder="+256 776960740" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Motto</label>
            <input aria-label="Motto" v-model="settings.motto" type="text" placeholder="'Have to Give'" class="input-field">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
            <input aria-label="Address" v-model="settings.address" type="text" class="input-field">
          </div>
        </div>

        <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
          <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Awards Shown on Report Card</label>
          <p class="text-xs text-gray-400 dark:text-gray-500 mb-2">
            A student can earn more active badges than fit neatly on one report card. This caps how many appear on the printed report - the most prestigious ones are always kept.
          </p>
          <select v-model.number="settings.max_awards_on_report_card" aria-label="Awards shown on report card" class="input-field max-w-[140px]">
            <option :value="1">1 award</option>
            <option :value="2">2 awards</option>
            <option :value="3">3 awards</option>
            <option :value="4">4 awards</option>
          </select>
        </div>

        <div class="pt-2">
          <button
            type="submit"
            :disabled="saving"
            class="px-5 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 disabled:opacity-50"
          >
            {{ saving ? 'Saving...' : 'Save Changes' }}
          </button>
        </div>
      </form>
    </div>

    <!-- Student Voice: the button on learners' dashboards (opens it signed in with their Tusome account) -->
    <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
      <div class="flex items-start justify-between gap-4">
        <div>
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Student Voice</h2>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Learners see a <strong>Student Voice</strong> button on their dashboard. It opens the school's anonymous feedback polls already signed in with their Tusome account - no voting numbers. Switch it off when no vote is running.
          </p>
        </div>
        <button
          type="button"
          role="switch"
          :aria-checked="!!settings.student_voice_enabled"
          aria-label="Show Student Voice to learners"
          class="relative mt-1 h-7 w-12 shrink-0 rounded-full transition"
          :class="settings.student_voice_enabled ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'"
          @click="settings.student_voice_enabled = settings.student_voice_enabled ? 0 : 1"
        >
          <span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all" :class="settings.student_voice_enabled ? 'left-6' : 'left-1'" />
        </button>
      </div>
      <label class="mt-4 block text-sm font-medium text-gray-700 dark:text-gray-300">Student Voice address</label>
      <input aria-label="Student Voice address" v-model="settings.student_voice_url" type="url" placeholder="https://studentvoice.stmark.sc.ug" class="input-field mt-1" />
      <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
        Both systems also need the same secret key: STUDENT_VOICE_API_KEY in Tusome's backend/.env and TUSOME_API_KEY in Student Voice's.
      </p>
      <button
        type="button"
        :disabled="savingVoice"
        class="mt-4 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
        @click="saveStudentVoice"
      >
        {{ savingVoice ? 'Saving...' : 'Save Student Voice' }}
      </button>
    </div>

    <!-- Voice calls in Chats: who may call, when, and whether calls are recorded -->
    <div id="voice-calls" class="mt-6 rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
      <div class="flex items-start justify-between gap-4">
        <div>
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Voice calls in Chats</h2>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            When on, staff can call each other, and teachers and their own students can call each other. The super admin can call anyone. A teacher who is busy can turn off <strong>Students can call me</strong>. Every call is listed in <router-link to="/admin/voice-calls" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-300">Voice calls</router-link>.
          </p>
        </div>
        <button
          type="button"
          role="switch"
          :aria-checked="!!settings.chat_calls_enabled"
          aria-label="Allow voice calls in Chats"
          class="relative mt-1 h-7 w-12 shrink-0 rounded-full transition"
          :class="settings.chat_calls_enabled ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'"
          @click="settings.chat_calls_enabled = settings.chat_calls_enabled ? 0 : 1"
        >
          <span class="absolute top-1 h-5 w-5 rounded-full bg-white transition-all" :class="settings.chat_calls_enabled ? 'left-6' : 'left-1'" />
        </button>
      </div>
      <div class="mt-4 flex flex-wrap items-end gap-4">
        <label class="flex flex-col text-sm font-medium text-gray-700 dark:text-gray-300">From<input v-model="settings.chat_calls_from" type="time" class="input-field mt-1 w-36" /></label>
        <label class="flex flex-col text-sm font-medium text-gray-700 dark:text-gray-300">To<input v-model="settings.chat_calls_to" type="time" class="input-field mt-1 w-36" /></label>
        <p class="pb-2 text-xs text-gray-500 dark:text-gray-400">Nobody can start a call outside these hours.</p>
      </div>
      <div class="mt-5 space-y-3" :class="{ 'opacity-60': !settings.chat_calls_enabled }">
        <label class="flex items-start gap-3">
          <input v-model="settings.chat_calls_students" type="checkbox" :true-value="1" :false-value="0" :disabled="!settings.chat_calls_enabled" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-indigo-600 dark:border-gray-600" />
          <span class="text-sm"><span class="font-medium text-gray-900 dark:text-white">Students can call each other</span><span class="block text-gray-500 dark:text-gray-400">Only students who are in the same class. A student can block another in their chat.</span></span>
        </label>
        <label class="flex items-start gap-3">
          <input v-model="settings.chat_calls_record" type="checkbox" :true-value="1" :false-value="0" :disabled="!settings.chat_calls_enabled" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-indigo-600 dark:border-gray-600" />
          <span class="text-sm"><span class="font-medium text-gray-900 dark:text-white">Record calls</span><span class="block text-gray-500 dark:text-gray-400">Both people are told on the screen. Only administrators can listen, and each recording is deleted after 30 days. Tell parents and staff before you turn this on.</span></span>
        </label>
      </div>
      <p v-if="settings.chat_calls_enabled && settings.chat_calls_relay === false" class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-900/30 dark:text-amber-100">
        The call relay is not set up on this server yet. Calls work between devices on the same school network, but most calls from mobile data will not connect. Whoever looks after the server can follow docs/voice-calls.md.
      </p>
      <button type="button" :disabled="savingCalls" class="mt-4 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" @click="saveCalls">
        {{ savingCalls ? 'Saving...' : 'Save voice calls' }}
      </button>
    </div>

    <!-- eNotes from Word: teachers upload notes they already wrote (the super admin decides) -->
    <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
      <div class="flex items-start justify-between gap-4">
        <div>
          <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Word documents in eNotes</h2>
          <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            When on, teachers creating an eNote topic can upload a <strong>Word document (.docx)</strong> with notes they already wrote. Once they have chosen the class, subject and topic, the notes open in the editor for that topic, ready to edit. Off by default.
          </p>
          <p v-if="!isSuperAdmin" class="mt-2 text-xs text-gray-400 dark:text-gray-500">Only the super admin can change this.</p>
        </div>
        <button
          type="button"
          role="switch"
          :aria-checked="!!settings.enote_word_import"
          aria-label="Let teachers upload Word documents into eNotes"
          class="relative mt-1 h-7 w-12 shrink-0 rounded-full transition disabled:cursor-not-allowed disabled:opacity-60"
          :class="settings.enote_word_import ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'"
          :disabled="!isSuperAdmin || savingWord"
          @click="toggleWordImport"
        >
          <span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all" :class="settings.enote_word_import ? 'left-6' : 'left-1'" />
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import ReadingPanel from '@/components/common/ReadingPanel.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import apiService from '@/services/api'
import { resolveAssetUrl } from '@/utils/url'
import { useToastStore } from '@/stores/toast'

// A logo whose file is missing (e.g. a copied database) shows the empty logo box, not a broken picture
const logoBroken = ref(false)
const toast = useToastStore()

interface SchoolSettings {
  school_name: string
  logo_path: string | null
  box_number: string | null
  website: string | null
  email: string | null
  phone: string | null
  motto: string | null
  address: string | null
  max_awards_on_report_card: number
  student_voice_enabled: number
  student_voice_url: string | null
  enote_word_import: number
  chat_calls_enabled: number
  chat_calls_from: string
  chat_calls_to: string
  chat_calls_students: number
  chat_calls_record: number
  /** false: no TURN relay in backend/.env, so calls between networks mostly fail */
  chat_calls_relay?: boolean
}

const settings = ref<SchoolSettings>({
  school_name: '',
  logo_path: null,
  box_number: null,
  website: null,
  email: null,
  phone: null,
  motto: null,
  address: null,
  max_awards_on_report_card: 2,
  student_voice_enabled: 0,
  student_voice_url: null,
  enote_word_import: 0,
  chat_calls_enabled: 0,
  chat_calls_from: '07:00',
  chat_calls_to: '20:00',
  chat_calls_students: 0,
  chat_calls_record: 0
})

const isSuperAdmin = computed(() => useAuthStore().userRole === 'super_admin')
const savingWord = ref(false)
/** Word uploads in eNotes: saved as soon as the super admin flips the switch */
const toggleWordImport = async () => {
  if (!isSuperAdmin.value) return
  const next = settings.value.enote_word_import ? 0 : 1
  savingWord.value = true
  try {
    const response = await apiService.put('/admin/settings', { enote_word_import: next })
    if (response.data.success) {
      settings.value.enote_word_import = next
      showSuccess(next ? 'Teachers can now upload Word documents into eNotes' : 'Word uploads in eNotes are off')
    } else {
      toast.error(response.data.message || 'Failed to save')
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to save')
  } finally {
    savingWord.value = false
  }
}

const savingCalls = ref(false)
const saveCalls = async () => {
  savingCalls.value = true
  try {
    const response = await apiService.put('/admin/settings', {
      chat_calls_enabled: settings.value.chat_calls_enabled ? 1 : 0,
      chat_calls_from: settings.value.chat_calls_from.slice(0, 5),
      chat_calls_to: settings.value.chat_calls_to.slice(0, 5),
      chat_calls_students: settings.value.chat_calls_students ? 1 : 0,
      chat_calls_record: settings.value.chat_calls_record ? 1 : 0
    })
    if (response.data.success) showSuccess(settings.value.chat_calls_enabled ? 'Voice calls are on' : 'Voice calls are off')
    else toast.error(response.data.message || 'Failed to save')
  } catch (error: any) {
    toast.error(Object.values(error.response?.data?.errors ?? {}).flat()[0] as string || error.response?.data?.message || 'Failed to save')
  } finally {
    savingCalls.value = false
  }
}

const savingVoice = ref(false)
/** Student Voice switch and address, saved on their own */
const saveStudentVoice = async () => {
  savingVoice.value = true
  try {
    const response = await apiService.put('/admin/settings', {
      student_voice_enabled: settings.value.student_voice_enabled ? 1 : 0,
      student_voice_url: settings.value.student_voice_url ?? ''
    })
    if (response.data.success) {
      showSuccess(settings.value.student_voice_enabled ? 'Student Voice is on for learners' : 'Student Voice is off for learners')
    } else {
      toast.error(response.data.message || 'Failed to save Student Voice')
    }
  } catch (error: any) {
    toast.error(error.response?.data?.errors?.student_voice_url || error.response?.data?.message || 'Failed to save Student Voice')
  } finally {
    savingVoice.value = false
  }
}

const saving = ref(false)
const uploadingLogo = ref(false)
const successMessage = ref('')
const logoInput = ref<HTMLInputElement | null>(null)

const showSuccess = (message: string) => {
  successMessage.value = message
  setTimeout(() => { successMessage.value = '' }, 4000)
}

const fetchSettings = async () => {
  try {
    const response = await apiService.get('/admin/settings')
    if (response.data.success && response.data.data) {
      settings.value = { ...settings.value, ...response.data.data }
    }
  } catch (error) {
    console.error('Failed to fetch settings:', error)
  }
}

const saveSettings = async () => {
  saving.value = true
  try {
    const response = await apiService.put('/admin/settings', {
      school_name: settings.value.school_name,
      box_number: settings.value.box_number,
      website: settings.value.website,
      email: settings.value.email,
      phone: settings.value.phone,
      motto: settings.value.motto,
      address: settings.value.address,
      max_awards_on_report_card: settings.value.max_awards_on_report_card
    })
    if (response.data.success) {
      showSuccess('School settings saved')
    } else {
      toast.error(response.data.message || 'Failed to save settings')
    }
  } catch (error: any) {
    console.error('Failed to save settings:', error)
    toast.error(error.response?.data?.message || 'Failed to save settings')
  } finally {
    saving.value = false
  }
}

const handleLogoSelect = async (event: Event) => {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  if (!file) return

  uploadingLogo.value = true
  try {
    const formData = new FormData()
    formData.append('logo', file)
    const response = await apiService.post('/admin/settings/logo', formData, {
      headers: { 'Content-Type': 'multipart/form-data' }
    })
    if (response.data.success) {
      settings.value.logo_path = response.data.data.logo_path
      logoBroken.value = false
      showSuccess('Logo updated')
    } else {
      toast.error(response.data.message || 'Failed to upload logo')
    }
  } catch (error: any) {
    console.error('Failed to upload logo:', error)
    toast.error(error.response?.data?.message || 'Failed to upload logo')
  } finally {
    uploadingLogo.value = false
    target.value = ''
  }
}

onMounted(() => {
  fetchSettings()
})
</script>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
}

.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateX(100%) scale(0.8);
}
</style>
