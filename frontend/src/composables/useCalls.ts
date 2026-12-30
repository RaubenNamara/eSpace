import { reactive, readonly } from 'vue'
import axios from 'axios'
import { callTone } from '@/utils/callTone'
import { recordCall, type CallRecorder } from '@/utils/callRecorder'

/**
 * Voice calls in Chats: staff with each other, teachers with their students, the super admin with
 * anyone, and students with classmates where the school allows it. The server (backend Services\CallService)
 * decides who may ring whom and passes the two browsers' connection messages; the sound itself goes
 * from browser to browser (WebRTC). Where the school records calls, both people are told, and one of
 * the two browsers sends the recording (utils/callRecorder.ts).
 *
 * One call at a time per tab, whatever page is open: components/chat/CallOverlay.vue, shown from
 * App.vue, draws this state everywhere in Tusome.
 */
export type CallPhase = 'idle' | 'incoming' | 'calling' | 'connecting' | 'connected' | 'reconnecting' | 'ended'
export interface CallInfo {
  id: number
  conversation_id: number
  outgoing: boolean
  status: 'ringing' | 'active' | 'ended'
  outcome: 'answered' | 'missed' | 'declined' | 'cancelled' | 'failed' | null
  seconds: number
  name: string
  /** who the other person is ('admin' is the super admin) */
  role: 'student' | 'teacher' | 'hod' | 'admin'
  /** the school records this call; both people are told */
  recorded: boolean
  /** and this browser is the one that sends the recording */
  record: boolean
}
export interface CallOptions { show: boolean; can_call: boolean; can_request: boolean; reason: string | null }
interface Signal { id: number; kind: 'offer' | 'answer' | 'ice'; payload: string }

const API = '/api/chat/calls'
/** a finished call's chat reloads its messages, to show the line the call left */
export const CALL_ENDED_EVENT = 'tusome-call-ended'

const state = reactive({
  enabled: false,
  /** a teacher's own switch; null for a student */
  studentsCanCall: null as boolean | null,
  phase: 'idle' as CallPhase,
  call: null as CallInfo | null,
  name: '',
  muted: false,
  seconds: 0,
  /** what the last moments of a call say: why it ended, or a problem to know about */
  note: '',
  /** the browser wants a tap before it plays the other person's voice */
  tapToHear: false,
})

const newDevice = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('')
const device = newDevice()

let ringKey = ''
let running = false
let quiet = false
let ringTimer: number | undefined
let stateTimer: number | undefined

let pc: RTCPeerConnection | null = null
let mic: MediaStream | null = null
let recorder: CallRecorder | null = null
let lastSignal = 0
let pollTimer: number | undefined
let clock: number | undefined
let lostTimer: number | undefined
let doneTimer: number | undefined
let waitingIce: RTCIceCandidateInit[] = []
let wake: { release: () => Promise<void> } | null = null
/** goes up whenever a call starts or ends here, so an answer that comes late is dropped */
let turn = 0

let speaker: HTMLAudioElement | null = null
const audioOut = () => {
  if (!speaker) {
    speaker = new Audio()
    speaker.autoplay = true
    speaker.setAttribute('playsinline', '')
  }
  return speaker
}

const message = (e: unknown, otherwise: string) =>
  (e as { response?: { data?: { message?: string } } })?.response?.data?.message || otherwise

// ------------------------------------------------------------------ is anyone ringing?

async function refreshState() {
  if (!running) return
  try {
    const d = (await axios.get(`${API}/state`)).data.data
    if (!running) return
    state.enabled = !!d.enabled
    state.studentsCanCall = d.students_can_call ?? null
    ringKey = d.ring_key || ''
    const ringing = d.incoming as CallInfo | null
    if (state.phase === 'idle' && ringing && !quiet) {
      state.call = ringing
      state.name = ringing.name
      state.note = ''
      state.phase = 'incoming'
      callTone.ring()
      navigator.vibrate?.([600, 400, 600, 400, 600])
    } else if (state.phase === 'incoming' && ringing?.id !== state.call?.id) {
      // given up, or answered on another device
      callTone.stop()
      state.phase = 'idle'
      state.call = null
      window.dispatchEvent(new Event(CALL_ENDED_EVENT))
    }
  } catch {
    // tried again with the next check
  }
  schedule()
}

/** While true nobody's call takes the screen (it is left as a missed call in the chat) */
export function setQuiet(on: boolean) {
  quiet = on
}

function schedule() {
  window.clearTimeout(ringTimer)
  if (!running || !state.enabled || !ringKey) return
  const wait = state.phase === 'incoming' ? 2000 : document.visibilityState === 'visible' ? 5000 : 15000
  ringTimer = window.setTimeout(async () => {
    if (state.phase === 'incoming') return refreshState()
    if (state.phase === 'idle') {
      try {
        const r = await fetch(`/api/ring?k=${ringKey}`, { cache: 'no-store', credentials: 'omit' })
        if (r.ok && (await r.json()).ringing) return refreshState()
      } catch { /* no network just now */ }
    }
    schedule()
  }, wait)
}

const onVisible = () => { if (document.visibilityState === 'visible') { schedule(); if (state.phase !== 'idle') void poll() } }
// the notification that says someone is calling also wakes an open Tusome at once (public/push-sw.js)
const onPush = (e: MessageEvent) => { if (e.data?.type === 'tusome-call') void refreshState() }

export function startListening() {
  if (running) return
  running = true
  void refreshState()
  stateTimer = window.setInterval(() => { if (state.phase === 'idle') void refreshState() }, 10 * 60 * 1000)
  document.addEventListener('visibilitychange', onVisible)
  window.addEventListener('pagehide', onLeave)
  navigator.serviceWorker?.addEventListener('message', onPush)
}
export function stopListening() {
  if (!running) return
  if (state.phase !== 'idle' && state.phase !== 'ended') onLeave()
  running = false
  window.clearTimeout(ringTimer)
  window.clearInterval(stateTimer)
  document.removeEventListener('visibilitychange', onVisible)
  window.removeEventListener('pagehide', onLeave)
  navigator.serviceWorker?.removeEventListener('message', onPush)
  release()
  Object.assign(state, { enabled: false, phase: 'idle', call: null, studentsCanCall: null })
  ringKey = ''
}

// ------------------------------------------------------------------ the call

async function openMic(): Promise<MediaStream> {
  if (!navigator.mediaDevices?.getUserMedia || typeof RTCPeerConnection === 'undefined') {
    throw new Error('This browser cannot make calls. Use an up-to-date Chrome, Edge, Firefox or Safari.')
  }
  try {
    return await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } })
  } catch (e) {
    const name = (e as DOMException)?.name
    throw new Error(name === 'NotAllowedError' ? 'Tusome needs your microphone for a call. Allow it in your browser\'s site settings, then try again.'
      : name === 'NotFoundError' ? 'No microphone was found on this device.'
      : 'The microphone could not be opened. Another app may be using it.')
  }
}

const send = (id: number, kind: Signal['kind'], data: object): Promise<unknown> => {
  const post = () => axios.post(`${API}/${id}/signal`, { device, kind, payload: JSON.stringify(data) })
  // a message lost to a moment without network would leave the call hanging
  return post().catch(e => (e?.response ? undefined : new Promise(r => setTimeout(r, 1500)).then(post).catch(() => undefined)))
}

function connect(id: number, iceServers: RTCIceServer[]) {
  const conn = new RTCPeerConnection({ iceServers, bundlePolicy: 'max-bundle' })
  pc = conn
  waitingIce = []
  lastSignal = 0
  const track = mic!.getAudioTracks()[0]
  track.enabled = !state.muted
  const sender = conn.addTrack(track, mic!)
  // clear speech at about 0.4 MB a minute each way
  try {
    const p = sender.getParameters()
    if (p.encodings?.length) { p.encodings[0].maxBitrate = 24000; void sender.setParameters(p).catch(() => {}) }
  } catch { /* the browser's own rate */ }

  conn.onicecandidate = e => { if (e.candidate?.candidate) void send(id, 'ice', e.candidate.toJSON()) }
  conn.ontrack = e => {
    const out = audioOut()
    out.srcObject = e.streams[0] ?? new MediaStream([e.track])
    out.play().then(() => { state.tapToHear = false }, () => { state.tapToHear = true })
  }
  conn.onconnectionstatechange = () => {
    if (pc !== conn) return
    if (conn.connectionState === 'connected') {
      window.clearTimeout(lostTimer)
      lostTimer = undefined
      callTone.stop()
      state.phase = 'connected'
      state.note = ''
      if (!clock) {
        startRecording(id)
        const from = Date.now()
        clock = window.setInterval(() => { state.seconds = Math.floor((Date.now() - from) / 1000) }, 500)
        void keepAwake()
      }
    } else if (['disconnected', 'failed'].includes(conn.connectionState)) {
      if (clock) state.phase = 'reconnecting'
      // the side that rang looks for a new way through (a phone that moved from Wi-Fi to data)
      if (conn.connectionState === 'failed' && state.call?.outgoing) void offer(id, true)
      giveUpIn(clock ? 25000 : 20000)
    }
  }
}

function startRecording(id: number) {
  const theirs = speaker?.srcObject
  if (recorder || !state.call?.record || !mic || !(theirs instanceof MediaStream)) return
  try {
    recorder = recordCall(`${API}/${id}/recording`, device, [mic, theirs])
  } catch { /* the call goes on; the log shows it has no recording */ }
}

function giveUpIn(ms: number) {
  if (lostTimer) return
  lostTimer = window.setTimeout(() => {
    lostTimer = undefined
    if (state.phase !== 'connected') void hangUp(!clock)
  }, ms)
}

async function offer(id: number, again = false) {
  if (!pc) return
  try {
    const o = await pc.createOffer(again ? { iceRestart: true } : undefined)
    await pc.setLocalDescription(o)
    await send(id, 'offer', { type: 'offer', sdp: o.sdp })
  } catch { /* the call gives up by itself */ }
}

async function take(id: number, s: Signal) {
  if (!pc) return
  const data = JSON.parse(s.payload)
  if (s.kind === 'ice') {
    if (pc.remoteDescription) await pc.addIceCandidate(data).catch(() => {})
    else waitingIce.push(data)
    return
  }
  await pc.setRemoteDescription(data)
  for (const c of waitingIce.splice(0)) await pc.addIceCandidate(c).catch(() => {})
  if (s.kind === 'offer') {
    const a = await pc.createAnswer()
    await pc.setLocalDescription(a)
    await send(id, 'answer', { type: 'answer', sdp: a.sdp })
  }
}

let polling = false
async function poll() {
  const call = state.call
  if (!call || polling || !['calling', 'connecting', 'connected', 'reconnecting'].includes(state.phase)) return
  polling = true
  const mine = turn
  window.clearTimeout(pollTimer)
  try {
    const d = (await axios.get(`${API}/${call.id}`, { params: { device, after: lastSignal }, timeout: 15000 })).data.data as { call: CallInfo; signals: Signal[] }
    if (mine !== turn) return
    if (d.call.status === 'ended') {
      finish(d.call)
      return
    }
    if (d.call.status === 'active' && state.phase === 'calling') {
      callTone.stop()
      state.phase = 'connecting'
      giveUpIn(30000)
    }
    for (const s of d.signals) {
      lastSignal = Math.max(lastSignal, s.id)
      try { await take(call.id, s) } catch { /* the rest may still do */ }
      if (mine !== turn) return
    }
  } catch (e) {
    if (mine === turn && (e as { response?: { status?: number } })?.response?.status === 404) { finish({ ...call, status: 'ended', outcome: 'failed' }); return }
  } finally {
    polling = false
    if (mine === turn && state.phase !== 'ended' && state.phase !== 'idle') pollTimer = window.setTimeout(poll, state.phase === 'connected' ? 3000 : 1000)
  }
}

export async function startCall(conversationId: number, name: string): Promise<string | null> {
  if (state.phase === 'ended') toIdle()
  if (state.phase !== 'idle') return 'You are already in a call.'
  const mine = ++turn
  Object.assign(state, { phase: 'calling', name, call: null, note: 'Opening your microphone...', muted: false, seconds: 0 })
  try {
    const stream = await openMic()
    // closed while the browser was asking about the microphone
    if (mine !== turn) { stream.getTracks().forEach(t => t.stop()); return null }
    mic = stream
    const d = (await axios.post(API, { conversation_id: conversationId, device })).data.data
    if (mine !== turn) { void axios.post(`${API}/${d.call.id}/end`, { device }).catch(() => {}); return null }
    state.call = d.call
    state.note = ''
    callTone.ringback()
    connect(d.call.id, d.ice_servers)
    void offer(d.call.id)
    pollTimer = window.setTimeout(poll, 1000)
    return null
  } catch (e) {
    if (mine !== turn) return null
    release()
    state.phase = 'idle'
    schedule()
    return message(e, e instanceof Error && !('isAxiosError' in e) ? e.message : 'The call could not start. Check your internet and try again.')
  }
}

export async function answerCall(): Promise<string | null> {
  const call = state.call
  if (state.phase !== 'incoming' || !call) return null
  const mine = ++turn
  callTone.stop()
  navigator.vibrate?.(0)
  Object.assign(state, { phase: 'connecting', muted: false, seconds: 0, note: '' })
  try {
    const stream = await openMic()
    if (mine !== turn) { stream.getTracks().forEach(t => t.stop()); return null }
    mic = stream
    const d = (await axios.post(`${API}/${call.id}/answer`, { device })).data.data
    if (mine !== turn) { void axios.post(`${API}/${call.id}/end`, { device }).catch(() => {}); return null }
    connect(call.id, d.ice_servers)
    giveUpIn(30000)
    void poll()
    return null
  } catch (e) {
    if (mine !== turn) return null
    release()
    Object.assign(state, { phase: 'idle', call: null })
    // still ringing (no microphone): it is shown again, so they can allow it or decline
    void refreshState()
    return message(e, e instanceof Error && !('isAxiosError' in e) ? e.message : 'The call could not be answered. Check your internet and try again.')
  }
}

/** Decline, cancel or end - whatever the red button means just now */
export async function hangUp(failed = false) {
  const call = state.call
  if (state.phase === 'idle' || state.phase === 'ended') return
  if (!call) { turn++; release(); state.phase = 'idle'; schedule(); return }
  const declined = state.phase === 'incoming'
  const seconds = state.seconds
  finish({ ...call, status: 'ended', seconds, outcome: failed ? 'failed' : clock ? 'answered' : declined ? 'declined' : 'cancelled' }, true)
  for (let i = 0; i < 3; i++) {
    try {
      await axios.post(`${API}/${call.id}/end`, { device, failed })
      break
    } catch (e) {
      if ((e as { response?: unknown })?.response) break
      await new Promise(r => setTimeout(r, 1500))
    }
  }
  window.dispatchEvent(new Event(CALL_ENDED_EVENT))
}

/** the tab is closing: tell the other side now rather than leave them waiting */
function onLeave() {
  const call = state.call
  if (!call || !['calling', 'connecting', 'connected', 'reconnecting'].includes(state.phase)) return
  void fetch(`${API}/${call.id}/end`, {
    method: 'POST', keepalive: true, credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': localStorage.getItem('csrf_token') || '' },
    body: JSON.stringify({ device }),
  }).catch(() => {})
}

function finish(call: CallInfo, byMe = false) {
  const wasAnswered = !!clock
  release()
  turn++
  state.call = call
  state.phase = 'ended'
  state.note = call.outcome === 'failed' ? 'The call could not connect. Check your internet and try again.'
    : wasAnswered || call.outcome === 'answered' ? 'Call ended'
    : call.outcome === 'declined' ? (byMe ? 'Call declined' : `${state.name} can't take the call now`)
    : call.outcome === 'missed' && call.outgoing ? 'No answer' : 'Call ended'
  if (!byMe) { callTone.ended(); window.dispatchEvent(new Event(CALL_ENDED_EVENT)) }
  doneTimer = window.setTimeout(toIdle, call.outcome === 'failed' ? 6000 : 2500)
}

export function toIdle() {
  window.clearTimeout(doneTimer)
  if (state.phase !== 'ended') return
  Object.assign(state, { phase: 'idle', call: null, note: '', seconds: 0 })
  schedule()
}

function release() {
  window.clearTimeout(pollTimer)
  window.clearInterval(clock)
  window.clearTimeout(lostTimer)
  clock = lostTimer = undefined
  callTone.stop()
  navigator.vibrate?.(0)
  recorder?.stop()
  recorder = null
  const old = pc
  pc = null
  old?.close()
  mic?.getTracks().forEach(t => t.stop())
  mic = null
  if (speaker) speaker.srcObject = null
  state.tapToHear = false
  void wake?.release().catch(() => {})
  wake = null
}

async function keepAwake() {
  try {
    const lock = await (navigator as unknown as { wakeLock?: { request: (k: 'screen') => Promise<{ release: () => Promise<void> }> } }).wakeLock?.request('screen')
    if (!lock) return
    if (clock) wake = lock
    else void lock.release()
  } catch { /* the screen may sleep; the call goes on while the browser lets it */ }
}

export function toggleMute() {
  state.muted = !state.muted
  mic?.getAudioTracks().forEach(t => { t.enabled = !state.muted })
}
export function hearNow() {
  void audioOut().play().then(() => { state.tapToHear = false }, () => {})
}

/** Where the voice comes out, on computers with more than one choice (phones choose by themselves) */
export async function speakers(): Promise<{ id: string; label: string }[]> {
  if (!('setSinkId' in HTMLMediaElement.prototype) || !navigator.mediaDevices?.enumerateDevices) return []
  const list = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'audiooutput' && d.label && d.deviceId !== 'communications')
  return list.length > 1 ? list.map(d => ({ id: d.deviceId, label: d.label })) : []
}
export async function useSpeaker(id: string) {
  await (audioOut() as unknown as { setSinkId: (id: string) => Promise<void> }).setSinkId(id).catch(() => {})
}

export async function setStudentsCanCall(on: boolean) {
  const d = (await axios.put(`${API}/preference`, { students_can_call: on })).data.data
  state.studentsCanCall = !!d.students_can_call
}
export async function callOptions(conversationId: number): Promise<CallOptions> {
  return (await axios.get(`${API}/options/${conversationId}`)).data.data
}
export async function requestCall(conversationId: number) {
  await axios.post(`${API}/request`, { conversation_id: conversationId })
}

export const calls = readonly(state)
export const clockText = (s: number) => {
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  const two = (n: number) => String(n).padStart(2, '0')
  return h ? `${h}:${two(m)}:${two(s % 60)}` : `${m}:${two(s % 60)}`
}
