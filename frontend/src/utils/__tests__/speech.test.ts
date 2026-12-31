import { describe, expect, it } from 'vitest'
import { pickVoice, sentencesOf, splitSentences } from '../speech'

describe('reading aloud', () => {
  it('splits sentences without breaking numbers and short forms', () => {
    expect(splitSentences('Speed is 3.5 m/s. It is fast! Use units, e.g. metres.')).toEqual(['Speed is 3.5 m/s.', 'It is fast!', 'Use units, e.g. metres.'])
  })
  it('keeps headings, list items and table cells apart, and skips empty lines', () => {
    expect(sentencesOf('<h2>Forces</h2><ul><li>Push</li><li>Pull</li></ul><p>&nbsp;</p><table><tr><td>Mass</td><td>kg</td></tr></table><script>x()</script>')).toEqual(['Forces', 'Push', 'Pull', 'Mass, kg'])
  })
  it('cuts a very long sentence and loses nothing', () => {
    const long = Array.from({ length: 90 }, (_, i) => `word${i}`).join(' ')
    const parts = splitSentences(long)
    expect(Math.max(...parts.map(p => p.length))).toBeLessThanOrEqual(220)
    expect(parts.join(' ')).toBe(long)
  })
  it('picks an English voice, nearest first, and none when there is none', () => {
    const v = (lang: string, localService = true) => ({ lang, localService }) as SpeechSynthesisVoice
    expect(pickVoice([v('fr-FR'), v('en-US'), v('en_GB'), v('en-GB', false)])?.lang).toBe('en_GB')
    expect(pickVoice([v('en-KE', false), v('en-US')])?.lang).toBe('en-US')
    expect(pickVoice([v('fr-FR')])).toBeNull()
  })
})
