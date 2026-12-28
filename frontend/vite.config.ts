import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig(({ command }) => ({
  // In the built site: no source maps, debug logging or licence comments for anyone to browse.
  // (Real protection is on the server - whatever reaches a browser can be read there.)
  build: { sourcemap: false },
  esbuild: command === 'build' ? { pure: ['console.log', 'console.debug', 'console.info'], legalComments: 'none' as const } : undefined,
  // Production is deployed at the root of its own subdomain (https://tusome.ug/), so
  // every route, asset URL, and API call is root-relative - no prefix to strip anywhere. (An
  // older deployment lived under https://stmark.sc.ug/eSpace/ and needed base: '/eSpace/' plus
  // matching proxy rewrites here; that subpath deployment is no longer used.)
  base: '/',
  plugins: [
    vue(),
    VitePWA({
      // 'prompt': a new deployment waits until the page says when to switch (main.ts onNeedRefresh ->
      // utils/appUpdate.ts: on the next page change, or the "Tusome has been updated" bar). With
      // 'autoUpdate' that call never came, so the new version waited until every Tusome tab was
      // closed and people only saw changes after a hard refresh.
      registerType: 'prompt',
      // Registered explicitly in main.ts instead (with a periodic update check + forced
      // reload on update) - the default auto-injected script only ever calls
      // navigator.serviceWorker.register() once on load, with no logic to actively check for
      // a new deployment, so a tab left open (or a browser that only checks on its own
      // schedule) could stay on a stale cached build indefinitely. That matters here because
      // security-relevant changes (e.g. the mandatory teacher password-change screen) need
      // the app shell to actually be current, not just eventually.
      injectRegister: false,
      includeAssets: ['favicon.svg', 'apple-touch-icon.png'],
      manifest: {
        name: 'Tusome - the digital school',
        short_name: 'Tusome',
        description: 'Notes, books, videos, live lessons, competency-based assessment and Learning Maps for secondary schools',
        theme_color: '#14307d',
        background_color: '#ffffff',
        id: '/',
        start_url: '/',
        display: 'standalone',
        // Not locked to portrait: tablets (iPad) and the 3D Virtual Lab are used in landscape
        orientation: 'any',
        icons: [
          {
            src: '/pwa-192x192.png',
            sizes: '192x192',
            type: 'image/png'
          },
          {
            src: '/pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png'
          },
          {
            src: '/pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any maskable'
          }
        ]
      },
      workbox: {
        // Browser (Web Push) notifications - public/push-sw.js shows them and opens Tusome on tap
        importScripts: ['push-sw.js'],
        // Pages opened at /api/... (the Tusome AI sign-in hand-off in the AI page's frame, file links) and
        // uploaded files opened in a tab (/uploads/... - a PDF sent in a chat) must reach the server,
        // not get the app's own page from the offline copy
        navigateFallbackDenylist: [/^\/api\//, /^\/backend\//, /^\/uploads\//],
        // .mjs and the standard fonts are the PDF reader's own (pdf.js worker) - kept so a PDF saved
        // for offline reading (utils/offline/docs.ts) opens with no network
        globPatterns: ['**/*.{js,mjs,css,html,ico,png,svg,woff2}', 'pdfjs/standard_fonts/*'],
        // The ICT practical apps (components/practical) and the libraries only they use load when a
        // practical is opened, not with the app for everyone
        globIgnores: ['**/{WordEditor,SheetEditor,SlideEditor,DatabaseEditor,html-to-docx,exceljs,pptxgen,mammoth,index.browser}*'],
        // ...and the spreadsheet's hyphenation dictionaries, one per language ("hu-<hash>-<hash>.js")
        manifestTransforms: [async entries => ({
          manifest: entries.filter(e => !/(^|\/)assets\/[a-z]{2,3}(-[a-z0-9]+)*-[A-Za-z0-9_-]{8}-[A-Za-z0-9_-]{8}\.js$/.test(e.url)),
          warnings: []
        })],
        runtimeCaching: [
          {
            // Character maps pdf.js loads only for some scripts (e.g. Chinese) - kept once used
            urlPattern: /\/pdfjs\/cmaps\//,
            handler: 'CacheFirst',
            options: {
              cacheName: 'pdfjs-cmaps',
              expiration: { maxEntries: 200 }
            }
          },
          {
            urlPattern: /^https:\/\/api\.espace\.com\/.*/i,
            handler: 'NetworkFirst',
            options: {
              cacheName: 'api-cache',
              expiration: {
                maxEntries: 100,
                maxAgeSeconds: 60 * 60 * 24 // 24 hours
              },
              cacheableResponse: {
                statuses: [0, 200]
              }
            }
          },
          {
            urlPattern: /\.(?:png|jpg|jpeg|svg|gif|webp|ico)$/i,
            handler: 'CacheFirst',
            options: {
              cacheName: 'image-cache',
              expiration: {
                maxEntries: 200,
                maxAgeSeconds: 60 * 60 * 24 * 30 // 30 days
              }
            }
          }
        ]
      }
    })
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url))
    }
  },
  optimizeDeps: {
    // ckeditor5 is only ever reached through lazy route chunks (AssignmentBuilder.vue,
    // ENoteBuilder.vue - both `() => import(...)` in router/index.ts, never imported eagerly
    // anywhere), so Vite's dependency scanner never finds it at cold start. Left to its default
    // on-demand discovery, the *first* navigation to either page in a given dev server's
    // lifetime forces Vite to stop, re-optimize it mid-navigation, and reload - and CKEditor5's
    // own duplicate-instance guard (`ckeditor-duplicated-modules`) trips during that reload
    // race, since the page ends up with two evaluations of the same module. Pre-bundling it here
    // makes it available from cold start instead, so no lazy navigation ever triggers that path.
    include: ['ckeditor5', '@ckeditor/ckeditor5-vue']
  },
  server: {
    port: 3000,
    proxy: {
      '/api': {
        target: 'http://localhost/eSpace/backend/public',
        changeOrigin: true,
        secure: false
      },
      '/uploads': {
        target: 'http://localhost/eSpace/backend/public',
        changeOrigin: true
      }
    }
  }
}))
