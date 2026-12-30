import { ref } from 'vue'
import type { Router } from 'vue-router'
import { calls } from '@/composables/useCalls'

/**
 * Getting everyone onto a new deployment without a hard refresh.
 *
 * The service worker keeps the whole app for offline use. A new deployment downloads in the
 * background and then waits; this module is told when it is ready (main.ts, onNeedRefresh) and
 * switches to it at a moment that loses nothing: the next time the person moves to another page
 * (that page then loads fresh, from the new version), or straight away when they press Refresh on
 * the small bar (UpdateBanner.vue). A learner in the middle of a test is never reloaded under them,
 * and a voice call is never cut off by an update: it waits until the call is over.
 *
 * And a page from the old version that asks for a piece of the app the deployment has replaced
 * (a lazy-loaded page) gets a fresh load of where it was going instead of breaking.
 */

/** a new version is downloaded and waiting */
export const updateReady = ref(false)

let activate: ((reload: boolean) => Promise<void>) | null = null
let applying = false

export function setUpdateActivator(fn: (reload: boolean) => Promise<void>) {
  activate = fn
}

/** Switch to the new version and load `target` (or this page again) from it. */
export function applyUpdate(target?: string) {
  if (applying) return
  applying = true
  const go = () => window.location.assign(target || window.location.href)
  // the new worker takes over, then the page loads from it; if that takes too long, load anyway
  // (the server always has the newest version)
  navigator.serviceWorker?.addEventListener('controllerchange', go, { once: true })
  window.setTimeout(go, 2500)
  activate?.(false).catch(go)
}

/** a chunk of the old version that no longer exists on the server */
const isStaleChunk = (err: unknown) =>
  /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Unable to preload CSS/i
    .test(String((err as any)?.message || err || ''))

/** only once in a while, so a real network fault can't loop the page */
function reloadOnce(target: string) {
  const key = 'tusome.staleReload'
  try {
    const last = Number(sessionStorage.getItem(key) || 0)
    if (Date.now() - last < 30_000) return false
    sessionStorage.setItem(key, String(Date.now()))
  } catch {
    // no storage: still reload once
  }
  window.location.assign(target)
  return true
}

export function installAppUpdate(router: Router) {
  // a waiting new version is picked up on the next page change: that page loads fresh
  router.beforeEach((to, from) => {
    if (updateReady.value && from.matched.length && calls.phase === 'idle') {
      applyUpdate(to.fullPath)
      return false
    }
    return true
  })

  // an old page asking for a page piece the deployment replaced: load the page fresh
  router.onError((err, to) => {
    if (isStaleChunk(err)) reloadOnce(to.fullPath)
  })
  window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault()
    reloadOnce(window.location.href)
  })
}
