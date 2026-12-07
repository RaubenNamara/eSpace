import { defineStore } from 'pinia'
import { ref } from 'vue'
import axios from 'axios'
import { useAuthStore } from './auth'
import { playChatSound } from '@/utils/chatSound'
import { chatSoundOn } from '@/composables/useChatLook'

/**
 * Shared unread-message count for the header Messages icon. Kept in its own small store
 * (rather than local state inside MainLayout) so a chat page - a routed child, not a descendant
 * MainLayout can prop/emit to directly - can force an immediate refresh right after opening a
 * conversation (which the backend marks read server-side), instead of the badge sitting stale
 * until the next background poll.
 */
export const useChatBadgeStore = defineStore('chatBadge', () => {
  const unreadCount = ref(0)
  // the count has been read once since sign-in (the first reading never chimes)
  let known = false
  // a chat page is open: it plays the sounds itself, knowing which chat is in front
  const pageHandlesSound = ref(false)

  async function refresh() {
    const authStore = useAuthStore()
    const role = authStore.userRole
    if (role !== 'student' && role !== 'teacher' && role !== 'hod' && role !== 'super_admin') {
      return
    }
    try {
      // a super admin: their own messages (Admin\ChatInboxController)
      const url = role === 'super_admin' ? '/api/admin/chat/inbox/unread-count' : `/api/${role}/chat/unread-count`
      const res = await axios.get(url, { params: { _: Date.now() } })
      const count = Number(res.data.data.count) || 0
      // more unread than last time: a new message has come in - chime (WhatsApp-like)
      if (known && count > unreadCount.value && !pageHandlesSound.value && chatSoundOn()) playChatSound('notify')
      known = true
      unreadCount.value = count
    } catch (err) {
      // Best-effort - the badge just stays at its last known value.
    }
  }

  return { unreadCount, refresh, pageHandlesSound }
})
