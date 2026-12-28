/**
 * The wording two typed answers share, for showing them side by side (the own-work compare
 * window): every run of four or more words that is in both, the same way the server measures how
 * alike they are (Utils\AnswerIntegrity - case, punctuation and spacing don't count).
 */
export interface Piece {
  text: string
  shared: boolean
}

const norm = (w: string) => w.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '')

/** The text cut into words and the spaces/punctuation between them, each word with its plain form */
function tokens(text: string): { text: string; word: string }[] {
  return (text.match(/\S+|\s+/g) || []).map(t => ({ text: t, word: /\S/.test(t) ? norm(t) : '' }))
}

function runs(words: string[], n: number): Set<string> {
  const set = new Set<string>()
  for (let i = 0; i + n <= words.length; i++) set.add(words.slice(i, i + n).join(' '))
  return set
}

function mark(text: string, other: Set<string>, n: number): Piece[] {
  const toks = tokens(text)
  const wordAt = toks.map((t, i) => (t.word ? i : -1)).filter(i => i >= 0)
  const words = wordAt.map(i => toks[i].word)
  const shared = new Array(toks.length).fill(false)
  for (let i = 0; i + n <= words.length; i++) {
    if (other.has(words.slice(i, i + n).join(' '))) {
      // the run's words and the gaps between them
      for (let t = wordAt[i]; t <= wordAt[i + n - 1]; t++) shared[t] = true
    }
  }
  const out: Piece[] = []
  toks.forEach((t, i) => {
    const last = out[out.length - 1]
    if (last && last.shared === shared[i]) last.text += t.text
    else out.push({ text: t.text, shared: shared[i] })
  })
  return out
}

export function sharedWording(a: string, b: string, n = 4): { a: Piece[]; b: Piece[] } {
  const wa = tokens(a).filter(t => t.word).map(t => t.word)
  const wb = tokens(b).filter(t => t.word).map(t => t.word)
  return { a: mark(a, runs(wb, n), n), b: mark(b, runs(wa, n), n) }
}
