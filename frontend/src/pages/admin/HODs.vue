<template>
  <!-- Who heads each department - and which departments still have no one. -->
  <div class="w-full">
    <PageHeader title="Heads of Department" description="Who heads each department, and which departments still have no one." icon="users" accent="indigo">
      <template #actions>
        <button type="button" class="btn-secondary" @click="openAssignTeacherModal">Make a teacher HOD</button>
        <button type="button" class="btn-primary" @click="openCreateModal">Add HOD</button>
      </template>
      <StatStrip v-if="!loading" v-model="quick" :items="statItems" />
    </PageHeader>

    <!-- Departments nobody heads -->
    <div v-if="!loading && uncovered.length" class="mb-4 rounded-2xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 px-4 py-3">
      <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ uncovered.length }} department{{ uncovered.length === 1 ? ' has' : 's have' }} no head</p>
      <p class="mt-1 flex flex-wrap gap-1.5">
        <span v-for="d in uncovered" :key="d.id" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white dark:bg-gray-800 border border-amber-200 dark:border-amber-700 text-amber-800 dark:text-amber-200">{{ d.name }}</span>
      </p>
    </div>

    <DataTable
      :columns="columns"
      :rows="shown"
      :loading="loading"
      :search-keys="['name', 'username', 'email', 'department_name']"
      search-placeholder="Search heads of department"
      :page-size="25"
      :initial-sort="{ key: 'department_name', dir: 'asc' }"
      empty-title="No heads of department here"
      :empty-message="hods.length ? 'Nothing matches this filter.' : 'Add one, or make an existing teacher a HOD.'"
    >
      <template #cell-name="{ row }">
        <span class="flex items-center gap-2.5 min-w-0">
          <span class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold flex items-center justify-center flex-shrink-0">{{ initials(row.name) }}</span>
          <span class="min-w-0">
            <span class="block font-semibold text-gray-900 dark:text-white truncate">{{ row.name }}</span>
            <span class="block text-[11px] text-gray-400 truncate">{{ row.email || (row.username ? `@${row.username}` : 'No email or username yet') }}</span>
          </span>
        </span>
      </template>
      <template #cell-teacher_id="{ row }">
        <span v-if="row.teacher_id" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">Also teaches</span>
        <span v-else class="text-gray-400 text-xs">HOD only</span>
      </template>
      <template #cell-is_active="{ row }">
        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="row.is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
      </template>
      <template #actions="{ row }">
        <ActionMenu :label="`Actions for ${row.name}`" :items="[
          { label: 'Edit', icon: 'pencil', run: () => editHOD(row) },
          { label: 'Log in as', icon: 'login', run: () => logInAs('hod', row.id, `${row.first_name || ''} ${row.last_name || ''}`.trim() || row.username) },
          { label: 'Remove as HOD', icon: 'trash', danger: true, divider: true, run: () => deassignHOD(row.id) }
        ]" />
      </template>
    </DataTable>

    <!-- Create HOD Modal -->
    <div v-if="showCreateModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[9999] p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-5 flex-shrink-0">
          <div class="flex items-center justify-between">
            <div>
              <h2 class="text-xl font-bold text-gray-900 dark:text-white">Add New Head of Department</h2>
              <p class="text-gray-500 dark:text-gray-400 text-sm mt-1">Create a new HOD account and assign department</p>
            </div>
            <button aria-label="Close" @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 transition-colors">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Form -->
        <form @submit.prevent="createHOD" class="flex-1 flex flex-col min-h-0">
          <!-- Form Content -->
          <div class="flex-1 overflow-y-auto p-6 grid grid-cols-1 md:grid-cols-2 gap-6 min-h-0">
            <!-- Personal Information -->
            <div class="md:col-span-2">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <svg class="w-5 h-5 mr-2 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
                Personal Information
              </h3>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">First Name <span class="text-red-500">*</span></label>
              <input aria-label="First Name"
                v-model="formData.first_name"
                type="text"
                placeholder="Enter first name"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Last Name <span class="text-red-500">*</span></label>
              <input aria-label="Last Name"
                v-model="formData.last_name"
                type="text"
                placeholder="Enter last name"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Username <span class="text-red-500">*</span></label>
              <input aria-label="Username"
                v-model="formData.username"
                type="text"
                placeholder="Choose a username"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Email <span class="text-red-500">*</span></label>
              <input aria-label="Email"
                v-model="formData.email"
                type="email"
                placeholder="email@example.com"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Phone</label>
              <input aria-label="Phone"
                v-model="formData.phone"
                type="tel"
                placeholder="+1 234 567 8900"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Password <span class="text-red-500">*</span></label>
              <input aria-label="Password"
                v-model="formData.password"
                type="password"
                placeholder="Minimum 8 characters"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <!-- Department Assignment -->
            <div class="md:col-span-2 mt-4">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <svg class="w-5 h-5 mr-2 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
                Department Assignment
              </h3>
            </div>

            <div class="md:col-span-1">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Department <span class="text-red-500">*</span></label>
              <select aria-label="Department"
                v-model="formData.department_id"
                :disabled="loadingDepartments"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed"
              >
                <option value="">Select Department</option>
                <option v-if="loadingDepartments" disabled>Loading departments...</option>
                <option v-else-if="departments.length === 0" disabled>No departments available</option>
                <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                  {{ dept.name }}
                </option>
              </select>
              <p v-if="!loadingDepartments && departments.length === 0" class="text-xs text-red-500 dark:text-red-400 mt-1">No departments available. Please create departments first.</p>
            </div>

            <div class="md:col-span-1">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Appointed Date <span class="text-red-500">*</span></label>
              <input aria-label="Appointed Date"
                v-model="formData.appointed_date"
                type="date"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <!-- Teacher Linking -->
            <div class="md:col-span-2 mt-4">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <svg class="w-5 h-5 mr-2 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                </svg>
                Teacher Role Linking (Optional)
              </h3>
            </div>

            <div class="md:col-span-2">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Link to Existing Teacher Account</label>
              <select aria-label="Link to Existing Teacher Account"
                v-model="formData.teacher_id"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white"
              >
                <option value="">No Teacher Link - HOD Only</option>
                <option v-for="teacher in teachers" :key="teacher.id" :value="teacher.id">
                  {{ teacher.first_name }} {{ teacher.last_name }} ({{ teacher.employee_number }})
                </option>
              </select>
              <p class="text-sm text-gray-500 dark:text-gray-400 mt-2 flex items-start">
                <svg class="w-4 h-4 mr-1 mt-0.5 text-indigo-500 dark:text-indigo-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Link this HOD to an existing teacher account to enable dual-role access. The HOD will be able to switch between HOD and Teacher modes.
              </p>
            </div>
          </div>

          <!-- Footer -->
          <div class="px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end space-y-3 sm:space-y-0 sm:space-x-3 flex-shrink-0">
            <button
              type="button"
              @click="showCreateModal = false"
              class="w-full sm:w-auto px-6 py-3 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200 font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              class="w-full sm:w-auto px-6 py-3 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-all duration-200 font-medium shadow-lg shadow-indigo-500/30"
            >
              Create HOD Account
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Assign Teacher as HOD Modal -->
    <div v-if="showAssignTeacherModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[9999] p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-5 flex-shrink-0">
          <div class="flex items-center justify-between">
            <div>
              <h2 class="text-xl font-bold text-gray-900 dark:text-white">Assign Teacher as HOD</h2>
              <p class="text-gray-500 dark:text-gray-400 text-sm mt-1">Select a teacher to promote to Head of Department</p>
            </div>
            <button aria-label="Close" @click="showAssignTeacherModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 transition-colors">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Form -->
        <form @submit.prevent="assignTeacherAsHOD" class="flex-1 flex flex-col min-h-0">
          <!-- Form Content -->
          <div class="flex-1 overflow-y-auto p-6 space-y-6 min-h-0">
            <!-- Teacher Selection -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Select Teacher <span class="text-red-500">*</span></label>
              <select aria-label="Select Teacher"
                v-model="assignTeacherData.teacher_id"
                :disabled="loadingTeachers"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed"
              >
                <option value="">Select a teacher</option>
                <option v-if="loadingTeachers" disabled>Loading teachers...</option>
                <option v-else-if="availableTeachers.length === 0" disabled>No available teachers</option>
                <option v-for="teacher in availableTeachers" :key="teacher.id" :value="teacher.id">
                  {{ teacher.first_name }} {{ teacher.last_name }} ({{ teacher.employee_number }})
                </option>
              </select>
              <p v-if="!loadingTeachers && availableTeachers.length === 0" class="text-xs text-red-500 dark:text-red-400 mt-1">No available teachers. All teachers are already HODs or no teachers exist.</p>
            </div>

            <!-- Department Selection -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Department <span class="text-red-500">*</span></label>
              <select aria-label="Department"
                v-model="assignTeacherData.department_id"
                :disabled="loadingDepartments"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed"
              >
                <option value="">Select Department</option>
                <option v-if="loadingDepartments" disabled>Loading departments...</option>
                <option v-else-if="departments.length === 0" disabled>No departments available</option>
                <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                  {{ dept.name }}
                </option>
              </select>
            </div>

            <!-- Appointment Date -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Appointment Date <span class="text-red-500">*</span></label>
              <input aria-label="Appointment Date"
                v-model="assignTeacherData.appointed_date"
                type="date"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>
          </div>

          <!-- Footer -->
          <div class="px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end space-y-3 sm:space-y-0 sm:space-x-3 flex-shrink-0">
            <button
              type="button"
              @click="showAssignTeacherModal = false"
              class="w-full sm:w-auto px-6 py-3 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200 font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              class="w-full sm:w-auto px-6 py-3 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-all duration-200 font-medium shadow-lg shadow-indigo-500/30"
            >
              Assign as HOD
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Edit HOD Modal -->
    <div v-if="showEditModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[9999] p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-5 flex-shrink-0">
          <div class="flex items-center justify-between">
            <div>
              <h2 class="text-xl font-bold text-gray-900 dark:text-white">Edit Head of Department</h2>
              <p class="text-gray-500 dark:text-gray-400 text-sm mt-1">Update HOD information and department assignment</p>
            </div>
            <button aria-label="Close" @click="showEditModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 transition-colors">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Form -->
        <form @submit.prevent="updateHOD" class="flex-1 flex flex-col min-h-0">
          <!-- Form Content -->
          <div class="flex-1 overflow-y-auto p-6 grid grid-cols-1 md:grid-cols-2 gap-6 min-h-0">
            <ProfilePhotoRemover class="md:col-span-2" type="hod" :id="editFormData.id" :photo="editFormData.profile_photo" :name="niceName(`${editFormData.first_name} ${editFormData.last_name}`)" compact @removed="photoRemoved" />
            <!-- Personal Information -->
            <div class="md:col-span-2">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <svg class="w-5 h-5 mr-2 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
                Personal Information
              </h3>
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">First Name <span class="text-red-500">*</span></label>
              <input aria-label="First Name"
                v-model="editFormData.first_name"
                type="text"
                placeholder="Enter first name"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Last Name <span class="text-red-500">*</span></label>
              <input aria-label="Last Name"
                v-model="editFormData.last_name"
                type="text"
                placeholder="Enter last name"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Username <span class="text-red-500">*</span></label>
              <input aria-label="Username"
                v-model="editFormData.username"
                type="text"
                placeholder="Choose a username"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Email <span class="text-red-500">*</span></label>
              <input aria-label="Email"
                v-model="editFormData.email"
                type="email"
                placeholder="email@example.com"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Phone</label>
              <input aria-label="Phone"
                v-model="editFormData.phone"
                type="tel"
                placeholder="+1 234 567 8900"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Password (leave blank to keep current)</label>
              <input aria-label="Password (leave blank to keep current)"
                v-model="editFormData.password"
                type="password"
                placeholder="Minimum 8 characters"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <!-- Department Assignment -->
            <div class="md:col-span-2 mt-4">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <svg class="w-5 h-5 mr-2 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
                Department Assignment
              </h3>
            </div>

            <div class="md:col-span-1">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Department <span class="text-red-500">*</span></label>
              <select aria-label="Department"
                v-model="editFormData.department_id"
                :disabled="loadingDepartments"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed"
              >
                <option value="">Select Department</option>
                <option v-if="loadingDepartments" disabled>Loading departments...</option>
                <option v-else-if="departments.length === 0" disabled>No departments available</option>
                <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                  {{ dept.name }}
                </option>
              </select>
            </div>

            <div class="md:col-span-1">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Appointed Date <span class="text-red-500">*</span></label>
              <input aria-label="Appointed Date"
                v-model="editFormData.appointed_date"
                type="date"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
              >
            </div>

            <div class="md:col-span-1">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Status</label>
              <select aria-label="Status"
                v-model="editFormData.is_active"
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white"
              >
                <option :value="1">Active</option>
                <option :value="0">Inactive</option>
              </select>
            </div>
          </div>

          <!-- Footer -->
          <div class="px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end space-y-3 sm:space-y-0 sm:space-x-3 flex-shrink-0">
            <button
              type="button"
              @click="showEditModal = false"
              class="w-full sm:w-auto px-6 py-3 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200 font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              class="w-full sm:w-auto px-6 py-3 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-all duration-200 font-medium shadow-lg shadow-indigo-500/30"
            >
              Update HOD
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import apiService from '@/services/api'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { useLogInAs } from '@/composables/useLogInAs'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import ActionMenu from '@/components/ui/ActionMenu.vue'
import { niceName, initials } from '@/components/dashboard/teacher/time'
import ProfilePhotoRemover from '@/components/admin/ProfilePhotoRemover.vue'

const toast = useToastStore()
const confirmDialog = useConfirmStore()
const logInAs = useLogInAs()

interface HOD {
  id: number
  profile_photo?: string | null
  username: string
  email: string
  first_name: string
  last_name: string
  phone?: string
  department_id: number
  department_name: string
  teacher_id?: number
  is_active: boolean
  appointed_date: string
}

interface Department {
  id: number
  name: string
}

interface Teacher {
  id: number
  first_name: string
  last_name: string
  employee_number: string
  username: string
  email: string
  phone?: string
  department_id?: number
  department_name?: string
}

const hods = ref<HOD[]>([])
const departments = ref<Department[]>([])
const teachers = ref<Teacher[]>([])
const availableTeachers = ref<Teacher[]>([])
const loading = ref(true)
const quick = ref<string | null>(null)
const showCreateModal = ref(false)
const showAssignTeacherModal = ref(false)
const showEditModal = ref(false)
const loadingDepartments = ref(false)
const loadingTeachers = ref(false)

const formData = ref({
  first_name: '',
  last_name: '',
  username: '',
  email: '',
  password: '',
  phone: '',
  department_id: '',
  appointed_date: '',
  teacher_id: ''
})

const assignTeacherData = ref({
  teacher_id: '',
  department_id: '',
  appointed_date: ''
})

const editFormData = ref({
  id: 0,
  first_name: '',
  last_name: '',
  username: '',
  email: '',
  password: '',
  phone: '',
  department_id: '',
  appointed_date: '',
  is_active: 1,
  profile_photo: null as string | null
})

// Every HOD at once - search and filters happen in the table
const fetchHODs = async () => {
  try {
    const response = await apiService.get('/admin/hods')
    if (response.data.success) {
      hods.value = response.data.data.hods || []
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Could not load the heads of department')
  } finally {
    loading.value = false
  }
}

const columns: Column[] = [
  { key: 'name', label: 'Head of department', sortable: true, mobile: 'title' },
  { key: 'department_name', label: 'Department', sortable: true, mobile: 'subtitle' },
  { key: 'teacher_id', label: 'Teaching', sortable: true, value: (r: HOD) => (r.teacher_id ? 1 : 0) },
  { key: 'is_active', label: 'Status', sortable: true, value: (r: HOD) => (r.is_active ? 1 : 0) }
]
const rows = computed(() => hods.value.map(h => ({ ...h, name: niceName(`${h.first_name} ${h.last_name}`) })))
const uncovered = computed(() => departments.value.filter(d => !hods.value.some(h => Number(h.department_id) === Number(d.id))))
const statItems = computed<StatItem[]>(() => [
  { label: 'Heads', value: hods.value.length, key: 'all', tone: 'indigo' },
  { label: 'Also teach', value: hods.value.filter(h => h.teacher_id).length, key: 'teach', tone: 'sky' },
  { label: 'Inactive', value: hods.value.filter(h => !h.is_active).length, key: 'inactive', tone: 'gray' },
  { label: 'Departments with no head', value: uncovered.value.length, tone: 'amber', hint: `of ${departments.value.length}` }
])
const shown = computed(() => rows.value.filter(h => quick.value === 'teach' ? !!h.teacher_id : quick.value === 'inactive' ? !h.is_active : true))

const fetchDepartments = async () => {
  loadingDepartments.value = true
  try {
    const response = await apiService.get('/admin/departments')

    // Backend returns: { success: true, message: "...", data: [departments] }
    if (response.data?.success && response.data?.data) {
      departments.value = response.data.data
    } else if (Array.isArray(response.data?.data)) {
      departments.value = response.data.data
    } else if (Array.isArray(response.data)) {
      departments.value = response.data
    } else {
      departments.value = []
    }
  } catch (error) {
    console.error('Failed to fetch departments:', error)
    departments.value = []
  } finally {
    loadingDepartments.value = false
  }
}

const fetchTeachers = async () => {
  try {
    const response = await apiService.get('/admin/teachers')

    // Backend returns: { success: true, message: "...", data: { teachers: [...] } }
    if (response.data?.success && response.data?.data?.teachers) {
      teachers.value = response.data.data.teachers
    } else if (Array.isArray(response.data?.data)) {
      teachers.value = response.data.data
    } else if (Array.isArray(response.data)) {
      teachers.value = response.data
    } else {
      teachers.value = []
    }
  } catch (error) {
    console.error('Failed to fetch teachers:', error)
    teachers.value = []
  }
}

const createHOD = async () => {
  try {
    const response = await apiService.post('/admin/hods', formData.value)

    if (response.data.success) {
      showCreateModal.value = false
      resetFormData()
      fetchHODs()
      toast.success('HOD created successfully')
    } else {
      toast.error('Failed to create HOD: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to create HOD:', error)

    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.response?.data) {
      errorMessage = JSON.stringify(error.response.data)
    } else if (error.message) {
      errorMessage = error.message
    }

    toast.error('Failed to create HOD: ' + errorMessage)
  }
}

const editHOD = async (hod: HOD) => {
  await fetchDepartments()
  editFormData.value = {
    id: hod.id,
    first_name: hod.first_name,
    last_name: hod.last_name,
    username: hod.username,
    email: hod.email,
    password: '',
    phone: hod.phone || '',
    department_id: hod.department_id.toString(),
    appointed_date: hod.appointed_date,
    is_active: hod.is_active ? 1 : 0,
    profile_photo: hod.profile_photo || null
  }
  showEditModal.value = true
}

// The photo is gone from the list too
const photoRemoved = () => {
  editFormData.value.profile_photo = null
  const h = hods.value.find(x => x.id === editFormData.value.id)
  if (h) h.profile_photo = null
}

const updateHOD = async () => {
  try {
    const payload: any = {
      first_name: editFormData.value.first_name,
      last_name: editFormData.value.last_name,
      username: editFormData.value.username,
      email: editFormData.value.email,
      department_id: parseInt(editFormData.value.department_id),
      appointed_date: editFormData.value.appointed_date,
      is_active: editFormData.value.is_active
    }

    if (editFormData.value.phone) payload.phone = editFormData.value.phone
    if (editFormData.value.password) payload.password = editFormData.value.password

    const response = await apiService.put(`/admin/hods/${editFormData.value.id}`, payload)

    if (response.data.success) {
      showEditModal.value = false
      fetchHODs()
      toast.success('HOD updated successfully')
    } else {
      toast.error('Failed to update HOD: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to update HOD:', error)
    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.message) {
      errorMessage = error.message
    }
    toast.error('Failed to update HOD: ' + errorMessage)
  }
}

const deassignHOD = async (id: number) => {
  if (await confirmDialog.open({ title: 'Remove HOD role', message: 'Are you sure you want to remove the HOD role from this person? They will no longer be a Head of Department.', confirmLabel: 'Remove', danger: true })) {
    try {
      await apiService.post(`/admin/hods/${id}/deassign`, {})
      fetchHODs()
      toast.success('HOD de-assigned successfully')
    } catch (error: any) {
      console.error('Failed to de-assign HOD:', error)
      let errorMessage = 'Unknown error'
      if (error.response?.data?.message) {
        errorMessage = error.response.data.message
      } else if (error.message) {
        errorMessage = error.message
      }
      toast.error('Failed to de-assign HOD: ' + errorMessage)
    }
  }
}

const resetFormData = () => {
  formData.value = {
    first_name: '',
    last_name: '',
    username: '',
    email: '',
    password: '',
    phone: '',
    department_id: '',
    appointed_date: '',
    teacher_id: ''
  }
}

const resetAssignTeacherData = () => {
  assignTeacherData.value = {
    teacher_id: '',
    department_id: '',
    appointed_date: ''
  }
}

const openCreateModal = async () => {
  await fetchDepartments()
  showCreateModal.value = true
}

const openAssignTeacherModal = async () => {
  await fetchDepartments()
  await fetchAvailableTeachers()
  showAssignTeacherModal.value = true
}

const fetchAvailableTeachers = async () => {
  loadingTeachers.value = true
  try {
    const response = await apiService.get('/admin/hods/available-teachers', {})

    // Try different response structures
    if (response.data?.success && response.data?.data?.teachers) {
      availableTeachers.value = response.data.data.teachers
    } else if (response.data?.teachers) {
      availableTeachers.value = response.data.teachers
    } else if (Array.isArray(response.data)) {
      availableTeachers.value = response.data
    } else {
      availableTeachers.value = []
    }
  } catch (error) {
    console.error('Failed to fetch available teachers:', error)
    availableTeachers.value = []
  } finally {
    loadingTeachers.value = false
  }
}

const assignTeacherAsHOD = async () => {
  try {
    const response = await apiService.post('/admin/hods/assign-teacher', assignTeacherData.value)
    if (response.data.success) {
      showAssignTeacherModal.value = false
      resetAssignTeacherData()
      fetchHODs()
      toast.success('Teacher assigned as HOD successfully')
    } else {
      toast.error('Failed to assign teacher as HOD: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to assign teacher as HOD:', error)
    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.message) {
      errorMessage = error.message
    }
    toast.error('Failed to assign teacher as HOD: ' + errorMessage)
  }
}


onMounted(() => {
  fetchHODs()
  fetchDepartments()
  fetchTeachers()
})
</script>
