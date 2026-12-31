import { reactive } from 'vue'
import axios from 'axios'
import { useToastStore } from '@/stores/toast'

// The pages of one topic a student marked "I'm lost", fetched once and shared by every page's button
interface Store { has: (pageId: number) => boolean; set: (pageId: number, lost: boolean) => Promise<void> }
const stores = new Map<number, Store>()

export function useLostPages(topicId: number): Store {
  const existing = stores.get(topicId)
  if (existing) return existing
  const pages = reactive(new Set<number>())
  axios.get(`/api/student/enotes/topics/${topicId}/lost`)
    .then(res => { for (const id of res.data.data.pages || []) pages.add(id) })
    .catch(() => { stores.delete(topicId) /* asked again when the topic is next opened */ })
  const put = (id: number, lost: boolean) => { if (lost) pages.add(id); else pages.delete(id) }
  const store: Store = {
    has: id => pages.has(id),
    set: async (id, lost) => {
      put(id, lost)
      try {
        await axios.put(`/api/student/enotes/pages/${id}/lost`, { lost })
        if (lost) useToastStore().success('Your teacher will see that someone is lost here, not your name.')
      } catch (err: any) {
        put(id, !lost)
        useToastStore().error(err.response?.data?.message || 'Could not send that. Check your internet.')
      }
    }
  }
  stores.set(topicId, store)
  return store
}
