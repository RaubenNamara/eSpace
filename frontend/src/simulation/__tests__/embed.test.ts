import { describe, it, expect } from 'vitest'
import { parseSimUrl, simFigureHtml, simIdsIn, simSlotHtml, simStaticHtml, resizeSimInHtml, removeSimFromHtml } from '../embed'

const page = '<p>Before</p><figure class="media media-left"><oembed url="/tusome-sim/12?h=420&amp;w=80&amp;t=Simple%20pendulum"></oembed></figure><p>After</p>'

describe('simulation embeds in page writing', () => {
  it('reads the url', () => {
    expect(parseSimUrl('/tusome-sim/12?h=420&amp;w=80&amp;t=Simple%20pendulum')).toEqual({ id: 12, height: 420, width: 80, title: 'Simple pendulum' })
    expect(parseSimUrl('/tusome-sim/3')).toEqual({ id: 3, height: 380, width: 100, title: '' })
    expect(parseSimUrl('https://youtube.com/watch?v=x')).toBeNull()
    expect(parseSimUrl('/tusome-sim/5?h=99999')!.height).toBe(900)
  })
  it('round-trips a figure', () => {
    const f = simFigureHtml({ id: 7, height: 300, width: 100, title: 'A & B "x"' })
    expect(simIdsIn(f)).toEqual([7])
    expect(parseSimUrl(/url="([^"]+)"/.exec(f)![1])!.title).toBe('A & B "x"')
  })
  it('becomes a slot of the same height, keeping its position class', () => {
    const s = simSlotHtml(page, null)
    expect(s).toContain('class="media media-left"')
    expect(s).toContain('tusome-sim-slot')
    expect(s).toContain('height:420px;width:80%')
    expect(s).not.toContain('<oembed')
    expect(simStaticHtml(page)).toContain('height:420px')
  })
  it('resizes and removes', () => {
    const r = resizeSimInHtml(page, 12, 500, 60, 'P')
    expect(parseSimUrl(/url="([^"]+)"/.exec(r)![1])).toEqual({ id: 12, height: 500, width: 60, title: 'P' })
    expect(r).toContain('media-left')
    expect(removeSimFromHtml(page, 12)).toBe('<p>Before</p><p>After</p>')
    expect(removeSimFromHtml(page, 13)).toBe(page)
  })
  it('leaves other content alone', () => {
    const html = '<figure class="media"><oembed url="https://www.youtube.com/watch?v=abc"></oembed></figure>'
    expect(simSlotHtml(html, 1)).toBe(html)
    expect(simIdsIn(html)).toEqual([])
  })
})
