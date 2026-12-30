<template>
  <!-- The box beside words selected on a page: ask Tusome AI about them, or (students, eNotes)
       highlight them. Placed on the screen by `rect`; keep it outside anything with a CSS transform. -->
  <div
    ref="box"
    class="fixed z-[60] w-max max-w-[calc(100vw-16px)] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 shadow-xl p-2 select-none"
    :style="place"
    role="dialog"
    :aria-label="assistant ? `Ask ${assistant}` : 'Highlight'"
    @mousedown.prevent
  >
    <div class="flex items-center gap-2 px-1.5 pb-2 text-sm">
      <span v-if="assistant" class="flex-shrink-0 text-indigo-600 dark:text-indigo-300" aria-hidden="true">
        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l1.8 5.2L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.8L12 2zm6 11l.9 2.6 2.6.9-2.6.9L18 20l-.9-2.6-2.6-.9 2.6-.9L18 13z" /></svg>
      </span>
      <span class="min-w-0 flex-1 truncate max-w-[15rem] font-semibold text-gray-900 dark:text-white">{{ text }}</span>
      <button type="button" class="flex-shrink-0 w-7 h-7 -my-1 rounded-lg flex items-center justify-center text-gray-500 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="emit('close')">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12" /></svg>
      </button>
    </div>

    <div v-if="assistant" class="flex items-center gap-1.5">
      <button
        type="button"
        class="h-9 px-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold whitespace-nowrap"
        @click="emit('explain', 'explain')"
      >{{ term ? 'Explain this word' : 'Explain this' }}</button>
      <button v-for="m in MORE" :key="m.mode" type="button" class="h-9 px-3 rounded-xl border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:border-indigo-600 hover:text-indigo-700 dark:hover:text-indigo-300 text-sm font-medium" @click="emit('explain', m.mode)">{{ m.label }}</button>
    </div>

    <div v-if="colors?.length || removable" class="flex items-center gap-1 px-1.5" :class="assistant ? 'pt-2 mt-2 border-t border-gray-100 dark:border-gray-700' : ''">
      <button v-if="removable" type="button" class="h-8 text-sm font-medium text-gray-600 dark:text-gray-300 hover:text-red-600" @click="emit('remove')">Remove highlight</button>
      <template v-else>
        <span class="mr-1 text-xs text-gray-500 dark:text-gray-400">Highlight</span>
        <button
          v-for="c in colors"
          :key="c.value"
          type="button"
          class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700"
          :aria-label="`Highlight ${c.value}`"
          @click="emit('color', c.value)"
        ><span class="w-5 h-5 rounded-full ring-1 ring-black/10" :class="c.swatch"></span></button>
      </template>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { isTerm } from '@/composables/useReadingSelection'

const props = defineProps<{
  rect: DOMRect
  text: string
  /** the assistant's name; left out where Tusome AI is off */
  assistant?: string
  colors?: { value: string; swatch: string }[]
  /** words that are already highlighted */
  removable?: boolean
}>()
const emit = defineEmits<{ explain: [mode: 'explain' | 'simpler' | 'example']; color: [value: string]; remove: []; close: [] }>()

const MORE = [{ mode: 'simpler', label: 'Simpler' }, { mode: 'example', label: 'Example' }] as const
const term = computed(() => isTerm(props.text))

// Above the words, or below them where there is no room - and on a touch screen, whose own
// Copy / Share bar takes the place above. Never off the edge of the screen.
const box = ref<HTMLElement | null>(null)
const size = ref({ w: 0, h: 0 })
const measure = () => { if (box.value) size.value = { w: box.value.offsetWidth, h: box.value.offsetHeight } }
onMounted(measure)
watch(() => [props.text, props.removable, props.assistant], () => nextTick(measure))
const touch = window.matchMedia?.('(pointer: coarse)').matches ?? false

const place = computed(() => {
  const { w, h } = size.value
  if (!w) return { left: '0px', top: '0px', visibility: 'hidden' as const }
  const gap = touch ? 28 : 10
  const above = props.rect.top - h - 10
  const below = props.rect.bottom + gap
  const fitsBelow = below + h <= window.innerHeight - 8
  const top = touch ? (fitsBelow ? below : above) : (above >= 8 ? above : below)
  const left = props.rect.left + props.rect.width / 2 - w / 2
  return {
    left: `${Math.round(Math.max(8, Math.min(left, window.innerWidth - w - 8)))}px`,
    top: `${Math.round(Math.max(8, Math.min(top, window.innerHeight - h - 8)))}px`,
  }
})
</script>
