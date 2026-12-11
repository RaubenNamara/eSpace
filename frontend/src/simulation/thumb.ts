// A still picture of a simulation (its first moment, a little way in for things that move), for
// the Studio's cards and the eNote picker
import { SimEngine } from './engine'
import type { SimDoc } from './types'

export function renderThumb(doc: SimDoc, width = 320, warmup = 0): string {
  try {
    const engine = new SimEngine(JSON.parse(JSON.stringify(doc)))
    if (warmup > 0) {
      engine.play()
      for (let t = 0; t < warmup; t += 1 / 30) engine.frame(1 / 30)
    }
    const st = engine.doc.stage
    const height = Math.round((width * st.height) / st.width)
    const c = document.createElement('canvas')
    c.width = width
    c.height = height
    const g = c.getContext('2d')
    if (!g) return ''
    g.setTransform(width / st.width, 0, 0, height / st.height, 0, 0)
    engine.draw(g)
    const webp = c.toDataURL('image/webp', 0.8)
    return webp.startsWith('data:image/webp') ? webp : c.toDataURL('image/jpeg', 0.82)
  } catch {
    return ''
  }
}

const cache = new Map<string, string>()
export function templateThumb(key: string, build: () => SimDoc): string {
  let hit = cache.get(key)
  if (hit === undefined) {
    hit = renderThumb(build(), 320, 0.6)
    cache.set(key, hit)
  }
  return hit
}
