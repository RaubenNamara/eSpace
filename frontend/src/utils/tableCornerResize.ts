// A Word-like corner handle for tables in CKEditor: while the caret is in a table (or the table is
// selected), a small square sits on its bottom-right corner. Dragging it sizes the whole table:
// sideways for its width (as a share of the page, so the columns keep their proportions), down or
// up for its height. One drag is one undo step. The column borders stay draggable as before
// (TableColumnResize); the sizes are saved with the table (TableProperties' width and height), so
// the reader shows the table at the size it was given.
//
// Works under CSS zoom (the eNote builder zooms its pages): sizes are measured on screen and turned
// back into the page's own pixels.

const MIN_W = 60 // px on screen

export function attachTableCornerResize(editor: any): () => void {
  if (!editor?.commands?.get('tableWidth')) return () => {}

  const handle = document.createElement('div')
  handle.className = 'ck-table-corner-handle'
  handle.title = 'Drag to make the table bigger or smaller'
  Object.assign(handle.style, {
    position: 'fixed',
    width: '12px',
    height: '12px',
    marginLeft: '-7px',
    marginTop: '-7px',
    background: '#185abd',
    border: '2px solid #fff',
    borderRadius: '2px',
    boxShadow: '0 1px 3px rgba(0,0,0,.35)',
    cursor: 'nwse-resize',
    zIndex: '61',
    display: 'none',
    touchAction: 'none'
  } as Partial<CSSStyleDeclaration>)
  document.body.appendChild(handle)

  let figure: HTMLElement | null = null
  let dragging = false
  let raf = 0

  const selectedTable = () => {
    const sel = editor.model.document.selection
    const el = sel.getSelectedElement?.()
    if (el?.is?.('element', 'table')) return el
    const pos = sel.getFirstPosition?.()
    return pos ? pos.findAncestor('table') : null
  }
  const tableFigure = (): HTMLElement | null => {
    const table = selectedTable()
    if (!table) return null
    const viewEl = editor.editing.mapper.toViewElement(table)
    const dom = viewEl ? editor.editing.view.domConverter.mapViewToDom(viewEl) : null
    return dom instanceof HTMLElement ? dom : null
  }

  const place = () => {
    raf = 0
    if (dragging) return
    const focused = editor.editing.view.document.isFocused
    figure = !editor.isReadOnly && focused ? tableFigure() : null
    const r = figure?.getBoundingClientRect()
    if (!figure || !r || !r.width || r.bottom < 0 || r.top > window.innerHeight) {
      handle.style.display = 'none'
      return
    }
    handle.style.display = 'block'
    handle.style.left = `${r.right}px`
    handle.style.top = `${r.bottom}px`
  }
  const schedule = () => { if (!raf) raf = requestAnimationFrame(place) }

  // ---- dragging ----
  let startX = 0, startY = 0, startW = 0, startH = 0, areaW = 0, zoom = 1, naturalH = 0
  let newWidth: string | null = null
  let newHeight: string | null | undefined // undefined: leave the height alone; null: clear it
  const table = () => figure?.querySelector('table') as HTMLElement | null

  const onMove = (e: PointerEvent) => {
    if (!dragging || !figure) return
    e.preventDefault()
    const w = Math.max(MIN_W, Math.min(areaW, startW + (e.clientX - startX)))
    const pct = Math.round((w / areaW) * 10000) / 100
    newWidth = pct >= 99.5 ? '100%' : `${pct}%`
    figure.style.width = newWidth
    const dy = e.clientY - startY
    if (Math.abs(dy) > 3) {
      const h = Math.round((startH + dy) / zoom)
      // as small as its writing allows: shorter than that just takes the height off
      newHeight = h <= naturalH + 1 ? null : `${h}px`
      figure.style.height = newHeight ?? ''
      const t = table()
      if (t) t.style.height = newHeight ? '100%' : ''
    }
    handle.style.left = `${figure.getBoundingClientRect().right}px`
    handle.style.top = `${figure.getBoundingClientRect().bottom}px`
  }

  const onUp = () => {
    if (!dragging) return
    dragging = false
    window.removeEventListener('pointermove', onMove)
    window.removeEventListener('pointerup', onUp)
    window.removeEventListener('pointercancel', onUp)
    document.body.style.cursor = ''
    const width = newWidth
    const height = newHeight
    if (width || height !== undefined) {
      // one undo step for the whole drag
      const batch = editor.model.createBatch()
      if (width) editor.execute('tableWidth', { value: width, batch })
      if (height !== undefined && editor.commands.get('tableHeight')) editor.execute('tableHeight', { value: height ?? undefined, batch })
    }
    editor.editing.view.focus()
    schedule()
  }

  const onDown = (e: PointerEvent) => {
    if (!figure || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    const r = figure.getBoundingClientRect()
    const area = (figure.parentElement ?? figure).getBoundingClientRect()
    zoom = figure.offsetHeight ? r.height / figure.offsetHeight : 1
    startX = e.clientX
    startY = e.clientY
    startW = r.width
    startH = r.height
    areaW = area.width || r.width
    // the table's height with only its writing in it (for "as small as it goes")
    const oldH = figure.style.height
    const t = table()
    const oldTH = t?.style.height ?? ''
    figure.style.height = 'auto'
    if (t) t.style.height = 'auto'
    naturalH = figure.offsetHeight
    figure.style.height = oldH
    if (t) t.style.height = oldTH
    newWidth = null
    newHeight = undefined
    dragging = true
    document.body.style.cursor = 'nwse-resize'
    window.addEventListener('pointermove', onMove)
    window.addEventListener('pointerup', onUp)
    window.addEventListener('pointercancel', onUp)
  }
  handle.addEventListener('pointerdown', onDown)
  // keeps the caret in the table while the handle is pressed
  handle.addEventListener('mousedown', e => e.preventDefault())

  const sel = editor.model.document.selection
  sel.on('change:range', schedule)
  editor.model.document.on('change', schedule)
  editor.editing.view.document.on('change:isFocused', schedule)
  editor.ui.on('update', schedule)
  window.addEventListener('scroll', schedule, true)
  window.addEventListener('resize', schedule)

  return () => {
    if (raf) cancelAnimationFrame(raf)
    onUp()
    sel.off('change:range', schedule)
    editor.model.document.off('change', schedule)
    editor.editing.view.document.off('change:isFocused', schedule)
    editor.ui.off('update', schedule)
    window.removeEventListener('scroll', schedule, true)
    window.removeEventListener('resize', schedule)
    handle.remove()
  }
}
