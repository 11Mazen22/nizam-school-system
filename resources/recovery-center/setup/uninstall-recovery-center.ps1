# Removes the Nizam Admin Recovery Center from this Windows user.
#
# It removes the application folder and its shortcuts. It NEVER touches the
# school database, its account rows, or the recovery tables. Revoke cards and
# delete audit rows separately, deliberately, as the database owner.

param(
    [string]$InstallDir = (Join-Path $env:LOCALAPPDATA 'NizamRecoveryCenter'),
    [switch]$Force
)

$ErrorActionPreference = 'Stop'

if (-not $Force) {
    $answer = Read-Host "Remove the Recovery Center from '$InstallDir'? The school database is not touched. [y/N]"
    if ($answer -notmatch '^(y|yes)$') {
        Write-Host 'Cancelled.'
        exit 0
    }
}

# Stop a running copy first.
$pidFile = Join-Path $InstallDir 'storage\server.pid'
if (Test-Path $pidFile) {
    $serverPid = (Get-Content $pidFile | Select-Object -First 1)
    if ($serverPid -match '^\d+$') {
        try { Stop-Process -Id ([int]$serverPid) -Force -ErrorAction SilentlyContinue } catch {}
    }
}

$shortcuts = @(
    (Join-Path ([Environment]::GetFolderPath('Desktop')) 'Nizam Recovery Center.lnk'),
    (Join-Path ([Environment]::GetFolderPath('Programs')) 'Nizam Recovery Center.lnk'),
    (Join-Path ([Environment]::GetFolderPath('Programs')) 'Stop Nizam Recovery Center.lnk')
)
foreach ($shortcut in $shortcuts) {
    if (Test-Path $shortcut) {
        Remove-Item $shortcut -Force
        Write-Host "Removed $shortcut"
    }
}

if (Test-Path $InstallDir) {
    Remove-Item -Path $InstallDir -Recurse -Force
    Write-Host "Removed $InstallDir"
}

Write-Host 'The school database and all account data were left untouched.'
exit 0
