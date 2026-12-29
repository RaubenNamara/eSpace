// What a teacher copies from Word, a web page or an AI chat, made ready before it goes into the
// editor: its pictures are uploaded and its equations drawn first, so nothing in the page is ever
// waiting for a file that may not come.
//
// Why it is needed: Word's clipboard gives pictures as files on the teacher's own computer
// (file:///C:/...) which no browser may open - the pictures themselves are in the clipboard's RTF
// copy - and equations inside comments, which editors skip.
import { ommlHtmlToTex, mathmlToTex } from './mathToTex'
import { EQUATION_ALT, canDrawEquation, drawEquation } from './equationImage'

export interface Clip { html: string; text: string; rtf: string; files: File[] }
export interface SmartPasteResult {
  html: string
  pictures: number
  equations: number
  /** pictures that could not be brought in */
  lost: number
  /** pictures left as links to the website they are on */
  linked: number
  /** equations written as text, because they could not be drawn or uploaded */
  asText: number
  /** the server's reason, when it refused a picture */
  problem: string | null
}
/** Puts a picture on the server and gives its address */
export type Upload = (file: File) => Promise<string>

const IMG_TAG = /<img\b(?:"[^"]*"|'[^']*'|[^'">])*>/gi
// Word: the equation in a comment, then a picture of it for programs that can't read equations
const WORD_EQUATION = /<!--\[if gte msEquation \d+\]>([\s\S]*?)<!\[endif\]-->(?:\s*<!\[if !msEquation\]>[\s\S]*?<!\[endif\]>)?/gi
const WORD_SHAPES = /<!--\[if gte vml \d+\]>([\s\S]*?)<!\[endif\]-->/gi
const WEB_MATH = /<(?:\w+:)?math\b|class="[^"]*\bkatex\b|<mjx-container|\\\(|\\\[|\$\$/i
const TEX_IN_TEXT = /\$\$([\s\S]+?)\$\$|\\\[([\s\S]+?)\\\]|\\\(([\s\S]+?)\\\)/g
const WEB_PICTURE = /^image\/(png|jpe?g|gif|webp)$/i

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

/** Whether this paste has a picture or an equation in it; anything else the editor takes as usual */
export function needsSmartPaste(clip: Clip): boolean {
  if (!clip.html) return clip.files.some(f => f.type.startsWith('image/')) || new RegExp(TEX_IN_TEXT.source).test(clip.text)
  if (/msEquation/i.test(clip.html) || WEB_MATH.test(clip.html)) return true
  return (clip.html.match(IMG_TAG) || []).some(tag => !isOurs(readImg(tag).getAttribute('src') || ''))
}

// A picture already on this site (copied from another of the teacher's pages)
function isOurs(src: string): boolean {
  return /^\/(?!\/)/.test(src) || src.startsWith(`${location.origin}/`)
}
function readImg(tag: string): HTMLImageElement {
  return new DOMParser().parseFromString(tag, 'text/html').querySelector('img') || document.createElement('img')
}

// ---------------------------------------------------------------- Word's pictures, from the RTF copy

export interface RtfPicture { type: string; hex: string; width: number; height: number }

/** The pictures of an RTF text in order, without the second copies it keeps for old programs */
export function rtfPictures(rtf: string): RtfPicture[] {
  const out: RtfPicture[] = []
  const start = /\{(?:\\\*)?\\(pict|nonshppict|mmathPict|shprslt|listpicture)(?![a-zA-Z])/g
  let m: RegExpExecArray | null
  while ((m = start.exec(rtf))) {
    // to the bracket that closes this group
    let depth = 0
    let end = m.index
    for (; end < rtf.length; end++) {
      const c = rtf.charCodeAt(end)
      if (c === 92) end++ // a backslash: the next character is not a bracket
      else if (c === 123) depth++
      else if (c === 125 && --depth === 0) break
    }
    const group = rtf.slice(m.index, end)
    start.lastIndex = end
    // nonshppict, shprslt: the copy for old programs. listpicture: a list's bullet. mmathPict: the picture of an equation, which is read as an equation
    if (m[1] !== 'pict') continue
    // the picture is the group's own text: its inner groups are settings
    let own = group.slice(1)
    for (let before = ''; before !== own;) { before = own; own = own.replace(/\{[^{}]*\}/g, '\n') }
    const num = (word: string) => Number(new RegExp(`\\\\${word}(-?\\d+)`).exec(own)?.[1] ?? NaN)
    const scale = (n: number) => (Number.isFinite(n) && n > 0 ? n / 100 : 1)
    out.push({
      type: /\\pngblip/.test(own) ? 'image/png' : /\\jpegblip/.test(own) ? 'image/jpeg' : /\\emfblip/.test(own) ? 'image/x-emf' : 'image/x-wmf',
      hex: own.replace(/\\[a-zA-Z]+-?\d* ?/g, '').replace(/[^\da-fA-F]/g, ''),
      // twips to pixels
      width: (num('picwgoal') / 15) * scale(num('picscalex')),
      height: (num('pichgoal') / 15) * scale(num('picscaley'))
    })
  }
  return out
}

/**
 * Which RTF picture each of Word's <img> is. One for one when there are as many of each; otherwise
 * by size, in order - and none rather than a guess, as a wrong picture in a question is worse than
 * a missing one.
 */
export function matchRtfPictures(imgs: { width: number; height: number }[], pictures: RtfPicture[]): (RtfPicture | null)[] {
  if (imgs.length === pictures.length) return pictures
  const near = (a: number, b: number) => Math.abs(a - b) <= Math.max(2, b * 0.04)
  let from = 0
  return imgs.map(img => {
    if (!img.width || !img.height) return null
    for (let i = from; i < pictures.length; i++) {
      if (near(pictures[i].width, img.width) && near(pictures[i].height, img.height)) {
        from = i + 1
        return pictures[i]
      }
    }
    return null
  })
}

function hexFile(p: RtfPicture): File | null {
  if (!WEB_PICTURE.test(p.type) || p.hex.length < 16) return null
  const bytes = new Uint8Array(p.hex.length >> 1)
  for (let i = 0; i < bytes.length; i++) bytes[i] = parseInt(p.hex.substr(i * 2, 2), 16)
  return new File([bytes], 'pasted', { type: p.type })
}

// ---------------------------------------------------------------- Files

/** A picture the server takes: its own kinds as they are, others (BMP, SVG...) redrawn as PNG */
async function webPicture(blob: Blob): Promise<File> {
  const named = (b: Blob, type: string) => new File([b], `pasted.${type.split('/')[1].replace('jpeg', 'jpg')}`, { type })
  if (WEB_PICTURE.test(blob.type)) return named(blob, blob.type.toLowerCase())
  const url = URL.createObjectURL(blob)
  try {
    const img = new Image()
    await new Promise((ok, bad) => { img.onload = ok; img.onerror = () => bad(new Error('Not a picture this browser can read')); img.src = url })
    const canvas = document.createElement('canvas')
    canvas.width = img.naturalWidth || 600
    canvas.height = img.naturalHeight || 400
    canvas.getContext('2d')!.drawImage(img, 0, 0, canvas.width, canvas.height)
    const png = await new Promise<Blob | null>(r => canvas.toBlob(r, 'image/png'))
    if (!png) throw new Error('The picture could not be read')
    return named(png, 'image/png')
  } finally {
    URL.revokeObjectURL(url)
  }
}

async function readAddress(src: string): Promise<Blob> {
  const remote = /^https?:/i.test(src)
  const res = await fetch(src, remote ? { credentials: 'omit', referrerPolicy: 'no-referrer', signal: AbortSignal.timeout(20000) } : undefined)
  const blob = await res.blob()
  if (!res.ok || !blob.type.startsWith('image/')) throw new Error('No picture there')
  return blob
}

/** Runs the jobs three at a time, so a long document doesn't choke a slow connection */
async function inTurn(jobs: (() => Promise<void>)[]): Promise<void> {
  let next = 0
  await Promise.all(Array.from({ length: 3 }, async () => { while (next < jobs.length) await jobs[next++]() }))
}

// ---------------------------------------------------------------- The paste

interface Equation { tex: string; display: boolean }

/** The clipboard's HTML with a marker (⟦eq0⟧) for each equation, and the equations */
async function takeEquations(clip: Clip): Promise<{ html: string; equations: Equation[] }> {
  const equations: Equation[] = []
  const mark = (tex: string, display: boolean) => `⟦eq${equations.push({ tex, display }) - 1}⟧`
  let html = clip.html || clip.text.split(/\r?\n\s*\r?\n/).filter(p => p.trim())
    .map(p => `<p>${esc(p.trim()).replace(/\r?\n/g, '<br>')}</p>`).join('')

  html = html.replace(WORD_EQUATION, (all, omml: string) => {
    const found = ommlHtmlToTex(omml)
    // nothing readable in it: Word's own picture of the equation stays, to be brought in as a picture
    return found.length ? found.map(tex => mark(tex, /<m:oMathPara\b/i.test(omml))).join(' ') : all
  })

  if (WEB_MATH.test(html)) {
    const doc = new DOMParser().parseFromString(html, 'text/html')
    const put = (el: Element, tex: string, display: boolean) => { if (tex) el.replaceWith(mark(tex, display)) }
    // the whole of what the site draws for one equation goes, not only the <math> hidden in it
    doc.querySelectorAll('.katex-display, .katex, mjx-container, .MathJax, .mwe-math-element, math').forEach(el => {
      if (!doc.contains(el)) return
      const math = el.localName === 'math' ? el : el.querySelector('math')
      if (math) put(el, mathmlToTex(math), el.matches('.katex-display, [display="true"], [display="block"]') || math.getAttribute('display') === 'block')
    })
    // LaTeX written out in the text: \( ... \), \[ ... \], $$ ... $$
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT)
    const texts: Text[] = []
    while (walker.nextNode()) texts.push(walker.currentNode as Text)
    for (const node of texts) {
      if (node.parentElement?.closest('code, pre, style, script')) continue
      const value = node.nodeValue || ''
      let out = ''
      let at = 0
      for (const m of value.matchAll(TEX_IN_TEXT)) {
        const tex = (m[1] ?? m[2] ?? m[3]).trim()
        if (!tex || !(await canDrawEquation(tex))) continue
        out += value.slice(at, m.index) + mark(tex, m[3] === undefined)
        at = m.index! + m[0].length
      }
      if (at) node.nodeValue = out + value.slice(at)
    }
    // (the head is kept: Word's styles in it say which paragraphs are lists)
    html = doc.documentElement.outerHTML
  }
  return { html, equations }
}

export async function smartPaste(clip: Clip, upload: Upload, progress: (done: number, total: number) => void = () => {}): Promise<SmartPasteResult> {
  const result: SmartPasteResult = { html: '', pictures: 0, equations: 0, lost: 0, linked: 0, asText: 0, problem: null }
  const pictureFiles = clip.files.filter(f => f.type.startsWith('image/'))
  const taken = await takeEquations(clip)
  let html = taken.html
  const jobs: (() => Promise<void>)[] = []
  let done = 0
  const job = (run: () => Promise<void>) => jobs.push(async () => { await run(); progress(++done, jobs.length) })
  const uploads = new Map<string, Promise<string>>() // the same picture twice is uploaded once
  const put = (key: string, file: () => Promise<Blob>) => {
    let address = uploads.get(key)
    if (!address) { address = file().then(webPicture).then(upload); uploads.set(key, address) }
    return address
  }
  const lose = (error: unknown) => {
    result.lost++
    if ((error as any)?.fromServer) result.problem = result.problem || (error as Error).message
  }

  // Equations
  const drawn: string[] = []
  taken.equations.forEach(({ tex, display }, i) => job(async () => {
    try {
      const picture = await drawEquation(tex, display)
      const src = await upload(new File([picture.blob], 'equation.png', { type: 'image/png' }))
      drawn[i] = `<img src="${esc(src)}" alt="${esc(EQUATION_ALT + tex)}" width="${picture.width}" height="${picture.height}">`
      result.equations++
    } catch {
      drawn[i] = esc(tex) // still there to read, and to put into Insert Equation
      result.asText++
    }
  }))

  // Pictures
  if (!clip.html && pictureFiles.length) {
    html = pictureFiles.map((_, i) => `<img src="pasted:${i}">`).join('')
  }
  // Word's drawing instructions: the pictures are in the <img> after each
  const shapes = (html.match(WORD_SHAPES) || []).join('')
  html = html.replace(WORD_SHAPES, '')
  const tags = (html.match(IMG_TAG) || []).map(readImg)
  const local = tags.filter(img => /^file:/i.test(img.getAttribute('src') || ''))
  // drawn shapes (arrows, text boxes) are not among the RTF's pictures
  const isDrawing = (img: Element) => {
    const id = img.getAttribute('v:shapes')?.split(' ')[0]
    const own = id && shapes.split(/<v:(?=shape\b|rect\b|oval\b|line\b|group\b|roundrect\b)/i).find(s => s.includes(`id="${id}"`))
    return !!own && !/<v:imagedata/i.test(own)
  }
  const photos = local.filter(img => !isDrawing(img))
  const size = (img: Element) => ({ width: Number(img.getAttribute('width')) || 0, height: Number(img.getAttribute('height')) || 0 })
  const matched = matchRtfPictures(photos.map(size), rtfPictures(clip.rtf))
  // one picture copied on its own: the clipboard also has it as a file
  const alone = tags.length === 1 && pictureFiles.length === 1 && !taken.equations.length &&
    !new DOMParser().parseFromString(html, 'text/html').body.textContent?.trim() ? pictureFiles[0] : null

  const kept: (string | null)[] = []
  tags.forEach((img, i) => {
    const src = img.getAttribute('src') || ''
    if (isOurs(src)) {
      img.setAttribute('src', src.replace(location.origin, ''))
      kept[i] = img.outerHTML
      return
    }
    job(async () => {
      try {
        let address: string
        if (alone) address = await put('alone', async () => alone)
        else if (src.startsWith('pasted:')) address = await put(src, async () => pictureFiles[Number(src.slice(7))])
        else if (/^file:/i.test(src)) {
          const found = matched[photos.indexOf(img)]
          const file = found && hexFile(found)
          if (!file) throw new Error('Not in the clipboard')
          address = await put(found!.hex, async () => file)
        } else if (/^(data:image\/|blob:|https?:)/i.test(src)) address = await put(src, () => readAddress(src))
        else throw new Error('No picture')
        img.setAttribute('src', address)
        img.removeAttribute('srcset')
        kept[i] = img.outerHTML
        result.pictures++
      } catch (error) {
        if (/^https?:/i.test(src) && !(error as any)?.fromServer) {
          kept[i] = img.outerHTML // the site doesn't let it be copied: shown from there, as before
          result.linked++
        } else {
          kept[i] = null
          lose(error)
        }
      }
    })
  })

  progress(0, jobs.length)
  await inTurn(jobs)

  let n = 0
  html = html.replace(IMG_TAG, () => kept[n++] ?? '')
  result.html = html.replace(/⟦eq(\d+)⟧/g, (all, i) => drawn[Number(i)] ?? all)
  return result
}

/** What to tell the teacher when not everything came, or null */
export function pasteProblem(r: SmartPasteResult): string | null {
  const said: string[] = []
  const many = (n: number, one: string) => `${n} ${one}${n === 1 ? '' : 's'}`
  if (r.lost) said.push(`${many(r.lost, 'picture')} could not be pasted${r.problem ? ` (${r.problem})` : ''}. Copy ${r.lost === 1 ? 'it' : 'each one'} alone and paste again, or use Insert > Picture.`)
  if (r.asText) said.push(`${many(r.asText, 'equation')} came in as text. Check ${r.asText === 1 ? 'it' : 'them'}, or use Insert > Equation.`)
  if (r.linked) said.push(`${many(r.linked, 'picture')} still ${r.linked === 1 ? 'belongs' : 'belong'} to another website and may stop showing. To keep ${r.linked === 1 ? 'it' : 'them'}, save and add with Insert > Picture.`)
  return said.length ? said.join(' ') : null
}
