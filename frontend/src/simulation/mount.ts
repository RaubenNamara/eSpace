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
  /**
   * the builder: the teacher changed a placement on the page (dragged its edges, zoomed its parts,
   * renamed it); the builder writes it into the page's copy of the simulation's address
   */
  onChange?: (id: number, change: { height?: number; width?: number; title?: string; zoom?: number }) => void
}

const clampN = (v: number, lo: number, hi: number) => Math.max(lo, Math.min(hi, Math.round(v)))

// The page's writing width in the builder (enote-sheet.css: a 660px sheet, 14px margins). The
// reader narrows the sheet where the screen can't show it whole (its writing wraps shorter): a
// simulation there keeps the shape the teacher gave it, its height going down with its width.
const WRITING_W = 632
function fitToPage(el: HTMLElement) {
  const h = Number(el.dataset.h)
  const page = el.closest('figure')?.parentElement
  if (!h || !page) return
  const w = page.clientWidth
  if (!w) return
  const k = Math.min(1, w / WRITING_W)
  el.style.height = Math.round(h * k) + 'px'
}

/**
 * The builder's handles on a placed simulation: drag the right edge (width, % of the page), the
 * bottom edge (height, px) or the corner (both); "- 100% +" makes its parts smaller / bigger
 */
function addBuilderTools(el: HTMLElement, id: number, zoom: number, onChange: NonNullable<SimMountOptions['onChange']>) {
  const stop = (e: Event) => { e.stopPropagation() }
  const tools = document.createElement('div')
  tools.className = 'tusome-sim-tools'
  for (const t of ['mousedown', 'touchstart', 'pointerdown', 'click', 'keydown', 'dblclick']) tools.addEventListener(t, stop)
  const tip = document.createElement('div')
  tip.className = 'tusome-sim-tip'

  // ---- size: drag a side or a corner of its frame; the height follows the drawing's shape ----
  type Kind = 'e' | 'w' | 'se' | 'sw'
  const drag = (kind: Kind) => {
    const h = document.createElement('div')
    h.className = `tusome-sim-handle is-${kind}`
    h.title = 'Drag to make it smaller or bigger'
    h.addEventListener('pointerdown', ev => {
      ev.preventDefault()
      ev.stopPropagation()
      h.setPointerCapture(ev.pointerId)
      // the frame on the page (CKEditor's figure): as wide as the simulation
      const fig = (el.closest('figure') as HTMLElement | null) || el
      const page = fig.parentElement || fig
      const x0 = ev.clientX
      const w0 = fig.offsetWidth
      const base = Math.max(1, page.clientWidth || w0)
      // the builder draws its pages scaled to the screen: the mouse moves in screen pixels
      const sx = w0 ? fig.getBoundingClientRect().width / w0 || 1 : 1
      // a centred frame grows on both sides: the edge follows the mouse
      const sides = getComputedStyle(fig).float === 'none' ? 2 : 1
      const wStart = clampN((w0 / base) * 100, 30, 100)
      let w = wStart
      el.classList.add('is-resizing')
      const move = (e: PointerEvent) => {
        const dx = (e.clientX - x0) / sx
        const grow = kind === 'w' || kind === 'sw' ? -dx : dx
        w = clampN(((w0 + grow * sides) / base) * 100, 30, 100)
        fig.style.width = w + '%'
        tip.textContent = `${w}% of the page wide`
      }
      const up = () => {
        h.removeEventListener('pointermove', move)
        h.removeEventListener('pointerup', up)
        h.removeEventListener('pointercancel', up)
        el.classList.remove('is-resizing')
        tip.textContent = ''
        // the new height comes from the player (onFit) at the new width
        if (w !== wStart) onChange(id, { width: w })
        else fig.style.width = ''
      }
      h.addEventListener('pointermove', move)
      h.addEventListener('pointerup', up)
      h.addEventListener('pointercancel', up)
    })
    return h
  }

  // ---- zoom: the parts inside ----
  const bar = document.createElement('div')
  bar.className = 'tusome-sim-zoom'
  bar.title = 'Make the parts inside smaller or bigger'
  const btn = (label: string, aria: string, delta: number) => {
    const b = document.createElement('button')
    b.type = 'button'
    b.textContent = label
    b.setAttribute('aria-label', aria)
    b.disabled = (delta < 0 && zoom <= 50) || (delta > 0 && zoom >= 200)
    b.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); onChange(id, { zoom: clampN(zoom + delta, 50, 200) }) })
    return b
  }
  const val = document.createElement('button')
  val.type = 'button'
  val.className = 'is-value'
  val.textContent = `${zoom}%`
  val.title = 'Back to 100% (fitted to the box)'
  val.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); if (zoom !== 100) onChange(id, { zoom: 100 }) })
  bar.append(btn('−', 'Smaller parts', -10), val, btn('+', 'Bigger parts', 10))

  tools.append(drag('w'), drag('e'), drag('sw'), drag('se'), bar, tip)
  el.appendChild(tools)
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
      const pid = Number(id)
      const zoom = clampN(Number(el.dataset.zoom) || 100, 50, 200)
      const editable = !!(opts.builder && opts.onChange && el.classList.contains('tusome-sim-editor'))
      let fitTimer = 0
      const app = createApp({
        render: () => h(SimPlayer, {
          doc: data.doc,
          // the name the page gives it (the teacher may have changed it there), else the simulation's
          title: el.dataset.title || data.title || '',
          showTitle: s.showTitle !== false,
          showControls: s.showControls !== false,
          autoplay: true,
          zoom,
          titleEditable: editable,
          onTitle: (t: string) => opts.onChange?.(pid, { title: t }),
          // as tall as the drawing needs at this width: no empty bands round it
          onFit: (fit: number) => {
            const hh = clampN(fit, 120, 900)
            el.style.height = hh + 'px'
            // the builder keeps it in the page (laid out by it before the player loads)
            if (editable && Math.abs(hh - (Number(el.dataset.h) || 0)) > 3) {
              clearTimeout(fitTimer)
              fitTimer = window.setTimeout(() => { if (el.isConnected) opts.onChange!(pid, { height: hh }) }, 500)
            }
          }
        })
      })
      // on the page being written CKEditor must leave what happens inside it alone: typing a new
      // name, a slider's keys or a drag would otherwise reach the page (and could replace the
      // simulation with the typing)
      if (opts.builder) el.setAttribute('data-cke-ignore-events', 'true')
      app.mount(host)
      if (editable) addBuilderTools(el, pid, zoom, opts.onChange!)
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
    if (!opts.builder) root.querySelectorAll<HTMLElement>('.tusome-sim-slot').forEach(fitToPage)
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
  // the reader's sheet changes width with the window (and the two-page spread)
  const refit = () => { if (!opts.builder) root.querySelectorAll<HTMLElement>('.tusome-sim-slot').forEach(fitToPage) }
  const ro = 'ResizeObserver' in window ? new ResizeObserver(refit) : null
  ro?.observe(root)
  scan()

  return () => {
    mo.disconnect()
    ro?.disconnect()
    io?.disconnect()
    for (const m of mounted) { try { m.app.unmount() } catch { /* already gone */ } }
    mounted.length = 0
  }
}
