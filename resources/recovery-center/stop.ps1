# Stops the local Recovery Center started by launch.ps1.
# It never touches the school database or any account.

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$pidFile = Join-Path $root 'storage\server.pid'

if (-not (Test-Path $pidFile)) {
    Write-Host 'The Recovery Center is not running (no pid file).'
    exit 0
}

$serverPid = (Get-Content $pidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
if ($serverPid -and $serverPid -match '^\d+$') {
    try {
        Stop-Process -Id ([int]$serverPid) -Force -ErrorAction Stop
        Write-Host 'The Recovery Center has stopped.'
    } catch {
        Write-Host 'The process was already stopped.'
    }
}
Remove-Item $pidFile -Force -ErrorAction SilentlyContinue
Remove-Item (Join-Path $root 'storage\server.port') -Force -ErrorAction SilentlyContinue
exit 0
