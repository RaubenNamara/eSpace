<template>
  <!-- On a desktop the app's header (4rem) and the page padding (2 x 0.5rem) are still showing
       outside Read Mode, so the reader takes what's left of the screen rather than a full screen's
       height - otherwise the whole page runs past the bottom and the Previous/Next bar with it. -->
  <div class="flex flex-col bg-[#4a4b50] dark:bg-gray-950" :class="readMode ? 'h-screen' : headerHidden ? 'h-screen lg:h-[calc(100vh-1rem)]' : 'h-screen lg:h-[calc(100vh-5rem)]'">
    <!-- Header - hidden entirely in Read Mode (replaced by floating overlay controls), and also
         auto-collapses while the reader scrolls down through a page's content, reappearing on
         scroll-up - same idea as the app shell's own header (MainLayout.vue), applied here so
         scrolling to read reclaims that space too. max-height (not a transform) so the book
         actually grows into the reclaimed space rather than leaving a blank gap behind a
         slid-away header. -->
    <div
      v-if="!readMode"
      class="relative z-20 mx-2 sm:mx-3 mt-1.5 bg-[#f8f0dc]/95 dark:bg-gray-800/95 backdrop-blur ring-1 ring-[#ecdfbd] dark:ring-gray-700 shadow-xl shadow-black/20 rounded-2xl px-3 sm:px-4 flex items-center justify-between gap-2 flex-shrink-0"
      :class="headerHidden ? 'max-h-0 !py-0 !mt-0 opacity-0 overflow-hidden' : 'max-h-24 py-1 opacity-100 overflow-visible'">
      <div class="flex items-center gap-2 sm:gap-3 min-w-0">
        <button aria-label="Back"
          @click="goBack"
          class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors flex-shrink-0"
        >
          <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
          </svg>
        </button>
        <!-- Table of contents toggle - sidebar is an overlay below lg -->
        <button
          @click="showToc = !showToc"
          class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors flex-shrink-0 lg:hidden"
          title="Table of contents"
        >
          <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
          </svg>
        </button>
        <div class="hidden sm:flex w-8 h-8 rounded-lg bg-[#ecdfbd] dark:bg-gray-700 items-center justify-center flex-shrink-0">
          <svg class="w-4 h-4 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
          </svg>
        </div>
        <!-- title and subject on one line, so the bar stays slim and the book gets the room -->
        <div class="min-w-0 flex items-baseline gap-2">
          <h1 class="text-sm sm:text-base font-bold text-[#061a55] dark:text-white truncate leading-tight">{{ topic?.title }}</h1>
          <!-- the topic's learning outcomes ("In this topic you will"), in a popup -->
          <OutcomesButton class="self-center" :outcomes="topic?.learning_outcomes || []" />
          <div class="flex items-center gap-2 flex-shrink-0">
            <span class="text-xs text-[#6b5a35] dark:text-gray-300 truncate">{{ topic?.subject_name }}</span>
            <span v-if="isPreviewMode" class="hidden sm:inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium bg-[#ecdfbd] dark:bg-gray-700 text-[#6b5a35] dark:text-gray-200">
              Preview
            </span>
            <span
              v-else-if="topic?.status"
              class="hidden sm:inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium capitalize"
              :class="topic.status === 'published'
                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200'
                : 'bg-[#ecdfbd] text-[#6b5a35] dark:bg-gray-700 dark:text-gray-200'"
            >
              {{ topic.status }}
            </span>
          </div>
        </div>

        <!-- AI Tutor: lives entirely in the header now, as a trigger + dropdown panel (same
             pattern as the Voice panel on the right), instead of an inline block in the reading
             area - keeps that whole vertical space free for the notes themselves. -->
        <!-- (hidden for now: SHOW_AI_TUTOR; the Voice button below takes its place) -->
        <div v-if="SHOW_AI_TUTOR && isStudentMode && currentPage" class="relative flex-shrink-0">
          <button
            @click="onTutorHeaderClick"
            class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 text-[#061a55] dark:text-white text-xs font-medium rounded-lg transition-colors"
          >
            <svg v-if="tutorStatus === 'loading'" class="w-3.5 h-3.5 animate-spin flex-shrink-0" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <AppIcon v-else name="teacher" class="w-4 h-4" />
            <span>
              AI Tutor<template v-if="tutorStatus === 'ready' && tutorProgress.total > 0"> · {{ tutorProgress.current }}/{{ tutorProgress.total }}</template>
            </span>
            <div v-if="tutorStatus === 'ready' && tutorProgress.total > 0" class="w-10 h-1.5 rounded-full bg-[#ecdfbd] dark:bg-gray-600 overflow-hidden">
              <div class="h-full bg-[#061a55] dark:bg-white rounded-full transition-all" :style="{ width: `${(tutorProgress.current / tutorProgress.total) * 100}%` }"></div>
            </div>
          </button>

          <div v-show="showTutorPanel" @click="showTutorPanel = false" class="fixed inset-0 z-40"></div>

          <div v-show="showTutorPanel" class="absolute left-0 top-full mt-2 w-80 max-w-[90vw] z-50 text-left">
            <AITutorPlayer
              v-if="currentPage"
              ref="aiTutorRef"
              :key="`tutor-${currentPage.id}`"
              :page-id="currentPage.id"
              @block-active="onTutorBlockActive"
              @block-cleared="tutorActiveBlockIndex = null"
              @status-change="tutorStatus = $event"
              @progress="tutorProgress = $event"
            />
          </div>
        </div>
        <!-- Voice: the page read aloud in the AI voice the teacher chose ("Enable AI Voice").
             Shown only once the teacher has enabled one; a tap plays or pauses this page, and
             at the end of a page the book turns and the next page carries on. -->
        <button
          v-if="narrationAudioUrl"
          type="button"
          class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 text-[#061a55] dark:text-white text-xs font-medium rounded-lg transition-colors flex-shrink-0"
          :class="{ '!bg-[#061a55] !text-white dark:!bg-white dark:!text-[#061a55]': narrationPlaying }"
          :title="narrationPlaying ? 'Pause the voice' : 'Read this page aloud'"
          :aria-pressed="narrationPlaying"
          @click="toggleNarration"
        >
          <svg v-if="narrationPlaying" class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h3v14H7zM14 5h3v14h-3z"></path></svg>
          <svg v-else class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5L6 9H2v6h4l5 4V5z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.54 8.46a5 5 0 010 7.07M18.36 5.64a9 9 0 010 12.73"></path></svg>
          <span>Voice</span>
        </button>
      </div>

      <!-- Reading progress in the bar itself, as in the eLibrary reader (phones and Read Mode keep the row below) -->
      <div v-if="isStudentMode && pages.length" class="hidden md:flex items-center gap-2 w-40 xl:w-52 flex-shrink-0 mx-1">
        <div class="relative flex-1 h-1.5 rounded-full bg-[#ecdfbd] dark:bg-gray-700 overflow-hidden">
          <div class="absolute inset-y-0 left-0 rounded-full transition-all duration-300" :class="progressPercentage >= 100 ? 'bg-emerald-500' : 'bg-[#061a55] dark:bg-white'" :style="{ width: `${progressPercentage}%` }"></div>
        </div>
        <span class="text-[11px] text-[#6b5a35] dark:text-gray-300 flex-shrink-0 tabular-nums">{{ currentPageNumber }}/{{ pages.length }} · {{ progressPercentage }}%</span>
      </div>
      <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
        <!-- Read Mode - whole screen given over to the book, floating overlay controls replace
             every other piece of chrome. Only for students, who are the ones this is meant to
             help focus - teachers/HOD previewing already have their own editing chrome to worry
             about keeping visible. -->
        <button
          v-if="isStudentMode && currentPage"
          @click="enterReadMode"
          class="flex items-center gap-1.5 px-3 py-1.5 bg-[#061a55] text-white font-medium text-sm rounded-lg hover:bg-[#0b2a7a] transition-colors shadow-sm"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
          </svg>
          <span class="hidden sm:inline">Read</span>
        </button>

        <!-- Zoom controls - scale the whole book area via CSS transform (see the wrapping div
             around BookFlipbook below), so the reader can pan around an enlarged page when the
             base size isn't big enough, without page-flip itself needing any zoom support. -->
        <!-- Zoom and fullscreen are left off phones, where the title needs the room (Read Mode
             already gives the whole screen there) -->
        <div v-if="currentPage" class="hidden sm:flex items-center bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 rounded-lg">
          <button
            @click="zoomOut"
            :disabled="zoomLevel <= MIN_ZOOM"
            class="p-1.5 rounded-lg hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors disabled:opacity-40 disabled:hover:bg-transparent"
            title="Zoom out"
          >
            <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11h6"></path>
            </svg>
          </button>
          <span v-if="zoomLevel > MIN_ZOOM" class="text-xs text-[#061a55] dark:text-white font-medium px-0.5 min-w-[2.5rem] text-center select-none">{{ Math.round(zoomLevel * 100) }}%</span>
          <button
            @click="zoomIn"
            :disabled="zoomLevel >= MAX_ZOOM"
            class="p-1.5 rounded-lg hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors disabled:opacity-40 disabled:hover:bg-transparent"
            title="Zoom in"
          >
            <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 8v6M8 11h6"></path>
            </svg>
          </button>
        </div>
        <!-- Only matters at lg+ - below that the book already always shows one page at a time
             (no room for two), so this toggle would have nothing to do. -->
        <button
          v-if="currentPage"
          @click="preferSinglePage = !preferSinglePage"
          class="hidden lg:flex p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
          :title="preferSinglePage ? 'Switch to two-page view' : 'Switch to single-page view'"
        >
          <svg v-if="preferSinglePage" class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <rect x="7" y="4" width="10" height="16" rx="1" stroke-width="2"></rect>
          </svg>
          <svg v-else class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <rect x="3" y="4" width="8" height="16" rx="1" stroke-width="2"></rect>
            <rect x="13" y="4" width="8" height="16" rx="1" stroke-width="2"></rect>
          </svg>
        </button>
        <button
          v-if="currentPage"
          @click="isMuted = !isMuted"
          class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
          :title="isMuted ? 'Unmute page-turn sound' : 'Mute page-turn sound'"
        >
          <svg v-if="isMuted" class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2M11 5L6 9H2v6h4l5 4V5z"></path>
          </svg>
          <svg v-else class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5L6 9H2v6h4l5 4V5z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.54 8.46a5 5 0 010 7.07M18.36 5.64a9 9 0 010 12.73"></path>
          </svg>
        </button>
        <!-- Questions and answers on this topic -->
        <button
          v-if="qaRole"
          @click="qaOpen = true"
          class="relative p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
          title="Questions on this topic"
          aria-label="Questions on this topic"
        >
          <AppIcon name="chat" class="w-5 h-5 text-[#061a55] dark:text-white" />
          <span v-if="qaCount" class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-amber-400 text-[10px] font-bold leading-4 text-slate-900">{{ qaCount }}</span>
        </button>
        <!-- Admins: the whole topic (chapter) as a PDF, page by page as students see it -->
        <button
          v-if="previewRole === 'admin' && topic"
          type="button"
          :disabled="downloadingPdf"
          class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors disabled:opacity-60"
          :title="downloadingPdf ? 'Making the PDF...' : 'Download the chapter (PDF)'"
          aria-label="Download the chapter as a PDF"
          @click="downloadChapter"
        >
          <svg class="w-5 h-5 text-[#061a55] dark:text-white" :class="{ 'animate-pulse': downloadingPdf }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v11m0 0l-4-4m4 4l4-4M5 19h14"></path></svg>
        </button>
        <button
          @click="toggleFullscreen"
          class="hidden sm:flex p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
          title="Toggle Fullscreen"
        >
          <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
          </svg>
        </button>

        <!-- Page style: a student reads on the teacher's page or any other paper they like -->
        <NotesStylePicker
          v-if="isStudentMode && currentPage"
          v-model="readStyle"
          compact
          align-right
          :options="READ_STYLES"
          button-class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
        />
        <!-- Reading focus overlay picker - a colored tint over the page, common reading-focus aid. -->
        <div v-if="currentPage" class="relative">
          <button
            @click="showTintPanel = !showTintPanel"
            class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
            title="Reading focus color"
          >
            <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h10a2 2 0 002-2v-4a2 2 0 00-2-2h-2.5"></path>
            </svg>
          </button>
          <div v-if="showTintPanel" @click="showTintPanel = false" class="fixed inset-0 z-40"></div>
          <div
            v-if="showTintPanel"
            class="absolute right-0 top-full mt-2 w-44 bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-gray-200 dark:border-gray-700 p-2 z-50"
          >
            <button
              v-for="tint in READING_TINTS"
              :key="tint.value"
              @click="readingTint = tint.value; showTintPanel = false"
              class="w-full flex items-center gap-2 px-2 py-1.5 rounded-lg text-sm text-left hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              :class="readingTint === tint.value ? 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-medium' : 'text-gray-700 dark:text-gray-200'"
            >
              <span class="w-4 h-4 rounded-full border border-gray-300 dark:border-gray-600 flex-shrink-0" :class="tint.swatchClass"></span>
              <span>{{ tint.label }}</span>
            </button>
          </div>
        </div>

        <div v-if="!isReadOnly" class="relative">
          <button
            @click="showVoicePanel = !showVoicePanel"
            :aria-label="topic?.narration_voice ? `Voice: ${voiceLabel(topic.narration_voice)}` : 'Enable AI Voice'"
            :aria-expanded="showVoicePanel"
            class="flex items-center gap-1.5 px-3 sm:px-4 py-1.5 bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 text-[#061a55] dark:text-white font-medium text-sm sm:text-base rounded-lg transition-colors"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-14 0m7 7v3m-3 0h6M12 15a3 3 0 003-3V6a3 3 0 00-6 0v6a3 3 0 003 3z"></path>
            </svg>
            <span class="hidden sm:inline">{{ topic?.narration_voice ? `Voice: ${voiceLabel(topic.narration_voice)}` : 'Enable AI Voice' }}</span>
          </button>

          <div v-if="showVoicePanel" @click="showVoicePanel = false" class="fixed inset-0 z-40"></div>

          <div
            v-if="showVoicePanel"
            class="absolute right-0 top-full mt-2 w-80 max-w-[90vw] bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-gray-200 dark:border-gray-700 p-4 z-50 text-left"
          >
            <div class="flex items-center justify-between mb-1">
              <h3 class="text-sm font-semibold text-gray-900 dark:text-white">AI Voice Narration</h3>
              <button aria-label="Close" @click="showVoicePanel = false" class="p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 rounded">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
              </button>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
              Pick a voice to narrate every page in this topic. Students will hear it once it's generated.
            </p>

            <div class="grid grid-cols-2 gap-2 mb-3">
              <button
                v-for="v in AI_VOICES"
                :key="v.value"
                @click="enableVoice(v.value)"
                :disabled="voiceBusy"
                class="flex flex-col items-start gap-0.5 p-3 rounded-lg border text-left transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                :class="topic?.narration_voice === v.value
                  ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30'
                  : 'border-gray-200 dark:border-gray-600 hover:border-indigo-300 dark:hover:border-indigo-500'"
              >
                <span class="text-sm font-medium text-gray-900 dark:text-white">{{ v.label }}</span>
                <span class="text-[11px] text-gray-500 dark:text-gray-400">{{ v.gender }} · {{ v.description }}</span>
              </button>
            </div>

            <div v-if="voiceBusy" class="flex items-center gap-2 text-xs text-indigo-600 dark:text-indigo-400">
              <svg class="w-3.5 h-3.5 animate-spin flex-shrink-0" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
              </svg>
              Generating narration ({{ Math.min(voiceProgress.done + 1, voiceProgress.total) }}/{{ voiceProgress.total }})...
            </div>
            <p v-else-if="voiceError" class="text-xs text-red-500">{{ voiceError }}</p>
            <p v-else-if="topic?.narration_voice" class="text-xs text-emerald-600 dark:text-emerald-400">
              Narration ready with {{ voiceLabel(topic.narration_voice) }}'s voice for all pages.
            </p>
          </div>
        </div>

        <!-- Quick-create (or jump to editing) an assignment linked to this topic, without
             leaving to the full Assignments screen first. -->
        <button
          v-if="!isReadOnly && topic && !topic.linked_assignment"
          @click="showQuickAssessment = true"
          aria-label="Create Assessment"
          title="Create Assessment"
          class="flex items-center gap-1.5 px-3 sm:px-4 py-1.5 bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 text-[#061a55] dark:text-white font-medium text-sm sm:text-base rounded-lg transition-colors"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
          </svg>
          <span class="hidden sm:inline">Create Assessment</span>
        </button>
        <button
          v-else-if="!isReadOnly && topic?.linked_assignment"
          @click="router.push(`/teacher/assignments/${topic!.linked_assignment!.id}/edit`)"
          class="flex items-center gap-1.5 px-3 sm:px-4 py-1.5 bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 text-[#061a55] dark:text-white font-medium text-sm sm:text-base rounded-lg transition-colors"
          title="This topic already has a linked assessment"
        >
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
          </svg>
          <span class="hidden sm:inline">Edit Assessment</span>
        </button>

        <button
          v-if="!isReadOnly"
          @click="editTopic"
          class="flex items-center gap-1.5 px-3 sm:px-4 py-1.5 bg-[#061a55] text-white font-medium text-sm sm:text-base rounded-lg hover:bg-[#0b2a7a] transition-colors shadow-sm"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
          </svg>
          <span>Edit</span>
        </button>
      </div>
    </div>

    <!-- Quick-create assessment modal - only due date and marks are asked for; everything else
         (title, subject, class, the topic link itself) is derived from this topic, and the
         teacher lands in the full assignment editor afterward to add questions, curriculum
         alignment, etc. before publishing. -->
    <div
      v-if="showQuickAssessment"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
      @click.self="showQuickAssessment = false"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Create Assessment</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Linked to "{{ topic?.title }}" - total marks are set automatically as you add questions next.</p>
        </div>
        <div class="p-5 space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Deadline (optional)</label>
            <input aria-label="Deadline (optional)"
              v-model="quickAssessmentForm.due_date"
              type="date"
              class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-white"
            >
          </div>
          <p v-if="quickAssessmentError" class="text-xs text-red-600 dark:text-red-400">{{ quickAssessmentError }}</p>
        </div>
        <div class="flex gap-3 p-5 pt-0">
          <button
            @click="showQuickAssessment = false"
            class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
          >
            Cancel
          </button>
          <button
            @click="createQuickAssessment"
            :disabled="creatingQuickAssessment"
            class="flex-1 py-2.5 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ creatingQuickAssessment ? 'Creating...' : 'Create & Continue' }}
          </button>
        </div>
      </div>
    </div>

    <!-- A learner's progress through this topic: in the top bar on wider screens, this row on phones;
         Read Mode gives the whole screen to the book (the progress still counts as they read) -->
    <div v-if="isStudentMode && pages.length && !readMode" class="flex-shrink-0 flex items-center gap-2.5 sm:gap-3 pl-3 sm:pl-6 py-1.5 bg-[#f8f0dc] dark:bg-gray-900 pr-3 sm:pr-6 mx-2 mt-2 rounded-xl ring-1 ring-[#ecdfbd] dark:ring-gray-700 md:hidden" role="progressbar" :aria-valuenow="progressPercentage" aria-valuemin="0" aria-valuemax="100" aria-label="Your progress through this topic">
      <span class="flex-shrink-0 text-xs font-medium text-[#6b5a35] dark:text-gray-300">Page {{ currentPageNumber }} of {{ pages.length }}</span>
      <span class="flex-1 h-2 rounded-full bg-[#ecdfbd] dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full transition-all duration-300" :class="progressPercentage >= 100 ? 'bg-emerald-500' : 'bg-[#061a55] dark:bg-white'" :style="{ width: `${progressPercentage}%` }"></span></span>
      <span class="flex-shrink-0 text-xs font-bold text-[#061a55] dark:text-white tabular-nums">{{ progressPercentage }}%</span>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex overflow-hidden relative">
      <!-- Mobile/tablet backdrop for the table-of-contents drawer -->
      <div
        v-if="showToc && !readMode"
        @click="showToc = false"
        class="fixed inset-0 bg-black/50 z-30 lg:hidden"
      ></div>

      <!-- Right Sidebar - Navigation - hidden entirely in Read Mode, both the mobile drawer and
           the desktop-docked version, so the book claims that width too. -->
      <div
        v-if="!readMode"
        class="order-2 fixed lg:static inset-y-0 right-0 z-40 w-56 max-w-[75vw] mt-2 lg:mt-3 lg:mb-3 lg:mr-3 bg-[#f8f0dc] dark:bg-gray-800 ring-1 ring-[#ecdfbd] dark:ring-gray-700 shadow-xl shadow-black/20 rounded-l-2xl lg:rounded-2xl overflow-hidden flex flex-col transform transition-[transform,width] duration-300 lg:translate-x-0 lg:relative"
        :class="[showToc ? 'translate-x-0' : 'translate-x-full', sidebarCollapsed ? 'lg:!w-14' : 'lg:!w-56']"
      >
        <!-- Desktop-only collapse toggle, so the reader can reclaim the sidebar's width for the
             book without losing it entirely (mobile already has its own overlay drawer). -->
        <button
          @click="sidebarCollapsed = !sidebarCollapsed"
          class="hidden lg:flex absolute top-5 -left-3 z-10 w-6 h-6 rounded-full bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 shadow items-center justify-center text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
          :title="sidebarCollapsed ? 'Expand contents' : 'Collapse contents'"
        >
          <svg class="w-3.5 h-3.5 transition-transform" :class="{ 'rotate-180': !sidebarCollapsed }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path>
          </svg>
        </button>

        <!-- Collapsed rail: just enough to show there's more, and to re-expand -->
        <div v-if="sidebarCollapsed" class="hidden lg:flex flex-col items-center pt-6 gap-2 text-gray-400 dark:text-gray-500">
          <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400">{{ progressPercentage }}%</span>
          <span class="text-[10px] tracking-wide" style="writing-mode: vertical-rl;">Contents</span>
        </div>

        <div v-show="!sidebarCollapsed" class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
          <div class="flex items-center gap-3">
            <div class="relative w-10 h-10 flex-shrink-0">
              <svg class="w-10 h-10 -rotate-90" viewBox="0 0 36 36">
                <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3" class="text-gray-200 dark:text-gray-700"></circle>
                <circle
                  cx="18" cy="18" r="15.5" fill="none" stroke="url(#tocProgressGradient)" stroke-width="3" stroke-linecap="round"
                  :stroke-dasharray="`${progressPercentage * 0.974} 200`"
                  class="transition-all duration-500"
                ></circle>
                <defs>
                  <linearGradient id="tocProgressGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stop-color="#6366f1"></stop>
                    <stop offset="50%" stop-color="#a855f7"></stop>
                    <stop offset="100%" stop-color="#ec4899"></stop>
                  </linearGradient>
                </defs>
              </svg>
              <span class="absolute inset-0 flex items-center justify-center text-[10px] font-bold text-indigo-700 dark:text-indigo-300">{{ progressPercentage }}%</span>
            </div>
            <div>
              <h2 class="font-semibold text-gray-900 dark:text-white leading-tight">Course Contents</h2>
              <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ pages.length }} {{ pages.length === 1 ? 'lesson' : 'lessons' }}
              </div>
            </div>
          </div>
          <button aria-label="Close" @click="showToc = false" class="p-1.5 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors lg:hidden">
            <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>

        <div v-show="!sidebarCollapsed" class="flex-1 overflow-y-auto p-2 space-y-1">
          <div
            v-for="(page, pageIdx) in pages"
            :key="page.id"
            @click="selectPage(page.id)"
            :class="[
              'flex items-center gap-2.5 p-2.5 rounded-lg cursor-pointer transition-colors border-l-4',
              currentPage?.id === page.id
                ? 'bg-indigo-50 dark:bg-indigo-900/40 border-indigo-600 shadow-sm'
                : 'hover:bg-gray-100 dark:hover:bg-gray-700 border-transparent'
            ]"
          >
            <span
              v-if="isVisited(page.id) && currentPage?.id !== page.id"
              class="flex-shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold bg-emerald-500 text-white"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path>
              </svg>
            </span>
            <span
              v-else
              class="flex-shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold"
              :class="currentPage?.id === page.id
                ? 'bg-indigo-600 text-white'
                : 'bg-gray-200 dark:bg-gray-600 text-gray-600 dark:text-gray-300'"
            >
              {{ pageIdx + 1 }}
            </span>
            <p
              class="text-sm font-medium truncate"
              :class="currentPage?.id === page.id ? 'text-indigo-900 dark:text-indigo-100' : 'text-gray-700 dark:text-gray-200'"
            >
              Page {{ pageIdx + 1 }}<span v-if="hasMeaningfulTitle(page.title)"> · {{ page.title }}</span>
            </p>
          </div>
        </div>

        <!-- Reading Progress -->
        <div v-show="!sidebarCollapsed" class="p-4 border-t border-gray-200 dark:border-gray-700">
          <div class="mb-2">
            <div class="flex justify-between text-sm mb-1">
              <span class="text-gray-600 dark:text-gray-400">Your progress</span>
              <span class="text-gray-900 dark:text-white font-medium">{{ progressPercentage }}%</span>
            </div>
            <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2 overflow-hidden">
              <div
                class="bg-indigo-600 h-2 rounded-full transition-all"
                :style="{ width: `${progressPercentage}%` }"
              ></div>
            </div>
          </div>
          <div class="text-xs text-gray-500 dark:text-gray-400">
            {{ readCount }} of {{ pages.length }} pages read
          </div>
        </div>
      </div>

      <!-- Main Content Area -->
      <!-- A column at every size: the book takes all the height between the top bar and the Prev/Next pill -->
      <div class="flex-1 overflow-y-auto flex flex-col">
        <!-- Below `lg` this becomes a flex column filling the full remaining height (no vh
             guessing) so the book claims every pixel between the header and the screen edge -
             at `lg`+ it reverts to plain block flow with its old fixed sizing, where there's
             already room to spare. Read Mode forces the flex-column/fill behavior at every
             breakpoint, on top of the header/sidebar/nav-buttons already being gone entirely. -->
        <div
          class="w-full max-w-5xl xl:max-w-7xl 2xl:max-w-[1800px] mx-auto flex-1 min-h-0 flex flex-col"
          :class="readMode ? 'p-0 !max-w-none' : 'p-0 lg:px-2 lg:pt-2'"
        >
          <template v-if="currentPage">
            <!-- Read-aloud + AI tutor controls for whichever page is open right now - kept
                 outside the book itself since it's the reader's current position that's live,
                 not a specific page object being turned. -->
            <!-- The page's voice (the bar's Voice button plays and pauses it) -->
            <audio
              v-if="narrationAudioUrl"
              ref="narrationAudioRef"
              :key="narrationAudioUrl"
              :src="narrationAudioUrl"
              :autoplay="autoplayNarration"
              class="hidden"
              @play="narrationPlaying = true"
              @pause="narrationPlaying = false"
              @ended="narrationPlaying = false; onNarrationEnded()"
            ></audio>

            <!-- The book: drag a page corner to curl it, like heyzine.com/flip-book. Every page
                 renders up front (StPageFlip needs them all present to turn between), but only
                 the page currently open gets the narration-highlight markup - the rest render as
                 plain formatted content. -->
            <!-- The book's frame: stays put while the book scrolls inside it (zoomed in), so the
                 students' page summaries laid over it never scroll away with the page -->
            <div
              class="relative"
              :class="readMode ? 'p-2.5 flex-1 min-h-0' : 'p-2.5 flex-1 min-h-[420px]'"
            >
            <div
              ref="bookWrapRef"
              class="h-full"
              :class="[zoomLevel > MIN_ZOOM ? 'overflow-auto' : 'overflow-hidden', bookSettling ? 'opacity-0' : 'opacity-100 transition-opacity duration-200']"
            >
              <div
                class="w-full h-full flex items-center justify-center"
                :style="{ transform: `scale(${zoomLevel})`, transformOrigin: 'top left' }"
              >
              <BookFlipbook
                ref="flipbookRef"
                mode="html"
                :page-width="effectivePageWidth"
                :page-height="effectivePageHeight"
                :show-cover="false"
                :muted="isMuted"
                :prefer-single-page="preferSinglePage"
                :style="bookFitStyle"
                class="transition-shadow duration-300 hover:drop-shadow-2xl"
                @flip="onBookFlip"
                @orientation="bookOrientation = $event; orientationKnown = true"
              >
                <template #pages>
                  <!-- No blanket @touchstart.stop here any more: BookFlipbook's edge guard (edgeFlipOnly)
                       already keeps every touch that doesn't start at the book's outer edge away from
                       page-flip, so scrolling a long page can't start a flip, while a swipe from the
                       edge now turns the page on phones too. -->
                  <!-- Pages look like the pages of the book that opened on the shelf: cream paper, a
                       serif title over a gold rule, the page number as a small label -->
                  <div v-for="(page, pageIdx) in pages" :key="page.id" class="enote-flip-page enote-paper" :class="pagePaperClass">
                    <!-- page-flip sets display on the page element itself, so the column layout that
                         pushes the footer to the foot of a short page lives on this inner wrapper -->
                    <div class="enote-page-inner enote-sheet">
                    <div class="enote-fit">
                      <h2 v-if="hasMeaningfulTitle(page.title)" class="paper-title">
                        {{ page.title }}
                      </h2>
                      <div class="prose dark:prose-invert max-w-none enote-doc" :class="docPaperClass">
                        <!-- Every page, the one being read included, is drawn the same way, so a
                             highlight lands on the same words wherever it was made; the AI Tutor
                             marks its paragraph on this drawn page (see markTutorBlocks) -->
                        <!-- .stop on mousedown/touchstart is the same fix as the summary textarea
                             below: without it, StPageFlip's own drag-to-flip listener on this
                             element's ".stf__block" ancestor calls preventDefault() on every
                             mousedown here, which also blocks the browser's native text-selection
                             drag - meaning a student could never start selecting text to highlight
                             it. Trades away "click/drag directly on the text to flip" (still
                             possible via the page's own margins or the corner-drag/Prev-Next
                             controls) for selection actually working. -->
                        <div
                          :ref="el => setPageContentRef(el, page.id)"
                          @mousedown.stop
                          @touchstart.stop
                          @click="onContentClick(page.id, $event)"
                          v-html="formatContent(page.content)"
                        ></div>
                      </div>

                      <!-- Questions from the Item Bank the teacher placed on this page -->
                      <PagePractice v-if="isStudentMode && topic" :topic-id="topic.id" :page-id="page.id" />

                      <!-- The assessments attached here, always reachable from the page: this page's
                           Learning Outcome Assessment, and on the last page the topic's Activity of
                           Integration. Not attempted yet (or skipped at the prompt) -> Attempt /
                           Continue; already submitted -> view the answers read-only, or the results
                           once the teacher has returned them (no second submission). -->
                      <div v-if="isStudentMode && pageAssessments(page).length" class="mt-6 space-y-2">
                        <div
                          v-for="item in pageAssessments(page)"
                          :key="item.kind + item.assignment.id"
                          class="page-assessment flex items-center gap-3 p-3 rounded-xl border"
                          :class="item.kind === 'loa'
                            ? 'border-indigo-200 bg-indigo-50/70 dark:border-indigo-800 dark:bg-indigo-900/20'
                            : 'border-indigo-200 bg-indigo-50/70 dark:border-indigo-800 dark:bg-indigo-900/20'"
                        >
                          <span
                            class="w-9 h-9 rounded-lg flex items-center justify-center flex-shrink-0 text-white"
                            :class="item.kind === 'loa' ? 'bg-indigo-600' : 'bg-indigo-600'"
                          >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                            </svg>
                          </span>
                          <div class="min-w-0 flex-1">
                            <p class="text-[10px] font-semibold uppercase tracking-wide" :class="item.kind === 'loa' ? 'text-indigo-700 dark:text-indigo-300' : 'text-indigo-700 dark:text-indigo-300'">
                              {{ item.kind === 'loa' ? 'Learning Outcome Assessment' : 'Activity of Integration' }}
                            </p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white leading-snug line-clamp-2">
                              {{ item.kind === 'loa' ? (item.assignment.learning_outcome_label || item.assignment.title) : item.assignment.title }}
                            </p>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ assessmentState(item.assignment).note }}</p>
                          </div>
                          <button
                            type="button"
                            class="flex-shrink-0 px-3 py-2 rounded-lg text-xs font-semibold transition-colors"
                            :class="assessmentState(item.assignment).buttonClass"
                            @click="openPageAssessment(item.assignment, item.kind === 'loa' ? page : null)"
                          >
                            {{ assessmentState(item.assignment).label }}
                          </button>
                        </div>
                      </div>

                    </div>

                    <!-- The foot of every page keeps the same strip for "Explain it back" (students
                         fill it in; everyone else sees where it is), so the writing ends at the same
                         place on the page for every reader and in the builder -->
                    <!-- The foot of the page, one slim line like a printed book's: the student's
                         "Explain it back" and the page's Virtual Lab experiment, the running title
                         (unless the teacher switched it off) and the page number. The same line on
                         every page and in the builder, so the writing ends at the same place. -->
                    <div class="enote-page-footer">
                      <div class="enote-footer-tools">
                        <ExplainItBack v-if="isStudentMode && topic" :topic-id="topic.id" :page-id="page.id" />
                        <button
                          v-if="page.lab_experiment"
                          type="button"
                          class="enote-lab-btn"
                          :title="`Virtual Lab: ${page.lab_experiment.title}`"
                          @mousedown.stop
                          @touchstart.stop
                          @click.stop="openPageLab(page)"
                        ><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 3h6M10 3v6l-5.5 9.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7.5 15h9"></path></svg><span>Lab</span></button>
                      </div>
                      <span class="enote-footer-title truncate"><template v-if="pageFooter">{{ pageFooter.title }}<template v-if="pageFooter.author"> &middot; {{ pageFooter.author }}</template></template></span>
                      <span class="flex-shrink-0">{{ pageIdx + 1 }}</span>
                    </div>
                    </div>
                  </div>
                </template>
              </BookFlipbook>

              <!-- Reading focus overlay - a plain colored tint over the whole book, toggled from
                   the header, purely visual (no interaction of its own). -->
              <div
                v-if="readingTint !== 'none'"
                class="absolute inset-0 pointer-events-none z-10 mix-blend-multiply"
                :class="READING_TINTS.find(t => t.value === readingTint)?.class"
              ></div>
              </div>
            </div>

            <!-- Each page on show has its own summary, folded away as a tab at the foot of that
                 page ("My summary" where the student has written one, "Add my summary" where not) -
                 in the two-page view the left and right pages each get one, like the eLibrary.
                 Private to the student, never seen by the teacher/HOD. -->
            <template v-if="isStudentMode">
              <UnfoldingNote
                v-for="slot in summarySlots"
                :key="slot.page.id"
                floating
                compact
                show-add
                :style="slot.style"
                :model-value="pageNotes[slot.page.id] || ''"
                @update:model-value="pageNotes[slot.page.id] = $event"
                :open="!!openSummaries[slot.page.id]"
                @update:open="openSummaries[slot.page.id] = $event"
                :color="pageColor(slot.page.id)"
                @update:color="setPageColor(slot.page.id, $event)"
                :status="pageNoteStatus[slot.page.id]"
                :heading="`Summary · p. ${slot.number}`"
                tab-label="My summary"
                add-label="Summarise"
                @input="onPageNoteInput(slot.page.id)"
              />
            </template>
            <!-- A small AI Explainer (Tusome AI's tutor) in the top margin of each page on show:
                 the left page's at the far left, the right page's (and a single page's) at the far right -->
            <template v-if="tusomeAiEnabled || isStudentMode">
              <div
                v-for="slot in summarySlots"
                :key="`explain-${slot.page.id}`"
                class="absolute z-30 pointer-events-none"
                :style="slot.side === 'left' ? { top: explainTop, left: `calc(${NOTE_GAP} + 12px)` } : { top: explainTop, right: `calc(${NOTE_GAP} + 12px)` }"
              >
                <span class="inline-flex items-center gap-1">
                  <!-- "I'm lost": first, where neither Prev / Next nor full screen's Exit can cover it -->
                  <LostButton v-if="isStudentMode && topic" :topic-id="topic.id" :page-id="slot.page.id" />
                  <PageExplainButton v-if="tusomeAiEnabled" size="xs" :page="slot.number" :assistant="tusomeAiAssistant" @explain="explainPage(slot.page, slot.number)" />
                  <!-- Listen: Tusome AI reads this page aloud, as written -->
                  <button
                    v-if="tusomeAiEnabled"
                    type="button"
                    class="pointer-events-auto inline-flex items-center gap-1 rounded-full pl-1.5 pr-2 py-0 text-[10px] leading-4 font-semibold text-primary-700 bg-white/90 ring-1 ring-primary-600/40 hover:bg-primary-600 hover:text-white shadow-sm transition-colors dark:bg-slate-800/90 dark:text-primary-200"
                    :title="`Listen: ${tusomeAiAssistant} reads this page aloud`"
                    :aria-label="`Listen to page ${slot.number}`"
                    @mousedown.stop
                    @touchstart.stop
                    @click.stop="explainPage(slot.page, slot.number, 'listen')"
                  >
                    <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5L6 9H2v6h4l5 4V5z" /><path d="M15.5 8.5a5 5 0 010 7" /></svg>
                    Listen
                  </button>
                </span>
              </div>
            </template>
            </div>
          </template>

          <!-- Still loading: a page waiting on the desk, the eLibrary's "Loading book..." -->
          <div v-else-if="topicLoading" class="flex-1 min-h-[420px] flex items-center justify-center p-3">
            <div class="w-full max-w-md rounded-xl bg-[#f8f0dc] dark:bg-gray-800 ring-1 ring-[#ecdfbd] dark:ring-gray-700 shadow-xl shadow-black/20 px-8 py-10 text-center">
              <div class="w-12 h-12 mx-auto mb-4 rounded-full border-4 border-[#ecdfbd] border-t-[#061a55] dark:border-gray-600 dark:border-t-white animate-spin"></div>
              <p class="text-sm font-semibold text-[#061a55] dark:text-white">Opening the book…</p>
            </div>
          </div>

          <!-- Empty state -->
          <div v-else class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-12 mb-6 mx-3 lg:mx-0 flex-shrink-0 text-center">
            <div class="w-14 h-14 mx-auto mb-3 rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center">
              <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
              </svg>
            </div>
            <template v-if="loadProblem">
              <p class="font-semibold text-gray-900 dark:text-white">{{ loadProblem.title }}</p>
              <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ loadProblem.message }}</p>
              <button v-if="loadProblem.retry" type="button" class="mt-4 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium" @click="retryTopic">Try again</button>
            </template>
            <p v-else class="text-gray-500 dark:text-gray-400">This topic has no pages yet.</p>
          </div>

          <!-- Navigation Buttons - replaced by floating overlay arrows in Read Mode. The pill floats
               over the bottom of the book (the negative top margin cancels its own height, so the
               book runs down to the bottom of the screen) and sticks there however far the reader
               scrolls, so turning the page is always in reach. -->
          <div v-if="!readMode && !topicLoading" class="self-center w-fit mx-auto flex items-center justify-center gap-2 sm:gap-3 flex-shrink-0 -mt-[36px] mb-2 px-1 py-1 rounded-full bg-white/95 dark:bg-gray-800/95 backdrop-blur shadow-xl shadow-black/20 ring-1 ring-black/5 dark:ring-white/10 sticky bottom-2 z-30">
            <button
              @click="handlePrevious"
              :disabled="!hasPreviousPage"
              class="flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200 rounded-md hover:bg-gray-50 dark:hover:bg-gray-800 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
              <span aria-hidden="true">‹</span>
              <span>Prev</span>
            </button>
            <span class="text-[11px] text-gray-600 dark:text-gray-300 min-w-[80px] text-center tabular-nums">Page {{ currentPageNumber }} of {{ pages.length }}</span>


            <button
              v-if="!(isStudentMode && !hasNextPage)"
              @click="handleNext"
              :disabled="!hasNextPage"
              class="flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200 rounded-md hover:bg-gray-50 dark:hover:bg-gray-800 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
              <span>Next</span>
              <span aria-hidden="true">›</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Read Mode overlay controls - back/next/exit float over the book itself rather than
         taking any layout space of their own, since the whole point is the book gets literally
         the entire screen. Fixed (not absolute) so they stay put regardless of any scrolling
         inside the book area. -->
    <template v-if="readMode">
      <ReadModeZoom :zoom="zoomLevel" @in="zoomIn" @out="zoomOut" @reset="resetZoom" />
      <button
        @click="handlePrevious"
        :disabled="!hasPreviousPage"
        class="fixed left-3 sm:left-5 top-1/2 -translate-y-1/2 z-50 p-2.5 sm:p-4 rounded-full bg-gray-900/40 hover:bg-gray-900/60 text-white backdrop-blur-sm shadow-lg transition-colors disabled:opacity-0 disabled:pointer-events-none"
        title="Previous page"
      >
        <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
        </svg>
      </button>

      <button
        v-if="!(isStudentMode && !hasNextPage)"
        @click="handleNext"
        :disabled="!hasNextPage"
        class="fixed right-3 sm:right-5 top-1/2 -translate-y-1/2 z-50 p-2.5 sm:p-4 rounded-full bg-gray-900/40 hover:bg-gray-900/60 text-white backdrop-blur-sm shadow-lg transition-colors disabled:opacity-0 disabled:pointer-events-none"
        title="Next page"
      >
        <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
        </svg>
      </button>

      <div v-if="isStudentMode" class="fixed top-2 left-1/2 -translate-x-1/2 sm:top-3 z-50">
        <NotesStylePicker
          v-model="readStyle"
          compact
          :options="READ_STYLES"
          button-class="flex items-center p-2 rounded-full bg-gray-900/40 hover:bg-gray-900/60 backdrop-blur-sm shadow-lg transition-colors"
        />
      </div>
      <button
        @click="exitReadMode"
        class="fixed top-2 right-2 sm:top-4 sm:right-4 z-50 flex items-center gap-1.5 pl-3 pr-3.5 py-2 rounded-full bg-gray-900/40 hover:bg-gray-900/60 text-white backdrop-blur-sm shadow-lg transition-colors"
        title="Exit Read Mode"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
        </svg>
        <span class="text-xs font-medium hidden sm:inline">Exit</span>
      </button>
    </template>

    <!-- Learning Outcome Assessment prompt - stops the student moving on past a page that has its
         own linked assessment (however they turn the page), naming the outcome and letting them
         attempt it right away or ignore it and keep reading. -->
    <div
      v-if="isStudentMode && showLoaPrompt && loaPromptPage?.linked_assignment"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden text-center">
        <div class="p-6">
          <span class="mx-auto mb-3 w-12 h-12 rounded-full bg-indigo-100 dark:bg-indigo-900/40 flex items-center justify-center">
            <svg class="w-6 h-6 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
            </svg>
          </span>
          <h2 class="text-base font-bold text-gray-900 dark:text-white mb-1">Learning Outcome Complete</h2>
          <p class="text-sm text-gray-600 dark:text-gray-400">
            You've finished a page covering <span class="font-medium text-gray-900 dark:text-white">{{ loaPromptPage.linked_assignment.learning_outcome_label || loaPromptPage.linked_assignment.title }}</span>. Attempt its quick assessment now, then carry on reading.
          </p>
        </div>
        <div class="flex gap-3 p-5 pt-0">
          <button
            @click="ignoreLoaPrompt"
            class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
          >
            Ignore
          </button>
          <button
            @click="attemptPageLoa"
            class="flex-1 py-2.5 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-colors"
          >
            Attempt
          </button>
        </div>
      </div>
    </div>

    <!-- Completion celebration - shown once the student reaches the end of a topic. Animated
         (confetti burst, drawn-in checkmark, bouncy entrance) since this is meant to feel like a
         genuine little reward for finishing, not just a plain confirmation dialog - see the
         keyframes in <style scoped> below. -->
    <div
      v-if="isStudentMode && showCompletion && topic"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
    >
      <div class="completion-card bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden text-center">
        <div class="relative bg-gradient-to-br from-indigo-600 via-indigo-700 to-indigo-900 px-6 py-9 overflow-hidden">
          <!-- Soft decorative circles, purely for depth - not confetti, those are the small
               rects below that actually animate outward. -->
          <div class="absolute -top-6 -left-6 w-24 h-24 rounded-full bg-white/10"></div>
          <div class="absolute -bottom-8 -right-4 w-32 h-32 rounded-full bg-white/10"></div>

          <div class="relative w-20 h-20 mx-auto mb-3">
            <span
              v-for="i in 10"
              :key="i"
              class="confetti-piece"
              :class="`confetti-piece--${i}`"
            ></span>
            <!-- The pulsing ripple and the stable badge circle are deliberately separate
                 elements - the ripple's own animation fades it to nothing, so it can't also be
                 what gives the checkmark its permanent circular background. -->
            <div class="absolute inset-0 rounded-full bg-white/25 completion-ring"></div>
            <div class="absolute inset-0 rounded-full bg-white/20"></div>
            <div class="absolute inset-0 flex items-center justify-center">
              <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                <path class="completion-check" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path>
              </svg>
            </div>
          </div>
          <h2 class="text-xl font-bold text-white completion-fade-1">Topic Complete!</h2>
          <p class="text-emerald-50 text-sm mt-1 completion-fade-1">{{ topic.title }}</p>
        </div>
        <div class="p-6 space-y-4 completion-fade-2">
          <div class="flex items-center justify-center gap-6 text-sm">
            <div class="flex items-center gap-2">
              <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
              </svg>
              <div class="text-left">
                <div class="text-xl font-bold text-gray-900 dark:text-white leading-tight">{{ pages.length }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ pages.length === 1 ? 'page' : 'pages' }} read</div>
              </div>
            </div>
            <div class="w-px h-9 bg-gray-200 dark:bg-gray-700"></div>
            <div class="flex items-center gap-2">
              <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
              </svg>
              <div class="text-left">
                <div class="text-xl font-bold text-gray-900 dark:text-white leading-tight">{{ totalReadingTime }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">min invested</div>
              </div>
            </div>
          </div>
          <!-- Quick-link to the assignment the teacher linked to this topic, offered right while
               the material is fresh rather than leaving the student to go find it themselves -
               only when they haven't already attempted it. Given its own gentle glow/pulse so
               it's the obvious next step to reach for, not just another button in the row. -->
          <button
            v-if="topic.linked_assignment && topic.linked_assignment.submission_status === 'new'"
            @click="attemptLinkedAssignment"
            class="assessment-cta w-full py-3 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-indigo-800 rounded-xl transition-transform hover:scale-[1.02] flex items-center justify-center gap-2"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
            </svg>
            <span>Attempt "{{ topic.linked_assignment.title }}" Now</span>
            <svg class="w-4 h-4 flex-shrink-0 assessment-cta-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
            </svg>
          </button>
          <div class="flex gap-3 pt-2">
            <button
              @click="showCompletion = false"
              class="flex-1 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
            >
              Review Again
            </button>
            <button
              @click="goBack"
              class="flex-1 py-2.5 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl hover:shadow-md transition-all"
            >
              Back to eNotes
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Student "before you start" intro: shown once per topic-open, gates reading behind an
         overview of what the topic covers and what the student should get out of it. -->
    <div
      v-if="isStudentMode && showIntro && topic"
      class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4"
    >
      <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-lg md:max-w-xl lg:max-w-2xl max-h-[90vh] sm:max-h-[85vh] overflow-hidden flex flex-col">
        <div class="bg-indigo-600 px-5 sm:px-6 py-3 sm:py-4 text-center flex-shrink-0">
          <p v-if="topic.subject_name" class="text-indigo-100 text-xs font-semibold uppercase tracking-wide mb-1">{{ topic.subject_name }}</p>
          <h2 class="text-lg sm:text-xl md:text-2xl font-bold text-white leading-snug">{{ topic.title }}</h2>
        </div>

        <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-5">
          <div v-if="topic.description">
            <h3 class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wide flex items-center gap-1.5 mb-1.5">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
              </svg>
              Competence
            </h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">You should be able to:</p>
            <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">{{ topic.description }}</p>
          </div>

          <div v-if="topic.learning_outcomes && topic.learning_outcomes.length">
            <h3 class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 uppercase tracking-wide flex items-center gap-1.5 mb-1.5">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"></path>
              </svg>
              Learning Outcomes
            </h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">By the end, you'll be able to:</p>
            <ul class="space-y-2">
              <li
                v-for="(outcome, i) in topic.learning_outcomes"
                :key="i"
                class="flex items-start gap-2.5 text-sm text-gray-700 dark:text-gray-300"
              >
                <span class="mt-0.5 w-5 h-5 rounded-full bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold flex items-center justify-center flex-shrink-0">
                  {{ i + 1 }}
                </span>
                <span class="pt-px">{{ outcome }}</span>
              </li>
            </ul>
          </div>

          <p
            v-if="!topic.description && !(topic.learning_outcomes && topic.learning_outcomes.length)"
            class="text-sm text-gray-500 dark:text-gray-400 text-center py-4"
          >
            {{ topic.total_pages }} page{{ topic.total_pages === 1 ? '' : 's' }} &middot; Ready when you are.
          </p>
        </div>

        <div class="p-5 sm:p-6 pt-2 flex-shrink-0">
          <button
            @click="showIntro = false"
            class="w-full py-2.5 sm:py-3 bg-indigo-600 text-white font-semibold rounded-xl hover:bg-indigo-700 transition-colors flex items-center justify-center gap-2"
          >
            <span>Start Reading</span>
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
            </svg>
          </button>
        </div>
      </div>
    </div>
  </div>
  <TopicQuestions
    v-if="qaRole && topicId"
    :open="qaOpen"
    :topic-id="topicId"
    :role="qaRole"
    :page-id="currentPage?.id ?? null"
    :page-number="currentPage?.order_number ?? null"
    @close="qaOpen = false"
    @count="n => (qaCount = n)"
  />
  <!-- Words selected on a page, or a highlight that was tapped: Tusome AI offers to explain them,
       and a student can highlight them. Out here because the book is inside a zoom (a CSS
       transform), which would put it in the wrong place. -->
  <SelectionAiPopup
    v-if="aiBox && (tusomeAiEnabled || isStudentMode)"
    :rect="aiBox.rect"
    :text="oneLine(aiBox.text)"
    :assistant="tusomeAiEnabled ? tusomeAiAssistant : undefined"
    :colors="isStudentMode && !aiBox.highlightId ? HIGHLIGHT_CHOICES : undefined"
    :removable="isStudentMode && !!aiBox.highlightId"
    @explain="explainSelection"
    @color="pickHighlightColor"
    @remove="removeHighlight"
    @close="closeAiBox"
  />
  <!-- Tusome AI's tutor, opened from that box and by AI Explainer on each page -->
  <AiTutorDrawer v-if="tusomeAiEnabled" ref="tusomeTutor" />
</template>

<script setup lang="ts">
import { safeRichHtml } from '@/utils/safeHtml'
import OutcomesButton from '@/components/enotes/OutcomesButton.vue'
import AppIcon from '@/components/common/AppIcon.vue'
import TopicQuestions from '@/components/enotes/TopicQuestions.vue'
import ExplainItBack from '@/components/enotes/ExplainItBack.vue'
import LostButton from '@/components/enotes/LostButton.vue'
import PagePractice from '@/components/enotes/PagePractice.vue'
import { ref, shallowRef, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useToastStore } from '@/stores/toast'
import { downloadENoteBookPdf } from '@/utils/enoteBookPdf'
import axios from 'axios'
import type { ENoteTopic, ENotePage } from '@/types/enotes'
import { AI_VOICES } from '@/types/enotes'
import { autoEmbedYoutube, resolveContentAssetUrls, narratedElements } from '@/utils/richContent'
import { fastPictures, loadPictureFacts, pictureSrcs, onPictureLoaded, onPictureError, warmNearPictures, watchPictureVideos, pictureVideoObserver, type PictureMap } from '@/utils/fastPictures'
import { resolveAssetUrl } from '@/utils/url'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { useReadModeStore } from '@/stores/readMode'
import { MAX_ZOOM, MIN_ZOOM, useBookZoom } from '@/composables/useBookZoom'
import ReadModeZoom from '@/components/common/ReadModeZoom.vue'
import NotesStylePicker from '@/components/enotes/NotesStylePicker.vue'
import { READ_STYLES, useReadStyle, type NotesStyle } from '@/composables/useNotesStyle'
import { applyHighlights, rangeToOffsets, removeHighlightMark, type StoredHighlight } from '@/utils/textHighlight'
import AITutorPlayer from '@/components/enotes/AITutorPlayer.vue'
import AiTutorDrawer from '@/components/tusomeAi/AiTutorDrawer.vue'
import SelectionAiPopup from '@/components/tusomeAi/SelectionAiPopup.vue'
import { textAround, useReadingSelection } from '@/composables/useReadingSelection'
import PageExplainButton from '@/components/tusomeAi/PageExplainButton.vue'
import { tusomeAiEnabled, tusomeAiName } from '@/utils/tusomeAi'
import { useAuthStore } from '@/stores/auth'
import BookFlipbook from '@/components/common/BookFlipbook.vue'
import { ENOTE_PAGE_W, ENOTE_PAGE_H, ENOTE_MAX_READER_ZOOM, hasMeaningfulPageTitle, cleanOutcomes } from '@/utils/enotePage'
import { parseCoverDesign } from '@/utils/enoteCover'
import { hasSimEmbeds, simSlotHtml } from '@/simulation/embed'
import UnfoldingNote from '@/components/common/UnfoldingNote.vue'
import { readerChromeHidden } from '@/composables/useReaderChrome'
import { takePrefetchedTopic } from '@/utils/enotePrefetch'
import { useSummaryColor, isSummaryColor, type SummaryColor } from '@/composables/useSummaryColor'

const router = useRouter()
const route = useRoute()

const API_BASE = '/api'

const topicId = computed(() => parseInt(route.params.id as string))

// This one component serves three modes, all via route meta so the URL alone determines
// behavior: (1) a teacher viewing their own topic (default, editable), (2) staff "Preview as
// Student" for any published topic in the department (previewRole meta, read-only), and (3) a
// real student actually reading a topic they're enrolled for (studentMode meta, read-only, hits
// the real gated student endpoint rather than a staff preview one).
const previewRole = computed(() => route.meta.previewRole as string | undefined)
const isPreviewMode = computed(() => !!previewRole.value)
const isStudentMode = computed(() => route.meta.studentMode === true)
// How the pages look: the teacher's choice (the printed book or the notebook), or - for a student -
// any other paper they pick from the toolbar, remembered on their device
const readStyle = useReadStyle()
const pagePaper = computed<NotesStyle | 'white'>(() => {
  const set = topic.value?.page_style
  const teachers: NotesStyle | 'white' = set === 'notebook' || set === 'white' ? set : 'plain'
  return isStudentMode.value && readStyle.value !== 'teacher' ? readStyle.value : teachers
})
// The paper covers the whole page (pp-*, note-styles.css); the writing keeps its own lines where it
// has them (notebook, revision cards), stretched to the foot of the page so they line up with it
const docPaperClass = computed(() => pagePaper.value === 'plain' || pagePaper.value === 'white' ? '' : pagePaper.value === 'notebook' ? 'notebook-paper' : `ns-read ns-read-${pagePaper.value}`)
const pagePaperClass = computed(() => pagePaper.value === 'plain' ? '' : pagePaper.value === 'white' ? 'paper-white' : `pp pp-${pagePaper.value}`)

// A page's Virtual Lab experiment: a student opens the one set for their class (the teacher's
// experiment reaches a class as an assignment); a teacher, HOD or admin practises it
const toast = useToastStore()

// Admins: the whole topic as a PDF (utils/enoteBookPdf.ts)
const downloadingPdf = ref(false)
const downloadChapter = async () => {
  if (!topic.value || downloadingPdf.value) return
  downloadingPdf.value = true
  try {
    await downloadENoteBookPdf({
      title: topic.value.title,
      author: [topic.value.teacher_first_name, topic.value.teacher_last_name].filter(Boolean).join(' ') || null,
      subject: topic.value.subject_name || null,
      outcomes: topic.value.learning_outcomes || [],
      pages: pages.value.map(p => ({ title: p.title, content: p.content || '' })),
      notebook: topic.value.page_style === 'notebook',
      format: formatContent
    })
  } catch (error) {
    console.error('Chapter PDF failed:', error)
    toast.error('The PDF could not be made. Try again.')
  } finally {
    downloadingPdf.value = false
  }
}
let labAssignmentsByExperiment: Map<number, number> | null = null
const openPageLab = async (page: ENotePage) => {
  const exp = page.lab_experiment
  if (!exp) return
  if (!isStudentMode.value) {
    router.push(`/${previewRole.value || 'teacher'}/virtual-lab/practice/${exp.id}`)
    return
  }
  try {
    if (!labAssignmentsByExperiment) {
      const res = await axios.get(`${API_BASE}/student/virtual-lab/assignments`)
      labAssignmentsByExperiment = new Map()
      for (const a of res.data?.data?.assignments || []) {
        if (!labAssignmentsByExperiment.has(Number(a.experiment_id))) labAssignmentsByExperiment.set(Number(a.experiment_id), Number(a.id))
      }
    }
    const assignmentId = labAssignmentsByExperiment.get(exp.id)
    // set for the class: their marked work; otherwise it is still open, in practice (any term)
    if (assignmentId) router.push(`/student/virtual-lab/${assignmentId}`)
    else router.push(`/student/virtual-lab/practice/${exp.id}`)
  } catch {
    toast.error('Could not open the Virtual Lab. Check your connection and try again.')
  }
}
const topic = ref<ENoteTopic | null>(null)
// Until the topic has arrived the reader shows "Opening the book..." on a page, not an empty dark
// desk (a hard refresh showed a blank black reader with "no pages yet" while it loaded)
const topicLoading = ref(true)
// a colleague's topic this teacher may not change (Services/DepartmentContent) reads like a preview
const isReadOnly = computed(() => isPreviewMode.value || isStudentMode.value || (topic.value as any)?.can_edit === false)

// "Title · author" running footer on every page, like a printed book - on for every topic (with or
// without a designed cover) unless the teacher switched it off in the cover designer
const pageFooter = computed(() => {
  const cover = parseCoverDesign(topic.value?.cover_design)
  if (!topic.value || (cover && !cover.page_footer)) return null
  const teacher = [topic.value.teacher_first_name, topic.value.teacher_last_name].filter(Boolean).join(' ')
  return { title: cover?.title || topic.value.title, author: cover?.author || teacher }
})
const pages = ref<ENotePage[]>([])
const currentPage = ref<ENotePage | null>(null)

// Questions and answers on the topic: students reading it, and teachers previewing it
const qaRole = computed<'student' | 'teacher' | null>(() => (isStudentMode.value ? 'student' : previewRole.value === 'teacher' ? 'teacher' : null))
const qaOpen = ref(false)
const qaCount = ref(0)
const isFullscreen = ref(false)
const showToc = ref(false)
// Desktop-only, session-scoped (not persisted) - a reader who collapses the contents rail to
// give the book more room shouldn't come back to a topic later and find an empty-looking sidebar.
const sidebarCollapsed = ref(false)
// Shared with the eLibrary flipbook too - muting the page-turn sound in one place should mean it
// stays muted everywhere, since it's a preference about the sound itself, not this one topic.
const isMuted = usePersistedRef('espace:flipbook-muted', false)
// Shared with the eLibrary flipbook and read directly by BookFlipbook.vue itself (same key) -
// this button just gives the reader a visible way to flip it, on top of whatever screen size
// already forces.
const preferSinglePage = usePersistedRef('espace:flipbook-single-page-preferred', false)
const showIntro = ref(false)
// The learning outcomes box on the first page starts folded (see its template)
const showCompletion = ref(false)
const flipbookRef = ref<InstanceType<typeof BookFlipbook> | null>(null)

// Zoom: a plain CSS transform on the wrapper around BookFlipbook (see the template) - StPageFlip
// itself has no notion of zoom, so this scales the whole rendered book visually and lets the
// wrapper's own scroll (enabled once zoomed past 1x) pan around the enlarged result, rather than
// needing any cooperation from the flip engine.
const bookWrapRef = ref<HTMLElement | null>(null)
const { zoomLevel, zoomIn, zoomOut, resetZoom, zoomKey } = useBookZoom(bookWrapRef, () => currentPage.value?.id)

// The book's own fixed 700x900 "notebook page" aspect ratio doesn't match whatever screen/window
// shape it's actually being read in, so StPageFlip's aspect-preserving "stretch" sizing was
// leaving real letterbox gaps around the page even though the *container* itself already fills
// the available space correctly - eLibrary never has this problem since its page ratio always
// comes from the real rendered PDF page, never a fixed guess. Matching eNotes' book to its own
// container's actual aspect ratio (StPageFlip derives page height from our width:height ratio,
// so feeding it a ratio that already matches the container makes the computed height land
// exactly on the container's height too) closes the gap outright, in every mode - single-page
// (mobile, or the desktop manual toggle) and desktop's natural two-page spread alike.
const MOBILE_QUERY = '(max-width: 1023px)'
const mq = typeof window !== 'undefined' ? window.matchMedia(MOBILE_QUERY) : null
const isMobileForAspect = ref(mq?.matches ?? false)

// Simulations on the pages: the player code is fetched only for an eNote that has some, and each
// simulation only when its page comes near the screen
let stopSimulations: (() => void) | null = null
watch([bookWrapRef, () => pages.value.some(p => hasSimEmbeds(p.content || ''))], async ([el, any]) => {
  stopSimulations?.()
  stopSimulations = null
  if (!el || !any) return
  const { mountSimulations } = await import('@/simulation/mount')
  if (bookWrapRef.value !== el || stopSimulations) return
  stopSimulations = mountSimulations(el, {
    role: () => (isStudentMode.value ? 'student' : previewRole.value || 'teacher'),
    topicId: () => topicId.value
  })
})
const dynamicPageWidth = ref(700)
const dynamicPageHeight = ref(900)
let bookWrapResizeObserver: ResizeObserver | null = null

// Below this, treat a measurement as a transient/bogus one (e.g. mid-layout-transition, such as
// the moment Read Mode's classes are still being applied) rather than a real container size -
// BookFlipbook rebuilds the whole book on a pageWidth/pageHeight change, so feeding it a
// momentarily-tiny value would tear it down for no real reason instead of just skipping a stale
// measurement and waiting for a real one.
const MIN_PLAUSIBLE_CONTAINER_SIZE = 50

// A height-only change smaller than this doesn't resize the book. On phones, scrolling hides this
// reader's header and the browser's address bar, each nudging the container's height by a few
// dozen pixels - and every size change rebuilds the whole book, which snapped the page being read
// back to its top mid-scroll. The book just keeps its size (stretch mode still fits it) until the
// width changes or the height changes for real (rotating the phone, entering Read Mode).
const HEIGHT_CHANGE_TO_RESIZE = 140

const updateDynamicAspect = (force = false) => {
  const el = bookWrapRef.value
  if (!el || el.clientWidth < MIN_PLAUSIBLE_CONTAINER_SIZE || el.clientHeight < MIN_PLAUSIBLE_CONTAINER_SIZE) return
  const widthChanged = el.clientWidth !== dynamicPageWidth.value
  const heightJump = Math.abs(el.clientHeight - dynamicPageHeight.value)
  if (!widthChanged && heightJump < (force ? 4 : HEIGHT_CHANGE_TO_RESIZE)) return
  dynamicPageWidth.value = el.clientWidth
  dynamicPageHeight.value = el.clientHeight
}

// Every page is the same sheet the teacher wrote on (assets/enote-sheet.css): 660 x 934 (A4 shape) with the
// same type everywhere, so its lines and its page end fall exactly where they did in the builder.
// The book keeps the sheet's shape, and the sheet is scaled to the page page-flip draws (CSS zoom,
// so a long page's scrolling and the text selection follow). On a big screen it is scaled up to
// ENOTE_MAX_READER_ZOOM and centred, with wider margins, rather than drawn with huge writing.
const PAGE_SIDE_ROOM = 12
let zoomWithBars = 0
// the smallest scale of a page's writing: 11pt text at about 11.5px on laptops and 13.5px on phones
const MIN_READ_ZOOM = 0.8
const MIN_READ_ZOOM_PHONE = 0.93
function fitPages(_onlyShown = false): void {
  const wrap = bookWrapRef.value
  if (!wrap) return
  const shown = Array.from(wrap.querySelectorAll<HTMLElement>('.enote-flip-page')).find(el => el.clientHeight >= MIN_PLAUSIBLE_CONTAINER_SIZE)
  if (!shown) return
  // clientWidth: a long page's scrollbar takes its room (every page keeps that room, see the
  // styles), so the sheet is never drawn under it with its writing cut off at the edge
  // and a little paper is kept free on each side, clear of the book's edge and the spine's shadow
  // The page's size: where the book fills its space (always, once measured) it is known from that
  // space, so the writing is fitted in the same moment as the book is resized rather than a moment
  // later (which showed as the writing zooming after the book had changed size)
  const gutter = shown.offsetWidth - shown.clientWidth
  const pageW = readFill.value ? effectivePageWidth.value : shown.offsetWidth
  const pageH = readFill.value ? effectivePageHeight.value : shown.offsetHeight
  const w = pageW - gutter - 2 * PAGE_SIDE_ROOM
  const h = pageH
  const fit = Math.min(w / ENOTE_PAGE_W, h / ENOTE_PAGE_H, ENOTE_MAX_READER_ZOOM)
  if (!(fit > 0)) return
  // Readable writing first: the whole page is never shrunk below MIN_READ_ZOOM (so its 11pt text
  // stays a normal reading size). Where it would have to be (a phone, a laptop's two-page spread),
  // the sheet is drawn at that size and made narrower to fit the page instead - its writing wraps
  // into shorter lines and a page that then runs longer scrolls, as on a web page.
  const minZoom = window.innerWidth < 640 ? MIN_READ_ZOOM_PHONE : MIN_READ_ZOOM
  // while the bars are tucked away (a page scrolled down) the writing keeps the size it had,
  // so it doesn't jump bigger mid-read; the taller page just shows more of it
  const own = Math.max(fit, minZoom)
  const keep = headerHidden.value && zoomWithBars > 0
  if (!keep) zoomWithBars = own
  const zoom = keep ? Math.min(zoomWithBars, own) : own
  const narrowed = w / zoom < ENOTE_PAGE_W - 0.5
  sheetZoom.value = Math.floor(zoom * 1000) / 1000
  wrap.style.setProperty('--enote-zoom', String(Math.floor(zoom * 1000) / 1000))
  if (narrowed) {
    wrap.style.setProperty('--enote-page-w', `${Math.floor(w / zoom)}px`)
    // the paper's full height, so the footer line still sits at the foot of the page
    wrap.style.setProperty('--enote-page-h', `${Math.floor(h / zoom)}px`)
    wrap.style.setProperty('--enote-vgap', '0px')
    return
  }
  wrap.style.removeProperty('--enote-page-w')
  if (keep) {
    // the sheet runs down the taller paper, its footer line at the foot of the page
    wrap.style.setProperty('--enote-page-h', `${Math.max(ENOTE_PAGE_H, Math.floor(h / zoom))}px`)
    wrap.style.setProperty('--enote-vgap', '0px')
    return
  }
  wrap.style.removeProperty('--enote-page-h')
  // the space left above a sheet drawn smaller than its page, so it sits in the middle of the paper
  // (where the page's width limits the sheet - a phone held upright - the writing starts at the top
  // of the paper instead, as in a document, and the free paper is below it)
  const widthBound = w / ENOTE_PAGE_W < h / ENOTE_PAGE_H
  wrap.style.setProperty('--enote-vgap', widthBound ? '0px' : `${Math.max(0, Math.floor((h / zoom - ENOTE_PAGE_H) / 2))}px`)
}

let fitTimer: ReturnType<typeof setTimeout> | null = null
let fitAllPending = false
function scheduleFit(delay = 120, onlyShown = false): void {
  // a refit of just the shown pages never cancels a pending refit of them all
  fitAllPending = fitAllPending || !onlyShown
  if (fitTimer) clearTimeout(fitTimer)
  fitTimer = setTimeout(() => {
    fitTimer = null
    const all = fitAllPending
    fitAllPending = false
    fitPages(!all)
  }, delay)
}

// The book's paper fills the space it is given (Read Mode or not, every screen): the page's writing
// (its sheet) keeps its size and place, centred on the paper, so its lines and page end don't change
const sheetZoom = ref(1)
const readFill = computed(() => dynamicPageWidth.value >= MIN_PLAUSIBLE_CONTAINER_SIZE && dynamicPageHeight.value >= MIN_PLAUSIBLE_CONTAINER_SIZE)
const effectivePageWidth = computed(() => (readFill.value
  ? Math.round(bookOrientation.value === 'portrait' ? dynamicPageWidth.value : dynamicPageWidth.value / 2)
  : ENOTE_PAGE_W))
const effectivePageHeight = computed(() => (readFill.value ? dynamicPageHeight.value : ENOTE_PAGE_H))
// page-flip's "stretch" fills the width it is given, so the book is given the largest size of the
// sheet's shape (one page, or a two-page spread) that fits the space - as the eLibrary reader does
const bookFitStyle = computed(() => {
  const w = dynamicPageWidth.value
  const h = dynamicPageHeight.value
  if (w < MIN_PLAUSIBLE_CONTAINER_SIZE || h < MIN_PLAUSIBLE_CONTAINER_SIZE) return {}
  if (readFill.value) return { width: `${w}px`, height: `${h}px` }
  const ratio = (ENOTE_PAGE_W / ENOTE_PAGE_H) * (bookOrientation.value === 'portrait' ? 1 : 2)
  const width = Math.max(200, Math.min(w, Math.floor(h * ratio)))
  return { width: `${width}px`, height: `${Math.round(width / ratio)}px` }
})

// Reading focus overlay - a plain colored tint over the whole book, purely a personal display
// preference (like `isMuted`), not content, so it's a localStorage preference rather than
// anything saved server-side.
const showTintPanel = ref(false)
const readingTint = usePersistedRef('espace:reading-tint', 'none')
// The green tint was taken away - anyone who had it reads without a tint
if (readingTint.value === 'green') readingTint.value = 'none'
const READING_TINTS = [
  { value: 'none', label: 'None', class: '', swatchClass: 'bg-white dark:bg-gray-800' },
  { value: 'sepia', label: 'Sepia', class: 'bg-amber-700/10', swatchClass: 'bg-amber-200' },
  { value: 'blue', label: 'Cool Blue', class: 'bg-indigo-500/10', swatchClass: 'bg-indigo-200' },
  { value: 'rose', label: 'Warm Rose', class: 'bg-rose-500/10', swatchClass: 'bg-rose-200' },
]

// Each page's summary has its own colour (saved with the note); pages without one use the colour
// the student picked last
const { summaryColor } = useSummaryColor()
const pageNoteColors = ref<Record<number, SummaryColor | null>>({})
const pageColor = (pageId: number): SummaryColor => pageNoteColors.value[pageId] ?? summaryColor.value
// Which pages' summaries are unfolded - all fold away again when the reader turns the page
const openSummaries = ref<Record<number, boolean>>({})
watch(() => currentPage.value?.id, () => { openSummaries.value = {} })

// Student's own private per-page summary ("what I understood from this page") - loaded/saved via
// PageNoteController, never visible to the teacher/HOD.
const pageNotes = ref<Record<number, string>>({})
const pageNoteStatus = ref<Record<number, 'idle' | 'saving' | 'saved'>>({})
const noteSaveTimers: Record<number, ReturnType<typeof setTimeout>> = {}

const onPageNoteInput = (pageId: number) => {
  pageNoteStatus.value[pageId] = 'saving'
  clearTimeout(noteSaveTimers[pageId])
  noteSaveTimers[pageId] = setTimeout(async () => {
    try {
      await axios.put(`${API_BASE}/student/enotes/pages/${pageId}/note`, {
        content: pageNotes.value[pageId] || '',
        color: pageNoteColors.value[pageId] ?? null
      })
      pageNoteStatus.value[pageId] = 'saved'
    } catch {
      pageNoteStatus.value[pageId] = 'idle'
    }
  }, 800)
}

// Choosing a colour saves it for this page straight away and makes it the default for new pages
const setPageColor = (pageId: number, color: SummaryColor) => {
  pageNoteColors.value[pageId] = color
  summaryColor.value = color
  onPageNoteInput(pageId)
}

// Student's own private text highlights - stored as plain-text offsets (see textHighlight.ts),
// applied imperatively onto each page's rendered content once both the DOM element and the
// stored highlights for that page are available.
const HIGHLIGHT_COLORS = ['yellow', 'green', 'blue', 'pink'] as const
const HIGHLIGHT_SWATCH_CLASS: Record<string, string> = {
  yellow: 'bg-yellow-300', green: 'bg-emerald-300', blue: 'bg-indigo-300', pink: 'bg-slate-300',
}
const pageHighlights = ref<Record<number, StoredHighlight[]>>({})
const pageContentRefs: Record<number, HTMLElement> = {}
const HIGHLIGHT_CHOICES = HIGHLIGHT_COLORS.map(value => ({ value, swatch: HIGHLIGHT_SWATCH_CLASS[value] }))

const setPageContentRef = (el: Element | { $el?: Element } | null, pageId: number) => {
  const node = el && '$el' in el ? el.$el : el
  if (node instanceof HTMLElement) {
    const fresh = pageContentRefs[pageId] !== node
    pageContentRefs[pageId] = node
    const highlights = pageHighlights.value[pageId]
    if (fresh && highlights?.length) applyHighlights(node, highlights)
    if (fresh && pageId === currentPage.value?.id) nextTick(markTutorBlocks)
  }
}

// The words the reader has selected (mouse, finger or keyboard)
const { selected, clear: clearSelection } = useReadingSelection({
  pageOf: node => {
    for (const [id, el] of Object.entries(pageContentRefs)) if (el.isConnected && el.contains(node)) return { page: Number(id), el }
    return null
  },
  enabled: () => isStudentMode.value || tusomeAiEnabled,
})
// A highlight that was tapped or just made, which stays put when the selection goes
interface OpenHighlight { page: number; text: string; rect: DOMRect; highlightId: number }
const openHighlight = shallowRef<OpenHighlight | null>(null)
const aiBox = computed(() => {
  if (openHighlight.value) return openHighlight.value
  return selected.value ? { ...selected.value, highlightId: 0 } : null
})
const oneLine = (text: string) => text.replace(/\s+/g, ' ').trim()
const closeAiBox = () => {
  openHighlight.value = null
  clearSelection()
}
watch(selected, s => { if (s) openHighlight.value = null })

const showHighlight = (pageId: number, highlightId: number) => {
  const marks = [...(pageContentRefs[pageId]?.querySelectorAll<HTMLElement>(`mark[data-highlight-id="${highlightId}"]`) ?? [])]
  if (!marks.length) return
  openHighlight.value = { page: pageId, text: marks.map(m => m.textContent ?? '').join(''), rect: marks[0].getBoundingClientRect(), highlightId }
}
// Pressing anywhere else, scrolling or turning the page puts a tapped highlight's box away
const dismissHighlight = (e: Event) => {
  if (openHighlight.value && !(e.target instanceof Element && e.target.closest('[role="dialog"]'))) openHighlight.value = null
}
onMounted(() => {
  window.addEventListener('pointerdown', dismissHighlight, true)
  window.addEventListener('scroll', dismissHighlight, true)
})
onBeforeUnmount(() => {
  window.removeEventListener('pointerdown', dismissHighlight, true)
  window.removeEventListener('scroll', dismissHighlight, true)
})

// Tusome AI's tutor beside the reader: the selected text, the text around it on its page, and
// which eNote and page it is from. Nothing else is sent.
const tusomeTutor = ref<InstanceType<typeof AiTutorDrawer> | null>(null)
const tusomeAiAssistant = computed(() => tusomeAiName(useAuthStore().userRole))
const explainSelection = (mode: 'explain' | 'simpler' | 'example') => {
  if (!aiBox.value) return
  const { page: pageId, text } = aiBox.value
  const selection = oneLine(text)
  closeAiBox()
  if (!selection) return
  tusomeTutor.value?.explain({
    mode,
    selection: selection.slice(0, 3000),
    context: textAround(pageContentRefs[pageId]?.innerText ?? selection, selection),
    meta: {
      kind: 'enote',
      title: topic.value?.title ?? '',
      subject: topic.value?.subject_name ?? null,
      class_level: topic.value?.class_group_name ?? null,
      page: pages.value.find(p => p.id === pageId)?.order_number ?? null,
    },
  })
}

// The Explain button at the foot of each page: the whole page's text.
const explainPage = (page: { id: number; content?: string | null }, number: number, mode: 'wholepage' | 'listen' = 'wholepage') => {
  const el = pageContentRefs[page.id]
  let text = el?.innerText ?? ''
  if (!text.trim() && page.content) {
    const div = document.createElement('div')
    div.innerHTML = page.content
    text = div.textContent ?? ''
  }
  text = text.replace(/[ \t]+/g, ' ').replace(/\n\s*\n+/g, '\n').trim()
  tusomeTutor.value?.explain({
    mode,
    selection: text.slice(0, 3000),
    context: text.slice(0, 6000),
    meta: {
      kind: 'enote',
      title: topic.value?.title ?? '',
      subject: topic.value?.subject_name ?? null,
      class_level: topic.value?.class_group_name ?? null,
      page: number,
      page_id: page.id,
    },
  })
}

const pickHighlightColor = async (color: string) => {
  if (!selected.value) return
  const { page: pageId, range } = selected.value
  const container = pageContentRefs[pageId]
  clearSelection()
  if (!container) return
  const offsets = rangeToOffsets(container, range)
  if (!offsets) return
  try {
    const response = await axios.post(`${API_BASE}/student/enotes/pages/${pageId}/highlights`, {
      start_offset: offsets.start,
      end_offset: offsets.end,
      color,
    })
    if (response.data.success) {
      const newHighlight: StoredHighlight = { id: response.data.data.id, start_offset: offsets.start, end_offset: offsets.end, color }
      pageHighlights.value[pageId] = [...(pageHighlights.value[pageId] || []), newHighlight]
      applyHighlights(container, [newHighlight])
      // the box stays, now offering to explain what was highlighted
      if (tusomeAiEnabled && newHighlight.id) showHighlight(pageId, newHighlight.id)
    }
  } catch {
    // best-effort - losing one highlight isn't worth surfacing an error over
  }
}

// A tapped highlight opens the box: explain it, or take it off
const onContentClick = (pageId: number, event: MouseEvent) => {
  const target = event.target as HTMLElement
  if (!target.classList?.contains('student-highlight')) return
  if (!window.getSelection()?.isCollapsed) return // the end of a drag over it
  const highlightId = Number(target.dataset.highlightId)
  if (highlightId) showHighlight(pageId, highlightId)
}

const removeHighlight = async () => {
  if (!openHighlight.value) return
  const { page: pageId, highlightId } = openHighlight.value
  openHighlight.value = null
  try {
    await axios.delete(`${API_BASE}/student/enotes/highlights/${highlightId}`)
  } catch {
    return
  }
  pageHighlights.value[pageId] = (pageHighlights.value[pageId] || []).filter(h => h.id !== highlightId)
  const container = pageContentRefs[pageId]
  if (container) removeHighlightMark(container, highlightId)
}

// The student's notes and highlights on every page, loaded once per topic open (student mode
// only) - in one request, or page by page from a server that doesn't have it yet
const applyStudentPageData = (pageId: number, note: { content?: string; color?: string | null } | null, highlights: StoredHighlight[]) => {
  pageNotes.value[pageId] = note?.content || ''
  pageNoteColors.value[pageId] = isSummaryColor(note?.color) ? note!.color as SummaryColor : null
  pageHighlights.value[pageId] = highlights
  const el = pageContentRefs[pageId]
  if (el && highlights.length) applyHighlights(el, highlights)
}

const loadStudentPageData = async () => {
  if (!topic.value) return
  try {
    const response = await axios.get(`${API_BASE}/student/enotes/topics/${topic.value.id}/my-pages`)
    if (response.data.success) {
      for (const p of response.data.data.pages || []) applyStudentPageData(Number(p.page_id), p.note, p.highlights || [])
      return
    }
  } catch {
    // fall through to page by page
  }
  await Promise.all(pages.value.map(async (page) => {
    try {
      const [noteRes, highlightRes] = await Promise.all([
        axios.get(`${API_BASE}/student/enotes/pages/${page.id}/note`),
        axios.get(`${API_BASE}/student/enotes/pages/${page.id}/highlights`),
      ])
      if (noteRes.data.success) {
        pageNotes.value[page.id] = noteRes.data.data.content || ''
        const color = noteRes.data.data.color
        pageNoteColors.value[page.id] = isSummaryColor(color) ? color : null
      }
      if (highlightRes.data.success) {
        pageHighlights.value[page.id] = highlightRes.data.data.highlights || []
        const el = pageContentRefs[page.id]
        if (el) applyHighlights(el, pageHighlights.value[page.id])
      }
    } catch {
      // best-effort - a student can still read the page without their notes/highlights loading
    }
  }))
}

// Which pages the reader has actually opened this session - drives the ToC checkmarks and a
// progress bar that reflects real coverage rather than just "how far is the current page."
const visitedPageIds = ref(new Set<number>())
const isVisited = (pageId: number) => visitedPageIds.value.has(pageId)

const hasPreviousPage = computed(() => {
  if (!currentPage.value) return false
  const currentIndex = pages.value.findIndex(p => p.id === currentPage.value!.id)
  return currentIndex > 0
})

const hasNextPage = computed(() => {
  if (!currentPage.value) return false
  const currentIndex = pages.value.findIndex(p => p.id === currentPage.value!.id)
  // A two-page spread shows the current (left) page and the one after it - when that's the last
  // page, the book is already at its end
  const lastOnShow = bookOrientation.value === 'landscape' ? currentIndex + 1 : currentIndex
  return lastOnShow < pages.value.length - 1
})

const visitedCount = computed(() => pages.value.filter(p => visitedPageIds.value.has(p.id)).length)

const progressPercentage = computed(() => {
  if (pages.value.length === 0) return 0
  return Math.round((readCount.value / pages.value.length) * 100)
})

const totalReadingTime = computed(() => pages.value.reduce((sum, p) => sum + getReadingTime(p.content), 0))

// Student/staff-preview responses carry a single resolved narration_audio_path per page (for
// the topic's currently selected voice); the teacher's own authoring response instead carries
// every cached voice's narration per page, so resolve against whichever voice the topic has
// selected.
const narrationAudioUrl = computed(() => {
  if (!currentPage.value) return null
  const page = currentPage.value as ENotePage & { narration_audio_path?: string | null }
  if (isStudentMode.value || isPreviewMode.value) {
    return resolveAssetUrl(page.narration_audio_path) || null
  }
  const voice = topic.value?.narration_voice
  if (!voice) return null
  return resolveAssetUrl(page.narrations?.find(n => n.voice === voice)?.audio_path) || null
})

const showVoicePanel = ref(false)
// the AI Tutor button is hidden for now (its code stays); the Voice button stands in its place
const SHOW_AI_TUTOR = false
const narrationAudioRef = ref<HTMLAudioElement | null>(null)
const narrationPlaying = ref(false)
watch(narrationAudioUrl, () => { narrationPlaying.value = false })
function toggleNarration(): void {
  const audio = narrationAudioRef.value
  if (!audio) return
  if (audio.paused) {
    // carrying on through the pages once started, as the old player did at a page's end
    void audio.play().catch(() => { narrationPlaying.value = false })
  } else {
    audio.pause()
  }
}
const voiceBusy = ref(false)
const voiceError = ref('')
const voiceProgress = ref({ done: 0, total: 0 })

const voiceLabel = (value: string) => AI_VOICES.find(v => v.value === value)?.label || value

// "Enabling" a voice sets it as the topic's narration voice, then generates (or reuses cached,
// non-stale) narration for every page in one go - so by the time a student opens the topic,
// every page already has narration ready rather than only the pages the teacher happened to
// visit individually in the builder.
const enableVoice = async (voice: string) => {
  if (voiceBusy.value) return
  voiceError.value = ''
  voiceBusy.value = true
  voiceProgress.value = { done: 0, total: pages.value.length }
  try {
    await axios.put(`${API_BASE}/teacher/enotes/topics/${topicId.value}/narration-voice`, { voice })
    if (topic.value) topic.value.narration_voice = voice

    for (const page of pages.value) {
      const cached = page.narrations?.find(n => n.voice === voice)
      if (!cached || cached.is_stale) {
        const response = await axios.post(`${API_BASE}/teacher/enotes/pages/${page.id}/narration`, { voice })
        if (response.data.success) {
          const narrations = (page.narrations || []).filter(n => n.voice !== voice)
          page.narrations = [...narrations, response.data.data]
        }
      }
      voiceProgress.value.done++
    }
    showVoicePanel.value = false
  } catch (err: any) {
    voiceError.value = err.response?.data?.message || 'Failed to generate narration'
  } finally {
    voiceBusy.value = false
  }
}

// Why the topic did not open, in words the reader can act on
const loadProblem = ref<{ title: string; message: string; retry: boolean } | null>(null)
const retryTopic = () => {
  topicLoading.value = true
  void loadTopic()
}

const loadTopic = async () => {
  loadProblem.value = null
  try {
    let url: string
    let config: { params: Record<string, unknown> } | undefined
    if (isStudentMode.value) {
      url = `${API_BASE}/student/enotes/topics/${topicId.value}`
      config = undefined
    } else if (isPreviewMode.value && route.params.classId) {
      // "Preview as student" for a specific class - published topics from any teacher in the
      // department, scoped to that class.
      url = `${API_BASE}/${previewRole.value}/enotes/preview/topics/${topicId.value}`
      config = { params: { class_id: route.params.classId } }
    } else if (isPreviewMode.value) {
      // HOD/admin browsing one teacher's topic directly (no class_id) - any status, not just
      // published, since this is oversight rather than a student-facing preview.
      url = `${API_BASE}/${previewRole.value}/enotes/${topicId.value}`
      config = undefined
    } else {
      url = `${API_BASE}/teacher/enotes/topics/${topicId.value}`
      config = undefined
    }
    // Opened from the shelf's book animation, which fetched the topic while it listed the outcomes
    const prefetched = isStudentMode.value ? takePrefetchedTopic(Number(topicId.value)) : null
    const response = prefetched
      ? await prefetched.catch(() => axios.get(url, config))
      : await axios.get(url, config)
    if (response.data.success) {
      // the fast copies of the pages' pictures, before the pages are drawn - not waiting long:
      // anything later re-draws the pages with them
      const facts = preparePictures(response.data.data.pages || [])
      await Promise.race([facts, new Promise(resolve => setTimeout(resolve, 2500))])
      response.data.data.learning_outcomes = cleanOutcomes(response.data.data.learning_outcomes)
      topic.value = response.data.data
      pages.value = response.data.data.pages || []
      pagesReached.value = Math.max(pagesReached.value, Number(response.data.data.pages_reached || 0))

      // A student arriving back from a per-page Learning Outcome Assessment (see
      // attemptPageLoa()) resumes on the page after the one they attempted from, rather than
      // starting the topic over - resumePage is only ever set by that redirect.
      // Students resume where they left off; a teacher previewing from the builder opens on the page
      // they were just editing, so what they added is the first thing they see
      const resumePageId = Number(route.query.resumePage)
      const resumeIndex = !isNaN(resumePageId) ? pages.value.findIndex(p => p.id === resumePageId) : -1

      if (resumeIndex >= 0) {
        currentPage.value = pages.value[resumeIndex]
      } else if (pages.value.length > 0) {
        currentPage.value = pages.value[0]
      }

      if (isStudentMode.value) {
        // No intro when the student has just opened the book from the shelf - its animation has
        // already shown the topic's learning outcomes and they chose Start reading there
        if (resumeIndex < 0 && route.query.opened !== '1') {
          showIntro.value = true
        }
        // "Start from the beginning" on the shelf: page 1 becomes their place straight away
        if (resumeIndex < 0 && route.query.opened === '1') saveReadingPlace()
        // Opened from the shelf: the book opens in the normal view (contents, progress, Prev/Next);
        // Read Mode is the student's own choice, with the Read button
        loadStudentPageData()
      }
      if (resumeIndex >= 0) {
        await nextTick()
        lastBookIndex = resumeIndex
        flipbookRef.value?.turnToPage(resumeIndex, { animate: false })
      }
    }
  } catch (error: any) {
    const status = error?.response?.status
    loadProblem.value = status === 403 || status === 404
      ? {
          title: "This topic isn't open to you",
          message: isStudentMode.value
            ? 'It may have been taken down, or it belongs to another class. Ask your subject teacher if you need it.'
            : 'It may have been deleted, or it belongs to another department.',
          retry: false
        }
      : { title: 'The topic did not load', message: 'Check your internet, then try again.', retry: true }
  } finally {
    topicLoading.value = false
  }
}

const selectPage = (pageId: number) => {
  autoplayNarration.value = false
  const index = pages.value.findIndex(p => p.id === pageId)
  if (index === -1) return
  currentPage.value = pages.value[index]
  flipbookRef.value?.turnToPage(index)
  showToc.value = false
}

// Fired by the book itself once a turn completes (StPageFlip is 0-indexed) - this is the single
// source of truth for "which page is current" now, whichever triggered the turn (buttons, ToC,
// or the reader just dragging a corner directly).
// Where the book was before this turn (0-indexed), and its layout - to know which pages the
// student is moving on from (a two-page spread shows the left page's index and the one after it)
let lastBookIndex = 0
const bookOrientation = ref<'portrait' | 'landscape'>('landscape')

// A learner's progress is the farthest page they have reached, over all their visits (a spread
// shows two pages, so the one beside the current page counts); staff previews count this session.
const pagesReached = ref(0)
const currentPageNumber = computed(() => pages.value.findIndex(p => p.id === currentPage.value?.id) + 1)
// (the book reports its layout once it has measured itself; until then only the current page counts)
const orientationKnown = ref(false)
const lastPageShowing = computed(() => Math.min(pages.value.length, currentPageNumber.value + (orientationKnown.value && bookOrientation.value === 'landscape' ? 1 : 0)))
watch(lastPageShowing, n => { pagesReached.value = Math.max(pagesReached.value, n) })
const readCount = computed(() => (isStudentMode.value ? Math.min(pagesReached.value, pages.value.length) : visitedCount.value))
// The pages on show (one, or two side by side) and where each one's summary tab sits: under its
// own page - the book fills the frame, so the spine is the middle
const NOTE_GAP = '0.75rem'
// the summary tabs sit just above the page's footer line (its Explain it back and Lab buttons),
// now that the paper runs down to the foot of the frame: the frame's padding + the footer's 30px
const noteBottom = computed(() => `${Math.round(10 + 30 * sheetZoom.value + 6)}px`)
// the Explain buttons sit in the top margin of the page
const explainTop = '7px'
const summarySlots = computed(() => {
  const index = currentPage.value ? pages.value.findIndex(p => p.id === currentPage.value!.id) : -1
  if (index < 0) return []
  const right = pages.value[index + 1]
  if (bookOrientation.value !== 'landscape' || !right) {
    return [{ page: pages.value[index], number: index + 1, side: 'single', style: { left: NOTE_GAP, right: NOTE_GAP, bottom: noteBottom.value } }]
  }
  // the left page's small tab at the far left of its foot, the right page's at the far right
  // (its note opening from there too)
  const alignRight = { display: 'flex', flexDirection: 'column', alignItems: 'flex-end' }
  return [
    { page: pages.value[index], number: index + 1, side: 'left', style: { left: NOTE_GAP, right: `calc(50% + ${NOTE_GAP})`, bottom: noteBottom.value } },
    { page: right, number: index + 2, side: 'right', style: { left: `calc(50% + ${NOTE_GAP})`, right: NOTE_GAP, bottom: noteBottom.value, ...alignRight } },
  ]
})

const onBookFlip = (index: number) => {
  // Turning past the last spread can report a page beyond the end - stay where we are
  if (index < 0 || index >= pages.value.length) return
  // the pages now in view are fitted again (anything loaded on them since makes them taller)
  scheduleFit(60, true)
  const from = lastBookIndex
  // Moving forward past a page with a Learning Outcome Assessment the student hasn't attempted
  // (or chosen to skip) - by any means: Next, dragging or clicking the page edge, the keyboard,
  // the contents list, Read Aloud moving on - turns back to that page and asks first.
  if (isStudentMode.value && index > from) {
    const blocking = loaPageLeaving(from)
    if (blocking) {
      loaResumeIndex = index
      flipbookRef.value?.turnToPage(from, { animate: false, silent: true })
      currentPage.value = pages.value[from] ?? null
      openLoaPrompt(blocking)
      return
    }
  }
  lastBookIndex = index
  currentPage.value = pages.value[index] ?? null
  saveReadingPlace()
  celebrateIfAtEnd(index)
}

// The student's place in the topic, saved (a moment after they stop turning pages) so the shelf
// can offer to continue from here next time
let placeTimer: ReturnType<typeof setTimeout> | null = null
// For reading analytics: the page last saved, and when the student settled on it
let savedPage: { id: number; at: number } | null = null
const saveReadingPlace = () => {
  if (!isStudentMode.value || !topic.value || !currentPage.value) return
  const topicIdNow = topic.value.id
  const pageId = currentPage.value.id
  if (placeTimer) clearTimeout(placeTimer)
  placeTimer = setTimeout(() => {
    if (savedPage?.id === pageId) return
    const prev = savedPage
    savedPage = { id: pageId, at: Date.now() }
    axios.post(`${API_BASE}/student/enotes/topics/${topicIdNow}/progress`, {
      page_id: pageId,
      seen_page_id: orientationKnown.value && bookOrientation.value === 'landscape' ? pages.value[pages.value.findIndex(p => p.id === pageId) + 1]?.id : undefined,
      prev_page_id: prev?.id,
      prev_seconds: prev ? Math.round((Date.now() - prev.at) / 1000) : undefined
    }).catch(() => {})
  }, 1200)
}

// Whether the *next* page's Read Aloud audio should autoplay the instant it mounts - only true
// when we're auto-advancing because the current page's narration just finished (see
// onNarrationEnded below), never on manual navigation, so pressing Next/Previous or picking a
// page from the contents list never triggers an unexpected autoplay.
const autoplayNarration = ref(false)

const onNarrationEnded = () => {
  if (hasNextPage.value) {
    autoplayNarration.value = true
    flipbookRef.value?.flipNext({ silent: true }) // auto-advance, not a reader gesture - no flip sound
  } else if (isStudentMode.value) {
    showCompletion.value = true
  }
}

const handlePrevious = () => {
  autoplayNarration.value = false
  if (!hasPreviousPage.value) return
  flipbookRef.value?.flipPrev()
}

// A page that has its own Learning Outcome Assessment (see ENoteBuilder.vue's per-page quick
// create) asks the student to attempt it before they move on past that page: Attempt opens the
// assessment (and brings them back to the next page afterwards), Ignore carries on reading.
// Already-attempted assessments (submission_status !== 'new') and ones the student chose to skip
// in this sitting don't ask again. The topic's end-of-topic assessment (AOI) is separate: it's
// offered on the completion screen once every page has been read.
const showLoaPrompt = ref(false)
const loaPromptPage = ref<ENotePage | null>(null)
const skippedLoa = new Set<number>()
// Where the student was heading when the prompt stopped them (a book index), or null for "the
// next page" / "finish the topic"
let loaResumeIndex: number | null = null

const hasPendingLoa = (page?: ENotePage | null) => {
  const linked = page?.linked_assignment
  return !!linked && linked.submission_status === 'new' && !skippedLoa.has(linked.id)
}

// The first page on show at `index` (both pages of a two-page spread) with an assessment still
// waiting for this student
const loaPageLeaving = (index: number): ENotePage | null => {
  const onShow = bookOrientation.value === 'landscape' ? [index, index + 1] : [index]
  return onShow.map(i => pages.value[i]).find(page => hasPendingLoa(page)) ?? null
}

const openLoaPrompt = (page: ENotePage) => {
  loaPromptPage.value = page
  showLoaPrompt.value = true
}

// Shared by the "Next" button and reaching the end (celebrateIfAtEnd) - a page-level LOA on a
// topic's last (or only) page must still prompt, even though there's no next page to flip to. Returns true
// when it intercepted (caller should not advance yet).
const checkLoaPromptBeforeAdvance = (): boolean => {
  if (!isStudentMode.value) return false
  const blocking = loaPageLeaving(lastBookIndex)
  if (!blocking) return false
  loaResumeIndex = null
  openLoaPrompt(blocking)
  return true
}

const handleNext = () => {
  autoplayNarration.value = false
  if (!hasNextPage.value) return
  if (checkLoaPromptBeforeAdvance()) return
  flipbookRef.value?.flipNext()
}

// No Finish button: turning onto the last page is finishing. A moment after it comes on show the
// celebration appears by itself (once per sitting) - or, if a page on show still has a Learning
// Outcome Assessment waiting, its prompt first (Ignore then carries on to the celebration).
let completionShown = false
let completionTimer: ReturnType<typeof setTimeout> | null = null
const celebrateIfAtEnd = (index: number) => {
  if (!isStudentMode.value || completionShown || !pages.value.length) return
  const onShow = bookOrientation.value === 'landscape' ? [index, index + 1] : [index]
  if (!onShow.includes(pages.value.length - 1)) return
  if (completionTimer) clearTimeout(completionTimer)
  completionTimer = setTimeout(() => {
    completionTimer = null
    // Moved away again in the meantime
    if (completionShown || lastBookIndex !== index) return
    if (checkLoaPromptBeforeAdvance()) return
    completionShown = true
    showCompletion.value = true
  }, 1800)
}

const ignoreLoaPrompt = () => {
  const linked = loaPromptPage.value?.linked_assignment
  if (linked) skippedLoa.add(linked.id)
  showLoaPrompt.value = false
  // Another page on show may still have its own assessment waiting
  const another = loaPageLeaving(lastBookIndex)
  if (another) {
    openLoaPrompt(another)
    return
  }
  const target = loaResumeIndex
  loaResumeIndex = null
  if (target !== null) {
    flipbookRef.value?.turnToPage(target)
  } else if (hasNextPage.value) {
    flipbookRef.value?.flipNext()
  } else if (isStudentMode.value) {
    showCompletion.value = true
  }
}

// Attempting straight from the prompt carries `nextPageId` so the completion screen
// (AssignmentAnswer.vue) knows which page to resume on afterward - omitted if this was the last
// page (nothing to resume to but the topic itself).
const attemptPageLoa = () => {
  const page = loaPromptPage.value
  const linked = page?.linked_assignment
  if (!page || !linked || !topic.value) return
  showLoaPrompt.value = false
  loaResumeIndex = null
  const pageIndex = pages.value.findIndex(p => p.id === page.id)
  const nextPageInBook = pages.value[pageIndex + 1]
  const params = new URLSearchParams({ origin: 'enote', topicId: String(topic.value.id) })
  if (nextPageInBook) params.set('nextPageId', String(nextPageInBook.id))
  if (readMode.value) exitReadMode()
  router.push(`/student/assignments/${linked.id}/answer?${params.toString()}`)
}

// ---- Assessments on the page (see the page-assessment block in the template) ----
type PageAssignment = NonNullable<ENotePage['linked_assignment']> & { assessment_category?: string | null }
const pageAssessments = (page: ENotePage) => {
  const items: { kind: 'loa' | 'aoi'; assignment: PageAssignment }[] = []
  if (page.linked_assignment) items.push({ kind: 'loa', assignment: page.linked_assignment })
  const topicAssessment = topic.value?.linked_assignment
  const isLastPage = pages.value.length > 0 && pages.value[pages.value.length - 1].id === page.id
  if (topicAssessment && isLastPage) items.push({ kind: 'aoi', assignment: topicAssessment as PageAssignment })
  return items
}

// What the student can do with an assessment now: submission_status is their latest attempt
// ('new' = never started). Submitted work is locked - it can be looked at, not sent again.
const assessmentState = (a: PageAssignment) => {
  const status = a.submission_status || 'new'
  if (status === 'new') {
    return { action: 'attempt', label: 'Attempt', note: 'Not attempted yet', buttonClass: 'bg-indigo-600 text-white hover:bg-indigo-700' }
  }
  if (status === 'in_progress') {
    return { action: 'attempt', label: 'Continue', note: 'Started - not submitted yet', buttonClass: 'bg-indigo-600 text-white hover:bg-indigo-700' }
  }
  if (status === 'returned') {
    return { action: 'result', label: 'View results', note: 'Marked - your results are ready', buttonClass: 'bg-indigo-600 text-white hover:bg-indigo-700' }
  }
  return { action: 'answers', label: 'View my answers', note: 'Submitted - waiting for your teacher to mark it', buttonClass: 'bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600 dark:hover:bg-gray-700' }
}

// Attempting from the page brings the student back to this same page afterwards
const openPageAssessment = (a: PageAssignment, page: ENotePage | null) => {
  if (!topic.value) return
  const state = assessmentState(a)
  if (readMode.value) exitReadMode()
  if (state.action !== 'attempt' && a.submission_id) {
    router.push(`/student/assignments/${a.id}/${state.action === 'result' ? 'result' : 'submission'}/${a.submission_id}`)
    return
  }
  const params = new URLSearchParams({ origin: 'enote', topicId: String(topic.value.id) })
  if (page) params.set('nextPageId', String(page.id))
  router.push(`/student/assignments/${a.id}/answer?${params.toString()}`)
}

// Every page is drawn from its content alone, and every page re-renders whenever the reader turns
// a page - so each page's cleaned-up HTML is made once and kept (sanitising all 36 pages on every
// turn was most of the work of a page turn)
const formattedCache = new Map<string, string>()
// Fast eNote pictures (utils/fastPictures.ts): their facts arrive with the topic; a later arrival
// draws the pages again with them
const pictureFacts = ref<PictureMap>({})
const preparePictures = async (list: Array<{ content?: string | null }>) => {
  try {
    const facts = await loadPictureFacts(pictureSrcs(list.map(p => p.content || '')))
    if (Object.keys(facts).length) {
      formattedCache.clear()
      pictureFacts.value = facts
    }
  } catch {
    // no fast copies: the pictures are shown as they are
  }
}
const formatContent = (content: string): string => {
  void pictureFacts.value // the pages are drawn again when the pictures' facts arrive
  if (!content) return ''
  const cached = formattedCache.get(content)
  if (cached !== undefined) return cached
  const html = formatContentUncached(content)
  formattedCache.set(content, html)
  return html
}
const formatContentUncached = (content: string): string => {

  // YouTube: handles the CKEditor <oembed> placeholder (any URL form, including youtu.be short
  // links - the previous hand-rolled regex here only matched youtube.com/watch?v= and silently
  // left youtu.be oembeds unrendered), plain <a> links, and bare pasted URLs.
  let formatted = autoEmbedYoutube(safeRichHtml(content))

  // Vimeo only ever appears as an oembed placeholder from the media-embed tool.
  formatted = formatted.replace(
    /<oembed url="https:\/\/vimeo\.com\/(\d+)"><\/oembed>/gi,
    '<iframe width="560" height="315" src="https://player.vimeo.com/video/$1" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>'
  )

  // Safety net for images/GIFs saved before the upload adapter baked the /eSpace/ base path into
  // the src itself - see resolveContentAssetUrls().
  formatted = resolveContentAssetUrls(formatted)
  formatted = fastPictures(formatted, pictureFacts.value)

  // Simulation Studio simulations placed on the page: a slot of the height they have on the page,
  // given a live player when it comes into view (simulation/mount.ts, below)
  formatted = simSlotHtml(formatted, null)

  // BookFlipbook's html mode mounts every page's content into the DOM at once (so the reader can
  // flip between pages instantly), not just the current one - without this, the browser eagerly
  // fetches every image on every page in the topic the moment it opens, not just the page being
  // read. loading="lazy" defers a page's images until the reader actually flips near it; the
  // negative lookahead skips any <img> that already specifies its own loading behavior.
  formatted = formatted.replace(/<img(?:(?!loading=)[^>])*>/gi, (tag) =>
    tag.replace(/\s*\/?>$/, ' loading="lazy" decoding="async"$&')
  )

  return formatted
}

// AI Tutor walkthrough: the paragraphs the backend generated narration for (richContent.ts::
// narratedElements, which mirrors HtmlBlockSplitter::split()) are found on the page as it's drawn
// and marked there, so the paragraph being narrated can be lit up without re-drawing the page
const tutorActiveBlockIndex = ref<number | null>(null)
const blockEls = ref<Record<number, HTMLElement | null>>({})

const markTutorBlocks = () => {
  const container = currentPage.value ? pageContentRefs[currentPage.value.id] : null
  const marked: Record<number, HTMLElement | null> = {}
  if (isStudentMode.value && container) {
    narratedElements(container).forEach((el, i) => {
      el.classList.add('ai-tutor-block')
      el.classList.toggle('ai-tutor-active', tutorActiveBlockIndex.value === i)
      marked[i] = el
    })
  }
  Object.values(blockEls.value).forEach(el => { if (el && !Object.values(marked).includes(el)) el.classList.remove('ai-tutor-active') })
  blockEls.value = marked
}
watch(() => currentPage.value?.id, () => nextTick(markTutorBlocks))
watch(tutorActiveBlockIndex, markTutorBlocks)
const aiTutorRef = ref<InstanceType<typeof AITutorPlayer> | null>(null)
const tutorStatus = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const tutorProgress = ref<{ current: number; total: number }>({ current: 0, total: 0 })
const showTutorPanel = ref(false)

const onTutorHeaderClick = () => {
  showTutorPanel.value = !showTutorPanel.value
  if (showTutorPanel.value && tutorStatus.value === 'idle') {
    aiTutorRef.value?.start()
  }
}

const onTutorBlockActive = (paragraphIndex: number) => {
  tutorActiveBlockIndex.value = paragraphIndex
  const el = blockEls.value[paragraphIndex]
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

// Untitled pages default to a generic placeholder ("Page", "New Page", ...) - showing it next
// to "Page N" is redundant, so only surface titles the teacher actually customized.
const hasMeaningfulTitle = hasMeaningfulPageTitle

const wordCountCache = new Map<string, number>()
const getPageWordCount = (content: string): number => {
  if (!content) return 0
  let n = wordCountCache.get(content)
  if (n === undefined) {
    n = content.trim().split(/\s+/).filter(word => word.length > 0).length
    wordCountCache.set(content, n)
  }
  return n
}

const getReadingTime = (content: string): number => {
  const wordCount = getPageWordCount(content)
  return Math.ceil(wordCount / 200)
}

const toggleFullscreen = () => {
  isFullscreen.value = !isFullscreen.value

  if (isFullscreen.value) {
    document.documentElement.requestFullscreen()
  } else {
    document.exitFullscreen()
  }
}

// Read Mode: the whole screen becomes the book - header, TOC sidebar and the nav-button row all
// disappear (see the template's `v-if="!readMode"` / `:class="readMode ? ..."` bindings), replaced
// by floating overlay arrows. Also requests real browser fullscreen as a bonus (reclaims the
// browser's own chrome too, mainly useful on desktop) - best-effort, since some mobile browsers
// don't support requestFullscreen() reliably, and Read Mode's own layout already maximizes the
// book regardless of whether that succeeds.
const readMode = ref(false)
const readModeStore = useReadModeStore()
// Phones have no zoom buttons outside Read Mode, so the book goes back to normal size on leaving it
watch(readMode, on => { if (!on && window.innerWidth < 640) resetZoom() })

// Going into (or out of) Read Mode changes the book's space twice - the reader's layout, then the
// browser going full screen a moment later - so the book is hidden for that moment and shown once
// at its final size (a short fade), rather than seen resizing (it looked like shaking/zooming)
const bookSettling = ref(false)
let settleToken = 0
async function settleBook(fullscreenChange: Promise<unknown>): Promise<void> {
  const token = ++settleToken
  bookSettling.value = true
  await Promise.race([fullscreenChange, new Promise(res => setTimeout(res, 600))])
  // the window's last resize after full screen
  await new Promise(res => setTimeout(res, 60))
  if (token !== settleToken) return
  await nextTick()
  updateDynamicAspect(true)
  await nextTick()
  fitPages()
  await new Promise(res => requestAnimationFrame(() => requestAnimationFrame(res)))
  if (token === settleToken) bookSettling.value = false
}
const fullscreenChanged = () => new Promise(res => document.addEventListener('fullscreenchange', res, { once: true }))

const enterReadMode = () => {
  readMode.value = true
  readModeStore.enter()
  const changed = fullscreenChanged()
  void settleBook(changed)
  document.documentElement.requestFullscreen?.().catch(() => {})
}

const exitReadMode = () => {
  readMode.value = false
  readModeStore.exit()
  void settleBook(document.fullscreenElement ? fullscreenChanged() : Promise.resolve())
  if (document.fullscreenElement) {
    document.exitFullscreen().catch(() => {})
  }
}

// A student can also leave real fullscreen directly (Esc, swipe-down on mobile, browser UI)
// without touching our own Exit button - Read Mode should still end when that happens rather than
// leaving the overlay controls stranded with the browser's own chrome back.
const onFullscreenChange = () => {
  if (!document.fullscreenElement && readMode.value) {
    readMode.value = false
  }
}

const onReadModeKeydown = (e: KeyboardEvent) => {
  if (!readMode.value) return
  if (zoomKey(e)) return
  if (e.key === 'Escape') exitReadMode()
  else if (e.key === 'ArrowLeft') handlePrevious()
  else if (e.key === 'ArrowRight') handleNext()
}

// Header hide-on-scroll: mirrors MainLayout.vue's own app-shell header, but there's no single
// page-level scroll here to listen to - each open page (`.enote-flip-page`) scrolls internally
// when its content runs long (see the "overflow-y: auto" rule in this file's <style>), and native
// `scroll` events don't bubble, so this listens in the capture phase on `document` (same trick
// already used for `hideBrokenImages` below) rather than needing a handler wired to every page.
// (any page that scrolls at all tucks the bars away once it is scrolled down a little)
const HEADER_SHOW_THRESHOLD_PX = 10
const headerHidden = ref(false)
let lastPageScrollTop = 0
let lastPageScrollTarget: EventTarget | null = null

let chromeSettlingUntil = 0
const handlePageScroll = (e: Event) => {
  const target = e.target as HTMLElement
  if (!target.classList?.contains('enote-flip-page')) return
  // the book being resized as the bars go or come back moves pages' scroll positions by itself:
  // that is not the reader scrolling
  if (Date.now() < chromeSettlingUntil) {
    lastPageScrollTarget = target
    lastPageScrollTop = target.scrollTop
    return
  }

  const currentTop = target.scrollTop
  // Just started scrolling a *different* page (e.g. right after a flip) - its scrollTop resets
  // to near 0 regardless of where the reader left off on the last one, which would otherwise
  // read as a big upward jump and force the header back open on every single page turn.
  // (so a different page is measured from its own top, and its first scroll already counts)
  if (target !== lastPageScrollTarget) {
    lastPageScrollTarget = target
    lastPageScrollTop = 0
  }

  if (currentTop < HEADER_SHOW_THRESHOLD_PX) {
    headerHidden.value = false
  } else if (currentTop > lastPageScrollTop) {
    headerHidden.value = true
  } else if (currentTop < lastPageScrollTop) {
    headerHidden.value = false
  }
  lastPageScrollTop = currentTop
}

// A page that stops scrolling once the bars are gone (the taller page holds it all) can't be
// scrolled back up - so scrolling up with the mouse anywhere over the book brings the bars back
const onBookWheel = (e: WheelEvent) => {
  if (e.deltaY < 0 && headerHidden.value && Date.now() >= chromeSettlingUntil) {
    const page = (e.target as HTMLElement).closest?.('.enote-flip-page') as HTMLElement | null
    if (!page || page.scrollTop <= HEADER_SHOW_THRESHOLD_PX) headerHidden.value = false
  }
}

// The bars going (or coming back) hand their room to the book (or take it back): the app's top bar
// too (MainLayout), then the book is fitted to the new height once the bars have moved
watch(headerHidden, hidden => {
  readerChromeHidden.value = hidden
  chromeSettlingUntil = Date.now() + 900
  // the bars go at once (no slide), and the book takes the new height before the next paint, so
  // it is never drawn at its old size with an empty band below it
  void nextTick(() => updateDynamicAspect(true))
}, { flush: 'sync' })

const editTopic = () => {
  router.push(`/teacher/enotes/builder/${topicId.value}`)
}

const goBack = () => {
  if (isStudentMode.value) {
    router.push('/student/enotes')
    return
  }
  if (isPreviewMode.value && route.params.classId) {
    router.push(`/teacher/preview/enotes/${route.params.classId}`)
    return
  }
  if (isPreviewMode.value) {
    router.push(previewRole.value === 'admin' ? '/admin/notes' : `/${previewRole.value}/enotes`)
    return
  }
  router.push('/teacher/enotes')
}

// Navigating away for the assignment quick-link on topic completion - exits Read Mode first (if
// active) the same way the dedicated Exit button does, so MainLayout's chrome/fullscreen state is
// left clean rather than following the student into the assignment screen.
const attemptLinkedAssignment = () => {
  if (!topic.value?.linked_assignment) return
  if (readMode.value) exitReadMode()
  router.push(`/student/assignments/${topic.value.linked_assignment.id}/answer?origin=enote&topicId=${topic.value.id}`)
}

// Quick-create an assignment linked to this topic straight from the preview screen, instead of
// making the teacher go to Assignments, create one from scratch, and remember to link it back
// here themselves. Everything the full builder would otherwise ask for up front (title, subject,
// class, the topic link) is derived from this topic - due date is the only genuinely new
// decision. Total marks isn't asked for here at all: AssignmentBuilder derives it automatically
// from whatever marks the teacher gives each question as they add them (see its calculatedMarks
// watcher), so it starts at 0 and fills itself in once real questions exist - asking for a number
// before any question has been written would just be a guess to reconcile later anyway. Reuses
// Teacher\AssignmentController::create() exactly as the full builder does, so what comes back is
// a completely ordinary draft assignment the teacher lands straight into editing (to add
// questions, curriculum alignment, etc.) before publishing.
const showQuickAssessment = ref(false)
const quickAssessmentForm = ref<{ due_date: string }>({ due_date: '' })
const creatingQuickAssessment = ref(false)
const quickAssessmentError = ref('')

const createQuickAssessment = async () => {
  if (!topic.value) return
  creatingQuickAssessment.value = true
  quickAssessmentError.value = ''
  try {
    const response = await axios.post(`${API_BASE}/teacher/assignments`, {
      title: `${topic.value.title} Assessment`,
      total_marks: 0,
      due_date: quickAssessmentForm.value.due_date,
      subject_id: topic.value.subject_id,
      scope: topic.value.class_group_name ? 'all_streams' : 'stream',
      class_id: topic.value.class_id,
      class_group_name: topic.value.class_group_name,
      enote_topic_id: topic.value.id,
    })
    showQuickAssessment.value = false
    router.push(`/teacher/assignments/${response.data.data.id}/edit`)
  } catch (err: any) {
    quickAssessmentError.value = err.response?.data?.message || 'Failed to create assessment'
  } finally {
    creatingQuickAssessment.value = false
  }
}

// Content sometimes contains <img> tags with a missing/deleted source - hide those instead of
// showing the browser's broken-image icon. 'error' doesn't bubble, so this must be a
// capture-phase listener.
const hideBrokenImages = (e: Event) => {
  // a fast copy that failed goes back to the picture itself
  if (onPictureError(e)) return
  if (e.target instanceof HTMLImageElement) {
    e.target.style.display = 'none'
  }
}

watch(currentPage, (page) => {
  if (aiBox.value) closeAiBox()
  if (page) visitedPageIds.value.add(page.id)
  showTutorPanel.value = false
}, { immediate: true })
// In the two-page view the page on the right is open too, so it is ticked as well (the contents
// list ticked every other page: only the left page counted as visited)
watch([currentPage, bookOrientation], ([page, orientation]) => {
  if (!page || orientation !== 'landscape') return
  const right = pages.value[pages.value.findIndex(p => p.id === page.id) + 1]
  if (right) visitedPageIds.value.add(right.id)
}, { immediate: true })

// bookWrapRef only exists once currentPage is set (it's inside `v-if="currentPage"`), which
// happens asynchronously once loadTopic()'s request resolves - watching the ref itself (rather
// than trying to attach in onMounted, before it exists) catches it whenever that actually happens.
watch(bookWrapRef, (el) => {
  bookWrapResizeObserver?.disconnect()
  bookWrapResizeObserver = null
  if (!el) return
  updateDynamicAspect()
  // page-flip refits the book to its space by itself; the sheets are scaled to the new page size
  bookWrapResizeObserver = new ResizeObserver(() => { updateDynamicAspect(); scheduleFit(120) })
  bookWrapResizeObserver.observe(el)
})

// The book is (re)built, resized, or its pages change: fit them all again
watch(() => [pages.value, effectivePageWidth.value, effectivePageHeight.value, bookOrientation.value, orientationKnown.value, preferSinglePage.value, readMode.value], () => scheduleFit(250))
// the book's new size and its writing's new scale go on screen together (see fitPages)
watch(() => [effectivePageWidth.value, effectivePageHeight.value, bookOrientation.value], () => fitPages(), { flush: 'post' })
// a picture finishing loading makes its page taller
const onBookContentLoad = (e: Event) => { if ((e.target as HTMLElement)?.tagName === 'IMG') scheduleFit(300) }
watch(bookWrapRef, (el, old) => {
  old?.removeEventListener('load', onBookContentLoad, true)
  el?.addEventListener('load', onBookContentLoad, true)
  if (el) {
    scheduleFit(400)
    // practice questions and the like load after the page itself
    setTimeout(() => scheduleFit(0), 1800)
  }
})

const handleAspectMqChange = (e: MediaQueryListEvent) => { isMobileForAspect.value = e.matches }

// Pictures: the pages around the open one fetch theirs ahead, and GIF videos play only while seen
const pictureIO = typeof IntersectionObserver !== 'undefined' ? pictureVideoObserver() : null
let pictureTimer: ReturnType<typeof setTimeout> | null = null
watch([currentPage, pages, pictureFacts, bookWrapRef], () => {
  if (pictureTimer) clearTimeout(pictureTimer)
  // after the turn has drawn the new pages
  pictureTimer = setTimeout(() => {
    const wrap = bookWrapRef.value
    if (!wrap) return
    warmNearPictures(Array.from(wrap.querySelectorAll<HTMLElement>('.enote-flip-page')))
    if (pictureIO) watchPictureVideos(wrap, pictureIO)
  }, 400)
})

onMounted(() => {
  loadTopic()
  // All pages render into the book at once now (not just the current one), so this listens
  // document-wide rather than watching a single "current page" content element.
  document.addEventListener('error', hideBrokenImages, true)
  document.addEventListener('load', onPictureLoaded, true)
  document.addEventListener('fullscreenchange', onFullscreenChange)
  document.addEventListener('keydown', onReadModeKeydown)
  document.addEventListener('scroll', handlePageScroll, true)
  document.addEventListener('wheel', onBookWheel, { passive: true })
  mq?.addEventListener('change', handleAspectMqChange)
})

onBeforeUnmount(() => {
  stopSimulations?.()
  stopSimulations = null
  readerChromeHidden.value = false
  if (completionTimer) clearTimeout(completionTimer)
  document.removeEventListener('error', hideBrokenImages, true)
  document.removeEventListener('load', onPictureLoaded, true)
  if (pictureTimer) clearTimeout(pictureTimer)
  pictureIO?.disconnect()
  document.removeEventListener('fullscreenchange', onFullscreenChange)
  document.removeEventListener('keydown', onReadModeKeydown)
  document.removeEventListener('scroll', handlePageScroll, true)
  document.removeEventListener('wheel', onBookWheel)
  mq?.removeEventListener('change', handleAspectMqChange)
  bookWrapResizeObserver?.disconnect()
  if (fitTimer) clearTimeout(fitTimer)
  bookWrapRef.value?.removeEventListener('load', onBookContentLoad, true)
  // Safety net for navigating away without pressing Exit (back button, a TOC/search jump, ...) -
  // otherwise the app shell's chrome would stay hidden on whatever page the reader lands on next.
  readModeStore.exit()
  if (document.fullscreenElement) {
    document.exitFullscreen().catch(() => {})
  }
})
</script>

<style scoped>
/* Topic-completion celebration - a bouncy entrance, a hand-drawn checkmark, a small confetti
   burst, and a gentle pulse on the assessment CTA. Pure CSS (no animation library), kept to a
   handful of short keyframes rather than anything heavier, since this plays once per topic. */
.completion-card {
  animation: completion-pop 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes completion-pop {
  0% { opacity: 0; transform: scale(0.75) translateY(12px); }
  100% { opacity: 1; transform: scale(1) translateY(0); }
}

.completion-fade-1 {
  animation: completion-fade-up 0.4s ease-out 0.25s both;
}
.completion-fade-2 {
  animation: completion-fade-up 0.4s ease-out 0.4s both;
}
@keyframes completion-fade-up {
  0% { opacity: 0; transform: translateY(6px); }
  100% { opacity: 1; transform: translateY(0); }
}

.completion-check {
  stroke-dasharray: 24;
  stroke-dashoffset: 24;
  animation: completion-draw 0.5s ease-out 0.35s forwards;
}
@keyframes completion-draw {
  to { stroke-dashoffset: 0; }
}

.completion-ring {
  animation: completion-ring-pulse 1.4s ease-out 0.1s;
}
@keyframes completion-ring-pulse {
  0% { transform: scale(0.6); opacity: 0.9; }
  100% { transform: scale(1.8); opacity: 0; }
}

/* Ten little bursts of color flying outward from the checkmark, each its own angle/color/timing -
   :nth-child keeps this to one rule instead of ten near-duplicate ones. */
.confetti-piece {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 6px;
  height: 6px;
  border-radius: 1px;
  opacity: 0;
  animation: confetti-burst 0.9s ease-out 0.3s forwards;
}
.confetti-piece--1 { background: #fde047; transform: rotate(0deg); animation-delay: 0.30s; }
.confetti-piece--2 { background: #fca5a5; transform: rotate(36deg); animation-delay: 0.33s; }
.confetti-piece--3 { background: #93c5fd; transform: rotate(72deg); animation-delay: 0.30s; }
.confetti-piece--4 { background: #6ee7b7; transform: rotate(108deg); animation-delay: 0.36s; }
.confetti-piece--5 { background: #fdba74; transform: rotate(144deg); animation-delay: 0.32s; }
.confetti-piece--6 { background: #fde047; transform: rotate(180deg); animation-delay: 0.35s; }
.confetti-piece--7 { background: #fca5a5; transform: rotate(216deg); animation-delay: 0.31s; }
.confetti-piece--8 { background: #93c5fd; transform: rotate(252deg); animation-delay: 0.37s; }
.confetti-piece--9 { background: #6ee7b7; transform: rotate(288deg); animation-delay: 0.33s; }
.confetti-piece--10 { background: #fdba74; transform: rotate(324deg); animation-delay: 0.29s; }
@keyframes confetti-burst {
  0% { opacity: 1; translate: 0 0; }
  100% { opacity: 0; translate: 0 -38px; }
}

/* The linked-assessment button gets a slow, subtle glow so it reads as "the next step" without
   being distracting - and its arrow nudges forward on a loop to invite a click. */
.assessment-cta {
  animation: assessment-glow 2.2s ease-in-out infinite;
}
@keyframes assessment-glow {
  0%, 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.45); }
  50% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
}
.assessment-cta-arrow {
  animation: assessment-arrow-nudge 1.4s ease-in-out infinite;
}
@keyframes assessment-arrow-nudge {
  0%, 100% { transform: translateX(0); }
  50% { transform: translateX(3px); }
}

@media (prefers-reduced-motion: reduce) {
  .completion-card, .completion-fade-1, .completion-fade-2, .completion-check,
  .completion-ring, .confetti-piece, .assessment-cta, .assessment-cta-arrow {
    animation: none !important;
  }
  .completion-check { stroke-dashoffset: 0; }
}

/* StPageFlip forces each page to its own fixed pixel box (like a real page) via inline styles -
   this fills that box and scrolls internally for a page whose content runs long, rather than
   trying to grow the page itself. */
.enote-flip-page {
  width: 100%;
  height: 100%;
  overflow-y: auto;
  overflow-x: hidden;
  /* every page keeps the room of a (thin) scrollbar, long page or not, so all pages are fitted alike */
  scrollbar-width: thin;
  scrollbar-gutter: stable;
  box-sizing: border-box;
  /* a page's layout is its own: fitting one page (its zoom, then measuring it) re-lays out just that
     page, not the whole book and the app around it */
  contain: layout paint;
}

/* The page's sheet, scaled to the page (fitPages sets the zoom and the gap above it) */
.enote-flip-page .enote-sheet {
  zoom: var(--enote-zoom, 1);
  margin: var(--enote-vgap, 0px) auto 0;
}

/* AI Tutor walkthrough: a soft highlighter glow plus a dashed underline that "draws" itself
   left-to-right as the paragraph is narrated, like a pen following along. */
.prose :deep(.ai-tutor-block) {
  position: relative;
  border-radius: 8px;
  transition: background-color 0.3s ease, box-shadow 0.3s ease;
}

.prose :deep(.ai-tutor-active) {
  background-color: rgba(250, 204, 21, 0.16);
  box-shadow: 0 0 0 4px rgba(250, 204, 21, 0.16);
}

.dark .prose :deep(.ai-tutor-active) {
  background-color: rgba(250, 204, 21, 0.09);
  box-shadow: 0 0 0 4px rgba(250, 204, 21, 0.09);
}

/* Student highlight marks are added imperatively (see textHighlight.ts) directly onto the
   v-html-rendered content, so they need :deep() the same way the rest of .prose's typography
   does - Vue's scoped-style attribute never reaches elements created outside the template. */
.prose :deep(mark.student-highlight) {
  padding: 0 1px;
  border-radius: 2px;
  cursor: pointer;
  background-image: none;
}
.prose :deep(mark.student-highlight-yellow) { background-color: rgba(250, 204, 21, 0.45); }
.prose :deep(mark.student-highlight-green) { background-color: rgba(52, 211, 153, 0.4); }
.prose :deep(mark.student-highlight-blue) { background-color: rgba(56, 189, 248, 0.4); }
.prose :deep(mark.student-highlight-pink) { background-color: rgba(244, 114, 182, 0.4); }

.prose :deep(.ai-tutor-active)::after {
  content: '';
  position: absolute;
  left: 0;
  bottom: -5px;
  width: 0%;
  height: 3px;
  background-image: linear-gradient(to right, #f59e0b 60%, transparent 40%);
  background-size: 12px 3px;
  background-repeat: repeat-x;
  animation: aiTutorDraw 3.5s ease-out forwards;
}

@keyframes aiTutorDraw {
  from { width: 0%; }
  to { width: 100%; }
}
</style>
