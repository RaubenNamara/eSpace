/** Reading aloud with the device's own voice: free, and most phones can do it without internet */

/** A page's HTML as sentences to speak, in order (headings and list items end where they end) */
export function sentencesOf(html: string): string[] {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  doc.querySelectorAll('script,style,svg,iframe,oembed,figure img').forEach(n => n.remove())
  doc.querySelectorAll('br,p,li,h1,h2,h3,h4,h5,h6,div,tr,figcaption,blockquote').forEach(n => n.after('\n'))
  doc.querySelectorAll('td,th').forEach(n => n.after(', '))
  return splitSentences(doc.body.textContent || '')
}

export function splitSentences(text: string): string[] {
  const out: string[] = []
  for (const raw of text.split('\n')) {
    const line = raw.replace(/\s+/g, ' ').replace(/(\s*,)+\s*$/, '').trim()
    if (!/[\p{L}\p{N}]/u.test(line)) continue
    // after . ! or ? followed by a space and a capital or number - not "e.g. a" or "3.5"
    for (const s of line.split(/(?<=[.!?]["')\]]?)\s+(?=["'(]?[\p{Lu}\p{N}])/u)) {
      // some phones stop in the middle of a very long one
      let rest = s.trim()
      while (rest.length > 220) {
        const cut = Math.max(rest.lastIndexOf(', ', 220), rest.lastIndexOf('; ', 220))
        const at = cut > 60 ? cut + 1 : rest.lastIndexOf(' ', 220) > 60 ? rest.lastIndexOf(' ', 220) : 220
        out.push(rest.slice(0, at).trim())
        rest = rest.slice(at).trim()
      }
      if (rest) out.push(rest)
    }
  }
  return out
}

/** An English voice: one on the device first (it needs no internet), and Ugandan, Kenyan or British first */
export function pickVoice(voices: SpeechSynthesisVoice[]): SpeechSynthesisVoice | null {
  const rank = (v: SpeechSynthesisVoice) => {
    const l = v.lang.replace('_', '-').toLowerCase()
    if (!l.startsWith('en')) return -1
    const place = ['en-ug', 'en-ke', 'en-gb', 'en-za', 'en-us'].indexOf(l)
    return (place < 0 ? 1 : 10 - place) + (v.localService ? 100 : 0)
  }
  return voices.filter(v => rank(v) >= 0).sort((a, b) => rank(b) - rank(a))[0] ?? null
}
