import { describe, expect, it, vi } from 'vitest'

vi.mock('../equationImage', () => ({
  EQUATION_ALT: 'Equation: ',
  canDrawEquation: async () => true,
  drawEquation: async () => ({ blob: new Blob(['x'], { type: 'image/png' }), width: 30, height: 20 })
}))
import { matchRtfPictures, needsSmartPaste, rtfPictures, smartPaste } from '../smartPaste'
import { mathmlToTex, ommlHtmlToTex } from '../mathToTex'

const r = (t: string) => `<i style='mso-bidi-font-style:normal'><span style='font-family:"Cambria Math",serif'><m:r>${t}</m:r></span></i>`
const omml = (s: string) => ommlHtmlToTex(`<m:oMath>${s}</m:oMath>`)[0]
const PNG = '89504e470d0a1a0a0000000d49484452'
const pict = (hex = PNG, w = 1500, h = 750) => `{\\*\\shppict{\\pict{\\*\\picprop{\\sp{\\sn a}{\\sv 1}}}\\picscalex100\\picscaley100\\picwgoal${w}\\pichgoal${h}\\pngblip\\bliptag-1695{\\*\\blipuid 00ff}${hex}}}{\\nonshppict{\\pict\\wmetafile8 0102}}`
const clip = (o: object) => ({ html: '', text: '', rtf: '', files: [], ...o })
let n = 0
const upload = async () => `/uploads/enotes/${++n}.png`

describe('Word equations', () => {
  it('reads fractions, roots, powers and symbols', () => {
    expect(omml(`${r('x')}${r('=')}<m:f><m:fPr><m:ctrlPr></m:ctrlPr></m:fPr><m:num>${r('-b±')}<m:rad><m:radPr><m:degHide m:val="on"/></m:radPr><m:deg></m:deg><m:e><m:sSup><m:e>${r('b')}</m:e><m:sup>${r('2')}</m:sup></m:sSup>${r('-4ac')}</m:e></m:rad></m:num><m:den>${r('2a')}</m:den></m:f>`))
      .toBe('x=\\frac{-b\\pm \\sqrt{b^{2}-4ac}}{2a}')
  })
  it('reads sums, brackets, matrices and slanted letters', () => {
    expect(omml(`<m:nary><m:naryPr><m:chr m:val="∑"/><m:limLoc m:val="undOvr"/></m:naryPr><m:sub>${r('𝑖=1')}</m:sub><m:sup>${r('n')}</m:sup><m:e>${r('i')}</m:e></m:nary>`)).toBe('\\sum\\limits_{i=1}^{n} i')
    expect(omml(`<m:d><m:dPr><m:begChr m:val="["/><m:endChr m:val="]"/></m:dPr><m:e><m:m><m:mr><m:e>${r('1')}</m:e><m:e>${r('0')}</m:e></m:mr><m:mr><m:e>${r('0')}</m:e><m:e>${r('1')}</m:e></m:mr></m:m></m:e></m:d>`))
      .toBe('\\left[ \\begin{matrix}1 & 0 \\\\ 0 & 1\\end{matrix} \\right]')
  })
})

describe('MathML', () => {
  const read = (s: string) => mathmlToTex(new DOMParser().parseFromString(s, 'text/html').querySelector('math')!)
  it('uses the LaTeX it carries, else its parts', () => {
    expect(read('<math><semantics><mi>x</mi><annotation encoding="application/x-tex">x^2</annotation></semantics></math>')).toBe('x^2')
    expect(read('<math><mfrac><mn>1</mn><msqrt><mi>π</mi></msqrt></mfrac></math>')).toBe('\\frac{1}{\\sqrt{\\pi}}')
  })
})

describe('Word pictures', () => {
  it('reads each RTF picture once', () => {
    const found = rtfPictures(`{\\rtf1 ${pict()} text \\} ${pict()}{\\mmath{\\mmathPict{\\pict\\pngblip 00}}}}`)
    expect(found).toHaveLength(2)
    expect(found[0]).toMatchObject({ type: 'image/png', hex: PNG, width: 100, height: 50 })
  })
  it('leaves a picture out rather than using the wrong one', () => {
    const pics = rtfPictures(`${pict(PNG, 1500, 750)}${pict(PNG + 'aa', 3000, 3000)}`)
    expect(matchRtfPictures([{ width: 40, height: 40 }, { width: 100, height: 50 }, { width: 200, height: 200 }], pics)).toEqual([null, pics[0], pics[1]])
  })
})

describe('smartPaste', () => {
  it('leaves ordinary writing, and pictures already on this site, to the editor', () => {
    expect(needsSmartPaste(clip({ html: '<p>null hypothesis costs $5</p><img src="/uploads/enotes/a.png">' }))).toBe(false)
  })
  it("brings in Word's pictures and equations, in place", async () => {
    const html = `<html><body><p>A <!--[if gte msEquation 12]><m:oMath>${r('x')}</m:oMath><![endif]--><![if !msEquation]><img width=9 height=9 src="file:///C:/e.png"><![endif]> B</p><p><!--[if gte vml 1]><v:shape id="P1"><v:imagedata src="file:///C:/1.png"/></v:shape><![endif]--><![if !vml]><img width=100 height=50 src="file:///C:/1.png" v:shapes="P1"><![endif]></p></body></html>`
    const out = await smartPaste(clip({ html, rtf: `{\\rtf1 ${pict()}}` }), upload)
    expect(out).toMatchObject({ pictures: 1, equations: 1, lost: 0 })
    expect(out.html).toMatch(/A <img src="\/uploads[^>]*alt="Equation: x"[^>]*>\s*B/)
    expect(out.html).not.toContain('file:')
  })
  it('draws LaTeX from an AI chat', async () => {
    const out = await smartPaste(clip({ text: 'Area \\(\\pi r^2\\) here\n\nNext' }), upload)
    expect(out.equations).toBe(1)
    expect(out.html).toContain('alt="Equation: \\pi r^2"')
  })
  it('counts what could not come', async () => {
    const out = await smartPaste(clip({ html: '<p>a<img src="file:///C:/1.png">b</p>' }), upload)
    expect(out).toMatchObject({ lost: 1 })
    expect(out.html).toContain('ab')
  })
})
