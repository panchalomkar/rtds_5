<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Plugin settings.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_oauth2company',
        get_string('pluginname', 'local_oauth2company')
    );

    $ADMIN->add('localplugins', $settings);

    // Enable/disable the plugin.
    $settings->add(new admin_setting_configcheckbox(
        'local_oauth2company/enabled',
        get_string('setting_enabled', 'local_oauth2company'),
        get_string('setting_enabled_desc', 'local_oauth2company'),
        1
    ));

    // Default company ID to assign.
    $settings->add(new admin_setting_configtext(
        'local_oauth2company/default_company_id',
        get_string('setting_default_company_id', 'local_oauth2company'),
        get_string('setting_default_company_id_desc', 'local_oauth2company'),
        '-2',
        PARAM_RAW
    ));

    // Allowed OAuth2 issuer IDs (comma-separated; empty = all).
    $settings->add(new admin_setting_configtext(
        'local_oauth2company/allowed_issuers',
        get_string('setting_allowed_issuers', 'local_oauth2company'),
        get_string('setting_allowed_issuers_desc', 'local_oauth2company'),
        '',
        PARAM_RAW
    ));

    // Only assign on first login.
    $settings->add(new admin_setting_configcheckbox(
        'local_oauth2company/only_first_login',
        get_string('setting_only_first_login', 'local_oauth2company'),
        get_string('setting_only_first_login_desc', 'local_oauth2company'),
        1
    ));

    // Mapping: issuer ID → company ID (JSON).
    $settings->add(new admin_setting_configtextarea(
        'local_oauth2company/issuer_company_map',
        get_string('setting_issuer_company_map', 'local_oauth2company'),
        get_string('setting_issuer_company_map_desc', 'local_oauth2company'),
        '',
        PARAM_RAW
    ));

    // Log assignments.
    $settings->add(new admin_setting_configcheckbox(
        'local_oauth2company/log_assignments',
        get_string('setting_log_assignments', 'local_oauth2company'),
        get_string('setting_log_assignments_desc', 'local_oauth2company'),
        1
    ));
}
