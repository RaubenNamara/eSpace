// An equation (LaTeX) as a picture. Equations are kept in notes and questions as pictures whose
// description is "Equation: <LaTeX>": they show the same everywhere (notes, papers, PDFs), and the
// Insert Equation box reads the description back to edit one.
export const EQUATION_ALT = 'Equation: '

// html2canvas finds where a line of writing stands by putting a tiny picture beside some text. The
// site's own styles make every picture a block, which put that one on a line of its own: all the
// letters were drawn too low and cut off. That one picture is kept in the line.
function keepBaseline() {
  if (document.getElementById('equation-baseline')) return
  const style = document.createElement('style')
  style.id = 'equation-baseline'
  style.textContent = 'img[src^="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP"] { display: inline !important; }'
  document.head.appendChild(style)
}

const libraries = () => Promise.all([import('katex'), import('html2canvas'), import('katex/dist/katex.min.css')])

/** Whether this LaTeX can be drawn */
export async function canDrawEquation(tex: string): Promise<boolean> {
  const [{ default: katex }] = await libraries()
  try {
    katex.renderToString(tex, { throwOnError: true, strict: false })
    return true
  } catch {
    return false
  }
}

/**
 * Draws it, dark on white whatever the page's theme; width and height are the size to show it at.
 * overlay: see-through and a little larger, to lie on a drawing.
 */
export async function drawEquation(tex: string, display = false, overlay = false): Promise<{ blob: Blob; width: number; height: number }> {
  const [{ default: katex }, { default: html2canvas }] = await libraries()
  const scale = overlay ? 2 : 3 // drawn larger than it is shown, so it stays sharp when zoomed or printed
  const background = overlay ? 'transparent' : '#ffffff'
  keepBaseline()
  const host = document.createElement('div')
  host.style.cssText = `position:fixed;left:-20000px;top:0;display:inline-block;width:max-content;padding:2px 3px;font-size:${overlay ? 16 : 14}px;line-height:1.2;color:#111827;background:${background};`
  host.innerHTML = katex.renderToString(`${display ? '\\displaystyle ' : ''}${tex}`, { throwOnError: true, strict: false, output: 'html' })
  document.body.appendChild(host)
  try {
    void host.offsetWidth // laid out: the browser now knows which maths fonts it needs
    await new Promise(r => setTimeout(r, 0))
    await document.fonts?.ready
    const canvas = await html2canvas(host, { backgroundColor: overlay ? null : background, scale, logging: false })
    const blob = await new Promise<Blob | null>(r => canvas.toBlob(r, 'image/png'))
    if (!blob) throw new Error('The equation could not be drawn')
    return { blob, width: Math.round(canvas.width / scale), height: Math.round(canvas.height / scale) }
  } finally {
    host.remove()
  }
}
