<?php
/**
 * CLI helper: Seeds the YERH Kenyan 2026 Secondary/Senior School and Primary/Junior School
 * Master Blueprint companies (departments + starter courses + starter Holiday Homework Assignments)
 * inside real IOMAD 5.1 (idempotent — safe to re-run).
 *
 * Usage:
 *   sudo -u www-data php /var/www/yerh/deploy/iomad/seed-kenya-school-blueprints.php /var/www/iomad
 */

define('CLI_SCRIPT', true);

$iomadRoot = $argv[1] ?? '/var/www/iomad';
$configFile = rtrim($iomadRoot, '/\\') . '/public/config.php';
if (! is_file($configFile)) {
    fwrite(STDERR, "IOMAD config.php not found at {$configFile}\n");
    exit(1);
}

require_once($configFile);
require_once(rtrim($iomadRoot, '/\\') . '/public/local/yerhschools/classes/blueprint_helper.php');

$report = \local_yerhschools\blueprint_helper::seed_blueprints();
echo "SEEDED_KENYA_SCHOOL_BLUEPRINTS\n";
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
