<template>
  <!-- The admin's home, in the same format as every role's: notices sliding past, then cards with
       dark-green title bars - finishing the setup, who signed in this week, shortcuts and where
       the learners are. Curriculum mastery lives in Reports. -->
  <div class="w-full">
    <!-- the greeting, the sky for the time of day behind it -->
    <SkyHeader :period="dayPeriod" :narrow="narrowSky">
    <header class="flex flex-col sm:flex-row sm:items-end gap-x-3 gap-y-2">
      <div class="min-w-0 flex-1">
        <p class="sky-sub text-sm font-semibold text-indigo-600 dark:text-indigo-300">{{ todayLabel }}</p>
        <h1 class="sky-text font-heading text-2xl sm:text-[1.8rem] font-bold text-gray-900 dark:text-white truncate">{{ greeting }}, {{ firstName }}</h1>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span v-if="currentTerm" class="px-2 py-0.5 sm:px-3 sm:py-1.5 rounded-lg sm:rounded-xl bg-indigo-800 text-white text-[11px] sm:text-sm font-bold">{{ currentTerm }}</span>
        <span v-if="figures" class="flex items-center gap-1 sm:gap-1.5 px-2 py-0.5 sm:px-3 sm:py-1.5 rounded-lg sm:rounded-xl bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 text-[11px] sm:text-sm font-semibold text-gray-800 dark:text-gray-100">
          <AppIcon name="users" class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-indigo-600 dark:text-indigo-400" />
          {{ figures.students.toLocaleString() }} learners · {{ figures.teachers.toLocaleString() }} teachers
        </span>
      </div>
    </header>
    </SkyHeader>

    <NoticesTicker role="admin" />

    <!-- jump to a part of the dashboard -->
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Dashboard sections">
      <a v-for="sct in SECTIONS" :key="sct.id" :href="`#${sct.id}`" class="px-3 py-1.5 rounded-full bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:ring-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300" @click.prevent="goTo(sct.id)">{{ sct.label }}</a>
    </nav>

    <!-- 1. At a glance -->
    <div id="dash-glance" class="scroll-mt-20 mb-3 flex items-end gap-3">
      <div class="flex-1 min-w-0">
        <h2 class="text-lg font-extrabold text-gray-900 dark:text-white">At a glance</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Setting up the school, shortcuts and enrolment.</p>
      </div>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-10">
      <div class="lg:col-span-2 flex flex-col gap-4 min-w-0">
        <EndOfTermCard />
        <SetupChecklist @figures="onFigures" @progress="(d: number, t: number) => (setup = { done: d, total: t })" />

        <!-- Shortcuts -->
        <section class="dash-box">
          <h2 class="dash-bar">Jump in</h2>
          <TransitionGroup tag="nav" name="dash-pop" class="grid grid-cols-4 gap-1 sm:gap-2 p-2 sm:p-3" aria-label="Shortcuts">
            <component
              :is="q.to ? 'RouterLink' : 'button'"
              v-for="q in (allShortcuts ? shortcuts : shortcuts.slice(0, 4))"
              :key="q.label"
              :to="q.to"
              :type="q.to ? undefined : 'button'"
              class="group flex flex-col items-center gap-1.5 rounded-xl py-2.5 px-1 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition min-w-0"
              @click="q.onClick?.()"
            >
              <span class="w-11 h-11 rounded-2xl flex items-center justify-center bg-indigo-50 text-indigo-700 ring-1 ring-indigo-100 dark:bg-indigo-950/50 dark:text-indigo-300 dark:ring-indigo-900 group-hover:bg-indigo-600 group-hover:text-white transition"><AppIcon :name="q.icon" class="w-5 h-5" /></span>
              <span class="text-xs sm:text-sm font-semibold text-gray-800 dark:text-gray-100 text-center leading-tight">{{ q.label }}</span>
            </component>
          </TransitionGroup>
          <button type="button" class="dash-more" :aria-expanded="allShortcuts" @click="allShortcuts = !allShortcuts">
            {{ allShortcuts ? 'Show less' : `Show ${shortcuts.length - 4} more` }}
            <svg class="w-4 h-4 transition-transform duration-300" :class="allShortcuts ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" /></svg>
          </button>
        </section>
      </div>

      <div class="flex flex-col gap-4 min-w-0">
        <!-- Who signed in this week -->
        <section class="dash-box">
          <h2 class="dash-bar">Signed in this week</h2>
          <div class="p-3 space-y-3">
            <div v-for="r in activity" :key="r.label">
              <div class="flex items-baseline justify-between gap-2 text-sm mb-1">
                <span class="font-semibold text-gray-800 dark:text-gray-100">{{ r.label }}</span>
                <span class="text-gray-500 dark:text-gray-400"><b class="text-gray-900 dark:text-white tabular-nums">{{ r.active.toLocaleString() }}</b> of {{ r.total.toLocaleString() }} · {{ r.share }}</span>
              </div>
              <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                <div class="h-full rounded-full bg-indigo-600 dark:bg-indigo-400 transition-all duration-700" :style="{ width: `${r.total ? Math.max(r.active ? 1.5 : 0, (r.active / r.total) * 100) : 0}%` }"></div>
              </div>
            </div>
          </div>
        </section>

        <EnrolmentCard
          :loading="loadingAnalytics"
          :total="analytics.total_enrollments"
          :recent="analytics.recent_enrollments"
          :by-department="analytics.by_department"
          :by-class="analytics.by_class"
          :by-year="analytics.by_academic_year"
          @open="openViewEnrolledModal"
        />
      </div>
    </div>

    <!-- 2. School activity: one period for the insights and the people below -->
    <div id="dash-usage" class="scroll-mt-20 mb-3 flex flex-wrap items-end gap-3">
      <div class="flex-1 min-w-0">
        <h2 class="text-lg font-extrabold text-gray-900 dark:text-white">School activity</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Who signed in, when, where and on what - and what staff did. The period applies to everything below.</p>
      </div>
      <div class="inline-flex rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden bg-white dark:bg-gray-800 shadow-sm" role="radiogroup" aria-label="Period for school activity">
        <button
          v-for="pr in PERIODS"
          :key="pr.days"
          type="button"
          role="radio"
          :aria-checked="activityDays === pr.days"
          class="px-3.5 py-1.5 text-sm font-semibold"
          :class="activityDays === pr.days ? 'bg-indigo-600 text-white' : 'text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700'"
          @click="activityDays = pr.days"
        >{{ pr.label }}</button>
      </div>
    </div>

    <!-- When, where and on what the school signs in -->
    <SignInInsights class="mb-6" :days="activityDays" />

    <!-- 3. Who is active: teachers, HODs and students -->
    <div id="dash-people" class="scroll-mt-20 mb-3">
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-extrabold text-gray-900 dark:text-white">Who is active</h2>
        <!-- what each teacher did, ranked, to print or download as a PDF -->
        <RouterLink to="/admin/teacher-activity-report" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-semibold">
          <AppIcon name="document" class="w-3 h-3" />
          Daily teacher report
        </RouterLink>
      </div>
      <p class="text-xs text-gray-500 dark:text-gray-400">Teachers and HODs with what they did, and the students who signed in.</p>
    </div>
    <StaffActivity class="mb-10" :days="activityDays" />

    <!-- View Enrolled Students Modal -->
    <div v-if="showViewEnrolledModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[9999] p-2 sm:p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-5xl max-h-[95vh] sm:max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-4 sm:px-6 py-4 sm:py-5 flex-shrink-0 rounded-t-2xl">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-lg sm:text-xl font-bold text-gray-900 dark:text-white truncate">View Enrolled Students</h2>
              <p class="text-gray-500 dark:text-gray-400 text-xs sm:text-sm mt-1 hidden sm:block">View students enrolled by department and academic year</p>
            </div>
            <button aria-label="Close" @click="showViewEnrolledModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 transition-colors flex-shrink-0">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Filters -->
        <div class="p-4 sm:p-6 border-b dark:border-gray-700 bg-gray-50 dark:bg-gray-950 space-y-3 flex-shrink-0">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Department</label>
              <select aria-label="Department"
                v-model="viewFilters.department_id"
                @change="onViewFilterChange"
                :disabled="loadingDepartments"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">All Departments</option>
                <option v-if="loadingDepartments" disabled>Loading departments...</option>
                <option v-else-if="departments.length === 0" disabled>No departments available</option>
                <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                  {{ dept.name }}
                </option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Academic Year</label>
              <select aria-label="Academic Year"
                v-model="viewFilters.academic_year_id"
                @change="onViewFilterChange"
                :disabled="loadingAcademicYears"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">All Academic Years</option>
                <option v-if="loadingAcademicYears" disabled>Loading academic years...</option>
                <option v-else-if="academicYears.length === 0" disabled>No academic years available</option>
                <option v-for="year in academicYears" :key="year.id" :value="year.id">
                  {{ year.name }}
                </option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class</label>
              <select aria-label="Class"
                v-model="viewFilters.class_id"
                @change="onViewFilterChange"
                :disabled="loadingClasses"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">All Classes</option>
                <option v-if="loadingClasses" disabled>Loading classes...</option>
                <option v-else-if="classes.length === 0" disabled>No classes available</option>
                <option v-for="cls in sortedClasses" :key="cls.id" :value="cls.id">
                  {{ cls.name }} ({{ cls.level }} - {{ cls.stream_name }})
                </option>
              </select>
            </div>
          </div>

          <!-- Total enrolled in whichever class is selected above -->
          <div v-if="selectedClassBreakdown" class="flex items-center gap-2 pt-1">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-300 border border-green-200 dark:border-green-800">
              Total enrolled in {{ selectedClassBreakdown.class_name }}{{ selectedClassBreakdown.stream_name ? '-' + selectedClassBreakdown.stream_name : '' }}:
              <span class="font-bold">{{ selectedClassBreakdown.count }}</span>
            </span>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <div class="relative flex-1 min-w-[200px]">
              <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10.5A6.5 6.5 0 114 10.5a6.5 6.5 0 0113 0z"></path>
              </svg>
              <input
                v-model="viewSearch"
                @input="onViewSearchInput"
                type="text"
                placeholder="Search by name or admission number..."
                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 bg-white dark:bg-gray-700 dark:text-white"
              >
            </div>
            <span v-if="!loadingEnrolled" class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
              {{ visibleEnrolledStudentsList.length }} of {{ viewTotal }} shown
            </span>
          </div>
        </div>

        <!-- Enrolled Students List -->
        <div class="flex-1 overflow-y-auto">
          <div v-if="loadingEnrolled" class="flex items-center justify-center h-64">
            <div class="text-gray-500 dark:text-gray-400 text-sm">Loading enrolled students...</div>
          </div>
          <div v-else-if="enrolledStudentsList.length === 0" class="flex items-center justify-center h-64 px-6 text-center">
            <div class="text-gray-500 dark:text-gray-400 text-sm">No enrolled students found for these filters</div>
          </div>
          <div v-else-if="visibleEnrolledStudentsList.length === 0" class="flex items-center justify-center h-64 px-6 text-center">
            <div class="text-gray-500 dark:text-gray-400 text-sm">No students match "{{ viewSearch }}"</div>
          </div>
          <template v-else>
            <!-- Desktop table -->
            <div class="hidden sm:block overflow-x-auto">
              <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-950 sticky top-0 z-10">
                  <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Student</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Admission No</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Department</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Class</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Academic Year</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
                  </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                  <tr v-for="student in visibleEnrolledStudentsList" :key="student.enrollment_id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                    <td class="px-4 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                      {{ student.first_name }} {{ student.last_name }}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                      {{ student.admission_number }}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                      {{ student.department_name || 'N/A' }}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                      {{ student.class_name ? `${student.class_name} (${student.level} - ${student.stream_name || 'N/A'})` : 'N/A' }}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                      {{ student.academic_year || 'N/A' }}
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap text-sm font-medium text-right">
                      <button
                        v-if="student.enrollment_id"
                        @click="deenrollSingleStudent(student.enrollment_id)"
                        class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300"
                      >
                        De-enroll
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile cards -->
            <div class="sm:hidden p-3 space-y-2">
              <div
                v-for="student in visibleEnrolledStudentsList"
                :key="student.enrollment_id"
                class="border border-gray-200 dark:border-gray-700 rounded-lg p-3 bg-white dark:bg-gray-800"
              >
                <div class="flex items-start justify-between gap-2">
                  <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ student.first_name }} {{ student.last_name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ student.admission_number }}</p>
                  </div>
                  <button
                    v-if="student.enrollment_id"
                    @click="deenrollSingleStudent(student.enrollment_id)"
                    class="flex-shrink-0 text-xs font-medium text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300 border border-red-200 dark:border-red-900/50 rounded-full px-2.5 py-1"
                  >
                    De-enroll
                  </button>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                  <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400">
                    {{ student.department_name || 'N/A' }}
                  </span>
                  <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                    {{ student.class_name ? `${student.class_name} (${student.stream_name || 'N/A'})` : 'N/A' }}
                  </span>
                  <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                    {{ student.academic_year || 'N/A' }}
                  </span>
                </div>
              </div>
            </div>
          </template>
        </div>

        <!-- Footer -->
        <div class="px-4 sm:px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row items-center justify-between gap-3 flex-shrink-0 rounded-b-2xl">
          <div v-if="viewTotalPages > 1" class="flex items-center gap-2 order-2 sm:order-1">
            <button
              @click="goToViewPage(viewPage - 1)"
              :disabled="viewPage <= 1 || loadingEnrolled"
              class="px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
            >
              Previous
            </button>
            <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
              Page {{ viewPage }} of {{ viewTotalPages }}
            </span>
            <button
              @click="goToViewPage(viewPage + 1)"
              :disabled="viewPage >= viewTotalPages || loadingEnrolled"
              class="px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
            >
              Next
            </button>
          </div>
          <button
            @click="showViewEnrolledModal = false"
            class="btn-secondary w-full sm:w-auto order-1 sm:order-2 !px-6 !py-3"
          >
            Close
          </button>
        </div>
      </div>
    </div>

    <!-- Enroll Students Modal -->
    <div v-if="showEnrollModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[9999] p-2 sm:p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-5xl max-h-[95vh] sm:max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-4 sm:px-6 py-4 sm:py-5 flex-shrink-0 rounded-t-2xl">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-lg sm:text-xl font-bold text-gray-900 dark:text-white truncate">Enroll Students in Departments</h2>
              <p class="text-gray-500 dark:text-gray-400 text-xs sm:text-sm mt-1 hidden md:block">Assign students to their respective departments, or de-enroll students already in one</p>
            </div>
            <button aria-label="Close" @click="showEnrollModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 transition-colors flex-shrink-0">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Form -->
        <form @submit.prevent="enrollStudents" class="flex-1 flex flex-col min-h-0">
          <!-- Form Content -->
          <div class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-5 sm:space-y-6 min-h-0">
            <!-- Department / Academic Year / Class Selection -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <!-- Department Selection -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Department <span class="text-red-500">*</span></label>
              <select aria-label="Department"
                v-model="enrollData.department_id"
                @change="filterStudentsByDepartment"
                :disabled="loadingDepartments"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">Select Department</option>
                <option value="__all__">Enroll in All Compulsory Departments</option>
                <option v-if="loadingDepartments" disabled>Loading departments...</option>
                <option v-else-if="departments.length === 0" disabled>No departments available</option>
                <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                  {{ dept.name }}
                </option>
              </select>
            </div>

            <!-- Academic Year Selection -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Academic Year <span class="text-red-500">*</span></label>
              <select aria-label="Academic Year"
                v-model="enrollData.academic_year_id"
                @change="filterStudentsByDepartment"
                :disabled="loadingAcademicYears"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">Select Academic Year</option>
                <option v-if="loadingAcademicYears" disabled>Loading academic years...</option>
                <option v-else-if="academicYears.length === 0" disabled>No academic years available</option>
                <option v-for="year in academicYears" :key="year.id" :value="year.id">
                  {{ year.name }}
                </option>
              </select>
            </div>

            <!-- Class Selection -->
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class <span class="text-red-500">*</span></label>
              <select aria-label="Class"
                v-model="enrollData.class_id"
                @change="filterStudentsByDepartment"
                :disabled="loadingClasses"
                class="w-full px-3 sm:px-4 py-2.5 sm:py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 bg-white dark:bg-gray-700 dark:text-white disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:cursor-not-allowed text-sm"
              >
                <option value="">Select Class</option>
                <option v-if="loadingClasses" disabled>Loading classes...</option>
                <option v-else-if="classes.length === 0" disabled>No classes available</option>
                <option v-for="cls in sortedClasses" :key="cls.id" :value="cls.id">
                  {{ cls.name }} ({{ cls.level }} - {{ cls.stream_name }})
                </option>
              </select>
            </div>
            </div>
            <p v-if="enrollData.department_id === '__all__'" class="text-xs text-indigo-600 dark:text-indigo-400 -mt-2">
              {{ selectedClassLevel === 'A Level' ? 'A Level: enrolls in GP.' : 'O Level: enrolls in MTC, BIO, CHEM, PHY, HIST, GEOG, and ENG.' }}
              <span v-if="!selectedClassLevel">Select a class below to see which departments apply.</span>
            </p>

            <!-- Enroll / De-enroll - two self-contained panels side by side once there's a
                 de-enroll list to show, stacked on mobile; a single full-width enroll panel
                 otherwise (no department+year picked yet, or nothing enrolled there). -->
            <div class="grid grid-cols-1 gap-4 lg:gap-5" :class="{ 'lg:grid-cols-2': deenrollCandidates.length > 0 }">
              <!-- Enroll panel -->
              <div class="rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col bg-white dark:bg-gray-800/50">
                <div class="px-3.5 py-3 bg-indigo-50 dark:bg-indigo-900/20 border-b border-indigo-100 dark:border-indigo-900/40 flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="w-7 h-7 rounded-lg bg-indigo-600 flex items-center justify-center flex-shrink-0">
                      <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                    </span>
                    <span class="text-sm font-semibold text-indigo-900 dark:text-indigo-200 truncate">Enroll<span class="hidden sm:inline"> Students</span></span>
                    <span v-if="enrollData.student_ids.length > 0" class="flex-shrink-0 text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-600 text-white">{{ enrollData.student_ids.length }}</span>
                  </div>
                  <span v-if="filteredStudents.length > 0" class="flex-shrink-0 text-[11px] text-indigo-700/70 dark:text-indigo-300/70">{{ visibleStudents.length }}/{{ filteredStudents.length }}</span>
                </div>

                <div class="p-3 flex-1 flex flex-col min-h-0">
                  <!-- Search -->
                  <div v-if="filteredStudents.length > 0" class="relative mb-2 flex-shrink-0">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10.5A6.5 6.5 0 114 10.5a6.5 6.5 0 0113 0z"></path>
                    </svg>
                    <input
                      v-model="studentSearch"
                      type="text"
                      placeholder="Search by name or admission number..."
                      class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 bg-white dark:bg-gray-700 dark:text-white"
                    >
                  </div>

                  <div class="border border-gray-200 dark:border-gray-700 rounded-lg max-h-56 sm:max-h-64 overflow-y-auto">
                    <div v-if="loadingStudentsForClass" class="p-4 text-sm text-gray-500 dark:text-gray-400 text-center">
                      Loading students...
                    </div>
                    <div v-else class="p-2 space-y-1">
                      <label v-if="visibleStudents.length > 0" class="flex items-center p-2 hover:bg-gray-50 dark:hover:bg-gray-700 rounded cursor-pointer border-b dark:border-gray-600">
                        <input
                          type="checkbox"
                          @change="toggleSelectAll"
                          :checked="allStudentsSelected"
                          class="w-4 h-4 text-indigo-600 border-gray-300 dark:border-gray-600 rounded focus:ring-indigo-500"
                        >
                        <span class="ml-3 text-sm font-medium text-gray-700 dark:text-gray-300">Select All</span>
                      </label>
                      <label
                        v-for="student in visibleStudents"
                        :key="student.id"
                        class="flex items-center justify-between gap-2 p-2 rounded cursor-pointer"
                        :class="enrolledStudentIds.includes(student.id) ? 'opacity-70' : 'hover:bg-gray-50 dark:hover:bg-gray-700'"
                      >
                        <div class="flex items-center min-w-0">
                          <input
                            type="checkbox"
                            :value="student.id"
                            v-model="enrollData.student_ids"
                            :disabled="enrolledStudentIds.includes(student.id)"
                            class="w-4 h-4 flex-shrink-0 text-indigo-600 border-gray-300 dark:border-gray-600 rounded focus:ring-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed"
                          >
                          <span class="ml-3 text-sm text-gray-700 dark:text-gray-300 truncate" :class="{'text-gray-400 dark:text-gray-500': enrolledStudentIds.includes(student.id)}">{{ student.first_name }} {{ student.last_name }} ({{ student.admission_number }})</span>
                        </div>
                        <span
                          v-if="enrolledStudentIds.includes(student.id)"
                          class="flex-shrink-0 text-xs font-medium px-2 py-0.5 rounded-full whitespace-nowrap"
                          :class="isEnrolledInSelectedClass(student.id)
                            ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400'
                            : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400'"
                        >
                          {{ enrollmentBadgeText(student.id) }}
                        </span>
                      </label>
                      <p v-if="!loadingStudentsForClass && filteredStudents.length > 0 && visibleStudents.length === 0" class="text-sm text-gray-500 dark:text-gray-400 text-center py-3">
                        No students match "{{ studentSearch }}"
                      </p>
                    </div>
                  </div>
                  <p v-if="!loadingStudentsForClass && filteredStudents.length === 0" class="text-sm text-gray-500 dark:text-gray-400 mt-2">
                    {{ enrollData.class_id ? 'No students available for this class' : 'Pick a department, academic year, and class above to get started' }}
                  </p>
                </div>
              </div>

              <!-- De-enroll panel -->
              <div v-if="deenrollCandidates.length > 0" class="rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col bg-white dark:bg-gray-800/50">
                <div class="px-3.5 py-3 bg-red-50 dark:bg-red-900/20 border-b border-red-100 dark:border-red-900/40 flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="w-7 h-7 rounded-lg bg-red-600 flex items-center justify-center flex-shrink-0">
                      <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 12H6"></path></svg>
                    </span>
                    <span class="text-sm font-semibold text-red-900 dark:text-red-200 truncate">De-enroll<span class="hidden sm:inline"> Students</span></span>
                    <span v-if="deenrollData.student_ids.length > 0" class="flex-shrink-0 text-xs font-semibold px-2 py-0.5 rounded-full bg-red-600 text-white">{{ deenrollData.student_ids.length }}</span>
                  </div>
                  <span class="flex-shrink-0 text-[11px] text-red-700/70 dark:text-red-300/70">{{ visibleEnrolledStudents.length }}/{{ deenrollCandidates.length }}</span>
                </div>

                <div class="p-3 flex-1 flex flex-col min-h-0">
                  <!-- Search -->
                  <div class="relative mb-2 flex-shrink-0">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10.5A6.5 6.5 0 114 10.5a6.5 6.5 0 0113 0z"></path>
                    </svg>
                    <input
                      v-model="deenrollSearch"
                      type="text"
                      placeholder="Search by name or admission number..."
                      class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-red-500 bg-white dark:bg-gray-700 dark:text-white"
                    >
                  </div>

                  <div class="border border-gray-200 dark:border-gray-700 rounded-lg max-h-56 sm:max-h-64 overflow-y-auto">
                    <div class="p-2 space-y-1">
                      <label v-if="visibleEnrolledStudents.length > 0" class="flex items-center p-2 hover:bg-gray-50 dark:hover:bg-gray-700 rounded cursor-pointer border-b dark:border-gray-600">
                        <input
                          type="checkbox"
                          @change="toggleSelectAllDeenroll"
                          :checked="allEnrolledSelected"
                          class="w-4 h-4 text-red-600 border-gray-300 dark:border-gray-600 rounded focus:ring-red-500"
                        >
                        <span class="ml-3 text-sm font-medium text-gray-700 dark:text-gray-300">Select All</span>
                      </label>
                      <label v-for="student in visibleEnrolledStudents" :key="student.id" class="flex items-center justify-between gap-2 p-2 hover:bg-red-50 dark:hover:bg-red-900/20 rounded cursor-pointer">
                        <div class="flex items-center min-w-0">
                          <input
                            type="checkbox"
                            :value="student.id"
                            v-model="deenrollData.student_ids"
                            class="w-4 h-4 flex-shrink-0 text-red-600 border-gray-300 dark:border-gray-600 rounded focus:ring-red-500"
                          >
                          <span class="ml-3 text-sm text-gray-700 dark:text-gray-300 truncate">{{ student.first_name }} {{ student.last_name }} ({{ student.admission_number }})</span>
                        </div>
                        <span class="flex-shrink-0 text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                          {{ [student.class_name, student.stream_name].filter(Boolean).join(' - ') || student.academic_year }}
                        </span>
                      </label>
                      <p v-if="visibleEnrolledStudents.length === 0" class="text-sm text-gray-500 dark:text-gray-400 text-center py-3">
                        No students match "{{ deenrollSearch }}"
                      </p>
                    </div>
                  </div>

                  <button
                    type="button"
                    @click="deenrollStudents"
                    :disabled="deenrollData.student_ids.length === 0"
                    class="btn-danger mt-2 w-full !px-4 !py-2 text-sm disabled:!bg-gray-300 dark:disabled:!bg-gray-700"
                  >
                    De-enroll Selected ({{ deenrollData.student_ids.length }})
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Footer -->
          <div class="px-4 sm:px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end gap-3 flex-shrink-0 rounded-b-2xl">
            <button
              type="button"
              @click="showEnrollModal = false"
              class="btn-secondary w-full sm:w-auto !px-6 !py-3"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="enrollData.student_ids.length === 0"
              class="btn-primary w-full sm:w-auto !px-6 !py-3"
            >
              Enroll Students{{ enrollData.student_ids.length > 0 ? ` (${enrollData.student_ids.length})` : '' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, computed, watch } from 'vue'
import { useLiveRefresh } from '@/composables/useLiveRefresh'
import apiService from '@/services/api'
import StaffActivity from '@/components/admin/StaffActivity.vue'
import SignInInsights from '@/components/admin/SignInInsights.vue'
import { PERIODS } from '@/components/admin/signInParts'
import { useAuthStore } from '@/stores/auth'
import AppIcon from '@/components/common/AppIcon.vue'
import NoticesTicker from '@/components/dashboard/NoticesTicker.vue'
import SkyHeader from '@/components/dashboard/SkyHeader.vue'
import { useDayPeriod } from '@/composables/useDayPeriod'
import EnrolmentCard from '@/components/admin/EnrolmentCard.vue'
import SetupChecklist, { type SetupFigures } from '@/components/admin/SetupChecklist.vue'
import EndOfTermCard from '@/components/admin/EndOfTermCard.vue'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

const toast = useToastStore()
const confirmDialog = useConfirmStore()

interface Department {
  id: number
  name: string
}

interface AcademicYear {
  id: number
  name: string
}

interface Class {
  id: number
  name: string
  level: string
  academic_year_id: number
  stream_name: string
}

interface Student {
  id: number
  enrollment_id?: number
  student_id?: number
  first_name: string
  last_name: string
  admission_number: string
  department_id?: number
  department_name?: string
  academic_year?: string
  enrolled_at?: string
  class_id?: number
  class_name?: string
  level?: string
  stream_name?: string
}

const showEnrollModal = ref(false)
const showViewEnrolledModal = ref(false)
const loadingDepartments = ref(false)
const loadingAcademicYears = ref(false)
const loadingClasses = ref(false)
const loadingEnrolled = ref(false)
const loadingStudentsForClass = ref(false)
const authStore = useAuthStore()

// --- the parts of the dashboard, and the period the activity sections show (remembered on this device) ---
const SECTIONS = [
  { id: 'dash-glance', label: 'At a glance' },
  { id: 'dash-usage', label: 'How Tusome is used' },
  { id: 'dash-people', label: 'Who is active' },
]
const goTo = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
const ACTIVITY_DAYS_KEY = 'admin.dashboard.activityDays'
const activityDays = ref((() => {
  try { const v = Number(localStorage.getItem(ACTIVITY_DAYS_KEY)); return PERIODS.some(p => p.days === v) ? v : 7 } catch { return 7 }
})())
watch(activityDays, v => { try { localStorage.setItem(ACTIVITY_DAYS_KEY, String(v)) } catch { /* private mode */ } })

// the greeting and the banner's sky follow the time of day together
const { period: dayPeriod, narrow: narrowSky, greeting } = useDayPeriod()

const loadingAnalytics = ref(false)
const departments = ref<Department[]>([])
// Curriculum mastery panel filter (0 = every department)
const academicYears = ref<AcademicYear[]>([])
const classes = ref<Class[]>([])
// Ordered S.1..S.6 (numeric, so "S.10" would still sort after "S.2"), then alphabetically by
// stream within each class - e.g. S.1 A, S.1 B, ... S.1 W, S.2 A, ...
const sortedClasses = computed(() => {
  return [...classes.value].sort((a, b) => {
    const numA = parseInt(a.name.replace(/\D/g, ''), 10) || 0
    const numB = parseInt(b.name.replace(/\D/g, ''), 10) || 0
    if (numA !== numB) return numA - numB
    return (a.stream_name || '').localeCompare(b.stream_name || '')
  })
})
const students = ref<Student[]>([])
const filteredStudents = ref<Student[]>([])
const enrolledStudents = ref<Student[]>([])
const enrolledStudentsList = ref<Student[]>([])
const enrolledStudentIds = ref<number[]>([])
// Keyed by student_id, holds the class/stream that student is currently enrolled under for the
// selected department + academic year - lets the modal tell "already in this exact stream" apart
// from "enrolled in the department, but under a different stream" (a real case after promotions).
const enrolledStudentDetails = ref<Record<number, { class_id: number | null; class_name: string | null; stream_name: string | null }>>({})
const studentSearch = ref('')
const deenrollSearch = ref('')

// Analytics data
const analytics = ref({
  total_enrollments: 0,
  recent_enrollments: 0,
  by_department: [] as any[],
  by_academic_year: [] as any[],
  by_class: [] as any[]
})

const enrollData = ref({
  department_id: '' as string | number,
  academic_year_id: '',
  class_id: '',
  student_ids: [] as number[]
})

const selectedClassLevel = computed(() => {
  const cls = classes.value.find(c => c.id === Number(enrollData.value.class_id))
  return cls?.level || ''
})

const deenrollData = ref({
  student_ids: [] as number[]
})

const viewFilters = ref({
  department_id: '',
  academic_year_id: '',
  class_id: ''
})
const viewSearch = ref('')
const viewPage = ref(1)
const viewLimit = 50
const viewTotal = ref(0)
const viewTotalPages = ref(1)
let viewSearchDebounce: ReturnType<typeof setTimeout> | null = null

// Per-class enrollment totals (respecting the department/academic-year filters), used only to
// show "Total enrolled in <class>: N" once a specific class is picked in the dropdown above.
interface ClassBreakdownRow {
  class_id: number
  class_name: string
  level: string
  stream_name: string
  count: number
}

const classBreakdown = ref<ClassBreakdownRow[]>([])

const selectedClassBreakdown = computed(() => {
  if (!viewFilters.value.class_id) return null
  return classBreakdown.value.find(cb => String(cb.class_id) === String(viewFilters.value.class_id)) || null
})

// Filtering and pagination now happen server-side (see fetchEnrolledStudents) - this just
// passes through the current page's rows so the template doesn't need to change.
const visibleEnrolledStudentsList = computed(() => enrolledStudentsList.value)

const fetchDepartments = async () => {
  loadingDepartments.value = true
  try {
    const response = await apiService.get('/admin/departments')
    if (response.data?.success && response.data?.data) {
      departments.value = response.data.data
    }
  } catch (error) {
    console.error('Failed to fetch departments:', error)
  } finally {
    loadingDepartments.value = false
  }
}

const fetchAcademicYears = async () => {
  loadingAcademicYears.value = true
  try {
    const response = await apiService.get('/admin/academic-years')
    if (response.data?.success && response.data?.data) {
      academicYears.value = response.data.data
    }
  } catch (error) {
    console.error('Failed to fetch academic years:', error)
  } finally {
    loadingAcademicYears.value = false
  }
}

const fetchClasses = async () => {
  loadingClasses.value = true
  try {
    const response = await apiService.get('/admin/classes')
    if (response.data?.success && response.data?.data) {
      classes.value = response.data.data
    }
  } catch (error) {
    console.error('Failed to fetch classes:', error)
  } finally {
    loadingClasses.value = false
  }
}

// silent: the live refresh (no loading state; the counters just move to the new numbers)
const fetchAnalytics = async (silent = false) => {
  if (!silent) loadingAnalytics.value = true
  try {
    const response = await apiService.get('/admin/students/analytics')
    if (response.data?.success && response.data?.data) {
      analytics.value = response.data.data
    }
  } catch (error) {
    if (!silent) console.error('Failed to fetch analytics:', error)
  } finally {
    if (!silent) loadingAnalytics.value = false
  }
}

useLiveRefresh(() => fetchAnalytics(true))

// Loads only the students who actually belong to the given class - the enroll modal must never
// show/allow-selecting students from other classes. limit=500 comfortably covers the largest
// class (S.5 A currently has 175 students).
const fetchStudentsForClass = async (classId: number) => {
  try {
    const response = await apiService.get('/admin/students', { params: { class_id: classId, limit: 500 } })
    if (response.data?.success && response.data?.data?.students) {
      students.value = response.data.data.students
    } else {
      students.value = []
    }
  } catch (error) {
    console.error('Failed to fetch students for class:', error)
    students.value = []
  }
}

const filterStudentsByDepartment = async () => {
  // A fresh department/class/year selection means a different de-enroll list is coming -
  // stale selections or search text from the previous one shouldn't carry over.
  deenrollSearch.value = ''
  deenrollData.value.student_ids = []

  if (!enrollData.value.class_id) {
    students.value = []
    filteredStudents.value = []
    enrolledStudentIds.value = []
    enrolledStudentDetails.value = {}
    enrolledStudents.value = []
    return
  }

  loadingStudentsForClass.value = true
  await fetchStudentsForClass(Number(enrollData.value.class_id))
  loadingStudentsForClass.value = false

  if (!enrollData.value.department_id || !enrollData.value.academic_year_id) {
    filteredStudents.value = students.value
    enrolledStudentIds.value = []
    enrolledStudentDetails.value = {}
    enrolledStudents.value = []
    return
  }

  // "Enroll in All Compulsory Departments" spans several departments at once - there's no
  // single department to check "already enrolled" against, so just show this class's students.
  if (enrollData.value.department_id === '__all__') {
    filteredStudents.value = students.value
    enrolledStudentIds.value = []
    enrolledStudentDetails.value = {}
    enrolledStudents.value = []
    return
  }

  // No learners in the class: nothing to check (and no ids would mean "the whole department")
  if (!students.value.length) {
    filteredStudents.value = []
    enrolledStudentIds.value = []
    enrolledStudentDetails.value = {}
    enrolledStudents.value = []
    return
  }

  // Fetch already enrolled students for this department and academic year, so the same student
  // can't be enrolled twice into the same department (their checkbox gets disabled below).
  try {
    // Deliberately not scoped by class_id here - the backend's duplicate check
    // (student + department + academic_year) ignores class_id too, so this must match it
    // exactly or a student enrolled under a different class_id would wrongly look available.
    // Asked only about the learners this window shows (the chosen class), so the answer is
    // never cut short: a department's whole year runs past any one page (GEOG had 2,300+),
    // and anyone beyond it used to look enrolable, then be refused as "already enrolled".
    const response = await apiService.get('/admin/students/enrolled', {
      params: {
        department_id: enrollData.value.department_id,
        academic_year_id: enrollData.value.academic_year_id,
        student_ids: students.value.map(s => s.id).join(','),
        limit: Math.max(50, students.value.length)
      }
    })

    if (response.data?.success && response.data?.data) {
      const rows = response.data.data.students || []
      enrolledStudentIds.value = rows.map((s: any) => s.student_id)

      const details: Record<number, { class_id: number | null; class_name: string | null; stream_name: string | null }> = {}
      for (const s of rows) {
        details[s.student_id] = { class_id: s.class_id ?? null, class_name: s.class_name ?? null, stream_name: s.stream_name ?? null }
      }
      enrolledStudentDetails.value = details

      // Show this class's students, but track which are already enrolled in this department
      filteredStudents.value = students.value

      // The raw row's primary key is student_id, not id - the de-enroll checkboxes/select-all
      // below key off student.id, so without this every row's id was undefined and "De-enroll
      // Selected" silently posted a list of nulls that matched nothing server-side.
      enrolledStudents.value = rows.map((s: any) => ({ ...s, id: s.student_id }))
    }
  } catch (error) {
    console.error('Failed to fetch enrolled students:', error)
    filteredStudents.value = students.value
    enrolledStudentIds.value = []
    enrolledStudentDetails.value = {}
  }
}

// True only when the enrolled record's own class_id matches the class currently selected in the
// modal - distinguishes "already in this exact stream" from "enrolled under a different stream".
const isEnrolledInSelectedClass = (studentId: number): boolean => {
  const detail = enrolledStudentDetails.value[studentId]
  if (!detail) return false
  return detail.class_id === Number(enrollData.value.class_id)
}

const enrollmentBadgeText = (studentId: number): string => {
  const detail = enrolledStudentDetails.value[studentId]
  if (!detail) return 'Enrolled'
  if (isEnrolledInSelectedClass(studentId)) return 'Enrolled'
  const label = [detail.class_name, detail.stream_name].filter(Boolean).join(' - ')
  return label ? `Enrolled in ${label}` : 'Enrolled elsewhere'
}

const visibleStudents = computed(() => {
  const q = studentSearch.value.trim().toLowerCase()
  if (!q) return filteredStudents.value
  return filteredStudents.value.filter(s =>
    `${s.first_name} ${s.last_name}`.toLowerCase().includes(q) ||
    s.admission_number.toLowerCase().includes(q)
  )
})

// Students that can actually be enrolled right now - excludes anyone already enrolled in the
// selected department for this academic year, so "Select All" and the count never include them.
// Scoped to the current search text too, so "Select All" only selects what's visible.
const selectableStudents = computed(() => {
  return visibleStudents.value.filter(s => !enrolledStudentIds.value.includes(s.id))
})

const allStudentsSelected = computed(() => {
  return selectableStudents.value.length > 0 &&
         enrollData.value.student_ids.length === selectableStudents.value.length
})

const toggleSelectAll = (event: Event) => {
  const target = event.target as HTMLInputElement
  if (target.checked) {
    enrollData.value.student_ids = selectableStudents.value.map(s => s.id)
  } else {
    enrollData.value.student_ids = []
  }
}

// enrolledStudents is fetched department+year-wide, deliberately not scoped by class_id (see
// filterStudentsByDepartment) so the enroll panel's "already enrolled" badges catch a student
// enrolled under any stream. The de-enroll panel needs the opposite - only the students actually
// in the class currently selected above, or picking a big department would dump its entire roster
// (hundreds of students across every stream) into "De-enroll Students" instead of just this class.
const deenrollCandidates = computed(() => {
  const classId = Number(enrollData.value.class_id)
  return enrolledStudents.value.filter(s => s.class_id === classId)
})

// Scoped to the current de-enroll search text, matching how selectableStudents/allStudentsSelected
// work for the enroll list above - "Select All" only ever selects what's actually visible.
const visibleEnrolledStudents = computed(() => {
  const q = deenrollSearch.value.trim().toLowerCase()
  if (!q) return deenrollCandidates.value
  return deenrollCandidates.value.filter(s =>
    `${s.first_name} ${s.last_name}`.toLowerCase().includes(q) ||
    s.admission_number.toLowerCase().includes(q)
  )
})

const allEnrolledSelected = computed(() => {
  return visibleEnrolledStudents.value.length > 0 &&
         visibleEnrolledStudents.value.every(s => deenrollData.value.student_ids.includes(s.id))
})

const toggleSelectAllDeenroll = (event: Event) => {
  const target = event.target as HTMLInputElement
  const visibleIds = visibleEnrolledStudents.value.map(s => s.id)
  if (target.checked) {
    deenrollData.value.student_ids = Array.from(new Set([...deenrollData.value.student_ids, ...visibleIds]))
  } else {
    deenrollData.value.student_ids = deenrollData.value.student_ids.filter(id => !visibleIds.includes(id))
  }
}

const openEnrollModal = async () => {
  // Reset so a class must be explicitly (re-)selected each time - never carries over the
  // previous session's students or selections.
  enrollData.value = { department_id: '', academic_year_id: '', class_id: '', student_ids: [] }
  students.value = []
  filteredStudents.value = []
  enrolledStudentIds.value = []
  enrolledStudentDetails.value = {}
  enrolledStudents.value = []
  studentSearch.value = ''
  deenrollSearch.value = ''
  deenrollData.value.student_ids = []

  await fetchDepartments()
  await fetchAcademicYears()
  await fetchClasses()
  showEnrollModal.value = true
}

const openViewEnrolledModal = async () => {
  viewFilters.value = { department_id: '', academic_year_id: '', class_id: '' }
  viewSearch.value = ''
  viewPage.value = 1
  await fetchDepartments()
  await fetchAcademicYears()
  await fetchClasses()
  await Promise.all([fetchEnrolledStudents(), fetchClassBreakdown()])
  showViewEnrolledModal.value = true
}

const fetchClassBreakdown = async () => {
  try {
    const params: any = {}
    if (viewFilters.value.department_id) {
      params.department_id = viewFilters.value.department_id
    }
    if (viewFilters.value.academic_year_id) {
      params.academic_year_id = viewFilters.value.academic_year_id
    }

    const response = await apiService.get('/admin/students/enrolled-by-class', { params })
    if (response.data?.success && response.data?.data) {
      classBreakdown.value = response.data.data.by_class || []
    }
  } catch (error) {
    console.error('Failed to fetch class breakdown:', error)
  }
}

// Filter dropdowns (@change) go through this so changing a filter always jumps back to page 1
// - otherwise "page 3" of an old filter could silently become an out-of-range page of the new one.
// Department/year also affect the class breakdown totals, so refresh those here too.
const onViewFilterChange = () => {
  viewPage.value = 1
  fetchEnrolledStudents()
  fetchClassBreakdown()
}

// Debounced so every keystroke doesn't fire a request - search is server-side (see
// fetchEnrolledStudents) since the full result set is no longer loaded into the browser at once.
const onViewSearchInput = () => {
  if (viewSearchDebounce) clearTimeout(viewSearchDebounce)
  viewSearchDebounce = setTimeout(() => {
    viewPage.value = 1
    fetchEnrolledStudents()
  }, 350)
}

const goToViewPage = (page: number) => {
  if (page < 1 || page > viewTotalPages.value || page === viewPage.value) return
  viewPage.value = page
  fetchEnrolledStudents()
}

const fetchEnrolledStudents = async () => {
  loadingEnrolled.value = true
  try {
    const params: any = { page: viewPage.value, limit: viewLimit }
    if (viewFilters.value.department_id) {
      params.department_id = viewFilters.value.department_id
    }
    if (viewFilters.value.academic_year_id) {
      params.academic_year_id = viewFilters.value.academic_year_id
    }
    if (viewFilters.value.class_id) {
      params.class_id = viewFilters.value.class_id
    }
    if (viewSearch.value.trim()) {
      params.search = viewSearch.value.trim()
    }

    const response = await apiService.get('/admin/students/enrolled', { params })

    if (response.data?.success && response.data?.data) {
      enrolledStudentsList.value = response.data.data.students || []
      const pagination = response.data.data.pagination
      if (pagination) {
        viewTotal.value = pagination.total
        viewTotalPages.value = pagination.pages
      }

      // The page we were on can end up past the end (e.g. after de-enrolling the last
      // student on it) - step back one page rather than showing an empty page that isn't
      // actually the last one.
      if (enrolledStudentsList.value.length === 0 && viewPage.value > 1) {
        viewPage.value -= 1
        await fetchEnrolledStudents()
        return
      }
    }
  } catch (error) {
    console.error('Failed to fetch enrolled students:', error)
  } finally {
    loadingEnrolled.value = false
  }
}

const deenrollSingleStudent = async (enrollmentId: number) => {
  if (!await confirmDialog.open({ title: 'De-enroll student', message: 'Are you sure you want to de-enroll this student from this department?', confirmLabel: 'De-enroll', danger: true })) return

  try {
    const response = await apiService.post('/admin/students/deenroll-single', { enrollment_id: enrollmentId })
    if (response.data.success) {
      await fetchEnrolledStudents()
      toast.success('Student de-enrolled successfully')
    } else {
      toast.error('Failed to de-enroll student: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to de-enroll student:', error)
    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.message) {
      errorMessage = error.message
    }
    toast.error('Failed to de-enroll student: ' + errorMessage)
  }
}

const enrollStudents = async () => {
  try {
    
    // Validate before sending
    if (!enrollData.value.department_id) {
      toast.warning('Please select a department')
      return
    }
    if (!enrollData.value.academic_year_id) {
      toast.warning('Please select an academic year')
      return
    }
    if (!enrollData.value.class_id) {
      toast.warning('Please select a class')
      return
    }
    if (!enrollData.value.student_ids || enrollData.value.student_ids.length === 0) {
      toast.warning('Please select at least one student')
      return
    }
    
    const isAllDepartments = enrollData.value.department_id === '__all__'
    const endpoint = isAllDepartments ? '/admin/students/enroll-all-departments' : '/admin/students/enroll'
    const payload = isAllDepartments
      ? {
          academic_year_id: enrollData.value.academic_year_id,
          class_id: enrollData.value.class_id,
          student_ids: enrollData.value.student_ids
        }
      : enrollData.value

    const response = await apiService.post(endpoint, payload)
    if (response.data.success) {
      enrollData.value.student_ids = []
      await filterStudentsByDepartment()
      toast.success(response.data.message || 'Students enrolled successfully')
    } else {
      toast.error('Failed to enroll students: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to enroll students:', error)
    console.error('Error response:', error.response?.data)
    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.response?.data?.errors) {
      errorMessage = JSON.stringify(error.response.data.errors)
    } else if (error.message) {
      errorMessage = error.message
    }
    toast.error('Failed to enroll students: ' + errorMessage)
  }
}

const deenrollStudents = async () => {
  if (deenrollData.value.student_ids.length === 0) return
  
  try {
    // Scoped to the department+year currently shown in the de-enroll list below - without this
    // the backend would close every department's enrollment for these students, not just this one.
    const response = await apiService.post('/admin/students/deenroll', {
      student_ids: deenrollData.value.student_ids,
      department_id: enrollData.value.department_id,
      academic_year_id: enrollData.value.academic_year_id
    })
    if (response.data.success) {
      deenrollData.value.student_ids = []
      await filterStudentsByDepartment()
      toast.success(response.data.message || 'Students de-enrolled successfully')
    } else {
      toast.error('Failed to de-enroll students: ' + (response.data.message || 'Unknown error'))
    }
  } catch (error: any) {
    console.error('Failed to de-enroll students:', error)
    let errorMessage = 'Unknown error'
    if (error.response?.data?.message) {
      errorMessage = error.response.data.message
    } else if (error.message) {
      errorMessage = error.message
    }
    toast.error('Failed to de-enroll students: ' + errorMessage)
  }
}

onMounted(() => {
  fetchAnalytics()
  fetchDepartments()
})

// ---- Headline figures and the current term (they come with the setup checklist) ----
const figures = ref<SetupFigures | null>(null)
const currentTerm = ref<string | null>(null)
const onFigures = (f: SetupFigures, term: string | null) => { figures.value = f; currentTerm.value = term }
// A share as a whole percent, never showing a real handful of people as 0%
const share = (n: number, of: number) => { const p = (n / of) * 100; return n > 0 && p < 1 ? 'under 1%' : `${Math.round(p)}%` }
const setup = ref<{ done: number; total: number } | null>(null)
const allShortcuts = ref(false)
const shortcuts: { label: string; icon: string; to?: string; onClick?: () => void }[] = [
  { label: 'Enrol students', icon: 'users', onClick: () => openEnrollModal() },
  { label: 'Enrolled', icon: 'clipboard', onClick: () => openViewEnrolledModal() },
  { to: '/admin/teacher-activity-report', label: 'Teacher report', icon: 'document' },
  { to: '/admin/supervision', label: 'Supervision', icon: 'target' },
  { to: '/admin/notices', label: 'Post a notice', icon: 'speaker' },
  { to: '/admin/teachers', label: 'Teachers', icon: 'teacher' },
  { to: '/admin/bulk-enrol', label: 'Bulk enrolment', icon: 'upload' },
  { to: '/admin/reports', label: 'Reports', icon: 'chart' },
  { to: '/admin/settings', label: 'Settings', icon: 'wrench' }
]
const firstName = computed(() => {
  const n = String(authStore.userName || '').split(' ')[0] || ''
  return n ? n.charAt(0).toUpperCase() + n.slice(1) : 'there'
})
const activity = computed(() => {
  const f = figures.value
  return [
    { label: 'Learners', active: f?.students_active_week ?? 0, total: f?.students ?? 0, share: f && f.students ? share(f.students_active_week, f.students) : '…', bar: '' },
    { label: 'Teachers', active: f?.teachers_active_week ?? 0, total: f?.teachers ?? 0, share: f && f.teachers ? share(f.teachers_active_week, f.teachers) : '…', bar: '' }
  ]
})
const todayLabel = new Date().toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })
</script>

