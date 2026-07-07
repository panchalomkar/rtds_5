<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Event observers registration.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Fired on every successful login — works for OAuth2 SSO flows.
    [
        'eventname'   => '\core\event\user_loggedin',
        'callback'    => '\local_oauth2company\observer\auth_observer::user_loggedin',
        'priority'    => 100,
        'internal'    => false,
    ],
    // Fired when a brand-new account is created (covers OAuth2 first-time provisioning).
    [
        'eventname'   => '\core\event\user_created',
        'callback'    => '\local_oauth2company\observer\auth_observer::user_created',
        'priority'    => 100,
        'internal'    => false,
    ],
];
