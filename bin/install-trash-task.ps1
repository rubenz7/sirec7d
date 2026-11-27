$ErrorActionPreference='Stop'
$taskRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$taskPhp='C:\wamp64\bin\php\php8.4.15\php-win.exe'
if(-not(Test-Path -LiteralPath $taskPhp)){throw 'No se encontró php-win.exe. Ajusta la ruta de PHP.'}
$taskAction=New-ScheduledTaskAction -Execute $taskPhp -Argument ('"'+(Join-Path $taskRoot 'bin\trash-worker.php')+'"') -WorkingDirectory $taskRoot
$taskTrigger=New-ScheduledTaskTrigger -Daily -At '03:00'
$taskSettings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 15) -StartWhenAvailable
$taskPrincipal=New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName 'SIREC7D-LimpiezaPapelera' -Action $taskAction -Trigger $taskTrigger -Settings $taskSettings -Principal $taskPrincipal -Force | Select-Object TaskName,State
