# Deploy Tusome to the live server over SSH - no cPanel needed.
#
# Does what cPanel's "Update from Remote" + "Deploy HEAD Commit" did: the server's copy of the
# repo (~/repositories/eSpace) takes the latest main from GitHub, then the same copy steps as
# .cpanel.yml put it into the live site (~/public_html/eSpace).
#
# Then every school's database updates (database/migrations) are run, as the developer portal's
# Updates tab does - a school that stops with an error is shown and recorded there.
#
# Use: push to GitHub first (frontend/dist rebuilt and committed), then in the VS Code terminal:
#     .\deploy-live.ps1
#
# Needs the SSH key C:\Users\HP\.ssh\espace_deploy (authorised on the server for smacon).

$ErrorActionPreference = 'Stop'
$Key = Join-Path $env:USERPROFILE '.ssh\espace_deploy'
$Server = 'smacon@server1.stmark.sc.ug'

# 1. What is about to go live: the newest commit on GitHub's main
Set-Location $PSScriptRoot
git fetch -q origin main
$local = (git rev-parse HEAD).Trim()
$remote = (git rev-parse origin/main).Trim()
if ($local -ne $remote) {
    Write-Host "Note: your local commit ($($local.Substring(0,9))) is not what is on GitHub ($($remote.Substring(0,9)))." -ForegroundColor Yellow
    Write-Host "      The server deploys GitHub's main. Push first if you meant to send your own work." -ForegroundColor Yellow
}
Write-Host "Deploying $($remote.Substring(0,9)): $(git log -1 --format=%s origin/main | Select-Object -First 1)" -ForegroundColor Cyan

# 2. On the server: update the repo, then copy into the live site (as .cpanel.yml does)
$remoteScript = @'
# In braces so bash reads the whole script before running any of it (a half-sent script then runs
# nothing at all, instead of stopping halfway), and git / php get no stdin to read from.
{
set -e
cd ~/repositories/eSpace
git pull --ff-only -q origin main < /dev/null
D=$HOME/public_html/eSpace
mkdir -p $D/backend/app $D/backend/routes $D/backend/config $D/backend/public $D/backend/scripts $D/database/migrations $D/assets
cp -rf frontend/dist/. $D/
cp -rf backend/app/. $D/backend/app/
cp -rf backend/routes/. $D/backend/routes/
cp -rf backend/config/. $D/backend/config/
cp -rf backend/public/. $D/backend/public/
cp -rf backend/scripts/. $D/backend/scripts/
cp -rf database/migrations/. $D/database/migrations/
echo "LIVE: $(git log --oneline -1 | cut -c1-90)"
# every school's database updates (database/migrations) - as the developer portal's Updates does
if ! php $D/backend/scripts/update_schools.php run < /dev/null; then
  echo "DATABASE UPDATES STOPPED for a school - read the line above; the portal's Updates tab shows it too."
fi
}
'@

# PowerShell would send Windows line endings, which bash on the server can't read
# Windows PowerShell adds a Windows line end (\r\n) after what it pipes into ssh, so bash saw the
# last line as "fi\r" and the script as unfinished. A comment last: its stray \r does nothing.
$remoteScript = ($remoteScript -replace "`r", '') + "`n# end of deploy script"
$remoteScript | ssh -i $Key -o BatchMode=yes -o ConnectTimeout=20 $Server 'bash -s'
if ($LASTEXITCODE -ne 0) {
    Write-Host "Deploy FAILED (exit $LASTEXITCODE) - nothing after the error was copied. Read the message above." -ForegroundColor Red
    exit $LASTEXITCODE
}
Write-Host "Deployed. Every school's database updates were run too (see the lines above)." -ForegroundColor Green
