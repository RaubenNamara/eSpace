// Ctrl+A over every page of an eNote (pages/teacher/ENoteBuilder.vue). Only one page is in the
// editor at a time, so formatting used on "all pages" runs in the editor as usual and is then
// repeated on each other page by a second, unseen editor with the same set-up.

// Buttons that switch on and off: every page gets what the open page ended up with, so pages that
// differ (one already bold, one not) come out the same
const TOGGLES = new Set(['bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript', 'code', 'blockQuote', 'bulletedList', 'numberedList', 'todoList'])
const PLAIN = new Set(['fontFamily', 'fontSize', 'fontColor', 'fontBackgroundColor', 'highlight', 'removeFormat', 'heading', 'paragraph', 'indent', 'outdent', 'listStyle', 'changeCase'])

export const ALL_PAGES_COMMANDS = [...TOGGLES, ...PLAIN, 'alignment']

export interface AllPagesStep { name: string; options: any }

/** What to repeat on the other pages. `before`: the command's value just before it ran; `after`: just after. */
export function stepFor(name: string, options: any, before: unknown, after: unknown): AllPagesStep {
  if (TOGGLES.has(name)) return { name, options: { ...options, forceValue: options?.forceValue ?? !before } }
  if (name === 'alignment') return { name, options: { value: after || 'left' } }
  return { name, options }
}

/** Every bit of the editor's page selected, whatever the cursor was in (a table cell, a code block) */
export function selectWholePage(editor: any) {
  editor.model.change((w: any) => w.setSelection(editor.model.document.getRoot(), 'in'))
}

// Commands about whole paragraphs look only at the first block selected, and are off when that is a
// table or picture. So they are used on each stretch of writing between those instead.
const BY_PARAGRAPH = new Set(['alignment', 'heading', 'paragraph', 'blockQuote', 'bulletedList', 'numberedList', 'todoList', 'listStyle', 'indent', 'outdent'])

function writingRuns(editor: any): [any, any][] {
  const runs: [any, any][] = []
  let open = false
  for (const block of editor.model.document.getRoot().getChildren()) {
    if (editor.model.schema.isObject(block)) open = false
    else if (open) runs[runs.length - 1][1] = block
    else {
      runs.push([block, block])
      open = true
    }
  }
  return runs
}

/** The step used on one page's HTML; the same string back when it changes nothing there. */
export function applyStep(twin: any, html: string, step: AllPagesStep): string {
  twin.setData(html)
  const before = twin.getData()
  if (BY_PARAGRAPH.has(step.name)) {
    // (last first: a quote or list made of one stretch doesn't move the ones before it)
    for (const [first, last] of writingRuns(twin).reverse()) {
      const select = () => twin.model.change((w: any) => w.setSelection(w.createRange(w.createPositionAt(first, 0), w.createPositionAt(last, 'end'))))
      select()
      if (step.name === 'alignment') {
        // the alignment button undoes itself where the first line already has it: cleared first
        twin.execute('alignment', { value: 'left' })
        if (step.options.value === 'left') continue
        select()
      }
      twin.execute(step.name, step.options)
    }
  } else {
    selectWholePage(twin)
    twin.execute(step.name, step.options)
  }
  const after = twin.getData()
  return after === before ? html : after
}
