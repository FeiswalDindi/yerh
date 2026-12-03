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

$existingHead = (string) get_config('core', 'additionalhtmlhead');
$existingHead = preg_replace('/<!-- yerh-iomad-favicon -->.*?<!-- \/yerh-iomad-favicon -->/s', '', $existingHead);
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
HTML;
set_config('additionalhtmlhead', ltrim($existingHead . "\n" . $faviconHead));

echo "APPLIED_YERH_IOMAD_SCHOOL_THEME\n";
