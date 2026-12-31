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
        <select aria-label="Filter by departments" v-model="masteryDepartment" class="px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 dark:text-white">
          <option :value="0">All departments</option>
          <option v-for="dept in masteryDepartments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
        </select>
      </template>
    </MasteryOverviewCard>

    <template v-else>

    <!-- ============================= One learner, any report ============================= -->
    <section class="mb-10">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Student Competency Reports</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Choose the year, term and class to list its learners, or search any learner by name, to open or print their report card, their LOA, AOI or EOC report, or their yearly report.</p>

      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4">
        <div class="flex flex-wrap items-end gap-4">
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Academic Year</label>
            <select aria-label="Academic Year" v-model="fYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[140px]">
              <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Term</label>
            <select aria-label="Term" v-model="fTermId" :disabled="!fTerms.length" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[150px] disabled:opacity-50">
              <option v-for="t in fTerms" :key="t.id" :value="t.id">{{ t.name }}{{ t.is_current ? ' (Current)' : '' }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Class</label>
            <select aria-label="Class" v-model="fClassId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[170px]">
              <option :value="null">Choose a class</option>
              <option v-for="cls in classes" :key="cls.id" :value="cls.id">{{ cls.name }}{{ cls.stream_name ? ` - ${cls.stream_name}` : '' }}</option>
            </select>
          </div>
          <form class="flex-1 min-w-[260px] flex items-end gap-2" @submit.prevent="runFind">
            <div class="flex-1">
              <label for="find-learner" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Learner <span class="font-normal">(optional)</span></label>
              <input id="find-learner" v-model="fQuery" type="search" autocomplete="off" :placeholder="fClassId ? 'Search this class by name or admission number...' : 'Name or admission number...'" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white text-sm">
            </div>
            <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-50" :disabled="fSearching || (!fClassId && fQuery.trim().length < 2)">{{ fSearching ? 'Searching…' : 'Search' }}</button>
          </form>
        </div>

        <p v-if="fError" class="mt-3 text-sm text-red-600 dark:text-red-400">{{ fError }}</p>
        <p v-if="fSearching && !fResults.length" class="mt-4 text-sm text-gray-400">Searching…</p>
        <p v-else-if="fSearched && !fResults.length" class="mt-4 text-sm text-gray-400">{{ fQuery.trim().length >= 2 ? `No learner matches "${fQuery.trim()}"${fClassId ? ' in this class' : ''}.` : 'No learners in this class.' }}</p>
        <p v-else-if="!fSearched" class="mt-4 text-sm text-gray-400">Choose a class to list its learners, or type a name and press Search.</p>
        <p v-else-if="fResults.length" class="mt-4 text-xs text-gray-500 dark:text-gray-400">{{ fResults.length }} learner{{ fResults.length === 1 ? '' : 's' }}</p>

        <ul v-if="fResults.length" class="mt-2 divide-y divide-gray-100 dark:divide-gray-700 border-t border-gray-100 dark:border-gray-700">
          <li v-for="l in fResults" :key="l.id" class="py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="min-w-0 flex-1 basis-48">
              <p class="font-semibold text-gray-900 dark:text-white">{{ l.first_name }} {{ l.last_name }}</p>
              <p class="text-xs text-gray-500 dark:text-gray-400">{{ l.admission_number }}<template v-if="l.class_name"> &middot; {{ l.class_name }}{{ l.stream_name ? ` ${l.stream_name}` : '' }}</template></p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
              <button type="button" class="find-btn" :class="{ 'find-btn-done': l.term_marks }" :disabled="!fTermId || !!fOpening" @click="openFound(l, 'card')">{{ fOpening === `${l.id}:card` ? 'Opening…' : 'Report card' }}</button>
              <button v-for="cat in (['LOA', 'AOI', 'EOC'] as const)" :key="cat" type="button" class="find-btn" :class="{ 'find-btn-done': l.done?.includes(cat) }" :disabled="!fTermId || !!fOpening" :title="l.done?.includes(cat) ? `${CATEGORY_SHORT_LABELS[cat]}: has marked work this term` : CATEGORY_SHORT_LABELS[cat]" @click="openFound(l, cat)">{{ fOpening === `${l.id}:${cat}` ? '…' : cat }}</button>
              <button type="button" class="find-btn" :class="{ 'find-btn-done': l.year_done }" :disabled="!fYearId || !!fOpening" @click="openFound(l, 'marks-year')">{{ fOpening === `${l.id}:marks-year` ? 'Opening…' : 'Yearly' }}</button>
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
    <!-- hidden on request (2026-12-03): "Find a learner" opens these reports now -->
    <div v-if="showCompetencySection" class="mb-10">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Student Competency Reports</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">One student, one term, three reports - Learning Outcome Assessment (LOA), Activity of Integration (AOI), and Elements of Construct (EOC).</p>

      <!-- Filters -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 mb-4">
        <div class="flex flex-wrap items-end gap-4">
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Academic Year</label>
            <select aria-label="Academic Year" v-model="cSelectedYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[160px]">
              <option :value="null">Select year...</option>
              <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Term</label>
            <select aria-label="Term" v-model="cSelectedTermId" :disabled="!cSelectedYearId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[160px] disabled:opacity-50">
              <option :value="null">Select term...</option>
              <option v-for="t in cTermsForYear" :key="t.id" :value="t.id">{{ t.name }}{{ t.is_current ? ' (Current)' : '' }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Class / Stream</label>
            <select aria-label="Class / Stream" v-model="cSelectedClassId" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white min-w-[200px]">
              <option :value="null">Select class...</option>
              <option v-for="cls in classes" :key="cls.id" :value="cls.id">{{ cls.name }}{{ cls.stream_name ? ` - ${cls.stream_name}` : '' }}</option>
            </select>
          </div>
          <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Search learner</label>
            <input aria-label="Search learner" v-model="cSearch" type="text" placeholder="Name or admission number..." class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white text-sm">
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
            <button aria-label="Close" @click="overview = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg p-1.5 flex-shrink-0">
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
    </div>

    <!-- LOA / AOI / EOC report opened from "Student Competency Reports" -->
    <ReportViewer v-if="detail" :title="`${detail.student.first_name} ${detail.student.last_name} · ${detail.category} report · ${detail.term.name}`" :filename="detailFilenameFor(detail)" :version="detail" @close="detail = null">
      <CompetencyDetailReport :report="detail" />
    </ReportViewer>

    <!-- ============================= Existing summative Report Cards (unchanged) ============================= -->

    <!-- Which reports students, teachers and HODs can see: released by kind, term and who for -->
    <section class="mb-6 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
      <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
        <div class="min-w-0">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Release reports</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400">Admins always see every report. Choose which reports students, teachers and HODs can see, for {{ releaseTermLabel || 'the term chosen above' }}. Students are told when a report is released to them. Teachers and HODs see only learners in their department.</p>
        </div>
        <label v-if="visibility" class="inline-flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200" :class="visibility.can_change ? 'cursor-pointer' : 'opacity-70'">
          <button aria-label="Let parents see report cards" type="button" role="switch" :aria-checked="visibility.parents" :disabled="!visibility.can_change || savingVis" class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors disabled:cursor-not-allowed" :class="visibility.parents ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'" @click="toggleVisibility('parents')">
            <span class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform" :class="visibility.parents ? 'translate-x-5' : ''"></span>
          </button>
          <span><b>Parents</b><span class="block text-[11px] text-gray-500 dark:text-gray-400">report card on the parent page</span></span>
        </label>
      </div>

      <div class="grid gap-3 md:grid-cols-3">
        <fieldset class="rel-box clay-well">
          <legend class="rel-legend">1. Who can see them</legend>
          <label v-for="a in AUDIENCES" :key="a" class="rel-check"><input v-model="relAudiences" type="checkbox" :value="a"> {{ AUDIENCE_LABEL[a] }}</label>
        </fieldset>
        <fieldset class="rel-box clay-well">
          <legend class="rel-legend">2. Which reports</legend>
          <label class="rel-check font-semibold"><input type="checkbox" :checked="relTypes.length === REPORT_TYPES.length" @change="relTypes = ($event.target as HTMLInputElement).checked ? [...REPORT_TYPES] : []"> All five</label>
          <label v-for="t in REPORT_TYPES" :key="t" class="rel-check"><input v-model="relTypes" type="checkbox" :value="t"> {{ t === 'card' ? 'Report card' : t === 'yearly' ? `Yearly report${releaseYearLabel ? ` (${releaseYearLabel})` : ''}` : `${t} report` }}</label>
        </fieldset>
        <fieldset class="rel-box clay-well">
          <legend class="rel-legend">3. For whom</legend>
          <label class="rel-check"><input v-model="relScope" type="radio" value="school"> The whole school</label>
          <label class="rel-check"><input v-model="relScope" type="radio" value="class"> A class</label>
          <select aria-label="A class" v-if="relScope === 'class'" v-model="relClassId" class="ml-6 mt-1 px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
            <option :value="null">Choose a class</option>
            <option v-for="cls in classes" :key="cls.id" :value="cls.id">{{ cls.name }}{{ cls.stream_name ? ` - ${cls.stream_name}` : '' }}</option>
          </select>
          <label class="rel-check"><input v-model="relScope" type="radio" value="student"> One learner</label>
          <div v-if="relScope === 'student'" class="ml-6 mt-1">
            <p v-if="relStudent" class="text-sm text-gray-800 dark:text-gray-200"><b>{{ relStudent.first_name }} {{ relStudent.last_name }}</b> <span class="text-xs text-gray-500">{{ relStudent.admission_number }}</span> <button type="button" class="ml-1 text-xs text-indigo-600 hover:underline" @click="relStudent = null">change</button></p>
            <template v-else>
              <input v-model="relQuery" type="search" placeholder="Name or admission number..." class="w-full px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg dark:bg-gray-700 dark:text-white">
              <ul v-if="relMatches.length" class="mt-1 max-h-40 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
                <li v-for="m in relMatches" :key="m.id"><button type="button" class="w-full text-left px-2 py-1.5 text-sm hover:bg-indigo-50 dark:hover:bg-indigo-950/40" @click="relStudent = m; relQuery = ''; relMatches = []">{{ m.first_name }} {{ m.last_name }} <span class="text-xs text-gray-500">{{ m.admission_number }}{{ m.class_name ? ` · ${m.class_name}${m.stream_name ? ` ${m.stream_name}` : ''}` : '' }}</span></button></li>
              </ul>
            </template>
          </div>
        </fieldset>
      </div>

      <div class="mt-3 flex flex-wrap items-center gap-3">
        <button type="button" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-50" :disabled="!canRelease || releasing" @click="doRelease">{{ releasing ? 'Releasing…' : 'Release' }}</button>
        <p class="text-xs text-gray-600 dark:text-gray-300">{{ releaseSummary }}</p>
      </div>
      <p v-if="relError" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ relError }}</p>

      <!-- what is released now -->
      <div class="mt-4 border-t border-gray-100 dark:border-gray-700 pt-3">
        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">Released now ({{ releases.length }})</p>
        <p v-if="!releases.length" class="text-sm text-gray-500 dark:text-gray-400">Nothing yet: only admins can see reports.</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400"><th class="py-1 pr-3">Who</th><th class="py-1 pr-3">Report</th><th class="py-1 pr-3">For</th><th class="py-1 pr-3">Term / year</th><th class="py-1 pr-3">Released</th><th></th></tr></thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
              <tr v-for="r in releases" :key="r.id">
                <td class="py-1.5 pr-3 text-gray-900 dark:text-white">{{ AUDIENCE_LABEL[r.audience] }}</td>
                <td class="py-1.5 pr-3 text-gray-900 dark:text-white">{{ r.report_type === 'card' ? 'Report card' : r.report_type === 'yearly' ? 'Yearly' : r.report_type }}</td>
                <td class="py-1.5 pr-3 text-gray-700 dark:text-gray-300">{{ r.student_id ? `${r.student_name} (${r.admission_number})` : r.class_id ? `${r.class_name}${r.stream_name ? ` ${r.stream_name}` : ''}` : 'Whole school' }}</td>
                <td class="py-1.5 pr-3 text-gray-700 dark:text-gray-300">{{ r.report_type === 'yearly' ? (r.year_name || 'Every year') : r.term_name ? `${r.term_name}${r.term_year ? ` ${r.term_year}` : ''}` : 'Every term' }}</td>
                <td class="py-1.5 pr-3 text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ shortWhen(r.created_at) }}</td>
                <td class="py-1.5 text-right"><button type="button" class="px-2 py-1 rounded-md text-xs font-semibold text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-900/30 disabled:opacity-50" :disabled="withdrawingId === r.id" @click="withdraw(r)">{{ withdrawingId === r.id ? '…' : 'Withdraw' }}</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>


    <!-- The whole class's report cards (the class and term chosen above): one PDF to print, or one file per learner -->
    <div v-if="selectedClassId && selectedTermId" class="mb-4 flex flex-wrap items-center justify-end gap-3">
      <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300" title="A learner whose report ends on the front of a sheet gets a blank back, so no two learners share a sheet when printed on both sides">
        <input v-model="ownSheets" type="checkbox" class="rounded border-gray-300 text-indigo-600">
        Each learner on their own sheets (double-sided printing)
      </label>
      <button
        :disabled="bulkDownloading || students.length === 0"
        @click="downloadClassPdf('one')"
        class="px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed"
      >
        {{ bulkDownloading ? `Preparing (${bulkProgress}/${students.length})...` : `Download Class PDF (${students.length})` }}
      </button>
      <button
        :disabled="bulkDownloading || students.length === 0"
        @click="downloadClassPdf('separate')"
        class="px-4 py-2 text-sm font-medium rounded-lg border border-indigo-300 dark:border-indigo-700 bg-white dark:bg-gray-800 text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 disabled:opacity-50 disabled:cursor-not-allowed"
        title="A ZIP with one PDF per learner"
      >
        One PDF per learner (ZIP)
      </button>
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

    <!-- the old per-student report card list, hidden on request (2026-12-03): Student Competency Reports lists the learners now -->
    <template v-if="showCardList">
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

    </template>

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
import { useToastStore } from '@/stores/toast'
import axios from 'axios'
import ReportCard from '@/components/reportcard/ReportCard.vue'
import CompetencyDetailReport from '@/components/reportcard/CompetencyDetailReport.vue'
import MarksReport from '@/components/reportcard/MarksReport.vue'
import ReportViewer from '@/components/reportcard/ReportViewer.vue'
import MasteryOverviewCard from '@/components/dashboard/MasteryOverviewCard.vue'
import { captureElement, buildPdfFromCanvases, sanitizeFilename, withLightMode } from '@/utils/reportCardPdf'
import { zipFiles } from '@/utils/zipFiles'
import { REPORT_TYPES, REPORT_AUDIENCE_LABEL, type ReportType, type ReportAudience } from '@/utils/reportReleases'
import { downloadBlob } from '@/utils/downloadBlob'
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


const toast = useToastStore()

// --- One learner, any report: search the whole school, then open what is wanted --------------
interface FoundLearner { id: number; first_name: string; last_name: string; admission_number: string; class_id: number | null; class_name: string | null; stream_name: string | null; done?: string[]; term_marks?: boolean; year_done?: boolean }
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

const fClassId = ref<number | null>(null)
const fSearched = ref(false)
let fTimer: ReturnType<typeof setTimeout> | undefined
let fSeq = 0
/** list the chosen class's learners and/or those matching the search text */
const runFind = async () => {
  clearTimeout(fTimer)
  const text = fQuery.value.trim()
  if (text.length < 2 && !fClassId.value) { fResults.value = []; fSearched.value = false; fSearching.value = false; return }
  const seq = ++fSeq
  fSearching.value = true
  try {
    const params: Record<string, string | number> = {}
    if (text.length >= 2) params.q = text
    if (fClassId.value) params.class_id = fClassId.value
    if (fTermId.value) params.term_id = fTermId.value
    if (fYearId.value) params.year_id = fYearId.value
    const res = await axios.get(`${API_BASE}/reports/find-learners`, { params })
    if (seq === fSeq) fResults.value = res.data.data.learners
  } catch {
    if (seq === fSeq) fResults.value = []
  } finally {
    if (seq === fSeq) { fSearching.value = false; fSearched.value = true }
  }
}
// choosing a class lists it at once; typing still searches by itself after a short pause
watch(fClassId, () => runFind())
// a new term or year changes which reports have work in them
watch([fTermId, fYearId], () => { if (fSearched.value) runFind() })
watch(fQuery, (q) => {
  clearTimeout(fTimer)
  const text = q.trim()
  if (text.length > 0 && text.length < 2) return
  fTimer = setTimeout(runFind, 400)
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
// the old Student Competency Reports block, hidden: "Find a learner" opens LOA / AOI / EOC now
const showCompetencySection = ref(false)
const showCardList = ref(false)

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

// the class-wide report card tools follow the term and class chosen in Student Competency Reports
watch([fTermId, fClassId], ([t, c]) => { selectedTermId.value = t; selectedClassId.value = c })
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

/**
 * The whole class's report cards. 'one': one PDF to print, every learner starting on a new page
 * (and, with ownSheets, on a new sheet when printed on both sides). 'separate': a ZIP with one PDF
 * per learner, each its own file to print or send on its own.
 */
const ownSheets = ref(true)
const downloadClassPdf = async (mode: 'one' | 'separate' = 'one') => {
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
    const files: { name: string; data: Uint8Array<ArrayBuffer> }[] = []
    await withLightMode(async () => {
      for (const student of targets) {
        const res = await axios.get(`${API_BASE}/report-cards/${student.id}/${selectedTermId.value}`)
        bulkReport.value = res.data.data
        await nextTick()
        await new Promise(r => setTimeout(r, 80))
        if (bulkCardRef.value?.rootEl) {
          const canvas = await captureElement(bulkCardRef.value.rootEl)
          if (mode === 'separate') {
            const r = res.data.data
            const name = `${sanitizeFilename(`${r.student.last_name}_${r.student.first_name}_${r.student.admission_number || ''}_${r.term.name}`)}_ReportCard.pdf`
            files.push({ name, data: new Uint8Array(buildPdfFromCanvases([canvas]).output('arraybuffer')) })
          } else {
            canvases.push(canvas)
          }
        }
        bulkProgress.value++
      }
    })

    const cls = classes.value.find(c => c.id === selectedClassId.value)
    const term = terms.value.find(t => t.id === selectedTermId.value)
    const name = sanitizeFilename(`${cls?.name || 'Class'}${cls?.stream_name ? `_${cls.stream_name}` : ''}_${term?.name || 'Term'}_ReportCards`)
    if (mode === 'separate' && files.length) {
      downloadBlob(zipFiles(files), `${name}.zip`)
    } else if (canvases.length) {
      buildPdfFromCanvases(canvases, { ownSheets: ownSheets.value }).save(`${name}.pdf`)
    }
  } catch (err: any) {
    error.value = 'Failed to prepare the class report cards'
  } finally {
    bulkReport.value = null
    bulkDownloading.value = false
    bulkProgress.value = 0
  }
}

// --- who besides the admins sees report cards (admins choose) ---------------------------------
type Who = 'students' | 'teachers' | 'hods' | 'parents'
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
    const n = Number(res.data.data?.announced || 0)
    if (n) toast.success(`Students can see their report cards now. ${n} learner${n === 1 ? ' was' : 's were'} told their card is ready.`)
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Could not save who can see report cards'
  } finally {
    savingVis.value = false
  }
}

// --- Release reports to students, teachers and HODs (ReportRelease) ----------------------------
interface ReleaseRow { id: number; audience: ReportAudience; report_type: ReportType; term_id: number | null; class_id: number | null; student_id: number | null; created_at: string; term_name: string | null; term_year: string | null; year_name: string | null; class_name: string | null; stream_name: string | null; student_name: string | null; admission_number: string | null }
const AUDIENCES: ReportAudience[] = ['students', 'teachers', 'hods']
const AUDIENCE_LABEL = REPORT_AUDIENCE_LABEL
const releases = ref<ReleaseRow[]>([])
const relAudiences = ref<ReportAudience[]>(['students'])
const relTypes = ref<ReportType[]>(['card'])
const relScope = ref<'school' | 'class' | 'student'>('class')
const relClassId = ref<number | null>(null)
const relStudent = ref<FoundLearner | null>(null)
const relQuery = ref('')
const relMatches = ref<FoundLearner[]>([])
const releasing = ref(false)
const relError = ref('')
const withdrawingId = ref<number | null>(null)
// the term is the one chosen in Student Competency Reports; a class chosen there is the default here
watch(fClassId, c => { if (c) relClassId.value = c })
const releaseTerm = computed(() => fTerms.value.find(t => t.id === fTermId.value) || null)
const releaseYearLabel = computed(() => academicYears.value.find(y => y.id === fYearId.value)?.name || '')
const releaseTermLabel = computed(() => releaseTerm.value ? `${releaseTerm.value.name} ${releaseYearLabel.value}`.trim() : '')
const canRelease = computed(() => !!fTermId.value && relAudiences.value.length > 0 && relTypes.value.length > 0
  && (relScope.value === 'school' || (relScope.value === 'class' && !!relClassId.value) || (relScope.value === 'student' && !!relStudent.value)))
const releaseSummary = computed(() => {
  if (!canRelease.value) return 'Choose who, which reports and for whom.'
  const who = relAudiences.value.map(a => AUDIENCE_LABEL[a]).join(', ')
  const what = relTypes.value.map(t => (t === 'card' ? 'report card' : t === 'yearly' ? 'yearly report' : `${t}`)).join(', ')
  const cls = classes.value.find(c => c.id === relClassId.value)
  const forWhom = relScope.value === 'school' ? 'the whole school' : relScope.value === 'class' ? `${cls?.name || 'the class'}${cls?.stream_name ? ` ${cls.stream_name}` : ''}` : `${relStudent.value!.first_name} ${relStudent.value!.last_name}`
  return `${who} will see the ${what} of ${forWhom}, ${releaseTermLabel.value}.`
})
let relTimer: ReturnType<typeof setTimeout> | undefined
watch(relQuery, q => {
  clearTimeout(relTimer)
  if (q.trim().length < 2) { relMatches.value = []; return }
  relTimer = setTimeout(async () => {
    try {
      const res = await axios.get(`${API_BASE}/reports/find-learners`, { params: { q: q.trim() } })
      relMatches.value = res.data.data.learners
    } catch { relMatches.value = [] }
  }, 300)
})
const loadReleases = async () => {
  try {
    const res = await axios.get(`${API_BASE}/report-releases`)
    releases.value = res.data.data.releases
  } catch { releases.value = [] }
}
const doRelease = async () => {
  if (!canRelease.value) return
  releasing.value = true
  relError.value = ''
  try {
    const res = await axios.post(`${API_BASE}/report-releases`, {
      audiences: relAudiences.value,
      types: relTypes.value,
      term_id: fTermId.value,
      class_id: relScope.value === 'class' ? relClassId.value : null,
      student_id: relScope.value === 'student' ? relStudent.value?.id : null,
    })
    const d = res.data.data
    releases.value = d.releases
    toast.success(d.added ? `Released${d.told ? `. ${d.told} learner${d.told === 1 ? ' was' : 's were'} told.` : '.'}` : 'That was already released.')
  } catch (err: any) {
    relError.value = err.response?.data?.message || 'Could not release the reports'
  } finally {
    releasing.value = false
  }
}
const withdraw = async (r: ReleaseRow) => {
  withdrawingId.value = r.id
  try {
    const res = await axios.delete(`${API_BASE}/report-releases/${r.id}`)
    releases.value = res.data.data.releases
  } catch (err: any) {
    relError.value = err.response?.data?.message || 'Could not withdraw it'
  } finally {
    withdrawingId.value = null
  }
}
const shortWhen = (s: string) => new Date(s.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })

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
  await Promise.all([loadTerms(), loadClasses(), loadAcademicYears(), loadVisibility(), loadReleases()])
  pickFinderTerm()
  const q = new URLSearchParams(window.location.search)
  const qTerm = Number(q.get('term_id'))
  if (qTerm) {
    const y = academicYears.value.find(y => y.terms.some(t => t.id === qTerm))
    if (y) { fYearId.value = y.id; await nextTick() }
    fTermId.value = qTerm
  }
  if (Number(q.get('class_id'))) fClassId.value = Number(q.get('class_id'))
  selectedTermId.value = fTermId.value
  selectedClassId.value = fClassId.value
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
  border: 1px solid #d1d5db;
  color: #1f2937;
  background: #fff;
}
.find-btn:hover:not(:disabled) { background: #f9fafb; }
.find-btn:disabled { opacity: 0.5; cursor: not-allowed; }
/* the learner has marked work for this report */
.find-btn-done { border-color: #86efac; }
.rel-box { padding: 0.6rem 0.8rem 0.7rem; }
.rel-legend { padding: 0 0.3rem; font-size: 12px; font-weight: 700; color: #374151; }
.rel-check { display: flex; align-items: center; gap: 0.45rem; font-size: 13px; color: #1f2937; padding: 2px 0; cursor: pointer; }
.dark .rel-legend { color: #d1d5db; }
.dark .rel-check { color: #e5e7eb; }
.find-btn-done:hover:not(:disabled) { background: #f0fdf4; }
.dark .find-btn { background: #1f2937; border-color: #4b5563; color: #e5e7eb; }
.dark .find-btn:hover:not(:disabled) { background: #374151; }
.dark .find-btn-done { border-color: #15803d; }
</style>
