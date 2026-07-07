<?php
defined('MOODLE_INTERNAL') || die();

$definitions = [
    'dashboard' => [
        'mode' => cache_store::MODE_APPLICATION,
        'ttl'  => 300,
        'staticacceleration'     => false,
        'staticaccelerationsize' => 0,
    ],
    'team' => [
        'mode' => cache_store::MODE_APPLICATION,
        'ttl'  => 3600,
    ],
];
