import { describe, expect, it } from 'vitest'
import { sharedWording } from '../sharedWording'

const sharedText = (p: { text: string; shared: boolean }[]) => p.filter(x => x.shared).map(x => x.text.trim())

describe('sharedWording', () => {
  it('marks the runs of four or more words both answers have', () => {
    const r = sharedWording(
      'Osmosis is the movement of water molecules across a membrane.',
      'I think osmosis is the movement of WATER molecules, from dilute to concentrated.',
    )
    expect(sharedText(r.a)).toEqual(['Osmosis is the movement of water molecules'])
    expect(sharedText(r.b)).toEqual(['osmosis is the movement of WATER molecules,'])
  })

  it('keeps every character of both answers', () => {
    const a = 'One two three four five.  Six!'
    const r = sharedWording(a, 'zero one two three four')
    expect(r.a.map(p => p.text).join('')).toBe(a)
  })

  it('marks nothing when fewer than four words in a row match', () => {
    const r = sharedWording('plants make their food', 'plants make food using light')
    expect(r.a.every(p => !p.shared)).toBe(true)
  })
})
