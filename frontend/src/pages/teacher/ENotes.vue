<template>
  <div class="w-full">
    <PageHeader title="eNotes" description="Interactive notes your students read page by page - with narration, highlights and progress." icon="document" accent="indigo" :active-filters="activeFilterCount">
      <template #actions>
        <!-- Questions students asked on these eNotes, waiting for an answer -->
        <RouterLink to="/teacher/enote-questions" class="relative inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" title="Questions students asked on your eNotes">
          <AppIcon name="chat" class="w-4 h-4" />
          <span class="hidden sm:inline">Student questions</span>
          <span v-if="waitingQuestions" class="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold leading-[18px] text-center">{{ waitingQuestions > 9 ? '9+' : waitingQuestions }}</span>
        </RouterLink>
        <button type="button" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-200 hover:bg-indigo-50 dark:hover:bg-indigo-900/30" title="eNotes shared by colleagues in your department" @click="showShared = true">
          <AppIcon name="users" class="w-4 h-4" />
          <span class="hidden sm:inline">Shared by colleagues</span>
        </button>
        <button type="button" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 shadow-sm shadow-indigo-500/20" @click="openCreateModal">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
          <span class="hidden sm:inline">New topic</span><span class="sm:hidden">New</span>
        </button>
      </template>
      <template #filters>
        <div class="relative">
          <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"></path></svg>
          <input v-model="search" type="search" placeholder="Search topics" class="w-full md:w-48 pl-8 pr-3 py-2 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
        </div>
        <PickerDropdown v-model="subjectFilter" label="Subject" :options="subjectOptions" align="right" />
      </template>
      <StatStrip v-model="statusFilter" :items="statItems" hide-when-empty />
    </PageHeader>

    <p v-if="assignmentsError" class="mb-4 text-sm text-rose-600 dark:text-rose-300">{{ assignmentsError }}</p>

    <WorkScopeSwitch v-model="view" mine-label="My eNotes" />
    <div v-show="view === 'mine'">
    <Skeleton v-if="loading && !topics.length" variant="cards" :count="6" />

    <EmptyState v-else-if="!topics.length" icon="document" tone="indigo" title="No eNotes yet" message="Write a topic page by page - text, pictures, equations, narration - and your students read it like a book, with their progress tracked.">
      <div class="flex flex-wrap justify-center gap-2">
        <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700" @click="openCreateModal">Create your first topic</button>
        <button type="button" class="px-4 py-2 rounded-xl text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="showShared = true">Copy one from a colleague</button>
      </div>
    </EmptyState>

    <template v-else>
      <!-- Class tabs: one per class (stream and all-streams topics sit under their class) -->
      <nav v-if="classTabs.length > 2" class="flex gap-1.5 mb-4 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-1 [scrollbar-width:none]" aria-label="Classes">
        <button
          v-for="g in classTabs"
          :key="g.name"
          type="button"
          class="flex-shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold border transition-colors"
          :class="activeClassName === g.name
            ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm shadow-indigo-500/20'
            : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:border-indigo-300 dark:hover:border-indigo-700'"
          @click="activeClassName = g.name"
        >
          {{ g.label }}
          <span class="px-1.5 rounded-md text-[11px] font-bold" :class="activeClassName === g.name ? 'bg-white/20' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-300'">{{ g.count }}</span>
        </button>
      </nav>

      <EmptyState v-if="!activeClassTopics.length" compact icon="document" tone="gray" title="No topics match" message="Try another class, subject or status.">
        <button type="button" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300 hover:underline" @click="clearFilters">Clear filters</button>
      </EmptyState>

      <template v-else>
        <div class="flex items-center gap-2 mb-3">
          <label class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400 cursor-pointer select-none">
            <input
              type="checkbox"
              :checked="bulk.allSelected(visibleTopicIds)"
              class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500"
              @change="bulk.toggleAll(visibleTopicIds)"
            >
            Select all
          </label>
        </div>

        <BulkActionBar :count="bulk.selectedCount.value" @clear="bulk.clear()">
          <button class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors" @click="bulkSetStatus('published')">Publish</button>
          <button class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors" @click="bulkSetStatus('draft')">Draft</button>
          <button class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors" @click="bulkSetStatus('archived')">Archive</button>
          <button class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors" @click="bulkExport">Export CSV</button>
          <button class="px-2.5 py-1 min-h-[32px] text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700 transition-colors" @click="bulkDeleteSelected">Delete</button>
        </BulkActionBar>

        <div class="shelf-row flex flex-wrap items-start gap-x-5 gap-y-7">
          <Bookshelf
            v-for="shelf in activeClassSubjectShelves"
            :key="shelf.name"
            :title="shelf.name"
            :count="shelf.books.length"
            spines
          >
            <!-- Arrange: the teacher's own order for this shelf (default: the syllabus order) -->
            <template v-if="shelf.books.length > 1" #actions>
              <button
                type="button"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold border border-gray-200 dark:border-gray-700 bg-white/80 dark:bg-gray-800/80 text-gray-600 dark:text-gray-300 hover:border-indigo-300 hover:text-indigo-700 dark:hover:text-indigo-300"
                title="Choose the order of these topics on the shelf"
                @click="arrangeShelf = shelf"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 4v16m0 0-3-3m3 3 3-3M17 20V4m0 0-3 3m3-3 3 3" /></svg>
                Arrange
              </button>
            </template>
            <!-- A topic duplicated to other streams of this class is one book here (its copies are
                 linked - editing the content updates them all); its card lists every class/stream
                 it's in with each copy's status, and Select/Delete cover all the copies. -->
            <ShelfSlot
              v-for="{ topic, copies } in shelf.books"
              :key="topic.id"
              :label="topic.title"
              :title="`Last edited ${timeAgo(topic.updated_at)} (${formatDate(topic.updated_at)}) - open it and press History to see every change`"
              @open="openBuilder(topic.id)"
            >
              <template #cover="{ size }">
                <ShelfBook flat :size="size"
                variant="notes"
                :title="topic.title"
                :seed="topic.id"
                :label="subjectTag(topic.subject_name, topic.subject_code)"
                :footer="`${topic.total_pages} ${topic.total_pages === 1 ? 'page' : 'pages'}`"
                :cover="parseCoverDesign(topic.cover_design)"
               />
              </template>
              <ShelfBook
                spine-out
                :selected="bulk.allSelected(copies.map(c => c.id))"
                variant="notes"
                :title="topic.title"
                :seed="topic.id"
                :label="subjectTag(topic.subject_name, topic.subject_code)"
                :footer="`${topic.total_pages} ${topic.total_pages === 1 ? 'page' : 'pages'}`"
                :cover="parseCoverDesign(topic.cover_design)"
              >
                <div
                  v-if="openingTopicId === topic.id"
                  class="absolute inset-0 z-20 flex flex-col items-center justify-center gap-1 bg-black/55 text-[11px] font-medium text-white"
                >
                  <svg class="animate-spin h-5 w-5" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                  </svg>
                  Opening...
                </div>
              </ShelfBook>

              <template #details>
                <label class="flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400 cursor-pointer select-none mb-1.5">
                  <input
                    type="checkbox"
                    :checked="bulk.allSelected(copies.map(c => c.id))"
                    @change="bulk.toggleAll(copies.map(c => c.id))"
                    class="w-3.5 h-3.5 rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500"
                  >
                  Select{{ copies.length > 1 ? ` (all ${copies.length} classes)` : '' }}
                </label>
              <div v-if="copies.length === 1" class="flex items-center gap-1.5">
                <span
                  :class="['px-1.5 py-0.5 rounded-full text-[10px] font-semibold', statusChip(topic.status)]"
                >
                  {{ statusLabel(topic.status) }}
                </span>
                <span
                  v-if="topic.content_group_id && linkedTopicCount(topic) > 0"
                  class="px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-50 text-slate-700 dark:bg-slate-900/30 dark:text-slate-300"
                  :title="`Linked to ${linkedTopicCount(topic)} other class/stream cop${linkedTopicCount(topic) === 1 ? 'y' : 'ies'} - editing content here updates them too`"
                >
                  Linked
                </span>
              </div>
              <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white line-clamp-2 leading-snug">{{ topic.title }}</p>
              <p v-if="copies.length === 1" class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ classLabel(topic) }}</p>
              <!-- Duplicated: every class/stream this topic is in, each with its own status -->
              <div v-else class="mt-1">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-700 dark:text-slate-300">Duplicated to {{ copies.length }} classes</p>
                <ul class="mt-1 space-y-0.5 max-h-28 overflow-y-auto">
                  <li v-for="copy in copies" :key="copy.id" class="flex items-center justify-between gap-2 text-[11px] text-gray-600 dark:text-gray-300">
                    <span class="truncate">{{ classLabel(copy) }}</span>
                    <span :class="['flex-shrink-0 px-1.5 py-px rounded-full text-[9px] font-semibold', statusChip(copy.status)]">{{ statusLabel(copy.status) }}</span>
                  </li>
                </ul>
                <!-- some copies still drafts: publish them all in one go -->
                <button
                  v-if="draftCopies(copies).length"
                  type="button"
                  class="mt-1.5 w-full px-2 py-1 rounded-lg text-[11px] font-semibold bg-indigo-600 text-white hover:bg-indigo-700"
                  @click.stop="publishCopies(draftCopies(copies))"
                >
                  Publish {{ draftCopies(copies).length === copies.length ? `in all ${copies.length} classes` : `the ${draftCopies(copies).length} draft${draftCopies(copies).length === 1 ? '' : 's'}` }}
                </button>
              </div>
              <div class="flex items-center -ml-1.5 mt-0.5">
                <button
                  @click.stop="editTopic(topic)"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
                  title="Edit"
                >
                  <svg class="w-4 h-4 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="coverTopic = topic"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center hover:bg-amber-100 dark:hover:bg-amber-900/40 rounded-lg transition-colors"
                  title="Design book cover"
                >
                  <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="openDuplicateModal(topic)"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center hover:bg-indigo-100 dark:hover:bg-indigo-900 rounded-lg transition-colors"
                  title="Duplicate to another class/stream"
                >
                  <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="toggleShare(topic)"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center rounded-lg transition-colors"
                  :class="(topic as any).shared_at ? 'bg-indigo-100 dark:bg-indigo-900/50 hover:bg-indigo-200' : 'hover:bg-indigo-100 dark:hover:bg-indigo-900/40'"
                  :title="(topic as any).shared_at ? 'Shared with your department - click to stop sharing' : 'Share with colleagues in your department'"
                >
                  <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="insightsTopic = topic"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center hover:bg-emerald-100 dark:hover:bg-emerald-900/40 rounded-lg transition-colors"
                  title="Reading insights"
                >
                  <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="deleteBook(copies)"
                  class="p-1.5 min-w-[34px] min-h-[34px] flex items-center justify-center hover:bg-red-100 dark:hover:bg-red-900 rounded-lg transition-colors"
                  title="Delete"
                >
                  <svg class="w-4 h-4 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                  </svg>
                </button>
              </div>
              </template>
            </ShelfSlot>
          </Bookshelf>
        </div>

        <!-- The same topics as a list: how far each class has got, and quick actions -->
        <section class="mt-8">
          <h2 class="text-sm font-bold text-gray-900 dark:text-white mb-2">Who's reading</h2>
          <ul class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
            <li v-for="{ topic, copies } in readingList" :key="topic.id" class="p-3 flex items-center gap-3">
              <button type="button" class="w-10 h-[53px] flex-shrink-0 overflow-hidden rounded-sm" :title="`Open ${topic.title}`" @click="openBuilder(topic.id)">
                <span class="block origin-top-left scale-[0.43] pointer-events-none">
                  <ShelfBook flat size="sm" variant="notes" :title="topic.title" :seed="topic.id" :label="subjectTag(topic.subject_name, topic.subject_code)" :footer="`${topic.total_pages} ${topic.total_pages === 1 ? 'page' : 'pages'}`" :cover="parseCoverDesign(topic.cover_design)" />
                </span>
              </button>
              <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ topic.title }}</p>
                <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                  {{ topic.subject_name }} · {{ copies.length > 1 ? `${copies.length} classes` : classLabel(topic) }} · {{ topic.total_pages }} {{ topic.total_pages === 1 ? 'page' : 'pages' }}
                </p>
                <template v-if="bookReach(copies).audience">
                  <button type="button" class="mt-1 w-full max-w-sm flex items-center gap-2 group/r" title="See who is reading it" @click="readersFor = { topic, copies }">
                    <span class="flex-1 h-1.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                      <span class="block h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500" :style="{ width: bookReach(copies).percent + '%' }"></span>
                    </span>
                    <span class="text-[11px] whitespace-nowrap text-gray-500 dark:text-gray-400 group-hover/r:text-indigo-600 dark:group-hover/r:text-indigo-300">{{ bookReach(copies).readers }}/{{ bookReach(copies).audience }} opened<template v-if="bookReach(copies).finished"> · {{ bookReach(copies).finished }} done</template></span>
                  </button>
                </template>
                <p v-if="copies.length > 1 && draftCopies(copies).length && draftCopies(copies).length < copies.length" class="mt-1 flex items-center gap-2 text-[11px] text-amber-700 dark:text-amber-300">
                  {{ draftCopies(copies).length }} of {{ copies.length }} classes still draft
                  <button type="button" class="font-semibold text-indigo-600 dark:text-indigo-300 hover:underline" @click="publishCopies(draftCopies(copies))">Publish them</button>
                </p>
                <p v-else-if="!bookReach(copies).audience && copies.some(c => c.status === 'published')" class="mt-1 text-[11px] text-gray-400">No students in this class yet</p>
                <p v-else-if="!copies.some(c => c.status === 'published')" class="mt-1 flex items-center gap-2 text-[11px]">
                  <span class="px-1.5 py-0.5 rounded-full font-semibold" :class="statusChip(topic.status)">{{ statusLabel(topic.status) }}</span>
                  <button v-if="topic.status === 'draft'" type="button" class="font-semibold text-indigo-600 dark:text-indigo-300 hover:underline" @click="publishCopies(copies)">Publish</button>
                </p>
              </div>
              <div class="flex items-center flex-shrink-0">
                <button class="p-2 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-900/30" title="Reading insights - page by page" @click="insightsTopic = topic">
                  <AppIcon name="chart" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                </button>
                <button class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700" title="Write / edit pages" @click="openBuilder(topic.id)">
                  <AppIcon name="pencil" class="w-4 h-4 text-gray-500 dark:text-gray-400" />
                </button>
              </div>
            </li>
          </ul>
        </section>
      </template>
    </template>

    </div>
    <DepartmentShelves v-if="view === 'department'" kind="enotes" :items="deptItems" :loading="deptLoading" noun="eNotes" @open="router.push(`/teacher/enotes/preview/${($event as ENoteTopic).id}`)" @edit="openBuilder(($event as ENoteTopic).id)" @remove="deleteBook([$event as ENoteTopic])" />

    <AudiencePanel
      v-if="readersFor"
      :title="readersFor.topic.title"
      :subtitle="`${readersFor.copies.length > 1 ? `${readersFor.copies.length} classes` : classLabel(readersFor.topic)} · ${readersFor.topic.subject_name || ''}`"
      :endpoint="`/api/teacher/enotes/topics/${readersFor.topic.id}/readers?with_copies=1`"
      icon="document"
      verb="read"
      @close="readersFor = null"
    />

    <SharedENotesModal
      v-if="showShared"
      @close="showShared = false"
      @copy="copyFromColleague"
    />

    <ENoteInsightsModal
      v-if="insightsTopic"
      :topic-id="insightsTopic.id"
      @close="insightsTopic = null"
      @open-page="(pageId: number) => router.push(`/teacher/enotes/builder/${insightsTopic!.id}?page=${pageId}`)"
    />

    <ENoteCoverEditor
      v-if="coverTopic"
      :topic="coverTopic"
      @close="coverTopic = null"
      @saved="onCoverSaved"
    />

    <!-- Create/Edit Topic Modal -->
    <div v-if="showTopicModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl md:max-w-3xl max-h-[90vh] flex flex-col">
        <!-- Header -->
        <div class="bg-indigo-600 px-5 sm:px-6 py-5 flex-shrink-0 rounded-t-2xl">
          <div class="flex items-center justify-between gap-4">
            <div class="min-w-0">
              <h3 class="text-xl sm:text-2xl font-bold text-white truncate">
                {{ editingTopic ? 'Edit Topic' : 'Create New Topic' }}
              </h3>
              <p class="text-indigo-100 text-sm mt-1">
                {{ editingTopic ? 'Update this topic\'s details and learning outcomes.' : 'Pick the curriculum path this eNote covers.' }}
              </p>
            </div>
            <button aria-label="Close"
              @click="closeTopicModal"
              class="text-white/80 hover:text-white transition-colors flex-shrink-0"
            >
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>

        <!-- Creating: driven by admin-authored curriculum data, cascading
             Subject -> Academic Year -> Class-Stream -> Term -> Theme/Branch -> Topic. -->
        <form v-if="!editingTopic && useCurriculumWizard" @submit.prevent="saveTopic" class="flex-1 flex flex-col min-h-0">
          <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-6">
            <div>
              <h4 class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wide mb-3 flex items-center">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
                Curriculum Path
              </h4>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Subject *</label>
                  <select aria-label="Subject"
                    v-model="curriculumSelection.subject_id"
                    required
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                    @change="onCurriculumStepChange('subject_id')"
                  >
                    <option value="">Select Subject</option>
                    <option v-for="s in curriculumMeta?.subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
                  </select>
                  <p v-if="curriculumMeta && curriculumMeta.subjects.length === 0" class="text-xs text-red-600 dark:text-red-400 mt-1">
                    No subjects available. Please ensure you are assigned to a department with subjects.
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Academic Year *</label>
                  <select aria-label="Academic Year"
                    v-model="curriculumSelection.academic_year_id"
                    required
                    :disabled="!curriculumSelection.subject_id"
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white disabled:opacity-50"
                    @change="onCurriculumStepChange('academic_year_id')"
                  >
                    <option value="">Select Academic Year</option>
                    <option v-for="y in curriculumMeta?.academic_years" :key="y.id" :value="y.id">{{ y.name }}</option>
                  </select>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class-Stream *</label>
                  <!-- tick one stream, several, or a whole class ("S.5 · all streams"): the eNote goes to each -->
                  <ClassStreamMultiSelect
                    :model-value="streamIds"
                    :options="curriculumMeta?.class_streams ?? []"
                    :disabled="!curriculumSelection.academic_year_id"
                    @update:model-value="setStreams"
                  />
                  <p v-if="streamTargets().length > 1" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Topics follow {{ primaryLabel }}. Each class-stream gets the eNote as a linked copy - an edit in one updates them all.
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Term *</label>
                  <select aria-label="Term"
                    v-model="curriculumSelection.term_id"
                    required
                    :disabled="!curriculumSelection.class_id"
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white disabled:opacity-50"
                    @change="onCurriculumStepChange('term_id')"
                  >
                    <option value="">Select Term</option>
                    <option v-for="t in curriculumMeta?.terms" :key="t.id" :value="t.id">{{ t.name }}</option>
                  </select>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Theme / Branch *</label>
                  <select aria-label="Theme / Branch"
                    v-model="curriculumSelection.theme_branch"
                    required
                    :disabled="!curriculumSelection.term_id"
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white disabled:opacity-50"
                    @change="onCurriculumStepChange('theme_branch')"
                  >
                    <option value="">Select Theme/Branch</option>
                    <option v-for="theme in curriculumMeta?.themes" :key="theme" :value="theme">{{ theme }}</option>
                  </select>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Topic *</label>
                  <select aria-label="Topic"
                    v-model="curriculumSelection.curriculum_topic_id"
                    required
                    :disabled="!curriculumSelection.theme_branch"
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white disabled:opacity-50"
                    @change="onCurriculumTopicChosen"
                  >
                    <option value="">Select Topic</option>
                    <option v-for="t in curriculumMeta?.topics" :key="t.id" :value="t.id">{{ t.topic }}</option>
                  </select>
                </div>
              </div>
            </div>

            <div v-if="curriculumTopicLoading" class="text-sm text-gray-500 dark:text-gray-400">
              Loading topic details...
            </div>

            <template v-if="selectedCurriculumTopic">
              <div>
                <h4 class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wide mb-3 flex items-center">
                  <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                  </svg>
                  eNote Details
                </h4>
                <div class="space-y-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">eNote Title *</label>
                    <input aria-label="eNote Title"
                      v-model="topicForm.title"
                      type="text"
                      required
                      class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                    >
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Competence</label>
                    <p class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-950/40 text-sm text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700">
                      {{ selectedCurriculumTopic.competence }}
                    </p>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Learning Outcomes</label>
                    <ol
                      v-if="selectedCurriculumTopic.learning_outcomes.length"
                      class="space-y-1.5 px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-950/40 border border-gray-200 dark:border-gray-700"
                    >
                      <li
                        v-for="(o, i) in selectedCurriculumTopic.learning_outcomes"
                        :key="i"
                        class="flex items-start gap-2.5 text-sm text-gray-700 dark:text-gray-300"
                      >
                        <span class="mt-0.5 w-5 h-5 rounded-full bg-white dark:bg-gray-700 text-gray-500 dark:text-gray-400 text-[11px] font-semibold flex items-center justify-center flex-shrink-0 border border-gray-200 dark:border-gray-600">
                          {{ i + 1 }}
                        </span>
                        <span class="flex-1 pt-px">{{ o }}</span>
                      </li>
                    </ol>
                    <p v-else class="text-xs text-gray-400">None configured.</p>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Status</label>
                    <select aria-label="Status"
                      v-model="topicForm.status"
                      class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                    >
                      <option value="draft">Draft</option>
                      <option value="published">Published</option>
                      <option value="archived">Archived</option>
                    </select>
                  </div>

                  <WordUploadField v-if="wordAllowed" v-model="wordFile" />
                </div>
              </div>
            </template>

            <div v-else class="text-sm text-gray-500 dark:text-gray-400 py-6 text-center border border-dashed border-gray-200 dark:border-gray-700 rounded-lg">
              Select a Subject, Academic Year, Class-Stream, Term, Theme/Branch, and Topic above to continue.
            </div>

            <!-- Escape hatch: the cascade above only offers combinations an admin has already
                 authored curriculum content for, so a subject/department without full coverage
                 down to the topic level would otherwise leave the teacher stuck with a
                 permanently-disabled Create button and no way to make an eNote at all. -->
            <p class="text-center text-sm">
              <button type="button" @click="skipCurriculumWizard" class="text-indigo-600 dark:text-indigo-400 font-medium hover:underline">
                Can't find your topic here? Create it without linking to the curriculum
              </button>
            </p>
          </div>

          <div class="px-5 sm:px-6 pt-4 flex-shrink-0" v-if="topicSaveError">
            <p class="text-sm text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg px-4 py-2.5">{{ topicSaveError }}</p>
          </div>
          <div class="px-5 sm:px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end gap-3 flex-shrink-0 rounded-b-2xl">
            <button
              type="button"
              @click="closeTopicModal"
              class="w-full sm:w-auto px-6 py-3 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200 font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving || !selectedCurriculumTopic"
              class="btn-primary w-full sm:w-auto shadow-lg shadow-indigo-500/30"
            >
              {{ saving ? 'Saving...' : 'Create Topic' }}
            </button>
          </div>
        </form>

        <!-- Editing an existing topic, or creating one without linking to a curriculum topic
             (the "Can't find your topic here?" escape hatch above): free-form metadata form. -->
        <form v-else @submit.prevent="saveTopic" class="flex-1 flex flex-col min-h-0">
          <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-6">
            <div>
              <h4 class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wide mb-3 flex items-center">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                </svg>
                Topic Details
              </h4>
              <div class="space-y-4">
                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Topic *</label>
                  <input aria-label="Topic"
                    v-model="topicForm.title"
                    type="text"
                    required
                    placeholder="Enter topic..."
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                  >
                </div>

                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Competency</label>
                  <textarea aria-label="Competency"
                    v-model="topicForm.description"
                    rows="3"
                    placeholder="Enter competency..."
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                  ></textarea>
                </div>

                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Learning Outcomes</label>
                  <input aria-label="Learning Outcomes"
                    v-model="learningOutcomeDraft"
                    type="text"
                    placeholder="Type an outcome and press Enter..."
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                    @keydown.enter.prevent="addLearningOutcome"
                  >
                  <ol v-if="topicForm.learning_outcomes.length" class="mt-3 space-y-1.5">
                    <li
                      v-for="(outcome, index) in topicForm.learning_outcomes"
                      :key="index"
                      class="flex items-start gap-2.5 text-sm text-gray-700 dark:text-gray-300"
                    >
                      <span class="mt-0.5 w-5 h-5 rounded-full bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 text-[11px] font-semibold flex items-center justify-center flex-shrink-0">
                        {{ index + 1 }}
                      </span>
                      <span class="flex-1 pt-px">{{ outcome }}</span>
                      <button
                        type="button"
                        @click="removeLearningOutcome(index)"
                        class="p-1 -m-1 text-gray-400 hover:text-red-600 dark:hover:text-red-400 transition-colors flex-shrink-0"
                        title="Remove"
                      >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                      </button>
                    </li>
                  </ol>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Subject *</label>
                    <select aria-label="Subject"
                      v-model="topicForm.subject_id"
                      required
                      class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                      :disabled="!assignments?.subjects || assignments.subjects.length === 0"
                    >
                      <option value="">Select Subject</option>
                      <option v-for="subject in assignments?.subjects" :key="subject.id" :value="subject.id">
                        {{ subject.name }}
                      </option>
                    </select>
                    <p v-if="!assignments?.subjects || assignments.subjects.length === 0" class="text-xs text-red-600 dark:text-red-400 mt-1">
                      No subjects available. Please ensure you are assigned to a department with subjects.
                    </p>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Class *</label>
                    <TeacherClassSelector v-model="topicForm.classTarget" />
                  </div>
                </div>

                <div>
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Status</label>
                  <select aria-label="Status"
                    v-model="topicForm.status"
                    class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all duration-200 dark:bg-gray-700 dark:text-white"
                  >
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="archived">Archived</option>
                  </select>
                </div>

                <!-- once the topic, subject and class are chosen (new topics only) -->
                <WordUploadField v-if="wordAllowed && !editingTopic && topicForm.title.trim() && topicForm.subject_id && (topicForm.classTarget.class_id || topicForm.classTarget.class_group_name)" v-model="wordFile" />
              </div>
            </div>
          </div>

          <div class="px-5 sm:px-6 pt-4 flex-shrink-0" v-if="topicSaveError">
            <p class="text-sm text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg px-4 py-2.5">{{ topicSaveError }}</p>
          </div>
          <div class="px-5 sm:px-6 py-4 bg-gray-50 dark:bg-gray-950 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-end gap-3 flex-shrink-0 rounded-b-2xl">
            <button
              type="button"
              @click="closeTopicModal"
              class="w-full sm:w-auto px-6 py-3 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200 font-medium"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="btn-primary w-full sm:w-auto shadow-lg shadow-indigo-500/30"
            >
              {{ saving ? 'Saving...' : (editingTopic ? 'Update Topic' : 'Create Topic') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Duplicate Topic Modal -->
    <div v-if="showDuplicateModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
          <div>
            <h3 class="text-xl font-semibold text-gray-900 dark:text-white">{{ copyingShared ? 'Copy to my classes' : 'Duplicate Topic' }}</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1 truncate">{{ duplicatingTopic?.title }}</p>
          </div>
          <button aria-label="Close"
            @click="closeDuplicateModal"
            class="p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors flex-shrink-0"
          >
            <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>

        <div class="flex-1 overflow-y-auto p-6">
          <p v-if="copyingShared" class="text-sm text-gray-600 dark:text-gray-400 mb-4">
            Select the class stream(s) to copy this topic and all its pages to. Each copy is created as a
            <span class="font-medium">draft</span> so you can review it before publishing.
          </p>
          <template v-else>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">Select the class stream(s) to copy this topic and all its pages to.</p>
            <!-- published or draft copies: a published topic's copies are published unless the teacher keeps them back -->
            <fieldset class="mb-4">
              <legend class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">The copies will be</legend>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <label
                  v-for="opt in DUPLICATE_STATUS_OPTIONS"
                  :key="opt.value"
                  class="flex items-start gap-2 rounded-xl border px-3 py-2 cursor-pointer"
                  :class="duplicateStatus === opt.value ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30' : 'border-gray-200 dark:border-gray-700 hover:border-indigo-300'"
                >
                  <input v-model="duplicateStatus" type="radio" name="duplicate-status" :value="opt.value" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                  <span>
                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ opt.label }}</span>
                    <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ opt.hint }}</span>
                  </span>
                </label>
              </div>
            </fieldset>
          </template>

          <div v-if="duplicateGroups.length === 0" class="text-sm text-gray-500 dark:text-gray-400 py-4 text-center">
            No classes found in your department.
          </div>

          <!-- two columns of classes; each class's streams as a compact grid of ticks -->
          <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div
              v-for="group in duplicateGroups"
              :key="group.name + group.level"
              class="rounded-xl border p-3"
              :class="groupBlocked(group) && group.streams.every(st => streamHasTopic(group, st.id)) ? 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30' : 'border-gray-200 dark:border-gray-700'"
            >
              <!-- a class or stream that already has this topic can't be given it a second time -->
              <label
                class="flex items-center gap-2 text-sm font-semibold"
                :class="groupBlocked(group) ? 'text-gray-400 dark:text-gray-500 cursor-not-allowed' : 'text-green-700 dark:text-green-400 cursor-pointer'"
                :title="groupBlocked(group) ? groupBlockedReason(group) : undefined"
              >
                <input type="checkbox" :checked="!!duplicateChecked[`all:${group.name}`]" :disabled="groupBlocked(group)" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50" @change="toggleDuplicateGroup(group, ($event.target as HTMLInputElement).checked)">
                <span class="whitespace-nowrap">{{ group.name }} <span class="font-normal">&middot; all streams</span></span>
              </label>
              <p v-if="groupBlocked(group)" class="mt-0.5 pl-6 text-[11px] text-gray-500 dark:text-gray-400">{{ groupBlockedReason(group) }}</p>
              <div class="mt-2 grid grid-cols-4 gap-1.5">
                <label
                  v-for="stream in group.streams"
                  :key="stream.id"
                  class="flex items-center justify-center gap-1 rounded-md border px-1.5 py-1 text-xs font-medium"
                  :class="streamHasTopic(group, stream.id)
                    ? 'border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-900/50 text-gray-400 dark:text-gray-500 cursor-not-allowed'
                    : duplicateChecked[`stream:${stream.id}`]
                      ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-200 cursor-pointer'
                      : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:border-indigo-400 cursor-pointer'"
                  :title="streamHasTopic(group, stream.id) ? `${group.name}-${stream.stream_name} already has this topic` : `${group.name}-${stream.stream_name}`"
                >
                  <input type="checkbox" :checked="!!duplicateChecked[`stream:${stream.id}`]" :disabled="streamHasTopic(group, stream.id)" class="w-3.5 h-3.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50" @change="toggleDuplicateStream(group, stream.id, ($event.target as HTMLInputElement).checked)">
                  {{ stream.stream_name || 'N/A' }}
                </label>
              </div>
            </div>
          </div>
          <p v-if="duplicateGroups.some(g => g.streams.some(st => streamHasTopic(g, st.id)))" class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">Greyed-out streams already have this topic.</p>

          <div v-if="duplicateResult" class="mt-4 p-3 rounded-lg bg-green-50 dark:bg-green-900/20 text-sm text-green-800 dark:text-green-300">
            Created {{ duplicateResult.created }} {{ copyingShared ? 'draft cop' + (duplicateResult.created === 1 ? 'y' : 'ies') + ' in your eNotes' : `${duplicateStatus} cop${duplicateResult.created === 1 ? 'y' : 'ies'}` }}{{ duplicateResult.skipped ? `, skipped ${duplicateResult.skipped}` : '' }}.
            <ul v-if="duplicateResult.reasons.length" class="mt-1 list-disc pl-5 text-xs text-amber-800 dark:text-amber-300">
              <li v-for="r in duplicateResult.reasons" :key="r">{{ r }}</li>
            </ul>
          </div>

          <div class="flex justify-end space-x-3 mt-6">
            <button
              type="button"
              @click="closeDuplicateModal"
              class="px-4 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
            >
              {{ duplicateResult ? 'Close' : 'Cancel' }}
            </button>
            <button
              v-if="!duplicateResult"
              type="button"
              :disabled="duplicating || selectedDuplicateTargetCount === 0"
              @click="confirmDuplicate"
              class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {{ duplicating ? (copyingShared ? 'Copying...' : 'Duplicating...') : `${copyingShared ? 'Copy' : 'Duplicate'} (${selectedDuplicateTargetCount})` }}
            </button>
          </div>
        </div>
      </div>
    </div>
    <ShelfArrangeDialog
      v-if="arrangeShelf"
      :shelf-name="arrangeShelf.name"
      :books="arrangeShelf.books"
      :class-label="classLabel"
      @close="arrangeShelf = null"
      @saved="loadTopics"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import ClassStreamMultiSelect from '@/components/enotes/ClassStreamMultiSelect.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import WorkScopeSwitch from '@/components/teacher/WorkScopeSwitch.vue'
import type { DeptItem } from '@/components/teacher/DepartmentWork.vue'
import DepartmentShelves from '@/components/teacher/DepartmentShelves.vue'
import StatStrip, { type StatItem } from '@/components/ui/StatStrip.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import Skeleton from '@/components/ui/Skeleton.vue'
import PickerDropdown, { type PickerOption } from '@/components/common/PickerDropdown.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import AudiencePanel from '@/components/common/AudiencePanel.vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import type {
  ENoteTopic,
  ENoteDashboardStats,
  ENoteAssignments,
  ENoteTopicForm
} from '@/types/enotes'
import TeacherClassSelector from '@/components/teacher/TeacherClassSelector.vue'
import BulkActionBar from '@/components/common/BulkActionBar.vue'
import Bookshelf from '@/components/library/Bookshelf.vue'
import ENoteCoverEditor from '@/components/enotes/ENoteCoverEditor.vue'
import ENoteInsightsModal from '@/components/enotes/ENoteInsightsModal.vue'
import SharedENotesModal, { type SharedTopic } from '@/components/enotes/SharedENotesModal.vue'
import { parseCoverDesign } from '@/utils/enoteCover'
import { subjectTag } from '@/utils/subjectTag'
import { orderShelves, compareTopics } from '@/utils/shelfOrder'
import ShelfArrangeDialog from '@/components/teacher/ShelfArrangeDialog.vue'
import { timeAgo } from '@/components/dashboard/teacher/time'
import ShelfBook from '@/components/library/ShelfBook.vue'
import ShelfSlot from '@/components/library/ShelfSlot.vue'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import { useBulkSelection } from '@/composables/useBulkSelection'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { downloadBlob } from '@/utils/downloadBlob'
import WordUploadField from '@/components/enotes/WordUploadField.vue'
import { wordImportAllowed, setPendingWordImport } from '@/utils/wordImport'

const toast = useToastStore()
const confirmDialog = useConfirmStore()
const bulk = useBulkSelection<number>()

interface CurriculumMetaOption {
  id: number
  name: string
}

interface CurriculumClassStreamMetaOption {
  id: number
  display_name: string
  /** the class level, e.g. "S.5", and its stream letter, e.g. "A" */
  class_name?: string
  stream_name?: string
}

interface CurriculumTopicMetaOption {
  id: number
  topic: string
}

interface CurriculumMeta {
  subjects: CurriculumMetaOption[]
  academic_years: CurriculumMetaOption[]
  class_streams: CurriculumClassStreamMetaOption[]
  terms: CurriculumMetaOption[]
  themes: string[]
  topics: CurriculumTopicMetaOption[]
}

interface SelectedCurriculumTopic {
  subject_id: number
  class_id: number
  competence: string
  learning_outcomes: string[]
}

const router = useRouter()

const API_BASE = '/api'

const stats = ref<ENoteDashboardStats | null>(null)
const topics = ref<ENoteTopic[]>([])
const assignments = ref<ENoteAssignments | null>(null)
const assignmentsError = ref<string | null>(null)
const loading = ref(false)
const saving = ref(false)
const topicSaveError = ref<string | null>(null)

const statusFilter = usePersistedRef<string | null>('teacher-enotes:status', null)
const subjectFilter = usePersistedRef<string>('teacher-enotes:subject', '')
const search = ref('')

const showTopicModal = ref(false)
const editingTopic = ref<ENoteTopic | null>(null)
// Creating starts in the guided curriculum wizard; a teacher whose department/subject doesn't
// have curriculum content authored all the way down to a topic can switch this off (see
// skipCurriculumWizard) to fall back to the same free-form fields the edit form uses, rather
// than being stuck at a permanently-disabled Create button with no way to make an eNote at all.
const useCurriculumWizard = ref(true)
const learningOutcomeDraft = ref('')
const topicForm = ref<ENoteTopicForm>({
  title: '',
  description: '',
  learning_outcomes: [],
  subject_id: '',
  classTarget: { scope: 'stream', class_id: null, class_group_name: null },
  status: 'draft'
})

// Curriculum-driven "Create New Topic" flow: Subject -> Academic Year -> Class-Stream -> Term ->
// Theme/Branch -> Topic, each option list re-fetched from admin-authored curriculum data scoped
// to the teacher's own department (see Teacher/ENoteCurriculumController::meta()). Only used when
// creating - editing an existing topic keeps the original free-form metadata form below.
const curriculumMeta = ref<CurriculumMeta | null>(null)
const curriculumSelection = ref({
  subject_id: '' as number | '',
  academic_year_id: '' as number | '',
  class_id: '' as number | '',
  term_id: '' as number | '',
  theme_branch: '',
  curriculum_topic_id: '' as number | ''
})
const curriculumTopicLoading = ref(false)
const selectedCurriculumTopic = ref<SelectedCurriculumTopic | null>(null)

// --- the same eNote in several class-streams at once ---
// The Class-Stream field takes ticks. The first ticked stream (in list order) is the primary: it
// drives the curriculum cascade (terms, themes and topics are authored per class-stream) and is the
// topic created first; the others become linked copies of it (as Duplicate does later).
const streamIds = ref<number[]>([])
const streamOptions = computed(() => curriculumMeta.value?.class_streams ?? [])
const levelOf = (c: CurriculumClassStreamMetaOption) => c.class_name || c.display_name.replace(/-[^-]*$/, '')
const primaryLabel = computed(() => streamOptions.value.find(c => c.id === streamIds.value[0])?.display_name ?? '')
const setStreams = (ids: number[]) => {
  streamIds.value = ids
  const primary = ids[0] ?? ''
  // only a change of the primary stream invalidates the curriculum steps after it
  if (primary !== curriculumSelection.value.class_id) {
    curriculumSelection.value.class_id = primary
    onCurriculumStepChange('class_id')
  }
}
/**
 * Where the eNote goes, the primary stream's target first. A whole class ticked becomes one
 * "all streams" target, so every stream of it - including any added later - sees the eNote.
 */
type StreamTarget = { scope: 'stream' | 'all_streams'; class_id: number | null; class_group_name: string | null }
const streamTargets = (): StreamTarget[] => {
  const targets: StreamTarget[] = []
  const levels = [...new Set(streamOptions.value.map(levelOf))]
  for (const level of levels) {
    const streams = streamOptions.value.filter(c => levelOf(c) === level)
    const ticked = streams.filter(c => streamIds.value.includes(c.id))
    if (!ticked.length) continue
    if (ticked.length === streams.length && streams.length > 1) targets.push({ scope: 'all_streams', class_id: null, class_group_name: level })
    else for (const c of ticked) targets.push({ scope: 'stream', class_id: c.id, class_group_name: null })
  }
  const primary = streamIds.value[0]
  const i = targets.findIndex(t => t.class_id === primary || (t.scope === 'all_streams' && streamOptions.value.some(c => c.id === primary && levelOf(c) === t.class_group_name)))
  if (i > 0) targets.unshift(...targets.splice(i, 1))
  return targets
}

const emptyCurriculumSelection = () => ({
  subject_id: '' as number | '',
  academic_year_id: '' as number | '',
  class_id: '' as number | '',
  term_id: '' as number | '',
  theme_branch: '',
  curriculum_topic_id: '' as number | ''
})

const loadCurriculumMeta = async () => {
  try {
    const params: Record<string, string> = {}
    if (curriculumSelection.value.subject_id) params.subject_id = String(curriculumSelection.value.subject_id)
    if (curriculumSelection.value.academic_year_id) params.academic_year_id = String(curriculumSelection.value.academic_year_id)
    if (curriculumSelection.value.class_id) params.class_id = String(curriculumSelection.value.class_id)
    if (curriculumSelection.value.term_id) params.term_id = String(curriculumSelection.value.term_id)
    if (curriculumSelection.value.theme_branch) params.theme_branch = curriculumSelection.value.theme_branch

    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/meta`, { params })
    if (response.data.success) {
      curriculumMeta.value = response.data.data
    }
  } catch (error) {
    console.error('Failed to load curriculum meta:', error)
  }
}

// Changing an earlier cascade step invalidates every step after it (and the chosen topic), since
// those option lists were fetched for the old selection.
const onCurriculumStepChange = async (changedField: 'subject_id' | 'academic_year_id' | 'class_id' | 'term_id' | 'theme_branch') => {
  if (changedField === 'subject_id' || changedField === 'academic_year_id') streamIds.value = []
  if (changedField === 'subject_id') {
    curriculumSelection.value.academic_year_id = ''
    curriculumSelection.value.class_id = ''
    curriculumSelection.value.term_id = ''
    curriculumSelection.value.theme_branch = ''
  } else if (changedField === 'academic_year_id') {
    curriculumSelection.value.class_id = ''
    curriculumSelection.value.term_id = ''
    curriculumSelection.value.theme_branch = ''
  } else if (changedField === 'class_id') {
    curriculumSelection.value.term_id = ''
    curriculumSelection.value.theme_branch = ''
  } else if (changedField === 'term_id') {
    curriculumSelection.value.theme_branch = ''
  }

  curriculumSelection.value.curriculum_topic_id = ''
  selectedCurriculumTopic.value = null
  await loadCurriculumMeta()
}

const onCurriculumTopicChosen = async () => {
  selectedCurriculumTopic.value = null
  if (!curriculumSelection.value.curriculum_topic_id) return

  curriculumTopicLoading.value = true
  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/topics/${curriculumSelection.value.curriculum_topic_id}`)
    if (response.data.success) {
      const data = response.data.data
      selectedCurriculumTopic.value = {
        subject_id: data.subject_id,
        class_id: data.class_id,
        competence: data.competence,
        learning_outcomes: data.learning_outcomes || []
      }
      topicForm.value.title = data.topic
      topicForm.value.description = data.competence
      topicForm.value.learning_outcomes = data.learning_outcomes || []
      topicForm.value.subject_id = String(data.subject_id)
      topicForm.value.classTarget = { scope: 'stream', class_id: data.class_id, class_group_name: null }
    }
  } catch (error) {
    console.error('Failed to load curriculum topic detail:', error)
  } finally {
    curriculumTopicLoading.value = false
  }
}

const addLearningOutcome = () => {
  const text = learningOutcomeDraft.value.trim()
  if (!text) return
  topicForm.value.learning_outcomes.push(text)
  learningOutcomeDraft.value = ''
}

const removeLearningOutcome = (index: number) => {
  topicForm.value.learning_outcomes.splice(index, 1)
}

const statItems = computed<StatItem[]>(() => [
  { label: 'All topics', value: topics.value.length, tone: 'gray' },
  { label: 'Published', value: topics.value.filter(t => t.status === 'published').length, key: 'published', tone: 'emerald' },
  { label: 'Draft', value: topics.value.filter(t => t.status === 'draft').length, key: 'draft', tone: 'amber' },
  { label: 'Archived', value: topics.value.filter(t => t.status === 'archived').length, key: 'archived', tone: 'gray' }
])
const subjectOptions = computed<PickerOption<string>[]>(() => [
  { value: '', label: 'All subjects' },
  ...(assignments.value?.subjects ?? []).map(s => ({ value: String(s.id), label: s.name }))
])
const activeFilterCount = computed(() => (subjectFilter.value ? 1 : 0) + (search.value.trim() ? 1 : 0))

const filteredTopics = computed(() => {
  const q = search.value.trim().toLowerCase()
  return topics.value.filter(topic => {
    const matchesStatus = !statusFilter.value || topic.status === statusFilter.value
    const matchesSubject = !subjectFilter.value || topic.subject_id === parseInt(subjectFilter.value)
    const matchesSearch = !q || [topic.title, topic.description].some(t => (t || '').toLowerCase().includes(q))
    return matchesStatus && matchesSubject && matchesSearch
  })
})

// Count of other loaded topics sharing this one's content_group_id - only a hint for the "Linked"
// badge tooltip, so it can under-count if a sibling isn't on the current page/filter view.
const linkedTopicCount = (topic: ENoteTopic): number => {
  if (!topic.content_group_id) return 0
  return topics.value.filter(t => t.id !== topic.id && t.content_group_id === topic.content_group_id).length
}

const activeClassTopics = computed(() => activeClassName.value === ALL
  ? filteredTopics.value
  : filteredTopics.value.filter(t => classOf(t) === activeClassName.value))
// Inside a class, topics stand on one shelf per subject
// Copies of one topic (linked by content_group_id when it was duplicated to other streams) are one
// book on the shelf: the original (earliest) copy stands for them, `copies` holds them all.
interface TopicBook {
  topic: ENoteTopic
  copies: ENoteTopic[]
}
const toBooks = (list: ENoteTopic[]): TopicBook[] => {
  const books: TopicBook[] = []
  const byGroup = new Map<number, TopicBook>()
  for (const topic of list) {
    const gid = topic.content_group_id
    const existing = gid ? byGroup.get(gid) : undefined
    if (existing) {
      existing.copies.push(topic)
      if (topic.id < existing.topic.id) existing.topic = topic
      continue
    }
    const book = { topic, copies: [topic] }
    books.push(book)
    if (gid) byGroup.set(gid, book)
  }
  books.forEach(book => book.copies.sort((a, b) => classLabel(a).localeCompare(classLabel(b), undefined, { numeric: true })))
  return books
}
const bookCount = (list: ENoteTopic[]) => toBooks(list).length

// One tab per class, then one shelf per subject. A class is always open - the last one used, or
// the first - with "All" beside them.
const ALL = '__all'
const classOf = (topic: ENoteTopic) => topic.class_group_name || topic.class_name || 'Unassigned'
const activeClassName = usePersistedRef<string>('teacher-enotes:class', '')
const classTabs = computed(() => {
  const names = [...new Set(topics.value.map(classOf))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }))
  return [
    { name: ALL, label: 'All classes', count: bookCount(filteredTopics.value) },
    ...names.map(name => ({ name, label: name, count: bookCount(filteredTopics.value.filter(t => classOf(t) === name)) }))
  ]
})
watch(classTabs, (tabs) => {
  if (!topics.value.length) return
  if (!tabs.some(t => t.name === activeClassName.value)) activeClassName.value = tabs[1]?.name ?? ALL
})


// A book's reach adds up its published copies (a duplicated topic is in several classes)
const bookReach = (copies: ENoteTopic[]) => {
  const live = copies.filter(c => c.status === 'published')
  const audience = live.reduce((n, c) => n + Number(c.audience || 0), 0)
  const readers = live.reduce((n, c) => n + Number(c.readers || 0), 0)
  const finished = live.reduce((n, c) => n + Number(c.finished || 0), 0)
  return { audience, readers, finished, percent: audience ? Math.min(100, Math.round((readers / audience) * 100)) : 0 }
}
// Published first, the least-read on top - that's where a nudge helps most
const readingList = computed(() => toBooks(activeClassTopics.value).sort((a, b) => {
  const pa = a.copies.some(c => c.status === 'published') ? 0 : 1
  const pb = b.copies.some(c => c.status === 'published') ? 0 : 1
  return pa - pb || bookReach(a.copies).percent - bookReach(b.copies).percent
}))
const readersFor = ref<TopicBook | null>(null)

const draftCopies = (copies: ENoteTopic[]) => copies.filter(c => c.status === 'draft')
const publishCopies = async (copies: ENoteTopic[]) => {
  try {
    const res = await axios.post(`${API_BASE}/teacher/enotes/topics/bulk-status`, { ids: copies.map(c => c.id), status: 'published' })
    // a class that already has this lesson as another topic is left out (students would see it twice)
    if (res.data?.data?.blocked?.length) toast.warning(res.data.message, 9000)
    else toast.success(`"${copies[0].title}" is now visible to students`)
    await loadTopics()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to publish')
  }
}

const activeClassSubjectShelves = computed(() => {
  const map = new Map<string, ENoteTopic[]>()
  activeClassTopics.value.forEach(topic => {
    const name = topic.subject_name || 'Other'
    if (!map.has(name)) map.set(name, [])
    map.get(name)!.push(topic)
  })
  // Each shelf in topic order (the teacher's own order from Arrange, else the syllabus); a
  // duplicated topic's copies share one place, so the book stands where its first copy sorts
  return orderShelves(Array.from(map, ([name, topics]) => ({ name, topics })), g => g.topics, compareTopics)
    .map(shelf => ({ name: shelf.name, books: toBooks(shelf.topics) }))
})

// the shelf being arranged (ShelfArrangeDialog)
const arrangeShelf = ref<{ name: string; books: TopicBook[] } | null>(null)

const classLabel = (topic: ENoteTopic) => topic.class_group_name
  ? `${topic.class_group_name} (All Streams)`
  : topic.class_stream_name ? `${topic.class_name} - ${topic.class_stream_name}` : (topic.class_name || 'Unassigned')
const statusLabel = (status: string) => status.charAt(0).toUpperCase() + status.slice(1)
const statusChip = (status: string) => status === 'published'
  ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
  : status === 'draft'
    ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200'
    : 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'

// Deleting a duplicated book removes it from every class/stream it's in here
const deleteBook = async (copies: ENoteTopic[]) => {
  if (copies.length === 1) return deleteTopic(copies[0].id)
  const ids = copies.map(c => c.id)
  if (!await confirmDialog.open({
    title: 'Delete topic',
    message: `This topic is in ${copies.length} classes (${copies.map(classLabel).join(', ')}). Delete it from all of them? This cannot be undone.`,
    confirmLabel: 'Delete from all',
    danger: true
  })) return
  try {
    await axios.post(`${API_BASE}/teacher/enotes/topics/bulk-delete`, { ids })
    bulk.clear()
    await loadTopics()
    await loadDashboard()
    toast.success('Topic deleted')
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to delete topic. Please try again.')
  }
}
const visibleTopicIds = computed(() => activeClassTopics.value.map(t => t.id))

const bulkSetStatus = async (status: 'draft' | 'published' | 'archived') => {
  const ids = bulk.selectedArray()
  if (ids.length === 0) return
  try {
    const res = await axios.post(`${API_BASE}/teacher/enotes/topics/bulk-status`, { ids, status })
    if (res.data?.data?.blocked?.length) toast.warning(res.data.message, 9000)
    else toast.success(res.data?.message || `${ids.length} topic(s) updated`)
    bulk.clear()
    await loadTopics()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to update topics')
  }
}

const bulkDeleteSelected = async () => {
  const ids = bulk.selectedArray()
  if (ids.length === 0) return
  if (!await confirmDialog.open({ title: 'Delete topics', message: `Are you sure you want to delete ${ids.length} topic(s)? This cannot be undone.`, confirmLabel: 'Delete', danger: true })) return
  try {
    await axios.post(`${API_BASE}/teacher/enotes/topics/bulk-delete`, { ids })
    toast.success(`${ids.length} topic(s) deleted`)
    bulk.clear()
    await loadTopics()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to delete topics')
  }
}

const bulkExport = async () => {
  const ids = bulk.selectedArray()
  try {
    const response = await axios.post(`${API_BASE}/teacher/enotes/topics/bulk-export`, { ids }, { responseType: 'blob' })
    downloadBlob(response.data, 'enotes.csv')
  } catch (error) {
    toast.error('Failed to export topics')
  }
}

const clearFilters = () => {
  statusFilter.value = null
  subjectFilter.value = ''
  search.value = ''
}

const formatDate = (dateString: string) => {
  const date = new Date(dateString)
  const now = new Date()
  const diffMs = now.getTime() - date.getTime()
  const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24))

  if (diffDays === 0) return 'Today'
  if (diffDays === 1) return 'Yesterday'
  if (diffDays < 7) return `${diffDays} days ago`
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}

const loadDashboard = async () => {
  try {
    loading.value = true
    const response = await axios.get(`${API_BASE}/teacher/enotes/dashboard`)
    if (response.data.success) {
      stats.value = response.data.data
    }
  } catch (error) {
    console.error('Failed to load dashboard:', error)
  } finally {
    loading.value = false
  }
}

const loadTopics = async () => {
  if (view.value === 'department') loadDepartmentWork()
  try {
    loading.value = true
    // This page has no pagination UI - it groups every loaded topic into "Browse by Class" cards
    // client-side, so it must fetch the teacher's full topic list, not just the backend's default
    // first page of 20 (which silently hid classes whose topics fell past that page).
    const params: Record<string, string> = { limit: '1000', with_reach: '1' }

    const response = await axios.get(`${API_BASE}/teacher/enotes/topics`, { params })
    if (response.data.success) {
      topics.value = response.data.data.topics
    }
  } catch (error) {
    console.error('Failed to load topics:', error)
  } finally {
    loading.value = false
  }
}

const loadAssignments = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/assignments`)
    
    if (response.data.success) {
      assignments.value = response.data.data
      assignmentsError.value = null
    } else {
      console.error('Assignments API returned error:', response.data)
      assignmentsError.value = response.data.message || 'Failed to load assignments'
    }
  } catch (error: any) {
    console.error('Failed to load assignments:', error)
    console.error('Error response:', error.response)
    console.error('Error message:', error.message)
    assignmentsError.value = error.response?.data?.message || 'Failed to load assignments. Please ensure you are assigned to a department.'
  }
}

// Starting a topic from a Word document: only where the super admin allows it (Admin > Settings)
const wordAllowed = ref(false)
const wordFile = ref<File | null>(null)

const openCreateModal = () => {
  wordFile.value = null
  editingTopic.value = null
  learningOutcomeDraft.value = ''
  topicForm.value = {
    title: '',
    description: '',
    learning_outcomes: [],
    subject_id: '',
    classTarget: { scope: 'stream', class_id: null, class_group_name: null },
    status: 'draft'
  }
  curriculumSelection.value = emptyCurriculumSelection()
  streamIds.value = []
  selectedCurriculumTopic.value = null
  curriculumMeta.value = null
  topicSaveError.value = null
  useCurriculumWizard.value = true
  showTopicModal.value = true
  loadCurriculumMeta()
}

// Carries over whatever subject/class-stream the teacher had already picked in the cascade (if
// any) rather than making them re-pick it in the free-form fields.
const skipCurriculumWizard = () => {
  if (curriculumSelection.value.subject_id) topicForm.value.subject_id = String(curriculumSelection.value.subject_id)
  if (curriculumSelection.value.class_id) {
    topicForm.value.classTarget = { scope: 'stream', class_id: Number(curriculumSelection.value.class_id), class_group_name: null }
  }
  useCurriculumWizard.value = false
}

const editTopic = (topic: ENoteTopic) => {
  editingTopic.value = topic
  learningOutcomeDraft.value = ''
  topicForm.value = {
    title: topic.title,
    description: topic.description || '',
    learning_outcomes: [...(topic.learning_outcomes || [])],
    subject_id: topic.subject_id.toString(),
    classTarget: topic.class_group_name
      ? { scope: 'all_streams', class_id: null, class_group_name: topic.class_group_name }
      : { scope: 'stream', class_id: topic.class_id, class_group_name: null },
    status: topic.status
  }
  topicSaveError.value = null
  showTopicModal.value = true
}

const closeTopicModal = () => {
  showTopicModal.value = false
  editingTopic.value = null
  learningOutcomeDraft.value = ''
  topicSaveError.value = null
}

const saveTopic = async () => {
  topicSaveError.value = null
  try {
    saving.value = true

    const payload = {
      title: topicForm.value.title,
      description: topicForm.value.description,
      learning_outcomes: topicForm.value.learning_outcomes,
      subject_id: topicForm.value.subject_id,
      status: topicForm.value.status,
      scope: topicForm.value.classTarget.scope,
      class_id: topicForm.value.classTarget.class_id,
      class_group_name: topicForm.value.classTarget.class_group_name
    }

    const isNewTopic = !editingTopic.value
    // the curriculum form can send the eNote to several class-streams at once
    const targets = isNewTopic && useCurriculumWizard.value ? streamTargets() : []
    if (targets.length) Object.assign(payload, targets[0])

    if (editingTopic.value) {
      await axios.put(`${API_BASE}/teacher/enotes/topics/${editingTopic.value.id}`, payload)
    } else {
      const response = await axios.post(`${API_BASE}/teacher/enotes/topics`, payload)
      const newId = response.data?.data?.id
      if (newId && targets.length > 1) {
        // the other streams get linked copies (an edit to one updates them all), with the same status
        try {
          await axios.post(`${API_BASE}/teacher/enotes/topics/${newId}/duplicate`, {
            targets: targets.slice(1),
            status: payload.status === 'published' ? 'published' : 'draft'
          })
          toast.success(`eNote made available in ${targets.length} class-stream groups`)
        } catch (e: any) {
          toast.error(e.response?.data?.message || 'The eNote was created, but not every class-stream could be added. Use Duplicate to add the rest.')
        }
      }
      // Creating a topic on its own leaves it with zero pages - jump straight into the builder
      // so the teacher can start writing right away, instead of landing back on the list with no
      // obvious next step.
      if (isNewTopic && response.data?.data?.id) {
        // the Word document's notes open in the builder, in this topic
        if (wordFile.value && wordAllowed.value) setPendingWordImport(Number(response.data.data.id), wordFile.value)
        wordFile.value = null
        closeTopicModal()
        openBuilder(response.data.data.id)
        return
      }
    }

    closeTopicModal()
    await loadTopics()
    await loadDashboard()
  } catch (error: any) {
    console.error('Failed to save topic:', error)
    // Previously silent on failure - the button looked "broken" because a rejected save (e.g. a
    // validation error) never told the teacher anything went wrong.
    const errors = error.response?.data?.errors
    topicSaveError.value = errors
      ? Object.values(errors).join(' ')
      : (error.response?.data?.message || 'Failed to save topic. Please try again.')
  } finally {
    saving.value = false
  }
}

const deleteTopic = async (id: number) => {
  if (!await confirmDialog.open({ title: 'Delete topic', message: 'Are you sure you want to delete this topic?', confirmLabel: 'Delete', danger: true })) return

  try {
    await axios.delete(`${API_BASE}/teacher/enotes/topics/${id}`)
    await loadTopics()
    await loadDashboard()
    toast.success('Topic deleted')
  } catch (error) {
    console.error('Failed to delete topic:', error)
    toast.error('Failed to delete topic. Please try again.')
  }
}

// The builder route pulls in CKEditor (~1.4MB), so the first click used to sit silently while it
// downloaded and teachers clicked again and again. openingTopicId shows a spinner on the clicked
// card and ignores repeat clicks until the navigation finishes.
const openingTopicId = ref<number | null>(null)

// Book cover designer - saving reloads the list since linked copies in other streams share the cover
const coverTopic = ref<ENoteTopic | null>(null)
// The topic whose reading insights are open
const insightsTopic = ref<ENoteTopic | null>(null)
const onCoverSaved = async () => {
  coverTopic.value = null
  toast.success('Book cover saved')
  await loadTopics()
}
const openBuilder = async (topicId: number) => {
  if (openingTopicId.value !== null) return
  openingTopicId.value = topicId
  try {
    await router.push(`/teacher/enotes/builder/${topicId}`)
  } finally {
    openingTopicId.value = null
  }
}

// Duplicate-to-another-class/stream modal. Reuses assignments.value.classes (already loaded for
// the page filters) grouped the same way TeacherClassSelector groups them, but with checkboxes
// since a topic can be duplicated to more than one target at once.
const showDuplicateModal = ref(false)
const duplicatingTopic = ref<ENoteTopic | null>(null)
const duplicateChecked = ref<Record<string, boolean>>({})
const duplicating = ref(false)
const duplicateResult = ref<{ created: number; skipped: number; reasons: string[] } | null>(null)

interface DuplicateClassGroup {
  name: string
  level: string
  streams: Array<{ id: number; stream_name?: string }>
}

// Only offer classes at the same level as the topic being duplicated - the full assignments
// list spans every level a teacher has curriculum access to in this department (e.g. O-Level
// S.1-S.4 and A-Level S.5-S.6 for the same subject), so without this an O-Level topic's
// duplicate targets would include A-Level streams the note could never actually apply to.
const duplicateGroups = computed<DuplicateClassGroup[]>(() => {
  const sourceLevel = duplicatingTopic.value?.class_level
  const map = new Map<string, DuplicateClassGroup>()
  for (const cls of assignments.value?.classes || []) {
    if (sourceLevel && cls.level !== sourceLevel) continue
    const key = `${cls.name}|${cls.level}`
    if (!map.has(key)) map.set(key, { name: cls.name, level: cls.level, streams: [] })
    map.get(key)!.streams.push(cls)
  }
  return Array.from(map.values())
})

// "All streams" and the stream boxes move together: ticking a class ticks every stream it can
// take; unticking one stream unticks the class; ticking the last free stream ticks the class.
const toggleDuplicateGroup = (group: DuplicateClassGroup, on: boolean) => {
  const next = { ...duplicateChecked.value, [`all:${group.name}`]: on }
  for (const st of group.streams) if (!streamHasTopic(group, st.id)) next[`stream:${st.id}`] = on
  duplicateChecked.value = next
}
const toggleDuplicateStream = (group: DuplicateClassGroup, streamId: number, on: boolean) => {
  const next = { ...duplicateChecked.value, [`stream:${streamId}`]: on }
  next[`all:${group.name}`] = !groupBlocked(group) && group.streams.every(st => next[`stream:${st.id}`])
  duplicateChecked.value = next
}
/** what will be duplicated: a fully ticked class as one "all streams" copy, otherwise each ticked stream */
const duplicateTargets = computed(() => {
  const targets: Array<{ scope: string; class_id: number | null; class_group_name: string | null }> = []
  for (const group of duplicateGroups.value) {
    if (duplicateChecked.value[`all:${group.name}`]) {
      targets.push({ scope: 'all_streams', class_id: null, class_group_name: group.name })
      continue
    }
    for (const stream of group.streams) {
      if (duplicateChecked.value[`stream:${stream.id}`]) targets.push({ scope: 'stream', class_id: stream.id, class_group_name: null })
    }
  }
  return targets
})
const selectedDuplicateTargetCount = computed(() => duplicateTargets.value.length)

// Where the topic being duplicated already is: the topic itself and its linked copies (same
// content_group_id). A stream that has it - directly, or through an "all streams" copy of its
// class - can't be given it again. (Copying a colleague's shared topic starts a new topic, so
// nothing is blocked there.)
const existingCoverage = computed(() => {
  const t = duplicatingTopic.value
  const streams = new Set<number>(), wholeClasses = new Set<string>()
  if (!t || copyingShared.value) return { streams, wholeClasses }
  const members = t.content_group_id ? topics.value.filter(x => x.content_group_id === t.content_group_id) : []
  for (const m of [t, ...members]) {
    if (m.class_group_name) wholeClasses.add(m.class_group_name)
    else if (m.class_id) streams.add(Number(m.class_id))
  }
  return { streams, wholeClasses }
})
const streamHasTopic = (group: DuplicateClassGroup, streamId: number) =>
  existingCoverage.value.wholeClasses.has(group.name) || existingCoverage.value.streams.has(streamId)
/** "All Streams" would give a stream that already has the topic a second copy */
const groupBlocked = (group: DuplicateClassGroup) =>
  existingCoverage.value.wholeClasses.has(group.name) || group.streams.some(st => existingCoverage.value.streams.has(st.id))
const groupBlockedReason = (group: DuplicateClassGroup) =>
  existingCoverage.value.wholeClasses.has(group.name) ? 'already has this topic' : 'some streams already have it'


// ---- Sharing with colleagues ----
const showShared = ref(false)
// The class picker below is copying a colleague's shared topic, not duplicating one of ours
const copyingShared = ref(false)
const copyFromColleague = (shared: SharedTopic) => {
  showShared.value = false
  openDuplicateModal({ id: shared.id, title: shared.title } as ENoteTopic)
  copyingShared.value = true
}
const toggleShare = async (topic: ENoteTopic) => {
  const t = topic as ENoteTopic & { shared_at?: string | null }
  const shared = !t.shared_at
  try {
    const response = await axios.put(`${API_BASE}/teacher/enotes/topics/${t.id}/share`, { shared })
    t.shared_at = shared ? new Date().toISOString() : null
    toast.success(response.data.message || (shared ? 'Shared' : 'No longer shared'))
  } catch (e: any) {
    toast.error(e?.response?.data?.message || 'Could not change sharing')
  }
}

// A published topic's copies are published straight away unless the teacher keeps them as drafts
const DUPLICATE_STATUS_OPTIONS = [
  { value: 'published', label: 'Published', hint: 'Students in those streams can read it now' },
  { value: 'draft', label: 'Draft', hint: 'Hidden from students until you publish it' }
] as const
const duplicateStatus = ref<'published' | 'draft'>('draft')

const openDuplicateModal = (topic: ENoteTopic) => {
  copyingShared.value = false
  duplicatingTopic.value = topic
  duplicateStatus.value = topic.status === 'published' ? 'published' : 'draft'
  duplicateChecked.value = {}
  duplicateResult.value = null
  showDuplicateModal.value = true
}

const closeDuplicateModal = () => {
  showDuplicateModal.value = false
  duplicatingTopic.value = null
}

const confirmDuplicate = async () => {
  if (!duplicatingTopic.value) return

  const targets = duplicateTargets.value
  if (targets.length === 0) return

  duplicating.value = true
  try {
    const response = await axios.post(
      copyingShared.value
        ? `${API_BASE}/teacher/enotes/shared/${duplicatingTopic.value.id}/copy`
        : `${API_BASE}/teacher/enotes/topics/${duplicatingTopic.value.id}/duplicate`,
      copyingShared.value ? { targets } : { targets, status: duplicateStatus.value }
    )
    if (response.data.success) {
      duplicateResult.value = {
        created: response.data.data.created.length,
        skipped: response.data.data.skipped.length,
        reasons: [...new Set<string>((response.data.data.skipped || []).map((s: { message: string }) => s.message).filter((m: string) => m && m !== 'Already has this topic'))]
      }
      await loadTopics()
      await loadDashboard()
    }
  } catch (error) {
    console.error('Failed to duplicate topic:', error)
    const skipped: { message: string }[] = (error as any)?.response?.data?.errors?.skipped || (error as any)?.response?.data?.data?.skipped || []
    const reasons = [...new Set(skipped.map(s => s.message))]
    toast.error(reasons.length ? reasons.join(' ') : ((error as any)?.response?.data?.message || 'Could not duplicate the topic'), 9000)
  } finally {
    duplicating.value = false
  }
}

// How many student questions on these eNotes are waiting for an answer
const waitingQuestions = ref(0)
axios.get('/api/teacher/enote-questions').then(res => { waitingQuestions.value = (res.data.data.questions || []).length }).catch(() => {})


// ---- Mine | Department: the colleagues' work in this department, read only unless the HOD lets
// this teacher edit it (can_edit - see components/teacher/DepartmentWork.vue)
const view = ref<'mine' | 'department'>('mine')
const deptItems = ref<DeptItem[]>([])
const deptLoading = ref(false)
const deptClassLabel = (x: any) => x.class_group_name ? `${x.class_group_name} (all streams)` : x.class_name ? `${x.class_name}${x.class_stream_name ? ` ${x.class_stream_name}` : ''}` : 'Whole department'
const loadDepartmentWork = async () => {
  deptLoading.value = true
  try {
    const rows: any[] = (await axios.get(`${API_BASE}/teacher/enotes/topics`, { params: { scope: 'department', limit: 500 } })).data.data.topics || []
    deptItems.value = rows.map((x: any) => ({
      id: x.id,
      title: x.title,
      owner: x.owner_name || '',
      detail: [x.subject_name, deptClassLabel(x), `${x.total_pages} ${Number(x.total_pages) === 1 ? 'page' : 'pages'}`].filter(Boolean).join(' · '),
      status: x.status,
      canEdit: !!Number(x.can_edit),
      raw: x
    }))
  } catch {
    deptItems.value = []
  } finally {
    deptLoading.value = false
  }
}
watch(view, v => { if (v === 'department') loadDepartmentWork() })

onMounted(async () => {
  // Warm the builder chunk (and the CKEditor bundle it imports) in the background while the
  // teacher is still looking at the list, so opening a topic doesn't wait on the download.
  import('./ENoteBuilder.vue').catch(() => {})

  await Promise.all([
    loadDashboard(),
    loadTopics(),
    loadAssignments(),
    wordImportAllowed().then(v => { wordAllowed.value = v })
  ])
})
</script>
