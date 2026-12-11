import { describe, it, expect } from 'vitest'
import { parseSimUrl, simFigureHtml, simIdsIn, simSlotHtml, simStaticHtml, resizeSimInHtml, removeSimFromHtml, updateSimInHtml } from '../embed'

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

  it('reads a simulation inserted through CKEditor (https:// put before its address)', () => {
    const ck = '<figure class="media"><oembed url="https:///tusome-sim/5?h=380&amp;w=100&amp;t=Simple%20pendulum"></oembed></figure><h2>Page 1</h2>'
    expect(simIdsIn(ck)).toEqual([5])
    expect(parseSimUrl('https:///tusome-sim/5?h=380')).toEqual({ id: 5, height: 380, width: 100, title: '' })
    expect(simSlotHtml(ck, 937)).toContain('data-sim-id="5"')
    expect(removeSimFromHtml(ck, 5)).toBe('<h2>Page 1</h2>')
    expect(resizeSimInHtml(ck, 5, 460, 80, 'Simple pendulum')).toContain('url="/tusome-sim/5?h=460&amp;w=80')
  })

  it('keeps the zoom and the name the teacher gave it on the page', () => {
    const z = '<figure class="media"><oembed url="/tusome-sim/9?h=380&amp;w=100&amp;t=Swing%20time&amp;z=140"></oembed></figure>'
    expect(parseSimUrl('/tusome-sim/9?h=380&z=140')!.zoom).toBe(140)
    expect(parseSimUrl('/tusome-sim/9?z=999')!.zoom).toBe(200)
    expect(parseSimUrl('/tusome-sim/9')!.zoom).toBeUndefined()
    const resized = resizeSimInHtml(z, 9, 460, 80, 'Swing time')
    expect(resized).toContain('h=460&amp;w=80&amp;t=Swing%20time&amp;z=140')
    expect(simSlotHtml(z, 1)).toContain('data-zoom="140"')
    expect(simSlotHtml(z, 1)).toContain('data-title="Swing time"')
  })
  it('changes one part of the address (updateSimInHtml)', () => {
    const one = updateSimInHtml(page, 12, { title: 'Pendulum: swing time' })
    expect(one).toContain('url="/tusome-sim/12?h=420&amp;w=80&amp;t=Pendulum%3A%20swing%20time"')
    expect(one).toContain('media-left')
    expect(updateSimInHtml(one, 12, { zoom: 100 })).not.toContain('z=')
    expect(updateSimInHtml(page, 99, { title: 'x' })).toBe(page)
  })
})
