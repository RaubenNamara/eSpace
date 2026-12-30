<template>
  <!-- WhatsApp Web layout (assets/whatsapp.css): an icon rail, the chat list, and the open
       conversation on a doodle wallpaper. Full screen - the app's own menu and top bar are hidden
       on chat (route meta fullScreenChat, see MainLayout) and the menu buttons bring the menu in. -->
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
    <section class="w-full md:w-[340px] lg:w-[400px] flex-shrink-0 flex flex-col bg-[var(--wa-panel)] md:border-r border-[var(--wa-border)]" :class="activeConversation ? 'hidden md:flex' : 'flex'">
      <header class="h-16 flex-shrink-0 pl-4 pr-3 flex items-center justify-between">
        <div class="flex items-center gap-2"><AppMenuButton class="md:hidden text-[var(--wa-icon)]" /><h1 class="text-[22px] font-bold text-[var(--wa-text)]">Chats</h1></div>
        <div class="flex items-center gap-0.5">
          <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10" title="New chat" aria-label="New chat" @click="showNewChat = true">
            <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" stroke-width="1.8" /><path stroke-linecap="round" stroke-width="1.8" d="M12 8.5v7M8.5 12h7" /></svg>
          </button>
          <div class="relative" ref="listMenuRef">
            <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10" :class="showListMenu ? 'bg-black/5 dark:bg-white/10' : ''" title="Menu" aria-label="Menu" @click="showListMenu = !showListMenu">
              <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg>
            </button>
            <div v-if="showListMenu" class="absolute right-0 top-full mt-1 w-56 rounded-xl shadow-xl bg-[var(--wa-menu)] py-2 z-30">
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; showNewChat = true">New chat</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; showNewGroup = true">New study group</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; chatFilter = 'unread'">Unread chats</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; showLook = true">Chat look</button>
              <button type="button" class="w-full flex items-center gap-3 text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]" @click="showListMenu = false; chatLook.sound = !chatLook.sound">{{ chatLook.sound ? 'Mute message sounds' : 'Turn on message sounds' }}</button>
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
            :class="chatFilter === f.key ? 'bg-[var(--wa-chip-on)] text-[var(--wa-chip-on-text)] border-transparent font-medium' : 'border-[var(--wa-border)] text-[var(--wa-muted)] hover:bg-[var(--wa-hover)]'"
            @click="chatFilter = f.key"
          >{{ f.label }}<span v-if="f.count" class="ml-1">{{ f.count }}</span></button>
        </div>
      </div>

      <div class="wa-scroll flex-1 overflow-y-auto px-2 pb-2">
        <!-- Creating a study group happens here in Chats -->
        <button v-if="!conversationSearch" type="button" class="w-full flex items-center gap-3 pl-3 pr-0 text-left transition-colors rounded-lg hover:bg-[var(--wa-hover)]" @click="showNewGroup = true">
          <div class="flex-shrink-0 py-2.5">
            <div class="w-[49px] h-[49px] rounded-full flex items-center justify-center text-[var(--wa-on-accent)] bg-[var(--wa-green)]">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-4-4" /></svg>
            </div>
          </div>
          <div class="min-w-0 flex-1 self-stretch flex items-center gap-2 pr-3">
            <div class="min-w-0 flex-1">
              <h3 class="text-[16px] leading-[21px] text-[var(--wa-text)] truncate">Create study group</h3>
              <p class="text-[14px] leading-5 text-[var(--wa-muted)] truncate">Revise with up to four classmates</p>
            </div>
          </div>
        </button>
        <div v-if="loadingConversations" class="text-center py-12 text-[var(--wa-muted)] text-sm">Loading…</div>
        <div v-else-if="conversations.length === 0" class="text-center py-16 px-6">
          <p class="text-sm text-[var(--wa-muted)]">No chats yet. Tap the new chat button to message a classmate, a teacher or your class group.</p>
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
    <section class="flex-1 flex flex-col min-w-0" :class="activeConversation ? 'flex' : 'hidden md:flex'">
      <template v-if="activeConversation">
        <!-- messages selected (press and hold): what can be done with them, in place of the chat's header -->
        <div v-if="selectedMessages.length" class="h-16 flex-shrink-0 px-2 sm:px-4 flex items-center gap-2 bg-[var(--wa-panel)] border-b border-[var(--wa-border)] z-10" role="toolbar" aria-label="Selected messages">
          <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/5" title="Cancel" aria-label="Cancel" @click="selectedIds = []">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" /></svg>
          </button>
          <div class="min-w-0 flex-1">
            <p class="text-[16px] leading-[21px] text-[var(--wa-text)]" aria-live="polite">{{ selectedMessages.length }} selected</p>
            <p v-if="!canDeleteSelected" class="text-[13px] leading-5 text-[var(--wa-muted)] truncate">{{ selectedMessages.length === 1 ? 'Already seen' : 'Some are already seen' }}, so can't be deleted</p>
          </div>
          <button v-if="selectedText" type="button" class="px-3 h-10 rounded-full text-[14.5px] font-medium text-[var(--wa-text)] hover:bg-black/5 dark:hover:bg-white/5" @click="copySelected">Copy</button>
          <button v-if="canDeleteSelected" type="button" class="px-3 h-10 rounded-full text-[14.5px] font-semibold text-red-600 dark:text-red-400 hover:bg-black/5 dark:hover:bg-white/5" @click="deleteMessages(selectedMessages)">Delete</button>
        </div>
        <header v-show="!selectedMessages.length" class="h-16 flex-shrink-0 px-2 sm:px-4 flex items-center gap-3 bg-[var(--wa-panel)] border-b border-[var(--wa-border)] z-10">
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
                <button v-if="block?.can_block" @click="toggleBlock" class="w-full text-left px-5 py-2.5 text-[14.5px] hover:bg-[var(--wa-hover)]" :class="block.blocked_by_me ? 'text-[var(--wa-text)]' : 'text-rose-600 dark:text-rose-400'">{{ block.blocked_by_me ? 'Unblock' : 'Block' }} {{ blockName }}</button>
                <template v-if="activeConversation.type === 'group'">
                  <button @click="openGroupDate" class="w-full text-left px-5 py-2.5 text-[14.5px] text-[var(--wa-text)] hover:bg-[var(--wa-hover)]">Change the date</button>
                  <button @click="leaveGroup" class="w-full text-left px-5 py-2.5 text-[14.5px] text-red-600 dark:text-red-400 hover:bg-[var(--wa-hover)]">Leave group</button>
                </template>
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
                  :selectable="!!row.msg.is_mine && !row.msg.is_call"
                  :selected="selectedIds.includes(row.msg.id)"
                  :selecting="selectedMessages.length > 0"
                  @select="toggleSelected"
                  @delete="deleteMessages([$event])"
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
          <div v-if="block?.blocked_by_me" class="relative px-4 py-3 text-center text-[13.5px] text-[var(--wa-muted)] bg-[var(--wa-panel)] border-t border-[var(--wa-border)]">
            You blocked {{ blockName }}. You can't message each other.
            <button type="button" class="ml-1 font-medium text-[var(--wa-green-dark)] dark:text-[var(--wa-green)] hover:underline" @click="toggleBlock">Unblock</button>
          </div>
          <div v-else-if="block?.blocked_me" class="relative px-4 py-3 text-center text-[13.5px] text-[var(--wa-muted)] bg-[var(--wa-panel)] border-t border-[var(--wa-border)]">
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
        <h2 class="text-[28px] font-light text-[var(--wa-text)]">Tusome Chat</h2>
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
      @close="showNewChat = false"
      @select-contact="startDirectChat"
      @select-class="startClassChat"
    />

    <NewStudyGroupModal v-if="showNewGroup" @close="closeNewGroup" @created="onGroupCreated" />

    <!-- Change a study group's date -->
    <div v-if="groupDateFor" class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-0 sm:p-4" @click.self="groupDateFor = null">
      <form class="w-full sm:max-w-sm rounded-t-2xl sm:rounded-2xl bg-white dark:bg-gray-800 p-5" @submit.prevent="saveGroupDate()">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">When are you revising this by?</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400 truncate">{{ groupDateFor.name }}</p>
        <input v-model="groupDate" type="date" :min="todayDate" class="mt-4 w-full px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm text-gray-900 dark:text-white">
        <div class="mt-5 flex items-center gap-2">
          <button v-if="groupDateWasSet" type="button" class="text-xs font-semibold text-gray-500 hover:underline" @click="groupDate = ''; saveGroupDate()">No date</button>
          <button type="button" class="ml-auto btn-secondary" @click="groupDateFor = null">Cancel</button>
          <button type="submit" class="btn-primary" :disabled="!groupDate">Save</button>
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
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import ConversationListItem from '@/components/chat/ConversationListItem.vue'
import MessageBubble from '@/components/chat/MessageBubble.vue'
import CallButton from '@/components/chat/CallButton.vue'
import ChatLookPanel from '@/components/chat/ChatLookPanel.vue'
import { useChatLook, chatSoundOn } from '@/composables/useChatLook'
import { playChatSound, type ChatSound } from '@/utils/chatSound'
import AppMenuButton from '@/components/chat/AppMenuButton.vue'
import MessageComposer from '@/components/chat/MessageComposer.vue'
import NewChatModal from '@/components/chat/NewChatModal.vue'
import NewStudyGroupModal from '@/components/chat/NewStudyGroupModal.vue'
import { useChatBadgeStore } from '@/stores/chatBadge'
import { useChatLive } from '@/composables/useChatLive'
import { useAuthStore } from '@/stores/auth'
import { openAppSidebar } from '@/utils/appSidebar'
import { resolveAssetUrl } from '@/utils/url'
import { chatText } from '@/utils/chatText'
import '@/assets/whatsapp.css'
import type { Conversation, ChatMessage, ChatContact, ChatClassGroup } from '@/types/chat'
import { useToastStore } from '@/stores/toast'
import { useConfirmStore } from '@/stores/confirm'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const confirmDialog = useConfirmStore()

const API_BASE = '/api/student/chat'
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
const showNewGroup = ref(false)
const classmates = ref<ChatContact[]>([])
const teachers = ref<ChatContact[]>([])
// the school's super admins - anyone can message them
const admins = ref<ChatContact[]>([])
const classGroups = ref<ChatClassGroup[]>([])

const showThreadMenu = ref(false)
// the chat list's own menu (top right)
const showListMenu = ref(false)
const listMenuRef = ref<HTMLElement | null>(null)

// Chat look: colour theme, font, text size, bubbles, wallpaper (ChatLookPanel)
const { rootAttrs: chatLookAttrs, look: chatLook } = useChatLook({ root: true })
const showLook = ref(false)
const threadMenuRef = ref<HTMLElement | null>(null)

const contactTabs = computed(() => [
  { key: 'classmates', label: 'Classmates', contacts: classmates.value },
  { key: 'teachers', label: 'Teachers', contacts: teachers.value },
  ...(admins.value.length ? [{ key: 'admins', label: 'Super admin', contacts: admins.value }] : [])
])

// Quick filters: unread, teachers, classmates, groups
type ChatFilter = 'all' | 'unread' | 'teachers' | 'classmates' | 'groups'
const chatFilter = ref<ChatFilter>('all')
const kindOf = (c: Conversation): Exclude<ChatFilter, 'all' | 'unread'> =>
  c.type !== 'direct' ? 'groups' : c.other_role === 'student' ? 'classmates' : 'teachers'
const chatFilters = computed(() => {
  const count = (k: ChatFilter) => conversations.value.filter(c => (k === 'unread' ? (c.unread_count || 0) > 0 : kindOf(c) === k)).length
  return [
    { key: 'all' as ChatFilter, label: 'All', count: 0 },
    { key: 'unread' as ChatFilter, label: 'Unread', count: count('unread') },
    { key: 'teachers' as ChatFilter, label: 'Teachers', count: 0 },
    { key: 'classmates' as ChatFilter, label: 'Classmates', count: 0 },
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
      classmates.value = response.data.data.classmates || []
      teachers.value = response.data.data.teachers || []
      admins.value = response.data.data.admins || []
    }
  } catch (error) {
    console.error('Failed to load contacts:', error)
  }
}

const loadClassGroups = async () => {
  try {
    const response = await axios.get(`${API_BASE}/classes`)
    if (response.data.success) {
      classGroups.value = response.data.data.classes || []
    }
  } catch (error) {
    console.error('Failed to load class groups:', error)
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

// ---- Study groups: created and looked after here in Chats ----
// ?group=new (from the Ctrl+K menu) opens the create dialog
watch(() => route.query.group, v => { if (v === 'new') showNewGroup.value = true }, { immediate: true })
const closeNewGroup = () => {
  showNewGroup.value = false
  if (route.query.group) router.replace({ query: {} })
}
const onGroupCreated = async (id: number) => {
  closeNewGroup()
  await loadConversations()
  const conv = conversations.value.find(c => c.id === id)
  if (conv) openConversation(conv)
}

const todayDate = new Date().toISOString().slice(0, 10)
const groupDateFor = ref<Conversation | null>(null)
const groupDate = ref('')
const groupDateWasSet = ref(false)
const openGroupDate = async () => {
  showThreadMenu.value = false
  const conv = activeConversation.value
  if (!conv) return
  try {
    const res = await axios.get('/api/student/study-groups')
    const current = (res.data.data.groups || []).find((g: any) => g.id === conv.id)?.target_date || ''
    groupDate.value = current
    groupDateWasSet.value = !!current
    groupDateFor.value = conv
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not open the date')
  }
}
const saveGroupDate = async () => {
  const conv = groupDateFor.value
  if (!conv) return
  try {
    await axios.put(`/api/student/study-groups/${conv.id}`, { target_date: groupDate.value })
    groupDateFor.value = null
    toast.success('Date saved')
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not change the date')
  }
}
const leaveGroup = async () => {
  showThreadMenu.value = false
  const conv = activeConversation.value
  if (!conv) return
  if (!await confirmDialog.open({ title: 'Leave group', message: `Leave "${conv.name}"? You can be added to a new group any time.`, confirmLabel: 'Leave', danger: true })) return
  try {
    await axios.post(`/api/student/study-groups/${conv.id}/leave`)
    activeConversation.value = null
    await loadConversations()
  } catch (err: any) {
    toast.error(err.response?.data?.message || 'Could not leave the group')
  }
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

// ---- Selecting my messages (press and hold) to copy or delete them. Only a message that nobody else
// has seen can be deleted: the server decides (ChatService::deleteUnseen), can_delete only shows it ----
const selectedIds = ref<number[]>([])
const selectedMessages = computed(() => messages.value.filter(m => selectedIds.value.includes(m.id)))
const canDeleteSelected = computed(() => selectedMessages.value.every(m => m.can_delete))
const selectedText = computed(() => selectedMessages.value.map(m => chatText(m.message)).filter(Boolean).join('\n'))
const toggleSelected = (msg: ChatMessage) => {
  selectedIds.value = selectedIds.value.includes(msg.id) ? selectedIds.value.filter(id => id !== msg.id) : [...selectedIds.value, msg.id]
}
watch(() => activeConversation.value?.id, () => { selectedIds.value = [] })
const copySelected = async () => {
  try {
    await navigator.clipboard.writeText(selectedText.value)
    toast.success('Copied')
    selectedIds.value = []
  } catch {
    toast.error('Could not copy')
  }
}
const deleteMessages = async (list: ChatMessage[]) => {
  const conv = activeConversation.value
  if (!conv || !list.length) return
  const one = list.length === 1
  if (!await confirmDialog.open({
    title: one ? 'Delete message?' : `Delete ${list.length} messages?`,
    message: `Nobody has seen ${one ? 'it' : 'them'} yet, so ${one ? 'it' : 'they'} will be removed from this chat for everyone. The super admin can still see ${one ? 'it' : 'them'}.`,
    confirmLabel: 'Delete',
    danger: true
  })) return
  try {
    const response = await axios.post(`${API_BASE}/conversations/${conv.id}/delete-messages`, { ids: list.map(m => m.id) })
    const n = response.data.data.deleted
    if (n < list.length) toast.error(`${n} deleted. The rest had just been seen.`)
    else toast.success(one ? 'Message deleted' : 'Messages deleted')
    if (replyingTo.value && list.some(m => m.id === replyingTo.value?.id)) replyingTo.value = null
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Could not delete the message')
  }
  selectedIds.value = []
  if (activeConversation.value?.id === conv.id) await loadMessages(conv.id, false)
  loadConversations()
}

const handleThreadMenuClickOutside = (event: MouseEvent) => {
  if (showListMenu.value && listMenuRef.value && !listMenuRef.value.contains(event.target as Node)) showListMenu.value = false
  if (showThreadMenu.value && threadMenuRef.value && !threadMenuRef.value.contains(event.target as Node)) {
    showThreadMenu.value = false
  }
}

const startDirectChat = async (contact: ChatContact) => {
  try {
    const response = await axios.post(`${API_BASE}/conversations`, { contact_id: contact.id, contact_role: contact.role })
    if (response.data.success) {
      showNewChat.value = false
      await loadConversations()
      const conv = conversations.value.find(c => c.id === response.data.data.id)
      if (conv) openConversation(conv)
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to start chat')
  }
}

const startClassChat = async (cls: ChatClassGroup) => {
  try {
    const response = await axios.post(`${API_BASE}/conversations`, { type: 'class', class_id: cls.class_id, department_id: cls.department_id })
    if (response.data.success) {
      showNewChat.value = false
      await loadConversations()
      const conv = conversations.value.find(c => c.id === response.data.data.id)
      if (conv) openConversation(conv)
    }
  } catch (error: any) {
    toast.error(error.response?.data?.message || 'Failed to open class chat')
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
  Promise.all([loadConversations(), loadContacts(), loadClassGroups()]).finally(async () => {
    loadingConversations.value = false
    // ?to=super_admin (the floating message button) opens - or starts - the chat with the super admin
    if (route.query.to === 'super_admin') {
      router.replace({ query: {} })
      if (admins.value[0]) await startDirectChat(admins.value[0])
      else toast.error('The super admin cannot be messaged right now')
      return
    }
    openWanted()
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
const homePath = computed(() => `/${auth.userRole || 'student'}/dashboard`)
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

