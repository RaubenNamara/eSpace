<template>
  <div class="w-full">
    <!-- Every class and stream: its size, subjects and class teacher -->
    <PageHeader title="Classes" description="Every class and stream - how many learners, how many subjects, and who the class teacher is." icon="users" accent="indigo" :active-filters="levelFilter ? 1 : 0">
      <template #actions>
        <button type="button" class="btn-primary" @click="openClassModal()">Add class</button>
      </template>
      <StatStrip v-if="classes.length" v-model="quick" :items="statItems" />
      <template #filters>
        <select v-model="levelFilter" class="w-full sm:w-44 py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" aria-label="Level">
          <option value="">O and A Level</option>
          <option value="O Level">O Level</option>
          <option value="A Level">A Level</option>
        </select>
      </template>
    </PageHeader>

    <DataTable
      :columns="columns"
      :rows="shown"
      :loading="fetching"
      :search-keys="['name', 'stream_name', 'class_teacher_name']"
      search-placeholder="Search classes"
      :page-size="40"
      :initial-sort="{ key: 'name', dir: 'asc' }"
      empty-title="No classes here"
      :empty-message="classes.length ? 'Nothing matches this filter.' : 'Add your first class - students and subjects are attached to classes.'"
    >
      <template #cell-name="{ row }">
        <span class="block font-semibold text-gray-900 dark:text-white">{{ row.name }}<span v-if="row.stream_name" class="font-normal text-gray-400"> · {{ row.stream_name }}</span></span>
      </template>
      <template #cell-level="{ row }">
        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="row.level === 'A Level' ? 'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300'">{{ row.level }}</span>
      </template>
      <template #cell-class_teacher_name="{ row }">
        <span v-if="row.class_teacher_name" class="text-gray-700 dark:text-gray-200">{{ niceName(row.class_teacher_name) }}</span>
        <span v-else class="text-amber-600 dark:text-amber-400 text-xs font-semibold">None yet</span>
      </template>
      <template #cell-students_count="{ row }">
        <span class="tabular-nums" :class="row.students_count ? 'font-semibold text-gray-900 dark:text-white' : 'text-gray-300 dark:text-gray-600'">{{ row.students_count }}</span>
      </template>
      <template #cell-subjects_count="{ row }">
        <span class="tabular-nums" :class="row.subjects_count ? 'font-semibold text-gray-900 dark:text-white' : 'text-gray-300 dark:text-gray-600'">{{ row.subjects_count }}</span>
      </template>
      <template #actions="{ row }">
        <ActionMenu :label="`Actions for ${row.name}`" :items="[
          { label: 'Edit', icon: 'pencil', run: () => openClassModal(row) },
          { label: 'Delete', icon: 'trash', danger: true, divider: true, run: () => confirmDeleteClass(row) }
        ]" />
      </template>
    </DataTable>

    <!-- Class Modal -->
    <div v-if="showClassModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl p-6 w-full max-w-md">
        <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-4">
          {{ editingClass ? 'Edit Class' : 'Add Class' }}
        </h3>
        <form @submit.prevent="saveClass">
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class Name</label>
            <input aria-label="Class Name"
              v-model="classForm.name"
              type="text"
              required
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
          </div>
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Level</label>
            <select aria-label="Level"
              v-model="classForm.level"
              required
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
              <option value="">Select Level</option>
              <option value="A Level">A Level</option>
              <option value="O Level">O Level</option>
            </select>
          </div>
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Academic Year</label>
            <select aria-label="Academic Year"
              v-model="classForm.academic_year_id"
              required
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
              <option value="">Select Academic Year</option>
              <option v-for="academicYear in academicYears" :key="academicYear.id" :value="academicYear.id">
                {{ academicYear.name }}
              </option>
            </select>
          </div>
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Stream Name</label>
            <input aria-label="Stream Name"
              v-model="classForm.stream_name"
              type="text"
              required
              placeholder="e.g., Science, Arts, Commerce"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
          </div>
          <div class="mb-4">
            <label for="class-teacher" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class teacher</label>
            <select
              id="class-teacher"
              v-model="classForm.class_teacher_id"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
              <option value="">None yet</option>
              <option v-for="t in teacherChoices" :key="t.id" :value="String(t.id)">{{ niceName(`${t.first_name} ${t.last_name}`) }}</option>
            </select>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Writes this stream's report comments, and can read its learners' chats.</p>
          </div>
          <div class="flex justify-end space-x-3">
            <button
              type="button"
              @click="closeClassModal"
              class="px-4 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="loading"
              class="btn-primary"
            >
              {{ loading ? 'Saving...' : 'Save' }}
            </button>
          </div>
        </form>
      </div>
    </div>


    <!-- Delete Confirmation Modal -->
    <div v-if="showDeleteModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl p-6 w-full max-w-md">
        <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-4">Confirm Delete</h3>
        <p class="text-gray-700 dark:text-gray-300 mb-6">
          Are you sure you want to delete this {{ deleteTargetType }}? This action cannot be undone.
        </p>
        <div class="flex justify-end space-x-3">
          <button
            @click="closeDeleteModal"
            class="px-4 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
          >
            Cancel
          </button>
          <button
            @click="executeDelete"
            :disabled="loading"
            class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50"
          >
            {{ loading ? 'Deleting...' : 'Delete' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import apiService from '@/services/api'
import type { Class, AcademicYear } from '@/types'
import { useToastStore } from '@/stores/toast'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import ActionMenu from '@/components/ui/ActionMenu.vue'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { niceName } from '@/components/dashboard/teacher/time'

type ClassRow = Class & { class_teacher_id?: number | null; students_count?: number; subjects_count?: number; class_teacher_name?: string | null }

const toast = useToastStore()

const classes = ref<ClassRow[]>([])
const fetching = ref(true)
const quick = ref<string | null>(null)
const levelFilter = usePersistedRef<string>('admin-classes-level', '')

const columns: Column[] = [
  { key: 'name', label: 'Class', sortable: true, mobile: 'title', value: (r: ClassRow) => `${r.name} ${r.stream_name || ''}` },
  { key: 'level', label: 'Level', sortable: true },
  { key: 'class_teacher_name', label: 'Class teacher', sortable: true, mobile: 'subtitle', value: (r: ClassRow) => r.class_teacher_name || '' },
  { key: 'students_count', label: 'Learners', sortable: true, align: 'center' },
  { key: 'subjects_count', label: 'Subjects', sortable: true, align: 'center' }
]
const inLevel = computed(() => classes.value.filter(c => !levelFilter.value || c.level === levelFilter.value))
const statItems = computed<StatItem[]>(() => [
  { label: 'Classes', value: inLevel.value.length, key: 'all', tone: 'indigo' },
  { label: 'Learners', value: inLevel.value.reduce((n, c) => n + (c.students_count || 0), 0).toLocaleString(), tone: 'sky' },
  { label: 'No class teacher', value: inLevel.value.filter(c => !c.class_teacher_name).length, key: 'noteacher', tone: 'amber' },
  { label: 'No subjects assigned', value: inLevel.value.filter(c => !c.subjects_count).length, key: 'nosubjects', tone: 'rose', hint: 'set in Assign Teachers' },
  { label: 'Empty', value: inLevel.value.filter(c => !c.students_count).length, key: 'empty', tone: 'gray', hint: 'no learners' }
])
const shown = computed(() => inLevel.value.filter(c => {
  switch (quick.value) {
    case 'noteacher': return !c.class_teacher_name
    case 'nosubjects': return !c.subjects_count
    case 'empty': return !c.students_count
    default: return true
  }
}))
const academicYears = ref<AcademicYear[]>([])
const loading = ref(false)

// Class Modal
const showClassModal = ref(false)
const editingClass = ref<ClassRow | null>(null)
const classForm = ref({
  name: '',
  level: '',
  academic_year_id: '',
  stream_name: '',
  class_teacher_id: ''
})

// Who can be a class teacher: the active teachers, by name
interface TeacherChoice { id: number; first_name: string; last_name: string; is_active: number | boolean }
const teachers = ref<TeacherChoice[]>([])
const teacherChoices = computed(() => teachers.value
  .filter(t => Number(t.is_active) === 1)
  .sort((a, b) => `${a.first_name} ${a.last_name}`.localeCompare(`${b.first_name} ${b.last_name}`)))
const teachersLoaded = ref(false)
const fetchTeachers = async () => {
  try {
    const response = await apiService.get('/admin/teachers', { params: { limit: 2000 } })
    teachers.value = response.data.data?.teachers || []
    teachersLoaded.value = true
  } catch (error) {
    console.error('Failed to fetch teachers:', error)
    toast.error('Failed to fetch teachers')
  }
}

// Delete Modal
const showDeleteModal = ref(false)
const deleteTargetType = ref('')
const deleteTargetId = ref<number | null>(null)

const fetchAcademicYears = async () => {
  loading.value = true
  try {
    const response = await apiService.get('/admin/academic-years')
    if (response.data.success) {
      academicYears.value = response.data.data
    }
  } catch (error: any) {
    console.error('Failed to fetch academic years:', error)
    toast.error('Failed to fetch academic years')
  } finally {
    loading.value = false
  }
}

const fetchClasses = async () => {
  loading.value = true
  try {
    const response = await apiService.get('/admin/classes')
    if (response.data.success) {
      classes.value = response.data.data
    }
  } catch (error: any) {
    console.error('Failed to fetch classes:', error)
    toast.error('Failed to fetch classes')
  } finally {
    loading.value = false
    fetching.value = false
  }
}


const openClassModal = (classItem?: ClassRow) => {
  editingClass.value = classItem || null
  if (classItem) {
    classForm.value = {
      name: classItem.name,
      level: classItem.level,
      academic_year_id: classItem.academic_year_id.toString(),
      stream_name: classItem.stream_name || '',
      // one who has since left is not on the list: shown as none yet
      class_teacher_id: teacherChoices.value.some(t => t.id === Number(classItem.class_teacher_id)) ? String(classItem.class_teacher_id) : ''
    }
  } else {
    classForm.value = {
      name: '',
      level: '',
      academic_year_id: '',
      stream_name: '',
      class_teacher_id: ''
    }
  }
  showClassModal.value = true
}

const closeClassModal = () => {
  showClassModal.value = false
  editingClass.value = null
  classForm.value = {
    name: '',
    level: '',
    academic_year_id: '',
    stream_name: '',
    class_teacher_id: ''
  }
}

const saveClass = async () => {
  loading.value = true
  try {
    const data = {
      name: classForm.value.name,
      level: classForm.value.level,
      academic_year_id: parseInt(classForm.value.academic_year_id.toString()),
      stream_name: classForm.value.stream_name,
      // the list did not load: leave the class teacher as it is
      ...(teachersLoaded.value ? { class_teacher_id: classForm.value.class_teacher_id ? Number(classForm.value.class_teacher_id) : null } : {})
    }


    let response
    if (editingClass.value) {
      response = await apiService.put(`/admin/classes/${editingClass.value.id}`, data)
    } else {
      response = await apiService.post('/admin/classes', data)
    }


    if (response.data.success) {
      closeClassModal()
      await fetchClasses()
      toast.success('Class saved')
    } else {
      console.error('Backend error:', response.data)
      toast.error(response.data.message || 'Failed to save class')
    }
  } catch (error: any) {
    console.error('Failed to save class:', error)
    if (error.response?.data) {
      console.error('Error response:', error.response.data)
      toast.error(error.response.data.message || error.response.data.error || 'Failed to save class')
    } else {
      toast.error('Failed to save class')
    }
  } finally {
    loading.value = false
  }
}

const confirmDeleteClass = (classItem: Class) => {
  deleteTargetType.value = 'class'
  deleteTargetId.value = classItem.id
  showDeleteModal.value = true
}

const closeDeleteModal = () => {
  showDeleteModal.value = false
  deleteTargetType.value = ''
  deleteTargetId.value = null
}

const executeDelete = async () => {
  loading.value = true
  try {
    const response = await apiService.delete(`/admin/classes/${deleteTargetId.value}`)

    if (response.data.success) {
      closeDeleteModal()
      await fetchClasses()
      toast.success('Deleted')
    } else {
      toast.error(response.data.message || 'Failed to delete')
    }
  } catch (error: any) {
    console.error('Failed to delete:', error)
    toast.error('Failed to delete')
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchAcademicYears()
  fetchClasses()
  fetchTeachers()
})
</script>
