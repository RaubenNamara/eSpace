import { describe, expect, it, vi } from 'vitest'
import JSZip from 'jszip'

vi.mock('../equationImage', () => ({
  EQUATION_ALT: 'Equation: ',
  drawEquation: async () => ({ blob: new Blob(['x'], { type: 'image/png' }), width: 30, height: 20 })
}))
vi.mock('axios', () => ({ default: { post: async () => ({ data: { url: '/uploads/enotes/eq.png' } }) } }))
// mammoth's Node build takes a Buffer where its browser build takes an ArrayBuffer
vi.mock('mammoth', async original => {
  const mammoth = await original<any>()
  const m = mammoth.default ?? mammoth
  return { images: m.images, convertToHtml: (input: any, options: any) => m.convertToHtml({ buffer: Buffer.from(input.arrayBuffer) }, options) }
})
import { readWordDocument } from '../wordImport'

describe('Word document import', () => {
  it("keeps Word's equations, where they were", async () => {
    const zip = new JSZip()
    zip.file('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
    zip.file('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>')
    zip.file('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><w:body><w:p><w:r><w:t xml:space="preserve">Find </w:t></w:r><m:oMath><m:sSup><m:sSupPr><m:ctrlPr><w:rPr/></m:ctrlPr></m:sSupPr><m:e><m:r><w:rPr/><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath><w:r><w:t xml:space="preserve"> now</w:t></w:r></w:p><w:p><m:oMathPara><m:oMath><m:r><m:t>a=b</m:t></m:r></m:oMath></m:oMathPara></w:p></w:body></w:document>')
    const bytes = await zip.generateAsync({ type: 'arraybuffer' })
    const file = { name: 'notes.docx', size: bytes.byteLength, arrayBuffer: async () => bytes } as unknown as File
    const { html } = await readWordDocument(file)
    expect(html).toBe('<p>Find <img src="/uploads/enotes/eq.png" alt="Equation: x^{2}" width="30" height="20"> now</p><p><img src="/uploads/enotes/eq.png" alt="Equation: a=b" width="30" height="20"></p>')
  })
})
