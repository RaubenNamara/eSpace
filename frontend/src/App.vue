<template>
  <div id="app" :class="{ 'dark': themeStore.isDarkMode }">
    <router-view />
    <ToastContainer />
    <ConfirmDialog />
    <UpdateBanner />
    <!-- Voice calls ring on every page; someone taking an assessment is not interrupted -->
    <CallOverlay v-if="callsFor" :key="callsFor" :quiet="route.name === 'StudentAssignmentAnswer'" />
    <!-- Suspended from the developer portal for an update (utils/maintenance.ts) -->
    <MaintenanceScreen v-if="maintenanceBlocks" :state="maintenance!" />
    <div v-else-if="maintenance?.on && maintenance.bypass && route.name !== 'DevPortal'" class="fixed top-0 inset-x-0 z-[11000] bg-amber-500 text-gray-950 text-center text-xs font-semibold py-1 print:hidden" role="status">
      Tusome is suspended for everyone else - you can use it because you are signed in to the developer portal.
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useThemeStore } from './stores/theme'
import { useAuthStore } from './stores/auth'
import { useReadingStore } from './stores/reading'
import ToastContainer from './components/common/ToastContainer.vue'
import ConfirmDialog from './components/common/ConfirmDialog.vue'
import UpdateBanner from './components/common/UpdateBanner.vue'
import CallOverlay from './components/chat/CallOverlay.vue'
import MaintenanceScreen from './components/common/MaintenanceScreen.vue'
import { maintenance, checkMaintenance } from './utils/maintenance'

const themeStore = useThemeStore()
const authStore = useAuthStore()
const route = useRoute()
useReadingStore() // puts the person's easy reading choices on the page, and takes them off at sign-out

// While Tusome is suspended for an update, the public website pages and the developer portal stay
// open; everything else (sign-in included) is covered by the "being updated" screen.
const OPEN_DURING_MAINTENANCE = new Set(['Landing', 'Privacy', 'Guide', 'ForAudience', 'DevPortal'])
const maintenanceBlocks = computed(() =>
  !!maintenance.value?.on && !maintenance.value.bypass && !OPEN_DURING_MAINTENANCE.has(String(route.name ?? '')))
onMounted(() => { checkMaintenance() })

const callsFor = computed(() => {
  const u = authStore.user
  return authStore.isAuthenticated && u && ['student', 'teacher', 'hod', 'super_admin'].includes(String(u.role)) ? `${u.role}:${u.id}` : ''
})

const preventContextMenu = (event: MouseEvent) => {
  event.preventDefault()
}

const preventInspectionShortcuts = (event: KeyboardEvent) => {
  const key = event.key.toLowerCase()
  const modifier = event.ctrlKey || event.metaKey
  const blocked =
    event.key === 'F12' ||
    (modifier && event.shiftKey && ['c', 'i', 'j', 'k'].includes(key)) ||
    (modifier && key === 'u')

  if (blocked) {
    event.preventDefault()
    event.stopPropagation()
  }
}

watch(
  () => authStore.isAuthenticated,
  (authenticated) => {
    if (authenticated) {
      document.addEventListener('contextmenu', preventContextMenu, true)
      document.addEventListener('keydown', preventInspectionShortcuts, true)
    } else {
      document.removeEventListener('contextmenu', preventContextMenu, true)
      document.removeEventListener('keydown', preventInspectionShortcuts, true)
    }
  },
  { immediate: true }
)

// Every tab shares one sign-in (the same browser cookie). When another tab signs out, or signs in
// as someone else, this tab would otherwise go on looking like the old account while the server
// answers as the new one ("Insufficient permissions" everywhere). So it follows: back to the
// login page, or reloaded as whoever is signed in now.
const accountOf = (raw: string | null) => {
  try {
    const u = raw ? JSON.parse(raw) : null
    return u ? `${u.role}:${u.id}` : ''
  } catch {
    return ''
  }
}
const onStorage = (e: StorageEvent) => {
  if (e.key !== 'user' && e.key !== null) return
  const mine = authStore.user ? `${authStore.user.role}:${authStore.user.id}` : ''
  const now = accountOf(localStorage.getItem('user'))
  if (now === mine) return
  if (!now) window.location.href = '/login'
  else window.location.reload()
}
onMounted(() => window.addEventListener('storage', onStorage))
onBeforeUnmount(() => {
  window.removeEventListener('storage', onStorage)
  document.removeEventListener('contextmenu', preventContextMenu, true)
  document.removeEventListener('keydown', preventInspectionShortcuts, true)
})

onMounted(() => {
  // Reads the saved/system preference and applies it - themeStore.isDarkMode is a reactive
  // Pinia ref, so binding straight to it in the template (rather than a local copy that only
  // updated via a $subscribe callback registered too late to catch this call) keeps #app in
  // sync with every other dark: class in the app, not just document.documentElement.
  themeStore.loadTheme()
})
</script>

<style>
#app {
  min-height: 100vh;
  transition: background-color 0.3s ease, color 0.3s ease;
}

#app.dark {
  background-color: var(--neo-canvas, #151e2f);
  color: #f1f5f9;
}

#app:not(.dark) {
  background-color: var(--neo-canvas, #f2ebe2);
  color: #1e293b;
}
</style>
