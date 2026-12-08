<!--
  Tick the classes (streams) that can see something - used by the eLibrary book form. Streams are
  grouped by class level; each level has an "All of S.5" box that ticks or clears its streams.
  v-model is the list of ticked stream ids. Classes come from GET /teacher/classes (the teacher's
  active department, the same list TeacherClassSelector shows).
-->
<template>
  <div class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700">
    <div v-if="loading" class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">Loading classes…</div>
    <div v-else-if="!groups.length" class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">No classes found in your department</div>
    <div v-else class="max-h-60 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-600">
      <div v-for="group in groups" :key="group.name" class="px-3 py-2">
        <label class="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white cursor-pointer">
          <input
            type="checkbox"
            class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
            :checked="allTicked(group)"
            :indeterminate.prop="someTicked(group) && !allTicked(group)"
            :disabled="disabled"
            @change="toggleGroup(group, ($event.target as HTMLInputElement).checked)"
          />
          All of {{ group.name }}
        </label>
        <div class="mt-1 ml-6 flex flex-wrap gap-x-4 gap-y-1">
          <label v-for="stream in group.streams" :key="stream.id" class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-200 cursor-pointer">
            <input
              type="checkbox"
              class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
              :checked="modelValue.includes(stream.id)"
              :disabled="disabled"
              @change="toggle(stream.id, ($event.target as HTMLInputElement).checked)"
            />
            {{ group.name }} {{ stream.stream_name || '' }}
            <span class="text-xs text-gray-400 dark:text-gray-400">({{ stream.student_count }})</span>
          </label>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import apiService from '@/services/api'

interface ClassOption {
  id: number
  name: string
  level: string
  stream_name: string | null
  student_count: number
}
interface ClassGroup {
  name: string
  streams: ClassOption[]
}

const props = withDefaults(defineProps<{ modelValue: number[]; disabled?: boolean }>(), { disabled: false })
const emit = defineEmits<{ (e: 'update:modelValue', value: number[]): void; (e: 'loaded', value: ClassOption[]): void }>()

const loading = ref(false)
const classes = ref<ClassOption[]>([])

const groups = computed<ClassGroup[]>(() => {
  const map = new Map<string, ClassGroup>()
  for (const cls of classes.value) {
    if (!map.has(cls.name)) map.set(cls.name, { name: cls.name, streams: [] })
    map.get(cls.name)!.streams.push(cls)
  }
  const byNumber = (a: string, b: string) => a.localeCompare(b, undefined, { numeric: true })
  return Array.from(map.values())
    .sort((a, b) => byNumber(a.name, b.name))
    .map(g => ({ ...g, streams: [...g.streams].sort((a, b) => byNumber(a.stream_name || '', b.stream_name || '')) }))
})

const allTicked = (g: ClassGroup) => g.streams.length > 0 && g.streams.every(s => props.modelValue.includes(s.id))
const someTicked = (g: ClassGroup) => g.streams.some(s => props.modelValue.includes(s.id))

function toggle(id: number, on: boolean) {
  const next = props.modelValue.filter(x => x !== id)
  if (on) next.push(id)
  emit('update:modelValue', next)
}

function toggleGroup(g: ClassGroup, on: boolean) {
  const ids = g.streams.map(s => s.id)
  const next = props.modelValue.filter(x => !ids.includes(x))
  if (on) next.push(...ids)
  emit('update:modelValue', next)
}

onMounted(async () => {
  loading.value = true
  try {
    const response = await apiService.get('/teacher/classes')
    if (response.data?.success && Array.isArray(response.data?.data)) {
      classes.value = response.data.data
      emit('loaded', classes.value)
    }
  } catch (error) {
    console.error('ClassCheckboxes: failed to load classes:', error)
  } finally {
    loading.value = false
  }
})
</script>
