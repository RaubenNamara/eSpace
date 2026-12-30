/*
 * Web Push handling, loaded into the app's service worker (vite.config.ts workbox.importScripts).
 * The server (backend WebPushService) sends { title, body, url, tag } for every in-app
 * notification; this shows it as a system notification, and tapping it opens or focuses Tusome
 * at that notification's page.
 */
self.addEventListener('push', (event) => {
  let data = {}
  try {
    data = event.data ? event.data.json() : {}
  } catch (e) {
    data = { body: event.data ? event.data.text() : '' }
  }
  const title = data.title || 'Tusome'
  const isCall = data.tag === 'chat_call'
  if (isCall) {
    // an open Tusome checks who is ringing at once (composables/useCalls.ts)
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then((windows) => windows.forEach((w) => w.postMessage({ type: 'tusome-call' }))))
  }
  // "... is calling you" stays up and sounds again; the missed call that replaces it does not
  const ringing = isCall && !/^missed/i.test(title)
  event.waitUntil(
    self.registration.showNotification(title, {
      body: data.body || '',
      icon: '/pwa-192x192.png',
      badge: '/pwa-192x192.png',
      // Same kind + same page replaces the earlier one instead of stacking duplicates
      tag: data.tag ? `${data.tag}:${data.url || ''}` : undefined,
      data: { url: data.url || '/' },
      ...(ringing ? { requireInteraction: true, renotify: true, vibrate: [600, 400, 600, 400, 600] } : {}),
    })
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href
  event.waitUntil((async () => {
    // A live class: always a new tab, which goes straight into the class (?join=, see
    // student LiveClasses.vue), so the Tusome tab the student was using stays as it was
    if (/\/live-classes\?join=/.test(url)) {
      await self.clients.openWindow(url)
      return
    }
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
    const open = windows.find((w) => new URL(w.url).origin === self.location.origin)
    if (open) {
      // An Tusome tab is already open: bring it forward and let the app route there
      await open.focus()
      open.postMessage({ type: 'espace-open-url', url })
      return
    }
    await self.clients.openWindow(url)
  })())
})
