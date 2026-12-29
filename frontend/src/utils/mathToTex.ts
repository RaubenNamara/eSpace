// Equations as other programs write them, turned into LaTeX (what the Insert Equation box edits):
//  - Word's own equations (OMML: <m:oMath>), from Word's clipboard or from a .docx file
//  - MathML (<math>), from web pages and Word on the web
// Nothing here draws anything: utils/equationImage.ts makes the picture.

const CHARS: Record<string, string> = {
  'α': '\\alpha', 'β': '\\beta', 'γ': '\\gamma', 'δ': '\\delta', 'ε': '\\varepsilon', 'ϵ': '\\epsilon', 'ζ': '\\zeta', 'η': '\\eta',
  'θ': '\\theta', 'ϑ': '\\vartheta', 'ι': '\\iota', 'κ': '\\kappa', 'λ': '\\lambda', 'μ': '\\mu', 'µ': '\\mu', 'ν': '\\nu', 'ξ': '\\xi', 'π': '\\pi',
  'ρ': '\\rho', 'σ': '\\sigma', 'ς': '\\varsigma', 'τ': '\\tau', 'υ': '\\upsilon', 'φ': '\\varphi', 'ϕ': '\\phi', 'χ': '\\chi', 'ψ': '\\psi', 'ω': '\\omega',
  'Γ': '\\Gamma', 'Δ': '\\Delta', '∆': '\\Delta', 'Θ': '\\Theta', 'Λ': '\\Lambda', 'Ξ': '\\Xi', 'Π': '\\Pi', 'Σ': '\\Sigma', 'Φ': '\\Phi', 'Ψ': '\\Psi', 'Ω': '\\Omega',
  '×': '\\times', '÷': '\\div', '±': '\\pm', '∓': '\\mp', '⋅': '\\cdot', '·': '\\cdot', '∙': '\\cdot', '∗': '*', '−': '-', '–': '-',
  '≤': '\\leq', '≥': '\\geq', '≠': '\\neq', '≈': '\\approx', '≡': '\\equiv', '≅': '\\cong', '∼': '\\sim', '∝': '\\propto', '≪': '\\ll', '≫': '\\gg',
  '∞': '\\infty', '∂': '\\partial', '∇': '\\nabla', '∠': '\\angle', '°': '^{\\circ}', '′': "'", '″': "''", '…': '\\ldots', '⋯': '\\cdots', '⋮': '\\vdots', '⋱': '\\ddots',
  '→': '\\to', '←': '\\leftarrow', '↔': '\\leftrightarrow', '⇒': '\\Rightarrow', '⇐': '\\Leftarrow', '⇔': '\\Leftrightarrow', '⇌': '\\rightleftharpoons', '↑': '\\uparrow', '↓': '\\downarrow',
  '∈': '\\in', '∉': '\\notin', '⊂': '\\subset', '⊆': '\\subseteq', '⊃': '\\supset', '⊇': '\\supseteq', '∪': '\\cup', '∩': '\\cap', '∅': '\\emptyset',
  '∀': '\\forall', '∃': '\\exists', '¬': '\\neg', '∧': '\\wedge', '∨': '\\vee', '∴': '\\therefore', '∵': '\\because', '⊥': '\\perp', '∥': '\\parallel',
  'ℝ': '\\mathbb{R}', 'ℕ': '\\mathbb{N}', 'ℤ': '\\mathbb{Z}', 'ℚ': '\\mathbb{Q}', 'ℂ': '\\mathbb{C}', 'ℓ': '\\ell', 'ℏ': '\\hbar',
  '∑': '\\sum', '∏': '\\prod', '∫': '\\int', '∬': '\\iint', '∭': '\\iiint', '∮': '\\oint', '⋃': '\\bigcup', '⋂': '\\bigcap', '√': '\\surd',
  '⟨': '\\langle', '⟩': '\\rangle', '〈': '\\langle', '〉': '\\rangle', '‖': '\\|', '⌊': '\\lfloor', '⌋': '\\rfloor', '⌈': '\\lceil', '⌉': '\\rceil',
  '\\': '\\backslash', '{': '\\{', '}': '\\}', '$': '\\$', '#': '\\#', '%': '\\%', '_': '\\_', '~': '\\sim', '^': '\\hat{}'
}
// Marks that attach to nothing, and the invisible "times" and "function of" signs
const DROPPED = /[\u200B-\u200F\u2060-\u2064\uFEFF]/g
const FUNCTIONS = /^(sin|cos|tan|sec|csc|cot|sinh|cosh|tanh|coth|arcsin|arccos|arctan|log|ln|lg|exp|lim|max|min|sup|inf|det|dim|gcd|deg|ker|arg)$/
const ACCENTS: Record<string, string> = {
  '\u0302': '\\hat', '^': '\\hat', 'ˆ': '\\hat', '\u0303': '\\tilde', '~': '\\tilde', '˜': '\\tilde', '\u0304': '\\bar', '¯': '\\bar', '\u0305': '\\overline', '‾': '\\overline', '_': '\\overline',
  '\u0307': '\\dot', '˙': '\\dot', '\u0308': '\\ddot', '¨': '\\ddot', '\u20D7': '\\vec', '→': '\\vec', '\u20D6': '\\overleftarrow', '\u20E1': '\\overleftrightarrow',
  '\u0301': '\\acute', '\u0300': '\\grave', '\u0306': '\\breve', '\u030C': '\\check', '⏞': '\\overbrace'
}

/** Word's slanted and bold maths letters (𝑥, 𝐀) as plain letters: LaTeX slants them itself */
const plainLetters = (s: string) =>
  s.replace(/[\u{1D400}-\u{1D7FF}]/gu, c => c.normalize('NFKC')).replace(/\u210E/g, 'h').replace(DROPPED, '')

function charsToTex(text: string, keepAmp = false): string {
  let out = ''
  for (const c of plainLetters(text).replace(/[\s\u00A0]+/g, ' ')) {
    if (c === '&') { out += keepAmp ? '&' : '\\&'; continue }
    const tex = CHARS[c]
    // a space after a command, so that "π" then "r" is \pi r and not \pir
    out += tex === undefined ? c : /\\[a-zA-Z]+$/.test(tex) ? `${tex} ` : tex
  }
  return out
}
const texText = (s: string) => `\\text{${plainLetters(s).replace(/[\\{}$&#%_^~]/g, c => ({ '\\': '\\textbackslash{}', '^': '\\textasciicircum{}', '~': '\\textasciitilde{}' } as Record<string, string>)[c] ?? `\\${c}`)}}`

/** The equation without the spaces that do nothing */
const tidy = (s: string) => s.replace(/ {2,}/g, ' ').replace(/ ([}^_])/g, '$1').trim()

/** \left( ... \right): the bracket as LaTeX names it ("." is no bracket) */
function fence(c: string): string {
  if (!c.trim()) return '.'
  return (CHARS[c] ?? c).trim()
}

const raise = (base: string, sub: string, sup: string) =>
  `${/^(?:[A-Za-z0-9]|\\[A-Za-z]+ ?)$/.test(base) ? base.trim() : `{${base}}`}${sub ? `_{${sub}}` : ''}${sup ? `^{${sup}}` : ''}`

// ---------------------------------------------------------------- Word (OMML)

const MATH_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math'
// The same names whether the browser read them as HTML ("m:ssup") or as XML ("sSup")
const omName = (n: Node): string | null => {
  if (n.nodeType !== 1) return null
  const el = n as Element
  if (el.namespaceURI === MATH_NS) return el.localName.toLowerCase()
  const name = el.localName.toLowerCase()
  return name.startsWith('m:') ? name.slice(2) : null
}
// Its maths children and text; Word wraps them in <i>, <span> and the like, which mean nothing here
function omKids(el: Node): Node[] {
  const out: Node[] = []
  el.childNodes.forEach(n => {
    if (n.nodeType === 3 || omName(n)) out.push(n)
    else if (n.nodeType === 1 && !/^(w:)?rpr$/i.test((n as Element).localName)) out.push(...omKids(n))
  })
  return out
}
const omKid = (el: Node, name: string) => omKids(el).find(n => omName(n) === name) as Element | undefined
// A setting of the equation part (<m:naryPr><m:chr m:val="∑">): its value, '' when given without one
function omSetting(el: Node, name: string): string | undefined {
  const pr = omKids(el).find(n => omName(n)?.endsWith('pr'))
  const found = pr && omKid(pr, name)
  if (!found) return undefined
  return found.getAttribute('m:val') ?? found.getAttributeNS(MATH_NS, 'val') ?? ''
}
const omOn = (el: Node, name: string) => {
  const v = omSetting(el, name)
  return v !== undefined && !/^(0|off|false)$/i.test(v)
}

function omRun(run: Element, inArray: boolean): string {
  const text = omKids(run).map(n => (n.nodeType === 3 ? n.nodeValue || '' : omName(n) === 't' ? n.textContent || '' : '')).join('')
  if (!text) return ''
  if (omOn(run, 'nor')) return texText(text.replace(/\s+/g, ' '))
  const word = plainLetters(text).trim()
  if (FUNCTIONS.test(word)) return `\\${word} `
  const tex = charsToTex(text, inArray)
  const style = omSetting(run, 'sty')
  if (style === 'p' && /^[A-Za-z]+$/.test(word)) return `\\mathrm{${word}}`
  if ((style === 'b' || style === 'bi') && word) return `\\mathbf{${tex.trim()}}`
  return tex
}

function omAll(nodes: Node[], inArray = false): string {
  return nodes.map(n => omNode(n, inArray)).join('')
}
function omPart(el: Node, name: string, inArray = false): string {
  const part = omKid(el, name)
  return part ? tidy(omAll(omKids(part), inArray)) : ''
}

function omNode(node: Node, inArray: boolean): string {
  // text straight inside an equation part is Word's line breaks, not the equation
  if (node.nodeType === 3) return (node.nodeValue || '').trim() ? charsToTex(node.nodeValue || '', inArray) : ''
  const el = node as Element
  const name = omName(el) || ''
  if (name.endsWith('pr')) return ''
  const e = () => omPart(el, 'e')
  switch (name) {
    case 'r': return omRun(el, inArray)
    case 'f': {
      const num = omPart(el, 'num')
      const den = omPart(el, 'den')
      const type = (omSetting(el, 'type') || '').toLowerCase()
      if (type === 'lin' || type === 'skw') return `{${num}}/{${den}}`
      return type === 'nobar' ? `\\genfrac{}{}{0pt}{}{${num}}{${den}}` : `\\frac{${num}}{${den}}`
    }
    case 'rad': {
      const deg = omOn(el, 'deghide') ? '' : omPart(el, 'deg')
      return deg ? `\\sqrt[${deg}]{${e()}}` : `\\sqrt{${e()}}`
    }
    case 'ssup': return raise(e(), '', omPart(el, 'sup'))
    case 'ssub': return raise(e(), omPart(el, 'sub'), '')
    case 'ssubsup': return raise(e(), omPart(el, 'sub'), omPart(el, 'sup'))
    case 'spre': return `{}_{${omPart(el, 'sub')}}^{${omPart(el, 'sup')}}${e()}`
    case 'nary': {
      const op = (CHARS[omSetting(el, 'chr') || '∫'] || '\\int').trim()
      const sub = omOn(el, 'subhide') ? '' : omPart(el, 'sub')
      const sup = omOn(el, 'suphide') ? '' : omPart(el, 'sup')
      const limits = /^undovr$/i.test(omSetting(el, 'limloc') || '') ? '\\limits' : ''
      return `${op}${limits}${sub ? `_{${sub}}` : ''}${sup ? `^{${sup}}` : ''} ${e()}`
    }
    case 'd': {
      const parts = omKids(el).filter(n => omName(n) === 'e').map(n => tidy(omAll(omKids(n))))
      const sep = fence(omSetting(el, 'sepchr') || '|')
      return `\\left${fence(omSetting(el, 'begchr') ?? '(')} ${parts.join(` \\middle${sep} `)} \\right${fence(omSetting(el, 'endchr') ?? ')')} `
    }
    case 'func': return `${omPart(el, 'fname')} ${e()}`
    case 'limlow': {
      const base = e()
      return /^\\(lim|max|min|sup|inf)$/.test(base) ? `${base}_{${omPart(el, 'lim')}}` : `\\underset{${omPart(el, 'lim')}}{${base}}`
    }
    case 'limupp': return `\\overset{${omPart(el, 'lim')}}{${e()}}`
    case 'acc': return `${ACCENTS[omSetting(el, 'chr') || '\u0302'] || '\\hat'}{${e()}}`
    case 'bar': return `${/^top$/i.test(omSetting(el, 'pos') || '') ? '\\overline' : '\\underline'}{${e()}}`
    case 'groupchr': {
      const chr = omSetting(el, 'chr') || '⏟'
      if (chr === '⏞') return `\\overbrace{${e()}}`
      if (chr === '⏟') return `\\underbrace{${e()}}`
      return chr === '→' ? `\\xrightarrow{${e()}}` : chr === '←' ? `\\xleftarrow{${e()}}` : `\\overset{${charsToTex(chr).trim()}}{${e()}}`
    }
    case 'borderbox': return `\\boxed{${e()}}`
    case 'm': {
      const rows = omKids(el).filter(n => omName(n) === 'mr')
        .map(r => omKids(r).filter(n => omName(n) === 'e').map(c => tidy(omAll(omKids(c)))).join(' & '))
      return `\\begin{matrix}${rows.join(' \\\\ ')}\\end{matrix}`
    }
    case 'eqarr': {
      const rows = omKids(el).filter(n => omName(n) === 'e').map(n => tidy(omAll(omKids(n), true)))
      return `\\begin{aligned}${rows.join(' \\\\ ')}\\end{aligned}`
    }
    default: return omAll(omKids(el), inArray)
  }
}

/** One Word equation (an <m:oMath> element, or what is inside it) as LaTeX */
export const ommlToTex = (el: Node): string => tidy(omAll(omKids(el)))

/** The equations in a piece of Word's clipboard HTML ("<m:oMathPara><m:oMath>...") */
export function ommlHtmlToTex(html: string): string[] {
  // HTML has no self-closing <m:chr .../>: left as it is, everything after it would land inside it
  const closed = html.replace(/<(m:[\w]+)((?:"[^"]*"|'[^']*'|[^'">])*?)\/>/gi, '<$1$2></$1>')
  const doc = new DOMParser().parseFromString(`<body>${closed}</body>`, 'text/html')
  const found = Array.from(doc.getElementsByTagName('*')).filter(e => omName(e) === 'omath')
  return found.map(ommlToTex).filter(Boolean)
}

// ---------------------------------------------------------------- MathML

const mlName = (el: Element) => el.localName.toLowerCase().replace(/^\w+:/, '')
const mlKids = (el: Element) => Array.from(el.children).filter(c => !/^annotation/.test(mlName(c)))

function mlNode(el: Element): string {
  const kids = mlKids(el)
  const text = () => (el.textContent || '').trim()
  const at = (i: number) => (kids[i] ? tidy(mlNode(kids[i])) : '')
  const row = () => kids.map(mlNode).join('')
  switch (mlName(el)) {
    case 'mi': {
      const t = plainLetters(text())
      if (FUNCTIONS.test(t)) return `\\${t} `
      return /^[A-Za-z]{2,}$/.test(t) || (el.getAttribute('mathvariant') === 'normal' && /^[A-Za-z]$/.test(t)) ? `\\mathrm{${t}}` : charsToTex(t)
    }
    case 'mn': case 'mo': return charsToTex(text())
    case 'mtext': case 'ms': return text() ? texText(el.textContent || '') : ''
    case 'mspace': return ' '
    case 'mfrac': return `\\frac{${at(0)}}{${at(1)}}`
    case 'msqrt': return `\\sqrt{${tidy(row())}}`
    case 'mroot': return `\\sqrt[${at(1)}]{${at(0)}}`
    case 'msup': return raise(at(0), '', at(1))
    case 'msub': return raise(at(0), at(1), '')
    case 'msubsup': return raise(at(0), at(1), at(2))
    case 'mover': {
      const mark = (kids[1]?.textContent || '').trim()
      if (ACCENTS[mark]) return `${ACCENTS[mark]}{${at(0)}}`
      return /^\\(sum|prod|int)$/.test(at(0)) ? `${at(0)}\\limits^{${at(1)}}` : `\\overset{${at(1)}}{${at(0)}}`
    }
    case 'munder': return /^\\(lim|max|min|sup|inf|sum|prod)$/.test(at(0)) ? `${at(0)}_{${at(1)}}` : `\\underset{${at(1)}}{${at(0)}}`
    case 'munderover': return /^\\(sum|prod|int|oint|bigcup|bigcap)$/.test(at(0)) ? `${at(0)}\\limits_{${at(1)}}^{${at(2)}}` : `\\underset{${at(1)}}{\\overset{${at(2)}}{${at(0)}}}`
    case 'mfenced': {
      const inner = kids.map(k => tidy(mlNode(k))).join((el.getAttribute('separators') ?? ',').trim().charAt(0))
      return `\\left${fence(el.getAttribute('open') ?? '(')} ${inner} \\right${fence(el.getAttribute('close') ?? ')')} `
    }
    case 'mtable': return `\\begin{matrix}${kids.map(r => mlKids(r).map(c => tidy(mlNode(c))).join(' & ')).join(' \\\\ ')}\\end{matrix}`
    case 'menclose': return `\\boxed{${tidy(row())}}`
    case 'mphantom': case 'none': case 'mprescripts': return ''
    default: return kids.length ? row() : charsToTex(text())
  }
}

/** A <math> element as LaTeX: the LaTeX it carries with it when there is one, else read from its parts */
export function mathmlToTex(math: Element): string {
  const own = Array.from(math.getElementsByTagName('*')).find(e => mlName(e) === 'annotation' && /tex/i.test(e.getAttribute('encoding') || ''))
  // (Wikipedia wraps all of it in {\displaystyle ...})
  const tex = own?.textContent?.trim().replace(/^\{\\displaystyle\s+([\s\S]*)\}$/, '$1').trim()
  return tex || tidy(mlNode(math))
}
