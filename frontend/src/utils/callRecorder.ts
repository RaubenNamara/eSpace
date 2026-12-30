import axios from 'axios'

/**
 * Records a voice call on one of its two devices (the server says which: `call.record`) and sends
 * it to Tusome a few seconds at a time, so a call that drops loses only its last moments. Both
 * voices are mixed into one sound; a muted microphone is recorded as silence.
 */
export interface CallRecorder { stop: () => void }

const SLICE = 5000
const TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4']

export function recordCall(url: string, device: string, voices: MediaStream[]): CallRecorder | null {
  if (typeof MediaRecorder === 'undefined') return null
  const mimeType = TYPES.find(t => MediaRecorder.isTypeSupported(t))
  if (!mimeType) return null
  const type = mimeType.includes('mp4') ? 'mp4' : 'webm'

  const ctx = new AudioContext()
  void ctx.resume()
  const mix = ctx.createMediaStreamDestination()
  for (const v of voices) ctx.createMediaStreamSource(v).connect(mix)

  let part = 0
  let given = false
  let queue: Promise<void> = Promise.resolve()
  // parts go one after the other, in order; each is tried for about a minute
  const send = async (sound: Blob) => {
    const n = part++
    for (let i = 0; i < 6 && !given; i++) {
      try {
        await axios.post(url, sound, { params: { device, part: n, type }, headers: { 'Content-Type': 'application/octet-stream' }, timeout: 20000 })
        return
      } catch (e) {
        const status = (e as { response?: { status?: number } })?.response?.status
        if (status && status < 500) break
        await new Promise(r => setTimeout(r, 1500 * (i + 1)))
      }
    }
    given = true // a missing part would spoil the rest
  }
  const rec = new MediaRecorder(mix.stream, { mimeType, audioBitsPerSecond: 24000 })
  rec.ondataavailable = e => { if (e.data.size && !given) queue = queue.then(() => send(e.data)) }
  rec.onstop = () => { void ctx.close().catch(() => {}) }
  rec.start(SLICE)
  return { stop: () => { if (rec.state !== 'inactive') rec.stop() } }
}
