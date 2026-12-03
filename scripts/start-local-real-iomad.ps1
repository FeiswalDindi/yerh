param(
  [int]$Port = 8090,
  [int]$DbPort = 3308
)

$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$RuntimeDir = Join-Path $RepoRoot ".runtime"
$MariaRoot = Get-ChildItem (Join-Path $RuntimeDir "iomad-mariadb") -Directory -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty FullName
if (-not $MariaRoot) {
  $MariaRoot = Join-Path $RuntimeDir "iomad-mariadb"
}
$Mysqld = Join-Path $MariaRoot "bin\mysqld.exe"
$DataDir = Join-Path $RuntimeDir "iomad-mariadb-data"
$IomadPublic = Join-Path $RuntimeDir "iomad\public"
$Router = Join-Path $PSScriptRoot "local-iomad-router.php"

if (-not (Test-Path $Mysqld)) {
  throw "Portable MariaDB 10.11 not found at $Mysqld. Run setup first."
}
if (-not (Test-Path $IomadPublic)) {
  throw "Local IOMAD 5.1 not found at $IomadPublic. Run setup first."
}

# Start portable MariaDB 10.11 on port $DbPort if not already listening
$dbListening = Get-NetTCPConnection -LocalPort $DbPort -State Listen -ErrorAction SilentlyContinue
if (-not $dbListening) {
  Write-Host "Starting portable MariaDB 10.11 on 127.0.0.1:$DbPort..." -ForegroundColor Cyan
  Start-Process -FilePath $Mysqld `
    -ArgumentList "--datadir=$DataDir", "--port=$DbPort", "--bind-address=127.0.0.1", "--console" `
    -WindowStyle Hidden
  for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Milliseconds 500
    if (Get-NetTCPConnection -LocalPort $DbPort -State Listen -ErrorAction SilentlyContinue) { break }
  }
}

# Sync local_yerhschools plugin & brand assets before starting
$PluginTarget = Join-Path $IomadPublic "local\yerhschools"
New-Item -ItemType Directory -Force -Path (Join-Path $PluginTarget "pix") | Out-Null
Copy-Item -Recurse -Force (Join-Path $RepoRoot "deploy\iomad\local\yerhschools\*") $PluginTarget
if (Test-Path (Join-Path $RepoRoot "deploy\moodle\local\yerhsso\pix")) {
  Copy-Item -Recurse -Force (Join-Path $RepoRoot "deploy\moodle\local\yerhsso\pix\*") (Join-Path $PluginTarget "pix")
}

Write-Host "Starting REAL Local IOMAD 5.1 (Moodle 5.1) on http://localhost:$Port" -ForegroundColor Green
Write-Host "School subdomains resolve automatically at http://<school>.localhost:$Port" -ForegroundColor Green
php -S "127.0.0.1:$Port" -t $IomadPublic $Router
