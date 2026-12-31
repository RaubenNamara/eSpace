<template>
  <!-- Every teacher account: departments, last sign-in, and everything you can do to an account,
       one at a time or in bulk. -->
  <div class="w-full">
    <PageHeader title="Teachers" description="Every teacher account - departments, who's signing in, passwords and access, one at a time or in bulk." icon="teacher" accent="indigo" :active-filters="deptFilter ? 1 : 0">
      <template #actions>
        <button type="button" class="btn-secondary" @click="showImportModal = true">Import</button>
        <button type="button" class="btn-primary" @click="showCreateModal = true">Add teacher</button>
      </template>
      <StatStrip v-if="statistics" v-model="quick" :items="statItems" />
      <template #filters>
        <select v-model="deptFilter" class="w-full sm:w-60 py-2 pl-3 pr-8 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white" aria-label="Department">
          <option value="">All departments</option>
          <option v-for="d in departments" :key="d.id" :value="String(d.id)">{{ d.name }}</option>
        </select>
      </template>
    </PageHeader>

    <!-- Deleted teachers can come back, with all their work, for 30 days -->
    <div v-if="removedTeachers.length" class="mb-4 rounded-xl border border-amber-200 dark:border-amber-900/60 bg-amber-50/70 dark:bg-amber-900/10">
      <button type="button" class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left" @click="showRemoved = !showRemoved">
        <span class="text-sm font-semibold text-amber-900 dark:text-amber-200">
          Recently deleted teachers ({{ removedTeachers.length }}) - restorable for {{ restoreDays }} days
        </span>
        <svg class="w-4 h-4 text-amber-700 dark:text-amber-300 transition-transform" :class="showRemoved ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
      </button>
      <ul v-if="showRemoved" class="divide-y divide-amber-200/70 dark:divide-amber-900/40 border-t border-amber-200/70 dark:border-amber-900/40">
        <li v-for="r in removedTeachers" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
          <div class="min-w-0">
            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ r.teacher_name }} <span v-if="r.teacher_username" class="font-normal text-gray-500 dark:text-gray-400">@{{ r.teacher_username }}</span></p>
            <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5">Deleted {{ formatDate(r.removed_at) }} - {{ r.summary }}</p>
            <p class="text-xs font-medium mt-0.5" :class="Number(r.days_left) <= 5 ? 'text-red-600 dark:text-red-400' : 'text-amber-800 dark:text-amber-300'">
              {{ Number(r.days_left) === 1 ? '1 day' : `${r.days_left} days` }} left to restore, then removed for good
            </p>
          </div>
          <button type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold bg-white dark:bg-gray-800 border border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200 hover:bg-amber-100 dark:hover:bg-amber-900/30 disabled:opacity-50" :disabled="restoringId === r.id" @click="restoreRemoved(r)">
            {{ restoringId === r.id ? 'Restoring…' : 'Restore' }}
          </button>
        </li>
      </ul>
    </div>

    <BulkActionBar :count="bulk.selectedCount.value" @clear="bulk.clear()">
      <select v-model="bulkAssignDepartmentId" class="px-2.5 py-1 min-h-[32px] text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white">
        <option value="">Add to department…</option>
        <option v-for="dept in departments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
      </select>
      <button :disabled="!bulkAssignDepartmentId" class="bulk-btn disabled:opacity-50" @click="bulkAssignDepartment">Apply</button>
      <button class="bulk-btn" @click="bulkSetActive(true)">Activate</button>
      <button class="bulk-btn" @click="bulkSetActive(false)">Suspend</button>
      <button class="bulk-btn" @click="bulkExport">Export CSV</button>
      <button class="px-2.5 py-1 min-h-[32px] text-xs font-semibold rounded-lg bg-rose-600 text-white hover:bg-rose-700" @click="bulkDeleteSelected">Delete</button>
    </BulkActionBar>

    <DataTable
      :columns="columns"
      :rows="shown"
      :loading="loading && !teachers.length"
      :search-keys="['name', 'employee_number', 'username', 'email']"
      search-placeholder="Search name, staff no., username or email"
      :page-size="25"
      :initial-sort="{ key: 'name', dir: 'asc' }"
      empty-title="No teachers here"
      :empty-message="teachers.length ? 'Nothing matches this filter.' : 'Add your first teacher, or import a list.'"
    >
      <template #toolbar>
        <label class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 cursor-pointer select-none">
          <input type="checkbox" :checked="bulk.allSelected(visibleIds)" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500" @change="bulk.toggleAll(visibleIds)">
          Select all {{ shown.length }}
        </label>
      </template>
      <template #cell-name="{ row }">
        <span class="flex items-center gap-2.5 min-w-0">
          <input type="checkbox" :checked="bulk.isSelected(row.id)" class="flex-shrink-0 w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500" :aria-label="`Select ${row.name}`" @click.stop @change="bulk.toggle(row.id)">
          <span class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold flex items-center justify-center flex-shrink-0">{{ initials(row.name) }}</span>
          <button type="button" class="min-w-0 text-left" @click.stop="viewTeacher(row)">
            <span class="block font-semibold text-gray-900 dark:text-white truncate hover:text-indigo-600 dark:hover:text-indigo-300">{{ row.name }}</span>
            <span class="block text-[11px] text-gray-400 truncate">{{ row.email || (row.username ? `@${row.username}` : 'No email or username yet') }}</span>
          </button>
        </span>
      </template>
      <template #cell-department="{ row }">
        <span v-if="row.department" class="text-gray-700 dark:text-gray-200" :title="allTeacherDepartmentNames(row)">{{ row.department }}</span>
        <span v-else class="text-amber-600 dark:text-amber-400 text-xs font-semibold">No department</span>
        <span v-if="(row.departments?.length || 0) > 1" class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400">+{{ row.departments!.length - 1 }}</span>
      </template>
      <template #cell-is_active="{ row }">
        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="row.is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300'">{{ row.is_active ? 'Active' : 'Suspended' }}</span>
      </template>
      <template #cell-last_login_at="{ row }">
        <span class="whitespace-nowrap" :class="row.last_login_at ? 'text-gray-600 dark:text-gray-300' : 'text-gray-400'">{{ row.last_login_at ? timeAgo(row.last_login_at) : 'Never' }}</span>
      </template>
      <template #actions="{ row }">
        <ActionMenu :label="`Actions for ${row.name}`" :items="menuFor(row)" />
      </template>
    </DataTable>

    <!-- Create Teacher Modal -->
    <div v-if="showCreateModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-xl font-bold text-gray-900 dark:text-white">Add Teacher</h2>
        </div>
        <form @submit.prevent="createTeacher" class="p-6 space-y-4">
          <!-- Personal Information -->
          <div class="border-b border-gray-200 dark:border-gray-700 pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Personal Information</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">First Name *</label>
                <input aria-label="First Name" v-model="formData.first_name" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Last Name *</label>
                <input aria-label="Last Name" v-model="formData.last_name" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Gender *</label>
                <select aria-label="Gender" v-model="formData.gender" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
                  <option value="">Select Gender</option>
                  <option value="male">Male</option>
                  <option value="female">Female</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Phone</label>
                <input aria-label="Phone" v-model="formData.phone" type="text" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
            </div>
          </div>

          <!-- Login Information -->
          <div class="border-b border-gray-200 dark:border-gray-700 pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Login Information</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Username *</label>
                <input aria-label="Username" v-model="formData.username" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Email *</label>
                <input aria-label="Email" v-model="formData.email" type="email" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Password *</label>
                <input aria-label="Password" v-model="formData.password" type="password" required minlength="8" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm Password *</label>
                <input aria-label="Confirm Password" v-model="formData.password_confirmation" type="password" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
            </div>
          </div>

          <!-- Department Assignment -->
          <div class="pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Department Assignment</h3>
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Department</label>
              <select aria-label="Department" v-model="formData.department_id" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
                <option value="">Select Department</option>
                <option v-for="department in departments" :key="department.id" :value="department.id">
                  {{ department.name }}
                </option>
              </select>
            </div>
          </div>

          <div class="flex justify-end gap-3 pt-4">
            <button
              type="button"
              @click="showCreateModal = false"
              class="btn-secondary"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="creating"
              class="btn-primary"
            >
              {{ creating ? 'Creating...' : 'Create Teacher' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Reset Password Modal -->
    <div v-if="showResetModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl max-w-md w-full">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-xl font-bold text-gray-900 dark:text-white">Reset Password</h2>
        </div>
        <form @submit.prevent="confirmResetPassword" class="p-6 space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">New Password *</label>
            <input aria-label="New Password" v-model="resetForm.password" type="password" required minlength="8" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm Password *</label>
            <input aria-label="Confirm Password" v-model="resetForm.password_confirmation" type="password" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
          </div>
          <div class="flex justify-end gap-3 pt-4">
            <button
              type="button"
              @click="showResetModal = false"
              class="btn-secondary"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="resetting"
              class="btn-primary"
            >
              {{ resetting ? 'Resetting...' : 'Reset Password' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Edit Teacher Modal -->
    <div v-if="showEditModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-xl font-bold text-gray-900 dark:text-white">Edit Teacher</h2>
        </div>
        <form @submit.prevent="updateTeacher" class="p-6 space-y-4">
          <ProfilePhotoRemover v-if="selectedTeacher" type="teacher" :id="selectedTeacher.id" :photo="selectedTeacher.profile_photo" :name="niceName(`${selectedTeacher.first_name} ${selectedTeacher.last_name}`)" compact @removed="selectedTeacher.profile_photo = null" />
          <!-- Personal Information -->
          <div class="border-b border-gray-200 dark:border-gray-700 pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Personal Information</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">First Name *</label>
                <input aria-label="First Name" v-model="editForm.first_name" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Middle Name</label>
                <input aria-label="Middle Name" v-model="editForm.middle_name" type="text" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Last Name *</label>
                <input aria-label="Last Name" v-model="editForm.last_name" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Gender *</label>
                <select aria-label="Gender" v-model="editForm.gender" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
                  <option value="">Select Gender</option>
                  <option value="male">Male</option>
                  <option value="female">Female</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Phone</label>
                <input aria-label="Phone" v-model="editForm.phone" type="text" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
            </div>
          </div>

          <!-- Account Information -->
          <div class="border-b border-gray-200 dark:border-gray-700 pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Account Information</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Username *</label>
                <input aria-label="Username" v-model="editForm.username" type="text" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Email *</label>
                <input aria-label="Email" v-model="editForm.email" type="email" required class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Account Status</label>
                <select aria-label="Account Status" v-model="editForm.is_active" class="mt-1 block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md dark:bg-gray-700 dark:text-white">
                  <option value="1">Active</option>
                  <option value="0">Suspended</option>
                </select>
              </div>
            </div>
          </div>

          <!-- Department Assignment -->
          <div class="pb-4">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Departments</h3>
            <div class="flex items-center justify-between gap-3 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md">
              <span class="text-sm text-gray-700 dark:text-gray-300">
                {{ editDepartmentsSummary || 'No departments assigned' }}
              </span>
              <button
                type="button"
                @click="manageDepartmentsFromEdit"
                class="shrink-0 text-sm font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300"
              >
                Manage Departments
              </button>
            </div>
          </div>

          <div class="flex justify-end gap-3 pt-4">
            <button
              type="button"
              @click="showEditModal = false"
              class="btn-secondary"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="editing"
              class="btn-primary"
            >
              {{ editing ? 'Updating...' : 'Update Teacher' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- View Teacher Drawer -->
    <div v-if="showViewDrawer" class="fixed inset-0 z-50 overflow-hidden">
      <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="showViewDrawer = false"></div>
      <div class="absolute inset-y-0 right-0 max-w-md w-full bg-white dark:bg-gray-800 shadow-xl overflow-y-auto">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
          <h2 class="text-xl font-bold text-gray-900 dark:text-white">Teacher Details</h2>
          <button aria-label="Close" @click="showViewDrawer = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>
        <div class="p-6" v-if="teacherDetails">
          <!-- Profile Section -->
          <div class="flex items-center mb-6">
            <div class="flex-shrink-0 h-16 w-16 rounded-full flex items-center justify-center text-white text-xl font-bold" :class="getAvatarColor(teacherDetails.first_name)">
              {{ getInitials(teacherDetails.first_name, teacherDetails.last_name) }}
            </div>
            <div class="ml-4">
              <h3 class="text-lg font-medium text-gray-900 dark:text-white">{{ teacherDetails.first_name }} {{ teacherDetails.last_name }}</h3>
              <p class="text-sm text-gray-500 dark:text-gray-400">{{ teacherDetails.username }}</p>
              <span v-if="teacherDetails.is_active" class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 dark:bg-green-900/40 text-green-800 dark:text-green-300 mt-1">
                Active
              </span>
              <span v-else class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 dark:bg-red-900/40 text-red-800 dark:text-red-300 mt-1">
                Suspended
              </span>
            </div>
          </div>

          <!-- Contact Information -->
          <div class="mb-6">
            <h4 class="text-sm font-medium text-gray-900 dark:text-white uppercase tracking-wide mb-3">Contact Information</h4>
            <div class="space-y-2">
              <div class="flex items-center text-sm">
                <svg class="w-5 h-5 text-gray-400 dark:text-gray-500 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                </svg>
                <span class="text-gray-600 dark:text-gray-300">{{ teacherDetails.email }}</span>
              </div>
              <div class="flex items-center text-sm" v-if="teacherDetails.phone">
                <svg class="w-5 h-5 text-gray-400 dark:text-gray-500 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                </svg>
                <span class="text-gray-600 dark:text-gray-300">{{ teacherDetails.phone }}</span>
              </div>
            </div>
          </div>

          <!-- Departments -->
          <div class="mb-6">
            <h4 class="text-sm font-medium text-gray-900 dark:text-white uppercase tracking-wide mb-3">Departments</h4>
            <div v-if="teacherDetails.departments?.length" class="flex flex-wrap gap-2">
              <span
                v-for="dept in teacherDetails.departments"
                :key="dept.id"
                class="px-2 py-1 text-xs rounded-full"
                :class="dept.is_primary
                  ? 'bg-indigo-100 dark:bg-indigo-900/40 text-indigo-800 dark:text-indigo-300 font-medium'
                  : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'"
              >
                {{ dept.name }}<span v-if="dept.is_primary"> (Primary)</span>
              </span>
            </div>
            <p v-else class="text-sm text-gray-500 dark:text-gray-400">No departments assigned</p>
            <button
              type="button"
              @click="manageDepartmentsFromDrawer"
              class="mt-2 text-sm font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300"
            >
              Manage Departments
            </button>
          </div>

          <!-- Account Information -->
          <div class="mb-6">
            <h4 class="text-sm font-medium text-gray-900 dark:text-white uppercase tracking-wide mb-3">Account Information</h4>
            <div class="space-y-2">
              <div class="flex justify-between text-sm">
                <span class="text-gray-500 dark:text-gray-400">Username</span>
                <span class="text-gray-900 dark:text-white">{{ teacherDetails.username }}</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-500 dark:text-gray-400">Role</span>
                <span class="text-gray-900 dark:text-white">Teacher</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-500 dark:text-gray-400">Last Login</span>
                <span class="text-gray-900 dark:text-white">{{ formatDate(teacherDetails.last_login_at) }}</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-500 dark:text-gray-400">Account Created</span>
                <span class="text-gray-900 dark:text-white">{{ formatDate(teacherDetails.created_at) }}</span>
              </div>
            </div>
          </div>

          <!-- Actions -->
          <div class="border-t border-gray-200 dark:border-gray-700 pt-6">
            <div class="flex gap-3">
              <button
                @click="editTeacherFromDrawer"
                class="btn-primary flex-1"
              >
                Edit Teacher
              </button>
              <button
                @click="resetPasswordFromDrawer"
                class="flex-1 px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors"
              >
                Reset Password
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Import Teachers Modal -->
    <ImportTeachersModal
      v-if="showImportModal"
      @close="showImportModal = false"
      @imported="fetchTeachers"
    />

    <!-- Manage Departments Modal -->
    <ManageTeacherDepartmentsModal
      v-if="showManageDepartmentsModal && selectedTeacher"
      :teacher-id="selectedTeacher.id"
      :teacher-name="`${selectedTeacher.first_name} ${selectedTeacher.last_name}`"
      :all-departments="departments"
      @close="showManageDepartmentsModal = false"
      @saved="onDepartmentsSaved"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import apiService from '@/services/api'
import ImportTeachersModal from '@/components/admin/ImportTeachersModal.vue'
import ManageTeacherDepartmentsModal from '@/components/admin/ManageTeacherDepartmentsModal.vue'
import BulkActionBar from '@/components/common/BulkActionBar.vue'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { useLogInAs } from '@/composables/useLogInAs'
import { useBulkSelection } from '@/composables/useBulkSelection'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { downloadBlob } from '@/utils/downloadBlob'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import ActionMenu, { type ActionItem } from '@/components/ui/ActionMenu.vue'
import { niceName, initials, timeAgo } from '@/components/dashboard/teacher/time'
import ProfilePhotoRemover from '@/components/admin/ProfilePhotoRemover.vue'

const toast = useToastStore()
const confirmDialog = useConfirmStore()
const logInAs = useLogInAs()
const bulk = useBulkSelection<number>()
const bulkAssignDepartmentId = ref('')

interface TeacherDepartment {
  id: number
  name: string
  code: string
  is_primary: boolean
}

interface Teacher {
  id: number
  profile_photo?: string | null
  teacher_id: number
  username: string
  email: string
  first_name: string
  last_name: string
  employee_number: string
  department_id: number | null
  departments?: TeacherDepartment[]
  is_active: number
  last_login_at: string | null
  created_at: string
}

interface Statistics {
  total: number
  active: number
  suspended: number
  hods: number
  unassigned: number
}

const teachers = ref<Teacher[]>([])
const departments = ref<any[]>([])
const statistics = ref<Statistics | null>(null)
const loading = ref(false)
const creating = ref(false)
const editing = ref(false)
const resetting = ref(false)
const selectedTeacher = ref<Teacher | null>(null)
const teacherDetails = ref<any>(null)
const showCreateModal = ref(false)
const showEditModal = ref(false)
const showResetModal = ref(false)
const showViewDrawer = ref(false)
const showImportModal = ref(false)
const showManageDepartmentsModal = ref(false)
const manageDepartmentsReturnTo = ref<'edit' | 'drawer' | null>(null)

const pagination = ref({
  page: 1,
  limit: 20,
  total: 0,
  pages: 0
})

const formData = ref({
  first_name: '',
  last_name: '',
  gender: '',
  phone: '',
  username: '',
  email: '',
  password: '',
  password_confirmation: '',
  department_id: ''
})

const resetForm = ref({
  password: '',
  password_confirmation: ''
})

const editForm = ref({
  first_name: '',
  middle_name: '',
  last_name: '',
  gender: '',
  phone: '',
  username: '',
  email: '',
  is_active: '1',
  department_id: ''
})

const fetchDepartments = async () => {
  try {
    const response = await apiService.get('/admin/departments')
    if (response.data.success) {
      departments.value = response.data.data || []
    }
  } catch (error) {
    console.error('Failed to fetch departments:', error)
  }
}

// Loads every teacher at once - search, filters and paging all happen in the table
const fetchTeachers = async () => {
  loading.value = true
  try {
    const response = await apiService.get('/admin/teachers', { params: { page: 1, limit: 2000 } })
    if (response.data.success) {
      teachers.value = response.data.data.teachers
      pagination.value = response.data.data.pagination
      statistics.value = response.data.data.statistics
      if (deptFilter.value && !departments.value.some((d: any) => String(d.id) === deptFilter.value)) deptFilter.value = ''
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Could not load the teachers')
  } finally {
    loading.value = false
  }
}

const columns: Column[] = [
  { key: 'name', label: 'Teacher', sortable: true, mobile: 'title' },
  { key: 'employee_number', label: 'Staff no.', sortable: true, mobile: 'subtitle' },
  { key: 'department', label: 'Department', sortable: true, value: (r: any) => r.department || '' },
  { key: 'is_active', label: 'Status', sortable: true, value: (r: any) => (r.is_active ? 1 : 0) },
  { key: 'last_login_at', label: 'Last sign-in', sortable: true, value: (r: any) => r.last_login_at || '' }
]
const quick = ref<string | null>(null)
const deptFilter = usePersistedRef<string>('admin-teachers-dept', '')
const rows = computed(() => teachers.value.map(t => ({
  ...t,
  name: niceName(`${t.first_name} ${t.last_name}`),
  department: (t.departments?.length || t.department_id) ? primaryDepartmentName(t) : ''
})))
const inDept = computed(() => rows.value.filter(t => !deptFilter.value
  || String(t.department_id) === deptFilter.value
  || (t.departments || []).some(d => String(d.id) === deptFilter.value)))
const statItems = computed<StatItem[]>(() => [
  { label: 'Teachers', value: inDept.value.length, key: 'all', tone: 'indigo' },
  { label: 'Active', value: inDept.value.filter(t => t.is_active).length, key: 'active', tone: 'emerald' },
  { label: 'Suspended', value: inDept.value.filter(t => !t.is_active).length, key: 'suspended', tone: 'rose' },
  { label: 'Never signed in', value: inDept.value.filter(t => !t.last_login_at).length, key: 'never', tone: 'amber' },
  { label: 'No department', value: inDept.value.filter(t => !t.department).length, key: 'nodept', tone: 'gray' }
])
const shown = computed(() => inDept.value.filter(t => {
  switch (quick.value) {
    case 'active': return !!t.is_active
    case 'suspended': return !t.is_active
    case 'never': return !t.last_login_at
    case 'nodept': return !t.department
    default: return true
  }
}))
const menuFor = (t: Teacher): ActionItem[] => [
  { label: 'View profile', icon: 'teacher', run: () => viewTeacher(t) },
  { label: 'Edit details', icon: 'pencil', run: () => editTeacher(t) },
  { label: 'Departments', icon: 'users', run: () => manageDepartments(t) },
  { label: 'Reset password', icon: 'key', run: () => resetPassword(t) },
  { label: 'Log in as', icon: 'login', run: () => logInAs('teacher', t.id, `${t.first_name || ''} ${t.last_name || ''}`.trim() || t.username) },
  t.is_active
    ? { label: 'Suspend', icon: 'clock', divider: true, run: () => suspendTeacher(t) }
    : { label: 'Activate', icon: 'sparkles', divider: true, run: () => restoreTeacher(t) },
  { label: 'Delete', icon: 'trash', danger: true, run: () => deleteTeacher(t) }
]

const visibleIds = computed(() => shown.value.map(t => t.id))

const bulkAssignDepartment = async () => {
  const ids = bulk.selectedArray()
  if (ids.length === 0 || !bulkAssignDepartmentId.value) return
  try {
    await apiService.post('/admin/teachers/bulk-assign-department', { ids, department_id: parseInt(bulkAssignDepartmentId.value) })
    toast.success(`${ids.length} teacher(s) assigned`)
    bulk.clear()
    bulkAssignDepartmentId.value = ''
    await fetchTeachers()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to assign department')
  }
}

const bulkSetActive = async (isActive: boolean) => {
  const ids = bulk.selectedArray()
  if (ids.length === 0) return
  try {
    await apiService.post('/admin/teachers/bulk-status', { ids, is_active: isActive })
    toast.success(`${ids.length} teacher(s) updated`)
    bulk.clear()
    await fetchTeachers()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to update teachers')
  }
}

const bulkDeleteSelected = async () => {
  const ids = bulk.selectedArray()
  if (ids.length === 0) return
  if (!await confirmDialog.open({ title: 'Delete teachers', message: `Delete ${ids.length} teacher(s)? They will no longer be able to sign in and all their work disappears from Tusome (students keep their marks). You can restore them within ${restoreDays.value} days. To keep their work visible, suspend them instead.`, confirmLabel: 'Delete', danger: true })) return
  try {
    await apiService.post('/admin/teachers/bulk-delete', { ids })
    toast.success(`${ids.length} teacher(s) deleted - restorable for ${restoreDays.value} days`)
    bulk.clear()
    await Promise.all([fetchTeachers(), fetchRemoved()])
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to delete teachers')
  }
}

const bulkExport = async () => {
  const ids = bulk.selectedArray()
  try {
    const response = await apiService.post('/admin/teachers/bulk-export', { ids }, { responseType: 'blob' })
    downloadBlob(response.data as unknown as Blob, 'teachers.csv')
  } catch (error) {
    toast.error('Failed to export teachers')
  }
}

const createTeacher = async () => {
  if (formData.value.password !== formData.value.password_confirmation) {
    toast.warning('Passwords do not match')
    return
  }

  creating.value = true
  try {
    const response = await apiService.post('/admin/teachers', formData.value)

    if (response.data.success) {
      showCreateModal.value = false
      resetFormData()
      fetchTeachers()
      toast.success('Teacher created successfully')
    } else {
      console.error('Server returned error:', response.data)
      toast.error(response.data.message || 'Failed to create teacher')
    }
  } catch (error: any) {
    console.error('Failed to create teacher:', error)
    console.error('Error response:', error.response?.data)
    const errorMessage = error.response?.data?.message || error.message || 'Failed to create teacher'
    console.error('Detailed error:', errorMessage)
    toast.error(errorMessage)
  } finally {
    creating.value = false
  }
}

const resetFormData = () => {
  formData.value = {
    first_name: '',
    last_name: '',
    gender: '',
    phone: '',
    username: '',
    email: '',
    password: '',
    password_confirmation: '',
    department_id: ''
  }
}

const viewTeacher = async (teacher: Teacher, openDrawer = true) => {
  selectedTeacher.value = teacher
  try {
    const response = await apiService.get(`/admin/teachers/${teacher.id}`)
    if (response.data.success) {
      teacherDetails.value = response.data.data
      if (openDrawer) showViewDrawer.value = true
    }
  } catch (error) {
    console.error('Failed to fetch teacher details:', error)
  }
}

const editTeacherFromDrawer = () => {
  showViewDrawer.value = false
  editTeacher(selectedTeacher.value!)
}

const resetPasswordFromDrawer = () => {
  showViewDrawer.value = false
  resetPassword(selectedTeacher.value!)
}

const editDepartmentsSummary = computed(() => {
  const depts = selectedTeacher.value?.departments || []
  return depts.map(d => d.is_primary ? `${d.name} (Primary)` : d.name).join(', ')
})

const manageDepartments = (teacher: Teacher) => {
  selectedTeacher.value = teacher
  manageDepartmentsReturnTo.value = null
  showManageDepartmentsModal.value = true
}

const manageDepartmentsFromEdit = () => {
  manageDepartmentsReturnTo.value = 'edit'
  showEditModal.value = false
  showManageDepartmentsModal.value = true
}

const manageDepartmentsFromDrawer = () => {
  manageDepartmentsReturnTo.value = 'drawer'
  showViewDrawer.value = false
  showManageDepartmentsModal.value = true
}

const onDepartmentsSaved = async () => {
  await fetchTeachers()
  if (selectedTeacher.value) {
    await viewTeacher(selectedTeacher.value, false)
    if (manageDepartmentsReturnTo.value === 'edit') {
      editTeacher(teacherDetails.value)
    } else if (manageDepartmentsReturnTo.value === 'drawer') {
      showViewDrawer.value = true
    }
  }
  manageDepartmentsReturnTo.value = null
}

const primaryDepartmentName = (teacher: Teacher) => {
  const primary = teacher.departments?.find(d => d.is_primary)
  if (primary) return primary.name
  if (teacher.departments?.length) return teacher.departments[0].name
  return getDepartmentName(teacher.department_id)
}

const allTeacherDepartmentNames = (teacher: Teacher) => {
  return (teacher.departments || []).map(d => d.name).join(', ')
}

const editTeacher = (teacher: Teacher) => {
  selectedTeacher.value = teacher
  editForm.value = {
    first_name: teacher.first_name,
    middle_name: '',
    last_name: teacher.last_name,
    gender: '',
    phone: '',
    username: teacher.username,
    email: teacher.email,
    is_active: teacher.is_active.toString(),
    department_id: teacher.department_id?.toString() || ''
  }
  showEditModal.value = true
}

const updateTeacher = async () => {
  editing.value = true
  try {
    const response = await apiService.put(`/admin/teachers/${selectedTeacher.value?.id}`, editForm.value)

    if (response.data.success) {
      showEditModal.value = false
      fetchTeachers()
      toast.success('Teacher updated successfully')
    } else {
      toast.error(response.data.message || 'Failed to update teacher')
    }
  } catch (error: any) {
    console.error('Failed to update teacher:', error)
    toast.error(error.response?.data?.message || 'Failed to update teacher')
  } finally {
    editing.value = false
  }
}

const resetPassword = (teacher: Teacher) => {
  selectedTeacher.value = teacher
  showResetModal.value = true
}

const confirmResetPassword = async () => {
  if (resetForm.value.password !== resetForm.value.password_confirmation) {
    toast.warning('Passwords do not match')
    return
  }

  resetting.value = true
  try {
    const response = await apiService.post(`/admin/teachers/${selectedTeacher.value?.id}/reset-password`, resetForm.value)

    if (response.data.success) {
      showResetModal.value = false
      resetForm.value = { password: '', password_confirmation: '' }
      toast.success('Password reset successfully')
    } else {
      toast.error(response.data.message || 'Failed to reset password')
    }
  } catch (error: any) {
    console.error('Failed to reset password:', error)
    toast.error(error.response?.data?.message || 'Failed to reset password')
  } finally {
    resetting.value = false
  }
}

const suspendTeacher = async (teacher: Teacher) => {
  if (!await confirmDialog.open({ title: 'Suspend teacher', message: `Suspend ${teacher.first_name} ${teacher.last_name}? They will be signed out and can't sign in until you activate them again. Their eNotes, assessments and other work stay visible to students.`, confirmLabel: 'Suspend', danger: true })) return

  try {
    const response = await apiService.put(`/admin/teachers/${teacher.id}/suspend`)

    if (response.data.success) {
      fetchTeachers()
      toast.success('Teacher suspended successfully')
    } else {
      toast.error(response.data.message || 'Failed to suspend teacher')
    }
  } catch (error: any) {
    console.error('Failed to suspend teacher:', error)
    toast.error(error.response?.data?.message || 'Failed to suspend teacher')
  }
}

const restoreTeacher = async (teacher: Teacher) => {
  if (!await confirmDialog.open({ title: 'Activate teacher', message: `Are you sure you want to activate ${teacher.first_name} ${teacher.last_name}?`, confirmLabel: 'Activate' })) return

  try {
    const response = await apiService.put(`/admin/teachers/${teacher.id}/restore`)

    if (response.data.success) {
      fetchTeachers()
      toast.success('Teacher activated successfully')
    } else {
      toast.error(response.data.message || 'Failed to activate teacher')
    }
  } catch (error: any) {
    console.error('Failed to activate teacher:', error)
    toast.error(error.response?.data?.message || 'Failed to activate teacher')
  }
}

const deleteTeacher = async (teacher: Teacher) => {
  const name = `${teacher.first_name} ${teacher.last_name}`
  let what = ''
  try {
    const { data } = await apiService.get(`/admin/teachers/${teacher.id}/removal-preview`)
    const p = data.data
    const parts = (p.work || []).map((w: { count: number; label: string }) => `${w.count} ${w.label}`)
    if (p.assessments) parts.push(`${p.assessments} assessment${p.assessments === 1 ? '' : 's'} closed`)
    what = parts.length ? `\n\nThis removes: ${parts.join(', ')}.` : '\n\nThey have no work in Tusome yet.'
    if (p.submissions_kept) what += ` Students keep their marks on ${p.submissions_kept} submission${p.submissions_kept === 1 ? '' : 's'} (report cards stay complete).`
  } catch {
    // preview is a courtesy - the delete itself still explains itself afterwards
  }
  const message = `Delete ${name}? They will no longer be able to sign in, and all their work disappears from Tusome for everyone.${what}\n\nYou can restore ${name} and their work within ${restoreDays.value} days; after that it is removed for good.\n\nTo stop them signing in but keep their work visible, use Suspend instead.`
  if (!await confirmDialog.open({ title: 'Delete teacher and their work', message, confirmLabel: 'Delete teacher', danger: true })) return

  try {
    const response = await apiService.delete(`/admin/teachers/${teacher.id}`)
    if (response.data.success) {
      await Promise.all([fetchTeachers(), fetchRemoved()])
      showRemoved.value = true
      toast.success(response.data.message || 'Teacher deleted')
    } else {
      toast.error(response.data.message || 'Failed to delete teacher')
    }
  } catch (error: any) {
    console.error('Failed to delete teacher:', error)
    toast.error(error.response?.data?.message || 'Failed to delete teacher')
  }
}

// --- Recently deleted teachers: restorable for 30 days (opening this list also purges any past it)
interface RemovedTeacher { id: number; teacher_id: number; teacher_name: string; teacher_username: string; removed_at: string; restore_until: string; summary: string; days_left: number }
const removedTeachers = ref<RemovedTeacher[]>([])
const restoreDays = ref(30)
const showRemoved = ref(false)
const restoringId = ref<number | null>(null)
const fetchRemoved = async () => {
  try {
    const { data } = await apiService.get('/admin/teachers/removed')
    removedTeachers.value = data.data?.removed || []
    restoreDays.value = data.data?.restore_days || 30
  } catch {
    removedTeachers.value = []
  }
}
const restoreRemoved = async (r: RemovedTeacher) => {
  if (!await confirmDialog.open({ title: 'Restore teacher', message: `Bring back ${r.teacher_name} and all the work that was removed with them (${r.summary})?`, confirmLabel: 'Restore' })) return
  restoringId.value = r.id
  try {
    const { data } = await apiService.post(`/admin/teachers/removed/${r.id}/restore`)
    toast.success(data.message || 'Teacher restored')
    await Promise.all([fetchTeachers(), fetchRemoved()])
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to restore teacher')
  } finally {
    restoringId.value = null
  }
}

const getInitials = (firstName: string, lastName: string) => {
  return `${firstName.charAt(0)}${lastName.charAt(0)}`.toUpperCase()
}

const getAvatarColor = (name: string) => {
  const colors = ['bg-indigo-500', 'bg-green-500', 'bg-slate-500', 'bg-slate-500', 'bg-indigo-500', 'bg-indigo-500']
  const index = name.charCodeAt(0) % colors.length
  return colors[index]
}

const formatDate = (date: string | null) => {
  if (!date) return 'Never'
  return new Date(date).toLocaleDateString()
}

const getDepartmentName = (departmentId: number | null) => {
  if (!departmentId) return 'Unassigned'
  const department = departments.value.find(d => d.id === departmentId)
  return department ? department.name : 'Unknown'
}

onMounted(async () => {
  await fetchDepartments()
  fetchTeachers()
  fetchRemoved()
})
</script>

<style scoped>
.bulk-btn { @apply px-2.5 py-1 min-h-[32px] text-xs font-semibold rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700; }
</style>
