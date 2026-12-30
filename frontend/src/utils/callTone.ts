/**
 * The sounds of a call, made by the browser itself (no sound files): ringing for the person being
 * called, the softer "it is ringing there" tone for the caller, and a short tone when a call ends.
 * Browsers allow sound only after a tap or a key press on the page; before that a call rings
 * silently on the screen (and its notification makes the phone's own sound).
 */
let ctx: AudioContext | null = null
let timer: number | undefined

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
if (typeof window !== 'undefined') {
  const unlock = () => {
    audio()
    window.removeEventListener('pointerdown', unlock)
    window.removeEventListener('keydown', unlock)
  }
  window.addEventListener('pointerdown', unlock)
  window.addEventListener('keydown', unlock)
}

function tone(freqs: number[], at: number, length: number, volume: number) {
  const ac = audio()
  if (!ac || ac.state !== 'running') return
  const t = ac.currentTime + at
  const gain = ac.createGain()
  gain.gain.setValueAtTime(0, t)
  gain.gain.linearRampToValueAtTime(volume, t + 0.03)
  gain.gain.setValueAtTime(volume, t + length - 0.05)
  gain.gain.linearRampToValueAtTime(0, t + length)
  gain.connect(ac.destination)
  for (const f of freqs) {
    const o = ac.createOscillator()
    o.frequency.value = f
    o.connect(gain)
    o.start(t)
    o.stop(t + length)
  }
}
function every(ms: number, play: () => void) {
  callTone.stop()
  play()
  timer = window.setInterval(play, ms)
}

export const callTone = {
  ring: () => every(3000, () => { [659, 784, 988, 784, 659, 784, 988].forEach((f, i) => tone([f], i * 0.18, 0.17, 0.25)) }),
  ringback: () => every(4000, () => tone([425], 0, 1, 0.06)),
  ended: () => { tone([480], 0, 0.18, 0.1); tone([380], 0.22, 0.25, 0.1) },
  stop: () => { window.clearInterval(timer); timer = undefined },
}
