import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import axios from 'axios'
import { useAuthStore } from '@/stores/auth'
import { atNormalSize, useReadingStore } from '@/stores/reading'

vi.mock('axios', async load => {
  const real = (await load<typeof import('axios')>()).default
  return { default: Object.assign(Object.create(real), { get: vi.fn(), put: vi.fn() }) }
})
const el = document.documentElement
const settle = async () => { await nextTick(); await new Promise(r => setTimeout(r)) }
const signIn = (id: number) => { useAuthStore().user = { id, role: 'student', username: `s${id}` } as never }

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  vi.mocked(axios.get).mockReset().mockRejectedValue(new Error('offline'))
  vi.mocked(axios.put).mockReset().mockResolvedValue({})
})

describe('easy reading', () => {
  it('uses what the account has', async () => {
    vi.mocked(axios.get).mockResolvedValue({ data: { data: { text_size: 'large', contrast: true, spacing: false } } })
    const r = useReadingStore()
    signIn(1)
    await settle()
    expect(r.settings).toEqual({ text_size: 'large', contrast: true, spacing: false })
    expect([el.dataset.text, el.dataset.contrast, el.dataset.spacing]).toEqual(['large', 'high', undefined])
  })
  it('keeps each person\'s own on a shared computer, and nothing after signing out', async () => {
    const r = useReadingStore()
    signIn(1)
    await settle()
    expect(await r.set({ text_size: 'largest' })).toBe(true)
    signIn(2)
    await settle()
    expect(el.dataset.text).toBeUndefined()
    signIn(1)
    await settle()
    expect(el.dataset.text).toBe('largest')
    useAuthStore().user = null
    await settle()
    expect(el.dataset.text).toBeUndefined()
  })
  it('still works here when it cannot be saved, and says so', async () => {
    vi.mocked(axios.put).mockRejectedValue(new Error('offline'))
    const r = useReadingStore()
    signIn(1)
    await settle()
    expect(await r.set({ spacing: true })).toBe(false)
    expect(el.dataset.spacing).toBe('wide')
  })
  it('makes PDFs at the normal size, then puts the choice back, even after an error', async () => {
    const r = useReadingStore()
    signIn(1)
    await settle()
    await r.set({ text_size: 'largest', contrast: true })
    await atNormalSize(async () => { expect(el.dataset.text).toBeUndefined() })
    await expect(atNormalSize(async () => { throw new Error('x') })).rejects.toThrow()
    expect([el.dataset.text, el.dataset.contrast]).toEqual(['largest', 'high'])
  })
})
