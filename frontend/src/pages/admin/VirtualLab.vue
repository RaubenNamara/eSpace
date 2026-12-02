<template>
  <div class="min-h-full">
    <!-- Header -->
    <div class="flex flex-wrap items-start gap-x-3 gap-y-2 mb-4 sm:mb-5">
      <div class="hidden sm:flex w-10 h-10 rounded-xl bg-indigo-600 items-center justify-center flex-shrink-0 shadow-sm">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v6.5L4.5 18A2 2 0 006.3 21h11.4a2 2 0 001.8-3L15 9.5V3M8 3h8M7 15h10" /></svg>
      </div>
      <div class="min-w-[11rem] flex-1">
        <h1 class="font-heading text-xl sm:text-2xl font-bold text-gray-900 dark:text-white leading-tight">Virtual Lab</h1>
        <p v-if="isHod" class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">The Virtual Lab experiments of {{ hodDepartment?.name || 'your department' }}: publish them to its classes and see where each one is published.</p>
        <p v-else class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">Share library experiments with departments, oversee every teacher's experiments, and manage the 3D apparatus catalogue.</p>
      </div>
    </div>

    <!-- Tabs -->
    <div class="inline-flex flex-wrap gap-1 mb-5 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-1 shadow-sm">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        @click="activeTab = tab.key"
        class="inline-flex items-center gap-1.5 px-3.5 sm:px-4 py-2 text-sm font-semibold rounded-lg transition-colors"
        :class="activeTab === tab.key ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
      >
        <AppIcon :name="tab.icon" class="w-4 h-4" />
        {{ tab.label }}
        <span v-if="tab.count !== null" class="px-1.5 py-0.5 rounded-md text-[10px] font-bold" :class="activeTab === tab.key ? 'bg-white/20' : 'bg-gray-100 dark:bg-gray-700'">{{ tab.count }}</span>
      </button>
    </div>

    <!-- ===================== OVERVIEW ===================== -->
    <div v-if="activeTab === 'overview'">
      <div v-if="!analytics" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
        <div v-for="i in 4" :key="i" class="h-24 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      </div>
      <template v-else>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
          <button
            v-for="card in statCards"
            :key="card.label"
            type="button"
            @click="goToExperiments()"
            class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-4 flex items-center gap-3 text-left hover:shadow-md hover:border-indigo-200 dark:hover:border-indigo-800 transition-all"
          >
            <span class="w-10 h-10 rounded-xl flex items-center justify-center text-white flex-shrink-0" :class="card.color"><AppIcon :name="card.icon" class="w-5 h-5" /></span>
            <div class="min-w-0">
              <p class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white leading-tight">{{ card.value }}</p>
              <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ card.label }}</p>
            </div>
          </button>
        </div>

        <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">By subject</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
          <button
            v-for="c in analytics.by_category"
            :key="c.category"
            type="button"
            @click="goToExperiments(c.category)"
            class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-4 text-left hover:shadow-md hover:border-indigo-200 dark:hover:border-indigo-800 transition-all"
          >
            <div class="flex items-center gap-2.5 mb-3">
              <span class="w-9 h-9 rounded-xl flex items-center justify-center text-white" :class="CATEGORY_COLORS[c.category]"><AppIcon :name="CATEGORY_ICONS[c.category]" class="w-5 h-5" /></span>
              <p class="font-bold text-gray-900 dark:text-white">{{ CATEGORY_LABELS[c.category] }}</p>
            </div>
            <div class="grid grid-cols-2 gap-2 mb-3">
              <div><p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ c.experiment_count }}</p><p class="text-[11px] text-gray-500 dark:text-gray-400">experiments</p></div>
              <div><p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ c.attempt_count }}</p><p class="text-[11px] text-gray-500 dark:text-gray-400">attempts</p></div>
            </div>
            <div class="flex items-center justify-between text-[11px] text-gray-500 dark:text-gray-400 mb-1">
              <span>Average score</span><span class="font-semibold text-gray-700 dark:text-gray-200">{{ c.average_percentage !== null ? c.average_percentage + '%' : 'No marks yet' }}</span>
            </div>
            <div class="h-1.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
              <div class="h-full rounded-full" :class="CATEGORY_COLORS[c.category]" :style="{ width: (c.average_percentage ?? 0) + '%' }"></div>
            </div>
          </button>
        </div>
      </template>
    </div>

    <!-- ===================== EXPERIMENTS ===================== -->
    <div v-else-if="activeTab === 'experiments'">
      <div class="flex flex-wrap items-center gap-2 mb-4">
        <div class="relative flex-1 min-w-[12rem]">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          <input v-model="search" type="text" placeholder="Search by title or topic..." class="input-field w-full pl-9 text-sm">
        </div>
        <select v-model="expFilters.category" class="input-field text-sm w-auto">
          <option value="">All subjects</option>
          <option v-for="(label, key) in CATEGORY_LABELS" :key="key" :value="key">{{ label }}</option>
        </select>
        <div class="inline-flex gap-1 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-1">
          <button
            v-for="o in SOURCE_OPTIONS"
            :key="o.key"
            @click="sourceFilter = o.key"
            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap"
            :class="sourceFilter === o.key ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
          >{{ o.label }}</button>
        </div>
        <select v-if="!isHod" v-model="expFilters.status" class="input-field text-sm w-auto">
          <option value="">All statuses</option>
          <option value="draft">Draft</option>
          <option value="published">Published</option>
          <option value="disabled">Hidden</option>
        </select>
      </div>

      <div v-if="visibleExperiments.length && !isHod" class="flex items-center gap-2 mb-3">
        <label class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400 cursor-pointer select-none">
          <input type="checkbox" :checked="allSelected" @change="toggleAll" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500">
          Select all
        </label>
        <span class="ml-auto text-xs text-gray-400">{{ visibleExperiments.length }} {{ visibleExperiments.length === 1 ? 'experiment' : 'experiments' }}</span>
      </div>

      <BulkActionBar :count="selected.size" @clear="selected.clear()">
        <button v-if="selectedLibrary.length" @click="openShareMany" class="px-2.5 py-1 min-h-[32px] text-xs font-semibold rounded-lg bg-sky-600 text-white hover:bg-sky-700" :title="`Share ${selectedLibrary.length} library ${selectedLibrary.length === 1 ? 'experiment' : 'experiments'} with departments`">Share with departments</button>
        <button v-if="selectedLibrary.length" @click="openPublishMany" class="px-2.5 py-1 min-h-[32px] text-xs font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700" :title="`Publish ${selectedLibrary.length} library ${selectedLibrary.length === 1 ? 'experiment' : 'experiments'} to classes`">Publish to classes</button>
        <button @click="setStatusMany('disabled')" class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Hide from students</button>
        <button @click="deleteMany" class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">Delete</button>
      </BulkActionBar>

      <div v-if="loadingExperiments" class="space-y-3">
        <div v-for="i in 4" :key="i" class="h-24 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      </div>

      <div v-else-if="visibleExperiments.length === 0" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-12 text-center">
        <AppIcon name="beaker" class="w-10 h-10 mx-auto text-gray-300 dark:text-gray-600 mb-2" />
        <p class="text-sm text-gray-500 dark:text-gray-400">No experiments match these filters.</p>
      </div>

      <div v-else class="space-y-6">
        <div v-for="group in groupedExperiments" :key="group.subject">
          <h2 class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-3">
            {{ group.subject }}
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-gray-100 dark:bg-gray-700 normal-case">{{ group.experiments.length }}</span>
          </h2>
          <div class="space-y-3">
            <div
              v-for="e in group.experiments"
              :key="e.id"
              role="button"
              tabindex="0"
              @click="openExperiment(e)"
              @keydown.enter="openExperiment(e)"
              class="bg-white dark:bg-gray-800 rounded-2xl border shadow-sm p-4 transition-colors cursor-pointer hover:border-indigo-300 dark:hover:border-indigo-700 hover:shadow-md"
              :class="selected.has(e.id) ? 'border-indigo-300 dark:border-indigo-700 ring-1 ring-indigo-100 dark:ring-indigo-900/40' : 'border-gray-200 dark:border-gray-700'"
            >
              <div class="flex items-start gap-3">
                <input v-if="!isHod" type="checkbox" :checked="selected.has(e.id)" @click.stop @change="toggle(e.id)" class="mt-3 w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 flex-shrink-0" :aria-label="`Select ${e.title}`">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center text-white flex-shrink-0" :class="CATEGORY_COLORS[e.category]"><AppIcon :name="CATEGORY_ICONS[e.category]" class="w-5 h-5" /></span>

                <div class="min-w-0 flex-1">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <h3 class="font-semibold text-gray-900 dark:text-white leading-snug">{{ e.title }}</h3>
                    <span v-if="e.is_template" class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">Library</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase" :class="STATUS_BADGE[e.status]">{{ STATUS_LABEL[e.status] }}</span>
                  </div>
                  <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 truncate">
                    {{ [e.subject_name || CATEGORY_LABELS[e.category], e.topic].filter(Boolean).join(', ') }}
                    <span class="text-gray-300 dark:text-gray-600">&middot;</span> {{ e.creator_name || 'System' }}
                    <span class="text-gray-300 dark:text-gray-600">&middot;</span> {{ formatDate(e.created_at) }}
                  </p>
                  <div class="flex flex-wrap items-center gap-1.5 mt-2">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                      <AppIcon name="users" class="w-3 h-3" /> {{ e.assignment_count }} {{ e.assignment_count === 1 ? 'class' : 'classes' }}
                    </span>
                    <button
                      type="button"
                      @click.stop="openStudentWork(e)"
                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:text-indigo-300 dark:hover:bg-indigo-900/50"
                      title="See each student's answers, mark and the teacher's feedback"
                    >
                      <AppIcon name="clipboard" class="w-3 h-3" /> {{ e.attempt_count }} {{ e.attempt_count === 1 ? 'attempt' : 'attempts' }} &middot; Student work
                    </button>
                    <span v-if="e.copy_ids?.length" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300" title="Teachers' own copies of this experiment - their classes are listed on this card">
                      <AppIcon name="document" class="w-3 h-3" /> {{ e.copy_ids.length }} teacher {{ e.copy_ids.length === 1 ? 'copy' : 'copies' }}
                    </span>
                  </div>
                  <div v-if="e.is_template" class="flex flex-wrap items-center gap-1.5 mt-2">
                    <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">Departments:</span>
                    <span v-for="d in e.shared_departments || []" :key="d.id" class="inline-flex items-center gap-1 pl-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300" :class="isHod ? 'pr-2' : 'pr-0.5'">
                      {{ d.name }}
                      <button
                        v-if="!isHod"
                        @click.stop="withdrawFromDepartment(e, d.id, d.name)"
                        class="w-4 h-4 rounded-full flex items-center justify-center hover:bg-sky-200 dark:hover:bg-sky-800"
                        :aria-label="`Withdraw from the ${d.name} department`"
                        title="Withdraw from this department (its classes and its teachers' library)"
                      >&times;</button>
                    </span>
                    <span v-if="!(e.shared_departments || []).length" class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">Not shared - no teacher can use it yet</span>
                  </div>
                  <div v-if="(e.publications || []).length" class="mt-2 space-y-1">
                    <div v-for="g in publicationsByDepartment(e)" :key="g.name" class="flex flex-wrap items-center gap-1.5">
                      <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">Published in {{ g.name }}:</span>
                      <span
                        v-for="p in g.items"
                        :key="p.assignment_id"
                        class="inline-flex items-center gap-1 pl-2 py-0.5 rounded-full text-[11px] font-medium"
                        :class="[p.by_admin || p.by_hod ? 'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300', canWithdraw(p) ? 'pr-0.5' : 'pr-2']"
                        :title="`${p.class_label} - published by ${p.published_by}${p.term_name ? ', ' + p.term_name : ''}${p.due_date ? ', due ' + formatDate(p.due_date) : ''} - ${p.submitted_count} submitted`"
                      >
                        {{ p.class_label }}
                        <span class="opacity-70">&middot; {{ p.published_by }}</span>
                        <button
                          v-if="canWithdraw(p)"
                          @click.stop="withdraw(e, p)"
                          class="w-4 h-4 rounded-full flex items-center justify-center hover:bg-violet-200 dark:hover:bg-violet-800"
                          :aria-label="`Withdraw from ${p.class_label}`"
                          title="Withdraw from this class"
                        >&times;</button>
                      </span>
                      <button
                        v-if="!isHod && g.id"
                        @click.stop="withdrawFromDepartment(e, g.id, g.name)"
                        class="px-2 py-0.5 rounded-full text-[11px] font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20"
                        :title="`Withdraw from every class of ${g.name} and stop sharing it there`"
                      >Withdraw from department</button>
                    </div>
                  </div>
                  <p v-else class="mt-2 text-[11px] text-gray-400">Not published to any class yet.</p>
                </div>

                <div class="flex flex-col sm:flex-row items-end sm:items-center gap-1.5 flex-shrink-0" @click.stop>
                  <button
                    v-if="e.is_template && !isHod"
                    @click="openShare(e)"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-sky-600 text-white hover:bg-sky-700"
                    title="Choose which departments' teachers can use and publish this experiment"
                  >
                    <AppIcon name="users" class="w-3.5 h-3.5" /> Departments
                  </button>
                  <button
                    v-if="e.is_template"
                    @click="openPublish(e)"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700"
                    title="Publish straight to a class of a department, so its students can do it"
                  >
                    <AppIcon name="send" class="w-3.5 h-3.5" /> Publish to class
                  </button>
                  <template v-if="!isHod">
                  <button
                    v-if="e.status !== 'disabled'"
                    @click="setStatus(e, 'disabled')"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700"
                    title="Students can't open it until you restore it"
                  >Hide</button>
                  <button
                    v-else
                    @click="setStatus(e, 'published')"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-emerald-300 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-900/20"
                  >Restore</button>
                  <button
                    @click="deleteOne(e)"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/40"
                  >
                    <AppIcon name="trash" class="w-3.5 h-3.5" /> Delete
                  </button>
                  </template>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===================== WHERE PUBLISHED ===================== -->
    <div v-else-if="activeTab === 'published'">
      <div class="flex flex-wrap items-center gap-2 mb-4">
        <div class="relative flex-1 min-w-[12rem]">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          <input v-model="pubSearch" type="text" placeholder="Search an experiment or a class..." class="input-field w-full pl-9 text-sm">
        </div>
        <select v-if="!isHod" v-model.number="pubDept" class="input-field text-sm w-auto">
          <option :value="0">All departments</option>
          <option v-for="d in pubDeptOptions" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
        <select v-model.number="pubTerm" class="input-field text-sm w-auto">
          <option :value="0">All terms</option>
          <option v-for="t in pubTermOptions" :key="t.id" :value="t.id">{{ t.name }}</option>
        </select>
      </div>

      <div v-if="loadingAll && !allLoaded" class="space-y-3">
        <div v-for="i in 3" :key="i" class="h-32 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      </div>
      <div v-else-if="!placementGroups.length" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-12 text-center">
        <AppIcon name="map" class="w-10 h-10 mx-auto text-gray-300 dark:text-gray-600 mb-2" />
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ placementCount ? 'Nothing published matches these filters.' : 'No experiment is published to a class yet.' }}</p>
        <p class="text-xs text-gray-400 mt-1">Use "Publish to class" on a library experiment in the Experiments tab.</p>
      </div>

      <div v-else class="space-y-5">
        <section v-for="d in placementGroups" :key="d.key" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
          <header class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-gray-100 dark:border-gray-700">
            <span class="w-9 h-9 rounded-xl bg-violet-600 text-white flex items-center justify-center flex-shrink-0"><AppIcon name="users" class="w-4 h-4" /></span>
            <div class="min-w-0 flex-1">
              <h2 class="font-bold text-gray-900 dark:text-white leading-tight">{{ d.name }}</h2>
              <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ d.classCount }} {{ d.classCount === 1 ? 'class' : 'classes' }} &middot; {{ d.experimentCount }} {{ d.experimentCount === 1 ? 'experiment' : 'experiments' }}</p>
            </div>
            <button
              v-if="d.id"
              type="button"
              @click="openPick({ department_id: d.id, department_name: d.name, label: d.name })"
              class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700"
              title="Publish more experiments to classes of this department"
            ><AppIcon name="send" class="w-3.5 h-3.5" /> Publish more here</button>
          </header>

          <div class="divide-y divide-gray-100 dark:divide-gray-700">
            <div v-for="lv in d.levels" :key="lv.level" class="px-4 py-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">{{ lv.level }}</p>
              <div class="space-y-2.5">
                <div v-for="row in lv.rows" :key="row.key" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3">
                  <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ row.label }}</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ row.items.length }} {{ row.items.length === 1 ? 'experiment' : 'experiments' }}</span>
                    <button
                      v-if="d.id"
                      type="button"
                      @click="openPick({ department_id: d.id, department_name: d.name, label: row.label, level: row.level, class_id: row.classId })"
                      class="ml-auto inline-flex items-center gap-1 px-2 py-1 text-xs font-semibold rounded-lg border border-violet-300 dark:border-violet-700 text-violet-700 dark:text-violet-300 hover:bg-violet-50 dark:hover:bg-violet-900/20"
                    >+ Add experiments</button>
                  </div>
                  <ul class="space-y-1.5">
                    <li v-for="it in row.items" :key="it.p.assignment_id" class="flex items-start gap-2.5">
                      <span class="w-7 h-7 rounded-lg flex items-center justify-center text-white flex-shrink-0" :class="CATEGORY_COLORS[it.e.category]"><AppIcon :name="CATEGORY_ICONS[it.e.category]" class="w-3.5 h-3.5" /></span>
                      <div class="min-w-0 flex-1">
                        <button type="button" class="text-sm font-medium text-gray-800 dark:text-gray-100 hover:text-indigo-600 dark:hover:text-indigo-300 text-left leading-snug" @click="openExperiment(it.e)">{{ it.e.title }}</button>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400">
                          {{ it.p.published_by }}<template v-if="it.p.term_name"> &middot; {{ it.p.term_name }}</template><template v-if="it.p.due_date"> &middot; due {{ formatDate(it.p.due_date) }}</template> &middot; {{ it.p.submitted_count }} submitted
                        </p>
                      </div>
                      <button
                        v-if="canWithdraw(it.p)"
                        type="button"
                        @click="withdraw(it.e, it.p)"
                        class="flex-shrink-0 px-2 py-1 text-[11px] font-semibold rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20"
                        :aria-label="`Withdraw ${it.e.title} from ${it.p.class_label}`"
                      >Withdraw</button>
                    </li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>

    <!-- ===================== APPARATUS ===================== -->
    <div v-else>
      <div class="flex flex-wrap items-center gap-2 mb-4">
        <div class="relative flex-1 min-w-[12rem]">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          <input v-model="objectSearch" type="text" placeholder="Search apparatus..." class="input-field w-full pl-9 text-sm">
        </div>
        <div class="inline-flex flex-wrap gap-1 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-1">
          <button
            v-for="g in [{ key: '', label: 'All' }, ...OBJECT_GROUPS]"
            :key="g.key"
            @click="objectCategory = g.key"
            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors"
            :class="objectCategory === g.key ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
          >{{ g.label }}</button>
        </div>
      </div>

      <div v-if="loadingObjects" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-3">
        <div v-for="i in 8" :key="i" class="h-28 rounded-2xl bg-gray-200 dark:bg-gray-700 animate-pulse"></div>
      </div>
      <p v-else-if="filteredObjects.length === 0" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-10 text-center text-sm text-gray-400">No apparatus matches your search.</p>
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-3">
        <div
          v-for="o in filteredObjects"
          :key="o.id"
          class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-4 flex flex-col"
          :class="o.is_active ? '' : 'opacity-60'"
        >
          <div class="flex items-start gap-3">
            <span class="w-11 h-11 rounded-xl bg-gray-50 dark:bg-gray-900/40 flex items-center justify-center text-2xl flex-shrink-0">{{ o.icon || '🔬' }}</span>
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-sm text-gray-900 dark:text-white leading-snug">{{ o.display_name }}</p>
              <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ objectGroupLabel(o.category) }}</p>
            </div>
            <button
              type="button"
              role="switch"
              :aria-checked="o.is_active"
              :title="o.is_active ? 'Active - click to hide from the lab' : 'Hidden - click to make available'"
              @click="toggleObjectActive(o)"
              class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors"
              :class="o.is_active ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-600'"
            >
              <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform" :class="o.is_active ? 'translate-x-4' : ''"></span>
            </button>
          </div>
          <p v-if="o.description" class="text-[11px] text-gray-500 dark:text-gray-400 mt-2 line-clamp-2">{{ o.description }}</p>
          <div class="flex flex-wrap gap-1 mt-2.5">
            <span v-for="a in o.supported_actions" :key="a" class="px-1.5 py-0.5 rounded-md text-[10px] font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">{{ humanize(a) }}</span>
          </div>
        </div>
      </div>
    </div>
    <!-- Share with departments -->
    <div v-if="shareTarget" class="fixed inset-0 z-[9999] bg-black/50 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="shareTarget = null">
      <div class="bg-white dark:bg-gray-800 w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90dvh] flex flex-col">
        <div class="px-5 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700 flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h3 class="font-bold text-gray-900 dark:text-white">Share with departments</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ shareTarget.title }}</p>
          </div>
          <button @click="shareTarget = null" aria-label="Close" class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        </div>
        <div class="px-5 py-3 overflow-y-auto flex-1">
          <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">Teachers in the ticked departments will see this experiment in their Department Library and can publish it to their classes. Unticking a department stops new publishing; classes already doing it keep it.</p>
          <div v-if="loadingDepartments" class="py-6 text-center text-xs text-gray-400">Loading departments...</div>
          <p v-else-if="departments.length === 0" class="py-6 text-center text-xs text-gray-400">No departments found. Create departments first.</p>
          <div v-else class="space-y-1.5">
            <label class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-indigo-700 dark:text-indigo-300 cursor-pointer hover:bg-indigo-50 dark:hover:bg-indigo-900/20">
              <input type="checkbox" :checked="shareSelection.size === departments.length" @change="toggleAllDepartments" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
              All departments
            </label>
            <label v-for="d in departments" :key="d.id" class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50" :class="shareSelection.has(d.id) ? 'border-sky-300 dark:border-sky-700 bg-sky-50/60 dark:bg-sky-900/20' : ''">
              <input type="checkbox" :checked="shareSelection.has(d.id)" @change="shareSelection.has(d.id) ? shareSelection.delete(d.id) : shareSelection.add(d.id)" class="w-4 h-4 rounded border-gray-300 text-sky-600 focus:ring-sky-500">
              <span class="text-sm text-gray-800 dark:text-gray-100">{{ d.name }}</span>
            </label>
          </div>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 dark:border-gray-700 flex justify-end gap-2">
          <button @click="shareTarget = null" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">Cancel</button>
          <button @click="saveShare" :disabled="savingShare" class="px-4 py-2 text-sm font-semibold rounded-lg bg-sky-600 text-white hover:bg-sky-700 disabled:opacity-50">{{ savingShare ? 'Saving...' : 'Save' }}</button>
        </div>
      </div>
    </div>

    <!-- Share many experiments with departments at once. It only adds: a department every chosen
         experiment already has is shown done and locked, and one some have is given to the rest. -->
    <div v-if="shareMany.length" class="fixed inset-0 z-[9999] bg-black/50 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="shareMany = []">
      <div class="bg-white dark:bg-gray-800 w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90dvh] flex flex-col">
        <div class="px-5 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700 flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h3 class="font-bold text-gray-900 dark:text-white">Share with departments</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ shareMany.length }} {{ shareMany.length === 1 ? 'experiment' : 'experiments' }} selected</p>
          </div>
          <button @click="shareMany = []" aria-label="Close" class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        </div>
        <div class="px-5 py-3 overflow-y-auto flex-1">
          <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">Tick the departments to share them with. An experiment a department already has is not shared again.</p>
          <div v-if="loadingDepartments" class="py-6 text-center text-xs text-gray-400">Loading departments...</div>
          <div v-else class="space-y-1.5">
            <label v-for="d in departments" :key="d.id" class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-700" :class="[shareHaveCount(d.id) === shareMany.length ? 'opacity-60 cursor-not-allowed bg-gray-50 dark:bg-gray-900/40' : 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50', shareManySelection.has(d.id) ? 'border-sky-300 dark:border-sky-700 bg-sky-50/60 dark:bg-sky-900/20' : '']">
              <input type="checkbox" :checked="shareHaveCount(d.id) === shareMany.length || shareManySelection.has(d.id)" :disabled="shareHaveCount(d.id) === shareMany.length" @change="shareManySelection.has(d.id) ? shareManySelection.delete(d.id) : shareManySelection.add(d.id)" class="w-4 h-4 rounded border-gray-300 text-sky-600 focus:ring-sky-500">
              <span class="flex-1 text-sm text-gray-800 dark:text-gray-100">{{ d.name }}</span>
              <span v-if="shareHaveCount(d.id) === shareMany.length" class="text-[11px] font-medium text-emerald-700 dark:text-emerald-300">Already shared</span>
              <span v-else-if="shareHaveCount(d.id)" class="text-[11px] text-gray-500 dark:text-gray-400">{{ shareHaveCount(d.id) }} of {{ shareMany.length }} already have it</span>
            </label>
          </div>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 dark:border-gray-700 flex justify-end gap-2">
          <button @click="shareMany = []" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">Cancel</button>
          <button @click="saveShareMany" :disabled="savingShare || !shareManySelection.size" class="px-4 py-2 text-sm font-semibold rounded-lg bg-sky-600 text-white hover:bg-sky-700 disabled:opacity-50">{{ savingShare ? 'Sharing...' : 'Share' }}</button>
        </div>
      </div>
    </div>

    <!-- Add experiments to a class (from Where published), then on to the publish step -->
    <div v-if="pickFor" class="fixed inset-0 z-[9999] bg-black/50 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="pickFor = null">
      <div class="bg-white dark:bg-gray-800 w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90dvh] flex flex-col">
        <div class="px-5 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700 flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h3 class="font-bold text-gray-900 dark:text-white">Add experiments</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ pickFor.label === pickFor.department_name ? pickFor.department_name : `${pickFor.label}, ${pickFor.department_name}` }}</p>
          </div>
          <button @click="pickFor = null" aria-label="Close" class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        </div>
        <div class="px-5 pt-3">
          <input v-model="pickSearch" type="text" placeholder="Search library experiments..." class="input-field w-full text-sm">
        </div>
        <div class="px-5 py-3 overflow-y-auto flex-1 space-y-1.5">
          <p v-if="!pickable.length" class="py-6 text-center text-xs text-gray-400">No library experiment matches.</p>
          <label v-for="e in pickable" :key="e.id" class="flex items-center gap-2.5 px-3 py-2 rounded-lg border cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50" :class="pickSelection.has(e.id) ? 'border-violet-300 dark:border-violet-700 bg-violet-50/60 dark:bg-violet-900/20' : 'border-gray-200 dark:border-gray-700'">
            <input type="checkbox" :checked="pickSelection.has(e.id)" @change="pickSelection.has(e.id) ? pickSelection.delete(e.id) : pickSelection.add(e.id)" class="w-4 h-4 rounded border-gray-300 text-violet-600 focus:ring-violet-500">
            <span class="w-7 h-7 rounded-lg flex items-center justify-center text-white flex-shrink-0" :class="CATEGORY_COLORS[e.category]"><AppIcon :name="CATEGORY_ICONS[e.category]" class="w-3.5 h-3.5" /></span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm text-gray-800 dark:text-gray-100 leading-snug">{{ e.title }}</span>
              <span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ [e.subject_name || CATEGORY_LABELS[e.category], e.topic].filter(Boolean).join(', ') }}</span>
            </span>
            <span v-if="pickHas(e)" class="text-[11px] font-medium text-emerald-700 dark:text-emerald-300 whitespace-nowrap">Already here</span>
          </label>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 dark:border-gray-700 flex items-center justify-end gap-2">
          <span v-if="pickSelection.size" class="mr-auto text-xs font-semibold text-violet-600 dark:text-violet-400">{{ pickSelection.size }} selected</span>
          <button @click="pickFor = null" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">Cancel</button>
          <button @click="pickNext" :disabled="!pickSelection.size" class="px-4 py-2 text-sm font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700 disabled:opacity-50">Next</button>
        </div>
      </div>
    </div>

    <!-- Publish to a class -->
    <div v-if="publishTarget" class="fixed inset-0 z-[9999] bg-black/50 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="publishTarget = null">
      <div class="bg-white dark:bg-gray-800 w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90dvh] flex flex-col">
        <div class="px-5 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700 flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h3 class="font-bold text-gray-900 dark:text-white">Publish to {{ publishTargets.length > 1 ? 'classes' : 'a class' }}</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ publishTargets.length > 1 ? `${publishTargets.length} experiments selected` : publishTarget.title }}</p>
          </div>
          <button @click="publishTarget = null" aria-label="Close" class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        </div>
        <div class="px-5 py-3 overflow-y-auto flex-1 space-y-3">
          <p class="text-xs text-gray-500 dark:text-gray-400">Students of the department in the chosen class will see it straight away. The experiment is also shared with the department, so its teachers can follow and mark the class's work.</p>
          <p v-if="isHod" class="text-sm text-gray-700 dark:text-gray-200"><span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Department:</span> {{ hodDepartment?.name }}</p>
          <div v-else>
            <div class="flex items-center justify-between">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Departments <span class="font-normal text-gray-400">(tick one or more)</span></span>
              <span v-if="publishDepts.size" class="text-[11px] font-semibold text-violet-600 dark:text-violet-400">{{ publishDepts.size }} chosen</span>
            </div>
            <div v-if="loadingDepartments" class="py-2 text-xs text-gray-400">Loading departments...</div>
            <div v-else class="flex flex-wrap gap-1.5 mt-1.5">
              <button
                v-for="d in departments"
                :key="d.id"
                type="button"
                @click="toggleDept(d.id)"
                class="px-2.5 py-1 rounded-full text-xs font-semibold border transition-colors"
                :class="publishDepts.has(d.id) ? 'bg-violet-600 border-violet-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700'"
                :aria-pressed="publishDepts.has(d.id)"
              >{{ d.name }}</button>
            </div>
          </div>
          <div v-for="d in chosenDepts" :key="d.id">
            <div class="flex items-center justify-between">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Classes{{ isHod ? '' : ` in ${d.name}` }}</span>
              <span v-if="deptSelectedCount(d.id)" class="text-[11px] font-semibold text-violet-600 dark:text-violet-400">{{ deptSelectedCount(d.id) }} selected</span>
            </div>
            <div v-if="loadingClassesFor.has(d.id)" class="py-3 text-xs text-gray-400">Loading classes...</div>
            <p v-else-if="!(deptClassesBy[d.id] || []).length" class="py-3 text-xs text-amber-600 dark:text-amber-400">No students are enrolled in this department yet.</p>
            <div v-else class="mt-1 space-y-2">
              <div v-for="g in classLevelsFor(d.id)" :key="g.level" class="rounded-xl border p-2.5" :class="selectedLevels.has(lk(d.id, g.level)) ? 'border-violet-300 dark:border-violet-700 bg-violet-50/60 dark:bg-violet-900/20' : 'border-gray-200 dark:border-gray-700'">
                <label class="flex items-center gap-2" :class="levelHave(d.id, g.level) === publishTargets.length ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'">
                  <input type="checkbox" :checked="levelHave(d.id, g.level) === publishTargets.length || selectedLevels.has(lk(d.id, g.level))" :disabled="levelHave(d.id, g.level) === publishTargets.length" @change="toggleLevel(d.id, g.level)" class="w-4 h-4 rounded border-gray-300 text-violet-600 focus:ring-violet-500">
                  <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">{{ g.level }} - all streams</span>
                  <span class="text-[11px] text-gray-400">({{ g.classes.length }})</span>
                  <span v-if="levelHave(d.id, g.level) === publishTargets.length" class="ml-auto text-[11px] font-medium text-emerald-700 dark:text-emerald-300">Already published</span>
                  <span v-else-if="levelHave(d.id, g.level)" class="ml-auto text-[11px] text-gray-500 dark:text-gray-400">{{ levelHave(d.id, g.level) }} of {{ publishTargets.length }} already have it</span>
                </label>
                <div class="flex flex-wrap gap-x-4 gap-y-1.5 mt-2 pl-6">
                  <label v-for="c in g.classes" :key="c.id" :title="classHave(d.id, c) === publishTargets.length ? 'Already published here this term' : classHave(d.id, c) ? `${classHave(d.id, c)} of ${publishTargets.length} already have it` : undefined" class="flex items-center gap-1.5 text-sm" :class="selectedLevels.has(lk(d.id, g.level)) || classHave(d.id, c) === publishTargets.length ? 'text-gray-400 cursor-not-allowed' : 'text-gray-700 dark:text-gray-200 cursor-pointer'">
                    <input type="checkbox" :checked="selectedLevels.has(lk(d.id, g.level)) || selectedClassIds.has(lk(d.id, c.id)) || classHave(d.id, c) === publishTargets.length" :disabled="selectedLevels.has(lk(d.id, g.level)) || classHave(d.id, c) === publishTargets.length" @change="toggleClass(d.id, c.id)" class="w-4 h-4 rounded border-gray-300 text-violet-600 focus:ring-violet-500 disabled:opacity-60">
                    {{ c.label }}
                  </label>
                </div>
              </div>
            </div>
          </div>
          <p v-if="chosenDepts.length" class="text-[11px] text-gray-400">"All streams" publishes to the whole class level as one assignment, including any stream added to it later. A class that already has an experiment this term is not given it again.</p>
          <label class="block">
            <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Term</span>
            <select v-model.number="publishForm.term_id" class="input-field w-full text-sm mt-1">
              <option :value="0" disabled>Choose a term</option>
              <option v-for="t in terms" :key="t.id" :value="t.id">{{ t.label }}</option>
            </select>
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label class="block">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Due date <span class="font-normal text-gray-400">(optional)</span></span>
              <input v-model="publishForm.due_date" type="date" class="input-field w-full text-sm mt-1">
            </label>
            <label class="block">
              <span class="text-xs font-semibold text-gray-600 dark:text-gray-300">Marks</span>
              <input v-model="publishForm.marks" type="number" min="1" step="1" :placeholder="publishTargets.length > 1 ? 'Each its own' : String(publishTarget.marks)" class="input-field w-full text-sm mt-1">
            </label>
          </div>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 dark:border-gray-700 flex justify-end gap-2">
          <button @click="publishTarget = null" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">Cancel</button>
          <button @click="savePublish" :disabled="!canPublish || publishing" class="px-4 py-2 text-sm font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700 disabled:opacity-50">{{ publishing ? 'Publishing...' : 'Publish' }}</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import AppIcon from '@/components/common/AppIcon.vue'
import BulkActionBar from '@/components/common/BulkActionBar.vue'
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import { CATEGORY_ICONS, CATEGORY_LABELS, CATEGORY_COLORS } from '@/types/virtualLab'
import type { ExperimentSummary, ExperimentPublication, LabObjectDef, LabCategory } from '@/types/virtualLab'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

const router = useRouter()
const route = useRoute()

// The same page serves the admin (whole school) and a HOD (their own department only:
// publishing to its classes, no sharing, hiding or deleting) - see meta.labRole
const isHod = route.meta.labRole === 'hod'
const roleBase = isHod ? 'hod' : 'admin'
const hodDepartment = ref<{ id: number; name: string } | null>(null)

const API_BASE = `/api/${roleBase}/virtual-lab`
const toast = useToastStore()
const confirmDialog = useConfirmStore()

interface Analytics {
  total_experiments: number
  published_experiments: number
  total_assignments: number
  total_attempts: number
  graded_attempts: number
  average_percentage: number | null
  by_category: { category: LabCategory; experiment_count: number; attempt_count: number; average_percentage: number | null }[]
}

type TabKey = 'overview' | 'experiments' | 'published' | 'apparatus'
const activeTab = ref<TabKey>(isHod ? 'experiments' : 'overview')

const analytics = ref<Analytics | null>(null)
const objects = ref<LabObjectDef[]>([])
const experiments = ref<ExperimentSummary[]>([])
const loadingExperiments = ref(false)
const loadingObjects = ref(false)
const expFilters = ref({ search: '', category: '', status: '' })
const search = ref('')

const tabs = computed<{ key: TabKey; label: string; icon: string; count: number | null }[]>(() => allTabs.value.filter(t => !isHod || t.key !== 'overview'))
const allTabs = computed<{ key: TabKey; label: string; icon: string; count: number | null }[]>(() => [
  { key: 'overview', label: 'Overview', icon: 'chart', count: null },
  // One per card once loaded (teachers' copies are folded into their library card)
  { key: 'experiments', label: 'Experiments', icon: 'beaker', count: experiments.value.length || (analytics.value?.total_experiments ?? null) },
  // every class each experiment is published to, by department and class
  { key: 'published', label: 'Where published', icon: 'map', count: allLoaded.value ? placementCount.value : null },
  { key: 'apparatus', label: 'Apparatus', icon: 'kit', count: objects.value.length || null },
])

const statCards = computed(() => {
  const a = analytics.value
  if (!a) return []
  return [
    { label: 'Experiments', value: a.total_experiments, icon: 'beaker', color: 'bg-indigo-600' },
    { label: 'Published to classes', value: a.total_assignments, icon: 'users', color: 'bg-emerald-600' },
    { label: 'Student attempts', value: a.total_attempts, icon: 'clipboard', color: 'bg-amber-500' },
    { label: 'Average score', value: a.average_percentage !== null ? `${a.average_percentage}%` : '-', icon: 'target', color: 'bg-rose-600' },
  ]
})

const STATUS_LABEL: Record<string, string> = { draft: 'Draft', published: 'Published', disabled: 'Hidden' }
const STATUS_BADGE: Record<string, string> = {
  draft: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
  published: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
  disabled: 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
}

const OBJECT_GROUPS = [
  { key: 'physics', label: 'Physics' },
  { key: 'chemistry', label: 'Chemistry' },
  { key: 'biology', label: 'Biology' },
  { key: 'agriculture', label: 'Agriculture' },
  { key: 'general', label: 'General' },
]
const objectGroupLabel = (c: string) => OBJECT_GROUPS.find(g => g.key === c)?.label ?? 'General'
const objectSearch = ref('')
const objectCategory = ref('')
const filteredObjects = computed(() => {
  const q = objectSearch.value.trim().toLowerCase()
  return objects.value
    .filter(o => !objectCategory.value || o.category === objectCategory.value)
    .filter(o => !q || o.display_name.toLowerCase().includes(q) || (o.description || '').toLowerCase().includes(q))
    .sort((a, b) => a.display_name.localeCompare(b.display_name))
})

const humanize = (s: string) => s.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase())
const formatDate = (d: string) => new Date(d.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })

// --- Library vs teachers' own experiments ---
const SOURCE_OPTIONS = [
  { key: 'all', label: 'All' },
  { key: 'library', label: 'Library' },
  { key: 'teachers', label: "Teachers'" },
] as const
const sourceFilter = ref<'all' | 'library' | 'teachers'>('all')
const visibleExperiments = computed(() => experiments.value.filter(e =>
  sourceFilter.value === 'all' || (sourceFilter.value === 'library' ? e.is_template : !e.is_template)))

// Experiments grouped under the subject they belong to (falls back to the general category label
// for anything without a subject_id), sorted alphabetically so the list stays stable as it grows.
const groupedExperiments = computed(() => {
  const groups = new Map<string, ExperimentSummary[]>()
  for (const e of visibleExperiments.value) {
    const key = e.subject_name || CATEGORY_LABELS[e.category] || 'Other'
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key)!.push(e)
  }
  return [...groups.entries()]
    .sort((a, b) => a[0].localeCompare(b[0]))
    .map(([subject, exps]) => ({ subject, experiments: exps }))
})

// Overview cards drill down into the Experiments tab - a subject card also filters to it.
const goToExperiments = (category?: string) => {
  if (category !== undefined) expFilters.value.category = category
  activeTab.value = 'experiments'
}

// Opens the experiment exactly like a student would see it (3D diagram + guided procedure) -
// read-only, nothing is saved, same sandboxed route the teacher's "Try it like a student" uses.
const openExperiment = (e: ExperimentSummary) => router.push(`/${roleBase}/virtual-lab/practice/${e.id}`)
// Each student's work on it: answers, mark, the teacher's feedback and pen marking (view only)
const openStudentWork = (e: ExperimentSummary) => router.push(`/${roleBase}/virtual-lab/experiments/${e.id}/student-work`)

// --- Sharing library experiments with departments ---
interface Department { id: number; name: string }
const departments = ref<Department[]>([])
const loadingDepartments = ref(false)
const shareTarget = ref<ExperimentSummary | null>(null)
const shareSelection = reactive(new Set<number>())
const savingShare = ref(false)

const loadDepartments = async () => {
  if (departments.value.length) return
  loadingDepartments.value = true
  try {
    const res = await axios.get('/api/admin/departments')
    const list = Array.isArray(res.data.data) ? res.data.data : res.data.data?.departments || []
    departments.value = list
      .filter((d: any) => !d.deleted_at)
      .map((d: any) => ({ id: Number(d.id), name: d.name }))
      .sort((a: Department, b: Department) => a.name.localeCompare(b.name))
  } catch {
    toast.error('Could not load departments')
  } finally {
    loadingDepartments.value = false
  }
}

const openShare = async (e: ExperimentSummary) => {
  shareTarget.value = e
  shareSelection.clear()
  ;(e.shared_departments || []).forEach(d => shareSelection.add(d.id))
  await loadDepartments()
}

// One card per experiment: its classes, grouped by the department they were published in
const publicationsByDepartment = (e: ExperimentSummary) => {
  const groups = new Map<string, ExperimentPublication[]>()
  for (const p of e.publications || []) {
    const key = p.department_name || 'No department'
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key)!.push(p)
  }
  return [...groups.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([name, items]) => ({ name, items, id: items.find(p => p.department_id)?.department_id ?? null }))
}

// --- Sharing many experiments with departments at once (adds only) ---
const shareMany = ref<ExperimentSummary[]>([])
const shareManySelection = reactive(new Set<number>())
const shareHaveCount = (deptId: number) => shareMany.value.filter(e => (e.shared_departments || []).some(d => d.id === deptId)).length
const openShareMany = async () => {
  shareMany.value = selectedLibrary.value
  shareManySelection.clear()
  await loadDepartments()
}
const saveShareMany = async () => {
  if (!shareManySelection.size) return
  savingShare.value = true
  let shared = 0
  let skipped = 0
  const failed: string[] = []
  for (const e of shareMany.value) {
    const have = new Set((e.shared_departments || []).map(d => d.id))
    const add = [...shareManySelection].filter(id => !have.has(id))
    if (!add.length) { skipped++; continue }
    try {
      await axios.put(`${API_BASE}/experiments/${e.id}/departments`, { department_ids: [...have, ...add] })
      shared++
    } catch (err: any) {
      failed.push(`${e.title}: ${err.response?.data?.message || 'could not share'}`)
    }
  }
  savingShare.value = false
  if (shared) toast.success(`Shared ${shared} ${shared === 1 ? 'experiment' : 'experiments'}${skipped ? ` (${skipped} already had ${shareManySelection.size === 1 ? 'that department' : 'those departments'})` : ''}`)
  else if (!failed.length) toast.success('Every selected experiment already had those departments - nothing was shared again')
  if (failed.length) toast.error(failed.join(' | '))
  if (!failed.length) shareMany.value = []
  if (shared) await refreshLists()
}

// --- Publishing straight to classes, in one or more departments ---
interface DeptClass { id: number; name: string; label: string }
interface TermOption { id: number; label: string; is_current: boolean }
const publishTarget = ref<ExperimentSummary | null>(null)
// the experiments being published: the one opened, or every ticked library experiment
const publishTargets = ref<ExperimentSummary[]>([])
const publishForm = reactive({ term_id: 0, due_date: '', marks: '' as string | number })
// the departments ticked (a HOD: just theirs), and each one's classes once loaded
const publishDepts = reactive(new Set<number>())
const deptClassesBy = reactive<Record<number, DeptClass[]>>({})
const loadingClassesFor = reactive(new Set<number>())
const terms = ref<TermOption[]>([])
const publishing = ref(false)

const chosenDepts = computed<Department[]>(() => {
  if (isHod) return hodDepartment.value && publishDepts.size ? [hodDepartment.value] : []
  return departments.value.filter(d => publishDepts.has(d.id))
})
const deptName = (id: number) => (isHod ? hodDepartment.value?.name : departments.value.find(d => d.id === id)?.name) ?? 'Department'

// Ticked class levels ("S.1 - all streams") and ticked single streams, per department: keys are
// "<department>|<level>" and "<department>|<class id>". A ticked level covers all its streams, so
// their own ticks are dropped and they show as ticked-and-locked.
const lk = (deptId: number, x: string | number) => `${deptId}|${x}`
const selectedLevels = reactive(new Set<string>())
const selectedClassIds = reactive(new Set<string>())
const classLevelsFor = (deptId: number) => {
  const groups = new Map<string, DeptClass[]>()
  for (const c of deptClassesBy[deptId] || []) {
    if (!groups.has(c.name)) groups.set(c.name, [])
    groups.get(c.name)!.push(c)
  }
  return [...groups.entries()].map(([level, classes]) => ({ level, classes }))
}
const toggleLevel = (deptId: number, level: string) => {
  const key = lk(deptId, level)
  if (selectedLevels.has(key)) {
    selectedLevels.delete(key)
    return
  }
  selectedLevels.add(key)
  ;(deptClassesBy[deptId] || []).filter(c => c.name === level).forEach(c => selectedClassIds.delete(lk(deptId, c.id)))
}
const toggleClass = (deptId: number, id: number) => {
  const key = lk(deptId, id)
  if (selectedClassIds.has(key)) selectedClassIds.delete(key)
  else selectedClassIds.add(key)
}
const deptSelectedCount = (deptId: number) =>
  [...selectedLevels, ...selectedClassIds].filter(k => k.startsWith(`${deptId}|`)).length
const selectedTargetCount = computed(() => selectedLevels.size + selectedClassIds.size)

const canPublish = computed(() => publishDepts.size > 0 && !!publishForm.term_id && selectedTargetCount.value > 0)

const loadDeptClasses = async (deptId: number) => {
  if (deptClassesBy[deptId] || loadingClassesFor.has(deptId)) return
  loadingClassesFor.add(deptId)
  try {
    const res = await axios.get(isHod ? `${API_BASE}/classes` : `${API_BASE}/departments/${deptId}/classes`)
    deptClassesBy[deptId] = res.data.data.classes
  } catch {
    toast.error(`Could not load the classes of ${deptName(deptId)}`)
  } finally {
    loadingClassesFor.delete(deptId)
  }
}
const toggleDept = (deptId: number) => {
  if (publishDepts.has(deptId)) {
    publishDepts.delete(deptId)
    for (const set of [selectedLevels, selectedClassIds]) for (const k of [...set]) if (k.startsWith(`${deptId}|`)) set.delete(k)
    return
  }
  publishDepts.add(deptId)
  void loadDeptClasses(deptId)
}

// Already there this term: a class level published "all streams", or a stream (itself, or its whole
// level). How many of the experiments being published already have it - those are not sent again.
const pubsThisTerm = (e: ExperimentSummary, deptId: number) => (e.publications || []).filter(p => p.term_id === publishForm.term_id && p.department_id === deptId)
const hasLevel = (e: ExperimentSummary, deptId: number, level: string) => pubsThisTerm(e, deptId).some(p => p.class_group_name === level)
const hasClass = (e: ExperimentSummary, deptId: number, c: DeptClass) => pubsThisTerm(e, deptId).some(p => p.class_id === c.id || p.class_group_name === c.name)
const levelHave = (deptId: number, level: string) => publishTargets.value.filter(e => hasLevel(e, deptId, level)).length
const classHave = (deptId: number, c: DeptClass) => publishTargets.value.filter(e => hasClass(e, deptId, c)).length

const loadTerms = async () => {
  if (terms.value.length) return
  try {
    const res = await axios.get(isHod ? `${API_BASE}/terms` : '/api/admin/terms')
    const list = Array.isArray(res.data.data) ? res.data.data : res.data.data?.terms || []
    terms.value = list.map((t: any) => ({
      id: Number(t.id),
      label: [t.name, t.academic_year?.name].filter(Boolean).join(' - ') + (Number(t.is_current) ? ' (current)' : ''),
      is_current: !!Number(t.is_current),
    }))
  } catch {
    toast.error('Could not load terms')
  }
}

const openPublishMany = () => {
  const list = selectedLibrary.value
  if (!list.length) return
  openPublish(list[0], list)
}
/** `where`: open with a department (and a class level or one stream) already ticked */
const openPublish = async (e: ExperimentSummary, many?: ExperimentSummary[], where?: { department_id: number; level?: string | null; class_id?: number | null }) => {
  publishTarget.value = e
  publishTargets.value = many && many.length ? many : [e]
  Object.assign(publishForm, { term_id: 0, due_date: '', marks: '' })
  publishDepts.clear()
  selectedLevels.clear()
  selectedClassIds.clear()
  await Promise.all([isHod ? Promise.resolve() : loadDepartments(), loadTerms()])
  publishForm.term_id = terms.value.find(t => t.is_current)?.id ?? 0
  let start: number[] = []
  if (isHod) start = hodDepartment.value ? [hodDepartment.value.id] : []
  else if (where) start = [where.department_id]
  else {
    // Start from the department it is already shared with, when there is just one (one experiment)
    const shared = e.shared_departments || []
    if (publishTargets.value.length === 1 && shared.length === 1) start = [shared[0].id]
  }
  start.forEach(id => publishDepts.add(id))
  await Promise.all(start.map(loadDeptClasses))
  if (where && start.length) {
    const d = start[0]
    if (where.class_id) selectedClassIds.add(lk(d, where.class_id))
    else if (where.level) toggleLevel(d, where.level)
  }
}

const savePublish = async () => {
  if (!publishTargets.value.length || !canPublish.value) return
  publishing.value = true
  // One assignment per ticked level (all streams) and per ticked single stream, in each department,
  // for each experiment that does not have it there this term yet
  const targets = [
    ...[...selectedLevels].map(key => {
      const d = Number(key.split('|')[0])
      const level = key.slice(key.indexOf('|') + 1)
      return { deptId: d, label: `${level} (All Streams)`, level: level as string | null, cls: null as DeptClass | null, body: { scope: 'all_streams', class_group_name: level, class_id: null as number | null } }
    }),
    ...[...selectedClassIds].map(key => {
      const [d, id] = key.split('|').map(Number)
      const cls = (deptClassesBy[d] || []).find(c => c.id === id) ?? null
      return { deptId: d, label: cls?.label ?? 'class', level: null as string | null, cls, body: { scope: 'stream', class_id: id as number | null, class_group_name: null as string | null } }
    }),
  ]
  type Target = typeof targets[number]
  const already = (e: ExperimentSummary, t: Target) => (t.level ? hasLevel(e, t.deptId, t.level) : !!t.cls && hasClass(e, t.deptId, t.cls))
  const manyDepts = publishDepts.size > 1
  const where = (t: Target) => (manyDepts ? `${t.label} (${deptName(t.deptId)})` : t.label)
  let done = 0
  let skipped = 0
  const failed: string[] = []
  for (const e of publishTargets.value) {
    for (const t of targets) {
      if (already(e, t)) { skipped++; continue }
      try {
        await axios.post(`${API_BASE}/experiments/${e.id}/publish`, {
          department_id: t.deptId,
          ...t.body,
          term_id: publishForm.term_id,
          due_date: publishForm.due_date || null,
          marks: publishForm.marks === '' ? null : Number(publishForm.marks),
        })
        done++
      } catch (err: any) {
        const errors = err.response?.data?.errors
        failed.push(`${e.title} - ${where(t)}: ${(errors && Object.values(errors)[0]) || err.response?.data?.message || 'could not publish'}`)
      }
    }
  }
  publishing.value = false
  const many = publishTargets.value.length > 1
  if (done) toast.success(many ? `Published ${done} ${done === 1 ? 'time' : 'times'} across ${publishTargets.value.length} experiments${skipped ? ` (${skipped} skipped - already there)` : ''}` : `"${publishTargets.value[0].title}" published to ${targets.filter(t => !already(publishTargets.value[0], t)).map(where).join(', ')}`)
  else if (!failed.length) toast.success('Already published there - nothing was published again')
  if (failed.length) toast.error(failed.join(' | '))
  if (!failed.length) { publishTarget.value = null; publishTargets.value = [] }
  if (done) await Promise.all([refreshLists(), loadAnalytics()])
}

/** The admin may withdraw any class; a HOD only what the HOD or admin published. */
const canWithdraw = (p: ExperimentPublication) => !isHod || p.by_admin || !!p.by_hod

const withdraw = async (e: ExperimentSummary, p: ExperimentPublication) => {
  const byTeacher = !p.by_admin && !p.by_hod
  const ok = await confirmDialog.open({
    title: 'Withdraw from class',
    message: `Withdraw "${e.title}" from ${p.class_label} (${p.department_name})?${byTeacher ? ` It was published by ${p.published_by}.` : ''} Its students will no longer see it.${p.submitted_count ? ` ${p.submitted_count} submitted ${p.submitted_count === 1 ? 'attempt is' : 'attempts are'} kept, and marks already given stay on report cards.` : ''}`,
    confirmLabel: 'Withdraw',
    danger: true,
  })
  if (!ok) return
  try {
    await axios.delete(`${API_BASE}/assignments/${p.assignment_id}`)
    toast.success(`Withdrawn from ${p.class_label}`)
    await Promise.all([refreshLists(), loadAnalytics()])
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not withdraw it')
  }
}

/** Admin only: out of every class of one department, and no longer shared with it. */
const withdrawFromDepartment = async (e: ExperimentSummary, deptId: number, deptName: string) => {
  const inDept = (e.publications || []).filter(p => p.department_id === deptId)
  const submitted = inDept.reduce((n, p) => n + (p.submitted_count || 0), 0)
  const classes = inDept.length
    ? `It is taken out of ${inDept.length === 1 ? 'its class' : `all ${inDept.length} of its classes`} (${inDept.map(p => p.class_label).join(', ')}), whoever published it, so their students will no longer see it.`
    : 'It is not published to any class there.'
  const ok = await confirmDialog.open({
    title: 'Withdraw from department',
    message: `Withdraw "${e.title}" from ${deptName}? ${classes}${e.is_template && (e.shared_departments || []).some(d => d.id === deptId) ? ` ${deptName} teachers will also stop seeing it in their Department Library.` : ''}${submitted ? ` ${submitted} submitted ${submitted === 1 ? 'attempt is' : 'attempts are'} kept, and marks already given stay on report cards.` : ''}`,
    confirmLabel: 'Withdraw',
    danger: true,
  })
  if (!ok) return
  try {
    const res = await axios.delete(`${API_BASE}/experiments/${e.id}/departments/${deptId}`)
    const n = res.data?.data?.withdrawn ?? 0
    toast.success(`Withdrawn from ${deptName}${n ? ` (${n} ${n === 1 ? 'class' : 'classes'})` : ''}`)
    await Promise.all([refreshLists(), loadAnalytics()])
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not withdraw it')
  }
}

const toggleAllDepartments = () => {
  if (shareSelection.size === departments.value.length) shareSelection.clear()
  else departments.value.forEach(d => shareSelection.add(d.id))
}

const saveShare = async () => {
  if (!shareTarget.value) return
  savingShare.value = true
  try {
    await axios.put(`${API_BASE}/experiments/${shareTarget.value.id}/departments`, { department_ids: [...shareSelection] })
    const n = shareSelection.size
    toast.success(n ? `"${shareTarget.value.title}" shared with ${n} department${n === 1 ? '' : 's'}` : `"${shareTarget.value.title}" is no longer shared`)
    shareTarget.value = null
    await refreshLists()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not save departments')
  } finally {
    savingShare.value = false
  }
}

// --- Selection ---
const selected = reactive(new Set<number>())
const allSelected = computed(() => visibleExperiments.value.length > 0 && visibleExperiments.value.every(e => selected.has(e.id)))
const toggle = (id: number) => (selected.has(id) ? selected.delete(id) : selected.add(id))
// the ticked experiments that can be shared or published (library ones)
const selectedLibrary = computed(() => experiments.value.filter(e => selected.has(e.id) && e.is_template))
const toggleAll = () => {
  if (allSelected.value) selected.clear()
  else visibleExperiments.value.forEach(e => selected.add(e.id))
}

// --- Loading ---
const loadAnalytics = async () => {
  if (isHod) return
  const res = await axios.get(`${API_BASE}/analytics`)
  analytics.value = res.data.data
}

const loadObjects = async () => {
  loadingObjects.value = true
  try {
    const res = await axios.get(`${API_BASE}/objects`)
    objects.value = res.data.data.objects
  } finally {
    loadingObjects.value = false
  }
}

const loadExperiments = async () => {
  loadingExperiments.value = true
  try {
    const params: Record<string, string> = {}
    for (const [k, v] of Object.entries(expFilters.value)) if (v) params[k] = v
    const res = await axios.get(`${API_BASE}/experiments`, { params })
    experiments.value = res.data.data.experiments
    if (res.data.data.department) hodDepartment.value = res.data.data.department
    const ids = new Set(experiments.value.map(e => e.id))
    for (const id of [...selected]) if (!ids.has(id)) selected.delete(id)
  } finally {
    loadingExperiments.value = false
  }
}

// Every experiment, whatever the Experiments tab's filters, for "Where published"
const allExperiments = ref<ExperimentSummary[]>([])
const allLoaded = ref(false)
const loadingAll = ref(false)
const loadAllExperiments = async () => {
  loadingAll.value = true
  try {
    const res = await axios.get(`${API_BASE}/experiments`)
    allExperiments.value = res.data.data.experiments
    if (res.data.data.department) hodDepartment.value = res.data.data.department
    allLoaded.value = true
  } catch {
    toast.error('Could not load where the experiments are published')
  } finally {
    loadingAll.value = false
  }
}
/** reload what is on screen after publishing, withdrawing, sharing, hiding or deleting */
const refreshLists = () => Promise.all([loadExperiments(), allLoaded.value ? loadAllExperiments() : Promise.resolve()])

// --- Where published: department -> class level -> class (or "all streams") -> its experiments ---
interface PlacementItem { e: ExperimentSummary; p: ExperimentPublication }
interface PlacementRow { key: string; label: string; level: string; allStreams: boolean; classId: number | null; items: PlacementItem[] }
interface PlacementLevel { level: string; rows: PlacementRow[] }
interface PlacementDept { key: string; id: number | null; name: string; levels: PlacementLevel[]; classCount: number; experimentCount: number }
const pubDept = ref(0)
const pubTerm = ref(0)
const pubSearch = ref('')
const placementCount = computed(() => allExperiments.value.reduce((n, e) => n + (e.publications || []).length, 0))
const pubTermOptions = computed(() => {
  const seen = new Map<number, string>()
  for (const e of allExperiments.value) for (const p of e.publications || []) if (p.term_id && p.term_name) seen.set(p.term_id, p.term_name)
  return [...seen.entries()].map(([id, name]) => ({ id, name })).sort((a, b) => b.id - a.id)
})
const pubDeptOptions = computed(() => {
  const seen = new Map<number, string>()
  for (const e of allExperiments.value) for (const p of e.publications || []) if (p.department_id) seen.set(p.department_id, p.department_name || 'Department')
  return [...seen.entries()].map(([id, name]) => ({ id, name })).sort((a, b) => a.name.localeCompare(b.name))
})
const byNumber = (a: string, b: string) => a.localeCompare(b, undefined, { numeric: true })
const placementGroups = computed<PlacementDept[]>(() => {
  const q = pubSearch.value.trim().toLowerCase()
  const depts = new Map<string, { id: number | null; name: string; rows: Map<string, PlacementRow> }>()
  for (const e of allExperiments.value) {
    for (const p of e.publications || []) {
      if (pubDept.value && p.department_id !== pubDept.value) continue
      if (pubTerm.value && p.term_id !== pubTerm.value) continue
      if (q && !e.title.toLowerCase().includes(q) && !p.class_label.toLowerCase().includes(q) && !(e.topic || '').toLowerCase().includes(q)) continue
      const dKey = String(p.department_id ?? 'none')
      if (!depts.has(dKey)) depts.set(dKey, { id: p.department_id, name: p.department_name || 'No department', rows: new Map() })
      const allStreams = !!p.class_group_name
      const level = p.class_level || p.class_group_name || p.class_label
      const rKey = allStreams ? `all|${p.class_group_name}` : `class|${p.class_id ?? p.class_label}`
      const rows = depts.get(dKey)!.rows
      if (!rows.has(rKey)) rows.set(rKey, { key: `${dKey}|${rKey}`, label: p.class_label, level, allStreams, classId: allStreams ? null : (p.class_id ?? null), items: [] })
      rows.get(rKey)!.items.push({ e, p })
    }
  }
  return [...depts.entries()].map(([key, d]) => {
    const levels = new Map<string, PlacementRow[]>()
    for (const r of d.rows.values()) {
      r.items.sort((a, b) => a.e.title.localeCompare(b.e.title))
      if (!levels.has(r.level)) levels.set(r.level, [])
      levels.get(r.level)!.push(r)
    }
    return {
      key,
      id: d.id,
      name: d.name,
      levels: [...levels.entries()].sort((a, b) => byNumber(a[0], b[0])).map(([level, rows]) => ({
        level,
        rows: rows.sort((a, b) => Number(b.allStreams) - Number(a.allStreams) || byNumber(a.label, b.label)),
      })),
      classCount: d.rows.size,
      experimentCount: new Set([...d.rows.values()].flatMap(r => r.items.map(i => i.e.id))).size,
    }
  }).sort((a, b) => a.name.localeCompare(b.name))
})

// --- "Add experiments" to a class (or a whole department) from Where published ---
interface PickWhere { department_id: number; department_name: string; label: string; level?: string | null; class_id?: number | null }
const pickFor = ref<PickWhere | null>(null)
const pickSearch = ref('')
const pickSelection = reactive(new Set<number>())
const openPick = (where: PickWhere) => {
  pickFor.value = where
  pickSearch.value = ''
  pickSelection.clear()
}
const pickable = computed(() => {
  const q = pickSearch.value.trim().toLowerCase()
  return allExperiments.value
    .filter(e => e.is_template && e.status !== 'disabled')
    .filter(e => !q || e.title.toLowerCase().includes(q) || (e.topic || '').toLowerCase().includes(q) || (e.subject_name || '').toLowerCase().includes(q))
    .sort((a, b) => (a.subject_name || '').localeCompare(b.subject_name || '') || a.title.localeCompare(b.title))
})
/** already published to this class (or level) - in any term; the publish step skips this term's */
const pickHas = (e: ExperimentSummary) => {
  const w = pickFor.value
  if (!w || (!w.level && !w.class_id)) return false
  return (e.publications || []).some(p => p.department_id === w.department_id
    && (w.class_id ? p.class_id === w.class_id || p.class_group_name === w.level : p.class_group_name === w.level))
}
const pickNext = () => {
  const w = pickFor.value
  const list = pickable.value.filter(e => pickSelection.has(e.id))
  if (!w || !list.length) return
  pickFor.value = null
  openPublish(list[0], list, { department_id: w.department_id, level: w.level, class_id: w.class_id })
}

// --- Actions ---
const setStatus = async (e: ExperimentSummary, status: 'disabled' | 'published') => {
  try {
    await axios.put(`${API_BASE}/experiments/${e.id}/status`, { status })
    toast.success(status === 'disabled' ? `"${e.title}" is now hidden from students` : `"${e.title}" restored`)
    await refreshLists()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not update the experiment')
  }
}

const setStatusMany = async (status: 'disabled') => {
  const ids = [...selected]
  try {
    await Promise.all(ids.map(id => axios.put(`${API_BASE}/experiments/${id}/status`, { status })))
    toast.success(`${ids.length} experiment(s) hidden from students`)
    selected.clear()
    await refreshLists()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not update the experiments')
  }
}

const impactText = (e: ExperimentSummary) => {
  const parts: string[] = []
  if (e.assignment_count) parts.push(`it is published to ${e.assignment_count} ${e.assignment_count === 1 ? 'class' : 'classes'}`)
  if (e.attempt_count) parts.push(`${e.attempt_count} student ${e.attempt_count === 1 ? 'attempt' : 'attempts'} exist`)
  const copies = e.copy_ids?.length
    ? ` Teachers' own copies (${e.copy_ids.length}) are not deleted - they will show as separate cards.`
    : ''
  return (parts.length ? ` ${parts.join(' and ').replace(/^./, c => c.toUpperCase())}.` : '') + copies
}

const deleteOne = async (e: ExperimentSummary) => {
  const ok = await confirmDialog.open({
    title: 'Delete experiment',
    message: `Delete "${e.title}"?${impactText(e)} It will disappear for all students, teachers and HODs. Marks already given stay on report cards. This cannot be undone.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!ok) return
  try {
    await axios.delete(`${API_BASE}/experiments/${e.id}`)
    selected.delete(e.id)
    toast.success(`"${e.title}" deleted`)
    await Promise.all([refreshLists(), loadAnalytics()])
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not delete the experiment')
  }
}

const deleteMany = async () => {
  const ids = [...selected]
  if (!ids.length) return
  const ok = await confirmDialog.open({
    title: 'Delete experiments',
    message: `Delete ${ids.length} experiment(s)? They will disappear for all students, teachers and HODs, including every class they were published to. Marks already given stay on report cards. This cannot be undone.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!ok) return
  try {
    const res = await axios.post(`${API_BASE}/experiments/bulk-delete`, { ids })
    toast.success(res.data.message || `${ids.length} experiment(s) deleted`)
    selected.clear()
    await Promise.all([refreshLists(), loadAnalytics()])
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not delete the experiments')
  }
}

const toggleObjectActive = async (o: LabObjectDef) => {
  try {
    await axios.put(`${API_BASE}/objects/${o.id}`, { is_active: !o.is_active })
    o.is_active = !o.is_active
    toast.success(`${o.display_name} ${o.is_active ? 'is available in the lab' : 'is hidden from the lab'}`)
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not update the apparatus')
  }
}

let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(search, (v) => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { expFilters.value.search = v.trim() }, 300)
})
watch(() => [expFilters.value.category, expFilters.value.status, expFilters.value.search], loadExperiments)
watch(activeTab, (tab) => {
  if (tab === 'experiments' && experiments.value.length === 0) loadExperiments()
  if (tab === 'published' && !allLoaded.value) loadAllExperiments()
  if (tab === 'apparatus' && objects.value.length === 0) loadObjects()
})

onMounted(() => {
  loadAnalytics()
  loadObjects()
  if (isHod) loadExperiments()
})
</script>
