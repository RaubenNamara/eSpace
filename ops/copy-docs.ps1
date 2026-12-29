# Copy Tusome's documentation to Documents\Tusome Documentation, for the developers who come next.
# Run after every documentation change (Claude runs it each time it updates the docs):
#     .\ops\copy-docs.ps1
#
# Copies README.md, docs\ (guides, plans, mockups) and the user manual
# (backend\resources\manual), writes "00 - READ ME FIRST.md" listing them, and makes the PDFs
# (ops\docs-pdf.mjs): "Tusome Documentation.pdf" with everything, and one PDF per document in PDF\.
# Old copies of files that still exist are replaced. Files no longer in the repo are left in place.

$ErrorActionPreference = 'Stop'
$Repo = Split-Path -Parent $PSScriptRoot
$Out = Join-Path ([Environment]::GetFolderPath('MyDocuments')) 'Tusome Documentation'

New-Item -ItemType Directory -Force -Path $Out, (Join-Path $Out 'docs'), (Join-Path $Out 'user manual') | Out-Null
Copy-Item (Join-Path $Repo 'README.md') (Join-Path $Out 'README.md') -Force
Copy-Item (Join-Path $Repo 'docs\*') (Join-Path $Out 'docs') -Recurse -Force
Copy-Item (Join-Path $Repo 'backend\resources\manual\*.md') (Join-Path $Out 'user manual') -Force

$commit = (git -C $Repo log -1 --format='%h %s' 2>$null)
$guides = Get-ChildItem (Join-Path $Out 'docs') -Filter *.md | Sort-Object Name | ForEach-Object {
    $title = (Get-Content $_.FullName -TotalCount 1) -replace '^#\s*', ''
    "- docs\$($_.Name): $title"
}
$manuals = Get-ChildItem (Join-Path $Out 'user manual') -Filter *.md | Sort-Object Name | ForEach-Object { "- user manual\$($_.Name)" }

@"
# Tusome documentation

A copy of the documentation in the Tusome repository (github.com/RaubenNamara/eSpace), for the
developers who come after us. The repository is the original: when the two differ, trust the repository.

Copied $(Get-Date -Format 'd MMM yyyy, HH:mm'), from commit $commit.

## The PDFs
- Tusome Documentation.pdf: everything below in one book, with a cover and contents
- PDF\: the same documents, one PDF each

## Start here
- README.md: what Tusome is, how to set it up, how to deploy, and where everything is

## Guides for developers
$($guides -join "`n")

## The user manual
What the in-app Assistant answers from. Update it with every feature change.
$($manuals -join "`n")

The .md files open in VS Code (Ctrl+Shift+V for the formatted view), or in Notepad.
"@ | Set-Content -Path (Join-Path $Out '00 - READ ME FIRST.md') -Encoding UTF8

Write-Host 'Making the PDFs...'
node (Join-Path $Repo 'ops\docs-pdf.mjs') $Out
if ($LASTEXITCODE -ne 0) { throw 'Making the PDFs failed (the .md copies are in place).' }

Write-Host "Documentation copied to $Out" -ForegroundColor Green
