param(
  [Parameter(Mandatory = $true)]
  [ValidateSet("local", "vps")]
  [string]$Target,
  [string]$Url,
  [string]$Token,
  [string]$BaseDomain,
  [string]$Scheme,
  [string]$Port
)

$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$EnvPath = Join-Path $RepoRoot "backend\.env"
$CredsFile = Join-Path $RepoRoot ".runtime\iomad-targets.json"

$saved = @{}
if (Test-Path $CredsFile) {
  $raw = Get-Content $CredsFile -Raw | ConvertFrom-Json
  if ($raw.local) { $saved.local = $raw.local }
  if ($raw.vps) { $saved.vps = $raw.vps }
}

$cfg = $saved[$Target]
$finalUrl = if ($Url) { $Url } elseif ($cfg) { [string]$cfg.url } else { "" }
$finalToken = if ($Token) { $Token } elseif ($cfg) { [string]$cfg.token } else { "" }
$finalBase = if ($BaseDomain) { $BaseDomain } elseif ($cfg) { [string]$cfg.base_domain } else { "" }
$finalScheme = if ($Scheme) { $Scheme } elseif ($cfg) { [string]$cfg.scheme } else { "" }
$finalPort = if ($PSBoundParameters.ContainsKey("Port")) { $Port } elseif ($cfg) { [string]$cfg.port } else { "" }
$finalSsoSecret = if ($cfg -and $cfg.sso_secret) { [string]$cfg.sso_secret } else { "" }

if (-not $finalUrl -or -not $finalToken) {
  throw "Missing URL or Token for target '$Target'. Pass -Url and -Token or run IOMAD setup first."
}

$lines = [System.Collections.Generic.List[string]]::new()
foreach ($line in (Get-Content $EnvPath)) {
  if ($line -match '^(IOMAD_URL|IOMAD_TOKEN|IOMAD_SSO_SECRET|IOMAD_BASE_DOMAIN|IOMAD_SCHEME|IOMAD_PORT)=') {
    continue
  }
  $lines.Add($line)
}

$lines.Add("IOMAD_URL=$finalUrl")
$lines.Add("IOMAD_TOKEN=$finalToken")
if ($finalSsoSecret) {
  $lines.Add("IOMAD_SSO_SECRET=$finalSsoSecret")
}
$lines.Add("IOMAD_BASE_DOMAIN=$finalBase")
$lines.Add("IOMAD_SCHEME=$finalScheme")
$lines.Add("IOMAD_PORT=$finalPort")

$utf8NoBom = [System.Text.UTF8Encoding]::new($false)
[System.IO.File]::WriteAllText($EnvPath, ($lines -join "`r`n") + "`r`n", $utf8NoBom)

Push-Location (Join-Path $RepoRoot "backend")
php artisan config:clear | Out-Null
Pop-Location

Write-Host "Switched local YERH backend/.env to IOMAD target: $Target" -ForegroundColor Green
Write-Host "  IOMAD_URL=$finalUrl"
Write-Host "  IOMAD_BASE_DOMAIN=$finalBase ($finalScheme, port '$finalPort')"
