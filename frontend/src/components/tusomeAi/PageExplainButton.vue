<template>
  <!-- "AI Explainer" on a reader page: Tusome AI's tutor explains that whole page (and starts
       speaking at once). size xs: a small pill for the top of a page. -->
  <button
    type="button"
    class="pointer-events-auto inline-flex items-center rounded-full ring-1 ring-primary-700/20 text-white font-semibold transition-all disabled:opacity-60 disabled:cursor-wait"
    :class="size === 'xs'
      ? 'gap-1 pl-1.5 pr-2 py-0 text-[10px] leading-4 bg-primary-600/90 hover:bg-primary-700 shadow-sm hover:shadow-md'
      : ['bg-primary-600 hover:bg-primary-700 shadow-lg hover:shadow-xl hover:-translate-y-0.5', size === 'sm' ? 'gap-1 pl-1 pr-2.5 py-1 text-[11px]' : 'gap-1.5 pl-1.5 pr-3 py-1.5 text-xs']"
    :title="`Explain this whole page with ${assistant}`"
    :aria-label="`Explain page ${page} with ${assistant}`"
    :disabled="busy"
    @mousedown.stop
    @touchstart.stop
    @click.stop="emit('explain')"
  >
    <span v-if="size !== 'xs'" class="rounded-md bg-white/20 flex items-center justify-center" :class="size === 'sm' ? 'w-5 h-5' : 'w-7 h-7'">
      <svg :class="size === 'sm' ? 'w-3 h-3' : 'w-4 h-4'" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path d="M12 2l1.8 5.2L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.8L12 2zm6 11l.9 2.6 2.6.9-2.6.9L18 20l-.9-2.6-2.6-.9 2.6-.9L18 13zM6 15l.7 1.8 1.8.7-1.8.7L6 20l-.7-1.8-1.8-.7 1.8-.7L6 15z" />
      </svg>
    </span>
    <svg v-else class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
      <path d="M12 2l1.8 5.2L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.8L12 2zm6 11l.9 2.6 2.6.9-2.6.9L18 20l-.9-2.6-2.6-.9 2.6-.9L18 13z" />
    </svg>
    AI Explainer
  </button>
</template>

<script setup lang="ts">
withDefaults(defineProps<{ page: number; assistant: string; size?: 'xs' | 'sm' | 'md'; busy?: boolean }>(), {
  size: 'md',
  busy: false,
})
const emit = defineEmits<{ explain: [] }>()
</script>
