<?php
// Branded school-subdomain login page for YERH Schools (Real IOMAD 5.1 / Moodle 5.1).
// Matches YERH's sharp-edged split-card Moodle login style and lands users directly in full Moodle/IOMAD.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/school_auth_helper.php');

use local_yerhschools\school_auth_helper;

$schoolParam = optional_param('school', '', PARAM_ALPHANUMEXT);
if ($schoolParam === '') {
    $schoolParam = optional_param('code', '', PARAM_ALPHANUMEXT);
}

$company = school_auth_helper::resolve_company(null, $schoolParam);

if (isloggedin() && ! isguestuser()) {
    if ($company) {
        $SESSION->currenteditingcompany = (int) $company->id;
    }
    redirect(new moodle_url('/my/'));
}

$errorMessage = '';
$submittedId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey(optional_param('sesskey', '', PARAM_RAW))) {
    $submittedId = trim((string) optional_param('identifier', '', PARAM_RAW));
    $rawPassword = (string) optional_param('password', '', PARAM_RAW);
    $postedSchool = trim((string) optional_param('school', '', PARAM_ALPHANUMEXT));

    if (! $company && $postedSchool !== '') {
        $company = school_auth_helper::resolve_company(null, $postedSchool);
    }

    if (! $company) {
        // Allow Moodle site administrator login on apex domain (schools.feiso.me / localhost:8090).
        $adminUser = $DB->get_record('user', ['username' => strtolower($submittedId), 'deleted' => 0], '*', IGNORE_MULTIPLE);
        if (! $adminUser && str_contains($submittedId, '@')) {
            $adminUser = $DB->get_record('user', ['email' => strtolower($submittedId), 'deleted' => 0], '*', IGNORE_MULTIPLE);
        }
        if ($adminUser && is_siteadmin($adminUser->id)) {
            $failReason = null;
            $authed = authenticate_user_login($adminUser->username, $rawPassword, false, $failReason);
            if ($authed) {
                complete_user_login($authed);
                redirect(new moodle_url('/blocks/iomad_company_admin/index.php'));
            }
        }
        $errorMessage = get_string('schoolnotfound', 'local_yerhschools');
    } elseif (! empty($company->suspended)) {
        $errorMessage = get_string('schoolsuspended', 'local_yerhschools');
    } elseif ($submittedId === '' || $rawPassword === '') {
        $errorMessage = get_string('invalidcredentials', 'local_yerhschools');
    } else {
        $resolved = school_auth_helper::resolve_login($company, $submittedId, $rawPassword);
        $authenticated = false;
        $failReason = null;

        if ($resolved['user'] !== null) {
            foreach ($resolved['passwords'] as $candidatePassword) {
                $user = authenticate_user_login($resolved['username'], $candidatePassword, false, $failReason);
                if ($user) {
                    complete_user_login($user);
                    $SESSION->currenteditingcompany = (int) $company->id;
                    $authenticated = true;

                    if (get_user_preferences('auth_forcepasswordchange', false, $user)) {
                        redirect(new moodle_url('/login/change_password.php'));
                    }

                    $isManager = $DB->record_exists_select(
                        school_auth_helper::company_users_table(),
                        'companyid = :cid AND userid = :uid AND managertype > 0',
                        ['cid' => (int) $company->id, 'uid' => (int) $user->id]
                    );

                    if ($isManager || is_siteadmin($user->id)) {
                        redirect(new moodle_url('/blocks/iomad_company_admin/index.php'));
                    }

                    redirect(new moodle_url('/my/courses.php'));
                }
            }
        }

        if (! $authenticated) {
            $errorMessage = get_string('invalidcredentials', 'local_yerhschools');
        }
    }
}

$activeCompanies = [];
if (! $company) {
    $allActive = $DB->get_records(school_auth_helper::company_table(), ['suspended' => 0], 'name ASC', 'id, name, shortname, hostname');
    foreach ($allActive as $cid => $item) {
        $sn = strtolower((string) $item->shortname);
        if (str_starts_with($sn, 'tpl_') || str_starts_with($sn, 'tpl-')) {
            continue;
        }
        $activeCompanies[$cid] = $item;
    }
}

$schoolTitle = $company ? format_string($company->name) : '';
$pageTitle = $schoolTitle !== '' ? ($schoolTitle . ' · Sign In') : 'Sign In';
$sesskey = sesskey();
$wwwroot = rtrim((string) $CFG->wwwroot, '/');
$pixUrl = $wwwroot . '/local/yerhschools/pix';
$hasPhoto = is_file(__DIR__ . '/pix/institution-sign-in.webp');
$defaultLogoSrc = is_file(__DIR__ . '/pix/yerh-logo-224.webp') ? ($pixUrl . '/yerh-logo-224.webp') : '';

$readCompanyImageDataUri = static function (int $companyId, array $areas): ?string {
    $fs = get_file_storage();
    $sysCtxId = context_system::instance()->id;
    $allowedMimes = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/gif', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'];
    foreach ($areas as $spec) {
        [$component, $filearea, $itemid] = $spec;
        $files = $fs->get_area_files($sysCtxId, $component, $filearea, $itemid, 'timemodified DESC, id DESC', false);
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            $mime = strtolower((string) $file->get_mimetype());
            if (! in_array($mime, $allowedMimes, true) || $file->get_filesize() <= 0 || $file->get_filesize() > 2097152) {
                continue;
            }
            $content = $file->get_content();
            if ($content !== '' && $content !== false) {
                return 'data:' . $mime . ';base64,' . base64_encode($content);
            }
        }
    }
    return null;
};

$companyLogoSrc = null;
$companyFaviconSrc = null;
if ($company && ! empty($company->id)) {
    $cid = (int) $company->id;
    $companyLogoSrc = $readCompanyImageDataUri($cid, [
        ['core_admin', 'logo' . $cid, 0],
        ['core_admin', 'logocompact' . $cid, 0],
        ['theme_iomad', 'companylogo', $cid],
        ['block_iomad_company_admin', 'companylogo', $cid],
    ]);
    $companyFaviconSrc = $readCompanyImageDataUri($cid, [
        ['core_admin', 'favicon' . $cid, 0],
        ['theme_iomad', 'companyfavicon', $cid],
    ]);
}
$logoSrc = $companyLogoSrc ?: $defaultLogoSrc;
$hasLogo = $logoSrc !== '';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo s($pageTitle); ?></title>
  <?php if ($companyFaviconSrc !== null): ?>
    <link rel="icon" href="<?php echo $companyFaviconSrc; ?>" sizes="any">
    <link rel="shortcut icon" href="<?php echo $companyFaviconSrc; ?>">
  <?php else: ?>
    <?php if (is_file(__DIR__ . '/pix/favicon.ico')): ?>
      <link rel="icon" href="<?php echo s($pixUrl . '/favicon.ico'); ?>" sizes="any">
      <link rel="shortcut icon" href="<?php echo s($pixUrl . '/favicon.ico'); ?>">
    <?php endif; ?>
    <?php if (is_file(__DIR__ . '/pix/favicon-32x32.png')): ?>
      <link rel="icon" type="image/png" sizes="32x32" href="<?php echo s($pixUrl . '/favicon-32x32.png'); ?>">
    <?php endif; ?>
    <?php if (is_file(__DIR__ . '/pix/apple-touch-icon.png')): ?>
      <link rel="apple-touch-icon" href="<?php echo s($pixUrl . '/apple-touch-icon.png'); ?>">
    <?php endif; ?>
  <?php endif; ?>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100dvh;
      display: grid;
      place-items: center;
      padding: 18px;
      background: #f4f6fb;
      color: #11203e;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Plus Jakarta Sans", sans-serif;
    }
    .shell {
      width: min(920px, 100%);
      display: grid;
      grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr);
      background: #ffffff;
      border: 1px solid #d7dfec;
      box-shadow: 0 20px 52px rgba(17, 32, 62, 0.15);
      overflow: hidden;
    }
    .hero {
      position: relative;
      min-height: 440px;
      background: linear-gradient(155deg, #102042 0%, #192c57 58%, #21407a 100%);
      color: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      padding: 32px 28px;
    }
    .hero img.bg {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      opacity: 0.45;
    }
    .hero::after {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(to top, rgba(17, 32, 62, 0.9) 0%, rgba(17, 32, 62, 0.4) 55%, rgba(17, 32, 62, 0.15) 100%);
    }
    .hero-inner {
      position: relative;
      z-index: 2;
    }
    .hero-logo {
      width: 72px;
      height: 72px;
      border-radius: 50%;
      background: #fff;
      padding: 3px;
      margin-bottom: 14px;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
      object-fit: contain;
    }
    .hero h2 {
      margin: 0;
      font-size: 24px;
      line-height: 1.25;
      color: #ffffff;
    }
    .panel {
      padding: 40px 36px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    h1 {
      margin: 0 0 22px;
      font-size: 24px;
      color: #192c57;
    }
    label {
      display: block;
      margin-bottom: 16px;
      font-size: 13px;
      font-weight: 700;
      color: #192c57;
    }
    input, select {
      display: block;
      width: 100%;
      margin-top: 6px;
      padding: 11px 13px;
      border: 1.5px solid #cbd5e1;
      border-radius: 0;
      font: inherit;
      font-size: 15px;
      color: #0f172a;
      background: #ffffff;
    }
    input:focus, select:focus {
      outline: none;
      border-color: #192c57;
      box-shadow: 0 0 0 3px rgba(25, 44, 87, 0.12);
    }
    .pw-wrap {
      position: relative;
      margin-top: 6px;
    }
    .pw-wrap input {
      margin-top: 0;
      padding-right: 44px;
    }
    .pw-toggle {
      position: absolute;
      top: 50%;
      right: 8px;
      transform: translateY(-50%);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 32px;
      height: 32px;
      padding: 0;
      border: none;
      background: transparent;
      color: #64748b;
      cursor: pointer;
    }
    .pw-toggle:hover, .pw-toggle:focus-visible {
      color: #192c57;
      outline: none;
    }
    .pw-toggle svg {
      width: 19px;
      height: 19px;
      display: block;
    }
    .btn {
      width: 100%;
      margin-top: 6px;
      padding: 13px 18px;
      border: none;
      border-radius: 0;
      background: #192c57;
      color: #ffffff;
      font: inherit;
      font-size: 15px;
      font-weight: 700;
      cursor: pointer;
    }
    .btn:hover { background: #102042; }
    .alert {
      margin-bottom: 16px;
      padding: 12px 14px;
      background: #fef2f2;
      border-left: 4px solid #dc2626;
      color: #991b1b;
      font-size: 13px;
      line-height: 1.45;
    }
    .links {
      margin-top: 18px;
      padding-top: 14px;
      border-top: 1px solid #e2e8f0;
      display: flex;
      justify-content: flex-end;
      font-size: 12.5px;
    }
    .links a { color: #192c57; font-weight: 600; text-decoration: none; }
    .links a:hover { text-decoration: underline; }
    .yerh-login-loader {
      position: fixed;
      inset: 0;
      z-index: 99999;
      display: grid;
      place-items: center;
      background: rgba(246, 247, 251, 0.94);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
      transition: opacity 180ms ease, visibility 180ms ease;
    }
    .yerh-login-loader.is-active {
      opacity: 1;
      visibility: visible;
      pointer-events: auto;
    }
    .yerh-login-loader__stack {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 16px;
      text-align: center;
    }
    .yerh-login-loader__wait {
      margin: 0;
      font-size: 16px;
      font-weight: 700;
      letter-spacing: 0.02em;
      color: #192c57;
    }
    .yerh-login-loader__emblem {
      position: relative;
      display: grid;
      width: 108px;
      aspect-ratio: 1;
      place-items: center;
      isolation: isolate;
    }
    .yerh-login-loader__emblem::before,
    .yerh-login-loader__emblem::after {
      position: absolute;
      z-index: -1;
      inset: 0;
      border-radius: 50%;
      content: "";
      -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
      mask: radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 3px));
    }
    .yerh-login-loader__emblem::before {
      background: conic-gradient(transparent 2deg, #215fc9 23deg, #8cc6ff 32deg, transparent 52deg 108deg, #cbae2d 125deg, #ffe296 135deg, transparent 157deg);
      animation: yerh-login-orbit 2.1s linear infinite;
    }
    .yerh-login-loader__emblem::after {
      inset: 6px;
      background: conic-gradient(from 215deg, transparent 5deg, #e32938 34deg, #ff918a 42deg, transparent 59deg);
      animation: yerh-login-orbit 1.45s linear reverse infinite;
    }
    .yerh-login-loader__emblem img {
      display: block;
      width: 72%;
      height: auto;
      border-radius: 50%;
      background: #ffffff;
      box-shadow: 0 8px 26px rgba(25, 44, 87, 0.22);
      animation: yerh-login-bounce 1.55s cubic-bezier(0.45, 0, 0.28, 1) infinite;
    }
    @keyframes yerh-login-orbit { to { transform: rotate(360deg); } }
    @keyframes yerh-login-bounce {
      0%, 100% { transform: translateY(5px) scale(0.9); }
      50% { transform: translateY(-8px) scale(1.09); }
      72% { transform: translateY(1px) scale(0.97); }
      86% { transform: translateY(-2px) scale(1); }
    }
    @media (max-width: 760px) {
      .shell { grid-template-columns: 1fr; }
      .hero { min-height: 190px; padding: 22px 20px; }
      .panel { padding: 28px 20px; }
    }
  </style>
</head>
<body>
  <main class="shell">
    <section class="hero">
      <?php if ($hasPhoto): ?>
        <img class="bg" src="<?php echo s($pixUrl . '/institution-sign-in.webp'); ?>" alt="">
      <?php endif; ?>
      <div class="hero-inner">
        <?php if ($hasLogo): ?>
          <img class="hero-logo" src="<?php echo $companyLogoSrc !== null ? $logoSrc : s($logoSrc); ?>" alt="<?php echo s($schoolTitle); ?>">
        <?php endif; ?>
        <?php if ($schoolTitle !== ''): ?>
          <h2><?php echo s($schoolTitle); ?></h2>
        <?php endif; ?>
      </div>
    </section>

    <section class="panel">
      <h1>Sign in</h1>

      <?php if ($company && ! empty($company->suspended)): ?>
        <div class="alert" role="alert"><?php echo s(get_string('schoolsuspended', 'local_yerhschools')); ?></div>
      <?php else: ?>
        <?php if ($errorMessage !== ''): ?>
          <div class="alert" role="alert"><?php echo s($errorMessage); ?></div>
        <?php endif; ?>

        <form method="post" action="">
          <input type="hidden" name="sesskey" value="<?php echo s($sesskey); ?>">
          <?php if ($company): ?>
            <input type="hidden" name="school" value="<?php echo s($company->shortname); ?>">
          <?php elseif (! empty($activeCompanies)): ?>
            <label>
              School
              <select name="school">
                <option value=""></option>
                <?php foreach ($activeCompanies as $item): ?>
                  <option value="<?php echo s($item->shortname); ?>"><?php echo s($item->name); ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endif; ?>

          <label>
            Username
            <input
              type="text"
              name="identifier"
              required
              autocomplete="username"
              value="<?php echo s($submittedId); ?>"
            >
          </label>

          <label>
            Password
            <div class="pw-wrap">
              <input
                id="yerh-password"
                type="password"
                name="password"
                required
                autocomplete="current-password"
              >
              <button
                type="button"
                class="pw-toggle"
                id="yerh-pw-toggle"
                aria-label="Show password"
                aria-pressed="false"
                aria-controls="yerh-password"
              >
                <svg id="yerh-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/>
                  <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg id="yerh-eye-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none">
                  <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/>
                  <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/>
                  <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/>
                  <path d="m2 2 20 20"/>
                </svg>
              </button>
            </div>
          </label>

          <button class="btn" type="submit">Sign in</button>
        </form>

        <div class="links">
          <a href="<?php echo (new moodle_url('/login/forgot_password.php'))->out(true); ?>">Forgot password?</a>
        </div>
      <?php endif; ?>
    </section>
  </main>
  <div id="yerh-login-loader" class="yerh-login-loader" role="status" aria-live="polite" aria-hidden="true">
    <div class="yerh-login-loader__stack">
      <p class="yerh-login-loader__wait">Please Wait…</p>
      <span class="yerh-login-loader__emblem" aria-hidden="true">
        <?php if ($hasLogo): ?>
          <img src="<?php echo $companyLogoSrc !== null ? $logoSrc : s($logoSrc); ?>" width="80" height="80" alt="">
        <?php endif; ?>
      </span>
    </div>
  </div>
  <script>
    (function () {
      var input = document.getElementById('yerh-password');
      var btn = document.getElementById('yerh-pw-toggle');
      var iconShow = document.getElementById('yerh-eye-show');
      var iconHide = document.getElementById('yerh-eye-hide');
      if (input && btn) {
        btn.addEventListener('click', function () {
          var showing = input.type === 'text';
          input.type = showing ? 'password' : 'text';
          btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
          btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
          if (iconShow) iconShow.style.display = showing ? 'block' : 'none';
          if (iconHide) iconHide.style.display = showing ? 'none' : 'block';
          input.focus();
        });
      }
      var form = document.querySelector('form');
      var loader = document.getElementById('yerh-login-loader');
      if (form && loader) {
        form.addEventListener('submit', function () {
          loader.classList.add('is-active');
          loader.setAttribute('aria-hidden', 'false');
        });
        window.addEventListener('pageshow', function (ev) {
          if (ev.persisted) {
            loader.classList.remove('is-active');
            loader.setAttribute('aria-hidden', 'true');
          }
        });
      }
    })();
  </script>
</body>
</html>
