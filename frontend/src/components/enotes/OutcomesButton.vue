<template>
  <!-- "LO": the topic's learning outcomes ("In this topic you will"), next to the topic's title.
       A tap opens them in a small popup under the button; a tap outside or Esc closes it. -->
  <button
    v-if="outcomes.length"
    ref="btnRef"
    type="button"
    class="inline-flex items-center gap-1 flex-shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold leading-5 border transition-colors"
    :class="open
      ? 'bg-[#6b5a35] border-[#6b5a35] text-white dark:bg-amber-700 dark:border-amber-700'
      : 'bg-[#fbf6ea] border-[#e2d3ad] text-[#6b5a35] hover:bg-[#f3e9cf] dark:bg-gray-700 dark:border-gray-600 dark:text-amber-200 dark:hover:bg-gray-600'"
    :aria-expanded="open"
    aria-haspopup="dialog"
    :title="`Learning outcomes: ${outcomes.length}`"
    @mousedown.stop
    @touchstart.stop
    @click.stop="toggle"
  >
    LO
    <span class="min-w-[16px] h-4 px-1 rounded-full text-[10px] leading-4 text-center" :class="open ? 'bg-white/25' : 'bg-[#ecdfbd] dark:bg-gray-600'">{{ outcomes.length }}</span>
    <svg class="w-3 h-3 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path></svg>
  </button>
  <Teleport to="body">
    <div
      v-if="open"
      ref="panelRef"
      role="dialog"
      aria-label="Learning outcomes"
      class="fixed z-[200] w-[min(22rem,calc(100vw-1rem))] max-h-[60vh] overflow-y-auto rounded-2xl border border-[#e2d3ad] dark:border-gray-600 bg-[#fffdf7] dark:bg-gray-800 shadow-xl p-4"
      :style="{ top: `${pos.top}px`, left: `${pos.left}px` }"
      @mousedown.stop
      @touchstart.stop
    >
      <p class="text-sm font-semibold italic text-[#6b5a35] dark:text-amber-200">In this topic you will</p>
      <ul class="mt-2 space-y-2">
        <li v-for="(o, i) in outcomes" :key="i" class="flex items-start gap-2 text-sm text-gray-800 dark:text-gray-100 leading-snug">
          <span class="mt-0.5 flex-shrink-0 w-4 h-4 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 flex items-center justify-center" aria-hidden="true">
            <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
          </span>
          <span>{{ o }}</span>
        </li>
      </ul>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { nextTick, onUnmounted, reactive, ref } from 'vue'

defineProps<{ outcomes: string[] }>()

const open = ref(false)
const btnRef = ref<HTMLElement | null>(null)
const panelRef = ref<HTMLElement | null>(null)
const pos = reactive({ top: 0, left: 0 })

const place = () => {
  const b = btnRef.value?.getBoundingClientRect()
  if (!b) return
  const w = Math.min(352, window.innerWidth - 16)
  pos.top = b.bottom + 6
  pos.left = Math.max(8, Math.min(b.left, window.innerWidth - w - 8))
}
const onDocDown = (e: Event) => {
  const t = e.target as Node
  if (panelRef.value?.contains(t) || btnRef.value?.contains(t)) return
  close()
}
const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') close() }
const listen = (on: boolean) => {
  const f = (on ? window.addEventListener : window.removeEventListener).bind(window) as (t: string, h: (e: any) => void, c?: boolean) => void
  f('mousedown', onDocDown, true)
  f('touchstart', onDocDown, true)
  f('keydown', onKey)
  f('resize', place)
  f('scroll', place, true)
}
const close = () => {
  if (!open.value) return
  open.value = false
  listen(false)
}
const toggle = async () => {
  if (open.value) return close()
  place()
  open.value = true
  listen(true)
  await nextTick()
  place()
}
onUnmounted(() => listen(false))
</script>
