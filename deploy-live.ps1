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
mkdir -p $D/backend/app $D/backend/routes $D/backend/config $D/backend/public $D/backend/scripts $D/backend/resources $D/database/migrations $D/assets
cp -rf frontend/dist/. $D/
cp -rf backend/app/. $D/backend/app/
cp -rf backend/routes/. $D/backend/routes/
cp -rf backend/config/. $D/backend/config/
cp -rf backend/public/. $D/backend/public/
cp -rf backend/scripts/. $D/backend/scripts/
# the user manual the Tusome Assistant answers from
cp -rf backend/resources/. $D/backend/resources/
cp -rf database/migrations/. $D/database/migrations/
echo "LIVE: $(git log --oneline -1 | cut -c1-90)"
# every school's database updates (database/migrations) - as the developer portal's Updates does
if ! php $D/backend/scripts/update_schools.php run < /dev/null; then
  echo "DATABASE UPDATES STOPPED for a school - read the line above; the portal's Updates tab shows it too."
fi
# what git has, so the health check can name files left behind on the server (cp never deletes)
mkdir -p $D/backend/storage
git ls-files backend/app backend/config backend/public backend/routes backend/scripts > $D/backend/storage/deploy-manifest.new
mv -f $D/backend/storage/deploy-manifest.new $D/backend/storage/deploy-manifest.txt
echo "HEALTH CHECK:"
if ! php $D/backend/scripts/health.php < /dev/null; then
  echo "HEALTH NEEDS A LOOK - read the lines above."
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

# 3. Smoke check from outside, as a visitor: the site, the API and sign-in answer as they should
$Site = if ($env:TUSOME_SMOKE_SITE) { $env:TUSOME_SMOKE_SITE } else { 'https://tusome.ug' }
function Get-Status([string]$Method, [string]$Url, [string]$Body) {
    try {
        $params = @{ Uri = $Url; Method = $Method; UseBasicParsing = $true; TimeoutSec = 30; Headers = @{ Origin = $Site } }
        if ($Body) { $params.Body = $Body; $params.ContentType = 'application/json' }
        $r = Invoke-WebRequest @params
        return @{ Code = [int]$r.StatusCode; Text = [string]$r.Content }
    } catch {
        $resp = $_.Exception.Response
        if ($resp) {
            $text = ''
            if ($_.ErrorDetails -and $_.ErrorDetails.Message) { $text = $_.ErrorDetails.Message }
            else { try { $text = (New-Object System.IO.StreamReader($resp.GetResponseStream())).ReadToEnd() } catch {} }
            return @{ Code = [int]$resp.StatusCode; Text = $text }
        }
        return @{ Code = 0; Text = $_.Exception.Message }
    }
}
$smoke = @(
    @{ Name = 'Home page'; Method = 'GET'; Url = "$Site/"; Body = $null; Ok = { param($r) $r.Code -eq 200 -and $r.Text -match 'id="app"' } },
    @{ Name = 'Health'; Method = 'GET'; Url = "$Site/api/health"; Body = $null; Ok = { param($r) $r.Code -eq 200 -and $r.Text -match '"status":"(ok|degraded)"' } },
    @{ Name = 'Sign-in (wrong password)'; Method = 'POST'; Url = "$Site/api/auth/login"; Body = '{"identifier":"smoke.check","password":"not-a-password"}'; Ok = { param($r) $r.Code -eq 401 -and $r.Text -match '"success":false' } }
)
$failedSmoke = 0
foreach ($s in $smoke) {
    $r = Get-Status $s.Method $s.Url $s.Body
    if (& $s.Ok $r) {
        Write-Host ("  ok    {0} ({1})" -f $s.Name, $r.Code) -ForegroundColor Green
    } else {
        $failedSmoke++
        $snippet = if ($r.Text) { $r.Text.Substring(0, [Math]::Min(160, $r.Text.Length)) } else { '' }
        Write-Host ("  FAIL  {0}: got {1} {2}" -f $s.Name, $r.Code, $snippet) -ForegroundColor Red
    }
}
if ($failedSmoke -gt 0) {
    Write-Host "SMOKE CHECK FAILED ($failedSmoke) - the live site may be broken. Check ~/logs/tusome_ug.php.error.log now." -ForegroundColor Red
    exit 3
}
Write-Host "Smoke check passed." -ForegroundColor Green
