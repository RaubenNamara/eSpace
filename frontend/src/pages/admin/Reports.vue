<template>
  <div class="w-full">
    <PageHeader title="Reports" description="Student competency reports (LOA/AOI/EOC), summative report cards, and how the curriculum is covered across the school." icon="chart" accent="indigo">
    </PageHeader>

    <div class="mb-4 inline-flex rounded-xl bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 p-1" role="tablist">
      <button v-for="t in REPORT_TABS" :key="t.key" type="button" role="tab" :aria-selected="reportTab === t.key" class="px-4 py-1.5 rounded-lg text-sm font-bold transition" :class="reportTab === t.key ? 'bg-indigo-800 text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40'" @click="reportTab = t.key">{{ t.label }}</button>
    </div>

    <!-- Curriculum mastery across the school (or one department) - moved here from the dashboard -->
    <MasteryOverviewCard v-if="reportTab === 'mastery'" class="!rounded-2xl" endpoint="/api/admin/mastery-overview" :params="masteryDepartment ? { department_id: masteryDepartment } : {}" show-department>
      <template #filter>
        <select v-model="masteryDepartment" class="px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 dark:text-white">
          <option :value="0">All departments</option>
          <option v-for="dept in masteryDepartments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
        </select>
      </template>
    </MasteryOverviewCard>

    <template v-else>

    <!-- ============================= One learner, any report ============================= -->
    <section class="mb-10">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Find a learner</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Search any learner in the school to open or print their report card, their LOA, AOI or EOC report, or their marks for a term or the whole year.</p>

      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4">
        <div class="flex flex-wrap items-end gap-4">
          <div class="flex-1 min-w-[220px]">
            <label for="find-learner" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Learner</label>
            <input id="find-learner" v-model="fQuery" type="search" autocomplete="off" placeholder="Name or admission number..." class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white text-sm">
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Academic Year</label>
            <select v-model="fYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[140px]">
              <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Term</label>
            <select v-model="fTermId" :disabled="!fTerms.length" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[150px] disabled:opacity-50">
              <option v-for="t in fTerms" :key="t.id" :value="t.id">{{ t.name }}{{ t.is_current ? ' (Current)' : '' }}</option>
            </select>
          </div>
        </div>

        <p v-if="fError" class="mt-3 text-sm text-red-600 dark:text-red-400">{{ fError }}</p>
        <p v-if="fQuery.trim().length >= 2 && !fSearching && !fResults.length" class="mt-4 text-sm text-gray-400">No learner matches "{{ fQuery.trim() }}".</p>
        <p v-else-if="fSearching && !fResults.length" class="mt-4 text-sm text-gray-400">Searching…</p>

        <ul v-if="fResults.length" class="mt-4 divide-y divide-gray-100 dark:divide-gray-700 border-t border-gray-100 dark:border-gray-700">
          <li v-for="l in fResults" :key="l.id" class="py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="min-w-0 flex-1 basis-48">
              <p class="font-semibold text-gray-900 dark:text-white">{{ l.first_name }} {{ l.last_name }}</p>
              <p class="text-xs text-gray-500 dark:text-gray-400">{{ l.admission_number }}<template v-if="l.class_name"> &middot; {{ l.class_name }}{{ l.stream_name ? ` ${l.stream_name}` : '' }}</template></p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
              <button type="button" class="find-btn find-btn-main" :disabled="!fTermId || !!fOpening" @click="openFound(l, 'card')">{{ fOpening === `${l.id}:card` ? 'Opening…' : 'Report card' }}</button>
              <button v-for="cat in (['LOA', 'AOI', 'EOC'] as const)" :key="cat" type="button" class="find-btn" :disabled="!fTermId || !!fOpening" :title="CATEGORY_SHORT_LABELS[cat]" @click="openFound(l, cat)">{{ fOpening === `${l.id}:${cat}` ? '…' : cat }}</button>
              <button type="button" class="find-btn" :disabled="!fTermId || !!fOpening" @click="openFound(l, 'marks-term')">{{ fOpening === `${l.id}:marks-term` ? 'Opening…' : 'Marks · term' }}</button>
              <button type="button" class="find-btn" :disabled="!fYearId || !!fOpening" @click="openFound(l, 'marks-year')">{{ fOpening === `${l.id}:marks-year` ? 'Opening…' : 'Marks · whole year' }}</button>
            </div>
          </li>
        </ul>
      </div>

      <!-- Marks report (a term or a year) -->
      <ReportViewer v-if="marksReport" :title="marksTitle(marksReport)" :filename="marksFilename(marksReport)" :version="marksReport" @close="marksReport = null">
        <MarksReport :report="marksReport" />
      </ReportViewer>
    </section>

    <!-- ============================= Student Competency Reports (LOA/AOI/EOC) ============================= -->
    <div class="mb-10">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Student Competency Reports</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">One student, one term, three reports - Learning Outcome Assessment (LOA), Activity of Integration (AOI), and Elements of Construct (EOC).</p>

      <!-- Filters -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 mb-4">
        <div class="flex flex-wrap items-end gap-4">
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Academic Year</label>
            <select v-model="cSelectedYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[160px]">
              <option :value="null">Select year...</option>
              <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Term</label>
            <select v-model="cSelectedTermId" :disabled="!cSelectedYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[160px] disabled:opacity-50">
              <option :value="null">Select term...</option>
              <option v-for="t in cTermsForYear" :key="t.id" :value="t.id">{{ t.name }}{{ t.is_current ? ' (Current)' : '' }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Class / Stream</label>
            <select v-model="cSelectedClassId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[200px]">
              <option :value="null">Select class...</option>
              <option v-for="cls in classes" :key="cls.id" :value="cls.id">{{ cls.name }}{{ cls.stream_name ? ` - ${cls.stream_name}` : '' }}</option>
            </select>
          </div>
          <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Search learner</label>
            <input v-model="cSearch" type="text" placeholder="Name or admission number..." class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white text-sm">
          </div>
        </div>
      </div>

      <div v-if="cError" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4 mb-4 text-red-600 dark:text-red-400 text-sm">
        {{ cError }}
      </div>

      <div v-if="!cSelectedTermId || !cSelectedClassId" class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-dashed border-gray-300 dark:border-gray-700 p-10 text-center text-gray-400 text-sm">
        Select a year, term and class to see students.
      </div>

      <div v-else-if="cLoading" class="flex items-center justify-center py-12">
        <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-indigo-600"></div>
      </div>

      <template v-else>
        <!-- Desktop / tablet table -->
        <div class="hidden md:block bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                  <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Student</th>
                  <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Class</th>
                  <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Stream</th>
                  <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Term</th>
                  <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Reports</th>
                  <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                <tr v-for="s in filteredCompetencyStudents" :key="s.student_id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                  <td class="px-4 py-3">
                    <button @click="openOverview(s.student_id)" class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline text-left">{{ s.first_name }} {{ s.last_name }}</button>
                    <p class="text-xs text-gray-400">{{ s.admission_number }}</p>
                  </td>
                  <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ selectedClassLabel.name }}</td>
                  <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ selectedClassLabel.stream || '-' }}</td>
                  <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ selectedTermLabel }}</td>
                  <td class="px-4 py-3">
                    <div class="flex gap-1.5">
                      <span v-for="cat in (['LOA','AOI','EOC'] as const)" :key="cat" class="px-2 py-0.5 rounded text-[11px] font-semibold" :class="s.categories[cat].available ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-400'">
                        {{ cat }}
                      </span>
                    </div>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <button @click="openOverview(s.student_id)" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">
                      View Reports
                    </button>
                  </td>
                </tr>
                <tr v-if="filteredCompetencyStudents.length === 0">
                  <td colspan="6" class="px-6 py-10 text-center text-gray-400">No learners match these filters.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Mobile cards -->
        <div class="md:hidden space-y-3">
          <div v-for="s in filteredCompetencyStudents" :key="s.student_id" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-4">
            <button @click="openOverview(s.student_id)" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline text-left block">{{ s.first_name }} {{ s.last_name }}</button>
            <p class="text-xs text-gray-400 mb-2">{{ s.admission_number }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">{{ selectedClassLabel.name }} &mdash; {{ selectedClassLabel.stream || '-' }} &middot; {{ selectedTermLabel }}</p>
            <div class="flex flex-wrap gap-2 mb-3">
              <span v-for="cat in (['LOA','AOI','EOC'] as const)" :key="cat" class="px-2.5 py-1 rounded-lg text-xs font-semibold" :class="s.categories[cat].available ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-400'">
                {{ cat }} {{ s.categories[cat].available ? `· ${s.categories[cat].percentage}%` : '' }}
              </span>
            </div>
            <button @click="openOverview(s.student_id)" class="w-full px-3 py-2 text-xs font-medium rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100">
              View Reports
            </button>
          </div>
          <div v-if="filteredCompetencyStudents.length === 0" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400 text-sm">
            No learners match these filters.
          </div>
        </div>
      </template>

      <!-- Student Report Overview modal -->
      <div v-if="overview" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4 overflow-y-auto" @click.self="overview = null">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-4xl my-8">
          <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-5 rounded-t-2xl flex items-start justify-between gap-4">
            <div>
              <h3 class="text-xl font-bold text-gray-900 dark:text-white">{{ overview.student.first_name }} {{ overview.student.last_name }}</h3>
              <p class="text-gray-500 dark:text-gray-400 text-sm mt-1">
                {{ overview.student.admission_number }} &middot; {{ overview.student.class_name }}{{ overview.student.stream_name ? ' - ' + overview.student.stream_name : '' }} &middot; {{ overview.term.name }}{{ overview.term.academic_year ? ' - ' + overview.term.academic_year : '' }}
              </p>
            </div>
            <button @click="overview = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 flex-shrink-0">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
          </div>

          <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div v-for="cat in (['LOA','AOI','EOC'] as const)" :key="cat" class="rounded-xl border-2 p-4" :class="overview.categories[cat].available ? 'border-gray-200 dark:border-gray-700' : 'border-dashed border-gray-300 dark:border-gray-700'">
              <div class="flex items-center justify-between mb-2">
                <h4 class="font-bold text-gray-900 dark:text-white">{{ cat }}</h4>
                <span v-if="overview.categories[cat].available" class="grade-badge font-bold text-white shadow-sm inline-flex items-center justify-center w-7 h-7 rounded-full text-xs" :class="gradeBg(overview.categories[cat].status)">
                  {{ overview.categories[cat].status }}
                </span>
              </div>
              <p class="text-[11px] text-gray-400 mb-3">{{ CATEGORY_SHORT_LABELS[cat] }}</p>

              <template v-if="overview.categories[cat].available">
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ overview.categories[cat].percentage }}%</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">{{ overview.categories[cat].performance_descriptor }} &middot; Weight {{ overview.categories[cat].weight }}/{{ overview.max_weight }}</p>
                <p class="text-xs text-gray-400 mb-3">{{ overview.categories[cat].assessment_count }} assessment{{ overview.categories[cat].assessment_count === 1 ? '' : 's' }}</p>
                <button @click="openDetail(cat)" class="w-full px-3 py-2 text-xs font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">
                  View Report
                </button>
              </template>
              <template v-else>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mt-2">Report not available yet</p>
                <p class="text-xs text-gray-400 mt-1">No completed {{ cat }} assessments found.</p>
              </template>
            </div>
          </div>
        </div>
      </div>

      <!-- Category Detail (view/print/download) -->
      <ReportViewer v-if="detail" :title="`${detail.student.first_name} ${detail.student.last_name} · ${detail.category} report · ${detail.term.name}`" :filename="detailFilenameFor(detail)" :version="detail" @close="detail = null">
        <CompetencyDetailReport :report="detail" />
      </ReportViewer>
    </div>

    <!-- ============================= Existing summative Report Cards (unchanged) ============================= -->
    <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Report Cards</h2>
    <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Every learner has a card each term, with every subject they take. Until you generate it, it is provisional: grades from returned marks, subjects without marks shown as not yet assessed.</p>

    <!-- Who besides the admins sees report cards - the super admin decides -->
    <section v-if="visibility" class="mb-4 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-3">
      <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
        <div class="min-w-0 flex-1 basis-56">
          <p class="text-sm font-bold text-gray-900 dark:text-white">Who can see report cards</p>
          <p class="text-xs text-gray-500 dark:text-gray-400">{{ visibility.can_change ? 'Admins always can. Turn on the others when the cards are ready.' : 'Only the super admin can change this.' }}</p>
        </div>
        <label v-for="w in VIS" :key="w.key" class="inline-flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200" :class="visibility.can_change ? 'cursor-pointer' : 'opacity-70'">
          <button type="button" role="switch" :aria-checked="visibility[w.key]" :disabled="!visibility.can_change || savingVis" class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors disabled:cursor-not-allowed" :class="visibility[w.key] ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'" @click="toggleVisibility(w.key)">
            <span class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform" :class="visibility[w.key] ? 'translate-x-5' : ''"></span>
          </button>
          <span><b>{{ w.label }}</b><span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ w.hint }}</span></span>
        </label>
      </div>
    </section>

    <!-- Filters -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 mb-6">
      <div class="flex flex-wrap items-end gap-4">
        <div>
          <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Term</label>
          <select v-model="selectedTermId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[220px]">
            <option :value="null">Select term...</option>
            <option v-for="term in terms" :key="term.id" :value="term.id">
              {{ term.name }}{{ term.academic_year ? ` - ${term.academic_year}` : '' }}{{ term.is_current ? ' (Current)' : '' }}
            </option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Class</label>
          <select v-model="selectedClassId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[220px]">
            <option :value="null">All classes</option>
            <option v-for="cls in classes" :key="cls.id" :value="cls.id">
              {{ cls.name }}{{ cls.stream_name ? ` - ${cls.stream_name}` : '' }}
            </option>
          </select>
        </div>
        <button
          v-if="selectedClassId"
          :disabled="bulkDownloading || students.length === 0"
          @click="downloadClassPdf"
          class="px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed"
        >
          {{ bulkDownloading ? `Preparing (${bulkProgress}/${students.length})...` : `Download Class PDF (${students.length})` }}
        </button>
      </div>
    </div>

    <!-- A whole class at once: what is still missing first, then every card made in one go -->
    <section v-if="selectedClassId && selectedTermId" class="dash-box mb-6">
      <h2 class="dash-bar">
        Before you make {{ selectedClassName }}'s report cards
        <span v-if="readiness" class="px-2 py-0.5 rounded-full text-xs font-extrabold tabular-nums" :class="readiness.no_marks.length ? 'bg-amber-400 text-gray-900' : 'bg-indigo-600 text-white'">{{ readiness.learners - readiness.no_marks.length }}/{{ readiness.learners }} ready</span>
      </h2>
      <div class="px-4 py-3">
      <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1">
          <p v-if="readiness" class="text-sm text-gray-700 dark:text-gray-200">
            {{ readiness.learners }} learners · {{ readiness.subjects.length }} subject{{ readiness.subjects.length === 1 ? '' : 's' }} with marks that count this term
            <template v-if="readiness.no_marks.length"> · <b class="text-rose-700 dark:text-rose-300">{{ readiness.no_marks.length }} with no mark yet</b></template>
          </p>
          <p v-else-if="loadingReadiness" class="text-xs text-gray-400">Checking the marks…</p>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
          <button v-if="!batch.running" type="button" class="px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="!students.length || bulkDownloading" @click="generateAll">
            Generate all ({{ students.length }})
          </button>
          <button v-else type="button" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200" @click="batch.stop = true">Stop</button>
        </div>
      </div>

      <!-- generating -->
      <div v-if="batch.running || batch.done" class="mt-3">
        <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><div class="h-full bg-indigo-600 transition-all" :style="{ width: `${(batch.at / Math.max(1, batch.total)) * 100}%` }"></div></div>
        <p class="mt-1.5 text-xs text-gray-600 dark:text-gray-300">
          <template v-if="batch.running">Making card {{ batch.at + 1 }} of {{ batch.total }}{{ batch.current ? ` - ${batch.current}` : '' }}…</template>
          <template v-else>{{ batch.made }} made{{ batch.skipped.length ? `, ${batch.skipped.length} not made` : '' }}{{ batch.stopped ? ' (stopped)' : '' }}. <span v-if="batch.made">Download Class PDF puts them all in one file to print.</span></template>
        </p>
        <p v-if="batch.skipped.length && !batch.running" class="mt-1 text-xs text-rose-700 dark:text-rose-300">Not made: {{ batch.skipped.slice(0, 12).join(', ') }}{{ batch.skipped.length > 12 ? ` and ${batch.skipped.length - 12} more` : '' }} - no returned marks this term yet.</p>
      </div>

      <!-- subject by subject -->
      <div v-if="readiness && readiness.subjects.length" class="mt-3 divide-y divide-gray-100 dark:divide-gray-700">
        <div v-for="s in readiness.subjects" :key="s.subject" class="py-2 grid sm:grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-1">
          <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ s.subject }}</p>
          <ul class="space-y-0.5">
            <li v-for="(it, i) in s.items" :key="i" class="text-xs flex flex-wrap gap-x-2">
              <span class="text-gray-700 dark:text-gray-200">{{ it.title }}<span class="text-gray-400"> · {{ it.kind === 'paper' ? 'paper exam' : 'online' }}</span></span>
              <span class="tabular-nums" :class="it.marked >= it.expected ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-600 dark:text-gray-300'">{{ it.marked }}/{{ it.expected }} marked</span>
              <span v-if="it.waiting" class="tabular-nums text-amber-700 dark:text-amber-300">{{ it.waiting }} waiting to be marked</span>
              <span v-if="it.missing" class="tabular-nums text-rose-700 dark:text-rose-300">{{ it.missing }} {{ it.kind === 'paper' ? 'without a mark' : 'never handed in' }}</span>
              <span v-if="it.open" class="text-gray-400">still open</span>
            </li>
          </ul>
        </div>
      </div>
      <p v-else-if="readiness" class="mt-3 text-sm text-amber-700 dark:text-amber-300">Nothing counts towards this class's report cards this term yet - no returned online work due in the term, and no paper exams set to count.</p>
      <p v-if="readiness && readiness.no_marks.length" class="mt-2 text-xs text-gray-600 dark:text-gray-300">
        <b>No mark yet</b> (their card cannot be made): {{ readiness.no_marks.slice(0, 15).map(l => l.name).join(', ') }}{{ readiness.no_marks.length > 15 ? ` and ${readiness.no_marks.length - 15} more` : '' }}
      </p>
      </div>
    </section>

    <div v-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4 mb-6 text-red-600 dark:text-red-400 text-sm">
      {{ error }}
    </div>

    <div v-if="loadingStudents" class="flex items-center justify-center py-12">
      <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-indigo-600"></div>
    </div>

    <div v-else-if="!selectedTermId" class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-12 text-center text-gray-500 dark:text-gray-400">
      Select a term to see students.
    </div>

    <div v-else class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
      <div class="overflow-x-auto">
      <table class="w-full">
        <thead class="bg-gray-50 dark:bg-gray-700">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Student</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Admission No</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Status</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
          <tr v-for="student in students" :key="student.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
            <td class="px-6 py-4 font-medium text-gray-900 dark:text-white">{{ student.first_name }} {{ student.last_name }}</td>
            <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400">{{ student.admission_number }}</td>
            <td class="px-6 py-4">
              <span v-if="student.report_card_id" class="px-2 py-1 text-xs font-medium rounded-full bg-indigo-50 dark:bg-indigo-900/40 text-indigo-800 dark:text-indigo-200">
                Finalised{{ student.performance_level ? ` - ${student.performance_level}` : '' }}
              </span>
              <span v-else class="px-2 py-1 text-xs font-medium rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                Provisional
              </span>
            </td>
            <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
              <button
                @click="viewReport(student.id)"
                class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700"
              >
                View
              </button>
              <button
                :disabled="downloadingId === student.id || bulkDownloading"
                @click="downloadSingle(student)"
                class="px-3 py-1.5 text-xs font-medium rounded-lg border border-indigo-300 dark:border-indigo-700 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 disabled:opacity-50"
              >
                {{ downloadingId === student.id ? 'Preparing...' : 'Download' }}
              </button>
              <button
                :disabled="generatingId === student.id || bulkDownloading"
                @click="generateFull(student.id)"
                class="px-3 py-1.5 text-xs font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50"
              >
                {{ generatingId === student.id ? 'Generating...' : (student.report_card_id ? 'Regenerate' : 'Generate') }}
              </button>
            </td>
          </tr>
          <tr v-if="students.length === 0">
            <td colspan="4" class="px-6 py-10 text-center text-gray-400">No students found.</td>
          </tr>
        </tbody>
      </table>
      </div>
    </div>

    <!-- Report card (view/print/download) -->
    <ReportViewer v-if="activeReport" :title="`${activeReport.student.first_name} ${activeReport.student.last_name} · Report card · ${activeReport.term.name}`" :filename="filenameFor(activeReport)" :version="activeReport.id + ':' + activeReport.student.id + ':' + activeReport.term.id" @close="activeReport = null">
      <ReportCard
        :report="activeReport"
        editable-head-teacher-comment
        @save-head-teacher-comment="saveHeadTeacherComment"
      />
    </ReportViewer>

    <!-- Hidden offscreen card used only to render+capture each student's report during a class-wide PDF export -->
    <div style="position: fixed; left: -10000px; top: 0; width: 900px;" aria-hidden="true">
      <ReportCard v-if="bulkReport" ref="bulkCardRef" :report="bulkReport" />
    </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { gradeBg } from '@/utils/grades'
import PageHeader from '@/components/ui/PageHeader.vue'
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import ReportCard from '@/components/reportcard/ReportCard.vue'
import CompetencyDetailReport from '@/components/reportcard/CompetencyDetailReport.vue'
import MarksReport from '@/components/reportcard/MarksReport.vue'
import ReportViewer from '@/components/reportcard/ReportViewer.vue'
import MasteryOverviewCard from '@/components/dashboard/MasteryOverviewCard.vue'
import { captureElement, buildPdfFromCanvases, sanitizeFilename, withLightMode } from '@/utils/reportCardPdf'
import type {
  ReportCard as ReportCardType, ReportCardStudentEntry,
  CompetencyCategory, CompetencyListStudent, CompetencyOverview, CompetencyDetailReport as CompetencyDetailReportType,
  MarksReport as MarksReportType,
} from '@/types/reportCard'

interface Term {
  id: number
  name: string
  academic_year: string | null
  is_current: number | boolean
}

interface ClassOption {
  id: number
  name: string
  level?: string
  stream_name?: string | null
}

interface AcademicYear {
  id: number
  name: string
  terms: { id: number; name: string; is_current: number | boolean }[]
}

const API_BASE = '/api/admin'

const CATEGORY_SHORT_LABELS: Record<CompetencyCategory, string> = {
  LOA: 'Learning Outcome Assessment',
  AOI: 'Activity of Integration',
  EOC: 'Elements of Construct',
}


// --- Student Competency Reports (LOA/AOI/EOC) -------------------------------------------------

const academicYears = ref<AcademicYear[]>([])
const cSelectedYearId = ref<number | null>(null)
const cSelectedTermId = ref<number | null>(null)
const cSelectedClassId = ref<number | null>(null)
const cSearch = ref('')

const cTermsForYear = computed(() => academicYears.value.find(y => y.id === cSelectedYearId.value)?.terms ?? [])

const competencyStudents = ref<CompetencyListStudent[]>([])
const cLoading = ref(false)
const cError = ref<string | null>(null)

const filteredCompetencyStudents = computed(() => {
  const q = cSearch.value.trim().toLowerCase()
  if (!q) return competencyStudents.value
  return competencyStudents.value.filter(s => `${s.first_name} ${s.last_name} ${s.admission_number}`.toLowerCase().includes(q))
})

const selectedClassLabel = computed(() => {
  const cls = classes.value.find(c => c.id === cSelectedClassId.value)
  return { name: cls?.name || '-', stream: cls?.stream_name || null }
})
const selectedTermLabel = computed(() => cTermsForYear.value.find(t => t.id === cSelectedTermId.value)?.name || '-')

const loadAcademicYears = async () => {
  const res = await axios.get(`${API_BASE}/academic-years`)
  academicYears.value = res.data.data
}

const loadCompetencyStudents = async () => {
  if (!cSelectedClassId.value || !cSelectedTermId.value) {
    competencyStudents.value = []
    return
  }
  cLoading.value = true
  cError.value = null
  try {
    const res = await axios.get(`${API_BASE}/reports/students`, {
      params: { class_id: cSelectedClassId.value, term_id: cSelectedTermId.value },
    })
    competencyStudents.value = res.data.data.students
  } catch (err: any) {
    cError.value = err.response?.data?.message || 'Failed to load students'
    competencyStudents.value = []
  } finally {
    cLoading.value = false
  }
}

watch(cSelectedYearId, () => { cSelectedTermId.value = cTermsForYear.value[0]?.id ?? null })
watch([cSelectedTermId, cSelectedClassId], () => loadCompetencyStudents())

const overview = ref<CompetencyOverview | null>(null)
const overviewStudentId = ref<number | null>(null)

const openOverview = async (studentId: number) => {
  if (!cSelectedTermId.value) return
  cError.value = null
  overviewStudentId.value = studentId
  try {
    const res = await axios.get(`${API_BASE}/reports/students/${studentId}/terms/${cSelectedTermId.value}`)
    overview.value = res.data.data
  } catch (err: any) {
    cError.value = err.response?.data?.message || 'Failed to load student report overview'
  }
}

const detail = ref<CompetencyDetailReportType | null>(null)

const openDetail = async (category: CompetencyCategory) => {
  if (!cSelectedTermId.value || !overviewStudentId.value) return
  cError.value = null
  try {
    const res = await axios.get(`${API_BASE}/reports/students/${overviewStudentId.value}/terms/${cSelectedTermId.value}/categories/${category}`)
    detail.value = res.data.data
  } catch (err: any) {
    cError.value = err.response?.data?.message || 'Failed to load report'
  }
}

const detailFilenameFor = (r: CompetencyDetailReportType) =>
  sanitizeFilename(`${r.student.first_name}_${r.student.last_name}_${r.term.name}_${r.category}`) + '_Report.pdf'


// --- One learner, any report: search the whole school, then open what is wanted --------------
interface FoundLearner { id: number; first_name: string; last_name: string; admission_number: string; class_id: number | null; class_name: string | null; stream_name: string | null }
const fQuery = ref('')
const fResults = ref<FoundLearner[]>([])
const fSearching = ref(false)
const fError = ref<string | null>(null)
const fYearId = ref<number | null>(null)
const fTermId = ref<number | null>(null)
const fOpening = ref<string | null>(null)
const fTerms = computed(() => academicYears.value.find(y => y.id === fYearId.value)?.terms ?? [])
watch(fYearId, () => {
  if (!fTerms.value.some(t => t.id === fTermId.value)) fTermId.value = (fTerms.value.find(t => t.is_current) ?? fTerms.value[fTerms.value.length - 1])?.id ?? null
})

let fTimer: ReturnType<typeof setTimeout> | undefined
let fSeq = 0
watch(fQuery, (q) => {
  clearTimeout(fTimer)
  const text = q.trim()
  if (text.length < 2) { fResults.value = []; fSearching.value = false; return }
  fSearching.value = true
  fTimer = setTimeout(async () => {
    const seq = ++fSeq
    try {
      const res = await axios.get(`${API_BASE}/reports/find-learners`, { params: { q: text } })
      if (seq === fSeq) fResults.value = res.data.data.learners
    } catch {
      if (seq === fSeq) fResults.value = []
    } finally {
      if (seq === fSeq) fSearching.value = false
    }
  }, 300)
})

/** the current term (and its year) as the finder's starting point */
const pickFinderTerm = () => {
  for (const y of academicYears.value) {
    const t = y.terms.find(x => x.is_current)
    if (t) { fYearId.value = y.id; fTermId.value = t.id; return }
  }
  if (academicYears.value.length) fYearId.value = academicYears.value[academicYears.value.length - 1].id
}

const marksReport = ref<MarksReportType | null>(null)

const openFound = async (l: FoundLearner, what: 'card' | CompetencyCategory | 'marks-term' | 'marks-year') => {
  fOpening.value = `${l.id}:${what}`
  fError.value = null
  try {
    if (what === 'card') {
      const res = await axios.get(`${API_BASE}/report-cards/${l.id}/${fTermId.value}`)
      activeReport.value = res.data.data
    } else if (what === 'marks-term' || what === 'marks-year') {
      const params = what === 'marks-year' ? { year_id: fYearId.value } : { term_id: fTermId.value }
      const res = await axios.get(`${API_BASE}/reports/students/${l.id}/marks`, { params })
      marksReport.value = res.data.data
    } else {
      const res = await axios.get(`${API_BASE}/reports/students/${l.id}/terms/${fTermId.value}/categories/${what}`)
      detail.value = res.data.data
    }
  } catch (err: any) {
    fError.value = err.response?.data?.message || 'Could not open that report'
  } finally {
    fOpening.value = null
  }
}

const marksTitle = (r: MarksReportType) => `${r.student.first_name} ${r.student.last_name} · Marks · ${r.scope === 'year' ? `whole year ${r.terms[0]?.academic_year || ''}` : r.title}`
const marksFilename = (r: MarksReportType) => {
  const period = r.scope === 'year' ? `${r.terms[0]?.academic_year || 'Year'}_Year` : (r.terms[0]?.name || 'Term')
  return sanitizeFilename(`${r.student.first_name}_${r.student.last_name}_${period}_Marks`) + '.pdf'
}

// --- Existing summative Report Cards (unchanged) ----------------------------------------------

const terms = ref<Term[]>([])
const classes = ref<ClassOption[]>([])
const students = ref<ReportCardStudentEntry[]>([])

const selectedTermId = ref<number | null>(null)
const selectedClassId = ref<number | null>(null)

const loadingStudents = ref(false)
const generatingId = ref<number | null>(null)
const downloadingId = ref<number | null>(null)
const bulkDownloading = ref(false)
const bulkProgress = ref(0)
const error = ref<string | null>(null)

const activeReport = ref<ReportCardType | null>(null)

const bulkReport = ref<ReportCardType | null>(null)
const bulkCardRef = ref<InstanceType<typeof ReportCard> | null>(null)

const selectedClassName = computed(() => {
  const c = classes.value.find(x => x.id === selectedClassId.value)
  return c ? `${c.name}${c.stream_name ? ` ${c.stream_name}` : ''}` : 'this class'
})

// --- a whole class: what is missing first (readiness), then every card in one go -------------
interface Readiness {
  learners: number
  subjects: { subject: string; items: { title: string; kind: 'online' | 'paper'; expected: number; marked: number; waiting: number; missing: number; open: boolean }[] }[]
  no_marks: { id: number; name: string }[]
}
const readiness = ref<Readiness | null>(null)
const loadingReadiness = ref(false)
const loadReadiness = async () => {
  readiness.value = null
  if (!selectedClassId.value || !selectedTermId.value) return
  loadingReadiness.value = true
  try {
    const res = await axios.get(`${API_BASE}/report-cards/readiness`, { params: { class_id: selectedClassId.value, term_id: selectedTermId.value } })
    readiness.value = res.data.data
  } catch {
    readiness.value = null
  } finally {
    loadingReadiness.value = false
  }
}
const batch = ref({ running: false, done: false, stop: false, stopped: false, at: 0, total: 0, made: 0, current: '', skipped: [] as string[] })
const generateAll = async () => {
  if (!selectedTermId.value || !students.value.length) return
  const list = [...students.value]
  batch.value = { running: true, done: false, stop: false, stopped: false, at: 0, total: list.length, made: 0, current: '', skipped: [] }
  error.value = null
  // one at a time: each card writes its comments with the AI, which takes a few seconds
  for (const st of list) {
    if (batch.value.stop) { batch.value.stopped = true; break }
    batch.value.current = `${st.first_name} ${st.last_name}`
    try {
      await axios.post(`${API_BASE}/report-cards/${st.id}/${selectedTermId.value}/generate`)
      batch.value.made++
    } catch {
      batch.value.skipped.push(`${st.first_name} ${st.last_name}`)
    }
    batch.value.at++
  }
  batch.value.running = false
  batch.value.done = true
  batch.value.current = ''
  await loadStudents()
}

const loadTerms = async () => {
  const res = await axios.get(`${API_BASE}/report-cards/terms`)
  terms.value = res.data.data.terms
  const current = terms.value.find(t => t.is_current)
  selectedTermId.value = current ? current.id : (terms.value[0]?.id ?? null)
}

const loadClasses = async () => {
  const res = await axios.get(`${API_BASE}/classes`)
  classes.value = res.data.data
}

const loadStudents = async () => {
  if (!selectedTermId.value) {
    students.value = []
    return
  }
  loadingStudents.value = true
  error.value = null
  try {
    const params: Record<string, number> = { term_id: selectedTermId.value }
    if (selectedClassId.value) params.class_id = selectedClassId.value
    const res = await axios.get(`${API_BASE}/report-cards/students`, { params })
    students.value = res.data.data.students
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to load students'
    students.value = []
  } finally {
    loadingStudents.value = false
  }
}

watch([selectedTermId, selectedClassId], () => {
  if (batch.value.running) batch.value.stop = true
  batch.value = { running: false, done: false, stop: false, stopped: false, at: 0, total: 0, made: 0, current: '', skipped: [] }
  loadStudents()
  loadReadiness()
})

const generateFull = async (studentId: number) => {
  if (!selectedTermId.value) return
  generatingId.value = studentId
  error.value = null
  try {
    await axios.post(`${API_BASE}/report-cards/${studentId}/${selectedTermId.value}/generate`)
    await loadStudents()
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to generate report'
  } finally {
    generatingId.value = null
  }
}

const viewReport = async (studentId: number) => {
  if (!selectedTermId.value) return
  error.value = null
  try {
    const res = await axios.get(`${API_BASE}/report-cards/${studentId}/${selectedTermId.value}`)
    activeReport.value = res.data.data
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to load report'
  }
}

const saveHeadTeacherComment = async (comment: string) => {
  const termId = activeReport.value?.term?.id || selectedTermId.value
  if (!activeReport.value || !termId) return
  try {
    await axios.put(`${API_BASE}/report-cards/${activeReport.value.student.id}/${termId}/head-teacher-comment`, { comment })
    activeReport.value.head_teacher_comment = comment
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to save comment'
  }
}

const filenameFor = (report: ReportCardType) => sanitizeFilename(`${report.student.first_name}_${report.student.last_name}_${report.term.name}`) + '_ReportCard.pdf'


const downloadSingle = async (student: ReportCardStudentEntry) => {
  if (!selectedTermId.value) return
  downloadingId.value = student.id
  error.value = null
  try {
    const res = await axios.get(`${API_BASE}/report-cards/${student.id}/${selectedTermId.value}`)
    const report: ReportCardType = res.data.data
    bulkReport.value = report
    await nextTick()
    await new Promise(r => setTimeout(r, 80))
    if (bulkCardRef.value?.rootEl) {
      await withLightMode(async () => {
        const canvas = await captureElement(bulkCardRef.value!.rootEl!)
        const pdf = buildPdfFromCanvases([canvas])
        pdf.save(filenameFor(report))
      })
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Failed to prepare download'
  } finally {
    bulkReport.value = null
    downloadingId.value = null
  }
}

const downloadClassPdf = async () => {
  if (!selectedTermId.value) return
  const targets = students.value
  if (targets.length === 0) {
    error.value = 'No learners in this class'
    return
  }

  bulkDownloading.value = true
  bulkProgress.value = 0
  error.value = null

  try {
    const canvases: HTMLCanvasElement[] = []
    await withLightMode(async () => {
      for (const student of targets) {
        const res = await axios.get(`${API_BASE}/report-cards/${student.id}/${selectedTermId.value}`)
        bulkReport.value = res.data.data
        await nextTick()
        await new Promise(r => setTimeout(r, 80))
        if (bulkCardRef.value?.rootEl) {
          canvases.push(await captureElement(bulkCardRef.value.rootEl))
        }
        bulkProgress.value++
      }
    })

    if (canvases.length > 0) {
      const cls = classes.value.find(c => c.id === selectedClassId.value)
      const term = terms.value.find(t => t.id === selectedTermId.value)
      const name = sanitizeFilename(`${cls?.name || 'Class'}_${term?.name || 'Term'}_ReportCards`)
      const pdf = buildPdfFromCanvases(canvases)
      pdf.save(`${name}.pdf`)
    }
  } catch (err: any) {
    error.value = 'Failed to prepare class PDF'
  } finally {
    bulkReport.value = null
    bulkDownloading.value = false
    bulkProgress.value = 0
  }
}

// --- who besides the admins sees report cards (super admin only) ----------------------------
type Who = 'students' | 'teachers' | 'parents'
const VIS: { key: Who; label: string; hint: string }[] = [
  { key: 'students', label: 'Students', hint: 'their own card' },
  { key: 'teachers', label: 'Teachers', hint: 'learners they teach' },
  { key: 'parents', label: 'Parents', hint: 'on the parent page' }
]
const visibility = ref<(Record<Who, boolean> & { can_change: boolean }) | null>(null)
const savingVis = ref(false)
const loadVisibility = async () => {
  try {
    const res = await axios.get(`${API_BASE}/report-cards/visibility`)
    visibility.value = res.data.data
  } catch { visibility.value = null }
}
const toggleVisibility = async (who: Who) => {
  if (!visibility.value?.can_change) return
  savingVis.value = true
  const next = !visibility.value[who]
  try {
    const res = await axios.put(`${API_BASE}/report-cards/visibility`, { [who]: next })
    visibility.value = res.data.data
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Could not save who can see report cards'
  } finally {
    savingVis.value = false
  }
}

const handleEscape = (e: KeyboardEvent) => {
  if (e.key === 'Escape') {
    if (marksReport.value) { marksReport.value = null; return }
    if (detail.value) { detail.value = null; return }
    if (overview.value) { overview.value = null; return }
    if (activeReport.value) activeReport.value = null
  }
}

// Student reports | how the curriculum is covered across the school
const REPORT_TABS = [{ key: 'students', label: 'Student reports' }, { key: 'mastery', label: 'Curriculum mastery' }] as const
const reportTab = ref<(typeof REPORT_TABS)[number]['key']>('students')
const masteryDepartment = ref(0)
const masteryDepartments = ref<{ id: number; name: string }[]>([])
watch(reportTab, async t => {
  if (t !== 'mastery' || masteryDepartments.value.length) return
  try {
    const res = await axios.get('/api/admin/departments')
    const d = res.data?.data
    masteryDepartments.value = (Array.isArray(d) ? d : d?.departments || []).map((x: any) => ({ id: x.id, name: x.name }))
  } catch { /* the list just stays at "All departments" */ }
})

onMounted(async () => {
  window.addEventListener('keydown', handleEscape)
  await Promise.all([loadTerms(), loadClasses(), loadAcademicYears(), loadVisibility()])
  pickFinderTerm()
  const q = new URLSearchParams(window.location.search)
  if (Number(q.get('term_id'))) selectedTermId.value = Number(q.get('term_id'))
  if (Number(q.get('class_id'))) selectedClassId.value = Number(q.get('class_id'))
  await loadStudents()
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<style scoped>
.find-btn {
  padding: 6px 10px;
  font-size: 12px;
  font-weight: 600;
  border-radius: 8px;
  border: 1px solid #c7d2fe;
  color: #3730a3;
  background: #fff;
}
.find-btn:hover:not(:disabled) { background: #eef2ff; }
.find-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.find-btn-main { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.find-btn-main:hover:not(:disabled) { background: #4338ca; }
.dark .find-btn { background: #1f2937; border-color: #4338ca; color: #c7d2fe; }
.dark .find-btn:hover:not(:disabled) { background: rgb(67 56 202 / 0.25); }
.dark .find-btn-main { background: #4f46e5; color: #fff; }
</style>
