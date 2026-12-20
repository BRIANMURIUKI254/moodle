<?php
defined('MOODLE_INTERNAL') || die();
$capabilities = [
    'local/btishortbridge:read' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];
