#!/usr/bin/env bash
# Turnkey Contabo VPS setup & sync script for REAL IOMAD 5.1 (schools.feiso.me)
# Keeps existing /var/www/moodle (learn.feiso.me) and /var/www/yerh completely untouched!
#
# Usage on Contabo VPS (as root):
#   First install:
#     IOMAD_DB_PASS='strong_db_password' IOMAD_ADMIN_PASS='StrongAdminPass1!' \
#       bash /var/www/yerh/deploy/iomad/install-iomad-vps.sh --install
#   Plugin / theme sync only:
#     bash /var/www/yerh/deploy/iomad/install-iomad-vps.sh --sync

set -euo pipefail

MODE="${1:---sync}"
IOMAD_DIR="/var/www/iomad"
IOMAD_PUBLIC="${IOMAD_DIR}/public"
IOMAD_DATA="/var/iomaddata"
IOMAD_BRANCH="${IOMAD_BRANCH:-IOMAD_501_STABLE}"
IOMAD_DOMAIN="${IOMAD_DOMAIN:-schools.feiso.me}"
IOMAD_SCHEME="${IOMAD_SCHEME:-http}"
IOMAD_URL="${IOMAD_SCHEME}://${IOMAD_DOMAIN}"
IOMAD_DB_NAME="${IOMAD_DB_NAME:-yerh_iomad}"
IOMAD_DB_USER="${IOMAD_DB_USER:-yerh_iomad}"
IOMAD_DB_PASS="${IOMAD_DB_PASS:-}"
IOMAD_ADMIN_PASS="${IOMAD_ADMIN_PASS:-}"
YERH_DIR="${YERH_DIR:-/var/www/yerh}"
PHP_BIN="${PHP_BIN:-/usr/bin/php8.3}"

if [ "$MODE" = "--install" ]; then
  if [ -z "$IOMAD_DB_PASS" ] || [ -z "$IOMAD_ADMIN_PASS" ]; then
    echo "ERROR: Set IOMAD_DB_PASS and IOMAD_ADMIN_PASS before running --install." >&2
    exit 1
  fi

  echo "==> Creating MariaDB database ${IOMAD_DB_NAME}..."
  mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${IOMAD_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${IOMAD_DB_USER}'@'localhost' IDENTIFIED BY '${IOMAD_DB_PASS}';
CREATE USER IF NOT EXISTS '${IOMAD_DB_USER}'@'127.0.0.1' IDENTIFIED BY '${IOMAD_DB_PASS}';
GRANT ALL PRIVILEGES ON \`${IOMAD_DB_NAME}\`.* TO '${IOMAD_DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${IOMAD_DB_NAME}\`.* TO '${IOMAD_DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

  if [ ! -d "${IOMAD_DIR}/.git" ]; then
    echo "==> Cloning real IOMAD (${IOMAD_BRANCH}) into ${IOMAD_DIR}..."
    git clone --depth=1 --branch "${IOMAD_BRANCH}" https://github.com/iomad/iomad.git "${IOMAD_DIR}"
  fi

  mkdir -p "${IOMAD_DATA}"
  chown -R www-data:www-data "${IOMAD_DIR}" "${IOMAD_DATA}"
  chmod 0750 "${IOMAD_DATA}"

  if [ ! -f "${IOMAD_DIR}/config.php" ]; then
    echo "==> Running IOMAD 5.1 CLI installer..."
    sudo -u www-data "${PHP_BIN}" "${IOMAD_DIR}/admin/cli/install.php" \
      --non-interactive \
      --agree-license \
      --wwwroot="${IOMAD_URL}" \
      --dataroot="${IOMAD_DATA}" \
      --dbtype=mariadb \
      --dbhost=127.0.0.1 \
      --dbname="${IOMAD_DB_NAME}" \
      --dbuser="${IOMAD_DB_USER}" \
      --dbpass="${IOMAD_DB_PASS}" \
      --fullname="YERH Schools Learning Portal" \
      --shortname="YERH Schools" \
      --adminuser="yerhadmin" \
      --adminpass="${IOMAD_ADMIN_PASS}" \
      --adminemail="yerhdev@gmail.com"
  fi

  echo "==> Patching config.php for dynamic whitelisted *.${IOMAD_DOMAIN} school subdomains..."
  "${PHP_BIN}" -r '
    $cfgFile = "'"${IOMAD_DIR}"'/config.php";
    $content = file_get_contents($cfgFile);
    if (strpos($content, "YERH_DYNAMIC_SUBDOMAIN") === false) {
        $domain = "'"${IOMAD_DOMAIN}"'";
        $replacement = <<<'\''PHP'\''
// YERH_DYNAMIC_SUBDOMAIN: Keep each school on its own clean branded subdomain (<school>.feiso.me or *.schools.feiso.me).
$yerhScheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
    || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https") ? "https" : "http";
$yerhHost = strtolower(explode(":", (string) ($_SERVER["HTTP_X_YERH_SCHOOL_HOST"] ?? $_SERVER["HTTP_HOST"] ?? ""))[0]);
$yerhReserved = ["feiso.me", "www.feiso.me", "api.feiso.me", "learn.feiso.me", "mail.feiso.me"];
if ($yerhHost !== "" && !in_array($yerhHost, $yerhReserved, true) && (
    $yerhHost === "___DOMAIN___"
    || preg_match("/^[a-z0-9-]+\." . preg_quote("___DOMAIN___", "/") . "$/", $yerhHost)
    || preg_match("/^[a-z0-9-]+\.feiso\.me$/", $yerhHost)
)) {
    $CFG->wwwroot = $yerhScheme . "://" . $yerhHost;
} else {
    $CFG->wwwroot = "___DEFAULT_URL___";
}
$CFG->sessioncookiepath = "/";
PHP;
        $replacement = str_replace(["___DOMAIN___", "___DEFAULT_URL___"], [$domain, "'"${IOMAD_URL}"'"], $replacement);
        $content = preg_replace("/\\\$CFG->wwwroot\s*=\s*[^;]+;/", $replacement, $content, 1);
        file_put_contents($cfgFile, $content);
        echo "Dynamic subdomain support added to config.php\n";
    }
  '
  chown www-data:www-data "${IOMAD_DIR}/config.php"

  echo "==> Installing Nginx wildcard vhost..."
  cp -f "${YERH_DIR}/deploy/iomad/nginx/schools.feiso.me.conf" /etc/nginx/sites-available/schools.feiso.me.conf
  ln -sf /etc/nginx/sites-available/schools.feiso.me.conf /etc/nginx/sites-enabled/schools.feiso.me.conf
  nginx -t && systemctl reload nginx

  echo "==> Installing 1-minute IOMAD cron..."
  echo "* * * * * www-data ${PHP_BIN} ${IOMAD_DIR}/admin/cli/cron.php >/dev/null 2>&1" > /etc/cron.d/yerh-iomad
  chmod 0644 /etc/cron.d/yerh-iomad
fi

echo "==> Syncing local_yerhschools plugin & YERH brand assets into ${IOMAD_PUBLIC}/local/yerhschools..."
mkdir -p "${IOMAD_PUBLIC}/local/yerhschools/pix"
cp -a "${YERH_DIR}/deploy/iomad/local/yerhschools/." "${IOMAD_PUBLIC}/local/yerhschools/"
if [ -d "${YERH_DIR}/deploy/moodle/local/yerhsso/pix" ]; then
  cp -a "${YERH_DIR}/deploy/moodle/local/yerhsso/pix/." "${IOMAD_PUBLIC}/local/yerhschools/pix/"
fi
chown -R www-data:www-data "${IOMAD_PUBLIC}/local/yerhschools"

echo "==> Running IOMAD upgrade & applying YERH Moodle Boost theme..."
sudo -u www-data "${PHP_BIN}" "${IOMAD_DIR}/admin/cli/upgrade.php" --non-interactive
sudo -u www-data "${PHP_BIN}" "${YERH_DIR}/deploy/iomad/apply-iomad-school-theme.php" "${IOMAD_DIR}"

echo "==> Enabling REST Web Services & IOMAD external functions..."
sudo -u www-data "${PHP_BIN}" -r '
define("CLI_SCRIPT", true);
require_once("'"${IOMAD_DIR}"'/config.php");

set_config("enablewebservices", 1);
set_config("webserviceprotocols", "rest");

$service = $DB->get_record("external_services", ["shortname" => "yerh_iomad_bridge"]);
if (! $service) {
    $sid = $DB->insert_record("external_services", (object) [
        "name" => "YERH IOMAD Bridge",
        "enabled" => 1,
        "requiredcapability" => "",
        "restrictedusers" => 0,
        "component" => "",
        "timecreated" => time(),
        "timemodified" => time(),
        "shortname" => "yerh_iomad_bridge",
        "downloadfiles" => 0,
        "uploadfiles" => 0,
    ]);
} else {
    $sid = (int) $service->id;
}

$functions = [
    "block_iomad_company_admin_create_companies",
    "block_iomad_company_admin_edit_companies",
    "block_iomad_company_admin_get_companies",
    "block_iomad_company_admin_assign_users",
    "core_user_create_users",
    "core_user_update_users",
    "core_user_get_users_by_field",
    "enrol_manual_enrol_users",
];
foreach ($functions as $fn) {
    if (! $DB->record_exists("external_services_functions", ["externalserviceid" => $sid, "functionname" => $fn])) {
        $DB->insert_record("external_services_functions", (object) [
            "externalserviceid" => $sid,
            "functionname" => $fn,
        ]);
    }
}

$admin = get_admin();
$token = $DB->get_record("external_tokens", ["externalserviceid" => $sid, "userid" => $admin->id]);
if (! $token) {
    $tokenVal = bin2hex(random_bytes(16));
    $DB->insert_record("external_tokens", (object) [
        "token" => $tokenVal,
        "privatetoken" => null,
        "tokentype" => EXTERNAL_TOKEN_PERMANENT,
        "userid" => $admin->id,
        "externalserviceid" => $sid,
        "sid" => null,
        "contextid" => context_system::instance()->id,
        "creatorid" => $admin->id,
        "iprestriction" => null,
        "validuntil" => 0,
        "timecreated" => time(),
    ]);
    echo "GENERATED_IOMAD_TOKEN=" . $tokenVal . PHP_EOL;
} else {
    echo "EXISTING_IOMAD_TOKEN=" . $token->token . PHP_EOL;
}
'

sudo -u www-data "${PHP_BIN}" "${IOMAD_DIR}/admin/cli/purge_caches.php"
echo "IOMAD_VPS_INSTALL_COMPLETE"
