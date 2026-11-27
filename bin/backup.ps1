param([string]$Destination='C:/Users/LAVP/.codex/backups/concilio',[string]$MysqlBin='C:/wamp64/bin/mysql/mysql8.4.7/bin')
$ErrorActionPreference='Stop'
$projectRoot=Split-Path $PSScriptRoot -Parent
New-Item -ItemType Directory -Force -Path $Destination | Out-Null
$stamp=Get-Date -Format 'yyyyMMdd-HHmmss'
$target=Join-Path $Destination "concilioid7-$stamp.sql"
& (Join-Path $MysqlBin 'mysqldump.exe') -u root --single-transaction --routines --triggers --hex-blob "--result-file=$target" concilioid7
if($LASTEXITCODE -ne 0){throw 'El respaldo SQL falló.'}
Compress-Archive -LiteralPath (Join-Path $projectRoot 'config/local.php'),(Join-Path $projectRoot 'storage/uploads') -DestinationPath (Join-Path $Destination "concilio-files-$stamp.zip")
Get-FileHash -LiteralPath $target -Algorithm SHA256 | Format-List
Write-Output 'Conservar SQL, archivos y clave de instalación juntos en un repositorio cifrado con acceso restringido.'
