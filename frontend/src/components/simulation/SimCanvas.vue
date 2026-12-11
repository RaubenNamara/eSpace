<template>
  <div
    ref="wrap"
    class="sim-canvas"
    tabindex="0"
    @dragover.prevent="onDragOver"
    @drop.prevent="onDrop"
    @wheel.prevent="onWheel"
    @keydown="onKey"
  >
    <canvas
      ref="canvas"
      :style="{ cursor }"
      @pointerdown="onDown"
      @pointermove="onMove"
      @pointerup="onUp"
      @pointercancel="onUp"
      @dblclick="onDbl"
      @contextmenu.prevent
    ></canvas>
    <div class="sim-canvas__zoom">
      <button type="button" title="Zoom out" @click="zoomBy(1 / 1.2)">−</button>
      <button type="button" class="w-14" title="Fit the stage" @click="fit()">{{ Math.round(view.z * 100) }}%</button>
      <button type="button" title="Zoom in" @click="zoomBy(1.2)">+</button>
    </div>
    <div v-if="tool === 'wire'" class="sim-canvas__hint">{{ wireFrom ? 'Now click the other end to connect to (Esc to stop)' : 'Click an end of a battery, switch, resistor, bulb or meter (Esc to stop)' }}</div>
    <div v-else-if="tool === 'measure'" class="sim-canvas__hint">Drag across the stage to measure a distance (Esc to stop){{ measureText ? ' · ' + measureText : '' }}</div>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import type { SimEngine } from '@/simulation/engine'
import { getComponent, terminalPoint, type ObjRt } from '@/simulation/registry'
import type { SimDoc, SimObject } from '@/simulation/types'

const props = defineProps<{
  engine: SimEngine
  doc: SimDoc
  selected: string[]
  tool: 'select' | 'wire' | 'measure' | 'pan'
  snap: boolean
}>()
const emit = defineEmits<{
  (e: 'update:selected', v: string[]): void
  /** an edit is finished: one undo step */
  (e: 'commit'): void
  (e: 'drop', v: { type: string; x: number; y: number }): void
  (e: 'wire', v: { from: string; fromEnd: 'a' | 'b'; to: string; toEnd: 'a' | 'b' }): void
  (e: 'tool', v: 'select'): void
  (e: 'key', ev: KeyboardEvent): void
  /** a part is about to be moved, resized or turned (a running stage goes back to its start first) */
  (e: 'grab'): void
}>()

const wrap = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const view = reactive({ z: 1, ox: 20, oy: 20 })
const cursor = ref('default')
const measureText = ref('')
let cw = 0, ch = 0, dpr = 1

const HANDLE = 7
const ROT_OFF = 26

// ---- coordinates ----
const toStage = (cx: number, cy: number) => ({ x: (cx - view.ox) / view.z, y: (cy - view.oy) / view.z })
const local = (ev: PointerEvent | MouseEvent | DragEvent) => {
  const r = canvas.value!.getBoundingClientRect()
  return { cx: ev.clientX - r.left, cy: ev.clientY - r.top }
}
const snapV = (v: number) => {
  if (!props.snap) return v
  const g = Math.max(5, props.doc.stage.gridSize || 25) / 2
  return Math.round(v / g) * g
}

// the stage never drifts away: smaller than the view, it stays wholly inside; bigger, no empty
// desk opens past its edges
const EDGE = 24
function clampView() {
  if (!cw || !ch) return
  const st = props.doc.stage
  const sw = st.width * view.z, sh = st.height * view.z
  const lim = (o: number, size: number, room: number) => {
    const a = EDGE, b = room - EDGE - size
    return size <= room - 2 * EDGE ? Math.min(Math.max(o, a), b) : Math.min(Math.max(o, b), a)
  }
  view.ox = lim(view.ox, sw, cw)
  view.oy = lim(view.oy, sh, ch)
}
// until the teacher zooms or pans, the stage is kept fitted (window resized, panels shown...)
let moved = false

function fit() {
  moved = false
  const st = props.doc.stage
  if (!cw || !ch) return
  const z = Math.min((cw - 40) / st.width, (ch - 40) / st.height)
  view.z = Math.max(0.1, Math.min(4, z))
  view.ox = (cw - st.width * view.z) / 2
  view.oy = (ch - st.height * view.z) / 2
}
function zoomBy(k: number, cx = cw / 2, cy = ch / 2) {
  const before = toStage(cx, cy)
  view.z = Math.max(0.2, Math.min(5, view.z * k))
  view.ox = cx - before.x * view.z
  view.oy = cy - before.y * view.z
  moved = true
  clampView()
}
function onWheel(ev: WheelEvent) {
  const { cx, cy } = local(ev)
  // the wheel zooms around the pointer (a trackpad's pinch arrives as ctrl+wheel); Space+drag or the Pan tool move the stage
  if (!ev.deltaY) return
  const step = Math.min(0.1, Math.abs(ev.deltaY) / (ev.deltaMode === 1 ? 30 : 1000))
  zoomBy(ev.deltaY < 0 ? 1 + step : 1 / (1 + step), cx, cy)
}

// ---- size ----
let ro: ResizeObserver | null = null
let fitted = false
function resize() {
  const el = wrap.value, c = canvas.value
  if (!el || !c) return
  cw = el.clientWidth
  ch = el.clientHeight
  dpr = Math.min(2, window.devicePixelRatio || 1)
  c.width = Math.max(1, Math.round(cw * dpr))
  c.height = Math.max(1, Math.round(ch * dpr))
  c.style.width = cw + 'px'
  c.style.height = ch + 'px'
  if ((!fitted || !moved) && cw > 50) { fitted = true; fit() } else clampView()
}

// ---- drawing ----
let raf = 0
const dark = () => document.documentElement.classList.contains('dark')
let dotCache: { dark: boolean; pat: CanvasPattern | null } | null = null
function deskDots(g: CanvasRenderingContext2D, isDark: boolean): CanvasPattern | null {
  if (dotCache && dotCache.dark === isDark) return dotCache.pat
  const t = document.createElement('canvas')
  t.width = t.height = 20
  const tg = t.getContext('2d')
  if (tg) {
    tg.fillStyle = isDark ? 'rgba(148,163,184,0.16)' : 'rgba(100,116,139,0.22)'
    tg.beginPath()
    tg.arc(10, 10, 1, 0, Math.PI * 2)
    tg.fill()
  }
  dotCache = { dark: isDark, pat: tg ? g.createPattern(t, 'repeat') : null }
  return dotCache.pat
}

let lastDraw = 0
function draw() {
  raf = requestAnimationFrame(draw)
  const c = canvas.value
  const g = c?.getContext('2d')
  if (!c || !g) return
  const e = props.engine
  // the stage runs (time moves) when the Studio has set it going; otherwise it is the starting picture
  const now = performance.now()
  const dt = lastDraw ? Math.min(0.1, (now - lastDraw) / 1000) : 0
  lastDraw = now
  try { e.frame(e.playing && !e.editing ? dt : 0) } catch { /* a half-typed formula */ }
  g.setTransform(dpr, 0, 0, dpr, 0, 0)
  const isDark = dark()
  g.fillStyle = isDark ? '#070b14' : '#eef2f7'
  g.fillRect(0, 0, cw, ch)
  // the desk: a fine dot grid, so the stage reads as a sheet lying on it
  const dots = deskDots(g, isDark)
  if (dots) { g.fillStyle = dots; g.fillRect(0, 0, cw, ch) }
  const st = props.doc.stage
  const r = 10 / view.z
  g.save()
  g.translate(view.ox, view.oy)
  g.scale(view.z, view.z)
  g.shadowColor = isDark ? 'rgba(0,0,0,0.6)' : 'rgba(15,23,42,0.16)'
  g.shadowBlur = 28
  g.shadowOffsetY = 8
  g.fillStyle = '#fff'
  g.beginPath()
  g.roundRect(0, 0, st.width, st.height, r)
  g.fill()
  g.shadowBlur = 0
  g.shadowOffsetY = 0
  g.save()
  g.beginPath()
  g.roundRect(0, 0, st.width, st.height, r)
  g.clip()
  e.draw(g, { grid: true })
  g.restore()
  // hidden objects, faintly (only the teacher sees them)
  for (const rt of e.rts) {
    if (rt.visible || rt.def.world) continue
    outline(g, rt, 'rgba(100,116,139,0.6)', [4, 4])
  }
  // selection
  const sel = selectedRts()
  for (const rt of sel) outline(g, rt, '#2563eb', [])
  if (sel.length === 1 && !sel[0].def.world && !sel[0].obj.locked) handles(g, sel[0])
  // wire ends
  if (props.tool === 'wire') {
    for (const rt of e.rts) {
      if (!rt.def.terminals) continue
      for (const end of ['a', 'b'] as const) {
        const p = terminalPoint(rt, end)
        const on = wireFrom && wireFrom.id === rt.obj.id && wireFrom.end === end
        g.fillStyle = on ? '#16a34a' : '#f59e0b'
        g.beginPath()
        g.arc(p.x, p.y, 6 / view.z, 0, Math.PI * 2)
        g.fill()
      }
    }
    if (wireFrom && hover) {
      const rt = e.byId.get(wireFrom.id)
      if (rt) {
        const p = terminalPoint(rt, wireFrom.end)
        g.strokeStyle = '#16a34a'; g.lineWidth = 2 / view.z; g.setLineDash([6 / view.z, 4 / view.z])
        g.beginPath(); g.moveTo(p.x, p.y); g.lineTo(hover.x, hover.y); g.stroke(); g.setLineDash([])
      }
    }
  }
  // marquee and measuring line
  if (drag?.kind === 'marquee') {
    g.strokeStyle = '#2563eb'; g.fillStyle = 'rgba(37,99,235,0.08)'; g.lineWidth = 1 / view.z
    const x = Math.min(drag.sx, drag.cx), y = Math.min(drag.sy, drag.cy)
    g.fillRect(x, y, Math.abs(drag.cx - drag.sx), Math.abs(drag.cy - drag.sy))
    g.strokeRect(x, y, Math.abs(drag.cx - drag.sx), Math.abs(drag.cy - drag.sy))
  }
  if (measure) {
    g.strokeStyle = '#dc2626'; g.lineWidth = 2 / view.z
    g.beginPath(); g.moveTo(measure.x1, measure.y1); g.lineTo(measure.x2, measure.y2); g.stroke()
    g.fillStyle = '#dc2626'
    for (const [x, y] of [[measure.x1, measure.y1], [measure.x2, measure.y2]]) { g.beginPath(); g.arc(x, y, 3 / view.z, 0, Math.PI * 2); g.fill() }
  }
  g.restore()
}
function outline(g: CanvasRenderingContext2D, rt: ObjRt, colour: string, dash: number[]) {
  g.save()
  g.strokeStyle = colour
  g.lineWidth = 1.5 / view.z
  g.setLineDash(dash.map(d => d / view.z))
  if (rt.def.world) {
    g.strokeRect(rt.x - rt.w / 2 - 3, rt.y - rt.h / 2 - 3, rt.w + 6, rt.h + 6)
  } else {
    g.translate(rt.x, rt.y)
    g.rotate((rt.rotation * Math.PI) / 180)
    g.strokeRect(-rt.w / 2, -rt.h / 2, rt.w, rt.h)
  }
  g.restore()
}
function handlePoints(rt: ObjRt) {
  const w = rt.w / 2, h = rt.h / 2
  return [
    { k: 'nw', x: -w, y: -h }, { k: 'n', x: 0, y: -h }, { k: 'ne', x: w, y: -h }, { k: 'e', x: w, y: 0 },
    { k: 'se', x: w, y: h }, { k: 's', x: 0, y: h }, { k: 'sw', x: -w, y: h }, { k: 'w', x: -w, y: 0 },
    { k: 'rot', x: 0, y: -h - ROT_OFF / view.z }
  ]
}
function handles(g: CanvasRenderingContext2D, rt: ObjRt) {
  g.save()
  g.translate(rt.x, rt.y)
  g.rotate((rt.rotation * Math.PI) / 180)
  const s = HANDLE / view.z
  g.strokeStyle = '#2563eb'; g.lineWidth = 1.2 / view.z
  g.beginPath(); g.moveTo(0, -rt.h / 2); g.lineTo(0, -rt.h / 2 - ROT_OFF / view.z); g.stroke()
  for (const p of handlePoints(rt)) {
    g.fillStyle = p.k === 'rot' ? '#2563eb' : '#fff'
    g.beginPath()
    if (p.k === 'rot') g.arc(p.x, p.y, s * 0.75, 0, Math.PI * 2)
    else g.rect(p.x - s / 2, p.y - s / 2, s, s)
    g.fill(); g.stroke()
  }
  g.restore()
}

// ---- picking ----
const selectedRts = () => props.selected.map(id => props.engine.byId.get(id)).filter((r): r is ObjRt => !!r)
const objOf = (id: string): SimObject | undefined => props.doc.objects.find(o => o.id === id)
function handleAt(x: number, y: number): { rt: ObjRt; k: string } | null {
  const sel = selectedRts()
  if (sel.length !== 1 || sel[0].def.world || sel[0].obj.locked) return null
  const rt = sel[0]
  const a = (-rt.rotation * Math.PI) / 180
  const dx = x - rt.x, dy = y - rt.y
  const lx = dx * Math.cos(a) - dy * Math.sin(a), ly = dx * Math.sin(a) + dy * Math.cos(a)
  const r = (HANDLE + 3) / view.z
  for (const p of handlePoints(rt)) if (Math.abs(lx - p.x) <= r && Math.abs(ly - p.y) <= r) return { rt, k: p.k }
  return null
}
function terminalAt(x: number, y: number): { id: string; name: string; end: 'a' | 'b' } | null {
  let best: { id: string; name: string; end: 'a' | 'b'; d: number } | null = null
  for (const rt of props.engine.rts) {
    if (!rt.def.terminals) continue
    for (const end of ['a', 'b'] as const) {
      const p = terminalPoint(rt, end)
      const d = Math.hypot(p.x - x, p.y - y)
      if (d <= 14 / view.z && (!best || d < best.d)) best = { id: rt.obj.id, name: rt.obj.name, end, d }
    }
  }
  return best
}

// ---- dragging ----
type Drag =
  | { kind: 'move'; sx: number; sy: number; start: { id: string; x: number; y: number }[]; moved: boolean }
  | { kind: 'resize'; id: string; k: string; start: { x: number; y: number; w: number; h: number; rot: number }; sx: number; sy: number; ratio: boolean }
  | { kind: 'rotate'; id: string }
  | { kind: 'marquee'; sx: number; sy: number; cx: number; cy: number; add: boolean }
  | { kind: 'pan'; sx: number; sy: number; ox: number; oy: number }
let drag: Drag | null = null
let wireFrom: { id: string; name: string; end: 'a' | 'b' } | null = null
let hover: { x: number; y: number } | null = null
let measure: { x1: number; y1: number; x2: number; y2: number } | null = null
let measuring = false
let spaceDown = false

function onDown(ev: PointerEvent) {
  wrap.value?.focus({ preventScroll: true })
  const { cx, cy } = local(ev)
  const p = toStage(cx, cy)
  canvas.value?.setPointerCapture(ev.pointerId)
  if (ev.button === 1 || ev.button === 2 || props.tool === 'pan' || spaceDown) {
    drag = { kind: 'pan', sx: cx, sy: cy, ox: view.ox, oy: view.oy }
    return
  }
  if (props.tool === 'measure') {
    measuring = true
    measure = { x1: p.x, y1: p.y, x2: p.x, y2: p.y }
    return
  }
  if (props.tool === 'wire') {
    const t = terminalAt(p.x, p.y)
    if (!t) return
    if (!wireFrom) { wireFrom = t; return }
    if (t.id === wireFrom.id && t.end === wireFrom.end) { wireFrom = null; return }
    emit('wire', { from: wireFrom.name, fromEnd: wireFrom.end, to: t.name, toEnd: t.end })
    wireFrom = null
    return
  }
  const h = handleAt(p.x, p.y)
  if (h) {
    const o = h.rt.obj
    emit('grab')
    if (h.k === 'rot') drag = { kind: 'rotate', id: o.id }
    else drag = { kind: 'resize', id: o.id, k: h.k, start: { x: o.x, y: o.y, w: o.w, h: o.h, rot: o.rotation }, sx: p.x, sy: p.y, ratio: !!h.rt.def.keepRatio }
    return
  }
  const rt = props.engine.hitTest(p.x, p.y, undefined, 4 / view.z)
  if (!rt) {
    drag = { kind: 'marquee', sx: p.x, sy: p.y, cx: p.x, cy: p.y, add: ev.shiftKey }
    if (!ev.shiftKey) emit('update:selected', [])
    return
  }
  let sel = props.selected
  if (ev.shiftKey || ev.ctrlKey || ev.metaKey) {
    sel = sel.includes(rt.obj.id) ? sel.filter(id => id !== rt.obj.id) : [...sel, rt.obj.id]
    emit('update:selected', sel)
    return
  }
  if (!sel.includes(rt.obj.id)) { sel = [rt.obj.id]; emit('update:selected', sel) }
  const movable = sel.map(objOf).filter((o): o is SimObject => !!o && !o.locked && !getComponent(o.type)?.world)
  if (movable.length) emit('grab')
  if (movable.length) drag = { kind: 'move', sx: p.x, sy: p.y, start: movable.map(o => ({ id: o.id, x: o.x, y: o.y })), moved: false }
}

function onMove(ev: PointerEvent) {
  const { cx, cy } = local(ev)
  const p = toStage(cx, cy)
  hover = p
  if (measuring && measure) {
    measure.x2 = p.x; measure.y2 = p.y
    const d = Math.hypot(measure.x2 - measure.x1, measure.y2 - measure.y1)
    const ang = (Math.atan2(-(measure.y2 - measure.y1), measure.x2 - measure.x1) * 180) / Math.PI
    measureText.value = `${d.toFixed(1)} px · ${ang.toFixed(1)}°`
    return
  }
  if (!drag) { cursor.value = hoverCursor(p.x, p.y); return }
  switch (drag.kind) {
    case 'pan':
      view.ox = drag.ox + (cx - drag.sx)
      view.oy = drag.oy + (cy - drag.sy)
      moved = true
      clampView()
      break
    case 'marquee':
      drag.cx = p.x; drag.cy = p.y
      break
    case 'move': {
      const dx = p.x - drag.sx, dy = p.y - drag.sy
      if (Math.abs(dx) + Math.abs(dy) > 0.5) drag.moved = true
      for (const s of drag.start) {
        const o = objOf(s.id)
        if (o) { o.x = Math.round(snapV(s.x + dx)); o.y = Math.round(snapV(s.y + dy)) }
      }
      break
    }
    case 'rotate': {
      const o = objOf(drag.id)
      if (!o) break
      let a = (Math.atan2(p.y - o.y, p.x - o.x) * 180) / Math.PI + 90
      if (ev.shiftKey || props.snap) a = Math.round(a / 15) * 15
      a = ((a % 360) + 540) % 360 - 180
      o.rotation = Math.round(a)
      break
    }
    case 'resize': {
      const o = objOf(drag.id)
      if (!o) break
      const s = drag.start
      const a = (-s.rot * Math.PI) / 180
      const dxw = p.x - drag.sx, dyw = p.y - drag.sy
      const dx = dxw * Math.cos(a) - dyw * Math.sin(a), dy = dxw * Math.sin(a) + dyw * Math.cos(a)
      const k = drag.k
      let w = s.w, h = s.h, mx = 0, my = 0
      if (k.includes('e')) { w = s.w + dx; mx = dx / 2 }
      if (k.includes('w')) { w = s.w - dx; mx = dx / 2 }
      if (k.includes('s')) { h = s.h + dy; my = dy / 2 }
      if (k.includes('n')) { h = s.h - dy; my = dy / 2 }
      if ((drag.ratio || ev.shiftKey) && k.length === 2) {
        const r = s.w / s.h
        if (Math.abs(w / s.w) > Math.abs(h / s.h)) { const nh = w / r; my = (k.includes('n') ? -(nh - s.h) : nh - s.h) / 2; h = nh }
        else { const nw = h * r; mx = (k.includes('w') ? -(nw - s.w) : nw - s.w) / 2; w = nw }
      }
      w = Math.max(6, snapV(w)); h = Math.max(6, snapV(h))
      const ra = (s.rot * Math.PI) / 180
      o.w = Math.round(w); o.h = Math.round(h)
      o.x = Math.round(s.x + mx * Math.cos(ra) - my * Math.sin(ra))
      o.y = Math.round(s.y + mx * Math.sin(ra) + my * Math.cos(ra))
      break
    }
  }
}

function onUp(ev: PointerEvent) {
  canvas.value?.releasePointerCapture?.(ev.pointerId)
  if (measuring) { measuring = false; return }
  const d = drag
  drag = null
  if (!d) return
  if (d.kind === 'marquee') {
    const x1 = Math.min(d.sx, d.cx), x2 = Math.max(d.sx, d.cx), y1 = Math.min(d.sy, d.cy), y2 = Math.max(d.sy, d.cy)
    if (x2 - x1 < 3 && y2 - y1 < 3) return
    const inside = props.engine.rts.filter(rt => rt.x >= x1 && rt.x <= x2 && rt.y >= y1 && rt.y <= y2).map(rt => rt.obj.id)
    emit('update:selected', d.add ? [...new Set([...props.selected, ...inside])] : inside)
    return
  }
  if (d.kind === 'pan') return
  if (d.kind === 'move' && !d.moved) return
  emit('commit')
}

function onDbl(ev: MouseEvent) {
  // double click on empty stage: fit
  const { cx, cy } = local(ev)
  const p = toStage(cx, cy)
  if (!props.engine.hitTest(p.x, p.y)) fit()
}

function hoverCursor(x: number, y: number): string {
  if (props.tool === 'pan' || spaceDown) return 'grab'
  if (props.tool === 'measure') return 'crosshair'
  if (props.tool === 'wire') return terminalAt(x, y) ? 'pointer' : 'crosshair'
  const h = handleAt(x, y)
  if (h) return h.k === 'rot' ? 'alias' : ({ n: 'ns-resize', s: 'ns-resize', e: 'ew-resize', w: 'ew-resize', ne: 'nesw-resize', sw: 'nesw-resize', nw: 'nwse-resize', se: 'nwse-resize' } as Record<string, string>)[h.k]
  const rt = props.engine.hitTest(x, y, undefined, 4 / view.z)
  return rt ? (rt.obj.locked ? 'pointer' : 'move') : 'default'
}

// ---- library drop ----
function onDragOver(ev: DragEvent) { if (ev.dataTransfer) ev.dataTransfer.dropEffect = 'copy' }
function onDrop(ev: DragEvent) {
  const type = ev.dataTransfer?.getData('application/x-tusome-sim') || ev.dataTransfer?.getData('text/plain')
  if (!type || !getComponent(type)) return
  const { cx, cy } = local(ev)
  const p = toStage(cx, cy)
  emit('drop', { type, x: Math.round(snapV(p.x)), y: Math.round(snapV(p.y)) })
}

// ---- keys ----
function onKey(ev: KeyboardEvent) {
  if (ev.key === 'Escape') {
    wireFrom = null; measure = null; measureText.value = ''
    if (props.tool !== 'select') emit('tool', 'select')
    else emit('update:selected', [])
    return
  }
  if (ev.key === ' ' && !spaceDown) { spaceDown = true; cursor.value = 'grab'; ev.preventDefault(); return }
  const nudge = ev.shiftKey ? 10 : 1
  const arrows: Record<string, [number, number]> = { ArrowLeft: [-nudge, 0], ArrowRight: [nudge, 0], ArrowUp: [0, -nudge], ArrowDown: [0, nudge] }
  if (arrows[ev.key] && props.selected.length) {
    ev.preventDefault()
    for (const id of props.selected) {
      const o = objOf(id)
      if (o && !o.locked) { o.x += arrows[ev.key][0]; o.y += arrows[ev.key][1] }
    }
    scheduleNudgeCommit()
    return
  }
  emit('key', ev)
}
let nudgeTimer: ReturnType<typeof setTimeout> | null = null
function scheduleNudgeCommit() {
  if (nudgeTimer) clearTimeout(nudgeTimer)
  nudgeTimer = setTimeout(() => { nudgeTimer = null; emit('commit') }, 400)
}
const onKeyUp = (ev: KeyboardEvent) => { if (ev.key === ' ') { spaceDown = false; cursor.value = 'default' } }

watch(() => props.tool, t => { if (t !== 'wire') wireFrom = null; if (t !== 'measure') { measure = null; measureText.value = '' } })
watch(() => [props.doc.stage.width, props.doc.stage.height], () => fit())

onMounted(() => {
  resize()
  ro = new ResizeObserver(resize)
  if (wrap.value) ro.observe(wrap.value)
  window.addEventListener('keyup', onKeyUp)
  raf = requestAnimationFrame(draw)
})
onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  ro?.disconnect()
  window.removeEventListener('keyup', onKeyUp)
  if (nudgeTimer) clearTimeout(nudgeTimer)
})

defineExpose({ fit, zoomBy, focus: () => wrap.value?.focus({ preventScroll: true }), centre: () => toStage(cw / 2, ch / 2) })
</script>

<style scoped>
.sim-canvas { position: relative; width: 100%; height: 100%; overflow: hidden; outline: none; }
.sim-canvas canvas { display: block; touch-action: none; }
.sim-canvas__zoom { position: absolute; right: 14px; bottom: 14px; display: flex; align-items: center; gap: 2px; padding: 3px; background: color-mix(in srgb, var(--se-panel, #fff) 90%, transparent); backdrop-filter: blur(10px); border: 1px solid var(--se-border, #e6eaf0); border-radius: 12px; box-shadow: var(--se-shadow, 0 4px 14px rgba(15, 23, 42, 0.08)); }
.sim-canvas__zoom button { min-width: 30px; height: 28px; padding: 0 8px; border-radius: 8px; font-size: 13px; font-weight: 700; color: var(--se-text2, #374151); font-variant-numeric: tabular-nums; }
.sim-canvas__zoom button:hover { background: var(--se-hover, #f3f4f6); color: var(--se-text, #0f172a); }
.sim-canvas__hint { position: absolute; left: 50%; top: 14px; transform: translateX(-50%); background: rgba(15, 23, 42, 0.88); backdrop-filter: blur(8px); color: #fff; font-size: 12px; font-weight: 600; padding: 7px 14px; border-radius: 999px; pointer-events: none; white-space: nowrap; box-shadow: 0 6px 20px rgba(15, 23, 42, 0.25); }
</style>
