<template>
  <!-- "I'm lost" at the top of an eNote page: the teacher sees how many learners, never who -->
  <button
    type="button"
    class="lost-btn"
    :class="{ 'lost-btn-on': on }"
    :aria-pressed="on"
    :title="on ? 'Your teacher knows someone is lost here. Tap again when you understand it.' : 'Tell your teacher this page is hard. They see how many, not who.'"
    @mousedown.stop
    @touchstart.stop
    @click.stop="tap"
  >{{ on ? 'Teacher told' : "I'm lost" }}</button>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useLostPages } from '@/composables/useLostPages'

const props = defineProps<{ topicId: number; pageId: number }>()
const store = useLostPages(props.topicId)
const on = computed(() => store.has(props.pageId))
const tap = () => store.set(props.pageId, !on.value)
</script>

<style scoped>
.lost-btn { pointer-events: auto; padding: 0 8px; border-radius: 999px; background: #fffaf0; box-shadow: inset 0 0 0 1px #d3a02a; color: #7a5200; font-size: 10px; font-weight: 600; line-height: 16px; white-space: nowrap; }
.lost-btn:hover { background: #faeec6; }
.lost-btn-on, .lost-btn-on:hover { background: #d9a520; box-shadow: none; color: #061a55; }
.dark .lost-btn:not(.lost-btn-on) { background: #1e293b; color: #edc95a; }
</style>
