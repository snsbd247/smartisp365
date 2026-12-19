# Registers the Windows scheduled task that runs Laravel's scheduler every minute
# (backups, weekly restore test, queued jobs). Run once from an Administrator PowerShell:
#   powershell -ExecutionPolicy Bypass -File deploy\windows\install-scheduler.ps1
# Remove it with: ... install-scheduler.ps1 -Uninstall
param(
    [string]$Php = 'F:\web\php\php.exe',
    [string]$TaskName = 'SmartISP365 Scheduler',
    [switch]$Uninstall
)
$ErrorActionPreference = 'Stop'

if ($Uninstall) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
    Write-Output "Removed: $TaskName"
    return
}

$backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')).Path
if (-not (Test-Path $Php)) { throw "php.exe not found: $Php (pass -Php <path>)" }

$action = New-ScheduledTaskAction -Execute $Php -Argument 'artisan schedule:run' -WorkingDirectory $backend
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
# S4U: runs without anyone logged in, without a window and without storing a password
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType S4U -RunLevel Limited
# Parallel: a long backup must not hold up the other jobs (Laravel prevents overlaps per job)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances Parallel -StartWhenAvailable `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 4)

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings `
    -Description 'Smart ISP 365: backups and background jobs (php artisan schedule:run every minute)' -Force | Out-Null
Write-Output "Installed: $TaskName (every minute, $backend)"
