<template>
  <div class="min-h-screen bg-gray-50 dark:bg-gray-950">
    <!-- Header -->
    <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
      <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 2xl:px-16 py-3 sm:py-4">
        <div class="flex items-center justify-between">
          <div class="flex items-center space-x-3 sm:space-x-4 min-w-0">
            <button
              @click="markingData ? backToList() : router.push('/teacher/assignments')"
              class="p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors flex-shrink-0"
            >
              <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
              </svg>
            </button>
            <div class="min-w-0">
              <h1 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white truncate">Assignment Submissions</h1>
              <p class="text-sm text-gray-600 dark:text-gray-400 truncate">{{ assignment?.title || 'Loading...' }}</p>
            </div>
          </div>
          <RouterLink v-if="!markingData" :to="`/teacher/assignments/${route.params.id}/mark-by-question`" class="flex-shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" title="Mark one question for every student, then the next">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"></path></svg>
            <span class="hidden sm:inline">Mark by question</span><span class="sm:hidden">By question</span>
          </RouterLink>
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
        <!-- the scripts by where they are: to mark, marked, not handed in - never mixed -->
        <nav class="mb-3 flex gap-1.5 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-1 [scrollbar-width:none]" aria-label="Scripts">
          <button
            v-for="t in listTabs"
            :key="t.key"
            type="button"
            class="flex-shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold border transition-colors"
            :class="listTab === t.key ? t.on : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:border-gray-300 dark:hover:border-gray-600'"
            :aria-pressed="listTab === t.key"
            @click="listTab = t.key"
          >
            <span class="w-2 h-2 rounded-full" :class="t.dot" aria-hidden="true"></span>
            {{ t.label }}
            <span class="px-1.5 rounded-md text-[11px] font-bold tabular-nums" :class="listTab === t.key ? 'bg-white/25' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-300'">{{ t.count }}</span>
          </button>
          <RouterLink to="/teacher/marksheet" class="flex-shrink-0 ml-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-sm font-semibold border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-900/20">Marksheet</RouterLink>
        </nav>
        <!-- find a learner by name or admission number in the tab that's open -->
        <label class="mb-3 relative block sm:max-w-sm">
          <span class="sr-only">Search students</span>
          <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
          <input v-model="listSearch" type="search" :placeholder="listTab === 'marked' ? 'Search marked students' : 'Search students'" class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-white">
        </label>
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
          <!-- Phone: one compact row per learner -->
          <ul class="md:hidden divide-y divide-gray-100 dark:divide-gray-700">
            <li v-for="submission in shownSubmissions" :key="`m-${submission.id}`" class="flex items-center gap-2.5 px-3 py-2.5">
              <span class="h-9 w-9 flex-shrink-0 rounded-full bg-indigo-100 dark:bg-indigo-900 flex items-center justify-center text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ submission.student_name?.charAt(0) || '?' }}</span>
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-gray-900 dark:text-white truncate">{{ submission.student_name }}</span>
                <span v-if="learnerLine(submission)" class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ learnerLine(submission) }}</span>
                <span v-if="hasFlags(submission.id)" class="block text-[11px] font-semibold text-amber-700 dark:text-amber-400 truncate">
                  {{ [flagsFor(submission.id)?.pasted?.length ? 'Mostly pasted' : '', similarShort(submission.id)].filter(Boolean).join(' · ') }}
                </span>
                <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400 min-w-0">
                  <span :class="getStatusClasses(submission.status)" class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full flex-shrink-0">{{ statusWord(submission) }}</span>
                  <span v-if="isOut(submission)" class="truncate">{{ stoppedAt(submission) }}</span>
                  <span v-else class="truncate">{{ fmtMarks(submission.total_score) }} / {{ fmtMarks(assignment?.total_marks) }}</span>
                </span>
              </span>
              <button
                v-if="handedIn(submission)"
                class="flex-shrink-0 px-3 py-1.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 text-xs font-bold"
                @click="selectSubmission(submission)"
              >{{ isMarked(submission) ? 'View' : 'Mark' }}</button>
              <button v-else-if="Number(submission.has_work)" class="flex-shrink-0 px-3 py-1.5 border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 rounded-lg text-xs font-bold" @click="collect(submission)">Collect &amp; mark</button>
              <span v-else class="flex-shrink-0 text-[11px] font-semibold" :class="submission.deadline_passed ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400'">{{ submission.deadline_passed ? 'Not handed in' : 'Still working' }}</span>
            </li>
          </ul>
          <div class="hidden md:block overflow-x-auto">
          <table class="w-full min-w-[640px]">
            <thead class="bg-gray-50 dark:bg-gray-700">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Student</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Submitted</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Status</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Score</th>
                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
              <tr v-for="submission in shownSubmissions" :key="submission.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                <td class="px-6 py-4">
                  <div class="flex items-center">
                    <div class="h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900 flex items-center justify-center">
                      <span class="text-indigo-600 dark:text-indigo-400 font-medium">
                        {{ submission.student_name?.charAt(0) || '?' }}
                      </span>
                    </div>
                    <div class="ml-4">
                      <p class="text-sm font-medium text-gray-900 dark:text-white">{{ submission.student_name }}</p>
                      <p class="text-xs text-gray-500 dark:text-gray-400">{{ learnerLine(submission) || submission.student_email }}</p>
                      <p v-if="flagsFor(submission.id)?.pasted?.length" class="mt-1 inline-flex items-center gap-1 mr-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300" :title="`Typed answers that came in mostly by pasting: ${flagsFor(submission.id)!.pasted!.join(', ')}`">
                        Mostly pasted: {{ flagsFor(submission.id)!.pasted!.join(', ') }}
                      </p>
                      <p v-if="flagsFor(submission.id)?.similar?.length" class="mt-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 dark:bg-amber-900/25 text-[11px] font-semibold text-amber-800 dark:text-amber-300" title="A classmate's typed answer to the same question is nearly the same">
                        {{ similarShort(submission.id) }}
                      </p>
                    </div>
                  </div>
                </td>
                <td class="px-6 py-4">
                  <p class="text-sm text-gray-900 dark:text-white">{{ formatDate(submission.submitted_at) }}</p>
                </td>
                <td class="px-6 py-4">
                  <span :class="getStatusClasses(submission.status)" class="px-2 py-1 text-xs font-medium rounded-full">
                    {{ statusWord(submission) }}
                  </span>
                </td>
                <td class="px-6 py-4">
                  <div v-if="isOut(submission)" class="min-w-[9rem]">
                    <p class="text-sm text-gray-900 dark:text-white">{{ stoppedAt(submission) }}</p>
                    <span class="mt-1 block h-1.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full bg-amber-500" :style="{ width: `${answeredPercent(submission)}%` }"></span></span>
                  </div>
                  <p v-else class="text-sm text-gray-900 dark:text-white">
                    {{ fmtMarks(submission.total_score) }} / {{ fmtMarks(assignment?.total_marks) }}
                  </p>
                </td>
                <td class="px-6 py-4 text-right">
                  <button
                    v-if="handedIn(submission)"
                    @click="selectSubmission(submission)"
                    class="px-4 py-2 rounded-lg transition-colors text-sm"
                    :class="isMarked(submission) ? 'border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700' : 'bg-indigo-600 text-white hover:bg-indigo-700'"
                  >
                    {{ isMarked(submission) ? 'View / change' : 'Mark' }}
                  </button>
                  <button v-else-if="Number(submission.has_work)" class="px-4 py-2 rounded-lg border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 text-sm font-semibold" title="Saved but never handed in: hand it in for them and mark it" @click="collect(submission)">Collect &amp; mark</button>
                  <span v-else class="text-xs font-semibold" :class="submission.deadline_passed ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400'">{{ submission.deadline_passed ? 'Deadline passed - not handed in' : 'Still working' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
          </div>

          <!-- Empty State -->
          <div v-if="shownSubmissions.length === 0" class="p-6 sm:p-12 text-center">
            <svg class="w-12 h-12 sm:w-16 sm:h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
            </svg>
            <h3 class="text-lg sm:text-xl font-semibold text-gray-900 dark:text-white mb-2">{{ emptyText.title }}</h3>
            <p class="text-sm sm:text-base text-gray-600 dark:text-gray-400">{{ emptyText.message }}</p>
          </div>
        </div>
      </div>

      <!-- Marking View -->
      <div v-else class="grid grid-cols-1 lg:grid-cols-4 xl:grid-cols-5 gap-4 sm:gap-6">
        <!-- Questions -->
        <div class="lg:col-span-3 xl:col-span-4 space-y-4 sm:space-y-6">
          <!-- Marked: straight on to the next script waiting, without going back to the list -->
          <div v-if="justMarked" class="rounded-lg border border-emerald-300 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-3 sm:p-4 flex flex-wrap items-center gap-3">
            <p class="flex-1 min-w-0 text-sm text-emerald-900 dark:text-emerald-100">
              <b>{{ markingData.submission.student_name }}</b> is {{ markingData.submission.status === 'returned' ? 'marked and returned' : 'marked' }}.
              <template v-if="nextToMark"> {{ waitingCount }} more waiting.</template>
              <template v-else> That was the last one - everything here is marked.</template>
            </p>
            <button v-if="nextToMark" type="button" class="px-3.5 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" @click="openNext">Mark next: {{ nextToMark.student_name }} →</button>
            <button v-else type="button" class="px-3.5 py-2 rounded-lg text-sm font-semibold text-emerald-900 dark:text-emerald-100 hover:bg-emerald-100 dark:hover:bg-emerald-900/40" @click="backToList">Back to the list</button>
          </div>

          <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 sm:p-6 flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
              <h3 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white mb-1 break-words">{{ markingData.submission.student_name }}</h3>
              <p class="text-sm text-gray-500 dark:text-gray-400">
                <span v-if="markingData.submission.class_name" class="font-semibold text-gray-700 dark:text-gray-200">{{ classLabel(markingData.submission.class_name, markingData.submission.stream_name) }} • </span>Submitted {{ formatDate(markingData.submission.submitted_at) }} • {{ markingData.submission.admission_number }}
              </p>
            </div>
            <button v-if="nextToMark && !justMarked" type="button" class="px-3 py-1.5 rounded-lg text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" :title="`Next waiting: ${nextToMark.student_name}`" @click="openNext">
              Skip to next ({{ waitingCount }} waiting) →
            </button>
          </div>

          <!-- Own-work signs on this script, to look at before marking (never a verdict) -->
          <div v-if="currentFlags && (currentFlags.pasted?.length || currentFlags.similar?.length)" class="rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/15 p-4 sm:p-5">
            <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">Check this is {{ markingData.submission.student_name }}'s own work</p>
            <ul class="mt-2 space-y-1.5 text-sm text-amber-900 dark:text-amber-100">
              <li v-if="currentFlags.pasted?.length">
                <b class="font-semibold">Mostly pasted:</b> {{ currentFlags.pasted.join(', ') }}.
                <span class="text-amber-800/80 dark:text-amber-200/80">More than half of the answer was pasted in, not typed. The details are under each answer.</span>
              </li>
              <li v-for="s in currentFlags.similar || []" :key="`${s.submission_id}-${s.question}`">
                <b class="font-semibold">{{ s.question }}</b> is {{ s.percent }}% the same as
                <button type="button" class="font-semibold underline underline-offset-2 hover:no-underline" @click="openClassmate(s.submission_id)">{{ s.student_name }}'s</button>.
              </li>
            </ul>
            <p class="mt-2 text-xs text-amber-800/80 dark:text-amber-200/80">These are signs, not proof: read the answers and judge. Copying a fact from the notes word for word is not cheating.</p>
            <button v-if="assignment" type="button" class="mt-3 px-3 py-1.5 rounded-lg text-sm font-semibold border border-rose-300 dark:border-rose-800 text-rose-700 dark:text-rose-300 bg-white dark:bg-gray-900 hover:bg-rose-50 dark:hover:bg-rose-900/20" @click="openRedo('own')">
              Not their own work: send back to redo…
            </button>
          </div>

          <!-- Deleting the work, so the learner can do it again -->
          <Teleport to="body">
            <div v-if="redoOpen" class="fixed inset-0 z-[70] bg-black/50 flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="redoOpen = false">
              <div class="w-full sm:max-w-md bg-white dark:bg-gray-900 rounded-t-2xl sm:rounded-2xl shadow-xl p-5" role="dialog" aria-modal="true" aria-labelledby="redo-title">
                <h2 id="redo-title" class="text-lg font-bold text-gray-900 dark:text-white">Delete {{ markingData.submission.student_name }}'s work?</h2>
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
                  <span>Yes, delete {{ markingData.submission.student_name }}'s work on this assessment</span>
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

          <div
            v-for="(question, index) in scriptQuestions"
            :key="question.id"
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-4 sm:p-6"
          >
            <div class="mb-5">
              <!-- the number, the question and its marks on one line -->
              <div class="flex items-start gap-3">
                <span class="mt-0.5 inline-flex h-7 min-w-[2rem] flex-shrink-0 items-center justify-center rounded-lg bg-indigo-50 px-2 text-xs font-bold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">{{ question._label || `Q${index + 1}` }}</span>
                <div class="min-w-0 flex-1 overflow-x-auto pt-0.5">
                  <div v-if="question.question_text" class="text-[15px] font-medium leading-relaxed text-gray-900 dark:text-white break-words [&_p]:m-0 [&_p+p]:mt-2 [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.question_text)"></div>
                  <div v-else-if="question.scenario_text" class="text-[15px] leading-relaxed text-gray-700 dark:text-gray-300 break-words [&_p]:m-0 [&_p+p]:mt-2 [&_img]:max-w-full [&_img]:h-auto [&_table]:max-w-full" v-html="safeHtml(question.scenario_text)"></div>
                </div>
                <span class="mt-0.5 inline-flex flex-shrink-0 items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-bold tabular-nums text-gray-700 dark:bg-gray-700 dark:text-gray-200 whitespace-nowrap">{{ fmtMarks(question.marks) }} {{ Number(question.marks) === 1 ? 'mark' : 'marks' }}</span>
              </div>
            </div>

            <!-- How the typed answer got there (typed or pasted, time spent): the answer page's counts -->
            <p
              v-if="!isObjective(question) && typingFor(question)"
              class="-mt-2 mb-4 inline-flex flex-wrap items-center gap-x-1.5 px-2.5 py-1 rounded-lg text-xs font-medium"
              :class="typingFor(question)!.warn ? 'bg-amber-50 text-amber-900 ring-1 ring-amber-200 dark:bg-amber-900/20 dark:text-amber-100 dark:ring-amber-800' : 'bg-gray-50 text-gray-600 dark:bg-gray-700/50 dark:text-gray-300'"
            >
              <b class="font-semibold">Typed answer:</b> {{ typingFor(question)!.text }}
            </p>

            <!-- Objective (MCQ/true-false) questions: the answer in words -->
            <div v-if="isObjective(question)" class="ml-3 sm:ml-6 p-3 sm:p-4 bg-gray-50 dark:bg-gray-700/50 rounded-lg">
              <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">Student's answer</p>
              <p class="text-gray-900 dark:text-white whitespace-pre-line break-words">{{ objectiveAnswerText(question, question.answer?.answer_text) || '(No answer provided)' }}</p>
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
          </div>

          <!-- Handed in the wrong work: delete it so they can do the assessment again. Kept down here,
               after the whole script and away from the marking tools, so it isn't pressed by
               mistake. The teacher who set it only (a colleague sharing the marking can't load the
               assessment, and the server refuses them too). -->
          <div v-if="assignment" class="rounded-2xl border border-dashed border-gray-300 dark:border-gray-600 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Handed in the wrong work, or work that isn't their own?</p>
              <p class="text-xs text-gray-500 dark:text-gray-400">You can delete {{ markingData.submission.student_name }}'s script so they can do this assessment again from the start.</p>
            </div>
            <button type="button" class="flex-shrink-0 px-3 py-1.5 rounded-lg text-sm font-semibold border border-rose-300 dark:border-rose-800 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-900/20" @click="openRedo('wrong')">
              Delete script for a redo…
            </button>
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
            <MarkingPanel
              :key="markingData.submission.id"
              :questions="markingData.questions"
              :assignment-id="assignmentId"
              :submission-id="markingData.submission.id"
              :status="markingData.submission.status"
              :total-marks="Number(markingData.submission.total_marks)"
              :initial-feedback="markingData.submission.feedback || ''"
              @status-changed="onStatusChanged"
            />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { safeHtml } from '@/utils/safeHtml'
import { fmtMarks } from '@/utils/marks'
import { computed, ref, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import TeacherMarkingCanvas from '@/components/assignment/TeacherMarkingCanvas.vue'
import MarkingPanel from '@/components/assignment/MarkingPanel.vue'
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
const statusWord = (sub: any) => (isOut(sub) ? (sub.deadline_passed ? 'Not handed in' : 'Started') : capitalizeFirst(sub.status))
const listGroups = computed(() => ({
  tomark: submissions.value.filter(sub => !isMarked(sub) && !isOut(sub)),
  marked: submissions.value.filter(isMarked),
  out: submissions.value.filter(sub => !isMarked(sub) && isOut(sub))
}))
const listTabs = computed(() => [
  { key: 'tomark' as const, label: 'To mark', count: listGroups.value.tomark.length, dot: 'bg-amber-500', on: 'bg-amber-500 border-amber-500 text-white' },
  { key: 'marked' as const, label: 'Marked', count: listGroups.value.marked.length, dot: 'bg-emerald-500', on: 'bg-emerald-600 border-emerald-600 text-white' },
  { key: 'out' as const, label: 'Not handed in', count: listGroups.value.out.length, dot: 'bg-gray-400', on: 'bg-gray-700 border-gray-700 text-white dark:bg-gray-600 dark:border-gray-600' }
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
    out.push({ ...q, marks, _label: `Q${i + 1}`, _context: parts.length > 0 })
    parts.forEach((p: any, j: number) => out.push({ ...p, _label: `Q${i + 1} (${String.fromCharCode(97 + j)})` }))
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
const integrity = ref<Record<number, { pasted?: string[]; similar?: SimilarTo[] }>>({})
const loadIntegrity = async () => {
  try {
    const res = await axios.get(`${API_BASE}/teacher/assignments/${assignmentId.value}/integrity`)
    integrity.value = res.data?.data?.scripts || {}
  } catch {
    integrity.value = {} // the checks are extra: marking works without them
  }
}
const flagsFor = (submissionId: number) => integrity.value[submissionId] || null
const hasFlags = (submissionId: number) => !!(flagsFor(submissionId)?.pasted?.length || flagsFor(submissionId)?.similar?.length)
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
const openRedo = (kind: 'wrong' | 'own' = 'wrong') => {
  redoDays.value = 3
  redoReason.value = ''
  setRedoKind(kind)
  redoSure.value = false
  redoOpen.value = true
}
const clearForRedo = async () => {
  if (!markingData.value || !redoSure.value) return
  redoBusy.value = true
  try {
    const res = await axios.post(`${API_BASE}/teacher/assignments/${assignmentId.value}/submissions/${markingData.value.submission.id}/clear-for-redo`, {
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

const getStatusClasses = (status: string) => {
  const statusMap: Record<string, string> = {
    submitted: 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200',
    marking: 'bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200',
    graded: 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200',
    returned: 'bg-slate-100 dark:bg-slate-900 text-slate-800 dark:text-slate-200'
  }
  return statusMap[status] || 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-300'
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
