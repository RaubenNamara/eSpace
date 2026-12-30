<template>
  <!-- Also a class teacher's read-only view of their own stream's chats (route meta streamChats).
       The admin's read-only view of the school's chats, in the same WhatsApp Web layout as the
       teachers' and students' Chat (assets/whatsapp.css): an icon rail, the chat list, the chat on
       its doodle wallpaper. A class or group chat shows how many are in it and how many are online -
       never a list of its learners' names; a direct chat names its two people. Nothing can be sent
       from here: where the message box would be, a note says so. -->
  <div class="wa h-[100dvh] flex overflow-hidden bg-[var(--wa-panel)]" v-bind="chatLookAttrs">
    <!-- Icon rail (tablet and up) -->
    <nav class="hidden md:flex w-16 flex-shrink-0 flex-col items-center justify-between py-3 bg-[var(--wa-rail)] border-r border-[var(--wa-border)]" aria-label="Chat monitoring">
      <div class="flex flex-col items-center gap-1.5">
        <button type="button" :class="[ICON_BTN, 'lg:hidden']" title="Tusome menu" aria-label="Open the Tusome menu" @click="openAppSidebar">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <button type="button" class="w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-text)] bg-black/5 dark:bg-white/10" title="Chats" aria-current="page">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
        </button>
      </div>
      <div class="flex flex-col items-center gap-2">
        <button type="button" :class="ICON_BTN" title="Chat look: colours and font" aria-label="Chat look" @click="showLook = true">
          <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.33 4.32c.43-1.76 2.92-1.76 3.35 0a1.72 1.72 0 002.57 1.06c1.54-.94 3.3.83 2.37 2.37a1.72 1.72 0 001.06 2.57c1.76.43 1.76 2.92 0 3.35a1.72 1.72 0 00-1.06 2.57c.94 1.54-.83 3.3-2.37 2.37a1.72 1.72 0 00-2.57 1.06c-.43 1.76-2.92 1.76-3.35 0a1.72 1.72 0 00-2.57-1.06c-1.54.94-3.3-.83-2.37-2.37a1.72 1.72 0 00-1.06-2.57c-1.76-.43-1.76-2.92 0-3.35a1.72 1.72 0 001.06-2.57c-.94-1.54.83-3.3 2.37-2.37a1.72 1.72 0 002.57-1.06z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
        </button>
        <span class="w-6 h-px bg-[var(--wa-border)]" aria-hidden="true"></span>
        <router-link :to="homePath" :class="ICON_BTN" title="Tusome home">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
        </router-link>
        <img v-if="myPhoto" :src="myPhoto" alt="" class="w-9 h-9 rounded-full object-cover" :title="myName">
        <div v-else class="w-9 h-9 rounded-full bg-[var(--wa-green)] text-[var(--wa-on-accent)] text-xs font-semibold flex items-center justify-center" :title="myName">{{ myInitials }}</div>
      </div>
    </nav>

    <!-- The list of chats -->
    <section class="w-full md:w-[340px] lg:w-[400px] flex-shrink-0 flex flex-col bg-[var(--wa-panel)] md:border-r border-[var(--wa-border)]" :class="activeConversation ? 'hidden md:flex' : 'flex'">
      <header class="h-16 flex-shrink-0 pl-4 pr-3 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
          <AppMenuButton class="md:hidden text-[var(--wa-icon)]" />
          <div class="min-w-0">
            <h1 class="text-[20px] leading-6 font-bold text-[var(--wa-text)] truncate">{{ pageTitle }}</h1>
            <p class="text-[12px] leading-4 text-[var(--wa-muted)] truncate">Read only · {{ conversations.length }} {{ conversations.length === 1 ? 'chat' : 'chats' }} {{ scopeLabel }}</p>
          </div>
        </div>
        <button type="button" :class="ICON_BTN" class="ml-auto flex-shrink-0" :title="chatLook.sound ? 'Mute message sounds' : 'Turn on message sounds'" :aria-label="chatLook.sound ? 'Mute message sounds' : 'Turn on message sounds'" :aria-pressed="!chatLook.sound" @click="chatLook.sound = !chatLook.sound">
          <svg v-if="chatLook.sound" class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H3v6h3l5 4V5zM15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13" /></svg>
          <svg v-else class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H3v6h3l5 4V5zM16 9l5 6M21 9l-5 6" /></svg>
        </button>
        <button type="button" :class="ICON_BTN" class="md:hidden flex-shrink-0" title="Chat look" aria-label="Chat look" @click="showLook = true">
          <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 110-18c4.97 0 9 3.58 9 8 0 2.76-2.24 4-5 4h-1.5a1.5 1.5 0 00-1.2 2.4c.43.57.2 1.6-.7 2.1-.2.1-.4.2-.6.2z" /><circle cx="7.5" cy="10.5" r="1.2" fill="currentColor" stroke="none" /><circle cx="11" cy="7" r="1.2" fill="currentColor" stroke="none" /><circle cx="15.5" cy="7.5" r="1.2" fill="currentColor" stroke="none" /></svg>
        </button>
      </header>

      <div class="px-3 flex-shrink-0 space-y-2">
        <label class="flex items-center gap-3 h-10 px-4 rounded-full bg-[var(--wa-search)] border border-transparent focus-within:border-[var(--wa-green)] focus-within:bg-[var(--wa-input)] transition-colors">
          <svg class="w-4 h-4 flex-shrink-0 text-[var(--wa-icon)]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          <input v-model="conversationSearch" type="text" placeholder="Search chats" class="flex-1 min-w-0 bg-transparent border-0 p-0 text-[15px] text-[var(--wa-text)] placeholder-[var(--wa-muted)] focus:ring-0 focus:outline-none">
        </label>
        <!-- which department's chats (a class teacher: which of their streams, when there are several) -->
        <label v-if="!isStream || departments.length > 1" class="flex items-center gap-3 h-10 pl-4 pr-2 rounded-full bg-[var(--wa-search)] border border-transparent focus-within:border-[var(--wa-green)] transition-colors">
          <svg class="w-4 h-4 flex-shrink-0 text-[var(--wa-icon)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6" /></svg>
          <select v-model="departmentFilter" class="cm-select flex-1 min-w-0 h-full bg-transparent border-0 p-0 pr-6 text-[14.5px] text-[var(--wa-text)] focus:ring-0 focus:outline-none cursor-pointer" :aria-label="isStream ? 'Stream' : 'Department'" @change="onDepartmentChange">
            <option value="">{{ isStream ? 'All my streams' : 'All departments' }}</option>
            <option v-for="dept in departments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
          </select>
          <svg class="w-4 h-4 -ml-7 mr-2 flex-shrink-0 pointer-events-none text-[var(--wa-icon)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
        </label>
        <!-- which kind of chat -->
        <div class="pt-1 pb-2 flex gap-2 overflow-x-auto [scrollbar-width:none]" role="tablist" aria-label="Kind of chat">
          <button
            v-for="k in KINDS"
            :key="k.key"
            type="button"
            role="tab"
            class="flex-shrink-0 px-3 py-[5px] rounded-full text-[14px] transition-colors border"
            :class="kind === k.key ? 'bg-[var(--wa-chip-on)] text-[var(--wa-chip-on-text)] border-transparent font-medium' : 'border-[var(--wa-border)] text-[var(--wa-muted)] hover:bg-[var(--wa-hover)]'"
            :aria-selected="kind === k.key"
            @click="kind = k.key"
          >{{ k.label }}<span class="ml-1 tabular-nums opacity-80">{{ countOf(k.key) }}</span></button>
        </div>
      </div>

      <div class="wa-scroll flex-1 overflow-y-auto px-2 pb-2">
        <div v-if="loading" class="space-y-1 px-1">
          <div v-for="i in 7" :key="i" class="h-[68px] rounded-xl bg-[var(--wa-hover)] animate-pulse"></div>
        </div>
        <p v-else-if="conversations.length === 0" class="text-center py-16 px-6 text-sm text-[var(--wa-muted)]">{{ loadError || 'No chats yet.' }}</p>
        <p v-else-if="filteredConversations.length === 0" class="text-center py-16 px-6 text-sm text-[var(--wa-muted)]">{{ conversationSearch ? `No chats match "${conversationSearch}".` : 'No chats of this kind.' }}</p>
        <button
          v-for="conv in filteredConversations"
          :key="conv.id"
          type="button"
          class="wa-conversation-row w-full flex items-center gap-3 pl-3 pr-3 text-left transition-colors rounded-xl"
          :class="activeConversation?.id === conv.id ? 'bg-[var(--wa-active)] wa-conversation-row-active' : 'hover:bg-[var(--wa-hover)]'"
          @click="openConversation(conv)"
        >
          <span class="py-2.5 flex-shrink-0">
            <span class="w-[49px] h-[49px] rounded-full flex items-center justify-center text-white font-semibold" :style="{ background: avatarColor(conv) }" aria-hidden="true">
              <svg v-if="conv.type !== 'direct'" class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-4-4" /></svg>
              <template v-else>{{ initials(conv.name) }}</template>
            </span>
          </span>
          <span class="min-w-0 flex-1">
            <span class="flex items-baseline gap-2">
              <span class="text-[16px] leading-[21px] text-[var(--wa-text)] truncate">{{ titleOf(conv) }}</span>
              <span v-if="conv.last_message" class="ml-auto text-[12px] flex-shrink-0" :class="conv.unread_count ? 'wa-unread-time' : 'text-[var(--wa-muted)]'">{{ formatTime(conv.last_message.created_at) }}</span>
            </span>
            <span class="mt-0.5 flex items-center gap-2 min-h-[20px]">
              <span class="text-[14px] leading-5 text-[var(--wa-muted)] truncate flex-1 min-w-0">
                <template v-if="conv.last_message"><span v-if="conv.last_message.deleted" class="font-bold text-red-600 dark:text-red-400" title="Deleted by the student">✕ </span>{{ firstName(conv.last_message.sender_name) }}: {{ chatText(conv.last_message.message) || previewAttachment(conv.last_message.attachment_type) }}</template>
                <span v-else class="italic">No messages yet</span>
              </span>
              <span class="cm-badge flex-shrink-0" :class="`cm-badge-${conv.type}`">{{ typeLabel(conv.type) }}</span>
              <!-- new since this admin last opened it; opening the chat clears it -->
              <span
                v-if="conv.unread_count && activeConversation?.id !== conv.id"
                class="wa-unread-badge flex-shrink-0 min-w-[20px] h-5 px-1.5 rounded-full text-[12px] font-semibold flex items-center justify-center"
                :aria-label="`${conv.unread_count} new`"
              >{{ conv.unread_count > 999 ? '999+' : conv.unread_count }}</span>
            </span>
          </span>
        </button>
      </div>
    </section>

    <!-- The chat being read -->
    <section class="flex-1 flex flex-col min-w-0" :class="activeConversation ? 'flex' : 'hidden md:flex'">
      <template v-if="activeConversation">
        <header class="h-16 flex-shrink-0 px-2 sm:px-4 flex items-center gap-3 bg-[var(--wa-panel)] border-b border-[var(--wa-border)] z-10">
          <button type="button" class="md:hidden p-1 text-[var(--wa-icon)]" aria-label="Back to the chats" @click="activeConversation = null">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
          </button>
          <span class="w-10 h-10 flex-shrink-0 rounded-full flex items-center justify-center text-white text-sm font-semibold" :style="{ background: avatarColor(activeConversation) }" aria-hidden="true">
            <svg v-if="activeConversation.type !== 'direct'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-4-4" /></svg>
            <template v-else>{{ initials(activeConversation.name) }}</template>
          </span>
          <div class="min-w-0 flex-1">
            <h2 class="text-[16px] leading-[21px] text-[var(--wa-text)] truncate">{{ titleOf(activeConversation) }}</h2>
            <!-- who is in it: the two people of a direct chat; only the numbers for a class or group -->
            <p v-if="activeConversation.type === 'direct'" class="text-[13px] leading-5 text-[var(--wa-muted)] truncate flex items-center gap-3">
              <span v-for="pp in (activeConversation.participants || [])" :key="`${pp.role}-${pp.id}`" class="inline-flex items-center gap-1.5 min-w-0">
                <span class="w-2 h-2 rounded-full flex-shrink-0" :class="pp.is_online ? 'bg-emerald-500' : 'bg-[var(--wa-border)]'" :title="pp.is_online ? 'Online' : 'Offline'"></span>
                <span class="truncate">{{ niceName(pp.name) }}<span class="opacity-70 hidden sm:inline"> · {{ roleLabel(pp.role) }}</span></span>
              </span>
            </p>
            <p v-else class="text-[13px] leading-5 text-[var(--wa-muted)] truncate">{{ membersLine(activeConversation) }}</p>
          </div>
          <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[var(--wa-chip-on)] text-[12px] font-medium text-[var(--wa-chip-on-text)] flex-shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z" /><circle cx="12" cy="12" r="3" /></svg>
            Read only
          </span>
          <button type="button" :class="[ICON_BTN, threadSearchOpen ? 'bg-black/5 dark:bg-white/10' : '']" title="Search in this chat" aria-label="Search in this chat" @click="toggleThreadSearch">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
          </button>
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
                  <!-- who sent each message: a name and a small avatar on the first of each sender's run -->
                  <template v-for="row in messageRows" :key="row.msg.id">
                    <div v-if="row.day" class="flex justify-center my-3">
                      <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">{{ row.day }}</span>
                    </div>
                    <MessageBubble
                      :message="row.msg"
                      :tail="row.tail"
                      :show-avatar="row.tail"
                      :show-sender-name="true"
                      :read-only="true"
                      @preview-image="previewImage = $event"
                    />
                  </template>
                  <div v-if="messages.length === 0" class="flex justify-center mt-6">
                    <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">No messages in this chat yet.</span>
                  </div>
                  <div v-else-if="threadSearch && messageRows.length === 0" class="flex justify-center mt-6">
                    <span class="px-3 py-1.5 rounded-lg text-[12.5px] bg-[var(--wa-date)] text-[var(--wa-muted)] shadow-sm">No messages match "{{ threadSearch }}"</span>
                  </div>
                </template>
              </div>
            </div>
            <button v-if="showJump" type="button" class="absolute right-5 bottom-4 w-10 h-10 rounded-full bg-[var(--wa-panel)] shadow-lg flex items-center justify-center text-[var(--wa-icon)]" title="Scroll to bottom" @click="scrollToBottom">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
            </button>
          </div>
          <!-- where the message box would be: monitoring only -->
          <div class="relative px-2 sm:px-4 pt-1 pb-2.5 sm:pb-3">
            <div class="flex items-center justify-center gap-2 min-h-[50px] px-4 rounded-[26px] bg-[var(--wa-input)] shadow-[var(--wa-shadow)] text-[13.5px] text-[var(--wa-muted)] text-center">
              <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" /><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3" /></svg>
              You are monitoring this chat. Nothing can be sent from here.
            </div>
          </div>
        </div>
      </template>

      <!-- nothing open -->
      <div v-else class="flex-1 flex flex-col items-center justify-center text-center px-8 bg-[var(--wa-welcome)]">
        <div class="w-24 h-24 rounded-full bg-[var(--wa-chip-on)] flex items-center justify-center mb-6">
          <svg class="w-12 h-12 text-[var(--wa-green)]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z" /><circle cx="12" cy="12" r="3" /></svg>
        </div>
        <h2 class="text-[28px] font-light text-[var(--wa-text)]">{{ pageTitle }}</h2>
        <p class="mt-8 text-[13px] text-[var(--wa-muted)] flex items-center gap-1.5">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
          {{ isStream ? 'Learners\' private chats with staff are not shown here.' : 'Class and group chats show member counts, not names.' }}
        </p>
      </div>
    </section>

    <div v-if="previewImage" class="fixed inset-0 bg-black/80 z-[60] flex items-center justify-center p-4 cursor-zoom-out" @click="previewImage = null">
      <img :src="previewImage" alt="" class="max-w-full max-h-full rounded-lg">
    </div>
    <ChatLookPanel v-if="showLook" @close="showLook = false" />
  </div>
</template>

<script setup lang="ts">
import { niceName } from '@/components/dashboard/teacher/time'
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import axios from 'axios'
import { useRoute } from 'vue-router'
import MessageBubble from '@/components/chat/MessageBubble.vue'
import ChatLookPanel from '@/components/chat/ChatLookPanel.vue'
import { useChatLook, chatSoundOn } from '@/composables/useChatLook'
import { playChatSound, type ChatSound } from '@/utils/chatSound'
import AppMenuButton from '@/components/chat/AppMenuButton.vue'
import { useAuthStore } from '@/stores/auth'
import { openAppSidebar } from '@/utils/appSidebar'
import { resolveAssetUrl } from '@/utils/url'
import { chatText } from '@/utils/chatText'
import '@/assets/whatsapp.css'
import type { Conversation, ChatMessage } from '@/types/chat'

// The admin watches the whole school; a class teacher only their own stream (the server decides)
const isStream = useRoute().meta.streamChats === true
const API_BASE = isStream ? '/api/teacher/chat/streams' : '/api/admin/chat'
const pageTitle = isStream ? 'Stream chats' : 'Chat monitoring'
const loadError = ref('')

// Chat look: colour theme, font, text size, bubbles, wallpaper (ChatLookPanel)
const { rootAttrs: chatLookAttrs, look: chatLook } = useChatLook({ root: true })
const showLook = ref(false)

const conversations = ref<Conversation[]>([])
const conversationSearch = ref('')
const activeConversation = ref<Conversation | null>(null)
const messages = ref<ChatMessage[]>([])
const loading = ref(false)
const loadingMessages = ref(false)
const previewImage = ref<string | null>(null)
const departments = ref<{ id: number; name: string }[]>([])
const departmentFilter = ref('')
const scopeLabel = computed(() => {
  if (!isStream) return 'across the school'
  const picked = departments.value.find(d => String(d.id) === String(departmentFilter.value)) || (departments.value.length === 1 ? departments.value[0] : null)
  return picked ? `in ${picked.name}` : 'in your streams'
})

// each message with a day chip when the day changes, and whether it starts a sender's run (tail):
// the bubble names its sender only on the first message of a run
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
const messageRows = computed(() => {
  const q = threadSearch.value.trim().toLowerCase()
  const list = q ? messages.value.filter(m => (m.message || '').toLowerCase().includes(q)) : messages.value
  return list.map((msg, i) => {
    const prev = list[i - 1]
    const newDay = !prev || dayKey(prev.created_at) !== dayKey(msg.created_at)
    const sameSender = !!prev && prev.sender_id === msg.sender_id && prev.sender_role === msg.sender_role
    return { msg, day: newDay ? dayLabel(msg.created_at) : '', tail: newDay || !sameSender }
  })
})

// which kind of chat the list shows
type Kind = 'all' | 'class' | 'group' | 'direct'
const KINDS: { key: Kind; label: string }[] = [{ key: 'all', label: 'All' }, { key: 'class', label: 'Classes' }, { key: 'group', label: 'Groups' }, { key: 'direct', label: 'Direct' }]
const kind = ref<Kind>('all')
const ofKind = (c: Conversation, k: Kind) => k === 'all' || (k === 'group' ? c.type === 'group' || c.type === 'announcement' : c.type === k)
const countOf = (k: Kind) => conversations.value.filter(c => ofKind(c, k)).length

const filteredConversations = computed(() => {
  const q = conversationSearch.value.trim().toLowerCase()
  return conversations.value.filter(c => ofKind(c, kind.value) && (!q || c.name.toLowerCase().includes(q)))
})

const typeLabel = (t: string) => ({ class: 'Class', group: 'Group', announcement: 'Notice', direct: 'Direct' } as Record<string, string>)[t] || 'Chat'
// a direct chat's two names, written nicely ("Ahwera Rabwon & Nakato Sarah")
const titleOf = (c: Conversation) => (c.type === 'direct' ? c.name.split(' & ').map(n => niceName(n)).join(' & ') : c.name)
// a class or group chat: how many are in it, not who
const membersLine = (c: Conversation) => {
  const m = c.members
  if (!m) return ''
  const learners = `${m.students} ${m.students === 1 ? 'learner' : 'learners'}`
  const teachers = `${m.teachers} ${m.teachers === 1 ? 'teacher' : 'teachers'}`
  // all of one kind: just that ("177 learners"); a mix: the total and the split
  const who = m.students && m.teachers ? `${m.total} members: ${learners}, ${teachers}` : m.teachers ? teachers : m.students ? learners : `${m.total} ${m.total === 1 ? 'member' : 'members'}`
  return `${who} · ${m.online} online`
}
// a steady colour per chat, from the same tones as the teachers' and students' chat list
const AVATAR_COLORS = ['#1b3fa0', '#3a5fc4', '#5f80d8', '#34b7f1', '#7f66ff', '#e542a3', '#fa6533', '#54656f', '#14307d']
const avatarColor = (c: Conversation) => AVATAR_COLORS[Math.abs(c.id) % AVATAR_COLORS.length]
const firstName = (name: string) => niceName(name || '').split(' ')[0]
const roleLabel = (r: string) => ({ student: 'Student', teacher: 'Teacher', hod: 'HOD', admin: 'Admin' } as Record<string, string>)[r] || r

const ICON_BTN = 'w-10 h-10 rounded-full flex items-center justify-center text-[var(--wa-icon)] hover:bg-black/5 dark:hover:bg-white/10'
const auth = useAuthStore()
const myName = computed(() => auth.userName)
const myInitials = computed(() => String(auth.userName || '?').split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase())
const myPhoto = computed(() => ((auth.user as any)?.profile_photo ? resolveAssetUrl((auth.user as any).profile_photo) : ''))
const homePath = computed(() => `/${auth.userRole || 'admin'}/dashboard`)

// search inside the open chat
const threadSearchOpen = ref(false)
const threadSearch = ref('')
const threadSearchInput = ref<HTMLInputElement | null>(null)
const toggleThreadSearch = () => {
  threadSearchOpen.value = !threadSearchOpen.value
  if (!threadSearchOpen.value) threadSearch.value = ''
  else nextTick(() => threadSearchInput.value?.focus())
}

// keep to the newest message, with a button back down after scrolling up
const messagesContainer = ref<HTMLElement | null>(null)
const scrollToBottom = () => nextTick(() => { if (messagesContainer.value) messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight })
const showJump = ref(false)
const onMessagesScroll = () => {
  const el = messagesContainer.value
  if (el) showJump.value = el.scrollHeight - el.scrollTop - el.clientHeight > 300
}
watch(() => activeConversation.value?.id, () => { threadSearchOpen.value = false; threadSearch.value = ''; showJump.value = false })

const initials = (name: string) => name.split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase() || '?'

const previewAttachment = (type: string | null) => {
  const labels: Record<string, string> = { image: 'Photo', audio: 'Voice message', video: 'Video', file: 'File' }
  return type ? labels[type] || 'Attachment' : ''
}

const formatTime = (dateString: string) => {
  const date = new Date(dateString)
  const now = new Date()
  const isToday = date.toDateString() === now.toDateString()
  if (isToday) return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
  const yesterday = new Date(); yesterday.setDate(now.getDate() - 1)
  if (date.toDateString() === yesterday.toDateString()) return 'Yesterday'
  return date.toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

const loadDepartments = async () => {
  try {
    const response = await axios.get(isStream ? API_BASE : '/api/admin/departments')
    if (response.data.success) {
      departments.value = (isStream ? response.data.data?.streams : response.data.data) || []
    }
  } catch (error) {
    console.error('Failed to load departments:', error)
  }
}

const loadConversations = async () => {
  try {
    // a fresh number each time, so no cache in between can answer with an old list
    const params: Record<string, string> = { _: String(Date.now()) }
    if (departmentFilter.value) params[isStream ? 'class_id' : 'department_id'] = String(departmentFilter.value)
    const response = await axios.get(`${API_BASE}/conversations`, { params })
    if (response.data.success) {
      conversations.value = response.data.data.conversations || []
      loadError.value = ''
      chimeForNewMessages()
    }
  } catch (error: any) {
    // no longer this stream's class teacher: nothing of it stays on the screen
    if (isStream && error?.response?.status === 403) {
      conversations.value = []
      activeConversation.value = null
      messages.value = []
      loadError.value = 'Only the class teacher of a stream can see its chats.'
    }
    console.error('Failed to load conversations:', error)
  }
}

const loadMessages = async (conversationId: number, showLoading = true) => {
  if (showLoading) loadingMessages.value = true
  try {
    const response = await axios.get(`${API_BASE}/conversations/${conversationId}`, { params: { _: Date.now() } })
    if (response.data.success) {
      const el = messagesContainer.value
      const wasAtBottom = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 100
      const list: ChatMessage[] = response.data.data.messages || []
      tickForOpenChat(conversationId, list)
      messages.value = list
      if (wasAtBottom || showLoading) scrollToBottom()
    }
  } catch (error) {
    console.error('Failed to load messages:', error)
  } finally {
    loadingMessages.value = false
  }
}

// --- New-message sounds while monitoring (utils/chatSound; muted from the header or Chat look) ---
const chime = (kind: ChatSound) => { if (chatSoundOn()) playChatSound(kind) }
// the newest message across the chats listed: newer than last time (and not in the chat being
// read, which ticks instead) means a new message somewhere in the school
let newestSeen = ''
const chimeForNewMessages = () => {
  let newest = ''
  let newestConv = 0
  for (const c of conversations.value) {
    const at = c.last_message?.created_at || ''
    if (at > newest) { newest = at; newestConv = c.id }
  }
  if (newestSeen && newest > newestSeen && newestConv !== activeConversation.value?.id) chime('notify')
  if (newest > newestSeen) newestSeen = newest
}
// the chat being read: a message newer than the last one seen ticks
let seen = { conversation: 0, lastId: 0 }
const tickForOpenChat = (conversationId: number, list: ChatMessage[]) => {
  const lastId = list.reduce((m, x) => Math.max(m, x.id), 0)
  if (seen.conversation === conversationId && lastId > seen.lastId) chime('inchat')
  seen = { conversation: conversationId, lastId }
}
// another department: its chats are a fresh start, not new messages
const onDepartmentChange = () => {
  newestSeen = ''
  loadConversations()
}

const openConversation = (conv: Conversation) => {
  activeConversation.value = conv
  // seen: the light-green count goes at once (opening it marks it read on the server too)
  conv.unread_count = 0
  loadMessages(conv.id)
}

// coming back to the tab: check at once (a browser slows timers in a tab that isn't being looked at)
const onTabVisible = () => {
  if (document.visibilityState !== 'visible') return
  loadConversations()
  if (activeConversation.value) loadMessages(activeConversation.value.id, false)
}

let pollTimer: number | null = null

onMounted(() => {
  loading.value = true
  Promise.all([loadConversations(), loadDepartments()]).finally(() => { loading.value = false })
  pollTimer = window.setInterval(() => {
    loadConversations()
    if (activeConversation.value) loadMessages(activeConversation.value.id, false)
  }, 8000)
  document.addEventListener('visibilitychange', onTabVisible)
})

onBeforeUnmount(() => {
  if (pollTimer) window.clearInterval(pollTimer)
  document.removeEventListener('visibilitychange', onTabVisible)
})
</script>

<style>
/* the department picker: its own small arrow, on the theme's colours */
.cm-select { appearance: none; -webkit-appearance: none; background-image: none; }
.cm-select option { color: #111827; background: #fff; }
/* what kind of chat a row is (Class / Group / Direct) */
.cm-badge { padding: 0.05rem 0.45rem; border-radius: 9999px; font-size: 0.66rem; font-weight: 600; letter-spacing: 0.01em; }
.cm-badge-class { background: #e4efff; color: #1a5fd0; }
.cm-badge-group, .cm-badge-announcement { background: #ede7ff; color: #5b3bd6; }
.cm-badge-direct { background: #e6f6ef; color: #0b7a52; }
.dark .cm-badge-class { background: rgba(59, 130, 246, 0.18); color: #93c5fd; }
.dark .cm-badge-group, .dark .cm-badge-announcement { background: rgba(139, 92, 246, 0.2); color: #c4b5fd; }
.dark .cm-badge-direct { background: rgba(16, 185, 129, 0.18); color: #6ee7b7; }
</style>
