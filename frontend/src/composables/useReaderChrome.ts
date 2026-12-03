import { ref } from 'vue'

// The eNotes reader tucks the app's top bar away while a page is scrolled down (with its own bar),
// so the book gets that room; MainLayout reads this to hide its header on the reader's routes.
export const readerChromeHidden = ref(false)
