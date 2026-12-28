<template>
  <!-- Pick a paper: a button showing the current one, and a list of every paper with a small
       sample of each. Used for a student's own summaries and for how they read an eNote (that
       list adds "As your teacher set it"). compact = an icon-sized button; buttonClass replaces
       the button's own look (the reader's toolbar). -->
  <div ref="root" class="relative inline-flex">
    <button
      type="button"
      class="inline-flex items-center gap-2 transition-colors"
      :class="buttonClass || (compact
        ? 'p-1 rounded-lg text-gray-500 hover:bg-black/5 dark:hover:bg-white/10'
        : 'pl-2 pr-3 py-1.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:border-indigo-300')"
      :title="`Page style: ${current.label}`"
      aria-haspopup="listbox"
      :aria-expanded="open"
      @click="open = !open"
    >
      <span :class="[`ns-swatch-${current.id}`, compact ? '!w-5 !h-4' : '']" aria-hidden="true"></span>
      <span v-if="!compact" :class="{ 'ns-hand text-base leading-none': current.hand }">{{ current.label }}</span>
      <svg v-if="!compact" class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
    </button>

    <!-- on the body, so a card that clips its contents (the summary box) never cuts the list off -->
    <Teleport to="body">
    <Transition name="nsp">
      <ul
        v-if="open"
        ref="list"
        role="listbox"
        aria-label="Page style"
        class="fixed z-[200] w-64 p-1.5 rounded-2xl bg-white dark:bg-gray-800 shadow-xl ring-1 ring-black/5 dark:ring-white/10"
        :style="place"
        @keydown.esc="open = false"
      >
        <li v-for="s in list_" :key="s.id">
          <button
            type="button"
            role="option"
            :aria-selected="s.id === model"
            class="w-full flex items-center gap-3 px-2.5 py-2 rounded-xl text-left transition-colors"
            :class="s.id === model ? 'bg-indigo-50 dark:bg-indigo-900/30' : 'hover:bg-gray-50 dark:hover:bg-white/5'"
            @click="pick(s.id)"
          >
            <span :class="`ns-swatch-${s.id}`" aria-hidden="true"></span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-gray-900 dark:text-white" :class="{ 'ns-hand text-[1.05rem] font-normal': s.hand }">{{ s.label }}</span>
              <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ s.hint }}</span>
            </span>
            <svg v-if="s.id === model" class="w-4 h-4 text-indigo-600 dark:text-indigo-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
          </button>
        </li>
      </ul>
    </Transition>
    </Teleport>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { NOTES_STYLES } from '@/composables/useNotesStyle'

interface Option { id: string; label: string; hint: string; hand: boolean }
const props = withDefaults(defineProps<{ compact?: boolean; up?: boolean; alignRight?: boolean; options?: Option[]; buttonClass?: string }>(), { compact: false, up: false, alignRight: false, options: undefined, buttonClass: '' })
const model = defineModel<string>({ required: true })
const list_ = computed<Option[]>(() => props.options ?? NOTES_STYLES)

const open = ref(false)
const root = ref<HTMLElement | null>(null)
const list = ref<HTMLElement | null>(null)
const place = ref<Record<string, string>>({})

// Where the list goes: under (or over) the button, kept inside the screen
const WIDTH = 256
const HEIGHT = () => list_.value.length * 52 + 12
const position = () => {
  const r = root.value?.getBoundingClientRect()
  if (!r) return
  const vw = window.innerWidth
  const vh = window.innerHeight
  let left = props.alignRight ? r.right - WIDTH : r.left
  left = Math.max(8, Math.min(left, vw - WIDTH - 8))
  const below = vh - r.bottom
  const goUp = props.up ? r.top > HEIGHT() + 8 || r.top > below : below < HEIGHT() + 8 && r.top > below
  place.value = goUp
    ? { left: `${left}px`, bottom: `${vh - r.top + 8}px` }
    : { left: `${left}px`, top: `${r.bottom + 8}px` }
}
watch(open, (o) => { if (o) position() })
const current = computed(() => list_.value.find(o => o.id === model.value) ?? list_.value[0])

const pick = (id: string) => {
  model.value = id
  open.value = false
}
const onDoc = (e: Event) => {
  const t = e.target as Node
  if (open.value && !root.value?.contains(t) && !list.value?.contains(t)) open.value = false
}
const close = () => { open.value = false }
onMounted(() => {
  document.addEventListener('pointerdown', onDoc)
  window.addEventListener('resize', close)
  window.addEventListener('scroll', close, true)
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onDoc)
  window.removeEventListener('resize', close)
  window.removeEventListener('scroll', close, true)
})
</script>

<style scoped>
.nsp-enter-active, .nsp-leave-active { transition: opacity 140ms ease, transform 140ms ease; }
.nsp-enter-from, .nsp-leave-to { opacity: 0; transform: translateY(-4px) scale(0.98); }
</style>
