// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { pictureVideoObserver } from '../fastPictures'

// A GIF is shown as a video; phones saving battery or data refuse to start one
const seen = async (refusal: string) => {
  let tell: (entries: unknown[]) => void = () => {}
  vi.stubGlobal('IntersectionObserver', class {
    constructor(cb: (entries: unknown[]) => void) { tell = cb }
    observe() {}
    unobserve() {}
  })
  document.body.innerHTML = '<video class="enote-gif enote-ph" data-orig="/uploads/enotes/a.gif" width="20"></video>'
  const v = document.querySelector('video')!
  v.play = () => Promise.reject(Object.assign(new Error('no'), { name: refusal }))
  pictureVideoObserver()
  tell([{ target: v, isIntersecting: true }])
  await new Promise(r => setTimeout(r))
}
afterEach(() => vi.unstubAllGlobals())

describe('a GIF whose video may not start', () => {
  it('is shown as the GIF itself', async () => {
    await seen('NotAllowedError')
    expect(document.querySelector('video')).toBeNull()
    expect(document.querySelector('img')?.getAttribute('src')).toBe('/uploads/enotes/a.gif')
  })
  it('stays a video when its page was only turned', async () => {
    await seen('AbortError')
    expect(document.querySelector('video')).not.toBeNull()
  })
})
