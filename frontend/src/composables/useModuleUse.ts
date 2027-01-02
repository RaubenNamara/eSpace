// Counts which modules this person opens, for the "What people use" report: how often, how long, and
// signs of trouble. Only numbers leave the page - never what was read, typed or searched. MainLayout
// sends them with its heartbeat; what is left goes when the tab is hidden or closed.
import { onBeforeUnmount, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useToastStore } from '@/stores/toast'
import { moduleOf, sameMenu, type UseLine } from '@/utils/moduleUse'

const QUICK_MS = 8000      // left sooner than this, with nothing done: it was not what they wanted
const IDLE_MS = 5 * 60_000 // no touch for this long: the screen is open but nobody is using it
const TICK_S = 5
// things that answer a tap, or where repeated taps are normal
const LIVE = 'a,button,input,textarea,select,label,summary,canvas,svg,video,audio,iframe,[role],[tabindex],[contenteditable],[draggable]'

export function useModuleUse(role: () => string, helpOpen: () => boolean) {
  const route = useRoute()
  const toast = useToastStore()
  let queue: UseLine[] = []
  let now: { module: string; at: number; counted: boolean; acted: boolean; signs: Set<'stuck' | 'errors' | 'help'> } | null = null
  let touched = Date.now()
  let taps: { t: number; x: number; y: number }[] = []
  let timer: ReturnType<typeof setInterval> | undefined

  const line = (module: string): UseLine => {
    let l = queue.find(q => q.module === module)
    if (!l) queue.push(l = { module, visits: 0, seconds: 0, quick: 0, stuck: 0, errors: 0, help: 0, trouble: 0 })
    return l
  }
  const countVisit = (next?: string | null) => {
    if (!now || now.counted) return
    const quick = next !== undefined && !now.acted && !now.signs.size && Date.now() - now.at < QUICK_MS
    // a menu item always opens its first tab: going straight on to another tab is not a visit
    if (quick && next && sameMenu(now.module, next)) return
    now.counted = true
    const l = line(now.module)
    l.visits++
    if (quick) l.quick++
  }
  const sign = (s: 'stuck' | 'errors' | 'help') => {
    if (!now || now.signs.has(s)) return
    const l = line(now.module)
    l[s]++
    if (!now.signs.size) l.trouble++
    now.signs.add(s)
  }

  watch(() => route.path, path => {
    const module = role() ? moduleOf(path) : null
    if (module === now?.module) return
    countVisit(module)
    now = module ? { module, at: Date.now(), counted: false, acted: false, signs: new Set() } : null
    taps = []
  }, { immediate: true })
  watch(helpOpen, open => { if (open) sign('help') })
  watch(() => toast.toasts.at(-1), t => { if (t?.type === 'error') sign('errors') })

  const act = (e: Event) => {
    touched = Date.now()
    const el = e.target instanceof Element ? e.target : null
    if (!now || !el || el.closest('nav,aside,header')) return
    now.acted = true
    if (e.type !== 'pointerdown' || el.closest(LIVE) || getComputedStyle(el).cursor === 'pointer') return
    // four quick taps in one place that does nothing: they expected something to happen
    const { clientX: x, clientY: y } = e as PointerEvent
    taps = [...taps.filter(p => touched - p.t < 2000 && Math.hypot(p.x - x, p.y - y) < 40), { t: touched, x, y }]
    if (taps.length >= 4) { taps = []; sign('stuck') }
  }
  const EVENTS = ['pointerdown', 'keydown', 'wheel', 'touchmove'] as const

  const take = () => { const q = queue; queue = []; return q }
  const putBack = (lines: UseLine[]) => {
    for (const old of lines) {
      const l = line(old.module)
      for (const k of ['visits', 'seconds', 'quick', 'stuck', 'errors', 'help', 'trouble'] as const) l[k] += old[k]
    }
  }
  // closing or switching away is not giving up, so the open visit counts as an ordinary one
  const hidden = () => {
    if (document.visibilityState !== 'hidden') { touched = Date.now(); return }
    countVisit()
    const use = take()
    if (!use.length) return
    fetch('/api/presence/ping', {
      method: 'POST', keepalive: true, credentials: 'include',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': localStorage.getItem('csrf_token') || '' },
      body: JSON.stringify({ use })
    }).then(r => { if (!r.ok) putBack(use) }).catch(() => putBack(use))
  }

  onMounted(() => {
    EVENTS.forEach(e => document.addEventListener(e, act, { passive: true, capture: true }))
    document.addEventListener('visibilitychange', hidden)
    timer = setInterval(() => {
      if (now && document.visibilityState === 'visible' && Date.now() - touched < IDLE_MS) line(now.module).seconds += TICK_S
    }, TICK_S * 1000)
  })
  onBeforeUnmount(() => {
    EVENTS.forEach(e => document.removeEventListener(e, act, { capture: true }))
    document.removeEventListener('visibilitychange', hidden)
    clearInterval(timer)
  })

  return { take, putBack }
}
