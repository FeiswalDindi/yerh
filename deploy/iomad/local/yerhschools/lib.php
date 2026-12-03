<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Expose "Import Students (Adm No & Parent Phone)" in navigation for Principals / Company Managers.
 */
function local_yerhschools_extend_navigation(global_navigation $nav): void
{
    global $DB, $USER, $SESSION;

    if (! isloggedin() || isguestuser()) {
        return;
    }

    $companyId = ! empty($SESSION->currenteditingcompany) ? (int) $SESSION->currenteditingcompany : 0;
    $isManager = is_siteadmin()
        || ($companyId > 0 && $DB->record_exists_select(
            'local_iomad_company_users',
            'companyid = :cid AND userid = :uid AND managertype > 0',
            ['cid' => $companyId, 'uid' => (int) $USER->id]
        ));

    if (! $isManager) {
        return;
    }

    $node = $nav->add(
        get_string('importstudents', 'local_yerhschools'),
        new moodle_url('/local/yerhschools/import_students.php'),
        navigation_node::TYPE_CUSTOM,
        null,
        'local_yerhschools_import'
    );
    $node->showinflatnavigation = true;
}
