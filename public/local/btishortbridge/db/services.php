<?php
defined('MOODLE_INTERNAL') || die();
$functions = [
    'local_btishortbridge_get_intake' => [
        'classname' => 'local_btishortbridge\\external\\get_intake',
        'description' => 'Read intake delivery model and short-course price configuration.',
        'type' => 'read',
        'capabilities' => 'local/btishortbridge:read',
    ],
];
$services = [
    'BTI short-course website bridge' => [
        'functions' => ['local_btishortbridge_get_intake'],
        'restrictedusers' => 1,
        'enabled' => 1,
    ],
];
