<?php
// Signed single-use Platform Administrator SSO handoff from YERH Admin Dashboard into IOMAD.
// Strict HMAC-SHA256 verification + short TTL + atomic nonce lock file (zero IOMAD core edits).

require_once(__DIR__ . '/../../config.php');

$payload = optional_param('payload', '', PARAM_RAW_TRIMMED);
$sig = optional_param('sig', '', PARAM_ALPHANUMEXT);

$secret = trim((string) (get_config('local_yerhschools', 'sso_secret') ?: ($CFG->yerh_iomad_sso_secret ?? '')));
if ($secret === '' || $payload === '' || $sig === '') {
    throw new \moodle_exception('invalidaccessparameter');
}

$expected = hash_hmac('sha256', $payload, $secret);
if (! hash_equals($expected, strtolower($sig))) {
    throw new \moodle_exception('invalidaccessparameter');
}

$padded = strtr($payload, '-_', '+/');
$mod = strlen($padded) % 4;
if ($mod > 0) {
    $padded .= str_repeat('=', 4 - $mod);
}
$decoded = base64_decode($padded, true);
$data = is_string($decoded) ? json_decode($decoded, true) : null;

if (! is_array($data)
    || empty($data['admin'])
    || empty($data['exp']) || ! is_int($data['exp'])
    || empty($data['nonce']) || ! is_string($data['nonce'])) {
    throw new \moodle_exception('invalidaccessparameter');
}

$now = time();
if ($now > $data['exp'] || $data['exp'] > ($now + 300)) {
    throw new \moodle_exception('expiredkey', 'error');
}

// Atomically prevent token replay using a nonce lock file in Moodle tempdir.
$nonceFile = $CFG->tempdir . '/yerhiomadsso_' . hash('sha256', $data['nonce']);
$handle = @fopen($nonceFile, 'x');
if ($handle === false) {
    throw new \moodle_exception('expiredkey', 'error');
}
fwrite($handle, (string) $data['exp']);
fclose($handle);

$adminUser = get_admin();
if (! $adminUser || ! empty($adminUser->deleted) || ! empty($adminUser->suspended) || ! is_siteadmin($adminUser->id)) {
    throw new \moodle_exception('invalidlogin');
}

if (! isloggedin() || (int) $USER->id !== (int) $adminUser->id) {
    if (isloggedin()) {
        require_logout();
    }
    complete_user_login($adminUser);
}

$companyId = isset($data['company_id']) && is_int($data['company_id']) && $data['company_id'] > 0
    ? $data['company_id']
    : 0;
if ($companyId > 0 && $DB->record_exists('local_iomad_companies', ['id' => $companyId])) {
    $SESSION->currenteditingcompany = $companyId;
}

$dest = isset($data['dest']) && is_string($data['dest']) ? $data['dest'] : 'dashboard';
if ($dest === 'clone_blueprint') {
    $params = $companyId > 0 ? ['target' => $companyId] : [];
    $targetUrl = (new moodle_url('/local/yerhschools/clone_blueprint.php', $params))->out(false);
} else {
    $targetUrl = (new moodle_url('/my/'))->out(false);
}

$wwwroot = rtrim((string) $CFG->wwwroot, '/');
$pixUrl = $wwwroot . '/local/yerhschools/pix';
$emblemPath = __DIR__ . '/pix/yerh-logo-224.webp';
$logoSrc = is_file($emblemPath)
    ? 'data:image/webp;base64,' . base64_encode((string) file_get_contents($emblemPath))
    : ($pixUrl . '/yerh-logo-224.webp');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="refresh" content="0;url=<?php echo s($targetUrl); ?>">
  <title>Opening YERH Schools…</title>
  <style>
    body { margin:0; min-height:100dvh; display:grid; place-items:center; background:#f6f7fb; color:#192c57; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; }
    .stack { display:flex; flex-direction:column; align-items:center; gap:16px; text-align:center; }
    .wait { margin:0; font-size:16px; font-weight:700; letter-spacing:0.02em; }
    .emblem { position:relative; display:grid; width:108px; aspect-ratio:1; place-items:center; isolation:isolate; }
    .emblem::before, .emblem::after { position:absolute; z-index:-1; inset:0; border-radius:50%; content:""; -webkit-mask:radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px)); mask:radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px)); }
    .emblem::before { background:conic-gradient(transparent 2deg, #215fc9 23deg, #8cc6ff 32deg, transparent 52deg 108deg, #cbae2d 125deg, #ffe296 135deg, transparent 157deg); animation:orbit 2.1s linear infinite; }
    .emblem::after { inset:6px; background:conic-gradient(from 215deg, transparent 5deg, #e32938 34deg, #ff918a 42deg, transparent 59deg); animation:orbit 1.45s linear reverse infinite; }
    .emblem img { display:block; width:72%; height:auto; border-radius:50%; background:#fff; box-shadow:0 8px 26px rgba(25,44,87,.22); animation:bounce 1.55s cubic-bezier(.45,0,.28,1) infinite; }
    @keyframes orbit { to { transform:rotate(360deg); } }
    @keyframes bounce { 0%,100% { transform:translateY(5px) scale(.9); } 50% { transform:translateY(-8px) scale(1.09); } }
  </style>
</head>
<body>
  <div class="stack" role="status" aria-live="polite">
    <p class="wait">Opening YERH Schools…</p>
    <span class="emblem" aria-hidden="true"><img src="<?php echo $logoSrc; ?>" width="80" height="80" alt=""></span>
  </div>
  <script>window.location.replace(<?php echo json_encode($targetUrl, JSON_UNESCAPED_SLASHES); ?>);</script>
</body>
</html>
