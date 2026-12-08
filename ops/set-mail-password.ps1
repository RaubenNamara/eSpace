# Sets a new password for one of the tusome.ug mailboxes (support, admin, ceo, cto, cpo) on the
# live server - cPanel, which used to do this, has expired.
#
#   .\ops\set-mail-password.ps1            # support@tusome.ug
#   .\ops\set-mail-password.ps1 -Box admin # admin@tusome.ug
#
# The password is typed here (hidden), sent over SSH on stdin (never on a command line) and only
# its SHA-512 hash is stored, in ~/etc/tusome.ug/shadow, as cPanel did. A copy of the old file is
# kept next to it (shadow.bak-<date>). Needs the SSH key C:\Users\HP\.ssh\espace_deploy.
param([ValidateSet('support', 'admin', 'ceo', 'cto', 'cpo')][string]$Box = 'support')

$Key = Join-Path $env:USERPROFILE '.ssh\espace_deploy'
$Server = 'smacon@server1.stmark.sc.ug'

$p1 = Read-Host "New password for $Box@tusome.ug" -AsSecureString
$p2 = Read-Host 'Type it again' -AsSecureString
$plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($p1))
$again = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($p2))
if ($plain -ne $again) { Write-Host 'The two passwords are different - nothing changed.' -ForegroundColor Red; exit 1 }
if ($plain.Length -lt 10) { Write-Host 'Use at least 10 characters - nothing changed.' -ForegroundColor Red; exit 1 }

$remote = @"
set -e
F=`$HOME/etc/tusome.ug/shadow
grep -q '^$($Box):' `$F || { echo No such mailbox; exit 1; }
H=`$(head -n1 | tr -d '\r' | sed 's/^\xEF\xBB\xBF//' | openssl passwd -6 -stdin)
case `$H in '`$6`$'*) ;; *) echo Could not make the hash; exit 1;; esac
cp -p `$F `$F.bak-`$(date +%F-%H%M)
awk -F: -v OFS=: -v h=`$H -v b=$Box '`$1==b{`$2=h}1' `$F > `$F.new
cat `$F.new > `$F && rm -f `$F.new
rm -rf `$HOME/etc/tusome.ug/@pwcache/$Box
echo ok
"@ -replace "`r", ''

# PowerShell would otherwise put a BOM before the password on the pipe (the server strips that and
# the Windows line ending too)
$OutputEncoding = New-Object System.Text.UTF8Encoding $false
$out = $plain | ssh -i $Key -o BatchMode=yes -o ConnectTimeout=20 $Server $remote
$plain = $null; $again = $null
if ($LASTEXITCODE -eq 0 -and $out -match 'ok') {
    Write-Host "Done: $Box@tusome.ug has its new password." -ForegroundColor Green
} else {
    Write-Host "It did not work: $out" -ForegroundColor Red
    exit 1
}
