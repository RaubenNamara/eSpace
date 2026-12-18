// Word-like side handles for pictures in CKEditor: when a picture is selected, a small bar sits in
// the middle of each of its four sides. Dragging one changes that side only:
//   right / left  - the picture gets wider or narrower (its height stays)
//   bottom / top  - the picture gets taller or shorter (its width stays)
// so a picture can be stretched or squeezed on any side. CKEditor's own corner handles still resize
// it keeping its shape, and its size menu (Original, 25%, 50%, 75%) puts the shape back.
//
// The size is saved with the picture as CKEditor's own resizedWidth (a share of the line, %) and
// resizedHeight (page px), so the reader shows it at the size it was given. One drag is one undo step.
//
// Works under CSS zoom (the eNote builder zooms its pages): sizes are measured on screen and turned
// back into the page's own pixels.

type Side = 'top' | 'right' | 'bottom' | 'left'

const SIDES: Side[] = ['top', 'right', 'bottom', 'left']
const MIN_PX = 24 // smallest side, page px
const MAX_H = 600 // tallest a picture may be (enote-sheet.css: pictures never pass one page's writing)

export function attachImageSideResize(editor: any): () => void {
  if (!editor?.plugins?.has?.('ImageUtils')) return () => {}
  const imageUtils = editor.plugins.get('ImageUtils')

  const handles = {} as Record<Side, HTMLDivElement>
  for (const side of SIDES) {
    const h = document.createElement('div')
    h.className = `ck-image-side-handle ck-image-side-handle--${side}`
    const across = side === 'left' || side === 'right'
    h.title = across ? 'Drag to make the picture wider or narrower' : 'Drag to make the picture taller or shorter'
    Object.assign(h.style, {
      position: 'fixed',
      width: across ? '8px' : '22px',
      height: across ? '22px' : '8px',
      marginLeft: across ? '-4px' : '-11px',
      marginTop: across ? '-11px' : '-4px',
      background: '#fff',
      border: '2px solid #185abd',
      borderRadius: '3px',
      boxShadow: '0 1px 3px rgba(0,0,0,.35)',
      cursor: across ? 'ew-resize' : 'ns-resize',
      zIndex: '61',
      display: 'none',
      touchAction: 'none',
      boxSizing: 'border-box'
    } as Partial<CSSStyleDeclaration>)
    document.body.appendChild(h)
    handles[side] = h
  }

  let model: any = null // the selected imageBlock / imageInline
  let box: HTMLElement | null = null // what carries the size: the figure (block) or the img (inline)
  let dragging: Side | null = null
  let raf = 0

  const selectedImage = () => {
    const el = editor.model.document.selection.getSelectedElement?.()
    return el && imageUtils.isImage(el) ? el : null
  }
  const sizeBox = (el: any): HTMLElement | null => {
    const viewEl = editor.editing.mapper.toViewElement(el)
    const dom = viewEl ? editor.editing.view.domConverter.mapViewToDom(viewEl) : null
    if (!(dom instanceof HTMLElement)) return null
    // an inline picture's size sits on its img; a block picture's on its figure
    return el.is('element', 'imageInline') ? (dom.querySelector('img') ?? dom) : dom
  }

  const hide = () => { for (const s of SIDES) handles[s].style.display = 'none' }
  const show = (r: DOMRect) => {
    const mx = r.left + r.width / 2
    const my = r.top + r.height / 2
    const at = { top: [mx, r.top], right: [r.right, my], bottom: [mx, r.bottom], left: [r.left, my] } as Record<Side, number[]>
    for (const s of SIDES) {
      handles[s].style.display = 'block'
      handles[s].style.left = `${at[s][0]}px`
      handles[s].style.top = `${at[s][1]}px`
    }
  }

  const place = () => {
    raf = 0
    if (dragging) return
    const focused = editor.editing.view.document.isFocused
    model = !editor.isReadOnly && focused ? selectedImage() : null
    box = model ? sizeBox(model) : null
    const r = box?.getBoundingClientRect()
    if (!box || !r || !r.width || r.bottom < 0 || r.top > window.innerHeight) { hide(); return }
    show(r)
  }
  const schedule = () => { if (!raf) raf = requestAnimationFrame(place) }

  // ---- dragging ----
  let startX = 0, startY = 0, startW = 0, startH = 0, areaW = 0, zoom = 1
  let newWidth: string | null = null
  let newHeight: string | null = null
  let oldStyleW = '', oldStyleH = ''

  const onMove = (e: PointerEvent) => {
    if (!dragging || !box) return
    e.preventDefault()
    const dx = e.clientX - startX
    const dy = e.clientY - startY
    if (dragging === 'left' || dragging === 'right') {
      const w = Math.max(MIN_PX * zoom, Math.min(areaW, startW + (dragging === 'right' ? dx : -dx)))
      const pct = Math.round((w / areaW) * 10000) / 100
      newWidth = pct >= 99.5 ? '100%' : `${pct}%`
      box.style.width = newWidth
    } else {
      const h = Math.round(Math.max(MIN_PX, Math.min(MAX_H, (startH + (dragging === 'bottom' ? dy : -dy)) / zoom)))
      newHeight = `${h}px`
      box.style.height = newHeight
    }
    show(box.getBoundingClientRect())
  }

  const onUp = () => {
    if (!dragging) return
    dragging = null
    window.removeEventListener('pointermove', onMove)
    window.removeEventListener('pointerup', onUp)
    window.removeEventListener('pointercancel', onUp)
    document.body.style.cursor = ''
    const el = model
    if (el && box && (newWidth || newHeight)) {
      // the side not dragged keeps the size it had on screen, so only the dragged side changes
      const width = newWidth ?? `${Math.round((startW / areaW) * 10000) / 100}%`
      const height = newHeight ?? `${Math.round(startH / zoom)}px`
      // back to what the editor drew, then the model redraws it (one undo step)
      box.style.width = oldStyleW
      box.style.height = oldStyleH
      editor.model.change((writer: any) => {
        writer.setAttribute('resizedWidth', width, el)
        writer.setAttribute('resizedHeight', height, el)
      })
    }
    editor.editing.view.focus()
    schedule()
  }

  const onDown = (side: Side) => (e: PointerEvent) => {
    if (!box || !model || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    const r = box.getBoundingClientRect()
    zoom = box.offsetHeight ? r.height / box.offsetHeight : 1
    // the line the picture sits in: its width is a share of that
    const area = (box.parentElement ?? box).getBoundingClientRect()
    startX = e.clientX
    startY = e.clientY
    startW = r.width
    startH = r.height
    areaW = area.width || r.width
    oldStyleW = box.style.width
    oldStyleH = box.style.height
    // fix both sides as they are now, so the picture doesn't jump when its shape is freed
    box.style.width = `${Math.round((startW / areaW) * 10000) / 100}%`
    box.style.height = `${Math.round(startH / zoom)}px`
    newWidth = null
    newHeight = null
    dragging = side
    document.body.style.cursor = handles[side].style.cursor
    window.addEventListener('pointermove', onMove)
    window.addEventListener('pointerup', onUp)
    window.addEventListener('pointercancel', onUp)
  }
  const downs = {} as Record<Side, (e: PointerEvent) => void>
  const keepSelection = (e: MouseEvent) => e.preventDefault()
  for (const s of SIDES) {
    downs[s] = onDown(s)
    handles[s].addEventListener('pointerdown', downs[s])
    // keeps the picture selected while a handle is pressed
    handles[s].addEventListener('mousedown', keepSelection)
  }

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
    for (const s of SIDES) handles[s].remove()
  }
}
