<?php
/**
 * Applies the YERH sharp-edged login theme and inter-page "Please Wait" loader
 * to a target Moodle 5 installation.
 *
 * Usage:
 *   php deploy/moodle/apply-yerh-moodle-theme.php [/var/www/moodle] [YERH hub URL]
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
$existingHead = preg_replace('/<!-- yerh-moodle-dark-mode -->.*?<!-- \/yerh-moodle-dark-mode -->/s', '', $existingHead);
$existingHead = preg_replace('/<!-- yerh-moodle-chrome -->.*?<!-- \/yerh-moodle-chrome -->/s', '', $existingHead);
$existingHead = rtrim($existingHead);

$existingTop = (string) get_config('core', 'additionalhtmltopofbody');
$existingTop = preg_replace('/<!-- yerh-moodle-nav-loader-top -->.*?<!-- \/yerh-moodle-nav-loader-top -->/s', '', $existingTop);
$existingTop = rtrim($existingTop);

$pixDir = rtrim($moodleRoot, '/\\') . '/public/local/yerhsso/pix';
$emblemWebp = $pixDir . '/yerh-logo-224.webp';
$inlineLogoSrc = is_file($emblemWebp)
    ? 'data:image/webp;base64,' . base64_encode((string) file_get_contents($emblemWebp))
    : '/local/yerhsso/pix/yerh-logo-224.webp';

$baseUrl = htmlspecialchars(rtrim((string) $CFG->wwwroot, '/'), ENT_QUOTES, 'UTF-8');
$faviconIco = $baseUrl . '/local/yerhsso/pix/favicon.ico';
$favicon32Png = $baseUrl . '/local/yerhsso/pix/favicon-32x32.png';
$appleTouchPng = $baseUrl . '/local/yerhsso/pix/apple-touch-icon.png';
$logoPng = $baseUrl . '/local/yerhsso/pix/yerh-logo.png';
$brandMetaHead = <<<HTML

<!-- yerh-moodle-brand-meta -->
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
<link rel="icon" data-yerh-icon="1" href="{$faviconIco}" sizes="any" />
<link rel="shortcut icon" data-yerh-icon="1" href="{$faviconIco}" />
<link rel="icon" data-yerh-icon="1" href="{$favicon32Png}" sizes="32x32" type="image/png" />
<link rel="apple-touch-icon" data-yerh-icon="1" href="{$appleTouchPng}" />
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
<noscript><style>#yerh-moodle-nav-loader { display: none !important; }</style></noscript>
<style>
html {
  background-color: #f6f7fb;
}
html[data-yerh-theme="dark"] {
  background-color: #111827;
}
#yerh-moodle-nav-loader.yerh-moodle-nav-loader {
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
#yerh-moodle-nav-loader.yerh-moodle-nav-loader.is-active {
  opacity: 1;
  visibility: visible;
  pointer-events: auto;
}
#yerh-moodle-nav-loader.yerh-moodle-nav-loader.is-booting {
  background: #f6f7fb;
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}
.yerh-moodle-nav-loader__slow {
  margin: 0;
  min-height: 1.2em;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 13px;
  font-weight: 500;
  color: #4c5d7a;
  opacity: 0;
  transition: opacity 240ms ease;
}
.yerh-moodle-nav-loader__slow.is-visible {
  opacity: 1;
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

$darkModeHead = <<<'HTML'

<!-- yerh-moodle-dark-mode -->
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
.yerh-moodle-theme-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 10px;
  border-radius: 0 !important;
  border: 1px solid #cbd5e6;
  background: #f4f6fb;
  color: #192c57;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 13px;
  font-weight: 600;
  line-height: 1;
  cursor: pointer;
  white-space: nowrap;
  transition: background-color 140ms ease, border-color 140ms ease, color 140ms ease;
}
.yerh-moodle-theme-btn:hover {
  background: #e8eef8;
  border-color: #192c57;
}
.yerh-moodle-theme-btn:focus-visible {
  outline: 2px solid #cbae2d;
  outline-offset: 2px;
}
.yerh-moodle-theme-btn--floating {
  position: fixed;
  top: 14px;
  right: 16px;
  z-index: 1050;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.16);
}
@media (max-width: 575.98px) {
  .yerh-moodle-theme-nav .yerh-moodle-theme-label {
    display: none;
  }
  .yerh-moodle-theme-nav .yerh-moodle-theme-btn {
    padding: 0 8px;
  }
}

/* yerh-dark-mode-v2 */
html[data-yerh-theme="dark"] {
  color-scheme: dark;
  --ydm-bg: #111827;
  --ydm-nav: #172132;
  --ydm-surface: #1a2536;
  --ydm-card: #1d293c;
  --ydm-subtle: #202d41;
  --ydm-hover: #293a54;
  --ydm-active: #2c446b;
  --ydm-border: #33435b;
  --ydm-border-strong: #496082;
  --ydm-ink: #eef3fb;
  --ydm-body: #dce5f4;
  --ydm-muted: #a6b7d0;
  --ydm-link: #8cc2ff;
  --ydm-link-hover: #c2e0ff;
  --ydm-gold: #f0d774;

  /* Bootstrap 5 & Moodle 5 Boost semantic tokens */
  --bs-body-bg: var(--ydm-bg);
  --bs-body-bg-rgb: 17, 24, 39;
  --bs-body-color: var(--ydm-body);
  --bs-body-color-rgb: 220, 229, 244;
  --bs-emphasis-color: var(--ydm-ink);
  --bs-emphasis-color-rgb: 238, 243, 251;
  --bs-secondary-color: var(--ydm-muted);
  --bs-secondary-color-rgb: 166, 183, 208;
  --bs-tertiary-color: var(--ydm-muted);
  --bs-secondary-bg: var(--ydm-subtle);
  --bs-secondary-bg-rgb: 32, 45, 65;
  --bs-tertiary-bg: var(--ydm-surface);
  --bs-tertiary-bg-rgb: 26, 37, 54;
  --bs-border-color: var(--ydm-border);
  --bs-border-color-translucent: rgba(148, 173, 209, 0.22);
  --bs-heading-color: var(--ydm-ink);
  --bs-link-color: var(--ydm-link);
  --bs-link-color-rgb: 140, 194, 255;
  --bs-link-hover-color: var(--ydm-link-hover);
  --bs-link-hover-color-rgb: 194, 224, 255;
  --bs-code-color: #93c5fd;
  --bs-highlight-bg: #362f18;
  --bs-highlight-color: #fef3c7;
  --bs-light: var(--ydm-subtle);
  --bs-light-rgb: 32, 45, 65;
  --bs-white: var(--ydm-card);
  --bs-white-rgb: 29, 41, 60;
  --bs-dark: var(--ydm-ink);
  --bs-dark-rgb: 238, 243, 251;
  --bs-card-bg: var(--ydm-card);
  --bs-card-color: var(--ydm-body);
  --bs-card-cap-bg: var(--ydm-subtle);
  --bs-card-border-color: var(--ydm-border);
  --bs-dropdown-bg: var(--ydm-card);
  --bs-dropdown-color: var(--ydm-body);
  --bs-dropdown-border-color: var(--ydm-border);
  --bs-dropdown-divider-bg: var(--ydm-border);
  --bs-dropdown-link-color: var(--ydm-body);
  --bs-dropdown-link-hover-bg: var(--ydm-hover);
  --bs-dropdown-link-hover-color: var(--ydm-ink);
  --bs-dropdown-link-active-bg: var(--ydm-active);
  --bs-dropdown-link-active-color: #ffffff;
  --bs-dropdown-header-color: var(--ydm-muted);
  --bs-nav-link-color: var(--ydm-body);
  --bs-nav-link-hover-color: var(--ydm-gold);
  --bs-nav-tabs-border-color: var(--ydm-border);
  --bs-nav-tabs-link-hover-border-color: var(--ydm-border-strong);
  --bs-nav-tabs-link-active-bg: var(--ydm-card);
  --bs-nav-tabs-link-active-color: var(--ydm-ink);
  --bs-nav-tabs-link-active-border-color: var(--ydm-border);
  --bs-list-group-bg: var(--ydm-card);
  --bs-list-group-color: var(--ydm-body);
  --bs-list-group-border-color: var(--ydm-border);
  --bs-list-group-action-color: var(--ydm-body);
  --bs-list-group-action-hover-bg: var(--ydm-hover);
  --bs-list-group-action-hover-color: var(--ydm-ink);
  --bs-list-group-action-active-bg: var(--ydm-active);
  --bs-list-group-action-active-color: #ffffff;
  --bs-list-group-active-bg: var(--ydm-active);
  --bs-list-group-active-color: #ffffff;
  --bs-list-group-active-border-color: var(--ydm-border-strong);
  --bs-table-bg: var(--ydm-card);
  --bs-table-color: var(--ydm-body);
  --bs-table-border-color: var(--ydm-border);
  --bs-table-striped-bg: var(--ydm-subtle);
  --bs-table-striped-color: var(--ydm-body);
  --bs-table-hover-bg: var(--ydm-hover);
  --bs-table-hover-color: var(--ydm-ink);
  --bs-table-active-bg: var(--ydm-active);
  --bs-table-active-color: #ffffff;
  --bs-modal-bg: var(--ydm-card);
  --bs-modal-color: var(--ydm-body);
  --bs-modal-border-color: var(--ydm-border);
  --bs-modal-header-border-color: var(--ydm-border);
  --bs-modal-footer-border-color: var(--ydm-border);
  --bs-popover-bg: var(--ydm-card);
  --bs-popover-body-color: var(--ydm-body);
  --bs-popover-header-bg: var(--ydm-subtle);
  --bs-popover-header-color: var(--ydm-ink);
  --bs-popover-border-color: var(--ydm-border);
  --bs-accordion-bg: var(--ydm-card);
  --bs-accordion-color: var(--ydm-body);
  --bs-accordion-border-color: var(--ydm-border);
  --bs-accordion-btn-bg: var(--ydm-subtle);
  --bs-accordion-btn-color: var(--ydm-ink);
  --bs-accordion-active-bg: var(--ydm-active);
  --bs-accordion-active-color: #ffffff;
  --bs-pagination-bg: var(--ydm-card);
  --bs-pagination-color: var(--ydm-link);
  --bs-pagination-border-color: var(--ydm-border);
  --bs-pagination-hover-bg: var(--ydm-hover);
  --bs-pagination-hover-color: var(--ydm-ink);
  --bs-pagination-hover-border-color: var(--ydm-border-strong);
  --bs-pagination-focus-bg: var(--ydm-hover);
  --bs-pagination-focus-color: var(--ydm-ink);
  --bs-pagination-active-bg: var(--ydm-active);
  --bs-pagination-active-color: #ffffff;
  --bs-pagination-active-border-color: var(--ydm-link);
  --bs-pagination-disabled-bg: var(--ydm-subtle);
  --bs-pagination-disabled-color: var(--ydm-muted);
  --bs-form-control-bg: var(--ydm-subtle);
  --bs-breadcrumb-divider-color: var(--ydm-muted);
  --bs-breadcrumb-item-active-color: var(--ydm-ink);
}
html[data-yerh-theme="dark"] .yerh-moodle-theme-btn {
  background: #24334b;
  border-color: #475a78;
  color: var(--ydm-ink);
}
html[data-yerh-theme="dark"] .yerh-moodle-theme-btn:hover,
html[data-yerh-theme="dark"] .yerh-moodle-theme-btn:focus-visible {
  background: #2e415e;
  border-color: var(--ydm-gold);
  color: #ffffff;
}
html[data-yerh-theme="dark"] .yerh-moodle-theme-btn svg {
  color: var(--ydm-gold);
}
html[data-yerh-theme="dark"] body,
html[data-yerh-theme="dark"] #page-wrapper,
html[data-yerh-theme="dark"] #page,
html[data-yerh-theme="dark"] #region-main-box {
  background-color: var(--ydm-bg) !important;
  color: var(--ydm-body) !important;
}
html[data-yerh-theme="dark"] #topofscroll,
html[data-yerh-theme="dark"] #topofscroll.main-inner,
html[data-yerh-theme="dark"] #region-main {
  background-color: var(--ydm-surface) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .navbar.fixed-top,
html[data-yerh-theme="dark"] .navbar.bg-white,
html[data-yerh-theme="dark"] .navbar,
html[data-yerh-theme="dark"] .bg-white,
html[data-yerh-theme="dark"] .bg-light,
html[data-yerh-theme="dark"] .bg-body,
html[data-yerh-theme="dark"] .bg-body-secondary,
html[data-yerh-theme="dark"] .bg-body-tertiary,
html[data-yerh-theme="dark"] .text-bg-light {
  background-color: var(--ydm-nav) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .navbar .navbar-brand,
html[data-yerh-theme="dark"] .navbar .nav-link,
html[data-yerh-theme="dark"] .navbar .btn,
html[data-yerh-theme="dark"] .navbar .dropdown-toggle,
html[data-yerh-theme="dark"] .navbar .usermenu .usertext,
html[data-yerh-theme="dark"] .navbar .usermenu a,
html[data-yerh-theme="dark"] .navbar .login,
html[data-yerh-theme="dark"] .navbar .login a,
html[data-yerh-theme="dark"] .navbar .popover-region-toggle,
html[data-yerh-theme="dark"] .navbar .editmode-switch-form,
html[data-yerh-theme="dark"] .navbar .editmode-switch-form label,
html[data-yerh-theme="dark"] .navbar .form-check-label,
html[data-yerh-theme="dark"] .navbar .icon,
html[data-yerh-theme="dark"] .navbar i.fa {
  color: var(--ydm-ink) !important;
}
/* Navbar & primary/secondary navigation hover/focus/active — never paint white behind light text */
html[data-yerh-theme="dark"] .navbar .nav-link:hover,
html[data-yerh-theme="dark"] .navbar .nav-link:focus,
html[data-yerh-theme="dark"] .navbar .nav-link:focus-visible,
html[data-yerh-theme="dark"] .navbar .dropdown-toggle:hover,
html[data-yerh-theme="dark"] .navbar .dropdown-toggle:focus,
html[data-yerh-theme="dark"] .navbar .popover-region-toggle:hover,
html[data-yerh-theme="dark"] .navbar .popover-region-toggle:focus,
html[data-yerh-theme="dark"] .navbar .btn:hover,
html[data-yerh-theme="dark"] .navbar .btn:focus,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .nav-link:hover,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .nav-link:focus,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .dropdown-toggle:hover,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .dropdown-toggle:focus {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .navbar .nav-link.active,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .nav-link.active {
  background-color: transparent !important;
  color: var(--ydm-gold) !important;
  border-bottom-color: var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .navbar .nav-link.active:hover,
html[data-yerh-theme="dark"] .primary-navigation .moremenu .nav-link.active:hover {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .secondary-navigation,
html[data-yerh-theme="dark"] .secondary-navigation .moremenu,
html[data-yerh-theme="dark"] .moremenu,
html[data-yerh-theme="dark"] .nav-tabs {
  background-color: var(--ydm-surface) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .secondary-navigation .nav-link,
html[data-yerh-theme="dark"] .moremenu .nav-link,
html[data-yerh-theme="dark"] .nav-tabs .nav-link,
html[data-yerh-theme="dark"] .nav-pills .nav-link {
  background-color: transparent !important;
  color: var(--ydm-muted) !important;
}
html[data-yerh-theme="dark"] .secondary-navigation .nav-link:hover,
html[data-yerh-theme="dark"] .secondary-navigation .nav-link:focus,
html[data-yerh-theme="dark"] .secondary-navigation .moremenu .nav-link:hover,
html[data-yerh-theme="dark"] .secondary-navigation .moremenu .nav-link:focus,
html[data-yerh-theme="dark"] .moremenu .nav-link:hover,
html[data-yerh-theme="dark"] .moremenu .nav-link:focus,
html[data-yerh-theme="dark"] .moremenu .dropdown-toggle:hover,
html[data-yerh-theme="dark"] .moremenu .dropdown-toggle:focus,
html[data-yerh-theme="dark"] .nav-tabs .nav-link:hover,
html[data-yerh-theme="dark"] .nav-tabs .nav-link:focus,
html[data-yerh-theme="dark"] .nav-pills .nav-link:hover,
html[data-yerh-theme="dark"] .nav-pills .nav-link:focus {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .secondary-navigation .nav-link.active,
html[data-yerh-theme="dark"] .moremenu .nav-link.active,
html[data-yerh-theme="dark"] .nav-tabs .nav-link.active {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-gold) !important;
  border-color: var(--ydm-border) var(--ydm-border) var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .nav-pills .nav-link.active,
html[data-yerh-theme="dark"] .nav-pills .show > .nav-link {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
}
/* Drawers & course index */
html[data-yerh-theme="dark"] .drawer,
html[data-yerh-theme="dark"] .drawerheader,
html[data-yerh-theme="dark"] .drawercontent,
html[data-yerh-theme="dark"] #theme_boost-drawers-courseindex,
html[data-yerh-theme="dark"] #theme_boost-drawers-blocks {
  background-color: var(--ydm-nav) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .drawer-toggles .drawer-toggler .btn,
html[data-yerh-theme="dark"] .drawer .drawerheader .btn.drawertoggle {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .drawer-toggles .drawer-toggler .btn:hover,
html[data-yerh-theme="dark"] .drawer-toggles .drawer-toggler .btn:focus,
html[data-yerh-theme="dark"] .drawer .drawerheader .btn.drawertoggle:hover,
html[data-yerh-theme="dark"] .drawer .drawerheader .btn.drawertoggle:focus {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-gold) !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .courseindex .courseindex-item,
html[data-yerh-theme="dark"] .courseindex .courseindex-item a,
html[data-yerh-theme="dark"] .courseindex .courseindex-link,
html[data-yerh-theme="dark"] .courseindex .courseindex-chevron,
html[data-yerh-theme="dark"] .courseindex .courseindex-section-title {
  color: var(--ydm-body) !important;
}
html[data-yerh-theme="dark"] .courseindex .courseindex-item:hover,
html[data-yerh-theme="dark"] .courseindex .courseindex-item:focus-within,
html[data-yerh-theme="dark"] .courseindex .courseindex-item .courseindex-link:hover,
html[data-yerh-theme="dark"] .courseindex .courseindex-item .courseindex-chevron:hover {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .courseindex .courseindex-item:hover a,
html[data-yerh-theme="dark"] .courseindex .courseindex-item:hover .courseindex-link,
html[data-yerh-theme="dark"] .courseindex .courseindex-item:hover .courseindex-chevron {
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .courseindex .courseindex-item.pageitem,
html[data-yerh-theme="dark"] .courseindex .courseindex-item.pageitem:hover {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] .courseindex .courseindex-item.pageitem a,
html[data-yerh-theme="dark"] .courseindex .courseindex-item.pageitem .courseindex-link,
html[data-yerh-theme="dark"] .courseindex .courseindex-item.pageitem .courseindex-chevron {
  color: #ffffff !important;
}
/* Cards, course sections, activities, accordions, blocks, containers */
html[data-yerh-theme="dark"] .card,
html[data-yerh-theme="dark"] .card-header,
html[data-yerh-theme="dark"] .card-body,
html[data-yerh-theme="dark"] .card-footer,
html[data-yerh-theme="dark"] .block,
html[data-yerh-theme="dark"] .block .card-body,
html[data-yerh-theme="dark"] .course-section,
html[data-yerh-theme="dark"] .course-section-header,
html[data-yerh-theme="dark"] .course-content ul.topics li.section,
html[data-yerh-theme="dark"] .course-content ul.weeks li.section,
html[data-yerh-theme="dark"] .activity-item,
html[data-yerh-theme="dark"] .activity-altcontent,
html[data-yerh-theme="dark"] .activity-information,
html[data-yerh-theme="dark"] .dashboard-card,
html[data-yerh-theme="dark"] .dashboard-card-footer,
html[data-yerh-theme="dark"] .block_myoverview .course-info-container,
html[data-yerh-theme="dark"] .list-group-item,
html[data-yerh-theme="dark"] .accordion-item,
html[data-yerh-theme="dark"] .accordion-body,
html[data-yerh-theme="dark"] .well,
html[data-yerh-theme="dark"] .box,
html[data-yerh-theme="dark"] .generalbox,
html[data-yerh-theme="dark"] .section-summary,
html[data-yerh-theme="dark"] .coursebox,
html[data-yerh-theme="dark"] .mform fieldset.collapsible,
html[data-yerh-theme="dark"] .fp-content,
html[data-yerh-theme="dark"] .fp-navbar,
html[data-yerh-theme="dark"] .fp-pathbar,
html[data-yerh-theme="dark"] .filemanager-container,
html[data-yerh-theme="dark"] .filepicker,
html[data-yerh-theme="dark"] .file-picker,
html[data-yerh-theme="dark"] .calendarwrapper,
html[data-yerh-theme="dark"] .message-app,
html[data-yerh-theme="dark"] .message-app .header-container,
html[data-yerh-theme="dark"] .message-app .body-container,
html[data-yerh-theme="dark"] .message-app .footer-container {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .accordion-button,
html[data-yerh-theme="dark"] .activity-add,
html[data-yerh-theme="dark"] .add-sections,
html[data-yerh-theme="dark"] .section-modchooser-link {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .accordion-button:not(.collapsed) {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] .accordion-button::after {
  filter: invert(1) grayscale(100%) brightness(180%);
}
html[data-yerh-theme="dark"] .activity-item:hover,
html[data-yerh-theme="dark"] .accordion-button:hover,
html[data-yerh-theme="dark"] .activity-add:hover,
html[data-yerh-theme="dark"] .add-sections:hover,
html[data-yerh-theme="dark"] .section-modchooser-link:hover,
html[data-yerh-theme="dark"] .coursebox:hover {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .border,
html[data-yerh-theme="dark"] .border-top,
html[data-yerh-theme="dark"] .border-bottom,
html[data-yerh-theme="dark"] .border-start,
html[data-yerh-theme="dark"] .border-end {
  border-color: var(--ydm-border) !important;
}
/* Typography — prevent dark text on dark surfaces */
html[data-yerh-theme="dark"] h1,
html[data-yerh-theme="dark"] h2,
html[data-yerh-theme="dark"] h3,
html[data-yerh-theme="dark"] h4,
html[data-yerh-theme="dark"] h5,
html[data-yerh-theme="dark"] h6,
html[data-yerh-theme="dark"] .text-dark,
html[data-yerh-theme="dark"] .text-black,
html[data-yerh-theme="dark"] .text-body,
html[data-yerh-theme="dark"] .text-body-emphasis,
html[data-yerh-theme="dark"] .text-emphasis,
html[data-yerh-theme="dark"] .text-reset,
html[data-yerh-theme="dark"] .link-dark,
html[data-yerh-theme="dark"] .link-body-emphasis,
html[data-yerh-theme="dark"] .sectionname,
html[data-yerh-theme="dark"] .sectionname a,
html[data-yerh-theme="dark"] .coursename,
html[data-yerh-theme="dark"] .block .header .title h2,
html[data-yerh-theme="dark"] label,
html[data-yerh-theme="dark"] legend,
html[data-yerh-theme="dark"] .col-form-label,
html[data-yerh-theme="dark"] .form-label,
html[data-yerh-theme="dark"] .form-check-label,
html[data-yerh-theme="dark"] dt,
html[data-yerh-theme="dark"] dd,
html[data-yerh-theme="dark"] caption {
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .text-muted,
html[data-yerh-theme="dark"] .text-secondary,
html[data-yerh-theme="dark"] .text-black-50,
html[data-yerh-theme="dark"] .text-body-secondary,
html[data-yerh-theme="dark"] .small.text-muted,
html[data-yerh-theme="dark"] .form-text,
html[data-yerh-theme="dark"] .dimmed_text,
html[data-yerh-theme="dark"] .dimmed,
html[data-yerh-theme="dark"] .breadcrumb-item,
html[data-yerh-theme="dark"] .breadcrumb-item + .breadcrumb-item::before {
  color: var(--ydm-muted) !important;
}
/* Links & Boost .aalink focus/hover — NEVER show white background with white text */
html[data-yerh-theme="dark"] a:not(.btn):not(.nav-link):not(.dropdown-item):not(.page-link):not(.list-group-item):not(.yerh-moodle-app-banner__btn):not(.yerh-moodle-web-footer__logo-row),
html[data-yerh-theme="dark"] .aalink,
html[data-yerh-theme="dark"] .btn-link,
html[data-yerh-theme="dark"] .activityname a,
html[data-yerh-theme="dark"] .breadcrumb a,
html[data-yerh-theme="dark"] .collapsible-actions a,
html[data-yerh-theme="dark"] .mform fieldset.collapsible legend a.fheader {
  color: var(--ydm-link) !important;
}
html[data-yerh-theme="dark"] a:not(.btn):not(.nav-link):not(.dropdown-item):not(.page-link):not(.list-group-item):not(.courseindex-link):not(.yerh-moodle-app-banner__btn):not(.yerh-moodle-web-footer__logo-row):hover,
html[data-yerh-theme="dark"] .aalink:hover,
html[data-yerh-theme="dark"] .btn-link:hover,
html[data-yerh-theme="dark"] .activityname a:hover,
html[data-yerh-theme="dark"] .breadcrumb a:hover,
html[data-yerh-theme="dark"] .collapsible-actions a:hover,
html[data-yerh-theme="dark"] .mform fieldset.collapsible legend a.fheader:hover {
  color: var(--ydm-link-hover) !important;
  background-color: transparent !important;
}
html[data-yerh-theme="dark"] a:not(.btn):not(.nav-link):not(.dropdown-item):not(.page-link):not(.list-group-item):not(.yerh-moodle-app-banner__btn):focus,
html[data-yerh-theme="dark"] a:not(.btn):not(.nav-link):not(.dropdown-item):not(.page-link):not(.list-group-item).focus,
html[data-yerh-theme="dark"] .aalink:focus,
html[data-yerh-theme="dark"] .aalink.focus,
html[data-yerh-theme="dark"] .aabtn:focus,
html[data-yerh-theme="dark"] .aabtn.focus,
html[data-yerh-theme="dark"] .arrow_link:focus,
html[data-yerh-theme="dark"] .arrow_link.focus,
html[data-yerh-theme="dark"] .btn-link:focus,
html[data-yerh-theme="dark"] #page-footer a:focus {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-gold) !important;
  box-shadow: 0 0 0 2px rgba(140, 194, 255, 0.55) !important;
  outline: none !important;
}
html[data-yerh-theme="dark"] .yerh-moodle-web-footer__logo-row,
html[data-yerh-theme="dark"] .yerh-moodle-web-footer__list a {
  color: rgba(255, 255, 255, 0.9) !important;
}
html[data-yerh-theme="dark"] .yerh-moodle-web-footer__logo-row:hover,
html[data-yerh-theme="dark"] .yerh-moodle-web-footer__list a:hover {
  color: #cbae2d !important;
  background-color: transparent !important;
}
/* Preserve bright text inside explicitly dark-filled primary/success/danger/info buttons */
html[data-yerh-theme="dark"] a.btn-primary,
html[data-yerh-theme="dark"] a.btn-success,
html[data-yerh-theme="dark"] a.btn-danger,
html[data-yerh-theme="dark"] a.btn-info,
html[data-yerh-theme="dark"] .btn-primary,
html[data-yerh-theme="dark"] .btn-success,
html[data-yerh-theme="dark"] .btn-danger {
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] a.btn-primary:hover,
html[data-yerh-theme="dark"] .btn-primary:hover,
html[data-yerh-theme="dark"] a.btn-primary:focus,
html[data-yerh-theme="dark"] .btn-primary:focus {
  background-color: #2f66cc !important;
  border-color: #4f84e6 !important;
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] a.btn-warning,
html[data-yerh-theme="dark"] .btn-warning {
  color: #111827 !important;
}
html[data-yerh-theme="dark"] hr {
  border-color: var(--ydm-border);
  opacity: 0.85;
}
html[data-yerh-theme="dark"] pre,
html[data-yerh-theme="dark"] code {
  background-color: #0e1624;
  color: #dbeafe;
  border-color: var(--ydm-border);
}
/* Tables & Gradebook */
html[data-yerh-theme="dark"] .table,
html[data-yerh-theme="dark"] .generaltable,
html[data-yerh-theme="dark"] table.flexible,
html[data-yerh-theme="dark"] .path-grade-report-grader .gradeparent table,
html[data-yerh-theme="dark"] .path-mod-assign .submissionstatustable table {
  color: var(--ydm-body) !important;
  background-color: var(--ydm-card) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .table th,
html[data-yerh-theme="dark"] .table td,
html[data-yerh-theme="dark"] .generaltable th,
html[data-yerh-theme="dark"] .generaltable td,
html[data-yerh-theme="dark"] table.flexible th,
html[data-yerh-theme="dark"] table.flexible td,
html[data-yerh-theme="dark"] .path-grade-report-grader .gradeparent th,
html[data-yerh-theme="dark"] .path-grade-report-grader .gradeparent td {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .table thead th,
html[data-yerh-theme="dark"] .generaltable thead th,
html[data-yerh-theme="dark"] table.flexible thead th,
html[data-yerh-theme="dark"] .path-grade-report-grader .gradeparent tr.heading th,
html[data-yerh-theme="dark"] .path-grade-report-grader .gradeparent th.header {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .table-striped > tbody > tr:nth-of-type(odd) > *,
html[data-yerh-theme="dark"] .generaltable tbody tr:nth-of-type(odd) > * {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-body) !important;
}
html[data-yerh-theme="dark"] .table-hover > tbody > tr:hover > *,
html[data-yerh-theme="dark"] .generaltable tbody tr:hover > * {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
/* Forms, selects, autocomplete, search */
html[data-yerh-theme="dark"] .form-control,
html[data-yerh-theme="dark"] .form-select,
html[data-yerh-theme="dark"] .custom-select,
html[data-yerh-theme="dark"] input[type="text"],
html[data-yerh-theme="dark"] input[type="email"],
html[data-yerh-theme="dark"] input[type="password"],
html[data-yerh-theme="dark"] input[type="search"],
html[data-yerh-theme="dark"] input[type="number"],
html[data-yerh-theme="dark"] input[type="url"],
html[data-yerh-theme="dark"] input[type="date"],
html[data-yerh-theme="dark"] input[type="time"],
html[data-yerh-theme="dark"] input[type="file"],
html[data-yerh-theme="dark"] textarea,
html[data-yerh-theme="dark"] select,
html[data-yerh-theme="dark"] .input-group-text,
html[data-yerh-theme="dark"] .form-autocomplete-suggestions {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .form-control:focus,
html[data-yerh-theme="dark"] .form-select:focus,
html[data-yerh-theme="dark"] input:focus,
html[data-yerh-theme="dark"] textarea:focus,
html[data-yerh-theme="dark"] select:focus {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-link) !important;
  box-shadow: 0 0 0 0.2rem rgba(140, 194, 255, 0.22) !important;
}
html[data-yerh-theme="dark"] .form-control::placeholder,
html[data-yerh-theme="dark"] input::placeholder,
html[data-yerh-theme="dark"] textarea::placeholder {
  color: var(--ydm-muted) !important;
}
html[data-yerh-theme="dark"] .form-check-input {
  background-color: var(--ydm-subtle);
  border-color: var(--ydm-border-strong);
}
html[data-yerh-theme="dark"] .form-check-input:checked {
  background-color: #2f66cc;
  border-color: #5b93f5;
}
html[data-yerh-theme="dark"] .form-autocomplete-suggestions li {
  color: var(--ydm-body) !important;
}
html[data-yerh-theme="dark"] .form-autocomplete-suggestions li:hover,
html[data-yerh-theme="dark"] .form-autocomplete-suggestions li[aria-selected="true"] {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
/* Buttons (secondary, outline, icon, close) */
html[data-yerh-theme="dark"] .btn-secondary,
html[data-yerh-theme="dark"] .btn-light,
html[data-yerh-theme="dark"] .btn-outline-light,
html[data-yerh-theme="dark"] .btn-outline-secondary,
html[data-yerh-theme="dark"] .btn-outline-dark,
html[data-yerh-theme="dark"] .btn-icon,
html[data-yerh-theme="dark"] .simplesearchform .btn-submit,
html[data-yerh-theme="dark"] .search-input-wrapper .btn {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .btn-outline-primary {
  background-color: transparent !important;
  color: var(--ydm-link) !important;
  border-color: var(--ydm-link) !important;
}
html[data-yerh-theme="dark"] .btn-outline-primary:hover,
html[data-yerh-theme="dark"] .btn-outline-primary:focus {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
  border-color: var(--ydm-link) !important;
}
html[data-yerh-theme="dark"] .btn-secondary:hover,
html[data-yerh-theme="dark"] .btn-light:hover,
html[data-yerh-theme="dark"] .btn-outline-light:hover,
html[data-yerh-theme="dark"] .btn-outline-secondary:hover,
html[data-yerh-theme="dark"] .btn-outline-dark:hover,
html[data-yerh-theme="dark"] .btn-icon:hover,
html[data-yerh-theme="dark"] .simplesearchform .btn-submit:hover,
html[data-yerh-theme="dark"] .search-input-wrapper .btn:hover,
html[data-yerh-theme="dark"] :is(.btn-secondary, .btn-light, .btn-outline-light, .btn-outline-secondary, .btn-outline-dark, .btn-icon):is(:focus, :focus-visible, :active, .active, .show) {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .btn-close,
html[data-yerh-theme="dark"] .navbar-toggler-icon {
  filter: invert(1) grayscale(100%) brightness(200%) !important;
}
html[data-yerh-theme="dark"] :is(.btn, .dropdown-item, .form-control, .form-select, .nav-link):focus-visible {
  outline: 2px solid var(--ydm-link);
  outline-offset: 2px;
}
html[data-yerh-theme="dark"] :is(.btn-secondary, .btn-light, .btn-outline-light, .btn-outline-secondary, .btn-outline-dark, .btn-icon):is(:disabled, .disabled, [aria-disabled="true"]) {
  background-color: var(--ydm-surface) !important;
  color: var(--ydm-muted) !important;
  border-color: var(--ydm-border) !important;
  opacity: 1;
}
/* List groups & rich-text editors (Atto / TinyMCE) */
html[data-yerh-theme="dark"] :is(.list-group-item, .input-group-addon, .editor_atto_toolbar, .editor_atto_content, .tox-tinymce, .tox .tox-menubar, .tox .tox-toolbar, .tox .tox-toolbar__primary, .tox .tox-toolbar-overlord, .tox .tox-statusbar, .tox .tox-menu) {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .tox .tox-mbtn,
html[data-yerh-theme="dark"] .tox .tox-tbtn,
html[data-yerh-theme="dark"] .tox .tox-collection__item {
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] :is(.list-group-item-action, .editor_atto_toolbar button, .tox .tox-tbtn, .tox .tox-mbtn, .tox .tox-collection__item):is(:hover, :focus, :focus-visible, :active, .active, .tox-collection__item--active) {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .list-group-item.active,
html[data-yerh-theme="dark"] .list-group-item.active:hover {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .tox .tox-tbtn svg,
html[data-yerh-theme="dark"] .tox .tox-mbtn svg {
  fill: var(--ydm-ink) !important;
}
/* Pagination — resting, hover, focus, active, disabled */
html[data-yerh-theme="dark"] .page-link {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-link) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .page-link:hover,
html[data-yerh-theme="dark"] .page-link:focus {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .page-item.active .page-link,
html[data-yerh-theme="dark"] .page-item.active .page-link:hover {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
  border-color: var(--ydm-link) !important;
}
html[data-yerh-theme="dark"] .page-item.disabled .page-link {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-muted) !important;
  border-color: var(--ydm-border) !important;
}
/* Dropdowns, popovers, notifications, modals, Moodle YUI dialogues */
html[data-yerh-theme="dark"] .dropdown-menu,
html[data-yerh-theme="dark"] .popover,
html[data-yerh-theme="dark"] .popover-header,
html[data-yerh-theme="dark"] .popover-body,
html[data-yerh-theme="dark"] .popover-region-container,
html[data-yerh-theme="dark"] .popover-region-header-container,
html[data-yerh-theme="dark"] .popover-region-footer-container,
html[data-yerh-theme="dark"] .content-item-container,
html[data-yerh-theme="dark"] .modal-content,
html[data-yerh-theme="dark"] .modal-header,
html[data-yerh-theme="dark"] .modal-body,
html[data-yerh-theme="dark"] .modal-footer,
html[data-yerh-theme="dark"] .moodle-dialogue-base .moodle-dialogue-wrap,
html[data-yerh-theme="dark"] .moodle-dialogue-base .moodle-dialogue-hd,
html[data-yerh-theme="dark"] .moodle-dialogue-base .moodle-dialogue-bd,
html[data-yerh-theme="dark"] .yui3-panel-content {
  background-color: var(--ydm-card) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .dropdown-item,
html[data-yerh-theme="dark"] .usermenu .dropdown-item,
html[data-yerh-theme="dark"] .action-menu .dropdown-item {
  color: var(--ydm-body) !important;
  background-color: transparent !important;
}
html[data-yerh-theme="dark"] .dropdown-item:hover,
html[data-yerh-theme="dark"] .dropdown-item:focus,
html[data-yerh-theme="dark"] .usermenu .dropdown-item:hover,
html[data-yerh-theme="dark"] .usermenu .dropdown-item:focus,
html[data-yerh-theme="dark"] .action-menu .dropdown-item:hover,
html[data-yerh-theme="dark"] .action-menu .dropdown-item:focus,
html[data-yerh-theme="dark"] .content-item-container:hover {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] .dropdown-item.active,
html[data-yerh-theme="dark"] .dropdown-item:active {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] .dropdown-header {
  color: var(--ydm-muted) !important;
}
html[data-yerh-theme="dark"] .dropdown-divider {
  border-color: var(--ydm-border) !important;
}
/* Quizzes, forums, calendar, messages, user avatars */
html[data-yerh-theme="dark"] .que .formulation,
html[data-yerh-theme="dark"] .que .info,
html[data-yerh-theme="dark"] .que .outcome,
html[data-yerh-theme="dark"] .forumpost,
html[data-yerh-theme="dark"] .maincalendar .calendarmonth td,
html[data-yerh-theme="dark"] .message-app .message.received {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-body) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .message-app .message.send {
  background-color: var(--ydm-active) !important;
  color: #ffffff !important;
  border-color: var(--ydm-border-strong) !important;
}
html[data-yerh-theme="dark"] .maincalendar .calendarmonth td.today {
  background-color: #24395c !important;
  border-color: var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .path-mod-quiz .qnbutton {
  background-color: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .path-mod-quiz .qnbutton:hover {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-gold) !important;
}
html[data-yerh-theme="dark"] .userinitials {
  background-color: #243a5e !important;
  color: #f4f7fd !important;
  border: 1px solid var(--ydm-border-strong);
}
/* Alerts & badges */
html[data-yerh-theme="dark"] .alert-info,
html[data-yerh-theme="dark"] .alert-secondary {
  background-color: #1f2e46 !important;
  color: var(--ydm-ink) !important;
  border-color: #365078 !important;
}
html[data-yerh-theme="dark"] .alert-warning {
  background-color: #3a3019 !important;
  color: #fde68a !important;
  border-color: #705b28 !important;
}
html[data-yerh-theme="dark"] .alert-success,
html[data-yerh-theme="dark"] .path-mod-assign .submissionstatussubmitted,
html[data-yerh-theme="dark"] .path-mod-assign .submissiongraded {
  background-color: #163628 !important;
  color: #a7f3d0 !important;
  border-color: #276348 !important;
}
html[data-yerh-theme="dark"] .alert-danger {
  background-color: #3b1c24 !important;
  color: #fecaca !important;
  border-color: #783444 !important;
}
html[data-yerh-theme="dark"] .badge.bg-light,
html[data-yerh-theme="dark"] .badge.bg-secondary,
html[data-yerh-theme="dark"] .badge-light,
html[data-yerh-theme="dark"] .badge-secondary,
html[data-yerh-theme="dark"] .automatic-completion-conditions .badge,
html[data-yerh-theme="dark"] .pill {
  background-color: var(--ydm-hover) !important;
  color: var(--ydm-ink) !important;
  border: 1px solid var(--ydm-border);
}
html[data-yerh-theme="dark"] #page-footer,
html[data-yerh-theme="dark"] .footer-popover {
  background-color: var(--ydm-nav) !important;
  color: var(--ydm-muted) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] .icon,
html[data-yerh-theme="dark"] .icon.fa,
html[data-yerh-theme="dark"] i.fa,
html[data-yerh-theme="dark"] i.icon {
  color: inherit;
}
html[data-yerh-theme="dark"] body.pagelayout-login,
html[data-yerh-theme="dark"] body.pagelayout-login #page-wrapper,
html[data-yerh-theme="dark"] body.pagelayout-login #page {
  background: #111827 !important;
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-login-card,
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-login-form-col {
  background: var(--ydm-surface) !important;
  border-color: var(--ydm-border) !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-title {
  color: var(--ydm-ink) !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-subtitle {
  color: var(--ydm-muted) !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-google-btn {
  background: #24334b !important;
  border-color: #4a6289 !important;
  color: #f4f7fd !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-google-btn:hover {
  background: #304566 !important;
  border-color: #cbae2d !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .form-label {
  color: var(--ydm-body) !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .form-control {
  background: var(--ydm-subtle) !important;
  color: var(--ydm-ink) !important;
  border-color: #3a4c68 !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login #loginbtn {
  background: #2b5bb8 !important;
  border-color: #2b5bb8 !important;
  color: #ffffff !important;
}
html[data-yerh-theme="dark"] body.pagelayout-login .yerh-moodle-circular-logo {
  border-color: #3a4c68 !important;
}
html[data-yerh-theme="dark"] #yerh-moodle-nav-loader.yerh-moodle-nav-loader {
  background: rgba(17, 24, 39, 0.94);
  color: var(--ydm-ink);
}
html[data-yerh-theme="dark"] #yerh-moodle-nav-loader.yerh-moodle-nav-loader.is-booting {
  background: #111827;
}
html[data-yerh-theme="dark"] .yerh-moodle-nav-loader__wait {
  color: var(--ydm-ink);
}
html[data-yerh-theme="dark"] .yerh-moodle-nav-loader__slow {
  color: var(--ydm-muted);
}
</style>
<!-- /yerh-moodle-dark-mode -->
HTML;

$yerhHubUrl = json_encode(rtrim($argv[2] ?? 'https://feiso.me', '/'), JSON_HEX_TAG | JSON_THROW_ON_ERROR);
$currentYear = date('Y');
$yerhChromeHead = <<<HTML

<!-- yerh-moodle-chrome -->
<style id="yerh-moodle-chrome-styles">
/* Slate Moodle top navbar in light mode, with dark text retained for contrast. */
html:not([data-yerh-theme="dark"]) nav.navbar.fixed-top,
html:not([data-yerh-theme="dark"]) .navbar.fixed-top.bg-white {
  background-color: #d5deeb !important;
  border-bottom: 1px solid #b7c5d9 !important;
  box-shadow: 0 1px 0 rgba(25, 44, 87, 0.05) !important;
}
nav.navbar a.navbar-brand img.logo,
header.navbar a.navbar-brand img.logo {
  border-radius: 50%;
}

/* Mobile-only Moodle App onboarding prompt banner */
.yerh-moodle-app-banner {
  display: none;
}
body.pagelayout-embedded .yerh-moodle-app-banner,
body.pagelayout-popup .yerh-moodle-app-banner,
body.pagelayout-print .yerh-moodle-app-banner {
  display: none !important;
}
@media (max-width: 768px) {
  .yerh-moodle-app-banner {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: 12px 12px 4px;
    padding: 12px 14px;
    background: #eef3fb;
    border: 1px solid #c9d6eb;
    border-left: 4px solid #192c57;
    color: #192c57;
    font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    position: relative;
    z-index: 20;
  }
  body:not(.pagelayout-login) .yerh-moodle-app-banner {
    margin-top: calc(var(--navbar-height, 60px) + 10px);
  }
  html[data-yerh-theme="dark"] .yerh-moodle-app-banner {
    background: #1a2438;
    border-color: #31415f;
    border-left-color: #cbae2d;
    color: #f3f6fc;
  }
  .yerh-moodle-app-banner__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
  }
  .yerh-moodle-app-banner__title {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    line-height: 1.3;
  }
  .yerh-moodle-app-banner__copy {
    margin: 2px 0 0;
    font-size: 12.5px;
    line-height: 1.45;
    opacity: 0.9;
  }
  .yerh-moodle-app-banner__copy code {
    font-weight: 700;
    color: inherit;
    word-break: break-all;
  }
  .yerh-moodle-app-banner__close {
    flex: 0 0 auto;
    border: 0;
    background: transparent;
    color: inherit;
    font-size: 18px;
    line-height: 1;
    padding: 2px 6px;
    cursor: pointer;
    opacity: 0.75;
  }
  .yerh-moodle-app-banner__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
  }
  .yerh-moodle-app-banner__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 12px;
    font-size: 12.5px;
    font-weight: 700;
    text-decoration: none !important;
    border: 1px solid #cbae2d;
    background: #cbae2d;
    color: #192c57 !important;
    cursor: pointer;
    border-radius: 0;
  }
  .yerh-moodle-app-banner__btn--outline {
    background: #ffffff;
    border-color: #192c57;
    color: #192c57 !important;
  }
  html[data-yerh-theme="dark"] .yerh-moodle-app-banner__btn--outline {
    background: #24334b;
    border-color: #4a6289;
    color: #f4f7fd !important;
  }
}

/* YERH web footer on Moodle web pages (no upper CTA banner) */
/* Boost fixes its wrapper to the viewport height. Let long pages grow before
   placing our full-width footer after it, so blocks cannot overflow the footer. */
body.yerh-has-web-footer #page-wrapper {
  height: auto;
  min-height: 100vh;
}
@media (min-width: 992px) {
  body.yerh-has-web-footer .drawer.drawer-left,
  body.yerh-has-web-footer .drawer.drawer-right,
  body.yerh-has-web-footer .drawer-toggles .drawer-toggler {
    translate: 0 calc(-1 * var(--yerh-footer-lift, 0px));
  }
}
.yerh-moodle-web-footer {
  box-sizing: border-box;
  width: 100%;
  max-width: none;
  min-width: 0;
  flex: 0 0 auto;
  background: #192c57;
  color: rgba(255, 255, 255, 0.88);
  padding: 36px 0 22px;
  margin: 32px 0 0;
  border-top: 3px solid #cbae2d;
  font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}
body.pagelayout-login .yerh-moodle-web-footer,
body.pagelayout-embedded .yerh-moodle-web-footer,
body.pagelayout-popup .yerh-moodle-web-footer,
body.pagelayout-print .yerh-moodle-web-footer {
  display: none !important;
}
.yerh-moodle-web-footer__inner {
  width: min(1200px, calc(100% - 32px));
  margin: 0 auto;
}
.yerh-moodle-web-footer__grid {
  display: grid;
  grid-template-columns: minmax(220px, 1.4fr) repeat(3, minmax(150px, 1fr));
  gap: 24px 32px;
  padding-bottom: 24px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.14);
}
.yerh-moodle-web-footer__brand {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.yerh-moodle-web-footer__logo-row {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: #ffffff;
  text-decoration: none;
  font-weight: 800;
  font-size: 16px;
  letter-spacing: 0.01em;
  overflow-wrap: anywhere;
}
.yerh-moodle-web-footer__logo-row img {
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  border-radius: 50%;
  object-fit: cover;
  border: 1.5px solid #cbae2d;
  background: #ffffff;
}
.yerh-moodle-web-footer__slogan {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.55;
  color: rgba(255, 255, 255, 0.78);
  max-width: 32ch;
}
.yerh-moodle-web-footer__col h3 {
  margin: 0 0 10px;
  font-size: 13px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #cbae2d;
}
.yerh-moodle-web-footer__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 8px;
}
.yerh-moodle-web-footer__list a {
  color: rgba(255, 255, 255, 0.88) !important;
  text-decoration: none;
  font-size: 13.5px;
}
.yerh-moodle-web-footer__list a:hover {
  color: #cbae2d !important;
  text-decoration: underline;
}
.yerh-moodle-web-footer__bottom {
  padding-top: 16px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.72);
  overflow-wrap: anywhere;
}
@media (max-width: 900px) {
  .yerh-moodle-web-footer__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 560px) {
  .yerh-moodle-web-footer__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 24px 16px;
  }
  .yerh-moodle-web-footer__brand,
  .yerh-moodle-web-footer__col:last-child {
    grid-column: 1 / -1;
  }
  .yerh-moodle-web-footer__col {
    min-width: 0;
    overflow-wrap: break-word;
  }
}
</style>
<!-- /yerh-moodle-chrome -->
HTML;

$loaderTopOfBody = <<<HTML
<!-- yerh-moodle-nav-loader-top -->
<div id="yerh-moodle-nav-loader" class="yerh-moodle-nav-loader is-active is-booting" role="status" aria-live="polite" aria-hidden="false">
  <div class="yerh-moodle-nav-loader__stack">
    <p class="yerh-moodle-nav-loader__wait">Please Wait<span class="yerh-moodle-dots" aria-hidden="true"><span>.</span><span>.</span><span>.</span><span>.</span></span></p>
    <span class="yerh-moodle-nav-loader__emblem" aria-hidden="true">
      <span class="yerh-moodle-nav-loader__pulse" aria-hidden="true"></span>
      <img src="{$inlineLogoSrc}" width="80" height="80" decoding="sync" fetchpriority="high" alt="" />
    </span>
    <p id="yerh-moodle-nav-loader-slow" class="yerh-moodle-nav-loader__slow">Still loading YERH Learning…</p>
  </div>
</div>
<script>
(function () {
  var overlay = document.getElementById('yerh-moodle-nav-loader');
  if (!overlay) return;
  var slowLine = document.getElementById('yerh-moodle-nav-loader-slow');
  var inIframe = false;
  try {
    inIframe = window.self !== window.top;
  } catch (e) {
    inIframe = true;
  }
  var b = document.body;
  var skipLayout = b && /(^|\s)(pagelayout-embedded|pagelayout-print|pagelayout-frametop)(\s|$)/.test(b.className);
  if (inIframe || skipLayout) {
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
    return;
  }
  window.__yerhBootSlowTimer = setTimeout(function () {
    if (overlay.classList.contains('is-active') && slowLine) {
      slowLine.classList.add('is-visible');
    }
  }, 6000);
  window.__yerhBootHardTimer = setTimeout(function () {
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
    if (slowLine) slowLine.classList.remove('is-visible');
  }, 12000);
})();
</script>
<!-- /yerh-moodle-nav-loader-top -->
HTML;

$loaderFooter = <<<'HTML'
<!-- yerh-moodle-nav-loader-dom -->
<script>
(function () {
  var overlay = document.getElementById('yerh-moodle-nav-loader');
  if (!overlay) return;
  var slowLine = document.getElementById('yerh-moodle-nav-loader-slow');
  var slowTimer = null;
  var safetyTimer = null;
  var bootFallbackTimer = null;
  var userNavStarted = false;
  var lastDownloadAt = 0;

  function clearBootTimers() {
    if (window.__yerhBootSlowTimer) {
      clearTimeout(window.__yerhBootSlowTimer);
      window.__yerhBootSlowTimer = null;
    }
    if (window.__yerhBootHardTimer) {
      clearTimeout(window.__yerhBootHardTimer);
      window.__yerhBootHardTimer = null;
    }
    if (bootFallbackTimer) {
      clearTimeout(bootFallbackTimer);
      bootFallbackTimer = null;
    }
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
      if (overlay.classList.contains('is-active') && slowLine) {
        slowLine.classList.add('is-visible');
      }
    }, 6000);
    if (safetyTimer) clearTimeout(safetyTimer);
    safetyTimer = setTimeout(hideNow, 30000);
  }

  function hideNow() {
    clearBootTimers();
    if (slowTimer) {
      clearTimeout(slowTimer);
      slowTimer = null;
    }
    if (safetyTimer) {
      clearTimeout(safetyTimer);
      safetyTimer = null;
    }
    if (slowLine) slowLine.classList.remove('is-visible');
    overlay.classList.remove('is-active', 'is-booting');
    overlay.setAttribute('aria-hidden', 'true');
  }

  function finishBoot() {
    if (userNavStarted) return;
    hideNow();
  }

  if (document.readyState === 'complete') {
    requestAnimationFrame(function () {
      requestAnimationFrame(finishBoot);
    });
  } else {
    window.addEventListener('load', function () {
      requestAnimationFrame(function () {
        requestAnimationFrame(finishBoot);
      });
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
      return (
        target.origin === window.location.origin &&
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
    if (Date.now() - lastDownloadAt > 2500) {
      showNow(false);
    }
  });

  window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
      userNavStarted = false;
      hideNow();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !overlay.classList.contains('is-booting')) {
      hideNow();
    }
  });
})();
</script>
<!-- /yerh-moodle-nav-loader-dom -->
<!-- yerh-moodle-dark-mode-dom -->
<script>
(function () {
  var STORAGE_KEY = 'yerh.moodle.theme';
  var sunSvg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>';
  var moonSvg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>';

  function isDark() {
    return document.documentElement.getAttribute('data-yerh-theme') === 'dark';
  }

  function applyTheme(dark, persist) {
    if (dark) {
      document.documentElement.setAttribute('data-yerh-theme', 'dark');
    } else {
      document.documentElement.removeAttribute('data-yerh-theme');
    }
    if (persist) {
      try {
        localStorage.setItem(STORAGE_KEY, dark ? 'dark' : 'light');
      } catch (e) {}
    }
    var btn = document.getElementById('yerh-moodle-theme-toggle');
    if (btn) {
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
      btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
      btn.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
      var icon = btn.querySelector('.yerh-moodle-theme-icon');
      var label = btn.querySelector('.yerh-moodle-theme-label');
      if (icon) icon.innerHTML = dark ? sunSvg : moonSvg;
      if (label) label.textContent = dark ? 'Light' : 'Dark';
    }
  }

  function mountToggle() {
    if (document.getElementById('yerh-moodle-theme-toggle')) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'yerh-moodle-theme-toggle';
    btn.className = 'yerh-moodle-theme-btn';
    btn.innerHTML = '<span class="yerh-moodle-theme-icon" aria-hidden="true"></span><span class="yerh-moodle-theme-label"></span>';
    btn.addEventListener('click', function () {
      applyTheme(!isDark(), true);
    });

    var userNav = document.getElementById('usernavigation');
    if (userNav && !document.body.classList.contains('pagelayout-login')) {
      var wrap = document.createElement('div');
      wrap.className = 'nav-item d-flex align-items-center me-2 yerh-moodle-theme-nav';
      wrap.appendChild(btn);
      userNav.insertBefore(wrap, userNav.firstChild);
    } else {
      btn.classList.add('yerh-moodle-theme-btn--floating');
      document.body.appendChild(btn);
    }

    applyTheme(isDark(), false);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountToggle);
  } else {
    mountToggle();
  }

  window.addEventListener('storage', function (event) {
    if (event.key === STORAGE_KEY) {
      applyTheme(event.newValue === 'dark', false);
    }
  });
})();
</script>
<!-- /yerh-moodle-dark-mode-dom -->
HTML;

$yerhChromeFooter = <<<HTML

<!-- yerh-moodle-chrome-dom -->
<script>
(function () {
  var SITE_URL = '{$baseUrl}';
  var HUB_URL = {$yerhHubUrl};
  var LOGO_SRC = '{$inlineLogoSrc}';
  var YEAR = '{$currentYear}';

  function captureMobileLaunchCookie() {
    if (!document.body || !document.body.classList.contains('pagelayout-login')) return;
    var candidate = '';
    try {
      if (document.referrer && /\/admin\/tool\/mobile\/launch\.php\b/i.test(document.referrer)) {
        var refUrl = new URL(document.referrer);
        if (refUrl.origin === window.location.origin) {
          candidate = refUrl.pathname + refUrl.search;
        }
      }
      if (!candidate && window.location.search) {
        var params = new URLSearchParams(window.location.search);
        var wants = params.get('wantsurl') || '';
        if (/\/admin\/tool\/mobile\/launch\.php\b/i.test(wants)) {
          candidate = wants;
        }
      }
    } catch (e) {}
    if (candidate) {
      document.cookie =
        'yerh_mobile_launch_url=' +
        encodeURIComponent(candidate) +
        '; path=/; max-age=600; SameSite=Lax; Secure';
    }
  }

  function bindLoginSsoCapture() {
    captureMobileLaunchCookie();
    var ssoLinks = document.querySelectorAll('[data-yerh-sso-link]');
    for (var i = 0; i < ssoLinks.length; i++) {
      var target = new URL(ssoLinks[i].href);
      ssoLinks[i].href = HUB_URL + target.pathname + target.search;
      ssoLinks[i].addEventListener('click', captureMobileLaunchCookie);
    }
  }

  function mountMobileAppBanner() {
    var ua = navigator.userAgent || '';
    if (/MoodleMobile/i.test(ua)) return;
    if (document.body && /(pagelayout-embedded|pagelayout-popup|pagelayout-print)/.test(document.body.className)) {
      return;
    }
    try {
      if (sessionStorage.getItem('yerh.moodle.appbanner.dismissed') === '1') return;
    } catch (e) {}
    if (document.getElementById('yerh-moodle-app-banner')) return;

    var banner = document.createElement('aside');
    banner.id = 'yerh-moodle-app-banner';
    banner.className = 'yerh-moodle-app-banner';
    banner.setAttribute('aria-label', 'Open in Moodle App');
    banner.innerHTML =
      '<div class="yerh-moodle-app-banner__head">' +
      '<div>' +
      '<p class="yerh-moodle-app-banner__title">Better tracking in the Moodle App</p>' +
      '<p class="yerh-moodle-app-banner__copy">Open YERH Learning in the official app, or paste <code>' + SITE_URL + '</code> if asked for your site.</p>' +
      '</div>' +
      '<button type="button" class="yerh-moodle-app-banner__close" aria-label="Dismiss Moodle App banner">&times;</button>' +
      '</div>' +
      '<div class="yerh-moodle-app-banner__actions">' +
      '<a class="yerh-moodle-app-banner__btn" href="' + HUB_URL + '/moodle/launch?dest=app">Open in Moodle App</a>' +
      '<button type="button" class="yerh-moodle-app-banner__btn yerh-moodle-app-banner__btn--outline" id="yerh-moodle-banner-copy">Copy site URL</button>' +
      '</div>';

    var closeBtn = banner.querySelector('.yerh-moodle-app-banner__close');
    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        try {
          sessionStorage.setItem('yerh.moodle.appbanner.dismissed', '1');
        } catch (e) {}
        banner.remove();
      });
    }

    var copyBtn = banner.querySelector('#yerh-moodle-banner-copy');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(SITE_URL).then(function () {
            copyBtn.textContent = 'Copied URL';
            setTimeout(function () { copyBtn.textContent = 'Copy site URL'; }, 2400);
          }).catch(function () {});
        }
      });
    }

    var page = document.getElementById('page');
    if (page && page.firstChild) {
      page.insertBefore(banner, page.firstChild);
    } else if (document.body) {
      document.body.insertBefore(banner, document.body.firstChild);
    }
  }

  function keepDrawersAboveFooter(footer) {
    // Desktop drawers are fixed to the viewport. Move them up at the end of
    // the page like a sticky sidebar constrained by its content container.
    // Mobile drawers remain overlays with Moodle's usual open/close behaviour.
    var desktop = window.matchMedia('(min-width: 992px)');
    var entries = Array.from(document.querySelectorAll(
      '.drawer.drawer-left, .drawer.drawer-right, .drawer-toggles .drawer-toggler'
    )).map(function (element) { return {element: element, lift: 0}; });
    var pending = false;

    function update() {
      pending = false;
      var boundary = footer.getBoundingClientRect().top - 16;
      // Read every rectangle before writing styles to avoid repeated layouts.
      var lifts = entries.map(function (entry) {
        var rect = entry.element.getBoundingClientRect();
        var naturalBottom = rect.bottom + entry.lift;
        return desktop.matches && rect.height > 0
          ? Math.max(0, Math.ceil(naturalBottom - boundary)) : 0;
      });
      entries.forEach(function (entry, index) {
        if (entry.lift !== lifts[index]) {
          entry.lift = lifts[index];
          entry.element.style.setProperty('--yerh-footer-lift', entry.lift + 'px');
        }
      });
    }
    function schedule() {
      if (!pending) {
        pending = true;
        window.requestAnimationFrame(update);
      }
    }
    window.addEventListener('scroll', schedule, {passive: true, capture: true});
    window.addEventListener('resize', schedule);
    window.addEventListener('load', schedule);
    document.addEventListener('transitionend', schedule);
    if (window.ResizeObserver) {
      var observer = new ResizeObserver(schedule);
      observer.observe(footer);
      var wrapper = document.getElementById('page-wrapper');
      if (wrapper) observer.observe(wrapper);
      entries.forEach(function (entry) { observer.observe(entry.element); });
    }
    schedule();
  }

  function mountWebFooter() {
    var ua = navigator.userAgent || '';
    if (/MoodleMobile/i.test(ua)) return;
    if (!document.body || /(pagelayout-login|pagelayout-embedded|pagelayout-popup|pagelayout-print)/.test(document.body.className)) {
      return;
    }
    if (document.getElementById('yerh-moodle-web-footer')) return;

    var footer = document.createElement('footer');
    footer.id = 'yerh-moodle-web-footer';
    footer.className = 'yerh-moodle-web-footer';
    footer.innerHTML =
      '<div class="yerh-moodle-web-footer__inner">' +
      '<div class="yerh-moodle-web-footer__grid">' +
      '<div class="yerh-moodle-web-footer__brand">' +
      '<a href="' + HUB_URL + '/" class="yerh-moodle-web-footer__logo-row">' +
      '<img src="' + LOGO_SRC + '" alt="YERH Learning" width="34" height="34" />' +
      '<span>Young Entrepreneurs Research Hub</span>' +
      '</a>' +
      '<p class="yerh-moodle-web-footer__slogan">Practical entrepreneurship courses, guided venture pathways, and certifications.</p>' +
      '</div>' +
      '<div class="yerh-moodle-web-footer__col">' +
      '<h3>About Us</h3>' +
      '<ul class="yerh-moodle-web-footer__list">' +
      '<li><a href="' + HUB_URL + '/forums">Forums</a></li>' +
      '<li><a href="' + HUB_URL + '/events">Events</a></li>' +
      '<li><a href="' + HUB_URL + '/groups">Groups</a></li>' +
      '<li><a href="' + HUB_URL + '/learn">Our Courses</a></li>' +
      '</ul>' +
      '</div>' +
      '<div class="yerh-moodle-web-footer__col">' +
      '<h3>Quick Links</h3>' +
      '<ul class="yerh-moodle-web-footer__list">' +
      '<li><a href="' + HUB_URL + '/dashboard">YERH Dashboard</a></li>' +
      '<li><a href="' + HUB_URL + '/privacy">Privacy Policy</a></li>' +
      '<li><a href="' + HUB_URL + '/terms">Terms &amp; Conditions</a></li>' +
      '<li><a href="' + HUB_URL + '/publications/stories">Success Stories</a></li>' +
      '</ul>' +
      '</div>' +
      '<div class="yerh-moodle-web-footer__col">' +
      '<h3>Learning Hub</h3>' +
      '<ul class="yerh-moodle-web-footer__list">' +
      '<li><a href="' + SITE_URL + '/my/courses.php">My Courses</a></li>' +
      '<li><a href="' + HUB_URL + '/moodle/launch?dest=app">Open in Moodle App</a></li>' +
      '<li><a href="' + HUB_URL + '/publications">Publications</a></li>' +
      '<li><a href="' + HUB_URL + '/cookies">Cookies &amp; Preferences</a></li>' +
      '</ul>' +
      '</div>' +
      '</div>' +
      '<div class="yerh-moodle-web-footer__bottom">' +
      '<span>&copy; ' + YEAR + ' Young Entrepreneurs Research Hub. All rights reserved.</span>' +
      '<span>Moodle Site URL: ' + SITE_URL + '</span>' +
      '</div>' +
      '</div>';

    // Boost reserves drawer space on #page. Mount the site footer outside that region.
    document.body.classList.add('yerh-has-web-footer');
    var wrapper = document.getElementById('page-wrapper');
    if (wrapper && wrapper.parentNode === document.body) {
      wrapper.insertAdjacentElement('afterend', footer);
    } else {
      document.body.appendChild(footer);
    }
    keepDrawersAboveFooter(footer);
  }

  function bindNavbarLogoToHub() {
    var brandLinks = document.querySelectorAll('nav.navbar a.navbar-brand, header.navbar a.navbar-brand');
    for (var i = 0; i < brandLinks.length; i++) {
      brandLinks[i].setAttribute('href', HUB_URL + '/');
      brandLinks[i].setAttribute('title', 'Back to YERH Hub');
      brandLinks[i].setAttribute('aria-label', 'Back to Youth Entrepreneurship Resource Hub');
    }
  }

  function initChrome() {
    bindNavbarLogoToHub();
    bindLoginSsoCapture();
    mountMobileAppBanner();
    mountWebFooter();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initChrome);
  } else {
    initChrome();
  }
})();
</script>
<!-- /yerh-moodle-chrome-dom -->
HTML;

set_config('additionalhtmlhead', ($existingHead !== '' ? $existingHead . "\n" : '') . $brandMetaHead . $loginThemeHead . $loaderHead . $darkModeHead . $yerhChromeHead);
set_config('additionalhtmltopofbody', ($existingTop !== '' ? $existingTop . "\n" : '') . $loaderTopOfBody);
set_config('additionalhtmlfooter', $loaderFooter . $yerhChromeFooter);
set_config('passwordpolicy', 0);
set_config('minpasswordlength', 8);
set_config('authloginviaemail', 1);
set_config('authpreventaccountcreation', 1);
set_config('enablemobilewebservice', 1);
set_config('typeoflogin', 2, 'tool_mobile');

$logoSource = $pixDir . '/yerh-logo.png';
$roundFaviconSource = $pixDir . '/yerh-favicon-round.png';
$fs = get_file_storage();
$syscontext = context_system::instance();

$navbarLogoFile = is_file($roundFaviconSource) ? $roundFaviconSource : $logoSource;
$navbarLogoName = is_file($roundFaviconSource) ? 'yerh-favicon-round.png' : 'yerh-logo.png';
if (is_file($navbarLogoFile)) {
    foreach (['logo', 'logocompact'] as $area) {
        $fs->delete_area_files($syscontext->id, 'core_admin', $area, 0);
        $fs->create_file_from_pathname([
            'contextid' => $syscontext->id,
            'component' => 'core_admin',
            'filearea'  => $area,
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => $navbarLogoName,
        ], $navbarLogoFile);
        set_config($area, '/' . $navbarLogoName, 'core_admin');
    }
}

$faviconIcoSource = $pixDir . '/favicon.ico';
$faviconFile = is_file($faviconIcoSource)
    ? $faviconIcoSource
    : (is_file($roundFaviconSource) ? $roundFaviconSource : $logoSource);
$faviconName = is_file($faviconIcoSource)
    ? 'favicon.ico'
    : (is_file($roundFaviconSource) ? 'yerh-favicon-round.png' : 'yerh-logo.png');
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

echo "APPLIED_YERH_MOODLE_THEME\n";
