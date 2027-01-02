import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import axios from 'axios'
import { useAuthStore } from './auth'

export type TextSize = 'normal' | 'large' | 'largest'
export interface Reading { text_size: TextSize; contrast: boolean; spacing: boolean }
const NORMAL: Reading = { text_size: 'normal', contrast: false, spacing: false }

const ATTRS = ['data-text', 'data-contrast', 'data-spacing'] as const
const put = (r: Reading) => {
  const el = document.documentElement
  const values = [r.text_size === 'normal' ? '' : r.text_size, r.contrast ? 'high' : '', r.spacing ? 'wide' : '']
  ATTRS.forEach((a, i) => (values[i] ? el.setAttribute(a, values[i]) : el.removeAttribute(a)))
}

/** Report cards, eNote books and the like are made into PDFs at the normal size, whoever makes them */
export async function atNormalSize<T>(make: () => Promise<T>): Promise<T> {
  const el = document.documentElement
  const kept = ATTRS.map(a => el.getAttribute(a))
  ATTRS.forEach(a => el.removeAttribute(a))
  try { return await make() } finally { ATTRS.forEach((a, i) => { if (kept[i]) el.setAttribute(a, kept[i]!) }) }
}

/**
 * Easy reading (assets/reading.css does the work): saved to the account, so it follows the person to
 * another device, and kept on this device too, so it is there at once and without internet. Two
 * people who share a computer each keep their own.
 */
export const useReadingStore = defineStore('reading', () => {
  const auth = useAuthStore()
  const settings = ref<Reading>({ ...NORMAL })
  const open = ref(false) // the Easy reading window (MainLayout)
  let who = ''
  let changed = 0

  const keep = () => { try { localStorage.setItem(`reading:${who}`, JSON.stringify(settings.value)) } catch { /* private window */ } }
  const use = (r: Partial<Reading> | null) => {
    settings.value = {
      text_size: r?.text_size === 'large' || r?.text_size === 'largest' ? r.text_size : 'normal',
      contrast: r?.contrast === true, spacing: r?.spacing === true
    }
    put(settings.value)
  }

  watch(() => (auth.user ? `${location.hostname}:${auth.user.role}:${auth.user.id}:${auth.user.username || ''}` : ''), async now => {
    who = now
    let here: Reading | null = null
    if (who) try { here = JSON.parse(localStorage.getItem(`reading:${who}`) || 'null') } catch { /* unreadable: as normal */ }
    use(here)
    if (!who) return
    const at = changed
    try {
      const r = (await axios.get('/api/reading-settings')).data.data
      // not when they have signed out, or changed something, meanwhile
      if (who === now && at === changed) { use(r); keep() }
    } catch { /* offline: this device's copy is used */ }
  }, { immediate: true })

  /** @returns false when it could not be saved to the account (it still works on this device) */
  async function set(change: Partial<Reading>): Promise<boolean> {
    changed++
    use({ ...settings.value, ...change })
    if (!who) return true
    keep()
    try { await axios.put('/api/reading-settings', settings.value); return true } catch { return false }
  }
  const reset = () => set(NORMAL)

  return { settings, open, set, reset }
})
