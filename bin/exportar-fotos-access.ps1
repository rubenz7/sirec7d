param(
    [Parameter(Mandatory)][string]$Archivo,
    [Parameter(Mandatory)][string]$Salida
)
$ErrorActionPreference = 'Stop'
$source = (Resolve-Path -LiteralPath $Archivo).Path
if (Test-Path -LiteralPath $Salida) { throw 'Indica una carpeta privada nueva.' }
New-Item -ItemType Directory -Path $Salida | Out-Null
$connection = [Data.Odbc.OdbcConnection]::new("Driver={Microsoft Access Driver (*.mdb, *.accdb)};Dbq=$source;ReadOnly=1;")
try {
    $connection.Open()
    $query = $connection.CreateCommand()
    $query.CommandText = 'SELECT No_Pastor, Foto2 FROM Pastores WHERE Foto2 IS NOT NULL'
    $reader = $query.ExecuteReader()
    $total = 0
    while ($reader.Read()) {
        if ($reader.IsDBNull(0)) { continue }
        $com = $reader.GetValue(0).ToString().Trim().ToUpperInvariant()
        if (!$com) { continue }
        $key = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($com))).ToLowerInvariant()
        [IO.File]::WriteAllBytes((Join-Path $Salida "$key.ole"), [byte[]]$reader.GetValue(1))
        $total++
    }
    Write-Output "Objetos de fotografía exportados: $total"
} finally {
    $connection.Dispose()
}
