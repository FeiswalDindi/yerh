<?php
/**
 * Applies the YERH sharp-edged login theme and inter-page "Please Wait" loader
 * to a target Moodle 5 installation.
 *
 * Usage:
 *   php deploy/moodle/apply-yerh-moodle-theme.php [/var/www/moodle]
 *   php /var/www/moodle/admin/cli/purge_caches.php
 */

define('CLI_SCRIPT', true);

$moodleRoot = $argv[1] ?? '/var/www/moodle';
$configFile = rtrim($moodleRoot, '/\\') . '/config.php';

if (! is_file($configFile)) {
    fwrite(STDERR, "Moodle config.php not found at {$configFile}\n");
    exit(1);
}

require $configFile;

$existingHead = (string) get_config('core', 'additionalhtmlhead');
$existingHead = preg_replace('/<!-- yerh-moodle-brand-meta -->.*?<!-- \/yerh-moodle-brand-meta -->/s', '', $existingHead);
$existingHead = preg_replace('/<!-- yerh-moodle-login-theme -->.*?<!-- \/yerh-moodle-login-theme -->/s', '', $existingHead);
$existingHead = preg_replace('/<!-- yerh-moodle-nav-loader -->.*?<!-- \/yerh-moodle-nav-loader -->/s', '', $existingHead);
$existingHead = rtrim($existingHead);

$baseUrl = htmlspecialchars(rtrim((string) $CFG->wwwroot, '/'), ENT_QUOTES, 'UTF-8');
$logoPng = $baseUrl . '/local/yerhsso/pix/yerh-logo.png';
$brandMetaHead = <<<HTML

<!-- yerh-moodle-brand-meta -->
<link rel="icon" href="{$logoPng}" type="image/png" />
<link rel="shortcut icon" href="{$logoPng}" type="image/png" />
<link rel="apple-touch-icon" href="{$logoPng}" />
<meta property="og:type" content="website" />
<meta property="og:site_name" content="YERH Learning" />
<meta property="og:title" content="YERH Learning — Courses & Incubation Pathways" />
<meta property="og:description" content="Practical entrepreneurship courses, guided venture pathways, and certifications on YERH Learning." />
<meta property="og:url" content="{$baseUrl}/" />
<meta property="og:image" content="{$logoPng}" />
<meta property="og:image:type" content="image/png" />
<meta name="twitter:card" content="summary" />
<meta name="twitter:title" content="YERH Learning — Courses & Incubation Pathways" />
<meta name="twitter:description" content="Practical entrepreneurship courses, guided venture pathways, and certifications on YERH Learning." />
<meta name="twitter:image" content="{$logoPng}" />
<!-- /yerh-moodle-brand-meta -->
HTML;

$loginThemeHead = <<<'HTML'

<!-- yerh-moodle-login-theme -->
<style>
body.pagelayout-login #page-footer {
  display: none !important;
}
body.pagelayout-login,
body.pagelayout-login #page-wrapper,
body.pagelayout-login #page {
  background: #f4f6fb !important;
  color: #11203e;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  margin: 0 !important;
  padding: 0 !important;
  min-height: 100dvh;
}
body.pagelayout-login .yerh-moodle-login-shell {
  min-height: 100dvh;
  display: grid;
  place-items: center;
  padding: 12px 18px;
}
body.pagelayout-login .yerh-moodle-login-card,
body.pagelayout-login .login-container,
body.pagelayout-login .card,
body.pagelayout-login .alert,
body.pagelayout-login .btn,
body.pagelayout-login .form-control,
body.pagelayout-login .input-group-text {
  border-radius: 0 !important;
}
body.pagelayout-login .yerh-moodle-login-card {
  width: min(1000px, 100%);
  display: grid;
  grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr);
  max-height: calc(100dvh - 24px);
  background: #ffffff;
  border: 1px solid #d7dfec;
  border-radius: 0 !important;
  box-shadow: 0 20px 52px rgba(17, 32, 62, 0.15);
  overflow: hidden;
}
body.pagelayout-login .yerh-moodle-login-photo {
  position: relative;
  min-height: 100%;
  background: #13213a;
}
body.pagelayout-login .yerh-moodle-photo-wrap {
  position: relative;
  width: 100%;
  height: 100%;
  min-height: 100%;
}
body.pagelayout-login .yerh-moodle-photo-img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
body.pagelayout-login .yerh-moodle-photo-overlay {
  position: relative;
  z-index: 2;
  height: 100%;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  gap: 6px;
  padding: clamp(18px, 2.5vw, 28px);
  background: linear-gradient(to top, rgba(17, 32, 62, 0.92) 0%, rgba(17, 32, 62, 0.42) 55%, rgba(17, 32, 62, 0.1) 100%);
  color: #ffffff;
}
body.pagelayout-login .yerh-moodle-photo-overlay h2 {
  font-size: clamp(19px, 1.9vw, 24px);
  font-weight: 700;
  line-height: 1.25;
  margin: 0;
  color: #ffffff;
}
body.pagelayout-login .yerh-moodle-photo-overlay p {
  margin: 0;
  font-size: 13px;
  color: #dbe4f3;
  line-height: 1.45;
}
body.pagelayout-login .yerh-moodle-login-form-col {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: clamp(16px, 2.4vw, 26px) clamp(20px, 3vw, 36px);
  background: #ffffff;
  overflow-y: auto;
}
body.pagelayout-login .yerh-moodle-login-box {
  width: min(390px, 100%);
  border: 0;
  background: transparent;
}
body.pagelayout-login .yerh-moodle-brand-wrap {
  display: flex;
  justify-content: center;
  margin-bottom: 8px;
}
body.pagelayout-login .yerh-moodle-circular-logo {
  width: 64px;
  height: 64px;
  border-radius: 50% !important;
  object-fit: cover;
  background: #ffffff;
  padding: 3px;
  border: 2px solid #d7dfec;
  box-shadow: 0 4px 14px rgba(17, 32, 62, 0.14);
}
body.pagelayout-login .yerh-moodle-title {
  text-align: center;
  font-size: 21px;
  font-weight: 700;
  color: #192c57;
  margin: 0 0 3px;
}
body.pagelayout-login .yerh-moodle-subtitle {
  text-align: center;
  font-size: 13px;
  margin: 0 0 12px;
}
body.pagelayout-login .yerh-moodle-sso-wrap {
  display: grid;
  gap: 8px;
  margin-bottom: 10px;
}
body.pagelayout-login .yerh-moodle-google-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  padding: 8px 14px;
  min-height: 40px;
  border-radius: 0 !important;
  border: 1.5px solid #c5cfe0;
  background: #f8fafd;
  color: #11203e;
  font-size: 14px;
  font-weight: 600;
  box-shadow: 0 2px 6px rgba(17, 32, 62, 0.07);
  transition: background-color 160ms ease, border-color 160ms ease, box-shadow 160ms ease, transform 140ms ease;
}
body.pagelayout-login .yerh-moodle-google-btn:hover {
  background: #e9f1ff;
  border-color: #192c57;
  color: #0e1c36;
  box-shadow: 0 6px 16px rgba(25, 44, 87, 0.16);
  transform: translateY(-1px);
}
body.pagelayout-login .yerh-moodle-google-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 50% !important;
  background: #ffffff;
  box-shadow: 0 1px 3px rgba(17, 32, 62, 0.14);
  flex-shrink: 0;
}
body.pagelayout-login .yerh-moodle-sso-btn {
  background: #cbae2d;
  border-color: #cbae2d;
  color: #11203e;
  font-weight: 700;
  font-size: 14px;
  padding: 8px 14px;
  min-height: 38px;
  border-radius: 0 !important;
  transition: background-color 160ms ease, transform 140ms ease;
}
body.pagelayout-login .yerh-moodle-sso-btn:hover {
  background: #bfa11f;
  border-color: #bfa11f;
  color: #11203e;
  transform: translateY(-1px);
}
body.pagelayout-login .yerh-moodle-sep {
  margin: 4px 0 2px !important;
  font-size: 12px;
}
body.pagelayout-login .form-label {
  font-size: 13px;
  margin-bottom: 3px;
  font-weight: 600;
  color: #192c57;
}
body.pagelayout-login .form-control {
  min-height: 38px;
  height: 38px;
  font-size: 14px;
  border-radius: 0 !important;
  border: 1px solid #b8c2d4;
}
body.pagelayout-login #loginbtn {
  background: #192c57;
  border-color: #192c57;
  color: #ffffff;
  font-weight: 650;
  font-size: 14px;
  padding: 8px 16px;
  min-height: 40px;
  border-radius: 0 !important;
}
body.pagelayout-login #loginbtn:hover {
  background: #11203e;
}
body.pagelayout-login .login-cookiesnotice {
  margin-top: 4px;
  font-size: 12px;
}
@media (max-width: 860px) {
  body.pagelayout-login .yerh-moodle-login-card {
    grid-template-columns: 1fr;
    max-height: none;
  }
  body.pagelayout-login .yerh-moodle-photo-wrap {
    min-height: 170px;
  }
}
</style>
<!-- /yerh-moodle-login-theme -->
HTML;

$loaderHead = <<<'HTML'

<!-- yerh-moodle-nav-loader -->
<style>
#yerh-moodle-nav-loader.yerh-moodle-nav-loader {
  position: fixed;
  inset: 0;
  z-index: 99999;
  display: grid;
  place-items: center;
  background: rgba(246, 247, 251, 0.84);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  color: #192c57;
  opacity: 0;
  visibility: hidden;
  pointer-events: none;
  transition: opacity 160ms ease, visibility 160ms ease;
}
#yerh-moodle-nav-loader.yerh-moodle-nav-loader.is-active {
  opacity: 1;
  visibility: visible;
  pointer-events: auto;
}
.yerh-moodle-nav-loader__stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
  text-align: center;
  padding-inline: 16px;
}
.yerh-moodle-nav-loader__wait {
  margin: 0;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 16px;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: #192c57;
}
.yerh-moodle-dots {
  display: inline-flex;
  min-width: 1.55em;
  letter-spacing: 0.08em;
}
.yerh-moodle-nav-loader__emblem {
  position: relative;
  display: grid;
  width: 110px;
  aspect-ratio: 1;
  place-items: center;
  isolation: isolate;
}
.yerh-moodle-nav-loader__pulse {
  position: absolute;
  inset: -6px;
  z-index: -2;
  border-radius: 50%;
  border: 2px solid rgb(203 174 45 / 55%);
  background: radial-gradient(circle, rgb(203 174 45 / 18%) 0%, rgb(33 95 201 / 0%) 72%);
  pointer-events: none;
}
.yerh-moodle-nav-loader__emblem::before,
.yerh-moodle-nav-loader__emblem::after {
  position: absolute;
  z-index: -1;
  inset: 0;
  border-radius: 50%;
  content: "";
  -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
  mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
}
.yerh-moodle-nav-loader__emblem::before {
  background: conic-gradient(transparent 2deg, #215fc9 23deg, #8cc6ff 32deg, transparent 52deg 108deg, #cbae2d 125deg, #ffe296 135deg, transparent 157deg);
}
.yerh-moodle-nav-loader__emblem::after {
  inset: 6px;
  background: conic-gradient(from 215deg, transparent 5deg, #e32938 34deg, #ff918a 42deg, transparent 59deg);
}
.yerh-moodle-nav-loader__emblem img {
  display: block;
  width: 72%;
  height: auto;
  border-radius: 50%;
  background: #ffffff;
  box-shadow: 0 8px 26px rgba(25, 44, 87, 0.22);
}
@media (prefers-reduced-motion: no-preference) {
  .yerh-moodle-nav-loader__emblem::before {
    animation: yerh-ml-orbit 2.1s linear infinite;
  }
  .yerh-moodle-nav-loader__emblem::after {
    animation: yerh-ml-orbit 1.45s linear reverse infinite;
  }
  .yerh-moodle-nav-loader__emblem img {
    animation: yerh-ml-heartbeat 1.35s ease-in-out infinite;
  }
  .yerh-moodle-nav-loader__pulse {
    animation: yerh-ml-pulse 1.35s ease-out infinite;
  }
  .yerh-moodle-dots span:nth-child(1) {
    animation: yerh-ml-dot-1 1.6s steps(1, end) infinite;
  }
  .yerh-moodle-dots span:nth-child(2) {
    animation: yerh-ml-dot-2 1.6s steps(1, end) infinite;
  }
  .yerh-moodle-dots span:nth-child(3) {
    animation: yerh-ml-dot-3 1.6s steps(1, end) infinite;
  }
  .yerh-moodle-dots span:nth-child(4) {
    animation: yerh-ml-dot-4 1.6s steps(1, end) infinite;
  }
}
@keyframes yerh-ml-orbit {
  to { transform: rotate(360deg); }
}
@keyframes yerh-ml-heartbeat {
  0%, 68%, 100% { transform: scale(0.96); }
  14% { transform: scale(1.13); }
  28% { transform: scale(0.97); }
  42% { transform: scale(1.1); }
}
@keyframes yerh-ml-pulse {
  0% { transform: scale(0.86); opacity: 0.72; }
  70%, 100% { transform: scale(1.38); opacity: 0; }
}
@keyframes yerh-ml-dot-1 {
  0%, 100% { opacity: 0; }
  15%, 94% { opacity: 1; }
}
@keyframes yerh-ml-dot-2 {
  0%, 100% { opacity: 0; }
  35%, 94% { opacity: 1; }
}
@keyframes yerh-ml-dot-3 {
  0%, 100% { opacity: 0; }
  55%, 94% { opacity: 1; }
}
@keyframes yerh-ml-dot-4 {
  0%, 100% { opacity: 0; }
  75%, 94% { opacity: 1; }
}
</style>
<!-- /yerh-moodle-nav-loader -->
HTML;

$loaderFooter = <<<'HTML'
<!-- yerh-moodle-nav-loader-dom -->
<div id="yerh-moodle-nav-loader" class="yerh-moodle-nav-loader" role="status" aria-live="polite" aria-hidden="true">
  <div class="yerh-moodle-nav-loader__stack">
    <p class="yerh-moodle-nav-loader__wait">Please Wait<span class="yerh-moodle-dots" aria-hidden="true"><span>.</span><span>.</span><span>.</span><span>.</span></span></p>
    <span class="yerh-moodle-nav-loader__emblem" aria-hidden="true">
      <span class="yerh-moodle-nav-loader__pulse" aria-hidden="true"></span>
      <img src="/local/yerhsso/pix/yerh-logo-224.webp" width="80" height="80" alt="" />
    </span>
  </div>
</div>
<script>
(function () {
  var overlay = document.getElementById('yerh-moodle-nav-loader');
  if (!overlay) return;
  var delayTimer = null;
  var safetyTimer = null;

  function showNow() {
    overlay.classList.add('is-active');
    overlay.setAttribute('aria-hidden', 'false');
    if (safetyTimer) clearTimeout(safetyTimer);
    safetyTimer = setTimeout(hideNow, 15000);
  }

  function hideNow() {
    if (delayTimer) {
      clearTimeout(delayTimer);
      delayTimer = null;
    }
    if (safetyTimer) {
      clearTimeout(safetyTimer);
      safetyTimer = null;
    }
    overlay.classList.remove('is-active');
    overlay.setAttribute('aria-hidden', 'true');
  }

  function scheduleShow() {
    if (delayTimer) clearTimeout(delayTimer);
    delayTimer = setTimeout(showNow, 180);
  }

  function isSameDocumentAnchor(anchor) {
    var rawHref = anchor.getAttribute('href') || '';
    if (!rawHref || rawHref.charAt(0) === '#') return true;
    try {
      var target = new URL(anchor.href, window.location.href);
      if (target.origin !== window.location.origin) return true;
      return (
        target.pathname === window.location.pathname &&
        target.search === window.location.search &&
        target.hash !== ''
      );
    } catch (err) {
      return true;
    }
  }

  document.addEventListener('click', function (event) {
    if (event.defaultPrevented || event.button !== 0) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    var target = event.target;
    if (!target || !target.closest) return;
    var anchor = target.closest('a[href]');
    if (!anchor) return;
    if (anchor.hasAttribute('download')) return;
    if (anchor.target && anchor.target !== '_self') return;
    if (anchor.matches('[data-toggle], [data-bs-toggle], [data-action], [aria-haspopup], [role="tab"], [role="button"], .dropdown-toggle')) return;
    var rawHref = (anchor.getAttribute('href') || '').trim();
    if (/^(javascript|mailto|tel):/i.test(rawHref)) return;
    if (/forcedownload=1|\/pluginfile\.php|\/backup\//i.test(anchor.href)) return;
    if (isSameDocumentAnchor(anchor)) return;
    scheduleShow();
  }, false);

  document.addEventListener('submit', function (event) {
    if (event.defaultPrevented) return;
    var form = event.target;
    if (!form || form.tagName !== 'FORM') return;
    if (form.target && form.target !== '_self') return;
    if (form.hasAttribute('data-ajax') || form.closest('.modal')) return;
    var action = form.getAttribute('action') || '';
    if (/forcedownload=1|\/backup\//i.test(action)) return;
    scheduleShow();
  }, false);

  window.addEventListener('pageshow', hideNow);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') hideNow();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') hideNow();
  });
})();
</script>
<!-- /yerh-moodle-nav-loader-dom -->
HTML;

set_config('additionalhtmlhead', ($existingHead !== '' ? $existingHead . "\n" : '') . $brandMetaHead . $loginThemeHead . $loaderHead);
set_config('additionalhtmlfooter', $loaderFooter);
set_config('passwordpolicy', 0);
set_config('authloginviaemail', 1);
set_config('enablemobilewebservice', 1);
set_config('typeoflogin', 2, 'tool_mobile');

$logoSource = rtrim($moodleRoot, '/\\') . '/public/local/yerhsso/pix/yerh-logo.png';
if (is_file($logoSource)) {
    $fs = get_file_storage();
    $syscontext = context_system::instance();
    foreach (['logo', 'logocompact', 'favicon'] as $area) {
        $fs->delete_area_files($syscontext->id, 'core_admin', $area, 0);
        $fs->create_file_from_pathname([
            'contextid' => $syscontext->id,
            'component' => 'core_admin',
            'filearea'  => $area,
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'yerh-logo.png',
        ], $logoSource);
        set_config($area, '/yerh-logo.png', 'core_admin');
    }
}

echo "APPLIED_YERH_MOODLE_THEME\n";
