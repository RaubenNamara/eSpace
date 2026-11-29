/**
 * The chat's new-message sound: public/sounds/message.mp3 (a free-to-use notification sound from
 * Pixabay, "notification message 22"). Played through Web Audio so its volume can be set:
 *  - 'notify': a new message in another chat, or anywhere else in Tusome - full volume;
 *  - 'inchat': a new message in the chat that is open - the same sound, softer.
 * Each person can switch it off in Chat look (useChatLook: chatSoundOn).
 * Browsers only let a page make sound after the person has clicked or typed on it, so the audio is
 * unlocked (and the file fetched) on the first such gesture; before that the sound is simply
 * skipped. Silent if the browser has no Web Audio or the file can't be loaded.
 */
export type ChatSound = 'notify' | 'inchat'

const SOUND_URL = `${import.meta.env.BASE_URL}sounds/message.mp3`
const VOLUME: Record<ChatSound, number> = { notify: 0.9, inchat: 0.45 }

let ctx: AudioContext | null = null
let buffer: AudioBuffer | null = null
let loading: Promise<void> | null = null
let lastPlayed = 0

function audio(): AudioContext | null {
  try {
    if (!ctx) {
      const AC = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext
      if (!AC) return null
      ctx = new AC()
    }
    if (ctx.state === 'suspended') void ctx.resume()
    return ctx
  } catch {
    return null
  }
}

/** fetch and decode the sound once */
function load(ac: AudioContext): Promise<void> {
  if (!loading) {
    loading = fetch(SOUND_URL)
      .then(r => (r.ok ? r.arrayBuffer() : Promise.reject(new Error(`${r.status}`))))
      .then(data => ac.decodeAudioData(data))
      .then(decoded => { buffer = decoded })
      .catch(() => { loading = null }) // try again next time
  }
  return loading
}

// the first click / key / touch on the page lets the sound play from then on
if (typeof window !== 'undefined') {
  const unlock = () => {
    const ac = audio()
    if (ac) void load(ac)
    window.removeEventListener('pointerdown', unlock)
    window.removeEventListener('keydown', unlock)
  }
  window.addEventListener('pointerdown', unlock)
  window.addEventListener('keydown', unlock)
}

/**
 * Play the message sound. Sounds closer together than 1.5 s are folded into one, so a burst of
 * messages (or two checks noticing the same message) sounds once. `force` (the Play button in
 * Chat look) always plays, waiting for the file if it is still loading.
 */
export function playChatSound(kind: ChatSound = 'notify', force = false) {
  const now = Date.now()
  if (!force && now - lastPlayed < 1500) return
  const ac = audio()
  if (!ac) return
  const start = () => {
    if (!buffer || ac.state !== 'running') return
    lastPlayed = Date.now()
    const src = ac.createBufferSource()
    src.buffer = buffer
    const gain = ac.createGain()
    gain.gain.value = VOLUME[kind]
    src.connect(gain).connect(ac.destination)
    src.start()
  }
  if (buffer) start()
  else if (force) void load(ac).then(start)
  else void load(ac) // ready for the next message
}
