# Keeps the BTRC log collector (syslog + NAT logs) running from startup. Turn the collector on in
# Studio > BTRC > Log sources > Settings, then run once from an Administrator PowerShell:
#   powershell -ExecutionPolicy Bypass -File deploy\windows\install-log-collector.ps1 -From 192.168.88.0/24
# Add -Traps to install the SNMP trap receiver (devices:traps, UDP 1162) instead; it is a separate task.
# -From is the network the routers and OLTs send from (firewall rule). Remove with -Uninstall.
param(
    [string]$Php = 'F:\web\php\php.exe',
    [string]$TaskName = 'SmartISP365 Log Collector',
    [string[]]$From = @('LocalSubnet'),
    [int[]]$Ports = @(5140, 2055),
    [switch]$Traps,
    [switch]$Uninstall
)
$ErrorActionPreference = 'Stop'
$command = 'logs:listen'
$about = 'receives syslog and NAT logs from routers'
if ($Traps) {
    $command = 'devices:traps'
    $about = 'receives SNMP traps from OLTs and switches'
    if (-not $PSBoundParameters.ContainsKey('TaskName')) { $TaskName = 'SmartISP365 Trap Receiver' }
    if (-not $PSBoundParameters.ContainsKey('Ports')) { $Ports = @(1162) }
}

Get-NetFirewallRule -DisplayName $TaskName -ErrorAction SilentlyContinue | Remove-NetFirewallRule
if ($Uninstall) {
    Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
    Write-Output "Removed: $TaskName"
    return
}

$backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')).Path
if (-not (Test-Path $Php)) { throw "php.exe not found: $Php (pass -Php <path>)" }

$action = New-ScheduledTaskAction -Execute $Php -Argument "artisan $command" -WorkingDirectory $backend
# The repeating trigger starts it again within a minute if it ever stops; IgnoreNew keeps it to one copy
$repeat = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
$triggers = @((New-ScheduledTaskTrigger -AtStartup), $repeat)
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType S4U -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit ([TimeSpan]::Zero)

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $triggers -Principal $principal -Settings $settings `
    -Description "Smart ISP 365: $about (php artisan $command)" -Force | Out-Null
New-NetFirewallRule -DisplayName $TaskName -Direction Inbound -Action Allow -Protocol UDP -LocalPort $Ports -RemoteAddress $From | Out-Null
Start-ScheduledTask -TaskName $TaskName
Write-Output "Installed: $TaskName (UDP $($Ports -join ', ') from $($From -join ', '))"
