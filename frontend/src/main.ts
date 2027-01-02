import { createApp } from 'vue'
import { createPinia } from 'pinia'
import axios from 'axios'
import { useRegisterSW } from 'virtual:pwa-register/vue'
import App from './App.vue'
import router from './router'
import { installOfflineSupport } from './utils/offline/adapter'
import { installFriendlyErrors } from './utils/friendlyErrors'
import api from './services/api'
import { captureInstallPrompt } from './utils/install'
import { installMotion } from './utils/motion'
import { installAppUpdate, setUpdateActivator, updateReady } from './utils/appUpdate'
import './assets/style.css'
import './assets/enote-sheet.css'
import './assets/clay-glass.css'
import './assets/note-styles.css'
import './assets/reading.css'
// the handwriting a learner can choose for their mark sheet (bundled, so it works offline)
import '@fontsource/patrick-hand/latin-400.css'

// Android/Chrome can fire its install offer before the app mounts - keep it for the Install button
captureInstallPrompt()

// Actively checks for a new deployment every 60s (rather than only whenever the browser
// happens to check on its own, which can be as rarely as once per navigation per day). When one
// has downloaded, onNeedRefresh below marks it ready and utils/appUpdate.ts switches to it on the
// next page change or from the update bar (registerType: 'prompt' in vite.config.ts). See
// vite.config.ts's injectRegister: false for why this replaces the default script.
const { updateServiceWorker } = useRegisterSW({
  immediate: true,
  onRegisteredSW(_swScriptUrl, registration) {
    if (!registration) return
    const check = () => {
      registration.update().catch(() => {
        // Offline or a transient network error - the next check will just try again.
      })
    }
    setInterval(check, 60 * 1000)
    // An installed app on a phone/iPad sits suspended in the background, where timers don't run -
    // so also check the moment it comes back to the screen or back online, and the newest
    // deployment is what the student sees as soon as they open it.
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') check()
    })
    window.addEventListener('online', check)
  },
  // A new version has downloaded: it is used from the next page change, or at once from the
  // "Tusome has been updated" bar - never by reloading under someone mid-test (utils/appUpdate.ts)
  onNeedRefresh() {
    updateReady.value = true
  }
})
setUpdateActivator(updateServiceWorker)
installAppUpdate(router)

// Every page in this app calls the default `axios` import directly with paths hardcoded like
// `/api/...`. import.meta.env.BASE_URL is '/' in both dev and production (see vite.config.ts's
// `base`), so baseUrl is '' here and this is a no-op - kept in case a future deployment ever
// needs a subpath prefix again, in which case every one of those `/api/...` call sites would
// pick it up automatically through axios's default baseURL.
const baseUrl = import.meta.env.BASE_URL.replace(/\/$/, '')
if (baseUrl) {
  axios.defaults.baseURL = baseUrl
}

// Downloaded eNotes keep working without a network (see utils/offline)
installOfflineSupport()
// Error messages people can act on: no internet, server trouble - never raw database text
installFriendlyErrors()
installFriendlyErrors(api)
// The loading screen, the progress bar, pages arriving and figures counting up (utils/motion.ts)
installMotion(router, [axios, api])

// Create Vue app
const app = createApp(App)

// Use Pinia for state management
app.use(createPinia())

// Use Vue Router
app.use(router)

// Mount app
app.mount('#app')
