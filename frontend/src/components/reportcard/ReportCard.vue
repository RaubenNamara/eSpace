<template>
  <div ref="rootEl" :data-pdf-title="pdfTitle" class="report-card relative bg-white dark:bg-gray-800 rounded-2xl shadow-md border-2 border-gray-300 dark:border-gray-700 overflow-hidden">

    <!-- Watermark -->
    <div v-if="report.school?.logo_path && !logoFailed" class="pointer-events-none select-none absolute inset-0 flex items-center justify-center overflow-hidden z-0">
      <img :src="resolveAssetUrl(report.school.logo_path)" alt="" class="w-2/3 max-w-sm opacity-[0.07] dark:opacity-[0.05]">
    </div>

    <div class="relative z-10 p-5 sm:p-8">
      <!-- Header: the school's badge on the left, its name and details in the middle, the learner on the right -->
      <div class="rc-head pb-5 mb-1 border-b-4 border-indigo-500">
        <div class="rc-head-side">
          <img v-if="report.school?.logo_path && !logoFailed" :src="resolveAssetUrl(report.school.logo_path)" alt="School badge" @error="logoFailed = true" class="w-20 h-20 sm:w-24 sm:h-24 object-contain rounded-lg bg-white ring-2 ring-gray-200 dark:ring-gray-600 p-1">
          <span v-else class="school-mark bg-indigo-500 text-white font-bold print-color-exact" aria-hidden="true">{{ schoolInitials }}</span>
        </div>
        <div class="rc-head-mid">
          <h1 class="text-xl sm:text-3xl font-extrabold text-gray-900 dark:text-white uppercase tracking-wide" style="line-height: 1.3; padding-top: 2px; padding-bottom: 2px;">
            {{ report.school?.school_name || 'School' }}
          </h1>
          <p v-if="report.school?.address || report.school?.box_number" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;">
            {{ [report.school?.box_number, report.school?.address].filter(Boolean).join(' · ') }}
          </p>
          <p v-if="report.school?.phone || report.school?.email" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;">
            <template v-if="report.school?.phone"><span class="font-semibold">Tel:</span> {{ report.school.phone }}</template>
            <template v-if="report.school?.phone && report.school?.email"> &middot; </template>
            <template v-if="report.school?.email"><span class="font-semibold">Email:</span> {{ report.school.email }}</template>
          </p>
          <p v-if="report.school?.website" class="text-xs sm:text-sm text-gray-600 dark:text-gray-300" style="line-height: 1.6;"><span class="font-semibold">Web:</span> {{ report.school.website }}</p>
          <p v-if="report.school?.motto" class="mt-0.5 text-xs sm:text-sm italic text-indigo-700 dark:text-indigo-300">&lsquo;{{ report.school.motto }}&rsquo;</p>
        </div>
        <div class="rc-head-side">
          <img v-if="report.student.profile_photo && !photoFailed" :src="resolveAssetUrl(report.student.profile_photo)" alt="Learner's photo" @error="photoFailed = true" class="rc-photo object-cover ring-2 ring-gray-200 dark:ring-gray-600">
          <div v-else class="rc-photo rc-photo-blank print-color-exact" role="img" aria-label="No photo">
            <!-- a passport-photo placeholder: head and shoulders -->
            <svg viewBox="0 0 84 100" width="100%" height="100%" aria-hidden="true">
              <circle cx="42" cy="38" r="17" fill="#c3d0f0" />
              <path d="M10 100 C10 76 24 64 42 64 C60 64 74 76 74 100 Z" fill="#c3d0f0" />
            </svg>
          </div>
        </div>
      </div>

      <!-- The report's title: between two gold rules, the term beneath -->
      <div class="rc-title mt-5">
        <span class="rc-title-rule" aria-hidden="true"></span>
        <h2 class="rc-title-text">Learner's Assessment Report</h2>
        <span class="rc-title-rule" aria-hidden="true"></span>
      </div>
      <p class="mt-1 text-center text-xs sm:text-sm font-semibold tracking-wide text-gray-600 dark:text-gray-300">{{ report.term.name }}{{ report.term.academic_year ? ` · ${report.term.academic_year}` : '' }}</p>

      <!-- Student info -->
<div class="pdf-keep info-row mt-5">
        <div class="info-card bg-gray-50 dark:bg-gray-900/40 border-2 border-gray-300 dark:border-gray-700 rounded-xl">
          <div class="flex flex-col items-center flex-shrink-0">
            <div class="qr-frame qr-sm">
              <img v-if="qrCodeDataUrl" :src="qrCodeDataUrl" alt="Scan to open Tusome" class="block w-full h-full">
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-gray-900 dark:text-white uppercase info-name">{{ report.student.first_name }} {{ report.student.last_name }}</p>
            <div class="info-fields mt-1 text-xs">
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Admission No</span><span class="block font-medium text-gray-900 dark:text-white">{{ report.student.admission_number || '-' }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Class / Stream</span><span class="block font-medium text-gray-900 dark:text-white">{{ report.class_name || '-' }}{{ report.stream_name ? ' / ' + report.stream_name : '' }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Sex</span><span class="block font-medium text-gray-900 dark:text-white">{{ sexLabel }}</span></p>
            <p v-if="report.student.lin"><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">LIN</span><span class="block font-medium text-gray-900 dark:text-white">{{ report.student.lin }}</span></p>
            <p><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Term</span><span class="block font-medium text-gray-900 dark:text-white">{{ report.term.name }}{{ report.term.academic_year ? ` ${report.term.academic_year}` : '' }}</span></p>
            <p v-if="report.class_level"><span class="block text-[9px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Level</span><span class="block font-medium text-gray-900 dark:text-white">{{ report.class_level }}</span></p>
            </div>
          </div>
        </div>
        <div class="info-side border-2 border-gray-300 dark:border-gray-700 rounded-xl overflow-hidden bg-gray-50 dark:bg-gray-900/40">
          <div class="info-side-head bg-indigo-500 px-3 text-[11px] font-semibold text-white print-color-exact">Activity</div>
          <table class="w-full text-[11px]">
            <tbody>
              <tr>
                <td class="px-3 py-1 text-gray-500 dark:text-gray-400">Logins This Term</td>
                <td class="px-3 py-1 text-right font-semibold text-gray-900 dark:text-white">{{ report.login_count }}</td>
              </tr>
              <tr v-if="report.activity">
                <td class="px-3 py-1 text-gray-500 dark:text-gray-400">Days Active on Tusome</td>
                <td class="px-3 py-1 text-right font-semibold text-gray-900 dark:text-white">{{ report.activity.days_active }}</td>
              </tr>
              <tr v-if="report.activity">
                <td class="px-3 py-1 text-gray-500 dark:text-gray-400">Days of Revision</td>
                <td class="px-3 py-1 text-right font-semibold text-gray-900 dark:text-white">{{ report.activity.revision_days }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- The learning outcomes assessed this term, topic by topic, with what the learner can do -->
      <template v-if="report.activity && report.topic_descriptors?.length">
        <p class="rc-band">Assessed Items &middot; Topics &amp; Descriptors</p>
        <div class="rc-frame">
          <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm border-collapse">
              <thead>
                <tr class="bg-indigo-500 text-white print-color-exact">
                  <th class="border border-indigo-600 px-3 py-2 text-left whitespace-nowrap">Subject</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Type</th>
                  <th class="border border-indigo-600 px-3 py-2 text-left">Topic</th>
                  <th class="border border-indigo-600 px-3 py-2 text-left min-w-[220px]">Descriptor / Remark</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Score</th>
                  <th class="border border-indigo-600 px-2 py-2 text-center">Grade</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, idx) in report.topic_descriptors" :key="`${r.subject_id}-${idx}`">
                  <td v-if="topicRowSpan(idx) > 0" :rowspan="topicRowSpan(idx)" class="rc-cell rc-subject px-3 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap align-top">{{ r.subject_name }}</td>
                  <td class="rc-cell px-2 py-2 text-center text-[11px] font-semibold whitespace-nowrap text-gray-700 dark:text-gray-300" :title="r.category ? CATEGORY_NAME[r.category] : undefined">{{ r.category || 'LOA' }}</td>
                  <td class="rc-cell px-3 py-2 text-[11.5px] leading-snug text-gray-700 dark:text-gray-300">{{ sentenceCase(r.topic_name) }}</td>
                  <td class="rc-cell px-3 py-2 text-[11.5px] leading-snug italic text-gray-600 dark:text-gray-300">{{ r.descriptor_text }}</td>
                  <td class="rc-cell px-2 py-2 text-center tabular-nums whitespace-nowrap" :class="scoreClass(r.percentage)">{{ +Number(r.percentage).toFixed(1) }}%</td>
                  <td class="rc-cell px-2 py-2 text-center">
                    <span class="font-semibold text-gray-900 dark:text-white">{{ r.status }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>

      <!-- ===================== The learning record on Tusome ===================== -->
      <template v-if="report.activity">

        <!-- At a glance -->
        <div class="glance mt-5">
          <div v-for="g in glance" :key="g.label" class="glance-cell" :class="g.tone">
            <span class="glance-num">{{ g.value }}</span>
            <span class="glance-label">{{ g.label }}</span>
            <span v-if="g.note" class="glance-note">{{ g.note }}</span>
            <span v-if="g.bar !== undefined" class="glance-bar"><i :style="{ width: `${g.bar}%` }"></i></span>
          </div>
        </div>

        <!-- Assessment statistics, subject by subject -->
        <p class="rc-band">Assessment Statistics</p>
        <div class="rc-frame">
          <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm border-collapse">
              <thead>
                <tr class="bg-indigo-500 text-white print-color-exact">
                  <th class="border border-indigo-600 px-3 py-1"></th>
                  <th colspan="3" class="border border-indigo-600 px-2 py-1 text-center">Assessments</th>
                  <th v-if="typeColumns.length" :colspan="typeColumns.length" class="border border-indigo-600 px-2 py-1 text-center">Average by type</th>
                </tr>
                <tr class="bg-indigo-600 text-white text-[11px] print-color-exact">
                  <th class="border border-indigo-700 px-3 py-1 text-left font-semibold">Subject</th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold">Done</th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold">Achieved<span class="block text-[10px] font-normal opacity-80">{{ report.activity.pass_from }}% or more</span></th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold">Not yet achieved<span class="block text-[10px] font-normal opacity-80">below {{ report.activity.pass_from }}%</span></th>
                  <th v-for="k in typeColumns" :key="k" class="border border-indigo-700 px-2 py-1 text-center font-semibold" :title="CATEGORY_NAME[k.toUpperCase()]">{{ k.toUpperCase() }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in activityRows" :key="row.subject_id" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
                  <td class="rc-cell px-3 py-1.5 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ row.name }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center text-gray-700 dark:text-gray-300 tabular-nums">{{ row.set ? `${row.handed_in} of ${row.set}` : '-' }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums" :class="row.passed ? 'font-semibold text-gray-900 dark:text-white' : 'text-gray-400'">{{ row.passed || 0 }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums" :class="row.failed ? 'font-semibold text-gray-900 dark:text-white' : 'text-gray-400'">{{ row.failed || 0 }}</td>
                  <td v-for="k in typeColumns" :key="k" class="rc-cell px-2 py-1.5 text-center tabular-nums" :class="typeCell(row, k).cls">{{ typeCell(row, k).text }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- On Tusome: the learning done on Tusome, subject by subject, with the term's totals. Only the
             subjects whose teachers put something on Tusome (eNotes, library books, live classes) or
             in which the learner did something; ICT labs on the ICT row, science labs on PHY, CHEM, BIO -->
        <template v-if="onTusomeRows.length">
        <p class="rc-band">On Tusome</p>
        <div class="rc-frame">
          <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm border-collapse">
              <thead>
                <tr class="bg-indigo-600 text-white text-[11px] print-color-exact">
                  <th class="border border-indigo-700 px-3 py-1 text-left font-semibold">Subject</th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold whitespace-nowrap">Notes read</th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold whitespace-nowrap">Books read</th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold">Labs attempted<span class="block text-[10px] font-normal opacity-80">Science &amp; ICT</span></th>
                  <th class="border border-indigo-700 px-2 py-1 text-center font-semibold whitespace-nowrap">Live classes</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in onTusomeRows" :key="row.subject_id" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
                  <td class="rc-cell px-3 py-1.5 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ row.name }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center text-gray-700 dark:text-gray-300 tabular-nums">{{ row.notes_percent ?? 0 }}%</td>
                  <td class="rc-cell px-2 py-1.5 text-center text-gray-700 dark:text-gray-300 tabular-nums">{{ row.books_percent ?? 0 }}%</td>
                  <td class="rc-cell px-2 py-1.5 text-center text-gray-700 dark:text-gray-300 tabular-nums" :class="{ 'rc-na': labsFor(row) === null }">{{ labsFor(row) ?? '' }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center text-gray-700 dark:text-gray-300 tabular-nums">{{ row.live_attended ?? 0 }}</td>
                </tr>
                <tr class="font-semibold bg-indigo-50/70 dark:bg-indigo-900/20">
                  <td class="rc-cell px-3 py-1.5 text-gray-900 dark:text-white">Total</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums text-gray-900 dark:text-white">{{ report.activity.notes_percent ?? 0 }}%</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums text-gray-900 dark:text-white">{{ report.activity.books_percent ?? 0 }}%</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums text-gray-900 dark:text-white">{{ onTusomeRows.some(r => labsFor(r) !== null) ? onTusomeRows.reduce((n, r) => n + (labsFor(r) ?? 0), 0) : '' }}</td>
                  <td class="rc-cell px-2 py-1.5 text-center tabular-nums text-gray-900 dark:text-white">{{ report.activity.totals.live_attended ?? 0 }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        </template>

      </template>

      <!-- Subjects table -->
      <p class="rc-band">Assessed Items Summary</p>
      <div class="rc-frame">
        <div class="overflow-x-auto">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-3 py-2 text-left whitespace-nowrap">Subject</th>
                <th v-for="n in maxConstructs" :key="n" class="border border-indigo-600 px-2 py-2 text-center font-semibold whitespace-nowrap">C{{ n }}<template v-if="columnTotal(n - 1) !== null">/{{ fmt(columnTotal(n - 1)!) }}</template><span v-if="columnPhysical(n - 1) === 'all'" class="col-note">(Physical)</span></th>
                <th class="border border-indigo-600 px-2 py-2 text-center whitespace-nowrap">Av. Weight (/{{ report.max_weight }})</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Grade</th>
                <th class="border border-indigo-600 px-3 py-2 text-left">Remark</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Progress</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Tr</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(subject, idx) in report.subjects" :key="subject.subject_id" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
                <td class="rc-cell px-3 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap">
                  {{ subject.subject_name }}
                </td>
                <td v-if="subject.assessed === false" :colspan="maxConstructs + 4" class="rc-cell px-3 py-2 text-center" :class="subject.missed?.length ? 'text-rose-700 dark:text-rose-300' : 'italic text-gray-500 dark:text-gray-400'">
                  <template v-if="subject.missed?.length"><b>Not graded</b> &middot; missed {{ subject.missed.join(', ') }}</template>
                  <template v-else>Not yet assessed this term</template>
                </td>
                <template v-else>
                <td v-for="n in maxConstructs" :key="n" class="rc-cell px-1 py-2 text-center text-gray-700 dark:text-gray-300">
                  <template v-if="subject.constructs[n - 1]">
                    {{ fmt(subject.constructs[n - 1].score_obtained) }}<template v-if="Number(subject.constructs[n - 1].score_total) !== columnTotal(n - 1)">/{{ fmt(subject.constructs[n - 1].score_total) }}</template>
                    <span v-if="subject.constructs[n - 1].source_type === 'physical' && columnPhysical(n - 1) === 'some'" class="col-note text-amber-700 dark:text-amber-500">(Physical)</span>
                  </template>
                  <template v-else>-</template>
                </td>
                <td class="rc-cell px-2 py-2 text-center font-semibold text-gray-900 dark:text-white">
                  {{ subject.graded === false ? '-' : subject.avg_weight }}
                </td>
                <td class="rc-cell px-2 py-2 text-center">
                  <span v-if="subject.graded === false" class="text-[10px] font-semibold text-rose-700 dark:text-rose-300 leading-tight whitespace-nowrap">Not graded</span>
                  <span v-else class="font-semibold text-gray-900 dark:text-white">
                    {{ subject.grade || '-' }}
                  </span>
                </td>
                <td class="rc-cell px-3 py-2" :class="subject.graded === false ? 'text-rose-700 dark:text-rose-300' : 'text-gray-600 dark:text-gray-300'">
                  <template v-if="subject.graded === false && subject.missed?.length">
                    <b>Missed {{ subject.missed.length }} assessment{{ subject.missed.length === 1 ? '' : 's' }}</b>
                  </template>
                  <template v-else>
                    <!-- the level reached (Exceptional ... Elementary) only: the topic-by-topic descriptors are further down -->
                    <b v-if="subject.grade && GRADE_LEVEL[subject.grade]" class="text-gray-900 dark:text-white">{{ GRADE_LEVEL[subject.grade] }}</b>
                    <template v-else>-</template>
                  </template>
                </td>
                <td class="rc-cell px-2 py-2 text-center whitespace-nowrap text-[11px]" :title="rowProgress(subject)?.title">
                  <template v-if="rowProgress(subject)">
                    <span v-if="rowProgress(subject)!.dir === 'up'" class="font-semibold text-emerald-700 dark:text-emerald-300">&#9650; {{ rowProgress(subject)!.points }}%</span>
                    <span v-else-if="rowProgress(subject)!.dir === 'down'" class="font-semibold text-gray-700 dark:text-gray-300">&#9660; {{ rowProgress(subject)!.points }}%</span>
                    <span v-else class="text-gray-500 dark:text-gray-400">steady</span>
                  </template>
                  <span v-else class="text-gray-400">-</span>
                </td>
                </template>
                <td class="rc-cell px-2 py-2 text-center text-gray-500 dark:text-gray-400" :title="subject.teacher_name || undefined">
                  {{ subject.teacher_initials || '-' }}
                </td>
              </tr>
              <tr v-if="report.subjects.length === 0">
                <td :colspan="maxConstructs + 6" class="rc-cell px-3 py-8 text-center text-gray-400">
                  No subjects on record for this term yet.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Totals bar -->
      <div class="totals-bar mt-4 print-color-exact text-white text-xs sm:text-sm rounded-xl px-5 py-3 flex flex-wrap items-center gap-x-8 gap-y-2 shadow-sm">
        <div v-if="report.class_level !== 'O Level'"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Total Points</span><span class="font-bold text-base">{{ report.total_points }}</span></div>
        <div :class="{ 'border-l border-blue-300/40 pl-8': report.class_level !== 'O Level' }"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Overall Av. Weight</span><span class="font-bold text-base">{{ report.overall_avg_weight }} / {{ report.max_weight }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Performance Level</span><span class="font-bold text-base">{{ report.performance_level || '-' }}</span></div>
        <div class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Result</span><span class="font-bold text-base">{{ report.result_category ?? '-' }}</span></div>
        <div v-if="notGraded" class="border-l border-blue-300/40 pl-8"><span class="block text-[10px] uppercase tracking-wide text-blue-200">Subjects graded</span><span class="font-bold text-base">{{ report.graded_subjects ?? 0 }} of {{ assessedCount }}</span></div>
      </div>
      <p v-if="notGraded" class="mt-1.5 text-[11px] text-rose-700 dark:text-rose-300">
        {{ notGraded }} subject{{ notGraded === 1 ? ' is' : 's are' }} not graded because of missed assessments, so the overall result counts only the {{ report.graded_subjects ?? 0 }} graded.
      </p>

      <template v-if="report.activity">
        <!-- Strengths and where to improve -->
        <div class="pdf-keep mt-4">
          <div class="focus-box focus-weak print-color-exact">
            <p class="focus-title">{{ weakPoints.length && weakPoints.every(w => w.onTrack) ? 'Keep going' : 'Needs attention' }}</p>
            <p v-if="weakPoints.length" class="focus-intro">{{ learnerFirst }}, here is how you are doing on these, what to do next, and how it will help you:</p>
            <table v-if="weakPoints.length" class="focus-table">
              <thead>
                <tr>
                  <th class="w-[1%]">Subject</th>
                  <th class="w-[1%] text-center">Score</th>
                  <th>How you are doing</th>
                  <th>What to do</th>
                  <th>What will improve</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(w, i) in weakPoints" :key="i">
                  <td class="whitespace-nowrap font-bold">{{ w.subject }}</td>
                  <td class="text-center whitespace-nowrap">
                    <span class="focus-pct" :class="{ 'focus-missed': w.pct < 0, 'focus-ok': w.onTrack }">{{ w.pct < 0 ? 'Missed' : `${w.pct}%` }}</span>
                  </td>
                  <td>{{ w.need }}</td>
                  <td>{{ w.todo }}</td>
                  <td class="focus-gain">{{ w.gain }}</td>
                </tr>
              </tbody>
            </table>
            <p v-else class="focus-empty">{{ hasMarks ? 'Nothing below the mark in the work marked so far.' : 'Fills in as marked work comes back.' }}</p>
          </div>
        </div>
      </template>

      <!-- Virtual Lab Performance -->
      <div v-if="report.virtual_lab && report.virtual_lab.length > 0" class="mt-5">
        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">Virtual Lab Performance</p>
        <div class="rounded-xl border-2 border-gray-300 dark:border-gray-700 overflow-hidden">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-3 py-2 text-left">Practical</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Score</th>
                <th class="border border-indigo-600 px-2 py-2 text-center">Status</th>
                <th class="border border-indigo-600 px-3 py-2 text-left">Teacher Comment</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="lab in report.virtual_lab" :key="lab.id" class="odd:bg-gray-50 dark:odd:bg-gray-900/30">
                <td class="rc-cell px-3 py-2 text-gray-800 dark:text-gray-200">
                  <span><AppIcon :name="({ physics: 'bolt', chemistry: 'beaker', biology: 'leaf', agriculture: 'sprout' } as Record<string, string>)[lab.category] || 'beaker'" class="w-4 h-4" /></span>
                  {{ lab.subject_name ? lab.subject_name + ' Practical: ' : '' }}{{ lab.experiment_title }}
                </td>
                <td class="rc-cell px-2 py-2 text-center font-semibold text-gray-900 dark:text-white whitespace-nowrap">
                  {{ lab.score }}/{{ lab.max_marks }}
                </td>
                <td class="rc-cell px-2 py-2 text-center text-gray-600 dark:text-gray-300">Completed</td>
                <td class="rc-cell px-3 py-2 text-gray-600 dark:text-gray-300 italic">{{ lab.teacher_comment || '-' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Definitions & Result Key -->
      <div class="pdf-keep grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5 text-[11px] sm:text-xs">
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl p-4 space-y-2 text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-900/40">
          <p class="text-xs font-semibold text-gray-700 dark:text-gray-200 uppercase tracking-wide mb-1">Definitions</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Construct:</strong> an assessed item contributing to a subject's grade.</p>
          <p v-if="report.topic_descriptors?.length"><strong class="text-gray-800 dark:text-gray-200">Type:</strong> in Topics &amp; Descriptors, LOA is a Learning Outcome Assessment, AOI an Activity of Integration and EOC an End of Cycle assessment.</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Weight:</strong> a 1-{{ report.max_weight }} competency rating derived from the score on that item{{ report.class_level ? ` (${report.class_level} scale)` : '' }}.</p>
          <p><strong class="text-gray-800 dark:text-gray-200">Av. Weight:</strong> the average of a subject's construct weights.</p>
        </div>
        <div class="border-2 border-gray-300 dark:border-gray-700 rounded-xl overflow-hidden self-start">
          <table class="w-full text-[11px] sm:text-xs border-collapse">
            <thead>
              <tr class="bg-indigo-500 text-white print-color-exact">
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Weight Range</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-left">Level</th>
                <th class="border border-indigo-600 px-2 py-1.5 text-center">Grade</th>
                <th v-if="report.class_level !== 'O Level'" class="border border-indigo-600 px-2 py-1.5 text-center">Points</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in resultKey" :key="row.grade" :class="idx % 2 === 1 ? 'bg-gray-50 dark:bg-gray-900/30' : ''">
                <td class="rc-cell px-2 py-1.5 text-gray-600 dark:text-gray-300">{{ row.range }}</td>
                <td class="rc-cell px-2 py-1.5 text-gray-600 dark:text-gray-300">{{ row.level }}</td>
                <td class="rc-cell px-2 py-1.5 text-center font-semibold text-gray-900 dark:text-white">{{ row.grade }}</td>
                <td v-if="report.class_level !== 'O Level'" class="rc-cell px-2 py-1.5 text-center text-gray-600 dark:text-gray-300">{{ row.points }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Comments -->
      <div class="pdf-keep grid grid-cols-1 sm:grid-cols-2 gap-3 mt-4">
        <div class="comment-box comment-class">
          <p class="comment-title">Class Teacher's Comment</p>
          <template v-if="editableClassTeacherComment">
            <textarea v-model="classTeacherCommentDraft" rows="2" class="screen-only comment-input"></textarea>
            <!-- on paper the comment as text: a typing box would be cut to its visible lines -->
            <p class="pdf-only comment-text">{{ classTeacherCommentDraft || 'No comment yet.' }}</p>
            <button type="button" class="screen-only comment-save" @click="$emit('save-class-teacher-comment', classTeacherCommentDraft)">Save</button>
          </template>
          <p v-else class="comment-text">{{ report.class_teacher_comment || 'No comment yet.' }}</p>
        </div>
        <div class="comment-box comment-head">
          <p class="comment-title">Head Teacher's Comment</p>
          <template v-if="editableHeadTeacherComment">
            <textarea v-model="headTeacherCommentDraft" rows="2" class="screen-only comment-input"></textarea>
            <!-- on paper the comment as text: a typing box would be cut to its visible lines -->
            <p class="pdf-only comment-text">{{ headTeacherCommentDraft || 'No comment yet.' }}</p>
            <button type="button" class="screen-only comment-save" @click="$emit('save-head-teacher-comment', headTeacherCommentDraft)">Save</button>
          </template>
          <p v-else class="comment-text">{{ report.head_teacher_comment || 'No comment yet.' }}</p>
        </div>
      </div>

      <!-- The performance medal, by the term's performance level -->
      <div v-if="report.performance_level" class="pdf-keep medal-row print-color-exact">
        <ReportMedal :level="report.performance_level" :size="110" class="flex-shrink-0" />
        <div class="min-w-0">
          <p class="medal-kicker">Performance award &middot; {{ report.term?.name }} {{ report.term?.academic_year || '' }}</p>
          <p class="medal-title">{{ report.performance_level }}</p>
          <p class="medal-line">{{ medalLine }}</p>
        </div>
      </div>

      <!-- Footer -->
      <div class="flex flex-wrap items-center justify-between gap-2 mt-6 pt-3 border-t-2 border-dashed border-gray-300 dark:border-gray-600 text-[11px] text-gray-500 dark:text-gray-500">
        <span>{{ report.status === 'provisional' ? `As at ${asAt}` : `Generated ${formatDate(report.generated_at)}` }}</span>
        <span class="tusome-sign">Prepared on <b>Tusome<span class="tusome-dot">.</span></b> &middot; {{ report.platform?.tagline || 'Online learning platform' }}</span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import ReportMedal from './ReportMedal.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import { computed, ref, watch, onMounted } from 'vue'
import QRCode from 'qrcode'
import type { ReportCard } from '@/types/reportCard'
import { resolveAssetUrl } from '@/utils/url'
import { sentenceCase, progressBetween, progressTitle } from '@/utils/grades'
import type { ReportCardSubject } from '@/types/reportCard'

const props = defineProps<{
  report: ReportCard
  editableClassTeacherComment?: boolean
  editableHeadTeacherComment?: boolean
}>()

defineEmits<{
  'save-class-teacher-comment': [string]
  'save-head-teacher-comment': [string]
}>()

const rootEl = ref<HTMLElement | null>(null)
defineExpose({ rootEl })

// Encodes the app's own origin, not any per-report data, so it's generated once on mount rather
// than re-derived per report - scanning it just takes whoever printed/holds this report to the
// system online (matches wherever this build is actually being served from, dev or production).
const qrCodeDataUrl = ref<string | null>(null)

onMounted(async () => {
  try {
    qrCodeDataUrl.value = await QRCode.toDataURL(window.location.origin, {
      width: 160,
      margin: 1,
      errorCorrectionLevel: 'M',
      color: { dark: '#1e1b4b', light: '#ffffff' },
    })
  } catch (e) {
    qrCodeDataUrl.value = null
  }
})

// Progress, from the marks in the row's C columns: the latest one against the average of those before
// it this term. A subject with a single mark compares the term's average with the term before.
const rowProgress = (subject: ReportCardSubject): { dir: 'up' | 'down' | 'steady'; points: number; title: string } | null => {
  const pcts = (subject.constructs || [])
    .filter(c => Number(c.score_total) > 0 && c.score_obtained !== null && c.score_obtained !== undefined)
    .map(c => Math.round((Number(c.score_obtained) / Number(c.score_total)) * 1000) / 10)
  if (pcts.length >= 2) {
    const latest = pcts[pcts.length - 1]
    const earlier = pcts.slice(0, -1)
    const before = Math.round((earlier.reduce((a, b) => a + b, 0) / earlier.length) * 10) / 10
    const p = progressBetween(latest, before)!
    const cols = earlier.length === 1 ? 'C1' : `C1-C${earlier.length}`
    return { ...p, title: `Latest mark (C${pcts.length}) ${latest}% against ${before}% in ${cols}` }
  }
  const p = progressBetween(subject.avg_pct, subject.prev_avg_pct)
  return p ? { ...p, title: progressTitle(subject.avg_pct, subject.prev_avg_pct, props.report.previous_term) || '' } : null
}
const maxConstructs = computed(() => {
  const max = Math.max(0, ...props.report.subjects.map(s => s.constructs.length))
  return Math.max(max, 1)
})

// Each construct column's total in its heading ("C1/20") so its cells show just the score. The
// total most subjects share in that column; a cell out of a different total keeps its own "/25".
const columnTotals = computed(() => Array.from({ length: maxConstructs.value }, (_, i) => {
  const count = new Map<number, number>()
  for (const s of props.report.subjects) {
    const c = s.assessed === false ? undefined : s.constructs[i]
    if (c && Number(c.score_total) > 0) count.set(Number(c.score_total), (count.get(Number(c.score_total)) ?? 0) + 1)
  }
  let best: number | null = null
  let most = 0
  for (const [total, n] of count) if (n > most) { best = total; most = n }
  return best
}))
const columnTotal = (i: number) => columnTotals.value[i] ?? null
// The remark: the level a grade stands for (ReportCardGradingService's bands)
const GRADE_LEVEL: Record<string, string> = { A: 'Exceptional', B: 'Outstanding', C: 'Satisfactory', D: 'Basic', E: 'Elementary' }

// A column every mark of which is from a paper exam (done physically, not on Tusome) says so in its
// heading; where only some are, those cells say it themselves
const columnPhysical = (i: number): 'all' | 'some' | 'none' => {
  const kinds = props.report.subjects.filter(s => s.assessed !== false && s.constructs[i]).map(s => s.constructs[i].source_type === 'physical')
  if (!kinds.length || !kinds.some(Boolean)) return 'none'
  return kinds.every(Boolean) ? 'all' : 'some'
}
const fmt = (v: number | string) => String(+Number(v).toFixed(1))

// Mirrors ReportCardGradingService::GRADE_BANDS exactly - the A-Level (5) table is the reference
// bands as-is; the O-Level (3) table is that same service's proportional 3/5 scaling of them.
const RESULT_KEYS: Record<number, { range: string; level: string; grade: string; points: number }[]> = {
  5: [
    { range: '4.6-5.0', level: 'Exceptional', grade: 'A', points: 5 },
    { range: '3.7-4.5', level: 'Outstanding', grade: 'B', points: 4 },
    { range: '2.8-3.6', level: 'Satisfactory', grade: 'C', points: 3 },
    { range: '1.9-2.7', level: 'Basic', grade: 'D', points: 2 },
    { range: '1.0-1.8', level: 'Elementary', grade: 'E', points: 1 },
  ],
  3: [
    { range: '2.8-3.0', level: 'Exceptional', grade: 'A', points: 3 },
    { range: '2.2-2.7', level: 'Outstanding', grade: 'B', points: 2 },
    { range: '1.7-2.1', level: 'Satisfactory', grade: 'C', points: 2 },
    { range: '1.1-1.6', level: 'Basic', grade: 'D', points: 1 },
    { range: '0.0-1.0', level: 'Elementary', grade: 'E', points: 1 },
  ],
}

const resultKey = computed(() => RESULT_KEYS[props.report.max_weight] || RESULT_KEYS[5])


// the line beside the medal, by performance level
const MEDAL_LINES: Record<string, string> = {
  exceptional: 'Gold medal. An exceptional term: top of the scale in the work assessed. Keep shining!',
  outstanding: 'Silver medal. Outstanding work this term. A little more takes you to gold.',
  satisfactory: 'Bronze medal. Satisfactory work this term, a good base to build on.',
  basic: 'Blue medal. Basic level this term. Steady practice will lift you higher.',
  elementary: 'Green medal. Elementary level this term. Every step forward counts, keep growing.',
}
const medalLine = computed(() => MEDAL_LINES[String(props.report.performance_level || '').trim().toLowerCase()] || 'Awarded for the performance level this term.')

const formatDate = (dateString: string | null) => (dateString ? new Date(dateString.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '-')
const logoFailed = ref(false)
// subjects with marks but missed work: not graded, and left out of the overall result
const notGraded = computed(() => props.report.subjects.filter(s => s.graded === false && (s.missed?.length ?? 0) > 0).length)
const assessedCount = computed(() => props.report.subjects.filter(s => s.assessed !== false || (s.missed?.length ?? 0) > 0).length)
const photoFailed = ref(false)
const sexLabel = computed(() => ({ male: 'Male', female: 'Female' } as Record<string, string>)[String(props.report.student.gender || '').toLowerCase()] || '-')

// the running line on every PDF page
const pdfTitle = computed(() => `${props.report.student.first_name} ${props.report.student.last_name} · ${props.report.term.name}${props.report.term.academic_year ? ` ${props.report.term.academic_year}` : ''} · ${props.report.school?.school_name || ''}`)
const asAt = new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })

const schoolInitials = computed(() => (props.report.school?.school_name || 'School')
  .split(/\s+/).filter(w => /^[A-Za-z]/.test(w) && !/^(of|the|and)$/i.test(w)).slice(0, 2).map(w => w[0].toUpperCase()).join(''))

// Subject by subject on Tusome, in the same order as the grades table; every subject keeps its row
const activityRows = computed(() => {
  const by = new Map((props.report.activity?.subjects ?? []).map(a => [a.subject_id, a]))
  const blank = { set: 0, handed_in: 0, on_time: 0, returned: 0, average: null as number | null, topics_read: 0, topics_finished: 0, reading_minutes: 0, live_attended: 0, passed: 0, failed: 0, loa: null as number | null, aoi: null as number | null, eoc: null as number | null, notes_topics: 0, notes_percent: null as number | null, books_read: 0, labs_ict: 0, labs_science: 0, books_available: 0, live_held: 0, books_percent: null as number | null, set_loa: 0, set_aoi: 0, set_eoc: 0, done_loa: 0, done_aoi: 0, done_eoc: 0 }
  return props.report.subjects.map(s => ({ ...blank, ...by.get(s.subject_id), subject_id: s.subject_id, name: s.subject_name }))
})

// Average by type: a column (LOA / AOI / EOC) only where teachers set that kind of assessment for
// the class this term; in it, the average, or "Missed" (set and due, not done), "Awaiting marking"
// (done, not marked yet), or "Not set" (none of that kind in this subject)
type TypeKey = 'loa' | 'aoi' | 'eoc'
const typeSet = (r: Record<string, unknown>, k: TypeKey) => Number(r[`set_${k}`] ?? 0)
const typeColumns = computed<TypeKey[]>(() => (['loa', 'aoi', 'eoc'] as const).filter(k =>
  activityRows.value.some(r => typeSet(r, k) > 0 || r[k] !== null)))
const typeCell = (r: Record<string, unknown> & { loa: number | null; aoi: number | null; eoc: number | null }, k: TypeKey): { text: string; cls: string } => {
  const avg = r[k]
  if (avg !== null) return { text: `${avg}%`, cls: scoreClass(avg) }
  const set = typeSet(r, k)
  if (!set) return { text: 'Not set', cls: 'text-[11px] text-gray-400' }
  if (Number(r[`done_${k}`] ?? 0) < set) return { text: 'Missed', cls: 'text-[11px] font-semibold text-rose-700 dark:text-rose-300' }
  return { text: 'Awaiting marking', cls: 'text-[11px] text-gray-500 dark:text-gray-400' }
}

// The On Tusome table: ICT labs belong to ICT, science labs to Physics, Chemistry and Biology
const isIctSubject = (name: string) => /^(ict|computer)/i.test(name.trim())
const isScienceSubject = (name: string) => /^(phy|chem|bio)/i.test(name.trim())
/** a subject's labs attempted: ICT labs on ICT, Virtual Lab experiments on PHY / CHEM / BIO, else none */
const labsFor = (r: { name: string; labs_ict?: number; labs_science?: number }): number | null =>
  isIctSubject(r.name) ? (r.labs_ict ?? 0) : isScienceSubject(r.name) ? (r.labs_science ?? 0) : null
// only subjects with something on Tusome from their teachers (eNotes, library books, live
// classes), or in which the learner did something there
const onTusomeRows = computed(() => activityRows.value.filter(r =>
  r.notes_topics || r.books_available || r.live_held || r.books_read || r.live_attended ||
  (isIctSubject(r.name) && r.labs_ict) || (isScienceSubject(r.name) && r.labs_science)))

// the Type column of the topics table, spelled out on hover
const CATEGORY_NAME: Record<string, string> = { LOA: 'Learning Outcome Assessment', AOI: 'Activity of Integration', EOC: 'End of Cycle' }

// a subject's name once, spanning its topics' rows
const topicRowSpan = (idx: number): number => {
  const rows = props.report.topic_descriptors ?? []
  if (idx > 0 && rows[idx - 1].subject_id === rows[idx].subject_id) return 0
  let span = 1
  while (idx + span < rows.length && rows[idx + span].subject_id === rows[idx].subject_id) span++
  return span
}

const subjectName = (id: number) => props.report.subjects.find(s => s.subject_id === id)?.subject_name || 'Subject'
const scoreClass = (v: number | null) => (v === null ? 'text-gray-400' : v >= 75 ? 'font-semibold text-gray-900 dark:text-white' : 'text-gray-700 dark:text-gray-300')

// The figures a parent asks first: sign-ins, work done, achieved and not yet, notes read
const glance = computed(() => {
  const a = props.report.activity
  if (!a) return []
  const t = a.totals
  const out: { label: string; value: string | number; note?: string; bar?: number; tone?: string }[] = [
    { label: 'Sign-ins', value: props.report.login_count, note: `on ${a.days_active} day${a.days_active === 1 ? '' : 's'}` },
    { label: 'Work done', value: t.set ? `${t.handed_in}/${t.set}` : '0', note: t.handed_in ? `${Math.round((t.on_time / t.handed_in) * 100)}% on time` : 'none handed in yet' },
    { label: 'Achieved', value: t.passed, note: `${a.pass_from}% or more`, tone: t.passed ? 'tone-good' : '' },
    { label: 'Not yet achieved', value: t.failed, note: `below ${a.pass_from}%` },
    { label: 'Notes read', value: a.notes_percent !== null ? `${a.notes_percent}%` : '-', note: t.notes_topics ? `of ${t.notes_topics} topic${t.notes_topics === 1 ? '' : 's'}` : 'no notes yet', bar: a.notes_percent ?? 0 },
    { label: 'Live classes', value: t.live_attended, note: 'joined' },
    { label: 'Revision', value: a.revision_days, note: 'days' }
  ]
  return out
})

const hasMarks = computed(() => (props.report.activity?.totals.returned ?? 0) > 0)
type Point = { subject: string; kind: string; pct: number; key: string; need: string; todo: string; gain: string; onTrack?: boolean }

// The learner's first name, as the report speaks to them: "Nakato"
const learnerFirst = computed(() => {
  const n = String(props.report.student.first_name || '').trim()
  return n ? n.charAt(0).toUpperCase() + n.slice(1).toLowerCase() : 'The learner'
})
/** an outcome as a parent reads it: "understand the meaning of physics" stays a "to ..." phrase */
const asPhrase = (t: string) => t.trim().replace(/[.;\s]+$/, '').replace(/^(the learner|learners?|students?)\s+(should\s+|will\s+)?(be able to\s+)?/i, '').replace(/^./, c => c.toLowerCase())
/** how hard the advice pushes: very low, low, just under the expected level */
const band = (pct: number) => (pct < 35 ? 'low' : pct < 45 ? 'mid' : 'near')

// Weakest first, each written as advice a parent can act on: missed work, learning outcomes not
// yet achieved, AOI tasks below the expected level, and subjects whose LOA / AOI / EOC average is below it
const weakPoints = computed<Point[]>(() => {
  const a = props.report.activity
  if (!a) return []
  const pass = a.pass_from
  const missed: Point[] = (a.record ?? []).filter(r => r.percentage === null).map(r => {
    const subject = subjectName(r.subject_id)
    return {
      subject, kind: 'Missed', pct: -1, key: `m|${r.title}`,
      need: `You missed "${r.title}".`,
      todo: `Ask your ${subject} teacher how to make it up, and do every assessment on time from now on.`,
      gain: `${subject} gets a grade on your report, and the work counts towards your marks.`,
    }
  })
  // 49% and below needs attention; 50% and up is on track, just not yet at the top, so it is cheered on
  const outcome = (pct: number, lo: string): Pick<Point, 'need' | 'todo' | 'gain' | 'onTrack'> => pct >= pass
    ? {
        onTrack: true,
        need: `You are on track to ${lo}. Good progress!`,
        todo: 'Keep going: revise this topic now and then, and try harder questions on it.',
        gain: `You will master how to ${lo}, and your ${pct}% can climb to ${pct < 75 ? 75 : 90}% or more.`,
      }
    : {
        onTrack: false,
        need: band(pct) === 'near' ? `You are close to being able to ${lo}.` : `You are not yet able to ${lo}.`,
        todo: ({
          low: 'Revise the notes on this topic, ask your teacher to explain it again, and practise until it is clear.',
          mid: 'Revise the notes, read more about this topic, then try the practice questions again.',
          near: 'A little more practice: re-read the notes on this topic and redo the exercises.',
        })[band(pct)],
        gain: `You will be able to ${lo}, and your ${pct}% can rise to ${pass}% or more.`,
      }
  const averages: Record<'loa' | 'aoi' | 'eoc', (pct: number, subject: string) => Pick<Point, 'need' | 'todo' | 'gain'>> = {
    loa: (pct, subject) => ({
      need: `Your class exercises in ${subject} average ${pct}%, below the expected ${pass}%.`,
      todo: pct < 45 ? 'Revise your notes after every lesson, and ask about anything you did not understand before the next lesson.' : 'Revise your notes after each lesson and redo the exercises you got wrong.',
      gain: `You understand each lesson before the next one, and your class exercises reach ${pass}% or more.`,
    }),
    aoi: (pct, subject) => ({
      need: `Your activities of integration in ${subject} average ${pct}%, below the expected ${pass}%.`,
      todo: 'Practise using what you learn in class to solve real-life tasks. Discuss them with classmates and your teacher.',
      gain: 'You can use what you learn to solve real problems, and your AOI average goes up.',
    }),
    eoc: (pct, subject) => ({
      need: `Your end-of-topic tests in ${subject} average ${pct}%, below the expected ${pass}%.`,
      todo: pct < 45 ? 'Revise each topic fully before its test and practise past questions.' : 'Revise each topic regularly and practise past questions.',
      gain: `Better test scores and a higher grade in ${subject}.`,
    }),
  }
  const pts: Point[] = [
    ...a.outcomes.filter(o => !o.achieved).map(o => ({ subject: subjectName(o.subject_id), kind: 'LO', pct: o.percentage, key: `lo|${o.outcome.trim().toLowerCase()}`, ...outcome(o.percentage, asPhrase(o.outcome)) })),
    ...a.aoi_tasks.filter(x => x.percentage < pass).map(x => ({
      subject: subjectName(x.subject_id), kind: 'AOI', pct: x.percentage, key: `aoi|${x.title}`,
      need: `Your score in the task "${x.title}" is low.`,
      todo: 'Practise applying what you learn to real-life situations, and ask your teacher to go over this task with you.',
      gain: `You handle tasks like this with confidence, and your score can rise to ${pass}% or more.`,
    })),
    // a subject's AOI average adds nothing where one of its AOI tasks is already listed
    ...a.subjects.flatMap(sub => (['loa', 'aoi', 'eoc'] as const).filter(k => sub[k] !== null && (sub[k] as number) < pass
      && !(k === 'aoi' && a.aoi_tasks.some(x => x.subject_id === sub.subject_id && x.percentage < pass)))
      .map(k => ({ subject: subjectName(sub.subject_id), kind: k.toUpperCase(), pct: sub[k] as number, key: `avg|${k}`, ...averages[k](sub[k] as number, subjectName(sub.subject_id)) })))
  ]
  // weakest first, and each point once (the curriculum can hold the same outcome twice)
  const seen = new Set<string>()
  const once = pts.sort((x, y) => Number(!!x.onTrack) - Number(!!y.onTrack) || x.pct - y.pct).filter(p => {
    const key = `${p.subject}|${p.key}`
    if (seen.has(key)) return false
    seen.add(key)
    return true
  })
  return [...missed, ...once].slice(0, 7)
})

const classTeacherCommentDraft = ref(props.report.class_teacher_comment || '')
const headTeacherCommentDraft = ref(props.report.head_teacher_comment || '')

watch(() => props.report, (r) => {
  classTeacherCommentDraft.value = r.class_teacher_comment || ''
  headTeacherCommentDraft.value = r.head_teacher_comment || ''
})
</script>

<style scoped>
/*
 * html2canvas can't reliably read @font-face rules from the cross-origin Google Fonts
 * stylesheet used app-wide (Inter/Poppins), so it silently substitutes a fallback font whose
 * metrics don't match the ones Tailwind's classes were tuned for - this clips glyph tops/bottoms
 * in the exported PDF. Pin the report card to a font stack that's always synchronously
 * available, on screen and in the capture alike, so what's exported matches what's shown.
 */
.report-card {
  font-family: Arial, Helvetica, sans-serif;
}

.print-color-exact {
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}

/* Pure navy, not a gray/black gradient - kept as one flat color in both light and dark mode. */
.totals-bar {
  background-color: #1b3fa0;
}

.rc-head {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 16px;
}
.rc-head-side {
  display: flex;
  align-items: center;
  justify-content: center;
}
.rc-head-mid {
  min-width: 0;
  text-align: center;
}
.rc-photo {
  display: block;
  width: 84px;
  height: 100px;
  border-radius: 10px;
}
.rc-photo-blank {
  position: relative;
  overflow: hidden;
  background-color: #eef2fc;
  border: 2px solid #bbcbf1;
}
.rc-photo-blank svg {
  display: block;
}
@media (max-width: 480px) {
  .rc-head { grid-template-columns: 1fr 1fr; }
  .rc-head-mid { grid-column: 1 / -1; grid-row: 2; }
  .rc-photo { width: 64px; height: 76px; }
}

/* Tables: each section's label is a heading band joined to its table's frame; every cell ruled
   in a light blue-grey, every other row shaded (matches the disciplinary report) */
.rc-title {
  display: flex;
  align-items: center;
  gap: 14px;
}
.rc-title-rule {
  flex: 1;
  height: 0;
  border-top: 2px solid #d9a520;
}
.rc-title-text {
  margin: 0;
  font-size: 17px;
  line-height: 1.4;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #14307d;
  white-space: nowrap;
}
.dark .rc-title-text { color: #dce4f8; }
@media (max-width: 480px) {
  .rc-title-text { font-size: 13px; letter-spacing: 0.08em; }
}

.rc-na { background: repeating-linear-gradient(135deg, transparent 0 6px, rgba(148, 163, 184, .12) 6px 7px); }
.rc-band {
  text-align: center;
  margin-top: 1.5rem;
  padding: 7px 12px;
  background: #eef2fc;
  color: #14307d;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  border: 1px solid #c9d5f2;
  border-bottom: 2px solid #d9a520;
  border-radius: 10px 10px 0 0;
}
.dark .rc-band { background: rgb(27 63 160 / 0.25); color: #dce4f8; border-color: #374151; }
.rc-frame {
  border: 1px solid #c9d5f2;
  border-top: 0;
  border-radius: 0 0 10px 10px;
  overflow: hidden;
}
.dark .rc-frame { border-color: #374151; }
.rc-cell { border: 1px solid #d5ddef; }
.dark .rc-cell { border-color: #374151; }
.rc-frame tbody tr:nth-child(even) > td { background-color: #f6f8fd; }
.dark .rc-frame tbody tr:nth-child(even) > td { background-color: rgb(17 24 39 / 0.35); }
/* on paper (captured at A4 width) a table must fit the page: its wide text column gives way
   instead of pushing the last column (Tr) off the edge */
.is-capturing-pdf .rc-frame th,
.is-capturing-pdf .rc-frame td {
  min-width: 0 !important;
}
.rc-frame thead th { padding-top: 9px; padding-bottom: 9px; letter-spacing: 0.02em; }
.rc-frame tbody td { padding-top: 8px; padding-bottom: 8px; }

.school-mark {
  display: inline-block;
  width: 80px;
  height: 80px;
  line-height: 80px;
  text-align: center;
  border-radius: 12px;
  font-size: 28px;
  letter-spacing: 1px;
}

.tusome-sign b {
  font-family: Georgia, 'Times New Roman', serif;
  color: #1b3fa0;
  font-size: 12px;
}
/* the learning record at a glance: one strip of equal cells in a single frame */
.glance {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  border: 1px solid #c9d5f2;
  border-radius: 10px;
  overflow: hidden;
  background: #f8faff;
}
.dark .glance {
  border-color: #374151;
  background: rgb(17 24 39 / 0.4);
}
.glance-cell {
  display: block;
  padding: 7px 6px 6px;
  text-align: center;
  border-left: 1px solid #d5ddef;
}
.glance-cell:first-child {
  border-left: 0;
}
.dark .glance-cell {
  border-color: #374151;
}
.glance-num {
  display: block;
  font-size: 15px;
  font-weight: 700;
  line-height: 1.4;
  color: #14307d;
  font-variant-numeric: tabular-nums;
}
.dark .glance-num {
  color: #fff;
}
.glance-label {
  display: block;
  font-size: 9px;
  font-weight: 700;
  line-height: 1.5;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #4b5563;
  white-space: nowrap;
}
.dark .glance-label {
  color: #9ca3af;
}
.glance-note {
  display: block;
  font-size: 9px;
  line-height: 1.5;
  color: #6b7280;
}
@media (max-width: 640px) {
  .glance { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .glance-cell:nth-child(5) { border-left: 0; }
  .glance-cell:nth-child(n + 5) { border-top: 1px solid #d5ddef; }
}
.glance-bar,
.meter {
  display: block;
  height: 4px;
  margin: 3px 8px 0;
  border-radius: 999px;
  background: #e5e7eb;
  overflow: hidden;
}
.meter {
  margin: 0;
}
.glance-bar i,
.meter i {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: #1b3fa0;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.tone-bad .glance-num {
  color: #be123c;
}
.focus-box {
  border: 2px solid;
  border-radius: 12px;
  padding: 10px 12px;
}
.focus-weak {
  border-color: #f5c2c9;
  background: #fff7f8;
}
.focus-strong {
  border-color: #c7d2fe;
  background: #f5f7ff;
}
.dark .focus-weak {
  border-color: rgb(190 18 60 / 0.4);
  background: rgb(190 18 60 / 0.08);
}
.dark .focus-strong {
  border-color: rgb(99 102 241 / 0.4);
  background: rgb(99 102 241 / 0.08);
}
.focus-title {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  margin-bottom: 6px;
}
.focus-weak .focus-title {
  color: #9f1239;
}
.focus-strong .focus-title {
  color: #1b3fa0;
}
.dark .focus-weak .focus-title {
  color: #fda4af;
}
.dark .focus-strong .focus-title {
  color: #c7d2fe;
}
.focus-list li {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  font-size: 12px;
  line-height: 1.4;
  padding: 3px 0;
  color: #374151;
}
.dark .focus-list li {
  color: #d1d5db;
}
.focus-pct {
  flex-shrink: 0;
  width: 38px;
  text-align: right;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
.focus-weak .focus-pct {
  color: #be123c;
}
.focus-strong .focus-pct {
  color: #1b3fa0;
}
.dark .focus-strong .focus-pct {
  color: #c7d2fe;
}
.focus-missed {
  width: auto;
  min-width: 38px;
  font-size: 10px;
  text-transform: uppercase;
}
.focus-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 11.5px;
  line-height: 1.4;
  color: #374151;
  background: #ffffff;
}
.focus-table th {
  background: #fde2e6;
  color: #9f1239;
  text-align: left;
  font-weight: 700;
  font-size: 10.5px;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  padding: 5px 8px;
  border: 1px solid #f5c2c9;
}
.focus-table td {
  padding: 5px 8px;
  border: 1px solid #f5c2c9;
  vertical-align: top;
}
.focus-table .focus-pct {
  width: auto;
  text-align: center;
}
.focus-table .focus-ok {
  color: #047857;
}
.focus-chip {
  display: block;
  margin-top: 3px;
  padding: 1px 6px;
  border-radius: 9999px;
  font-size: 9.5px;
  font-weight: 700;
  white-space: nowrap;
}
.focus-chip-weak {
  background: #ffe4e6;
  color: #9f1239;
}
.focus-chip-ok {
  background: #d1fae5;
  color: #065f46;
}
.dark .focus-chip-weak {
  background: rgb(190 18 60 / 0.25);
  color: #fda4af;
}
.dark .focus-chip-ok {
  background: rgb(16 185 129 / 0.2);
  color: #6ee7b7;
}
.dark .focus-table .focus-ok {
  color: #6ee7b7;
}
.focus-gain {
  color: #065f46;
}
.dark .focus-table {
  color: #d1d5db;
  background: transparent;
}
.dark .focus-table th {
  background: rgb(190 18 60 / 0.2);
  color: #fda4af;
  border-color: rgb(190 18 60 / 0.4);
}
.dark .focus-table td {
  border-color: rgb(190 18 60 / 0.4);
}
.dark .focus-gain {
  color: #6ee7b7;
}
.focus-intro {
  font-size: 11px;
  color: #6b7280;
  margin: -2px 0 4px;
}
@media screen {
  .dark .glance-note, .dark .focus-intro, .dark .focus-kind { color: #a3aec4; }
  .dark .focus-missed { color: #fda4af; }
}
.focus-kind {
  color: #6b7280;
}
.focus-empty {
  font-size: 12px;
  font-style: italic;
  color: #6b7280;
}

.tusome-dot {
  color: #d9a520;
}
.dark .tusome-sign b {
  color: #c7d2fe;
}

/* the learner and the box beside them: one compact row, the same height */
.info-row {
  display: flex;
  gap: 10px;
  align-items: stretch;
}
.info-card {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 12px;
}
.info-side {
  flex: 0 0 210px;
  display: flex;
  flex-direction: column;
}
.info-side table { flex: 1; margin-bottom: 4px; }
/* roomy line heights: the PDF capture (html2canvas) clips glyphs set tight */
.info-side-head { padding-top: 4px; padding-bottom: 4px; line-height: 1.6; }
.info-side td { line-height: 1.6; }
.info-name {
  /* the learner's name: bold, in the serif of the school's name above it */
  font-family: Georgia, 'Times New Roman', serif;
  font-weight: 700;
  font-size: 17px;
  letter-spacing: 0.04em;
  line-height: 1.5;
  padding-bottom: 1px;
  overflow-wrap: anywhere;
}
@media (max-width: 480px) {
  .info-name { font-size: 15px; }
}
.info-fields p { line-height: 1.5; }
.info-fields {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 18px;
}
.qr-sm {
  width: 44px !important;
  height: 44px !important;
  padding: 3px !important;
}
@media (max-width: 560px) {
  .info-row { flex-direction: column; }
  .info-side { flex-basis: auto; }
}

.qr-frame {
  width: 56px;
  height: 56px;
  padding: 4px;
  background-color: #ffffff;
  border: 2px solid #4338ca;
  border-radius: 8px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
}

/*
 * html2canvas doesn't reliably resolve flexbox vertical centering (items-center/justify-center)
 * on these small badges - the captured PDF shows the letter/initials sitting off-center, poking
 * past the circle's edge instead of sitting in the middle. Line-height-based centering (no flex
 * involved at all) renders identically on screen and is what html2canvas actually gets right.
 */
/* the two comments: small cards with a coloured edge */
.comment-box {
  position: relative;
  padding: 8px 12px 9px 14px;
  border: 1px solid #d5ddef;
  border-left: 4px solid #3a5fc4;
  border-radius: 8px;
  background: #f8faff;
}
.comment-head { border-left-color: #d9a520; background: #fffdf6; }
.dark .comment-box { border-color: #374151; border-left-color: #6d8be0; background: rgb(17 24 39 / 0.4); }
.dark .comment-head { border-left-color: #d9a520; }
.comment-title {
  font-size: 9.5px;
  font-weight: 700;
  line-height: 1.6;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #14307d;
  margin-bottom: 2px;
}
.comment-head .comment-title { color: #8a5a00; }
.dark .comment-title { color: #c7d2fe; }
.dark .comment-head .comment-title { color: #fcd34d; }
.comment-text {
  font-size: 12px;
  line-height: 1.55;
  color: #374151;
}
.dark .comment-text { color: #d1d5db; }
.comment-input {
  display: block;
  width: 100%;
  font-size: 12px;
  line-height: 1.5;
  padding: 4px 8px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  background: #fff;
  resize: vertical;
}
.dark .comment-input { background: #374151; border-color: #4b5563; color: #fff; }
.comment-save {
  margin-top: 4px;
  font-size: 11px;
  font-weight: 600;
  color: #3a5fc4;
}
.comment-save:hover { text-decoration: underline; }

/* the comment boxes: typing on screen, plain text in the PDF and on paper */
.pdf-only { display: none; }
.is-capturing-pdf .pdf-only { display: block; }
.is-capturing-pdf .screen-only { display: none !important; }
@media print {
  .pdf-only { display: block; }
  .screen-only { display: none !important; }
}

/* html2canvas draws the badge's letter low in its circle: nudged only while a PDF is made
   (captureElement toggles .is-capturing-pdf), as in the LOA / AOI / EOC report */
.is-capturing-pdf .grade-badge {
  line-height: 17px;
}

/* a small note under a column heading or a mark: "(Physical)" */
.col-note {
  display: block;
  font-size: 9px;
  font-weight: 400;
  line-height: 1.2;
  letter-spacing: 0;
}

.grade-badge,
.initials-badge {
  display: inline-block;
  width: 24px;
  height: 24px;
  line-height: 24px;
  text-align: center;
  border-radius: 9999px;
}

.student-photo-fallback {
  display: inline-block;
  line-height: 64px;
  text-align: center;
}

.medal-row {
  margin-top: 18px;
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 12px 16px;
  border-radius: 14px;
  border: 1.5px solid #e5d3a1;
  background: #fffdf5;
}
.dark .medal-row {
  border-color: rgb(180 140 40 / 0.45);
  background: rgb(180 140 40 / 0.08);
}
.medal-kicker {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #92400e;
}
.dark .medal-kicker {
  color: #fcd34d;
}
.medal-title {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 20px;
  font-weight: 800;
  color: #1e293b;
  line-height: 1.2;
}
.dark .medal-title {
  color: #ffffff;
}
.medal-line {
  margin-top: 2px;
  font-size: 12px;
  color: #475569;
}
.dark .medal-line {
  color: #cbd5e1;
}
.award-pill {
  display: inline-block;
  line-height: 1.6;
  vertical-align: middle;
  white-space: nowrap;
}

.award-pill > span {
  display: inline;
  vertical-align: middle;
}

.award-pill > span + span {
  margin-left: 4px;
}

@media print {
  .report-card {
    box-shadow: none !important;
    border: none !important;
  }
}
</style>
