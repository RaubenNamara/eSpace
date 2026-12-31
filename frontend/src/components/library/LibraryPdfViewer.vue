<template>
  <div
    ref="viewerRef"
    class="fixed inset-0 bg-black/70 backdrop-blur-sm flex items-center justify-center z-50"
    :class="readMode ? 'p-0' : 'p-0 lg:p-3'"
  >
    <!-- no card behind the book: the book and its two bars float over the dimmed page -->
    <div
      class="w-full h-full overflow-hidden flex flex-col"
      :class="readMode ? '' : 'lg:h-[98vh] lg:max-w-[min(97vw,1760px)]'"
    >
      <!-- Header - hidden entirely in Read Mode, replaced by floating overlay controls. -->
      <div v-if="!readMode" class="relative z-20 flex-shrink-0 mx-2 sm:mx-3 mt-2 sm:mt-1 bg-[#f8f0dc]/95 dark:bg-gray-800/95 backdrop-blur ring-1 ring-[#ecdfbd] dark:ring-gray-700 shadow-xl shadow-black/20 rounded-2xl px-3 sm:px-4 py-1.5">
        <!-- One slim row: title, subject, progress and the buttons - the book gets the height -->
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0 flex-1 flex items-center gap-x-3 gap-y-0.5 flex-wrap">
            <h2 class="min-w-0 max-w-full sm:max-w-[45%] text-sm sm:text-base font-bold text-[#061a55] dark:text-white leading-tight truncate">{{ book.title }}</h2>
            <span v-if="book.subject_name" class="flex-shrink-0 px-2 py-0.5 rounded-full bg-[#ecdfbd] dark:bg-gray-700 text-[11px] font-medium text-[#6b5a35] dark:text-gray-300">{{ book.subject_name }}</span>
            <span v-if="teacherName" class="hidden xl:inline text-xs text-[#6b5a35] dark:text-gray-300 truncate">By {{ teacherName }}</span>
            <!-- Reading progress - same "status readout sharing the title's own bar" pattern as
                 the AI Tutor widget in the eNotes reader, so it's visible without looking down at
                 the footer controls. -->
            <div v-if="bookImages.length > 0" class="hidden sm:flex items-center gap-2 w-44 flex-shrink-0">
              <div class="relative flex-1 h-1.5 rounded-full bg-[#ecdfbd] dark:bg-gray-700 overflow-hidden">
                <!-- where the reader is -->
                <div class="absolute inset-y-0 left-0 bg-[#061a55] dark:bg-white rounded-full transition-all" :style="{ width: `${(currentPage / totalPages) * 100}%` }"></div>
              </div>
              <span class="text-[11px] text-[#6b5a35] dark:text-gray-300 flex-shrink-0">{{ currentPage }}/{{ totalPages }}</span>
            </div>
            <!-- The book opens after page 1 with every other page as a loading placeholder; pages are
                 drawn as the reader gets near them - this shows while some are being drawn. -->
            <div v-if="bookImagesLoadingMore" class="hidden md:flex items-center gap-1.5 text-[11px] text-[#6b5a35] dark:text-gray-300">
              <svg class="w-3 h-3 animate-spin flex-shrink-0" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
              </svg>
              <span>Loading the next pages…</span>
            </div>
          </div>
          <div class="flex items-center gap-2 flex-shrink-0">
            <!-- Read Mode - whole screen given over to the book, floating overlay controls
                 replace every other piece of chrome. Student-only, same as the eNotes reader. -->
            <button
              v-if="bookImages.length > 0 && canReadMode"
              @click="enterReadMode"
              class="flex items-center gap-1.5 px-3 py-1.5 bg-[#061a55] text-white font-medium text-sm rounded-lg hover:bg-[#0b2a7a] transition-colors shadow-sm"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
              </svg>
              <span class="hidden sm:inline">Read</span>
            </button>

            <!-- Zoom controls - scale the whole book area via CSS transform (see the wrapping
                 div around BookFlipbook below), so the reader can pan around an enlarged page
                 when the base size isn't big enough. -->
            <!-- Zoom and fullscreen are left off phones so the title and the close button fit
                 (Read Mode gives the whole screen there) -->
            <div v-if="bookImages.length > 0" class="hidden sm:flex items-center bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 rounded-lg">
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
            <!-- Only matters at lg+ - below that the book already always shows one page at a
                 time (no room for two), so this toggle would have nothing to do. -->
            <button
              v-if="bookImages.length > 0"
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
              v-if="bookImages.length > 0"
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
            <button
              v-if="bookImages.length > 0"
              @click="toggleFullscreen"
              class="hidden sm:flex p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
              title="Fullscreen"
            >
              <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4"></path>
              </svg>
            </button>
            <!-- Reading focus overlay picker - a colored tint over the page. -->
            <div v-if="bookImages.length > 0" class="relative">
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
                  :class="readingTint === tint.value ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 font-medium' : 'text-gray-700 dark:text-gray-200'"
                >
                  <span class="w-4 h-4 rounded-full border border-gray-300 dark:border-gray-600 flex-shrink-0" :class="tint.swatchClass"></span>
                  <span>{{ tint.label }}</span>
                </button>
              </div>
            </div>
            <!-- Student's own private per-page summary. -->
            <button
              v-if="bookImages.length > 0 && notesEnabled"
              @click="toggleFirstNote"
              class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
              :class="{ 'ring-2 ring-[#061a55]/40': anyNoteOpen }"
              title="My notes for this page"
            >
              <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
              </svg>
            </button>
            <button
              v-if="bookImages.length > 0"
              @click="showToc = !showToc"
              class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
              title="Contents"
            >
              <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
              </svg>
            </button>
            <button aria-label="Close"
              @click="$emit('close')"
              class="p-1.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-[#ecdfbd] dark:ring-gray-600 hover:bg-[#fff8e8] dark:hover:bg-gray-600 transition-colors"
            >
              <svg class="w-5 h-5 text-[#061a55] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
        </div>
      </div>

      <!-- Book + table of contents -->
      <div class="flex-1 flex overflow-hidden relative">
        <!-- Mobile/tablet backdrop for the contents drawer - absolute (not fixed) since this
             viewer is a centered modal below the lg breakpoint, not a full-viewport page; fixed
             positioning would pin the drawer/backdrop to the browser window instead of the card. -->
        <div v-if="showToc" @click="showToc = false" class="absolute inset-0 bg-black/30 z-30"></div>

        <!-- The book's frame: it stays put while the book scrolls inside it (Read Mode, or zoomed
             in), so the reading tint laid over the frame covers every part of the page the reader
             scrolls to - inside the scrolling area it scrolled away with the top of the page. -->
        <div ref="noteFrameRef" class="relative flex-1 min-w-0 flex">
        <div
          ref="bookScrollRef"
          class="relative flex-1 min-w-0 p-0"
          :class="[
            zoomLevel > MIN_ZOOM ? 'overflow-auto' : 'overflow-hidden flex justify-center items-center',
            // Read Mode fallback: the book is sized to fit the screen exactly, but a scrollbar
            // (rather than a hard clip) means any edge case that still renders a touch taller than
            // available height is just a short scroll away instead of unreachable content. Not
            // wired into the zoom branch above since that already gets overflow-auto for its own
            // reason (panning an enlarged page) - items-start (not the normal items-center) so the
            // book's own top edge is always the scrolled-to-top resting position, not partially
            // hidden above it.
            readMode && zoomLevel <= MIN_ZOOM ? '!overflow-y-auto !items-start' : '',
          ]"
          @contextmenu.prevent
        >
          <!-- a thick ring that keeps turning until the book is ready -->
          <div v-if="loading" class="py-20 flex flex-col items-center gap-4">
            <div class="w-14 h-14 rounded-full border-[6px] border-white/20 border-t-white animate-spin" role="status" aria-label="Loading"></div>
            <p class="text-white/80 text-sm">Loading book…</p>
          </div>
          <div v-else-if="error" class="text-red-400 py-20 text-sm">{{ error }}</div>
          <div v-else-if="preparing" class="py-20 flex flex-col items-center gap-4">
            <div class="w-14 h-14 rounded-full border-[6px] border-white/20 border-t-white animate-spin" role="status" aria-label="Loading"></div>
            <p class="text-sm text-white/80">Opening your book…</p>
          </div>
          <div
            v-else
            ref="bookAreaRef"
            class="w-full h-full flex justify-center items-center px-3 py-3 sm:px-4 sm:py-4"
            :style="{ transform: `scale(${zoomLevel})`, transformOrigin: 'top left' }"
          >
            <BookFlipbook
              ref="flipbookRef"
              :images="bookImages"
              :page-width="shownPageWidth"
              :page-height="bookPageHeight"
              :start-page="currentPage - 1"
              :muted="isMuted"
              :prefer-single-page="preferSinglePage"
              :zoom="zoomLevel"
              :style="bookFitStyle"
              class="max-w-full max-h-full transition-shadow duration-300 hover:drop-shadow-2xl"
              @flip="onFlip"
              @orientation="bookOrientation = $event"
            >
              <!-- The page's own words, invisible over its picture, so a word can be selected and
                   explained. Copying follows the book's download setting. -->
              <template v-if="tusomeAiEnabled" #over-page="{ index, width, height }">
                <PdfTextLayer
                  :doc="pdfDoc"
                  :page="index + 1"
                  :width="width"
                  :height="height"
                  :trim="pageTrim"
                  @copy="guardCopy"
                />
              </template>
            </BookFlipbook>
          </div>

        </div>

          <!-- Each page on show has its own note, folded away as a tab at the foot of that page:
               "My note" where the student has written one, "Add my note" where not. In the two-page
               view the left page's tab sits in its bottom-left corner and the right page's in its
               bottom-right corner (measured from the book itself, bookCorners); clicking a tab
               unfolds that page's note (UnfoldingNote).
               Laid over the frame, not inside the scrolling area, so a zoomed-in or Read Mode page
               scrolls under the notes instead of carrying them away. -->
          <template v-if="notesEnabled && !preparing && bookImages.length">
            <UnfoldingNote
              v-for="slot in noteSlots"
              :key="`${slot.side}-${slot.page}`"
              floating
              show-add
              :style="slot.style"
              :model-value="pageNotes[slot.page] ?? ''"
              @update:model-value="pageNotes[slot.page] = $event"
              :open="!!openNotes[slot.page]"
              @update:open="openNotes[slot.page] = $event"
              :color="noteColorOf(slot.page)"
              :status="noteStatus[slot.page] ?? 'idle'"
              :heading="`My Note · p. ${slot.page}`"
              @update:color="setNoteColor(slot.page, $event)"
              @input="onNoteInput(slot.page)"
            />
          </template>

          <!-- Reading focus overlay - a plain colored tint over the whole visible book, at any scroll -->
          <div
            v-if="readingTint !== 'none'"
            class="absolute inset-0 pointer-events-none z-10 mix-blend-multiply"
            :class="READING_TINTS.find(t => t.value === readingTint)?.class"
          ></div>
        </div>

        <!-- Right-side contents panel - the PDF's own bookmarks/outline when it has one, else a
             plain page list, so a reader can jump straight to a topic instead of flipping through.
             Hidden entirely in Read Mode, same as the eNotes reader's TOC sidebar. -->
        <div
          v-if="bookImages.length > 0 && !readMode"
          class="absolute top-2 bottom-2 right-2 sm:right-3 z-40 w-64 max-w-[80vw] bg-white/95 dark:bg-gray-800/95 backdrop-blur rounded-2xl shadow-2xl ring-1 ring-black/5 dark:ring-white/10 overflow-hidden flex flex-col transform transition-all duration-300"
          :class="showToc ? 'translate-x-0 opacity-100' : 'translate-x-[110%] opacity-0 pointer-events-none'"
        >
          <div class="p-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between flex-shrink-0">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Contents</h3>
            <button @click="showToc = false" class="p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors" aria-label="Close contents">
              <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
              </svg>
            </button>
          </div>
          <div class="flex-1 overflow-y-auto p-2 space-y-0.5">
            <button
              v-for="(entry, i) in tocEntries"
              :key="i"
              @click="jumpToPage(entry.page)"
              :disabled="!entry.page"
              :style="{ paddingLeft: `${8 + entry.depth * 14}px` }"
              :title="entry.page ? `${entry.title} - page ${entry.page}` : entry.title"
              class="group w-full flex items-baseline gap-2 text-left py-1.5 pr-2 rounded-lg text-xs transition-colors disabled:opacity-50 disabled:cursor-default"
              :class="entry.page === currentPage
                ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 font-medium'
                : 'text-gray-600 dark:text-gray-300 enabled:hover:bg-blue-50 enabled:hover:text-blue-700 enabled:hover:underline dark:enabled:hover:bg-blue-900/30 dark:enabled:hover:text-blue-300'"
            >
              <span class="flex-1 min-w-0 truncate">{{ entry.title }}</span>
              <span v-if="entry.page" class="flex-shrink-0 text-[10px] tabular-nums text-gray-400 group-enabled:group-hover:text-blue-500">{{ entry.page }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Controls - replaced by floating overlay arrows in Read Mode. -->
      <div v-if="!readMode" class="self-center flex items-center justify-center gap-3 sm:gap-5 mb-2 sm:mb-1 px-2 py-1 rounded-full bg-white/95 dark:bg-gray-800/95 backdrop-blur shadow-xl shadow-black/20 ring-1 ring-black/5 dark:ring-white/10 flex-shrink-0">
        <button type="button" class="nav-btn" :disabled="currentPage <= 1" @click="goPrev">‹ Prev</button>
        <span class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 min-w-[100px] text-center">Page {{ currentPage }} of {{ totalPages || '…' }}</span>
        <button type="button" class="nav-btn" :disabled="currentPage >= totalPages" @click="goNext">Next ›</button>
      </div>
    </div>

    <!-- Read Mode overlay controls - back/next/exit float over the book itself. -->
    <template v-if="readMode">
      <ReadModeZoom :zoom="zoomLevel" @in="zoomIn" @out="zoomOut" @reset="resetZoom" />
      <button
        @click="goPrev"
        :disabled="currentPage <= 1"
        v-if="!compactControls"
        class="fixed left-4 top-1/2 -translate-y-1/2 z-50 p-4 rounded-full bg-gray-900/40 hover:bg-gray-900/60 text-white backdrop-blur-sm shadow-lg transition-colors disabled:opacity-0 disabled:pointer-events-none"
        title="Previous page"
      >
        <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
        </svg>
      </button>
      <button
        @click="goNext"
        :disabled="currentPage >= totalPages"
        v-if="!compactControls"
        class="fixed right-4 top-1/2 -translate-y-1/2 z-50 p-4 rounded-full bg-gray-900/40 hover:bg-gray-900/60 text-white backdrop-blur-sm shadow-lg transition-colors disabled:opacity-0 disabled:pointer-events-none"
        title="Next page"
      >
        <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
        </svg>
      </button>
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
      <!-- phone (upright or sideways): previous / page / next in one small pill at the bottom, clear of the text -->
      <div v-if="compactControls" class="fixed bottom-[max(0.75rem,env(safe-area-inset-bottom))] left-1/2 -translate-x-1/2 z-50 flex items-center gap-1 p-1 rounded-full bg-gray-900/55 text-white backdrop-blur-sm shadow-lg">
        <button type="button" class="w-9 h-9 rounded-full flex items-center justify-center hover:bg-white/15 disabled:opacity-30" :disabled="currentPage <= 1" title="Previous page" aria-label="Previous page" @click="goPrev">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
        </button>
        <span class="min-w-[3.5rem] text-center text-xs font-semibold tabular-nums">{{ currentPage }} / {{ totalPages || '…' }}</span>
        <button type="button" class="w-9 h-9 rounded-full flex items-center justify-center hover:bg-white/15 disabled:opacity-30" :disabled="currentPage >= totalPages" title="Next page" aria-label="Next page" @click="goNext">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
        </button>
      </div>
    </template>

    <!-- Words selected on a page: Tusome AI offers to explain them. In here, not on the page's
         body, so both still show when the book is full screen. -->
    <template v-if="tusomeAiEnabled">
      <SelectionAiPopup
        v-if="selected"
        :rect="selected.rect"
        :text="wordsOf(selected.text)"
        :assistant="assistantName"
        @explain="explainSelection"
        @close="clearSelection"
      />
      <AiTutorDrawer ref="tutor" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { extractPrintedToc } from '@/utils/pdfPrintedToc'
import { measurePageTrim, type PageTrim } from '@/utils/pdfMargins'
import UnfoldingNote from '@/components/common/UnfoldingNote.vue'
import { useSummaryColor, isSummaryColor, type SummaryColor } from '@/composables/useSummaryColor'
import { ref, shallowRef, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { usePdfRenderer } from '@/composables/usePdfRenderer'
import { useLibraryReadingTracker } from '@/composables/useLibraryReadingTracker'
import type { LibraryBook } from '@/types/library'
import { resolveAssetUrl } from '@/utils/url'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { useAuthStore } from '@/stores/auth'
import { useReadModeStore } from '@/stores/readMode'
import { MAX_ZOOM, MIN_ZOOM, useBookZoom } from '@/composables/useBookZoom'
import ReadModeZoom from '@/components/common/ReadModeZoom.vue'
import axios from 'axios'
import BookFlipbook from '@/components/common/BookFlipbook.vue'
import PdfTextLayer from '@/components/library/PdfTextLayer.vue'
import SelectionAiPopup from '@/components/tusomeAi/SelectionAiPopup.vue'
import AiTutorDrawer from '@/components/tusomeAi/AiTutorDrawer.vue'
import { tusomeAiEnabled, tusomeAiName } from '@/utils/tusomeAi'
import { textAround, useReadingSelection } from '@/composables/useReadingSelection'

// withNotes: the student's private per-page notes. notesBase: where they're stored - the eLibrary's
// by default; the Item Bank reader passes its own (/student/itembank/{id}).
// startInReadMode: opened with "Start reading" on the shelf - goes into Read Mode once the book is up
// studentView: a teacher reading a colleague's book the way students do (Read Mode, no notes)
const props = withDefaults(defineProps<{ book: LibraryBook; withNotes?: boolean; notesBase?: string; startInReadMode?: boolean; studentView?: boolean }>(), { withNotes: true })
defineEmits(['close'])

const API_BASE = '/api'
const authStore = useAuthStore()
const isStudentRole = computed(() => authStore.userRole === 'student')
const canReadMode = computed(() => isStudentRole.value || props.studentView)
const notesEnabled = computed(() => isStudentRole.value && props.withNotes)
const notesBase = computed(() => `${API_BASE}${props.notesBase ?? `/student/library/books/${props.book.id}`}`)

// Shared with the eNotes reader too - muting the page-turn sound in one place should mean it
// stays muted everywhere, since it's a preference about the sound itself, not this one book.
const isMuted = usePersistedRef('espace:flipbook-muted', false)
// Shared with the eNotes reader and read directly by BookFlipbook.vue itself (same key) - this
// button just gives the reader a visible way to flip it, on top of whatever screen size already
// forces.
const preferSinglePage = usePersistedRef('espace:flipbook-single-page-preferred', false)

const pdfUrl = computed(() => resolveAssetUrl(props.book.file_path))

const {
  loading, error, pdfDoc, currentPage, totalPages, scale,
  loadPdf, renderPage
} = usePdfRenderer(pdfUrl, {
  // No live single-page canvas in this viewer any more - every page is pre-rendered once into a
  // flipbook image (see prepareBook below), so the composable never needs a persistent canvas.
  getCanvasEl: () => null,
  getWrapperEl: () => null
})

// A student's own eLibrary book (not a publication or an Item Bank paper): how far, and how long
useLibraryReadingTracker({
  bookId: () => Number(props.book.id),
  enabled: () => isStudentRole.value && props.withNotes && !props.notesBase,
  page: currentPage,
  totalPages
})

// Tusome AI: explain the words selected on a page (PdfTextLayer makes them selectable). Only the
// selection, the words around it and which book and page it is are sent.
const pageTrim = shallowRef<PageTrim | null>(null)
const tutor = ref<InstanceType<typeof AiTutorDrawer> | null>(null)
const assistantName = computed(() => tusomeAiName(authStore.userRole))
const { selected, clear: clearSelection } = useReadingSelection({
  pageOf: node => {
    const el = (node instanceof Element ? node : node.parentElement)?.closest<HTMLElement>('.pdf-text')
    return el && viewerRef.value?.contains(el) ? { page: Number(el.dataset.page), el } : null
  },
  enabled: () => tusomeAiEnabled,
})
// Printed lines: a word split by a hyphen at the end of a line is one word again
const wordsOf = (text: string) => text.replace(/(\p{L})-\s*\n\s*(\p{Ll})/gu, '$1$2').replace(/\s+/g, ' ').trim()

async function explainSelection(mode: 'explain' | 'simpler' | 'example') {
  if (!selected.value) return
  const { page, text } = selected.value
  const words = wordsOf(text).slice(0, 3000)
  clearSelection()
  let around = words
  try {
    const content = await (await pdfDoc.value.getPage(page)).getTextContent()
    around = textAround(wordsOf(content.items.map((i: any) => (i.str ?? '') + (i.hasEOL ? '\n' : '')).join('')), words)
  } catch { /* the selection on its own still explains well */ }
  tutor.value?.explain({
    mode,
    selection: words,
    context: around,
    meta: {
      kind: 'library',
      title: props.book.title,
      subject: props.book.subject_name ?? null,
      class_level: props.book.class_group_name ?? props.book.class_name ?? null,
      page,
    },
  })
}

// A book whose teacher switched downloading off isn't copied out page by page either
const guardCopy = (e: ClipboardEvent) => { if (!props.book.allow_download) e.preventDefault() }
watch(currentPage, () => { if (selected.value) clearSelection() })

const teacherName = computed(() => {
  if (!props.book.teacher_first_name) return ''
  return `${props.book.teacher_first_name} ${props.book.teacher_last_name || ''}`.trim()
})

// A real drag-to-curl flipbook (like heyzine.com/flip-book) needs every page as a picture up
// front - this is how Heyzine's own PDF conversion works too - rendered once at a fixed, readable
// resolution rather than per-zoom-level like the old single-page view, since re-rendering dozens
// of pages on every zoom click would be far too slow.
const BOOK_RENDER_SCALE = 2.2
const MAX_RENDER_SCALE = 3

// How finely to render the pages: at least BOOK_RENDER_SCALE, more when a page will be shown at
// more real pixels than that gives - a small-page PDF (A5, a handout) on a sharp phone screen -
// capped so a long book doesn't run a phone out of memory
async function renderScaleFor(): Promise<number> {
  try {
    const firstPage = await pdfDoc.value.getPage(1)
    const pageWidth = firstPage.getViewport({ scale: 1 }).width
    const ratio = Math.min(3, Math.max(1, window.devicePixelRatio || 1))
    // One page takes about the width of a phone screen, or about half of a wide one
    const shownWidth = window.innerWidth < 1024 ? window.innerWidth : window.innerWidth / 2
    const needed = (Math.min(shownWidth, 900) * ratio) / pageWidth
    return Math.min(MAX_RENDER_SCALE, Math.max(BOOK_RENDER_SCALE, needed))
  } catch {
    return BOOK_RENDER_SCALE
  }
}
const preparing = ref(false)
const prepared = ref(0)
const bookImages = ref<string[]>([])
const bookPageWidth = ref(0)
const bookPageHeight = ref(0)
const flipbookRef = ref<InstanceType<typeof BookFlipbook> | null>(null)

// Zoom: a plain CSS transform on the wrapper around BookFlipbook (see the template) - StPageFlip
// itself has no notion of zoom, so this scales the whole rendered book visually and lets the
// wrapper's own scroll (enabled once zoomed past 1x) pan around the enlarged result.
const bookScrollRef = ref<HTMLElement | null>(null)
const { zoomLevel, zoomIn, zoomOut, resetZoom, zoomKey } = useBookZoom(bookScrollRef, () => currentPage.value)

// Zoomed in, the pages on show are drawn again from the PDF at the zoomed size, so the text is as
// sharp as at normal size instead of the normal picture stretched up. Only the pages around the
// reader get a sharp copy (a whole book of them would not fit in a phone's memory); turning on or
// zooming back out puts the normal pictures back.
// sharpPages: page index -> { the normal picture, the sharp one, the zoom it was drawn for }
const sharpPages = new Map<number, { normal: string; sharp: string; zoom: number }>()
let sharpenRun = 0
let sharpenTimer: ReturnType<typeof setTimeout> | null = null

function restoreNormal(index: number) {
  const entry = sharpPages.get(index)
  if (!entry) return
  sharpPages.delete(index)
  if (bookImages.value[index] === entry.sharp) {
    bookImages.value[index] = entry.normal
    flipbookRef.value?.setPageImage(index, entry.normal)
  }
}

async function sharpenVisiblePages() {
  const run = ++sharpenRun
  const zoom = zoomLevel.value
  const here = currentPage.value - 1
  // the page in view, and both pages that could be beside it in a two-page spread
  const wanted = [here, here + 1, here - 1].filter(i => i >= 0 && i < bookImages.value.length)
  for (const index of [...sharpPages.keys()]) {
    if (zoom <= MIN_ZOOM || !wanted.includes(index)) restoreNormal(index)
  }
  if (zoom <= MIN_ZOOM || !renderSharpPage) return
  for (const index of wanted) {
    if (run !== sharpenRun || bookClosed) return
    const normal = bookImages.value[index]
    const had = sharpPages.get(index)
    if (!normal || normal === PENDING_PAGE || (had && had.zoom >= zoom)) continue
    try {
      const sharp = await renderSharpPage(index, zoom)
      // the reader may have turned on, zoomed again, or the page been redrawn meanwhile
      if (!sharp || run !== sharpenRun || bookClosed || bookImages.value[index] !== normal) continue
      sharpPages.set(index, { normal: had ? had.normal : normal, sharp, zoom })
      bookImages.value[index] = sharp
      flipbookRef.value?.setPageImage(index, sharp)
    } catch (err) {
      console.error(`Library PDF: could not sharpen page ${index + 1}`, err)
    }
  }
}

// After the zoom or the page settles (each zoom click doesn't start its own redraw)
function scheduleSharpen() {
  if (sharpenTimer) clearTimeout(sharpenTimer)
  sharpenTimer = setTimeout(() => { sharpenTimer = null; void sharpenVisiblePages() }, 300)
}
watch(zoomLevel, scheduleSharpen)
watch(currentPage, () => { if (zoomLevel.value > MIN_ZOOM || sharpPages.size) scheduleSharpen() })

// Reading focus overlay - shared preference key with the eNotes reader (espace:reading-tint), so
// picking a tint in one reader carries over to the other.
const showTintPanel = ref(false)
const readingTint = usePersistedRef('espace:reading-tint', 'none')
// The green tint was taken away - anyone who had it reads without a tint
if (readingTint.value === 'green') readingTint.value = 'none'
const READING_TINTS = [
  { value: 'none', label: 'None', class: '', swatchClass: 'bg-white dark:bg-gray-800' },
  { value: 'sepia', label: 'Sepia', class: 'bg-amber-700/10', swatchClass: 'bg-amber-200' },
  { value: 'blue', label: 'Cool Blue', class: 'bg-blue-500/10', swatchClass: 'bg-blue-200' },
  { value: 'rose', label: 'Warm Rose', class: 'bg-rose-500/10', swatchClass: 'bg-rose-200' },
]

// Student's own private per-page summary ("what I understood from this page") - lazy-loaded per
// page visit (unlike eNotes, a library book can run to hundreds of pages, so bulk-loading every
// page's note upfront isn't worth it), never visible to the teacher/HOD.
// Each visible page's note: which are unfolded, their save status, their own save timers
const openNotes = ref<Record<number, boolean>>({})
const anyNoteOpen = computed(() => Object.values(openNotes.value).some(Boolean))
// Each page's note has its own colour (saved with it); pages without one use the colour the
// student picked last (shared with the eNotes reader's My Summary)
const { summaryColor } = useSummaryColor()
const pageNotes = ref<Record<number, string>>({})
const pageNoteColors = ref<Record<number, SummaryColor | null>>({})
const noteColorOf = (page: number): SummaryColor => pageNoteColors.value[page] ?? summaryColor.value
const noteStatus = ref<Record<number, 'idle' | 'saving' | 'saved'>>({})
const loadedNotePages = new Set<number>()
const noteSaveTimers: Record<number, ReturnType<typeof setTimeout>> = {}

// The pages on show and where each one's note tab sits: the whole width in the one-page view; in
// the two-page view the left page and the right page (the cover and a lone last page show on
// just one side). page-flip reports the left page of a spread as the current page.
const bookOrientation = ref<'portrait' | 'landscape'>('landscape')
// The book is sized from the orientation page-flip last reported, and page-flip picks it from the
// book's size - so going back to two pages, a one-page-wide book (under 600px on a laptop) only
// ever came back as one page again. The switch sizes the book for its choice at once; the rebuilt
// book then reports what it really shows (one page anyway when the screen is too narrow).
watch(preferSinglePage, single => { bookOrientation.value = single ? 'portrait' : 'landscape' })

// The space the book has, and the book's size within it: as wide as fits, but never taller than
// the space (page-flip works out the height from the width, so a tall page in a wide reader would
// otherwise run off the bottom). Room is left for the cover board around the pages.
const bookAreaRef = ref<HTMLElement | null>(null)
const bookArea = ref({ w: 0, h: 0 })
let bookAreaObserver: ResizeObserver | null = null
watch(bookAreaRef, el => {
  bookAreaObserver?.disconnect()
  if (!el) return
  const read = () => {
    const cs = getComputedStyle(el)
    bookArea.value = {
      w: el.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight),
      h: el.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom)
    }
  }
  bookAreaObserver = new ResizeObserver(read)
  bookAreaObserver.observe(el)
  read()
})
onBeforeUnmount(() => bookAreaObserver?.disconnect())
const BOARD_ROOM = 20
// A phone held sideways opens the book as a two-page spread (BookFlipbook allows it there), so the
// book is sized for two pages from the start, not for the narrow single page it would otherwise be
const sidewaysMq = typeof window !== 'undefined' ? window.matchMedia('(max-width: 1023px) and (orientation: landscape)') : null
const isSideways = ref(sidewaysMq?.matches ?? false)
const onSidewaysChange = (e: MediaQueryListEvent) => { isSideways.value = e.matches }
onMounted(() => sidewaysMq?.addEventListener('change', onSidewaysChange))
onBeforeUnmount(() => sidewaysMq?.removeEventListener('change', onSidewaysChange))
// A narrow screen, or a short one (a phone held sideways): Read Mode uses one small pill at the
// bottom instead of the big side arrows, which would cover the page
const compactMq = typeof window !== 'undefined' ? window.matchMedia('(max-width: 639px), (max-height: 500px)') : null
const compactControls = ref(compactMq?.matches ?? false)
const onCompactChange = (e: MediaQueryListEvent) => { compactControls.value = e.matches }
onMounted(() => compactMq?.addEventListener('change', onCompactChange))
onBeforeUnmount(() => compactMq?.removeEventListener('change', onCompactChange))
const pagesShown = computed(() => (isSideways.value && !preferSinglePage.value) || bookOrientation.value !== 'portrait' ? 2 : 1)
/**
 * Read Mode: the pages are widened to the screen's shape, so the open book fills the whole screen
 * instead of standing in the middle with empty sides. Each page's picture keeps its own shape,
 * centred on the wider white sheet (BookFlipbook draws it that way), so nothing is squashed.
 * Never narrower than the real page, at most twice as wide, rounded so a small resize doesn't
 * rebuild the book. Outside Read Mode the page keeps its real shape.
 */
const shownPageWidth = computed(() => {
  const natural = bookPageWidth.value
  const { w, h } = bookArea.value
  if (!readMode.value || !natural || !bookPageHeight.value || w <= BOARD_ROOM || h <= BOARD_ROOM) return natural
  const screenPageRatio = (w - BOARD_ROOM) / (h - BOARD_ROOM) / pagesShown.value
  const wanted = Math.round((bookPageHeight.value * screenPageRatio) / 10) * 10
  return Math.min(natural * 2, Math.max(natural, wanted))
})
const bookFitStyle = computed(() => {
  const { w, h } = bookArea.value
  if (!shownPageWidth.value || !bookPageHeight.value || w <= 0 || h <= 0) return {}
  const ratio = (shownPageWidth.value / bookPageHeight.value) * pagesShown.value
  const width = Math.max(200, Math.min(w - BOARD_ROOM, Math.floor((h - BOARD_ROOM) * ratio)))
  return { width: `${width}px`, height: `${Math.round(width / ratio)}px` }
})
const NOTE_GAP = '12px'
// Where the book's outer edges are inside the reading frame, so each page's note tab can sit in
// that page's outer bottom corner: left page bottom-left, right page bottom-right. Measured from
// the book itself (it is centred and sized to fit, and moves when zoomed or scrolled).
const noteFrameRef = ref<HTMLElement | null>(null)
const bookCorners = ref<{ left: number; right: number; bottom: number } | null>(null)
/** inside the page, clear of the cover's board */
const NOTE_INSET = 16
function measureBookCorners() {
  const frame = noteFrameRef.value
  const book = (flipbookRef.value as any)?.$el as HTMLElement | undefined
  if (!frame || !book?.getBoundingClientRect) { bookCorners.value = null; return }
  const f = frame.getBoundingClientRect()
  const r = book.getBoundingClientRect()
  if (!r.width || !r.height) { bookCorners.value = null; return }
  // kept inside the frame, so a zoomed-in book scrolled sideways still shows its tabs
  bookCorners.value = {
    left: Math.max(8, r.left - f.left + NOTE_INSET),
    right: Math.max(8, f.right - r.right + NOTE_INSET),
    bottom: Math.max(8, f.bottom - r.bottom + NOTE_INSET),
  }
}
let cornerObserver: ResizeObserver | null = null
let cornerFrame = 0
const remeasureCorners = () => {
  cancelAnimationFrame(cornerFrame)
  cornerFrame = requestAnimationFrame(measureBookCorners)
}
watch([noteFrameRef, flipbookRef], ([frame, book]) => {
  cornerObserver?.disconnect()
  if (!frame) return
  cornerObserver = new ResizeObserver(remeasureCorners)
  cornerObserver.observe(frame)
  const el = (book as any)?.$el
  if (el instanceof Element) cornerObserver.observe(el)
  remeasureCorners()
}, { flush: 'post' })
onMounted(() => {
  window.addEventListener('resize', remeasureCorners)
  // a zoomed-in book scrolls inside the frame: the corners move with it
  noteFrameRef.value?.addEventListener('scroll', remeasureCorners, true)
})
onBeforeUnmount(() => {
  cornerObserver?.disconnect()
  cancelAnimationFrame(cornerFrame)
  window.removeEventListener('resize', remeasureCorners)
  noteFrameRef.value?.removeEventListener('scroll', remeasureCorners, true)
})

const noteSlots = computed(() => {
  const page = currentPage.value
  const total = totalPages.value
  if (!page) return []
  const c = bookCorners.value
  // the right page's tab (and its note) lines up on the right
  const alignRight = { display: 'flex', flexDirection: 'column', alignItems: 'flex-end' }
  const whole = c ? { left: `${c.left}px`, right: `${c.right}px`, bottom: `${c.bottom}px` } : { left: NOTE_GAP, right: NOTE_GAP }
  const leftHalf = c ? { left: `${c.left}px`, right: 'auto', bottom: `${c.bottom}px` } : { left: NOTE_GAP, right: `calc(50% + ${NOTE_GAP})` }
  const rightHalf = c ? { left: 'auto', right: `${c.right}px`, bottom: `${c.bottom}px`, ...alignRight } : { left: `calc(50% + ${NOTE_GAP})`, right: NOTE_GAP, ...alignRight }
  if (bookOrientation.value === 'portrait') return [{ page, side: 'single', style: whole }]
  // The cover stands alone on the right; a lone back page on the left
  if (page === 1) return [{ page, side: 'right', style: rightHalf }]
  if (page + 1 > total) return [{ page, side: 'left', style: leftHalf }]
  return [
    { page, side: 'left', style: leftHalf },
    { page: page + 1, side: 'right', style: rightHalf }
  ]
})

function toggleFirstNote() {
  const first = noteSlots.value[0]?.page
  if (first) openNotes.value[first] = !openNotes.value[first]
}

async function loadPageNote(pageNumber: number) {
  if (!notesEnabled.value || loadedNotePages.has(pageNumber)) return
  loadedNotePages.add(pageNumber)
  try {
    const response = await axios.get(`${notesBase.value}/pages/${pageNumber}/note`)
    if (response.data.success) {
      pageNotes.value[pageNumber] = response.data.data.content || ''
      const color = response.data.data.color
      pageNoteColors.value[pageNumber] = isSummaryColor(color) ? color : null
    }
  } catch {
    // best-effort - a student can still read without their note loading
  }
}

function onNoteInput(pageNumber: number) {
  noteStatus.value[pageNumber] = 'saving'
  clearTimeout(noteSaveTimers[pageNumber])
  noteSaveTimers[pageNumber] = setTimeout(async () => {
    try {
      await axios.put(`${notesBase.value}/pages/${pageNumber}/note`, {
        content: pageNotes.value[pageNumber] || '',
        color: pageNoteColors.value[pageNumber] ?? null,
      })
      noteStatus.value[pageNumber] = 'saved'
    } catch {
      noteStatus.value[pageNumber] = 'idle'
    }
  }, 800)
}

// Choosing a colour saves it for that page straight away and makes it the default for new pages
function setNoteColor(pageNumber: number, color: SummaryColor) {
  pageNoteColors.value[pageNumber] = color
  summaryColor.value = color
  onNoteInput(pageNumber)
}

// Turning the page folds any open note away and loads the notes of the pages now on show
watch(noteSlots, (slots, previous) => {
  slots.forEach(slot => loadPageNote(slot.page))
  if (previous && slots.map(s => s.page).join() !== previous.map(s => s.page).join()) openNotes.value = {}
}, { immediate: true })

// Every page the student has already written on, in one request, so the note marker appears the
// moment they flip to one of those pages
async function loadNotedPages() {
  if (!notesEnabled.value) return
  try {
    const response = await axios.get(`${notesBase.value}/notes`)
    for (const note of response.data?.data?.notes ?? []) {
      const page = Number(note.page_number)
      if (!page || loadedNotePages.has(page)) continue
      loadedNotePages.add(page)
      pageNotes.value[page] = note.content || ''
      pageNoteColors.value[page] = isSummaryColor(note.color) ? note.color : null
    }
  } catch {
    // best-effort - notes still load page by page as the student reads
  }
}
loadNotedPages()

// Pages render in a small pool of parallel workers (pdf.js handles concurrent page requests; each
// worker has its own canvas), which cuts the wall-clock time to prepare a book.
const PREPARE_CONCURRENCY = 3

// A page that hasn't been rendered yet. An image that never loads makes page-flip draw its own
// "loading" spinner on that page until the real picture is swapped in (BookFlipbook.setPageImage).
const PENDING_PAGE = 'data:,'

// The book opens at its full length as soon as page 1 is ready - every other page starts as a
// loading placeholder and is swapped in as it finishes. Rendering always picks the unrendered page
// nearest to where the reader is (ahead first), so flipping forward or jumping from the contents
// straight to page 200 gets that page next instead of waiting for pages 2-199.
// bookImagesLoadingMore stays true while background pages are still rendering (header indicator).
const bookImagesLoadingMore = ref(false)

async function prepareBook() {
  preparing.value = true
  prepared.value = 0
  bookImagesLoadingMore.value = false
  scale.value = await renderScaleFor()

  // Phones: trim the book's empty white margins so its printed text fills the screen's width
  // (a whole page shrunk to a phone is otherwise mostly margin). Pages are drawn that much finer
  // and then cut to the printed area, so the trimmed page keeps its sharpness.
  const trim = window.innerWidth < 768 ? await measurePageTrim(pdfDoc.value, totalPages.value).catch(() => null) : null
  if (trim) scale.value = Math.min(4, scale.value / (1 - trim.left - trim.right))
  pageTrim.value = trim
  const fullPages = new WeakMap<HTMLCanvasElement, HTMLCanvasElement>()
  const totalCount = totalPages.value
  const done = new Array<boolean>(totalCount).fill(false)

  const blankPage = () => {
    const placeholder = document.createElement('canvas')
    placeholder.width = bookPageWidth.value || 600
    placeholder.height = bookPageHeight.value || 800
    const ctx = placeholder.getContext('2d')
    if (ctx) {
      ctx.fillStyle = '#ffffff'
      ctx.fillRect(0, 0, placeholder.width, placeholder.height)
    }
    return placeholder.toDataURL('image/jpeg', 0.85)
  }

  // One page drawn onto a canvas at a given sharpness (renderPage's own scale is shared by every
  // worker, so a zoomed redraw at a finer scale draws its own way)
  const drawAt = async (pageNum: number, canvas: HTMLCanvasElement, at: number) => {
    const page = await pdfDoc.value.getPage(pageNum)
    const viewport = page.getViewport({ scale: at })
    canvas.width = Math.floor(viewport.width)
    canvas.height = Math.floor(viewport.height)
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    await page.render({ canvasContext: ctx, viewport }).promise
  }

  const renderToImage = async (pageNum: number, canvas: HTMLCanvasElement, at?: number): Promise<string> => {
    try {
      if (at) {
        // A sharper copy for zooming in - the same page, the same margins cut off, more pixels
        const full = document.createElement('canvas')
        await drawAt(pageNum, full, at)
        if (trim) {
          const sx = Math.round(full.width * trim.left)
          const sy = Math.round(full.height * trim.top)
          const sw = Math.round(full.width * (1 - trim.left - trim.right))
          const sh = Math.round(full.height * (1 - trim.top - trim.bottom))
          canvas.width = sw
          canvas.height = sh
          canvas.getContext('2d')?.drawImage(full, sx, sy, sw, sh, 0, 0, sw, sh)
        } else {
          canvas.width = full.width
          canvas.height = full.height
          canvas.getContext('2d')?.drawImage(full, 0, 0)
        }
        full.width = full.height = 0
        return canvas.toDataURL('image/jpeg', 0.9)
      }
      if (trim) {
        // Draw the whole page, then keep just the printed area
        let full = fullPages.get(canvas)
        if (!full) {
          full = document.createElement('canvas')
          fullPages.set(canvas, full)
        }
        await renderPage(pageNum, full)
        const sx = Math.round(full.width * trim.left)
        const sy = Math.round(full.height * trim.top)
        const sw = Math.round(full.width * (1 - trim.left - trim.right))
        const sh = Math.round(full.height * (1 - trim.top - trim.bottom))
        canvas.width = sw
        canvas.height = sh
        canvas.getContext('2d')?.drawImage(full, sx, sy, sw, sh, 0, 0, sw, sh)
      } else {
        await renderPage(pageNum, canvas)
      }
      if (!bookPageWidth.value) {
        bookPageWidth.value = canvas.width
        bookPageHeight.value = canvas.height
      }
      return canvas.toDataURL('image/jpeg', 0.92)
    } catch (pageErr) {
      // One bad page (a malformed embedded image, a canvas taint, ...) shouldn't take down the
      // whole book - a blank page keeps the page count and flipping correct.
      console.error(`Library PDF: failed to render page ${pageNum}`, pageErr)
      return blankPage()
    }
  }

  renderSharpPage = async (index: number, zoom: number) => {
    const page = await pdfDoc.value.getPage(index + 1)
    const base = page.getViewport({ scale: 1 })
    // As sharp as the zoom needs, kept under what a phone can hold as one picture
    const at = Math.min(scale.value * zoom, Math.sqrt(SHARP_PAGE_PIXELS / (base.width * base.height)))
    if (at <= scale.value * 1.05) return null
    const canvas = document.createElement('canvas')
    const src = await renderToImage(index + 1, canvas, at)
    canvas.width = canvas.height = 0
    return src
  }

  const place = (index: number, src: string) => {
    sharpPages.delete(index)
    done[index] = true
    bookImages.value[index] = src
    flipbookRef.value?.setPageImage(index, src)
    prepared.value++
  }

  // Next page to render: the unrendered page closest to the reader, looking ahead first - but only
  // within a few pages of where they are. A page is drawn when the reader gets near it, so a long
  // book never downloads (or holds in memory) pages nobody has turned to.
  const claimed = new Set<number>()
  const claim = (): number | null => {
    const here = Math.min(Math.max(currentPage.value - 1, 0), totalCount - 1)
    for (let d = 0; d <= RENDER_AHEAD; d++) {
      for (const i of d === 0 ? [here] : d <= RENDER_BEHIND ? [here + d, here - d] : [here + d]) {
        if (i >= 0 && i < totalCount && !done[i] && !claimed.has(i)) {
          claimed.add(i)
          return i
        }
      }
    }
    return null
  }

  // Pages far from the reader give their picture back (a 500-page book of full pictures would run
  // a phone out of memory); they're drawn again if the reader comes back to them
  const forgetFarPages = () => {
    const here = currentPage.value - 1
    for (let i = 0; i < totalCount; i++) {
      if (done[i] && Math.abs(i - here) > KEEP_PAGES) {
        sharpPages.delete(i)
        done[i] = false
        claimed.delete(i)
        bookImages.value[i] = PENDING_PAGE
        flipbookRef.value?.setPageImage(i, PENDING_PAGE)
        prepared.value--
      }
    }
  }

  try {
    if (!totalCount) throw new Error('This document has no readable pages.')

    // Page 1 first: it fixes the book's page size, then the whole book opens
    const firstCanvas = document.createElement('canvas')
    const first = await renderToImage(1, firstCanvas)
    bookImages.value = [first, ...new Array(totalCount - 1).fill(PENDING_PAGE)]
    done[0] = true
    claimed.add(0)
    prepared.value = 1
    preparing.value = false

    // Workers render what's near the reader, then wait until the reader moves on
    let busy = 0
    const worker = async () => {
      const canvas = document.createElement('canvas')
      while (!bookClosed) {
        const i = claim()
        if (i === null) {
          await new Promise<void>(resolve => wakeWorkers.push(resolve))
          continue
        }
        busy++
        bookImagesLoadingMore.value = true
        try {
          const src = await renderToImage(i + 1, canvas)
          if (!bookClosed && claimed.has(i)) place(i, src)
        } finally {
          busy--
          bookImagesLoadingMore.value = busy > 0
        }
      }
    }
    stopFollowingReader = watch(currentPage, () => {
      forgetFarPages()
      wakeWorkers.splice(0).forEach(resolve => resolve())
    })
    // not awaited: they run for as long as the book is open
    for (let w = 0; w < Math.min(PREPARE_CONCURRENCY, totalCount - 1); w++) void worker()
  } catch (err: any) {
    console.error('Library PDF: failed to prepare book', err)
    error.value = err?.message || 'Failed to prepare this document for reading. Please try again.'
    preparing.value = false
  }
}

// How far around the reader pages are drawn (ahead and behind), and how far they're kept once drawn
// The most pixels one zoomed-in page picture may have
const SHARP_PAGE_PIXELS = 14_000_000
// Draws one page (0-indexed) sharp enough for a zoom level - null when the normal picture already is
let renderSharpPage: ((index: number, zoom: number) => Promise<string | null>) | null = null
const RENDER_AHEAD = 6
const RENDER_BEHIND = 2
const KEEP_PAGES = 20
let bookClosed = false
let wakeWorkers: Array<() => void> = []
let stopFollowingReader: (() => void) | null = null
onBeforeUnmount(() => {
  bookClosed = true
  if (sharpenTimer) clearTimeout(sharpenTimer)
  sharpPages.clear()
  stopFollowingReader?.()
  wakeWorkers.splice(0).forEach(resolve => resolve())
  pdfDoc.value?.destroy?.()
})

const onFlip = (page: number) => {
  currentPage.value = page + 1 // StPageFlip is 0-indexed; the rest of this viewer is 1-indexed
}

const goPrev = () => flipbookRef.value?.flipPrev()
const goNext = () => flipbookRef.value?.flipNext()

// Table of contents: the PDF's own embedded bookmarks/outline when it has one (most real
// textbooks do), resolved down to a 1-indexed page number per entry; falls back to a plain
// page-number list for documents with no outline, so "jump to a topic" always has something to
// jump to.
interface TocEntry {
  title: string
  page: number | null
  depth: number
}

const showToc = ref(false)
const tocEntries = ref<TocEntry[]>([])

async function resolveOutlineDestPage(dest: unknown): Promise<number | null> {
  try {
    let explicitDest = dest
    if (typeof dest === 'string') {
      explicitDest = await pdfDoc.value.getDestination(dest)
    }
    if (!Array.isArray(explicitDest) || !explicitDest[0]) return null
    const pageIndex = await pdfDoc.value.getPageIndex(explicitDest[0])
    return pageIndex + 1
  } catch {
    return null
  }
}

async function loadToc() {
  if (!pdfDoc.value) return
  try {
    const outline = await pdfDoc.value.getOutline()
    if (!outline || outline.length === 0) {
      // No embedded bookmarks: offer a plain page list straight away (a faster way to jump than
      // flipping), then swap in the book's own printed "Contents" page if one can be read - that
      // scan reads the text of the first pages, which can take a moment on a slow device.
      tocEntries.value = Array.from({ length: totalPages.value }, (_, i) => ({
        title: `Page ${i + 1}`,
        page: i + 1,
        depth: 0,
      }))
      const printed = await extractPrintedToc(pdfDoc.value).catch(() => [])
      if (printed.length) tocEntries.value = printed
      return
    }

    const flat: TocEntry[] = []
    const walk = async (items: any[], depth: number) => {
      for (const item of items) {
        flat.push({
          title: item.title || 'Untitled',
          page: item.dest ? await resolveOutlineDestPage(item.dest) : null,
          depth,
        })
        if (item.items?.length) await walk(item.items, depth + 1)
      }
    }
    await walk(outline, 0)
    tocEntries.value = flat
  } catch (err) {
    console.error('Library PDF: failed to load table of contents', err)
    tocEntries.value = []
  }
}

const jumpToPage = (page: number | null) => {
  if (!page) return
  flipbookRef.value?.turnToPage(page - 1) // StPageFlip is 0-indexed
  showToc.value = false
}

const viewerRef = ref<HTMLElement | null>(null)
const toggleFullscreen = async () => {
  if (!document.fullscreenElement) await viewerRef.value?.requestFullscreen()
  else await document.exitFullscreen()
}

// Read Mode: the whole modal becomes the book - header, TOC panel and Controls bar all disappear
// (see the template's `v-if="!readMode"` bindings), replaced by floating overlay arrows. Also
// requests real fullscreen as a bonus - best-effort, since some mobile browsers don't support it
// reliably, and Read Mode's own layout already maximizes the book regardless.
const readMode = ref(false)
const readModeStore = useReadModeStore()
// Phones have no zoom buttons outside Read Mode, so the book goes back to normal size on leaving it
watch(readMode, on => { if (!on && window.innerWidth < 640) resetZoom() })

const enterReadMode = () => {
  readMode.value = true
  readModeStore.enter()
  viewerRef.value?.requestFullscreen?.().catch(() => {})
}

// "Start reading" on the shelf (startInReadMode) opens the book in this normal view - the
// student sees the whole page in the book first; the Read button gives the whole-screen Read Mode

const exitReadMode = () => {
  readMode.value = false
  readModeStore.exit()
  if (document.fullscreenElement) {
    document.exitFullscreen().catch(() => {})
  }
}

// BookFlipbook's own host resizeObserver rebuilds itself whenever the container's real size
// actually changes (see its comment) - covers this fullscreen transition, the plain "Fullscreen"
// header button, and Read Mode uniformly, so nothing extra is needed here beyond tracking state.
const onFullscreenChange = () => {
  if (!document.fullscreenElement && readMode.value) {
    readMode.value = false
  }
}

const onReadModeKeydown = (e: KeyboardEvent) => {
  if (!readMode.value) return
  if (zoomKey(e)) return
  if (e.key === 'Escape') exitReadMode()
  else if (e.key === 'ArrowLeft') goPrev()
  else if (e.key === 'ArrowRight') goNext()
}

onMounted(async () => {
  await loadPdf()
  if (!error.value) {
    // Contents are read alongside the page rendering, not after the whole book is ready
    await Promise.all([prepareBook(), loadToc()])
  }
  document.addEventListener('fullscreenchange', onFullscreenChange)
  document.addEventListener('keydown', onReadModeKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('fullscreenchange', onFullscreenChange)
  document.removeEventListener('keydown', onReadModeKeydown)
  // Safety net for closing the modal without pressing Exit first.
  readModeStore.exit()
  if (document.fullscreenElement) {
    document.exitFullscreen().catch(() => {})
  }
})
</script>

<style scoped>
.nav-btn {
  padding: 6px 10px;
  font-size: 13px;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  background-color: white;
  cursor: pointer;
  flex-shrink: 0;
}

.dark .nav-btn {
  background-color: #111827;
  border-color: #374151;
  color: #e5e7eb;
}

.nav-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
