<template>
  <!-- One message, WhatsApp Web style (assets/whatsapp.css): light-green when mine, white when
       theirs, a tail on the first of a run, time and ticks tucked into the bottom-right corner. -->
  <div
    class="flex px-[4%] sm:px-[7%]"
    :class="[message.is_mine ? 'justify-end' : 'justify-start', tail ? 'mt-2' : 'mt-0.5', selectable ? 'wa-hold' : '', selected ? 'wa-selected' : '']"
    :aria-selected="selecting && selectable ? !!selected : undefined"
    @pointerdown="press"
    @pointermove="moved"
    @pointerup="letGo"
    @pointercancel="letGo"
    @contextmenu="onContextMenu"
    @click.capture="onClick"
  >
    <!-- group chats: who sent it, as a small avatar on the first of their run -->
    <div v-if="showAvatar !== undefined && !message.is_mine" class="w-8 flex-shrink-0 mr-1.5">
      <div v-if="showAvatar" class="w-7 h-7 rounded-full flex items-center justify-center text-[11px] font-semibold text-white" :style="{ background: nameColor }">{{ initials }}</div>
    </div>

    <div class="group relative max-w-[85%] sm:max-w-[65%]">
      <div
        class="wa-bubble px-2 pt-1.5 pb-1.5"
        :class="[message.is_mine ? 'wa-bubble-out' : 'wa-bubble-in', tail ? (message.is_mine ? 'wa-tail-out' : 'wa-tail-in') : '']"
      >
        <!-- only the super admin is sent these: gone from the chat for everyone else -->
        <p v-if="message.deleted_at" class="flex items-center gap-1.5 mb-1 text-[12.5px] font-semibold text-red-600 dark:text-red-400">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M5 5l14 14M19 5L5 19" /></svg>
          Deleted by the student at {{ formatTime(message.deleted_at) }}
        </p>
        <p v-if="showSenderName && tail" class="wa-sender text-[0.88em] font-semibold leading-5 -mt-0.5 mb-0.5" :style="{ '--wa-name': nameColor }">
          {{ niceName(message.sender_name || '') }}
        </p>

        <!-- Reply quote -->
        <button
          v-if="message.reply_to"
          @click="$emit('scroll-to', message.reply_to.id)"
          class="block w-full text-left mb-1 px-2 py-1.5 rounded-md border-l-4 border-[var(--wa-green)] bg-[var(--wa-quote)]"
        >
          <p class="text-[12.8px] font-medium truncate text-[var(--wa-green-dark)] dark:text-[var(--wa-green)]">
            {{ message.reply_to.sender_name ? niceName(message.reply_to.sender_name) : 'Message' }}
          </p>
          <p class="text-[13px] truncate text-[var(--wa-muted)]">{{ chatText(message.reply_to.message) || 'Attachment' }}</p>
        </button>

        <!-- Attachment -->
        <div v-if="message.attachment_type === 'image'" class="mb-1 -mx-1 -mt-0.5">
          <img :src="resolveAssetUrl(message.attachment)" @click="$emit('preview-image', resolveAssetUrl(message.attachment))" class="rounded-md max-h-72 w-auto cursor-pointer" :alt="message.attachment_name || 'Image'">
        </div>
        <div v-else-if="message.attachment_type === 'audio'" class="mb-1 min-w-[220px]">
          <AudioPlayer :src="resolveAssetUrl(message.attachment)" :is-mine="message.is_mine" />
        </div>
        <video v-else-if="message.attachment_type === 'video'" :src="resolveAssetUrl(message.attachment)" controls class="mb-1 rounded-md max-h-72 max-w-full"></video>
        <!-- a document (PDF, Word...): Open shows it in a new tab, Download saves it to the device
             under the name it was sent with (file.php ?download=1) -->
        <div v-else-if="message.attachment_type === 'file'" class="mb-1 min-w-[220px] max-w-[300px] rounded-md bg-[var(--wa-quote)] overflow-hidden">
          <a :href="fileUrl" target="_blank" rel="noopener" class="flex items-center gap-2.5 px-3 py-2.5 hover:opacity-90" :title="`Open ${fileName}`">
            <span class="flex-shrink-0 w-9 h-11 rounded flex items-end justify-center pb-1 text-[9px] font-bold text-white" :class="fileExt === 'PDF' ? 'bg-rose-600' : 'bg-indigo-600'" aria-hidden="true">{{ fileExt || 'FILE' }}</span>
            <span class="min-w-0">
              <span class="block text-sm font-medium truncate">{{ fileName }}</span>
              <span class="block text-xs text-[var(--wa-muted)]">{{ [fileExt, fileSize].filter(Boolean).join(' · ') }}</span>
            </span>
          </a>
          <div class="grid grid-cols-2 border-t border-black/10 dark:border-white/10 text-[13px] font-semibold text-[var(--wa-green-dark)] dark:text-[var(--wa-green)]">
            <a :href="fileUrl" target="_blank" rel="noopener" class="py-2 text-center hover:bg-black/5 dark:hover:bg-white/5">Open</a>
            <a :href="downloadUrl" :download="fileName" class="py-2 text-center border-l border-black/10 dark:border-white/10 hover:bg-black/5 dark:hover:bg-white/5">Download</a>
          </div>
        </div>

        <!-- a formatted message (cleaned on the server and again here): its own block, the time under it -->
        <div v-if="richHtml" class="wa-rich" v-html="richHtml"></div>

        <!-- a voice call: how it went, with a way to ring back one that was missed -->
        <div v-if="message.is_call" class="flex items-center gap-2.5 py-0.5 min-w-[190px]">
          <span class="flex-shrink-0 w-9 h-9 rounded-full flex items-center justify-center text-white" :class="callMissed ? 'bg-rose-600' : 'bg-indigo-600'"><CallIcon name="phone" class="w-[18px] h-[18px]" /></span>
          <span class="min-w-0">
            <span class="block font-medium">{{ callLabel }}</span>
            <button v-if="callMissed && !readOnly" type="button" class="text-[13px] font-semibold text-[var(--wa-green-dark)] dark:text-[var(--wa-green)] hover:underline" @click="$emit('call')">Call back</button>
          </span>
        </div>

        <!-- text, with the time and ticks floating into its last line like WhatsApp; web addresses
             in a plain message become links (built as elements - the text is never HTML) -->
        <p class="flow-root whitespace-pre-wrap break-words">
          <span v-if="!richHtml && !message.is_call && message.message"><template v-for="(part, i) in textParts" :key="i"><a v-if="part.href" :href="part.href" target="_blank" rel="noopener noreferrer nofollow" class="wa-link">{{ part.text }}</a><template v-else>{{ part.text }}</template></template></span>
          <span class="float-right ml-2.5 mt-1.5 -mb-0.5 flex items-center gap-0.5 text-[11px] leading-[15px] text-[var(--wa-muted)] select-none">
            {{ formatTime(message.created_at) }}
            <!-- one grey = sent, two grey = delivered, two blue = read -->
            <svg v-if="message.is_mine && !readOnly" class="w-[18px] h-[15px] flex-shrink-0" viewBox="0 0 18 15" fill="none" :style="{ color: tick === 'read' ? 'var(--wa-tick-read)' : 'var(--wa-tick)' }">
              <title>{{ tick === 'read' ? 'Read' : tick === 'delivered' ? 'Delivered' : 'Sent' }}</title>
              <path v-if="tick === 'sent'" d="M4 7.6l3.4 3.4L14 4.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
              <template v-else>
                <path d="M1.5 7.6l3.4 3.4L11.5 4.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M7.5 9.9l1.1 1.1L15.2 4.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
              </template>
            </svg>
          </span>
        </p>
      </div>

      <!-- reply, on hover (like WhatsApp's message menu) -->
      <button
        v-if="!readOnly && !selecting && !message.deleted_at"
        @click="$emit('reply', message)"
        class="absolute top-1/2 -translate-y-1/2 opacity-0 group-hover:opacity-100 transition-opacity w-8 h-8 rounded-full bg-[var(--wa-panel)] shadow flex items-center justify-center text-[var(--wa-icon)]"
        :class="message.is_mine ? '-left-10' : '-right-10'"
        title="Reply"
        aria-label="Reply"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l-7 7 7 7m-7-7h13a5 5 0 015 5v1"></path>
        </svg>
      </button>
      <!-- with a mouse: delete, beside reply (on a phone, press and hold the message) -->
      <button
        v-if="message.can_delete && !selecting"
        type="button"
        class="hidden [@media(hover:hover)]:flex absolute top-1/2 -translate-y-1/2 -left-[76px] opacity-0 group-hover:opacity-100 focus:opacity-100 transition-opacity w-8 h-8 rounded-full bg-[var(--wa-panel)] shadow items-center justify-center text-red-600 dark:text-red-400"
        title="Delete"
        aria-label="Delete message"
        @click="$emit('delete', message)"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6m4-6v6M6 7l1 12a2 2 0 002 2h6a2 2 0 002-2l1-12M9 7V4h6v3" /></svg>
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue'
import AudioPlayer from './AudioPlayer.vue'
import CallIcon from './CallIcon.vue'
import type { ChatMessage } from '@/types/chat'
import { resolveAssetUrl } from '@/utils/url'
import { chatText, linkParts } from '@/utils/chatText'
import { safeChatHtml } from '@/utils/safeHtml'
import { niceName } from '@/components/dashboard/teacher/time'
import '@/assets/whatsapp.css'

const props = defineProps<{
  message: ChatMessage
  showSenderName?: boolean
  readOnly?: boolean
  /** first message of a run from the same sender - gets the bubble tail and a little more space */
  tail?: boolean
  /** group chats: undefined = no avatar column; true/false = show the sender's avatar / keep its space */
  showAvatar?: boolean
  /** press and hold selects it (and a tap, once something is selected) */
  selectable?: boolean
  selected?: boolean
  selecting?: boolean
}>()
const emit = defineEmits<{ reply: [ChatMessage]; 'scroll-to': [number]; 'preview-image': [string]; call: []; select: [ChatMessage]; delete: [ChatMessage] }>()

// ---- press and hold (touch or pen) selects the message, as on WhatsApp ----
const HOLD_MS = 450
let holding = 0
let held = false
let from = { x: 0, y: 0 }
const letGo = () => { window.clearTimeout(holding); holding = 0 }
const press = (e: PointerEvent) => {
  held = false
  letGo()
  if (!props.selectable || props.selecting || e.pointerType === 'mouse') return
  from = { x: e.clientX, y: e.clientY }
  holding = window.setTimeout(() => {
    holding = 0
    held = true
    navigator.vibrate?.(15)
    emit('select', props.message)
  }, HOLD_MS)
}
// the finger is scrolling, not holding
const moved = (e: PointerEvent) => { if (holding && Math.hypot(e.clientX - from.x, e.clientY - from.y) > 10) letGo() }
// the phone's own menu would open on top
const onContextMenu = (e: Event) => { if (holding || held) e.preventDefault() }
const onClick = (e: Event) => {
  // the click that ends a hold does nothing more; while selecting, a tap adds or takes away
  if (held) held = false
  else if (props.selecting) { if (props.selectable) emit('select', props.message) }
  else return
  e.preventDefault()
  e.stopPropagation()
}
onBeforeUnmount(letGo)

// computed once per message, not on every render of a long conversation
const richHtml = computed(() => safeChatHtml(props.message.message_html))
const textParts = computed(() => linkParts(chatText(props.message.message)))

// "Missed voice call" is what it was for the person called; the caller is told nobody answered
const callMissed = computed(() => !!props.message.is_call && !props.message.is_mine && props.message.message.startsWith('Missed'))
const callLabel = computed(() => (props.message.is_mine && props.message.message.startsWith('Missed') ? 'Voice call, no answer' : props.message.message))

// a sent document: where it opens, where it downloads, and what it is
const fileUrl = computed(() => resolveAssetUrl(props.message.attachment))
const fileName = computed(() => props.message.attachment_name || String(props.message.attachment || '').split('/').pop() || 'File')
const fileExt = computed(() => (fileName.value.includes('.') ? fileName.value.split('.').pop()!.toUpperCase().slice(0, 4) : ''))
const fileSize = computed(() => {
  const b = props.message.attachment_size
  if (!b) return ''
  return b >= 1024 * 1024 ? `${(b / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`
})
const downloadUrl = computed(() => {
  const url = fileUrl.value
  if (!url) return ''
  return `${url}${url.includes('?') ? '&' : '?'}download=1&name=${encodeURIComponent(fileName.value)}`
})

// older servers only send is_read
const tick = computed(() => props.message.status ?? (props.message.is_read ? 'read' : 'sent'))

// each group member keeps one colour for their name, as on WhatsApp
const NAME_COLORS = ['#e542a3', '#02a698', '#7f66ff', '#d3396d', '#1f7aec', '#fa6533', '#6bcbef', '#a62c71', '#14307d', '#ff8b53']
const nameColor = computed(() => {
  const key = `${props.message.sender_role}:${props.message.sender_id}`
  let h = 0
  for (let i = 0; i < key.length; i++) h = (h * 31 + key.charCodeAt(i)) >>> 0
  return NAME_COLORS[h % NAME_COLORS.length]
})
const initials = computed(() => niceName(props.message.sender_name || '').split(/\s+/).filter(Boolean).map(w => w[0]).join('').slice(0, 2).toUpperCase() || '?')

const formatTime = (dateString: string) => {
  return new Date(dateString).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
}
</script>
