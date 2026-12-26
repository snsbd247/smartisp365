# Keeps the BTRC log collector (syslog + NAT logs) running from startup. Turn the collector on in
# Studio > BTRC > Log sources > Settings, then run once from an Administrator PowerShell:
#   powershell -ExecutionPolicy Bypass -File deploy\windows\install-log-collector.ps1 -From 192.168.88.0/24
# -From is the network the routers and OLTs send from (firewall rule). Remove with -Uninstall.
param(
    [string]$Php = 'F:\web\php\php.exe',
    [string]$TaskName = 'SmartISP365 Log Collector',
    [string[]]$From = @('LocalSubnet'),
    [int[]]$Ports = @(5140, 2055),
    [switch]$Uninstall
)
$ErrorActionPreference = 'Stop'

Get-NetFirewallRule -DisplayName $TaskName -ErrorAction SilentlyContinue | Remove-NetFirewallRule
if ($Uninstall) {
    Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
    Write-Output "Removed: $TaskName"
    return
}

$backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')).Path
if (-not (Test-Path $Php)) { throw "php.exe not found: $Php (pass -Php <path>)" }

$action = New-ScheduledTaskAction -Execute $Php -Argument 'artisan logs:listen' -WorkingDirectory $backend
# The repeating trigger starts it again within a minute if it ever stops; IgnoreNew keeps it to one copy
$repeat = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
$triggers = @((New-ScheduledTaskTrigger -AtStartup), $repeat)
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType S4U -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit ([TimeSpan]::Zero)

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $triggers -Principal $principal -Settings $settings `
    -Description 'Smart ISP 365: receives syslog and NAT logs from routers (php artisan logs:listen)' -Force | Out-Null
New-NetFirewallRule -DisplayName $TaskName -Direction Inbound -Action Allow -Protocol UDP -LocalPort $Ports -RemoteAddress $From | Out-Null
Start-ScheduledTask -TaskName $TaskName
Write-Output "Installed: $TaskName (UDP $($Ports -join ', ') from $($From -join ', '))"
