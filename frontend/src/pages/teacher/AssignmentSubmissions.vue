<template>
  <div class="min-h-screen">
    <!-- Header: the assessment, and how its scripts stand -->
    <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16 pt-4 sm:pt-6">
      <div class="sub-hero rounded-3xl p-4 sm:p-6">
        <div class="flex items-center gap-3 sm:gap-4">
          <button
            type="button"
            class="w-10 h-10 flex-shrink-0 rounded-2xl bg-white/80 dark:bg-gray-900/60 ring-1 ring-gray-200 dark:ring-gray-700 flex items-center justify-center text-gray-600 dark:text-gray-300 hover:text-indigo-700 hover:ring-indigo-300 transition"
            :aria-label="markingData ? 'Back to the list' : 'Back to assessments'"
            @click="markingData ? backToList() : router.push('/teacher/assignments')"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
          </button>
          <div class="min-w-0 flex-1">
            <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-indigo-600 dark:text-indigo-300">{{ markingData ? 'Marking' : 'Submissions' }}</p>
            <h1 class="text-lg sm:text-2xl font-bold text-gray-900 dark:text-white truncate">{{ assignment?.title || 'Loading...' }}</h1>
            <p v-if="assignment" class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs sm:text-sm text-gray-500 dark:text-gray-400">
              <span v-if="assignment.subject_name" class="font-semibold text-gray-700 dark:text-gray-200">{{ assignment.subject_name }}</span>
              <span v-if="assignment.assessment_category" class="px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-900/40 text-[11px] font-bold text-indigo-700 dark:text-indigo-300">{{ assignment.assessment_category }}</span>
              <span>Out of {{ fmtMarks(assignment.total_marks) }} marks</span>
            </p>
          </div>
          <RouterLink v-if="!markingData" :to="`/teacher/assignments/${route.params.id}/mark-by-question`" class="flex-shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 shadow-md shadow-indigo-600/25" title="Mark one question for every student, then the next">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"></path></svg>
            <span class="hidden sm:inline">Mark by question</span><span class="sm:hidden">By question</span>
          </RouterLink>
        </div>

        <!-- the scripts at a glance -->
        <div v-if="!markingData && submissions.length" class="mt-4 sm:mt-5 grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
          <div v-for="st in headerStats" :key="st.label" class="sub-stat rounded-2xl px-3.5 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ st.label }}</p>
            <p class="mt-0.5 text-xl sm:text-2xl font-bold tabular-nums" :class="st.tone">{{ st.value }}</p>
            <p v-if="st.note" class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ st.note }}</p>
            <span v-if="st.bar !== undefined" class="mt-1.5 block h-1.5 rounded-full bg-gray-200/80 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full transition-all duration-700" :class="st.barTone" :style="{ width: `${st.bar}%` }"></span></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16 py-4 sm:py-6">
      <!-- Loading State -->
      <div v-if="loading" class="flex items-center justify-center py-12">
        <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-indigo-600"></div>
      </div>

      <!-- Error State -->
      <div v-else-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4 sm:p-6 mb-4 sm:mb-6">
        <div class="flex items-center">
          <svg class="w-6 h-6 text-red-600 dark:text-red-400 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
          </svg>
          <p class="text-red-600 dark:text-red-400 break-words">{{ error }}</p>
        </div>
      </div>

      <!-- Submissions List -->
      <div v-else-if="!markingData">
        <!-- the scripts by where they are (to mark, marked, not handed in - never mixed), and a search -->
        <div class="mb-4 flex flex-col sm:flex-row sm:items-center gap-3">
          <nav class="sub-tabs inline-flex p-1 rounded-2xl overflow-x-auto [scrollbar-width:none]" aria-label="Scripts">
            <button
              v-for="t in listTabs"
              :key="t.key"
              type="button"
              class="flex-shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold transition-all"
              :class="listTab === t.key ? 'bg-white dark:bg-gray-700 shadow-sm text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
              :aria-pressed="listTab === t.key"
              @click="listTab = t.key"
            >
              <span class="w-2 h-2 rounded-full" :class="t.dot" aria-hidden="true"></span>
              {{ t.label }}
              <span class="min-w-[1.5rem] px-1.5 rounded-full text-[11px] font-bold tabular-nums" :class="listTab === t.key ? t.chip : 'bg-gray-200/70 dark:bg-gray-700 text-gray-500 dark:text-gray-300'">{{ t.count }}</span>
            </button>
          </nav>
          <label class="relative block sm:w-72 sm:ml-auto">
            <span class="sr-only">Search students</span>
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
            <input v-model="listSearch" type="search" :placeholder="listTab === 'marked' ? 'Search marked students' : 'Search students'" class="w-full pl-9 pr-3 py-2.5 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-400">
          </label>
          <RouterLink to="/teacher/marksheet" class="flex-shrink-0 inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-2xl text-sm font-semibold border border-emerald-200 dark:border-emerald-800 bg-white dark:bg-gray-800 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-900/20">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18M10 4v16M4 4h16a1 1 0 011 1v14a1 1 0 01-1 1H4a1 1 0 01-1-1V5a1 1 0 011-1z" /></svg>
            Marksheet
          </RouterLink>
        </div>

        <!-- once the teacher allows it, the AI gives draft marks to the scripts waiting -->
        <AiMarkingCard
          v-if="listTab === 'tomark' && aiScripts.length"
          class="mb-4"
          :assignment-id="assignmentId"
          :scripts="aiScripts"
          :label="aiScripts.length === 1 ? 'Mark the 1 waiting script' : `Mark the ${aiScripts.length} waiting scripts`"
          @marked="refreshSubmissions"
        />

        <!-- Let learners who failed (or any ticked) do it again -->
        <div v-if="pickMode && listGroups.marked.length" class="mb-4 rounded-2xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50/70 dark:bg-indigo-900/15 px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-2.5">
          <p class="flex-1 min-w-0 text-sm text-indigo-950 dark:text-indigo-100">
            <b class="font-semibold">Let learners redo it.</b>
            Tick the learners, or pick everyone below the pass mark<template v-if="passMarks !== null"> ({{ fmtMarks(passMarks) }}/{{ fmtMarks(assignment?.total_marks) }})</template>. Their first mark is kept as a record.
          </p>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" :disabled="!failedScripts.length" class="px-3 py-1.5 rounded-xl text-sm font-semibold border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-200 bg-white dark:bg-gray-900 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 disabled:opacity-50" @click="pickAllFailed">
              {{ failedScripts.length ? `Everyone who failed (${failedScripts.length})` : 'No one failed' }}
            </button>
            <button v-if="redoPicked.length" type="button" class="px-3 py-1.5 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-white/70 dark:hover:bg-gray-800" @click="redoPicked = []">Clear</button>
            <button type="button" :disabled="!redoPicked.length" class="px-3.5 py-1.5 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" @click="openBulkRedo">
              {{ redoPicked.length ? `Let ${redoPicked.length} redo…` : 'Let them redo…' }}
            </button>
          </div>
        </div>

        <!-- Let the ticked learners redo it -->
        <Teleport to="body">
          <div v-if="bulkOpen" class="fixed inset-0 z-[70] bg-black/50 flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="bulkOpen = false">
            <form class="w-full sm:max-w-md bg-white dark:bg-gray-900 rounded-t-2xl sm:rounded-2xl shadow-xl p-5" role="dialog" aria-modal="true" aria-labelledby="bulk-redo-title" @submit.prevent="bulkRedo">
              <h2 id="bulk-redo-title" class="text-lg font-bold text-gray-900 dark:text-white">Let {{ redoPicked.length }} {{ redoPicked.length === 1 ? 'learner' : 'learners' }} redo it?</h2>
              <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                Their answers are cleared and they do the assessment again from the start. Their first mark stays here as a record
                ("1st try"), and the mark of the new attempt is the one that counts. Each one is told in Tusome.
              </p>
              <label class="mt-4 block">
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Time to redo it <span class="font-normal text-gray-500">(when the deadline has passed)</span></span>
                <select v-model.number="bulkDays" class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
                  <option v-for="d in [1, 2, 3, 5, 7, 14]" :key="d" :value="d">{{ d }} {{ d === 1 ? 'day' : 'days' }} from now</option>
                </select>
              </label>
              <label class="mt-4 block">
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Message to them (optional)</span>
                <input v-model="bulkReason" type="text" maxlength="200" class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
              </label>
              <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <button type="button" class="px-4 py-2 rounded-lg text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800" @click="bulkOpen = false">Cancel</button>
                <button type="submit" :disabled="bulkBusy" class="px-4 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">
                  {{ bulkBusy ? 'Working…' : `Let ${redoPicked.length} redo it` }}
                </button>
              </div>
            </form>
          </div>
        </Teleport>

        <div class="bg-white dark:bg-gray-800 rounded-3xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 overflow-hidden">
          <!-- Phone: one compact row per learner -->
          <ul class="md:hidden divide-y divide-gray-100 dark:divide-gray-700/70">
            <li v-for="submission in shownSubmissions" :key="`m-${submission.id}`" class="flex items-center gap-3 px-3.5 py-3">
              <input v-if="pickMode" type="checkbox" class="w-5 h-5 flex-shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" :checked="isPicked(submission)" :aria-label="`Let ${submission.student_name} redo it`" @change="togglePick(submission)">
              <span class="h-10 w-10 flex-shrink-0 rounded-2xl flex items-center justify-center text-sm font-bold" :class="avatarTone(submission.student_name)">{{ initials(submission.student_name) }}</span>
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-gray-900 dark:text-white truncate">{{ submission.student_name }}</span>
                <span v-if="learnerLine(submission)" class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ learnerLine(submission) }}</span>
                <span v-if="earlierTries(submission) || submission.is_redo" class="block text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 truncate">
                  {{ [submission.is_redo && submission.redo_until && !isMarked(submission) ? `Redo until ${redoDayLabel(submission.redo_until)}` : '', earlierTries(submission)].filter(Boolean).join(' · ') }}
                </span>
                <span v-if="hasFlags(submission.id)" class="block text-[11px] font-semibold text-amber-700 dark:text-amber-400 truncate">
                  {{ [flagsFor(submission.id)?.pasted?.length ? 'Mostly pasted' : '', similarShort(submission.id), sameWrongShort(submission.id), ...fairnessShort(submission.id)].filter(Boolean).join(' · ') }}
                </span>
                <span class="mt-1 flex items-center gap-1.5 text-xs min-w-0">
                  <span class="sub-pill flex-shrink-0" :class="statusTone(submission)"><i></i>{{ statusWord(submission) }}</span>
                  <span v-if="isOut(submission)" class="truncate text-gray-500 dark:text-gray-400">{{ stoppedAt(submission) }}</span>
                  <span v-else-if="scorePct(submission) !== null" class="font-semibold tabular-nums" :class="scoreTone(scorePct(submission)!).text">{{ fmtMarks(submission.total_score) }}/{{ fmtMarks(assignment?.total_marks) }}</span>
                </span>
              </span>
              <span v-if="handedIn(submission)" class="flex-shrink-0 flex items-center gap-1">
                <button
                  class="px-3 py-2 rounded-xl text-xs font-bold"
                  :class="isMarked(submission) ? 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200' : 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'"
                  @click="selectSubmission(submission)"
                >{{ isMarked(submission) ? 'View' : 'Mark' }}</button>
                <button
                  type="button"
                  class="w-9 h-9 rounded-xl flex items-center justify-center text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700"
                  :aria-label="`More for ${submission.student_name}`"
                  aria-haspopup="menu"
                  :aria-expanded="rowMenu?.sub.id === submission.id"
                  @click.stop="toggleRowMenu($event, submission)"
                ><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg></button>
              </span>
              <button v-else-if="Number(submission.has_work)" class="flex-shrink-0 px-3 py-2 border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 rounded-xl text-xs font-bold" @click="collect(submission)">Collect &amp; mark</button>
              <span v-else class="flex-shrink-0 text-[11px] font-semibold" :class="submission.deadline_passed ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400'">{{ submission.deadline_passed ? 'Not handed in' : 'Still working' }}</span>
            </li>
          </ul>
          <div class="hidden md:block overflow-x-auto">
          <table class="w-full min-w-[720px]">
            <thead>
              <tr class="border-b border-gray-100 dark:border-gray-700">
                <th v-if="pickMode" class="pl-6 py-3.5 w-10"><span class="sr-only">Redo</span></th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Student</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Submitted</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Status</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Score</th>
                <th class="px-6 py-3.5 text-right text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700/70">
              <tr v-for="submission in shownSubmissions" :key="submission.id" class="sub-row group" :class="isPicked(submission) ? 'bg-indigo-50/60 dark:bg-indigo-900/15' : ''">
                <td v-if="pickMode" class="pl-6 py-3.5 w-10">
                  <input type="checkbox" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" :checked="isPicked(submission)" :aria-label="`Let ${submission.student_name} redo it`" @change="togglePick(submission)">
                </td>
                <td class="px-6 py-3.5">
                  <div class="flex items-center gap-3.5">
                    <span class="h-11 w-11 flex-shrink-0 rounded-2xl flex items-center justify-center text-sm font-bold" :class="avatarTone(submission.student_name)">{{ initials(submission.student_name) }}</span>
                    <div class="min-w-0">
                      <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ submission.student_name }}</p>
                      <p class="text-xs text-gray-500 dark:text-gray-400">{{ learnerLine(submission) || submission.student_email }}</p>
                      <p v-if="earlierTries(submission) || submission.is_redo" class="mt-0.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
                        {{ [submission.is_redo && submission.redo_until && !isMarked(submission) ? `Redo until ${redoDayLabel(submission.redo_until)}` : '', earlierTries(submission)].filter(Boolean).join(' · ') }}
                      </p>
                      <p v-if="flagsFor(submission.id)?.pasted?.length" class="mt-1 inline-flex items-center gap-1 mr-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300" :title="`Typed answers that came in mostly by pasting: ${flagsFor(submission.id)!.pasted!.join(', ')}`">
                        Mostly pasted: {{ flagsFor(submission.id)!.pasted!.join(', ') }}
                      </p>
                      <p v-if="flagsFor(submission.id)?.similar?.length" class="mt-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300" title="A classmate's typed answer to the same question is nearly the same">
                        {{ similarShort(submission.id) }}
                      </p>
                      <p v-if="flagsFor(submission.id)?.same_wrong?.length" class="mt-1 ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300" title="A classmate chose the same unusual wrong options on several multiple-choice questions">
                        {{ sameWrongShort(submission.id) }}
                      </p>
                      <p v-for="label in fairnessShort(submission.id)" :key="label" class="mt-1 ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                        {{ label }}
                      </p>
                    </div>
                  </div>
                </td>
                <td class="px-6 py-3.5">
                  <p class="text-sm font-medium text-gray-800 dark:text-gray-100">{{ formatDay(submission.submitted_at) }}</p>
                  <p class="text-xs text-gray-400">{{ formatTime(submission.submitted_at) }}</p>
                </td>
                <td class="px-6 py-3.5">
                  <span class="sub-pill" :class="statusTone(submission)"><i></i>{{ statusWord(submission) }}</span>
                </td>
                <td class="px-6 py-3.5">
                  <div v-if="isOut(submission)" class="min-w-[9rem]">
                    <p class="text-sm text-gray-900 dark:text-white">{{ stoppedAt(submission) }}</p>
                    <span class="mt-1 block h-1.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full bg-amber-500" :style="{ width: `${answeredPercent(submission)}%` }"></span></span>
                  </div>
                  <div v-else-if="scorePct(submission) !== null" class="flex items-center gap-3 min-w-[11rem]">
                    <span class="w-14 text-sm font-bold tabular-nums text-gray-900 dark:text-white">{{ fmtMarks(submission.total_score) }}<span class="font-medium text-gray-400">/{{ fmtMarks(assignment?.total_marks) }}</span></span>
                    <span class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full" :class="scoreTone(scorePct(submission)!).bar" :style="{ width: `${Math.max(3, scorePct(submission)!)}%` }"></span></span>
                    <span class="w-11 text-right text-xs font-bold tabular-nums" :class="scoreTone(scorePct(submission)!).text">{{ scorePct(submission) }}%</span>
                  </div>
                  <p v-else class="text-sm text-gray-400">Not marked yet</p>
                </td>
                <td class="px-6 py-3.5 text-right whitespace-nowrap">
                  <span v-if="handedIn(submission)" class="inline-flex items-center gap-1">
                  <button
                    @click="selectSubmission(submission)"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold transition-all"
                    :class="isMarked(submission) ? 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 group-hover:bg-indigo-600 group-hover:text-white' : 'bg-indigo-600 text-white hover:bg-indigo-700 shadow-sm shadow-indigo-600/30'"
                  >
                    {{ isMarked(submission) ? 'View' : 'Mark' }}
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                  </button>
                  <button
                  type="button"
                  class="w-9 h-9 rounded-xl flex items-center justify-center text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700"
                  :aria-label="`More for ${submission.student_name}`"
                  aria-haspopup="menu"
                  :aria-expanded="rowMenu?.sub.id === submission.id"
                  @click.stop="toggleRowMenu($event, submission)"
                ><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg></button>
                  </span>
                  <button v-else-if="Number(submission.has_work)" class="px-4 py-2 rounded-xl border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 text-sm font-semibold" title="Saved but never handed in: hand it in for them and mark it" @click="collect(submission)">Collect &amp; mark</button>
                  <span v-else class="text-xs font-semibold" :class="submission.deadline_passed ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400'">{{ submission.deadline_passed ? 'Deadline passed - not handed in' : 'Still working' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
          </div>

          <!-- Empty State -->
          <div v-if="shownSubmissions.length === 0" class="p-8 sm:p-14 text-center">
            <span class="mx-auto mb-4 w-16 h-16 rounded-3xl bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center">
              <svg class="w-8 h-8 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
              </svg>
            </span>
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">{{ emptyText.title }}</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ emptyText.message }}</p>
          </div>
        </div>
      </div>

      <!-- Marking View -->
      <div v-else class="grid grid-cols-1 lg:grid-cols-4 xl:grid-cols-5 gap-4 sm:gap-6">
        <!-- Questions -->
        <div class="lg:col-span-3 xl:col-span-4 space-y-4 sm:space-y-6">
          <!-- Marked: straight on to the next script waiting, without going back to the list -->
          <div v-if="justMarked" class="rounded-3xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-4 flex flex-wrap items-center gap-3">
            <p class="flex-1 min-w-0 text-sm text-emerald-900 dark:text-emerald-100">
              <b>{{ markingData.submission.student_name }}</b> is {{ markingData.submission.status === 'returned' ? 'marked and returned' : 'marked' }}.
              <template v-if="nextToMark"> {{ waitingCount }} more waiting.</template>
              <template v-else> That was the last one - everything here is marked.</template>
            </p>
            <button v-if="nextToMark" type="button" class="px-3.5 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" @click="openNext">Mark next: {{ nextToMark.student_name }} →</button>
            <button v-else type="button" class="px-3.5 py-2 rounded-lg text-sm font-semibold text-emerald-900 dark:text-emerald-100 hover:bg-emerald-100 dark:hover:bg-emerald-900/40" @click="backToList">Back to the list</button>
          </div>

          <div class="bg-white dark:bg-gray-800 rounded-3xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-4 sm:p-5 flex flex-wrap items-center gap-4">
            <span class="h-14 w-14 flex-shrink-0 rounded-2xl flex items-center justify-center text-lg font-bold" :class="avatarTone(markingData.submission.student_name)">{{ initials(markingData.submission.student_name) }}</span>
            <div class="min-w-0 flex-1">
              <h3 class="text-base sm:text-xl font-bold text-gray-900 dark:text-white break-words">{{ markingData.submission.student_name }}</h3>
              <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs">
                <span v-if="markingData.submission.class_name" class="px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-900/40 font-semibold text-indigo-700 dark:text-indigo-300">{{ classLabel(markingData.submission.class_name, markingData.submission.stream_name) }}</span>
                <span v-if="markingData.submission.admission_number" class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 font-semibold text-gray-600 dark:text-gray-300">{{ markingData.submission.admission_number }}</span>
                <span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">Submitted {{ formatDate(markingData.submission.submitted_at) }}</span>
                <span class="sub-pill" :class="statusTone(markingData.submission)"><i></i>{{ statusWord(markingData.submission) }}</span>
              </div>
            </div>
            <!-- the score so far, as a ring -->
            <div v-if="scorePct(markingData.submission) !== null" class="flex items-center gap-3 flex-shrink-0">
              <svg viewBox="0 0 44 44" class="w-14 h-14 -rotate-90" aria-hidden="true">
                <circle cx="22" cy="22" r="18" fill="none" stroke-width="5" class="stroke-gray-100 dark:stroke-gray-700" />
                <circle cx="22" cy="22" r="18" fill="none" stroke-width="5" stroke-linecap="round" :class="scoreTone(scorePct(markingData.submission)!).ring" :stroke-dasharray="`${(scorePct(markingData.submission)! / 100) * 113.1} 113.1`" />
              </svg>
              <div class="leading-tight">
                <p class="text-lg font-bold tabular-nums text-gray-900 dark:text-white">{{ fmtMarks(markingData.submission.total_score) }}<span class="text-sm font-medium text-gray-400">/{{ fmtMarks(markingData.submission.total_marks ?? assignment?.total_marks) }}</span></p>
                <p class="text-xs font-bold" :class="scoreTone(scorePct(markingData.submission)!).text">{{ scorePct(markingData.submission) }}%</p>
              </div>
            </div>
            <button v-if="nextToMark && !justMarked" type="button" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-indigo-600 hover:text-white transition" :title="`Next waiting: ${nextToMark.student_name}`" @click="openNext">
              Skip to next ({{ waitingCount }}) →
            </button>
          </div>

          <!-- Own-work signs on this script, to look at before marking (never a verdict) -->
          <div v-if="currentFlags && (currentFlags.pasted?.length || currentFlags.similar?.length || currentFlags.same_wrong?.length || currentFlags.too_fast || currentFlags.shared_device?.length || currentFlags.other_place)" class="rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/15 p-4 sm:p-5">
            <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">Check this is {{ markingData.submission.student_name }}'s own work</p>
            <ul class="mt-2 space-y-1.5 text-sm text-amber-900 dark:text-amber-100">
              <li v-if="currentFlags.pasted?.length">
                <b class="font-semibold">Mostly pasted:</b> {{ currentFlags.pasted.join(', ') }}.
                <span class="text-amber-800/80 dark:text-amber-200/80">More than half of the answer was pasted in, not typed. The details are under each answer.</span>
              </li>
              <li v-for="s in currentFlags.similar || []" :key="`${s.submission_id}-${s.question}`">
                <b class="font-semibold">{{ s.question }}</b> is {{ s.percent }}% the same as
                <button type="button" class="font-semibold underline underline-offset-2 hover:no-underline" @click="openClassmate(s.submission_id)">{{ s.student_name }}'s</button>.
                <button type="button" class="ml-1 px-2 py-0.5 rounded-md text-xs font-semibold bg-white/80 dark:bg-gray-900/60 ring-1 ring-amber-300 dark:ring-amber-800 hover:bg-white dark:hover:bg-gray-900" @click="openCompare(s.submission_id)">Compare</button>
              </li>
              <li v-for="s in currentFlags.same_wrong || []" :key="`w-${s.submission_id}`">
                <b class="font-semibold">{{ listQuestions(s.questions) }}:</b> the same wrong {{ s.questions.length === 1 ? 'answer' : 'answers' }} as
                <button type="button" class="font-semibold underline underline-offset-2 hover:no-underline" @click="openClassmate(s.submission_id)">{{ s.student_name }}</button>, which few classmates chose.
                <button type="button" class="ml-1 px-2 py-0.5 rounded-md text-xs font-semibold bg-white/80 dark:bg-gray-900/60 ring-1 ring-amber-300 dark:ring-amber-800 hover:bg-white dark:hover:bg-gray-900" @click="openCompare(s.submission_id)">Compare</button>
              </li>
              <li v-if="currentFlags.too_fast">
                <b class="font-semibold">Very quick:</b> handed in after {{ minutesLabel(currentFlags.too_fast.minutes) }} with {{ currentFlags.too_fast.percent }}%.
                <span class="text-amber-800/80 dark:text-amber-200/80">Most of the class took about {{ minutesLabel(currentFlags.too_fast.median) }}.</span>
              </li>
              <li v-for="s in currentFlags.shared_device || []" :key="`d-${s.submission_id}`">
                <b class="font-semibold">Same device:</b> handed in from the same device as
                <button type="button" class="font-semibold underline underline-offset-2 hover:no-underline" @click="openClassmate(s.submission_id)">{{ s.student_name }}</button><span v-if="s.minutes_apart !== null">, {{ s.minutes_apart < 1 ? 'within a minute' : `${minutesLabel(s.minutes_apart)} apart` }}</span>.
                <span class="text-amber-800/80 dark:text-amber-200/80">A shared lab computer can explain this.</span>
              </li>
              <li v-if="currentFlags.other_place">
                <b class="font-semibold">Signed in elsewhere:</b> the account was signed in on another device {{ currentFlags.other_place.count === 1 ? 'once' : `${currentFlags.other_place.count} times` }} during the attempt, first at {{ formatTime(currentFlags.other_place.first_at) }}.
              </li>
            </ul>
            <p class="mt-2 text-xs text-amber-800/80 dark:text-amber-200/80">These are signs, not proof: read the answers and judge. Copying a fact from the notes word for word is not cheating.</p>
            <button v-if="assignment" type="button" class="mt-3 px-3 py-1.5 rounded-lg text-sm font-semibold border border-rose-300 dark:border-rose-800 text-rose-700 dark:text-rose-300 bg-white dark:bg-gray-900 hover:bg-rose-50 dark:hover:bg-rose-900/20" @click="openRedo('own')">
              Not their own work: send back to redo…
            </button>
          </div>

          <!-- A mark changed after the learner had it back (Support\MarkChangeLog) -->
          <div v-if="currentFlags?.mark_changes?.length" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-800 p-4 text-sm text-gray-700 dark:text-gray-200">
            <p class="font-semibold text-gray-900 dark:text-white">Mark changed after release</p>
            <ul class="mt-1 space-y-1">
              <li v-for="(c, i) in currentFlags.mark_changes" :key="i">{{ formatDay(c.at) }} {{ formatTime(c.at) }}: {{ c.old ?? 'no mark' }} to {{ c.new ?? 'no mark' }}, by {{ c.by }}</li>
            </ul>
          </div>

          <div
            v-for="(question, index) in scriptQuestions"
            :key="question.id"
            class="sub-q bg-white dark:bg-gray-800 rounded-3xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-4 sm:p-6"
            data-mark-question
          >
            <div class="mb-5">
              <!-- the number, the question and its marks on one line -->
              <div class="flex items-start gap-3">
                <span class="inline-flex h-9 min-w-[2.5rem] flex-shrink-0 items-center justify-center rounded-xl bg-indigo-600 px-2 text-sm font-bold text-white shadow-sm shadow-indigo-600/30">{{ question._label || `Q${index + 1}` }}</span>
                <div class="min-w-0 flex-1 overflow-x-auto pt-0.5">
                  <div v-if="question.question_text" class="text-[15px] font-medium leading-relaxed text-gray-900 dark:text-white break-words [&_p]:m-0 [&_p+p]:mt-2 [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.question_text)"></div>
                  <div v-else-if="question.scenario_text" class="text-[15px] leading-relaxed text-gray-700 dark:text-gray-300 break-words [&_p]:m-0 [&_p+p]:mt-2 [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.scenario_text)"></div>
                </div>
                <span class="mt-0.5 inline-flex flex-shrink-0 items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-bold tabular-nums text-gray-700 dark:bg-gray-700 dark:text-gray-200 whitespace-nowrap">{{ fmtMarks(question.marks) }} {{ Number(question.marks) === 1 ? 'mark' : 'marks' }}</span>
              </div>
            </div>

            <MarkingGuideBox class="mb-4" :guides="[{ label: '', text: question.marking_guide }]" />

            <!-- How the typed answer got there (typed or pasted, time spent): the answer page's counts -->
            <p
              v-if="!isObjective(question) && typingFor(question)"
              class="-mt-2 mb-4 inline-flex flex-wrap items-center gap-x-1.5 px-2.5 py-1 rounded-lg text-xs font-medium"
              :class="typingFor(question)!.warn ? 'bg-amber-50 text-amber-900 ring-1 ring-amber-200 dark:bg-amber-900/20 dark:text-amber-100 dark:ring-amber-800' : 'bg-gray-50 text-gray-600 dark:bg-gray-700/50 dark:text-gray-300'"
            >
              <b class="font-semibold">Typed answer:</b> {{ typingFor(question)!.text }}
            </p>

            <!-- Objective (MCQ/true-false) questions: the answer in words -->
            <div v-if="isObjective(question)" class="sm:ml-12 flex items-center gap-3 p-3.5 sm:p-4 rounded-2xl ring-1" :class="objectiveRight(question) === null ? 'bg-gray-50 ring-gray-200 dark:bg-gray-700/50 dark:ring-gray-700' : objectiveRight(question) ? 'bg-emerald-50 ring-emerald-200 dark:bg-emerald-900/20 dark:ring-emerald-800' : 'bg-rose-50 ring-rose-200 dark:bg-rose-900/20 dark:ring-rose-800'">
              <span class="w-9 h-9 flex-shrink-0 rounded-xl flex items-center justify-center text-white" :class="objectiveRight(question) === null ? 'bg-gray-400' : objectiveRight(question) ? 'bg-emerald-500' : 'bg-rose-500'" aria-hidden="true">
                <svg v-if="objectiveRight(question)" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                <svg v-else-if="objectiveRight(question) === false" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 8v4m0 4h.01" /></svg>
              </span>
              <div class="min-w-0 flex-1">
                <p class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Student's answer</p>
                <p class="text-gray-900 dark:text-white font-medium whitespace-pre-line break-words">{{ objectiveAnswerText(question, question.answer?.answer_text) || '(No answer provided)' }}</p>
              </div>
              <span v-if="objectiveRight(question) !== null" class="flex-shrink-0 px-2.5 py-1 rounded-full text-xs font-bold" :class="objectiveRight(question) ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'">{{ objectiveRight(question) ? 'Correct' : 'Wrong' }}</span>
            </div>

            <!-- Free-response question: typed answer (annotatable), drawing layer, and PDF/image
                 evidence, all rendered inside TeacherMarkingCanvas -->
            <template v-else-if="!question._context">
              <!-- keyed by the script too: the next student's questions have the same ids, and a
                   reused canvas would keep (and save) the last student's ticks -->
              <TeacherMarkingCanvas
                :key="`${markingData.submission.id}-${question.id}`"
                :question="question"
                :assignment-id="assignmentId"
                :submission-id="markingData.submission.id"
                :student-name="markingData.submission.student_name"
              />
            </template>
            <!-- this question's score box (MarkingPanel puts it here), in the sheet's bottom-right corner -->
            <div
              v-if="question._slotFor"
              :id="`mark-slot-${question._slotFor}`"
              class="mark-slot"
              :class="hasSheet(question) ? 'mark-slot--over' : 'mark-slot--flow'"
            ></div>
          </div>

        </div>

        <!-- Marking Sidebar -->
        <div class="lg:col-span-1 xl:col-span-1">
          <div class="lg:sticky lg:top-6">
            <!-- The AOI's marking guide (from its suggested scenario), beside the work -->
            <div v-if="markingGuide" class="mb-4 bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-violet-200 dark:border-violet-800 p-4">
              <button type="button" class="w-full flex items-center gap-2 text-left" @click="guideOpen = !guideOpen">
                <span class="flex-1 min-w-0">
                  <span class="block text-sm font-bold text-violet-800 dark:text-violet-200">Marking guide</span>
                  <span class="block text-[11px] text-gray-500 dark:text-gray-400">Score each criterion 0–3</span>
                </span>
                <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': guideOpen }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
              </button>
              <div v-if="guideOpen && markingGuide.expected_answer" class="mt-2 rounded-md border border-emerald-200 dark:border-emerald-800 bg-emerald-50/70 dark:bg-emerald-900/15 p-2">
                <p class="text-xs font-bold text-emerald-800 dark:text-emerald-200">Expected answer</p>
                <p class="text-xs text-gray-700 dark:text-gray-200 mt-0.5 whitespace-pre-line">{{ markingGuide.expected_answer }}</p>
              </div>
              <dl v-if="guideOpen" class="mt-2 space-y-2 max-h-[40vh] overflow-y-auto">
                <div v-for="c in markingGuide.criteria" :key="c.criterion" class="rounded-md bg-violet-50/70 dark:bg-violet-900/15 p-2">
                  <dt class="text-xs font-bold text-violet-800 dark:text-violet-200">{{ c.criterion }}</dt>
                  <dd class="text-xs text-gray-700 dark:text-gray-200 mt-0.5">{{ c.look_for }}</dd>
                </div>
              </dl>
            </div>
            <AiMarkingCard
              v-if="markingData.submission.status === 'submitted' || markingData.submission.status === 'marking'"
              class="mb-4"
              :assignment-id="assignmentId"
              :scripts="[Number(markingData.submission.id)]"
              :has-ai-marks="hasAiMarks"
              label="Mark this script"
              @marked="hasAiMarks = true"
            />
            <MarkingPanel
              :key="markingData.submission.id"
              :questions="markingData.questions"
              :assignment-id="assignmentId"
              :submission-id="markingData.submission.id"
              :status="markingData.submission.status"
              :total-marks="Number(markingData.submission.total_marks)"
              :initial-feedback="markingData.submission.feedback || ''"
              inline
              @status-changed="onStatusChanged"
            />
          </div>
        </div>
      </div>
    </div>
    <!-- a row's "more" menu, over the page so the table's scroll box doesn't cut it off -->
    <Teleport to="body">
      <div
        v-if="rowMenu"
        role="menu"
        class="fixed z-[60] w-56 py-1.5 rounded-xl bg-white dark:bg-gray-800 shadow-xl ring-1 ring-gray-200 dark:ring-gray-700"
        :style="{ top: `${rowMenu.top}px`, right: `${rowMenu.right}px` }"
        @click.stop
      >
        <button v-if="rowMenu.sub.status === 'graded'" type="button" role="menuitem" class="w-full flex items-center gap-2.5 px-3.5 py-2.5 text-left text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700/60 disabled:opacity-50" :disabled="rowBusy" @click="rowAction('return')">
          <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
          Return to student
        </button>
        <button v-if="rowMenu.sub.status === 'returned'" type="button" role="menuitem" class="w-full flex items-center gap-2.5 px-3.5 py-2.5 text-left text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700/60 disabled:opacity-50" :disabled="rowBusy" @click="rowAction('reopen')">
          <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20h4L19.5 8.5a2.5 2.5 0 00-3.6-3.6L4 16.4V20z" /></svg>
          Take back to mark again
        </button>
        <button v-if="rowMenu.sub.student_id" type="button" role="menuitem" class="w-full flex items-center gap-2.5 px-3.5 py-2.5 text-left text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700/60 disabled:opacity-50" @click="messageLearner">
          <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5M21 12a9 9 0 01-13.5 7.8L3 21l1.2-4.5A9 9 0 1121 12z" /></svg>
          Message
        </button>
        <div class="my-1 border-t border-gray-100 dark:border-gray-700"></div>
        <button
          type="button"
          role="menuitem"
          class="w-full flex items-center gap-2.5 px-3.5 py-2.5 text-left text-sm font-semibold text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-900/20"
          @click="redoFromMenu"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.6 15A7 7 0 0018.4 15M18.4 9A7 7 0 005.6 9" /></svg>
          Redo
        </button>
      </div>
    </Teleport>

    <!-- Two scripts side by side, from an own-work sign -->
    <CompareScriptsDialog
      v-if="compareWith && markingData"
      :assignment-id="assignmentId"
      :a="markingData.submission.id"
      :b="compareWith"
      @close="compareWith = null"
      @open="compareOpenScript"
    />

    <!-- Deleting the work, so the learner can do it again -->
    <Teleport to="body">
      <div v-if="redoOpen && redoTarget" class="fixed inset-0 z-[70] bg-black/50 flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="redoOpen = false">
        <div class="w-full sm:max-w-md bg-white dark:bg-gray-900 rounded-t-2xl sm:rounded-2xl shadow-xl p-5" role="dialog" aria-modal="true" aria-labelledby="redo-title">
          <h2 id="redo-title" class="text-lg font-bold text-gray-900 dark:text-white">Delete {{ redoTarget.student_name }}'s work?</h2>
          <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
            Everything they handed in for this assessment is deleted: their answers, files, and any marks and comments on them.
            The assessment becomes new for them again, so they can do it from the start and hand it in afresh. This can't be undone.
          </p>
          <label v-if="deadlinePassed" class="mt-4 block">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">The deadline has passed. Time to redo it</span>
            <select v-model.number="redoDays" class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
              <option v-for="d in [1, 2, 3, 5, 7, 14]" :key="d" :value="d">{{ d }} {{ d === 1 ? 'day' : 'days' }} from now</option>
            </select>
          </label>
          <p v-else class="mt-3 text-xs text-gray-500 dark:text-gray-400">They have until the assessment's deadline to do it again.</p>
          <div class="mt-4">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Why</span>
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Why the work is sent back">
              <button
                v-for="k in ([['wrong', 'Wrong work handed in'], ['own', 'Not their own work']] as const)"
                :key="k[0]"
                type="button"
                role="radio"
                :aria-checked="redoKind === k[0]"
                class="px-3 py-2 rounded-lg border text-sm font-semibold text-left"
                :class="redoKind === k[0] ? 'border-indigo-500 bg-indigo-50 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-200' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800'"
                @click="setRedoKind(k[0])"
              >{{ k[1] }}</button>
            </div>
          </div>
          <label class="mt-4 block">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Message to the student (optional)</span>
            <input v-model="redoReason" type="text" maxlength="200" placeholder="e.g. You uploaded the wrong file. Please do it again." class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
          </label>
          <label class="mt-4 flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer">
            <input v-model="redoSure" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-gray-300 text-rose-600 focus:ring-rose-500">
            <span>Yes, delete {{ redoTarget.student_name }}'s work on this assessment</span>
          </label>
          <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" class="px-4 py-2 rounded-lg text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800" @click="redoOpen = false">Cancel</button>
            <button type="button" class="px-4 py-2 rounded-lg text-sm font-semibold bg-rose-600 text-white hover:bg-rose-700 disabled:opacity-50 disabled:cursor-not-allowed" :disabled="redoBusy || !redoSure" @click="clearForRedo">
              {{ redoBusy ? 'Deleting…' : 'Delete work and let them redo' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup lang="ts">
import { safeHtml } from '@/utils/safeHtml'
import { fmtMarks } from '@/utils/marks'
import { computed, ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import TeacherMarkingCanvas from '@/components/assignment/TeacherMarkingCanvas.vue'
import MarkingPanel from '@/components/assignment/MarkingPanel.vue'
import AiMarkingCard from '@/components/assignment/AiMarkingCard.vue'
import MarkingGuideBox from '@/components/assignment/MarkingGuideBox.vue'
import CompareScriptsDialog from '@/components/assignment/CompareScriptsDialog.vue'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { objectiveAnswerText } from '@/utils/objectiveAnswer'
import { mostlyPasted, parseTypingStats } from '@/composables/answerIntegrity'
import { classLabel } from '@/utils/classLabel'

/** "S.3 A · 25-12345" - the learner's class, stream and admission number under their name */
const learnerLine = (sub: any) => [classLabel(sub.class_name, sub.stream_name), sub.admission_number].filter(Boolean).join(' · ')

const toast = useToastStore()
const confirmDialog = useConfirmStore()

const router = useRouter()
const route = useRoute()

const API_BASE = '/api'

const assignmentId = ref<number>(parseInt(route.params.id as string))
const assignment = ref<any>(null)
const submissions = ref<any[]>([])
// the list's tabs: scripts waiting to be marked, marked ones, and not handed in
type ListTab = 'tomark' | 'marked' | 'out'
const listTab = ref<ListTab>('tomark')
const isMarked = (sub: any) => sub.status === 'graded' || sub.status === 'returned'
const isOut = (sub: any) => sub.status === 'in_progress' || sub.status === 'draft' || !sub.status || !sub.submitted_at
const handedIn = (sub: any) => isMarked(sub) || !isOut(sub)
// Work never handed in: where the learner stopped
const answeredPercent = (sub: any) => (sub.questions_total ? Math.round((sub.questions_answered / sub.questions_total) * 100) : 0)
const stoppedAt = (sub: any) => sub.questions_total
  ? `${sub.deadline_passed ? 'Stopped at' : 'So far'} ${sub.questions_answered} of ${sub.questions_total} questions (${answeredPercent(sub)}%)`
  : 'Started'
const statusWord = (sub: any) => (sub.redo_pending
  ? 'Redo - not started'
  : isOut(sub) ? (sub.deadline_passed ? 'Not handed in' : sub.is_redo ? 'Redoing' : 'Started') : capitalizeFirst(sub.status))

// ---- Redo for learners who failed (Teacher\MarkingController::redoForLearners): tick learners on
// the Marked tab (or "everyone who failed") and let them do it again from the start. Their first
// mark is kept and shown as "1st try: 4/20"; the new attempt's mark is the one that counts.
/** The pass line in marks: the assessment's pass mark, or half the marks when it has none */
const passMarks = computed<number | null>(() => {
  const p = assignment.value?.pass_mark
  if (p !== null && p !== undefined && p !== '') return Number(p)
  const total = Number(assignment.value?.total_marks || 0)
  return total > 0 ? total / 2 : null
})
const failed = (sub: any) => isMarked(sub) && passMarks.value !== null && Number(sub.total_score) < passMarks.value
const pickMode = computed(() => listTab.value === 'marked' && !!assignment.value)
const redoPicked = ref<number[]>([])
const isPicked = (sub: any) => redoPicked.value.includes(sub.id)
const togglePick = (sub: any) => {
  redoPicked.value = isPicked(sub) ? redoPicked.value.filter(id => id !== sub.id) : [...redoPicked.value, sub.id]
}
const failedScripts = computed(() => listGroups.value.marked.filter(failed))
const pickAllFailed = () => { redoPicked.value = failedScripts.value.map(s => s.id) }
const ORDINALS = ['1st', '2nd', '3rd', '4th', '5th']
/** "1st try: 4/20 · 2nd try: 7/20" - the marks of attempts cleared for a redo */
const earlierTries = (sub: any) => (sub.previous_scores || [])
  .map((p: any, i: number) => `${ORDINALS[i] ?? `${i + 1}th`} try: ${fmtMarks(p.score)}/${fmtMarks(p.total ?? assignment.value?.total_marks)}`)
  .join(' · ')
const redoDayLabel = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : '')
const bulkOpen = ref(false)
const bulkDays = ref(3)
const bulkReason = ref('')
const bulkBusy = ref(false)
const openBulkRedo = () => {
  bulkDays.value = 3
  bulkReason.value = 'You did not pass this assessment. Read the notes again and do it once more.'
  bulkOpen.value = true
}
const bulkRedo = async () => {
  if (!redoPicked.value.length) return
  bulkBusy.value = true
  try {
    const res = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId.value}/redo`, {
      submission_ids: redoPicked.value,
      redo_days: bulkDays.value,
      reason: bulkReason.value.trim()
    })
    toast.success(res.data?.message || 'They can redo it')
    bulkOpen.value = false
    redoPicked.value = []
    await loadSubmissions()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'The redo could not be given')
  } finally {
    bulkBusy.value = false
  }
}
watch(listTab, () => { redoPicked.value = [] })
const listGroups = computed(() => ({
  tomark: submissions.value.filter(sub => !isMarked(sub) && !isOut(sub)),
  marked: submissions.value.filter(isMarked),
  out: submissions.value.filter(sub => !isMarked(sub) && isOut(sub))
}))
const listTabs = computed(() => [
  { key: 'tomark' as const, label: 'To mark', count: listGroups.value.tomark.length, dot: 'bg-amber-500', chip: 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' },
  { key: 'marked' as const, label: 'Marked', count: listGroups.value.marked.length, dot: 'bg-emerald-500', chip: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' },
  { key: 'out' as const, label: 'Not handed in', count: listGroups.value.out.length, dot: 'bg-gray-400', chip: 'bg-gray-200 text-gray-700 dark:bg-gray-600 dark:text-gray-100' }
])
// Marked scripts A-Z by name; any tab narrowed by the search
const listSearch = ref('')
const byName = (a: any, b: any) => String(a.student_name || '').localeCompare(String(b.student_name || ''), undefined, { sensitivity: 'base' })
const shownSubmissions = computed(() => {
  let rows = listGroups.value[listTab.value]
  if (listTab.value === 'marked') rows = rows.slice().sort(byName)
  const term = listSearch.value.trim().toLowerCase()
  if (!term) return rows
  return rows.filter(sub => [sub.student_name, sub.admission_number, sub.student_email, classLabel(sub.class_name, sub.stream_name)].some(v => String(v || '').toLowerCase().includes(term)))
})
const emptyText = computed(() => listSearch.value.trim()
  ? { title: 'No one by that name', message: `No student in this list matches "${listSearch.value.trim()}".` }
  : listTab.value === 'tomark'
  ? { title: 'Nothing to mark', message: submissions.value.length ? 'Every script handed in has been marked.' : "Students haven't handed this in yet." }
  : listTab.value === 'marked'
    ? { title: 'No marked scripts yet', message: 'Scripts move here once you mark them.' }
    : { title: 'Everyone who started has handed in', message: 'Students who have not opened it are not listed.' })
const markingData = ref<{ submission: any; questions: any[] } | null>(null)
// The script as it is read: a scenario's answers are on its parts, so the scenario is a card with
// just its text (Q2) and each part follows with its own answer to read and mark on (Q2 (a)...).
// Marks are still given on the scenario as a whole, in the marking panel (markingData.questions).
const scriptQuestions = computed(() => {
  const out: any[] = []
  ;(markingData.value?.questions || []).forEach((q, i) => {
    const parts = q.question_type === 'scenario' ? (q.sub_questions || []) : []
    // the scenario is worth what its parts add up to
    const marks = parts.length ? parts.reduce((s: number, p: any) => s + Number(p.marks || 0), 0) : q.marks
    // _slotFor: the question's score box (MarkingPanel) sits in the bottom-right corner of its
    // sheet (a question in parts is scored as one, on its last part)
    out.push({ ...q, marks, _label: `Q${i + 1}`, _context: parts.length > 0, _slotFor: parts.length ? null : q.id })
    parts.forEach((p: any, j: number) => out.push({ ...p, _label: `Q${i + 1} (${String.fromCharCode(97 + j)})`, _slotFor: j === parts.length - 1 ? q.id : null }))
  })
  return out
})

const loading = ref(false)
const error = ref<string | null>(null)

// An AOI's marking guide, saved from a suggested scenario (AssignmentBuilder's useAoiScenario)
const guideOpen = ref(true)
const markingGuide = computed<{ title: string; criteria: { criterion: string; look_for: string }[]; expected_answer?: string | null } | null>(() => {
  const raw = assignment.value?.rubric
  if (!raw) return null
  try {
    const guide = typeof raw === 'string' ? JSON.parse(raw) : raw
    return guide?.kind === 'aoi_marking_guide' && Array.isArray(guide.criteria) && guide.criteria.length ? guide : null
  } catch {
    return null
  }
})

const OBJECTIVE_TYPES = ['multiple_choice_single', 'multiple_choice_multiple', 'true_false']
function isObjective(question: any): boolean {
  return OBJECTIVE_TYPES.includes(question.question_type)
}

// a written answer, file or practical to mark on: the score box sits in its bottom-right corner.
// Otherwise (objective, or left blank) it sits under the question.
function hasSheet(question: any): boolean {
  if (isObjective(question) || question._context) return false
  if (question.practical_app) return true
  const a = question.answer
  const text = String(a?.answer_text || '').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim()
  return !!(text || a?.student_attachment_path || question.answer_attachments?.length)
}

const loadAssignment = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}`)
    if (response.data.success) {
      assignment.value = response.data.data
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to load assignment'
  }
}

// ---- AI marking (AiMarkingCard): the scripts waiting, and whether the open one has marks from it
const aiScripts = computed<number[]>(() => listGroups.value.tomark.filter(s => s.status === 'submitted' || s.status === 'marking').map(s => Number(s.id)))
const hasAiMarks = ref(false)
/** The list again without the loading screen, which would close the card and its summary */
const refreshSubmissions = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions`)
    if (response.data.success) submissions.value = response.data.data
  } catch {
    // the marks are saved; the list catches up when it is next opened
  }
}

const loadSubmissions = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions`)
    if (response.data.success) {
      submissions.value = response.data.data
      // open on what needs marking; once all are marked, on the marked ones
      if (!listGroups.value.tomark.length && listGroups.value.marked.length) listTab.value = 'marked'
      loadIntegrity()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to load submissions'
  } finally {
    loading.value = false
  }
}

// ---- Own-work checks (Teacher\MarkingController::integrity): per handed-in script, the questions
// answered mostly by pasting and classmates with nearly the same typed answer. Signs for the
// teacher to look at, never a verdict.
type SimilarTo = { submission_id: number; student_name: string; question: string; percent: number }
type SameWrongAs = { submission_id: number; student_name: string; questions: string[] }
type DeviceShare = { submission_id: number; student_name: string; minutes_apart: number | null }
type MarkChange = { old: string | null; new: string | null; by: string; at: string }
// exam fairness signs (Utils\ExamFairness) and marks changed after release, for the teacher who set it
type ScriptFlags = {
  pasted?: string[]; similar?: SimilarTo[]; same_wrong?: SameWrongAs[]
  too_fast?: { minutes: number; median: number; percent: number }
  shared_device?: DeviceShare[]
  other_place?: { count: number; first_at: string }
  mark_changes?: MarkChange[]
}
const integrity = ref<Record<number, ScriptFlags>>({})
const loadIntegrity = async () => {
  try {
    const res = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}/integrity`)
    integrity.value = res.data?.data?.scripts || {}
  } catch {
    integrity.value = {} // the checks are extra: marking works without them
  }
}
const flagsFor = (submissionId: number) => integrity.value[submissionId] || null
const hasFlags = (submissionId: number) => !!(flagsFor(submissionId)?.pasted?.length || flagsFor(submissionId)?.similar?.length || flagsFor(submissionId)?.same_wrong?.length || fairnessShort(submissionId).length)
const minutesLabel = (m: number) => (m < 1 ? 'under a minute' : m < 60 ? `${Math.round(m)} min` : `${Math.floor(m / 60)} h ${Math.round(m % 60)} min`)
/** Short labels for the exam fairness signs on a script, for the list */
const fairnessShort = (submissionId: number): string[] => {
  const f = flagsFor(submissionId)
  if (!f) return []
  return [
    f.too_fast ? `Very quick (${minutesLabel(f.too_fast.minutes)}, ${f.too_fast.percent}%)` : '',
    f.shared_device?.length ? `Same device as ${f.shared_device[0].student_name}${f.shared_device.length > 1 ? ` +${f.shared_device.length - 1} more` : ''}` : '',
    f.other_place ? 'Signed in elsewhere during it' : '',
    f.mark_changes?.length ? 'Mark changed after release' : '',
  ].filter(Boolean)
}
/** "Same wrong answers as Joel Okello (5)" - multiple choice, the classmate with the most in common */
const sameWrongShort = (submissionId: number) => {
  const list = flagsFor(submissionId)?.same_wrong || []
  if (!list.length) return ''
  return `Same wrong answers as ${list[0].student_name} (${list[0].questions.length})${list.length > 1 ? ` +${list.length - 1} more` : ''}`
}
/** "Q2, Q4 and Q9" */
const listQuestions = (qs: string[]) => (qs.length > 1 ? `${qs.slice(0, -1).join(', ')} and ${qs[qs.length - 1]}` : qs[0] || '')
// The two scripts side by side (CompareScriptsDialog)
const compareWith = ref<number | null>(null)
const openCompare = (otherSubmissionId: number) => { compareWith.value = otherSubmissionId }
const compareOpenScript = (submissionId: number) => { compareWith.value = null; openClassmate(submissionId) }
/** "Like Joel Okello's (88%)" - the closest classmate, with how many more */
const similarShort = (submissionId: number) => {
  const list = flagsFor(submissionId)?.similar || []
  if (!list.length) return ''
  const others = new Set(list.map(s => s.submission_id)).size - 1
  return `Like ${list[0].student_name}'s (${list[0].percent}%)${others > 0 ? ` +${others} more` : ''}`
}
const currentFlags = computed(() => (markingData.value ? flagsFor(markingData.value.submission.id) : null))
const openClassmate = (submissionId: number) => {
  const sub = submissions.value.find(s => s.id === submissionId)
  if (sub) { selectSubmission(sub); window.scrollTo({ top: 0, behavior: 'smooth' }) }
}

/** How a typed answer got there, from the counts the answer page kept */
const typingFor = (question: any) => {
  const s = parseTypingStats(question.answer?.typing_stats)
  if (!s || !((s.typed ?? 0) + (s.pasted ?? 0))) return null
  const typed = s.typed ?? 0
  const pasted = s.pasted ?? 0
  const parts: string[] = []
  parts.push(pasted ? `${Math.round((100 * pasted) / (typed + pasted))}% pasted` : 'All typed')
  if (pasted) parts.push(`${(s.pastes ?? 1)} paste${(s.pastes ?? 1) === 1 ? '' : 's'}, largest ${(s.largest ?? pasted).toLocaleString()} characters`)
  const mins = Math.round((s.seconds ?? 0) / 60)
  parts.push((s.seconds ?? 0) < 60 ? 'under 1 min writing' : `${mins} min writing`)
  if (s.away) parts.push(`left the page ${s.away} time${s.away === 1 ? '' : 's'}`)
  return { text: parts.join(' · '), warn: mostlyPasted(s) }
}

// ---- Mark next: the scripts still waiting (handed in, not marked yet), oldest first
const justMarked = ref(false)
const waiting = computed(() => submissions.value
  .filter(s => (s.status === 'submitted' || s.status === 'marking') && s.id !== markingData.value?.submission.id)
  .slice()
  .sort((a, b) => String(a.submitted_at || '').localeCompare(String(b.submitted_at || ''))))
const nextToMark = computed(() => waiting.value[0] ?? null)
const waitingCount = computed(() => waiting.value.length)
const openNext = async () => {
  if (!nextToMark.value) return
  await selectSubmission(nextToMark.value)
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

// Saved work the learner never handed in: hand it in for them, then mark it. Asked first only
// when they could still be working on it.
const collect = async (submission: any) => {
  if (Number(submission.can_still_work) && !await confirmDialog.open({
    title: 'Collect this script?',
    message: `${submission.student_name} has not handed this in and still has time. Collecting hands it in as it is now, and they won't be able to change it.`,
    confirmLabel: 'Collect and mark'
  })) return
  try {
    const response = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions/${submission.id}/collect`)
    submission.status = response.data.data.status
    submission.submitted_at = response.data.data.submitted_at
    await selectSubmission(submission)
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'The script could not be collected')
    loadSubmissions()
  }
}

const selectSubmission = async (submission: any) => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions/${submission.id}/marking`)
    if (response.data.success) {
      markingData.value = response.data.data
      hasAiMarks.value = (markingData.value?.questions || []).some((q: any) => Number(q.question_mark?.ai_marked) > 0)
      justMarked.value = false
    }
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Failed to load submission for marking')
  }
}

const backToList = () => {
  markingData.value = null
  loadSubmissions()
}

// ---- Delete a learner's work so they can do it again (Teacher\MarkingController::clearForRedo)
const redoOpen = ref(false)
const redoDays = ref(3)
const redoReason = ref('')
const redoBusy = ref(false)
// ticked by hand each time: the delete button stays off until then
const redoSure = ref(false)
const deadlinePassed = computed(() => submissions.value.some(s => s.deadline_passed))
const OWN_WORK_MESSAGE = 'This work looks copied or written by AI, not by you. Do it again in your own words.'
const redoKind = ref<'wrong' | 'own'>('wrong')
const setRedoKind = (kind: 'wrong' | 'own') => {
  // the ready message follows the reason, unless the teacher wrote their own
  if (!redoReason.value.trim() || redoReason.value === OWN_WORK_MESSAGE) redoReason.value = kind === 'own' ? OWN_WORK_MESSAGE : ''
  redoKind.value = kind
}
// a row's "more" menu (Delete script for a redo), placed under its button
const rowMenu = ref<{ sub: any; top: number; right: number } | null>(null)
const closeRowMenu = () => { rowMenu.value = null }
const toggleRowMenu = (e: MouseEvent, sub: any) => {
  if (rowMenu.value?.sub.id === sub.id) { closeRowMenu(); return }
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect()
  const below = r.bottom + 6
  const h = 190 // the menu's height, at most: opened upwards when it would run off the bottom
  rowMenu.value = { sub, top: below + h > window.innerHeight ? Math.max(8, r.top - 6 - h) : below, right: Math.max(8, window.innerWidth - r.right) }
}
// Return a marked script / take a returned one back (Teacher\MarkingController returnToStudent, reopenSubmission)
const rowBusy = ref(false)
const rowAction = async (kind: 'return' | 'reopen') => {
  const sub = rowMenu.value?.sub
  if (!sub || rowBusy.value) return
  if (kind === 'reopen' && !window.confirm(`Take ${sub.student_name}'s script back? They stop seeing the score until you return it again.`)) return
  rowBusy.value = true
  try {
    const res = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions/${sub.id}/${kind}`)
    toast.success(res.data?.message || (kind === 'return' ? 'Returned to the student' : 'Back in To mark'))
    closeRowMenu()
    loadSubmissions()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'That did not work')
  } finally {
    rowBusy.value = false
  }
}
const messageLearner = () => {
  const sub = rowMenu.value?.sub
  closeRowMenu()
  if (sub?.student_id) router.push({ path: '/teacher/chat', query: { student: String(sub.student_id) } })
}
const redoFromMenu = () => {
  const sub = rowMenu.value?.sub
  closeRowMenu()
  if (sub) openRedo('wrong', sub)
}
const onMenuKey = (e: KeyboardEvent) => { if (e.key === 'Escape') closeRowMenu() }
onMounted(() => {
  document.addEventListener('click', closeRowMenu)
  document.addEventListener('keydown', onMenuKey)
  window.addEventListener('scroll', closeRowMenu, true)
  window.addEventListener('resize', closeRowMenu)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', closeRowMenu)
  document.removeEventListener('keydown', onMenuKey)
  window.removeEventListener('scroll', closeRowMenu, true)
  window.removeEventListener('resize', closeRowMenu)
})
// whose script: the one open for marking, or a row on the list
const redoTarget = ref<{ id: number; student_name: string } | null>(null)
const openRedo = (kind: 'wrong' | 'own' = 'wrong', row?: { id: number; student_name: string }) => {
  const sub = row || markingData.value?.submission
  if (!sub) return
  redoTarget.value = { id: Number(sub.id), student_name: sub.student_name }
  redoDays.value = 3
  redoReason.value = ''
  setRedoKind(kind)
  redoSure.value = false
  redoOpen.value = true
}
const clearForRedo = async () => {
  if (!redoTarget.value || !redoSure.value) return
  redoBusy.value = true
  try {
    const res = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions/${redoTarget.value.id}/clear-for-redo`, {
      redo_days: redoDays.value,
      reason: redoReason.value.trim()
    })
    toast.success(res.data?.message || 'Work deleted. They can do it again.')
    redoOpen.value = false
    backToList()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'The work could not be deleted')
  } finally {
    redoBusy.value = false
  }
}

const onStatusChanged = (status: string) => {
  if (markingData.value) {
    markingData.value.submission.status = status
    // keep the list in step, so "waiting" counts this one as done
    const row = submissions.value.find(s => s.id === markingData.value!.submission.id)
    if (row) row.status = status
    if (status === 'graded' || status === 'returned') {
      justMarked.value = true
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  }
}

// ---- the look: initials on a colour of their own, score colours, status pills, the header figures
const AVATAR_TONES = [
  'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300',
  'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300',
  'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
  'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
  'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300',
  'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300',
]
const avatarTone = (name?: string) => AVATAR_TONES[[...String(name || '?')].reduce((n, c) => n + c.charCodeAt(0), 0) % AVATAR_TONES.length]
const initials = (name?: string) => String(name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]?.toUpperCase() || '').join('') || '?'
const scorePct = (sub: any): number | null => {
  if (sub?.total_score === null || sub?.total_score === undefined) return null
  if (sub.percentage !== null && sub.percentage !== undefined) return Math.round(Number(sub.percentage))
  const total = Number(sub.total_marks ?? assignment.value?.total_marks ?? 0)
  return total > 0 ? Math.round((Number(sub.total_score) / total) * 100) : null
}
const scoreTone = (pct: number) => pct >= 75
  ? { text: 'text-emerald-600 dark:text-emerald-400', bar: 'bg-emerald-500', ring: 'stroke-emerald-500' }
  : pct >= 50
    ? { text: 'text-indigo-600 dark:text-indigo-400', bar: 'bg-indigo-500', ring: 'stroke-indigo-500' }
    : pct >= 35
      ? { text: 'text-amber-600 dark:text-amber-400', bar: 'bg-amber-500', ring: 'stroke-amber-500' }
      : { text: 'text-rose-600 dark:text-rose-400', bar: 'bg-rose-500', ring: 'stroke-rose-500' }
const statusTone = (sub: any) => isOut(sub)
  ? (sub.deadline_passed ? 'sub-pill-rose' : 'sub-pill-gray')
  : ({ submitted: 'sub-pill-amber', marking: 'sub-pill-indigo', graded: 'sub-pill-emerald', returned: 'sub-pill-sky' } as Record<string, string>)[sub.status] || 'sub-pill-gray'
/** an objective answer right or wrong, from its automatic mark (null: not marked automatically) */
const objectiveRight = (question: any): boolean | null => {
  if (!question.answer?.answer_text) return false
  const auto = question.answer?.auto_mark
  if (auto === null || auto === undefined) return null
  return Number(question.marks) > 0 && Number(auto) >= Number(question.marks)
}
const headerStats = computed(() => {
  const marked = listGroups.value.marked
  const pcts = marked.map(scorePct).filter((p): p is number => p !== null)
  const avg = pcts.length ? Math.round(pcts.reduce((a, b) => a + b, 0) / pcts.length) : null
  const handed = submissions.value.filter(handedIn).length
  const toMark = listGroups.value.tomark.length
  return [
    { label: 'Handed in', value: handed, note: `of ${submissions.value.length} who started`, tone: 'text-gray-900 dark:text-white', bar: undefined as number | undefined, barTone: '' },
    { label: 'To mark', value: toMark, note: toMark ? 'waiting for you' : 'all caught up', tone: toMark ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400', bar: undefined as number | undefined, barTone: '' },
    { label: 'Marked', value: marked.length, note: '', tone: 'text-gray-900 dark:text-white', bar: handed ? Math.round((marked.length / handed) * 100) : 0, barTone: 'bg-emerald-500' },
    { label: 'Class average', value: avg !== null ? `${avg}%` : '-', note: avg !== null ? `${pcts.length} marked scripts` : 'once scripts are marked', tone: avg !== null ? scoreTone(avg).text : 'text-gray-400', bar: avg ?? undefined, barTone: avg !== null ? scoreTone(avg).bar : '' },
  ]
})
const formatDay = (d: string) => (d ? new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '-')
const formatTime = (d: string) => (d ? new Date(d).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) : '')

const formatDate = (dateString: string) => {
  if (!dateString) return 'N/A'
  const date = new Date(dateString)
  return date.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })
}

const capitalizeFirst = (str: string) => {
  return str.charAt(0).toUpperCase() + str.slice(1).replace(/_/g, ' ')
}

onMounted(() => {
  loadAssignment()
  loadSubmissions()
  // ?submission=<id> (e.g. the dashboard's "Mark next") opens that submission for marking
  const submissionId = Number(route.query.submission)
  if (submissionId) selectSubmission({ id: submissionId })
})
</script>

<style scoped>
.sub-hero { background: #fff; box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 12px 32px -16px rgba(30, 41, 99, .18); border: 1px solid rgba(229, 231, 235, .8); }
.sub-stat { background: #f8fafc; border: 1px solid #eef2f7; }
.sub-tabs { background: #eef1f6; }
.sub-row { transition: background-color .15s; }
.sub-row:hover { background: #f8faff; }
.mark-slot {
  position: relative;
  z-index: 21; /* over the sheet's drawing layer */
  display: flex;
  justify-content: flex-end;
  pointer-events: none;
}
/* no height of its own: the box sits in the bottom-right corner of the sheet just above it,
   joined to it (its right and bottom edges on the sheet's), and stays there */
.mark-slot--over {
  height: 0;
  align-items: flex-end;
}
.mark-slot--over :deep(.marking-panel__float),
.mark-slot--flow :deep(.marking-panel__float) {
  border-width: 1px 0 0 1px;
  border-color: #c7d2fe;
  border-radius: 14px 0 14px 0;
  box-shadow: -4px -4px 14px -8px rgba(30, 41, 99, 0.25);
  background: #f8faff;
}
.dark .mark-slot--over :deep(.marking-panel__float),
.dark .mark-slot--flow :deep(.marking-panel__float) {
  background: #1f2937;
}
/* no sheet (objective, or left blank): the same box, joined to the question card's bottom-right
   corner (out over the card's padding, its corner rounded like the card's) */
.mark-slot--flow {
  margin: 12px -16px -16px 0;
}
.mark-slot--flow :deep(.marking-panel__float) {
  border-bottom-right-radius: 24px;
}
@media (min-width: 640px) {
  .mark-slot--flow {
    margin: 12px -24px -24px 0;
  }
}
.sub-q { transition: box-shadow .2s; scroll-margin-top: calc(var(--app-chrome-top, 0px) + 12px); }
.sub-q:hover { box-shadow: 0 10px 28px -16px rgba(30, 41, 99, .25); }
.sub-pill { display: inline-flex; align-items: center; gap: .4rem; padding: .2rem .6rem; border-radius: 9999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
.sub-pill i { width: .4rem; height: .4rem; border-radius: 9999px; background: currentColor; }
.sub-pill-amber { background: #fef3c7; color: #b45309; }
.sub-pill-indigo { background: #e0e7ff; color: #4338ca; }
.sub-pill-emerald { background: #d1fae5; color: #047857; }
.sub-pill-sky { background: #e0f2fe; color: #0369a1; }
.sub-pill-rose { background: #ffe4e6; color: #be123c; }
.sub-pill-gray { background: #f1f5f9; color: #475569; }
</style>

<style>
html.dark .sub-hero { background: #1f2937; border-color: #374151; box-shadow: none; }
html.dark .sub-stat { background: #111827; border-color: #374151; }
html.dark .sub-tabs { background: #111827; }
html.dark .sub-row:hover { background: rgba(55, 65, 81, .35); }
html.dark .sub-pill-amber { background: rgba(180, 83, 9, .25); color: #fcd34d; }
html.dark .sub-pill-indigo { background: rgba(67, 56, 202, .3); color: #c7d2fe; }
html.dark .sub-pill-emerald { background: rgba(4, 120, 87, .3); color: #6ee7b7; }
html.dark .sub-pill-sky { background: rgba(3, 105, 161, .3); color: #7dd3fc; }
html.dark .sub-pill-rose { background: rgba(190, 18, 60, .3); color: #fda4af; }
html.dark .sub-pill-gray { background: #374151; color: #d1d5db; }
</style>
