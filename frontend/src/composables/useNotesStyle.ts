import { usePersistedRef } from '@/composables/usePersistedRef'

// How a student likes their own notes to look. Used on My summaries, while typing a page summary
// and for the "My notes" PDF; remembered on this device. The paper itself is drawn in
// assets/note-styles.css (and, for 'notebook', the shared .notebook-paper rules in style.css).
export type NotesStyle = 'plain' | 'notebook' | 'squared' | 'dotted' | 'sticky' | 'card'

export interface NotesStyleOption {
  id: NotesStyle
  label: string
  hint: string
  /** written in the handwriting font */
  hand: boolean
}

export const NOTES_STYLES: NotesStyleOption[] = [
  { id: 'plain', label: 'Plain', hint: 'A clean printed page', hand: false },
  { id: 'notebook', label: 'Notebook', hint: 'Ruled lines and a red margin', hand: true },
  { id: 'squared', label: 'Squared', hint: 'Maths graph paper', hand: true },
  { id: 'dotted', label: 'Dotted', hint: 'A dot-grid journal', hand: true },
  { id: 'sticky', label: 'Sticky notes', hint: 'Notes pinned up with tape', hand: true },
  { id: 'card', label: 'Revision cards', hint: 'Index cards for revising', hand: false }
]

const ids = NOTES_STYLES.map(s => s.id)
let shared: ReturnType<typeof usePersistedRef<NotesStyle>> | null = null

export function useNotesStyle() {
  if (!shared) {
    shared = usePersistedRef<NotesStyle>('my-notes-style', 'plain')
    // a value saved by an older or newer version that this one doesn't know
    if (!ids.includes(shared.value)) shared.value = 'plain'
  }
  return shared
}

export const notesStyleOption = (id: NotesStyle) => NOTES_STYLES.find(s => s.id === id) ?? NOTES_STYLES[0]

// ---- How a student reads an eNote -------------------------------------------------------------
// The teacher sets each topic's page (the printed book or the notebook); a student can keep that
// or read it on any other paper. Remembered on this device, apart from their summaries' style.
export type ReadStyle = 'teacher' | 'white' | NotesStyle

export const READ_STYLES: { id: ReadStyle; label: string; hint: string; hand: boolean }[] = [
  { id: 'teacher', label: 'As your teacher set it', hint: 'The page your teacher chose', hand: false },
  { id: 'plain', label: 'Printed book', hint: 'Cream pages, like a textbook', hand: false },
  { id: 'white', label: 'Pure white', hint: 'Plain white pages', hand: false },
  ...NOTES_STYLES.filter(s => s.id !== 'plain')
]

const readIds: string[] = ['teacher', 'white', ...ids]
let sharedRead: ReturnType<typeof usePersistedRef<ReadStyle>> | null = null

export function useReadStyle() {
  if (!sharedRead) {
    sharedRead = usePersistedRef<ReadStyle>('enote-read-style', 'teacher')
    if (!readIds.includes(sharedRead.value)) sharedRead.value = 'teacher'
  }
  return sharedRead
}
