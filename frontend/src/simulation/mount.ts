// The reader's simulations: each placement's slot (embed.ts simSlotHtml) gets a live player when
// it comes near the screen - the simulation is fetched then, not when the eNote opens. The slots
// sit in v-html page content, which Vue may replace at any time, so players whose slot has left
// the page are unmounted.
import { createApp, h, type App } from 'vue'
import axios from 'axios'
const API_BASE = '/api'
import SimPlayer from '@/components/simulation/SimPlayer.vue'

interface Mounted { app: App; el: HTMLElement }

export interface SimMountOptions {
  /** 'student' | 'teacher' | 'hod' | 'admin': whose play endpoint to use */
  role: () => string
  /** the eNote being read */
  topicId: () => number | string | null | undefined
  /**
   * the eNote builder: players go into the page's still boxes (the page being written and the
   * others) and are fetched for the eNote being written, saved or not
   */
  builder?: boolean
}

const docCache = new Map<string, Promise<any>>()

export function mountSimulations(root: HTMLElement, opts: SimMountOptions): () => void {
  const mounted: Mounted[] = []
  const seen = new WeakSet<Element>()

  const load = (el: HTMLElement) => {
    const id = el.dataset.simId
    const topic = opts.topicId()
    if (!id || topic == null || topic === '') return
    const key = `${opts.role()}:${topic}:${id}:${opts.builder ? 'b' : 'r'}`
    let p = docCache.get(key)
    if (!p) {
      p = axios.get(`${API_BASE}/${opts.role()}/simulations/play/${id}`, { params: opts.builder ? { topic_id: topic, builder: 1 } : { topic_id: topic } }).then(r => r.data?.data)
      docCache.set(key, p)
      p.catch(() => docCache.delete(key))
    }
    p.then(data => {
      if (!el.isConnected || !data?.doc) return
      el.innerHTML = ''
      el.classList.add('tusome-sim-live')
      const host = document.createElement('div')
      host.className = 'tusome-sim-host'
      el.appendChild(host)
      const s = data.placement?.settings || {}
      const app = createApp({
        render: () => h(SimPlayer, { doc: data.doc, title: data.title || el.dataset.title || '', showTitle: s.showTitle !== false, showControls: s.showControls !== false, autoplay: true })
      })
      app.mount(host)
      mounted.push({ app, el })
    }).catch(err => {
      if (!el.isConnected) return
      const status = err?.response?.status
      el.classList.add('tusome-sim-failed')
      const msg = el.querySelector('.tusome-sim-ph span')
      if (msg) msg.textContent = status === 404 ? 'This simulation is no longer available.' : 'The simulation could not be loaded. Turn the page and back to try again.'
    })
  }

  const io = 'IntersectionObserver' in window
    ? new IntersectionObserver(entries => {
      for (const e of entries) {
        if (!e.isIntersecting) continue
        io!.unobserve(e.target)
        load(e.target as HTMLElement)
      }
    }, { rootMargin: '300px' })
    : null

  const scan = () => {
    root.querySelectorAll<HTMLElement>(opts.builder ? '.tusome-sim-editor, .tusome-sim-static' : '.tusome-sim-slot').forEach(el => {
      if (seen.has(el)) return
      seen.add(el)
      if (io) io.observe(el)
      else load(el)
    })
    // players whose slot was replaced (the page re-rendered)
    for (let i = mounted.length - 1; i >= 0; i--) {
      if (!mounted[i].el.isConnected) {
        try { mounted[i].app.unmount() } catch { /* already gone */ }
        mounted.splice(i, 1)
      }
    }
  }

  let queued = false
  const mo = new MutationObserver(() => {
    if (queued) return
    queued = true
    requestAnimationFrame(() => { queued = false; scan() })
  })
  mo.observe(root, { childList: true, subtree: true })
  scan()

  return () => {
    mo.disconnect()
    io?.disconnect()
    for (const m of mounted) { try { m.app.unmount() } catch { /* already gone */ } }
    mounted.length = 0
  }
}
