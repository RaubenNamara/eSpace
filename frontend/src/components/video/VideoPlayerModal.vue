<template>
  <div class="fixed inset-0 bg-stone-950/80 backdrop-blur-sm flex items-center justify-center z-50 p-2 sm:p-4" @click.self="$emit('close')">
    <div class="vpm w-full h-full sm:h-auto sm:max-w-4xl sm:rounded-3xl shadow-2xl overflow-hidden flex flex-col">
      <!-- Header -->
      <div class="vpm-head flex-shrink-0 px-4 sm:px-6 py-3.5 sm:py-4">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0 flex items-center gap-3">
            <span class="hidden sm:flex w-10 h-10 flex-shrink-0 rounded-2xl bg-indigo-700 text-white items-center justify-center shadow-sm" aria-hidden="true">
              <svg class="w-5 h-5 ml-0.5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z" /></svg>
            </span>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-bold text-stone-900 dark:text-white leading-tight truncate">{{ video.title }}</h2>
              <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-stone-600 dark:text-stone-300">
                <span v-if="video.subject_name" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200 font-semibold">{{ video.subject_name }}</span>
                <span v-if="teacherName" class="truncate">By {{ teacherName }}</span>
              </div>
            </div>
          </div>
          <button
            type="button"
            class="p-2 rounded-xl text-stone-500 hover:text-stone-900 hover:bg-amber-100/70 dark:text-stone-300 dark:hover:bg-stone-700 transition-colors flex-shrink-0"
            aria-label="Close"
            @click="$emit('close')"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>
      </div>

      <!-- Player: plays as it arrives (the server sends a light web copy); a copy saved on this
           device plays from there -->
      <div class="relative flex-1 bg-black flex items-center justify-center min-h-[200px]">
        <video
          v-if="videoSrc"
          :src="videoSrc"
          :poster="posterUrl"
          controls
          autoplay
          playsinline
          preload="auto"
          class="w-full max-h-[75vh]"
          @waiting="buffering = true"
          @playing="buffering = false"
          @canplay="buffering = false"
          @timeupdate="onTimeUpdate"
          @pause="sendProgress"
          @ended="sendProgress"
        ></video>
        <span v-if="buffering" class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
          <span class="w-12 h-12 rounded-full border-4 border-white/25 border-t-amber-400 animate-spin"></span>
        </span>
      </div>

      <!-- Description, and saving it on this device -->
      <div class="vpm-foot flex-shrink-0 px-4 sm:px-6 py-3 flex flex-wrap items-center gap-3">
        <p v-if="video.description" class="min-w-0 flex-1 text-sm text-stone-600 dark:text-stone-300">{{ video.description }}</p>
        <span v-else class="flex-1"></span>
        <span v-if="saved" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
          Saved on this device
        </span>
        <button
          v-else
          type="button"
          class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold border border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-200 hover:bg-amber-100/70 dark:hover:bg-amber-900/30 disabled:opacity-70"
          :disabled="saving"
          title="Keep a copy on this device, so it plays without the internet next time"
          @click="saveForOffline"
        >
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
          <template v-if="saving">Saving… {{ saveProgress }}%</template>
          <template v-else>Save on this device</template>
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount } from 'vue'
import type { VideoResource } from '@/types/video'
import { resolveAssetUrl } from '@/utils/url'
import { isVideoCached, loadCachedVideo } from '@/utils/videoCache'
import apiService from '@/services/api'

const props = withDefaults(defineProps<{ video: VideoResource; trackProgress?: boolean }>(), {
  trackProgress: false,
})
defineEmits(['close'])

const url = computed(() => resolveAssetUrl(props.video.file_path))
const posterUrl = computed(() => `${url.value}${url.value.includes('?') ? '&' : '?'}poster=1`)
const videoSrc = ref('')
const buffering = ref(true)
const saved = ref(false)
const saving = ref(false)
const saveProgress = ref(0)
const abort = new AbortController()

// Plays at once: a copy already saved on this device from there (instant, works offline);
// otherwise streamed straight from the server - no waiting for the whole file first
onMounted(async () => {
  try {
    if (await isVideoCached(url.value)) {
      const src = await loadCachedVideo(url.value, () => {}, abort.signal)
      if (abort.signal.aborted) return URL.revokeObjectURL(src)
      videoSrc.value = src
      saved.value = true
      return
    }
  } catch {
    // saved copy unreadable: stream instead
  }
  if (!abort.signal.aborted) videoSrc.value = url.value
})

/** Keep a copy on this device, while it carries on playing */
async function saveForOffline() {
  saving.value = true
  saveProgress.value = 0
  try {
    const blobUrl = await loadCachedVideo(url.value, (p) => { saveProgress.value = p }, abort.signal)
    URL.revokeObjectURL(blobUrl)
    saved.value = true
  } catch {
    // not saved (no space, private window, closed): nothing else changes
  } finally {
    saving.value = false
  }
}

onBeforeUnmount(() => {
  abort.abort()
  if (videoSrc.value.startsWith('blob:')) URL.revokeObjectURL(videoSrc.value)
})

const teacherName = computed(() => {
  if (!props.video.teacher_first_name) return ''
  return `${props.video.teacher_first_name} ${props.video.teacher_last_name || ''}`.trim()
})

// Engagement analytics (Teacher/HOD/Admin dashboards) - only sent when a student is actually
// watching (trackProgress), not when a teacher/HOD/admin previews the same modal. Throttled to
// once per 15s of playback plus on pause/end, rather than every timeupdate tick (several per
// second) - see Student\VideoController::recordWatchProgress for the write side.
let lastSent = 0
function onTimeUpdate(e: Event) {
  if (!props.trackProgress) return
  const el = e.target as HTMLVideoElement
  if (!el.duration || Date.now() - lastSent < 15000) return
  sendProgress(e)
}

function sendProgress(e: Event) {
  if (!props.trackProgress) return
  const el = e.target as HTMLVideoElement
  if (!el.duration) return
  lastSent = Date.now()
  const percentage = Math.min(100, (el.currentTime / el.duration) * 100)
  apiService.post(`/student/videos/${props.video.id}/watch-progress`, { percentage_watched: percentage }).catch(() => {})
}
</script>

<style scoped>
/* cream around the black player */
.vpm { background: #fffaf0; }
.vpm-head { background: #fbf3e1; border-bottom: 1px solid #efe3c8; }
.vpm-foot { background: #fffaf0; border-top: 1px solid #efe3c8; }
</style>

<style>
html.dark .vpm { background: #1c1917; }
html.dark .vpm-head { background: #292524; border-bottom-color: #3f3a33; }
html.dark .vpm-foot { background: #1c1917; border-top-color: #3f3a33; }
</style>
