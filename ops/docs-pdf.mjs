// Tusome's documentation as PDFs, for the developers who come next. Run by ops/copy-docs.ps1:
//     node ops/docs-pdf.mjs "<output folder>"
//
// Makes "Tusome Documentation.pdf" (everything, with a cover and contents) and one PDF per
// document in "<output folder>\PDF". Markdown is turned into HTML with markdown-it (from
// frontend/node_modules) and printed to PDF by Microsoft Edge, headless.
import { createRequire } from 'node:module'
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync, rmSync, mkdtempSync } from 'node:fs'
import { join, dirname, basename } from 'node:path'
import { tmpdir } from 'node:os'
import { fileURLToPath, pathToFileURL } from 'node:url'

const repo = dirname(dirname(fileURLToPath(import.meta.url)))
const out = process.argv[2]
if (!out) {
  console.error('Usage: node ops/docs-pdf.mjs "<output folder>"')
  process.exit(1)
}
const require = createRequire(join(repo, 'frontend', 'package.json'))
let MarkdownIt
try {
  MarkdownIt = require('markdown-it')
} catch {
  console.error('markdown-it not found: run npm install in frontend/ first.')
  process.exit(1)
}
const EDGE = ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe'].find(existsSync)
if (!EDGE) {
  console.error('Microsoft Edge not found: it prints the PDFs.')
  process.exit(1)
}

const md = new MarkdownIt({ html: false, linkify: true, typographer: false })
const commit = (() => {
  try { return execFileSync('git', ['-C', repo, 'log', '-1', '--format=%h %s'], { encoding: 'utf8' }).trim() } catch { return '' }
})()
const today = new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })

// The documents, in reading order
const docsDir = join(repo, 'docs')
const manualDir = join(repo, 'backend', 'resources', 'manual')
const order = ['security.md', 'checks-and-monitoring.md', 'promotion.md', 'database-scaling.md']
const guideFiles = readdirSync(docsDir).filter(f => f.endsWith('.md')).sort((a, b) => (order.indexOf(a) + 1 || 99) - (order.indexOf(b) + 1 || 99) || a.localeCompare(b))
const manualOrder = ['everyone.md', 'student.md', 'teacher.md', 'hod.md', 'admin.md']
const manualFiles = readdirSync(manualDir).filter(f => f.endsWith('.md')).sort((a, b) => (manualOrder.indexOf(a) + 1 || 99) - (manualOrder.indexOf(b) + 1 || 99))
const manualTitles = { everyone: 'User manual: everyone', student: 'User manual: students', teacher: 'User manual: teachers', hod: 'User manual: heads of department', admin: 'User manual: administrators' }

const docs = [
  { id: 'readme', part: 'Start here', file: join(repo, 'README.md'), pdf: 'README' },
  ...guideFiles.map(f => ({ id: f.replace('.md', ''), part: 'Guides for developers', file: join(docsDir, f), pdf: f.replace('.md', '') })),
  ...manualFiles.map(f => ({ id: 'manual-' + f.replace('.md', ''), part: 'User manual', file: join(manualDir, f), pdf: 'User manual - ' + f.replace('.md', ''), title: manualTitles[f.replace('.md', '')] })),
]

/** The manual files carry lines for the Assistant (Audience, Q:, Keywords:): readable, but not for print */
function prepare(text, isManual) {
  let t = text.replace(/\r\n/g, '\n').replace(/<!--[\s\S]*?-->/g, '')
  if (isManual) {
    t = t.replace(/^# Audience:.*$/m, '')
      .replace(/^Q: .*\n?/gm, '')
      .replace(/^Keywords: .*\n?/gm, '')
  }
  return t
}

for (const d of docs) {
  const raw = prepare(readFileSync(d.file, 'utf8'), d.part === 'User manual')
  d.html = md.render(raw)
  const h1 = raw.match(/^#\s+(.+)$/m)
  d.title = d.title || (h1 ? h1[1].trim() : basename(d.file))
  if (d.part === 'User manual') d.html = `<h1>${d.title}</h1>` + d.html
}

const css = `
@page { size: A4; margin: 18mm 16mm 18mm 16mm; }
* { box-sizing: border-box; }
body { font-family: "Segoe UI", Inter, Arial, sans-serif; font-size: 10.5pt; line-height: 1.5; color: #1f2937; margin: 0; }
h1 { font-size: 20pt; color: #312e81; margin: 0 0 10pt; padding-bottom: 6pt; border-bottom: 2pt solid #4338ca; }
h2 { font-size: 14pt; color: #3730a3; margin: 18pt 0 6pt; break-after: avoid; }
h3 { font-size: 11.5pt; color: #1f2937; margin: 14pt 0 4pt; break-after: avoid; }
p, li { orphans: 3; widows: 3; }
a { color: #4338ca; text-decoration: none; }
code { font-family: Consolas, "Cascadia Mono", monospace; font-size: 9pt; background: #f3f4f6; padding: 0 3pt; border-radius: 3pt; }
pre { background: #f3f4f6; border: 1pt solid #e5e7eb; border-radius: 4pt; padding: 8pt; white-space: pre-wrap; word-break: break-word; break-inside: avoid; }
pre code { background: none; padding: 0; }
table { border-collapse: collapse; width: 100%; margin: 8pt 0; font-size: 9.5pt; break-inside: auto; }
th, td { border: 1pt solid #d1d5db; padding: 4pt 6pt; text-align: left; vertical-align: top; }
th { background: #eef2ff; color: #312e81; }
tr { break-inside: avoid; }
blockquote { border-left: 3pt solid #c7a24a; margin: 8pt 0; padding: 2pt 10pt; color: #4b5563; }
hr { border: none; border-top: 1pt solid #e5e7eb; margin: 14pt 0; }
.doc { break-before: page; }
.cover { height: 250mm; display: flex; flex-direction: column; justify-content: center; }
.cover .brand { font-size: 40pt; font-weight: 700; color: #312e81; letter-spacing: -1pt; }
.cover .brand span { color: #c7a24a; }
.cover .sub { font-size: 16pt; color: #374151; margin-top: 6pt; }
.cover .meta { margin-top: 40pt; font-size: 10pt; color: #6b7280; line-height: 1.7; }
.toc h1 { border: none; }
.toc .part { margin: 14pt 0 4pt; font-weight: 700; color: #3730a3; }
.toc ol { margin: 0; padding-left: 18pt; }
.toc li { margin: 2pt 0; }
.part-page { break-before: page; height: 240mm; display: flex; align-items: center; }
.part-page div { font-size: 26pt; font-weight: 700; color: #312e81; border-left: 6pt solid #c7a24a; padding-left: 14pt; }
`

const page = (title, body) => `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${title}</title><style>${css}</style></head><body>${body}</body></html>`

function printPdf(html, pdfPath) {
  const work = mkdtempSync(join(tmpdir(), 'tusome-docs-'))
  const htmlPath = join(work, 'doc.html')
  writeFileSync(htmlPath, html, 'utf8')
  execFileSync(EDGE, [
    '--headless=new', '--disable-gpu', '--no-pdf-header-footer', '--no-first-run',
    `--user-data-dir=${join(work, 'profile')}`,
    `--print-to-pdf=${pdfPath}`, pathToFileURL(htmlPath).href,
  ], { stdio: 'ignore', timeout: 120000 })
  rmSync(work, { recursive: true, force: true })
  if (!existsSync(pdfPath)) throw new Error('Edge did not write ' + pdfPath)
}

mkdirSync(join(out, 'PDF'), { recursive: true })

// The whole book
const parts = [...new Set(docs.map(d => d.part))]
const cover = `<section class="cover">
  <div class="brand">Tusome<span>.</span></div>
  <div class="sub">Documentation for developers</div>
  <div class="meta">Made ${today}<br>From commit ${commit.replace(/</g, '&lt;')}<br>
  The repository (github.com/RaubenNamara/eSpace) is the original: when this book and the repository differ, trust the repository.</div>
</section>`
const toc = `<section class="toc doc"><h1>Contents</h1>${parts.map(p => `<div class="part">${p}</div><ol>${docs.filter(d => d.part === p).map(d => `<li><a href="#${d.id}">${d.title}</a></li>`).join('')}</ol>`).join('')}</section>`
const body = parts.map(p => `<section class="part-page"><div>${p}</div></section>` + docs.filter(d => d.part === p).map(d => `<section class="doc" id="${d.id}">${d.html}</section>`).join('')).join('')
if (process.env.DOCS_KEEP_HTML) writeFileSync(join(out, 'book.html'), page('Tusome Documentation', cover + toc + body), 'utf8')
printPdf(page('Tusome Documentation', cover + toc + body), join(out, 'Tusome Documentation.pdf'))
console.log('  Tusome Documentation.pdf')

// One PDF per document
for (const d of docs) {
  const file = join(out, 'PDF', d.pdf + '.pdf')
  printPdf(page(d.title, `<section>${d.html}</section>`), file)
  console.log('  PDF\\' + d.pdf + '.pdf')
}
