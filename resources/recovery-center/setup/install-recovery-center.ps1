# Installs the Nizam Admin Recovery Center for the signed-in Windows user.
#
#   powershell -ExecutionPolicy Bypass -File setup\install-recovery-center.ps1
#
# It copies the kit to %LOCALAPPDATA%\NizamRecoveryCenter, runs the one-time
# configuration if needed, and creates Desktop and Start Menu shortcuts.
# It never writes to the school database.

param(
    [string]$InstallDir = (Join-Path $env:LOCALAPPDATA 'NizamRecoveryCenter'),
    [switch]$SkipConfigure,
    [switch]$NoShortcuts
)

$ErrorActionPreference = 'Stop'
$source = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)

if (-not (Test-Path (Join-Path $source 'RecoveryCenter.cmd'))) {
    Write-Host 'This script must run from the Recovery Center package (setup folder).' -ForegroundColor Red
    exit 1
}

Write-Host "Installing to: $InstallDir"
New-Item -ItemType Directory -Path $InstallDir -Force | Out-Null

# Copy everything except a real config (never overwrite one that already
# exists and belongs to this installation) and local runtime output.
$targetConfig = Join-Path $InstallDir 'config\config.php'
$sourceConfig = Join-Path $source 'config\config.php'
$existingConfig = $null
if (Test-Path $targetConfig) {
    $existingConfig = Get-Content -Path $targetConfig -Raw
}

Get-ChildItem -Path $source -Force | ForEach-Object {
    $name = $_.Name
    if ($name -eq 'storage') { return }
    $destination = Join-Path $InstallDir $name
    if ($_.PSIsContainer) {
        Copy-Item -Path $_.FullName -Destination $destination -Recurse -Force
    } else {
        Copy-Item -Path $_.FullName -Destination $destination -Force
    }
}

if ($existingConfig -ne $null) {
    Set-Content -Path $targetConfig -Value $existingConfig -NoNewline -Encoding UTF8
    Write-Host 'Kept the existing configuration.'
} elseif (Test-Path $sourceConfig) {
    Copy-Item -Path $sourceConfig -Destination $targetConfig -Force
    Write-Host 'Copied the existing configuration.'
}

New-Item -ItemType Directory -Path (Join-Path $InstallDir 'storage') -Force | Out-Null

if (-not (Test-Path $targetConfig)) {
    if ($SkipConfigure) {
        Write-Host 'No configuration yet. Run setup\configure-recovery.ps1 in the installed folder.' -ForegroundColor Yellow
    } else {
        Write-Host ''
        Write-Host 'First run: configuring the database connection.'
        $configure = Join-Path $InstallDir 'setup\configure-recovery.ps1'
        & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $configure
        if ($LASTEXITCODE -ne 0) {
            Write-Host 'Configuration did not complete. The installation is copied but not usable yet.' -ForegroundColor Yellow
            exit $LASTEXITCODE
        }
    }
}

if (-not $NoShortcuts) {
    $shell = New-Object -ComObject WScript.Shell
    $launcher = Join-Path $InstallDir 'RecoveryCenter.cmd'
    $targets = @(
        (Join-Path ([Environment]::GetFolderPath('Desktop')) 'Nizam Recovery Center.lnk'),
        (Join-Path ([Environment]::GetFolderPath('Programs')) 'Nizam Recovery Center.lnk')
    )
    foreach ($shortcutPath in $targets) {
        $shortcut = $shell.CreateShortcut($shortcutPath)
        $shortcut.TargetPath = $launcher
        $shortcut.WorkingDirectory = $InstallDir
        $shortcut.WindowStyle = 7
        $shortcut.Description = 'Nizam Admin Recovery Center'
        $shortcut.Save()
        Write-Host "Shortcut: $shortcutPath"
    }

    $stopShortcut = $shell.CreateShortcut((Join-Path ([Environment]::GetFolderPath('Programs')) 'Stop Nizam Recovery Center.lnk'))
    $stopShortcut.TargetPath = (Join-Path $InstallDir 'Stop-RecoveryCenter.cmd')
    $stopShortcut.WorkingDirectory = $InstallDir
    $stopShortcut.WindowStyle = 7
    $stopShortcut.Description = 'Stop the local Nizam Recovery Center'
    $stopShortcut.Save()
}

Write-Host ''
Write-Host 'Installed. Double-click "Nizam Recovery Center" on the Desktop.'
Write-Host 'The school database was not modified.'
exit 0
