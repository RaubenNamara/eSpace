# Copy the live server's nightly database backups to this computer, so a copy lives off the server.
#
# ops/backup-databases.sh makes a backup of every school's database each night, but it keeps them
# on the same cPanel account as the site: if that account is lost, so are the backups. This copies
# the nightly folders you don't have yet down to a folder here, and keeps the newest 30 nights.
# It only reads from the server; nothing there is changed.
#
#     .\ops\pull-backups.ps1                 copy now
#     .\ops\pull-backups.ps1 -Install        also copy every day at 09:00 by itself (Task Scheduler)
#     .\ops\pull-backups.ps1 -To D:\Backups  somewhere else (an external drive, a synced folder)
#
# The backups hold every learner's and teacher's records: keep the folder on a computer only you
# use, and don't put it anywhere public.
#
# Needs the SSH key C:\Users\HP\.ssh\espace_deploy (the same one as deploy-live.ps1).
param(
    [string]$To = (Join-Path $env:USERPROFILE 'TusomeBackups'),
    [int]$Keep = 30,
    [switch]$Install
)

$ErrorActionPreference = 'Stop'
$Key = Join-Path $env:USERPROFILE '.ssh\espace_deploy'
$Server = 'smacon@server1.stmark.sc.ug'
$Remote = 'db_backups/nightly'

if ($Install) {
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$PSCommandPath`" -To `"$To`" -Keep $Keep"
    $trigger = New-ScheduledTaskTrigger -Daily -At 9am
    $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -RunOnlyIfNetworkAvailable
    Register-ScheduledTask -TaskName 'Tusome - copy database backups' -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
    Write-Host "Installed: every day at 09:00 (or as soon as the computer is on), into $To" -ForegroundColor Green
}

New-Item -ItemType Directory -Force $To | Out-Null
$ssh = @('-i', $Key, '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=20')

# the nightly folders on the server (YYYY-MM-DD), newest last
$nights = ssh @ssh $Server "ls -1 $Remote 2>/dev/null" | Where-Object { $_ -match '^\d{4}-\d{2}-\d{2}$' } | Sort-Object
if ($LASTEXITCODE -ne 0 -or -not $nights) {
    Write-Host "No nightly backups found on the server (is the backup cron job installed? see ops/backup-databases.sh)." -ForegroundColor Red
    exit 1
}

$new = 0
foreach ($night in $nights) {
    $dest = Join-Path $To $night
    if (Test-Path (Join-Path $dest '.complete')) { continue }
    New-Item -ItemType Directory -Force $dest | Out-Null
    scp @ssh -q "${Server}:$Remote/$night/*" "$dest\"
    if ($LASTEXITCODE -ne 0) {
        Write-Host "Copying $night failed - it is tried again next time." -ForegroundColor Yellow
        continue
    }
    # a night still being written on the server is copied again next time
    if ($night -ne $nights[-1]) { New-Item -ItemType File -Force (Join-Path $dest '.complete') | Out-Null }
    $new++
    Write-Host "Copied $night ($((Get-ChildItem $dest -File | Measure-Object Length -Sum).Sum / 1MB -as [int]) MB)"
}

# keep the newest $Keep nights here
Get-ChildItem $To -Directory | Where-Object { $_.Name -match '^\d{4}-\d{2}-\d{2}$' } | Sort-Object Name -Descending |
    Select-Object -Skip $Keep | ForEach-Object { Remove-Item -Recurse -Force -Confirm:$false $_.FullName }

$latest = (Get-ChildItem $To -Directory | Sort-Object Name | Select-Object -Last 1).Name
Write-Host "Done: $new night(s) copied. Newest backup here: $latest, in $To" -ForegroundColor Green
