$ErrorActionPreference='Stop'
$projectRoot=Split-Path $PSScriptRoot -Parent
$mobileRoot=Join-Path (Split-Path $projectRoot -Parent) 'concilioapp'
foreach($asset in @('app.js','app.css','institucion.png')){Copy-Item -LiteralPath (Join-Path $projectRoot "public/assets/$asset") -Destination (Join-Path $mobileRoot "www/$asset")}
$mobileVendor=Join-Path $mobileRoot 'www/assets/vendor'
New-Item -ItemType Directory -Force -Path $mobileVendor | Out-Null
Copy-Item -LiteralPath (Join-Path $projectRoot 'public/assets/vendor/fontawesome') -Destination $mobileVendor -Recurse -Force
Add-Content -LiteralPath (Join-Path $mobileRoot 'www/app.css') -Value '.mobile-header{background:#142134;color:#fff;padding:22px;display:flex;gap:16px;align-items:center;font-size:22px;letter-spacing:3px}.mobile-header img{width:48px;height:48px;object-fit:contain}.mobile-header small{display:block;font-size:8px;letter-spacing:2px}.mobile-main{max-width:900px;margin:auto}.mobile-main .form-grid{grid-template-columns:1fr}#voter-elections{display:flex;flex-wrap:wrap;gap:10px;margin:20px 0}#mobile-logout{margin-top:30px}'
Write-Output 'Recursos compartidos sincronizados.'
