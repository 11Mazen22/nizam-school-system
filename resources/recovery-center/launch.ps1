# Nizam Admin Recovery Center -- launcher.
#
# Double-clicking RecoveryCenter.cmd runs this file. It finds a PHP runtime,
# starts the center on 127.0.0.1 only, waits for it to answer, and opens the
# default browser. A second double-click focuses the already-running copy.

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$storage = Join-Path $root 'storage'
if (-not (Test-Path $storage)) { New-Item -ItemType Directory -Path $storage -Force | Out-Null }

function Find-Php {
    $candidates = @()
    if ($env:RC_PHP) { $candidates += $env:RC_PHP }
    $candidates += (Join-Path $root 'runtime\php\php.exe')
    if ($env:ProgramFiles) {
        $candidates += (Join-Path $env:ProgramFiles 'Hadaba Al-Ahram School\runtime\php\php.exe')
    }
    foreach ($candidate in $candidates) {
        if ($candidate -and (Test-Path $candidate)) { return (Resolve-Path $candidate).Path }
    }
    $onPath = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($onPath) { return $onPath.Source }
    return $null
}

function Test-Center([int]$port) {
    try {
        $response = Invoke-RestMethod -Uri "http://127.0.0.1:$port/health" -TimeoutSec 1 -ErrorAction Stop
        return ($response.app -eq 'nizam-recovery-center')
    } catch {
        return $false
    }
}

function Show-Problem([string]$text) {
    try {
        Add-Type -AssemblyName System.Windows.Forms
        [System.Windows.Forms.MessageBox]::Show($text, 'مركز استعادة الحساب', 'OK', 'Warning') | Out-Null
    } catch {
        Write-Host $text
    }
}

$php = Find-Php
if (-not $php) {
    Show-Problem "لم يعثر المركز على PHP.`n`nThe center could not find PHP.`n`nInstall the school program (which includes PHP), or set RC_PHP to php.exe, then run this launcher again."
    exit 1
}

$candidatePorts = 8765..8774
$running = $null
foreach ($port in $candidatePorts) {
    if (Test-Center $port) { $running = $port; break }
}

if ($running) {
    Start-Process "http://127.0.0.1:$running/"
    exit 0
}

$port = $null
foreach ($candidate in $candidatePorts) {
    $listener = $null
    try {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $candidate)
        $listener.Start()
        $listener.Stop()
        $port = $candidate
        break
    } catch {
        if ($listener) { try { $listener.Stop() } catch {} }
    }
}

if (-not $port) {
    Show-Problem "كل المنافذ المحلية المخصصة مشغولة.`n`nEvery local port the center uses is busy. Restart Windows and try again."
    exit 1
}

$log = Join-Path $storage 'php-error.log'
$arguments = @(
    '-d', 'display_errors=0',
    '-d', 'log_errors=1',
    '-d', "error_log=$log",
    '-d', 'session.use_strict_mode=1',
    '-S', "127.0.0.1:$port",
    '-t', (Join-Path $root 'app'),
    (Join-Path $root 'app\router.php')
)

try {
    $process = Start-Process -FilePath $php -ArgumentList $arguments -WindowStyle Hidden -PassThru
} catch {
    Show-Problem "تعذّر تشغيل المركز.`n`nThe center could not start.`n`n$($_.Exception.Message)"
    exit 1
}

Set-Content -Path (Join-Path $storage 'server.pid') -Value $process.Id -Encoding ASCII
Set-Content -Path (Join-Path $storage 'server.port') -Value $port -Encoding ASCII

$ready = $false
for ($i = 0; $i -lt 40; $i++) {
    Start-Sleep -Milliseconds 250
    if (Test-Center $port) { $ready = $true; break }
}

if (-not $ready) {
    try { Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue } catch {}
    Show-Problem "لم يستجب المركز في الوقت المتوقع.`n`nThe center did not answer in time.`n`nSee: $log"
    exit 1
}

Start-Process "http://127.0.0.1:$port/"
exit 0
