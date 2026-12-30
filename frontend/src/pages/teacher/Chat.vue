<template>
  <!-- WhatsApp Web layout (assets/whatsapp.css): an icon rail, the chat list, and the open
       conversation on a doodle wallpaper. Full screen - the app's own menu and top bar are hidden
       on chat (route meta fullScreenChat, see MainLayout) and the menu buttons bring the menu in.
       Teachers and HODs both use this page (the API follows the route). An HOD messages the
       teachers of their department - one at a time, or all of them in the department's group. -->
  <div class="wa h-[100dvh] flex overflow-hidden bg-[var(--wa-panel)]" v-bind="chatLookAttrs">
    <!-- Icon rail (tablet and up) -->
    <nav class="hidden md:flex w-16 flex-shrink-0 flex-col items-center justify-between py-3 bg-[var(--wa-rail)] border-r border-[var(--wa-border)]" aria-label="Chat">
      <div class="flex flex-col items-center gap-1.5">
        <button type="button" class="lg:hidden w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/5" title="Tusome menu" aria-label="Open the Tusome menu" @click="openAppSidebar">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <button type="button" class="relative w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-text)] bg-black/5 dark:bg-white/10" title="Chats" aria-current="page">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
          <span v-if="totalUnread" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-[var(--wa-green)] text-[var(--wa-on-accent)] text-[10px] font-bold leading-[18px] text-center">{{ totalUnread > 99 ? '99+' : totalUnread }}</span>
        </button>
        <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/5" title="New chat" @click="showNewChat = true">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8.5v7M8.5 12h7" /></svg>
        </button>
      </div>
      <div class="flex flex-col items-center gap-2">
        <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10" title="Chat look: colours and font" aria-label="Chat look" @click="showLook = true"><svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.33 4.32c.43-1.76 2.92-1.76 3.35 0a1.72 1.72 0 002.57 1.06c1.54-.94 3.3.83 2.37 2.37a1.72 1.72 0 001.06 2.57c1.76.43 1.76 2.92 0 3.35a1.72 1.72 0 00-1.06 2.57c.94 1.54-.83 3.3-2.37 2.37a1.72 1.72 0 00-2.57 1.06c-.43 1.76-2.92 1.76-3.35 0a1.72 1.72 0 00-2.57-1.06c-1.54.94-3.3-.83-2.37-2.37a1.72 1.72 0 00-1.06-2.57c-1.76-.43-1.76-2.92 0-3.35a1.72 1.72 0 001.06-2.57c-.94-1.54.83-3.3 2.37-2.37a1.72 1.72 0 002.57-1.06z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg></button>
        <span class="w-6 h-px bg-[var(--wa-border)]" aria-hidden="true"></span>
        <router-link :to="homePath" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/5" title="Tusome home">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
        </router-link>
        <img v-if="myPhoto" :src="myPhoto" alt="" class="w-9 h-9 rounded-full object-cover" :title="myName">
        <div v-else class="w-9 h-9 rounded-full bg-[var(--wa-green)] text-[var(--wa-on-accent)] text-xs font-semibold flex items-center justify-center" :title="myName">{{ myInitials }}</div>
      </div>
    </nav>

    <!-- Chat list -->
    <section class="w-full md:w-[340px] lg:w-[400px] flex-shrink-0 flex flex-col bg-[var(--wa-panel)] md:border-r border-[var(--wa-border)]" :class="activeConversation || openHelp ? 'hidden md:flex' : 'flex'">
      <header class="h-16 flex-shrink-0 pl-4 pr-3 flex items-center justify-between">
        <div class="flex items-center gap-2"><AppMenuButton class="md:hidden text-[var(--wa-icon)]" /><h1 class="text-[22px] font-bold text-[var(--wa-text)]">{{ isAdmin ? 'Messages' : 'Chats' }}</h1></div>
        <div class="flex items-center gap-0.5">
          <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10" title="New chat" aria-label="New chat" @click="showNewChat = true">
            <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" stroke-width="1.8" /><path stroke-linecap="round" stroke-width="1.8" d="M12 8.5v7M8.5 12h7" /></svg>
          </button>
          <div class="relative" ref="listMenuRef">
            <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10" :class="showListMenu ? 'bg-black/5 dark:bg-white/10' : ''" title="Menu" aria-label="Menu" @click="showListMenu = !showListMenu">
              <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg>
            </button>
            <div v-if="showListMenu" class="absolute right-0 top-full mt-1 w-60 rounded-xl shadow-xl bg-[var(--wa-menu)] py-2 z-30">
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; showNewChat = true">New chat</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; chatFilter = 'unread'">Unread chats</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; showLook = true">Chat look</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; chatLook.sound = !chatLook.sound">{{ chatLook.sound ? 'Mute message sounds' : 'Turn on message sounds' }}</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="clearAllChats">Clear all chats</button>
              <button v-if="calls.enabled && calls.studentsCanCall !== null" type="button" role="menuitemcheckbox" :aria-checked="calls.studentsCanCall" class="w-full flex items-center justify-between gap-2 whitespace-nowrap text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="toggleStudentsCanCall">
                Students can call me
                <span class="text-[12.5px] font-semibold" :class="calls.studentsCanCall ? 'text-[var(--wa-green)]' : 'text-[var(--wa-muted)]'">{{ calls.studentsCanCall ? 'On' : 'Off' }}</span>
              </button>
              <router-link :to="homePath" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false">Tusome home</router-link>
            </div>
          </div>
        </div>
      </header>

      <div class="px-3 flex-shrink-0">
        <label class="flex items-center gap-3 h-10 px-4 rounded-full bg-[var(--wa-search)] border border-transparent focus-within:border-[var(--wa-green)] focus-within:bg-[var(--wa-input)] transition-colors">
          <svg class="w-4 h-4 flex-shrink-0 text-[var(--wa-icon)]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          <input v-model="conversationSearch" type="text" placeholder="Search or start a new chat" class="flex-1 min-w-0 bg-transparent border-0 p-0 text-[15px] text-[var(--wa-text)] placeholder-[var(--wa-muted)] focus:ring-0 focus:outline-none">
        </label>
        <!-- Quick filters -->
        <div class="mt-3 mb-2 flex gap-2 overflow-x-auto [scrollbar-width:none]">
          <button
            v-for="f in chatFilters"
            :key="f.key"
            type="button"
            class="flex-shrink-0 px-3 py-[5px] rounded-full text-[14px] transition-colors border"
            :class="chatFilter === f.key && !showLoginHelp ? 'bg-[var(--wa-chip-on)] text-[var(--wa-chip-on-text)] border-transparent font-medium' : 'border-[var(--wa-border)] text-[var(--wa-muted)] hover:bg-[var(--wa-hover)]'"
            @click="chatFilter = f.key; showLoginHelp = false"
          >{{ f.label }}<span v-if="f.count" class="ml-1">{{ f.count }}</span></button>
          <!-- super admin: messages from the login page, from people who couldn't sign in -->
          <button
            v-if="isAdmin"
            type="button"
            class="flex-shrink-0 px-3 py-[5px] rounded-full text-[14px] transition-colors border"
            :class="showLoginHelp ? 'bg-[var(--wa-chip-on)] text-[var(--wa-chip-on-text)] border-transparent font-medium' : 'border-[var(--wa-border)] text-[var(--wa-muted)] hover:bg-[var(--wa-hover)]'"
            @click="showLoginHelp = !showLoginHelp"
          >Login help<span v-if="loginHelpOpen" class="ml-1">{{ loginHelpOpen }}</span></button>
        </div>
      </div>

      <div class="wa-scroll flex-1 overflow-y-auto px-2 pb-2">
        <LoginHelpList v-if="isAdmin && showLoginHelp" ref="loginHelpList" :selected-id="openHelp?.id" @changed="loginHelpOpen = $event" @select="pickLoginHelp" />
        <div v-else-if="loadingConversations" class="text-center py-12 text-[var(--wa-muted)] text-sm">Loading…</div>
        <div v-else-if="conversations.length === 0" class="text-center py-16 px-6">
          <p class="text-sm text-[var(--wa-muted)]">{{ isAdmin ? 'No messages yet. When a student or a teacher writes to you, it shows here. Tap the new chat button to write to or call someone.' : isHod ? 'No chats yet. Tap the new chat button to message a teacher, or all your teachers at once.' : 'No chats yet. Tap the new chat button to message a colleague or a student.' }}</p>
        </div>
        <div v-else-if="filteredConversations.length === 0" class="text-center py-16 px-6">
          <p class="text-sm text-[var(--wa-muted)]">{{ conversationSearch ? `No chats match "${conversationSearch}".` : 'No chats here yet.' }}</p>
        </div>
        <ConversationListItem
          v-for="conv in filteredConversations"
          :key="conv.id"
          :conversation="conv"
          :active="activeConversation?.id === conv.id"
          @click="openConversation(conv)"
        />
      </div>
    </section>

    <!-- Open conversation -->
    <section class="flex-1 flex flex-col min-w-0" :class="activeConversation || openHelp ? 'flex' : 'hidden md:flex'">
      <!-- super admin: one login help message -->
      <LoginHelpDetail
        v-if="openHelp && !activeConversation"
        :key="openHelp.id"
        :message="openHelp"
        @close="openHelp = null"
        @changed="loginHelpChanged"
        @open-conversation="answerLoginHelp"
      />
      <template v-else-if="activeConversation">
        <header class="h-16 flex-shrink-0 px-2 sm:px-4 flex items-center gap-3 bg-[var(--wa-panel)] border-b border-[var(--wa-border)] z-10">
          <button @click="activeConversation = null" class="md:hidden p-1 text-[var(--wa-icon)]" aria-label="Back to chats">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
          </button>
          <div class="relative flex-shrink-0">
            <div class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm font-semibold" :style="{ background: threadAvatarColor }">
              <svg v-if="isGroup" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-4-4" /></svg>
              <template v-else>{{ initials(activeConversation.name) }}</template>
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <h2 class="text-[16px] leading-[21px] text-[var(--wa-text)] truncate">{{ activeConversation.type === 'direct' ? niceName(activeConversation.name) : activeConversation.name }}</h2>
            <p v-if="headerLine.text" class="text-[13px] leading-5 truncate" :class="headerLine.live && headerLine.text !== 'online' ? 'text-[var(--wa-green)]' : 'text-[var(--wa-muted)]'">{{ headerLine.text }}</p>
          </div>

          <div class="flex items-center gap-1 text-[var(--wa-icon)] flex-shrink-0">
            <CallButton v-if="activeConversation.type === 'direct'" ref="callButton" :conversation-id="activeConversation.id" :name="niceName(activeConversation.name)" :blocked="!!(block?.blocked_by_me || block?.blocked_me)" @changed="refreshAfterCall" />
            <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-black/5 dark:hover:bg-white/5" :class="threadSearchOpen ? 'bg-black/5 dark:bg-white/10' : ''" title="Search" @click="toggleThreadSearch">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </button>
            <div class="relative" ref="threadMenuRef">
              <button @click="showThreadMenu = !showThreadMenu" class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-black/5 dark:hover:bg-white/5" title="Menu">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg>
              </button>
              <div v-if="showThreadMenu" class="absolute right-0 top-full mt-1 w-56 rounded-xl shadow-xl bg-[var(--wa-menu)] py-2 z-20">
                <button @click="showThreadMenu = false; toggleThreadSearch()" class="w-full text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">Search</button>
                <button @click="showThreadMenu = false; showLook = true" class="w-full text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">Chat look</button>
                <button @click="clearActiveChat" class="w-full text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">Clear chat</button>
                <button v-if="block?.can_block && !isAdmin" @click="toggleBlock" class="w-full text-left px-5 py-2.5 text-[14.5px] hover:bg-[var(--wa-hover)]" :class="block.blocked_by_me ? 'text-[var(--wa-text)]' : 'text-rose-600 dark:text-rose-400'">{{ block.blocked_by_me ? 'Unblock' : 'Block' }} {{ blockName }}</button>
                <button @click="showThreadMenu = false; activeConversation = null" class="w-full text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">Close chat</button>
              </div>
            </div>
          </div>
        </header>

        <div v-if="threadSearchOpen" class="flex-shrink-0 px-4 py-2 bg-[var(--wa-panel)] border-b border-[var(--wa-border)]">
          <label class="flex items-center gap-3 h-10 px-4 rounded-full bg-[var(--wa-search)]">
            <svg class="w-4 h-4 text-[var(--wa-icon)]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            <input ref="threadSearchInput" v-model="threadSearch" type="text" placeholder="Search messages" class="flex-1 min-w-0 bg-transparent border-0 p-0 text-[15px] text-[var(--wa-text)] placeholder-[var(--wa-muted)] focus:ring-0 focus:outline-none">
            <span v-if="threadSearch" class="text-xs text-[var(--wa-muted)]">{{ messageRows.length }} found</span>
          </label>
        </div>

        <div class="wa-wallpaper relative flex-1 min-h-0 flex flex-col">
          <div class="relative flex-1 min-h-0">
          <div ref="messagesContainer" class="wa-scroll absolute inset-0 overflow-y-auto" @scroll="onMessagesScroll">
            <div class="min-h-full flex flex-col py-3">
            <div v-if="loadingMessages" class="text-center py-8 text-[var(--wa-muted)] text-sm">Loading messages…</div>
            <template v-else>
              <template v-for="row in messageRows" :key="row.msg.id">
                <div v-if="row.day" class="flex justify-center my-3">
                  <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">{{ row.day }}</span>
                </div>
                <div v-if="row.unread" id="wa-unread" class="my-2 py-1.5 flex justify-center bg-[var(--wa-unread-band)]">
                  <span class="px-3 py-1 rounded-full text-[12.5px] font-medium bg-[var(--wa-date)] text-[var(--wa-text)] shadow-sm">{{ row.unread }} unread message{{ row.unread === 1 ? '' : 's' }}</span>
                </div>
                <MessageBubble
                  :id="`msg-${row.msg.id}`"
                  :message="row.msg"
                  :tail="row.tail"
                  :show-avatar="isGroup ? row.tail : undefined"
                  :show-sender-name="isGroup && !row.msg.is_mine"
                  @reply="replyingTo = $event"
                  @scroll-to="scrollToMessage"
                  @preview-image="previewImage = $event"
                  @call="callButton?.press()"
                />
              </template>
              <div v-if="messages.length === 0" class="flex justify-center mt-6">
                <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">No messages yet. Say hi!</span>
              </div>
              <div v-else-if="threadSearch && messageRows.length === 0" class="flex justify-center mt-6">
                <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">No messages match "{{ threadSearch }}"</span>
              </div>
            </template>
            </div>
          </div>
          <!-- jump to the newest message -->
          <button v-if="showJump" type="button" class="absolute right-5 bottom-4 w-10 h-10 rounded-full bg-[var(--wa-panel)] shadow-lg flex items-center justify-center text-[var(--wa-icon)]" title="Scroll to bottom" @click="scrollToBottom">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
          </button>
          </div>
          <!-- blocked either way: no composer, just why (and Unblock for the one who blocked) -->
          <div v-if="block?.blocked_by_me && !isAdmin" class="relative px-4 py-3 text-center text-[13.5px] text-[var(--wa-muted)] bg-[var(--wa-panel)] border-t border-[var(--wa-border)]">
            You blocked {{ blockName }}. You can't message each other.
            <button type="button" class="ml-1 font-medium text-[var(--wa-green-dark)] dark:text-[var(--wa-green)] hover:underline" @click="toggleBlock">Unblock</button>
          </div>
          <div v-else-if="block?.blocked_me && !isAdmin" class="relative px-4 py-3 text-center text-[13.5px] text-[var(--wa-muted)] bg-[var(--wa-panel)] border-t border-[var(--wa-border)]">
            You can't send messages to this person.
          </div>
          <MessageComposer v-else class="relative" :replying-to="replyingTo" :sending="sending" @send="sendMessage" @cancel-reply="replyingTo = null" @activity="live.reportActivity" />
        </div>
      </template>

      <!-- nothing open: WhatsApp's welcome panel, in Tusome's words -->
      <div v-else class="flex-1 flex flex-col items-center justify-center text-center px-8 bg-[var(--wa-welcome)]">
        <div class="w-24 h-24 rounded-full bg-[var(--wa-chip-on)] flex items-center justify-center mb-6">
          <svg class="w-12 h-12 text-[var(--wa-green)]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
        </div>
        <h2 class="text-[28px] font-light text-[var(--wa-text)]">{{ isAdmin && showLoginHelp ? 'Login help' : 'Tusome Chat' }}</h2>
        <p v-if="isAdmin && showLoginHelp" class="mt-3 max-w-sm text-[14px] text-[var(--wa-muted)]">Pick a message on the left to read it, answer the person in Tusome, or call them back.</p>
        <p class="mt-8 text-[13px] text-[var(--wa-muted)] flex items-center gap-1.5">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
          Your messages stay inside your school's Tusome.
        </p>
      </div>
    </section>

    <NewChatModal
      v-if="showNewChat"
      :contact-tabs="contactTabs"
      :class-groups="classGroups"
      :everyone="isHod ? { label: 'All teachers', detail: `One group chat with every teacher in ${departmentName || 'your department'}` } : undefined"
      :whole-class="!isHod && !isAdmin"
      classes-label="Class groups"
      @close="showNewChat = false"
      @select-whole-class="openWholeClass"
      @select-contact="startDirectChat"
      @select-class="startClassChat"
      @select-everyone="startTeachersGroup"
    />

    <!-- One message to every stream of a class: into each stream's class group -->
    <div v-if="wholeClass" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4" @click.self="wholeClass = null">
      <form class="bg-white dark:bg-[rgb(31_41_55)] rounded-xl w-full max-w-md p-5 space-y-3" role="dialog" aria-modal="true" aria-labelledby="whole-class-title" @submit.prevent="sendWholeClass">
        <h3 id="whole-class-title" class="text-lg font-semibold text-gray-900 dark:text-white">Message all of {{ wholeClass.class_name }}</h3>
        <p class="text-sm text-gray-600 dark:text-gray-300">
          Goes into the class group of each stream ({{ wholeClass.streams }} {{ wholeClass.streams === 1 ? 'stream' : 'streams' }}, {{ wholeClass.learners }} learners).
          You join those groups, so replies show there, and the whole stream sees them.
        </p>
        <textarea v-model="wholeText" rows="5" maxlength="4000" placeholder="Type your message" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-indigo-500 dark:bg-[rgb(55_65_81)] dark:text-white" autofocus></textarea>
        <div class="flex justify-end gap-2">
          <button type="button" class="px-4 py-2 rounded-lg text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-[rgb(55_65_81)]" @click="wholeClass = null">Cancel</button>
          <button type="submit" :disabled="wholeSending || !wholeText.trim()" class="px-4 py-2 rounded-lg text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">{{ wholeSending ? 'Sending…' : `Send to all of ${wholeClass.class_name}` }}</button>
        </div>
      </form>
    </div>

    <!-- Image lightbox -->
    <div v-if="previewImage" @click="previewImage = null" class="fixed inset-0 bg-black/80 z-[60] flex items-center justify-center p-4 cursor-zoom-out">
      <img :src="previewImage" class="max-w-full max-h-full rounded-lg">
    </div>
    <ChatLookPanel v-if="showLook" @close="showLook = false" />
  </div>
</template>

<script setup lang="ts">
import { niceName } from '@/components/dashboard/teacher/time'
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import axios from 'axios'
import { useRoute, useRouter } from 'vue-router'
import LoginHelpList from '@/components/chat/LoginHelpList.vue'
import LoginHelpDetail from '@/components/chat/LoginHelpDetail.vue'
import type { LoginHelpMessage } from '@/components/chat/loginHelp'
import ConversationListItem from '@/components/chat/ConversationListItem.vue'
import MessageBubble from '@/components/chat/MessageBubble.vue'
import CallButton from '@/components/chat/CallButton.vue'
import ChatLookPanel from '@/components/chat/ChatLookPanel.vue'
import { useChatLook, chatSoundOn } from '@/composables/useChatLook'
import { playChatSound, type ChatSound } from '@/utils/chatSound'
import { calls, setStudentsCanCall } from '@/composables/useCalls'
import AppMenuButton from '@/components/chat/AppMenuButton.vue'
import MessageComposer from '@/components/chat/MessageComposer.vue'
import NewChatModal, { type WholeClass } from '@/components/chat/NewChatModal.vue'
import { useChatBadgeStore } from '@/stores/chatBadge'
import { useChatLive } from '@/composables/useChatLive'
import { useAuthStore } from '@/stores/auth'
import { openAppSidebar } from '@/utils/appSidebar'
import { resolveAssetUrl } from '@/utils/url'
import '@/assets/whatsapp.css'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'
import type { Conversation, ChatMessage, ChatContact, ChatClassGroup } from '@/types/chat'

const toast = useToastStore()
const confirmDialog = useConfirmStore()

const route = useRoute()
const router = useRouter()
// teachers and HODs share this page; the API follows the route
const isHod = route.path.startsWith('/hod')
// a super admin's own messages (/admin/messages): students and teachers write to them
const isAdmin = route.path.startsWith('/admin')
const API_BASE = isHod ? '/api/hod/chat' : isAdmin ? '/api/admin/chat/inbox' : '/api/teacher/chat'
const chatBadge = useChatBadgeStore()

const conversations = ref<Conversation[]>([])
const conversationSearch = ref('')
const activeConversation = ref<Conversation | null>(null)
// typing / recording / online / last seen (see composables/useChatLive)
const live = useChatLive(API_BASE, activeConversation)
const headerLine = computed(() => live.headerLine())
const messages = ref<ChatMessage[]>([])
const loadingConversations = ref(false)
const loadingMessages = ref(false)
const sending = ref(false)
const replyingTo = ref<ChatMessage | null>(null)
const previewImage = ref<string | null>(null)
const messagesContainer = ref<HTMLElement | null>(null)

const showNewChat = ref(false)
const colleagues = ref<ChatContact[]>([])
const students = ref<ChatContact[]>([])
const classGroups = ref<ChatClassGroup[]>([])
// HOD: their department, for the "All teachers" group
const departmentName = ref('')

const showThreadMenu = ref(false)
// the chat list's own menu (top right)
const showListMenu = ref(false)
const listMenuRef = ref<HTMLElement | null>(null)

// Chat look: colour theme, font, text size, bubbles, wallpaper (ChatLookPanel)
const { rootAttrs: chatLookAttrs, look: chatLook } = useChatLook({ root: true })
const showLook = ref(false)
const threadMenuRef = ref<HTMLElement | null>(null)

// an HOD messages their department's teachers only
// the school's super admins - a teacher can message them
const admins = ref<ChatContact[]>([])
const contactTabs = computed(() => isAdmin
  ? [{ key: 'teachers', label: 'Teachers', contacts: colleagues.value }, { key: 'students', label: 'Students', contacts: students.value }]
  : isHod
  ? [{ key: 'colleagues', label: 'Teachers', contacts: colleagues.value }]
  : [
      { key: 'colleagues', label: 'Colleagues', contacts: colleagues.value },
      { key: 'students', label: 'Students', contacts: students.value },
      ...(admins.value.length ? [{ key: 'admins', label: 'Super admin', contacts: admins.value }] : [])
    ])

// Quick filters: unread, students, colleagues, groups (class chats and group chats)
type ChatFilter = 'all' | 'unread' | 'students' | 'colleagues' | 'groups'
const chatFilter = ref<ChatFilter>('all')
const otherRole = (c: Conversation) => c.other_role ?? c.participants?.find(p => p.role === 'student')?.role
const kindOf = (c: Conversation): Exclude<ChatFilter, 'all' | 'unread'> =>
  c.type !== 'direct' ? 'groups' : otherRole(c) === 'student' ? 'students' : 'colleagues'
const chatFilters = computed(() => {
  const count = (k: ChatFilter) => conversations.value.filter(c => (k === 'unread' ? (c.unread_count || 0) > 0 : kindOf(c) === k)).length
  return [
    { key: 'all' as ChatFilter, label: 'All', count: 0 },
    { key: 'unread' as ChatFilter, label: 'Unread', count: count('unread') },
    { key: 'students' as ChatFilter, label: 'Students', count: 0 },
    { key: 'colleagues' as ChatFilter, label: isHod || isAdmin ? 'Teachers' : 'Colleagues', count: 0 },
    { key: 'groups' as ChatFilter, label: 'Groups', count: 0 }
  ].filter(f => f.key === 'all' || f.key === 'unread' || count(f.key) > 0)
})

const filteredConversations = computed(() => {
  const q = conversationSearch.value.trim().toLowerCase()
  return conversations.value.filter(c =>
    (!q || c.name.toLowerCase().includes(q)) &&
    (chatFilter.value === 'all' ||
      (chatFilter.value === 'unread' ? (c.unread_count || 0) > 0 : kindOf(c) === chatFilter.value)))
})

const initials = (name: string) => name.split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase() || '?'

const scrollToBottom = () => {
  nextTick(() => {
    if (messagesContainer.value) messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight
  })
}

const scrollToMessage = (id: number) => {
  document.getElementById(`msg-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

const loadConversations = async () => {
  try {
    // a fresh number each time, so no cache in between can answer with an old list
    const response = await axios.get(`${API_BASE}/conversations`, { params: { _: Date.now() } })
    if (response.data.success) {
      conversations.value = response.data.data.conversations || []
      chimeForOtherChats()
    }
  } catch (error) {
    console.error('Failed to load conversations:', error)
  }
}
const loadMessages = async (conversationId: number, showLoading = true) => {
  if (showLoading) loadingMessages.value = true
  try {
    const response = await axios.get(`${API_BASE}/conversations/${conversationId}`, { params: { _: Date.now() } })
    if (response.data.success) {
      const wasAtBottom = !messagesContainer.value || messagesContainer.value.scrollHeight - messagesContainer.value.scrollTop - messagesContainer.value.clientHeight < 100
      const list: ChatMessage[] = response.data.data.messages || []
      tickForOpenChat(conversationId, list)
      messages.value = list
      if (activeConversation.value?.id === conversationId) live.status.value = response.data.data.status ?? null
      if (wasAtBottom || showLoading) scrollToBottom()
    }
  } catch (error) {
    console.error('Failed to load messages:', error)
  } finally {
    loadingMessages.value = false
  }
}

const loadContacts = async () => {
  try {
    const response = await axios.get(`${API_BASE}/contacts`)
    if (response.data.success) {
      colleagues.value = response.data.data.colleagues || []
      students.value = response.data.data.students || []
      admins.value = response.data.data.admins || []
      classGroups.value = response.data.data.classes || []
      departmentName.value = response.data.data.department_name || ''
    }
  } catch (error) {
    console.error('Failed to load contacts:', error)
  }
}

const openConversation = async (conv: Conversation) => {
  if (activeConversation.value?.id !== conv.id) { live.stopActivity(); live.status.value = null }
  activeConversation.value = conv
  replyingTo.value = null
  showThreadMenu.value = false
  unreadFrom.value = conv.unread_count || 0
  conv.unread_count = 0
  // Await this - it's what marks the conversation read server-side. Firing chatBadge.refresh()
  // without waiting raced the two requests, so the badge could re-fetch the old count before the
  // read-status write had actually landed.
  await loadMessages(conv.id)
  chatBadge.refresh()
  // straight to where the new messages begin, as WhatsApp does
  if (unreadFrom.value) nextTick(() => document.getElementById('wa-unread')?.scrollIntoView({ block: 'center' }))
}

// Blocking (direct chats with a student or teacher): neither can message the other until the
// blocker unblocks - ChatService on the server enforces it, this only shows it
const block = computed(() => live.status.value?.block ?? null)
const blockName = computed(() => {
  const name = activeConversation.value ? niceName(activeConversation.value.name || '') : ''
  return name.split(' ')[0] || 'this person'
})
const toggleBlock = async () => {
  showThreadMenu.value = false
  const conv = activeConversation.value
  if (!conv || !block.value) return
  const blocking = !block.value.blocked_by_me
  if (blocking && !await confirmDialog.open({
    title: `Block ${blockName.value}?`,
    message: `${blockName.value} won't be able to message you, and you won't be able to message them, until you unblock. The chat stays, and the school can still see it.`,
    confirmLabel: 'Block',
    danger: true
  })) return
  try {
    const response = await axios.post(`${API_BASE}/conversations/${conv.id}/block`, { blocked: blocking })
    if (live.status.value && activeConversation.value?.id === conv.id) live.status.value = { ...live.status.value, block: response.data.data.block }
    toast.success(blocking ? `${blockName.value} is blocked` : `${blockName.value} is unblocked`)
  } catch (error: any) {
    toast.error(error.response?.data?.message || (blocking ? 'Could not block' : 'Could not unblock'))
  }
}

const clearActiveChat = async () => {
  showThreadMenu.value = false
  if (!activeConversation.value) return
  if (!await confirmDialog.open({ title: 'Clear chat', message: 'Clear this chat? Messages will be removed from your view only — the other person will still see them.', confirmLabel: 'Clear' })) return
  try {
    const response = await axios.post(`${API_BASE}/conversations/${activeConversation.value.id}/clear`)
    if (response.data.success) {
      messages.value = []
      activeConversation.value.last_message = null
      await loadConversations()
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to clear chat')
  }
}

const handleThreadMenuClickOutside = (event: MouseEvent) => {
  if (showListMenu.value && listMenuRef.value && !listMenuRef.value.contains(event.target as Node)) showListMenu.value = false
  if (showThreadMenu.value && threadMenuRef.value && !threadMenuRef.value.contains(event.target as Node)) {
    showThreadMenu.value = false
  }
}

// A chat just started or reopened: from the list, or - a chat cleared earlier with nothing said
// since is left off the list - put at its top for now
// super admin: the "Login help" list (LoginHelpList) and how many there are still open
const showLoginHelp = ref(isAdmin && route.query.tab === 'login-help')
// the bell's "Login help" notice while Messages is already open
watch(() => route.query.tab, tab => { if (isAdmin && tab === 'login-help') showLoginHelp.value = true })
const loginHelpOpen = ref(0)
if (isAdmin) {
  axios.get(`${API_BASE}/unread-count`).then(r => { loginHelpOpen.value = Number(r.data?.data?.login_help || 0) }).catch(() => {})
}
// the login help message open in the right pane
const openHelp = ref<LoginHelpMessage | null>(null)
const loginHelpList = ref<InstanceType<typeof LoginHelpList> | null>(null)
watch(showLoginHelp, on => { if (!on) openHelp.value = null })
const pickLoginHelp = (m: LoginHelpMessage) => {
  activeConversation.value = null
  openHelp.value = { ...m }
}
const loginHelpChanged = (handledAt: string | null) => {
  if (openHelp.value) openHelp.value.handled_at = handledAt
  loginHelpList.value?.load()
}
const answerLoginHelp = async (c: { id: number; name: string; userId: number; role: string }) => {
  showLoginHelp.value = false
  openHelp.value = null
  await openStarted(c.id, { type: 'direct', name: c.name, other_id: c.userId, other_role: c.role } as Partial<Conversation>)
}

const openStarted = async (id: number, fallback: Partial<Conversation>) => {
  await loadConversations()
  let conv = conversations.value.find(c => c.id === id)
  if (!conv) {
    conv = { id, type: 'direct', name: '', unread_count: 0, last_message: null, updated_at: '', ...fallback } as Conversation
    conversations.value.unshift(conv)
  }
  openConversation(conv)
}

// ---- Clear every chat, for this teacher only (the admin's chat monitor keeps everything)
const clearAllChats = async () => {
  showListMenu.value = false
  if (!await confirmDialog.open({ title: 'Clear all chats', message: 'Clear all your chats? They are removed from your view only - the people you chatted with still see them. A chat comes back when someone writes in it again.', confirmLabel: 'Clear all' })) return
  try {
    const response = await axios.post(`${API_BASE}/clear-all`)
    activeConversation.value = null
    messages.value = []
    toast.success(response.data?.message || 'All chats cleared')
    await loadConversations()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to clear the chats')
  }
}

// ---- One message to every stream of a class (Teacher\ChatController::classMessage)
const wholeClass = ref<WholeClass | null>(null)
const wholeText = ref('')
const wholeSending = ref(false)
const openWholeClass = (w: WholeClass) => {
  showNewChat.value = false
  wholeText.value = ''
  wholeClass.value = w
}
const sendWholeClass = async () => {
  if (!wholeClass.value || !wholeText.value.trim()) return
  wholeSending.value = true
  try {
    const response = await axios.post(`${API_BASE}/class-message`, { class_name: wholeClass.value.class_name, message: wholeText.value.trim() })
    toast.success(response.data?.message || 'Sent')
    wholeClass.value = null
    chatFilter.value = 'groups'
    await loadConversations()
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'The message could not be sent')
  } finally {
    wholeSending.value = false
  }
}

// a class's group chat (all its students in this department)
const startClassChat = async (cls: ChatClassGroup) => {
  try {
    const response = await axios.post(`${API_BASE}/conversations`, { class_id: cls.class_id })
    if (response.data.success) {
      showNewChat.value = false
      await openStarted(response.data.data.id, { type: 'class', name: `${cls.class_name}${cls.stream_name ? ' - ' + cls.stream_name : ''}` })
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to open the class chat')
  }
}

// HOD: one group chat with every teacher of the department
const startTeachersGroup = async () => {
  try {
    const response = await axios.post(`${API_BASE}/conversations`, { all_teachers: true })
    if (response.data.success) {
      showNewChat.value = false
      await loadConversations()
      const conv = conversations.value.find(c => c.id === response.data.data.id)
      if (conv) openConversation(conv)
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to open the teachers group')
  }
}

const startDirectChat = async (contact: ChatContact) => {
  try {
    const response = await axios.post(`${API_BASE}/conversations`, { contact_id: contact.id, contact_role: contact.role })
    if (response.data.success) {
      showNewChat.value = false
      await openStarted(response.data.data.id, { type: 'direct', name: `${contact.first_name} ${contact.last_name}`, other_id: contact.id, other_role: contact.role })
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to start chat')
  }
}

const sendMessage = async ({ message, html, file, replyToId }: { message: string; html: string | null; file: File | null; replyToId: number | null }) => {
  if (!activeConversation.value) return
  sending.value = true
  try {
    let response
    if (file) {
      const formData = new FormData()
      formData.append('message', message)
      // the formatted version (bold, lists, links...); the server cleans it and keeps message as its plain text
      if (html) formData.append('message_html', html)
      formData.append('file', file)
      if (replyToId) formData.append('reply_to_id', String(replyToId))
      response = await axios.post(`${API_BASE}/conversations/${activeConversation.value.id}/send`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
    } else {
      response = await axios.post(`${API_BASE}/conversations/${activeConversation.value.id}/send`, { message, ...(html ? { message_html: html } : {}), reply_to_id: replyToId })
    }
    if (response.data.success) {
      replyingTo.value = null
      unreadFrom.value = 0
      await loadMessages(activeConversation.value.id, false)
      await loadConversations()
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to send message')
  } finally {
    sending.value = false
  }
}

// coming back to the tab: check at once (a browser slows timers in a tab that isn't being looked at)
const onTabVisible = () => {
  if (document.visibilityState !== 'visible') return
  loadConversations()
  if (activeConversation.value) loadMessages(activeConversation.value.id, false)
}

// Voice calls (composables/useCalls.ts): the button is in the header; a finished call leaves a line here
const callButton = ref<InstanceType<typeof CallButton> | null>(null)
const refreshAfterCall = () => {
  if (activeConversation.value) loadMessages(activeConversation.value.id, false)
  loadConversations()
}
const toggleStudentsCanCall = async () => {
  const on = !calls.studentsCanCall
  try {
    await setStudentsCanCall(on)
    toast.success(on ? 'Your students can now call you during school call hours' : 'Students can no longer call you. They can still send a call request.')
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Could not save that')
  }
}
// ?conversation=<id> (a study group, a call's notification) opens that conversation, also when
// Chats is already open
const openWanted = () => {
  const wanted = Number(route.query.conversation)
  const conv = wanted ? conversations.value.find(c => c.id === wanted) : null
  if (conv && activeConversation.value?.id !== conv.id) openConversation(conv)
}
watch(() => route.query.conversation, openWanted)

let messagePollTimer: number | null = null
let conversationPollTimer: number | null = null

onMounted(() => {
  chatBadge.pageHandlesSound = true
  loadingConversations.value = true
  Promise.all([loadConversations(), loadContacts()]).finally(async () => {
    loadingConversations.value = false
    // ?to=super_admin (the floating message button) opens - or starts - the chat with the super admin
    if (route.query.to === 'super_admin' && !isAdmin && !isHod) {
      router.replace({ query: {} })
      if (admins.value[0]) await startDirectChat(admins.value[0])
      else toast.error('The super admin cannot be messaged right now')
      return
    }
    openWanted()
    // ?student=<id> (e.g. "Message" on a class page) opens - or starts - that conversation
    const studentId = Number(route.query.student)
    if (!studentId) return
    try {
      const response = await axios.post(`${API_BASE}/conversations`, { contact_id: studentId, contact_role: 'student' })
      const id = response.data?.data?.id
      await loadConversations()
      const conv = conversations.value.find(c => c.id === id)
      if (conv) openConversation(conv)
    } catch (error: any) {
      toast.error(error.response?.data?.message || 'Could not open that conversation')
    }
  })

  conversationPollTimer = window.setInterval(loadConversations, 8000)
  messagePollTimer = window.setInterval(() => {
    if (activeConversation.value) loadMessages(activeConversation.value.id, false)
  }, 3000)

  document.addEventListener('click', handleThreadMenuClickOutside)
  document.addEventListener('visibilitychange', onTabVisible)
})

onBeforeUnmount(() => {
  chatBadge.pageHandlesSound = false
  live.stopActivity()
  if (messagePollTimer) window.clearInterval(messagePollTimer)
  if (conversationPollTimer) window.clearInterval(conversationPollTimer)
  document.removeEventListener('click', handleThreadMenuClickOutside)
  document.removeEventListener('visibilitychange', onTabVisible)
})

// --- WhatsApp Web look: rail, day separators, runs, search in chat, jump to newest ---
const auth = useAuthStore()
const myName = computed(() => auth.userName)
const myInitials = computed(() => String(auth.userName || '?').split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase())
const myPhoto = computed(() => ((auth.user as any)?.profile_photo ? resolveAssetUrl((auth.user as any).profile_photo) : ''))
const homePath = computed(() => (isAdmin ? '/admin/dashboard' : `/${auth.userRole || 'teacher'}/dashboard`))
const totalUnread = computed(() => conversations.value.reduce((n, c) => n + (c.unread_count || 0), 0))
const isGroup = computed(() => !!activeConversation.value && activeConversation.value.type !== 'direct')
const THREAD_COLORS = ['#1b3fa0', '#3a5fc4', '#5f80d8', '#34b7f1', '#7f66ff', '#e542a3', '#fa6533', '#54656f', '#14307d']
const threadAvatarColor = computed(() => THREAD_COLORS[Math.abs(activeConversation.value?.id ?? 0) % THREAD_COLORS.length])

const threadSearchOpen = ref(false)
const threadSearch = ref('')
const threadSearchInput = ref<HTMLInputElement | null>(null)
const toggleThreadSearch = () => {
  threadSearchOpen.value = !threadSearchOpen.value
  if (!threadSearchOpen.value) threadSearch.value = ''
  else nextTick(() => threadSearchInput.value?.focus())
}

const dayKey = (s: string) => new Date(s.replace(' ', 'T')).toDateString()
const dayLabel = (s: string) => {
  const d = new Date(s.replace(' ', 'T'))
  const today = new Date()
  const yesterday = new Date(); yesterday.setDate(today.getDate() - 1)
  if (d.toDateString() === today.toDateString()) return 'Today'
  if (d.toDateString() === yesterday.toDateString()) return 'Yesterday'
  if (today.getTime() - d.getTime() < 6 * 86400000) return d.toLocaleDateString('en-US', { weekday: 'long' })
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' })
}
/** Each message with: a day chip before it when the day changes, and whether it starts a run (tail) */
const messageRows = computed(() => {
  const q = threadSearch.value.trim().toLowerCase()
  const list = q ? messages.value.filter(m => (m.message || '').toLowerCase().includes(q)) : messages.value
  // the first of the messages that were unread when the chat was opened
  let unreadIdx = -1
  if (!q && unreadFrom.value) {
    let n = 0
    for (let j = list.length - 1; j >= 0 && n < unreadFrom.value; j--) if (!list[j].is_mine) { n++; unreadIdx = j }
  }
  return list.map((msg, i) => {
    const prev = list[i - 1]
    const newDay = !prev || dayKey(prev.created_at) !== dayKey(msg.created_at)
    const sameSender = !!prev && prev.sender_id === msg.sender_id && prev.sender_role === msg.sender_role
    return { msg, day: newDay ? dayLabel(msg.created_at) : '', tail: newDay || !sameSender || i === unreadIdx, unread: i === unreadIdx ? unreadFrom.value : 0 }
  })
})

// --- New-message sounds (utils/chatSound; switched off in Chat look) ---
const chime = (kind: ChatSound) => { if (chatSoundOn()) playChatSound(kind) }
// a new message in another chat: the unread count of the chats not open went up
let otherUnread = -1
const chimeForOtherChats = () => {
  const total = conversations.value.filter(c => c.id !== activeConversation.value?.id).reduce((n, c) => n + (c.unread_count || 0), 0)
  if (otherUnread >= 0 && total > otherUnread) chime('notify')
  otherUnread = total
}
// a new message from someone else in the chat that is open: a softer tick
let seen = { conversation: 0, lastId: 0 }
const tickForOpenChat = (conversationId: number, list: ChatMessage[]) => {
  const lastId = list.reduce((m, x) => Math.max(m, x.id), 0)
  if (seen.conversation === conversationId && list.some(m => !m.is_mine && m.id > seen.lastId)) chime('inchat')
  seen = { conversation: conversationId, lastId }
}

const showJump = ref(false)
// how many messages were unread when this chat was opened (the "unread messages" marker)
const unreadFrom = ref(0)
const onMessagesScroll = () => {
  const el = messagesContainer.value
  if (el) showJump.value = el.scrollHeight - el.scrollTop - el.clientHeight > 300
}
watch(() => activeConversation.value?.id, id => { threadSearchOpen.value = false; threadSearch.value = ''; showJump.value = false; if (!id) unreadFrom.value = 0 })
</script>

