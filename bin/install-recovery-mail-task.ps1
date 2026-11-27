$ErrorActionPreference='Stop'
$taskRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$taskPhp='C:/wamp64/bin/php/php8.4.15/php-win.exe'
$taskAction=New-ScheduledTaskAction -Execute $taskPhp -Argument ('"'+(Join-Path $taskRoot 'bin/mail-worker.php')+'" --send --recovery-only --limit=25') -WorkingDirectory $taskRoot
$taskTrigger=New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
$taskSettings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10) -StartWhenAvailable
$taskPrincipal=New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName 'SIREC7D-RecuperacionAccesos' -Action $taskAction -Trigger $taskTrigger -Settings $taskSettings -Principal $taskPrincipal -Force | Select-Object TaskName,State
