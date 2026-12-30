<template>
  <div ref="wrapperRef" class="ckeditor-wrapper" :class="{ 'toolbar-hidden': editorConfig && !showToolbar && !pageMode, 'page-mode': pageMode }">
    <div v-if="!editorConfig" class="flex items-center justify-center p-8 text-gray-500">
      <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mr-3"></div>
      <span>Loading editor...</span>
    </div>
    <template v-else>
      <button
        v-if="!pageMode"
        type="button"
        @click="showToolbar = !showToolbar"
        class="sm:hidden w-full flex items-center justify-center gap-1.5 px-3 py-1.5 mb-1 text-xs font-medium rounded-lg border border-gray-200 dark:border-gray-600 text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-700/50 hover:bg-gray-100 dark:hover:bg-gray-700"
      >
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path v-if="showToolbar" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
          <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
        </svg>
        {{ showToolbar ? 'Hide formatting tools' : 'Show formatting tools' }}
      </button>
      <Ckeditor
        :editor="editor"
        :config="editorConfig"
        :model-value="sanitizedModelValue"
        @update:model-value="emitUpdate"
        @ready="onReady"
        @focus="onFocus"
        @blur="onBlur"
        @error="onError"
      ></Ckeditor>
    </template>
    <!-- Insert Table... -->
    <Teleport to="body">
      <div v-if="tableDialog" class="fixed inset-0 z-[90] flex items-center justify-center bg-black/40 p-4" @click.self="tableDialog = null">
        <form class="w-full max-w-xs rounded-xl bg-white dark:bg-gray-800 shadow-2xl border border-gray-200 dark:border-gray-700 p-4 space-y-3" role="dialog" aria-modal="true" aria-labelledby="ins-table-title" @submit.prevent="insertTableFromDialog">
          <h2 id="ins-table-title" class="text-base font-semibold text-gray-900 dark:text-white">Insert Table</h2>
          <div class="grid grid-cols-2 gap-3">
            <label class="text-sm text-gray-700 dark:text-gray-200">Columns
              <input v-model.number="tableDialog.columns" type="number" min="1" max="30" class="mt-1 w-full px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900">
            </label>
            <label class="text-sm text-gray-700 dark:text-gray-200">Rows
              <input v-model.number="tableDialog.rows" type="number" min="1" max="100" class="mt-1 w-full px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900">
            </label>
          </div>
          <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200"><input v-model="tableDialog.header" type="checkbox" class="rounded"> First row is a header</label>
          <div class="flex justify-end gap-2 pt-1">
            <button type="button" class="px-3 py-1.5 rounded-lg text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700" @click="tableDialog = null">Cancel</button>
            <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-semibold bg-[#185abd] text-white hover:bg-[#1450a8]">OK</button>
          </div>
        </form>
      </div>
    </Teleport>
    <Teleport to="body">
      <MathEquationDialog
        v-if="equationDialogOpen"
        :initial-source="equationInitialSource"
        @close="closeEquationDialog"
        @insert="onEquationInsert"
      />
    </Teleport>
    <Teleport to="body">
      <div v-if="pasteProgress" class="fixed inset-0 z-[95] flex items-center justify-center bg-black/30 p-4" role="status">
        <div class="rounded-xl bg-white dark:bg-gray-800 shadow-2xl px-5 py-4 text-sm font-medium text-gray-800 dark:text-gray-100">
          Pasting pictures and equations<template v-if="pasteProgress.total">: {{ pasteProgress.done }} of {{ pasteProgress.total }}</template>…
        </div>
      </div>
    </Teleport>
    <div v-if="!pageMode && (wordCount > 0 || characterCount > 0)" class="word-count-footer">
      <span class="word-count-item">{{ wordCount }} words</span>
      <span class="word-count-item">{{ characterCount }} characters</span>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, toRaw, onMounted, onBeforeUnmount } from 'vue'
import { attachTableCornerResize } from '@/utils/tableCornerResize'
import { attachImageSideResize } from '@/utils/imageSideResize'
import { Ckeditor } from '@ckeditor/ckeditor5-vue'
import 'ckeditor5/ckeditor5.css'

// Editor foundation
import {
  ClassicEditor,
  DecoupledEditor,
  Essentials,
  Paragraph,
  Heading,
  Autoformat,
  SelectAll
} from 'ckeditor5'

// Text formatting
import {
  Bold,
  Italic,
  Underline,
  Strikethrough,
  Superscript,
  Subscript,
  Code,
  RemoveFormat
} from 'ckeditor5'

// Font tools
import {
  FontFamily,
  FontSize,
  FontColor,
  FontBackgroundColor,
  Highlight
} from 'ckeditor5'

// Paragraph formatting
import {
  Alignment,
  Indent,
  IndentBlock,
  HorizontalLine,
  BlockQuote
} from 'ckeditor5'

// Lists and links
import {
  Link,
  AutoLink,
  List,
  ListProperties,
  TodoList
} from 'ckeditor5'

// Images
import {
  Image,
  ImageBlock,
  ImageInline,
  ImageUpload,
  ImageInsert,
  ImageToolbar,
  ImageCaption,
  ImageStyle,
  ImageResize,
  ImageTextAlternative,
  LinkImage
} from 'ckeditor5'

// Tables
import {
  Table,
  TableToolbar,
  TableProperties,
  TableCellProperties,
  TableColumnResize,
  TableCaption
} from 'ckeditor5'

// Media and embedded content
import {
  MediaEmbed,
  HtmlEmbed,
  GeneralHtmlSupport
} from 'ckeditor5'

// Code and source tools
import {
  CodeBlock,
  SourceEditing
} from 'ckeditor5'

// Special writing tools
import {
  SpecialCharacters,
  SpecialCharactersEssentials
} from 'ckeditor5'

// Productivity
import {
  PasteFromOffice,
  WordCount
} from 'ckeditor5'

// UI building block for the custom "Insert Video" toolbar button (see InsertVideoPlugin below) -
// there's no built-in CKEditor video plugin, so this is hand-rolled the same lightweight way
// SimpleUploadAdapterPlugin below wires in its own custom behavior.
import { ButtonView, Command, createDropdown, addListToDropdown, UIModel, Collection, FindAndReplace, ShowBlocks } from 'ckeditor5'
import { useToastStore } from '@/stores/toast'
import { simEditorPreview } from '@/simulation/embed'
import MathEquationDialog from '@/components/common/MathEquationDialog.vue'
import { needsSmartPaste, pasteProblem, smartPaste, type Clip } from '@/utils/smartPaste'

const toast = useToastStore()

// SECURITY NOTE: Source Editing and HTML Embed can allow unsafe HTML.
// All saved editor HTML must be sanitized by the PHP backend (HtmlSanitizer class)
// before being stored or displayed to prevent XSS attacks.

// LICENSE NOTE: Using GPL license key. If the project does not meet GPL requirements,
// a commercial license key must be purchased from CKSource.
const LICENSE_KEY = 'GPL'

interface Props {
  modelValue: string
  placeholder?: string
  minHeight?: string
  readOnly?: boolean
  /** Word-like page editing (the eNote builder): the editable is just the page's writing, laid out
   *  by the page around it, and the ribbon is put in `toolbarTarget` instead of above it */
  pageMode?: boolean
  toolbarTarget?: HTMLElement | null
  /** Insert > Pages in the ribbon (page mode) */
  pageActions?: { blankPage: () => void; pageBreak: () => void; simulation?: () => void } | null
}

const props = withDefaults(defineProps<Props>(), {
  placeholder: 'Start typing...',
  minHeight: '400px',
  readOnly: false,
  pageMode: false,
  toolbarTarget: null,
  pageActions: null
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void
  (e: 'ready', editor: any): void
  (e: 'focus', event: any): void
  (e: 'blur', event: any): void
  (e: 'error', error: any): void
}>()

// Page mode: the toolbar is not part of the editor's own box (CKEditor's "document editor" set-up)
const editor = props.pageMode ? DecoupledEditor : ClassicEditor
const editorConfig = ref<any>(null)
const wrapperRef = ref<HTMLElement | null>(null)
const wordCount = ref(0)
const characterCount = ref(0)
// The full formatting toolbar has ~40 buttons and CKEditor's built-in overflow handling turns
// into a horizontally-scrollable strip on a phone-width screen - offer a way to collapse it
// entirely instead. The toggle button itself only shows below sm, but the collapsed state works
// at any width since a teacher on a small tablet may want the same relief.
const showToolbar = ref(true)

// Sanitize model value to prevent CKEditor parsing errors
const sanitizedModelValue = computed(() => {
  if (typeof props.modelValue !== 'string') {
    return ''
  }
  
  // Basic sanitization to remove potentially problematic HTML
  let sanitized = props.modelValue
  
  // Remove null/undefined content
  if (!sanitized) {
    return ''
  }
  
  // Ensure the content is valid HTML string
  try {
    // A missing value that was turned into text. Only the whole value: a page that merely has the
    // word in it ("null hypothesis", "the gradient is undefined") was emptied by this check
    if (sanitized === 'undefined' || sanitized === 'null') {
      return ''
    }
    
    // Remove XML declarations that might be added by backend sanitizer
    sanitized = sanitized.replace(/<\?xml[^>]*\?>/gi, '')
    sanitized = sanitized.replace(/<!DOCTYPE[^>]*>/gi, '')
    
    // Allow iframe and figure tags for media embeds
    // Don't strip out valid media content
  } catch (e) {
    return ''
  }
  
  return sanitized
})

class SimpleUploadAdapter {
  private loader: any
  private xhr: XMLHttpRequest | null = null

  constructor(loader: any) {
    this.loader = loader
  }

  upload() {
    return new Promise((resolve, reject) => {
      this.loader.file.then((file: File) => {

        // Reject an oversized file immediately instead of spending time uploading it only for
        // the backend to reject it after the fact (matches ENoteImageController's own caps).
        // GIFs get a tighter cap: they're never resized/compressed server-side (re-encoding
        // would kill the animation), so a GIF is stored exactly as uploaded.
        const MAX_UPLOAD_SIZE = 15 * 1024 * 1024
        const MAX_GIF_UPLOAD_SIZE = 5 * 1024 * 1024
        if (file.type === 'image/gif' && file.size > MAX_GIF_UPLOAD_SIZE) {
          reject(new Error(`"${file.name}" is too large (${(file.size / (1024 * 1024)).toFixed(1)}MB). GIFs must be under 5MB.`))
          return
        }
        if (file.size > MAX_UPLOAD_SIZE) {
          reject(new Error(`"${file.name}" is too large (${(file.size / (1024 * 1024)).toFixed(1)}MB). Images must be under 15MB.`))
          return
        }

        const data = new FormData()
        data.append('upload', file)

        this.xhr = new XMLHttpRequest()
        // This is a raw XMLHttpRequest (not the shared axios instance), so it doesn't inherit
        // main.ts's axios.defaults.baseURL. BASE_URL is '/' in both dev and production, so this
        // is just '/api/teacher/enotes/upload-image' - kept in case a future deployment ever
        // needs a subpath prefix again.
        const uploadUrl = import.meta.env.BASE_URL.replace(/\/$/, '') + '/api/teacher/enotes/upload-image'
        this.xhr.open('POST', uploadUrl, true)
        
        // Note: Backend uses session-based authentication, no token needed
        this.xhr.withCredentials = true
        
        this.xhr.responseType = 'json'

        this.xhr.upload.onprogress = (event) => {
          if (event.lengthComputable) {
            this.loader.uploadTotal = event.total
            this.loader.uploaded = event.loaded
          }
        }

        this.xhr.onload = () => {
          
          if (this.xhr?.status === 200) {
            const response = this.xhr.response
            if (response.url) {
              // The backend returns a root-relative path (e.g. '/uploads/enotes/xxx.png'),
              // relative to backend/public/ - not aware of the /eSpace/ subpath the app is
              // served under. Resolve it the same way resolveAssetUrl() does for every other
              // uploaded-file reference, so the <img src> baked into the saved content (and
              // shown immediately in the editor) is correct in both dev and production.
              const resolvedUrl = /^(https?:|data:|blob:)/i.test(response.url)
                ? response.url
                : import.meta.env.BASE_URL.replace(/\/$/, '') + (response.url.startsWith('/') ? response.url : `/${response.url}`)
              resolve({
                default: resolvedUrl
              })
            } else if (response.error) {
              console.error('Server returned error:', response.error)
              reject(new Error(response.error.message || 'Upload failed'))
            } else {
              console.error('Invalid response structure')
              reject(new Error('Invalid response from server'))
            }
          } else {
            console.error('Upload failed with status:', this.xhr?.status)
            // The backend sends a specific, actionable message on 400/413 (invalid type, file too
            // large for the server's own limit, etc.) - surfacing it instead of a bare status code
            // is the difference between a teacher knowing why an image failed and just assuming
            // "images are broken" for whatever format happened to be too big that time.
            const errorResponse = this.xhr?.response
            const serverMessage = errorResponse && typeof errorResponse === 'object' ? errorResponse.error?.message : null
            reject(new Error(serverMessage || `Upload failed with status ${this.xhr?.status}`))
          }
        }

        this.xhr.onerror = () => {
          console.error('Upload network error')
          reject(new Error('Network error during upload'))
        }

        this.xhr.onabort = () => {
          console.error('Upload aborted')
          reject(new Error('Upload aborted'))
        }

        this.xhr.send(data)
      }).catch((error: any) => {
        console.error('Error getting file from loader:', error)
        reject(error)
      })
    })
  }

  abort() {
    if (this.xhr) {
      this.xhr.abort()
    }
  }
}

// "Short video" limits (matches ENoteVideoController's own 20MB cap) - size is checked here
// before even reading the file, duration only after the browser has decoded its metadata, since
// there's no way to know a video's length without doing that first.
const MAX_VIDEO_SIZE = 20 * 1024 * 1024
const MAX_VIDEO_DURATION_SECONDS = 3 * 60

// Reads a video file's duration without uploading it, by handing it to a throwaway <video>
// element and waiting for the browser to decode just its metadata (not the whole file).
function readVideoDuration(file: File): Promise<number> {
  return new Promise((resolve, reject) => {
    const el = document.createElement('video')
    el.preload = 'metadata'
    const objectUrl = URL.createObjectURL(file)
    el.src = objectUrl
    el.onloadedmetadata = () => {
      URL.revokeObjectURL(objectUrl)
      resolve(el.duration)
    }
    el.onerror = () => {
      URL.revokeObjectURL(objectUrl)
      reject(new Error('Could not read this video file'))
    }
  })
}

function uploadVideoFile(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const data = new FormData()
    data.append('upload', file)

    const xhr = new XMLHttpRequest()
    const uploadUrl = import.meta.env.BASE_URL.replace(/\/$/, '') + '/api/teacher/enotes/upload-video'
    xhr.open('POST', uploadUrl, true)
    xhr.withCredentials = true
    xhr.responseType = 'json'

    xhr.onload = () => {
      if (xhr.status === 200 && xhr.response?.url) {
        const url = xhr.response.url as string
        const resolvedUrl = /^(https?:|data:|blob:)/i.test(url)
          ? url
          : import.meta.env.BASE_URL.replace(/\/$/, '') + (url.startsWith('/') ? url : `/${url}`)
        resolve(resolvedUrl)
      } else {
        reject(new Error(xhr.response?.error?.message || 'Video upload failed'))
      }
    }
    xhr.onerror = () => reject(new Error('Network error during video upload'))
    xhr.send(data)
  })
}

async function insertVideo(editor: any, file: File) {
  if (file.size > MAX_VIDEO_SIZE) {
    toast.error(`"${file.name}" is too large (${(file.size / (1024 * 1024)).toFixed(1)}MB). Videos must be under 20MB.`)
    return
  }

  let duration: number
  try {
    duration = await readVideoDuration(file)
  } catch {
    toast.error(`"${file.name}" doesn't look like a playable video file.`)
    return
  }
  if (duration > MAX_VIDEO_DURATION_SECONDS) {
    toast.error(`This video is ${Math.ceil(duration / 60)} minutes long. Videos must be 3 minutes or shorter.`)
    return
  }

  toast.info('Uploading video...')
  try {
    const url = await uploadVideoFile(file)
    const html = `<video src="${url}" controls preload="metadata" class="enote-video"></video>`
    const viewFragment = editor.data.processor.toView(html)
    const modelFragment = editor.data.toModel(viewFragment)
    editor.model.insertContent(modelFragment)
    toast.success('Video added')
  } catch (err: any) {
    toast.error(err?.message || 'Failed to upload video')
  }
}

// "Change case" (Aa), as in Word: UPPERCASE, lowercase, Sentence case, Capitalize Each Word,
// tOGGLE cASE on the selected text, keeping its formatting. CKEditor's own case change is a paid
// add-on, so it is done here: each piece of selected text is replaced by the changed text with the
// same attributes (bold, colour...).
const CASES: { key: string; label: string }[] = [
  { key: 'sentence', label: 'Sentence case.' },
  { key: 'lower', label: 'lowercase' },
  { key: 'upper', label: 'UPPERCASE' },
  { key: 'title', label: 'Capitalize Each Word' },
  { key: 'toggle', label: 'tOGGLE cASE' }
]
const changeCaseText = (text: string, how: string): string => {
  if (how === 'upper') return text.toUpperCase()
  if (how === 'lower') return text.toLowerCase()
  if (how === 'toggle') return Array.from(text).map(c => (c === c.toUpperCase() ? c.toLowerCase() : c.toUpperCase())).join('')
  if (how === 'title') return text.toLowerCase().replace(/(^|[^\p{L}\p{N}'’])(\p{L})/gu, (_m, a, l) => a + l.toUpperCase())
  // sentence: lower, then a capital at the start and after . ! ? or a new paragraph (a line break)
  return text.toLowerCase().replace(/(^\s*|[.!?]\s+|\n\s*)(\p{L})/gu, (_m, a, l) => a + l.toUpperCase())
}
/**
 * No paragraph indented to the left of the page. Text pasted from Word often carries a negative
 * left indent (Word's hanging indents for list-like paragraphs, "margin-left:-0.25in"), and the
 * indent feature keeps it - so the whole paragraph sat past the left edge and its first letters
 * were hidden behind the margin. A negative indent is removed as it comes in, and from notes
 * saved with one the moment they are opened.
 */
class NoNegativeIndentPlugin {
  constructor(editor: any) {
    editor.model.document.registerPostFixer((writer: any) => {
      let changed = false
      const root = editor.model.document.getRoot()
      if (!root) return false
      for (const { item } of editor.model.createRangeIn(root)) {
        if (!item.is('element')) continue
        const indent = item.getAttribute('blockIndent')
        if (typeof indent === 'string' && indent.trim().startsWith('-')) {
          writer.removeAttribute('blockIndent', item)
          changed = true
        }
      }
      return changed
    })
  }
}

class CaseChangePlugin {
  constructor(editor: any) {
    const apply = (how: string) => {
      const model = editor.model
      const selection = model.document.selection
      model.change((writer: any) => {
        // nothing selected: the word the cursor is in, as Word does
        let targets: any[] = Array.from(selection.getRanges())
        if (selection.isCollapsed) {
          const pos = selection.getFirstPosition()
          const block = pos.parent
          let text = ''
          for (const child of block.getChildren()) text += child.is('$text') ? child.data : '\u0000'
          const isWord = (c: string | undefined) => !!c && /[\p{L}\p{N}'’]/u.test(c)
          let a = pos.offset
          let z = pos.offset
          while (a > 0 && isWord(text[a - 1])) a--
          while (z < text.length && isWord(text[z])) z++
          if (a === z) return
          targets = [writer.createRange(writer.createPositionAt(block, a), writer.createPositionAt(block, z))]
        }
        // every piece of text in the selection, in order; paragraphs joined by a line break so a sentence
        // starts with each one
        const pieces: { start: any; end: any; data: string; attrs: any[] }[] = []
        let lastParent: any = null
        let joined = ''
        for (const range of targets) {
          for (const v of range.getWalker({ singleCharacters: false })) {
            if (v.type !== 'text') continue
            const item = v.item
            if (lastParent && item.parent !== lastParent) joined += '\n'
            lastParent = item.parent
            pieces.push({ start: v.previousPosition, end: v.nextPosition, data: item.data, attrs: Array.from(item.getAttributes()) })
            joined += item.data
          }
        }
        if (!pieces.length) return
        // changed all at once (sentences run across bold words...); one piece at a time if the
        // length changed (e.g. a letter that becomes two)
        const changed = changeCaseText(joined, how)
        const sameLength = changed.length === joined.length
        let at = 0
        const out: string[] = []
        pieces.forEach((p, i) => {
          if (i > 0 && joined[at] === '\n') at++
          out.push(sameLength ? changed.slice(at, at + p.data.length) : changeCaseText(p.data, how))
          at += p.data.length
        })
        const ranges = selection.isCollapsed ? [] : targets.map((r: any) => writer.createRange(r.start, r.end))
        for (let i = pieces.length - 1; i >= 0; i--) {
          const p = pieces[i]
          if (out[i] === p.data) continue
          writer.remove(writer.createRange(p.start, p.end))
          writer.insertText(out[i], Object.fromEntries(p.attrs), p.start)
        }
        if (sameLength && ranges.length) writer.setSelection(ranges)
      })
    }
    // a command, so it can be repeated on every page of an eNote (utils/enoteAllPages.ts)
    class CaseCommand extends Command {
      refresh() { this.isEnabled = true }
      execute(options: { how: string }) { apply(options.how) }
    }
    editor.commands.add('changeCase', new CaseCommand(editor))
    editor.ui.componentFactory.add('changeCase', (locale: any) => {
      const dropdown = createDropdown(locale)
      dropdown.buttonView.set({
        label: 'Change case (select text, or put the cursor in a word)',
        tooltip: true,
        withText: false,
        icon: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M5.6 4h1.8l4 11H9.5l-1-2.9H4.4L3.4 15H1.6l4-11zm-.7 6.6h3.1L6.5 6.1 4.9 10.6zM15.3 7.6c1.9 0 2.9.9 2.9 2.6V15h-1.6v-1c-.4.7-1.2 1.2-2.3 1.2-1.4 0-2.4-.8-2.4-2.1 0-1.4 1-2.1 3-2.2l1.6-.1v-.5c0-.8-.5-1.3-1.4-1.3-.8 0-1.3.3-1.5.9h-1.5c.2-1.4 1.4-2.3 3.2-2.3zm1.3 4.2-1.4.1c-1 .1-1.6.5-1.6 1.1 0 .6.5 1 1.3 1 .9 0 1.7-.6 1.7-1.5v-.7z"/></svg>'
      })
      const items = new Collection<any>()
      CASES.forEach(c => items.add({ type: 'button', model: new UIModel({ label: c.label, withText: true, commandValue: c.key }) }))
      addListToDropdown(dropdown, items as any)
      dropdown.on('execute', (evt: any) => {
        editor.execute('changeCase', { how: evt.source.commandValue })
        editor.editing.view.focus()
      })
      // always usable (with nothing selected it changes the word the cursor is in); not when read-only
      const sync = () => { dropdown.isEnabled = !editor.isReadOnly }
      editor.model.document.selection.on('change:range', sync)
      editor.on('change:isReadOnly', sync)
      sync()
      return dropdown
    })
  }

  static get pluginName() {
    return 'CaseChange'
  }
}

// Cut, Copy and Paste buttons for the ribbon's Clipboard group. Cut and copy go through the
// editor's own clipboard handling (the browser's cut/copy on the selection); paste reads the
// clipboard when the browser allows it, else says to press Ctrl+V.
const CLIP_ICONS: Record<string, string> = {
  cut: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M6 3l4 6.5L14 3h1.8l-4.8 7.8 1.7 2.7a3 3 0 1 1-1.3.9L10 12.3l-1.4 2.1a3 3 0 1 1-1.3-.9L9 10.8 4.2 3H6zm-.5 11.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm9 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>',
  copy: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M7 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 1.5a.5.5 0 0 0-.5.5v9a.5.5 0 0 0 .5.5h8a.5.5 0 0 0 .5-.5V4a.5.5 0 0 0-.5-.5H7zM3 6.5V16a2 2 0 0 0 2 2h7v-1.5H5a.5.5 0 0 1-.5-.5V6.5H3z"/></svg>',
  paste: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M7.5 1.5h5a1 1 0 0 1 1 1V3H15a2 2 0 0 1 2 2v3h-1.5V5a.5.5 0 0 0-.5-.5h-1.5v.5a1 1 0 0 1-1 1h-5a1 1 0 0 1-1-1v-.5H5a.5.5 0 0 0-.5.5v11a.5.5 0 0 0 .5.5h3V18H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h1.5v-.5a1 1 0 0 1 1-1zM8 3v1.5h4V3H8zm2 6h7a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1h-7a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1zm.5 1.5v6h6v-6h-6z"/></svg>'
}

// Hands content to the editor as if it had just been pasted, so it goes through the same steps
// (Word clean-up and the rest) as Ctrl+V. `ready`: its pictures and equations are already dealt with.
function firePaste(editor: any, clip: Clip, ready = false) {
  const kinds: Record<string, string> = { 'text/html': clip.html, 'text/plain': clip.text, 'text/rtf': clip.rtf }
  editor.editing.view.document.fire('clipboardInput', {
    dataTransfer: {
      files: clip.files,
      types: Object.keys(kinds).filter(k => kinds[k]),
      getData: (type: string) => kinds[type] || ''
    },
    content: clip.html || clip.text.split(/\r?\n/).map(l => `<p>${l.replace(/&/g, '&amp;').replace(/</g, '&lt;')}</p>`).join(''),
    method: 'paste',
    targetRanges: null,
    smartPasteReady: ready,
    preventDefault: () => {},
    stopPropagation: () => {}
  })
}

// Pictures and equations copied from Word, web pages and AI chats: uploaded and drawn first
// (utils/smartPaste.ts), then the finished content goes in. The editor takes no typing or page
// change meanwhile, so it lands where the teacher pasted it.
const pasteProgress = ref<{ done: number; total: number } | null>(null)

const uploadPasted = async (file: File): Promise<string> => {
  const refuse = (message: string) => Object.assign(new Error(message), { fromServer: true })
  if (file.size > 15 * 1024 * 1024) throw refuse('a picture is over 15MB')
  const data = new FormData()
  data.append('upload', file)
  let response: Response
  try {
    response = await fetch(import.meta.env.BASE_URL.replace(/\/$/, '') + '/api/teacher/enotes/upload-image', {
      method: 'POST', credentials: 'include', body: data, signal: AbortSignal.timeout(120000)
    })
  } catch {
    throw refuse('check your internet connection')
  }
  const result = await response.json().catch(() => null)
  if (!response.ok || typeof result?.url !== 'string') throw refuse(result?.error?.message || result?.message || `the server answered ${response.status}`)
  return /^https?:/i.test(result.url) ? result.url : import.meta.env.BASE_URL.replace(/\/$/, '') + (result.url.startsWith('/') ? result.url : `/${result.url}`)
}

class SmartPastePlugin {
  constructor(editor: any) {
    editor.editing.view.document.on('clipboardInput', (evt: any, data: any) => {
      if (data.smartPasteReady || data.method !== 'paste' || editor.isReadOnly) return
      if (editor.model.document.selection.getFirstPosition()?.parent?.name === 'codeBlock') return
      const from = data.dataTransfer
      const clip: Clip = {
        html: from.getData('text/html') || '',
        text: from.getData('text/plain') || '',
        rtf: from.getData('text/rtf') || '',
        files: Array.from(from.files || []) as File[]
      }
      if (!needsSmartPaste(clip)) return
      evt.stop()
      void this.run(editor, clip)
    }, { priority: 'high' })
  }

  async run(editor: any, clip: Clip) {
    const lock = 'smart-paste'
    editor.enableReadOnlyMode(lock)
    pasteProgress.value = { done: 0, total: 0 }
    try {
      const result = await smartPaste(clip, uploadPasted, (done, total) => { pasteProgress.value = { done, total } })
      if (editor.state === 'destroyed') return
      editor.disableReadOnlyMode(lock)
      editor.editing.view.focus()
      if (result.html.trim()) firePaste(editor, { html: result.html, text: '', rtf: '', files: [] }, true)
      const problem = pasteProblem(result)
      if (problem) toast.warning(problem, 12000)
    } catch (error) {
      console.error('Paste failed:', error)
      if (editor.state === 'destroyed') return
      // the writing at least, as the editor would have taken it
      editor.disableReadOnlyMode(lock)
      firePaste(editor, clip, true)
      toast.warning('Check what you pasted: some pictures or equations may be missing.', 12000)
    } finally {
      pasteProgress.value = null
    }
  }

  static get pluginName() {
    return 'SmartPaste'
  }
}

class ClipboardButtonsPlugin {
  constructor(editor: any) {
    const add = (name: string, label: string, run: () => void) => {
      editor.ui.componentFactory.add(name, (locale: any) => {
        const button = new ButtonView(locale)
        button.set({ label, icon: CLIP_ICONS[name], tooltip: true })
        button.on('execute', run)
        const sync = () => { button.isEnabled = !editor.isReadOnly && (name === 'paste' || !editor.model.document.selection.isCollapsed) }
        editor.model.document.selection.on('change:range', sync)
        editor.on('change:isReadOnly', sync)
        sync()
        return button
      })
    }
    const native = (cmd: 'cut' | 'copy') => {
      editor.editing.view.focus()
      try {
        if (!document.execCommand(cmd)) throw new Error('refused')
      } catch {
        toast.info(`Press Ctrl+${cmd === 'cut' ? 'X' : 'C'} to ${cmd} - this browser doesn't allow the button.`)
      }
    }
    add('cut', 'Cut (Ctrl+X)', () => native('cut'))
    add('copy', 'Copy (Ctrl+C)', () => native('copy'))
    add('paste', 'Paste (Ctrl+V)', async () => {
      editor.editing.view.focus()
      try {
        let html = ''
        let text = ''
        const files: File[] = []
        if ((navigator.clipboard as any)?.read) {
          for (const item of await navigator.clipboard.read()) {
            if (item.types.includes('text/html')) html = await (await item.getType('text/html')).text()
            if (item.types.includes('text/plain')) text = await (await item.getType('text/plain')).text()
            const picture = item.types.find(t => t.startsWith('image/'))
            if (picture) files.push(new File([await item.getType(picture)], 'pasted', { type: picture }))
          }
        } else {
          text = await navigator.clipboard.readText()
        }
        if (!html && !text && !files.length) return
        // A browser gives a button only part of what Word copied: not its pictures or equations
        if (/src="?file:/i.test(html)) {
          toast.info('Press Ctrl+V to paste this, so that its pictures and equations come too.')
          return
        }
        firePaste(editor, { html, text, rtf: '', files })
      } catch {
        toast.info('Press Ctrl+V to paste - this browser doesn\'t let the button read the clipboard.')
      }
    })
  }

  static get pluginName() {
    return 'ClipboardButtons'
  }
}

// "Position" (Insert > Arrange): where the selected picture, video, online media or table sits - in
// line with the text, on the left or right with the text wrapping round it, centred on its own line,
// or side by side with the next one (two or more set "Side by side" one after another share a row).
// A picture uses CKEditor's image styles; a video, online media or table gets a class (media-left,
// media-row ...) through the General HTML Support plugin. The page that shows the content draws the
// classes (assets/style.css "Placed media"), so learners see them placed as the teacher did.
const POSITIONS = [
  { key: 'inline', label: 'In line with text', image: 'inline' },
  { key: 'left', label: 'Left, text wraps around', image: 'alignLeft' },
  { key: 'center', label: 'Centre, on its own line', image: 'alignCenter' },
  { key: 'right', label: 'Right, text wraps around', image: 'alignRight' },
  { key: 'row', label: 'Side by side (in a row)', image: 'sideBySide' }
]
const MEDIA_CLASSES = ['media-left', 'media-center', 'media-right', 'media-row']
const SIDE_BY_SIDE_ICON = '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M2 4h7.25v12H2V4zm1.5 1.5v9h4.25v-9H3.5zM10.75 4H18v12h-7.25V4zm1.5 1.5v9h4.25v-9h-4.25z"/></svg>'
class ObjectPositionPlugin {
  constructor(editor: any) {
    // General HTML Support writes an online media's position class into the saved HTML only; show
    // it in the editor too, so the teacher sees the media move as it will for learners
    editor.conversion.for('editingDowncast').add((dispatcher: any) => {
      const showPosition = (_evt: any, data: any, api: any) => {
        const view = api.mapper.toViewElement(data.item)
        if (!view) return
        const old: string[] = (data.attributeOldValue?.classes || []).filter((c: string) => MEDIA_CLASSES.includes(c))
        const now: string[] = (data.attributeNewValue?.classes || []).filter((c: string) => MEDIA_CLASSES.includes(c))
        old.forEach(c => api.writer.removeClass(c, view))
        now.forEach(c => api.writer.addClass(c, view))
        // the size given with the side handles (utils/imageSideResize.ts): online media only, a
        // table's size is the table's own
        if (data.item.name !== 'media') return
        for (const prop of ['width', 'height', 'aspect-ratio']) {
          const v = data.attributeNewValue?.styles?.[prop]
          if (v) api.writer.setStyle(prop, v, view)
          else if (data.attributeOldValue?.styles?.[prop]) api.writer.removeStyle(prop, view)
        }
      }
      // An uploaded video sized with the side handles (utils/imageSideResize.ts) saves its width as a
      // share of the line on the <video>; in the editor the video sits in a widget (an inline-block
      // span) inside the line, so the widget takes that width and the video fills it
      dispatcher.on('insert:htmlVideo', (_evt: any, data: any, api: any) => {
        const width = data.item.getAttribute('htmlVideoAttributes')?.styles?.width
        const view = api.mapper.toViewElement(data.item)
        if (!width || !view) return
        api.writer.setStyle('width', width, view)
        for (const child of view.getChildren()) {
          if (child.is('element', 'video')) api.writer.setStyle('width', '100%', child)
        }
      }, { priority: 'low' })
      dispatcher.on('attribute:htmlFigureAttributes:media', showPosition, { priority: 'low' })
      dispatcher.on('attribute:htmlFigureAttributes:table', showPosition, { priority: 'low' })
    })
    const place = (key: string) => {
      const model = editor.model
      const el = model.document.selection.getSelectedElement()
      const pos = POSITIONS.find(p => p.key === key)!
      if (el && (el.name === 'imageBlock' || el.name === 'imageInline')) {
        editor.execute('imageStyle', { value: pos.image })
      } else if (el && (el.name === 'htmlVideo' || el.name === 'media' || el.name === 'table')) {
        const ghs = editor.plugins.get('GeneralHtmlSupport')
        const viewName = el.name === 'htmlVideo' ? 'video' : 'figure'
        model.change(() => {
          ghs.removeModelHtmlClass(viewName, MEDIA_CLASSES, el)
          if (key !== 'inline') ghs.addModelHtmlClass(viewName, `media-${key}`, el)
        })
      } else {
        toast.info('Click a picture, video, online media or table first, then choose its position.')
        return
      }
      editor.editing.view.focus()
    }
    editor.ui.componentFactory.add('objectPosition', (locale: any) => {
      const dropdown = createDropdown(locale)
      dropdown.buttonView.set({
        label: 'Position',
        tooltip: 'Position the selected picture, video, media or table',
        withText: false,
        icon: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M2 3h16v1.5H2V3zm0 12.5h16V17H2v-1.5zM2 6.5h7v7H2v-7zm1.5 1.5v4h4V8h-4zM11 7h7v1.5h-7V7zm0 2.75h7v1.5h-7v-1.5zm0 2.75h7V14h-7v-1.5z"/></svg>'
      })
      const items = new Collection<any>()
      POSITIONS.forEach(p => items.add({ type: 'button', model: new UIModel({ label: p.label, withText: true, commandValue: p.key }) }))
      addListToDropdown(dropdown, items as any)
      dropdown.on('execute', (evt: any) => place(evt.source.commandValue))
      const sync = () => { dropdown.isEnabled = !editor.isReadOnly }
      editor.on('change:isReadOnly', sync)
      sync()
      return dropdown
    })
  }

  static get pluginName() {
    return 'ObjectPosition'
  }
}

// The toolbar laid out like Word's ribbon: tabs (Home, Insert, View), each with named groups.
// A group has big buttons (an icon with its name under it, like Word's Paste or Table) and then
// rows of small ones ('-' starts the next row). Shared by every page that uses this editor.
interface RibbonGroup { tab: string; label: string; big?: string[]; items: string[] }
const RIBBON_TABS = [{ key: 'home', label: 'Home' }, { key: 'insert', label: 'Insert' }, { key: 'view', label: 'View' }]
const RIBBON_GROUPS: RibbonGroup[] = [
  { tab: 'home', label: 'Clipboard', big: ['paste'], items: ['cut', 'copy', '-', 'undo', 'redo'] },
  { tab: 'home', label: 'Font', items: ['fontFamily', 'fontSize', 'changeCase', 'removeFormat', '-', 'bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', 'highlight', 'fontColor', 'fontBackgroundColor'] },
  { tab: 'home', label: 'Paragraph', items: ['bulletedList', 'numberedList', 'todoList', 'outdent', 'indent', '-', 'alignment', 'blockQuote', 'horizontalLine'] },
  { tab: 'home', label: 'Styles', items: ['heading'] },
  { tab: 'home', label: 'Editing', big: ['findAndReplace'], items: ['selectAll'] },
  { tab: 'insert', label: 'Tables', big: ['insertTable'], items: [] },
  { tab: 'insert', label: 'Illustrations', big: ['uploadImage'], items: [] },
  { tab: 'insert', label: 'Media', big: ['insertVideo', 'mediaEmbed'], items: [] },
  { tab: 'insert', label: 'Links', big: ['link'], items: [] },
  { tab: 'insert', label: 'Symbols', big: ['specialCharacters', 'insertEquation'], items: ['horizontalLine'] },
  { tab: 'insert', label: 'Arrange', big: ['objectPosition'], items: [] },
  { tab: 'insert', label: 'Code', items: ['codeBlock', 'code', '-', 'htmlEmbed'] },
  { tab: 'view', label: 'Show', big: ['showBlocks', 'sourceEditing'], items: [] }
]
// the name under a big button
const RIBBON_BIG_LABELS: Record<string, string> = {
  paste: 'Paste', findAndReplace: 'Find & Replace', insertTable: 'Table', uploadImage: 'Picture', insertVideo: 'Video',
  mediaEmbed: 'Media', link: 'Link', objectPosition: 'Position', specialCharacters: 'Symbol', insertEquation: 'Equation', showBlocks: 'Show Blocks', sourceEditing: 'Source'
}
// Page mode (the eNote builder): Insert > Pages, as in Word
const PAGE_GROUP: RibbonGroup = { tab: 'insert', label: 'Pages', big: ['enoteBlankPage', 'enotePageBreak'], items: [] }
// ... and Insert > Simulation (a Simulation Studio simulation placed on this page)
const SIM_GROUP: RibbonGroup = { tab: 'insert', label: 'Interactive', big: ['enoteSimulation'], items: [] }
RIBBON_BIG_LABELS.enoteSimulation = 'Simulation'
RIBBON_BIG_LABELS.enoteBlankPage = 'Blank Page'
RIBBON_BIG_LABELS.enotePageBreak = 'Page Break'
const ribbonGroups = (pageMode: boolean): RibbonGroup[] => {
  if (!pageMode) return RIBBON_GROUPS
  const at = RIBBON_GROUPS.findIndex(g => g.tab === 'insert')
  const media = RIBBON_GROUPS.findIndex(g => g.label === 'Media')
  const rest = [...RIBBON_GROUPS.slice(at, media + 1), SIM_GROUP, ...RIBBON_GROUPS.slice(media + 1)]
  return [...RIBBON_GROUPS.slice(0, at), PAGE_GROUP, ...rest]
}
// toolbar config items: each group's big then small buttons, groups split by separators
const ribbonItems = (groups: RibbonGroup[] = RIBBON_GROUPS) => groups.flatMap((g, i) => {
  const own = [...(g.big || []), ...(g.items.length && g.big?.length ? ['-'] : []), ...g.items]
  return i ? ['|', ...own] : own
})
// After the editor is made: CKEditor's toolbar (one flat strip, in ribbonItems() order) is laid
// out as the ribbon - the buttons are still CKEditor's own, with their own drop-downs.
// More in the Table drop-down, as Word's: "Insert Table..." (a box for any size, with or without a
// header row) and a few ready-made tables
const QUICK_TABLES = [
  { label: 'Table with a header row (3 columns)', rows: 4, columns: 3, headingRows: 1 },
  { label: 'Two-column list', rows: 5, columns: 2, headingRows: 0 },
  { label: 'Marking grid (5 columns, header row)', rows: 6, columns: 5, headingRows: 1 }
]
const extendTableDropdown = (editor: any, dropdown: any, openTableDialog: () => void) => {
  dropdown.on('change:isOpen', () => {
    if (!dropdown.isOpen) return
    const panel = dropdown.panelView?.element as HTMLElement | undefined
    if (!panel || panel.querySelector('.ck-table-more')) return
    const more = panel.appendChild(document.createElement('div'))
    more.className = 'ck-table-more'
    const add = (label: string, cls: string, run: () => void) => {
      const btn = more.appendChild(document.createElement('button'))
      btn.type = 'button'
      btn.className = `ck-table-more__item ${cls}`
      btn.textContent = label
      btn.addEventListener('mousedown', ev => ev.preventDefault())
      btn.addEventListener('click', () => { dropdown.isOpen = false; run() })
    }
    add('Insert Table...', 'is-dialog', openTableDialog)
    const head = more.appendChild(document.createElement('p'))
    head.className = 'ck-table-more__head'
    head.textContent = 'Quick Tables'
    QUICK_TABLES.forEach(t => add(t.label, 'is-quick', () => {
      editor.execute('insertTable', { rows: t.rows, columns: t.columns, headingRows: t.headingRows })
      editor.editing.view.focus()
    }))
  })
}

const buildRibbon = (editor: any, openTableDialog: () => void = () => {}, groupsIn: RibbonGroup[] = RIBBON_GROUPS) => {
  const toolbarEl = editor.ui.view.toolbar?.element as HTMLElement | undefined
  const itemsEl = toolbarEl?.querySelector('.ck-toolbar__items') as HTMLElement | null
  if (!toolbarEl || !itemsEl || toolbarEl.classList.contains('ck-ribbon')) return
  const tokens = ribbonItems(groupsIn)
  const children = Array.from(itemsEl.children) as HTMLElement[]
  // every item must have been made (an unknown name is left out by CKEditor), or the plain strip stays
  if (children.length !== tokens.length) { console.warn('Ribbon layout skipped: toolbar items differ'); return }
  toolbarEl.classList.add('ck-ribbon')

  const groups: HTMLElement[] = []
  let gi = 0
  let ti = 0
  for (const group of groupsIn) {
    const el = document.createElement('div')
    el.className = 'ck-ribbon-group'
    el.dataset.tab = group.tab
    el.setAttribute('role', 'group')
    el.setAttribute('aria-label', group.label)
    const body = el.appendChild(document.createElement('div'))
    body.className = 'ck-ribbon-group__body'
    const bigs = body.appendChild(document.createElement('div'))
    bigs.className = 'ck-ribbon-bigs'
    const rows = body.appendChild(document.createElement('div'))
    rows.className = 'ck-ribbon-rows'
    let row = rows.appendChild(document.createElement('div'))
    row.className = 'ck-ribbon-row'
    const name = el.appendChild(document.createElement('div'))
    name.className = 'ck-ribbon-group__label'
    name.textContent = group.label
    // this group's tokens, up to the next separator
    while (ti < tokens.length && tokens[ti] !== '|') {
      const token = tokens[ti]
      const child = children[ti]
      if (token === '-') {
        child.style.display = 'none'
        rows.appendChild(child)
        if (row.childElementCount) { row = rows.appendChild(document.createElement('div')); row.className = 'ck-ribbon-row' }
      } else if (group.big?.includes(token)) {
        // in a wrapper of our own: CKEditor rewrites a button's classes whenever its state changes
        // (e.g. Table is disabled inside a table), which would wipe a class put on the button
        const wrap = bigs.appendChild(document.createElement('span'))
        wrap.className = `ck-ribbon-big-wrap${child.classList.contains('ck-dropdown') ? ' is-dropdown' : ''}`
        wrap.dataset.ribbonLabel = RIBBON_BIG_LABELS[token] || ''
        wrap.appendChild(child)
      } else {
        row.appendChild(child)
      }
      ti++
    }
    if (!bigs.childElementCount) bigs.remove()
    if (!rows.querySelector('.ck-ribbon-row > *')) rows.remove()
    if (ti < tokens.length) { children[ti].style.display = 'none'; el.appendChild(children[ti]); ti++ }
    groups.push(el)
    gi++
  }
  groups.forEach(g => itemsEl.appendChild(g))

  // the tabs: one shows its groups; picking one keeps the cursor where it was in the text
  const tabs = document.createElement('div')
  tabs.className = 'ck-ribbon-tabs'
  tabs.setAttribute('role', 'tablist')
  const show = (key: string) => {
    groups.forEach(g => { g.hidden = g.dataset.tab !== key })
    tabs.querySelectorAll('button').forEach(t => {
      const on = (t as HTMLElement).dataset.tab === key
      t.classList.toggle('is-on', on)
      t.setAttribute('aria-selected', String(on))
    })
  }
  for (const t of RIBBON_TABS) {
    const btn = tabs.appendChild(document.createElement('button'))
    btn.type = 'button'
    btn.className = 'ck-ribbon-tab'
    btn.dataset.tab = t.key
    btn.setAttribute('role', 'tab')
    btn.textContent = t.label
    btn.addEventListener('mousedown', ev => ev.preventDefault())
    btn.addEventListener('click', () => show(t.key))
  }
  toolbarEl.insertBefore(tabs, toolbarEl.firstChild)
  show('home')
  // the toolbar's views come in the same order as the tokens
  const tableAt = tokens.indexOf('insertTable')
  const tableDropdown = tableAt >= 0 ? editor.ui.view.toolbar.items.get(tableAt) : null
  if (tableDropdown?.panelView) extendTableDropdown(editor, tableDropdown, openTableDialog)
}

// Insert > Pages (page mode): a blank page after this one, or a page break at the cursor (Ctrl+Enter)
// - what they do is the builder's (the pageActions prop; not passed through the editor's config,
// which copies its values and would lose the functions)
type PageActions = { blankPage: () => void; pageBreak: () => void; simulation?: () => void }
const pageActionsPlugin = (getActions: () => PageActions | null) => class PageActionsPlugin {
  constructor(editor: any) {
    const actions = () => getActions() ?? undefined
    const add = (name: string, label: string, icon: string, run: (a: PageActions) => void, keystroke?: string) => {
      editor.ui.componentFactory.add(name, (locale: any) => {
        const button = new ButtonView(locale)
        button.set({ label, icon, tooltip: true, withText: false, keystroke })
        button.on('execute', () => { const a = actions(); if (a) run(a) })
        return button
      })
    }
    add('enoteBlankPage', 'Blank page after this page', '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M5 2h7l4 4v12H5z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M12 2v4h4" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M10.5 9v6M7.5 12h6" stroke="currentColor" stroke-width="1.4"/></svg>', a => a.blankPage())
    // (Ctrl+Enter itself is caught by the builder's own key handling)
    add('enotePageBreak', 'Page break: start a new page here', '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M5 1v5h10V1M5 19v-5h10v5" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M2 10h3M7 10h2M11 10h2M15 10h3" stroke="currentColor" stroke-width="1.4"/></svg>', a => a.pageBreak(), 'Ctrl+Enter')
    add('enoteSimulation', 'Insert Simulation: a working simulation from your Simulation Studio, on this page', '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><rect x="2" y="3" width="16" height="11" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M10 3v3" stroke="currentColor" stroke-width="1.4"/><circle cx="13" cy="10" r="1.8" fill="currentColor"/><path d="M10 6l3 4" stroke="currentColor" stroke-width="1.2"/><path d="M6 17h8" stroke="currentColor" stroke-width="1.4"/></svg>', a => a.simulation?.())
  }

  static get pluginName() {
    return 'EnotePageActions'
  }
}

class InsertVideoPlugin {
  constructor(editor: any) {
    editor.ui.componentFactory.add('insertVideo', (locale: any) => {
      const button = new ButtonView(locale)
      button.set({
        label: 'Insert Video',
        withText: false,
        tooltip: true,
        // A plain camera/video icon - CKEditor's ButtonView accepts a raw SVG string directly.
        icon: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M14 7l5-3v12l-5-3v3a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h11a1 1 0 0 1 1 1v1z"/></svg>'
      })

      button.on('execute', () => {
        const input = document.createElement('input')
        input.type = 'file'
        input.accept = 'video/mp4,video/webm,video/ogg,video/quicktime'
        input.onchange = () => {
          const file = input.files?.[0]
          if (file) insertVideo(editor, file)
        }
        input.click()
      })

      return button
    })
  }

  static get pluginName() {
    return 'InsertVideoPlugin'
  }
}

class EquationInsertPlugin {
  constructor(editor: any) {
    editor.ui.componentFactory.add('insertEquation', (locale: any) => {
      const button = new ButtonView(locale)
      button.set({
        label: 'Insert or edit equation',
        icon: '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M4 3h12M4 10h12M4 17h12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M8 1.5v3M12 8.5v3M8 15.5v3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>',
        tooltip: true
      })
      button.on('execute', () => editor.fire('openEquationDialog'))
      const sync = () => { button.isEnabled = !editor.isReadOnly }
      editor.on('change:isReadOnly', sync)
      sync()
      return button
    })
  }

  static get pluginName() {
    return 'EquationInsert'
  }
}

const configureEditor = () => {
  
  // Register the custom upload adapter plugin
  class SimpleUploadAdapterPlugin {
    constructor(editor: any) {
      editor.plugins.get('FileRepository').createUploadAdapter = (loader: any) => {
        return new SimpleUploadAdapter(loader)
      }
    }
    
    static get pluginName() {
      return 'SimpleUploadAdapter'
    }
  }

  // CKEditor's media embed puts "https://" before any address without one, so a Simulation Studio
  // simulation (/tusome-sim/5?...) came out as https:///tusome-sim/5: opening a page changed it
  // (and saved it) and nothing else read it. An address starting with one "/" stays as it is.
  class RelativeMediaUrlPlugin {
    editor: any
    constructor(editor: any) { this.editor = editor }
    static get pluginName() { return 'RelativeMediaUrl' }
    afterInit() {
      const plugins = this.editor.plugins
      if (!plugins.has('MediaEmbedEditing')) return
      const registry = plugins.get('MediaEmbedEditing').registry
      const get = registry._getMedia.bind(registry)
      registry._getMedia = (url: string) => {
        const media = get(url)
        const raw = (url || '').trim()
        if (media && /^\/[^/]/.test(raw)) media.url = raw
        return media
      }
    }
  }
  
  editorConfig.value = {
    licenseKey: LICENSE_KEY,
    plugins: [
      Essentials,
      Paragraph,
      Heading,
      Autoformat,
      SelectAll,
      Bold,
      Italic,
      Underline,
      Strikethrough,
      Superscript,
      Subscript,
      Code,
      RemoveFormat,
      FontFamily,
      FontSize,
      FontColor,
      FontBackgroundColor,
      Highlight,
      Alignment,
      Indent,
      IndentBlock,
      HorizontalLine,
      BlockQuote,
      Link,
      AutoLink,
      List,
      ListProperties,
      TodoList,
      Image,
      ImageBlock,
      ImageInline,
      ImageUpload,
      ImageInsert,
      ImageToolbar,
      ImageCaption,
      ImageStyle,
      ImageResize,
      ImageTextAlternative,
      LinkImage,
      Table,
      TableToolbar,
      TableProperties,
      TableCellProperties,
      TableColumnResize,
      TableCaption,
      MediaEmbed,
      HtmlEmbed,
      GeneralHtmlSupport,
      CodeBlock,
      SourceEditing,
      SpecialCharacters,
      SpecialCharactersEssentials,
      PasteFromOffice,
      WordCount,
      SimpleUploadAdapterPlugin,
      RelativeMediaUrlPlugin,
      InsertVideoPlugin,
      EquationInsertPlugin,
      NoNegativeIndentPlugin,
      CaseChangePlugin,
      SmartPastePlugin,
      ClipboardButtonsPlugin,
      ObjectPositionPlugin,
      FindAndReplace,
      ShowBlocks,
      ...(props.pageMode ? [pageActionsPlugin(() => props.pageActions)] : [])
    ],
    placeholder: props.placeholder,
    // The "Powered by CKEditor" label is required under the free (GPL) licence and stays visible
    // (only a commercial licence key removes it); CKEditor's own setting moves it onto the
    // bottom-right border line of the editing area, out of the way of the writing
    ui: {
      poweredBy: {
        position: 'border',
        side: 'right',
        verticalOffset: 0,
        horizontalOffset: 0
      }
    },
    toolbar: {
      // Word's Home ribbon: the groups in order, a separator between them (see buildRibbon)
      items: ribbonItems(ribbonGroups(props.pageMode)),
      // CKEditor's default (false) groups overflowing items behind a "..." dropdown - on a
      // narrow phone width that dropdown balloon ends up positioned off-screen/clipped (see the
      // horizontally-scrollable strip below instead), so most of the ~40 buttons became
      // unreachable. true leaves every item in the toolbar and lets the CSS below handle overflow
      // by scrolling instead.
      shouldNotGroupWhenFull: true
    },
    heading: {
      options: [
        { model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
        { model: 'heading1', view: 'h1', title: 'Heading 1', class: 'ck-heading_heading1' },
        { model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
        { model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
        { model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' }
      ]
    },
    fontFamily: {
      options: [
        'default',
        'Arial, Helvetica, sans-serif',
        'Calibri, Arial, sans-serif',
        'Georgia, serif',
        'Times New Roman, Times, serif',
        'Courier New, Courier, monospace'
      ],
      supportAllValues: false
    },
    fontSize: {
      // (eNote pages: the default is 11pt - see assets/enote-sheet.css and onReady)
      options: [10, 12, 14, 'default', 18, 20, 24, 28, 32, 36],
      supportAllValues: false
    },
    alignment: {
      options: ['left', 'center', 'right', 'justify']
    },
    list: {
      properties: {
        styles: true,
        startIndex: true,
        reversed: true
      }
    },
    image: {
      // where it sits (in line, wrapped left/right, or on its own line), its size, caption, link
      toolbar: [
        'imageStyle:inline',
        'imageStyle:wrapText',
        'imageStyle:breakText',
        'imageStyle:sideBySide',
        '|',
        'resizeImage',
        '|',
        'toggleImageCaption',
        'imageTextAlternative',
        'linkImage'
      ],
      // CKEditor's own styles, and "Side by side": pictures set to it one after another share a row
      styles: {
        options: [
          'inline', 'alignLeft', 'alignRight', 'alignCenter', 'alignBlockLeft', 'alignBlockRight', 'block', 'side',
          { name: 'sideBySide', title: 'Side by side (in a row)', icon: SIDE_BY_SIDE_ICON, modelElements: ['imageBlock'], className: 'image-style-row' }
        ]
      },
      resizeOptions: [
        {
          name: 'resizeImage:original',
          value: null,
          label: 'Original'
        },
        {
          name: 'resizeImage:25',
          value: '25',
          label: '25%'
        },
        {
          name: 'resizeImage:50',
          value: '50',
          label: '50%'
        },
        {
          name: 'resizeImage:75',
          value: '75',
          label: '75%'
        }
      ]
    },
    table: {
      contentToolbar: [
        'tableColumn',
        'tableRow',
        'mergeTableCells',
        '|',
        'tableProperties',
        'tableCellProperties',
        '|',
        'toggleTableCaption'
      ]
    },
    link: {
      addTargetToExternalLinks: true,
      defaultProtocol: 'https://'
    },
    mediaEmbed: {
      previewsInData: false,
      extraProviders: [
        {
          // a Simulation Studio simulation placed on an eNote page (see simulation/embed.ts): in
          // the editor a box of the height it has on the page, so the page lays out as it will read
          name: 'tusomeSim',
          url: /^\/tusome-sim\/(\d+)(?:\?(.*))?$/,
          html: (match: any) => simEditorPreview(String(match[0]))
        },
        {
          name: 'youtube',
          url: /^https?:\/\/(www\.)?youtube\.com\/watch\?v=([^&]+)/,
          html: (match: any) => {
            const id = match[1];
            return `<figure class="media"><oembed url="https://www.youtube.com/watch?v=${id}"></oembed></figure>`;
          }
        },
        {
          name: 'youtubeShort',
          url: /^https?:\/\/(www\.)?youtu\.be\/([^?]+)/,
          html: (match: any) => {
            const id = match[1];
            return `<figure class="media"><oembed url="https://www.youtube.com/watch?v=${id}"></oembed></figure>`;
          }
        },
        {
          name: 'youtubeEmbed',
          url: /^https?:\/\/(www\.)?youtube\.com\/embed\/([^?]+)/,
          html: (match: any) => {
            const id = match[1];
            return `<figure class="media"><oembed url="https://www.youtube.com/watch?v=${id}"></oembed></figure>`;
          }
        },
        {
          name: 'youtubeShorts',
          url: /^https?:\/\/(www\.)?youtube\.com\/shorts\/([^?]+)/,
          html: (match: any) => {
            const id = match[1];
            return `<figure class="media"><oembed url="https://www.youtube.com/watch?v=${id}"></oembed></figure>`;
          }
        },
        {
          name: 'vimeo',
          url: /^https?:\/\/(www\.)?vimeo\.com\/(\d+)/,
          html: (match: any) => {
            const id = match[2];
            return `<figure class="media"><oembed url="https://vimeo.com/${id}"></oembed></figure>`;
          }
        }
      ]
    },
    htmlSupport: {
      allow: [
        {
          name: 'oembed',
          attributes: {
            url: true
          }
        },
        {
          // (enote-cont: a table carried on from the page before - see below)
          name: 'figure',
          classes: ['media', 'media-left', 'media-center', 'media-right', 'media-row', 'enote-cont'],
          // online media sized with the side handles (utils/imageSideResize.ts); a picture's or
          // table's own size is taken by their own plugins first
          styles: { width: true, height: true, 'aspect-ratio': true }
        },
        {
          // a picture stretched or squeezed with the side handles fills its new shape (utils/imageSideResize.ts)
          name: 'img',
          classes: ['enote-shaped']
        },
        {
          // The part of a paragraph or list carried over from the page before (eNote pages that
          // flow on, like Word's) - kept so it can join up again when room appears there
          name: /^(p|ul|ol)$/,
          classes: ['enote-cont']
        },
        {
          // Without this, a <video> inserted by the custom "Insert Video" toolbar button (see
          // InsertVideoPlugin below) would be stripped out the next time the editor normalizes
          // its content, since raw <video> isn't part of CKEditor's own default schema.
          name: 'video',
          attributes: {
            src: true,
            controls: true,
            preload: true
          },
          // sized with the side handles (utils/imageSideResize.ts)
          styles: { width: true, height: true, 'aspect-ratio': true },
          classes: ['enote-video', 'media-left', 'media-center', 'media-right', 'media-row']
        }
      ]
    },
    codeBlock: {
      languages: [
        { language: 'plaintext', label: 'Plain text' },
        { language: 'html', label: 'HTML' },
        { language: 'css', label: 'CSS' },
        { language: 'javascript', label: 'JavaScript' },
        { language: 'typescript', label: 'TypeScript' },
        { language: 'php', label: 'PHP' },
        { language: 'sql', label: 'SQL' },
        { language: 'python', label: 'Python' }
      ]
    },
    wordCount: {
      onUpdate: (stats: any) => {
        wordCount.value = stats.words
        characterCount.value = stats.characters
      }
    }
  }
}

const emitUpdate = (...args: unknown[]) => {
  let value = ''
  
  // Handle different argument structures from CKEditor
  if (args.length > 0) {
    const firstArg = args[0]
    if (typeof firstArg === 'string') {
      value = firstArg
    } else if (firstArg && typeof firstArg === 'object') {
      // CKEditor might pass an event object with data property
      value = (firstArg as any).data || (firstArg as any).toString() || ''
    } else {
      value = String(firstArg || '')
    }
  }
  
  // Sanitize the value to ensure it's a valid string
  if (typeof value !== 'string') {
    value = String(value || '')
  }
  
  emit('update:modelValue', value)
}

// ---- Insert Table... (from the Table drop-down) ----
let editorInstance: any = null
let detachTableResize: (() => void) | null = null
let detachImageResize: (() => void) | null = null
const tableDialog = ref<{ columns: number; rows: number; header: boolean } | null>(null)
const openTableDialog = () => { tableDialog.value = { columns: 3, rows: 3, header: false } }
const equationDialogOpen = ref(false)
const equationInitialSource = ref('')
let equationImageTarget: any = null
const insertTableFromDialog = () => {
  const d = tableDialog.value
  if (!d || !editorInstance) return
  const columns = Math.min(30, Math.max(1, Math.round(Number(d.columns) || 1)))
  const rows = Math.min(100, Math.max(1, Math.round(Number(d.rows) || 1)))
  editorInstance.execute('insertTable', { rows, columns, headingRows: d.header ? 1 : 0 })
  editorInstance.editing.view.focus()
  tableDialog.value = null
}

const closeEquationDialog = () => {
  equationDialogOpen.value = false
  equationInitialSource.value = ''
  equationImageTarget = null
}

const onEquationInsert = async (payload: { blob: Blob; source: string; width: number; height: number }) => {
  if (!editorInstance) return

  try {
    toast.info('Uploading equation...')
    const imageUrl = await uploadPasted(new File([payload.blob], 'equation.png', { type: 'image/png' }))
    const alt = `Equation: ${payload.source}`
    const target = equationImageTarget
    const model = editorInstance.model

    if (target?.parent && ['imageBlock', 'imageInline'].includes(target.name)) {
      model.change((writer: any) => {
        writer.setAttribute('src', imageUrl, target)
        writer.setAttribute('alt', alt, target)
        writer.setAttributes({ width: payload.width, height: payload.height }, target)
        writer.setSelection(target, 'on')
      })
    } else {
      editorInstance.execute('insertImage', { source: imageUrl })
      const inserted = model.document.selection.getSelectedElement()
      if (inserted && ['imageBlock', 'imageInline'].includes(inserted.name)) {
        model.change((writer: any) => {
          writer.setAttribute('alt', alt, inserted)
          writer.setAttributes({ width: payload.width, height: payload.height }, inserted)
        })
      }
    }

    editorInstance.editing.view.focus()
    closeEquationDialog()
    toast.success('Equation added to the page')
  } catch (error) {
    toast.error(error instanceof Error ? error.message : 'Could not add the equation')
  }
}

// Page mode: the ribbon goes where the page asked for it, and takes this wrapper's look with it
let movedToolbar: HTMLElement | null = null
const placeToolbar = (editor: any) => {
  const target = props.toolbarTarget
  const toolbarEl = editor.ui.view.toolbar?.element as HTMLElement | undefined
  if (!target || !toolbarEl) return
  // this component's scoped styles (the ribbon's) reach the toolbar through the wrapper's class and
  // scope attribute, so the new home gets both
  target.classList.add('ckeditor-wrapper', 'page-mode')
  for (const name of wrapperRef.value?.getAttributeNames() ?? []) {
    if (name.startsWith('data-v-')) target.setAttribute(name, '')
  }
  target.replaceChildren(toolbarEl)
  movedToolbar = toolbarEl
}

const onReady = (editor: any) => {
  emit('ready', editor)
  editorInstance = editor
  editor.on('openEquationDialog', () => {
    const selected = editor.model.document.selection.getSelectedElement()
    const alt = selected?.getAttribute('alt')
    const isEquation = ['imageBlock', 'imageInline'].includes(selected?.name) && typeof alt === 'string' && alt.startsWith('Equation: ')
    equationImageTarget = isEquation ? selected : null
    equationInitialSource.value = isEquation ? alt.slice('Equation: '.length) : ''
    equationDialogOpen.value = true
  })
  // Word-like corner handle: drag a table's bottom-right corner to size the whole table
  try { detachTableResize?.(); detachTableResize = attachTableCornerResize(editor) } catch (err) { console.warn('Table corner resize skipped', err) }
  // a bar on each side of a selected picture, video or online media: drag one to stretch or squeeze that side
  try { detachImageResize?.(); detachImageResize = attachImageSideResize(editor) } catch (err) { console.warn('Picture side resize skipped', err) }
  // the picture size menu's "Original" puts back the picture's own shape too: its real width and
  // height (as the picture file has them), and it no longer fills a stretched shape
  try {
    editor.commands.get('resizeImage')?.on('execute', (_evt: any, args: any[]) => {
      if (args?.[0]?.width) return
      const el = editor.model.document.selection.getSelectedElement()
      if (!el || !editor.plugins.has('GeneralHtmlSupport')) return
      const view = editor.editing.mapper.toViewElement(el)
      const dom = view ? editor.editing.view.domConverter.mapViewToDom(view) : null
      const img: HTMLImageElement | null = dom instanceof HTMLImageElement ? dom : (dom as HTMLElement | null)?.querySelector?.('img') ?? null
      editor.model.change((writer: any) => {
        const old = el.getAttribute('htmlImgAttributes')
        if (old?.classes?.includes('enote-shaped')) {
          const classes = old.classes.filter((c: string) => c !== 'enote-shaped')
          const next = { ...old, classes }
          if (!classes.length) delete next.classes
          if (Object.keys(next).length) writer.setAttribute('htmlImgAttributes', next, el)
          else writer.removeAttribute('htmlImgAttributes', el)
        }
        if (img?.naturalWidth && img.naturalHeight) {
          writer.setAttribute('width', img.naturalWidth, el)
          writer.setAttribute('height', img.naturalHeight, el)
        }
      })
    }, { priority: 'low' })
  } catch (err) { console.warn('Picture shape reset skipped', err) }
  try { buildRibbon(editor, openTableDialog, ribbonGroups(props.pageMode)) } catch (err) { console.warn('Ribbon layout skipped', err) }
  if (props.pageMode) {
    placeToolbar(editor)
    // the Font Size list names the page's normal size as Word does: "Default (11)"
    const sizes = Array.from(editor.ui.view.toolbar.items as Iterable<any>).find((v: any) => v.element?.classList.contains('ck-font-size-dropdown'))
    sizes?.on('change:isOpen', () => {
      sizes.panelView?.element?.querySelectorAll('.ck-button__label').forEach((label: Element) => {
        if (label.textContent === 'Default') label.textContent = 'Default (11)'
      })
    })
  }
    
  try {
    const editorElement = editor.ui.getEditableElement()
    // (a page in page mode is as tall as its writing: the page around it has the page's size)
    if (editorElement && !props.pageMode) {
      editorElement.style.minHeight = props.minHeight
    }
    
    // Log the model value being passed to editor
    
    // Force media embeds to render when content is loaded
    if (editor.editing && editor.editing.view && editor.editing.view.document) {
      editor.editing.view.document.on('change:data', () => {
      })
    }
    
    // Set initial content if model value is empty
    if (!props.modelValue || props.modelValue.trim() === '') {
      editor.setData('')
    }
    
    // Log the current editor data to debug
    
    // Check if media embed plugin is loaded
  } catch (error) {
    console.error('Error in onReady:', error)
  }
}

const onFocus = (event: any) => {
  emit('focus', event)
}

const onBlur = (event: any) => {
  emit('blur', event)
}

const onError = (error: any) => {
  console.error('CKEditor error:', error)
  
  // Provide user-friendly error messages
  let errorMessage = 'An error occurred with the editor'
  
  if (error && error.message) {
    if (error.message.includes('Upload failed')) {
      errorMessage = 'Image upload failed. Please check your internet connection and try again.'
    } else if (error.message.includes('Network error')) {
      errorMessage = 'Network error. Please check your connection and try again.'
    } else if (error.message.includes('Unauthorized')) {
      errorMessage = 'You are not authorized to upload images. Please log in again.'
    } else if (error.message.includes('data')) {
      errorMessage = 'Content parsing error. The page content may be corrupted. Please try clearing the content.'
    } else {
      errorMessage = error.message
    }
  }
  
  // Show user-friendly notification
  toast.error(errorMessage)
  
  emit('error', error)
}

// A second editor with the same set-up and no toolbar, never shown: the eNote builder uses it to
// change pages other than the open one. The caller destroys it.
const createTwin = (): Promise<any> => {
  const config = toRaw(editorConfig.value)
  return DecoupledEditor.create('', { ...config, toolbar: [], wordCount: {} })
}
defineExpose({ createTwin })

onMounted(() => {
  configureEditor()
})

onBeforeUnmount(() => {
  detachTableResize?.()
  detachTableResize = null
  detachImageResize?.()
  detachImageResize = null
  editorConfig.value = null
  movedToolbar?.remove()
  movedToolbar = null
})
</script>

<style scoped>
.ckeditor-wrapper {
  width: 100%;
}

/* the editing box only - not a table cell, which is a "nested editable" too: a cell that scrolls
   showed a scrollbar in every cell (the column-resize handle sticks out a few pixels) */
.ckeditor-wrapper :deep(.ck-editor__editable:not(.ck-editor__nested-editable)) {
  min-height: 350px;
  max-height: 700px;
  overflow-y: auto;
}
.ckeditor-wrapper :deep(.ck-editor__nested-editable) { overflow: visible !important; }
.ckeditor-wrapper :deep(.ck-editor__editable) {
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
  font-size: 16px;
  line-height: 1.6;
  color: #333;
  background-color: #ffffff;
}

.ckeditor-wrapper :deep(.ck-editor__editable.ck-focused) {
  border-color: #6366f1 !important;
  box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1) !important;
}

.ckeditor-wrapper :deep(.ck-toolbar) {
  border-color: #e5e7eb;
  border-radius: 0.5rem 0.5rem 0 0;
  background-color: #f9fafb;
}

.ckeditor-wrapper :deep(.ck-editor__main) {
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  overflow: hidden;
}

.ckeditor-wrapper :deep(.ck-editor__editable:not(.ck-editor__nested-editable)) {
  border-top: 1px solid #e5e7eb;
  border-radius: 0 0 0.5rem 0.5rem;
}

.ckeditor-wrapper :deep(img) {
  max-width: 100%;
  height: auto;
}

/* a new table starts compact and on the left, as in Word (each empty column about 6em); a teacher
   can drag the columns wider or give it a width in Table properties */
.ckeditor-wrapper :deep(table) {
  border-collapse: collapse;
}
.ckeditor-wrapper :deep(figure.table:not([style*="width"])) {
  margin-left: 0;
}
.ckeditor-wrapper :deep(figure.table:not([style*="width"]) > table:not(.ck-table-resized) td),
.ckeditor-wrapper :deep(figure.table:not([style*="width"]) > table:not(.ck-table-resized) th) {
  /* a preferred width (cells holding more still grow); a dragged column keeps the width it was given */
  width: 6em;
}

.ckeditor-wrapper :deep(.media-wrapper) {
  position: relative;
  padding-bottom: 56.25%;
  height: 0;
  overflow: hidden;
  margin: 16px 0;
}

.ckeditor-wrapper :deep(.media-wrapper iframe) {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  border: 0;
}

.ckeditor-wrapper :deep(figure.media) {
  margin: 16px 0;
  position: relative;
  display: block;
}

.ckeditor-wrapper :deep(figure.media iframe) {
  width: 100%;
  height: 315px;
  border: 0;
  display: block;
  border-radius: 4px;
}

/* Ensure all iframes in editor are visible */
.ckeditor-wrapper :deep(iframe) {
  display: block !important;
  min-width: 200px;
  min-height: 200px;
  border: 1px solid #ccc;
  background: #f0f0f0;
}

.ckeditor-wrapper :deep(p iframe) {
  display: block !important;
  width: 100%;
  min-height: 200px;
  border: 1px solid #ccc;
  background: #f0f0f0;
}

.ckeditor-wrapper :deep(figure.image) {
  margin: 16px 0;
}

.ckeditor-wrapper :deep(figure.image img) {
  max-width: 100%;
  height: auto;
}

.word-count-footer {
  display: flex;
  justify-content: space-between;
  padding: 8px 12px;
  background-color: #f9fafb;
  border: 1px solid #e5e7eb;
  border-top: none;
  border-radius: 0 0 0.5rem 0.5rem;
  font-size: 12px;
  color: #6b7280;
}

.word-count-item {
  font-weight: 500;
}

/* Dark mode (the editor's own controls take their colours from html.dark in assets/style.css) */
.dark .ckeditor-wrapper :deep(.ck-editor__editable) {
  color: #e5e7eb;
  background-color: #111827;
  border-top-color: #374151;
}
.dark .ckeditor-wrapper :deep(.ck-toolbar) {
  border-color: #374151;
  background-color: #1f2937;
}
.dark .ckeditor-wrapper :deep(.ck-editor__main) {
  border-color: #374151;
}
.dark .ckeditor-wrapper :deep(iframe),
.dark .ckeditor-wrapper :deep(p iframe) {
  border-color: #374151;
  background: #1f2937;
}
.dark .word-count-footer {
  background-color: #1f2937;
  border-color: #374151;
  color: #9ca3af;
}

/* Responsive toolbar - a single row that scrolls horizontally rather than wrapping onto extra
   rows (which would eat most of the screen) or grouping into a dropdown (see
   shouldNotGroupWhenFull above for why that dropdown doesn't work well here). */
@media (max-width: 768px) {
  .ckeditor-wrapper :deep(.ck-ribbon .ck-toolbar__items) {
    flex-wrap: nowrap !important;
    overflow-x: auto;
  }
  .ckeditor-wrapper :deep(.ck-toolbar) {
    flex-wrap: nowrap;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }

  .ckeditor-wrapper :deep(.ck-toolbar__items) {
    flex-wrap: nowrap;
  }
}

.ckeditor-wrapper.toolbar-hidden :deep(.ck-toolbar) {
  display: none;
}

/* ---- Word-like ribbon (buildRibbon): tabs, then the tab's named groups ---- */
.ckeditor-wrapper :deep(.ck-toolbar.ck-ribbon) {
  /* compact: smaller buttons and icons than CKEditor's defaults */
  --ck-ui-component-min-height: 24px;
  --ck-icon-size: 16px;
  --ck-font-size-base: 12px;
  padding: 0;
  background: #f8f9fb;
  flex-wrap: wrap;
  border-color: #e3e6ea;
}
.ckeditor-wrapper :deep(.ck-ribbon-tabs) {
  flex: 0 0 100%;
  display: flex;
  gap: 2px;
  padding: 0 8px;
  background: #ffffff;
  border-bottom: 1px solid #e3e6ea;
  border-radius: 0.5rem 0.5rem 0 0;
}
.ckeditor-wrapper :deep(.ck-ribbon-tab) {
  position: relative;
  padding: 4px 11px 4px;
  font-size: 12px;
  font-weight: 500;
  color: #4b5563;
  background: transparent;
  border: 0;
  cursor: pointer;
}
.ckeditor-wrapper :deep(.ck-ribbon-tab:hover) { color: #1f2937; background: #f3f4f6; }
.ckeditor-wrapper :deep(.ck-ribbon-tab.is-on) { color: #185abd; font-weight: 600; }
.ckeditor-wrapper :deep(.ck-ribbon-tab.is-on)::after {
  content: '';
  position: absolute;
  left: 10px;
  right: 10px;
  bottom: -1px;
  height: 3px;
  border-radius: 3px 3px 0 0;
  background: #185abd;
}
.ckeditor-wrapper :deep(.ck-ribbon .ck-toolbar__items) {
  /* groups wrap onto another line if the box is narrow - not scrolled, which would clip the
     drop-downs (table grid, colours...) opening below the buttons */
  flex-wrap: wrap !important;
  align-items: stretch;
  row-gap: 2px;
  padding: 2px 2px 0;
}
.ckeditor-wrapper :deep(.ck-ribbon-group) {
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  padding: 0 5px;
  border-right: 1px solid #e3e6ea;
}
.ckeditor-wrapper :deep(.ck-ribbon-group[hidden]) { display: none; }
.ckeditor-wrapper :deep(.ck-ribbon-group__body) {
  display: flex;
  align-items: stretch;
  gap: 2px;
  flex: 1;
  min-height: 0;
}
.ckeditor-wrapper :deep(.ck-ribbon-bigs) { display: flex; gap: 2px; }
.ckeditor-wrapper :deep(.ck-ribbon-rows) { display: flex; flex-direction: column; justify-content: center; }
.ckeditor-wrapper :deep(.ck-ribbon-row) { display: flex; align-items: center; flex-wrap: nowrap; }
.ckeditor-wrapper :deep(.ck-ribbon-row > .ck) { margin: 0 !important; }
.ckeditor-wrapper :deep(.ck-ribbon .ck-button) { padding: 2px 3px !important; }
/* big buttons: the icon above its name (the name drawn by the wrapper, over the button's lower
   part, so a click on it still reaches the button) */
.ckeditor-wrapper :deep(.ck-ribbon-big-wrap) { position: relative; display: inline-flex; }
.ckeditor-wrapper :deep(.ck-ribbon-big-wrap > .ck-dropdown) { display: flex; }
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck.ck-button),
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck.ck-dropdown > .ck.ck-button) {
  display: flex !important;
  flex-direction: column !important;
  align-items: center;
  justify-content: flex-start;
  height: 48px !important;
  min-width: 46px;
  padding: 5px 4px 17px !important;
  border-radius: 6px;
}
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap .ck-button > .ck-icon) { width: 20px; height: 20px; margin: 0 !important; }
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck-button > .ck-button__label),
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck-dropdown > .ck-button > .ck-button__label),
.ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck-dropdown > .ck-button > .ck-dropdown__arrow) { display: none !important; }
.ckeditor-wrapper :deep(.ck-ribbon-big-wrap)::after {
  content: attr(data-ribbon-label);
  position: absolute;
  left: 0;
  right: 0;
  bottom: 5px;
  font-size: 10.5px;
  line-height: 1.1;
  text-align: center;
  color: #374151;
  white-space: nowrap;
  pointer-events: none;
}
.ckeditor-wrapper :deep(.ck-ribbon-big-wrap.is-dropdown)::after { content: attr(data-ribbon-label) ' ▾'; }
.ckeditor-wrapper :deep(.ck-ribbon-big-wrap:has(.ck-disabled))::after { opacity: 0.45; }
.ckeditor-wrapper :deep(.ck-ribbon-group__label) {
  padding: 1px 0 3px;
  font-size: 10px;
  line-height: 1;
  color: #6b7280;
  text-align: center;
  white-space: nowrap;
}
.ckeditor-wrapper :deep(.ck-ribbon .ck-button) { border-radius: 4px; }
.ckeditor-wrapper :deep(.ck-ribbon .ck-button:not(.ck-disabled):hover) { background: #e8edf5; }
.ckeditor-wrapper :deep(.ck-ribbon .ck-button.ck-on) { background: #dbe6f7; color: #185abd; }
.ckeditor-wrapper :deep(.ck-ribbon .ck-heading-dropdown .ck-button__label) { width: 6.5em; }
.dark .ckeditor-wrapper :deep(.ck-toolbar.ck-ribbon) { background: #1f2937; border-color: #374151; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-tabs) { background: #111827; border-bottom-color: #374151; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-tab) { color: #9ca3af; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-tab:hover) { color: #f3f4f6; background: #1f2937; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-tab.is-on) { color: #93c5fd; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-tab.is-on)::after { background: #93c5fd; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-group) { border-right-color: #374151; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-group__label) { color: #9ca3af; }
.dark .ckeditor-wrapper :deep(.ck-ribbon-big-wrap)::after { color: #e5e7eb; }
.dark .ckeditor-wrapper :deep(.ck-ribbon .ck-button:not(.ck-disabled):hover) { background: #374151; }
.dark .ckeditor-wrapper :deep(.ck-ribbon .ck-button.ck-on) { background: #1e3a6b; color: #bfdbfe; }
/* ---- the Table drop-down like Word's: "4 × 3 Table" on top, square cells that light up orange ---- */
.ckeditor-wrapper :deep(.ck-insert-table-dropdown__grid) { order: 2; padding: 2px 6px 6px; }
.ckeditor-wrapper :deep(.ck-dropdown__panel:has(.ck-insert-table-dropdown__grid) > .ck) { display: flex; flex-direction: column; }
.ckeditor-wrapper :deep(.ck-insert-table-dropdown__label) {
  order: 1;
  padding: 6px 8px 4px;
  font-size: 12px;
  font-weight: 600;
  text-align: left !important;
  color: #374151;
  background: #f3f4f6;
  border-bottom: 1px solid #e5e7eb;
}
.ckeditor-wrapper :deep(.ck-insert-table-dropdown__label)::after { content: ' Table'; }
.ckeditor-wrapper :deep(.ck-insert-table-dropdown-grid-box) {
  border: 1px solid #9ca3af !important;
  border-radius: 0 !important;
  background: #ffffff;
}
.ckeditor-wrapper :deep(.ck-insert-table-dropdown-grid-box.ck-on) {
  border-color: #f97316 !important;
  background: #fff1e6 !important;
}
.ckeditor-wrapper :deep(.ck-table-more) { order: 3; border-top: 1px solid #e5e7eb; padding: 4px 0; min-width: 210px; }
.ckeditor-wrapper :deep(.ck-table-more__item) {
  display: block;
  width: 100%;
  padding: 5px 12px;
  font-size: 12px;
  text-align: left;
  color: #1f2937;
  background: transparent;
  border: 0;
  cursor: pointer;
}
.ckeditor-wrapper :deep(.ck-table-more__item:hover) { background: #e8edf5; }
.ckeditor-wrapper :deep(.ck-table-more__item.is-dialog) { font-weight: 600; }
.ckeditor-wrapper :deep(.ck-table-more__head) { margin: 4px 0 0; padding: 4px 12px 2px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280; }
.dark .ckeditor-wrapper :deep(.ck-insert-table-dropdown__label) { background: #111827; color: #e5e7eb; border-bottom-color: #374151; }
.dark .ckeditor-wrapper :deep(.ck-table-more__item) { color: #e5e7eb; }
.dark .ckeditor-wrapper :deep(.ck-table-more__item:hover) { background: #374151; }
.dark .ckeditor-wrapper :deep(.ck-table-more) { border-top-color: #374151; }
/* phones: the tab's groups are one line that scrolls sideways (after the rules above, so it wins) */
@media (max-width: 768px) {
  .ckeditor-wrapper :deep(.ck-ribbon .ck-toolbar__items) {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    padding: 2px 0;
    scrollbar-width: none;
  }
  /* one slim line: every button in a single row, no group names, big buttons icon-only */
  .ckeditor-wrapper :deep(.ck-toolbar.ck-ribbon) { --ck-ui-component-min-height: 22px; --ck-icon-size: 15px; }
  .ckeditor-wrapper :deep(.ck-ribbon-tab) { padding: 3px 9px; font-size: 11.5px; }
  .ckeditor-wrapper :deep(.ck-ribbon-group) { padding: 0 3px; }
  .ckeditor-wrapper :deep(.ck-ribbon-group__label) { display: none; }
  .ckeditor-wrapper :deep(.ck-ribbon-group__body),
  .ckeditor-wrapper :deep(.ck-ribbon-rows) { flex-direction: row; align-items: center; gap: 0; }
  .ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck.ck-button),
  .ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap > .ck.ck-dropdown > .ck.ck-button) {
    height: 26px !important;
    min-width: 0;
    padding: 2px 3px !important;
    justify-content: center;
  }
  .ckeditor-wrapper :deep(.ck.ck-toolbar.ck-ribbon .ck-ribbon-big-wrap .ck-button > .ck-icon) { width: 16px; height: 16px; }
  .ckeditor-wrapper :deep(.ck-ribbon-big-wrap)::after { display: none !important; }
  .ckeditor-wrapper :deep(.ck-ribbon .ck-heading-dropdown .ck-button__label) { width: 5.5em; }
}


.ckeditor-wrapper.toolbar-hidden :deep(.ck-editor__main .ck-editor__editable) {
  border-radius: 0.5rem;
}

/* Page mode: the editable is only the page's writing - the page around it (assets/enote-sheet.css)
   gives the type, spacing and paper, exactly as the reader draws it, so nothing of the editor's own
   box (padding, border, background, its size limits) may change the layout */
.ckeditor-wrapper.page-mode :deep(.ck-editor__editable:not(.ck-editor__nested-editable)) {
  min-height: 1.8em;
  max-height: none;
  overflow: visible;
  padding: 0 !important;
  border: 0 !important;
  border-radius: 0;
  box-shadow: none !important;
  background: transparent;
  font-family: inherit;
  font-size: inherit;
  line-height: inherit;
  color: inherit;
}
.ckeditor-wrapper.page-mode :deep(.ck-editor__editable:not(.ck-editor__nested-editable) > :first-child) {
  margin-top: 0;
}
.ckeditor-wrapper.page-mode :deep(.ck-editor__editable:not(.ck-editor__nested-editable) > :last-child) {
  margin-bottom: 0;
}
/* table cells and captions are editables of their own: they take the page's type too */
.ckeditor-wrapper.page-mode :deep(.ck-editor__nested-editable) {
  font-family: inherit;
  font-size: inherit;
  line-height: inherit;
  color: inherit;
  background: transparent;
}
/* Where CKEditor's own content styles (ckeditor5.css) draw tables and pictures differently from the
   reader (assets/enote-sheet.css), page mode draws them as the reader does */
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table) {
  display: table;
  width: 100%;
  margin: 1em auto;
  clear: both;
}
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table th) {
  font-weight: 600;
  background: #f9fafb;
}
.dark .ckeditor-wrapper.page-mode :deep(.ck-content figure.table th) {
  background: #374151;
}
/* a quotation's last line has no extra room under it (as in the reader) */
.ckeditor-wrapper.page-mode :deep(.ck-content blockquote) {
  overflow: visible;
}
/* the horizontal line and the code block as the reader draws them (the line's box in the editor
   lets its spacing merge with its neighbours', as the reader's bare line does) */
.ckeditor-wrapper.page-mode :deep(.ck-content .ck-horizontal-line) {
  display: block;
  margin: 16px 0;
  font-size: 0;
  line-height: 0;
}
.ckeditor-wrapper.page-mode :deep(.ck-content .ck-horizontal-line > hr) {
  margin: 0;
}
.ckeditor-wrapper.page-mode :deep(.ck-content hr) {
  height: 0;
  margin: 1em 0;
  border: 0;
  border-top: 1px solid #d1d5db;
  background: none;
}
.ckeditor-wrapper.page-mode :deep(.ck-content pre) {
  margin: 1em 0;
  padding: 1em;
  border: 0;
  border-radius: 0.5em;
  background: #1f2937;
  color: #f9fafb;
  font-size: 0.875em;
  line-height: 1.7142857;
  min-width: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table > table) {
  width: 100%;
  border: 0;
}
/* columns share the width by their content, as in the reader - unless the teacher sized them */
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table > table:not(.ck-table-resized)) {
  table-layout: auto;
}
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table td),
.ckeditor-wrapper.page-mode :deep(.ck-content figure.table th) {
  min-width: 0;
  padding: 0.5em 0.75em;
  border: 1px solid #e5e7eb;
  text-align: left;
  vertical-align: top;
}
.dark .ckeditor-wrapper.page-mode :deep(.ck-content figure.table td),
.dark .ckeditor-wrapper.page-mode :deep(.ck-content figure.table th) {
  border-color: #4b5563;
}
.ckeditor-wrapper.page-mode :deep(.ck-content figure.image) {
  margin: 1em auto;
  min-width: 0;
}
/* a picture's saved size (its width attribute) doesn't stretch a table past the page, as in the
   reader; a picture the teacher resized keeps that size */
.ckeditor-wrapper.page-mode :deep(.ck-content figure.image:not(.image_resized) > img) {
  width: auto;
}

/* the ribbon, now above the pages */
.ckeditor-wrapper.page-mode :deep(.ck.ck-toolbar) {
  border-left: 0;
  border-right: 0;
  border-radius: 0;
}
</style>
