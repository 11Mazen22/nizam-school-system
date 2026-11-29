# One-time configuration for the Nizam Admin Recovery Center.
#
# Double-click is not enough for this step: it asks for the database address
# and a database administrator. Run it from a terminal, or pass values in the
# RC_* environment variables described in setup/install.php.
#
# After it finishes, config/config.php is readable only by the signed-in
# Windows user, SYSTEM and Administrators.

param(
    [switch]$SkipAcl
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)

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

$php = Find-Php
if (-not $php) {
    Write-Host 'PHP was not found. Install the school program (which includes PHP) or set RC_PHP.' -ForegroundColor Red
    exit 1
}

Write-Host "Using PHP: $php"
& $php (Join-Path $root 'setup\install.php')
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Setup did not complete. Nothing was changed in the school accounts.' -ForegroundColor Red
    exit $LASTEXITCODE
}

$configDir = Join-Path $root 'config'
$configFile = Join-Path $configDir 'config.php'
if (-not (Test-Path $configFile)) {
    Write-Host 'config/config.php was not created.' -ForegroundColor Red
    exit 1
}

if (-not $SkipAcl) {
    $userSid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    try {
        & icacls.exe $configDir /inheritance:r /grant:r "*${userSid}:(OI)(CI)F" '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' | Out-Null
        # The file itself: the owner can read and write, nobody else.
        & icacls.exe $configFile /inheritance:r /grant:r "*${userSid}:(R,W)" '*S-1-5-18:(F)' '*S-1-5-32-544:(F)' | Out-Null
        Write-Host 'Protected config/config.php (owner, SYSTEM and Administrators only).'
    } catch {
        Write-Host 'Could not tighten the file permissions automatically. Restrict config/config.php by hand.' -ForegroundColor Yellow
    }
}

Write-Host ''
Write-Host 'Running the readiness check...'
& $php (Join-Path $root 'setup\verify.php')
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Some checks failed. Read the lines above before using the center.' -ForegroundColor Yellow
    exit $LASTEXITCODE
}

Write-Host ''
Write-Host 'Done. Open RecoveryCenter.cmd, then issue the first card with:'
Write-Host "  `"$php`" `"$root\bin\provision.php`" issue <username>"
exit 0
