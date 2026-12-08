// FreeResponseAnswer.vue silently auto-uploads a starting document for every free-response
// question on mount (a copy of the teacher's starting doc, or a blank page) so the Write-mode
// canvas is always ready - this always gets a predictable placeholder filename, distinct from
// anything a real student upload would be named, so completion checks (progress dots, the submit
// confirmation) can tell the two apart without any new persisted flag.
const PLACEHOLDER_ATTACHMENT_NAME_PATTERNS = [/^Assignment file\./i, /^Blank canvas\.png$/i]

export function isPlaceholderAttachmentName(originalName?: string | null): boolean {
  if (!originalName) return true
  return PLACEHOLDER_ATTACHMENT_NAME_PATTERNS.some(re => re.test(originalName))
}

// A learner's handed-in photo is shown from its light copy (at most 1600 px on its long side, WebP,
// already turned the way people see it - the server makes it once, see App\Support\AnswerImages): a
// phone photo is about 4000 x 3000 px and several MB, too slow to download and draw at full size.
// Marks are kept as fractions of the picture, so they sit in the same place on the copy. Anything
// that isn't a learner's photo (a PDF, a teacher's file) keeps its own address.
export function answerImageView(url: string): string {
  if (!url || !/\/uploads\/assignment_submissions\/[^?#]+\.(jpe?g|png|webp)$/i.test(url)) return url
  return `${url}?v=view`
}

// The size to draw a photo's marking layers at: the photo's own shape, at most 1600 px on its long
// side (enough for any screen; a bigger canvas only costs memory)
export function fitDrawingSize(width: number, height: number, max = 1600): { width: number; height: number } {
  const scale = Math.min(1, max / Math.max(width || 1, height || 1))
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) }
}
