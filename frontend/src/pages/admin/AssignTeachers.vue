<template>
  <div class="w-full">
    <div>
      <PageHeader title="Assign teachers" description="Pick a teacher, add every subject they teach, and tick the class streams for each. A teacher can teach more than one subject." icon="teacher" accent="indigo">
      </PageHeader>

      <!-- Toast Notification -->
      <transition name="toast">
        <div
          v-if="successMessage"
          class="fixed top-6 right-6 z-50 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-green-200 dark:border-green-800 p-4 flex items-center gap-4 min-w-[280px] max-w-[calc(100vw-3rem)]"
        >
          <div class="flex-shrink-0 w-10 h-10 bg-green-100 dark:bg-green-900/40 rounded-full flex items-center justify-center">
            <svg class="w-6 h-6 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
            </svg>
          </div>
          <div class="flex-1">
            <p class="font-semibold text-gray-900 dark:text-white">Success!</p>
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ successMessage }}</p>
          </div>
          <button aria-label="Close" @click="successMessage = ''" class="flex-shrink-0 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>
      </transition>

      <!-- Loading -->
      <div v-if="loading" class="bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 p-12 text-center">
        <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-indigo-600 border-t-transparent"></div>
        <p class="mt-4 text-gray-500 dark:text-gray-400">Loading teachers, subjects and classes...</p>
      </div>

      <!-- On very large screens, once a teacher is picked, the form and the current-
           assignments summary sit side by side instead of stacking with a lot of empty
           margin either side. Before that there's nothing to show in a second column. -->
      <div v-else :class="selectedTeacher ? '2xl:grid 2xl:grid-cols-[1.4fr_1fr] 2xl:gap-8 2xl:items-start' : ''">

      <div class="bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 p-6 space-y-6">
        <!-- Step 1: Teacher -->
        <div>
          <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">1. Teacher</label>
          <select aria-label="1. Teacher"
            v-model="selectedTeacherId"
            @change="onTeacherChange"
            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
          >
            <option value="">Select a teacher...</option>
            <option v-for="t in teachers" :key="t.id" :value="t.id">
              {{ t.first_name }} {{ t.last_name }} ({{ t.employee_number }})
            </option>
          </select>

          <div v-if="selectedTeacher" class="mt-2 flex flex-wrap items-center gap-2">
            <span class="text-xs text-gray-500 dark:text-gray-400">Department:</span>
            <span
              v-for="d in selectedTeacher.departments"
              :key="d.id"
              class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 dark:bg-indigo-900/40 text-indigo-800 dark:text-indigo-300"
            >
              {{ d.name }}<span v-if="d.is_primary" class="ml-1 opacity-70">(primary)</span>
            </span>
            <span v-if="!selectedTeacher.departments?.length" class="text-sm text-gray-500 dark:text-gray-400">
              None yet - they join the department of the first subject you give them.
            </span>
          </div>
        </div>

        <!-- Step 2: Subjects, each with its own classes -->
        <div v-if="selectedTeacher && !assignmentsLoaded" class="text-sm text-gray-500 dark:text-gray-400">Loading what they teach...</div>
        <div v-else-if="selectedTeacher" class="space-y-4">
          <div>
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">2. Subjects and classes</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">Ticking a class that another teacher has for the subject moves it to this teacher.</p>
          </div>

          <section v-for="d in drafts" :key="d.subjectId" class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-start justify-between gap-3 mb-3">
              <div class="min-w-0">
                <h3 class="font-semibold text-gray-900 dark:text-white">{{ subjectName(d.subjectId) }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  <template v-if="d.classIds.length">{{ d.classIds.length }} {{ d.classIds.length === 1 ? 'class' : 'classes' }} ticked</template>
                  <template v-else-if="savedClassIds(d.subjectId).length">No classes ticked - they stop teaching it when you save</template>
                  <template v-else>Tick the classes they teach it in</template>
                </p>
                <p v-if="joinsDepartment(d)" class="text-xs text-gray-500 dark:text-gray-400">Saving also adds them to the {{ joinsDepartment(d) }} department.</p>
              </div>
              <button
                v-if="d.classIds.length || !savedClassIds(d.subjectId).length"
                type="button"
                class="text-sm font-semibold text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300"
                :aria-label="`Remove ${subjectName(d.subjectId)}`"
                @click="removeSubject(d)"
              >Remove</button>
            </div>
            <div v-if="!groupedClasses.length" class="text-sm text-gray-500 dark:text-gray-400">No classes found.</div>
            <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">
              <div v-for="group in groupedClasses" :key="group.key">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mb-2">{{ group.name }} &middot; {{ group.level }}</p>
                <div class="flex flex-wrap gap-2">
                  <label
                    v-for="cls in group.classes"
                    :key="cls.id"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border cursor-pointer text-sm transition-colors"
                    :class="d.classIds.includes(cls.id)
                      ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300'
                      : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700'"
                  >
                    <input type="checkbox" :value="cls.id" v-model="d.classIds" class="rounded text-indigo-600 focus:ring-indigo-500" />
                    {{ cls.stream_name || cls.name }}
                  </label>
                </div>
              </div>
            </div>
          </section>

          <div>
            <label for="add-subject" class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">{{ drafts.length ? 'Add another subject' : 'Add a subject' }}</label>
            <select
              id="add-subject"
              v-model="subjectToAdd"
              @change="addSubject"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
              <option value="">Select a subject...</option>
              <optgroup v-if="subjectChoices.own.length" label="In their departments">
                <option v-for="s in subjectChoices.own" :key="s.id" :value="s.id">{{ s.name }}</option>
              </optgroup>
              <optgroup v-if="subjectChoices.other.length" label="Other departments">
                <option v-for="s in subjectChoices.other" :key="s.id" :value="s.id">{{ s.name }}</option>
              </optgroup>
            </select>
          </div>
        </div>

        <!-- Error -->
        <p v-if="errorMessage" class="text-sm text-red-600 dark:text-red-400">{{ errorMessage }}</p>

        <div class="pt-4 border-t border-gray-100 dark:border-gray-700 flex justify-end">
          <button
            @click="saveAssignment"
            :disabled="!canSave || saving"
            class="btn-primary"
          >
            {{ saving ? 'Saving...' : 'Save' }}
          </button>
        </div>
      </div>

      <!-- Current assignments -->
      <div v-if="selectedTeacher && !loading" class="mt-8 2xl:mt-0 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
          <h2 class="text-lg font-bold text-gray-900 dark:text-white">
            Current teaching assignments for {{ selectedTeacher.first_name }} {{ selectedTeacher.last_name }}
          </h2>
        </div>
        <div v-if="!currentAssignments.length" class="p-8 text-center text-sm text-gray-500 dark:text-gray-400">
          No teaching assignments yet.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-950">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Subject</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Class</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-100 dark:divide-gray-700">
              <tr v-for="a in currentAssignments" :key="a.id">
                <td class="px-6 py-3 text-sm text-gray-900 dark:text-white">{{ a.subject_name }}</td>
                <td class="px-6 py-3 text-sm text-gray-600 dark:text-gray-400">{{ a.class_name }} {{ a.stream_name }} ({{ a.level }})</td>
                <td class="px-6 py-3 text-right">
                  <button
                    @click="removeAssignment(a)"
                    :disabled="removingId === a.id"
                    class="text-sm font-semibold text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300 disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    {{ removingId === a.id ? 'Removing...' : 'De-assign' }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import PageHeader from '@/components/ui/PageHeader.vue'
import { ref, computed, onMounted } from 'vue'
import { apiService } from '../../services/api'
import { useConfirmStore } from '@/stores/confirm'

const confirmDialog = useConfirmStore()

interface TeacherDepartment {
  id: number
  name: string
  code: string
  is_primary: boolean
}

interface TeacherRow {
  id: number
  first_name: string
  last_name: string
  employee_number: string
  department_id: number | null
  departments?: TeacherDepartment[]
}

interface SubjectRow {
  id: number
  name: string
  code: string
  department_id: number | null
  department_name?: string | null
}

interface ClassRow {
  id: number
  name: string
  level: string
  stream_name: string
}

interface TermRow {
  id: number
  name: string
  is_current: number
}

interface AssignmentRow {
  id: number
  class_id: number
  subject_id: number
  term_id: number
  class_name: string
  stream_name: string
  level: string
  subject_name: string
}

const teachers = ref<TeacherRow[]>([])
const subjects = ref<SubjectRow[]>([])
const classes = ref<ClassRow[]>([])
const terms = ref<TermRow[]>([])
const currentAssignments = ref<AssignmentRow[]>([])

const selectedTeacherId = ref<number | ''>('')
// What the teacher teaches, as ticked on the page: one entry per subject
interface SubjectDraft { subjectId: number; classIds: number[] }
const drafts = ref<SubjectDraft[]>([])
const subjectToAdd = ref<number | ''>('')
const assignmentsLoaded = ref(false)

const loading = ref(false)
const saving = ref(false)
const removingId = ref<number | null>(null)
const successMessage = ref('')
const errorMessage = ref('')

const selectedTeacher = computed(() => teachers.value.find(t => t.id === selectedTeacherId.value) || null)

const teacherDepartmentIds = computed(() => {
  const ids = new Set((selectedTeacher.value?.departments || []).map(d => d.id))
  if (ids.size === 0 && selectedTeacher.value?.department_id) ids.add(selectedTeacher.value.department_id)
  return ids
})

// The subjects still to add: the teacher's own departments first. One without a department can't be taught yet.
const subjectChoices = computed(() => {
  const left = subjects.value
    .filter(s => s.department_id != null && !drafts.value.some(d => d.subjectId === s.id))
    .sort((a, b) => a.name.localeCompare(b.name))
  return {
    own: left.filter(s => teacherDepartmentIds.value.has(s.department_id!)),
    other: left.filter(s => !teacherDepartmentIds.value.has(s.department_id!))
  }
})

const subjectName = (id: number) =>
  subjects.value.find(s => s.id === id)?.name || currentAssignments.value.find(a => a.subject_id === id)?.subject_name || 'Subject'

const savedClassIds = (subjectId: number) => currentAssignments.value
  .filter(a => a.subject_id === subjectId && a.term_id === currentTermId.value)
  .map(a => a.class_id)

// The department a subject would add this teacher to, '' when they are in it already
const joinsDepartment = (d: SubjectDraft) => {
  const s = subjects.value.find(x => x.id === d.subjectId)
  if (!s?.department_id || !d.classIds.length || teacherDepartmentIds.value.has(s.department_id)) return ''
  return s.department_name || s.name
}

const groupedClasses = computed(() => {
  const groups = new Map<string, { key: string; name: string; level: string; classes: ClassRow[] }>()
  for (const cls of classes.value) {
    const key = `${cls.name}__${cls.level}`
    if (!groups.has(key)) {
      groups.set(key, { key, name: cls.name, level: cls.level, classes: [] })
    }
    groups.get(key)!.classes.push(cls)
  }
  return Array.from(groups.values()).sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }))
})

// Only what was changed is sent, so subjects left alone are never touched
const changed = computed(() => drafts.value.filter(d => {
  const saved = savedClassIds(d.subjectId)
  return saved.length !== d.classIds.length || saved.some(id => !d.classIds.includes(id))
}))
const canSave = computed(() => !!selectedTeacherId.value && assignmentsLoaded.value && changed.value.length > 0)

// Terms aren't shown in this UI at all - assignments are always kept on the current term
// behind the scenes (the backend defaults to it), so admins never have to think about terms.
const currentTermId = computed(() => terms.value.find(t => t.is_current)?.id ?? null)

async function fetchInitialData() {
  loading.value = true
  errorMessage.value = ''
  try {
    const [teachersRes, subjectsRes, classesRes, termsRes] = await Promise.all([
      apiService.get('/admin/teachers', { limit: 2000 }),
      apiService.get('/admin/subjects'),
      apiService.get('/admin/classes'),
      apiService.get('/admin/terms')
    ])

    teachers.value = teachersRes.data.data?.teachers || []
    subjects.value = subjectsRes.data.data || []
    classes.value = classesRes.data.data || []
    terms.value = termsRes.data.data || []
  } catch (error) {
    console.error('Failed to load assignment data:', error)
    errorMessage.value = 'Failed to load teachers, subjects, classes or terms.'
  } finally {
    loading.value = false
  }
}

async function fetchTeacherAssignments() {
  const teacherId = selectedTeacherId.value
  if (!teacherId) return false
  try {
    const response = await apiService.get(`/admin/teachers/${teacherId}/teaching-assignments`)
    // another teacher was picked while this loaded
    if (selectedTeacherId.value !== teacherId) return false
    currentAssignments.value = response.data.data?.assignments || []
    return true
  } catch (error) {
    console.error('Failed to load teaching assignments:', error)
    if (selectedTeacherId.value === teacherId) errorMessage.value = 'Failed to load what this teacher teaches. Pick them again to retry.'
    return false
  }
}

// The cards as saved: one for each subject taught this term
function resetDrafts() {
  const ids = [...new Set(currentAssignments.value.filter(a => a.term_id === currentTermId.value).map(a => a.subject_id))]
  drafts.value = ids.map(subjectId => ({ subjectId, classIds: savedClassIds(subjectId) }))
}

async function onTeacherChange() {
  drafts.value = []
  subjectToAdd.value = ''
  currentAssignments.value = []
  assignmentsLoaded.value = false
  errorMessage.value = ''
  if (await fetchTeacherAssignments()) {
    resetDrafts()
    assignmentsLoaded.value = true
  }
}

function addSubject() {
  if (subjectToAdd.value) drafts.value.push({ subjectId: subjectToAdd.value, classIds: [] })
  subjectToAdd.value = ''
}

// A saved subject stays on the page with nothing ticked until Save; a new one just goes
function removeSubject(d: SubjectDraft) {
  if (savedClassIds(d.subjectId).length) d.classIds = []
  else drafts.value = drafts.value.filter(x => x !== d)
}

async function saveAssignment() {
  if (!canSave.value) return

  saving.value = true
  errorMessage.value = ''
  try {
    const response = await apiService.put(`/admin/teachers/${selectedTeacherId.value}/teaching-assignments`, {
      assignments: changed.value.map(d => ({ subject_id: d.subjectId, class_ids: d.classIds })),
      term_id: currentTermId.value
    })

    if (response.data.success) {
      successMessage.value = 'Teaching assignment saved successfully!'
      const teacher = selectedTeacher.value
      if (teacher && response.data.data?.departments) teacher.departments = response.data.data.departments
      if (await fetchTeacherAssignments()) resetDrafts()
      setTimeout(() => {
        successMessage.value = ''
      }, 5000)
    } else {
      errorMessage.value = response.data.message || 'Failed to save assignment.'
    }
  } catch (error: any) {
    console.error('Failed to save teaching assignment:', error)
    const errors = error.response?.data?.errors
    errorMessage.value = (errors && Object.values(errors)[0] as string) || error.response?.data?.message || 'Failed to save assignment.'
  } finally {
    saving.value = false
  }
}

async function removeAssignment(assignment: AssignmentRow) {
  if (!selectedTeacherId.value) return
  if (!await confirmDialog.open({ title: 'Remove assignment', message: `Remove ${assignment.subject_name} in ${assignment.class_name} ${assignment.stream_name} from this teacher?`, confirmLabel: 'Remove', danger: true })) {
    return
  }

  removingId.value = assignment.id
  errorMessage.value = ''
  try {
    const response = await apiService.delete(`/admin/teachers/${selectedTeacherId.value}/teaching-assignments/${assignment.id}`)

    if (response.data.success) {
      successMessage.value = 'Teacher de-assigned from that class successfully!'
      // off its card too, keeping anything else ticked but not saved yet
      if (assignment.term_id === currentTermId.value) {
        const d = drafts.value.find(x => x.subjectId === assignment.subject_id)
        if (d) d.classIds = d.classIds.filter(id => id !== assignment.class_id)
      }
      await fetchTeacherAssignments()
      drafts.value = drafts.value.filter(d => d.classIds.length || savedClassIds(d.subjectId).length)
      setTimeout(() => {
        successMessage.value = ''
      }, 5000)
    } else {
      errorMessage.value = response.data.message || 'Failed to de-assign teacher.'
    }
  } catch (error: any) {
    console.error('Failed to de-assign teacher:', error)
    errorMessage.value = error.response?.data?.message || 'Failed to de-assign teacher.'
  } finally {
    removingId.value = null
  }
}

onMounted(fetchInitialData)
</script>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
}

.toast-enter-from {
  opacity: 0;
  transform: translateX(100%) scale(0.8);
}

.toast-leave-to {
  opacity: 0;
  transform: translateX(100%) scale(0.8);
}
</style>
