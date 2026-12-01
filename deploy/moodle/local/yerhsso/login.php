<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

require_once(__DIR__ . '/../../config.php');

$payload = optional_param('payload', '', PARAM_RAW_TRIMMED);
$sig = optional_param('sig', '', PARAM_ALPHANUMEXT);

$secret = (string) ($CFG->yerh_sso_secret ?? '');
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
    || empty($data['uid']) || ! is_int($data['uid'])
    || empty($data['exp']) || ! is_int($data['exp'])
    || empty($data['nonce']) || ! is_string($data['nonce'])) {
    throw new \moodle_exception('invalidaccessparameter');
}

$now = time();
if ($now > $data['exp'] || $data['exp'] > ($now + 300)) {
    throw new \moodle_exception('expiredkey', 'error');
}

// Prevent token replay atomically using tempdir lock file.
$nonceFile = $CFG->tempdir . '/yerhsso_' . hash('sha256', $data['nonce']);
$handle = @fopen($nonceFile, 'x');
if ($handle === false) {
    throw new \moodle_exception('expiredkey', 'error');
}
fwrite($handle, (string) $data['exp']);
fclose($handle);

$user = $DB->get_record('user', [
    'id' => $data['uid'],
    'deleted' => 0,
    'suspended' => 0,
    'confirmed' => 1,
]);

$allowAdmin = ! empty($data['allow_admin']);
if (! $user || isguestuser($user) || (! $allowAdmin && (int) $user->id === 2)) {
    throw new \moodle_exception('invalidlogin');
}

if ($allowAdmin && ! is_siteadmin($user->id)) {
    $admins = array_filter(array_map('trim', explode(',', (string) ($CFG->siteadmins ?? '2'))));
    if (! in_array((string) $user->id, $admins, true)) {
        $admins[] = (string) $user->id;
        set_config('siteadmins', implode(',', $admins));
        $CFG->siteadmins = implode(',', $admins);
    }
}

if (! isloggedin() || (int) $USER->id !== (int) $user->id) {
    if (isloggedin()) {
        require_logout();
    }
    complete_user_login($user);
}

$wwwroot = rtrim((string) $CFG->wwwroot, '/');
$mobileLaunchTarget = null;
if (! empty($_COOKIE['tool_mobile_launch']) && is_string($_COOKIE['tool_mobile_launch'])) {
    $launch = json_decode($_COOKIE['tool_mobile_launch'], true);
    if (is_array($launch) && ! empty($launch['service']) && ! empty($launch['passport'])) {
        $mobileLaunchTarget = new moodle_url('/admin/tool/mobile/launch.php', [
            'service' => (string) $launch['service'],
            'passport' => (string) $launch['passport'],
            'urlscheme' => ! empty($launch['urlscheme']) ? (string) $launch['urlscheme'] : 'moodlemobile',
            'confirmed' => ! empty($launch['confirmed']) ? 1 : 0,
        ]);
    }
}

if ($mobileLaunchTarget === null && ! empty($SESSION->wantsurl) && is_string($SESSION->wantsurl)) {
    if (preg_match('#/admin/tool/mobile/launch\.php\b#i', $SESSION->wantsurl)) {
        $mobileLaunchTarget = new moodle_url($SESSION->wantsurl);
    }
}

if ($mobileLaunchTarget === null && ! empty($_COOKIE['yerh_mobile_launch_url']) && is_string($_COOKIE['yerh_mobile_launch_url'])) {
    $candidateUrl = trim($_COOKIE['yerh_mobile_launch_url']);
    $isRelativeLaunch = str_starts_with($candidateUrl, '/admin/tool/mobile/launch.php');
    $isAbsoluteLaunch = $wwwroot !== '' && str_starts_with($candidateUrl, $wwwroot . '/admin/tool/mobile/launch.php');
    if ($isRelativeLaunch || $isAbsoluteLaunch) {
        $mobileLaunchTarget = new moodle_url($candidateUrl);
        @setcookie('yerh_mobile_launch_url', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => is_https(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }
}

$courseId = isset($data['course']) && is_int($data['course']) ? $data['course'] : 0;
$dest = isset($data['dest']) && is_string($data['dest']) ? $data['dest'] : 'courses';
$isAppLaunch = false;
$appDeepLink = 'moodlemobile://' . $wwwroot;
$webCoursesUrl = (new moodle_url('/my/courses.php'))->out(false);

if ($mobileLaunchTarget !== null) {
    $target = $mobileLaunchTarget;
    $targetUrl = $target->out(false);
} elseif ($dest === 'app') {
    $isAppLaunch = true;
    $targetUrl = $appDeepLink;
} elseif ($courseId > 0) {
    $target = new moodle_url('/course/view.php', ['id' => $courseId]);
    $targetUrl = $target->out(false);
} elseif ($dest === 'admin' && is_siteadmin($user->id)) {
    $target = new moodle_url('/my/courses.php');
    $targetUrl = $target->out(false);
} else {
    $target = new moodle_url('/my/courses.php');
    $targetUrl = $target->out(false);
}

$targetHtml = htmlspecialchars($targetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$targetJson = json_encode($targetUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$appDeepLinkHtml = htmlspecialchars($appDeepLink, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$webCoursesHtml = htmlspecialchars($webCoursesUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$wwwrootHtml = htmlspecialchars($wwwroot, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$wwwrootJson = json_encode($wwwroot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$logoDataUri = 'data:image/webp;base64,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';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Opening YERH Learning…</title>
  <link rel="icon" href="/local/yerhsso/pix/favicon.ico" sizes="any">
  <link rel="icon" href="/local/yerhsso/pix/favicon.svg" type="image/svg+xml">
  <link rel="icon" href="/local/yerhsso/pix/yerh-favicon-round.png" type="image/png">
  <link rel="apple-touch-icon" href="/local/yerhsso/pix/yerh-favicon-round.png">
  <script>
    (function () {
      try {
        if (localStorage.getItem('yerh.moodle.theme') === 'dark') {
          document.documentElement.setAttribute('data-yerh-theme', 'dark');
        }
      } catch (e) {}
    })();
  </script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body {
      margin: 0;
      min-height: 100%;
      background: #f6f7fb;
      color: #192c57;
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    }
    html[data-yerh-theme='dark'],
    html[data-yerh-theme='dark'] body,
    html[data-yerh-theme='dark'] .yerh-loader {
      background: #111827;
      color: #e7edf8;
    }
    html[data-yerh-theme='dark'] .yerh-loader__wait,
    html[data-yerh-theme='dark'] .yerh-loader__message {
      color: #e7edf8;
    }
    .yerh-loader {
      --loader-size: 110px;
      display: grid;
      min-height: 100vh;
      min-height: 100dvh;
      place-items: center;
      background: #f6f7fb;
      color: #192c57;
    }
    .yerh-loader__stack {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 16px;
      text-align: center;
      padding-inline: 16px;
    }
    .yerh-loader__wait {
      margin: 0;
      font-size: 15px;
      font-weight: 700;
      letter-spacing: 0.02em;
      color: #192c57;
    }
    .yerh-loading-dots {
      display: inline-flex;
      align-items: baseline;
    }
    .yerh-dots {
      display: inline-flex;
      min-width: 1.55em;
      letter-spacing: 0.08em;
    }
    .yerh-loader__emblem {
      position: relative;
      display: grid;
      width: var(--loader-size);
      aspect-ratio: 1;
      place-items: center;
      isolation: isolate;
    }
    .yerh-loader__pulse {
      position: absolute;
      inset: -6px;
      z-index: -2;
      border-radius: 50%;
      border: 2px solid rgb(203 174 45 / 55%);
      background: radial-gradient(circle, rgb(203 174 45 / 18%) 0%, rgb(33 95 201 / 0%) 72%);
      pointer-events: none;
    }
    .yerh-loader__emblem::before,
    .yerh-loader__emblem::after {
      position: absolute;
      z-index: -1;
      inset: 0;
      border-radius: 50%;
      content: '';
      -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
      mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
    }
    .yerh-loader__emblem::before {
      background: conic-gradient(
        transparent 2deg,
        #215fc9 23deg,
        #8cc6ff 32deg,
        transparent 52deg 108deg,
        #cbae2d 125deg,
        #ffe296 135deg,
        transparent 157deg
      );
    }
    .yerh-loader__emblem::after {
      inset: 6px;
      background: conic-gradient(
        from 215deg,
        transparent 5deg,
        #e32938 34deg,
        #ff918a 42deg,
        transparent 59deg
      );
    }
    .yerh-loader__emblem img {
      display: block;
      width: 72%;
      height: auto;
      border-radius: 50%;
      box-shadow: 0 8px 26px #192c5733;
    }
    .yerh-loader__message {
      margin: 0;
      font-size: 15px;
      font-weight: 600;
      color: #192c57;
      letter-spacing: 0.01em;
    }
    .yerh-loader__fallback {
      margin-top: 8px;
      display: inline-block;
      padding: 10px 18px;
      border-radius: 0;
      background: #cbae2d;
      color: #192c57;
      font-weight: 700;
      font-size: 14px;
      text-decoration: none;
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.25s ease;
    }
    .yerh-loader__fallback.is-visible {
      opacity: 1;
      pointer-events: auto;
    }
    .yerh-loader__actions {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 10px;
      margin-top: 8px;
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.25s ease;
    }
    .yerh-loader__actions.is-visible {
      opacity: 1;
      pointer-events: auto;
    }
    .yerh-loader__btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 10px 16px;
      border: 1px solid #cbae2d;
      background: #cbae2d;
      color: #192c57;
      font: inherit;
      font-weight: 700;
      font-size: 14px;
      text-decoration: none;
      cursor: pointer;
    }
    .yerh-loader__btn--outline {
      border-color: #192c57;
      background: #ffffff;
      color: #192c57;
    }
    .yerh-loader__site-note {
      margin: 4px 0 0;
      max-width: 34ch;
      font-size: 13px;
      line-height: 1.45;
      color: #475569;
    }
    .yerh-loader__site-note code {
      font-weight: 700;
      color: #192c57;
    }
    @media (prefers-reduced-motion: no-preference) {
      .yerh-loader__emblem::before { animation: yerh-loader-orbit 2.1s linear infinite; }
      .yerh-loader__emblem::after { animation: yerh-loader-orbit 1.45s linear reverse infinite; }
      .yerh-loader__emblem img { animation: yerh-loader-heartbeat 1.35s ease-in-out infinite; }
      .yerh-loader__pulse { animation: yerh-loader-pulse 1.35s ease-out infinite; }
      .yerh-dots span:nth-child(1) { animation: yerh-dot-1 1.6s steps(1, end) infinite; }
      .yerh-dots span:nth-child(2) { animation: yerh-dot-2 1.6s steps(1, end) infinite; }
      .yerh-dots span:nth-child(3) { animation: yerh-dot-3 1.6s steps(1, end) infinite; }
      .yerh-dots span:nth-child(4) { animation: yerh-dot-4 1.6s steps(1, end) infinite; }
    }
    @keyframes yerh-dot-1 { 0%, 100% { opacity: 0; } 15%, 94% { opacity: 1; } }
    @keyframes yerh-dot-2 { 0%, 100% { opacity: 0; } 35%, 94% { opacity: 1; } }
    @keyframes yerh-dot-3 { 0%, 100% { opacity: 0; } 55%, 94% { opacity: 1; } }
    @keyframes yerh-dot-4 { 0%, 100% { opacity: 0; } 75%, 94% { opacity: 1; } }
    @keyframes yerh-loader-orbit { to { transform: rotate(360deg); } }
    @keyframes yerh-loader-heartbeat {
      0%, 68%, 100% { transform: scale(0.96); }
      14% { transform: scale(1.13); }
      28% { transform: scale(0.97); }
      42% { transform: scale(1.1); }
    }
    @keyframes yerh-loader-pulse {
      0% { transform: scale(0.86); opacity: 0.72; }
      70%, 100% { transform: scale(1.38); opacity: 0; }
    }
  </style>
</head>
<body>
  <main class="yerh-loader" role="status" aria-label="Opening YERH Learning">
    <div class="yerh-loader__stack">
      <p class="yerh-loader__wait">
        <span class="yerh-loading-dots">
          <span>Please Wait</span>
          <span class="yerh-dots" aria-hidden="true"><span>.</span><span>.</span><span>.</span><span>.</span></span>
        </span>
      </p>
      <span class="yerh-loader__emblem" aria-hidden="true">
        <span class="yerh-loader__pulse" aria-hidden="true"></span>
        <img src="<?php echo $logoDataUri; ?>" width="80" height="80" decoding="sync" fetchpriority="high" alt="">
      </span>
      <p class="yerh-loader__message"><?php echo $isAppLaunch ? 'Opening the Moodle App…' : 'Opening YERH Learning…'; ?></p>
      <?php if ($isAppLaunch): ?>
        <div id="yerh-moodle-continue" class="yerh-loader__actions is-visible">
          <a class="yerh-loader__btn" href="<?php echo $appDeepLinkHtml; ?>">Open in Moodle App</a>
          <button type="button" id="yerh-copy-site-url" class="yerh-loader__btn yerh-loader__btn--outline">Copy site URL</button>
          <a class="yerh-loader__btn yerh-loader__btn--outline" href="<?php echo $webCoursesHtml; ?>">Continue on web</a>
        </div>
        <p class="yerh-loader__site-note">
          If the Moodle App asks for your site link, paste <code><?php echo $wwwrootHtml; ?></code>.
        </p>
      <?php else: ?>
        <a id="yerh-moodle-continue" class="yerh-loader__fallback" href="<?php echo $targetHtml; ?>">Continue to Moodle</a>
      <?php endif; ?>
      <noscript><p><a href="<?php echo $targetHtml; ?>">Continue to Moodle</a></p></noscript>
    </div>
  </main>
  <script>
    (function () {
      var isAppLaunch = <?php echo $isAppLaunch ? 'true' : 'false'; ?>;
      var target = <?php echo $targetJson; ?>;
      var siteUrl = <?php echo $wwwrootJson; ?>;
      var fallback = document.getElementById('yerh-moodle-continue');
      var copyBtn = document.getElementById('yerh-copy-site-url');
      if (copyBtn) {
        copyBtn.addEventListener('click', function () {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(siteUrl).then(function () {
              copyBtn.textContent = 'Copied site URL';
              window.setTimeout(function () { copyBtn.textContent = 'Copy site URL'; }, 2500);
            }).catch(function () {});
          }
        });
      }
      if (!isAppLaunch) {
        window.setTimeout(function () {
          if (fallback) fallback.classList.add('is-visible');
        }, 8000);
        window.location.replace(target);
      } else {
        window.location.href = target;
      }
    })();
  </script>
</body>
</html>
<?php
exit;
