import { beforeEach, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick, reactive } from 'vue'
import { useAuthStore } from '@/stores/auth'

const calls = vi.hoisted(() => ({ value: null as any }))
vi.mock('@/composables/useCalls', () => {
  calls.value = reactive({ phase: 'idle', call: null, name: 'Jane Doe', note: '', seconds: 0, muted: false, tapToHear: false })
  const no = () => {}
  return { calls: calls.value, answerCall: no, clockText: () => '0:01', hangUp: no, hearNow: no, setQuiet: no, speakers: async () => [], startListening: no, stopListening: no, toggleMute: no, toIdle: no, useSpeaker: no }
})
import CallOverlay from './CallOverlay.vue'

const open = () => mount(CallOverlay, { global: { stubs: { teleport: true } } })
const ring = async (recorded: boolean) => { Object.assign(calls.value, { phase: 'idle', call: null }); await nextTick(); Object.assign(calls.value, { phase: 'incoming', call: { role: 'teacher', recorded } }); await nextTick() }

beforeEach(() => { setActivePinia(createPinia()); localStorage.clear(); useAuthStore().user = { id: 1, role: 'student' } as never })

it('always says a recorded call is recorded, and explains it in full until one has connected', async () => {
  const w = open()
  await ring(true)
  expect(w.text()).toContain('recorded for safety')
  expect(w.text()).toContain('deleted after 30 days')
  await ring(true) // the first one was missed
  expect(w.text()).toContain('deleted after 30 days')
  calls.value.phase = 'connected'
  await nextTick()
  await ring(true)
  expect(w.text()).toContain('recorded for safety')
  expect(w.text()).not.toContain('deleted after 30 days')
})
it('says so when a call is not recorded', async () => {
  const w = open()
  await ring(false)
  expect(w.text()).toContain('not recorded')
  expect(w.text()).not.toContain('recorded for safety')
})
