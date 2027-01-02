<template>
  <div class="app-look min-h-screen bg-cream-100 dark:bg-gray-950" :class="{ 'look-clay': ['student', 'teacher', 'hod'].includes(menuRole) }">
    <!-- Sidebar -->
    <!-- A raised indigo drawer with a gold active marker; it stays flush to the edge on mobile. -->
    <aside
      v-if="!shouldHideAppChrome"
      class="print:hidden overflow-hidden fixed left-0 top-3 bottom-3 lg:left-3 lg:top-3 lg:bottom-3 dark rounded-r-2xl lg:rounded-2xl app-frame-sidebar backdrop-blur-xl transform transition-all duration-300 z-50 flex flex-col"
      :class="[isIconOnly ? 'w-16' : 'w-48 md:w-56', { '-translate-x-[calc(100%+1rem)]': !sidebarOpen, 'translate-x-0': sidebarOpen }]"
    >

      <!-- The brand bar: the logo, and which console this is -->
      <div class="relative px-4 py-4 border-b app-frame-divider flex-shrink-0">
        <!-- The Tusome word logo (just the "T" mark when the sidebar is folded to icons). It is also
             the button that closes the sidebar; the menu button in the top bar brings it back. -->
        <button
          type="button"
          class="sidebar-brand w-full flex items-center gap-3 rounded-xl text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-300/70"
          :class="{ 'justify-center': isIconOnly }"
          aria-label="Close menu"
          title="Close menu"
          @click="sidebarOpen = false"
        >
          <img v-if="isIconOnly" src="/favicon.svg" alt="" class="w-9 h-9 rounded-xl">
          <span v-else class="block min-w-0">
            <span class="block leading-none"><Wordmark size="md" /></span>
            <span class="block font-nav text-[10.5px] font-semibold uppercase tracking-[0.16em] text-gold-300/90 leading-tight mt-1.5">{{ consoleName }}</span>
          </span>
        </button>
      </div>

      <nav class="sidebar-nav font-nav relative flex-1 overflow-y-auto px-3 py-4" aria-label="Main">
        <!-- The hubs (data/navHubs.ts). A hub of several pages shows them as tabs across the top of
             each page; here it opens the one last used. -->
        <ul class="space-y-1">
          <li v-for="(hub, i) in hubs" :key="hub.key">
            <div v-if="hub.divider && i > 0" class="mx-3 my-3 h-px bg-gradient-to-r from-transparent via-white/20 to-transparent" aria-hidden="true"></div>
            <router-link
              :to="hubLink(hub)"
              :title="isIconOnly ? hub.label : undefined"
              :aria-current="hubActive(hub) ? 'page' : undefined"
              :style="{ '--i': i }"
              class="hub-link nav-item flex items-center gap-3 py-2 rounded-xl transition-colors duration-150 text-[0.95rem] group"
              :class="[hubActive(hub) ? 'hub-link-on' : 'text-white/80 hover:bg-white/[0.09] hover:text-white', isIconOnly ? 'justify-center px-0' : 'pl-2.5 pr-2.5']"
            >
              <span
                class="relative w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 transition-colors duration-150"
                :class="hubActive(hub) ? 'bg-gold-500 text-indigo-950 shadow-[0_2px_6px_-1px_rgba(138,98,0,0.5)]' : 'bg-white/[0.08] ring-1 ring-inset ring-white/10 text-indigo-100 group-hover:bg-white/15 group-hover:text-white'"
              >
                <component :is="iconMap[hub.icon]" class="w-[18px] h-[18px]" />
                <!-- Folded sidebar: the count sits on the icon -->
                <span v-if="isIconOnly && hubBadge(hub)" class="absolute -top-1.5 -right-1.5 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-semibold leading-4 text-center ring-2 ring-indigo-800">{{ hubBadge(hub) > 9 ? '9+' : hubBadge(hub) }}</span>
              </span>
              <span v-if="!isIconOnly" class="truncate flex-1">{{ hub.label }}</span>
              <span
                v-if="!isIconOnly && hubBadge(hub)"
                class="ml-auto min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[11px] font-semibold leading-5 text-center"
                :title="`${hubBadge(hub)} new to do`"
              >{{ hubBadge(hub) > 9 ? '9+' : hubBadge(hub) }}</span>
            </router-link>
          </li>
          <!-- Tusome AI, the school's AI assistant (a separate service), shown inside Tusome on
               /<role>/ai (pages/TusomeAi.vue). Named after the person's assistant
               (Akili AI, Hekima AI, Kiongozi AI, Busara AI). -->
          <li v-if="tusomeAiEnabled && menuRole">
            <div class="mx-3 my-3 h-px bg-gradient-to-r from-transparent via-white/20 to-transparent" aria-hidden="true"></div>
            <router-link
              :to="`/${menuRole}/ai`"
              :title="isIconOnly ? tusomeAiName : undefined"
              :aria-current="tusomeAiActive ? 'page' : undefined"
              class="hub-link nav-item flex items-center gap-3 py-2 rounded-xl transition-colors duration-150 text-[0.95rem] group"
              :class="[tusomeAiActive ? 'hub-link-on' : 'text-white/80 hover:bg-white/[0.09] hover:text-white', isIconOnly ? 'justify-center px-0' : 'pl-2.5 pr-2.5']"
            >
              <span
                class="relative w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 transition-colors duration-150"
                :class="tusomeAiActive ? 'bg-gold-500 text-indigo-950 shadow-[0_2px_6px_-1px_rgba(138,98,0,0.5)]' : 'bg-white/[0.08] ring-1 ring-inset ring-white/10 text-indigo-100 group-hover:bg-white/15 group-hover:text-white'"
              >
                <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z" />
                  <path d="M18.5 15.5l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z" />
                </svg>
              </span>
              <span v-if="!isIconOnly" class="truncate flex-1">{{ tusomeAiName }}</span>
            </router-link>
          </li>
        </ul>
      </nav>

      <!-- Under the menu, where the sidebar is tall enough: the robot and its line for learners, a
           quote with a gold sweep under it for staff -->
      <div v-if="!isIconOnly" class="student-mascot" aria-hidden="true">
        <template v-if="menuRole === 'student'">
          <img src="/images/student-mascot.webp" alt="">
          <p>{{ mascotLine }}</p>
        </template>
        <template v-else>
          <p class="mascot-quote">{{ mascotQuote }}</p>
          <svg class="mascot-sweep" viewBox="0 0 120 14" aria-hidden="true"><path d="M4 11C34 3 74 1 116 4" fill="none" stroke="#f5b301" stroke-width="3" stroke-linecap="round" /></svg>
        </template>
      </div>

      <!-- Footer -->
      <div class="relative border-t app-frame-divider flex-shrink-0">
        <div class="p-2.5 space-y-0.5">
          <!-- Help: the user guide, and Tusome support by email -->
          <a
            href="/guide"
            target="_blank"
            rel="noopener"
            :title="isIconOnly ? 'User guide' : undefined"
            class="flex items-center gap-2.5 pl-3.5 pr-2.5 py-1.5 rounded-xl text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-white/90 dark:hover:bg-white/10 dark:hover:text-white w-full transition-colors duration-150"
            :class="isIconOnly ? 'justify-center px-0' : ''"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <span v-if="!isIconOnly" class="min-w-0">
              <span class="block text-sm font-medium">User guide</span>
            </span>
          </a>
          <!-- Learners and teachers can always reach the super admin: this opens (or starts) their chat -->
          <RouterLink
            v-if="canMessageSuperAdmin"
            :to="`/${authStore.userRole}/chat?to=super_admin`"
            :title="isIconOnly ? 'Message the super admin' : undefined"
            aria-label="Message the super admin"
            class="flex items-center gap-2.5 pl-3.5 pr-2.5 py-1.5 rounded-xl text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-white/90 dark:hover:bg-white/10 dark:hover:text-white w-full transition-colors duration-150"
            :class="isIconOnly ? 'justify-center px-0' : ''"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
            </svg>
            <span v-if="!isIconOnly" class="text-sm font-medium leading-tight">Message super admin</span>
          </RouterLink>
          <a
            :href="`mailto:${SUPPORT_EMAIL}`"
            :title="isIconOnly ? `Support: ${SUPPORT_EMAIL}` : undefined"
            class="flex items-center gap-2.5 pl-3.5 pr-2.5 py-1.5 rounded-xl text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-white/90 dark:hover:bg-white/10 dark:hover:text-white w-full transition-colors duration-150"
            :class="isIconOnly ? 'justify-center px-0' : ''"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
            </svg>
            <span v-if="!isIconOnly" class="min-w-0">
              <span class="block text-sm font-medium leading-tight">Support</span>
              <span class="block text-[11px] leading-tight opacity-75 truncate">{{ SUPPORT_EMAIL }}</span>
            </span>
          </a>
          <button
            @click="handleLogout"
            :title="isIconOnly ? 'Logout' : undefined"
            class="sidebar-logout flex items-center gap-2.5 pl-3.5 pr-2.5 py-1.5 rounded-xl text-red-600 hover:bg-red-50 dark:text-rose-300 dark:hover:bg-rose-500/15 dark:hover:text-rose-200 w-full transition-colors duration-150 group"
            :class="isIconOnly ? 'justify-center px-0' : ''"
          >
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
            </svg>
            <span v-if="!isIconOnly" class="text-sm font-medium">Logout</span>
          </button>
        </div>
      </div>
    </aside>

    <!-- Collapse/expand toggle - a small circular arrow straddling the sidebar's right edge,
         desktop only. Sits outside the sidebar (rather than inside it) so it isn't clipped by
         the sidebar's own overflow-hidden, and its `left` tracks the sidebar's current width. -->
    <button
      v-if="sidebarOpen && !shouldHideAppChrome && !chatOverlay"
      @click="sidebarCollapsed = !sidebarCollapsed"
      :title="isIconOnly ? 'Expand sidebar' : 'Collapse sidebar'"
      class="print:!hidden hidden lg:flex fixed top-1/2 -translate-y-1/2 w-6 h-6 rounded-full bg-white dark:bg-slate-800 border border-slate-400 dark:border-white/10 shadow-md items-center justify-center text-slate-600 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/50 transition-all duration-300 z-50"
      :style="{ left: sidebarToggleLeftPx + 'px' }"
    >
      <svg class="w-3.5 h-3.5 transition-transform duration-300" :class="{ 'rotate-180': isIconOnly }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
      </svg>
    </button>

    <!-- Mobile/tablet backdrop - closes the sidebar on outside tap instead of pushing content -->
    <div
      v-if="sidebarOpen && !shouldHideAppChrome"
      @click="sidebarOpen = false"
      class="print:hidden fixed inset-0 bg-black/50 z-40"
      :class="chatOverlay ? '' : 'lg:hidden'"
    ></div>

    <!-- Main Content -->
    <div
      class="print:!ml-0 min-h-screen flex flex-col ml-0"
      :class="[
        shouldHideAppChrome || chatOverlay ? '' : { 'lg:ml-[248px]': sidebarOpen && !sidebarCollapsed, 'lg:ml-[88px]': sidebarOpen && sidebarCollapsed },
        /* no slide on the eNotes reader: the book would slide across as Read Mode opens */
        isImmersiveReader ? '' : 'transition-all duration-300',
      ]"
    >
      <button
        v-if="writerChromeHidden && route.name === 'ENoteBuilder' && !shouldHideAppChrome && !isFullScreenChat"
        type="button"
        class="print:hidden fixed top-2 left-2 z-[60] rounded-lg border border-gray-200 dark:border-gray-700 bg-white/95 dark:bg-gray-800/95 p-2 shadow-md text-gray-700 dark:text-gray-200 hover:text-indigo-600 dark:hover:text-indigo-300"
        aria-label="Show navigation bar"
        title="Show navigation bar"
        @click="showWriterNavigation"
      >
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
        </svg>
      </button>

      <!-- Top Bar - hides on scroll-down and reappears on scroll-up (like the Landing header),
           so it doesn't permanently eat vertical space on long pages. -->
      <header
        ref="headerEl"
        v-if="!shouldHideAppChrome && !isFullScreenChat"
        class="print:hidden bg-white dark:bg-gray-800 shadow-sm sticky top-0 z-40 transition-[transform,margin-bottom] duration-300"
        :class="[{ '-translate-y-full': headerIsHidden }, isImmersiveReader ? (readerChromeHidden ? 'hidden' : 'hidden lg:block') : '']"
        :style="{ marginBottom: writerChromeHidden ? `-${headerHeight}px` : undefined }"
      >
        <div class="flex items-center justify-between px-3 sm:px-6 py-2.5 sm:py-3">
          <div class="flex items-center gap-2 flex-shrink-0">
            <RouterLink v-if="showStudentTabs" to="/student/dashboard" class="lg:hidden leading-none" aria-label="Tusome home"><Wordmark size="sm" /></RouterLink>
            <!-- shown only while the sidebar is closed (the sidebar has its own close button) -->
            <button
              v-if="!sidebarOpen"
              @click="sidebarOpen = true"
              class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors flex-shrink-0"
              :class="showStudentTabs ? 'hidden lg:block' : ''"
              aria-label="Open menu"
              title="Open menu"
            >
              <svg class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
              </svg>
            </button>
          </div>

          <!-- Global Search: HODs and admins, and students on their dashboard only (not for teachers,
               and not where the section tabs take the top bar) -->
          <GlobalSearchBar v-if="showSearchBox" class="hidden md:block flex-1 mx-4" />
          <!-- Teachers and the eNote builder: the section tabs (and a page's own buttons,
               #hub-tabs-end) sit up here, in the top bar, instead of in a row of their own -->
          <div v-else-if="tabsInTopBar" class="hidden md:flex flex-1 min-w-0 items-center mx-4 gap-2">
            <div ref="topTabsEl" class="hub-tabs-scroll hub-tabs-top flex-1 min-w-0 font-nav flex items-center gap-2 overflow-x-auto py-1" :class="{ 'hub-tabs-many': hubTabs.length > 6 }">
              <router-link
                v-for="tab in hubTabs"
                :key="tab.path"
                :to="tab.path"
                class="hub-tab"
                :class="tab.path === openTabPath ? 'hub-tab-on' : (openTabPath ? 'hub-tab-dim' : '')"
                :aria-current="tab.path === openTabPath ? 'page' : undefined"
              >
                <component :is="iconMap[tab.icon]" class="w-4 h-4 flex-shrink-0" />
                <span>{{ tab.label }}</span>
                <span v-if="badgeFor(tab.path)" class="min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-semibold leading-[18px] text-center">{{ badgeFor(tab.path) > 9 ? '9+' : badgeFor(tab.path) }}</span>
              </router-link>
            </div>
            <div id="hub-tabs-end" class="flex-shrink-0 flex items-center gap-2 empty:hidden"></div>
          </div>
          <div v-else class="flex-1"></div>

          <div class="flex items-center space-x-1 sm:space-x-4">
            <!-- Search shortcut: on phones, and on laptops wherever the search box is not shown -->
            <router-link
              v-if="userRole !== 'Guest'"
              :to="`/${consoleOf(userRole)}/search`"
              class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              :class="[showSearchBox ? 'md:hidden' : '', userRole === 'student' ? '' : 'hidden sm:block']"
              aria-label="Search Tusome"
              title="Search Tusome"
            >
              <svg class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
              </svg>
            </router-link>
            <!-- Role Switcher (for dual-role users) -->
            <div v-if="hasDualRoles" class="relative">
              <button 
                @click="showRoleSwitcher = !showRoleSwitcher"
                class="flex items-center space-x-1 sm:space-x-2 px-2 sm:px-3 py-2 rounded-lg bg-indigo-600 text-white shadow-sm hover:bg-indigo-700 hover:shadow-md transition-colors duration-150"
                :title="`Switch mode (now ${activeRole})`"
                :aria-label="`Switch mode, now ${activeRole}`"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4-4m-4 4l4 4"></path>
                </svg>
                <!-- the word only where there's room: on a small phone it pushed the bell and the
                     profile picture off the edge of the screen -->
                <span class="hidden sm:inline text-sm font-medium capitalize">{{ activeRole }}</span>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              
              <!-- Role Switcher Dropdown -->
              <div v-if="showRoleSwitcher" class="absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 z-50">
                <div class="p-2">
                  <button
                    @click="switchToRole('hod')"
                    class="w-full flex items-center space-x-3 px-3 py-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    :class="activeRole === 'hod' ? 'bg-indigo-50 dark:bg-indigo-900/20 text-indigo-600 dark:text-indigo-400' : 'text-gray-700 dark:text-gray-300'"
                  >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                    <span class="text-sm font-medium">HOD Mode</span>
                  </button>
                  <button
                    @click="switchToRole('teacher')"
                    class="w-full flex items-center space-x-3 px-3 py-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    :class="activeRole === 'teacher' ? 'bg-indigo-50 dark:bg-indigo-900/20 text-indigo-600 dark:text-indigo-400' : 'text-gray-700 dark:text-gray-300'"
                  >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <span class="text-sm font-medium">Teacher Mode</span>
                  </button>
                </div>
              </div>
            </div>
            
            <!-- "Log in as": back to the admin's own account -->
            <button
              v-if="authStore.isImpersonating"
              type="button"
              class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-rose-700 text-white text-[11px] font-semibold hover:bg-rose-800 disabled:opacity-60 whitespace-nowrap"
              :disabled="leavingImpersonation"
              :title="`You are logged in as ${impersonatedName} (${impersonatedRole}). Back to admin`"
              aria-label="Back to admin"
              @click="backToAdmin"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" /></svg>
              {{ leavingImpersonation ? '...' : 'Admin' }}
            </button>

            <!-- Tusome Assistant: chat about using Tusome (answers from the knowledge base for this role) -->
            <button
              type="button"
              @click="showHelp = true"
              class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              title="Tusome Assistant - ask how to do anything"
              aria-label="Tusome Assistant"
            >
              <svg class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
              </svg>
            </button>
            <AssistantPanel :open="showHelp" @close="showHelp = false" />
            <ReadingDialog />

            <!-- Dark Mode toggle -->
            <button
              @click="toggleTheme"
              class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              :title="isDarkMode ? 'Switch to light mode' : 'Switch to dark mode'"
              :aria-label="isDarkMode ? 'Switch to light mode' : 'Switch to dark mode'"
            >
              <svg v-if="isDarkMode" class="w-6 h-6 text-yellow-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
              </svg>
              <svg v-else class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path>
              </svg>
            </button>

            <!-- Messages (Tusome's own chat). menuRole, not userRole: a super admin's pages are under
                 /admin, and "/super_admin/chat" doesn't exist (the button did nothing for them) -->
            <router-link
              :to="authStore.userRole === 'super_admin' ? '/admin/messages' : `/${menuRole}/chat`"
              class="relative p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              :class="showStudentTabs ? 'hidden lg:block' : ''"
              title="Messages"
              :aria-label="chatBadge.unreadCount > 0 ? `Messages, ${chatBadge.unreadCount} unread` : 'Messages'"
            >
              <svg class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
              </svg>
              <span
                v-if="chatBadge.unreadCount > 0"
                class="absolute top-0.5 right-0.5 min-w-[16px] h-4 px-1 bg-indigo-600 rounded-full text-[10px] leading-4 text-white font-semibold text-center"
              >
                {{ chatBadge.unreadCount > 9 ? '9+' : chatBadge.unreadCount }}
              </span>
            </router-link>

            <!-- Notifications -->
            <div class="relative" ref="notificationsContainer">
              <button
                @click="showNotifications = !showNotifications"
                type="button"
                title="Notifications"
                :aria-label="unreadNotificationCount > 0 ? `Notifications, ${unreadNotificationCount} new` : 'Notifications'"
                :aria-expanded="showNotifications"
                class="relative p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
              >
                <svg class="w-6 h-6 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                </svg>
                <span
                  v-if="unreadNotificationCount > 0"
                  class="absolute top-0.5 right-0.5 min-w-[16px] h-4 px-1 bg-red-500 rounded-full text-[10px] leading-4 text-white font-semibold text-center"
                >
                  {{ unreadNotificationCount > 9 ? '9+' : unreadNotificationCount }}
                </span>
              </button>

              <NotificationPanel
                v-if="showNotifications"
                @unread-change="unreadNotificationCount = $event"
                @navigate="showNotifications = false"
              />
            </div>

            <!-- User Profile -->
            <div v-if="userRole === 'student' || userRole === 'teacher' || userRole === 'hod'" ref="profileDropdownRef" class="relative">
              <button
                @click="showProfileDropdown = !showProfileDropdown"
                class="flex items-center space-x-2 hover:opacity-80 transition-opacity"
                :aria-expanded="showProfileDropdown"
                aria-haspopup="menu"
              >
                <div class="w-10 h-10 rounded-full overflow-hidden bg-indigo-600 flex items-center justify-center text-white font-semibold flex-shrink-0">
                  <img v-if="userPhotoUrl" :src="resolveAssetUrl(userPhotoUrl)" alt="" class="w-full h-full object-cover">
                  <span v-else>{{ userInitials }}</span>
                </div>
                <div class="hidden md:block text-left">
                  <p class="text-sm font-medium text-gray-900 dark:text-white">{{ userName }}</p>
                  <p class="text-xs text-gray-500 dark:text-gray-400">{{ roleName }}</p>
                </div>
                <svg class="w-4 h-4 text-gray-400 hidden md:block transition-transform" :class="{ 'rotate-180': showProfileDropdown }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>

              <div
                v-if="showProfileDropdown"
                role="menu"
                class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 py-1.5 z-50"
              >
                <div class="px-4 py-2.5 border-b border-gray-100 dark:border-gray-700">
                  <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ userName }}</p>
                  <p class="text-xs text-gray-500 dark:text-gray-400">{{ roleName }}</p>
                </div>
                <!-- A student's photo is admin/HOD-managed (it appears on official report
                     cards), not self-service - so this entry (which opens the photo section of
                     ProfileSettingsModal) is hidden for students; only Change Password remains. -->
                <button
                  v-if="userRole !== 'student'"
                  role="menuitem"
                  @click="openProfileSection('photo')"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                  </svg>
                  Profile
                </button>
                <button
                  role="menuitem"
                  @click="reading.open = true; showProfileDropdown = false"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <span class="w-4 text-center text-[13px] leading-none font-bold text-gray-500 dark:text-gray-300 flex-shrink-0" aria-hidden="true">Aa</span>
                  <span class="min-w-0"><span class="block">Easy reading</span><span class="block text-[11px] text-gray-500 dark:text-gray-400">Larger text, stronger contrast</span></span>
                </button>
                <button
                  role="menuitem"
                  @click="openProfileSection('password')"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 10-8 0v4h8z"></path>
                  </svg>
                  Change Password
                </button>
                <a
                  role="menuitem"
                  href="/guide"
                  target="_blank"
                  rel="noopener"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                  </svg>
                  User guide
                </a>
                <a
                  role="menuitem"
                  :href="`mailto:${SUPPORT_EMAIL}`"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                  </svg>
                  <span class="min-w-0"><span class="block">Email support</span><span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ SUPPORT_EMAIL }}</span></span>
                </a>
                <!-- Anonymous feedback about Tusome -->
                <a
                  role="menuitem"
                  href="/feedback"
                  target="_blank"
                  rel="noopener"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path>
                  </svg>
                  <span class="min-w-0"><span class="block">Give feedback</span><span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">Anonymous - 2 minutes</span></span>
                </a>
                <!-- Privacy policy, and Report a concern - goes to the Tusome team at once -->
                <a
                  role="menuitem"
                  href="/privacy#report"
                  target="_blank"
                  rel="noopener"
                  class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                  </svg>
                  <span class="min-w-0"><span class="block">Privacy &amp; report a concern</span><span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">Goes straight to the Tusome team</span></span>
                </a>
                <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                <button
                  role="menuitem"
                  @click="handleLogout"
                  class="w-full text-left px-4 py-2 text-sm text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-900/20 flex items-center gap-2.5 transition-colors"
                >
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                  </svg>
                  Logout
                </button>
              </div>
            </div>
            <div v-else class="flex items-center space-x-3">
              <div class="w-10 h-10 rounded-full overflow-hidden bg-indigo-600 flex items-center justify-center text-white font-semibold flex-shrink-0">
                <img v-if="userPhotoUrl" :src="resolveAssetUrl(userPhotoUrl)" alt="" class="w-full h-full object-cover">
                <span v-else>{{ userInitials }}</span>
              </div>
              <div class="hidden md:block">
                <p class="text-sm font-medium text-gray-900 dark:text-white">{{ userName }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ roleName }}</p>
              </div>
            </div>
          </div>
  <CommandPalette v-if="hubs.length" :groups="paletteGroups" :icons="iconMap" :role="menuRole" :actions="paletteActions" />
  </div>
      </header>

      <!-- Students on a phone: the places they go most, one thumb-tap away at the bottom of the
       screen; "More" opens the full menu. Hidden while reading (the reader has its own controls). -->
  <nav
    v-if="showStudentTabs"
    class="lg:hidden print:hidden fixed bottom-0 inset-x-0 z-40 bg-indigo-800 dark:bg-indigo-900 border-t border-indigo-900 shadow-[0_-4px_14px_-6px_rgba(12,24,66,0.45)] pb-[env(safe-area-inset-bottom)]"
    aria-label="Main"
  >
    <div class="grid grid-cols-5">
      <RouterLink
        v-for="tab in STUDENT_TABS"
        :key="tab.path"
        :to="tab.path"
        class="relative flex flex-col items-center justify-center gap-0.5 py-2 text-[10px] font-semibold"
        :class="isActive(tab.path) || tab.also.some(p => isActive(p)) ? 'text-gold-400' : 'text-white/80'"
      >
        <span v-if="isActive(tab.path) || tab.also.some(p => isActive(p))" class="absolute top-0 inset-x-5 h-1 rounded-b-full bg-gold-400"></span>
        <component :is="iconMap[tab.icon]" class="w-5 h-5" />
        {{ tab.label }}
        <span v-if="tab.path === '/student/chat' && chatBadge.unreadCount > 0" class="absolute top-1 right-[calc(50%-1.25rem)] min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] leading-4 text-center">{{ chatBadge.unreadCount > 9 ? '9+' : chatBadge.unreadCount }}</span>
        <span v-else-if="badgeFor(tab.path)" class="absolute top-1 right-[calc(50%-1.25rem)] min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] leading-4 text-center">{{ badgeFor(tab.path) > 9 ? '9+' : badgeFor(tab.path) }}</span>
      </RouterLink>
      <button type="button" class="flex flex-col items-center justify-center gap-0.5 py-2 text-[10px] font-semibold text-white/80" aria-label="Open the full menu" @click="sidebarOpen = true">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
        More
      </button>
    </div>
  </nav>

      <ProfileSettingsModal v-if="showProfileModal" :focus-section="profileModalFocusSection" @close="showProfileModal = false" />

      <!-- Page Content -->
      <!-- No network: say so, and (students) point at what still works -->
      <div v-if="!offline.online && !shouldHideAppChrome && !isFullScreenChat" class="flex items-center justify-center gap-2 px-4 py-1.5 bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-100 text-xs font-medium">
        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728M5.636 18.364a9 9 0 010-12.728M3 3l18 18" /></svg>
        <span>You're offline<template v-if="authStore.userRole === 'student'"> - your saved eNotes still open.</template></span>
        <router-link v-if="authStore.userRole === 'student' && route.path !== '/student/downloads'" to="/student/downloads" class="underline font-semibold">Downloads</router-link>
      </div>
      <div v-else-if="offline.pending > 0 && authStore.userRole === 'student' && !shouldHideAppChrome && !isFullScreenChat" class="px-4 py-1 text-center bg-indigo-50 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-200 text-[11px]">
        Sending {{ offline.pending }} {{ offline.pending === 1 ? 'change' : 'changes' }} you made offline…
      </div>

      <!-- The pages of the hub you are in, as tabs (data/navHubs.ts). Stays under the top bar while
           scrolling; at the very top once the top bar has slid away. -->
      <nav
        v-if="currentHub && hubTabs.length > 1 && !shouldHideAppChrome && !isFullScreenChat && !isImmersiveReader && !tabsInTopBar"
        ref="hubNavEl"
        class="hub-tabs print:hidden sticky z-30 border-b border-indigo-100 bg-white/95 backdrop-blur dark:bg-gray-900/95 dark:border-gray-800 transition-[top] duration-300"
        :style="{ top: headerIsHidden ? '0px' : `${headerHeight}px` }"
        :aria-label="`${currentHub.label} pages`"
      >
        <div class="flex items-center">
        <div ref="hubTabsEl" class="hub-tabs-scroll flex-1 min-w-0 font-nav flex items-center gap-2 overflow-x-auto px-4 sm:px-6 py-2.5" :class="{ 'hub-tabs-few': hubTabs.length <= 3 }">
          <router-link
            v-for="tab in hubTabs"
            :key="tab.path"
            :to="tab.path"
            class="hub-tab"
            :class="tab.path === openTabPath ? 'hub-tab-on' : (openTabPath ? 'hub-tab-dim' : '')"
            :aria-current="tab.path === openTabPath ? 'page' : undefined"
          >
            <component :is="iconMap[tab.icon]" class="w-4 h-4 flex-shrink-0" />
            <span>{{ tab.label }}</span>
            <span v-if="badgeFor(tab.path)" class="min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-semibold leading-[18px] text-center">{{ badgeFor(tab.path) > 9 ? '9+' : badgeFor(tab.path) }}</span>
          </router-link>
        </div>
        <!-- A page can put its own buttons at the far right of the tabs (Teleport to #hub-tabs-end),
             e.g. the eNote builder's "Show bar" -->
        <div id="hub-tabs-end" class="flex-shrink-0 flex items-center gap-2 pr-4 sm:pr-6 empty:hidden"></div>
        </div>
      </nav>

      <main class="flex-1 print:!p-0" :class="[shouldHideAppChrome || isFullScreenChat ? 'p-0' : (isImmersiveReader ? 'p-0 lg:p-2' : 'p-4 sm:p-6'), showStudentTabs ? 'pb-24 lg:pb-6' : '', route.name === 'ENoteBuilder' && tabsInTopBar ? '!pt-0' : '', route.path.includes('/ict-lab') ? 'ict-lab-page' : '']">
        <!-- A visitor in the demo school (the website's "Try Tusome") -->
        <div v-if="inDemo" class="print:hidden mb-4 rounded-2xl border border-gold-300 bg-gold-50 dark:bg-gold-400/10 dark:border-gold-400/30 px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-800 dark:text-gray-100">
          <span class="flex-1 min-w-[14rem]"><b>You're in the Tusome demo school.</b> The learners and teachers are made up, and anything you change is wiped at the end of the week.</span>
          <a href="/#demo" class="font-semibold text-indigo-800 dark:text-indigo-200 hover:underline">Get Tusome for your school</a>
          <button type="button" class="px-3 py-1.5 rounded-lg bg-indigo-900 text-white text-xs font-semibold hover:bg-indigo-800" @click="leaveDemo">Leave the demo</button>
        </div>
        <!-- A grayed learner (finished S.4/S.6, or left): they read their old work but hand in nothing -->
        <div v-if="authStore.user?.role === 'student' && authStore.user?.standing && authStore.user.standing !== 'active'" class="print:hidden mb-4 rounded-2xl border border-gray-300 bg-gray-100 dark:bg-gray-800 dark:border-gray-600 px-4 py-3 text-sm text-gray-700 dark:text-gray-200" role="status">
          <b class="text-gray-900 dark:text-white">Read-only account.</b>
          {{ authStore.user.read_only_reason || 'You can open all your work, but you cannot hand in or change anything.' }}
        </div>
        <router-view />
      </main>
    </div>

    <!-- The same "Message the super admin" when the menu is out of sight (phones): a slim tab on the
         edge of the screen, so it never sits on top of what is being read -->
    <RouterLink
      v-if="showSuperAdminButton"
      :to="`/${authStore.userRole}/chat?to=super_admin`"
      class="print:hidden fixed z-30 left-0 bottom-24 lg:bottom-6 w-6 h-12 rounded-r-xl bg-indigo-700/90 hover:bg-indigo-800 text-white shadow-lg shadow-indigo-900/30 flex items-center justify-center transition-colors duration-200"
      title="Message the super admin"
      aria-label="Message the super admin"
    >
      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 1.5-4.5A8 8 0 1 1 8.5 19.4L4 20Z" />
      </svg>
    </RouterLink>

    <!-- Install Tusome as an app (Android: the browser's own dialog; iPhone/iPad: Safari's steps) -->
    <div
      v-if="showInstallCard && !labAlert && !shouldHideAppChrome"
      class="fixed z-[9997] right-4 left-4 sm:left-auto sm:w-96 bottom-24 lg:bottom-6 bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-indigo-200 dark:ring-indigo-800 p-4"
    >
      <div class="flex items-start gap-3">
        <img src="/pwa-192x192.png" alt="" class="w-10 h-10 rounded-xl flex-shrink-0" />
        <div class="min-w-0 flex-1">
          <template v-if="iosDevice">
            <p class="text-sm font-bold text-gray-900 dark:text-white">Add Tusome to your Home Screen</p>
            <ol class="text-sm text-gray-600 dark:text-gray-300 mt-1 space-y-0.5 list-decimal list-inside">
              <li>Tap <span class="inline-flex items-center align-middle mx-0.5"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0-12l-4 4m4-4l4 4M6 11H5a2 2 0 00-2 2v6a2 2 0 002 2h14a2 2 0 002-2v-6a2 2 0 00-2-2h-1" /></svg></span> Share in Safari {{ ipadDevice ? '(top right)' : '(bottom bar)' }}</li>
              <li>Choose <strong>Add to Home Screen</strong>, then <strong>Add</strong></li>
              <li>Open Tusome from its new icon</li>
            </ol>
            <p class="text-[11px] text-gray-400 mt-1">It opens full screen, updates by itself, and can send you notifications.</p>
            <div class="flex gap-2 mt-3">
              <button type="button" @click="dismissInstallCard" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">Got it</button>
            </div>
          </template>
          <template v-else>
            <p class="text-sm font-bold text-gray-900 dark:text-white">Install the Tusome app</p>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-0.5">Open Tusome from your home screen like any other app - full screen, always up to date, with notifications.</p>
            <div class="flex gap-2 mt-3">
              <button type="button" @click="installApp" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">Install</button>
              <button type="button" @click="dismissInstallCard" class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Not now</button>
            </div>
          </template>
        </div>
        <button type="button" @click="dismissInstallCard" aria-label="Close" class="w-7 h-7 -mt-1 -mr-1 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
      </div>
    </div>

    <!-- Ask (once) to turn on browser notifications for this device -->
    <div
      v-if="showPushPrompt && !showInstallCard && !labAlert && !shouldHideAppChrome"
      class="fixed z-[9997] right-4 left-4 sm:left-auto sm:w-96 bottom-24 lg:bottom-6 bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-indigo-200 dark:ring-indigo-800 p-4"
    >
      <div class="flex items-start gap-3">
        <span class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center flex-shrink-0">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
        </span>
        <div class="min-w-0 flex-1">
          <p class="text-sm font-bold text-gray-900 dark:text-white">Turn on notifications</p>
          <p class="text-sm text-gray-600 dark:text-gray-300 mt-0.5">Get alerts for new practicals, assessments, notes and marks on this device - even when Tusome is closed.</p>
          <div class="flex gap-2 mt-3">
            <button type="button" :disabled="enablingPush" @click="turnOnPush" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-60">{{ enablingPush ? 'Turning on...' : 'Turn on' }}</button>
            <button type="button" @click="dismissPushPrompt" class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Not now</button>
          </div>
        </div>
      </div>
    </div>

    <!-- New Virtual Lab practical published to the student's class -->
    <transition enter-from-class="opacity-0 translate-y-3" enter-active-class="transition duration-300" leave-to-class="opacity-0 translate-y-3" leave-active-class="transition duration-200">
      <div
        v-if="labAlert && !shouldHideAppChrome"
        role="alert"
        class="fixed z-[9998] right-4 left-4 sm:left-auto sm:w-96 bottom-24 lg:bottom-6 bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-violet-200 dark:ring-violet-800 p-4"
      >
        <div class="flex items-start gap-3">
          <span class="w-10 h-10 rounded-xl bg-violet-600 text-white flex items-center justify-center flex-shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v6.5L4.5 18A2 2 0 006.3 21h11.4a2 2 0 001.8-3L15 9.5V3M8 3h8M7 15h10" /></svg>
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-gray-900 dark:text-white">{{ labAlert.title }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-0.5">{{ labAlert.message }}</p>
            <div class="flex gap-2 mt-3">
              <button type="button" @click="openLabAlert" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-violet-600 text-white hover:bg-violet-700">Open practical</button>
              <button type="button" @click="labAlert = null" class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">Later</button>
            </div>
          </div>
          <button type="button" @click="labAlert = null" aria-label="Close" class="w-7 h-7 -mt-1 -mr-1 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">✕</button>
        </div>
      </div>
    </transition>
  </div>
</template>

<script setup lang="ts">
import { useReadingStore } from '@/stores/reading'
import ReadingDialog from '@/components/common/ReadingDialog.vue'
import { useModuleUse } from '@/composables/useModuleUse'
import { usePersistedRef } from '@/composables/usePersistedRef'
import { readerChromeHidden } from '@/composables/useReaderChrome'
import { usePublicationsAccess } from '@/composables/usePublicationsAccess'
import { tusomeAiEnabled } from '@/utils/tusomeAi'
import { useReportCardAccess } from '@/composables/useReportCardAccess'
import { useClassTeacherAccess } from '@/composables/useClassTeacherAccess'
import Wordmark from '@/components/brand/Wordmark.vue'
import { SUPPORT_EMAIL } from '@/data/site'
import { ref, computed, onMounted, onBeforeUnmount, watch, watchEffect, nextTick } from 'vue'
import { HUBS, type Hub, type HubTab } from '@/data/navHubs'
import { appSidebarRequests } from '@/utils/appSidebar'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import { useAuthStore } from '../stores/auth'
import { useThemeStore } from '../stores/theme'
import { useChatBadgeStore } from '../stores/chatBadge'
import { useReadModeStore } from '../stores/readMode'
import ProfileSettingsModal from '../components/profile/ProfileSettingsModal.vue'
import NotificationPanel from '../components/notifications/NotificationPanel.vue'
import AssistantPanel from '../components/help/AssistantPanel.vue'
import GlobalSearchBar from '../components/search/GlobalSearchBar.vue'
import { consoleOf } from '@/utils/role'
import { activeTabPath } from '@/utils/activeTab'
import CommandPalette, { type PaletteAction } from '../components/common/CommandPalette.vue'
import { resolveAssetUrl } from '@/utils/url'
import { offline } from '@/utils/offline/enotes'
import { pushSupported, pushPermission, pushAvailable, enablePush, syncPush } from '@/utils/push'
import { useToastStore } from '@/stores/toast'
import { isIos, isIpad, isStandalone, installed, installPromptAvailable, promptInstall } from '@/utils/install'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const toast = useToastStore()
const themeStore = useThemeStore()
const reading = useReadingStore()
const chatBadge = useChatBadgeStore()
const readModeStore = useReadModeStore()

// Sidebar starts open on desktop (>=1024px, Tailwind's `lg` breakpoint) and closed on
// mobile/tablet, where it behaves as an overlay (see the `lg:ml-64` / backdrop below)
// instead of pushing content into an already-narrow viewport.
const DESKTOP_BREAKPOINT = 1024
const sidebarOpen = ref(typeof window !== 'undefined' ? window.innerWidth >= DESKTOP_BREAKPOINT : true)
const showRoleSwitcher = ref(false)

// Collapsible sidebar (desktop only): stays exactly as the user left it - expanded or icon-only
// rail - until they click the collapse arrow, rather than auto-collapsing after a hover timeout.
// While collapsed, each nav item's native `title` attribute (set below) shows its label on hover.
const sidebarCollapsed = ref(false)

const isIconOnly = computed(() => sidebarCollapsed.value)

// The eNotes reader (ENotePreview.vue) is its own full-bleed, full-height page - it already
// renders its own header and manages its own viewport height. Below `lg` there's no room to
// spare for this shell's own sticky header + `<main>` padding on top of that, so both are
// dropped on mobile/tablet for routes that opt in, letting the reader claim the whole screen
// instead of being squeezed into whatever's left over.
const isImmersiveReader = computed(() => !!route.meta.immersiveReader)

// Read Mode (a full-screen focus mode either reader can toggle, on top of just being an immersive
// route) needs the app shell's own chrome gone entirely - on *every* breakpoint, not just
// mobile/tablet like isImmersiveReader's own default behavior above, since desktop is a
// first-class target for Read Mode too. Based purely on the shared store (not on route meta like
// isImmersiveReader above) since LibraryPdfViewer's Read Mode is a modal, not a routed page - its
// route never carries immersiveReader meta, even though it should hide the shell's chrome the
// same way eNotes' Read Mode does.
const shouldHideAppChrome = computed(() => readModeStore.isActive)
// "Message the super admin" is in the menu for students and teachers (not in the demo school). When
// the menu is out of sight it is a slim tab on the screen's edge (not on the chat, or in a reader).
const canMessageSuperAdmin = computed(() =>
  ['student', 'teacher'].includes(String(authStore.userRole)) &&
  !(() => { try { return localStorage.getItem('tusome_demo') === '1' } catch { return false } })())
const showSuperAdminButton = computed(() =>
  canMessageSuperAdmin.value && !sidebarOpen.value &&
  !isFullScreenChat.value && !isImmersiveReader.value && !shouldHideAppChrome.value &&
  // not over Tusome AI's own page (pages/TusomeAi.vue), whose controls sit in that corner
  !/\/ai$/.test(route.path))

// Chat runs full screen like WhatsApp Web (route meta fullScreenChat): no top bar or tabs, and the
// menu stays closed - on desktop too - until the chat's own menu button asks for it
// (utils/appSidebar), then slides in over the chat instead of pushing it aside.
const isFullScreenChat = computed(() => !!route.meta.fullScreenChat)
// On a laptop or bigger the chat keeps Tusome's menu as its icon rail, as Tusome AI's page does
// (folded on the way in, put back on the way out); on phones and tablets the menu still slides in
// over the chat from its menu button.
const isDesktop = ref(typeof window !== 'undefined' ? window.innerWidth >= DESKTOP_BREAKPOINT : true)
const chatOverlay = computed(() => isFullScreenChat.value && !isDesktop.value)

// Pixel offset for the collapse-arrow button: it sits centered on the sidebar's right edge,
// which is 12px (the `lg:left-3` inset) plus the sidebar's own width - since the button is 24px
// wide, centering it there means its own `left` equals the width exactly (the two 12s cancel).
const sidebarToggleLeftPx = computed(() => (isIconOnly.value ? 64 : 224))

const applyResponsiveSidebar = () => {
  isDesktop.value = window.innerWidth >= DESKTOP_BREAKPOINT
  sidebarOpen.value = !chatOverlay.value && isDesktop.value
  if (!sidebarOpen.value) {
    // Mobile's sidebar is a manually-toggled full-width overlay - the collapsed icon-only rail
    // is a desktop-only affordance, so drop any collapsed state left over from a resize.
    sidebarCollapsed.value = false
  }
}

// Entering chat hides the menu; leaving it restores the usual open-on-desktop menu
watch(isFullScreenChat, () => applyResponsiveSidebar(), { immediate: true })
// Tusome AI's page (pages/TusomeAi.vue) and the chat fold the menu to its icon rail, giving them
// the room; leaving puts the menu back as it was. The collapse arrow still works while there.
let collapsedBeforeAi: boolean | null = null
watch(() => /\/ai$/.test(route.path) || isFullScreenChat.value, (onAi) => {
  if (onAi && collapsedBeforeAi === null) {
    collapsedBeforeAi = sidebarCollapsed.value
    if (window.innerWidth >= DESKTOP_BREAKPOINT) sidebarCollapsed.value = true
  } else if (!onAi && collapsedBeforeAi !== null) {
    sidebarCollapsed.value = collapsedBeforeAi
    collapsedBeforeAi = null
  }
}, { immediate: true })
// The chat's menu button
watch(appSidebarRequests, () => { sidebarOpen.value = true })
// Picking something from the menu over a chat closes it again
watch(() => route.fullPath, () => { if (chatOverlay.value) sidebarOpen.value = false })

// Top bar hide-on-scroll: hidden while scrolling down past a small threshold, shown again on
// any scroll up or near the top - mirrors the Landing page header behaviour.
const HEADER_SHOW_THRESHOLD_PX = 80
const headerHidden = ref(false)
const writerChromeHidden = ref(false)
const headerIsHidden = computed(() => headerHidden.value || writerChromeHidden.value)
let lastScrollY = typeof window !== 'undefined' ? window.scrollY : 0

const handleHeaderScroll = () => {
  const currentY = window.scrollY
  if (currentY < HEADER_SHOW_THRESHOLD_PX) {
    headerHidden.value = false
  } else if (currentY > lastScrollY) {
    headerHidden.value = true
  } else if (currentY < lastScrollY) {
    headerHidden.value = false
  }
  lastScrollY = currentY
}

const WRITER_SIDEBAR_HIDE_DELAY_MS = 60_000
let writerSidebarHideTimer: number | null = null
let sidebarBeforeWriterMode: boolean | null = null
let sidebarClosedByWriterMode = false
let changingSidebarForWriterMode = false

const isWriterPage = computed(() => route.name === 'ENoteBuilder')
const clearWriterSidebarHideTimer = () => {
  if (writerSidebarHideTimer !== null) {
    window.clearTimeout(writerSidebarHideTimer)
    writerSidebarHideTimer = null
  }
}

const showWriterNavigation = () => {
  writerChromeHidden.value = false
  headerHidden.value = false
}

watch(isWriterPage, (isWriter, wasWriter) => {
  if (isWriter && !wasWriter) {
    writerChromeHidden.value = false
    sidebarBeforeWriterMode = sidebarOpen.value
    sidebarClosedByWriterMode = false
    return
  }

  if (!isWriter && wasWriter) {
    writerChromeHidden.value = false
    clearWriterSidebarHideTimer()
    if (sidebarClosedByWriterMode && !sidebarOpen.value && sidebarBeforeWriterMode !== null) {
      changingSidebarForWriterMode = true
      sidebarOpen.value = sidebarBeforeWriterMode
      changingSidebarForWriterMode = false
    }
    sidebarBeforeWriterMode = null
    sidebarClosedByWriterMode = false
  }
}, { immediate: true })

watch(sidebarOpen, () => {
  if (isWriterPage.value && !changingSidebarForWriterMode) sidebarClosedByWriterMode = false
}, { flush: 'sync' })

const handleWriterEditorInput = (event: Event) => {
  if (!isWriterPage.value) return
  const target = event.target
  if (!(target instanceof HTMLElement) || !target.closest('.ck-editor__editable')) return

  writerChromeHidden.value = true
  if (writerSidebarHideTimer !== null) return

  writerSidebarHideTimer = window.setTimeout(() => {
    writerSidebarHideTimer = null
    if (!isWriterPage.value || window.innerWidth < DESKTOP_BREAKPOINT || !sidebarOpen.value) return

    changingSidebarForWriterMode = true
    sidebarOpen.value = false
    changingSidebarForWriterMode = false
    sidebarClosedByWriterMode = true
  }, WRITER_SIDEBAR_HIDE_DELAY_MS)
}

// Presence heartbeat: while any authenticated page (not just chat) is open, periodically tell
// the backend this user is active - lets chat show an online dot for everyone,
// not just people currently viewing the chat screen itself.
const PRESENCE_PING_INTERVAL_MS = 30000
let presenceTimer: ReturnType<typeof setInterval> | null = null

const sendPresencePing = () => {
  const use = moduleUse.take()
  axios.post('/api/presence/ping', use.length ? { use } : undefined).catch(() => {
    moduleUse.putBack(use)
    // Best-effort - a missed heartbeat just means this user briefly shows as offline.
  })
}

// Notification bell: poll the unread count in the background so the badge stays current even
// while the dropdown itself is closed; the dropdown (NotificationPanel) fetches the full list
// only when opened.
const NOTIFICATIONS_POLL_INTERVAL_MS = 30000
const unreadNotificationCount = ref(0)
const showNotifications = ref(false)
const showHelp = ref(false)
const notificationsContainer = ref<HTMLElement | null>(null)
let notificationsTimer: ReturnType<typeof setInterval> | null = null

// A student's red count on Assessments: work open now that they have not started yet. Checked
// with the notifications, and again on every page change (so it drops once they hand one in).
const newAssessmentCount = ref(0)
const fetchNewAssessmentCount = () => {
  if (menuRole.value !== 'student') return
  axios.get('/api/student/assignments/new-count')
    .then(res => { newAssessmentCount.value = Number(res.data.data?.count) || 0 })
    .catch(() => {
      // Best-effort - the count just stays at its last known value.
    })
}
watch(() => route.path, fetchNewAssessmentCount)
const badgeFor = (path: string) => (path === '/student/assignments' ? newAssessmentCount.value : path === '/admin/messages' ? chatBadge.unreadCount : 0)

let notificationsCheckedAt = 0
const fetchUnreadNotificationCount = () => {
  notificationsCheckedAt = Date.now()
  fetchNewAssessmentCount()
  axios.get('/api/notifications/unread-count')
    .then(res => {
      const count = res.data.data.count
      const grew = count > unreadNotificationCount.value || !labAlertChecked
      unreadNotificationCount.value = count
      if (grew && count > 0) checkLabAlert()
    })
    .catch(() => {
      // Best-effort - the badge just stays at its last known value.
    })
}

// Not asked while the tab is hidden (nobody sees the badge); asked again on coming back to it
const pollNotifications = () => {
  if (document.visibilityState === 'visible') fetchUnreadNotificationCount()
}
const onNotificationsVisible = () => {
  if (Date.now() - notificationsCheckedAt > NOTIFICATIONS_POLL_INTERVAL_MS / 3) pollNotifications()
}

// Pop-up alert when a Virtual Lab practical is published to a student's class: each unread
// 'new_virtual_lab' notification pops up once (remembered per browser); it stays in the bell
// list until read either way.
interface LabAlert { id: number; title: string; message: string; assignmentId: number }
const labAlert = ref<LabAlert | null>(null)
let labAlertChecked = false
const LAB_ALERTS_KEY = 'espace_lab_alerts_shown'
const shownLabAlerts = (): number[] => {
  try { return JSON.parse(localStorage.getItem(LAB_ALERTS_KEY) || '[]') } catch { return [] }
}
const checkLabAlert = () => {
  if (authStore.userRole !== 'student') return
  labAlertChecked = true
  axios.get('/api/notifications', { params: { unread_only: '1', limit: 20 } })
    .then(res => {
      const list = res.data.data?.notifications ?? res.data.data ?? []
      const shown = shownLabAlerts()
      const next = (Array.isArray(list) ? list : []).find((n: any) => n.type === 'new_virtual_lab' && !shown.includes(Number(n.id)))
      if (!next) return
      const data = typeof next.data === 'string' ? JSON.parse(next.data) : (next.data || {})
      labAlert.value = { id: Number(next.id), title: next.title, message: next.message, assignmentId: Number(data.assignment_id) }
      try { localStorage.setItem(LAB_ALERTS_KEY, JSON.stringify([...shown, Number(next.id)].slice(-200))) } catch { /* private mode */ }
    })
    .catch(() => { /* best-effort */ })
}
const openLabAlert = () => {
  const a = labAlert.value
  if (!a) return
  labAlert.value = null
  axios.put(`/api/notifications/${a.id}/read`)
    .then(() => { unreadNotificationCount.value = Math.max(0, unreadNotificationCount.value - 1) })
    .catch(() => { /* best-effort */ })
  router.push(`/student/virtual-lab/${a.assignmentId}`)
}

const handleOutsideNotificationClick = (event: MouseEvent) => {
  if (showNotifications.value && notificationsContainer.value && !notificationsContainer.value.contains(event.target as Node)) {
    showNotifications.value = false
  }
}

const profileDropdownRef = ref<HTMLElement | null>(null)
const handleOutsideProfileDropdownClick = (event: MouseEvent) => {
  if (showProfileDropdown.value && profileDropdownRef.value && !profileDropdownRef.value.contains(event.target as Node)) {
    showProfileDropdown.value = false
  }
}

// Messages badge (header chat icon): backed by the shared chatBadge store (see
// stores/chatBadge.ts) rather than local state, so a chat page can force an immediate refresh
// right after marking a conversation read instead of the badge sitting stale until the next
// poll tick. Only student/teacher are real chat participants with a personal unread count -
// HOD/admin only ever get read-only department/school-wide monitoring access to chat, so
// there's no "unread for me" concept to show a badge for (the store's refresh() is a no-op for
// those roles).
const MESSAGES_POLL_INTERVAL_MS = 30000
let messagesTimer: ReturnType<typeof setInterval> | null = null

onMounted(() => {
  window.addEventListener('resize', applyResponsiveSidebar)
  window.addEventListener('scroll', handleHeaderScroll, { passive: true })
  document.addEventListener('input', handleWriterEditorInput, true)
  sendPresencePing()
  presenceTimer = setInterval(sendPresencePing, PRESENCE_PING_INTERVAL_MS)

  fetchUnreadNotificationCount()
  notificationsTimer = setInterval(pollNotifications, NOTIFICATIONS_POLL_INTERVAL_MS)
  document.addEventListener('visibilitychange', onNotificationsVisible)
  document.addEventListener('mousedown', handleOutsideNotificationClick)
  document.addEventListener('mousedown', handleOutsideProfileDropdownClick)

  chatBadge.refresh()
  messagesTimer = setInterval(() => chatBadge.refresh(), MESSAGES_POLL_INTERVAL_MS)

  setupPushNotifications()
})

// --- Browser (Web Push) notifications - see utils/push.ts ---
// Students are asked once (again after 14 days if they chose "Not now"); a browser that already
// allowed them is re-registered for whoever signs in on it. Tapping a notification while Tusome is
// open routes this tab there (public/push-sw.js posts the url).
const PUSH_PROMPT_KEY = 'espace_push_prompt_dismissed_at'
const showPushPrompt = ref(false)
const enablingPush = ref(false)
const onSwMessage = (e: MessageEvent) => {
  if (e.data?.type === 'espace-open-url' && typeof e.data.url === 'string') {
    const u = new URL(e.data.url)
    if (u.origin === location.origin) router.push(u.pathname + u.search)
  }
}
const setupPushNotifications = async () => {
  if (!pushSupported()) return
  navigator.serviceWorker.addEventListener('message', onSwMessage)
  await syncPush()
  if (authStore.userRole !== 'student' || pushPermission() !== 'default') return
  let dismissedAt = 0
  try { dismissedAt = Number(localStorage.getItem(PUSH_PROMPT_KEY) || 0) } catch { /* private mode */ }
  if (Date.now() - dismissedAt < 14 * 24 * 3600 * 1000) return
  if (await pushAvailable()) showPushPrompt.value = true
}
const turnOnPush = async () => {
  enablingPush.value = true
  try {
    const on = await enablePush()
    showPushPrompt.value = false
    if (on) toast.success('Notifications are on for this device')
    else if (pushPermission() === 'denied') toast.info('Notifications are blocked - you can allow them in your browser\'s site settings')
  } catch {
    toast.error('Could not turn on notifications on this device')
  } finally {
    enablingPush.value = false
  }
}
const dismissPushPrompt = () => {
  showPushPrompt.value = false
  try { localStorage.setItem(PUSH_PROMPT_KEY, String(Date.now())) } catch { /* private mode */ }
}

// --- Install Tusome as an app - see utils/install.ts ---
// Offered to students in a browser tab (not once installed): on Android/Chrome when the browser
// says it can install, on iPhone/iPad always (Safari has no install dialog). "Not now" hides it for
// 14 days.
const INSTALL_CARD_KEY = 'espace_install_card_dismissed_at'
const iosDevice = isIos()
const ipadDevice = isIpad()
const installCardDismissed = ref((() => {
  try { return Date.now() - Number(localStorage.getItem(INSTALL_CARD_KEY) || 0) < 14 * 24 * 3600 * 1000 } catch { return false }
})())
const showInstallCard = computed(() =>
  authStore.userRole === 'student' && !installCardDismissed.value && !installed.value && !isStandalone()
  && (iosDevice || !!installPromptAvailable.value))
const dismissInstallCard = () => {
  installCardDismissed.value = true
  try { localStorage.setItem(INSTALL_CARD_KEY, String(Date.now())) } catch { /* private mode */ }
}
const installApp = async () => {
  const accepted = await promptInstall()
  if (accepted) toast.success('Tusome is installed - open it from your home screen')
  else dismissInstallCard()
}

onBeforeUnmount(() => {
  if (pushSupported()) navigator.serviceWorker.removeEventListener('message', onSwMessage)
  window.removeEventListener('resize', applyResponsiveSidebar)
  window.removeEventListener('scroll', handleHeaderScroll)
  document.removeEventListener('input', handleWriterEditorInput, true)
  clearWriterSidebarHideTimer()
  if (presenceTimer) clearInterval(presenceTimer)
  if (notificationsTimer) clearInterval(notificationsTimer)
  document.removeEventListener('visibilitychange', onNotificationsVisible)
  document.removeEventListener('mousedown', handleOutsideNotificationClick)
  document.removeEventListener('mousedown', handleOutsideProfileDropdownClick)
  if (messagesTimer) clearInterval(messagesTimer)
})
const isDarkMode = computed(() => themeStore.isDarkMode)

const userRole = computed(() => authStore.userRole || 'Guest')
// The role as people say it - 'HOD', 'Super admin', 'Teacher' - and under the logo, 'HOD console'
const roleName = computed(() => {
  const r = String(userRole.value)
  if (r === 'hod') return 'HOD'
  const name = r.replace(/_/g, ' ')
  return name.charAt(0).toUpperCase() + name.slice(1)
})
const mascotQuote = computed(() => (menuRole.value === 'admin' || menuRole.value === 'super_admin' ? '"Lead Today, Transform Tomorrow"' : '"Teach Today, Transform Tomorrow"'))
const mascotLine = computed(() => (menuRole.value === 'student' ? 'Learn · Practice · Excel' : menuRole.value === 'teacher' || menuRole.value === 'hod' ? 'Teach · Inspire · Excel' : 'Lead · Support · Excel'))
const consoleName = computed(() => (menuRole.value === 'student' ? 'Student portal' : `${roleName.value} console`))
const activeRole = computed(() => authStore.activeRole || authStore.userRole || 'Guest')
const hasDualRoles = computed(() => authStore.hasDualRoles)
const userName = computed(() => {
  const user = authStore.user as any
  return user?.first_name || user?.username || 'User'
})
const userInitials = computed(() => {
  const name = userName.value
  return name.split(' ').map((n: string) => n[0]).join('').toUpperCase().slice(0, 2)
})
const userPhotoUrl = computed(() => (authStore.user as any)?.profile_photo || null)

const showProfileModal = ref(false)
const showProfileDropdown = ref(false)
const profileModalFocusSection = ref<'photo' | 'password'>('photo')
const openProfileSection = (section: 'photo' | 'password') => {
  profileModalFocusSection.value = section
  showProfileModal.value = true
  showProfileDropdown.value = false
}

// "Log in as" (an admin looking through a student's, teacher's or HOD's account)
const impersonatedName = computed(() => {
  if (authStore.impersonator?.target_name) return authStore.impersonator.target_name
  const u: any = authStore.user
  const name = [u?.first_name, u?.last_name].filter(Boolean).join(' ')
  return name || u?.username || 'this user'
})
const impersonatedRole = computed(() => ({ student: 'student', teacher: 'teacher', hod: 'head of department' } as Record<string, string>)[String(authStore.user?.role)] || String(authStore.user?.role || ''))
const leavingImpersonation = ref(false)
const backToAdmin = async () => {
  leavingImpersonation.value = true
  await authStore.stopImpersonating()
}

// A demo visit (a school's private demo link, pages/DemoAccess.vue): the banner above every page, and the way back to the link
const inDemo = computed(() => !!authStore.user && (() => { try { return localStorage.getItem('tusome_demo') === '1' } catch { return false } })())
const leaveDemo = async () => {
  await authStore.logout()
  let back = '/'
  try { const t = localStorage.getItem('tusome_demo_link'); if (t) back = `/demo/${t}` } catch { /* private window */ }
  window.location.href = back
}

// The sidebar and the tabs at the top of each page come from data/navHubs.ts
const menuRole = computed(() => (authStore.userRole === 'super_admin' ? 'admin' : authStore.userRole || ''))
// What people use: counted here, sent with the heartbeat (and when the tab is closed or hidden)
const moduleUse = useModuleUse(() => menuRole.value, () => showHelp.value)
// Tusome AI link in the sidebar (all roles), named after the person's own assistant there.
const TUSOME_AI_ASSISTANTS: Record<string, string> = { student: 'Akili AI', teacher: 'Hekima AI', hod: 'Kiongozi AI', admin: 'Busara AI' }
const tusomeAiName = computed(() => TUSOME_AI_ASSISTANTS[menuRole.value] ?? 'Tusome AI')
const tusomeAiActive = computed(() => route.path === `/${menuRole.value}/ai`)
// Publications: A level students and GP teachers only
const publications = usePublicationsAccess()
watch(menuRole, r => publications.check(r), { immediate: true })
// Report cards: students and teachers only when the super admin has opened them
const reportCards = useReportCardAccess()
watch(menuRole, r => reportCards.check(r), { immediate: true })
// Stream chats: class teachers only
const classTeacher = useClassTeacherAccess()
watch([menuRole, () => authStore.userId], ([r, id]) => classTeacher.check(r, id), { immediate: true })
const visible = (tab: HubTab) => !tab.gate || (tab.gate === 'publications' && publications.allowed.value)
  || (tab.gate === 'report_cards' && reportCards.allowed.value)
  || (tab.gate === 'class_teacher' && classTeacher.allowed.value)
  || (tab.gate === 'super_admin' && authStore.userRole === 'super_admin')
  || (tab.gate === 'student_chat' && authStore.user?.can_use_chat !== false)
const visibleAlso = (path: string) =>
  (path !== '/student/classes' || authStore.user?.can_view_classmates !== false)
  && (path !== '/student/study-groups' || authStore.user?.can_view_classmates !== false)
// the role's hubs, each with only the pages this user may open (a hub left empty is dropped)
const hubs = computed<Hub[]>(() => (HUBS[menuRole.value] || []).map(h => ({
  ...h,
  tabs: h.tabs.filter(visible),
  also: h.also?.filter(visibleAlso)
})).filter(h => h.tabs.length))
const inHub = (hub: Hub) => [...hub.tabs.map(t => t.path), ...(hub.also || [])].some(p => isActive(p))
const currentHub = computed(() => hubs.value.find(inHub) || null)
const hubTabs = computed(() => currentHub.value?.tabs || [])
// Teachers (who have no search box), students (away from their dashboard, which keeps the search
// box) and the eNote builder show the section tabs in the top bar (wide screens), not in a row of their own
const isWide = ref(typeof window === 'undefined' || window.innerWidth >= 768)
const onWideResize = () => { isWide.value = window.innerWidth >= 768 }
if (typeof window !== 'undefined') window.addEventListener('resize', onWideResize)
onBeforeUnmount(() => window.removeEventListener('resize', onWideResize))
const tabsInTopBar = computed(() => (route.name === 'ENoteBuilder' || authStore.userRole === 'teacher' || (authStore.userRole === 'student' && route.path !== '/student/dashboard')) && isWide.value && !!currentHub.value && hubTabs.value.length > 1)
const showSearchBox = computed(() =>
  (route.path === '/student/dashboard' || userRole.value === 'hod' || consoleOf(userRole.value) === 'admin') &&
  route.name !== 'ENoteBuilder' && !tabsInTopBar.value)
const hubActive = (hub: Hub) => currentHub.value?.key === hub.key
const hubBadge = (hub: Hub) => hub.tabs.reduce((n, t) => n + badgeFor(t.path), 0)

// The tab last opened in each hub, so the sidebar takes you back to it
const lastTab = usePersistedRef<Record<string, string>>('hub-last-tab', {})
const hubLink = (hub: Hub) => {
  const last = lastTab.value[`${menuRole.value}:${hub.key}`]
  return hub.tabs.some(t => t.path === last) ? last : hub.tabs[0].path
}
const hubTabsEl = ref<HTMLElement | null>(null)
const topTabsEl = ref<HTMLElement | null>(null)
// The tab that is lit: only the closest one to the open page
const openTabPath = computed(() => hubTabs.value.find(t => t.path === '/student/chat' && isActive(t.path))?.path
  ?? activeTabPath(route.path, hubTabs.value.map(t => t.path)))
watch(() => route.path, async () => {
  const hub = currentHub.value
  const tab = hub?.tabs.find(t => t.path === openTabPath.value)
  if (hub && tab) lastTab.value = { ...lastTab.value, [`${menuRole.value}:${hub.key}`]: tab.path }
  // on a phone the tabs scroll sideways: bring the open one into view
  await nextTick()
  for (const row of [hubTabsEl.value, topTabsEl.value]) {
    row?.querySelector('.hub-tab-on')?.scrollIntoView({ inline: 'center', block: 'nearest' })
  }
}, { immediate: true })

// The top bar's height, so the tab bar sits just beneath it
const headerEl = ref<HTMLElement | null>(null)
const headerHeight = ref(64)
let headerObserver: ResizeObserver | null = null
onMounted(() => {
  if (headerEl.value && typeof ResizeObserver !== 'undefined') {
    headerObserver = new ResizeObserver(() => { headerHeight.value = headerEl.value?.offsetHeight || 64 })
    headerObserver.observe(headerEl.value)
  }
})
onBeforeUnmount(() => headerObserver?.disconnect())

// How much of the top of the window the sticky bars cover right now (top bar, when showing, plus
// the hub tab bar), as --app-chrome-top: a page's own sticky bar (the marking tools) sits under it
const hubNavEl = ref<HTMLElement | null>(null)
watchEffect(() => {
  if (typeof document === 'undefined') return
  const top = (headerEl.value && !headerHidden.value ? headerHeight.value : 0) + (hubNavEl.value?.offsetHeight || 0)
  document.documentElement.style.setProperty('--app-chrome-top', `${top}px`)
})
onBeforeUnmount(() => document.documentElement.style.removeProperty('--app-chrome-top'))

// ---- Students' bottom tab bar on phones ----
const STUDENT_TABS = [
  { path: '/student/dashboard', label: 'Home', icon: 'DashboardIcon', also: ['/student/notices'] },
  { path: '/student/enotes', label: 'Learn', icon: 'NoteIcon', also: ['/student/library', '/student/videos', '/student/live-classes', '/student/my-notes', '/student/listen', '/student/revision', '/student/mistakes', '/student/challenge', '/student/made-by-us', '/student/exam-plan', '/student/helpers'] },
  { path: '/student/assignments', label: 'Work', icon: 'DocumentTextIcon', also: ['/student/itembank'] },
  { path: '/student/chat', label: 'Chats', icon: 'ChatIcon', also: ['/student/study-groups'] }
]
const showStudentTabs = computed(() => menuRole.value === 'student' && !shouldHideAppChrome.value && !isImmersiveReader.value && !isFullScreenChat.value)

// ---- The command palette (Ctrl/Cmd + K) ----
const paletteActions = computed<PaletteAction[]>(() => {
  const go = (path: string) => () => router.push(path)
  const common: PaletteAction[] = [{ label: themeStore.isDarkMode ? 'Switch to light mode' : 'Switch to dark mode', hint: 'Appearance', run: () => themeStore.toggleTheme() }, { label: 'Easy reading: larger text, stronger contrast', hint: 'Appearance', run: () => { reading.open = true } }, { label: 'Ask the Tusome Assistant', hint: 'How do I...', run: () => { showHelp.value = true } }]
  const byRole: Record<string, PaletteAction[]> = {
    student: [
      { label: 'Create a study group', hint: 'Chats', run: go('/student/chat?group=new') },
      { label: 'Download my summaries as PDF', hint: 'My summaries', run: go('/student/my-notes') }
    ],
    teacher: [
      { label: 'New assessment', hint: 'Assessments', run: go('/teacher/assignments/create') },
      { label: 'Plan my week', hint: 'My week', run: go('/teacher/planner') },
      { label: 'Copy a past term', hint: 'Assessments', run: go('/teacher/term-copy') }
    ],
    hod: [
      { label: 'Print the term report', hint: 'Term report', run: go('/hod/term-report') },
      { label: 'Who needs attention', hint: 'Early warning', run: go('/hod/early-warning') }
    ],
    admin: [
      { label: 'Finish setting up the school', hint: 'Dashboard checklist', run: go('/admin/dashboard') },
      { label: 'Add a student', hint: 'Students', run: go('/admin/students') },
      { label: 'Add a teacher', hint: 'Teachers', run: go('/admin/teachers') },
      { label: 'Post a notice', hint: 'Noticeboard', run: go('/admin/notices') }
    ]
  }
  return [...(byRole[menuRole.value] || []), ...common]
})

// The command palette lists every page, under its hub
const paletteGroups = computed(() => hubs.value.map(h => ({ key: h.key, name: h.label, items: h.tabs })))

function isActive(path: string): boolean {
  // Study groups are opened from inside Chats, so Chats stays lit there
  if (path === '/student/chat' && route.path === '/student/study-groups') return true
  return route.path === path || route.path.startsWith(path + '/')
}

function toggleTheme() {
  themeStore.toggleTheme()
}

async function handleLogout() {
  await authStore.logout()
  router.push('/login')
}

function switchToRole(role: string) {
  authStore.switchRole(role)
  showRoleSwitcher.value = false
  
  // Navigate to appropriate dashboard based on role
  if (role === 'hod') {
    router.push('/hod/dashboard')
  } else if (role === 'teacher') {
    router.push('/teacher/dashboard')
  }
}
</script>

<!-- Icon Components (simplified - in production use @heroicons/vue) -->
<script lang="ts">
import { h } from 'vue'

// Sidebar icons are resolved dynamically via item.icon (a string name) through iconMap below, so
// they can't be plain .vue SFCs or `template` strings - Vite ships Vue's runtime-only build, which
// has no in-browser template compiler, so a `{ template: '<svg>...' }` object silently renders
// nothing. Building each icon from h() instead sidesteps runtime compilation entirely.
type PathAttrs = string | Record<string, string>

function icon(paths: PathAttrs[], viewBox = '0 0 24 24') {
  return {
    render() {
      return h(
        'svg',
        { class: 'w-5 h-5', fill: 'none', stroke: 'currentColor', viewBox },
        paths.map((p) =>
          h(
            'path',
            typeof p === 'string'
              ? { 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-width': '2', d: p }
              : p
          )
        )
      )
    }
  }
}

const DashboardIcon = icon(['M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'])

const BookOpenIcon = icon(['M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'])

const DocumentTextIcon = icon(['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'])

const LibraryIcon = icon(['M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'])

const NoteIcon = icon(['M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'])

const QuestionMarkCircleIcon = icon(['M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'])

const PhoneIcon = icon(['M3 5a2 2 0 012-2h2.6a1 1 0 01.95.68l1.2 3.6a1 1 0 01-.5 1.2l-1.8.9a11 11 0 005.17 5.17l.9-1.8a1 1 0 011.2-.5l3.6 1.2a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.16 21 3 14.84 3 7.24V5z'])
const ChatIcon = icon(['M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'])

const ChartBarIcon = icon(['M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'])

const CogIcon = icon([
  'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
  'M15 12a3 3 0 11-6 0 3 3 0 016 0z'
])

const UsersIcon = icon(['M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'])

const VideoCameraIcon = icon(['M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z'])

const ChartIcon = icon(['M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'])

const TrophyIcon = icon(['M8 21h8m-4-4v4M6 4h12v3a6 6 0 01-12 0V4zM6 4H3v1a4 4 0 004 4M18 4h3v1a4 4 0 01-4 4'])

const ComputerIcon = icon(['M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25'])
const FlaskIcon = icon(['M9.75 3v5.25L4.5 18a1.5 1.5 0 001.32 2.25h12.36A1.5 1.5 0 0019.5 18l-5.25-9.75V3M8.25 3h7.5M8.25 14.25h7.5'])

const AcademicCapIcon = icon([
  { d: 'M12 14l9-5-9-5-9 5 9 5z' },
  { d: 'M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z' },
  { 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-width': '2', d: 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222' }
])

const BookIcon = icon(['M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'])

const CheckCircleIcon = icon(['M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'])

const BriefcaseIcon = icon(['M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'])

const UserGroupIcon = icon(['M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'])

const BuildingOfficeIcon = icon(['M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'])

const BuildingLibraryIcon = icon(['M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'])

const CalendarIcon = icon(['M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'])

const CalendarDaysIcon = icon(['M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'])

const KeyIcon = icon(['M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z'])

const CloudArrowDownIcon = icon(['M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10'])
const CloudArrowUpIcon = icon(['M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12'])

const DocumentIcon = icon(['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'])

const TableCellsIcon = icon(['M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5M8.25 4.5v15M15.75 4.5v15'], '0 0 24 24')

const MegaphoneIcon = icon(['M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z'])

const ShieldIcon = icon(['M12 3l7 3v5c0 4.418-2.985 8.268-7 9.5C7.985 19.268 5 15.418 5 11V6l7-3z', 'M12 8v4m0 3h.01'])

const TargetIcon = icon(['M12 21a9 9 0 100-18 9 9 0 000 18z', 'M12 17a5 5 0 100-10 5 5 0 000 10z', 'M12 13a1 1 0 100-2 1 1 0 000 2z'])

const ClipboardListIcon = icon(['M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'])

const ChatQuestionIcon = icon(['M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01', 'M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'])

const BoltIcon = icon(['M13 10V3L4 14h7v7l9-11h-7z'])

const SpeakerIcon = icon(['M15.536 8.464a5 5 0 010 7.072M18.364 5.636a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z'])
const BulbIcon = icon(['M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z'])

const BellAlertIcon = icon(['M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'])

const NewspaperIcon = icon(['M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'])

const MapIcon = icon(['M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7'])

export { ShieldIcon, NewspaperIcon, MegaphoneIcon, TargetIcon, ClipboardListIcon, ChatQuestionIcon, BoltIcon, BulbIcon, SpeakerIcon, BellAlertIcon, MapIcon, DashboardIcon, BookOpenIcon, DocumentTextIcon, LibraryIcon, NoteIcon, QuestionMarkCircleIcon, ChatIcon, PhoneIcon, ChartBarIcon, CogIcon, UsersIcon, VideoCameraIcon, ChartIcon, AcademicCapIcon, BookIcon, CheckCircleIcon, BriefcaseIcon, UserGroupIcon, BuildingOfficeIcon, BuildingLibraryIcon, CalendarIcon, CalendarDaysIcon, KeyIcon, CloudArrowUpIcon, CloudArrowDownIcon, DocumentIcon, TrophyIcon, FlaskIcon, ComputerIcon, TableCellsIcon }

// Sidebar menu items reference icons by name (e.g. icon: 'BookOpenIcon') so the menu arrays stay
// plain, serialisable data - <component :is="item.icon"> can't resolve a local script-setup
// binding from a runtime string on its own, so this map is what actually turns that name back
// into the component for rendering.
const iconMap: Record<string, any> = {
  DashboardIcon, BookOpenIcon, DocumentTextIcon, LibraryIcon, NoteIcon, QuestionMarkCircleIcon,
  PhoneIcon, ChatIcon, ChartBarIcon, CogIcon, UsersIcon, VideoCameraIcon, ChartIcon, AcademicCapIcon, BookIcon,
  CheckCircleIcon, BriefcaseIcon, UserGroupIcon, BuildingOfficeIcon, BuildingLibraryIcon,
  CalendarIcon, CalendarDaysIcon, KeyIcon, CloudArrowUpIcon, CloudArrowDownIcon, DocumentIcon, TrophyIcon, FlaskIcon, ComputerIcon,
  TableCellsIcon, MapIcon, BoltIcon, BulbIcon, SpeakerIcon, BellAlertIcon, MegaphoneIcon, TargetIcon, ClipboardListIcon, ChatQuestionIcon, NewspaperIcon, ShieldIcon
}
</script>

<style scoped>
/* ---- The sidebar's hubs ---- */
.hub-link { font-weight: 500; letter-spacing: -0.005em; }
/* the hub you are in: a white card on the blue, a gold edge, the words in deep blue */
.hub-link-on {
  background: #fff;
  color: #14307d;
  font-weight: 700;
  box-shadow: inset 3px 0 0 #d9a520, 0 6px 16px -8px rgba(0, 0, 0, 0.45);
}
.dark .hub-link-on { background: #fff; color: #14307d; }

/* ---- The hub tabs across the top of a page ---- */
.hub-tab {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 0.95rem;
  border-radius: 0.8rem;
  font-size: 0.92rem;
  font-weight: 600;
  line-height: 1.25rem;
  letter-spacing: -0.005em;
  white-space: nowrap;
  color: #24407f;
  background: #fff;
  border: 1px solid #dce4f8;
  transition: background-color 0.15s, color 0.15s, border-color 0.15s, box-shadow 0.15s, transform 0.15s, opacity 0.2s, filter 0.2s;
}
.hub-tab :deep(svg) { color: #5f80d8; transition: color 0.15s; }
.hub-tab:hover { background: #eef2fc; border-color: #bbcbf1; color: #0f2563; }
.hub-tab:hover :deep(svg) { color: #1b3fa0; }
/* the tabs you are not on step back (faded, a little soft) and come clear when pointed at */
.hub-tab-dim { opacity: 0.6; filter: blur(0.4px); }
.hub-tab-dim:hover,
.hub-tab-dim:focus-visible { opacity: 1; filter: none; }
.hub-tab-on,
.hub-tab-on:hover {
  background: linear-gradient(180deg, #1b3fa0, #14307d);
  border-color: #14307d;
  color: #fff;
  font-weight: 700;
  box-shadow: 0 4px 12px -4px rgba(12, 24, 66, 0.55);
}
.hub-tab-on :deep(svg),
.hub-tab-on:hover :deep(svg) { color: #edc95a; }
/* the gold line under the open tab, sitting on the bar's bottom edge */
.hub-tab-on::after {
  content: '';
  position: absolute;
  left: 0.8rem;
  right: 0.8rem;
  bottom: -0.65rem;
  height: 3px;
  border-radius: 3px 3px 0 0;
  background: #d9a520;
}
.dark .hub-tab { background: rgba(255, 255, 255, 0.04); border-color: rgba(255, 255, 255, 0.1); color: #dce4f8; }
.dark .hub-tab :deep(svg) { color: #8fa8e6; }
.dark .hub-tab:hover { background: rgba(255, 255, 255, 0.1); color: #fff; }
.dark .hub-tab-on,
.dark .hub-tab-on:hover { background: linear-gradient(180deg, #3a5fc4, #1b3fa0); border-color: #3a5fc4; color: #fff; }
.hub-tabs-scroll { scrollbar-width: none; }
.hub-tabs-scroll::-webkit-scrollbar { display: none; }
/* Tabs in the top bar share it with the buttons on the right: on smaller laptops they draw closer
   together, and where a section has many pages their icons give way to their names */
@media (min-width: 768px) {
  .hub-tabs-top { mask-image: linear-gradient(to right, transparent 0, #000 6px, #000 calc(100% - 18px), transparent 100%); padding-left: 6px; padding-right: 18px; }
}
@media (min-width: 768px) and (max-width: 1600px) {
  .hub-tabs-top { gap: 0.3rem; }
  .hub-tabs-top .hub-tab { padding: 0.45rem 0.65rem; font-size: 0.84rem; gap: 0.35rem; }
  .hub-tabs-many .hub-tab { padding: 0.4rem 0.5rem; font-size: 0.8rem; }
  .hub-tabs-many .hub-tab > :deep(svg) { display: none; }
}
/* on a phone the row scrolls sideways: its edges fade, so it shows there is more to swipe to */
@media (max-width: 767px) {
  .hub-tabs-scroll { mask-image: linear-gradient(to right, transparent 0, #000 14px, #000 calc(100% - 14px), transparent 100%); }

  /* Phones: the tabs become one switch, like a phone app's - a soft track with the open page as a
     raised white pill. Up to three tabs share the width equally; more scroll sideways in the track. */
  .hub-tabs { border-bottom-color: transparent; }
  .hub-tabs-scroll {
    margin: 0.5rem 1rem;
    padding: 3px;
    gap: 2px;
    border-radius: 0.95rem;
    background: #e6ebf7;
    box-shadow: inset 0 1px 2px rgba(12, 24, 66, 0.08);
  }
  .hub-tabs-few { mask-image: none; }
  .hub-tab {
    flex: 0 0 auto;
    justify-content: center;
    gap: 0.35rem;
    padding: 0.5rem 0.85rem;
    border: 0;
    border-radius: 0.75rem;
    background: transparent;
    font-size: 0.84rem;
    color: #3d5594;
    -webkit-tap-highlight-color: transparent;
  }
  /* icon over a short label, as a phone app's tabs - so even "Academic History" fits */
  .hub-tabs-few .hub-tab {
    flex: 1 1 0;
    min-width: 0;
    flex-direction: column;
    gap: 0.15rem;
    padding: 0.4rem 0.3rem 0.35rem;
    font-size: 0.72rem;
    line-height: 1rem;
  }
  .hub-tabs-few .hub-tab > span:not([class]) { max-width: 100%; overflow: hidden; text-overflow: ellipsis; }
  .hub-tabs-few .hub-tab :deep(svg) { width: 1.15rem; height: 1.15rem; }
  .hub-tab:hover { background: transparent; }
  .hub-tab:active { transform: scale(0.96); }
  .hub-tab-dim { opacity: 1; filter: none; }
  .hub-tab-on,
  .hub-tab-on:hover {
    background: #fff;
    color: #14307d;
    box-shadow: 0 1px 2px rgba(12, 24, 66, 0.12), 0 3px 8px -2px rgba(12, 24, 66, 0.18);
  }
  .hub-tab-on :deep(svg),
  .hub-tab-on:hover :deep(svg) { color: #1b3fa0; }
  .hub-tab-on::after { display: none; }
  .dark .hub-tabs-scroll { background: rgba(255, 255, 255, 0.07); box-shadow: none; }
  .dark .hub-tab { background: transparent; color: #b9c6ea; }
  .dark .hub-tab-on,
  .dark .hub-tab-on:hover { background: #3a5fc4; color: #fff; }
  .dark .hub-tab-on :deep(svg) { color: #edc95a; }
}

.sidebar-nav {
  scrollbar-width: thin;
  scrollbar-color: rgba(255, 255, 255, 0.12) transparent;
}
.sidebar-nav::-webkit-scrollbar {
  width: 6px;
}
.sidebar-nav::-webkit-scrollbar-track {
  background: transparent;
}
.sidebar-nav::-webkit-scrollbar-thumb {
  background-color: rgba(255, 255, 255, 0.12);
  border-radius: 999px;
}
.sidebar-nav::-webkit-scrollbar-thumb:hover {
  background-color: rgba(255, 255, 255, 0.2);
}
</style>
