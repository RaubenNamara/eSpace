// A teacher's Word document (.docx) as eNote content: read in the browser with mammoth, its
// pictures uploaded like pictures added in the builder, and the HTML handed to the builder's
// editor, where the teacher edits it and the pages flow on as usual. Only when the school allows
// it (Admin > Settings, switched by the super admin): GET /teacher/enotes/word-import.
import axios from 'axios'

export const WORD_ACCEPT = '.docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document'
const MAX_DOCX = 30 * 1024 * 1024

/** Whether this school lets teachers start an eNote from a Word document */
export async function wordImportAllowed(): Promise<boolean> {
  try {
    const res = await axios.get('/api/teacher/enotes/word-import')
    return !!res.data?.data?.allowed
  } catch {
    return false
  }
}

/** Why a chosen file can't be used, or null */
export function wordFileProblem(file: File): string | null {
  if (!/\.docx$/i.test(file.name)) {
    return /\.doc$/i.test(file.name)
      ? 'That is an old Word file (.doc). Open it in Word, choose Save As, Word Document (.docx), then upload that.'
      : 'Choose a Word document (.docx).'
  }
  if (file.size > MAX_DOCX) return `"${file.name}" is too large (${(file.size / (1024 * 1024)).toFixed(1)}MB). Word documents must be under 30MB.`
  return null
}

const uploadPicture = async (blob: Blob, type: string): Promise<string> => {
  const ext = (type.split('/')[1] || 'png').replace('jpeg', 'jpg')
  const data = new FormData()
  data.append('upload', new File([blob], `word-picture.${ext}`, { type }))
  const res = await axios.post('/api/teacher/enotes/upload-image', data)
  const url: string = res.data?.url
  if (!url) throw new Error('No address for the picture')
  if (/^(https?:|data:|blob:)/i.test(url)) return url
  return import.meta.env.BASE_URL.replace(/\/$/, '') + (url.startsWith('/') ? url : `/${url}`)
}

export interface WordImport {
  html: string
  /** pictures that could not be brought in (drawings Word keeps in its own formats, failed uploads) */
  picturesLeftOut: number
  /** the server's reason, when a picture upload was refused */
  pictureProblem: string | null
}

// Word's own paragraph styles, as the builder's headings
const STYLE_MAP = [
  "p[style-name='Title'] => h1:fresh",
  "p[style-name='Subtitle'] => h2:fresh",
  "p[style-name='Heading 1'] => h2:fresh",
  "p[style-name='Heading 2'] => h3:fresh",
  "p[style-name='Heading 3'] => h4:fresh",
  "p[style-name='Heading 4'] => h4:fresh",
  "p[style-name='Quote'] => blockquote:fresh",
  "p[style-name='Intense Quote'] => blockquote:fresh"
]
const WEB_PICTURES = /^image\/(png|jpe?g|gif|webp)$/i

export async function readWordDocument(file: File): Promise<WordImport> {
  const problem = wordFileProblem(file)
  if (problem) throw new Error(problem)
  const mammoth = await import('mammoth')
  let picturesLeftOut = 0
  let pictureProblem: string | null = null
  const { value } = await mammoth.convertToHtml(
    { arrayBuffer: await file.arrayBuffer() },
    {
      styleMap: STYLE_MAP,
      convertImage: mammoth.images.imgElement(async (image: any) => {
        try {
          if (!WEB_PICTURES.test(image.contentType || '')) throw new Error('not a web picture')
          const bytes: ArrayBuffer = await image.read()
          return { src: await uploadPicture(new Blob([bytes], { type: image.contentType }), image.contentType) }
        } catch (error: any) {
          picturesLeftOut++
          pictureProblem = pictureProblem || error?.response?.data?.message || error?.response?.data?.error?.message || null
          return { src: '' }
        }
      })
    }
  )
  const html = tidy(value)
  if (!html.replace(/<[^>]+>/g, '').trim() && !/<img\s/i.test(html)) {
    throw new Error('That document has no writing in it that could be read.')
  }
  return { html, picturesLeftOut, pictureProblem }
}

// Pictures that were left out, empty paragraphs and Word's bookmark anchors go
function tidy(html: string): string {
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
  const root = doc.body.firstElementChild as HTMLElement
  root.querySelectorAll('img').forEach(img => { if (!img.getAttribute('src')) img.remove() })
  root.querySelectorAll('a[id^="_"]').forEach(a => { if (!a.getAttribute('href')) a.replaceWith(...Array.from(a.childNodes)) })
  root.querySelectorAll('p').forEach(p => { if (!p.textContent?.trim() && !p.querySelector('img')) p.remove() })
  return root.innerHTML
}

// The file chosen while creating a topic, waiting for the builder to open that topic
let pending: { topicId: number; file: File } | null = null
export const setPendingWordImport = (topicId: number, file: File) => { pending = { topicId, file } }
export const takePendingWordImport = (topicId: number): File | null => {
  if (!pending || pending.topicId !== topicId) return null
  const file = pending.file
  pending = null
  return file
}
