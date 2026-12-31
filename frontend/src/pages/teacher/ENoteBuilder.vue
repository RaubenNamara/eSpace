<template>
  <div class="h-screen flex flex-col" :class="{ 'enote-maximized': maximized }">
    <!-- Until the topic arrives the header and page list render empty, which read as "nothing
         happened" and had teachers clicking again - show an explicit loading state instead. -->
    <div
      v-if="!topic"
      class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 bg-white dark:bg-gray-900 text-gray-600 dark:text-gray-300"
    >
      <svg class="animate-spin h-8 w-8 text-indigo-600" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
      </svg>
      <p v-if="!topicLoadFailed" class="text-sm">Loading topic...</p>
      <div v-else class="text-center space-y-2">
        <p class="text-sm">Couldn't load this topic. Check your connection.</p>
        <button @click="loadTopic" class="px-3 py-1.5 text-sm rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">Try again</button>
      </div>
    </div>
    <!-- Header hidden: the save state and "Show bar" sit at the far right of the section tabs
         (eNotes ... Item Bank) above; in full screen, where those tabs are hidden, in a slim strip -->
    <Teleport v-if="headerHidden && hubTabsEnd && !maximized" :to="hubTabsEnd">
      <OutcomesButton :outcomes="topicOutcomes" />
      <span v-if="autosaveStatus === 'saving'" class="hidden sm:inline text-xs text-yellow-600 dark:text-yellow-400">Saving...</span>
      <span v-else-if="autosaveStatus === 'error'" class="hidden sm:inline text-xs text-red-600 dark:text-red-400">Not saved</span>
      <span v-else-if="hasUnsavedChanges" class="hidden sm:inline text-xs text-amber-600 dark:text-amber-400">Unsaved changes</span>
      <label
        v-if="topic && wordAllowed"
        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-semibold border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-200 bg-white dark:bg-gray-800 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 whitespace-nowrap"
        :class="importingWord ? 'opacity-60 pointer-events-none' : 'cursor-pointer'"
        title="Bring in notes from a Word document (.docx): they go into this topic, ready to edit"
      >
        <svg class="w-4 h-4" :class="{ 'animate-pulse': importingWord }" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" /></svg>
        <span class="hidden sm:inline">{{ importingWord ? 'Reading...' : 'Import Word' }}</span>
        <input type="file" :accept="WORD_ACCEPT" class="sr-only" :disabled="importingWord" @change="onWordPicked">
      </label>
      <button type="button" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-md ring-2 ring-indigo-200 dark:ring-indigo-800 whitespace-nowrap" title="Show the eNote's top bar (Save draft, Preview, Publish...)" :aria-expanded="false" @click="setHeaderHidden(false)">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path></svg>
        Show bar
      </button>
    </Teleport>
    <div v-if="headerHidden && (!hubTabsEnd || maximized)" class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-3 sm:px-6 py-1 flex items-center justify-between gap-3 text-xs">
      <span class="min-w-0 flex items-center gap-2"><span class="truncate font-semibold text-gray-700 dark:text-gray-200">{{ topic?.title }}</span><OutcomesButton :outcomes="topicOutcomes" /></span>
      <div class="flex items-center gap-3 flex-shrink-0">
        <span v-if="autosaveStatus === 'saving'" class="text-yellow-600 dark:text-yellow-400">Saving...</span>
        <span v-else-if="autosaveStatus === 'error'" class="text-red-600 dark:text-red-400">Not saved</span>
        <span v-else-if="hasUnsavedChanges" class="text-amber-600 dark:text-amber-400">Unsaved changes</span>
        <span v-else class="text-gray-400">Saved</span>
        <button type="button" class="inline-flex items-center gap-1 px-3 py-1 rounded-md font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow" title="Show the top bar" :aria-expanded="false" @click="setHeaderHidden(false)">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path></svg>
          Show bar
        </button>
      </div>
    </div>
    <!-- Header -->
    <div v-if="!headerHidden" class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-3 sm:px-6 py-3 sm:py-4 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2 sm:gap-3">
      <div class="flex items-center gap-2 sm:gap-4 min-w-0">
        <button aria-label="Back"
          @click="goBack"
          class="flex-shrink-0 p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
        >
          <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
          </svg>
        </button>
        <div class="min-w-0">
          <div class="flex items-center gap-2 min-w-0">
            <h1 class="text-base sm:text-xl font-semibold text-gray-900 dark:text-white truncate">{{ topic?.title }}</h1>
            <OutcomesButton :outcomes="topicOutcomes" />
          </div>
          <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-400 truncate">
            {{ topic?.subject_name }}<template v-if="lastEditedLabel"><span class="mx-1 text-gray-300 dark:text-gray-600">·</span><button type="button" class="hover:underline" title="See everything you changed" @click="openHistory">{{ lastEditedLabel }}</button></template>
          </p>
        </div>
      </div>

      <div class="flex items-center justify-between sm:justify-end gap-1.5 sm:gap-3 w-full sm:w-auto">
        <div class="hidden sm:flex items-center space-x-2 text-sm text-gray-600 dark:text-gray-400">
          <span v-if="autosaveStatus === 'saving'" class="text-yellow-600 dark:text-yellow-400">
            <svg class="animate-spin h-4 w-4 inline" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            Saving...
          </span>
          <span v-else-if="autosaveStatus === 'error'" class="text-red-600 dark:text-red-400">
            Not saved
          </span>
          <span v-else-if="hasUnsavedChanges" class="text-amber-600 dark:text-amber-400">
            Unsaved changes
          </span>
          <span v-else-if="autosaveStatus === 'saved'" class="text-green-600 dark:text-green-400">
            Saved
          </span>
          <span v-else class="text-gray-400">
            All changes saved
          </span>
        </div>

        <!-- Explicit save (also Ctrl/Cmd+S). Pages autosave too, but a teacher about to Preview wants
             to know their latest edit is in - this reads the editor directly, skipping its debounce. -->
        <button
          v-if="currentPage"
          @click="saveDraft"
          :disabled="autosaveStatus === 'saving'"
          class="px-2.5 sm:px-4 py-2 rounded-lg transition-colors flex items-center gap-1.5 sm:gap-2 disabled:opacity-60"
          :class="hasUnsavedChanges || autosaveStatus === 'error'
            ? 'bg-indigo-600 text-white hover:bg-indigo-700'
            : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600'"
          title="Save draft (Ctrl+S)"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path>
          </svg>
          <span class="hidden sm:inline">{{ autosaveStatus === 'saving' ? 'Saving...' : 'Save draft' }}</span>
        </button>

        <button
          @click="showPagesPanel = !showPagesPanel"
          class="p-2 rounded-lg transition-colors"
          :class="showPagesPanel ? 'bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 hover:bg-gray-200 dark:hover:bg-gray-600'"
          :title="showPagesPanel ? 'Hide Pages panel' : 'Show Pages panel'"
        >
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
          </svg>
        </button>
        <button
          @click="showSettingsPanel = !showSettingsPanel"
          class="p-2 rounded-lg transition-colors"
          :class="showSettingsPanel ? 'bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 hover:bg-gray-200 dark:hover:bg-gray-600'"
          :title="showSettingsPanel ? 'Hide Page Settings panel' : 'Show Page Settings panel'"
        >
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
          </svg>
        </button>

        <!-- notes already written in Word, into this topic (where the super admin allows it) -->
        <label
          v-if="topic && wordAllowed"
          class="px-2.5 sm:px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors flex items-center gap-1.5 sm:gap-2"
          :class="importingWord ? 'opacity-60 pointer-events-none' : 'cursor-pointer'"
          title="Bring in notes from a Word document (.docx): they go on a new page after this one, ready to edit"
        >
          <svg v-if="importingWord" class="animate-spin w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
          <svg v-else class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4" /></svg>
          <span class="hidden sm:inline">{{ importingWord ? 'Reading...' : 'Import Word' }}</span>
          <input type="file" :accept="WORD_ACCEPT" class="sr-only" :disabled="importingWord" @change="onWordPicked">
        </label>

        <button
          v-if="topic"
          type="button"
          @click="openHistory"
          class="px-2.5 sm:px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors flex items-center gap-1.5 sm:gap-2"
          title="Every save, drafts included - and deleted pages, ready to bring back"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
          </svg>
          <span class="hidden sm:inline">History</span>
        </button>

        <!-- Full screen: the builder takes the whole screen (Tusome's menus hidden); Esc or this
             button brings them back -->
        <button
          type="button"
          @click="toggleMaximized"
          class="p-2 rounded-lg transition-colors bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
          :class="{ 'bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-300': maximized }"
          :title="maximized ? 'Exit full screen' : 'Full screen'"
          :aria-pressed="maximized"
        >
          <svg v-if="!maximized" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"></path></svg>
          <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"></path></svg>
        </button>

        <button
          @click="openPreview"
          class="px-2.5 sm:px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors flex items-center gap-1.5 sm:gap-2"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
          </svg>
          <span class="hidden sm:inline">Preview</span>
        </button>

        <button
          v-if="topic"
          @click="showCoverEditor = true"
          class="px-2.5 sm:px-4 py-2 bg-amber-50 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300 rounded-lg hover:bg-amber-100 dark:hover:bg-amber-900/50 transition-colors flex items-center gap-1.5 sm:gap-2"
          title="Design how this topic's book looks on the students' shelf"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
          </svg>
          <span class="hidden sm:inline">Book cover</span>
        </button>

        <button
          @click="publishTopic"
          :disabled="topic?.status === 'published'"
          class="px-2.5 sm:px-4 py-2 text-sm sm:text-base bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        >
          {{ topic?.status === 'published' ? 'Published' : 'Publish' }}
        </button>

        <!-- Hide this bar for more writing room -->
        <button
          type="button"
          @click="setHeaderHidden(true)"
          class="p-2 rounded-lg transition-colors bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
          title="Hide this bar"
          aria-label="Hide this bar"
          :aria-expanded="true"
        >
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"></path></svg>
        </button>
      </div>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex overflow-hidden">
      <!-- Left Sidebar - Pages: a full-screen overlay below lg (three fixed-width columns would
           never fit a phone screen), a static column at lg+ where there's room for all three. -->
      <div v-if="showPagesPanel" class="fixed inset-0 z-40 lg:static lg:z-auto w-full lg:w-64 bg-white dark:bg-gray-800 border-r border-gray-200 dark:border-gray-700 flex flex-col">
        <div class="p-4 border-b border-gray-200 dark:border-gray-700">
          <div class="flex items-center justify-between">
            <h2 class="font-semibold text-gray-900 dark:text-white">Pages</h2>
            <div class="flex items-center gap-1">
              <button
                @click="addPage"
                class="p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded transition-colors"
                title="Add Page"
              >
                <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
              </button>
              <button
                @click="showPagesPanel = false"
                class="lg:hidden p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded transition-colors"
                title="Close"
              >
                <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
              </button>
            </div>
          </div>
        </div>

        <div class="flex-1 overflow-y-auto p-2">
          <div
            v-for="(page, index) in pages"
            :key="page._key"
            draggable="true"
            @dragstart="onDragStart(index)"
            @dragover.prevent="onDragOver"
            @drop="onDrop(index)"
            @dragend="onDragEnd"
            @click="selectPage(page.id)"
            :class="[
              'p-3 rounded-lg cursor-pointer transition-colors mb-1',
              currentPage?.id === page.id
                ? 'bg-indigo-100 dark:bg-indigo-900 border border-indigo-300 dark:border-indigo-700'
                : 'hover:bg-gray-100 dark:hover:bg-gray-700',
              draggedIndex === index ? 'opacity-50' : ''
            ]"
          >
            <div class="flex items-center justify-between">
              <div class="flex items-center flex-1 min-w-0">
                <svg class="w-4 h-4 text-gray-400 mr-2 cursor-move" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"></path>
                </svg>
                <div class="flex-1 min-w-0">
                  <p class="text-sm font-medium text-gray-900 dark:text-white truncate">
                    Page {{ page.order_number }}<span v-if="page.flows_on" class="ml-1 text-[10px] font-normal text-gray-500 dark:text-gray-400">continued</span>
                  </p>
                  <p class="text-xs text-gray-500 dark:text-gray-400 truncate">
                    {{ getPageWordCount(page.content) }} words<template v-if="page.updated_at"> · {{ timeAgo(page.updated_at) }}</template>
                  </p>
                </div>
              </div>
              <div class="flex items-center space-x-1 ml-2">
                <button
                  @click.stop="movePageUp(index)"
                  :disabled="index === 0"
                  class="p-1 hover:bg-gray-200 dark:hover:bg-gray-600 rounded transition-colors disabled:opacity-30 disabled:cursor-not-allowed"
                  title="Move Up"
                >
                  <svg class="w-3 h-3 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                  </svg>
                </button>
                <button
                  @click.stop="movePageDown(index)"
                  :disabled="index === pages.length - 1"
                  class="p-1 hover:bg-gray-200 dark:hover:bg-gray-600 rounded transition-colors disabled:opacity-30 disabled:cursor-not-allowed"
                  title="Move Down"
                >
                  <svg class="w-3 h-3 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                  </svg>
                </button>
                <button
                  @click.stop="insertPageAfter(page)"
                  class="p-1 hover:bg-gray-200 dark:hover:bg-gray-600 rounded transition-colors"
                  title="Insert a blank page after this one"
                >
                  <svg class="w-3 h-3 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                  </svg>
                </button>
                <button
                  @click.stop="duplicatePage(page.id)"
                  class="p-1 hover:bg-gray-200 dark:hover:bg-gray-600 rounded transition-colors"
                  title="Duplicate"
                >
                  <svg class="w-3 h-3 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                  </svg>
                </button>
                <button
                  @click.stop="deletePage(page.id)"
                  class="p-1 hover:bg-red-100 dark:hover:bg-red-900 rounded transition-colors"
                  title="Delete"
                >
                  <svg class="w-3 h-3 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                  </svg>
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="p-4 border-t border-gray-200 dark:border-gray-700 space-y-2">
          <button
            @click="addPage"
            class="btn-primary w-full text-sm flex items-center justify-center space-x-2"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Add New Page</span>
          </button>
          <!-- the whole topic as a PDF, page by page as students see it -->
          <button
            type="button"
            :disabled="downloadingPdf || !pages.length"
            class="w-full text-sm flex items-center justify-center gap-2 px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-60"
            @click="downloadChapter"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v11m0 0l-4-4m4 4l4-4M5 19h14"></path></svg>
            <span>{{ downloadingPdf ? 'Making the PDF...' : 'Download chapter (PDF)' }}</span>
          </button>
        </div>
      </div>

      <!-- Main Editor: like Word - the ribbon on top, the pages below as sheets on a desk. Every page
           is the reader's own page (assets/enote-sheet.css), so what is written here is laid out
           exactly as students, HODs and admins see it. One editor moves into the page being
           written (see the Teleport below); writing that runs past the foot of a page carries on
           at the top of the next one (see "Pages that flow on"). -->
      <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        <div ref="ribbonHostRef" class="enote-ribbon-host flex-shrink-0"></div>

        <div
          v-if="currentPage && (legacyLong.has(currentPage._key) || stuckKey === currentPage._key)"
          class="flex-shrink-0 flex flex-wrap items-center gap-x-3 gap-y-1.5 px-3 sm:px-4 py-2 text-xs sm:text-sm border-b bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200"
        >
          <template v-if="stuckKey === currentPage._key">
            <span class="flex-1 min-w-0">The first item on this page is taller than a whole page, so it cannot move on. Make it smaller (drag a picture's corner) so students don't have to scroll.</span>
          </template>
          <template v-else>
            <span class="flex-1 min-w-0">This page is longer than one book page, so students scroll to read the rest. It was written before pages flowed on.</span>
            <button type="button" class="flex-shrink-0 px-2.5 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white font-medium" @click="spreadLongPage">Move the rest onto the next page</button>
          </template>
        </div>

        <div ref="deskRef" class="enote-desk flex-1 overflow-auto" :class="{ 'is-notebook': isNotebook, 'is-all-selected': allSelected }">
          <div v-if="currentPage" class="enote-desk-pages" :style="{ zoom: deskZoom }">
            <template v-for="(page, index) in pages" :key="page._key">
              <div class="enote-desk-gap" :class="{ 'is-first': index === 0 }">
                <button
                  v-if="index > 0"
                  type="button"
                  class="enote-insert-btn"
                  title="Insert a blank page here"
                  @mousedown.prevent
                  @click="insertPageAfter(pages[index - 1])"
                >
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
                  Insert page
                </button>
                <span v-if="page.flows_on" class="enote-flow-tag">continues page {{ index }}</span>
              </div>
              <div
                class="enote-desk-page enote-paper"
                :class="{ 'paper-white': topic?.page_style === 'white', 'is-current': page === currentPage, 'is-hidden-page': !page.is_active, 'is-long': longKeys.has(page._key) }"
                @mousedown="onSheetMouseDown(page, $event)"
              >
                <div :ref="el => setSheetRef(page._key, el)" class="enote-page-inner enote-sheet">
                  <div class="enote-fit">
                    <h2 v-if="hasMeaningfulPageTitle(page.title)" class="paper-title">{{ page.title }}</h2>
                    <div class="prose dark:prose-invert max-w-none enote-doc" :class="{ 'notebook-paper rounded-lg': isNotebook }">
                      <div v-if="page === currentPage" :id="editSlotId(page)" class="enote-edit-slot"></div>
                      <div v-else v-html="formatSheetContent(page.content)"></div>
                    </div>
                  </div>
                  <!-- the reader's footer line (without the running title here): the writing ends where it does there -->
                  <div class="enote-page-footer">
                    <div class="enote-footer-tools">
                      <span v-if="page.lab_experiment" class="enote-lab-btn" :title="page.lab_experiment.title"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 3h6M10 3v6l-5.5 9.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7.5 15h9"></path></svg><span>Lab</span></span>
                    </div>
                    <span class="enote-footer-title"></span>
                    <span class="flex-shrink-0">{{ index + 1 }}</span>
                  </div>
                  <div class="enote-page-end" :style="{ top: `${pageEndTop}px` }"><span>Page ends here</span></div>
                </div>
                <span v-if="!page.is_active" class="enote-hidden-tag">Hidden from students</span>
              </div>
              <!-- This page's own tools, under it like a tab: its Learning Outcome Assessment, the
                   topic's AOI, and the Virtual Lab experiment students open from this page -->
              <div class="enote-page-bar" :style="{ zoom: 1 / deskZoom, width: `${ENOTE_PAGE_W * deskZoom}px` }" @mousedown.stop>
                <button
                  v-if="!topic?.curriculum_topic_id"
                  type="button"
                  class="enote-bar-btn"
                  title="Link this topic to the curriculum first: a Learning Outcome Assessment needs its outcomes"
                  @click="openCurriculumLinkModal"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg><span>LO</span></button>
                <button
                  v-else-if="!page.linked_assignment"
                  type="button"
                  class="enote-bar-btn is-lo"
                  title="Create a Learning Outcome Assessment for this page (students get it when they finish the page)"
                  @click="openLoaFor(page)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg><span>LO</span></button>
                <button
                  v-else
                  type="button"
                  class="enote-bar-btn is-lo is-set"
                  :title="page.linked_assignment.learning_outcome_label || 'Edit this page\'s Learning Outcome Assessment'"
                  @click="router.push(`/teacher/assignments/${page.linked_assignment!.id}/edit`)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg><span>LO</span></button>

                <button
                  v-if="!topic?.linked_assignment"
                  type="button"
                  class="enote-bar-btn is-aoi"
                  title="Create the topic's AOI (Activity of Integration) Assessment, given at the end of the topic"
                  @click="openAoiFor(page)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg><span>AOI</span></button>
                <button
                  v-else
                  type="button"
                  class="enote-bar-btn is-aoi is-set"
                  title="Edit the topic's AOI Assessment"
                  @click="router.push(`/teacher/assignments/${topic!.linked_assignment!.id}/edit`)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg><span>AOI</span></button>

                <button
                  type="button"
                  class="enote-bar-btn is-lab"
                  :class="{ 'is-set': page.lab_experiment }"
                  :title="page.lab_experiment ? `Students open &quot;${page.lab_experiment.title}&quot; from this page. Click to change it.` : 'Link a Virtual Lab experiment to this page'"
                  @click="openLabPicker(page)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 3h6M10 3v6l-5.5 9.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7.5 15h9"></path></svg><span>Lab</span><svg v-if="page.lab_experiment" class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg></button>

                <button
                  type="button"
                  class="enote-bar-btn is-sim"
                  :class="{ 'is-set': simIdsIn(page.content || '').length }"
                  :title="simIdsIn(page.content || '').length ? 'The simulations on this page: size, version, take off' : 'Insert a working simulation from your Simulation Studio into this page'"
                  @click="openSimFor(page)"
                ><svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2"></rect><path stroke-linecap="round" d="M12 4v4l3.5 4.5M8 21h8"></path></svg><span>Sim<template v-if="simIdsIn(page.content || '').length"> ({{ simIdsIn(page.content || '').length }})</template></span></button>
              </div>
            </template>
            <div class="enote-desk-gap is-last">
              <button type="button" class="enote-insert-btn is-shown" title="Add a page at the end" @mousedown.prevent @click="insertPageAfter(pages[pages.length - 1])">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
                Add page
              </button>
            </div>
          </div>

          <div v-else class="flex items-center justify-center h-full">
            <div class="text-center">
              <svg class="w-16 h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
              </svg>
              <p class="text-gray-600 dark:text-gray-400 mb-4">No page selected</p>
              <button
                @click="addPage"
                class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors"
              >
                Create First Page
              </button>
            </div>
          </div>
        </div>

        <!-- Status bar, as at the foot of Word's window: where you are, and the page zoom -->
        <div v-if="currentPage" class="enote-statusbar flex-shrink-0">
          <span v-if="allSelected" class="truncate" role="status">All {{ pages.length }} pages selected</span>
          <span v-else class="truncate">Page {{ currentIndex + 1 }} of {{ pages.length }}<span class="hidden sm:inline"> · {{ getPageWordCount(currentPage.content) }} words</span></span>
          <div class="flex items-center gap-1">
            <button type="button" class="enote-sb-btn" :disabled="currentIndex <= 0" title="Previous page (Page Up)" @click="previousPage">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
            </button>
            <button type="button" class="enote-sb-btn" :disabled="currentIndex >= pages.length - 1" title="Next page (Page Down)" @click="nextPage">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
            </button>
            <span class="w-px h-4 bg-gray-300 dark:bg-gray-600 mx-1"></span>
            <button type="button" class="enote-sb-btn" title="Zoom out" @click="stepZoom(-1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path></svg>
            </button>
            <button type="button" class="enote-sb-zoom" title="Fit the page to the window" @click="fitZoom">{{ Math.round(deskZoom * 100) }}%</button>
            <button type="button" class="enote-sb-btn" title="Zoom in" @click="stepZoom(1)">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            </button>
          </div>
        </div>
      </div>

      <!-- Right Sidebar - Settings: same full-screen-overlay-below-lg treatment as Pages. -->
      <div v-if="showSettingsPanel" class="fixed inset-0 z-40 lg:static lg:z-auto w-full lg:w-72 bg-white dark:bg-gray-800 border-l border-gray-200 dark:border-gray-700 p-4 sm:p-6 overflow-y-auto">
        <div class="flex items-center justify-between mb-4">
          <h2 class="font-semibold text-gray-900 dark:text-white">Page Settings</h2>
          <button
            @click="showSettingsPanel = false"
            class="lg:hidden p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded transition-colors"
            title="Close"
          >
            <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>

        <div v-if="currentPage" class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Page Order</label>
            <input aria-label="Page Order"
              :value="currentPage.order_number"
              type="number"
              disabled
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 cursor-not-allowed"
            >
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
              Drag pages in the sidebar to reorder
            </p>
          </div>

          <div>
            <label class="flex items-center space-x-2 cursor-pointer">
              <input
                v-model="currentPage.is_active"
                @change="scheduleAutosave"
                type="checkbox"
                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
              >
              <span class="text-sm text-gray-700 dark:text-gray-300">Active</span>
            </label>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
              Only active pages are visible to students
            </p>
          </div>

          <PagePracticeLinks v-if="topic && currentPage.id > 0" :page-id="currentPage.id" :subject-id="topic.subject_id ?? null" allow-assess @assess="useItemAsAssessment" />

          <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Statistics</h3>
            <div class="space-y-2 text-sm">
              <div class="flex justify-between">
                <span class="text-gray-600 dark:text-gray-400">Word Count</span>
                <span class="text-gray-900 dark:text-white">{{ getPageWordCount(currentPage.content) }}</span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-600 dark:text-gray-400">Character Count</span>
                <span class="text-gray-900 dark:text-white">{{ currentPage.content.length }}</span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-600 dark:text-gray-400">Reading Time</span>
                <span class="text-gray-900 dark:text-white">{{ getReadingTime(currentPage.content) }} min</span>
              </div>
            </div>
          </div>

          <NarrationControls
            v-if="topic && currentPage.id > 0"
            :topic-id="topic.id"
            :page-id="currentPage.id"
            :narration-voice="topic.narration_voice ?? null"
            :narrations="currentPage.narrations || []"
            @voice-changed="onNarrationVoiceChanged"
            @narration-generated="onNarrationGenerated"
          />

          <!-- How the pages look to students: the printed book, or a handwritten-style notebook -->
          <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">How students see the pages</h3>
            <div class="grid grid-cols-3 gap-2">
              <button
                v-for="opt in PAGE_STYLES"
                :key="opt.value"
                type="button"
                class="rounded-xl border p-1.5 text-left transition-colors"
                :class="(topic?.page_style || 'book') === opt.value ? 'border-indigo-500 ring-2 ring-indigo-100 dark:ring-indigo-900/40' : 'border-gray-200 dark:border-gray-700 hover:border-gray-300'"
                :aria-pressed="(topic?.page_style || 'book') === opt.value"
                @click="setPageStyle(opt.value)"
              >
                <span class="block h-14 rounded-lg overflow-hidden text-[9px] leading-[0.7rem]" :class="opt.value === 'notebook' ? 'nb-swatch' : [opt.value === 'white' ? 'bg-[#ffffff] ring-1 ring-inset ring-gray-200 dark:ring-gray-700' : 'bg-[#fbf6ec]', 'dark:bg-gray-900 p-1.5 font-serif text-gray-700 dark:text-gray-300']">
                  <span class="block" :class="opt.value === 'notebook' ? 'text-[#1d4ed8] dark:text-[#93c5fd]' : 'font-bold'">What is an array?</span>
                  <span class="block">A list of items in order.</span>
                  <span class="block">Each has an index.</span>
                </span>
                <span class="mt-1 block text-xs font-semibold text-gray-800 dark:text-gray-100">{{ opt.label }}</span>
              </button>
            </div>
            <p class="mt-1.5 text-[11px] text-gray-500 dark:text-gray-400">The editor shows the same look while you write.</p>
          </div>

          <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Topic Info</h3>
            <div class="space-y-2 text-sm">
              <div class="flex justify-between">
                <span class="text-gray-600 dark:text-gray-400">Total Pages</span>
                <span class="text-gray-900 dark:text-white">{{ pages.length }}</span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-600 dark:text-gray-400">Status</span>
                <span
                  :class="[
                    'px-2 py-0.5 rounded-full text-xs',
                    topic?.status === 'published' ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' :
                    topic?.status === 'draft' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' :
                    'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
                  ]"
                >
                  {{ topic?.status }}
                </span>
              </div>
            </div>
          </div>

          <!-- One-time link from this eNote topic to the admin-authored curriculum bank, so the
               LO button below knows this topic's outcomes. -->
          <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Curriculum Link</h3>
            <div v-if="topic?.curriculum_topic_id" class="space-y-1.5">
              <p v-if="linkedCurriculumTopic" class="text-xs text-gray-500 dark:text-gray-400">{{ linkedCurriculumTopic.theme_branch }}</p>
              <p v-if="linkedCurriculumTopic" class="text-sm text-gray-900 dark:text-white font-medium">{{ linkedCurriculumTopic.topic }}</p>
              <button @click="openCurriculumLinkModal" class="text-xs text-indigo-600 dark:text-indigo-400 hover:underline">Change Link</button>
            </div>
            <div v-else class="space-y-2">
              <p class="text-xs text-gray-500 dark:text-gray-400">Link to the curriculum bank to enable Learning Outcome Assessments on this topic's pages.</p>
              <button @click="openCurriculumLinkModal" class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">Link to Curriculum</button>
            </div>
          </div>

        </div>

        <div v-else class="text-center text-gray-500 dark:text-gray-400 text-sm">
          Select a page to view settings
        </div>
      </div>
    </div>

    <!-- Virtual Lab experiment for a page -->
    <div
      v-if="labPicker"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
      @click.self="labPicker = null"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col max-h-[85vh]">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Virtual Lab for page {{ labPicker.page.order_number }}</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Students get a Lab button at the foot of this page that opens the experiment set for their class.</p>
        </div>
        <div class="p-4 space-y-3 overflow-y-auto">
          <input
            v-model="labPicker.search"
            type="search"
            placeholder="Search experiments"
            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
          >
          <p v-if="labPicker.loading" class="text-sm text-gray-500 dark:text-gray-400">Loading experiments...</p>
          <p v-else-if="labPicker.error" class="text-sm text-red-600 dark:text-red-400">{{ labPicker.error }}</p>
          <div v-else-if="!labPickerList.length" class="text-sm text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-900/40 rounded-lg p-3">
            <template v-if="labPicker.search">No experiment matches "{{ labPicker.search }}".</template>
            <template v-else>No Virtual Lab experiment is available to your department yet. Make one in the Virtual Lab, or ask the admin to share library experiments with your department.</template>
            <button type="button" class="mt-2 block text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline" @click="router.push('/teacher/virtual-lab')">Open the Virtual Lab</button>
          </div>
          <div v-else class="space-y-1.5">
            <button
              v-for="exp in labPickerList"
              :key="exp.id"
              type="button"
              class="w-full text-left px-3 py-2 rounded-lg border transition-colors"
              :class="labPicker.page.lab_experiment?.id === exp.id
                ? 'border-emerald-400 bg-emerald-50 dark:bg-emerald-900/20 dark:border-emerald-700'
                : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700'"
              :disabled="labPicker.saving"
              @click="linkLab(exp.id)"
            >
              <span class="block text-sm font-medium text-gray-900 dark:text-white truncate">{{ exp.title }}</span>
              <span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">
                {{ [exp.subject_name, exp.category, Number(exp.is_template) ? 'Department library' : 'Your experiment'].filter(Boolean).join(' · ') }}
              </span>
            </button>
          </div>
        </div>
        <div class="flex gap-3 p-4 border-t border-gray-200 dark:border-gray-700">
          <button
            v-if="labPicker.page.lab_experiment"
            type="button"
            class="px-3 py-2 text-sm font-medium text-red-600 dark:text-red-400 rounded-xl hover:bg-red-50 dark:hover:bg-red-900/20"
            :disabled="labPicker.saving"
            @click="linkLab(null)"
          >Remove link</button>
          <button
            type="button"
            class="ml-auto px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600"
            @click="labPicker = null"
          >Close</button>
        </div>
      </div>
    </div>

    <!-- One-time curriculum link modal -->
    <div
      v-if="showCurriculumLinkModal"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
      @click.self="showCurriculumLinkModal = false"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Link to Curriculum</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">One-time setup - after linking, every page in this topic can quick-create a Learning Outcome Assessment from this topic's own outcomes.</p>
        </div>
        <div class="p-5 space-y-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Academic Year</label>
              <select aria-label="Academic Year"
                v-model="curriculumLinkSelection.academic_year_id"
                @change="onCurriculumLinkStepChange('academic_year_id')"
                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
              >
                <option value="">Select year</option>
                <option v-for="y in curriculumMeta?.academic_years" :key="y.id" :value="y.id">{{ y.name }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Term</label>
              <select aria-label="Term"
                v-model="curriculumLinkSelection.term_id"
                :disabled="!curriculumLinkSelection.academic_year_id"
                @change="onCurriculumLinkStepChange('term_id')"
                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50"
              >
                <option value="">Select term</option>
                <option v-for="t in curriculumMeta?.terms" :key="t.id" :value="t.id">{{ t.name }}</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Theme / Branch</label>
            <select aria-label="Theme / Branch"
              v-model="curriculumLinkSelection.theme_branch"
              :disabled="!curriculumLinkSelection.term_id"
              @change="onCurriculumLinkStepChange('theme_branch')"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50"
            >
              <option value="">Select theme/branch</option>
              <option v-for="theme in curriculumMeta?.themes" :key="theme" :value="theme">{{ theme }}</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Topic</label>
            <select aria-label="Topic"
              v-model="curriculumLinkSelection.curriculum_topic_id"
              :disabled="!curriculumLinkSelection.theme_branch"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white disabled:opacity-50"
            >
              <option value="">Select topic</option>
              <option v-for="t in curriculumMeta?.topics" :key="t.id" :value="t.id">{{ t.topic }}</option>
            </select>
          </div>
          <p v-if="curriculumLinkError" class="text-xs text-red-600 dark:text-red-400">{{ curriculumLinkError }}</p>
        </div>
        <div class="flex gap-3 p-5 pt-0">
          <button
            @click="showCurriculumLinkModal = false"
            class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
          >
            Cancel
          </button>
          <button
            @click="saveCurriculumLink"
            :disabled="savingCurriculumLink || !curriculumLinkSelection.curriculum_topic_id"
            class="flex-1 py-2.5 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ savingCurriculumLink ? 'Saving...' : 'Link' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Learning Outcome Assessment quick-create modal (page-scoped) -->
    <div
      v-if="showLoaModal"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
      @click.self="showLoaModal = false"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Learning Outcome Assessment</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Attached to Page {{ currentPage?.order_number }} - students are prompted the moment they finish reading this page.</p>
          <p v-if="pendingItem" class="mt-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 px-2.5 py-1.5 text-[11px] text-amber-900 dark:text-amber-100">The Item Bank question you chose goes into this assessment - you'll see it next, ready to save.</p>
        </div>
        <div class="p-5 space-y-4">
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-2">Learning Outcome *</label>
            <div v-if="!linkedCurriculumTopic?.learning_outcomes?.length" class="text-xs text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/40 rounded-lg p-3">
              No learning outcomes found for the linked curriculum topic.
            </div>
            <div v-else class="space-y-1.5 border border-gray-200 dark:border-gray-700 rounded-lg p-2 max-h-48 overflow-y-auto">
              <label
                v-for="(o, i) in linkedCurriculumTopic.learning_outcomes"
                :key="linkedCurriculumTopic.learning_outcome_ids[i]"
                class="flex items-start gap-2.5 px-2 py-1.5 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer text-sm text-gray-700 dark:text-gray-300"
              >
                <input type="radio" name="loa-outcome" :value="linkedCurriculumTopic.learning_outcome_ids[i]" v-model="loaForm.learning_outcome_id" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                <span>{{ i + 1 }}. {{ o }}</span>
              </label>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Year *</label>
              <select aria-label="Year" v-model="loaForm.academic_year" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
                <option value="">Select year</option>
                <option v-for="y in academicYears" :key="y.academic_year" :value="y.academic_year">{{ y.academic_year }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Weight</label>
              <input aria-label="Weight" v-model="loaForm.weight" type="number" min="0" step="0.5" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Starts</label>
            <div class="flex items-center gap-4 mb-1.5">
              <label class="flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                <input type="radio" value="now" v-model="loaForm.startMode" class="text-indigo-600 focus:ring-indigo-500">
                Now
              </label>
              <label class="flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                <input type="radio" value="scheduled" v-model="loaForm.startMode" class="text-indigo-600 focus:ring-indigo-500">
                Reschedule
              </label>
            </div>
            <input
              v-if="loaForm.startMode === 'scheduled'"
              v-model="loaForm.open_at"
              type="datetime-local"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white"
            >
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Deadline (optional)</label>
            <input aria-label="Deadline (optional)" v-model="loaForm.due_date" type="date" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
          </div>
          <p v-if="loaError" class="text-xs text-red-600 dark:text-red-400">{{ loaError }}</p>
        </div>
        <div class="flex gap-3 p-5 pt-0">
          <button
            @click="showLoaModal = false"
            class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
          >
            Cancel
          </button>
          <button
            @click="createLoaAssessment"
            :disabled="creatingLoa || !loaForm.learning_outcome_id || !loaForm.academic_year || (loaForm.startMode === 'scheduled' && !loaForm.open_at)"
            class="flex-1 py-2.5 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ creatingLoa ? 'Creating...' : 'Create & Continue' }}
          </button>
        </div>
      </div>
    </div>

    <!-- AOI Assessment quick-create modal (topic-scoped) -->
    <div
      v-if="showAoiModal"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
      @click.self="showAoiModal = false"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">AOI Assessment</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Linked to "{{ topic?.title }}" - shown to students at the end of this topic.</p>
          <p v-if="pendingItem" class="mt-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 px-2.5 py-1.5 text-[11px] text-amber-900 dark:text-amber-100">The Item Bank question you chose goes into this assessment - you'll see it next, ready to save.</p>
        </div>
        <div class="p-5 space-y-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Year *</label>
              <select aria-label="Year" v-model="aoiForm.academic_year" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
                <option value="">Select year</option>
                <option v-for="y in academicYears" :key="y.academic_year" :value="y.academic_year">{{ y.academic_year }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Weight</label>
              <input aria-label="Weight" v-model="aoiForm.weight" type="number" min="0" step="0.5" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Starts</label>
            <div class="flex items-center gap-4 mb-1.5">
              <label class="flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                <input type="radio" value="now" v-model="aoiForm.startMode" class="text-violet-600 focus:ring-violet-500">
                Now
              </label>
              <label class="flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                <input type="radio" value="scheduled" v-model="aoiForm.startMode" class="text-violet-600 focus:ring-violet-500">
                Reschedule
              </label>
            </div>
            <input
              v-if="aoiForm.startMode === 'scheduled'"
              v-model="aoiForm.open_at"
              type="datetime-local"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-violet-500 dark:bg-gray-700 dark:text-white"
            >
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Deadline (optional)</label>
            <input aria-label="Deadline (optional)" v-model="aoiForm.due_date" type="date" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-gray-700 dark:text-white">
          </div>
          <!-- Start from a suggested scenario (needs the topic's curriculum link: its competency
               and outcomes are what the scenarios are drafted from) -->
          <div v-if="topic?.curriculum_topic_id" class="rounded-lg border border-violet-200 dark:border-violet-800 bg-violet-50/60 dark:bg-violet-900/15 p-3">
            <template v-if="aoiScenario">
              <p class="text-[11px] font-bold uppercase tracking-wider text-violet-700 dark:text-violet-300">Scenario</p>
              <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ aoiScenario.title }}</p>
              <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ aoiScenario.tasks.length }} task{{ aoiScenario.tasks.length === 1 ? '' : 's' }} · {{ aoiScenarioMarks }} marks · with a marking guide</p>
              <div class="mt-1.5 flex gap-3 text-xs font-semibold">
                <button type="button" class="text-violet-700 dark:text-violet-300" @click="showAoiSuggest = true">Change</button>
                <button type="button" class="text-gray-500 dark:text-gray-400" @click="aoiScenario = null">Remove</button>
              </div>
            </template>
            <template v-else>
              <p class="text-xs text-violet-900 dark:text-violet-100"><span class="font-semibold">Start from a suggested scenario?</span> Drafted from this topic's competency and outcomes, with tasks and a marking guide.</p>
              <button type="button" class="mt-2 px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700" @click="showAoiSuggest = true">Suggest scenarios</button>
            </template>
          </div>
          <p v-if="aoiError" class="text-xs text-red-600 dark:text-red-400">{{ aoiError }}</p>
        </div>
        <AoiScenarioSuggest
          v-if="showAoiSuggest && topic?.curriculum_topic_id"
          :topic-ids="[topic.curriculum_topic_id]"
          @close="showAoiSuggest = false"
          @use="aoiScenario = $event; showAoiSuggest = false"
        />
        <div class="flex gap-3 p-5 pt-0">
          <button
            @click="showAoiModal = false"
            class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
          >
            Cancel
          </button>
          <button
            @click="createAoiAssessment"
            :disabled="creatingAoi || !aoiForm.academic_year || (aoiForm.startMode === 'scheduled' && !aoiForm.open_at)"
            class="flex-1 py-2.5 text-sm font-semibold text-white bg-violet-600 hover:bg-violet-700 rounded-xl transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ creatingAoi ? 'Creating...' : 'Create & Continue' }}
          </button>
        </div>
      </div>
    </div>

    <!-- The measuring page: an off-screen copy of the reader's page (the same sheet, type and spacing)
         that a page other than the open one is laid out on, to find where it ends (see probeSplit) -->
    <div class="enote-probe" aria-hidden="true">
      <div class="enote-paper">
        <div ref="probeSheetRef" class="enote-page-inner enote-sheet">
          <div class="enote-fit">
            <h2 ref="probeTitleRef" class="paper-title" hidden></h2>
            <div class="prose dark:prose-invert max-w-none enote-doc" :class="{ 'notebook-paper rounded-lg': isNotebook }">
              <div ref="probeContentRef"></div>
            </div>
          </div>
          <div ref="probeFooterRef" class="enote-page-footer">
            <div class="enote-footer-tools"></div>
            <span class="enote-footer-title"></span>
            <span class="flex-shrink-0">1</span>
          </div>
        </div>
      </div>
    </div>

    <!-- The one editor, in the page being written; it moves (not re-made) when another page is opened -->
    <Teleport v-if="currentPage" defer :to="'#' + editSlotId(currentPage)">
      <CKEditor
        ref="ckRef"
        page-mode
        :model-value="editorSeed"
        :toolbar-target="ribbonHostRef"
        :page-actions="pageActions"
        placeholder="Write your page content here..."
        @ready="onEditorReady"
        @error="onEditorError"
      />
    </Teleport>

    <SimPagePicker
      v-if="simPicker"
      :page-id="simPicker.page.id"
      :page-number="simPicker.page.order_number"
      :topic-title="topic?.title"
      :subject-hint="simSubjectHint"
      :subject-id="topic?.subject_id ?? null"
      :subject-name="topic?.subject_name || ''"
      @close="simPicker = null"
      @inserted="onSimInserted"
    />
    <SimPageManager
      v-if="simManager"
      :page-id="simManager.page.id"
      :page-number="simManager.page.order_number"
      :placement-ids="simIdsIn(simManager.page.content || '')"
      @close="simManager = null"
      @insert="simPicker = { page: simManager!.page }; simManager = null"
      @resize="onSimResize"
      @remove="onSimRemove"
    />

    <ENoteCoverEditor
      v-if="showCoverEditor && topic"
      :topic="topic"
      @close="showCoverEditor = false"
      @saved="onCoverSaved"
    />
    <ENoteHistoryPanel
      v-if="topic"
      :open="showHistory"
      :topic-id="topic.id"
      :current-page-id="currentPage?.id ?? null"
      @close="showHistory = false"
      @restore="restoreFromHistory"
    />

    <!-- The page was saved somewhere else (another tab or device) since this copy was opened -->
    <div v-if="staleConflict" class="fixed inset-0 z-[70] bg-black/50 flex items-center justify-center p-4">
      <div class="w-full max-w-md rounded-2xl bg-white dark:bg-gray-800 shadow-2xl p-5">
        <h3 class="text-base font-bold text-gray-900 dark:text-white">This page was changed somewhere else</h3>
        <p class="mt-1.5 text-sm text-gray-600 dark:text-gray-300">
          Page {{ staleConflict.pageNumber }} was saved from another tab or device {{ timeAgo(staleConflict.server.updated_at) }}, after you opened it here.
          Choose which one to keep - the other stays in History, so nothing is lost.
        </p>
        <div class="mt-4 flex flex-col sm:flex-row gap-2">
          <button type="button" class="flex-1 px-3 py-2 rounded-lg text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700" @click="resolveConflict('mine')">Keep what's on this screen</button>
          <button type="button" class="flex-1 px-3 py-2 rounded-lg text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700" @click="resolveConflict('theirs')">Use the other version</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { safeRichHtml } from '@/utils/safeHtml'
import { ref, reactive, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import axios from 'axios'
import CKEditor from '@/components/teacher/CKEditor.vue'
import { ALL_PAGES_COMMANDS, applyStep, selectWholePage, stepFor } from '@/utils/enoteAllPages'
import SimPagePicker from '@/components/simulation/SimPagePicker.vue'
import SimPageManager from '@/components/simulation/SimPageManager.vue'
import { simIdsIn, simStaticHtml, updateSimInHtml, removeSimFromHtml } from '@/simulation/embed'
import ENoteCoverEditor from '@/components/enotes/ENoteCoverEditor.vue'
import ENoteHistoryPanel, { type HistoryVersion } from '@/components/enotes/ENoteHistoryPanel.vue'
import { timeAgo } from '@/components/dashboard/teacher/time'
import NarrationControls from '@/components/enotes/NarrationControls.vue'
import PagePracticeLinks from '@/components/enotes/PagePracticeLinks.vue'
import OutcomesButton from '@/components/enotes/OutcomesButton.vue'
import AoiScenarioSuggest from '@/components/assignment/AoiScenarioSuggest.vue'
import { addScenarioQuestion, markingGuideJson, totalMarks, type AoiSuggestion } from '@/utils/aoiDraft'
import { autoEmbedYoutube, resolveContentAssetUrls } from '@/utils/richContent'
import { ENOTE_PAGE_W, ENOTE_PAGE_H, ENOTE_PAGE_PAD_BOTTOM, ENOTE_MAX_READER_ZOOM, hasMeaningfulPageTitle, cleanOutcomes } from '@/utils/enotePage'
import { downloadENoteBookPdf } from '@/utils/enoteBookPdf'
import {
  boundaries, blockCount, findSplit, freezeSplitTable, hasContent, joinFlow, mapSplitToNext, markContinued, measureTable, pageLimitY, splitHtml, takeContinued,
  type Split, type TableSize
} from '@/utils/enoteFlow'
import type { ENoteTopic, ENotePage, ENotePageForm, ENotePageNarration } from '@/types/enotes'
import { useToastStore } from '@/stores/toast'
import { WORD_ACCEPT, readWordDocument, takePendingWordImport, wordImportAllowed } from '@/utils/wordImport'
import { useConfirmStore } from '@/stores/confirm'

const toast = useToastStore()
const confirmDialog = useConfirmStore()

const router = useRouter()
const route = useRoute()

const API_BASE = '/api'

const topicId = computed(() => parseInt(route.params.id as string))
const topic = ref<ENoteTopic | null>(null)

// A page as the builder holds it. `_key` names it on screen and never changes while it is open (a
// new page gets its id from the server a moment after it appears); `_creating` is that wait;
// `_saved` is what the server has, so only real changes are sent; `_fresh` marks a page made in
// this visit, `_touched` one written on in it.
interface BuilderPage extends ENotePage {
  _key: string
  _creating?: Promise<boolean> | null
  _saved?: string
  _fresh?: boolean
  _touched?: boolean
}
const pages = ref<BuilderPage[]>([])
const currentPage = ref<BuilderPage | null>(null)
const currentIndex = computed(() => (currentPage.value ? pages.value.indexOf(currentPage.value) : -1))
const snapshotOf = (p: BuilderPage) => JSON.stringify([p.title, p.content || '', !!p.is_active, !!p.flows_on])

const autosaveStatus = ref<'idle' | 'saving' | 'saved' | 'error'>('idle')
// Set by any edit, cleared once every edit has reached the server
const hasUnsavedChanges = ref(false)
// The one editor (it moves into the page being written - see the Teleport) and the page it holds.
// It is read directly when saving, because its Vue wrapper reports changes only after a short wait.
let editorInstance: any = null
let editorPage: BuilderPage | null = null
const editorSeed = ref('')
const autosaveTimeout = ref<number | null>(null)
// The editor's own changes made by the page flow (not the teacher's typing)
let applyingFlow = false

const draggedIndex = ref<number | null>(null)

// Both side panels start closed (toggled open via the header buttons) to give the editor the
// full width by default - state isn't persisted since it's a per-session editing preference, not
// something that should carry over between topics. Below the lg breakpoint they render as
// full-screen overlays (see template), so a panel left open when the window shrinks that far
// needs to auto-close rather than bury the editor under a full-screen overlay - it just never
// auto-opens on its own.
const LG_BREAKPOINT = 1024
const isDesktop = ref(typeof window !== 'undefined' ? window.innerWidth >= LG_BREAKPOINT : true)
const showPagesPanel = ref(false)
const showSettingsPanel = ref(false)

const applyResponsivePanels = () => {
  const wasDesktop = isDesktop.value
  isDesktop.value = window.innerWidth >= LG_BREAKPOINT
  if (wasDesktop && !isDesktop.value) {
    showPagesPanel.value = false
    showSettingsPanel.value = false
  }
}

// Book cover designer (how this topic looks on the eNotes shelves)
const showCoverEditor = ref(false)
const onCoverSaved = (coverDesign: string | null) => {
  if (topic.value) topic.value.cover_design = coverDesign
  showCoverEditor.value = false
  toast.success('Book cover saved')
}

const topicLoadFailed = ref(false)
const toBuilderPage = (page: ENotePage): BuilderPage => {
  // Safety net for images/GIFs saved before the upload adapter baked the /eSpace/ base path into
  // the src itself - see resolveContentAssetUrls(). Re-saving the page keeps the corrected src.
  const p: BuilderPage = { ...page, content: resolveContentAssetUrls(page.content || ''), flows_on: !!Number(page.flows_on ?? 0), _key: `p${page.id}` }
  p._saved = snapshotOf(p)
  return p
}
const loadTopic = async () => {
  topicLoadFailed.value = false
  forgetAllPages()
  const keepPageId = currentPage.value?.id ?? null
  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/topics/${topicId.value}`)
    if (response.data.success) {
      // A colleague's topic this teacher may not change (Services/DepartmentContent): read it instead
      if (response.data.data.can_edit === false) {
        router.replace(`/teacher/enotes/preview/${topicId.value}`)
        return
      }
      topic.value = response.data.data
      pages.value = (response.data.data.pages || []).map(toBuilderPage)
      dirty.clear()
      hasUnsavedChanges.value = false

      if (pages.value.length > 0) {
        // Stay on the page being edited (a reload after a move or copy used to jump back to page 1,
        // which looked like the page had vanished); on first open, ?page=<id> (from Reading
        // insights) picks the page
        const wanted = keepPageId ?? Number(route.query.page)
        showPage(pages.value.find(p => p.id === wanted) ?? pages.value[0])
      } else {
        // A topic with zero pages (freshly created, or every page deleted): the first page is made
        // at once, so the editor is ready to type into the moment the builder appears
        currentPage.value = null
        await addPage()
      }

      await loadLinkedCurriculumTopic()
      await nextTick()
      measurePageEnd()
      importPendingWord()
    }
  } catch (error) {
    console.error('Failed to load topic:', error)
    topicLoadFailed.value = true
  }
}

const onNarrationVoiceChanged = (voice: string) => {
  if (topic.value) topic.value.narration_voice = voice
}

const onNarrationGenerated = (narration: ENotePageNarration) => {
  if (!currentPage.value) return
  const list = currentPage.value.narrations || []
  const idx = list.findIndex(n => n.voice === narration.voice)
  if (idx >= 0) {
    list[idx] = narration
  } else {
    list.push(narration)
  }
  currentPage.value.narrations = [...list]
}

// ---- Opening a page ----
// The editor is put on a page (it moves into that page's sheet: see the Teleport)
const showPage = (page: BuilderPage) => {
  const same = !!editorPage && editorPage.id === page.id
  if (!same) allSelected.value = false
  currentPage.value = page
  if (!editorInstance) {
    editorSeed.value = page.content || ''
  } else if (!same) {
    setEditorData(page.content || '')
  }
  editorPage = page
}
const setEditorData = (html: string) => {
  applyingFlow = true
  try {
    editorInstance.setData(html)
  } finally {
    applyingFlow = false
  }
}

type CaretPlace = { distance?: number; inside?: boolean; atStart?: boolean; atEnd?: boolean; point?: { x: number; y: number }; fromFlow?: boolean }
const openPage = async (page: BuilderPage, caret: CaretPlace = {}) => {
  if (!pages.value.includes(page)) return
  // writing still waiting to flow on belongs to the page it was written on
  if (!caret.fromFlow) await flushFlow()
  const switched = page !== currentPage.value
  if (switched) {
    syncFromEditor()
    showPage(page)
    await nextTick()
    await nextTick()
  }
  if (editorInstance) {
    editorInstance.editing.view.focus()
    placeCaret(caret)
  }
  sheetEls[page._key]?.closest('.enote-desk-page')?.scrollIntoView({ block: 'nearest' })
  // (measured after the caret is in: it can wait on the page's pictures)
  if (switched) void noteLongPage(page)
}

const selectPage = async (pageId: number) => {
  const page = pages.value.find(p => p.id === pageId)
  if (page) await openPage(page)
}

// ---- New pages, anywhere (like Word's Blank Page) ----
// A page appears at once and is saved in the background, in order with every other change
let tempIds = -1
const renumber = () => pages.value.forEach((p, i) => { p.order_number = i + 1 })
const insertLocalPage = (at: number, content: string, flowsOn: boolean): BuilderPage => {
  const prev = at > 0 ? pages.value[at - 1] : null
  pages.value.splice(at, 0, {
    id: tempIds--, topic_id: topicId.value, order_number: at + 1, title: 'Page', content, is_active: true, flows_on: flowsOn,
    created_at: '', updated_at: new Date().toISOString(), revision: 0, deleted_at: null, narrations: [], linked_assignment: null,
    _key: `n${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`, _fresh: true, _saved: ''
  })
  const page = pages.value[at]
  renumber()
  // a page that carried on from the page before now follows this new page: it stands alone (as the server does)
  const after = pages.value[at + 1]
  if (!flowsOn && after?.flows_on) after.flows_on = false
  page._creating = enqueue(async () => {
    try {
      const afterId = prev ? ((prev._creating && !(await prev._creating)) ? -1 : prev.id) : 0
      if (afterId < 0) throw new Error('The page before it was not saved')
      const sent = snapshotOf(page)
      const res = await axios.post(`${API_BASE}/teacher/enotes/topics/${topicId.value}/pages`, {
        title: page.title, content: page.content || '', insert_after: afterId, flows_on: page.flows_on ? 1 : 0
      })
      page.id = Number(res.data.data.id)
      page.revision = 0
      page._saved = sent
      if (snapshotOf(page) !== sent) markDirty(page)
      return true
    } catch (error) {
      console.error('Failed to add page:', error)
      toast.error('A new page could not be saved. Check your connection, then reload the builder.')
      return false
    }
  })
  return page
}
// `fromFlow`: emptied by its writing flowing back to the page before (nothing for History)
const removeLocalPage = (page: BuilderPage, fromFlow = false) => {
  const at = pages.value.indexOf(page)
  if (at < 0 || page === currentPage.value) return
  pages.value.splice(at, 1)
  renumber()
  dirty.delete(page)
  enqueue(async () => {
    if (page._creating && !(await page._creating)) return
    if (page.id < 0) return
    try {
      await axios.delete(`${API_BASE}/teacher/enotes/pages/${page.id}`, { params: fromFlow ? { flow: 1 } : {} })
    } catch (error) {
      console.error('Failed to remove page:', error)
      toast.error('An empty page could not be removed. Reload the builder to see the topic as saved.')
    }
  })
}
const insertPageAfter = async (after: BuilderPage | null | undefined) => {
  if (!topic.value) return
  await flushFlow()
  forgetAllPages()
  const at = after ? pages.value.indexOf(after) + 1 : 0
  const page = insertLocalPage(Math.max(0, at), '', false)
  await openPage(page, { atStart: true })
}
const addPage = () => insertPageAfter(pages.value[pages.value.length - 1] ?? null)

// ---- Saving: every change goes to the server in the order it was made ----
let writeQueue: Promise<unknown> = Promise.resolve()
let writesLeft = 0
function enqueue<T>(fn: () => Promise<T>): Promise<T> {
  writesLeft++
  const run = writeQueue.then(fn, fn)
  writeQueue = run.catch(() => undefined).finally(() => { writesLeft-- })
  return run
}
// Closing or reloading the tab while pages are still being saved: the browser asks first (a change to
// every page of a long topic takes a while to save)
const onBeforeUnload = (e: BeforeUnloadEvent) => {
  if (writesLeft || dirty.size || allWorkCount) e.preventDefault()
}
const dirty = new Set<BuilderPage>()
const markDirty = (page: BuilderPage | null) => {
  if (!page) return
  dirty.add(page)
  hasUnsavedChanges.value = true
  if (autosaveStatus.value !== 'saving') autosaveStatus.value = 'idle'
  if (autosaveTimeout.value) clearTimeout(autosaveTimeout.value)
  autosaveTimeout.value = window.setTimeout(() => {
    autosaveTimeout.value = null
    // While the "changed somewhere else" choice is open, saving again would only ask again
    if (!staleConflict.value) saveDirty()
  }, 2000)
}
// `force`: this page is written even if unchanged (Save draft)
const saveDirty = (force: BuilderPage | null = null): Promise<boolean> => enqueue(async () => {
  if (force) dirty.add(force)
  for (const page of [...dirty]) {
    if (!pages.value.includes(page)) { dirty.delete(page); continue }
    // A page still being made: its creation sends what it holds (and marks it again if it changes
    // after). Waiting for it here would wait forever when its creation is queued behind this save,
    // which froze every save, Delete and Duplicate (a page that flowed on during a slow save).
    if (page.id < 0) continue
    dirty.delete(page)
    if (page !== force && page._saved === snapshotOf(page)) continue
    if (!await updatePage({ page })) {
      dirty.add(page)
      hasUnsavedChanges.value = true
      return false
    }
  }
  hasUnsavedChanges.value = dirty.size > 0
  return true
})

// `newVersion` keeps this save as its own entry in History (used when settling a clash)
const updatePage = async (opts: { page?: BuilderPage; newVersion?: boolean } = {}): Promise<boolean> => {
  // The page being saved - currentPage may move on while the request is in flight
  const page = opts.page ?? currentPage.value
  if (!page) return true
  if (page._creating && !(await page._creating)) return false
  if (page.id < 0) return false

  try {
    autosaveStatus.value = 'saving'
    const sent = snapshotOf(page)
    const updateData: Partial<ENotePageForm> & { base_revision?: number; new_version?: boolean; flows_on?: number } = {
      title: page.title,
      content: page.content || '',
      is_active: page.is_active,
      flows_on: page.flows_on ? 1 : 0,
      base_revision: page.revision ?? 0,
      ...(opts.newVersion ? { new_version: true } : {})
    }

    const res = await axios.put(`${API_BASE}/teacher/enotes/pages/${page.id}`, updateData)
    if (typeof res.data?.data?.revision === 'number') page.revision = res.data.data.revision
    page.updated_at = new Date().toISOString()
    page._saved = sent

    autosaveStatus.value = 'saved'

    setTimeout(() => {
      if (autosaveStatus.value === 'saved') {
        autosaveStatus.value = 'idle'
      }
    }, 2000)
    return true
  } catch (error: any) {
    if (error?.response?.status === 409 && error.response.data?.code === 'stale_page') {
      autosaveStatus.value = 'error'
      staleConflict.value = { page, pageNumber: page.order_number, server: error.response.data.data.page }
      return false
    }
    console.error('Failed to update page:', error)
    autosaveStatus.value = 'error'
    toast.error(error?.response?.data?.message || 'Your changes could not be saved. Check your connection and try again.')
    return false
  }
}

// ---- "Changed somewhere else": keep this screen's version, or take the stored one ----
interface StalePage { id: number; title: string; content: string; revision: number; updated_at: string }
const staleConflict = ref<{ page: BuilderPage; pageNumber: number; server: StalePage } | null>(null)
const resolveConflict = async (choice: 'mine' | 'theirs') => {
  const c = staleConflict.value
  if (!c) return
  staleConflict.value = null
  forgetAllPages()
  c.page.revision = c.server.revision
  // Either way, what's on this screen is saved as its own version first - so it is in History
  // even when the other version is the one kept (the other version is already there)
  if (!await updatePage({ page: c.page, newVersion: true })) return
  if (choice === 'mine') {
    toast.success('Kept your version - the other one is in History')
    return
  }
  c.page.title = c.server.title
  c.page.content = resolveContentAssetUrls(c.server.content)
  if (editorPage === c.page && editorInstance) setEditorData(c.page.content)
  if (await updatePage({ page: c.page, newVersion: true })) toast.success('Using the other version - yours is in History if you need it')
}

// ---- Page style (book, pure white or notebook) ----
const PAGE_STYLES = [
  { value: 'book' as const, label: 'Printed book' },
  { value: 'white' as const, label: 'Pure white' },
  { value: 'notebook' as const, label: 'Notebook' }
]
const setPageStyle = async (style: 'book' | 'white' | 'notebook') => {
  if (!topic.value || (topic.value.page_style || 'book') === style) return
  const previous = topic.value.page_style || 'book'
  topic.value.page_style = style
  try {
    await axios.put(`${API_BASE}/teacher/enotes/topics/${topic.value.id}`, { page_style: style })
    toast.success(style === 'notebook' ? 'Students now see these pages as a notebook' : style === 'white' ? 'Students now see these pages on pure white' : 'Students now see these pages as a printed book')
  } catch (err: any) {
    topic.value.page_style = previous
    toast.error(err?.response?.data?.message || 'Could not change the page style')
  }
}

// ---- History ----
const showHistory = ref(false)
const openHistory = async () => {
  // So the latest edit is in the list too
  await flushAutosave()
  showHistory.value = true
}

// When this page - or failing that, the topic - was last changed
const lastEditedLabel = computed(() => {
  const at = currentPage.value?.updated_at || topic.value?.updated_at
  return at ? `Edited ${timeAgo(at)}` : ''
})

const restoreFromHistory = async (version: HistoryVersion, pageDeleted: boolean, done: (ok: boolean) => void) => {
  try {
    if (!await flushAutosave()) { done(false); return }
    forgetAllPages()
    const content = version.content || ''
    const title = version.title || 'Page'
    if (pageDeleted || version.page_id === null) {
      // A deleted page comes back as a new page at the end of the topic
      const res = await axios.post(`${API_BASE}/teacher/enotes/topics/${topicId.value}/pages`, { title, content, restored_from: version.page_id })
      await loadTopic()
      const back = res.data?.data?.id ? pages.value.find(p => p.id === res.data.data.id) : null
      if (back) await openPage(back)
      toast.success('Page brought back - it is at the end of the topic')
      done(true)
      return
    }
    const target = pages.value.find(p => p.id === version.page_id)
    if (!target) { toast.error('That page is no longer in this topic'); done(false); return }
    if (target !== currentPage.value) await openPage(target)
    target.title = title
    target.content = resolveContentAssetUrls(content)
    if (editorPage === target && editorInstance) setEditorData(target.content)
    if (await updatePage({ page: target })) {
      toast.success(`Page ${target.order_number} is back to the version from ${new Date(version.at.replace(' ', 'T')).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}`)
      done(true)
    } else {
      done(false)
    }
  } catch (err: any) {
    toast.error(err?.response?.data?.message || 'Could not restore that version')
    done(false)
  }
}

// A change made outside the editor (the Active box)
const scheduleAutosave = () => markDirty(currentPage.value)

// Pull the editor's current text into its page, catching edits its debounce hasn't reported yet
const syncFromEditor = () => {
  const page = editorPage
  if (!editorInstance || !page) return
  try {
    const data = editorInstance.getData()
    if (data !== (page.content || '')) {
      page.content = data
      markDirty(page)
    }
  } catch {
    // editor mid-teardown - nothing newer to read
  }
}

// Saves every pending or not-yet-reported edit now. Returns false if a save failed.
// Navigating away, previewing or publishing must flush first, or the last edit would be lost.
const flushAutosave = async (): Promise<boolean> => {
  await flushFlow()
  syncFromEditor()
  if (autosaveTimeout.value) {
    clearTimeout(autosaveTimeout.value)
    autosaveTimeout.value = null
  }
  let ok = await saveDirty()
  await writeQueue
  // a page made a moment ago got its id after that save: what was written on it since goes now
  if (ok && [...dirty].some(p => p.id > 0)) {
    ok = await saveDirty()
    await writeQueue
  }
  return ok
}

// The "Save draft" button / Ctrl+S: always writes the page, so a teacher gets a clear "Saved"
const saveDraft = async () => {
  await flushFlow()
  syncFromEditor()
  if (autosaveTimeout.value) {
    clearTimeout(autosaveTimeout.value)
    autosaveTimeout.value = null
  }
  if (await saveDirty(currentPage.value)) toast.success('Draft saved')
}

const onSaveShortcut = (e: KeyboardEvent) => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
    e.preventDefault()
    saveDraft()
  }
}

const duplicatePage = async (pageId: number) => {
  if (!await flushAutosave()) return
  try {
    await axios.post(`${API_BASE}/teacher/enotes/pages/${pageId}/duplicate`)
    await loadTopic()
  } catch (error) {
    console.error('Failed to duplicate page:', error)
  }
}

// ---- The whole topic (chapter) as a PDF ----
const downloadingPdf = ref(false)
const downloadChapter = async () => {
  if (!topic.value || downloadingPdf.value) return
  // the latest writing is in it
  syncFromEditor()
  downloadingPdf.value = true
  try {
    await downloadENoteBookPdf({
      title: topic.value.title,
      author: [topic.value.teacher_first_name, topic.value.teacher_last_name].filter(Boolean).join(' ') || null,
      subject: topic.value.subject_name || null,
      outcomes: topicOutcomes.value,
      pages: pages.value.filter(p => p.is_active).map(p => ({ title: p.title, content: p.content || '' })),
      notebook: isNotebook.value,
      format: formatProbeContent
    })
  } catch (error) {
    console.error('Chapter PDF failed:', error)
    toast.error('The PDF could not be made. Try again.')
  } finally {
    downloadingPdf.value = false
  }
}

const deletePage = async (pageId: number) => {
  if (!await flushAutosave()) return
  if (!await confirmDialog.open({ title: 'Delete page', message: 'Delete this page? You can bring it back any time from History.', confirmLabel: 'Delete', danger: true })) return

  try {
    const at = pages.value.findIndex(p => p.id === pageId)
    const neighbour = pages.value[at + 1] ?? pages.value[at - 1] ?? null
    await axios.delete(`${API_BASE}/teacher/enotes/pages/${pageId}`)
    // the page being written was deleted: the one after it (or before) opens
    if (currentPage.value?.id === pageId && neighbour) showPage(neighbour)
    await loadTopic()
    toast.success('Page deleted - it can be brought back from History')
  } catch (error) {
    console.error('Failed to delete page:', error)
    toast.error('Failed to delete page. Please try again.')
  }
}

const previousPage = async () => {
  const page = pages.value[currentIndex.value - 1]
  if (page) await openPage(page, { atEnd: true })
}

const nextPage = async () => {
  const page = pages.value[currentIndex.value + 1]
  if (page) await openPage(page, { atStart: true })
}

const publishTopic = async () => {
  if (!topic.value) return

  try {
    if (!await flushAutosave()) return

    if (topic.value.status === 'published') {
      await axios.post(`${API_BASE}/teacher/enotes/topics/${topic.value.id}/unpublish`)
    } else {
      await axios.post(`${API_BASE}/teacher/enotes/topics/${topic.value.id}/publish`)
    }

    await loadTopic()
  } catch (error: any) {
    console.error('Failed to publish topic:', error)
    toast.error(error?.response?.data?.message || 'Failed to publish the topic', 9000)
  }
}

const openPreview = async () => {
  // Preview reads the saved topic from the server, so it must not open before the latest edit is in
  if (!await flushAutosave()) return
  // Open the preview on the page being edited, not page 1
  router.push({ path: `/teacher/enotes/preview/${topicId.value}`, query: currentPage.value ? { resumePage: String(currentPage.value.id) } : {} })
}

const goBack = async () => {
  await flushAutosave()
  router.push('/teacher/enotes')
}

const getPageWordCount = (content: string): number => {
  if (!content) return 0
  return content.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').trim().split(/\s+/).filter(word => word.length > 0).length
}

const getReadingTime = (content: string): number => {
  const wordCount = getPageWordCount(content)
  return Math.ceil(wordCount / 200) // Average reading speed: 200 words per minute
}

// ---- The page as the reader draws it (assets/enote-sheet.css) ----
const isNotebook = computed(() => topic.value?.page_style === 'notebook')
const topicOutcomes = computed(() => cleanOutcomes(topic.value?.learning_outcomes))

// Mirrors ENotePreview.vue's formatContent() (embeds turned into players, asset addresses fixed), so
// a page is measured and shown with the real height of what the reader shows
const formatProbeContent = (content: string): string => {
  if (!content) return ''
  let formatted = autoEmbedYoutube(safeRichHtml(content))
  formatted = formatted.replace(
    /<oembed url="https:\/\/vimeo\.com\/(\d+)"><\/oembed>/gi,
    '<iframe width="560" height="315" src="https://player.vimeo.com/video/$1" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>'
  )
  // simulations: a still box of the height they have on the page (the reader's player is as high)
  return simStaticHtml(resolveContentAssetUrls(formatted))
}
// The pages not being written, drawn on the desk: their pictures and videos load as they come near
const sheetCache = new Map<string, string>()
const formatSheetContent = (content: string): string => {
  const hit = sheetCache.get(content)
  if (hit !== undefined) return hit
  const html = formatProbeContent(content).replace(/<(img|iframe)\b(?![^>]*\bloading=)/gi, '<$1 loading="lazy"')
  if (sheetCache.size > 300) sheetCache.clear()
  sheetCache.set(content, html)
  return html
}
const editSlotId = (page: BuilderPage) => `enote-edit-slot-${page._key}`

// Each page's sheet (its .enote-page-inner), to measure the open page and to find a page on the desk
const sheetEls: Record<string, HTMLElement> = {}
const setSheetRef = (key: string, el: unknown) => {
  if (el instanceof HTMLElement) sheetEls[key] = el
  else delete sheetEls[key]
}
const editableEl = (): HTMLElement | null => editorInstance?.ui?.getEditableElement?.() ?? null

// Where "Page ends here" is drawn on a page longer than a page (inside the sheet, in its own pixels)
const pageEndTop = ref(ENOTE_PAGE_H - ENOTE_PAGE_PAD_BOTTOM)
const measurePageEnd = () => {
  const below = probeFooterRef.value?.offsetHeight ?? 0
  pageEndTop.value = ENOTE_PAGE_H - ENOTE_PAGE_PAD_BOTTOM - below
}
const longKeys = ref(new Set<string>())
const measureLongSheets = () => {
  const next = new Set<string>()
  for (const p of pages.value) {
    // the open page is drawn by the editor, which can be a few pixels taller than the reader's page:
    // whether it is too long is what the reader's measurement said
    if (p === currentPage.value) {
      if (legacyLong.has(p._key) || stuckKey.value === p._key) next.add(p._key)
      continue
    }
    const r = sheetEls[p._key]?.getBoundingClientRect()
    if (r && r.width > 0 && (r.height / r.width) * ENOTE_PAGE_W > ENOTE_PAGE_H + 2) next.add(p._key)
  }
  longKeys.value = next
  // a page the flow laid out that turned out longer once its pictures loaded is laid out again
  for (const key of next) {
    if (flowedKeys.has(key) && key !== currentPage.value?._key) refitKeys.add(key)
  }
  if (refitKeys.size) scheduleFlow(300)
}
let longTimer: number | null = null
const scheduleMeasureLong = () => {
  if (longTimer) clearTimeout(longTimer)
  longTimer = window.setTimeout(() => { longTimer = null; measureLongSheets() }, 250)
}
watch(() => [pages.value.length, ...pages.value.map(p => p.content)], () => nextTick(scheduleMeasureLong))

// ---- The desk's zoom (like Word's, at the foot of the window) ----
// (a new key: a size picked under the old default doesn't keep the page small)
const DESK_ZOOM_KEY = 'espace:enote-desk-zoom-v8'

// ---- Hide the top bar (more room to write). Hidden every time the builder opens (a refresh
//      too); the "Show bar" button brings it back until the next load ----
const headerHidden = ref(true)
// the slot at the far right of the section tabs (MainLayout), found once the page is on screen
const hubTabsEnd = ref<HTMLElement | null>(null)
onMounted(() => { hubTabsEnd.value = document.getElementById('hub-tabs-end') })
const setHeaderHidden = (v: boolean) => {
  headerHidden.value = v
}

// ---- Full screen ----
const maximized = ref(false)
const toggleMaximized = async () => {
  maximized.value = !maximized.value
  // the browser's own full screen too, where it allows it (the builder fills the window either way)
  try {
    if (maximized.value && !document.fullscreenElement) await document.documentElement.requestFullscreen()
    else if (!maximized.value && document.fullscreenElement) await document.exitFullscreen()
  } catch {
    // not allowed here: the builder still fills the window
  }
}
// Esc (or the browser's own control) leaving full screen leaves it here too
const onFullscreenChange = () => {
  if (!document.fullscreenElement && maximized.value) maximized.value = false
}
const deskRef = ref<HTMLElement | null>(null)
const ribbonHostRef = ref<HTMLElement | null>(null)
const readSavedZoom = (): number | null => {
  try {
    const v = Number(localStorage.getItem(DESK_ZOOM_KEY))
    return v >= 0.3 && v <= 4 ? v : null
  } catch {
    return null
  }
}
const deskZoomChoice = ref<number | null>(readSavedZoom())
const deskFit = ref(1.25)
const deskZoom = computed(() => deskZoomChoice.value ?? deskFit.value)
const measureDeskFit = () => {
  const w = deskRef.value?.clientWidth || 0
  // As Word's "Page width": the page fills the desk, with only a thin grey edge on both sides, so a
  // wide screen is used (up to the reader's own largest zoom); on a narrow screen it fits the width.
  // The zoom buttons and Full screen change it.
  if (w <= 0) return
  // (the desk's own side padding, 8px each side, is zoomed with the page)
  const across = (w - (w < 700 ? 8 : 24)) / (ENOTE_PAGE_W + 16)
  deskFit.value = Math.max(0.3, Math.min(ENOTE_MAX_READER_ZOOM, Math.floor(across * 50) / 50))
}
const stepZoom = (dir: number) => {
  deskZoomChoice.value = Math.max(0.3, Math.min(4, Math.round((deskZoom.value + dir * 0.1) * 10) / 10))
  try { localStorage.setItem(DESK_ZOOM_KEY, String(deskZoomChoice.value)) } catch { /* private mode */ }
}
const fitZoom = () => {
  deskZoomChoice.value = null
  try { localStorage.removeItem(DESK_ZOOM_KEY) } catch { /* private mode */ }
  measureDeskFit()
}
let deskObserver: ResizeObserver | null = null
watch(deskRef, el => {
  deskObserver?.disconnect()
  deskObserver = null
  if (!el) return
  measureDeskFit()
  deskObserver = new ResizeObserver(() => measureDeskFit())
  deskObserver.observe(el)
})

// ---- The measuring page (see the template): any page laid out as the reader lays it out ----
const probeSheetRef = ref<HTMLElement | null>(null)
const probeContentRef = ref<HTMLElement | null>(null)
const probeTitleRef = ref<HTMLElement | null>(null)
const probeFooterRef = ref<HTMLElement | null>(null)
// true once every picture in `el` has loaded (or failed); false if it gave up waiting
const imagesReady = (el: Element | null, timeout = 2500): Promise<boolean> => {
  if (!el) return Promise.resolve(true)
  const waits = Array.from(el.querySelectorAll('img'))
    .filter(img => !img.complete)
    .map(img => new Promise<void>(res => {
      img.addEventListener('load', () => res(), { once: true })
      img.addEventListener('error', () => res(), { once: true })
    }))
  if (!waits.length) return Promise.resolve(true)
  return Promise.race([Promise.all(waits).then(() => true), new Promise<boolean>(res => setTimeout(() => res(false), timeout))])
}
// Set by the last measurement: some of its pictures had not loaded, so it may be short of the truth
let probeIncomplete = false
// Where `html` would end as page `index` (with that page's title, and page 1's outcomes box).
// 'unknown': it could not be lined up with its own HTML, so nothing is moved on its account.
// One page at a time on the measuring page
let probeLock: Promise<unknown> = Promise.resolve()
const probeSplit = (owner: BuilderPage | null, index: number, html: string, safety = 0): Promise<Split | null | 'unknown'> => {
  const run = probeLock.then(() => measureOnProbe(owner, index, html, safety))
  probeLock = run.catch(() => undefined)
  return run
}
const measureOnProbe = async (owner: BuilderPage | null, _index: number, html: string, safety: number): Promise<Split | null | 'unknown'> => {
  const sheet = probeSheetRef.value
  const content = probeContentRef.value
  if (!sheet || !content) return 'unknown'
  const title = owner && hasMeaningfulPageTitle(owner.title) ? owner.title : ''
  if (probeTitleRef.value) {
    probeTitleRef.value.textContent = title
    probeTitleRef.value.hidden = !title
  }
  const count = blockCount(html)
  const fill = (markup: string) => {
    // laid out without loading anything that isn't needed for its size (no players)
    const tpl = document.createElement('template')
    tpl.innerHTML = markup
    tpl.content.querySelectorAll('iframe').forEach(f => f.setAttribute('src', 'about:blank'))
    tpl.content.querySelectorAll('img').forEach(img => img.removeAttribute('loading'))
    content.replaceChildren(tpl.content)
  }
  fill(formatProbeContent(html))
  if (content.children.length !== count) fill(resolveContentAssetUrls(safeRichHtml(html)))
  if (content.children.length !== count) return 'unknown'
  // A picture already shown on the desk (in the editor or on another page) is given its size at
  // once; the page waits only for pictures not seen yet (from other websites they can be slow)
  const sizes = new Map<string, [number, number]>()
  deskRef.value?.querySelectorAll('img').forEach(img => {
    if (img.complete && img.naturalWidth) sizes.set(img.src, [img.naturalWidth, img.naturalHeight])
  })
  content.querySelectorAll('img').forEach(img => {
    const size = sizes.get(img.src)
    if (size && !img.getAttribute('width') && !img.getAttribute('height')) {
      img.setAttribute('width', String(size[0]))
      img.setAttribute('height', String(size[1]))
    }
  })
  probeIncomplete = !(await imagesReady(content, 5000))
  return findSplit(Array.from(content.children), pageLimitY(sheet) - safety)
}

// ---- Pages that flow on, like Word's ----
// The open page is measured in the editor itself. When its writing passes the foot of the page,
// the rest goes to the top of the next page - the page that already carries on from this one
// (flows_on), or a new one - and on from there if that page is full too. When writing is taken
// out and room appears, writing from the page that carries on comes back up. A page the teacher
// started themselves (Add / Insert page, Page break) is never merged into another. Pages written
// before this (longer than a page) are left as they are until the teacher asks (legacyLong).
const FLOW_IDLE_MS = 450
// Room the writing coming back must leave, so a page measured in the editor and in the measuring
// page never takes it back and forth
const PULL_SAFETY = 4
const legacyLong = reactive(new Set<string>())
// pages laid out by the flow in this visit, and those of them to lay out again (see measureLongSheets)
const flowedKeys = new Set<string>()
const refitKeys = new Set<string>()
const refitTries = new Map<string, number>()
const stuckKey = ref<string | null>(null)
// (the open page's "Page ends here" follows these - see measureLongSheets)
watch(() => [legacyLong.size, stuckKey.value, currentPage.value?._key], () => scheduleMeasureLong())
let flowTimer: number | null = null
let flowBusy = false
let flowAgain = false
let flowDone: Promise<void> = Promise.resolve()
// typing counter: writing pulled back that made the page too long again is not pulled again
// until the teacher types
let userEditSeq = 0
let pullSeq = -1
let noPullSeq = -1

const scheduleFlow = (delay = FLOW_IDLE_MS) => {
  if (flowTimer) clearTimeout(flowTimer)
  flowTimer = window.setTimeout(() => { flowTimer = null; runFlow() }, delay)
}
const runFlow = (): Promise<void> => {
  if (flowBusy) {
    flowAgain = true
    return flowDone
  }
  flowBusy = true
  flowDone = (async () => {
    try {
      await flowOnce()
    } catch (error) {
      console.error('Page flow failed:', error)
    } finally {
      flowBusy = false
      // writing that moved between pages is still all selected
      if (allSelected.value && editorInstance) selectWholePage(editorInstance)
      if (flowAgain) {
        flowAgain = false
        scheduleFlow(150)
      }
    }
  })()
  return flowDone
}
// Writing still waiting to flow on is settled first (before another page opens, or a save)
const flushFlow = async () => {
  await allPagesSettled()
  if (flowTimer) {
    clearTimeout(flowTimer)
    flowTimer = null
    await runFlow()
  } else if (flowBusy) {
    await flowDone
  }
}

interface LiveSplit { s: Split; cut: any; move: any; olStart: number }
// Where the open page's writing passes the foot of its page, as positions in the editor's model.
// The page is measured as the reader lays it out (the measuring page), so a page always fits for
// students even where the editor draws something a few pixels differently; the editor's own
// drawing is used only if the two can't be lined up block for block.
const liveSplit = async (): Promise<LiveSplit | 'stuck' | null> => {
  const page = currentPage.value
  const ed = editorInstance
  const editable = editableEl()
  const sheet = page ? sheetEls[page._key] : null
  if (!page || !ed || !editable || !sheet || !sheet.contains(editable)) return null
  const blocks = Array.from(editable.children).filter(el => !el.classList.contains('ck-fake-selection-container'))
  const data = ed.getData()
  let s: Split | null = null
  let measured = blocks.length === blockCount(data) ? await probeSplit(page, pages.value.indexOf(page), data) : 'unknown'
  if (probeIncomplete) measured = 'unknown'
  if (ed.getData() !== data || page !== currentPage.value) return null
  if (measured === 'unknown' || (measured?.kind === 'text' && boundaries(blocks[measured.i]).length !== measured.units)) {
    await imagesReady(editable)
    s = findSplit(blocks, pageLimitY(sheet))
  } else {
    s = measured
  }
  if (!s) return null
  if (s.kind === 'stuck') return 'stuck'
  const toModel = (node: Node, offset: number) => {
    try {
      const vp = ed.editing.view.domConverter.domPositionToView(node, offset)
      return vp ? ed.editing.mapper.toModelPosition(vp) : null
    } catch {
      return null
    }
  }
  // the position just before the model block a DOM block (or list item) is drawn from
  const before = (dom: Element) => {
    const mp = toModel(dom, 0)
    if (!mp) return null
    let el = mp.parent
    if (el.is('rootElement')) return mp
    while (el.parent && !el.parent.is('rootElement')) el = el.parent
    return ed.model.createPositionBefore(el)
  }
  const el = blocks[s.i]
  let cut: any = null
  let move: any = null
  let olStart = 1
  if (s.kind === 'block') {
    cut = move = before(el)
  } else if (s.kind === 'row') {
    // the table's own model element: its rows are its children in the same order as drawn
    const at = before(el)
    const table = at?.nodeAfter
    if (!table?.is('element', 'table')) return null
    const row = table.getChild(s.row)
    if (!row?.is('element', 'tableRow')) return null
    cut = move = ed.model.createPositionBefore(row)
  } else if (s.kind === 'item') {
    const items = Array.from(el.children).filter(c => c.tagName === 'LI')
    cut = move = before(items[s.item])
    olStart = (parseInt(el.getAttribute('start') || '1', 10) || 1) + s.item
  } else {
    const bs = boundaries(el)
    if (bs.length !== s.units) return null
    cut = toModel(bs[s.cut - 1].node, bs[s.cut - 1].offset)
    move = toModel(bs[s.move - 1].node, bs[s.move - 1].offset)
  }
  if (!cut || !move) return null
  return { s, cut, move, olStart }
}

// How far `to` is from `from` (characters, and each step into or out of a block) - to put the
// caret back at the same place on the page the writing went to
const modelDistance = (from: any, to: any): number => {
  let n = 0
  for (const v of editorInstance.model.createRange(from, to).getWalker({ ignoreElementEnd: false })) n += v.type === 'text' ? v.length : 1
  return n
}
const positionAtDistance = (d: number, inside: boolean) => {
  const model = editorInstance.model
  const root = model.document.getRoot()
  const first = root.getChild(0)
  const start = inside && first?.is('element') ? model.createPositionAt(first, 0) : model.createPositionAt(root, 0)
  let n = 0
  for (const v of model.createRange(start, model.createPositionAt(root, 'end')).getWalker({ ignoreElementEnd: false })) {
    const len = v.type === 'text' ? v.length : 1
    if (n + len >= d) return v.type === 'text' ? v.previousPosition.getShiftedBy(d - n) : v.nextPosition
    n += len
  }
  return model.createPositionAt(root, 'end')
}
const placeCaret = (c: CaretPlace) => {
  const ed = editorInstance
  if (!ed) return
  const model = ed.model
  const root = model.document.getRoot()
  try {
    let pos: any = null
    if (c.point) {
      const doc = document as any
      let node: Node | null = null
      let offset = 0
      if (doc.caretRangeFromPoint) {
        const r = doc.caretRangeFromPoint(c.point.x, c.point.y)
        if (r) { node = r.startContainer; offset = r.startOffset }
      } else if (doc.caretPositionFromPoint) {
        const p = doc.caretPositionFromPoint(c.point.x, c.point.y)
        if (p) { node = p.offsetNode; offset = p.offset }
      }
      const editable = editableEl()
      if (node && editable?.contains(node)) {
        const vp = ed.editing.view.domConverter.domPositionToView(node, offset)
        if (vp) pos = ed.editing.mapper.toModelPosition(vp)
      }
      if (!pos) pos = model.createPositionAt(root, 'end')
    } else if (c.distance !== undefined) {
      pos = positionAtDistance(c.distance, !!c.inside)
    } else if (c.atEnd) {
      pos = model.createPositionAt(root, 'end')
    } else if (c.atStart) {
      pos = model.createPositionAt(root, 0)
    }
    if (!pos) return
    let range = model.schema.getNearestSelectionRange(pos, c.atEnd || c.point ? 'backward' : 'forward')
    if (!range || !range.isCollapsed) {
      // a picture or table (or something inside one): the caret goes into the writing just after
      // that block of the page (or before it, or at the page's end), so the first key typed never
      // replaces it
      let block = (range?.start ?? pos).nodeAfter ?? pos.parent
      while (block && block.parent && !block.parent.is('rootElement')) block = block.parent
      const tries = block && block.parent
        ? [model.schema.getNearestSelectionRange(model.createPositionAfter(block), 'forward'), model.schema.getNearestSelectionRange(model.createPositionBefore(block), 'backward')]
        : []
      tries.push(model.schema.getNearestSelectionRange(model.createPositionAt(root, 'end'), 'backward'))
      range = tries.find(r => r && r.isCollapsed) ?? null
    }
    if (range) model.change((w: any) => w.setSelection(range))
  } catch {
    // the caret just stays where the editor put it
  }
}

const flowOnce = async () => {
  // a change being made on every page finishes first (the pages would be laid out half changed)
  flowWaiting = true
  try { await allPagesSettled() } finally { flowWaiting = false }
  for (const key of [...refitKeys]) {
    refitKeys.delete(key)
    const at = pages.value.findIndex(p => p._key === key)
    if (at >= 0 && pages.value[at] !== currentPage.value) await repaginateChain(at)
  }
  const page = currentPage.value
  if (!page || !editorInstance || page !== editorPage || staleConflict.value) return
  if (editorInstance.editing.view.document.isComposing) {
    scheduleFlow()
    return
  }
  const found = await liveSplit()
  if (found === 'stuck') {
    stuckKey.value = page._key
    return
  }
  if (stuckKey.value === page._key) stuckKey.value = null
  if (found) {
    if (legacyLong.has(page._key)) return
    if (pullSeq === userEditSeq) noPullSeq = userEditSeq
    await pushOverflow(page, found)
  } else {
    legacyLong.delete(page._key)
    if (noPullSeq !== userEditSeq) await pullBack(page)
  }
}

// A table in the open page given fixed column widths and a width (unless its columns are sized)
const sizeModelTable = (table: any, m: TableSize) => {
  const ed = editorInstance
  if (!ed?.commands.get('resizeColumnWidths') || !table?.is?.('element', 'table')) return false
  if (Array.from(table.getChildren()).some((c: any) => c.is('element', 'tableColumnGroup'))) return false
  ed.execute('resizeColumnWidths', { table, columnWidths: m.cols.map(c => `${c}%`), tableWidth: table.getAttribute('tableWidth') || `${m.width}%` })
  return true
}

// Tables split across pages before both parts kept their size: the part carried on was drawn with
// its own columns (another width, another place). Each such pair gets the size of its first part as
// drawn on the desk, saved like any change.
const deskBlocks = (page: BuilderPage): Element[] => {
  if (page === currentPage.value) {
    const ed = editableEl()
    return ed ? Array.from(ed.children).filter(el => !el.classList.contains('ck-fake-selection-container')) : []
  }
  const doc = sheetEls[page._key]?.querySelector('.enote-doc > div')
  return doc ? Array.from(doc.children) : []
}
const repairSplitTables = async () => {
  await nextTick()
  await imagesReady(document.querySelector('.enote-desk-pages'))
  for (let i = 1; i < pages.value.length; i++) {
    const prev = pages.value[i - 1]
    const next = pages.value[i]
    if (!next.flows_on || next === currentPage.value || !(next.content || '').includes('enote-cont')) continue
    const blocks = deskBlocks(prev)
    const last = blocks[blocks.length - 1]
    const m = last ? measureTable(last) : null
    const res = m ? freezeSplitTable(prev.content || '', next.content || '', m) : null
    if (!m || !res) continue
    if (prev === currentPage.value) {
      const ed = editorInstance
      const root = ed?.model.document.getRoot()
      const table = root?.getChild(root.childCount - 1)
      let done = false
      applyingFlow = true
      try {
        ed?.model.enqueueChange({ isUndoable: false }, () => { done = sizeModelTable(table, m) })
      } finally {
        applyingFlow = false
      }
      if (!done) continue
      prev.content = ed.getData()
    } else {
      prev.content = res[0]
    }
    next.content = res[1]
    markDirty(prev)
    markDirty(next)
  }
}

// The open page is too long: the rest goes to the top of the next page
const pushOverflow = async (page: BuilderPage, f: LiveSplit) => {
  const ed = editorInstance
  const model = ed.model
  const root = model.document.getRoot()
  const end = model.createPositionAt(root, 'end')
  const sel = model.document.selection.getFirstPosition()
  const inside = f.s.kind === 'text'
  const caretGoes = !!sel && sel.isAfter(f.cut)
  let moved: string
  let dist = 0
  if (f.s.kind === 'row') {
    // a table split between rows: the rows that go on, and everything after the table, as HTML
    const parts = splitHtml(ed.getData(), f.s)
    if (!parts || blockCount(ed.getData()) !== Array.from(editableEl()?.children || []).filter(el => !el.classList.contains('ck-fake-selection-container')).length) return
    moved = parts[1]
  } else {
    moved = ed.data.stringify(model.getSelectedContent(model.createSelection(model.createRange(f.move, end))))
    moved = markContinued(moved, f.s.kind === 'text' ? 'text' : f.s.kind === 'item' ? 'item' : null, f.olStart)
    dist = caretGoes && sel.isAfter(f.move) ? modelDistance(f.move, sel) : 0
  }
  applyingFlow = true
  try {
    model.enqueueChange({ isUndoable: false }, (w: any) => {
      if (f.s.kind === 'row') {
        const table = f.cut.parent
        // the part that stays keeps the columns and width it has now, as the part going on does
        // (splitHtml), so the two are drawn as one table
        if (f.s.cols && f.s.width) sizeModelTable(table, { cols: f.s.cols, width: f.s.width })
        w.remove(w.createRange(w.createPositionAfter(table), w.createPositionAt(root, 'end')))
        for (let k = table.childCount - 1; k >= f.cut.offset; k--) {
          const child = table.getChild(k)
          if (child?.is('element', 'tableRow')) w.remove(child)
        }
      } else {
        w.remove(w.createRange(f.cut, w.createPositionAt(root, 'end')))
      }
    })
  } finally {
    applyingFlow = false
  }
  page.content = ed.getData()
  markDirty(page)
  const idx = pages.value.indexOf(page)
  const next = pages.value[idx + 1]
  let target: BuilderPage
  if (next && next.flows_on && !next.linked_assignment) {
    next.content = joinFlow(moved, next.content || '')
    markDirty(next)
    target = next
  } else {
    target = insertLocalPage(idx + 1, moved, true)
  }
  await nextTick()
  await repaginateChain(idx + 1)
  // the teacher was writing in what moved on: they carry on writing there
  if (caretGoes && pages.value.includes(target)) {
    await openPage(target, f.s.kind === 'row' ? { atStart: true, fromFlow: true } : { distance: dist, inside, fromFlow: true })
  }
}

// Room on the open page: writing from the page that carries on from it comes back
const pullBack = async (page: BuilderPage) => {
  for (let guard = 0; guard < 6; guard++) {
    const ed = editorInstance
    const idx = pages.value.indexOf(page)
    const next = pages.value[idx + 1]
    if (!ed || !next || !next.flows_on || next.linked_assignment) return
    if (!hasContent(next.content || '')) {
      removeLocalPage(next, true)
      continue
    }
    const cur = ed.getData()
    const s = await probeSplit(page, idx, joinFlow(cur, next.content || ''), PULL_SAFETY)
    if (s === 'unknown' || page !== currentPage.value || ed.getData() !== cur) return
    const mapped = mapSplitToNext(cur, next.content || '', s)
    if (mapped === 'none') return
    let pulled = next.content || ''
    let rest = ''
    if (mapped !== 'all') {
      const parts = splitHtml(next.content || '', mapped)
      if (!parts) return
      ;[pulled, rest] = parts
    }
    if (!hasContent(pulled)) return
    appendToEditor(pulled)
    pullSeq = userEditSeq
    page.content = ed.getData()
    markDirty(page)
    if (!hasContent(rest)) {
      removeLocalPage(next, true)
      continue
    }
    next.content = rest
    markDirty(next)
    await repaginateChain(idx + 1)
    return
  }
}

// Writing that came back is added at the end of the open page - a split paragraph joins up again
const appendToEditor = (html: string) => {
  const ed = editorInstance
  const model = ed.model
  const t = takeContinued(html)
  const ranges = Array.from(model.document.selection.getRanges())
  applyingFlow = true
  try {
    model.enqueueChange({ isUndoable: false }, (w: any) => {
      const root = model.document.getRoot()
      const last = root.getChild(root.childCount - 1)
      const frag = ed.data.parse(t.html)
      const lastIsParagraph = last?.is('element', 'paragraph') && !last.hasAttribute('listItemId')
      const firstEl = frag.getChild(0)
      const rowsOf = (table: any) => Array.from(table.getChildren()).filter((c: any) => c.is('element', 'tableRow')) as any[]
      if (t.joinsTable && last?.is('element', 'table') && firstEl?.is('element', 'table')
        && rowsOf(last)[0]?.childCount === rowsOf(firstEl)[0]?.childCount) {
        // the rows that come back join the page's last table (before its caption)
        const lastRows = rowsOf(last)
        let at = w.createPositionAfter(lastRows[lastRows.length - 1])
        for (const row of rowsOf(firstEl)) {
          w.insert(row, at)
          at = w.createPositionAfter(row)
        }
        w.remove(firstEl)
        if (frag.childCount) model.insertContent(frag, w.createPositionAt(root, 'end'))
      } else if (lastIsParagraph && last.isEmpty) {
        model.insertContent(frag, w.createPositionAt(last, 0))
      } else if (t.joinsParagraph && lastIsParagraph) {
        const lastText = Array.from(last.getChildren()).map((c: any) => (c.is('$text') ? c.data : '')).join('')
        if (lastText && !/\s$/.test(lastText) && !/^\s/.test(t.firstText)) w.insertText(' ', last, 'end')
        model.insertContent(frag, w.createPositionAt(last, 'end'))
      } else {
        model.insertContent(frag, w.createPositionAt(root, 'end'))
      }
      try { w.setSelection(ranges) } catch { /* the caret stays where it is */ }
    })
  } finally {
    applyingFlow = false
  }
}

// A page and the pages that carry on from it, laid out again: each takes what fits, the rest goes
// on; pages that end up empty go, and new ones are added where needed. The open page is never one
// of them.
const repaginateChain = async (j: number) => {
  const head = pages.value[j]
  if (!head || head === currentPage.value) return
  const chain: BuilderPage[] = [head]
  for (let k = j + 1; k < pages.value.length; k++) {
    const p = pages.value[k]
    if (!p.flows_on || p.linked_assignment || p === currentPage.value) break
    chain.push(p)
  }
  let rest = chain.map(p => p.content || '').reduce((acc, c, n) => (n ? joinFlow(acc, c) : c), '')
  const pieces: string[] = []
  let incomplete = false
  for (let guard = 0; guard < 80; guard++) {
    const s = await probeSplit(chain[pieces.length] ?? null, j + pieces.length, rest)
    incomplete = incomplete || probeIncomplete
    const parts = s && s !== 'unknown' && s.kind !== 'stuck' ? splitHtml(rest, s) : null
    if (!parts || !hasContent(parts[1])) {
      pieces.push(rest)
      break
    }
    pieces.push(parts[0])
    rest = parts[1]
  }
  pieces.forEach((html, n) => {
    if (n < chain.length) {
      flowedKeys.add(chain[n]._key)
      if ((chain[n].content || '') !== html) {
        chain[n].content = html
        markDirty(chain[n])
      }
    } else {
      flowedKeys.add(insertLocalPage(pages.value.indexOf(chain[chain.length - 1]) + (n - chain.length) + 1, html, true)._key)
    }
  })
  for (let n = chain.length - 1; n >= pieces.length; n--) removeLocalPage(chain[n], true)
  // some pictures were still loading: laid out again once they are in (a few tries: a picture that
  // never loads must not keep it going)
  const tries = refitTries.get(head._key) ?? 0
  if (incomplete && tries < 3) {
    refitTries.set(head._key, tries + 1)
    refitKeys.add(head._key)
    scheduleFlow(4000)
  }
}

// A page that was already longer than a page when opened (written before pages flowed on) keeps its
// length until the teacher asks for the rest to move on
const noteLongPage = async (page: BuilderPage) => {
  if (page !== currentPage.value) return
  const found = await liveSplit()
  if (page !== currentPage.value) return
  if (found === 'stuck') stuckKey.value = page._key
  else if (found && !page._fresh && !page._touched) legacyLong.add(page._key)
}
const spreadLongPage = () => {
  const page = currentPage.value
  if (!page) return
  legacyLong.delete(page._key)
  page._touched = true
  runFlow()
}

// ---- Page break (Ctrl+Enter) and Blank page, from the ribbon's Insert > Pages ----
const pageBreakAtCaret = async () => {
  const ed = editorInstance
  const page = currentPage.value
  if (!ed || !page) return
  await flushFlow()
  forgetAllPages()
  const model = ed.model
  const root = model.document.getRoot()
  const range = model.createRange(model.document.selection.getFirstPosition(), model.createPositionAt(root, 'end'))
  const moved = model.hasContent(range) ? takeContinued(ed.data.stringify(model.getSelectedContent(model.createSelection(range)))).html : ''
  applyingFlow = true
  try {
    model.enqueueChange({ isUndoable: false }, (w: any) => w.remove(range))
  } finally {
    applyingFlow = false
  }
  page.content = ed.getData()
  page._touched = true
  markDirty(page)
  const idx = pages.value.indexOf(page)
  const next = pages.value[idx + 1]
  let target: BuilderPage
  if (next && next.flows_on && !next.linked_assignment) {
    // the page that carried on from this one now starts where the break is
    next.content = moved ? joinFlow(moved, next.content || '') : next.content
    next.flows_on = false
    markDirty(next)
    target = next
  } else {
    target = insertLocalPage(idx + 1, moved, false)
  }
  await repaginateChain(idx + 1)
  await openPage(target, { atStart: true })
}
const pageActions = {
  blankPage: () => insertPageAfter(currentPage.value),
  pageBreak: () => pageBreakAtCaret(),
  simulation: () => { if (currentPage.value) void openSimPicker(currentPage.value) }
}

// ---- Moving between pages from the keyboard and the mouse ----
const caretAtEdge = (edge: 'start' | 'end'): boolean => {
  const model = editorInstance?.model
  if (!model) return false
  const sel = model.document.selection
  if (!sel.isCollapsed) return false
  const root = model.document.getRoot()
  const pos = sel.getFirstPosition()
  if (!pos) return false
  const block = edge === 'start' ? root.getChild(0) : root.getChild(root.childCount - 1)
  return pos.parent === block && (edge === 'start' ? pos.isAtStart : pos.isAtEnd)
}
const onEditorKeydown = (evt: any, data: any) => {
  const e = data.domEvent as KeyboardEvent | undefined
  if (!e) return
  // Ctrl+A: every page, as in Word
  if (e.key.toLowerCase() === 'a' && (e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) {
    data.preventDefault()
    evt.stop()
    selectAllPages()
    return
  }
  if (allSelected.value) {
    if (e.key === 'Delete' || e.key === 'Backspace') {
      data.preventDefault()
      evt.stop()
      void clearAllPages()
      return
    }
    // any other key that isn't a shortcut goes back to the open page alone
    if (!e.ctrlKey && !e.metaKey && !['Control', 'Meta', 'Shift', 'Alt'].includes(e.key)) allSelected.value = false
  }
  // Ctrl+Enter: a page break at the caret, as in Word
  if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) {
    data.preventDefault()
    evt.stop()
    pageBreakAtCaret()
    return
  }
  if (e.shiftKey || e.altKey || e.ctrlKey || e.metaKey) return
  const i = currentIndex.value
  const prev = pages.value[i - 1]
  const next = pages.value[i + 1]
  const go = (page: BuilderPage, caret: CaretPlace) => {
    data.preventDefault()
    evt.stop()
    openPage(page, caret)
  }
  if (e.key === 'PageDown' && next) go(next, { atStart: true })
  else if (e.key === 'PageUp' && prev) go(prev, { atEnd: true })
  else if ((e.key === 'ArrowDown' || e.key === 'ArrowRight') && next && caretAtEdge('end')) go(next, { atStart: true })
  else if ((e.key === 'ArrowUp' || e.key === 'ArrowLeft' || e.key === 'Backspace') && prev && caretAtEdge('start')) go(prev, { atEnd: true })
}
// A click on another page opens it with the caret where the click was; a click in the open page's
// margins puts the caret at the nearest writing
const onSheetMouseDown = (page: BuilderPage, e: MouseEvent) => {
  if (e.button !== 0) return
  allSelected.value = false
  const point = { x: e.clientX, y: e.clientY }
  if (page !== currentPage.value) {
    e.preventDefault()
    openPage(page, { point })
    return
  }
  const editable = editableEl()
  if (editable && !editable.contains(e.target as Node)) {
    e.preventDefault()
    editorInstance.editing.view.focus()
    placeCaret({ point })
  }
}

const onEditorChange = () => {
  if (applyingFlow) return
  userEditSeq++
  // typed or pasted: that was for the open page only
  if (!liveStep) allSelected.value = false
  if (editorPage) {
    editorPage._touched = true
    // writing on a page that was already too long: it flows on like any other page now, as in Word
    // (only opening it to read leaves it as it is)
    // (a change to every page at once leaves the long ones as they are too)
    if (!liveStep) legacyLong.delete(editorPage._key)
  }
  hasUnsavedChanges.value = true
  if (autosaveStatus.value !== 'saving') autosaveStatus.value = 'idle'
  if (contentSyncTimer) clearTimeout(contentSyncTimer)
  contentSyncTimer = window.setTimeout(() => { contentSyncTimer = null; syncFromEditor() }, 400)
  // As in Word: the moment the cursor goes below the foot of the page (Enter on the last line, or
  // typing on past it), the writing moves on and the cursor with it; otherwise after a short pause
  requestAnimationFrame(() => scheduleFlow(caretPastPageEnd() ? 0 : FLOW_IDLE_MS))
}
// Whether the cursor is below where the page's writing must stop
const caretPastPageEnd = (): boolean => {
  const page = currentPage.value
  const sheet = page ? sheetEls[page._key] : null
  const sel = window.getSelection()
  if (!sheet || !sel || !sel.rangeCount || !editableEl()?.contains(sel.anchorNode)) return false
  let bottom = sel.getRangeAt(0).getBoundingClientRect().bottom
  // (an empty line has no box of its own for the cursor: its paragraph's is used)
  if (!bottom) {
    const node = sel.anchorNode
    const el = node && node.nodeType === Node.ELEMENT_NODE ? (node as Element) : node?.parentElement
    bottom = el?.getBoundingClientRect().bottom ?? 0
  }
  return bottom > pageLimitY(sheet) + 1
}
let contentSyncTimer: number | null = null

const onDragStart = (index: number) => {
  draggedIndex.value = index
}

const onDragOver = () => {
  // Allow drop
}

const onDrop = async (dropIndex: number) => {
  if (draggedIndex.value === null || draggedIndex.value === dropIndex) return
  if (!await flushAutosave()) { draggedIndex.value = null; return }

  const dragIndex = draggedIndex.value
  const newPages = [...pages.value]
  const [draggedPage] = newPages.splice(dragIndex, 1)
  newPages.splice(dropIndex, 0, draggedPage)

  pages.value = newPages

  try {
    const pageOrders = newPages.map((page, idx) => ({
      id: page.id,
      order_number: idx + 1
    }))

    await axios.post(`${API_BASE}/teacher/enotes/topics/${topicId.value}/reorder`, {
      page_orders: pageOrders
    })

    await loadTopic()
  } catch (error) {
    console.error('Failed to reorder pages:', error)
    await loadTopic()
  }

  draggedIndex.value = null
}

const onDragEnd = () => {
  draggedIndex.value = null
}

// ---- Ctrl+A: every page at once ----
// The open page is selected in the editor and the others are drawn as selected. Formatting then used
// runs on the open page as always and is repeated on each other page (utils/enoteAllPages.ts); the
// pages are laid out again after. Undo puts back every page as it was, not only the open one.
const ckRef = ref<{ createTwin: () => Promise<any> } | null>(null)
const allSelected = ref(false)
let twin: Promise<any> | null = null
const getTwin = () => {
  if (!twin) {
    twin = ckRef.value ? ckRef.value.createTwin() : Promise.reject(new Error('The editor is not ready'))
    twin.catch(() => { twin = null })
  }
  return twin
}
const selectAllPages = () => {
  if (!editorInstance) return
  selectWholePage(editorInstance)
  allSelected.value = pages.value.length > 1
  // made now, so the first change is quick
  if (allSelected.value) getTwin().catch(error => console.error('All pages: second editor failed', error))
}

// The changes still being made on the other pages, one after another
let allWork: Promise<unknown> = Promise.resolve()
let allWorkCount = 0
let flowWaiting = false
const allPagesSettled = async () => { while (allWorkCount) await allWork }
const queueAllWork = (fn: () => Promise<void>) => {
  allWorkCount++
  allWork = allWork.then(async () => {
    try {
      // pages being laid out are let finish (unless the layout is itself waiting for this)
      if (flowBusy && !flowWaiting) await flowDone
      await fn()
    } catch (error) {
      console.error('Changing every page failed:', error)
      toast.error('Only the open page was changed. Please try again.')
    } finally {
      allWorkCount--
    }
  })
}

// Undo and redo of a change to every page: the whole topic's writing as it was. Only used while
// nothing else has been written since (`seq`), so it can never take away later work.
interface AllPagesShot { pages: { page: BuilderPage; content: string; flows_on: boolean; long: boolean; flowed: boolean }[] }
interface AllPagesUndo { shot: AllPagesShot; seqBefore: number; seq: number }
let undoAll: AllPagesUndo[] = []
let redoAll: AllPagesUndo[] = []
const forgetAllPages = () => {
  allSelected.value = false
  undoAll = []
  redoAll = []
}
const takeShot = (): AllPagesShot => ({
  pages: pages.value.map(page => ({
    page,
    content: page === editorPage && editorInstance ? editorInstance.getData() : page.content || '',
    flows_on: !!page.flows_on,
    long: legacyLong.has(page._key),
    flowed: flowedKeys.has(page._key)
  }))
})
const putBack = (shot: AllPagesShot) => {
  const keep = new Set(shot.pages.map(s => s.page))
  if (currentPage.value && !keep.has(currentPage.value)) {
    const home = shot.pages.find(s => pages.value.includes(s.page))
    if (!home) return
    showPage(home.page)
  }
  for (const p of [...pages.value]) if (!keep.has(p)) removeLocalPage(p, true)
  shot.pages.forEach((s, i) => {
    if (!pages.value.includes(s.page)) {
      // a page that emptied and went when the writing got smaller: made again
      const gone = s.page
      const back = insertLocalPage(i, s.content, s.flows_on)
      back.title = gone.title
      back.is_active = gone.is_active
      for (const u of [...undoAll, ...redoAll]) for (const o of u.shot.pages) if (o.page === gone) o.page = back
      s.page = back
    }
  })
  for (const s of shot.pages) {
    const p = s.page
    // laid out as it was: a page from before pages flowed on keeps its length
    if (s.long) legacyLong.add(p._key)
    if (!s.flowed) flowedKeys.delete(p._key)
    refitKeys.delete(p._key)
    if ((p.content || '') !== s.content || !!p.flows_on !== s.flows_on) {
      p.content = s.content
      p.flows_on = s.flows_on
      markDirty(p)
    }
    if (p === editorPage) setEditorData(s.content)
  }
}
const stepBack = async (from: AllPagesUndo[], to: AllPagesUndo[]) => {
  await flushFlow()
  const top = from[from.length - 1]
  if (!top || top.seq !== userEditSeq) return
  from.pop()
  const now = takeShot()
  const wasAll = allSelected.value
  putBack(top.shot)
  // the change before this one can be undone next
  to.push({ shot: now, seqBefore: top.seq, seq: top.seqBefore })
  userEditSeq = top.seqBefore
  allSelected.value = wasAll && pages.value.length > 1
  editorInstance?.editing.view.focus()
  if (allSelected.value) selectWholePage(editorInstance)
  else placeCaret({ atStart: true })
}

// Pages whose writing changed are laid out again, from the first page of each run
const layOutAllPages = (leave: Set<string>) => {
  pages.value.forEach((p, i) => {
    if (p === currentPage.value || leave.has(p._key)) return
    if (!p.flows_on || p.linked_assignment || i === 0 || pages.value[i - 1] === currentPage.value) refitKeys.add(p._key)
  })
  scheduleFlow(0)
}
let liveStep: { name: string; value: unknown; shot: AllPagesShot; seq: number } | null = null
const remember = (shot: AllPagesShot, seqBefore: number) => {
  undoAll.push({ shot, seqBefore, seq: userEditSeq })
  if (undoAll.length > 20) undoAll.shift()
  redoAll = []
}
const watchAllPages = (editor: any) => {
  for (const name of ALL_PAGES_COMMANDS) {
    const command = editor.commands.get(name)
    if (!command) continue
    command.on('execute', () => {
      // (a command that runs others, like Increase indent, counts once)
      if (!allSelected.value || liveStep || !command.isEnabled) return
      selectWholePage(editor)
      liveStep = { name, value: command.value, shot: takeShot(), seq: userEditSeq }
      queueMicrotask(() => { liveStep = null })
    }, { priority: 'highest' })
    command.on('execute', (_evt: any, args: any[]) => {
      const live = liveStep
      if (!live || live.name !== name) return
      liveStep = null
      const step = stepFor(name, args[0], live.value, command.value)
      // counted as a change even when the open page had nothing to change
      if (userEditSeq === live.seq) userEditSeq++
      remember(live.shot, live.seq)
      // pages longer than a page from before pages flowed on: not split because of this
      const wasLong = new Set(longKeys.value)
      queueAllWork(async () => {
        const second = await getTwin()
        let failed = 0
        for (const page of [...pages.value]) {
          if (page === editorPage || !hasContent(page.content || '')) continue
          try {
            const html = applyStep(second, page.content || '', step)
            if (html === page.content) continue
            page.content = html
            markDirty(page)
          } catch (error) {
            failed++
            console.error(`Page ${page.order_number} was not changed:`, error)
          }
        }
        if (failed) toast.error(`${failed} page${failed === 1 ? ' was' : 's were'} not changed. Open ${failed === 1 ? 'it' : 'them'} and try again.`)
        layOutAllPages(wasLong)
      })
    }, { priority: 'lowest' })
  }
  // the ribbon's Select All
  editor.commands.get('selectAll')?.on('execute', (evt: any) => {
    evt.stop()
    selectAllPages()
  }, { priority: 'highest' })
  // ahead of the check that stops a command with nothing of its own to undo
  const over = (name: string, from: () => AllPagesUndo[], to: () => AllPagesUndo[]) => editor.commands.get(name)?.on('execute', (evt: any) => {
    const stack = from()
    if (!stack.length || stack[stack.length - 1].seq !== userEditSeq) return
    evt.stop()
    void stepBack(stack, to())
  }, { priority: 'highest' })
  over('undo', () => undoAll, () => redoAll)
  over('redo', () => redoAll, () => undoAll)

  const view = editor.editing.view.document
  // Copy takes every page's writing
  view.on('clipboardOutput', (_evt: any, data: any) => {
    if (allSelected.value) data.content = editor.data.processor.toView(allPagesHtml())
  }, { priority: 'highest' })
  view.on('cut', (evt: any, data: any) => {
    if (!allSelected.value) return
    evt.stop()
    data.preventDefault()
    view.fire('clipboardOutput', { dataTransfer: data.dataTransfer, content: editor.data.processor.toView(allPagesHtml()), method: 'copy' })
    void clearAllPages()
  }, { priority: 'highest' })
}
const allPagesHtml = (): string => {
  syncFromEditor()
  return pages.value.reduce((all, p, i) => (i && p.flows_on ? joinFlow(all, p.content || '') : all + (p.content || '')), '')
}
// Delete with every page selected: asked first, since it empties the whole topic
const clearAllPages = async () => {
  const n = pages.value.length
  const yes = await confirmDialog.open({
    title: `Clear all ${n} pages?`,
    message: `This removes the writing on all ${n} pages of this topic, not only this one. You can undo it with Ctrl+Z, or bring pages back from History.`,
    confirmLabel: 'Clear all pages', danger: true
  })
  const ed = editorInstance
  if (!ed) return
  if (!yes) {
    allSelected.value = false
    ed.editing.view.focus()
    return
  }
  await flushFlow()
  const shot = takeShot()
  const seq = userEditSeq
  allSelected.value = false
  selectWholePage(ed)
  ed.model.change(() => ed.model.deleteContent(ed.model.document.selection))
  if (userEditSeq === seq) userEditSeq++
  remember(shot, seq)
  syncFromEditor()
  for (const p of [...pages.value]) {
    if (p === editorPage) continue
    // a page that only carried on from another goes; one the teacher started stays, empty
    if (p.flows_on && !p.linked_assignment && !p.lab_experiment && !p.narrations?.length) removeLocalPage(p)
    else if (p.content) {
      p.content = ''
      markDirty(p)
    }
  }
  ed.editing.view.focus()
}

const onEditorReady = (editor: any) => {
  editorInstance = editor
  editorPage = currentPage.value
  // the page may have changed while the editor was being made
  if (editorPage) setEditorData(editorPage.content || '')
  editor.model.document.on('change:data', onEditorChange)
  // ahead of CKEditor's own handling (it stops Enter before lower priorities see it)
  editor.editing.view.document.on('keydown', onEditorKeydown, { priority: 'highest' })
  watchAllPages(editor)
  nextTick(() => {
    if (currentPage.value) noteLongPage(currentPage.value)
    measureLongSheets()
    repairSplitTables().catch(err => console.warn('Split table repair skipped', err))
    importPendingWord()
  })
}

// ---- Notes from a Word document (only where the super admin allows it: Admin > Settings) ----
// The document goes into the open page if it is still empty, otherwise onto a new page after it;
// then it flows on over as many pages as it needs, exactly as if it had been typed.
const wordAllowed = ref(false)
const importingWord = ref(false)
const importWordFile = async (file: File) => {
  if (importingWord.value || !topic.value) return
  importingWord.value = true
  try {
    const { html, picturesLeftOut, pictureProblem } = await readWordDocument(file)
    await flushFlow()
    forgetAllPages()
    syncFromEditor()
    let page = currentPage.value
    if (!page || hasContent(page.content || '')) {
      page = insertLocalPage(page ? pages.value.indexOf(page) + 1 : pages.value.length, '', false)
    }
    await openPage(page, { atStart: true })
    if (!editorInstance || editorPage !== page) throw new Error('The editor is not ready yet. Wait a moment and try again.')
    setEditorData(html)
    page.content = editorInstance.getData()
    page._touched = true
    legacyLong.delete(page._key)
    markDirty(page)
    await nextTick()
    await runFlow()
    const first = pages.value.indexOf(page) + 1
    toast.success(`"${file.name}" is in, from page ${first}. Check it and edit as you need.`)
    if (picturesLeftOut) {
      const why = pictureProblem ? ` (${pictureProblem})` : ' (Word drawings and charts come in only as pictures)'
      toast.warning(`${picturesLeftOut} picture${picturesLeftOut === 1 ? '' : 's'} could not be brought in${why}. Add ${picturesLeftOut === 1 ? 'it' : 'them'} with Insert > Picture.`, 9000)
    }
  } catch (error: any) {
    console.error('Word import failed:', error)
    toast.error(error?.message || 'That Word document could not be read.')
  } finally {
    importingWord.value = false
  }
}
const onWordPicked = (e: Event) => {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file) void importWordFile(file)
}
// A document chosen while the topic was being created comes in once the builder and editor are ready
const importPendingWord = () => {
  if (!topic.value || !currentPage.value || !editorInstance) return
  const file = takePendingWordImport(topic.value.id)
  if (file) void importWordFile(file)
}

const onEditorError = (error: any) => {
  console.error('ENoteBuilder: CKEditor error', error)
}

const movePageUp = async (index: number) => {
  if (index === 0) return
  if (!await flushAutosave()) return

  const newPages = [...pages.value]
  const [page] = newPages.splice(index, 1)
  newPages.splice(index - 1, 0, page)
  pages.value = newPages

  try {
    const pageOrders = newPages.map((page, idx) => ({
      id: page.id,
      order_number: idx + 1
    }))

    await axios.post(`${API_BASE}/teacher/enotes/topics/${topicId.value}/reorder`, {
      page_orders: pageOrders
    })

    await loadTopic()
  } catch (error) {
    console.error('Failed to move page up:', error)
    await loadTopic()
  }
}

const movePageDown = async (index: number) => {
  if (index === pages.value.length - 1) return
  if (!await flushAutosave()) return

  const newPages = [...pages.value]
  const [page] = newPages.splice(index, 1)
  newPages.splice(index + 1, 0, page)
  pages.value = newPages

  try {
    const pageOrders = newPages.map((page, idx) => ({
      id: page.id,
      order_number: idx + 1
    }))

    await axios.post(`${API_BASE}/teacher/enotes/topics/${topicId.value}/reorder`, {
      page_orders: pageOrders
    })

    await loadTopic()
  } catch (error) {
    console.error('Failed to move page down:', error)
    await loadTopic()
  }
}

// --- One-time link from this eNote topic to the admin-authored curriculum bank
// (enote_curriculum_topics/enote_learning_outcomes) - reuses the same cascading
// Year -> Term -> Theme/Branch -> Topic endpoint AssignmentBuilder.vue's LOA/AOI picker uses.
// Unlike that picker, Academic Year is asked directly here since eNote topics carry no year of
// their own to auto-derive it from. ---
interface CurriculumMetaOption { id: number; name: string }
interface CurriculumTopicMetaOption { id: number; topic: string }
interface CurriculumMeta {
  academic_years: CurriculumMetaOption[]
  terms: CurriculumMetaOption[]
  themes: string[]
  topics: CurriculumTopicMetaOption[]
}
interface CurriculumTopicDetail {
  topic: string
  theme_branch: string
  competence: string
  learning_outcomes: string[]
  learning_outcome_ids: number[]
  // Which term the admin scoped this curriculum entry to - the system already knows this once a
  // topic is curriculum-linked, so LOA/AOI quick-create never asks for Term again; it's sent on
  // the created assignment straight from here.
  term_id: number
}

// Same "Year" options AssignmentBuilder.vue's Target Audience section uses, for the LOA/AOI
// quick-create modals below (a plain year value on the created assignment, independent of
// whichever year/term the linked curriculum topic itself happens to be scoped to).
const academicYears = ref<{ academic_year: string }[]>([])
const loadAcademicYears = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/classes/academic-years`)
    if (response.data.success) academicYears.value = response.data.data
  } catch (error) {
    console.error('Failed to load academic years:', error)
  }
}

// The school-wide "current term" (terms.is_current, the same flag Marksheet/Report Card already
// key off) - a topic's teacher is virtually always linking curriculum for the term they're
// actually teaching in right now, so the Curriculum Link modal auto-selects Year+Term to this
// instead of asking the teacher to pick both by hand. Reuses the existing report-cards/terms
// endpoint (no new route) rather than adding a bespoke "current term" lookup.
const currentTermInfo = ref<{ name: string; academic_year: string | null } | null>(null)
const loadCurrentTermInfo = async () => {
  try {
    const response = await axios.get(`${API_BASE}/teacher/report-cards/terms`)
    if (response.data.success) {
      const current = (response.data.data.terms || []).find((t: any) => t.is_current)
      currentTermInfo.value = current ? { name: current.name, academic_year: current.academic_year } : null
    }
  } catch (error) {
    console.error('Failed to load current term:', error)
  }
}

const showCurriculumLinkModal = ref(false)
const curriculumMeta = ref<CurriculumMeta | null>(null)
const curriculumLinkSelection = ref<{ academic_year_id: number | ''; term_id: number | ''; theme_branch: string; curriculum_topic_id: number | '' }>({
  academic_year_id: '', term_id: '', theme_branch: '', curriculum_topic_id: ''
})
const linkedCurriculumTopic = ref<CurriculumTopicDetail | null>(null)
const savingCurriculumLink = ref(false)
const curriculumLinkError = ref('')

const loadLinkedCurriculumTopic = async () => {
  linkedCurriculumTopic.value = null
  if (!topic.value?.curriculum_topic_id) return
  try {
    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/topics/${topic.value.curriculum_topic_id}`)
    if (response.data.success) linkedCurriculumTopic.value = response.data.data
  } catch (error) {
    console.error('Failed to load linked curriculum topic:', error)
  }
}

const loadCurriculumLinkMeta = async () => {
  if (!topic.value) return
  try {
    const params: Record<string, string> = { subject_id: String(topic.value.subject_id) }
    if (topic.value.class_id) params.class_id = String(topic.value.class_id)
    if (curriculumLinkSelection.value.academic_year_id) params.academic_year_id = String(curriculumLinkSelection.value.academic_year_id)
    if (curriculumLinkSelection.value.term_id) params.term_id = String(curriculumLinkSelection.value.term_id)
    if (curriculumLinkSelection.value.theme_branch) params.theme_branch = curriculumLinkSelection.value.theme_branch

    const response = await axios.get(`${API_BASE}/teacher/enotes/curriculum/meta`, { params })
    if (response.data.success) curriculumMeta.value = response.data.data
  } catch (error) {
    console.error('Failed to load curriculum meta:', error)
  }
}

const onCurriculumLinkStepChange = async (changed: 'academic_year_id' | 'term_id' | 'theme_branch') => {
  if (changed === 'academic_year_id') {
    curriculumLinkSelection.value.term_id = ''
    curriculumLinkSelection.value.theme_branch = ''
    curriculumLinkSelection.value.curriculum_topic_id = ''
  } else if (changed === 'term_id') {
    curriculumLinkSelection.value.theme_branch = ''
    curriculumLinkSelection.value.curriculum_topic_id = ''
  } else {
    curriculumLinkSelection.value.curriculum_topic_id = ''
  }
  await loadCurriculumLinkMeta()
}

const openCurriculumLinkModal = async () => {
  curriculumLinkError.value = ''
  curriculumLinkSelection.value = { academic_year_id: '', term_id: '', theme_branch: '', curriculum_topic_id: '' }
  curriculumMeta.value = null
  showCurriculumLinkModal.value = true
  await loadCurriculumLinkMeta()

  // Auto-select the current term (and its year) if curriculum data actually exists for it -
  // matched by name, same as AssignmentBuilder.vue's own Year auto-fill, since these dropdowns
  // are only ever populated with years/terms that have curriculum entries. Falls back to leaving
  // both for manual selection if there's no curriculum yet for the current term specifically.
  if (!currentTermInfo.value) return
  const metaAfterYearsLoad = curriculumMeta.value as CurriculumMeta | null
  const matchedYear = metaAfterYearsLoad?.academic_years.find(y => y.name === currentTermInfo.value!.academic_year)
  if (!matchedYear) return
  curriculumLinkSelection.value.academic_year_id = matchedYear.id
  await loadCurriculumLinkMeta()

  const metaAfterTermsLoad = curriculumMeta.value as CurriculumMeta | null
  const matchedTerm = metaAfterTermsLoad?.terms.find(t => t.name === currentTermInfo.value!.name)
  if (!matchedTerm) return
  curriculumLinkSelection.value.term_id = matchedTerm.id
  await loadCurriculumLinkMeta()
}

const saveCurriculumLink = async () => {
  if (!topic.value || !curriculumLinkSelection.value.curriculum_topic_id) return
  savingCurriculumLink.value = true
  curriculumLinkError.value = ''
  try {
    await axios.put(`${API_BASE}/teacher/enotes/topics/${topic.value.id}`, {
      curriculum_topic_id: curriculumLinkSelection.value.curriculum_topic_id
    })
    topic.value.curriculum_topic_id = Number(curriculumLinkSelection.value.curriculum_topic_id)
    await loadLinkedCurriculumTopic()
    showCurriculumLinkModal.value = false
  } catch (err: any) {
    curriculumLinkError.value = err.response?.data?.message || 'Failed to link curriculum topic'
  } finally {
    savingCurriculumLink.value = false
  }
}

// --- Per-page Learning Outcome Assessment (LOA) quick-create - attached to currentPage via
// enote_page_id, so it's shown to students the moment they finish reading this one page (see
// ENotePreview.vue's per-page Ignore/Attempt prompt). Reuses
// Teacher\AssignmentController::create()/updateCurriculum() exactly as the full builder does. ---
const showLoaModal = ref(false)
const loaForm = ref<{ learning_outcome_id: number | ''; academic_year: string; weight: string; startMode: 'now' | 'scheduled'; open_at: string; due_date: string }>({
  learning_outcome_id: '', academic_year: '', weight: '', startMode: 'now', open_at: '', due_date: ''
})
const creatingLoa = ref(false)
const loaError = ref('')

// Defaults Year to the current calendar year when it's actually one of the options (same
// no-op-if-absent pattern AssignmentBuilder.vue's own Target Audience section uses) - one less
// thing to pick given the system already knows the term (via the topic's curriculum link) and
// defaults the start time to right now.
const defaultAcademicYear = (): string => {
  const currentYear = new Date().getFullYear().toString()
  return academicYears.value.some(y => y.academic_year === currentYear) ? currentYear : ''
}

// ---- An Item Bank question used as this page's LOA or the topic's AOI ----
// The assessment is the ordinary one (marked, on the Learning Map); the question is copied into it
// in the assessment builder, which opens with it added (?itembank=&itembank_page=).
const pendingItem = ref<{ item_id: number; item_page: number } | null>(null)
const editWithItem = (assignmentId: number | string) => {
  const item = pendingItem.value
  pendingItem.value = null
  return item
    ? { path: `/teacher/assignments/${assignmentId}/edit`, query: { itembank: String(item.item_id), itembank_page: String(item.item_page) } }
    : `/teacher/assignments/${assignmentId}/edit`
}
const useItemAsAssessment = async (pick: { item_id: number; item_page: number; purpose: string }) => {
  if (!topic.value || !currentPage.value) return
  if (!await flushAutosave()) return
  pendingItem.value = { item_id: pick.item_id, item_page: pick.item_page }
  if (pick.purpose === 'loa') {
    if (currentPage.value.linked_assignment) {
      // This page already has its LOA - add the question to it
      router.push(editWithItem(currentPage.value.linked_assignment.id))
      return
    }
    if (!topic.value.curriculum_topic_id) {
      pendingItem.value = null
      toast.error('Link this topic to the curriculum first (Curriculum Link in this panel) - a Learning Outcome Assessment needs its outcome.')
      return
    }
    openLoaModal()
  } else if (pick.purpose === 'aoi') {
    if (topic.value.linked_assignment) {
      router.push(editWithItem(topic.value.linked_assignment.id))
      return
    }
    openAoiModal()
  }
}

// The bar under a page: its LO (that page opens first), the topic's AOI
const openLoaFor = async (page: BuilderPage) => {
  await openPage(page)
  openLoaModal()
}
const openAoiFor = async (page: BuilderPage) => {
  await openPage(page)
  openAoiModal()
}

// ---- Simulations on a page (Simulation Studio) ----
// Placed in the page's writing where the cursor is (a figure CKEditor shows as a box of its height);
// the page's save tells the server which placements the page holds (SimulationPlacements::syncPage)
const simPicker = ref<{ page: BuilderPage } | null>(null)
const simManager = ref<{ page: BuilderPage } | null>(null)
const SIM_SUBJECTS: [RegExp, string][] = [[/phys/i, 'physics'], [/math/i, 'mathematics'], [/geog/i, 'geography'], [/econ|entre/i, 'economics'], [/chem/i, 'chemistry'], [/bio/i, 'biology'], [/agric/i, 'agriculture'], [/\bict\b|computer/i, 'ict']]
const simSubjectHint = computed(() => {
  const name = String(topic.value?.subject_name || '')
  return SIM_SUBJECTS.find(([re]) => re.test(name))?.[1] || ''
})
const openSimPicker = async (page: BuilderPage) => {
  // a page just added gets its id from the server first
  if (page.id < 0 && (!await flushAutosave() || page.id < 0)) return
  simPicker.value = { page }
}
const openSimFor = async (page: BuilderPage) => {
  if (!simIdsIn(page.content || '').length) return openSimPicker(page)
  // the list comes from the saved page
  if (!await flushAutosave() || page.id < 0) return
  simManager.value = { page }
}
const onSimInserted = async (v: { url: string; placementId: number; title: string }) => {
  const page = simPicker.value?.page
  simPicker.value = null
  if (!page) return
  if (page !== currentPage.value || !editorInstance) await openPage(page, { atEnd: true })
  if (!editorInstance) return
  editorInstance.editing.view.focus()
  editorInstance.execute('mediaEmbed', v.url)
  syncFromEditor()
  toast.success(`"${v.title}" is on page ${page.order_number}. Use Sim on the page bar to change its size or take it off.`)
  // saved now, so the placement is the page's at once
  await flushAutosave()
}
// change the page's own copy (the open page through the editor, as an edit the teacher can undo)
const changeSimInPage = (page: BuilderPage, change: (html: string) => string) => {
  forgetAllPages()
  if (page === editorPage && editorInstance) {
    const next = change(editorInstance.getData())
    setEditorData(next)
    syncFromEditor()
  } else {
    const next = change(page.content || '')
    if (next !== page.content) {
      page.content = next
      markDirty(page)
    }
  }
  void flushAutosave()
}
const onSimResize = (v: { id: number; height: number; width: number; title: string }) => {
  const page = simManager.value?.page
  // the name the teacher gave it on the page stays
  if (page) changeSimInPage(page, html => updateSimInHtml(html, v.id, { height: v.height, width: v.width }))
}
// changed right on the page: an edge dragged, its parts zoomed, renamed in its bar (one undo step)
const onDeskSimChange = (id: number, change: { height?: number; width?: number; title?: string; zoom?: number }) => {
  const page = editorPage && editorInstance && simIdsIn(editorInstance.getData()).includes(id)
    ? editorPage
    : pages.value.find(pg => simIdsIn(pg.content || '').includes(id))
  if (page) changeSimInPage(page, html => updateSimInHtml(html, id, change))
}
const onSimRemove = (id: number) => {
  const page = simManager.value?.page
  if (page) changeSimInPage(page, html => removeSimFromHtml(html, id))
}

// ---- A page's Virtual Lab experiment ----
interface LabExperiment { id: number; title: string; category?: string | null; status?: string | null; subject_id?: number | null; subject_name?: string | null; is_template?: boolean | number }
const labPicker = ref<{ page: BuilderPage; search: string; loading: boolean; saving: boolean; error: string } | null>(null)
const labExperiments = ref<LabExperiment[]>([])
const labPickerList = computed(() => {
  const q = (labPicker.value?.search || '').trim().toLowerCase()
  const subject = topic.value?.subject_id
  return labExperiments.value
    .filter(e => !q || `${e.title} ${e.category || ''} ${e.subject_name || ''}`.toLowerCase().includes(q))
    // this topic's subject first
    .sort((a, b) => Number(b.subject_id === subject) - Number(a.subject_id === subject) || a.title.localeCompare(b.title))
})
const openLabPicker = async (page: BuilderPage) => {
  // a page just added gets its id from the server first
  if (page.id < 0 && (!await flushAutosave() || page.id < 0)) return
  labPicker.value = { page, search: '', loading: true, saving: false, error: '' }
  try {
    // the teacher's own experiments and the department library, whatever term they were set in:
    // a page can carry any of them, and students open it from the page in any term
    const [mine, library] = await Promise.all([
      axios.get(`${API_BASE}/teacher/virtual-lab/experiments`),
      axios.get(`${API_BASE}/teacher/virtual-lab/experiments`, { params: { templates: '1' } }),
    ])
    const seen = new Set<number>()
    labExperiments.value = [
      ...(mine.data?.data?.experiments || []).filter((e: any) => !Number(e.is_template)),
      ...(library.data?.data?.experiments || []),
    ].filter((e: any) => e.status !== 'disabled' && !seen.has(e.id) && seen.add(e.id))
  } catch (err: any) {
    if (labPicker.value) labPicker.value.error = err?.response?.data?.message || 'Could not load your experiments'
  } finally {
    if (labPicker.value) labPicker.value.loading = false
  }
}
const linkLab = async (experimentId: number | null) => {
  const picker = labPicker.value
  if (!picker) return
  picker.saving = true
  try {
    const res = await axios.put(`${API_BASE}/teacher/enotes/pages/${picker.page.id}/lab`, { experiment_id: experimentId })
    picker.page.lab_experiment = res.data?.data?.lab_experiment ?? null
    toast.success(experimentId ? 'Students can now open this experiment from the page' : 'Experiment link removed')
    labPicker.value = null
  } catch (err: any) {
    picker.error = err?.response?.data?.message || 'Could not link the experiment'
  } finally {
    picker.saving = false
  }
}

const openLoaModal = () => {
  loaError.value = ''
  loaForm.value = { learning_outcome_id: '', academic_year: defaultAcademicYear(), weight: '', startMode: 'now', open_at: '', due_date: '' }
  showLoaModal.value = true
}

const createLoaAssessment = async () => {
  if (!topic.value || !currentPage.value || !loaForm.value.learning_outcome_id || !loaForm.value.academic_year) return
  if (loaForm.value.startMode === 'scheduled' && !loaForm.value.open_at) return
  // a page just added gets its id from the server first
  if (!await flushAutosave() || currentPage.value.id < 0) return
  creatingLoa.value = true
  loaError.value = ''
  try {
    const response = await axios.post(`${API_BASE}/teacher/assignments`, {
      title: `${topic.value.title} - Page ${currentPage.value.order_number} Learning Outcome Assessment`,
      total_marks: 0,
      due_date: loaForm.value.due_date,
      open_at: loaForm.value.startMode === 'scheduled' ? loaForm.value.open_at : null,
      subject_id: topic.value.subject_id,
      scope: topic.value.class_group_name ? 'all_streams' : 'stream',
      class_id: topic.value.class_id,
      class_group_name: topic.value.class_group_name,
      enote_topic_id: topic.value.id,
      enote_page_id: currentPage.value.id,
      assessment_category: 'LOA',
      academic_year: loaForm.value.academic_year,
      // Term is never asked here - the system already knows it from the topic's own curriculum
      // link (linkedCurriculumTopic.term_id), same admin-defined term the outcome itself belongs to.
      term_id: linkedCurriculumTopic.value?.term_id ?? null,
      weight: loaForm.value.weight || null,
    })
    const assignmentId = response.data.data.id
    await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/curriculum`, {
      curriculum_topic_id: topic.value.curriculum_topic_id,
      learning_outcome_ids: [Number(loaForm.value.learning_outcome_id)]
    })
    showLoaModal.value = false
    router.push(editWithItem(assignmentId))
  } catch (err: any) {
    loaError.value = err.response?.data?.message || 'Failed to create assessment'
  } finally {
    creatingLoa.value = false
  }
}

// --- Topic-level AOI quick-create - reuses the same topic.linked_assignment slot the older
// generic "Create Assessment" quick-link (ENotePreview.vue's header) also fills, just pre-set to
// assessment_category: 'AOI' and linked to this topic's curriculum topic wholesale. ---
const showAoiModal = ref(false)
const aoiForm = ref<{ academic_year: string; weight: string; startMode: 'now' | 'scheduled'; open_at: string; due_date: string }>({
  academic_year: '', weight: '', startMode: 'now', open_at: '', due_date: ''
})
const creatingAoi = ref(false)
watch([() => showLoaModal.value, () => showAoiModal.value], ([loa, aoi]) => {
  // Closing the form without creating drops the pending question
  if (!loa && !aoi && !creatingLoa.value && !creatingAoi.value) pendingItem.value = null
})
const aoiError = ref('')

// A suggested scenario to start the AOI from (optional)
const aoiScenario = ref<AoiSuggestion | null>(null)
const showAoiSuggest = ref(false)
const aoiScenarioMarks = computed(() => (aoiScenario.value ? totalMarks(aoiScenario.value) : 0))

const openAoiModal = () => {
  aoiError.value = ''
  aoiScenario.value = null
  aoiForm.value = { academic_year: defaultAcademicYear(), weight: '', startMode: 'now', open_at: '', due_date: '' }
  showAoiModal.value = true
}

const createAoiAssessment = async () => {
  if (!topic.value || !aoiForm.value.academic_year) return
  if (aoiForm.value.startMode === 'scheduled' && !aoiForm.value.open_at) return
  creatingAoi.value = true
  aoiError.value = ''
  try {
    const response = await axios.post(`${API_BASE}/teacher/assignments`, {
      title: `${topic.value.title} AOI Assessment`,
      total_marks: aoiScenarioMarks.value,
      rubric: aoiScenario.value ? markingGuideJson(aoiScenario.value) : null,
      due_date: aoiForm.value.due_date,
      open_at: aoiForm.value.startMode === 'scheduled' ? aoiForm.value.open_at : null,
      subject_id: topic.value.subject_id,
      scope: topic.value.class_group_name ? 'all_streams' : 'stream',
      class_id: topic.value.class_id,
      class_group_name: topic.value.class_group_name,
      enote_topic_id: topic.value.id,
      assessment_category: 'AOI',
      academic_year: aoiForm.value.academic_year,
      // Same as LOA - the system already knows the term from the topic's curriculum link.
      term_id: linkedCurriculumTopic.value?.term_id ?? null,
      weight: aoiForm.value.weight || null,
    })
    const assignmentId = response.data.data.id
    if (topic.value.curriculum_topic_id) {
      await axios.put(`${API_BASE}/teacher/assignments/${assignmentId}/curriculum`, {
        topic_ids: [topic.value.curriculum_topic_id]
      })
    }
    // The chosen scenario becomes the AOI's question, its tasks the sub-questions
    if (aoiScenario.value) {
      await addScenarioQuestion(assignmentId, aoiScenario.value, topic.value.curriculum_topic_id ?? null)
    }
    showAoiModal.value = false
    router.push(editWithItem(assignmentId))
  } catch (err: any) {
    aoiError.value = err.response?.data?.message || 'Failed to create assessment'
  } finally {
    creatingAoi.value = false
  }
}

onMounted(() => {
  loadTopic()
  wordImportAllowed().then(v => { wordAllowed.value = v })
  loadAcademicYears()
  loadCurrentTermInfo()
  window.addEventListener('resize', applyResponsivePanels)
  window.addEventListener('keydown', onSaveShortcut)
  window.addEventListener('beforeunload', onBeforeUnload)
  document.addEventListener('fullscreenchange', onFullscreenChange)
})

onBeforeRouteLeave(async () => {
  await flushAutosave()
})

// Simulations placed on the pages play right here on the desk, as students will see them (they start
// by themselves; the page being written and the others alike)
let stopSimulations: (() => void) | null = null
watch(deskRef, async el => {
  stopSimulations?.()
  stopSimulations = null
  if (!el) return
  const { mountSimulations } = await import('@/simulation/mount')
  if (deskRef.value !== el) return
  stopSimulations = mountSimulations(el, { role: () => 'teacher', topicId: () => topicId.value, builder: true, onChange: onDeskSimChange })
})

onUnmounted(() => {
  stopSimulations?.()
  if (autosaveTimeout.value) {
    clearTimeout(autosaveTimeout.value)
  }
  if (flowTimer) clearTimeout(flowTimer)
  if (contentSyncTimer) clearTimeout(contentSyncTimer)
  if (longTimer) clearTimeout(longTimer)
  twin?.then(t => t.destroy()).catch(() => {})
  twin = null
  deskObserver?.disconnect()
  window.removeEventListener('resize', applyResponsivePanels)
  window.removeEventListener('keydown', onSaveShortcut)
  window.removeEventListener('beforeunload', onBeforeUnload)
  document.removeEventListener('fullscreenchange', onFullscreenChange)
  if (maximized.value && document.fullscreenElement) document.exitFullscreen().catch(() => {})
  editorInstance = null
})
</script>

<style scoped>
/* Full screen: the builder over the whole window (Tusome's menus hidden) */
.enote-maximized {
  position: fixed;
  inset: 0;
  z-index: 60;
  height: 100vh;
  background: #fff;
}
.dark .enote-maximized {
  background: #111827;
}

/* ---- The desk: the pages as sheets of paper, like Word's print layout ---- */
.enote-desk {
  background: #e7e5e4;
}
.dark .enote-desk {
  background: #0b1220;
}
.enote-desk-pages {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 0 8px 64px;
  width: max-content;
  min-width: 100%;
  box-sizing: border-box;
}
.enote-desk-page {
  position: relative;
  border-radius: 3px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12), 0 6px 18px rgba(0, 0, 0, 0.1);
  cursor: text;
}
/* the page being typed on is plain white, like a Word document (the reader keeps its book paper) */
.enote-desk-page.enote-paper {
  background: #fff;
  color: #1f2937;
}
.enote-desk-page .enote-page-footer {
  background: #fff;
  border-top-color: #e5e7eb;
}
.dark .enote-desk-page.enote-paper,
.dark .enote-desk-page .enote-page-footer {
  background: #1f2937;
}
.enote-desk-page.is-current {
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.14), 0 8px 22px rgba(0, 0, 0, 0.12);
}
/* Ctrl+A: the other pages' writing drawn as selected, like the open page's */
.enote-desk.is-all-selected .enote-desk-page:not(.is-current) .enote-doc {
  background: rgba(59, 63, 201, 0.2);
}
.enote-desk-page.is-hidden-page {
  opacity: 0.75;
}
.enote-desk-page .enote-sheet {
  position: relative;
}
/* the running footer stays at the foot of its page (in the reader it stays in view while a long
   page scrolls; on the desk that would lay it over the writing) */
.enote-desk-page .enote-page-footer {
  position: static;
}
/* the foot of the page, drawn only on a page longer than one */
.enote-page-end {
  display: none;
  position: absolute;
  left: 0;
  right: 0;
  border-top: 2px dashed rgba(220, 38, 38, 0.7);
  pointer-events: none;
}
.enote-page-end span {
  position: absolute;
  right: 8px;
  top: 2px;
  font-size: 10px;
  font-weight: 600;
  color: #b91c1c;
  background: rgba(254, 242, 242, 0.9);
  padding: 0 6px;
  border-radius: 999px;
}
.enote-desk-page.is-long .enote-page-end {
  display: block;
}
.enote-hidden-tag {
  position: absolute;
  top: 6px;
  right: 8px;
  font-size: 10px;
  font-weight: 600;
  color: #92400e;
  background: #fef3c7;
  border-radius: 999px;
  padding: 1px 8px;
}

/* the bar under each page: its LO, the topic's AOI, its Virtual Lab experiment */
/* (drawn at its own size whatever the page zoom: see its style in the template) */
.enote-page-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding: 4px 8px;
  margin-top: -1px;
  border-radius: 0 0 8px 8px;
  background: rgba(255, 255, 255, 0.92);
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
  box-sizing: border-box;
}
.dark .enote-page-bar {
  background: #1f2937;
}
.enote-bar-btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  max-width: 100%;
  min-width: 0;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  color: #4b5563;
  background: #f3f4f6;
  transition: background-color 0.15s ease;
}
.enote-bar-btn:hover {
  background: #e5e7eb;
}
.enote-bar-btn :deep(svg) {
  width: 13px;
  height: 13px;
}
/* all three plain (no colours); one already made is marked by its tick */
.enote-bar-btn {
  color: #374151;
  background: #fff;
  box-shadow: inset 0 0 0 1px #d1d5db;
}
.enote-bar-btn:hover {
  background: #f3f4f6;
}
.enote-bar-btn.is-set {
  color: #111827;
  box-shadow: inset 0 0 0 1px #9ca3af;
}
.dark .enote-bar-btn {
  color: #e5e7eb;
  background: #1f2937;
  box-shadow: inset 0 0 0 1px #4b5563;
}
.dark .enote-bar-btn:hover {
  background: #374151;
}
/* smaller on a phone, so LO, AOI and Lab stay on one line under a narrow page */
@media (max-width: 640px) {
  .enote-page-bar {
    gap: 5px;
    padding: 4px 6px;
  }
  .enote-bar-btn {
    padding: 2px 9px;
    font-size: 12px;
  }
}

/* between two pages: "Insert page" (shown on hover, always on touch screens) */
.enote-desk-gap {
  position: relative;
  width: var(--enote-page-w);
  height: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}
.enote-desk-gap.is-first {
  height: 6px;
}
.enote-desk-gap.is-last {
  height: 48px;
}
.enote-insert-btn {
  /* floats over the narrow gap between pages */
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  z-index: 5;
  white-space: nowrap;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 600;
  color: #4338ca;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
  opacity: 0;
  transition: opacity 0.15s ease;
}
.enote-desk-gap:hover .enote-insert-btn,
.enote-insert-btn:focus-visible,
.enote-insert-btn.is-shown {
  opacity: 1;
}
@media (hover: none) {
  .enote-insert-btn {
    opacity: 1;
  }
}
.dark .enote-insert-btn {
  color: #c7d2fe;
  background: #1f2937;
}
.enote-flow-tag {
  position: absolute;
  left: 2px;
  bottom: 0;
  font-size: 9px;
  line-height: 10px;
  color: #78716c;
}

/* the status bar at the foot */
.enote-statusbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 3px 12px;
  font-size: 12px;
  color: #4b5563;
  background: #f9fafb;
  border-top: 1px solid #e5e7eb;
}
.dark .enote-statusbar {
  color: #d1d5db;
  background: #1f2937;
  border-top-color: #374151;
}
.enote-sb-btn {
  padding: 3px;
  border-radius: 4px;
}
.enote-sb-btn:hover:not(:disabled) {
  background: rgba(0, 0, 0, 0.06);
}
.enote-sb-btn:disabled {
  opacity: 0.35;
}
.enote-sb-zoom {
  min-width: 44px;
  padding: 1px 4px;
  border-radius: 4px;
  font-variant-numeric: tabular-nums;
}
.enote-sb-zoom:hover {
  background: rgba(0, 0, 0, 0.06);
}

/* the measuring page: laid out off screen, never seen */
.enote-probe {
  position: fixed;
  top: 0;
  left: -10000px;
  visibility: hidden;
  pointer-events: none;
}
</style>
