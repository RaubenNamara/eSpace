<template>
  <div class="ab-glass min-h-screen bg-gray-50 dark:bg-gray-950">
    <!-- Toast Notification -->
    <transition name="toast">
      <div
        v-if="toast"
        class="fixed top-6 right-6 z-50 bg-white dark:bg-gray-800 rounded-xl shadow-2xl border p-4 flex items-center gap-4 min-w-[320px] max-w-md"
        :class="toast.type === 'success' ? 'border-green-200 dark:border-green-800' : 'border-red-200 dark:border-red-800'"
      >
        <div
          class="flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center"
          :class="toast.type === 'success' ? 'bg-green-100 dark:bg-green-900/30' : 'bg-red-100 dark:bg-red-900/30'"
        >
          <svg v-if="toast.type === 'success'" class="w-6 h-6 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
          </svg>
          <svg v-else class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"></path>
          </svg>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-semibold text-gray-900 dark:text-white">{{ toast.type === 'success' ? 'Success' : 'Please check' }}</p>
          <p class="text-sm text-gray-600 dark:text-gray-400">{{ toast.message }}</p>
        </div>
        <button
          @click="toast = null"
          class="flex-shrink-0 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors"
        >
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
          </svg>
        </button>
      </div>
    </transition>

    <!-- Header (preview only: when building, the heading sits in the snapshot row below) -->
    <div v-if="isPreview" class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
      <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16 py-3 sm:py-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
          <div class="flex items-center space-x-4 min-w-0">
            <button
              @click="router.push('/teacher/assignments')"
              class="p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors flex-shrink-0"
            >
              <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
              </svg>
            </button>
            <div class="min-w-0">
              <h1 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white truncate">Preview Assignment</h1>
              <p class="text-sm text-gray-600 dark:text-gray-400 truncate">View assignment details and questions</p>
            </div>
          </div>
          <div class="flex items-center flex-wrap gap-2 sm:gap-3">
            <button
              @click="router.push(`/teacher/assignments/${route.params.id}/edit`)"
              class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors flex items-center space-x-2"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
              </svg>
              <span>Edit Assignment</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Work kept on this device that never reached the server: offer it back -->
    <div v-if="backupOffer && !isPreview" class="w-full max-w-[1800px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-12 pt-4">
      <div class="rounded-xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-3.5 flex flex-col sm:flex-row sm:items-center gap-3">
        <p class="flex-1 text-sm text-amber-900 dark:text-amber-100">
          <b>Unsaved work found.</b> {{ backupOffer.questions }} question{{ backupOffer.questions === 1 ? '' : 's' }} and the settings from {{ backupOffer.when }} did not reach the server - the page was closed, or the internet went off.
        </p>
        <div class="flex gap-2 flex-shrink-0">
          <button type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-amber-900 dark:text-amber-100 hover:bg-amber-100 dark:hover:bg-amber-900/40" @click="discardBackup">Discard</button>
          <button type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" @click="restoreBackup">Restore it</button>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="w-full max-w-[1800px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-12 py-4 sm:py-6">
      <!-- Assessment snapshot: what has been set so far and what is left before publishing, across
           the top of the form and pinned there on a wide screen while the teacher scrolls -->
      <section class="ab-glass-strip lg:sticky lg:top-2 z-20 mb-4 sm:mb-6 overflow-hidden">
        <div class="flex flex-col xl:flex-row xl:items-stretch">
          <div v-if="!isPreview" class="flex items-start gap-2 px-3 py-3 xl:w-60 2xl:w-80 flex-shrink-0 border-b xl:border-b-0 xl:border-r border-white/70 dark:border-white/10">
            <button type="button" aria-label="Back to assessments" class="p-1.5 -ml-0.5 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors flex-shrink-0" @click="router.push('/teacher/assignments')">
              <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
              </svg>
            </button>
            <div class="min-w-0">
              <h1 class="text-lg font-bold leading-snug text-gray-900 dark:text-white truncate">{{ isEdit ? 'Edit Assignment' : 'Create Assignment' }}</h1>
              <p v-if="form.title" class="text-xs text-indigo-600 dark:text-indigo-400 truncate" :title="form.title">Title (auto): {{ form.title }}</p>
              <p v-else class="text-[11px] leading-snug text-gray-500 dark:text-gray-400">Choose a Topic (LOA) or Topic(s) (AOI/EOC) below.</p>
              <p v-if="saveState" class="text-xs mt-0.5 flex items-center gap-1.5" :class="saveState.tone">
                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" :class="saveState.dot"></span>{{ saveState.text }}
              </p>
            </div>
          </div>
          <div class="flex-1 min-w-0 flex flex-col lg:flex-row lg:items-stretch">
          <dl class="flex-1 min-w-0 grid grid-cols-2 sm:grid-cols-3 lg:grid-flow-col lg:auto-cols-fr gap-1.5 p-2.5 items-stretch">
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Category</dt>
              <dd class="mt-0.5">
                <span v-if="form.assessment_category" class="inline-block px-2 py-0.5 rounded-md text-xs font-bold"
                  :class="{
                    'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300': form.assessment_category === 'LOA',
                    'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300': form.assessment_category === 'AOI',
                    'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300': form.assessment_category === 'EOC'
                  }"
                  :title="ASSESSMENT_CATEGORY_LABELS[form.assessment_category]"
                >{{ form.assessment_category }}</span>
                <span v-else class="text-sm font-semibold text-gray-400">Not set</span>
              </dd>
            </div>
            <div v-if="form.assessment_category === 'EOC' && selectedConstructName" class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Construct</dt>
              <dd class="mt-0.5 text-sm font-bold text-gray-900 dark:text-white truncate" :title="selectedConstructName">{{ selectedConstructName }}</dd>
            </div>
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Subject</dt>
              <dd class="mt-0.5 text-sm font-bold text-gray-900 dark:text-white truncate" :title="selectedSubjectName || ''">{{ selectedSubjectName || 'Not set' }}</dd>
            </div>
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Class</dt>
              <dd class="mt-0.5 text-sm font-bold text-gray-900 dark:text-white truncate" :title="classDropdownLabel">{{ selectedClassIds.length ? classDropdownLabel : 'Not set' }}</dd>
            </div>
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Deadline</dt>
              <dd class="mt-0.5 text-sm font-bold text-gray-900 dark:text-white truncate">{{ form.due_date ? new Date(form.due_date).toLocaleDateString() : 'None' }}</dd>
            </div>
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Questions</dt>
              <dd class="mt-0.5 text-sm font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ questions.length }}</dd>
            </div>
            <div class="ab-glass-tile min-w-0">
              <dt class="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">Marks</dt>
              <dd class="mt-0.5 text-sm font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ form.total_marks || 0 }}</dd>
            </div>
          </dl>
          <!-- Ready to publish? -->
          <div class="lg:w-52 flex-shrink-0 px-3 py-3 border-t lg:border-t-0 lg:border-l border-white/70 dark:border-white/10 flex flex-col justify-center">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400">To publish</span>
              <span class="text-xs font-bold tabular-nums" :class="publishLeft.length ? 'text-gray-600 dark:text-gray-300' : 'text-emerald-600 dark:text-emerald-400'">{{ publishChecklist.length - publishLeft.length }} of {{ publishChecklist.length }}</span>
            </div>
            <div class="mt-1.5 flex gap-1" aria-hidden="true">
              <span v-for="c in publishChecklist" :key="c.label" class="h-1.5 flex-1 rounded-full transition-colors" :class="c.done ? 'bg-emerald-500' : 'bg-gray-200 dark:bg-gray-700'" :title="c.label"></span>
            </div>
            <p class="mt-1.5 text-xs font-medium truncate" :class="publishLeft.length ? 'text-gray-700 dark:text-gray-200' : 'text-emerald-700 dark:text-emerald-300'">{{ publishLeft.length ? `Next: ${publishLeft[0].label}` : 'Ready to publish' }}</p>
          </div>
          </div>
        </div>
      </section>

      <div class="space-y-4 sm:space-y-6 min-w-0">

        <!-- Assessment Details (hidden in preview mode) -->
        <div v-if="!isPreview" class="space-y-4 sm:space-y-6">

          <!-- Target Audience -->
          <div class="ab-glass-card">
            <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-gray-200 dark:border-gray-700">
              <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                <span class="w-8 h-8 mr-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center flex-shrink-0">
                  <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
                  </svg>
                </span>
                1. Who it's for
              </h2>
            </div>
            <div class="p-4 sm:p-6 space-y-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Academic Year</label>
                <select
                  v-model="form.academic_year"
                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                  :disabled="loadingAcademicYears"
                >
                  <option value="">Select academic year</option>
                  <option v-for="year in academicYears" :key="year.academic_year" :value="year.academic_year">
                    {{ year.academic_year }}
                  </option>
                </select>
              </div>

              <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Subject (Department) *</label>
                <select
                  v-model="form.subject_id"
                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                  :disabled="loadingSubjects"
                >
                  <option value="">Select subject</option>
                  <option v-for="subject in subjects" :key="subject.id" :value="subject.id">
                    {{ subjectLabel(subject) }}
                  </option>
                </select>
              </div>

              <div ref="classDropdownRef" class="relative">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Class-Stream(s) *</label>
                <div v-if="loadingClasses" class="text-sm text-gray-500 dark:text-gray-400">Loading classes...</div>
                <div v-else-if="classGroups.length === 0" class="text-sm text-gray-500 dark:text-gray-400">No classes found for this subject.</div>
                <template v-else>
                  <button
                    type="button"
                    @click="classDropdownOpen = !classDropdownOpen"
                    class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-left focus:ring-2 focus:ring-indigo-500"
                  >
                    <span class="truncate" :class="selectedClassIds.length ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-gray-500'">
                      {{ classDropdownLabel }}
                    </span>
                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                  </button>

                  <div
                    v-if="classDropdownOpen"
                    class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1"
                  >
                    <div v-for="group in visibleClassGroups" :key="group.name + group.level">
                      <label class="flex items-center gap-2.5 px-3 py-2 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer text-sm font-medium text-gray-800 dark:text-gray-200">
                        <input
                          type="checkbox"
                          :checked="group.streams.every(s => classChecked[s.id])"
                          @change="toggleAllStreamsInGroup(group, ($event.target as HTMLInputElement).checked)"
                          class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                        >
                        {{ group.name }} (All Streams)
                      </label>
                      <label
                        v-for="stream in group.streams"
                        :key="stream.id"
                        class="flex items-center gap-2.5 px-3 py-2 pl-8 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer text-sm text-gray-700 dark:text-gray-300"
                      >
                        <input type="checkbox" v-model="classChecked[stream.id]" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        {{ group.name }} - {{ stream.stream_name || 'N/A' }}
                      </label>
                    </div>
                  </div>
                </template>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                  Checked streams will all see this assignment once published.
                  <template v-if="selectedClassIds.length && visibleClassGroups.length === 1 && classGroups.length > 1">
                    Uncheck all to pick a different class.
                  </template>
                </p>
              </div>
            </div>
          </div>

          <!-- Curriculum Alignment (LOA/AOI/EOC) -->
          <div class="ab-glass-card">
            <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-gray-200 dark:border-gray-700">
              <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                <span class="w-8 h-8 mr-2.5 rounded-lg bg-violet-50 dark:bg-violet-900/30 flex items-center justify-center flex-shrink-0">
                  <svg class="w-4 h-4 text-violet-600 dark:text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                  </svg>
                </span>
                2. What it covers
              </h2>
            </div>
            <div class="p-4 sm:p-6 space-y-4">
              <div v-if="!form.subject_id || !form.classTarget.class_id" class="flex items-start gap-3 text-sm text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3.5">
                <svg class="w-5 h-5 text-gray-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <span>Select a Subject and a specific Class-Stream above to align this assessment with the curriculum Admin has configured (LOA/AOI/EOC).</span>
              </div>
              <template v-else>
                <!-- Academic Year is already chosen once, above in Target Audience - reused here
                     automatically instead of asking again. -->
                <div v-if="curriculumMissingYear && !topicYearPicked" class="flex items-start gap-3 text-sm text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-lg p-3.5">
                  <svg class="w-5 h-5 text-amber-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                  </svg>
                  <span>No curriculum has been configured for Academic Year {{ form.academic_year || '—' }} yet. Pick the year the topic comes from below, or contact the administrator.</span>
                </div>

                <!-- When the assessment counts (its term's marks and report cards) is separate from
                     where its topic comes from, so a teacher can catch up on an earlier class's,
                     term's or year's topic, or work ahead, and the marks still land in this term.
                     Usually both are this term, filled in already, so they fold to one line. -->
                <div v-if="!showTopicSource" class="flex flex-wrap items-center justify-between gap-2 text-sm bg-gray-50 dark:bg-gray-950/40 rounded-lg px-3 py-2.5">
                  <span class="text-gray-600 dark:text-gray-300">{{ topicSourceSummary }}</span>
                  <button type="button" class="text-sm font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" @click="topicSourceOpen = true">Change</button>
                </div>
                <div v-else class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Counts in</label>
                    <select
                      v-model="countsInTermId"
                      class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white text-sm"
                    >
                      <option value="">Select term</option>
                      <option v-for="t in countsInTerms" :key="t.id" :value="t.id">{{ t.name }}, {{ t.academic_year }}{{ Number(t.is_current) ? ' (current)' : '' }}</option>
                    </select>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">The term whose marks and report cards this goes into.</p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Topic from</label>
                    <div class="grid grid-cols-3 gap-2">
                      <select
                        v-model="curriculumSelection.academic_year_id"
                        aria-label="Year the topic comes from"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white text-sm"
                        @change="onTopicYearChange"
                      >
                        <option value="">Year</option>
                        <option v-for="y in curriculumMeta?.academic_years" :key="y.id" :value="y.id">{{ y.name }}</option>
                      </select>
                      <select
                        :value="topicClass"
                        aria-label="Class the topic comes from"
                        :disabled="!curriculumSelection.academic_year_id"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50 text-sm"
                        @change="onTopicClassChange(Number(($event.target as HTMLSelectElement).value))"
                      >
                        <option v-if="!topicClassListed" :value="topicClass">This class</option>
                        <option v-for="c in curriculumMeta?.class_streams" :key="c.id" :value="c.id">{{ c.display_name }}</option>
                      </select>
                      <select
                        v-model="curriculumSelection.term_id"
                        aria-label="Term the topic comes from"
                        :disabled="!curriculumSelection.academic_year_id"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50 text-sm"
                        @change="onCurriculumStepChange('term_id')"
                      >
                        <option value="">Term</option>
                        <option v-for="t in curriculumMeta?.terms" :key="t.id" :value="t.id">{{ t.name }}</option>
                      </select>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Usually this class, year and term. Choose another to catch up on a topic (an S.5 topic in S.6, say) or to work ahead.</p>
                  </div>
                  <div v-if="topicSourceOpen && countsInTermId && curriculumSelection.term_id" class="lg:col-span-2 flex justify-end">
                    <button type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" @click="topicSourceOpen = false">Done</button>
                  </div>
                </div>
                <p v-if="topicSourceNote && showTopicSource" class="flex items-start gap-2 text-sm text-indigo-800 dark:text-indigo-200 bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-100 dark:border-indigo-800 rounded-lg p-3">
                  <svg class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                  <span>{{ topicSourceNote }}</span>
                </p>

                <!-- Assessment Category -->
                <div v-if="curriculumSelection.term_id">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Assessment Category</label>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <button
                      v-for="opt in ASSESSMENT_CATEGORIES"
                      :key="opt.value"
                      type="button"
                      @click="selectAssessmentCategory(opt.value)"
                      class="relative text-left p-3 sm:p-4 rounded-xl border-2 transition-colors"
                      :class="form.assessment_category === opt.value
                        ? CATEGORY_ACTIVE_CLASSES[opt.value]
                        : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'"
                    >
                      <svg v-if="form.assessment_category === opt.value" class="w-4 h-4 absolute top-3 right-3" :class="CATEGORY_TEXT_CLASSES[opt.value]" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"></path>
                      </svg>
                      <span class="w-8 h-8 mb-2 rounded-lg flex items-center justify-center" :class="CATEGORY_ICON_BG[opt.value]">
                        <svg class="w-4 h-4" :class="CATEGORY_TEXT_CLASSES[opt.value]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="CATEGORY_ICON_PATH[opt.value]"></path>
                        </svg>
                      </span>
                      <p class="font-semibold text-gray-900 dark:text-white">
                        <span :class="CATEGORY_TEXT_CLASSES[opt.value]">{{ opt.value }}</span> &ndash; {{ opt.label }}
                      </p>
                      <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ opt.description }}</p>
                    </button>
                  </div>
                </div>

                <!-- LOA scope: Theme/Branch -> Topic -> Competence -> Learning Outcomes -->
                <div v-if="form.assessment_category === 'LOA'" class="space-y-4 pt-4 mt-2 border-t-2 border-indigo-100 dark:border-indigo-900/40">
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                      <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Theme / Branch</label>
                      <select
                        v-model="curriculumSelection.theme_branch"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
                        @change="onCurriculumStepChange('theme_branch')"
                      >
                        <option value="">Select theme/branch</option>
                        <option v-for="theme in curriculumMeta?.themes" :key="theme" :value="theme">{{ theme }}</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Topic</label>
                      <select
                        v-model="curriculumSelection.curriculum_topic_id"
                        :disabled="!curriculumSelection.theme_branch"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50"
                        @change="onLoaTopicChosen"
                      >
                        <option value="">Select topic</option>
                        <option v-for="t in curriculumMeta?.topics" :key="t.id" :value="t.id">{{ t.topic }}</option>
                      </select>
                    </div>
                  </div>

                  <div v-if="loaTopicDetail" class="space-y-3">
                    <div>
                      <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Competence</p>
                      <p class="text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3">{{ loaTopicDetail.competence }}</p>
                    </div>
                    <div>
                      <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-2">Select Learning Outcome(s) to Assess *</p>
                      <div class="space-y-1.5 border border-gray-200 dark:border-gray-700 rounded-lg p-2">
                        <label
                          v-for="(o, i) in loaTopicDetail.learning_outcomes"
                          :key="o.id"
                          class="flex items-start gap-2.5 px-2 py-1.5 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer text-sm text-gray-700 dark:text-gray-300"
                        >
                          <input type="checkbox" v-model="selectedLearningOutcomeIds[o.id]" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                          <span>{{ i + 1 }}. {{ o.learning_outcome }}</span>
                        </label>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- AOI scope: Topic checkboxes -->
                <div v-if="form.assessment_category === 'AOI'" class="pt-4 mt-2 border-t-2 border-violet-100 dark:border-violet-900/40">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Select Topic(s) *</label>
                  <div v-if="!curriculumMeta?.topics?.length" class="text-sm text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3">
                    No curriculum topics have been configured for this Subject/Class-Stream/Term. Contact the administrator.
                  </div>
                  <div v-else class="space-y-1.5 border border-gray-200 dark:border-gray-700 rounded-lg p-2 max-h-56 overflow-y-auto">
                    <label
                      v-for="t in curriculumMeta.topics"
                      :key="t.id"
                      class="flex items-center gap-2.5 px-2 py-1.5 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer text-sm text-gray-700 dark:text-gray-300"
                    >
                      <input
                        type="checkbox"
                        :checked="!!selectedTopicIds[t.id]"
                        @change="toggleAoiTopic(t.id, ($event.target as HTMLInputElement).checked)"
                        class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                      >
                      {{ t.topic }}
                    </label>
                  </div>
                </div>

                <!-- EOC scope: pick one admin-defined Construct (department + Subject + Level scoped) -->
                <div v-if="form.assessment_category === 'EOC'" class="pt-4 mt-2 border-t-2 border-slate-100 dark:border-slate-900/40 space-y-3">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Select Construct *</label>
                  <div v-if="!selectedClassLevel" class="text-sm text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3">
                    Select a Class-Stream above to determine the Level (O Level / A Level) before choosing a Construct.
                  </div>
                  <div v-else-if="loadingEocConstructs" class="flex items-center gap-2 text-sm text-gray-400 py-2">
                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                    Loading constructs...
                  </div>
                  <div v-else-if="eocConstructs.length === 0" class="text-sm text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3">
                    No constructs found for this Subject/{{ selectedClassLevel }} in your department. Contact the administrator.
                  </div>
                  <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <button
                      v-for="c in eocConstructs"
                      :key="c.id"
                      type="button"
                      @click="selectEocConstruct(c.id)"
                      class="relative text-left p-3 rounded-xl border-2 transition-colors"
                      :class="selectedConstructId === c.id
                        ? 'border-slate-600 bg-slate-50 dark:bg-slate-900/20'
                        : 'border-gray-200 dark:border-gray-700 hover:border-slate-300 dark:hover:border-slate-700'"
                    >
                      <svg v-if="selectedConstructId === c.id" class="w-4 h-4 absolute top-3 right-3 text-slate-600 dark:text-slate-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"></path>
                      </svg>
                      <p class="font-semibold text-sm text-gray-900 dark:text-white pr-5">{{ c.name }}</p>
                      <div class="flex flex-wrap gap-1.5 mt-1.5">
                        <span class="tag-pill bg-slate-50 text-slate-700 dark:bg-slate-900/30 dark:text-slate-300">{{ c.assessment_objective }}</span>
                        <span class="tag-pill bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ c.topic_count ?? 0 }} topic{{ (c.topic_count ?? 0) === 1 ? '' : 's' }}</span>
                      </div>
                    </button>
                  </div>

                  <div v-if="selectedConstructId">
                    <p v-if="loadingEocConstructTopics" class="text-sm text-gray-400">Loading topics...</p>
                    <template v-else>
                      <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">
                        All {{ eocConstructTopics.length }} topic{{ eocConstructTopics.length === 1 ? '' : 's' }} from this Construct will be included.
                      </p>
                      <div class="space-y-2 border border-gray-200 dark:border-gray-700 rounded-lg p-3 max-h-72 overflow-y-auto">
                        <div v-for="topic in eocConstructTopics" :key="topic.id" class="px-2 py-1.5">
                          <div class="flex items-start gap-2.5">
                            <div class="min-w-0 flex-1">
                              <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ topic.topic }}</p>
                              <p class="text-xs text-gray-400">{{ topic.theme_branch }}</p>
                            </div>
                            <button
                              type="button"
                              @click="toggleEocOutcomesReveal(topic.id)"
                              title="Show/hide learning outcomes"
                              class="p-1 flex-shrink-0 rounded-md hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                            >
                              <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': isEocOutcomesRevealed(topic.id) }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                              </svg>
                            </button>
                          </div>
                          <div v-if="isEocOutcomesRevealed(topic.id)" class="mt-2 ml-0 pl-2 border-l-2 border-indigo-100 dark:border-indigo-900">
                            <p v-if="topic.learning_outcomes.length === 0" class="text-xs text-gray-400">No learning outcomes recorded for this topic.</p>
                            <ol v-else class="text-xs text-gray-600 dark:text-gray-300 list-decimal list-inside space-y-0.5">
                              <li v-for="(lo, i) in topic.learning_outcomes" :key="i">{{ lo }}</li>
                            </ol>
                          </div>
                        </div>
                      </div>
                    </template>
                  </div>
                </div>
              </template>
            </div>
          </div>

          <!-- When it's due: only the deadline (optional) is in view; the rest, which most
               assessments leave as it is, waits under More options with a one-line summary -->
          <div class="ab-glass-card">
            <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-gray-200 dark:border-gray-700">
              <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                <span class="w-8 h-8 mr-2.5 rounded-lg bg-amber-50 dark:bg-amber-900/30 flex items-center justify-center flex-shrink-0">
                  <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                  </svg>
                </span>
                3. When it's due
              </h2>
            </div>
            <div class="p-4 sm:p-6 space-y-4">
              <div class="max-w-md">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Deadline (optional)</label>
                <div class="flex gap-2">
                  <input
                    v-model="form.due_date"
                    type="datetime-local"
                    class="flex-1 w-full min-w-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                  >
                  <button v-if="form.due_date" type="button" class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700" @click="form.due_date = ''">Clear</button>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ form.due_date ? 'Students can hand in until then.' : 'No deadline - it stays open until you close it.' }}</p>
              </div>

              <button
                type="button"
                class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-gray-50 dark:bg-gray-950/40 hover:bg-gray-100 dark:hover:bg-gray-700/60 text-left transition-colors"
                :aria-expanded="showMoreOptions"
                @click="showMoreOptions = !showMoreOptions"
              >
                <span class="min-w-0">
                  <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200">More options</span>
                  <span class="block text-xs text-gray-500 dark:text-gray-400 truncate">{{ optionsSummary }}</span>
                </span>
                <svg class="w-4 h-4 text-gray-400 flex-shrink-0 transition-transform" :class="{ 'rotate-180': showMoreOptions }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>

              <div v-if="showMoreOptions" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Opens</label>
                    <input
                      v-model="form.open_at"
                      type="datetime-local"
                      class="w-full min-w-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                    >
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Empty: as soon as you publish.</p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Time limit (min)</label>
                    <input
                      v-model.number="form.duration_minutes"
                      type="number"
                      min="1"
                      class="w-full min-w-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                      placeholder="60"
                    >
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Pass mark</label>
                    <input
                      v-model.number="form.pass_mark"
                      type="number"
                      min="0"
                      :max="form.total_marks"
                      class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                      placeholder="50"
                    >
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Out of {{ form.total_marks || 0 }} - the questions' marks added up.</p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Attempts</label>
                    <input
                      v-model.number="form.attempts_allowed"
                      type="number"
                      min="1"
                      class="w-full min-w-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                    >
                  </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <input v-model="form.shuffle_questions" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">Shuffle questions</span>
                  </label>
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <input v-model="form.shuffle_options" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">Shuffle options</span>
                  </label>
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <input v-model="form.allow_save_resume" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">Save &amp; continue</span>
                  </label>
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <input v-model="form.show_marks_immediately" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">Show marks instantly</span>
                  </label>
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <input v-model="form.show_answers_after_submission" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">Show answers after</span>
                  </label>
                  <label class="flex items-center gap-2 px-3 py-2.5 sm:px-2.5 sm:py-1.5 bg-gray-50 dark:bg-gray-700/50 rounded-lg cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors" title="Students can't paste into typed answers - they must type them">
                    <input v-model="form.no_paste" type="checkbox" class="w-4 h-4 sm:w-3.5 sm:h-3.5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 focus:ring-offset-0">
                    <span class="text-sm sm:text-xs text-gray-700 dark:text-gray-300 leading-tight">No pasting</span>
                  </label>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Link to an eNote Topic (optional)</label>
                  <p class="text-xs text-gray-500 dark:text-gray-400 mb-1.5">
                    When a student finishes reading the linked topic, they'll see a quick-link to attempt this assignment right away.
                  </p>
                  <div v-if="!form.subject_id" class="text-sm text-gray-400 dark:text-gray-500">Select a Subject above first.</div>
                  <select
                    v-else
                    v-model="form.enote_topic_id"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white transition-colors"
                    :disabled="loadingEnoteTopics"
                  >
                    <option :value="null">No topic linked</option>
                    <option v-for="t in enoteTopics" :key="t.id" :value="t.id">{{ t.title }}</option>
                  </select>
                  <p v-if="form.subject_id && !loadingEnoteTopics && enoteTopics.length === 0" class="text-xs text-gray-400 dark:text-gray-500 mt-1">
                    No eNote topics found for this subject yet.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- ICT: support files for students to download (starter files, a zip of resources...) -->
        <SupportFiles v-if="!isPreview" class="ab-glass-card" :assignment-id="isEdit ? (route.params.id as string) : createdId" :assume-ict="looksIct" />

        <!-- Questions -->
        <div class="ab-glass-card">
            <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
              <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                <span class="w-8 h-8 mr-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center flex-shrink-0">
                  <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                  </svg>
                </span>
                4. Questions
              </h2>
              <button
                v-if="!isPreview && !form.assessment_category && form.subject_id"
                type="button"
                @click="itemBankGroup = { label: 'this assessment', curriculum_topic_id: null, learning_outcome_id: null }"
                class="px-3 py-2 border border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-200 rounded-lg hover:bg-amber-50 dark:hover:bg-amber-900/20 transition-colors text-sm"
                title="Use questions written in the Item Bank"
              >
                From Item Bank
              </button>
              <button
                v-if="!isPreview && !form.assessment_category"
                @click="showAddQuestionModal = true"
                class="px-3.5 sm:px-4 py-2.5 sm:py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors flex items-center gap-2 shadow-sm text-sm sm:text-base"
              >
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Add Question</span>
              </button>
            </div>

            <!-- Curriculum question-group cards: one per selected Learning Outcome (LOA) or
                 Topic (AOI/EOC), each with its own "Add Question" that carries the group's
                 curriculum context into the modal automatically. -->
            <div v-if="!isPreview && form.assessment_category" class="p-4 sm:p-6 pb-0 space-y-3">
              <div
                v-for="group in curriculumQuestionGroups"
                :key="group.key"
                class="border rounded-lg p-3 sm:p-4 flex items-center justify-between gap-3"
                :class="group.count === 0 ? 'border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/10' : 'border-gray-200 dark:border-gray-700'"
              >
                <div class="min-w-0">
                  <p v-if="group.theme" class="text-xs text-indigo-500 dark:text-indigo-400">{{ group.theme }}</p>
                  <p class="font-medium text-gray-900 dark:text-white truncate">{{ group.label }}</p>
                  <p class="text-xs" :class="group.count === 0 ? 'text-amber-700 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400'">
                    {{ group.count }} question{{ group.count === 1 ? '' : 's' }}
                    <span v-if="group.count === 0"> - required before publishing</span>
                  </p>
                </div>
                <div class="flex flex-col sm:flex-row gap-1.5 flex-shrink-0">
                  <button
                    v-if="form.subject_id"
                    type="button"
                    @click="itemBankGroup = group"
                    class="px-3 py-1.5 border border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-200 text-sm rounded-lg hover:bg-amber-50 dark:hover:bg-amber-900/20 transition-colors"
                    title="Use questions written in the Item Bank"
                  >
                    From Item Bank
                  </button>
                  <button
                    type="button"
                    @click="openAddQuestionForGroup(group)"
                    class="px-3 py-1.5 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700 transition-colors"
                  >
                    Add Question
                  </button>
                </div>
              </div>
              <ItemPickerModal
                v-if="itemBankGroup && form.subject_id"
                mode="assessment"
                :subject-id="Number(form.subject_id)"
                @close="itemBankGroup = null"
                @pick="p => addFromItemBank(p.item_id, [p.item_page])"
                @pick-all="p => addFromItemBank(p.item_id, p.pages)"
              />
              <p v-if="curriculumQuestionGroups.length === 0" class="text-sm text-gray-500 dark:text-gray-400 py-2">
                Select {{ form.assessment_category === 'LOA' ? 'a Topic and Learning Outcome(s)' : 'at least one Topic' }} above to start adding questions.
              </p>
            </div>

            <div class="p-4 sm:p-6">
              <!-- Empty State -->
              <div v-if="questions.length === 0" class="text-center py-10 sm:py-16">
                <div class="w-16 h-16 sm:w-20 sm:h-20 mx-auto mb-4 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center">
                  <svg class="w-8 h-8 sm:w-10 sm:h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                  </svg>
                </div>
                <p class="text-sm sm:text-base text-gray-600 dark:text-gray-400 px-2">No questions added yet. Click "Add Question" to start creating your assessment.</p>
              </div>

              <!-- Questions List -->
              <div v-else class="space-y-4">
                <div
                  v-for="(question, index) in questions"
                  :key="question.id"
                  class="border border-gray-200 dark:border-gray-700 rounded-lg p-3 sm:p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                >
                  <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                    <div class="flex-1 min-w-0">
                      <div class="flex items-center flex-wrap gap-2">
                        <span class="text-sm font-medium text-indigo-600 dark:text-indigo-400">Q{{ index + 1 }}</span>
                        <span class="px-2 py-1 text-xs font-medium rounded-full bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-300">
                          {{ (question as any).practical_app ? `ICT practical · ${practicalInfo((question as any).practical_app)?.label}` : formatQuestionType(question.question_type) }}
                        </span>
                        <span class="px-2 py-1 text-xs font-medium rounded-full bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200">
                          {{ fmtMarks(question.marks) }} marks
                        </span>
                        <span
                          v-if="questionCurriculumLabel(question)"
                          class="px-2 py-1 text-xs font-medium rounded-full bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300"
                        >
                          {{ questionCurriculumLabel(question) }}
                        </span>
                        <!-- set before the outcome/topic was chosen: link it to one, or it doesn't count -->
                        <label v-if="!isPreview && isUnlinked(question)" class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 ring-1 ring-amber-200 dark:ring-amber-800">
                          Not linked ·
                          <select class="bg-transparent text-xs font-semibold focus:outline-none cursor-pointer" :aria-label="`Link question ${index + 1} to a ${form.assessment_category === 'LOA' ? 'learning outcome' : 'topic'}`" value="" @change="linkQuestion(question, ($event.target as HTMLSelectElement).value)">
                            <option value="" disabled>Link to…</option>
                            <option v-for="g in curriculumQuestionGroups" :key="g.key" :value="g.key">{{ g.label }}</option>
                          </select>
                        </label>
                      </div>

                      <!-- Scenario display with sub-questions -->
                      <div v-if="question.question_type === 'scenario'" class="mt-3">
                        <div v-if="question.scenario_text" class="bg-gray-50 dark:bg-gray-700/50 p-3 rounded-lg mb-2 overflow-x-auto">
                          <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line break-words [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.scenario_text)"></p>
                        </div>
                        <div v-if="(question as any).sub_questions && (question as any).sub_questions.length > 0" class="space-y-2">
                          <div
                            v-for="(subQ, subIndex) in (question as any).sub_questions"
                            :key="subQ.id"
                            class="flex items-start gap-2 text-sm"
                          >
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ String.fromCharCode(97 + (subIndex as number)) }}</span>
                            <div class="flex-1 min-w-0">
                              <p class="text-gray-900 dark:text-white break-words">{{ subQ.question_text }}</p>
                              <span class="text-xs text-gray-500 dark:text-gray-400">{{ fmtMarks(subQ.marks) }} marks</span>
                            </div>
                          </div>
                        </div>
                      </div>

                      <!-- Regular question display -->
                      <div v-else class="overflow-x-auto">
                        <p class="text-gray-900 dark:text-white mb-2 break-words [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.question_text)"></p>
                        <div v-if="question.options && question.options.length > 0" class="mt-2">
                          <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Options:</p>
                          <ul class="text-sm text-gray-600 dark:text-gray-400">
                            <li v-for="(option, optIndex) in question.options" :key="optIndex" class="flex items-center gap-2 flex-wrap">
                              <span class="font-semibold text-gray-500 dark:text-gray-400">{{ String.fromCharCode(65 + Number(optIndex)) }}.</span>
                              <span class="break-words">{{ option.option_text }}</span>
                              <span v-if="option.is_correct" class="text-green-600 dark:text-green-400">✓</span>
                            </li>
                          </ul>
                        </div>
                      </div>

                      <!-- The question's support files (ICT practical), and any waiting to upload -->
                      <div v-if="filesOfQuestion(question).length || (question as any).supportUploads?.length" class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 text-xs font-semibold text-sky-800 dark:text-sky-200">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" /></svg>
                          Support files:
                        </span>
                        <a
                          v-for="f in filesOfQuestion(question)"
                          :key="f.id"
                          :href="resolveAssetUrl(f.file_path)"
                          :download="f.original_name"
                          class="inline-flex items-center gap-1.5 max-w-full px-2.5 py-1 rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-900/20 text-xs text-sky-900 dark:text-sky-100 hover:bg-sky-100 dark:hover:bg-sky-900/40"
                          :title="`Download ${f.original_name}`"
                        >
                          <span class="font-bold uppercase text-[10px] text-sky-700 dark:text-sky-300">{{ (f.original_name.split('.').pop() || '').slice(0, 5) }}</span>
                          <span class="truncate">{{ f.original_name }}</span>
                          <span class="text-sky-600/70 dark:text-sky-300/70 tabular-nums">{{ fileSize(f.file_size) }}</span>
                        </a>
                        <span
                          v-for="(f, i) in (question as any).supportUploads || []"
                          :key="`p-${i}`"
                          class="inline-flex items-center gap-1.5 max-w-full px-2.5 py-1 rounded-lg border border-dashed border-gray-300 dark:border-gray-600 text-xs text-gray-600 dark:text-gray-300"
                        >
                          <span class="truncate">{{ f.name }}</span>
                          <span class="text-gray-400">· uploads when saved</span>
                        </span>
                      </div>

                      <!-- The uploaded question paper, as learners will see it -->
                      <div v-if="questionPdfOf(question)" class="mt-3">
                        <div class="flex items-center flex-wrap gap-x-3 gap-y-1">
                          <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:ring-indigo-800">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            Question paper (PDF)
                          </span>
                          <button type="button" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" :aria-expanded="isPdfShown(question)" @click="togglePdf(question)">
                            {{ isPdfShown(question) ? 'Hide' : 'Show' }}
                          </button>
                          <a :href="questionPdfOf(question)!" target="_blank" rel="noopener" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Open in a new tab</a>
                        </div>
                        <div v-if="isPdfShown(question)" class="mt-2 max-h-[70vh] overflow-y-auto border border-gray-200 dark:border-gray-600 rounded-lg">
                          <PdfAnnotationViewer :pdf-url="questionPdfOf(question)!" mode="readonly" readonly />
                        </div>
                      </div>
                    </div>
                    <div v-if="!isPreview" class="flex items-center gap-1 flex-wrap sm:flex-nowrap pt-2 sm:pt-0 border-t border-gray-100 dark:border-gray-700 sm:border-t-0 sm:ml-4 sm:flex-shrink-0">
                      <button
                        @click="editQuestion(question)"
                        class="p-2.5 sm:p-2 min-w-[40px] min-h-[40px] flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
                        title="Edit"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                      </button>
                      <button
                        @click="moveQuestionUp(index)"
                        :disabled="index === 0"
                        class="p-2.5 sm:p-2 min-w-[40px] min-h-[40px] flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors disabled:opacity-50"
                        title="Move Up"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                        </svg>
                      </button>
                      <button
                        @click="moveQuestionDown(index)"
                        :disabled="index === questions.length - 1"
                        class="p-2.5 sm:p-2 min-w-[40px] min-h-[40px] flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors disabled:opacity-50"
                        title="Move Down"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                      </button>
                      <button
                        @click="deleteQuestion(index)"
                        class="p-2.5 sm:p-2 min-w-[40px] min-h-[40px] flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-red-600 dark:hover:text-red-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
                        title="Delete"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
      </div>

      <!-- Save, preview and publish from the page itself (they are also in the question window's
           footer). Stays at the foot of the screen while scrolling. -->
      <div v-if="!isPreview" class="page-actions sticky bottom-0 z-20 mt-4 -mx-1 sm:mx-0">
        <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white/95 dark:bg-gray-800/95 backdrop-blur px-3 py-2.5 sm:px-4 shadow-[0_-6px_20px_-12px_rgba(15,23,42,0.35)]">
          <p class="hidden md:block flex-1 min-w-0 text-xs truncate" :class="publishLeft.length ? 'text-gray-600 dark:text-gray-300' : 'text-emerald-700 dark:text-emerald-300 font-medium'">
            {{ loadedStatus === 'published' ? 'Published - learners can see it. Saving keeps your changes.' : publishLeft.length ? `Before publishing: ${publishLeft[0].label}` : 'Ready to publish' }}
          </p>
          <div class="grid grid-cols-3 md:flex gap-2 w-full md:w-auto">
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-plain" title="See the assessment as a learner will" @click="previewAssignment()">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z" /><circle cx="12" cy="12" r="3" /></svg>
              Preview
            </button>
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-plain" :title="loadedStatus === 'published' ? 'Save your changes' : 'Save it as a draft (learners cannot see it yet)'" @click="saveDraft()">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 4h11l3 3v13H5zM8 4v5h7V4M8 20v-6h8v6" /></svg>
              {{ saving ? 'Saving...' : loadedStatus === 'published' ? 'Save' : 'Save draft' }}
            </button>
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-main" title="Publish the assessment to learners" @click="publishAssignment()">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12l14-7-5 14-2.5-5.5L5 12z" /></svg>
              {{ publishing ? 'Publishing...' : loadedStatus === 'published' ? 'Update' : 'Publish' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Add/Edit Question Modal -->
    <!-- Add/Edit Question: the whole screen on every device, the form centred at a readable width -->
    <div v-if="showAddQuestionModal" class="fixed inset-0 z-50 bg-white dark:bg-gray-800">
      <div class="w-full h-full flex flex-col">
        <div class="flex-shrink-0 border-b border-gray-200 dark:border-gray-700">
          <div class="mx-auto w-full max-w-[1400px] flex items-center gap-3 px-4 sm:px-8 py-3">
            <h2 class="flex-1 text-lg sm:text-xl font-semibold text-gray-900 dark:text-white">
              {{ editingQuestion ? 'Edit Question' : 'Add Question' }}
            </h2>
            <button type="button" class="p-2 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Close" @click="closeQuestionModal">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
          </div>
        </div>
        <div v-if="questionModalContextLabel || selectedConstructAO" class="flex flex-wrap items-center gap-2 px-[max(1rem,calc((100%-1400px)/2+2rem))] pt-3 pb-1 flex-shrink-0">
          <p v-if="questionModalContextLabel" class="text-sm text-indigo-600 dark:text-indigo-400">
            {{ questionModalContextLabel }}
          </p>
          <span v-if="form.assessment_category === 'EOC' && selectedConstructAO" class="px-2 py-0.5 rounded text-xs font-bold bg-slate-50 text-slate-700 dark:bg-slate-900/30 dark:text-slate-300">
            Assessment Objective: {{ selectedConstructAO }}
          </span>
        </div>

        <div ref="questionModalBody" class="space-y-4 px-[max(1rem,calc((100%-1400px)/2+2rem))] pt-3 pb-6 overflow-y-auto flex-1">
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Question Type *</label>
            <div class="flex items-center gap-2">
            <select
              v-model="questionKind"
              class="flex-1 min-w-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
              :disabled="!!editingQuestion"
            >
              <!-- Scenario first (a new question starts as one), then multiple choice, essay, ICT -->
              <option value="scenario">Scenario-based Question</option>
              <option value="multiple_choice_single">Multiple Choice</option>
              <option value="essay">Essay</option>
              <option
                v-if="['true_false', 'structured', 'fill_blank', 'short_answer'].includes(questionForm.question_type)"
                :value="questionForm.question_type"
              >{{ formatQuestionType(questionForm.question_type) }} (legacy)</option>
              <option v-if="isIct || questionForm.practical_app" value="practical">ICT practical (Word, Excel, PowerPoint, Access)</option>
            </select>
            <!-- Upload a PDF question paper instead of typing the question out -->
            <label
              v-if="canAttachQuestionPdf && !isObjectiveQuestion && !hasQuestionPdf"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-medium bg-indigo-600 text-white hover:bg-indigo-700 cursor-pointer flex-shrink-0 whitespace-nowrap focus-within:ring-2 focus-within:ring-indigo-500 focus-within:ring-offset-1"
              :title="questionForm.question_type === 'scenario' ? 'Upload the scenario as a PDF instead of typing it' : 'Upload a PDF question paper instead of typing the question'"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" /></svg>
              <span><span class="hidden sm:inline">Upload </span>PDF</span>
              <input type="file" accept="application/pdf" class="sr-only" @change="onQuestionPdfSelected">
            </label>
            </div>
          </div>

          <!-- The attached PDF question paper (or scenario) -->
          <div v-if="canAttachQuestionPdf && hasQuestionPdf" class="rounded-lg border border-indigo-200 dark:border-indigo-800 bg-indigo-50/50 dark:bg-indigo-900/10 p-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 sm:gap-3 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-lg px-3 py-2 mb-2">
              <a :href="questionPdfPreviewUrl || undefined" target="_blank" rel="noopener" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline truncate min-w-0">
                {{ questionForm.pdfFile ? questionForm.pdfFile.name : 'View attached PDF' }} (opens in new tab)
              </a>
              <div class="flex items-center gap-3 flex-shrink-0">
                <label class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">
                  Replace
                  <input type="file" accept="application/pdf" class="hidden" @change="onQuestionPdfSelected">
                </label>
                <button type="button" @click="removeQuestionPdf" class="text-sm text-red-600 dark:text-red-400 hover:underline">
                  Remove
                </button>
              </div>
            </div>
            <div v-if="questionPdfPreviewUrl" class="max-h-[70vh] overflow-y-auto border border-gray-200 dark:border-gray-600 rounded-lg">
              <PdfAnnotationViewer
                :key="questionPdfPreviewUrl"
                :pdf-url="questionPdfPreviewUrl"
                mode="readonly"
                readonly
              />
            </div>
          </div>

          <!-- Many multiple-choice questions at once: paste or open a file, pick each answer, add them all -->
          <div v-if="questionForm.question_type === 'multiple_choice_single' && !editingQuestion" class="rounded-lg border border-indigo-200 dark:border-indigo-800 bg-indigo-50/60 dark:bg-indigo-900/15 p-3 flex flex-col sm:flex-row sm:items-center gap-2">
            <p class="flex-1 text-sm text-indigo-900 dark:text-indigo-100">
              <span class="font-semibold">Have many questions ready?</span>
              <span class="text-indigo-800/80 dark:text-indigo-200/80"> Import them all at once from typed text or a Word file, then choose each correct answer.</span>
            </p>
            <button type="button" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg text-sm font-medium bg-indigo-600 text-white hover:bg-indigo-700 flex-shrink-0" @click="mcqImportOpen = true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" /></svg>
              Bulk import
            </button>
          </div>
          <McqBulkImport v-if="mcqImportOpen" :marks-left="remainingMarksBudget" :default-marks="questionForm.marks || 1" :initial-text="aiQuestions?.text" :from-name="aiQuestions?.from" @close="mcqImportOpen = false; aiQuestions = null" @add="addImportedMcqs" />

          <!-- Multiple choice: a time limit for the whole assessment. The clock starts when a learner
               opens it and their answers are handed in by themselves when it runs out. -->
          <div v-if="isObjectiveQuestion" class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50/70 dark:bg-amber-900/15 p-3 flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1 min-w-0">
              <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">Time for the assessment</p>
              <p class="text-xs text-amber-800/80 dark:text-amber-200/80">The clock starts when a learner opens it. When the time is over, what they have answered is handed in by itself.</p>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
              <input v-model.number="form.duration_minutes" type="number" min="1" step="1" placeholder="No limit" class="w-28 px-3 py-2 border border-amber-300 dark:border-amber-700 rounded-lg dark:bg-gray-700 dark:text-white text-center">
              <span class="text-sm text-amber-900 dark:text-amber-100">minutes</span>
              <button v-if="form.duration_minutes" type="button" class="text-xs text-amber-800 dark:text-amber-200 underline" @click="form.duration_minutes = null">No limit</button>
            </div>
          </div>

          <!-- ICT practical: which app learners work in, and the file it opens with -->
          <div v-if="questionForm.practical_app" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-950/40 p-3 space-y-3">
            <div>
              <p class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Learners work in</p>
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <button
                  v-for="a in PRACTICAL_APP_LIST"
                  :key="a.app"
                  type="button"
                  class="flex items-center gap-2 rounded-lg border px-2.5 py-2 text-left transition-colors"
                  :class="questionForm.practical_app === a.app ? 'border-gray-900 dark:border-white ring-1 ring-gray-900 dark:ring-white bg-white dark:bg-gray-800' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:border-gray-400'"
                  :disabled="!!editingQuestion && !!questionForm.practical_starter_path && questionForm.practical_app !== a.app"
                  @click="setPracticalApp(a.app)"
                >
                  <span class="w-7 h-7 rounded flex items-center justify-center text-sm font-black flex-shrink-0" :class="a.badge">{{ a.letter }}</span>
                  <span class="min-w-0">
                    <span class="block text-xs font-semibold text-gray-900 dark:text-white truncate">{{ a.label }}</span>
                    <span class="block text-[10px] text-gray-500 dark:text-gray-400">{{ a.short }}</span>
                  </span>
                </button>
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <button type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-white" :class="practicalAppInfo?.bar" @click="starterOpen = true">
                Preview as a learner
              </button>
              <button v-if="hasPracticalStarter" type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20" @click="removePracticalStarter">Remove</button>
              <!-- Support files for this practical (a zip of files to work on, a starting workbook...):
                   learners view or download them with the question; uploaded when it is saved -->
              <label class="ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-semibold bg-sky-600 text-white hover:bg-sky-700 cursor-pointer focus-within:ring-2 focus-within:ring-sky-500 focus-within:ring-offset-1" title="Files learners need for this practical, often a zip. Word, Excel, PowerPoint, Publisher, Access, PDF, pictures, text, zip/rar/7z. Up to 50 MB each.">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" /></svg>
                Support file
                <input type="file" multiple class="sr-only" :accept="SUPPORT_ACCEPT" @change="onQuestionFilesPicked">
              </label>
            </div>
            <ul v-if="savedFilesOfForm.length || questionForm.supportUploads?.length" class="divide-y divide-gray-100 dark:divide-gray-700 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
              <li v-for="f in savedFilesOfForm" :key="`s-${f.id}`" class="flex items-center gap-2.5 px-3 py-2">
                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ (f.original_name.split('.').pop() || '').slice(0, 5) }}</span>
                <a :href="resolveAssetUrl(f.file_path)" :download="f.original_name" class="flex-1 min-w-0 truncate text-sm text-indigo-700 dark:text-indigo-300 hover:underline">{{ f.original_name }}</a>
                <span class="text-xs text-gray-400 tabular-nums">{{ fileSize(f.file_size) }}</span>
                <button type="button" class="text-xs font-semibold text-rose-600 hover:underline" @click="removeSavedFile(f.id)">Remove</button>
              </li>
              <li v-for="(f, i) in questionForm.supportUploads || []" :key="`p-${i}-${f.name}`" class="flex items-center gap-2.5 px-3 py-2">
                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-200">{{ (f.name.split('.').pop() || '').slice(0, 5) }}</span>
                <span class="flex-1 min-w-0 truncate text-sm text-gray-800 dark:text-gray-100">{{ f.name }}</span>
                <span class="text-[11px] text-gray-400">{{ fileSize(f.size) }} · uploads when saved</span>
                <button type="button" class="text-xs font-semibold text-rose-600 hover:underline" @click="removePickedFile(i)">Remove</button>
              </li>
            </ul>
          </div>
          <Teleport to="body">
            <PracticalWorkspace
              v-if="starterOpen && questionForm.practical_app"
              :app="(questionForm.practical_app as any)"
              title="Starting file"
              subtitle="every learner opens a copy"
              :src="starterSrc"
              can-import
              :saver="keepPracticalStarter"
              @close="starterOpen = false"
            />
          </Teleport>

          <!-- AOI: start from a suggested scenario (drafted from the topic's competency and outcomes) -->
          <div v-if="questionForm.question_type === 'scenario' && form.assessment_category === 'AOI' && aoiScenarioTopicIds.length" class="rounded-lg border border-violet-200 dark:border-violet-800 bg-violet-50/60 dark:bg-violet-900/15 p-3 flex flex-col sm:flex-row sm:items-center gap-2">
            <p class="flex-1 text-xs text-violet-900 dark:text-violet-100">
              <span class="font-semibold">Need a scenario?</span> Get three drafted from this topic's competency and learning outcomes, each with tasks and a marking guide.
            </p>
            <button type="button" class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-violet-600 text-white text-xs font-semibold hover:bg-violet-700 flex-shrink-0" @click="showAoiSuggest = true">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"></path></svg>
              Suggest scenarios
            </button>
          </div>
          <AoiScenarioSuggest v-if="showAoiSuggest" :topic-ids="aoiScenarioTopicIds" @close="showAoiSuggest = false" @use="useAoiScenario" />

          <div v-if="questionForm.question_type === 'scenario'">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ hasQuestionPdf ? 'Scenario Description (optional - PDF attached above)' : 'Scenario Description' }}</label>
            <CKEditor
              v-model="questionForm.scenario_description!"
              :height="100"
              class="mb-4"
            />
          </div>

          <div v-if="questionForm.question_type === 'scenario'">
            <div class="flex items-center justify-between mb-2">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Sub-Questions (Optional)</label>
              <button
                @click="addSubQuestion"
                class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 text-sm font-medium py-1.5 px-1 -mr-1"
              >
                + Add Sub-Question
              </button>
            </div>
            <p v-if="questionForm.sub_questions && questionForm.sub_questions.length > 0" class="text-xs mb-2" :class="subQuestionsMarksTotal > remainingMarksBudget ? 'text-red-500 dark:text-red-400' : 'text-gray-400 dark:text-gray-500'">
              {{ subQuestionsMarksTotal }} marks allocated - {{ remainingMarksBudget }} of 100 available across this assessment.
            </p>
            <div v-if="questionForm.sub_questions && questionForm.sub_questions.length > 0" class="space-y-3 mb-4">
              <div
                v-for="(subQ, index) in questionForm.sub_questions"
                :key="subQ.id"
                class="border border-gray-200 dark:border-gray-700 rounded-lg p-3 bg-gray-50 dark:bg-gray-700/50"
              >
                <div class="flex items-start justify-between mb-2">
                  <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ String.fromCharCode(97 + index) }})</span>
                  <div class="flex items-center gap-1">
                    <button
                      @click="moveSubQuestionUp(index)"
                      :disabled="index === 0"
                      class="p-2 sm:p-1 min-w-[36px] min-h-[36px] sm:min-w-0 sm:min-h-0 flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 disabled:opacity-50"
                      title="Move Up"
                    >
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                      </svg>
                    </button>
                    <button
                      @click="moveSubQuestionDown(index)"
                      :disabled="index === questionForm.sub_questions!.length - 1"
                      class="p-2 sm:p-1 min-w-[36px] min-h-[36px] sm:min-w-0 sm:min-h-0 flex items-center justify-center text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 disabled:opacity-50"
                      title="Move Down"
                    >
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                      </svg>
                    </button>
                    <button
                      @click="removeSubQuestion(index)"
                      class="p-2 sm:p-1 min-w-[36px] min-h-[36px] sm:min-w-0 sm:min-h-0 flex items-center justify-center text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 rounded"
                      title="Remove"
                    >
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                      </svg>
                    </button>
                  </div>
                </div>
                <input
                  v-model="subQ.question_text"
                  type="text"
                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white text-sm mb-2"
                  placeholder="Sub-question text"
                >
                <div class="flex items-center space-x-2">
                  <label class="text-sm text-gray-600 dark:text-gray-400">Marks <span class="text-red-600" title="Required">*</span></label>
                  <input
                    v-model.number="subQ.marks"
                    type="number"
                    min="1"
                    required
                    :aria-label="`Marks for sub-question ${index + 1}`"
                    class="w-20 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white text-sm"
                    :class="!(Number(subQ.marks) >= 1) ? 'border-red-400 ring-1 ring-red-300 dark:border-red-500' : ''"
                  >
                </div>
                <MarkingGuideField v-model="subQ.marking_guide" class="mt-2" :rows="3" :label="`Marking guide for sub-question ${index + 1}`" />
              </div>
            </div>
            <p v-else class="text-sm text-gray-500 dark:text-gray-400 italic mb-4">No sub-questions added. Click "Add Sub-Question" to add questions to this scenario.</p>
          </div>

          <!-- Marks for scenario questions without sub-questions -->
          <div v-if="questionForm.question_type === 'scenario' && (!questionForm.sub_questions || questionForm.sub_questions.length === 0)" class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Marks *</label>
              <input
                v-model.number="questionForm.marks"
                type="number"
                min="1"
                required
                :max="remainingMarksBudget"
                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
                :class="!(Number(questionForm.marks) >= 1) ? 'border-red-400 ring-1 ring-red-300 dark:border-red-500' : ''"
                placeholder="Type the marks"
              >
              <p v-if="!(Number(questionForm.marks) >= 1)" class="text-xs font-medium text-red-600 dark:text-red-400 mt-1">Type the marks for this question.</p>
              <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">{{ remainingMarksBudget }} of 100 marks available across this assessment.</p>
            </div>
          </div>

          <div v-if="questionForm.question_type !== 'scenario'">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
              {{ questionForm.practical_app ? 'The task: what learners must do *' : hasQuestionPdf ? 'Question Text (optional - PDF attached above)' : 'Question Text *' }}
            </label>
            <CKEditor
              v-model="questionForm.question_text"
              :height="questionEditorHeight"
            />
          </div>

          <div v-if="questionForm.question_type !== 'scenario'" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Marks *</label>
              <input
                v-model.number="questionForm.marks"
                type="number"
                min="1"
                required
                :max="remainingMarksBudget"
                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
                :class="!(Number(questionForm.marks) >= 1) ? 'border-red-400 ring-1 ring-red-300 dark:border-red-500' : ''"
              >
              <p v-if="!(Number(questionForm.marks) >= 1)" class="text-xs font-medium text-red-600 dark:text-red-400 mt-1">Type the marks for this question.</p>
              <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">{{ remainingMarksBudget }} of 100 marks available across this assessment.</p>
            </div>
          </div>

          <!-- What earns the marks (optional): multiple choice and true/false mark themselves -->
          <MarkingGuideField v-if="!isObjectiveQuestion && !(questionForm.question_type === 'scenario' && questionForm.sub_questions?.length)" :key="`${editingQuestion?.id ?? 'new'}-${addedInRow}`" v-model="questionForm.marking_guide" />

          <!-- Options for Objective Questions -->
          <div v-if="isObjectiveQuestion">
            <div class="flex items-center justify-between mb-2">
              <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Answer Options *</label>
              <button
                @click="addOption"
                class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 text-sm font-medium py-1.5 px-1 -mr-1"
              >
                + Add Option
              </button>
            </div>
            <!-- Multiple choice: one correct answer, or several (learners then tick all that are correct) -->
            <div v-if="isMcq" class="flex flex-wrap items-center gap-x-3 gap-y-2 mb-3">
              <span id="mcq-mode-label" class="text-sm text-gray-600 dark:text-gray-300">Correct answers:</span>
              <div class="inline-flex rounded-lg border border-gray-300 dark:border-gray-600 p-0.5 bg-gray-50 dark:bg-gray-800" role="radiogroup" aria-labelledby="mcq-mode-label">
                <button
                  v-for="m in ([['one', 'One answer'], ['several', 'More than one']] as const)"
                  :key="m[0]"
                  type="button"
                  role="radio"
                  :aria-checked="mcqMode === m[0]"
                  class="px-3 py-1.5 rounded-md text-sm font-medium transition-colors"
                  :class="mcqMode === m[0] ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-700 dark:text-gray-300 hover:bg-white dark:hover:bg-gray-700'"
                  @click="mcqMode = m[0]"
                >{{ m[1] }}</button>
              </div>
              <span class="text-xs text-gray-500 dark:text-gray-400">{{ mcqMode === 'several' ? 'Tick every correct answer. Learners are asked to choose all that are correct.' : 'Tick the one correct answer.' }}</span>
            </div>
            <p v-if="hasQuestionPdf" class="text-xs text-gray-500 dark:text-gray-400 mb-2">
              The PDF above supplies the question itself - the system still needs the answer options typed below (with the correct one marked) to grade a student's selection automatically.
            </p>
            <div v-if="questionForm.options && questionForm.options.length > 0" class="space-y-2">
              <div
                v-for="(option, index) in questionForm.options"
                :key="index"
                class="flex flex-wrap sm:flex-nowrap items-center gap-2"
              >
                <span class="order-1 w-8 h-8 flex-shrink-0 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200 text-sm font-bold flex items-center justify-center" aria-hidden="true">{{ String.fromCharCode(65 + index) }}</span>
                <input
                  v-model="option.option_text"
                  type="text"
                  class="w-[calc(100%-2.5rem)] sm:w-auto sm:flex-1 order-2 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
                  :placeholder="`Option ${String.fromCharCode(65 + index)}`"
                >
                <label class="flex items-center order-3">
                  <input
                    v-model="option.is_correct"
                    type="checkbox"
                    class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                    @change="onlyOneCorrect(index)"
                  >
                  <span class="ml-1 text-sm text-gray-700 dark:text-gray-300">Correct</span>
                </label>
                <button
                  @click="removeOption(index)"
                  class="order-4 p-2 min-w-[40px] min-h-[40px] flex items-center justify-center text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg transition-colors"
                >
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                  </svg>
                </button>
              </div>
            </div>
            <p v-else class="text-sm text-gray-500 dark:text-gray-400 italic">No options added. Click "Add Option" to add choices.</p>
          </div>
        </div>

        <!-- Cancel on its own; every other button keeps the question first, then does what it says -->
        <div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-2.5 px-[max(1rem,calc((100%-1400px)/2+2rem))] py-3 border-t border-gray-200 dark:border-gray-700 flex-shrink-0">
          <button type="button" class="order-last sm:order-first h-11 px-4 rounded-xl text-sm font-semibold text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700/60 transition-colors" @click="closeQuestionModal">Cancel</button>
          <span v-if="!editingQuestion && addedInRow > 0" class="self-center text-sm font-medium text-emerald-700 dark:text-emerald-300" role="status">
            ✓ {{ addedInRow }} {{ addedInRow === 1 ? 'question' : 'questions' }} added - keep going
          </span>
          <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 sm:gap-2.5 sm:ml-auto">
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-plain" title="Keep this question and see the assessment as a learner will" @click="saveAndFinish('preview')">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.5 12C3.7 8 7.5 5 12 5s8.3 3 9.5 7c-1.2 4-5 7-9.5 7s-8.3-3-9.5-7z" /></svg>{{ previewing ? 'Opening…' : 'Save & preview' }}
            </button>
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-plain" title="Keep this question and save the assessment" @click="saveAndFinish('draft')">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3h11l3 3v13a2 2 0 01-2 2H7a2 2 0 01-2-2V3zM8 3v5h7V3M8 21v-7h8v7" /></svg>{{ saving ? 'Saving…' : 'Save & draft' }}
            </button>
            <button v-if="!editingQuestion" type="button" :disabled="footerBusy" class="q-foot-btn q-foot-soft" title="Keep this question and start the next one of the same type" @click="saveAndFinish('another')">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" /></svg>Save &amp; add another
            </button>
            <button type="button" :disabled="footerBusy" class="q-foot-btn q-foot-main" :class="{ 'col-span-2': editingQuestion }" title="Keep this question and publish the assessment to learners" @click="saveAndFinish('publish')">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12l14-7-5 14-3-6-6-1z" /></svg>{{ publishing ? 'Publishing…' : 'Save & publish' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Preview Modal -->
    <div v-if="showPreviewModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-start justify-center z-50 overflow-y-auto p-0 sm:p-4">
      <div class="bg-white dark:bg-gray-800 rounded-none sm:rounded-2xl shadow-2xl p-4 sm:p-6 max-w-4xl w-full min-h-full sm:min-h-0 sm:my-8">
        <div class="flex items-center justify-between mb-4 sm:mb-6 gap-2">
          <h2 class="text-lg sm:text-2xl font-semibold text-gray-900 dark:text-white break-words">Assignment Preview</h2>
          <button
            @click="showPreviewModal = false"
            class="p-2 flex-shrink-0 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
          >
            <svg class="w-6 h-6 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>

        <!-- Assignment Details -->
        <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 sm:p-6 mb-4 sm:mb-6">
          <h3 class="text-lg sm:text-xl font-bold text-gray-900 dark:text-white mb-2 break-words">{{ form.title }}</h3>
          <p v-if="form.description" class="text-gray-600 dark:text-gray-400 mb-4 break-words">{{ form.description }}</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
              <span class="text-gray-500 dark:text-gray-400">Type:</span>
              <span class="ml-2 text-gray-900 dark:text-white font-medium">{{ form.type }}</span>
            </div>
            <div>
              <span class="text-gray-500 dark:text-gray-400">Total Marks:</span>
              <span class="ml-2 text-gray-900 dark:text-white font-medium">{{ form.total_marks }}</span>
            </div>
            <div>
              <span class="text-gray-500 dark:text-gray-400">Due Date:</span>
              <span class="ml-2 text-gray-900 dark:text-white font-medium">{{ form.due_date ? new Date(form.due_date).toLocaleDateString() : 'Not set' }}</span>
            </div>
            <div>
              <span class="text-gray-500 dark:text-gray-400">Duration:</span>
              <span class="ml-2 text-gray-900 dark:text-white font-medium">{{ form.duration_minutes ? form.duration_minutes + ' minutes' : 'Not set' }}</span>
            </div>
          </div>
          <div v-if="form.instructions" class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-600">
            <h4 class="font-medium text-gray-900 dark:text-white mb-2">Instructions</h4>
            <p class="text-gray-600 dark:text-gray-400 text-sm whitespace-pre-line">{{ form.instructions }}</p>
          </div>
        </div>

        <!-- Questions Preview -->
        <div class="space-y-6">
          <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Questions ({{ questions.length }})</h3>
          <div v-if="questions.length === 0" class="text-center py-8 text-gray-500 dark:text-gray-400">
            No questions added yet
          </div>
          <div v-else class="space-y-4">
            <div
              v-for="(question, index) in questions"
              :key="question.id"
              class="border border-gray-200 dark:border-gray-700 rounded-lg p-3 sm:p-4 bg-white dark:bg-gray-800"
            >
              <div class="flex items-start gap-3">
                <span class="flex-shrink-0 w-8 h-8 bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-400 rounded-full flex items-center justify-center font-medium">
                  {{ index + 1 }}
                </span>
                <div class="flex-1 min-w-0">
                  <!-- Scenario Question -->
                  <div v-if="question.question_type === 'scenario'">
                    <div v-if="question.scenario_text" class="mb-4 overflow-x-auto">
                      <div class="text-gray-900 dark:text-white text-justify break-words [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.scenario_text)"></div>
                    </div>
                  </div>
                  <!-- Regular Question -->
                  <div v-else class="overflow-x-auto">
                    <div class="text-gray-900 dark:text-white font-medium mb-2 break-words [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.question_text)"></div>
                    <!-- Options for objective questions -->
                    <div v-if="question.options && question.options.length > 0" class="mt-3 space-y-2">
                      <div
                        v-for="(option, optIndex) in question.options"
                        :key="optIndex"
                        class="flex items-center gap-2 flex-wrap"
                      >
                        <span class="text-gray-500 dark:text-gray-400">{{ String.fromCharCode(65 + Number(optIndex)) }}.</span>
                        <span class="text-gray-700 dark:text-gray-300 break-words">{{ option.option_text }}</span>
                        <span v-if="option.is_correct" class="text-xs bg-green-100 dark:bg-green-900 text-green-600 dark:text-green-400 px-2 py-1 rounded">Correct</span>
                      </div>
                    </div>
                  </div>
                  <!-- The uploaded question paper, as learners will see it -->
                  <div v-if="questionPdfOf(question)" class="mt-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">Question paper (PDF)</p>
                    <div class="max-h-[70vh] overflow-y-auto border border-gray-200 dark:border-gray-600 rounded-lg">
                      <PdfAnnotationViewer :pdf-url="questionPdfOf(question)!" mode="readonly" readonly />
                    </div>
                  </div>
                  <div class="mt-3 flex items-center flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                    <span>Type: {{ question.question_type }}</span>
                    <span>Marks: {{ fmtMarks(question.marks) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 sm:gap-4 mt-6 pt-4 sm:pt-6 border-t border-gray-200 dark:border-gray-700">
          <button
            @click="showPreviewModal = false"
            class="w-full sm:w-auto px-4 py-2.5 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
          >
            Close
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { safeHtml } from '@/utils/safeHtml'
import { fmtMarks } from '@/utils/marks'
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import axios from 'axios'
import CKEditor from '@/components/teacher/CKEditor.vue'
import PracticalWorkspace from '@/components/practical/PracticalWorkspace.vue'
import { PRACTICAL_APPS, practicalInfo } from '@/components/practical/apps'
import AoiScenarioSuggest from '@/components/assignment/AoiScenarioSuggest.vue'
import MarkingGuideField from '@/components/assignment/MarkingGuideField.vue'
import { scenarioHtml, markingGuideJson, type AoiSuggestion } from '@/utils/aoiDraft'
import ItemPickerModal from '@/components/enotes/ItemPickerModal.vue'
import McqBulkImport from '@/components/assignment/McqBulkImport.vue'
import { takeAiQuestions, type AiQuestions } from '@/utils/tusomeAi'
import type { ImportedMcq } from '@/utils/mcqImport'
import { fetchPaper, toAssessmentQuestion } from '@/utils/itemBankQuestions'
import PdfAnnotationViewer from '@/components/assignment/PdfAnnotationViewer.vue'
import SupportFiles from '@/components/assignment/SupportFiles.vue'
import type { AssignmentQuestion, QuestionType, Subject, ResponseType, AttachmentType } from '@/types'
import type { ClassTarget } from '@/components/teacher/TeacherClassSelector.vue'
import type { Construct, ConstructTopicOption } from '@/types/construct'
import { resolveAssetUrl } from '@/utils/url'
import { useConfirmStore } from '@/stores/confirm'
import { useAuthStore } from '@/stores/auth'

interface QuestionOption {
  option_text: string
  is_correct: boolean
}

interface SubQuestion {
  id: number
  question_text: string
  marks: number
  display_order: number
  marking_guide?: string | null
}

interface QuestionForm {
  id: number
  question_type: QuestionType
  question_text: string
  scenario_title?: string
  scenario_description?: string
  scenario_image?: string
  scenario_text: string
  marks: number
  display_order: number
  allow_drawing: boolean
  options: QuestionOption[]
  sub_questions?: SubQuestion[]
  // what earns the marks, for teachers only (optional)
  marking_guide?: string | null
  response_type: ResponseType
  attachment_path?: string
  attachment_type: AttachmentType
  // Set automatically by openAddQuestionForGroup() (or carried over from the loaded question when
  // editing) - never a field the teacher picks inside this modal itself.
  curriculum_topic_id?: number
  learning_outcome_id?: number
  // Transient - a PDF picked in this modal but not yet uploaded (the question may not have a
  // real id yet). Uploaded via uploadQuestionPdf() once the question is persisted in
  // syncQuestions(), then cleared - never sent as part of the JSON question payload itself.
  pdfFile?: File | null
  // An ICT practical (components/practical): the app, its saved starting file, and - transient,
  // uploaded in syncQuestions() like pdfFile - a starting file made here, or its removal
  practical_app?: string | null
  practical_starter_path?: string | null
  practicalStarter?: Blob | null
  removeStarter?: boolean
  // Transient, like pdfFile: support files picked for this question (uploaded in syncQuestions()
  // once it has a real id), and saved ones the teacher removed
  supportUploads?: File[]
  supportRemoveIds?: number[]
}

const router = useRouter()
const route = useRoute()
const confirmDialog = useConfirmStore()

const API_BASE = '/api'

const isEdit = computed(() => !!route.params.id)
const isPreview = computed(() => route.query.preview === 'true')

const toast = ref<{ type: 'success' | 'error'; message: string } | null>(null)
let toastTimeout: number | null = null
function showToast(type: 'success' | 'error', message: string) {
  toast.value = { type, message }
  if (toastTimeout) clearTimeout(toastTimeout)
  toastTimeout = window.setTimeout(() => { toast.value = null }, 4000)
}

const form = ref({
  title: '',
  description: '',
  type: 'mixed' as const,
  total_marks: 0, // auto-derived from question marks - see the calculatedMarks watcher
  due_date: '',
  instructions: '',
  category: '',
  open_at: '',
  duration_minutes: null as number | null,
  pass_mark: null as number | null,
  allow_late_submission: true,
  attempts_allowed: 1,
  shuffle_questions: false,
  shuffle_options: false,
  show_marks_immediately: false,
  show_answers_after_submission: false,
  no_paste: false,
  allow_save_resume: true,
  academic_year: '',
  subject_id: null as number | null,
  classTarget: { scope: 'stream', class_id: null, class_group_name: null } as ClassTarget,
  assessment_category: null as 'LOA' | 'AOI' | 'EOC' | null,
  academic_year_id: null as number | null,
  term_id: null as number | null,
  enote_topic_id: null as number | null,
  // An AOI's marking guide (JSON: { kind: 'aoi_marking_guide', title, criteria }), from a suggested
  // scenario - shown beside the work when marking (AssignmentSubmissions)
  rubric: null as string | null
})

const questions = ref<AssignmentQuestion[]>([])
// Existing (server-side) question ids removed via deleteQuestion() during this editing
// session - staged locally and only actually deleted from the backend on the next save.
const deletedQuestionIds = ref<number[]>([])
const saving = ref(false)
const publishing = ref(false)

// Every subject the teacher has, in all their departments
const subjects = ref<(Subject & { department_name?: string | null; is_ict?: boolean })[]>([])
const subjectLabel = (s: (typeof subjects.value)[number]) =>
  s.department_name && s.department_name !== s.name && subjects.value.some(o => o.department_id !== s.department_id)
    ? `${s.name} (${s.department_name})` : s.name
const academicYears = ref<any[]>([])
const loadingSubjects = ref(false)
const loadingAcademicYears = ref(false)

// Optional eNote topic link - lets the reader offer a direct "Attempt Assessment" quick-link once
// a student finishes reading that topic. Scoped to the assignment's own subject only (not also
// class), since the assignment can target several class-streams at once and a topic set to "all
// streams" of a subject already appears to every one of them anyway.
const enoteTopics = ref<{ id: number; title: string }[]>([])
const loadingEnoteTopics = ref(false)
watch(() => form.value.subject_id, async (subjectId) => {
  enoteTopics.value = []
  if (!subjectId) return
  loadingEnoteTopics.value = true
  try {
    const res = await axios.get(`${API_BASE}/teacher/enotes/topics`, { params: { subject_id: subjectId, limit: 200 } })
    enoteTopics.value = res.data.data.topics
    if (form.value.enote_topic_id && !enoteTopics.value.some(t => t.id === form.value.enote_topic_id)) {
      form.value.enote_topic_id = null
    }
  } catch {
    // Non-critical - the picker just shows empty; the teacher can still save without a link.
  } finally {
    loadingEnoteTopics.value = false
  }
}, { immediate: true })

// Class-Stream is a checkbox multi-select (one assignment can be visible to more than one
// stream) rather than the single/all-streams TeacherClassSelector - `form.classTarget` is kept in
// sync from this selection purely so every existing piece of code that already reads
// classTarget.scope/class_id/class_group_name (curriculum lookups, the create/update/publish
// payloads) keeps working unchanged; the FULL checked list is what actually drives visibility,
// synced separately via syncAssignmentClasses() to /teacher/assignments/{id}/classes.
interface ClassStreamOption { id: number; name: string; level: string; stream_name: string | null }
const availableClasses = ref<ClassStreamOption[]>([])
const loadingClasses = ref(false)
const classChecked = ref<Record<number, boolean>>({})

const classGroups = computed(() => {
  const map = new Map<string, { name: string; level: string; streams: ClassStreamOption[] }>()
  for (const cls of availableClasses.value) {
    const key = `${cls.name}|${cls.level}`
    if (!map.has(key)) map.set(key, { name: cls.name, level: cls.level, streams: [] })
    map.get(key)!.streams.push(cls)
  }
  return Array.from(map.values())
})

const selectedClassIds = computed(() => Object.entries(classChecked.value).filter(([, v]) => v).map(([id]) => Number(id)))

// Curriculum alignment (LOA/AOI/EOC) only ever scopes to ONE class (the first checked stream -
// see the classTarget watcher below), so letting a teacher check streams across different classes
// would silently misalign the curriculum data from the visibility list. Once any stream in a class
// is checked, the other classes disappear from the dropdown until it's cleared - streams WITHIN
// the same class stay multi-selectable.
const visibleClassGroups = computed(() => {
  const activeGroup = classGroups.value.find(g => g.streams.some(s => classChecked.value[s.id]))
  return activeGroup ? [activeGroup] : classGroups.value
})

// Dropdown UI: a closed button showing a summary, opening into the checkbox list on click -
// same interaction pattern as TeacherClassSelector, just multi-select instead of single.
const classDropdownOpen = ref(false)
const classDropdownRef = ref<HTMLElement | null>(null)

const classDropdownLabel = computed(() => {
  const ids = new Set(selectedClassIds.value)
  if (ids.size === 0) return 'Select class-stream(s)'

  const labels: string[] = []
  for (const group of classGroups.value) {
    if (group.streams.length > 0 && group.streams.every(s => ids.has(s.id))) {
      labels.push(`${group.name} (All Streams)`)
      for (const s of group.streams) ids.delete(s.id)
    }
  }
  for (const group of classGroups.value) {
    for (const s of group.streams) {
      if (ids.has(s.id)) labels.push(`${group.name} - ${s.stream_name || 'N/A'}`)
    }
  }
  return labels.join(', ')
})

const onClassDropdownClickOutside = (event: MouseEvent) => {
  if (classDropdownRef.value && !classDropdownRef.value.contains(event.target as Node)) {
    classDropdownOpen.value = false
  }
}

onMounted(() => document.addEventListener('click', onClassDropdownClickOutside))
onUnmounted(() => document.removeEventListener('click', onClassDropdownClickOutside))

const toggleAllStreamsInGroup = (group: { streams: ClassStreamOption[] }, checked: boolean) => {
  for (const s of group.streams) {
    if (checked) classChecked.value[s.id] = true
    else delete classChecked.value[s.id]
  }
  // Checking "All Streams" selects everything in this group at once - there's nothing left to
  // pick, so close the dropdown automatically instead of making the teacher click away. Unchecking
  // it (going back to none/partial) leaves the dropdown open since they're likely about to pick
  // individual streams instead.
  if (checked) classDropdownOpen.value = false
}

// The classes are the ones taking the chosen subject. A teacher of several subjects is in the
// department of each, so choosing a subject of another department brings that one's classes.
const subjectDepartment = computed(() => subjects.value.find(s => s.id === Number(form.value.subject_id))?.department_id ?? null)
let classesRequest: { department: number | null; done: Promise<void> } | null = null

const loadClasses = (): Promise<void> => {
  const department = subjectDepartment.value
  if (!classesRequest || classesRequest.department !== department) {
    classesRequest = { department, done: fetchClasses(department) }
  }
  return classesRequest.done
}

const fetchClasses = async (department: number | null) => {
  loadingClasses.value = true
  // another subject may be chosen before this answers
  const current = () => !classesRequest || classesRequest.department === department
  try {
    const response = await axios.get(`${API_BASE}/teacher/classes`, { params: department ? { subject_id: form.value.subject_id } : {} })
    if (response.data.success && current()) {
      availableClasses.value = response.data.data
      // ...nor a teacher with one class-stream
      if (!isEdit.value && !selectedClassIds.value.length && availableClasses.value.length === 1) {
        classChecked.value[availableClasses.value[0].id] = true
      }
    }
  } catch (err) {
    console.error('Failed to load classes:', err)
    if (current()) classesRequest = null
  } finally {
    if (current()) loadingClasses.value = false
  }
}

watch(subjectDepartment, async (department) => {
  if (!department) return
  await loadClasses()
  if (subjectDepartment.value !== department || !classesRequest) return
  // a stream ticked before that doesn't take this subject can't be given its work
  const taking = new Set(availableClasses.value.map(c => Number(c.id)))
  for (const id of selectedClassIds.value) if (!taking.has(id)) delete classChecked.value[id]
})

// Keeps the legacy single-value classTarget (still used by curriculum lookups and the
// create/update/publish payloads) pointed at the first checked stream.
watch(selectedClassIds, (ids) => {
  form.value.classTarget = { scope: 'stream', class_id: ids[0] ?? null, class_group_name: null }
}, { immediate: true })

const syncAssignmentClasses = async (assignmentId: number | string) => {
  if (selectedClassIds.value.length === 0) return
  await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/classes`, { class_ids: selectedClassIds.value })
}

// --- LOA/AOI/EOC curriculum alignment (optional) - reuses the exact same admin-authored
// curriculum data and cascading endpoint eNotes uses (Teacher/ENoteCurriculumController), scoped
// to this assignment's own fixed Subject + Class-Stream (chosen above in Target Audience). ---
const ASSESSMENT_CATEGORIES = [
  { value: 'LOA' as const, label: 'Learning Outcome Assessment', description: 'Assess specific learning outcomes from a topic.' },
  { value: 'AOI' as const, label: 'Activity of Integration', description: 'Assess learners across one or several topics.' },
  { value: 'EOC' as const, label: 'Elements of Construct', description: 'Assess topics organized under a Theme/Branch.' }
]

interface CurriculumMetaOption { id: number; name: string }
interface CurriculumClassStreamMetaOption { id: number; display_name: string }
interface CurriculumTopicMetaOption { id: number; topic: string }
interface CurriculumMeta {
  subjects: CurriculumMetaOption[]
  academic_years: CurriculumMetaOption[]
  class_streams: CurriculumClassStreamMetaOption[]
  terms: CurriculumMetaOption[]
  themes: string[]
  topics: CurriculumTopicMetaOption[]
}
interface LoaTopicDetail {
  competence: string
  learning_outcomes: { id: number; learning_outcome: string; order_number: number }[]
}

const curriculumMeta = ref<CurriculumMeta | null>(null)
const curriculumSelection = ref({
  academic_year_id: '' as number | '',
  term_id: '' as number | '',
  theme_branch: '',
  curriculum_topic_id: '' as number | ''
})

// Where the topic comes from can differ from the class and term being assessed - a teacher
// catching up on an S.5 topic in S.6, or working ahead. topicClassId '' = the class being assessed;
// topicYearPicked = the teacher chose the topic's year (otherwise it follows the assessment's year).
const topicClassId = ref<number | ''>('')
const topicYearPicked = ref(false)
const topicClass = computed(() => topicClassId.value || form.value.classTarget.class_id || '')
const topicClassListed = computed(() => (curriculumMeta.value?.class_streams || []).some(c => c.id === topicClass.value))

// The term this assessment counts in - its marks and report cards. By default the current term.
interface TermOption { id: number; name: string; academic_year_id: number; academic_year: string; is_current: number | string }
const allTerms = ref<TermOption[]>([])
const countsInTermId = ref<number | ''>('')
const countsInTerms = computed(() => allTerms.value.filter(t => String(t.academic_year) === String(form.value.academic_year)))
const countsInYearId = computed(() => allTerms.value.find(t => t.id === countsInTermId.value)?.academic_year_id ?? null)

const defaultCountsIn = () => {
  if (countsInTerms.value.some(t => t.id === countsInTermId.value)) return
  const list = countsInTerms.value
  countsInTermId.value = (list.find(t => Number(t.is_current)) ?? list[list.length - 1])?.id ?? ''
}
const loadTerms = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/report-cards/terms`)
    if (response.data.success) allTerms.value = response.data.data.terms || []
  } catch (err) {
    console.error('Failed to load terms:', err)
  }
}
watch([() => form.value.academic_year, allTerms], () => { if (allTerms.value.length) defaultCountsIn() })

// A plain line saying where the topic comes from, when it is not this class's topic for this term
// Where the topic comes from when it is not this class's topic for this term ("S.6, Term 1, 2026")
const topicFrom = computed(() => {
  const sel = curriculumSelection.value
  if (!sel.term_id || !curriculumMeta.value) return ''
  const yearName = curriculumMeta.value.academic_years.find(y => y.id === Number(sel.academic_year_id))?.name ?? ''
  const termName = curriculumMeta.value.terms.find(t => t.id === Number(sel.term_id))?.name ?? ''
  const className = curriculumMeta.value.class_streams.find(c => c.id === topicClass.value)?.display_name ?? ''
  const counts = allTerms.value.find(t => t.id === countsInTermId.value)
  const otherClass = !!topicClassId.value && topicClassId.value !== form.value.classTarget.class_id
  const otherYear = !!yearName && String(yearName) !== String(form.value.academic_year)
  const otherTerm = !!counts && Number(sel.term_id) !== counts.id
  if (!otherClass && !otherYear && !otherTerm) return ''
  return [className, termName, yearName].filter(Boolean).join(', ')
})
const topicSourceNote = computed(() => {
  if (!topicFrom.value) return ''
  const counts = allTerms.value.find(t => t.id === countsInTermId.value)
  return `A topic from ${topicFrom.value}${counts ? ` - its marks count in ${counts.name}, ${counts.academic_year}` : ''}. It shows on the class's Learning Map after their own topics.`
})

// Counts in and Topic from fold to one line saying what they are - opened with Change, folded
// again with Done; open by themselves only while something still has to be chosen
const topicSourceOpen = ref(false)
const showTopicSource = computed(() => topicSourceOpen.value || !countsInTermId.value
  || !curriculumSelection.value.term_id || curriculumMissingYear.value)
const topicSourceSummary = computed(() => {
  const counts = allTerms.value.find(t => t.id === countsInTermId.value)
  return counts ? `Counts in ${counts.name}, ${counts.academic_year} · a topic from ${topicFrom.value || 'this class and term'}` : ''
})

// A new assessment's topic term starts as the term it counts in - the usual case - so the
// categories show at once instead of waiting for the teacher to pick a term
const defaultTopicTerm = () => {
  const terms = curriculumMeta.value?.terms
  if (isEdit.value || createdId.value || curriculumSelection.value.term_id || !terms?.length) return
  const counts = allTerms.value.find(t => t.id === countsInTermId.value)
  const match = counts && terms.find(t => t.name === counts.name)
  if (!match) return
  curriculumSelection.value.term_id = match.id
  onCurriculumStepChange('term_id')
}
watch([() => curriculumMeta.value?.terms, countsInTermId], defaultTopicTerm)

// Only one theme/branch to choose from: choose it
watch(() => [curriculumMeta.value?.themes, form.value.assessment_category], () => {
  const themes = curriculumMeta.value?.themes
  if (form.value.assessment_category !== 'LOA' || curriculumSelection.value.theme_branch || themes?.length !== 1) return
  curriculumSelection.value.theme_branch = themes[0]
  onCurriculumStepChange('theme_branch')
})

const clearTopicChoice = () => {
  curriculumSelection.value.term_id = ''
  curriculumSelection.value.theme_branch = ''
  curriculumSelection.value.curriculum_topic_id = ''
  selectedTopicIds.value = {}
  loaTopicDetail.value = null
  selectedLearningOutcomeIds.value = {}
}
const onTopicYearChange = async () => {
  topicYearPicked.value = true
  clearTopicChoice()
  await loadCurriculumMeta()
}
const onTopicClassChange = async (classId: number) => {
  topicClassId.value = classId === form.value.classTarget.class_id ? '' : classId
  clearTopicChoice()
  await loadCurriculumMeta()
}
// Picking another class to assess starts the topic over from that class
watch(() => form.value.classTarget.class_id, () => {
  topicClassId.value = ''
  topicYearPicked.value = false
})
const loaTopicDetail = ref<LoaTopicDetail | null>(null)
const selectedLearningOutcomeIds = ref<Record<number, boolean>>({})
const selectedTopicIds = ref<Record<number, boolean>>({})
// Which curriculum group (Topic, and for LOA which Learning Outcome) the question modal should
// silently attach the next-saved question to - set by openAddQuestionForGroup(), read by
// saveQuestion(). Null for the plain/legacy "Add Question" flow (no category selected).
const pendingQuestionContext = ref<{ curriculum_topic_id: number | null; learning_outcome_id: number | null; label: string } | null>(null)

const showAddQuestionModal = ref(false)
const editingQuestion = ref<AssignmentQuestion | null>(null)
// the question's text box: taller on taller screens
const viewportHeight = ref(typeof window !== 'undefined' ? window.innerHeight : 800)
const onViewportResize = () => { viewportHeight.value = window.innerHeight }
if (typeof window !== 'undefined') window.addEventListener('resize', onViewportResize)
onUnmounted(() => window.removeEventListener('resize', onViewportResize))
const questionEditorHeight = computed(() => Math.round(Math.min(560, Math.max(160, viewportHeight.value * 0.32))))

// ---- ICT practicals (components/practical) ----
const isIct = computed(() => {
  const chosen = subjects.value.find(s => s.id === Number(form.value.subject_id))
  return chosen ? !!chosen.is_ict : subjects.value.some(s => s.is_ict)
})
const PRACTICAL_APP_LIST = Object.values(PRACTICAL_APPS)
const questionKind = computed({
  // one "Multiple Choice" kind: one or several correct answers is chosen with the answers (mcqMode)
  get: () => (questionForm.value.practical_app ? 'practical'
    : questionForm.value.question_type === 'multiple_choice_multiple' ? 'multiple_choice_single'
    : questionForm.value.question_type),
  set: (v: string) => {
    if (v === 'multiple_choice_single' && questionForm.value.question_type === 'multiple_choice_multiple' && !questionForm.value.practical_app) return
    if (v === 'practical') {
      questionForm.value.question_type = 'essay'
      questionForm.value.practical_app ||= 'word'
    } else {
      questionForm.value.question_type = v as QuestionType
      questionForm.value.practical_app = null
    }
  }
})
const practicalAppInfo = computed(() => practicalInfo(questionForm.value.practical_app))
const hasPracticalStarter = computed(() => !!questionForm.value.practicalStarter || (!!questionForm.value.practical_starter_path && !questionForm.value.removeStarter))
const starterOpen = ref(false)
const starterUrl = ref<string | null>(null)
const starterSrc = computed(() => {
  if (starterUrl.value) URL.revokeObjectURL(starterUrl.value)
  starterUrl.value = questionForm.value.practicalStarter ? URL.createObjectURL(questionForm.value.practicalStarter) : null
  return starterUrl.value || (questionForm.value.removeStarter ? null : questionForm.value.practical_starter_path || null)
})
const setPracticalApp = (app: string) => {
  if (app === questionForm.value.practical_app) return
  // a starting file belongs to one app
  questionForm.value.practical_app = app
  questionForm.value.practicalStarter = null
  if (questionForm.value.practical_starter_path) questionForm.value.removeStarter = true
}
const keepPracticalStarter = async (blob: Blob) => {
  questionForm.value.practicalStarter = blob
  questionForm.value.removeStarter = false
}
const removePracticalStarter = () => {
  questionForm.value.practicalStarter = null
  questionForm.value.removeStarter = true
}
const questionForm = ref<QuestionForm>({
  id: 0,
  question_type: 'scenario',
  question_text: '',
  scenario_title: '',
  scenario_description: '',
  scenario_image: '',
  scenario_text: '',
  marks: 0, // typed by the teacher (required)
  display_order: 0,
  allow_drawing: false,
  options: [] as QuestionOption[],
  sub_questions: [] as SubQuestion[],
  response_type: 'text',
  attachment_path: undefined,
  attachment_type: 'none',
  pdfFile: null
})

const calculatedMarks = computed(() => {
  return questions.value.reduce((sum, q) => {
    // marks can come back from the API as a decimal-formatted string (e.g. "10.00"), and
    // JS's + operator concatenates rather than adds as soon as either side is a string -
    // Number(...) keeps this a real numeric sum instead of "010.00" style concatenation.
    let questionMarks = Number(q.marks)
    // Add sub-question marks for scenario questions
    const qWithSubs = q as any
    if (q.question_type === 'scenario' && qWithSubs.sub_questions && qWithSubs.sub_questions.length > 0) {
      questionMarks = qWithSubs.sub_questions.reduce((subSum: number, sq: SubQuestion) => subSum + Number(sq.marks), 0)
    }
    return sum + questionMarks
  }, 0)
})

// Total Marks is not something a teacher sets independently of the questions - each question
// already carries its own marks (set right where the question itself is added/edited), so the
// assignment's total is just their sum, always, automatically. Removes the entire class of "total
// marks doesn't match the questions" problem outright rather than making it easier to fix by
// hand - there's nothing left to fall out of sync.
watch(calculatedMarks, (sum) => {
  form.value.total_marks = sum
}, { immediate: true })

// Every assessment is scored out of 100, always - this is how a student's performance on a topic
// is measured across the app (report cards, analytics, ...), the same fixed scale regardless of
// how many questions an assessment happens to have. Rather than let a teacher build past 100 and
// then have to go back and rebalance every question's marks by hand, the marks input for whichever
// question they're currently adding/editing is capped to exactly what's left in that 100-point
// budget - there's no way to overshoot it in the first place.
const ASSIGNMENT_MARKS_CAP = 100

const questionMarksTotal = (q: { marks: number; question_type: string; sub_questions?: SubQuestion[] }): number => {
  if (q.question_type === 'scenario' && q.sub_questions && q.sub_questions.length > 0) {
    return q.sub_questions.reduce((sum, sq) => sum + Number(sq.marks), 0)
  }
  return Number(q.marks)
}

// The budget available to the question currently open in the Add/Edit modal - every *other*
// question's marks, subtracted from the 100-point cap. Excludes the question being edited from
// its own budget (otherwise its own already-counted marks would eat into the room left for it).
const remainingMarksBudget = computed(() => {
  const othersTotal = questions.value.reduce((sum, q) => {
    if (editingQuestion.value && q.id === editingQuestion.value.id) return sum
    return sum + questionMarksTotal(q as any)
  }, 0)
  return Math.max(0, ASSIGNMENT_MARKS_CAP - othersTotal)
})

// A scenario question's own marks are the sum of its sub-questions (see questionMarksTotal) -
// shown live next to the sub-question list itself, since capping each individual sub-question
// input's own max wouldn't account for what its siblings already use from the same shared budget.
const subQuestionsMarksTotal = computed(() => {
  return (questionForm.value.sub_questions || []).reduce((sum, sq) => sum + Number(sq.marks), 0)
})

// Read-only fields for the "Assessment Snapshot" sidebar - reuses state/computeds already
// defined above, no new data fetching.
const selectedSubjectName = computed(() => subjects.value.find(s => s.id === form.value.subject_id)?.name || '')
// Support files are for ICT assessments: the server says so once the assessment exists; before
// that, an ICT-looking subject shows the card (with "add a question first")
const looksIct = computed(() => /^ict|computer/i.test(selectedSubjectName.value))
const selectedConstructName = computed(() => eocConstructs.value.find(c => c.id === selectedConstructId.value)?.name || '')
const selectedConstructAO = computed(() => eocConstructs.value.find(c => c.id === selectedConstructId.value)?.assessment_objective || '')
const ASSESSMENT_CATEGORY_LABELS: Record<string, string> = {
  LOA: 'Learning Outcome Assessment',
  AOI: 'Activity of Integration',
  EOC: 'Elements of Construct'
}
// Each category gets its own accent (blue/violet/fuchsia) instead of one uniform indigo, so a
// teacher can tell LOA/AOI/EOC apart at a glance wherever they show up (category picker, snapshot).
const CATEGORY_ACTIVE_CLASSES: Record<string, string> = {
  LOA: 'border-indigo-600 bg-indigo-50 dark:bg-indigo-900/20',
  AOI: 'border-violet-600 bg-violet-50 dark:bg-violet-900/20',
  EOC: 'border-slate-600 bg-slate-50 dark:bg-slate-900/20'
}
const CATEGORY_TEXT_CLASSES: Record<string, string> = {
  LOA: 'text-indigo-600 dark:text-indigo-400',
  AOI: 'text-violet-600 dark:text-violet-400',
  EOC: 'text-slate-600 dark:text-slate-400'
}
const CATEGORY_ICON_BG: Record<string, string> = {
  LOA: 'bg-indigo-50 dark:bg-indigo-900/30',
  AOI: 'bg-violet-50 dark:bg-violet-900/30',
  EOC: 'bg-slate-50 dark:bg-slate-900/30'
}
// One glance icon per category on the picker cards - a graduation cap for a single Learning
// Outcome, stacked layers for combining several Topics, a verified-shield for a Construct.
const CATEGORY_ICON_PATH: Record<string, string> = {
  LOA: 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222',
  AOI: 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
  EOC: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'
}

const isObjectiveQuestion = computed(() => {
  return ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'].includes(questionForm.value.question_type)
})

// Every free-response question is auto-given this blank answer sheet server-side unless the
// teacher uploads their own (see Teacher\AssignmentController::addQuestion) - it must not be
// mistaken for a real teacher-uploaded question PDF when deciding what the "Remove"/"already
// attached" UI should show.
const DEFAULT_ANSWER_DOCUMENT_PATH = '/uploads/defaults/default_answer_sheet.pdf'

const hasQuestionPdf = computed(() => {
  if (questionForm.value.pdfFile) return true
  return questionForm.value.attachment_type === 'pdf' &&
    !!questionForm.value.attachment_path &&
    questionForm.value.attachment_path !== DEFAULT_ANSWER_DOCUMENT_PATH
})

// ---- Support files for one question (ICT: a zip of files for a practical, a starting workbook...)
// Saved ones come from the assessment's support files (those with this question_id); picked ones
// wait in questionForm.supportUploads until the question is saved (syncQuestionFiles)
const SUPPORT_ACCEPT = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.pub,.mdb,.accdb,.odt,.ods,.odp,.rtf,.txt,.csv,.zip,.rar,.7z,.jpg,.jpeg,.png,.gif,.webp'
const questionFiles = ref<{ id: number; question_id: number | null; file_path: string; original_name: string; file_size: number | null }[]>([])
const savedAssignmentId = computed(() => (isEdit.value ? (route.params.id as string) : createdId.value) || null)
const loadQuestionFiles = async () => {
  if (!savedAssignmentId.value) return
  try {
    const d = (await axios.get(`${API_BASE}/teacher/assignments/${savedAssignmentId.value}/resources`)).data.data
    questionFiles.value = (d.files || []).filter((f: any) => f.question_id)
  } catch { /* the list stays as it was */ }
}
// a question's saved support files, less any the teacher has removed but not saved yet
const filesOfQuestion = (q: any) => {
  const removed: number[] = q?.supportRemoveIds || []
  return questionFiles.value.filter(f => Number(f.question_id) === Number(q?.id) && !removed.includes(f.id))
}
// ICT practicals only (worked in Tusome's Word, Excel, PowerPoint or Access)
const showQuestionFiles = computed(() => !!questionForm.value.practical_app)
const savedFilesOfForm = computed(() => {
  const id = Number(questionForm.value.id)
  if (!id || id > 1000000) return []
  const removed = questionForm.value.supportRemoveIds || []
  return questionFiles.value.filter(f => Number(f.question_id) === id && !removed.includes(f.id))
})
const onQuestionFilesPicked = (e: Event) => {
  const input = e.target as HTMLInputElement
  const picked = Array.from(input.files || [])
  input.value = ''
  const ok = picked.filter(f => {
    if (f.size > 50 * 1024 * 1024) { showToast('error', `${f.name} is bigger than 50 MB`); return false }
    const ext = '.' + (f.name.split('.').pop() || '').toLowerCase()
    if (!SUPPORT_ACCEPT.split(',').includes(ext)) { showToast('error', `${f.name}: that kind of file can't be attached`); return false }
    return true
  })
  questionForm.value.supportUploads = [...(questionForm.value.supportUploads || []), ...ok]
}
const removePickedFile = (i: number) => { questionForm.value.supportUploads?.splice(i, 1) }
const removeSavedFile = (id: number) => {
  questionForm.value.supportRemoveIds = [...(questionForm.value.supportRemoveIds || []), id]
}
const fileSize = (b: number | null | undefined) => (!b ? '' : b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`)

// every kind of question but an ICT practical (worked in Tusome's Office apps) can be a PDF paper
const canAttachQuestionPdf = computed(() => !questionForm.value.practical_app)

// A question's uploaded PDF paper (not the blank answer sheet): the saved file, or the one picked
// for a question not saved yet. Shown in the list (and the preview) the way learners see it.
const pdfFileUrls = new WeakMap<File, string>()
const questionPdfOf = (q: any): string | null => {
  if (q?.practical_app) return null
  const file: File | null | undefined = q?.pdfFile
  if (file) {
    let url = pdfFileUrls.get(file)
    if (!url) { url = URL.createObjectURL(file); pdfFileUrls.set(file, url) }
    return url
  }
  const path = q?.attachment_path as string | undefined
  if (q?.attachment_type !== 'pdf' || !path || path === DEFAULT_ANSWER_DOCUMENT_PATH) return null
  return resolveAssetUrl(path)
}
// which list questions have their PDF open (all of them on the preview page)
const shownPdfs = ref(new Set<string | number>())
const isPdfShown = (q: any) => isPreview.value || shownPdfs.value.has(q.id)
const togglePdf = (q: any) => {
  const s = new Set(shownPdfs.value)
  if (s.has(q.id)) s.delete(q.id); else s.add(q.id)
  shownPdfs.value = s
}

const questionPdfPreviewUrl = computed(() => {
  if (questionForm.value.pdfFile) return URL.createObjectURL(questionForm.value.pdfFile)
  if (questionForm.value.attachment_path) return resolveAssetUrl(questionForm.value.attachment_path)
  return null
})

const onQuestionPdfSelected = (e: Event) => {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  if (file.type !== 'application/pdf') {
    showToast('error', 'Please select a PDF file')
    return
  }
  questionForm.value.pdfFile = file
  // Signals intent to the backend before the actual upload happens (which needs a real question
  // id and so can only run after this question is created) - see addQuestion()'s $pdfPending check.
  questionForm.value.attachment_type = 'pdf'
}

const removeQuestionPdf = () => {
  questionForm.value.pdfFile = null
  // '' (not undefined) so it's still sent in the update payload and actually clears the
  // attachment server-side - see updateQuestion()'s isset()-based field handling.
  questionForm.value.attachment_path = ''
  questionForm.value.attachment_type = 'none'
}

const loadDropdownData = async () => {
  await loadAssignments()
  await loadAcademicYears()
  await loadTerms()
  await loadClasses()
}

const loadAssignments = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/assignments`, { params: { scope: 'all' } })
    if (response.data.success) {
      subjects.value = response.data.data.subjects
      // A teacher with one subject doesn't need to choose it
      if (!isEdit.value && !form.value.subject_id && subjects.value.length === 1) form.value.subject_id = subjects.value[0].id
    }
  } catch (err) {
    console.error('Failed to load assignments:', err)
  }
}

const loadAssignment = async () => {
  if (!isEdit.value) return
  
  try {
    const response = await axios.get(`${API_BASE}/teacher/assignments/${route.params.id}`)
    if (response.data.success) {
      const assignment = response.data.data
      loadedStatus.value = assignment.status || 'draft'

      // Populate form fields
      form.value = {
        title: assignment.title || '',
        description: assignment.description || '',
        type: assignment.type || 'mixed',
        total_marks: Number(assignment.total_marks) || 0, // overwritten by the calculatedMarks watcher once questions load below
        due_date: assignment.due_date || '',
        instructions: assignment.instructions || '',
        category: assignment.category || '',
        open_at: assignment.open_at || '',
        duration_minutes: assignment.duration_minutes || null,
        pass_mark: assignment.pass_mark || null,
        allow_late_submission: assignment.allow_late_submission ?? true,
        attempts_allowed: assignment.attempts_allowed || 1,
        shuffle_questions: assignment.shuffle_questions || false,
        shuffle_options: assignment.shuffle_options || false,
        show_marks_immediately: assignment.show_marks_immediately || false,
        show_answers_after_submission: assignment.show_answers_after_submission || false,
        no_paste: !!Number(assignment.no_paste),
        allow_save_resume: assignment.allow_save_resume ?? true,
        academic_year: assignment.academic_year || '',
        subject_id: assignment.subject_id || null,
        classTarget: assignment.class_group_name
          ? { scope: 'all_streams', class_id: null, class_group_name: assignment.class_group_name }
          : { scope: 'stream', class_id: assignment.class_id || null, class_group_name: null },
        enote_topic_id: assignment.enote_topic_id || null,
        rubric: assignment.rubric ? (typeof assignment.rubric === 'string' ? assignment.rubric : JSON.stringify(assignment.rubric)) : null,
        assessment_category: assignment.assessment_category || null,
        academic_year_id: assignment.academic_year_id || null,
        term_id: assignment.term_id || null
      }
      curriculumSelection.value.academic_year_id = assignment.academic_year_id || ''
      curriculumSelection.value.term_id = assignment.term_id || ''
      // The term it counts in; the topic's own class/year/term are restored from its topic below
      countsInTermId.value = assignment.term_id || ''

      // Pre-check whichever Class-Stream(s) this assignment is already visible to: the new
      // multi-class list if any rows exist there, else fall back to the legacy single class_id /
      // class_group_name ("All Streams" - check every stream of that class level).
      await nextTick()
      await loadClasses()
      classChecked.value = {}
      try {
        const classesResponse = await axios.get(`${API_BASE}/teacher/assignments/${route.params.id}/classes`)
        const extraClasses = classesResponse.data.success ? classesResponse.data.data.classes : []
        if (extraClasses.length > 0) {
          for (const c of extraClasses) classChecked.value[c.class_id] = true
        } else if (assignment.class_group_name) {
          for (const cls of availableClasses.value) {
            if (cls.name === assignment.class_group_name) classChecked.value[cls.id] = true
          }
        } else if (assignment.class_id) {
          classChecked.value[assignment.class_id] = true
        }
      } catch (err) {
        console.error('Failed to load assignment class list:', err)
      }

      // Load questions if available
      if (assignment.questions && Array.isArray(assignment.questions)) {
        questions.value = assignment.questions.map((q: any) => ({
          ...q,
          // the server sends "correct" as 1 / 0 - a tick box only shows true as ticked
          options: (q.options || []).map((o: any) => ({ ...o, is_correct: Number(o.is_correct) === 1 || o.is_correct === true }))
        }))
      }

      // Reconstruct the curriculum scope UI (selected Topic(s)/Learning Outcome(s)) from what was
      // actually saved, so reopening a draft doesn't lose the teacher's earlier selections.
      if (assignment.assessment_category) {
        await loadCurriculumMeta()
        try {
          const curriculumResponse = await axios.get(`${API_BASE}/teacher/assignments/${route.params.id}/curriculum`)
          if (curriculumResponse.data.success) {
            const { topics, learning_outcomes, construct_id } = curriculumResponse.data.data
            // Where the topic comes from - another class, year or term when the teacher was
            // catching up or working ahead
            const source = topics[0]
            if (source?.term_id) {
              topicYearPicked.value = true
              topicClassId.value = Number(source.class_id) === form.value.classTarget.class_id ? '' : Number(source.class_id)
              curriculumSelection.value.academic_year_id = Number(source.academic_year_id)
              curriculumSelection.value.term_id = Number(source.term_id)
              await loadCurriculumMeta()
            }
            if (assignment.assessment_category === 'LOA' && topics.length > 0) {
              // Re-applied (not just relied on from earlier in this function) - the
              // loadCurriculumMeta() calls around this block each hand curriculumMeta.value a
              // fresh array, and syncCurriculumAcademicYear()'s watcher reacts to that by
              // clearing term_id/theme_branch/curriculum_topic_id whenever it judges the academic
              // year "changed" - a false positive was silently wiping the term this same restore
              // had just set. Setting it again here, once everything above has settled, is what
              // actually survives.
              curriculumSelection.value.term_id = source?.term_id ? Number(source.term_id) : (assignment.term_id || '')
              curriculumSelection.value.theme_branch = topics[0].theme_branch
              curriculumSelection.value.curriculum_topic_id = topics[0].id
              await loadCurriculumMeta()
              await onLoaTopicChosen()
              for (const lo of learning_outcomes) {
                selectedLearningOutcomeIds.value[lo.learning_outcome_id] = true
              }
            } else if (assignment.assessment_category === 'EOC' && construct_id) {
              // selectEocConstruct() fetches the construct's topics (re-scoped to this
              // assignment's own class_id) and repopulates eocConstructTopics/selectedTopicIds
              // itself - the raw `topics` list from this endpoint isn't needed for EOC's restore.
              await selectEocConstruct(construct_id)
            } else {
              selectedTopicIds.value = {}
              for (const t of topics) {
                selectedTopicIds.value[t.id] = true
              }
            }
          }
        } catch (err) {
          console.error('Failed to load existing curriculum linkage:', err)
        }
      }
    }
  } catch (err: any) {
    console.error('Failed to load assignment:', err)
    showToast('error', err.response?.data?.message || 'Failed to load assignment')
  }
}

const loadAcademicYears = async () => {
  try {
    loadingAcademicYears.value = true
    const response = await axios.get(`${API_BASE}/teacher/classes/academic-years`, { params: { scope: 'all' } })
    if (response.data.success) {
      academicYears.value = response.data.data
      // Set default to current year if available
      const currentYear = new Date().getFullYear().toString()
      if (academicYears.value.some((y: any) => y.academic_year === currentYear)) {
        form.value.academic_year = currentYear
      } else if (academicYears.value.length > 0) {
        form.value.academic_year = academicYears.value[0].academic_year
      }
    }
  } catch (err) {
    console.error('Failed to load academic years:', err)
  } finally {
    loadingAcademicYears.value = false
  }
}

const loadCurriculumMeta = async () => {
  if (!form.value.subject_id || !form.value.classTarget.class_id) {
    curriculumMeta.value = null
    return
  }
  try {
    const params: Record<string, string> = {
      subject_id: String(form.value.subject_id),
      class_id: String(topicClass.value)
    }
    if (curriculumSelection.value.academic_year_id) params.academic_year_id = String(curriculumSelection.value.academic_year_id)
    if (curriculumSelection.value.term_id) params.term_id = String(curriculumSelection.value.term_id)
    if (curriculumSelection.value.theme_branch) params.theme_branch = curriculumSelection.value.theme_branch

    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/meta`, { params })
    if (response.data.success) {
      curriculumMeta.value = response.data.data
    }
  } catch (err) {
    console.error('Failed to load curriculum meta:', err)
  }
}

// Re-fetch as soon as both Subject and a specific Class-Stream are chosen in Target Audience -
// the two dimensions the Curriculum Alignment section can't function without.
watch(() => [form.value.subject_id, form.value.classTarget.class_id], () => {
  loadCurriculumMeta()
})

// Curriculum Alignment used to ask for Academic Year a second time (its own dropdown, separate
// from the one already answered in Target Audience) - confusing duplicate data entry for the
// exact same concept, and it didn't even pre-fill from the first answer. Instead of showing a
// second control, resolve curriculumSelection.academic_year_id automatically by matching the
// admin-configured curriculum year (id+name) against the plain year string already chosen above.
// If no curriculum record exists for that year, leave it unset - curriculumMissingYear below
// then shows an explanatory message rather than silently picking a different year.
const curriculumMissingYear = ref(false)

function syncCurriculumAcademicYear() {
  const years = curriculumMeta.value?.academic_years
  if (!years || years.length === 0) return
  // The teacher chose the topic's year themselves (catching up or working ahead) - keep it
  if (topicYearPicked.value) {
    curriculumMissingYear.value = false
    return
  }
  const match = years.find(y => String(y.name) === String(form.value.academic_year))
  curriculumMissingYear.value = !match
  // Compared as numbers, not with the raw !== below - the two sides can legitimately be a string
  // and a number for the exact same id (curriculumSelection.academic_year_id gets set directly
  // from a raw API value in loadAssignment(), match.id comes from a separate endpoint's JSON), and
  // a spurious mismatch here used to wipe Term/Theme/Topic/outcomes every time this ran - which,
  // since this watcher fires on every loadCurriculumMeta() call (a fresh array reference each
  // time), silently reset the Term a teacher/the system had already picked moments after
  // restoring it (see loadAssignment()'s LOA restore branch).
  if (match && Number(curriculumSelection.value.academic_year_id) !== Number(match.id)) {
    curriculumSelection.value.academic_year_id = match.id
    curriculumSelection.value.term_id = ''
    curriculumSelection.value.theme_branch = ''
    curriculumSelection.value.curriculum_topic_id = ''
    selectedTopicIds.value = {}
    loaTopicDetail.value = null
    selectedLearningOutcomeIds.value = {}
    loadCurriculumMeta()
  }
}

watch(() => curriculumMeta.value?.academic_years, syncCurriculumAcademicYear)
watch(() => form.value.academic_year, syncCurriculumAcademicYear)

// Academic year is now resolved automatically (see syncCurriculumAcademicYear above) - only Term
// and Theme/Branch are still picked directly by the teacher.
const onCurriculumStepChange = async (changedField: 'term_id' | 'theme_branch') => {
  if (changedField === 'term_id') {
    curriculumSelection.value.theme_branch = ''
    curriculumSelection.value.curriculum_topic_id = ''
    // Changing the term invalidates any AOI/EOC topic selections made under the old term.
    selectedTopicIds.value = {}
  } else if (changedField === 'theme_branch') {
    curriculumSelection.value.curriculum_topic_id = ''
  }
  loaTopicDetail.value = null
  selectedLearningOutcomeIds.value = {}
  await loadCurriculumMeta()
}

const selectAssessmentCategory = (category: 'LOA' | 'AOI' | 'EOC') => {
  if (form.value.assessment_category === category) return
  form.value.assessment_category = category
  curriculumSelection.value.theme_branch = ''
  curriculumSelection.value.curriculum_topic_id = ''
  loaTopicDetail.value = null
  selectedLearningOutcomeIds.value = {}
  selectedTopicIds.value = {}
  selectedConstructId.value = ''
  eocConstructTopics.value = []
}

const onLoaTopicChosen = async () => {
  loaTopicDetail.value = null
  selectedLearningOutcomeIds.value = {}
  if (!curriculumSelection.value.curriculum_topic_id) return

  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/topics/${curriculumSelection.value.curriculum_topic_id}`)
    if (response.data.success) {
      loaTopicDetail.value = {
        competence: response.data.data.competence,
        learning_outcomes: (response.data.data.learning_outcomes || []).map((text: string, i: number) => ({
          id: response.data.data.learning_outcome_ids?.[i],
          learning_outcome: text,
          order_number: i + 1
        }))
      }
    }
  } catch (err) {
    console.error('Failed to load topic detail:', err)
  }
}

const toggleAoiTopic = async (topicId: number, checked: boolean) => {
  if (checked) {
    selectedTopicIds.value[topicId] = true
    return
  }
  const existingCount = questions.value.filter(q => (q as any).curriculum_topic_id === topicId).length
  if (existingCount > 0) {
    const ok = await confirmDialog.open({
      title: 'Remove topic',
      message: `This Topic already has ${existingCount} question${existingCount === 1 ? '' : 's'} attached. Removing it may also remove its assessment relationship. Do you want to continue?`,
      confirmLabel: 'Remove',
      danger: true
    })
    if (!ok) return
  }
  delete selectedTopicIds.value[topicId]
}

// EOC picks exactly one admin-defined Construct - scoped to the chosen subject's department
// (enforced server-side), the chosen Subject, and the Level implied by the chosen class-stream -
// instead of raw theme/topic checkboxes. See Admin\ConstructController / Teacher\ConstructController.
const selectedClassLevel = computed(() => availableClasses.value.find(c => c.id === form.value.classTarget.class_id)?.level || '')

const eocConstructs = ref<Construct[]>([])
const loadingEocConstructs = ref(false)
const selectedConstructId = ref<number | ''>('')
const eocConstructTopics = ref<ConstructTopicOption[]>([])
const loadingEocConstructTopics = ref(false)
const eocRevealedOutcomes = ref<Set<number>>(new Set())
const isEocOutcomesRevealed = (topicId: number) => eocRevealedOutcomes.value.has(topicId)
const toggleEocOutcomesReveal = (topicId: number) => {
  const next = new Set(eocRevealedOutcomes.value)
  if (next.has(topicId)) next.delete(topicId)
  else next.add(topicId)
  eocRevealedOutcomes.value = next
}

watch(() => [form.value.assessment_category, form.value.subject_id, form.value.classTarget.class_id, selectedClassLevel.value], async () => {
  eocConstructs.value = []
  selectedConstructId.value = ''
  eocConstructTopics.value = []
  if (form.value.assessment_category !== 'EOC' || !form.value.subject_id || !form.value.classTarget.class_id || !selectedClassLevel.value) return

  loadingEocConstructs.value = true
  try {
    const response = await axios.get(`${API_BASE}/teacher/constructs`, {
      params: { subject_id: form.value.subject_id, level: selectedClassLevel.value }
    })
    if (response.data.success) eocConstructs.value = response.data.data.constructs || []
  } catch (err) {
    console.error('Failed to load constructs for EOC:', err)
  } finally {
    loadingEocConstructs.value = false
  }
}, { deep: false })

// Selecting a Construct auto-includes ALL of its topics (no manual per-topic picking) - every
// topic admin attached to the construct, cross-stream deduped (same shape the admin picker
// shows), not narrowed to whichever happen to have a row for this assignment's specific
// class-stream (a topic is often only authored for some streams, and narrowing under-reported
// the construct's real topic count - see Teacher\ConstructController::show()).
async function selectEocConstruct(constructId: number) {
  selectedConstructId.value = constructId
  eocConstructTopics.value = []
  eocRevealedOutcomes.value = new Set()
  selectedTopicIds.value = {}

  loadingEocConstructTopics.value = true
  try {
    const response = await axios.get(`${API_BASE}/teacher/constructs/${constructId}`)
    if (response.data.success) {
      eocConstructTopics.value = response.data.data.topics || []
      const next: Record<number, boolean> = {}
      for (const t of eocConstructTopics.value) next[t.id] = true
      selectedTopicIds.value = next
    }
  } catch (err) {
    console.error('Failed to load construct topics for EOC:', err)
  } finally {
    loadingEocConstructTopics.value = false
  }
}

// Question groups shown above the flat Questions list, one per selected Learning Outcome (LOA)
// or Topic (AOI/EOC) - the count reflects the flat `questions` array, and "Add Question" carries
// the group's curriculum context into the question modal automatically.
const curriculumQuestionGroups = computed(() => {
  if (form.value.assessment_category === 'LOA') {
    if (!curriculumSelection.value.curriculum_topic_id || !loaTopicDetail.value) return []
    return loaTopicDetail.value.learning_outcomes
      .filter(o => selectedLearningOutcomeIds.value[o.id])
      .map(o => ({
        key: `lo-${o.id}`,
        label: `LO ${o.order_number}: ${o.learning_outcome}`,
        theme: null as string | null,
        curriculum_topic_id: Number(curriculumSelection.value.curriculum_topic_id),
        learning_outcome_id: o.id,
        count: questions.value.filter(q => (q as any).learning_outcome_id === o.id).length
      }))
  }

  if (form.value.assessment_category === 'AOI') {
    return (curriculumMeta.value?.topics || [])
      .filter(t => selectedTopicIds.value[t.id])
      .map(t => ({
        key: `topic-${t.id}`,
        label: t.topic,
        theme: null as string | null,
        curriculum_topic_id: t.id,
        learning_outcome_id: null,
        count: questions.value.filter(q => (q as any).curriculum_topic_id === t.id).length
      }))
  }

  if (form.value.assessment_category === 'EOC') {
    // One card for the whole Construct (not one per topic) - a teacher adds questions against the
    // Assessment Objective as a whole; which specific underlying topic a question lands on doesn't
    // matter for EOC since the Construct is what's being assessed. New questions default onto the
    // construct's first topic (openAddQuestionForGroup still needs a valid curriculum_topic_id).
    const topics = eocConstructTopics.value.filter(t => selectedTopicIds.value[t.id])
    if (topics.length === 0) return []
    const topicIdSet = new Set(topics.map(t => t.id))
    return [{
      key: `construct-${selectedConstructId.value}`,
      label: `Assessment Objective (${selectedConstructAO.value})`,
      theme: null as string | null,
      curriculum_topic_id: topics[0].id,
      learning_outcome_id: null,
      count: questions.value.filter(q => topicIdSet.has((q as any).curriculum_topic_id)).length
    }]
  }

  return []
})

// Basic Information (Title/Category/Description) was removed - the title is derived from the
// curriculum selection instead: the Topic name for LOA, the joined Topic names for AOI, or the
// Construct name for EOC (its question group label is now the generic "Assessment Objective
// (AO#)", not a topic name, so it wouldn't make a useful title).
// Returns null (not '') for a legacy/no-category assignment so the watcher below leaves whatever
// title was already loaded (e.g. an existing pre-this-feature assignment) untouched.
const derivedTitle = computed<string | null>(() => {
  if (form.value.assessment_category === 'LOA') {
    const topic = curriculumMeta.value?.topics.find(t => t.id === Number(curriculumSelection.value.curriculum_topic_id))
    return topic?.topic || ''
  }
  if (form.value.assessment_category === 'AOI') {
    return curriculumQuestionGroups.value.map(g => g.label).join(', ')
  }
  if (form.value.assessment_category === 'EOC') {
    return selectedConstructName.value || ''
  }
  return null
})

watch(derivedTitle, (title) => {
  if (title !== null) {
    form.value.title = title
  }
}, { immediate: true })

const openAddQuestionForGroup = (group: { curriculum_topic_id: number | null; learning_outcome_id: number | null; label: string; theme: string | null }) => {
  pendingQuestionContext.value = {
    curriculum_topic_id: group.curriculum_topic_id,
    learning_outcome_id: group.learning_outcome_id,
    label: group.theme ? `${group.theme} → ${group.label}` : group.label
  }
  editingQuestion.value = null
  questionForm.value = {
    id: 0,
    question_type: 'scenario',
    question_text: '',
    scenario_title: '',
    scenario_description: '',
    scenario_image: '',
    scenario_text: '',
    marks: 0, // typed by the teacher (required)
    display_order: 0,
    allow_drawing: false,
    options: [] as QuestionOption[],
    sub_questions: [] as SubQuestion[],
    response_type: 'text',
    attachment_path: undefined,
    attachment_type: 'none',
    pdfFile: null,
    curriculum_topic_id: group.curriculum_topic_id ?? undefined,
    learning_outcome_id: group.learning_outcome_id ?? undefined
  }
  showAddQuestionModal.value = true
}

const questionModalContextLabel = computed(() => {
  if (editingQuestion.value) {
    return questionCurriculumLabel(editingQuestion.value)
  }
  return pendingQuestionContext.value ? `Adding question for: ${pendingQuestionContext.value.label}` : ''
})

// Small read-only badge on each question card once a category is selected, so the teacher can
// see which Topic/Learning Outcome a question is linked to without opening it.
const questionCurriculumLabel = (question: AssignmentQuestion): string => {
  const q = question as any
  if (!form.value.assessment_category) return ''
  // EOC's one group only carries the construct's FIRST topic's id (see curriculumQuestionGroups),
  // so a question saved against any other of the construct's topics wouldn't otherwise match it -
  // resolve straight from the construct's AO instead of the group lookup below.
  if (form.value.assessment_category === 'EOC' && q.curriculum_topic_id) {
    return selectedConstructAO.value ? `Assessment Objective (${selectedConstructAO.value})` : ''
  }
  if (q.learning_outcome_id) {
    const group = curriculumQuestionGroups.value.find((g: any) => g.learning_outcome_id === q.learning_outcome_id)
    if (group) return group.label
  }
  if (q.curriculum_topic_id) {
    const group = curriculumQuestionGroups.value.find((g: any) => g.curriculum_topic_id === q.curriculum_topic_id && !g.learning_outcome_id)
    if (group) return group.label
    if (form.value.assessment_category === 'LOA' && curriculumMeta.value?.topics) {
      const t = curriculumMeta.value.topics.find(t => t.id === q.curriculum_topic_id)
      if (t) return t.topic
    }
  }
  return ''
}

// A question added before the Learning Outcome / Topic was chosen has no link, so it counts
// towards none of them. With just one to link to, it is linked by itself; with several, the
// teacher picks from the question card.
const isUnlinked = (question: AssignmentQuestion): boolean => {
  const q = question as any
  const groups = curriculumQuestionGroups.value
  if (!form.value.assessment_category || !groups.length || q.parent_question_id) return false
  if (form.value.assessment_category === 'LOA') return !groups.some((g: any) => g.learning_outcome_id && g.learning_outcome_id === q.learning_outcome_id)
  if (form.value.assessment_category === 'EOC') return !questionCurriculumLabel(question)
  return !groups.some((g: any) => g.curriculum_topic_id === q.curriculum_topic_id)
}
const linkQuestion = (question: AssignmentQuestion, groupKey: string) => {
  const g: any = curriculumQuestionGroups.value.find((x: any) => String(x.key) === String(groupKey))
  if (!g) return
  const q = question as any
  q.curriculum_topic_id = g.curriculum_topic_id ?? undefined
  q.learning_outcome_id = g.learning_outcome_id ?? undefined
}

const formatQuestionType = (type: QuestionType) => {
  const typeMap: Record<QuestionType, string> = {
    multiple_choice_single: 'Multiple choice · one answer',
    multiple_choice_multiple: 'Multiple choice · several answers',
    true_false: 'True/False',
    fill_blank: 'Fill Blank',
    short_answer: 'Short Answer',
    essay: 'Essay',
    structured: 'Structured',
    scenario: 'Scenario'
  }
  return typeMap[type] || type
}

// Multiple choice: the teacher says, while marking the answers, whether one or several are correct
const mcqMode = computed<'one' | 'several'>({
  get: () => (questionForm.value.question_type === 'multiple_choice_multiple' ? 'several' : 'one'),
  set: (m) => {
    questionForm.value.question_type = m === 'several' ? 'multiple_choice_multiple' : 'multiple_choice_single'
    if (m === 'one') {
      // keep only the first answer marked correct
      let kept = false
      questionForm.value.options.forEach(o => { if (o.is_correct) { if (kept) o.is_correct = false; kept = true } })
    }
  }
})
const isMcq = computed(() => ['multiple_choice_single', 'multiple_choice_multiple'].includes(questionForm.value.question_type))

// Multiple choice - single answer: one correct choice, so ticking one unticks the rest
const onlyOneCorrect = (index: number) => {
  if (questionForm.value.question_type !== 'multiple_choice_single') return
  if (!questionForm.value.options[index]?.is_correct) return
  questionForm.value.options.forEach((o, i) => { if (i !== index) o.is_correct = false })
}

const addOption = () => {
  questionForm.value.options.push({ option_text: '', is_correct: false })
}

const removeOption = (index: number) => {
  questionForm.value.options.splice(index, 1)
}

const closeQuestionModal = () => {
  showAddQuestionModal.value = false
  addedInRow.value = 0
  editingQuestion.value = null
  pendingQuestionContext.value = null
  questionForm.value = {
    id: 0,
    question_type: 'scenario',
    question_text: '',
    scenario_title: '',
    scenario_description: '',
    scenario_image: '',
    scenario_text: '',
    marks: 0, // typed by the teacher (required)
    display_order: 0,
    allow_drawing: false,
    options: [] as QuestionOption[],
    sub_questions: [] as SubQuestion[],
    response_type: 'text',
    attachment_path: undefined,
    attachment_type: 'none',
    pdfFile: null
  }
}

// ---- Questions from papers written in the Item Bank ----
// Written once in the Item Bank, used here: each comes in as an ordinary question of this
// assessment (tagged with the outcome / topic group it was added under), saved with the rest.
const itemBankGroup = ref<{ label: string; curriculum_topic_id: number | null; learning_outcome_id: number | null } | null>(null)
const addFromItemBank = async (itemId: number, pageNumbers: number[], group = itemBankGroup.value) => {
  let paper
  try {
    paper = await fetchPaper(itemId)
  } catch {
    showToast('error', 'Could not open that paper')
    return
  }
  const now = new Date().toISOString()
  let added = 0
  for (const n of pageNumbers) {
    const page = paper.pages.find(p => p.page_number === n)
    const q = page ? toAssessmentQuestion(page) : null
    if (!q) continue
    if (q.marks > remainingMarksBudget.value) {
      showToast('error', `Question ${n} is ${q.marks} marks, but only ${remainingMarksBudget.value} are left out of the 100-mark total.`)
      break
    }
    const base = Date.now() + added
    questions.value.push({
      id: base,
      assignment_id: 0,
      parent_question_id: undefined,
      question_type: q.question_type,
      question_text: q.question_text,
      scenario_text: '',
      marks: q.marks,
      display_order: questions.value.length,
      allow_drawing: q.allow_drawing,
      response_type: 'text',
      attachment_type: 'none',
      attachment_path: undefined,
      options: q.options.map((o, idx) => ({ id: 0, question_id: 0, option_text: o.option_text, is_correct: o.is_correct, display_order: idx, created_at: now, updated_at: now })),
      sub_questions: [],
      curriculum_topic_id: group?.curriculum_topic_id ?? undefined,
      learning_outcome_id: group?.learning_outcome_id ?? undefined,
      created_at: now,
      updated_at: now,
      deleted_at: undefined
    } as any)
    added++
  }
  if (added) {
    itemBankGroup.value = null
    showToast('success', `${added} question${added === 1 ? '' : 's'} added from the Item Bank - save to keep ${added === 1 ? 'it' : 'them'}`)
  }
}

// ---- Suggested AOI scenarios ----
const showAoiSuggest = ref(false)
// The topic(s) the scenario is for: the question's own topic, else every topic the AOI assesses
const aoiScenarioTopicIds = computed<number[]>(() => {
  if (questionForm.value.curriculum_topic_id) return [questionForm.value.curriculum_topic_id]
  return Object.keys(selectedTopicIds.value).filter(id => selectedTopicIds.value[Number(id)]).map(Number)
})
const useAoiScenario = (s: AoiSuggestion) => {
  questionForm.value.scenario_description = scenarioHtml(s)
  questionForm.value.sub_questions = s.tasks.map((t, i) => ({ id: Date.now() + i, question_text: t.text, marks: t.marks, display_order: i }))
  form.value.rubric = markingGuideJson(s)
  showAoiSuggest.value = false
  showToast('success', 'Scenario added - edit it as you like. Its marking guide is kept with the assessment.')
}

const addSubQuestion = () => {
  if (!questionForm.value.sub_questions) {
    questionForm.value.sub_questions = []
  }
  questionForm.value.sub_questions.push({
    id: Date.now(),
    question_text: '',
    marks: 0, // typed by the teacher (required)
    display_order: questionForm.value.sub_questions.length
  })
}


const removeSubQuestion = (index: number) => {
  if (questionForm.value.sub_questions) {
    questionForm.value.sub_questions.splice(index, 1)
    questionForm.value.sub_questions.forEach((sq, i) => sq.display_order = i)
  }
}

const moveSubQuestionUp = (index: number) => {
  if (questionForm.value.sub_questions && index > 0) {
    const temp = questionForm.value.sub_questions[index]
    questionForm.value.sub_questions[index] = questionForm.value.sub_questions[index - 1]
    questionForm.value.sub_questions[index - 1] = temp
    questionForm.value.sub_questions.forEach((sq, i) => sq.display_order = i)
  }
}

const moveSubQuestionDown = (index: number) => {
  if (questionForm.value.sub_questions && index < questionForm.value.sub_questions.length - 1) {
    const temp = questionForm.value.sub_questions[index]
    questionForm.value.sub_questions[index] = questionForm.value.sub_questions[index + 1]
    questionForm.value.sub_questions[index + 1] = temp
    questionForm.value.sub_questions.forEach((sq, i) => sq.display_order = i)
  }
}

// "Save & add another": how many were added without closing, and the body to scroll back up
const addedInRow = ref(0)
const questionModalBody = ref<HTMLElement | null>(null)
// Saving a question before its marks are typed: a pop-up says so, then the empty marks box is
// ready to type in
const marksMissing = async (message = 'This question has no marks yet. Type the marks for this question, then save it.') => {
  await confirmDialog.open({ title: 'Type the marks', message, confirmLabel: 'OK', cancelLabel: '' })
  await nextTick()
  const box = Array.from(document.querySelectorAll<HTMLInputElement>('input[type=number][required]'))
    .find(el => !(Number(el.value) >= 1))
  box?.focus()
  box?.select()
}

const saveQuestion = async (addAnother = false) => {
  // For scenario questions, validate sub-questions if they exist
  if (questionForm.value.question_type === 'scenario') {
    if (!questionForm.value.scenario_description && !hasQuestionPdf.value) {
      showToast('error', 'Please provide a scenario description, or upload it as a PDF')
      return
    }
    // Sub-questions are now optional - only validate if they exist
    if (questionForm.value.sub_questions && questionForm.value.sub_questions.length > 0) {
      if (questionForm.value.sub_questions.some(sq => !(Number(sq.marks) >= 1))) {
        await marksMissing('Every sub-question needs its marks. Type the marks for each one before saving.')
        return
      }
      if (questionForm.value.sub_questions.some(sq => !sq.question_text)) {
        showToast('error', 'Please fill in the text of every sub-question')
        return
      }
    } else {
      // If no sub-questions, require marks to be set
      if (!(Number(questionForm.value.marks) >= 1)) {
        await marksMissing()
        return
      }
    }
  } else if (questionForm.value.practical_app) {
    if (!questionForm.value.question_text) {
      showToast('error', 'Write the task learners must do')
      return
    }
    if (!(Number(questionForm.value.marks) >= 1)) {
      await marksMissing()
      return
    }
    questionForm.value.attachment_path = ''
    questionForm.value.attachment_type = 'none'
    questionForm.value.allow_drawing = false
  } else {
    if (!questionForm.value.question_text && !hasQuestionPdf.value) {
      showToast('error', 'Please fill in the question text, or upload a PDF')
      return
    }
    if (!(Number(questionForm.value.marks) >= 1)) {
      await marksMissing()
      return
    }
  }

  // Every assessment is out of 100, always (see remainingMarksBudget) - a hard backstop here
  // alongside each marks input's own max attribute, since browsers don't universally block
  // typing/pasting past an <input max>, and a scenario's sub-questions can individually stay
  // under budget while still summing past it.
  const thisQuestionMarks = questionForm.value.question_type === 'scenario' && questionForm.value.sub_questions && questionForm.value.sub_questions.length > 0
    ? questionForm.value.sub_questions.reduce((sum, sq) => sum + Number(sq.marks), 0)
    : Number(questionForm.value.marks)
  if (thisQuestionMarks > remainingMarksBudget.value) {
    showToast('error', `This question is ${thisQuestionMarks} marks, but only ${remainingMarksBudget.value} are left out of the 100-mark assessment total.`)
    return
  }

  if (isObjectiveQuestion.value) {
    const hasCorrectOption = questionForm.value.options.some(opt => opt.is_correct)
    if (!hasCorrectOption) {
      showToast('error', hasQuestionPdf.value
        ? 'The PDF supplies the question, but multiple-choice/true-false answers still need typed options with the correct one marked - add those below, or switch Question Type to Essay/Structured if you just want the PDF read and answered freely'
        : 'Please mark at least one option as correct')
      return
    }
  }

  const questionData: AssignmentQuestion = {
    ...questionForm.value,
    assignment_id: 0,
    parent_question_id: undefined,
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString(),
    deleted_at: undefined,
    // For scenario questions, set question_text to null and use scenario_text
    question_text: questionForm.value.question_type === 'scenario' ? null : questionForm.value.question_text,
    // Combine scenario fields into scenario_text for storage
    scenario_text: questionForm.value.question_type === 'scenario'
      ? [questionForm.value.scenario_title, questionForm.value.scenario_description].filter(Boolean).join('\n')
      : questionForm.value.scenario_text,
    options: questionForm.value.options.map((opt, idx) => ({
      id: 0,
      question_id: 0,
      option_text: opt.option_text,
      is_correct: opt.is_correct,
      display_order: idx,
      created_at: new Date().toISOString(),
      updated_at: new Date().toISOString()
    })),
    // Store sub-questions as a custom property (will be handled by backend)
    sub_questions: questionForm.value.sub_questions
  } as any

  // For scenario questions, marks should be sum of sub-questions
  if (questionForm.value.question_type === 'scenario' && questionForm.value.sub_questions && questionForm.value.sub_questions.length > 0) {
    (questionData as any).marks = questionForm.value.sub_questions.reduce((sum, sq) => sum + sq.marks, 0)
  }

  if (editingQuestion.value) {
    const index = questions.value.findIndex(q => q.id === editingQuestion.value!.id)
    if (index !== -1) {
      questions.value[index] = {
        ...questionData,
        display_order: index
      }
    }
  } else {
    questions.value.push({
      ...questionData,
      id: Date.now(),
      display_order: questions.value.length
    })
  }

  if (addAnother && !editingQuestion.value) {
    // The next one: same type, marks and outcome/topic, an empty question and empty answer boxes
    const prev = questionForm.value as any
    const isTrueFalse = prev.question_type === 'true_false'
    questionForm.value = {
      ...prev,
      id: 0,
      question_text: '',
      scenario_title: '',
      scenario_description: '',
      scenario_image: '',
      scenario_text: '',
      options: (prev.options || []).map((o: any) => ({ ...o, id: 0, option_text: isTrueFalse ? o.option_text : '', is_correct: false })),
      sub_questions: (prev.sub_questions || []).map((sq: any, i: number) => ({ ...sq, id: Date.now() + i, question_text: '', marking_guide: '' })),
      marking_guide: '',
      attachment_path: undefined,
      attachment_type: 'none',
      pdfFile: null,
      practicalStarter: undefined,
      removeStarter: undefined,
      practical_starter_path: undefined,
      supportUploads: [],
      supportRemoveIds: []
    } as any
    addedInRow.value++
    await nextTick()
    questionModalBody.value?.scrollTo({ top: 0, behavior: 'smooth' })
    return true
  }

  closeQuestionModal()
  return true
}

// Bulk import of multiple-choice questions: each one is added just as "Save & add another" would add
// it - the same marks rules and the same outcome / topic as the question being set - with the
// correct answer the teacher chose, so marking knows it. Each can be opened and changed afterwards.
const mcqImportOpen = ref(false)
// questions sent from Tusome AI's Create page ("Send to Tusome"), shown in the import box once
const aiQuestions = ref<AiQuestions | null>(null)
const escapeHtml = (t: string) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
const addImportedMcqs = (items: ImportedMcq[]) => {
  const total = items.reduce((n, q) => n + Number(q.marks), 0)
  if (total > remainingMarksBudget.value) {
    showToast('error', `These come to ${total} marks, but only ${remainingMarksBudget.value} are left out of the 100-mark total.`)
    return
  }
  const base = questionForm.value as any
  const now = new Date().toISOString()
  items.forEach((q, i) => {
    questions.value.push({
      ...base,
      id: Date.now() + i,
      assignment_id: 0,
      parent_question_id: undefined,
      created_at: now,
      updated_at: now,
      deleted_at: undefined,
      question_type: q.multiple && q.options.filter(o => o.is_correct).length > 1 ? 'multiple_choice_multiple' : 'multiple_choice_single',
      question_text: q.question_html || `<p>${escapeHtml(q.question_text)}</p>`,
      scenario_title: '',
      scenario_description: '',
      scenario_image: '',
      scenario_text: '',
      marks: Number(q.marks),
      allow_drawing: false,
      attachment_path: undefined,
      attachment_type: 'none',
      pdfFile: null,
      practical_app: undefined,
      practicalStarter: undefined,
      removeStarter: undefined,
      practical_starter_path: undefined,
      sub_questions: [],
      marking_guide: undefined,
      options: q.options.map((o, idx) => ({ id: 0, question_id: 0, option_text: o.option_text, is_correct: o.is_correct, display_order: idx, created_at: now, updated_at: now })),
      display_order: questions.value.length,
    } as any)
  })
  mcqImportOpen.value = false
  aiQuestions.value = null
  closeQuestionModal()
  showToast('success', `Added ${items.length} multiple-choice ${items.length === 1 ? 'question' : 'questions'}. Open any of them to change it.`)
}

// Save & preview / Save & publish, from inside the question window. After "Save & add another"
// the form is usually still empty: that blank question is left out, not refused.
const finishing = ref(false)
const questionFormIsBlank = () => {
  const f = questionForm.value as any
  const empty = (v: unknown) => !String(v ?? '').replace(/<[^>]*>|&nbsp;/g, '').trim()
  return empty(f.question_text) && empty(f.scenario_description) && empty(f.scenario_title) && !hasQuestionPdf.value &&
    (f.question_type === 'true_false' || (f.options || []).every((o: any) => empty(o.option_text))) &&
    (f.sub_questions || []).every((q: any) => empty(q.question_text))
}
const footerBusy = computed(() => finishing.value || previewing.value || publishing.value || saving.value)
const saveAndFinish = async (then: 'preview' | 'publish' | 'draft' | 'another') => {
  if (finishing.value) return
  finishing.value = true
  try {
    // the editor hands over its text 0.3 s after the last key; a save must not cut it off
    await new Promise(r => setTimeout(r, 350))
    if (then === 'another') {
      await saveQuestion(true)
      return
    }
    if (!editingQuestion.value && questionFormIsBlank()) closeQuestionModal()
    else if (!(await saveQuestion())) return
    await (then === 'preview' ? previewAssignment() : then === 'draft' ? saveDraft() : publishAssignment())
  } finally {
    finishing.value = false
  }
}

const editQuestion = (question: AssignmentQuestion) => {
  editingQuestion.value = question
  const qWithSubs = question as any
  
  // Parse scenario_text to extract title and description
  let scenarioTitle = ''
  let scenarioDescription = qWithSubs.scenario_text || ''
  if (qWithSubs.scenario_text && qWithSubs.scenario_text.includes('\n')) {
    const parts = qWithSubs.scenario_text.split('\n')
    scenarioTitle = parts[0]
    scenarioDescription = parts.slice(1).join('\n')
  }
  
  questionForm.value = {
    id: question.id,
    question_type: question.question_type,
    question_text: question.question_text,
    scenario_title: scenarioTitle,
    scenario_description: scenarioDescription,
    scenario_image: qWithSubs.scenario_image || '',
    scenario_text: qWithSubs.scenario_text || '',
    marks: question.marks,
    display_order: question.display_order,
    allow_drawing: question.allow_drawing,
    options: (question.options || []).map(opt => ({
      option_text: opt.option_text,
      is_correct: Number(opt.is_correct) === 1 || (opt.is_correct as unknown) === true
    })),
    // a copy: changing a part here must not change the question in the list until it is saved
    // (Cancel keeps it as it was)
    sub_questions: (qWithSubs.sub_questions || []).map((sq: SubQuestion) => ({ ...sq })),
    marking_guide: qWithSubs.marking_guide ?? '',
    response_type: question.response_type || 'text',
    attachment_path: question.attachment_path,
    attachment_type: question.attachment_type || 'none',
    curriculum_topic_id: qWithSubs.curriculum_topic_id ?? undefined,
    learning_outcome_id: qWithSubs.learning_outcome_id ?? undefined,
    pdfFile: null,
    practical_app: qWithSubs.practical_app ?? null,
    practical_starter_path: qWithSubs.practical_starter_path ?? null,
    practicalStarter: qWithSubs.practicalStarter ?? null,
    removeStarter: qWithSubs.removeStarter ?? false,
    supportUploads: [...(qWithSubs.supportUploads || [])],
    supportRemoveIds: [...(qWithSubs.supportRemoveIds || [])]
  }
  showAddQuestionModal.value = true
  // its saved support files
  if (showQuestionFiles.value) loadQuestionFiles()
}

const deleteQuestion = async (index: number) => {
  if (await confirmDialog.open({ title: 'Delete question', message: 'Are you sure you want to delete this question?', confirmLabel: 'Delete', danger: true })) {
    const [removed] = questions.value.splice(index, 1)
    // Real (already-saved) questions have small ids; new/unsaved ones use a Date.now()
    // temporary id and were never persisted, so there's nothing to delete server-side.
    if (removed && removed.id > 0 && removed.id <= 1000000) {
      deletedQuestionIds.value.push(removed.id)
    }
    // Update display orders
    questions.value.forEach((q, i) => q.display_order = i)
  }
}

const moveQuestionUp = (index: number) => {
  if (index > 0) {
    const temp = questions.value[index]
    questions.value[index] = questions.value[index - 1]
    questions.value[index - 1] = temp
    questions.value.forEach((q, i) => q.display_order = i)
  }
}

const moveQuestionDown = (index: number) => {
  if (index < questions.value.length - 1) {
    const temp = questions.value[index]
    questions.value[index] = questions.value[index + 1]
    questions.value[index + 1] = temp
    questions.value.forEach((q, i) => q.display_order = i)
  }
}

// Persists the in-memory questions.value array to the backend: creates new questions,
// updates existing ones (the per-question "Edit Question" modal only mutates this local
// array, so without this PUT the edit never reaches the server), and deletes any staged
// via deleteQuestion(). Runs on every Save Draft / Publish, regardless of assignment status.
// Uploads a question's teacher-picked PDF once the question has a real (server-assigned) id -
// the dedicated attachment endpoint checks ownership by id, so this can't run before the
// question itself has been created.
const uploadQuestionPdf = async (questionId: number, file: File) => {
  const formData = new FormData()
  formData.append('attachment', file)
  const res = await axios.post(`${API_BASE}/teacher/assignments/questions/${questionId}/attachment`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  })
  return res.data?.data as { attachment_path?: string, attachment_type?: string } | undefined
}

// A question's own support files (an ICT practical's zip...): removed ones deleted, picked ones
// uploaded for this question. False when one failed (the teacher is told; kept for the next save).
const syncQuestionFiles = async (assignmentId: number | string, questionId: number, uploads: File[], removeIds: number[]): Promise<boolean> => {
  const failed: string[] = []
  for (const rid of removeIds) {
    try {
      await axios.delete(`${API_BASE}/teacher/assignments/${assignmentId}/resources/${rid}`)
    } catch (err: any) {
      if (err.response?.status !== 404) failed.push(err.response?.data?.message || 'A file could not be removed')
    }
  }
  const left: File[] = []
  for (const file of uploads) {
    const fd = new FormData()
    fd.append('file', file)
    fd.append('question_id', String(questionId))
    try {
      await axios.post(`${API_BASE}/teacher/assignments/${assignmentId}/resources`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } catch (err: any) {
      failed.push(`${file.name}: ${err.response?.data?.message || 'could not be added'}`)
      left.push(file)
    }
  }
  await loadQuestionFiles()
  if (failed.length) {
    showToast('error', failed.join('\n'))
    const q = questions.value.find(x => x.id === questionId) as any
    if (q) { q.supportUploads = left; q.supportRemoveIds = [] }
    return false
  }
  return true
}

const syncQuestions = async (assignmentId: number | string) => {
  for (const question of questions.value) {
    const { id, assignment_id, created_at, updated_at, deleted_at, sub_questions, pdfFile, practicalStarter, removeStarter, practical_starter_path, supportUploads, supportRemoveIds, ...questionData } = question as any
    const questionPayload = {
      assignment_id: assignmentId,
      ...questionData,
      sub_questions: (sub_questions || []).map((sq: SubQuestion, idx: number) => ({
        // a saved part keeps its id (updated in place); a new one (temporary Date.now() id) is added
        ...(sq.id > 0 && sq.id <= 1000000 ? { id: sq.id } : {}),
        question_text: sq.question_text,
        marks: sq.marks,
        display_order: sq.display_order ?? idx,
        marking_guide: sq.marking_guide
      }))
    }

    let realQuestionId = id
    if (id > 1000000) {
      // New question (temporary ID)
      const response = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId}/questions`, questionPayload)
      realQuestionId = response.data.data.id
      question.id = realQuestionId
      // its parts now exist too: keep their ids so the next save updates them
      const subIds: number[] = response.data.data.sub_question_ids || []
      ;((question as any).sub_questions || []).forEach((sq: SubQuestion, i: number) => { if (subIds[i]) sq.id = subIds[i] })
    } else {
      // Existing question - persist any edits made via the Edit Question modal
      await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/questions/${id}`, questionPayload)
    }

    if (pdfFile) {
      const saved = await uploadQuestionPdf(realQuestionId, pdfFile)
      // keep showing the paper in the list, now from the server
      if (saved?.attachment_path) {
        question.attachment_path = saved.attachment_path
        question.attachment_type = (saved.attachment_type || 'pdf') as any
      }
      ;(question as any).pdfFile = null
    }
    if ((supportUploads?.length || supportRemoveIds?.length) && !(await syncQuestionFiles(assignmentId, realQuestionId, supportUploads || [], supportRemoveIds || []))) {
      // kept to try again on the next save
    } else {
      ;(question as any).supportUploads = []
      ;(question as any).supportRemoveIds = []
    }
    if (questionData.practical_app && (practicalStarter || removeStarter)) {
      const url = `${API_BASE}/teacher/assignments/questions/${realQuestionId}/practical-starter`
      if (practicalStarter) {
        const fd = new FormData()
        fd.append('file', practicalStarter as Blob, 'starter')
        const res = await axios.post(url, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
        ;(question as any).practical_starter_path = res.data.data.practical_starter_path
      } else {
        await axios.delete(url)
        ;(question as any).practical_starter_path = null
      }
      ;(question as any).practicalStarter = null
      ;(question as any).removeStarter = false
    }
  }

  for (const questionId of deletedQuestionIds.value) {
    await axios.delete(`${API_BASE}/teacher/assignments/${assignmentId}/questions/${questionId}`)
  }
  deletedQuestionIds.value = []
}

// Shared by saveDraft() and previewAssignment() - persists the assignment's own fields plus
// its questions (including any pending question PDFs), without touching status/is_published.
const persistAssignment = async (): Promise<number | string | null> => {
  const data: Record<string, any> = {
    // Basic Information's Title field was removed - title is auto-derived from the curriculum
    // selection (see derivedTitle), with a placeholder fallback so Save Draft never fails just
    // because the teacher hasn't picked a Topic yet.
    title: form.value.title || 'Untitled Assessment',
    description: form.value.description,
    type: form.value.type,
    total_marks: form.value.total_marks,
    due_date: form.value.due_date,
    instructions: form.value.instructions,
    category: form.value.category,
    open_at: form.value.open_at,
    duration_minutes: form.value.duration_minutes,
    pass_mark: form.value.pass_mark,
    allow_late_submission: form.value.allow_late_submission,
    attempts_allowed: form.value.attempts_allowed,
    shuffle_questions: form.value.shuffle_questions,
    shuffle_options: form.value.shuffle_options,
    show_marks_immediately: form.value.show_marks_immediately,
    show_answers_after_submission: form.value.show_answers_after_submission,
    no_paste: form.value.no_paste ? 1 : 0,
    allow_save_resume: form.value.allow_save_resume,
    academic_year: form.value.academic_year,
    subject_id: form.value.subject_id || null,
    scope: form.value.classTarget.scope,
    class_id: form.value.classTarget.class_id,
    class_group_name: form.value.classTarget.class_group_name,
    enote_topic_id: form.value.enote_topic_id || '',
    rubric: form.value.rubric,
    assessment_category: form.value.assessment_category,
    // The term it counts in (not the topic's own term - see countsInTermId)
    academic_year_id: countsInYearId.value ?? (curriculumSelection.value.academic_year_id || null),
    term_id: countsInTermId.value || curriculumSelection.value.term_id || null
  }

  // Only force status back to 'draft' when creating a brand-new assignment (its sensible
  // starting state). Editing an existing one must never touch status/is_published here -
  // this used to unconditionally send status:'draft', is_published:false on every save,
  // which silently un-published an already-published assignment just from clicking "Save
  // Draft" to persist an unrelated field edit like a typo or mark correction.
  const existingId = isEdit.value ? route.params.id : createdId.value
  if (!existingId) {
    data.status = 'draft'
    data.is_published = false
  }

  let response
  if (existingId) {
    response = await axios.put(`${API_BASE}/teacher/assignments/${existingId}`, data)
  } else {
    response = await axios.post(`${API_BASE}/teacher/assignments`, data)
  }

  if (!response.data.success) return null

  const assignmentId = existingId || response.data.data.id
  // remembered at once, so a later step failing can't lead to it being created twice
  if (!existingId) createdId.value = assignmentId
  await syncQuestions(assignmentId)
  await syncCurriculumLinkage(assignmentId)
  await syncAssignmentClasses(assignmentId)
  return assignmentId
}

// Replaces the assignment's curriculum linkage (Topic(s), and for LOA which Learning Outcomes)
// to match the current selection - a no-op when no category is set (legacy/non-curriculum flow).
const syncCurriculumLinkage = async (assignmentId: number | string) => {
  if (!form.value.assessment_category) return

  if (form.value.assessment_category === 'LOA') {
    const outcomeIds = Object.entries(selectedLearningOutcomeIds.value).filter(([, v]) => v).map(([id]) => Number(id))
    if (!curriculumSelection.value.curriculum_topic_id || outcomeIds.length === 0) return
    await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/curriculum`, {
      curriculum_topic_id: curriculumSelection.value.curriculum_topic_id,
      learning_outcome_ids: outcomeIds
    })
  } else {
    const topicIds = Object.entries(selectedTopicIds.value).filter(([, v]) => v).map(([id]) => Number(id))
    if (topicIds.length === 0) return
    const payload: Record<string, any> = { topic_ids: topicIds }
    if (form.value.assessment_category === 'EOC') payload.construct_id = selectedConstructId.value || null
    await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/curriculum`, payload)
  }
}

// A new assessment created during this visit, before the page has moved to its edit address
const createdId = ref<number | string | null>(null)

// When it's due: the settings most assessments leave alone, folded under More options
const showMoreOptions = ref(false)
const optionsSummary = computed(() => {
  const f = form.value
  const parts = [
    // an empty opening time can come back as 0000-00-00 from older assessments
    f.open_at && !isNaN(new Date(f.open_at).getTime()) && !String(f.open_at).startsWith('0000')
      ? `opens ${new Date(f.open_at).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}`
      : 'opens when published',
    f.duration_minutes ? `${f.duration_minutes} min` : 'no time limit',
    `${f.attempts_allowed || 1} attempt${Number(f.attempts_allowed) > 1 ? 's' : ''}`
  ]
  if (f.pass_mark) parts.push(`pass mark ${f.pass_mark}`)
  if (f.shuffle_questions || f.shuffle_options) parts.push('shuffled')
  if (f.show_marks_immediately) parts.push('marks shown at once')
  if (f.show_answers_after_submission) parts.push('answers shown after')
  if (f.no_paste) parts.push('no pasting')
  if (f.enote_topic_id) parts.push('linked to an eNote')
  const text = parts.join(' · ')
  return text.charAt(0).toUpperCase() + text.slice(1)
})

// What publishing still needs, in the teacher's words - the same checks as publishAssignment()
const publishChecklist = computed(() => {
  const cat = form.value.assessment_category
  return [
    { label: 'Subject and class', done: !!form.value.subject_id && selectedClassIds.value.length > 0 },
    { label: 'Category and topic', done: !!cat && curriculumQuestionGroups.value.length > 0 && (cat !== 'EOC' || !!selectedConstructId.value) },
    { label: cat ? 'A question for each topic' : 'Questions', done: questions.value.length > 0 && Number(form.value.total_marks) > 0 && curriculumQuestionGroups.value.every(g => g.count > 0) }
  ]
})

const publishLeft = computed(() => publishChecklist.value.filter(c => !c.done))

const saveDraft = async () => {
  // Title is auto-derived (see derivedTitle) and persistAssignment() falls back to "Untitled
  // Assessment" if nothing's derivable yet - Save Draft must never be blocked by a missing title.
  saving.value = true
  try {
    await waitForAutosave()
    const assignmentId = await persistAssignment()
    if (assignmentId) {
      showToast('success', 'Assignment saved as draft')
      if (!isEdit.value) {
        // Vue Router reuses this component instance for a param-only navigation, so
        // onMounted (the only other loadAssignment() trigger) will not fire again -
        // await the navigation, then load explicitly so questions get their real ids.
        await router.push(`/teacher/assignments/${assignmentId}/edit`)
        await loadAssignment()
        await markSaved()
      } else {
        // Newly-added questions above were just created server-side and now have real
        // ids, but questions.value still holds their old temporary (Date.now()) ids -
        // reload so editing one of them right after saving works instead of getting
        // stuck on "save as draft first" forever.
        await loadAssignment()
        await markSaved()
      }
    }
  } catch (err: any) {
    console.error('Save draft error:', err)
    showToast('error', err.response?.data?.message || 'Failed to save assignment')
  } finally {
    saving.value = false
  }
}

const showPreviewModal = ref(false)
const previewing = ref(false)

// Saves whatever's currently on the page, then opens the real "preview as student" view
// (the same one used from the assignments list and by HOD/admin oversight) so the teacher sees
// exactly what a student would see - including any uploaded question PDFs - before publishing.
const previewAssignment = async () => {
  if (questions.value.length === 0) {
    showToast('error', 'Please add at least one question to preview')
    return
  }

  previewing.value = true
  try {
    await waitForAutosave()
    const assignmentId = await persistAssignment()
    if (assignmentId) await markSaved()
    if (assignmentId) {
      if (!isEdit.value) {
        await router.push(`/teacher/assignments/${assignmentId}/edit`)
      }
      router.push(`/teacher/assignments/${assignmentId}/preview`)
    }
  } catch (err: any) {
    console.error('Preview error:', err)
    showToast('error', err.response?.data?.message || 'Failed to prepare preview')
  } finally {
    previewing.value = false
  }
}

const publishAssignment = async () => {
  if (!form.value.subject_id) {
    showToast('error', 'Please select a subject before publishing')
    return
  }
  if (selectedClassIds.value.length === 0) {
    showToast('error', 'Please select at least one class-stream before publishing')
    return
  }
  if (!form.value.assessment_category) {
    showToast('error', 'Please select an assessment category (LOA/AOI/EOC) before publishing')
    return
  }
  if (form.value.assessment_category === 'EOC' && !selectedConstructId.value) {
    showToast('error', 'Please select a Construct before publishing')
    return
  }
  if (questions.value.length === 0) {
    showToast('error', 'Please add at least one question before publishing')
    return
  }
  if (!form.value.total_marks || form.value.total_marks <= 0) {
    showToast('error', 'Total marks must be greater than 0 - add marks to at least one question')
    return
  }
  // every question, and every part of one in parts, must carry its marks (the server checks too)
  const noMarks = questions.value
    .map((q: any, i: number) => ({ n: i + 1, ok: q.sub_questions?.length ? q.sub_questions.every((sq: any) => Number(sq.marks) > 0) : Number(q.marks) > 0 }))
    .filter(x => !x.ok)
  if (noMarks.length) {
    showToast('error', `Give the marks for every question and sub-question first. Missing: ${noMarks.map(x => `Question ${x.n}`).join(', ')}`)
    return
  }
  // Client-side pre-check mirroring the backend's real publish validation (see
  // AssignmentController::validateCurriculumCompleteness()) - saves a round trip for the most
  // common incompleteness case, but the server is the actual authority.
  if (form.value.assessment_category) {
    const incomplete = curriculumQuestionGroups.value.filter(g => g.count === 0)
    if (curriculumQuestionGroups.value.length === 0) {
      showToast('error', form.value.assessment_category === 'LOA'
        ? 'Select a Topic and at least one Learning Outcome before publishing'
        : 'Select at least one Topic before publishing')
      return
    }
    if (incomplete.length > 0) {
      showToast('error', `"${incomplete[0].label}" requires at least one question before this ${form.value.assessment_category} assessment can be published.`)
      return
    }
  }

  publishing.value = true
  await waitForAutosave()
  try {
    const data = {
      title: form.value.title || 'Untitled Assessment',
      description: form.value.description,
      type: form.value.type,
      total_marks: form.value.total_marks,
      due_date: form.value.due_date,
      instructions: form.value.instructions,
      category: form.value.category,
      open_at: form.value.open_at,
      duration_minutes: form.value.duration_minutes,
      pass_mark: form.value.pass_mark,
      allow_late_submission: form.value.allow_late_submission,
      attempts_allowed: form.value.attempts_allowed,
      shuffle_questions: form.value.shuffle_questions,
      shuffle_options: form.value.shuffle_options,
      show_marks_immediately: form.value.show_marks_immediately,
      show_answers_after_submission: form.value.show_answers_after_submission,
      no_paste: form.value.no_paste ? 1 : 0,
      allow_save_resume: form.value.allow_save_resume,
      academic_year: form.value.academic_year,
      subject_id: form.value.subject_id,
      scope: form.value.classTarget.scope,
      class_id: form.value.classTarget.class_id,
      class_group_name: form.value.classTarget.class_group_name,
      rubric: form.value.rubric,
      assessment_category: form.value.assessment_category,
      academic_year_id: countsInYearId.value ?? (curriculumSelection.value.academic_year_id || null),
      term_id: countsInTermId.value || curriculumSelection.value.term_id || null,
      status: 'published',
      is_published: true
    }

    const existingId = isEdit.value ? route.params.id : createdId.value
    let response
    if (existingId) {
      response = await axios.put(`${API_BASE}/teacher/assignments/${existingId}`, data)
    } else {
      response = await axios.post(`${API_BASE}/teacher/assignments`, data)
    }

    if (response.data.success) {
      const assignmentId = existingId || response.data.data.id
      if (!existingId) createdId.value = assignmentId

      await syncQuestions(assignmentId)
      await syncCurriculumLinkage(assignmentId)
      await syncAssignmentClasses(assignmentId)

      // Publish
      await axios.post(`${API_BASE}/teacher/assignments/${assignmentId}/publish`)

      showToast('success', 'Assignment published successfully')
      await markSaved()
      router.push('/teacher/assignments')
    }
  } catch (err: any) {
    console.error('Publish error:', err)
    const serverErrors = err.response?.data?.errors
    const firstErrorDetail = serverErrors ? Object.values(serverErrors)[0] : null
    showToast('error', (firstErrorDetail as string) || err.response?.data?.message || 'Failed to publish assignment')
  } finally {
    publishing.value = false
  }
}


// ---- Autosave ----
// A draft saves itself a few seconds after each change, so a closed tab, a power cut or a
// forgotten Save Draft never loses a teacher's work. A published assessment does not - saving it
// while the teacher is still typing would change what students see - so its changes wait for
// Save, with a warning before leaving. Either way the questions and settings are also kept on
// this device until they reach the server, and offered back the next time it is opened.
const AUTOSAVE_DELAY = 6000
const loadedStatus = ref<string>('draft')
const ready = ref(false)
// With a single Learning Outcome / Topic, unlinked questions are linked to it - once the builder
// is ready, so the link counts as a change and autosave keeps it (see isUnlinked)
watch(
  () => [ready.value, curriculumQuestionGroups.value.length, questions.value.length, curriculumQuestionGroups.value[0]?.key],
  () => {
    if (!ready.value || isPreview.value || curriculumQuestionGroups.value.length !== 1) return
    const only = curriculumQuestionGroups.value[0]
    questions.value.filter(isUnlinked).forEach(q => linkQuestion(q, String(only.key)))
  }
)
const autoSaving = ref(false)
const autosaveFailed = ref(false)
const lastSavedAt = ref<Date | null>(null)
const savedSnapshot = ref('')
const changeTick = ref(0)
let autosaveTimer: number | undefined
let backupTimer: number | undefined
let inFlight: Promise<void> | null = null
const auth = useAuthStore()

const canAutosave = computed(() => loadedStatus.value === 'draft' && !isPreview.value)
// A new assessment is only worth creating on the server once something is in it
// A new assessment can be created once it has what the server asks for (marks from at least one
// question) - the same as Save Draft
const worthSaving = computed(() => isEdit.value || Number(form.value.total_marks) > 0)
// The server refused the save (not a lost connection): why, in its words
const autosaveRefused = ref('')

// Everything a save sends - question ids and picked PDFs left out, as a save changes those itself
const snapshot = () => JSON.stringify({
  form: form.value,
  questions: questions.value.map(q => { const { id, pdfFile, supportUploads, ...rest } = q as any; return { ...rest, supportPending: supportUploads?.length || 0 } }),
  classes: selectedClassIds.value,
  topics: selectedTopicIds.value,
  outcomes: selectedLearningOutcomeIds.value,
  construct: selectedConstructId.value,
  countsIn: countsInTermId.value
})
const isDirty = computed(() => {
  void changeTick.value
  return ready.value && snapshot() !== savedSnapshot.value
})

// After a save or a load: wait for the watchers that tidy the form (title, total marks) to settle
const markSaved = async () => {
  await nextTick()
  await new Promise(r => setTimeout(r, 400))
  savedSnapshot.value = snapshot()
  lastSavedAt.value = new Date()
  autosaveFailed.value = false
  clearBackup()
}

const waitForAutosave = async () => {
  if (autosaveTimer) { clearTimeout(autosaveTimer); autosaveTimer = undefined }
  if (inFlight) await inFlight
}

const scheduleAutosave = (delay = AUTOSAVE_DELAY) => {
  if (autosaveTimer) clearTimeout(autosaveTimer)
  autosaveTimer = window.setTimeout(runAutosave, delay)
}

const runAutosave = async () => {
  autosaveTimer = undefined
  if (!canAutosave.value || !worthSaving.value || !isDirty.value) return
  if (saving.value || publishing.value || previewing.value || inFlight) { scheduleAutosave(); return }
  autoSaving.value = true
  const snap = snapshot()
  inFlight = (async () => {
    try {
      const assignmentId = await persistAssignment()
      if (!assignmentId) throw new Error('not saved')
      // A new assessment now has a home - the same page, at its edit address
      if (!isEdit.value) await router.replace(`/teacher/assignments/${assignmentId}/edit`)
      savedSnapshot.value = snap
      lastSavedAt.value = new Date()
      autosaveFailed.value = false
      autosaveRefused.value = ''
      if (snapshot() === snap) clearBackup()
    } catch (err: any) {
      if (!isEdit.value && createdId.value) await router.replace(`/teacher/assignments/${createdId.value}/edit`)
      if (err?.response?.status === 422) {
        // fixed by the teacher, not by trying again - the next change tries again
        const errors = err.response.data?.errors
        autosaveRefused.value = String((errors && Object.values(errors)[0]) || err.response.data?.message || 'Some details are missing')
        autosaveFailed.value = false
      } else {
        autosaveFailed.value = true
      }
    }
  })()
  await inFlight
  inFlight = null
  autoSaving.value = false
  // try again later after a failure; save again if more was typed meanwhile
  if (autosaveFailed.value) scheduleAutosave(30000)
  else if (isDirty.value) scheduleAutosave()
}

// The copy kept on this device, per teacher and per assessment
const backupKey = () => `assessment-backup:${auth.user?.id ?? 0}:${route.params.id || 'new'}`
const saveBackup = () => {
  try {
    localStorage.setItem(backupKey(), JSON.stringify({
      at: Date.now(),
      form: form.value,
      questions: questions.value.map(q => { const { pdfFile, supportUploads, supportRemoveIds, ...rest } = q as any; return rest })
    }))
  } catch { /* storage full or blocked - the server save still runs */ }
}
const clearBackup = () => {
  try { localStorage.removeItem(backupKey()) } catch { /* ignore */ }
  try { localStorage.removeItem(`assessment-backup:${auth.user?.id ?? 0}:new`) } catch { /* ignore */ }
}

watch([form, questions, selectedClassIds, selectedTopicIds, selectedLearningOutcomeIds, selectedConstructId, countsInTermId], () => {
  if (!ready.value) return
  changeTick.value++
  if (!isDirty.value) return
  if (backupTimer) clearTimeout(backupTimer)
  backupTimer = window.setTimeout(saveBackup, 1000)
  if (canAutosave.value) scheduleAutosave()
}, { deep: true })

// Offering a kept copy back: the questions and the settings typed in (class, topic and outcome
// choices are quick to pick again, and come back with the server copy)
const backupOffer = ref<{ questions: number; when: string; data: any } | null>(null)
const checkBackup = () => {
  try {
    const raw = localStorage.getItem(backupKey())
    if (!raw) return
    const data = JSON.parse(raw)
    const sameQuestions = JSON.stringify((data.questions || []).map((q: any) => { const { id, ...r } = q; return r }))
      === JSON.stringify(questions.value.map(q => { const { id, pdfFile, supportUploads, supportRemoveIds, ...r } = q as any; return r }))
    if (sameQuestions && JSON.stringify(data.form) === JSON.stringify(form.value)) { clearBackup(); return }
    backupOffer.value = {
      questions: (data.questions || []).length,
      when: new Date(data.at).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }),
      data
    }
  } catch { /* a broken copy is ignored */ }
}
const KEEP_FROM_SERVER = ['subject_id', 'classTarget', 'assessment_category', 'academic_year', 'academic_year_id', 'term_id'] as const
const restoreBackup = () => {
  const data = backupOffer.value?.data
  if (!data) return
  const keep: Record<string, unknown> = {}
  for (const k of KEEP_FROM_SERVER) keep[k] = (form.value as any)[k]
  form.value = { ...form.value, ...data.form, ...keep }
  questions.value = data.questions || []
  // questions saved on the server before but missing from the copy are deleted on the next save
  backupOffer.value = null
  showToast('success', 'Your unsaved work is back')
}
const discardBackup = () => {
  clearBackup()
  backupOffer.value = null
}

// What the header says about saving
const saveState = computed<{ text: string; tone: string; dot: string } | null>(() => {
  const time = (d: Date) => d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
  if (autoSaving.value || saving.value) return { text: 'Saving…', tone: 'text-gray-500 dark:text-gray-400', dot: 'bg-gray-400 animate-pulse' }
  if (autosaveFailed.value) return { text: 'Not saved - no connection. Kept on this device; trying again.', tone: 'text-rose-600 dark:text-rose-300', dot: 'bg-rose-500' }
  if (autosaveRefused.value && isDirty.value) return { text: `Not saved yet: ${autosaveRefused.value}. Kept on this device.`, tone: 'text-amber-700 dark:text-amber-300', dot: 'bg-amber-500' }
  if (isDirty.value) {
    if (canAutosave.value && worthSaving.value) return { text: 'Unsaved changes - saving in a moment', tone: 'text-gray-500 dark:text-gray-400', dot: 'bg-amber-400' }
    if (canAutosave.value) return { text: 'Kept on this device - saves by itself once it has a question with marks', tone: 'text-gray-500 dark:text-gray-400', dot: 'bg-amber-400' }
    if (!canAutosave.value) return { text: 'Unsaved changes - this assessment is published, so press Save to update it', tone: 'text-amber-700 dark:text-amber-300', dot: 'bg-amber-500' }
    return null
  }
  if (lastSavedAt.value) return { text: `${canAutosave.value ? 'Saved automatically' : 'Saved'} at ${time(lastSavedAt.value)}`, tone: 'text-emerald-700 dark:text-emerald-300', dot: 'bg-emerald-500' }
  return canAutosave.value && isEdit.value ? { text: 'Changes save automatically', tone: 'text-gray-500 dark:text-gray-400', dot: 'bg-emerald-500' } : null
})

// Leaving with unsaved changes: save a draft on the way out, or ask first
const onBeforeUnload = (e: BeforeUnloadEvent) => {
  if (!isDirty.value) return
  saveBackup()
  e.preventDefault()
  e.returnValue = ''
}
window.addEventListener('beforeunload', onBeforeUnload)
onUnmounted(() => {
  window.removeEventListener('beforeunload', onBeforeUnload)
  if (autosaveTimer) clearTimeout(autosaveTimer)
  if (backupTimer) clearTimeout(backupTimer)
})
// Moving within the builder (a new assessment getting its edit address) is not leaving it
const BUILDER_ROUTES = ['AssignmentBuilder', 'AssignmentView', 'AssignmentEdit']
onBeforeRouteLeave(async (to) => {
  if (BUILDER_ROUTES.includes(String(to.name))) return true
  if (!ready.value || !isDirty.value || publishing.value) return true
  if (canAutosave.value && worthSaving.value) {
    await waitForAutosave()
    await runAutosave()
    if (!autosaveFailed.value) return true
  }
  saveBackup()
  return await confirmDialog.open({
    title: 'Leave without saving?',
    message: canAutosave.value
      ? 'Your latest changes could not be saved just now. A copy is kept on this device and offered back when you open this assessment again.'
      : 'This assessment is published, so changes are only saved when you press Save. A copy is kept on this device and offered back when you open it again.',
    confirmLabel: 'Leave',
    cancelLabel: 'Stay'
  })
})

onMounted(async () => {
  // availableClasses must be loaded before loadAssignment() tries to pre-check the right
  // Class-Stream boxes for a legacy "All Streams" assignment (it needs the full class list to
  // know which streams belong to that class level).
  await loadDropdownData()

  if (isEdit.value) {
    // "View" (?preview=true) shows the assessment's page itself - no pop-up over it
    await loadAssignment()
    // the questions' support files, shown with each question in the list
    loadQuestionFiles()
    const fromItem = Number(route.query.itembank)
    const fromPage = Number(route.query.itembank_page)
    if (fromItem && fromPage) {
      await nextTick()
      // Under the assessment's first outcome / topic, when it has one
      await addFromItemBank(fromItem, [fromPage], curriculumQuestionGroups.value[0] || null)
      router.replace({ query: {} })
    }
  }

  // "Send to Tusome" from Tusome AI: a new assessment named after the paper, its multiple-choice
  // questions waiting in the import box for the teacher to check
  if (!isEdit.value && route.query.from === 'ai') {
    const q = takeAiQuestions()
    router.replace({ query: {} })
    if (q) {
      if (!form.value.title && q.title) form.value.title = q.title
      aiQuestions.value = q
      editingQuestion.value = null
      questionForm.value = { ...questionForm.value, question_type: 'multiple_choice_single' }
      showAddQuestionModal.value = true
      mcqImportOpen.value = true
    }
  }

  // From here on, a change is a change
  await nextTick()
  await new Promise(r => setTimeout(r, 600))
  savedSnapshot.value = snapshot()
  ready.value = true
  if (isEdit.value) lastSavedAt.value = null
  checkBackup()
})
</script>

<style scoped>
.tag-pill {
  @apply inline-flex items-center px-2 py-1 rounded-md text-xs font-medium;
}

.toast-enter-active,
.toast-leave-active {
  transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
}

.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateX(100%) scale(0.8);
}
</style>

<style scoped>
/* The question window's buttons */
.q-foot-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem; height: 2.75rem; padding: 0 1rem; border-radius: 0.75rem; font-size: 0.875rem; font-weight: 600; white-space: nowrap; transition: background-color .15s, box-shadow .15s, transform .15s, color .15s; }
.q-foot-btn:hover:not(:disabled) { transform: translateY(-1px); }
.q-foot-btn:active:not(:disabled) { transform: translateY(0); }
.q-foot-btn:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
.q-foot-btn:disabled { opacity: .55; cursor: default; }
.q-foot-plain { background: #fff; color: #374151; box-shadow: inset 0 0 0 1px #d1d5db, 0 1px 2px rgba(0,0,0,.05); }
.q-foot-plain:hover:not(:disabled) { background: #f9fafb; box-shadow: inset 0 0 0 1px #9ca3af, 0 2px 6px rgba(0,0,0,.08); }
.q-foot-soft { background: #ecfdf3; color: #15803d; box-shadow: inset 0 0 0 1px #bbf7d0; }
.q-foot-soft:hover:not(:disabled) { background: #dcfce7; box-shadow: inset 0 0 0 1px #86efac, 0 2px 6px rgba(22,163,74,.15); }
.q-foot-main { background: #15803d; color: #fff; box-shadow: 0 4px 12px rgba(21,128,61,.3); }
.q-foot-main:hover:not(:disabled) { background: #166534; box-shadow: 0 6px 16px rgba(21,128,61,.38); }
</style>

<style>
html.dark .q-foot-plain { background: #1f2937; color: #e5e7eb; box-shadow: inset 0 0 0 1px #4b5563; }
html.dark .q-foot-plain:hover:not(:disabled) { background: #374151; box-shadow: inset 0 0 0 1px #6b7280; }
html.dark .q-foot-soft { background: #14271c; color: #86efac; box-shadow: inset 0 0 0 1px #166534; }
html.dark .q-foot-soft:hover:not(:disabled) { background: #1a3325; box-shadow: inset 0 0 0 1px #22c55e; }
</style>

<style>
/* Frosted glass for this page. The blur sits on a layer behind each card, never on the card itself:
   a blur on the card would trap its dropdowns underneath the next card. */
div.ab-glass {
  background-image:
    radial-gradient(closest-side at 76% 22rem, rgba(34, 197, 94, .20), transparent),
    radial-gradient(closest-side at 22% 50%, rgba(20, 184, 166, .15), transparent),
    radial-gradient(closest-side at 72% 82%, rgba(132, 204, 22, .13), transparent);
}
.ab-glass .ab-glass-card {
  position: relative;
  background: transparent;
  border: 1px solid rgba(255, 255, 255, .9);
  border-radius: 1.125rem;
  box-shadow: 0 0 0 1px rgba(21, 128, 61, .10), 0 12px 28px -18px rgba(15, 60, 35, .32);
}
.ab-glass .ab-glass-card::before {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  pointer-events: none;
  background: linear-gradient(140deg, rgba(255, 255, 255, .82), rgba(255, 255, 255, .58));
  -webkit-backdrop-filter: blur(16px) saturate(165%);
  backdrop-filter: blur(16px) saturate(165%);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, .95);
}
.ab-glass .ab-glass-card > * { position: relative; }
.ab-glass .ab-glass-card > .border-b { border-color: rgba(21, 128, 61, .12); }

.ab-glass .ab-glass-strip {
  background: linear-gradient(140deg, rgba(255, 255, 255, .86), rgba(255, 255, 255, .66));
  -webkit-backdrop-filter: blur(18px) saturate(170%);
  backdrop-filter: blur(18px) saturate(170%);
  border: 1px solid rgba(255, 255, 255, .9);
  border-radius: 1.125rem;
  box-shadow: 0 0 0 1px rgba(21, 128, 61, .12), 0 14px 30px -18px rgba(15, 60, 35, .38), inset 0 1px 0 rgba(255, 255, 255, .95);
}
.ab-glass .ab-glass-tile {
  padding: .3rem .55rem;
  border-radius: .7rem;
  background: rgba(255, 255, 255, .55);
  border: 1px solid rgba(255, 255, 255, .95);
  box-shadow: 0 0 0 1px rgba(21, 128, 61, .09), 0 2px 6px -3px rgba(15, 60, 35, .18);
}

html.dark div.ab-glass {
  background-image:
    radial-gradient(closest-side at 76% 22rem, rgba(34, 197, 94, .15), transparent),
    radial-gradient(closest-side at 22% 50%, rgba(20, 184, 166, .11), transparent),
    radial-gradient(closest-side at 72% 82%, rgba(16, 185, 129, .09), transparent);
}
html.dark .ab-glass .ab-glass-card {
  background: transparent;
  border-color: rgba(255, 255, 255, .11);
  box-shadow: 0 14px 30px -18px rgba(0, 0, 0, .8);
}
html.dark .ab-glass .ab-glass-card::before {
  background: linear-gradient(140deg, rgba(31, 41, 55, .78), rgba(17, 24, 39, .58));
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, .06);
}
html.dark .ab-glass .ab-glass-card > .border-b { border-color: rgba(255, 255, 255, .09); }
html.dark .ab-glass .ab-glass-strip {
  background: linear-gradient(140deg, rgba(31, 41, 55, .86), rgba(17, 24, 39, .70));
  border-color: rgba(255, 255, 255, .12);
  box-shadow: 0 14px 30px -18px rgba(0, 0, 0, .85), inset 0 1px 0 rgba(255, 255, 255, .06);
}
html.dark .ab-glass .ab-glass-tile {
  background: rgba(255, 255, 255, .045);
  border-color: rgba(255, 255, 255, .09);
  box-shadow: none;
}
</style>
