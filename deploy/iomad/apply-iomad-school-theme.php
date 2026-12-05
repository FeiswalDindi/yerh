<?php
/**
 * CLI helper: Configures real IOMAD 5.1 (schools.feiso.me or local IOMAD) with
 * full Moodle Boost UI styled to match YERH's navy & gold brand, unified school login,
 * and Kenyan parent-phone password settings.
 *
 * Usage: php deploy/iomad/apply-iomad-school-theme.php [/var/www/iomad]
 */
define('CLI_SCRIPT', true);

$iomadRoot = rtrim($argv[1] ?? '/var/www/iomad', '/\\');
require_once($iomadRoot . '/config.php');

// 1. Route unauthenticated logins through our branded school-subdomain login page
//    (use a relative path so it stays on the visitor's current school subdomain!).
set_config('alternateloginurl', '/local/yerhschools/login.php');

// 2. Allow Kenyan parent phone numbers (07XXXXXXXX / 01XXXXXXXX) as student passwords,
//    paired with brute-force lockout protection and email login for staff.
set_config('passwordpolicy', 0);
set_config('minpasswordlength', 8);
set_config('lockoutthreshold', 6);
set_config('lockoutwindow', 1800);
set_config('lockoutduration', 900);
set_config('authloginviaemail', 1);
set_config('authpreventaccountcreation', 1);

// 3. Keep primary & high school learners isolated + enable Moodle Mobile App web services.
set_config('forcelogin', 1);
set_config('guestloginbutton', 0);
set_config('enablemobilewebservice', 1);

// 4. Full Moodle Boost theme styled in YERH navy (#192c57) & gold (#cbae2d).
$scssPre = <<<'SCSS'
$primary: #192c57;
$secondary: #cbae2d;
$link-color: #192c57;
SCSS;

$scss = <<<'SCSS'
.navbar.fixed-top {
  background-color: #192c57 !important;
  border-bottom: 3px solid #cbae2d !important;
  color: #ffffff !important;
}
.navbar.fixed-top .nav-link,
.navbar.fixed-top .navbar-brand,
.navbar.fixed-top .navbar-text,
.navbar.fixed-top .icon,
.navbar.fixed-top .dropdown-toggle,
.navbar.fixed-top .usertext,
.navbar.fixed-top #usernavigation,
.navbar.fixed-top #usernavigation > *,
.navbar.fixed-top #usernavigation a:not(.dropdown-item),
.navbar.fixed-top #usernavigation span:not(.badge):not(.userinitials),
.navbar.fixed-top #usernavigation label,
.navbar.fixed-top .editmode-switch-form,
.navbar.fixed-top .editmode-switch-form label,
.navbar.fixed-top .popover-region-toggle,
.navbar.fixed-top .login {
  color: #ffffff !important;
}
.navbar.fixed-top .navbar-toggler {
  color: #ffffff !important;
  border-color: rgba(255, 255, 255, 0.35) !important;
}
.navbar.fixed-top .navbar-toggler-icon {
  filter: brightness(0) invert(1);
}
.navbar.fixed-top .divider {
  border-color: rgba(255, 255, 255, 0.25) !important;
}
.navbar.fixed-top .userinitials {
  background-color: #ffffff !important;
  color: #192c57 !important;
  font-weight: 700;
}
.navbar.fixed-top .nav-link.active,
.navbar.fixed-top .nav-link:hover,
.navbar.fixed-top #usernavigation a:not(.dropdown-item):hover {
  color: #f3d76d !important;
  border-bottom-color: #cbae2d !important;
}
.navbar.fixed-top .companymenu {
  display: flex;
  align-items: center;
  margin-right: 0.5rem;
}
.navbar.fixed-top .companymenu .companybutton {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 4px 12px 4px 6px;
  background-color: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(203, 174, 45, 0.5);
  border-radius: 999px;
  color: #ffffff !important;
  font-weight: 600;
  font-size: 0.875rem;
  line-height: 1.2;
  white-space: nowrap;
}
.navbar.fixed-top .companymenu .companybutton img {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background-color: #ffffff;
  object-fit: contain;
}
.navbar.fixed-top .editmode-switch-form .form-check-input:checked {
  background-color: #cbae2d !important;
  border-color: #cbae2d !important;
}
/* Keep white-surface dropdowns, popovers, and search inputs inside navbar crisp dark-on-white */
.navbar.fixed-top #usernavigation .dropdown-menu,
.navbar.fixed-top #usernavigation .popover-region-container,
.navbar.fixed-top .dropdown-menu,
.navbar.fixed-top .popover-region-container {
  color: #1d2125 !important;
  background-color: #ffffff !important;
}
.navbar.fixed-top #usernavigation .dropdown-menu .dropdown-item,
.navbar.fixed-top #usernavigation .dropdown-menu a,
.navbar.fixed-top #usernavigation .dropdown-menu span,
.navbar.fixed-top #usernavigation .dropdown-menu label,
.navbar.fixed-top #usernavigation .dropdown-menu .icon,
.navbar.fixed-top #usernavigation .popover-region-container a,
.navbar.fixed-top #usernavigation .popover-region-container span,
.navbar.fixed-top #usernavigation .popover-region-container label,
.navbar.fixed-top #usernavigation .popover-region-container .icon,
.navbar.fixed-top #usernavigation .popover-region-container h3,
.navbar.fixed-top .dropdown-menu .dropdown-item,
.navbar.fixed-top .dropdown-menu a,
.navbar.fixed-top .dropdown-menu span,
.navbar.fixed-top .dropdown-menu .icon {
  color: #1d2125 !important;
}
.navbar.fixed-top #usernavigation .dropdown-menu .dropdown-item:hover,
.navbar.fixed-top #usernavigation .dropdown-menu .dropdown-item:focus,
.navbar.fixed-top .dropdown-menu .dropdown-item:hover,
.navbar.fixed-top .dropdown-menu .dropdown-item:focus {
  background-color: #f1f5f9 !important;
  color: #192c57 !important;
}
.navbar.fixed-top .simplesearchform .form-control {
  background-color: #ffffff !important;
  color: #1d2125 !important;
}
.btn-primary {
  background-color: #192c57;
  border-color: #192c57;
}
.btn-primary:hover {
  background-color: #102042;
  border-color: #102042;
}
.card.dashboard-card,
.block.card {
  border-radius: 0;
  border-top: 3px solid #192c57;
}
/* Hide redundant "IOMAD dashboard" navbar link (Dashboard already shows the IOMAD school console) */
.primary-navigation [data-key="ioaddashboardnode"],
.primary-navigation li:has(> a[href*="/blocks/iomad_company_admin/index.php"]),
#theme_boost-drawers-primary [data-key="ioaddashboardnode"],
#theme_boost-drawers-primary a[href*="/blocks/iomad_company_admin/index.php"] {
  display: none !important;
}
SCSS;

foreach (['theme_boost', 'theme_iomadboost'] as $themePlugin) {
    set_config('scsspre', $scssPre, $themePlugin);
    set_config('scss', $scss, $themePlugin);
    set_config('brandcolor', '#192c57', $themePlugin);
}

// 5. Install YERH logo & preferred favicon.ico into IOMAD/Moodle header & root paths.
$pixDir = $iomadRoot . '/public/local/yerhschools/pix';
$roundLogo = $pixDir . '/yerh-favicon-round.png';
$fullLogo = $pixDir . '/yerh-logo.png';
$faviconIco = $pixDir . '/favicon.ico';
$logoFile = is_file($roundLogo) ? $roundLogo : $fullLogo;
$logoName = is_file($roundLogo) ? 'yerh-favicon-round.png' : 'yerh-logo.png';

$fs = get_file_storage();
$syscontext = context_system::instance();

if (is_file($logoFile)) {
    foreach (['logo', 'logocompact'] as $area) {
        $fs->delete_area_files($syscontext->id, 'core_admin', $area, 0);
        $fs->create_file_from_pathname([
            'contextid' => $syscontext->id,
            'component' => 'core_admin',
            'filearea'  => $area,
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => $logoName,
        ], $logoFile);
        set_config($area, '/' . $logoName, 'core_admin');
    }
}

$faviconFile = is_file($faviconIco) ? $faviconIco : $logoFile;
$faviconName = is_file($faviconIco) ? 'favicon.ico' : $logoName;
if (is_file($faviconFile)) {
    $fs->delete_area_files($syscontext->id, 'core_admin', 'favicon', 0);
    $fs->create_file_from_pathname([
        'contextid' => $syscontext->id,
        'component' => 'core_admin',
        'filearea'  => 'favicon',
        'itemid'    => 0,
        'filepath'  => '/',
        'filename'  => $faviconName,
    ], $faviconFile);
    set_config('favicon', '/' . $faviconName, 'core_admin');
}

if (is_file($faviconIco)) {
    @copy($faviconIco, $iomadRoot . '/public/favicon.ico');
    foreach (['iomadboost', 'boost'] as $themeDir) {
        $themePix = $iomadRoot . '/public/theme/' . $themeDir . '/pix';
        if (is_dir($themePix)) {
            @copy($faviconIco, $themePix . '/favicon.ico');
        }
    }
}

$emblemWebp = $pixDir . '/yerh-logo-224.webp';
$inlineLogoSrc = is_file($emblemWebp)
    ? 'data:image/webp;base64,' . base64_encode((string) file_get_contents($emblemWebp))
    : '/local/yerhschools/pix/yerh-logo-224.webp';

$existingHead = (string) get_config('core', 'additionalhtmlhead');
$existingHead = preg_replace('/<!-- yerh-iomad-favicon -->.*?<!-- \/yerh-iomad-favicon -->/s', '', $existingHead);
$existingHead = preg_replace('/<!-- yerh-iomad-nav-loader -->.*?<!-- \/yerh-iomad-nav-loader -->/s', '', $existingHead);
$existingHead = rtrim($existingHead);

$faviconHead = <<<'HTML'

<!-- yerh-iomad-favicon -->
<script>
(function () {
  var links = document.querySelectorAll('head link[rel*="icon"]');
  for (var i = 0; i < links.length; i++) {
    if (!links[i].hasAttribute('data-yerh-icon')) {
      links[i].parentNode && links[i].parentNode.removeChild(links[i]);
    }
  }
})();
</script>
<link rel="icon" data-yerh-icon="1" href="/local/yerhschools/pix/favicon.ico" sizes="any" />
<link rel="shortcut icon" data-yerh-icon="1" href="/local/yerhschools/pix/favicon.ico" />
<link rel="icon" data-yerh-icon="1" href="/local/yerhschools/pix/favicon-32x32.png" sizes="32x32" type="image/png" />
<link rel="apple-touch-icon" data-yerh-icon="1" href="/local/yerhschools/pix/apple-touch-icon.png" />
<!-- /yerh-iomad-favicon -->
<!-- yerh-iomad-nav-loader -->
<noscript><style>#yerh-iomad-nav-loader { display: none !important; }</style></noscript>
<style>
#yerh-iomad-nav-loader.yerh-iomad-nav-loader {
  position: fixed;
  inset: 0;
  z-index: 99999;
  display: grid;
  place-items: center;
  background: rgba(246, 247, 251, 0.94);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  color: #192c57;
  opacity: 0;
  visibility: hidden;
  pointer-events: none;
  transition: opacity 200ms ease, visibility 200ms ease;
}
#yerh-iomad-nav-loader.yerh-iomad-nav-loader.is-active {
  opacity: 1;
  visibility: visible;
  pointer-events: auto;
}
#yerh-iomad-nav-loader.yerh-iomad-nav-loader.is-booting {
  background: #f6f7fb;
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}
.yerh-iomad-nav-loader__stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
  text-align: center;
  padding-inline: 16px;
}
.yerh-iomad-nav-loader__wait {
  margin: 0;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 16px;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: #192c57;
}
.yerh-iomad-dots {
  display: inline-flex;
  min-width: 1.55em;
  letter-spacing: 0.08em;
}
.yerh-iomad-nav-loader__slow {
  margin: 0;
  min-height: 1.2em;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 13px;
  font-weight: 500;
  color: #4c5d7a;
  opacity: 0;
  transition: opacity 240ms ease;
}
.yerh-iomad-nav-loader__slow.is-visible {
  opacity: 1;
}
.yerh-iomad-nav-loader__emblem {
  position: relative;
  display: grid;
  width: 110px;
  aspect-ratio: 1;
  place-items: center;
  isolation: isolate;
}
.yerh-iomad-nav-loader__pulse {
  position: absolute;
  inset: -6px;
  z-index: -2;
  border-radius: 50%;
  border: 2px solid rgba(203, 174, 45, 0.55);
  background: radial-gradient(circle, rgba(203, 174, 45, 0.18) 0%, rgba(33, 95, 201, 0) 72%);
  pointer-events: none;
}
.yerh-iomad-nav-loader__emblem::before,
.yerh-iomad-nav-loader__emblem::after {
  position: absolute;
  z-index: -1;
  inset: 0;
  border-radius: 50%;
  content: "";
  -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
  mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
}
.yerh-iomad-nav-loader__emblem::before {
  background: conic-gradient(transparent 2deg, #215fc9 23deg, #8cc6ff 32deg, transparent 52deg 108deg, #cbae2d 125deg, #ffe296 135deg, transparent 157deg);
}
.yerh-iomad-nav-loader__emblem::after {
  inset: 6px;
  background: conic-gradient(from 215deg, transparent 5deg, #e32938 34deg, #ff918a 42deg, transparent 59deg);
}
.yerh-iomad-nav-loader__emblem img {
  display: block;
  width: 72%;
  height: auto;
  border-radius: 50%;
  background: #ffffff;
  box-shadow: 0 8px 26px rgba(25, 44, 87, 0.22);
}
@media (prefers-reduced-motion: no-preference) {
  .yerh-iomad-nav-loader__emblem::before {
    animation: yerh-il-orbit 2.1s linear infinite;
  }
  .yerh-iomad-nav-loader__emblem::after {
    animation: yerh-il-orbit 1.45s linear reverse infinite;
  }
  .yerh-iomad-nav-loader__emblem img {
    animation: yerh-il-bounce 1.55s cubic-bezier(0.45, 0, 0.28, 1) infinite;
  }
  .yerh-iomad-nav-loader__pulse {
    animation: yerh-il-pulse 1.55s ease-out infinite;
  }
  .yerh-iomad-dots span:nth-child(1) { animation: yerh-il-dot-1 1.6s steps(1, end) infinite; }
  .yerh-iomad-dots span:nth-child(2) { animation: yerh-il-dot-2 1.6s steps(1, end) infinite; }
  .yerh-iomad-dots span:nth-child(3) { animation: yerh-il-dot-3 1.6s steps(1, end) infinite; }
  .yerh-iomad-dots span:nth-child(4) { animation: yerh-il-dot-4 1.6s steps(1, end) infinite; }
}
@keyframes yerh-il-orbit { to { transform: rotate(360deg); } }
@keyframes yerh-il-bounce {
  0%, 100% { transform: translateY(5px) scale(0.9); }
  50% { transform: translateY(-8px) scale(1.09); }
  72% { transform: translateY(1px) scale(0.97); }
  86% { transform: translateY(-2px) scale(1); }
}
@keyframes yerh-il-pulse {
  0% { transform: scale(0.86); opacity: 0.72; }
  70%, 100% { transform: scale(1.38); opacity: 0; }
}
@keyframes yerh-il-dot-1 { 0%, 100% { opacity: 0; } 15%, 94% { opacity: 1; } }
@keyframes yerh-il-dot-2 { 0%, 100% { opacity: 0; } 35%, 94% { opacity: 1; } }
@keyframes yerh-il-dot-3 { 0%, 100% { opacity: 0; } 55%, 94% { opacity: 1; } }
@keyframes yerh-il-dot-4 { 0%, 100% { opacity: 0; } 75%, 94% { opacity: 1; } }
</style>
<!-- /yerh-iomad-nav-loader -->
HTML;
set_config('additionalhtmlhead', ltrim($existingHead . "\n" . $faviconHead));

$existingTop = (string) get_config('core', 'additionalhtmltopofbody');
$existingTop = preg_replace('/<!-- yerh-iomad-nav-loader-top -->.*?<!-- \/yerh-iomad-nav-loader-top -->/s', '', $existingTop);
$existingTop = rtrim($existingTop);

$loaderTopOfBody = <<<HTML

<!-- yerh-iomad-nav-loader-top -->
<div id="yerh-iomad-nav-loader" class="yerh-iomad-nav-loader is-active is-booting" role="status" aria-live="polite" aria-hidden="false">
  <div class="yerh-iomad-nav-loader__stack">
    <p class="yerh-iomad-nav-loader__wait">Please Wait<span class="yerh-iomad-dots" aria-hidden="true"><span>.</span><span>.</span><span>.</span><span>.</span></span></p>
    <span class="yerh-iomad-nav-loader__emblem" aria-hidden="true">
      <span class="yerh-iomad-nav-loader__pulse" aria-hidden="true"></span>
      <img src="{$inlineLogoSrc}" width="80" height="80" decoding="sync" fetchpriority="high" alt="" />
    </span>
    <p id="yerh-iomad-nav-loader-slow" class="yerh-iomad-nav-loader__slow">Still loading…</p>
  </div>
</div>
<script>
(function () {
  var overlay = document.getElementById('yerh-iomad-nav-loader');
  if (!overlay) return;
  var slowLine = document.getElementById('yerh-iomad-nav-loader-slow');
  var inIframe = false;
  try { inIframe = window.self !== window.top; } catch (e) { inIframe = true; }
  var b = document.body;
  var skipLayout = b && /(^|\s)(pagelayout-embedded|pagelayout-print|pagelayout-frametop)(\s|$)/.test(b.className);
  if (inIframe || skipLayout) {
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
    return;
  }
  window.__yerhIomadSlowTimer = setTimeout(function () {
    if (overlay.classList.contains('is-active') && slowLine) slowLine.classList.add('is-visible');
  }, 6000);
  window.__yerhIomadHardTimer = setTimeout(function () {
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
    if (slowLine) slowLine.classList.remove('is-visible');
  }, 12000);
})();
</script>
<!-- /yerh-iomad-nav-loader-top -->
HTML;
set_config('additionalhtmltopofbody', ltrim($existingTop . "\n" . $loaderTopOfBody));

$existingFooter = (string) get_config('core', 'additionalhtmlfooter');
$existingFooter = preg_replace('/<!-- yerh-iomad-nav-loader-dom -->.*?<!-- \/yerh-iomad-nav-loader-dom -->/s', '', $existingFooter);
$existingFooter = rtrim($existingFooter);

$loaderFooter = <<<'HTML'

<!-- yerh-iomad-nav-loader-dom -->
<script>
(function () {
  var overlay = document.getElementById('yerh-iomad-nav-loader');
  if (!overlay) return;
  var slowLine = document.getElementById('yerh-iomad-nav-loader-slow');
  var slowTimer = null;
  var safetyTimer = null;
  var bootFallbackTimer = null;
  var userNavStarted = false;
  var lastDownloadAt = 0;

  function clearBootTimers() {
    if (window.__yerhIomadSlowTimer) { clearTimeout(window.__yerhIomadSlowTimer); window.__yerhIomadSlowTimer = null; }
    if (window.__yerhIomadHardTimer) { clearTimeout(window.__yerhIomadHardTimer); window.__yerhIomadHardTimer = null; }
    if (bootFallbackTimer) { clearTimeout(bootFallbackTimer); bootFallbackTimer = null; }
  }

  function showNow(isBoot) {
    clearBootTimers();
    if (!isBoot) {
      userNavStarted = true;
      overlay.classList.remove('is-booting');
    }
    if (slowLine) slowLine.classList.remove('is-visible');
    overlay.classList.add('is-active');
    overlay.setAttribute('aria-hidden', 'false');
    if (slowTimer) clearTimeout(slowTimer);
    slowTimer = setTimeout(function () {
      if (overlay.classList.contains('is-active') && slowLine) slowLine.classList.add('is-visible');
    }, 6000);
    if (safetyTimer) clearTimeout(safetyTimer);
    safetyTimer = setTimeout(hideNow, 30000);
  }

  function hideNow() {
    clearBootTimers();
    if (slowTimer) { clearTimeout(slowTimer); slowTimer = null; }
    if (safetyTimer) { clearTimeout(safetyTimer); safetyTimer = null; }
    if (slowLine) slowLine.classList.remove('is-visible');
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
  }

  function finishBoot() {
    if (userNavStarted) return;
    hideNow();
  }

  if (document.readyState === 'complete') {
    requestAnimationFrame(function () { requestAnimationFrame(finishBoot); });
  } else {
    window.addEventListener('load', function () {
      requestAnimationFrame(function () { requestAnimationFrame(finishBoot); });
    }, { once: true });
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', function () {
        bootFallbackTimer = setTimeout(finishBoot, 3500);
      }, { once: true });
    } else {
      bootFallbackTimer = setTimeout(finishBoot, 3500);
    }
  }

  function isSameDocumentAnchor(anchor) {
    var rawHref = anchor.getAttribute('href') || '';
    if (!rawHref || rawHref.charAt(0) === '#') return true;
    try {
      var target = new URL(anchor.href, window.location.href);
      return target.origin === window.location.origin && target.pathname === window.location.pathname && target.search === window.location.search && target.hash !== '';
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
    var rawHref = (anchor.getAttribute('href') || '').trim();
    if (/^(javascript|mailto|tel|moodlemobile):/i.test(rawHref)) return;
    if (anchor.hasAttribute('download') || /forcedownload=1|\/pluginfile\.php|\/backup\/|\/export/i.test(anchor.href)) {
      lastDownloadAt = Date.now();
      return;
    }
    if (anchor.target && anchor.target !== '_self') return;
    if (anchor.closest('.tox, .atto_editor')) return;
    if (anchor.matches('[data-toggle], [data-bs-toggle], [data-action], [data-dismiss], [data-bs-dismiss], [aria-haspopup], [role="tab"], [role="button"], .dropdown-toggle')) return;
    if (isSameDocumentAnchor(anchor)) return;
    showNow(false);
  }, false);

  document.addEventListener('submit', function (event) {
    if (event.defaultPrevented) return;
    var form = event.target;
    if (!form || form.tagName !== 'FORM') return;
    if (form.target && form.target !== '_self') return;
    if (form.hasAttribute('data-ajax') || form.closest('.modal')) return;
    var action = form.getAttribute('action') || '';
    if (/forcedownload=1|\/backup\/|\/export/i.test(action)) {
      lastDownloadAt = Date.now();
      return;
    }
    showNow(false);
  }, false);

  window.addEventListener('beforeunload', function () {
    if (Date.now() - lastDownloadAt > 2500) showNow(false);
  });

  window.addEventListener('pageshow', function (event) {
    if (event.persisted) { userNavStarted = false; hideNow(); }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !overlay.classList.contains('is-booting')) hideNow();
  });
})();
</script>
<!-- /yerh-iomad-nav-loader-dom -->
HTML;
set_config('additionalhtmlfooter', ltrim($existingFooter . "\n" . $loaderFooter));

// Grant school-scoped course creation & management capabilities to School Principals (companymanager)
// so Principals see "Create course" and "Manage IOMAD course settings" under their Courses tab
// without gaining any cross-school (*allcourses) capabilities.
$companyManagerRole = $DB->get_record('role', ['shortname' => 'companymanager']);
if ($companyManagerRole) {
    $sysCtx = context_system::instance();
    $principalCourseCaps = [
        'block/iomad_company_admin:createcourse',
        'block/iomad_company_admin:viewcourses',
        'block/iomad_company_admin:managecourses',
        'block/iomad_company_admin:hideshowcourses',
        'block/iomad_company_admin:deletecourses',
        'block/iomad_company_admin:company_course_unenrol',
    ];
    foreach ($principalCourseCaps as $cap) {
        if ($DB->record_exists('capabilities', ['name' => $cap])) {
            assign_capability($cap, CAP_ALLOW, (int) $companyManagerRole->id, (int) $sysCtx->id, true);
        }
    }
    if ($DB->get_manager()->table_exists('local_iomad_company_role_restrictions')) {
        list($inSql, $inParams) = $DB->get_in_or_equal($principalCourseCaps, SQL_PARAMS_NAMED);
        $inParams['roleid'] = (int) $companyManagerRole->id;
        $DB->delete_records_select(
            'local_iomad_company_role_restrictions',
            "roleid = :roleid AND capability {$inSql}",
            $inParams
        );
    }
    $sysCtx->mark_dirty();
}

// Ensure School Principals (managertype = 1) also hold Educator flag so they automatically receive
// editing rights (companycourseeditor) inside courses they create for their school.
if ($DB->get_manager()->table_exists('local_iomad_company_users')) {
    $DB->execute("UPDATE {local_iomad_company_users} SET educator = 1 WHERE managertype = 1 AND educator = 0");
}

// Optionally store shared HMAC SSO secret for Platform Administrator auto-login into IOMAD.
$ssoSecretEnv = trim((string) (getenv('YERH_IOMAD_SSO_SECRET') ?: ''));
if ($ssoSecretEnv !== '') {
    set_config('sso_secret', $ssoSecretEnv, 'local_yerhschools');
}

echo "APPLIED_YERH_IOMAD_SCHOOL_THEME\n";
