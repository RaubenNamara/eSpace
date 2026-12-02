<template>
  <!-- The top of a school report, as on the report card (ReportCard.vue): the school's badge, its
       name and details, the learner's photo; the title between gold rules; the learner's card with
       the QR code, and a small box on the right (the `side` slot). -->
  <div>
    <div class="rc-head pb-5 mb-1 border-b-4 border-indigo-500">
      <div class="rc-head-side">
        <img v-if="school?.logo_path && !logoFailed" :src="resolveAssetUrl(school.logo_path)" alt="School badge" @error="logoFailed = true" class="w-20 h-20 sm:w-24 sm:h-24 object-contain rounded-lg bg-white ring-2 ring-gray-200 dark:ring-gray-600 p-1">
        <span v-else class="school-mark bg-indigo-500 text-white font-bold print-color-exact" aria-hidden="true">{{ schoolInitials }}</span>
      </div>
      <div class="rc-head-mid">
        <h1 class="text-xl sm:text-3xl font-extrabold text-gray-900 dark:text-white uppercase tracking-wide" style="line-height: 1.3; padding-top: 2px; padding-bottom: 2px;">
          {{ school?.school_name || 'School' }}
        </h1>
        <p v-if="school?.address || school?.box_number" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;">
          {{ [school?.box_number, school?.address].filter(Boolean).join(' · ') }}
        </p>
        <p v-if="school?.phone || school?.email" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;">
          <template v-if="school?.phone"><span class="font-semibold">Tel:</span> {{ school.phone }}</template>
          <template v-if="school?.phone && school?.email"> &middot; </template>
          <template v-if="school?.email"><span class="font-semibold">Email:</span> {{ school.email }}</template>
        </p>
        <p v-if="school?.website" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;"><span class="font-semibold">Web:</span> {{ school.website }}</p>
        <p v-if="school?.motto" class="mt-0.5 text-xs sm:text-sm italic text-indigo-700 dark:text-indigo-300">&lsquo;{{ school.motto }}&rsquo;</p>
      </div>
      <div class="rc-head-side">
        <img v-if="student.profile_photo && !photoFailed" :src="resolveAssetUrl(student.profile_photo)" alt="Learner's photo" @error="photoFailed = true" class="rc-photo object-cover ring-2 ring-gray-200 dark:ring-gray-600">
        <div v-else class="rc-photo rc-photo-blank print-color-exact" role="img" aria-label="No photo">
            <!-- a passport-photo placeholder: head and shoulders -->
            <svg viewBox="0 0 84 100" width="100%" height="100%" aria-hidden="true">
              <circle cx="42" cy="38" r="17" fill="#c3d0f0" />
              <path d="M10 100 C10 76 24 64 42 64 C60 64 74 76 74 100 Z" fill="#c3d0f0" />
            </svg>
          </div>
      </div>
    </div>

    <div class="rc-title mt-5">
      <span class="rc-title-rule" aria-hidden="true"></span>
      <h2 class="rc-title-text">{{ title }}</h2>
      <span class="rc-title-rule" aria-hidden="true"></span>
    </div>
    <p class="mt-1 text-center text-xs sm:text-sm font-semibold tracking-wide text-gray-600 dark:text-gray-300">{{ subtitle }}</p>

    <div class="pdf-keep info-row mt-5">
        <div class="info-card bg-gray-50 dark:bg-gray-900/40 border-2 border-gray-300 dark:border-gray-700 rounded-xl">
          <div class="flex flex-col items-center flex-shrink-0">
            <div class="qr-frame qr-sm">
              <img v-if="qrCodeDataUrl" :src="qrCodeDataUrl" alt="Scan to open Tusome" class="block w-full h-full">
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-gray-900 dark:text-white uppercase info-name">{{ student.first_name }} {{ student.last_name }}</p>
            <div class="info-fields mt-1 text-xs">
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Admission No</span><span class="block font-medium text-gray-900 dark:text-white">{{ student.admission_number || '-' }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Class / Stream</span><span class="block font-medium text-gray-900 dark:text-white">{{ className || '-' }}{{ streamName ? ' / ' + streamName : '' }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Sex</span><span class="block font-medium text-gray-900 dark:text-white">{{ sexLabel }}</span></p>
            <p v-if="student.lin"><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">LIN</span><span class="block font-medium text-gray-900 dark:text-white">{{ student.lin }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ periodLabel }}</span><span class="block font-medium text-gray-900 dark:text-white">{{ period }}</span></p>
            <p v-if="classLevel"><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Level</span><span class="block font-medium text-gray-900 dark:text-white">{{ classLevel }}</span></p>
            </div>
          </div>
        </div>
        <div class="info-side border-2 border-gray-300 dark:border-gray-700 rounded-xl overflow-hidden bg-gray-50 dark:bg-gray-900/40">
          <div class="info-side-head bg-indigo-500 px-3 text-[11px] font-semibold text-white print-color-exact">{{ sideTitle }}</div>
          <table class="w-full text-[11px]">
            <tbody>
              <tr v-for="r in sideRows" :key="r.label">
                <td class="px-3 py-1 text-gray-500 dark:text-gray-400">{{ r.label }}</td>
                <td class="px-3 py-1 text-right font-semibold text-gray-900 dark:text-white">{{ r.value }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import QRCode from 'qrcode'
import type { SchoolSettings } from '@/types/reportCard'
import { resolveAssetUrl } from '@/utils/url'

const props = withDefaults(defineProps<{
  school: SchoolSettings | null
  student: { first_name: string; last_name: string; admission_number: string; profile_photo?: string | null; gender?: string | null; lin?: string | null }
  className: string | null
  streamName: string | null
  classLevel: string | null
  title: string
  subtitle: string
  period: string
  periodLabel?: string
  sideTitle: string
  sideRows: { label: string; value: string | number }[]
}>(), { periodLabel: 'Term' })

const logoFailed = ref(false)
const photoFailed = ref(false)
const schoolInitials = computed(() => (props.school?.school_name || 'School')
  .split(/\s+/).filter(w => /^[A-Za-z]/.test(w) && !/^(of|the|and)$/i.test(w)).slice(0, 2).map(w => w[0].toUpperCase()).join(''))
const sexLabel = computed(() => ({ male: 'Male', female: 'Female' } as Record<string, string>)[String(props.student.gender || '').toLowerCase()] || '-')

// the app's own address: scanning it opens Tusome
const qrCodeDataUrl = ref<string | null>(null)
onMounted(async () => {
  try {
    qrCodeDataUrl.value = await QRCode.toDataURL(window.location.origin, { width: 160, margin: 1, errorCorrectionLevel: 'M', color: { dark: '#1e1b4b', light: '#ffffff' } })
  } catch {
    qrCodeDataUrl.value = null
  }
})
</script>

<style scoped>
.print-color-exact {
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.rc-head {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 16px;
}
.rc-head-side {
  display: flex;
  align-items: center;
  justify-content: center;
}
.rc-head-mid {
  min-width: 0;
  text-align: center;
}
.rc-photo {
  display: block;
  width: 84px;
  height: 100px;
  border-radius: 10px;
}
.rc-photo-blank {
  position: relative;
  overflow: hidden;
  background-color: #eef2fc;
  border: 2px solid #bbcbf1;
}
.rc-photo-blank svg {
  display: block;
}
@media (max-width: 480px) {
  .rc-head { grid-template-columns: 1fr 1fr; }
  .rc-head-mid { grid-column: 1 / -1; grid-row: 2; }
  .rc-photo { width: 64px; height: 76px; }
}
.school-mark {
  display: inline-block;
  width: 80px;
  height: 80px;
  line-height: 80px;
  text-align: center;
  border-radius: 12px;
  font-size: 28px;
  letter-spacing: 1px;
}
.rc-title {
  display: flex;
  align-items: center;
  gap: 14px;
}
.rc-title-rule {
  flex: 1;
  min-width: 24px;
  height: 0;
  border-top: 2px solid #d9a520;
}
.rc-title-text {
  margin: 0;
  font-size: 17px;
  line-height: 1.4;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  text-align: center;
  color: #14307d;
}
.dark .rc-title-text { color: #dce4f8; }
@media (max-width: 480px) {
  .rc-title-text { font-size: 13px; letter-spacing: 0.06em; }
}
/* the learner and the box beside them: one compact row, the same height */
.info-row {
  display: flex;
  gap: 10px;
  align-items: stretch;
}
.info-card {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 12px;
}
.info-side {
  flex: 0 0 210px;
  display: flex;
  flex-direction: column;
}
.info-side table { flex: 1; margin-bottom: 4px; }
/* roomy line heights: the PDF capture (html2canvas) clips glyphs set tight */
.info-side-head { padding-top: 4px; padding-bottom: 4px; line-height: 1.6; }
.info-side td { line-height: 1.6; }
.info-name {
  /* the learner's name: bold, in the serif of the school's name above it */
  font-family: Georgia, 'Times New Roman', serif;
  font-weight: 700;
  font-size: 17px;
  letter-spacing: 0.04em;
  line-height: 1.5;
  padding-bottom: 1px;
  overflow-wrap: anywhere;
}
@media (max-width: 480px) {
  .info-name { font-size: 15px; }
}
.info-fields p { line-height: 1.5; }
.info-fields {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 18px;
}
.qr-sm {
  width: 44px !important;
  height: 44px !important;
  padding: 3px !important;
}
@media (max-width: 560px) {
  .info-row { flex-direction: column; }
  .info-side { flex-basis: auto; }
}
.qr-frame {
  width: 56px;
  height: 56px;
  padding: 4px;
  background-color: #ffffff;
  border: 2px solid #4338ca;
  border-radius: 8px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
}
</style>
