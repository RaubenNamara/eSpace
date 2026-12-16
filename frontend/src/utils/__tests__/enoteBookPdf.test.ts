import { describe, expect, it } from 'vitest'
import { videoLinkUrl } from '../enoteBookPdf'

describe('eNote PDF video links', () => {
  it('turns YouTube embed URLs into clickable watch-page URLs', () => {
    expect(videoLinkUrl('https://www.youtube.com/embed/abc_123XYZ?t=45'))
      .toBe('https://www.youtube.com/watch?v=abc_123XYZ&t=45')
  })

  it('handles short and shorts URLs', () => {
    expect(videoLinkUrl('https://youtu.be/abc_123XYZ'))
      .toBe('https://www.youtube.com/watch?v=abc_123XYZ')
    expect(videoLinkUrl('https://youtube.com/shorts/abc_123XYZ'))
      .toBe('https://www.youtube.com/watch?v=abc_123XYZ')
  })

  it('rejects non-web protocols', () => {
    expect(videoLinkUrl('javascript:alert(1)')).toBeNull()
  })
})
