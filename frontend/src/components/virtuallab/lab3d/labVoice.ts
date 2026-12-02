import { ref } from 'vue'

/**
 * Spoken guidance and simple sound effects for the Virtual Lab: the browser's own speech (no
 * recordings to download) reads each step and the lab's messages aloud, and WebAudio makes the
 * sound of liquid running and of a drop falling. One switch (remembered on this device) turns both
 * on or off.
 */
const STORE_KEY = 'tusome.labVoice'
const canSpeak = typeof window !== 'undefined' && 'speechSynthesis' in window

export const voiceOn = ref<boolean>(typeof localStorage === 'undefined' ? true : localStorage.getItem(STORE_KEY) !== 'off')

export function setVoiceOn(on: boolean) {
  voiceOn.value = on
  try { localStorage.setItem(STORE_KEY, on ? 'on' : 'off') } catch { /* private mode */ }
  if (!on) { stopSpeaking(); pourSound(false) }
}

/** Words for what is written in symbols, so they are read the way a teacher would say them. */
function forSpeech(text: string): string {
  return text
    .replace(/cm³/g, ' centimetres cubed')
    .replace(/\bKMnO4\b/g, 'potassium permanganate')
    .replace(/\b(\d+(?:\.\d+)?)\s*ml\b/gi, '$1 millilitres')
    .replace(/["“”]/g, '')
    .replace(/->|→/g, ' then ')
    .replace(/\s+/g, ' ')
    .trim()
}

let voice: SpeechSynthesisVoice | null = null
function pickVoice() {
  if (!canSpeak) return
  const voices = window.speechSynthesis.getVoices()
  // A clear English voice; prefer British/African English where the device has one
  voice = voices.find(v => /en[-_](GB|UG|KE|NG|ZA)/i.test(v.lang))
    ?? voices.find(v => /^en/i.test(v.lang))
    ?? null
}
if (canSpeak) {
  pickVoice()
  window.speechSynthesis.addEventListener?.('voiceschanged', pickVoice)
}

/**
 * Says the text. A step instruction replaces whatever is being said (interrupt); a short lab
 * message is queued after it so the step is never cut off.
 */
export function speak(text: string, opts: { interrupt?: boolean } = {}) {
  if (!canSpeak || !voiceOn.value || !text.trim()) return
  const synth = window.speechSynthesis
  if (opts.interrupt) synth.cancel()
  const u = new SpeechSynthesisUtterance(forSpeech(text))
  if (voice) u.voice = voice
  u.lang = voice?.lang ?? 'en-GB'
  u.rate = 0.95
  synth.speak(u)
}

export function stopSpeaking() {
  if (canSpeak) window.speechSynthesis.cancel()
}

// --- Sound effects -------------------------------------------------------------------------------
let ctx: AudioContext | null = null
function audio(): AudioContext | null {
  if (typeof window === 'undefined') return null
  const AC = window.AudioContext || (window as any).webkitAudioContext
  if (!AC) return null
  ctx ??= new AC()
  if (ctx.state === 'suspended') void ctx.resume()
  return ctx
}

/** A single drop falling into liquid: a short "plink" that drops in pitch. */
export function dropSound() {
  if (!voiceOn.value) return
  const ac = audio()
  if (!ac) return
  const t = ac.currentTime
  const osc = ac.createOscillator()
  const gain = ac.createGain()
  osc.type = 'sine'
  osc.frequency.setValueAtTime(1400, t)
  osc.frequency.exponentialRampToValueAtTime(520, t + 0.09)
  gain.gain.setValueAtTime(0.0001, t)
  gain.gain.exponentialRampToValueAtTime(0.18, t + 0.008)
  gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.16)
  osc.connect(gain).connect(ac.destination)
  osc.start(t)
  osc.stop(t + 0.18)
}

let pourNodes: { src: AudioBufferSourceNode; gain: GainNode; lfo: OscillatorNode } | null = null
/** Liquid running (pouring or a burette tap open): soft filtered noise with a slight gurgle. */
export function pourSound(on: boolean) {
  if (on && !voiceOn.value) on = false
  if (on === !!pourNodes) return
  const ac = audio()
  if (!ac) return
  if (!on && pourNodes) {
    const n = pourNodes
    pourNodes = null
    n.gain.gain.setTargetAtTime(0, ac.currentTime, 0.08)
    setTimeout(() => { try { n.src.stop(); n.lfo.stop() } catch { /* already stopped */ } }, 400)
    return
  }
  const len = ac.sampleRate * 2
  const buf = ac.createBuffer(1, len, ac.sampleRate)
  const data = buf.getChannelData(0)
  for (let i = 0; i < len; i++) data[i] = Math.random() * 2 - 1
  const src = ac.createBufferSource()
  src.buffer = buf
  src.loop = true
  const band = ac.createBiquadFilter()
  band.type = 'bandpass'
  band.frequency.value = 900
  band.Q.value = 0.9
  const lfo = ac.createOscillator()
  const lfoGain = ac.createGain()
  lfo.frequency.value = 7
  lfoGain.gain.value = 350
  lfo.connect(lfoGain).connect(band.frequency)
  const gain = ac.createGain()
  gain.gain.value = 0
  gain.gain.setTargetAtTime(0.07, ac.currentTime, 0.08)
  src.connect(band).connect(gain).connect(ac.destination)
  src.start()
  lfo.start()
  pourNodes = { src, gain, lfo }
}
