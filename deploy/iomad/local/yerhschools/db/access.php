<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/yerhschools:importstudents' => [
        'riskbitmask' => RISK_SPAM | RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],
];
