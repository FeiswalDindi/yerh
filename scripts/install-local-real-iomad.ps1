param(
  [int]$Port = 8090,
  [int]$DbPort = 3308,
  [string]$AdminPass = "YerhLocal!2026"
)

$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$RuntimeDir = Join-Path $RepoRoot ".runtime"
$IomadDir = Join-Path $RuntimeDir "iomad"
$IomadPublic = Join-Path $IomadDir "public"
$IomadData = Join-Path $RuntimeDir "iomad-data"
$Utf8NoBom = [System.Text.UTF8Encoding]::new($false)

if (-not (Test-Path (Join-Path $IomadDir "admin\cli\install.php"))) {
  throw "Local IOMAD 5.1 not ready at $IomadDir"
}

New-Item -ItemType Directory -Force -Path $IomadData | Out-Null

$ConfigPhp = Join-Path $IomadDir "config.php"
if (-not (Test-Path $ConfigPhp)) {
  Write-Host "==> Running REAL IOMAD 5.1 CLI installer against local MariaDB 10.11 (127.0.0.1:$DbPort)..." -ForegroundColor Cyan
  php (Join-Path $IomadDir "admin\cli\install.php") `
    --non-interactive `
    --agree-license `
    --wwwroot="http://localhost:$Port" `
    --dataroot="$IomadData" `
    --dbtype=mariadb `
    --dbhost=127.0.0.1 `
    --dbport="$DbPort" `
    --dbname=yerh_iomad `
    --dbuser=yerh_iomad `
    --dbpass=yerh_iomad_local `
    --fullname="YERH Schools Learning Portal (Local)" `
    --shortname="YERH Schools" `
    --adminuser=yerhadmin `
    --adminpass="$AdminPass" `
    --adminemail=yerhdev@gmail.com
  if ($LASTEXITCODE -ne 0) { throw "IOMAD CLI install failed with exit code $LASTEXITCODE" }
}

Write-Host "==> Enabling dynamic *.localhost:$Port school subdomains in local config.php..." -ForegroundColor Cyan
$patchFile = Join-Path $env:TEMP "yerh-patch-iomad-cfg.php"
$patchCode = @'
<?php
$cfgFile = $argv[1];
$port = $argv[2];
$content = file_get_contents($cfgFile);
if (strpos($content, 'YERH_LOCAL_DYNAMIC_SUBDOMAIN') === false) {
    $replacement = <<<'PHP'
// YERH_LOCAL_DYNAMIC_SUBDOMAIN: Keep each local school on http://<school>.localhost:___PORT___
$yerhHostRaw = strtolower(trim((string) ($_SERVER['HTTP_X_YERH_SCHOOL_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '')));
$yerhHostOnly = explode(':', $yerhHostRaw)[0];
if ($yerhHostOnly === '127.0.0.1' || $yerhHostOnly === 'localhost' || preg_match('/^[a-z0-9-]+\.localhost$/', $yerhHostOnly)) {
    $CFG->wwwroot = 'http://' . $yerhHostOnly . ':___PORT___';
} else {
    $CFG->wwwroot = 'http://localhost:___PORT___';
}
$CFG->sessioncookiepath = '/';
PHP;
    $replacement = str_replace('___PORT___', $port, $replacement);
    $content = preg_replace('/\$CFG->wwwroot\s*=\s*[^;]+;/', $replacement, $content, 1);
    file_put_contents($cfgFile, $content);
    echo "Dynamic local subdomain support added to config.php\n";
}
'@
[System.IO.File]::WriteAllText($patchFile, $patchCode, $Utf8NoBom)
php $patchFile $ConfigPhp "$Port"
Remove-Item $patchFile -Force -ErrorAction SilentlyContinue

Write-Host "==> Installing local_yerhschools plugin & YERH brand assets..." -ForegroundColor Cyan
$PluginTarget = Join-Path $IomadPublic "local\yerhschools"
New-Item -ItemType Directory -Force -Path (Join-Path $PluginTarget "pix") | Out-Null
Copy-Item -Recurse -Force (Join-Path $RepoRoot "deploy\iomad\local\yerhschools\*") $PluginTarget
if (Test-Path (Join-Path $RepoRoot "deploy\moodle\local\yerhsso\pix")) {
  Copy-Item -Recurse -Force (Join-Path $RepoRoot "deploy\moodle\local\yerhsso\pix\*") (Join-Path $PluginTarget "pix")
}

Write-Host "==> Running IOMAD upgrade & applying YERH Moodle Boost theme..." -ForegroundColor Cyan
php (Join-Path $IomadDir "admin\cli\upgrade.php") --non-interactive
php (Join-Path $RepoRoot "deploy\iomad\apply-iomad-school-theme.php") $IomadDir

Write-Host "==> Enabling REST Web Services & generating local IOMAD token..." -ForegroundColor Cyan
$wsFile = Join-Path $env:TEMP "yerh-enable-iomad-ws.php"
$wsCode = @'
<?php
define('CLI_SCRIPT', true);
require_once($argv[1] . '/config.php');

set_config('enablewebservices', 1);
set_config('webserviceprotocols', 'rest');

$service = $DB->get_record('external_services', ['shortname' => 'yerh_iomad_bridge']);
if (! $service) {
    $sid = $DB->insert_record('external_services', (object) [
        'name' => 'YERH IOMAD Bridge',
        'enabled' => 1,
        'requiredcapability' => '',
        'restrictedusers' => 0,
        'component' => '',
        'timecreated' => time(),
        'timemodified' => time(),
        'shortname' => 'yerh_iomad_bridge',
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ]);
} else {
    $sid = (int) $service->id;
}

$functions = [
    'block_iomad_company_admin_create_companies',
    'block_iomad_company_admin_edit_companies',
    'block_iomad_company_admin_get_companies',
    'block_iomad_company_admin_assign_users',
    'core_user_create_users',
    'core_user_update_users',
    'core_user_get_users_by_field',
    'enrol_manual_enrol_users',
];
foreach ($functions as $fn) {
    if (! $DB->record_exists('external_services_functions', ['externalserviceid' => $sid, 'functionname' => $fn])) {
        $DB->insert_record('external_services_functions', (object) [
            'externalserviceid' => $sid,
            'functionname' => $fn,
        ]);
    }
}

$admin = get_admin();
$token = $DB->get_record('external_tokens', ['externalserviceid' => $sid, 'userid' => $admin->id]);
if (! $token) {
    $tokenVal = bin2hex(random_bytes(16));
    $DB->insert_record('external_tokens', (object) [
        'token' => $tokenVal,
        'privatetoken' => null,
        'tokentype' => EXTERNAL_TOKEN_PERMANENT,
        'userid' => $admin->id,
        'externalserviceid' => $sid,
        'sid' => null,
        'contextid' => context_system::instance()->id,
        'creatorid' => $admin->id,
        'iprestriction' => null,
        'validuntil' => 0,
        'timecreated' => time(),
    ]);
    echo "LOCAL_IOMAD_TOKEN=" . $tokenVal . PHP_EOL;
} else {
    echo "LOCAL_IOMAD_TOKEN=" . $token->token . PHP_EOL;
}
'@
[System.IO.File]::WriteAllText($wsFile, $wsCode, $Utf8NoBom)
php $wsFile $IomadDir
Remove-Item $wsFile -Force -ErrorAction SilentlyContinue

php (Join-Path $IomadDir "admin\cli\purge_caches.php")
Write-Host "LOCAL_REAL_IOMAD_INSTALLED" -ForegroundColor Green
