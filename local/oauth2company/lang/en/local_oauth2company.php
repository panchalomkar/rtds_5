<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * English language strings.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Plugin name.
$string['pluginname'] = 'OAuth2 Auto Company Assignment';

// Settings.
$string['setting_enabled']                  = 'Enable plugin';
$string['setting_enabled_desc']             = 'When enabled, users who log in via OAuth2 will be automatically assigned to the configured company.';

$string['setting_default_company_id']       = 'Default company ID';
$string['setting_default_company_id_desc']  = 'The IOMAD company ID to assign OAuth2 users to. Use -2 (or any numeric ID) that matches your IOMAD setup. This value is used when no issuer-specific mapping applies.';

$string['setting_allowed_issuers']          = 'Allowed OAuth2 issuer IDs';
$string['setting_allowed_issuers_desc']     = 'Comma-separated list of OAuth2 issuer IDs. Leave empty to allow all issuers. Example: 1,3,7';

$string['setting_only_first_login']         = 'Assign on first login only';
$string['setting_only_first_login_desc']    = 'When enabled, company assignment is only performed if the user is not already a member of any IOMAD company.';

$string['setting_issuer_company_map']       = 'Issuer → Company mapping (JSON)';
$string['setting_issuer_company_map_desc']  = 'Optional JSON map of OAuth2 issuer ID to IOMAD company ID. Example: {"1": 5, "2": 12}. If an issuer matches, its mapped company ID overrides the default.';

$string['setting_log_assignments']          = 'Log assignments';
$string['setting_log_assignments_desc']     = 'Store a log record each time an assignment is attempted (requires plugin table to be installed).';

// Report page.
$string['report_title']      = 'OAuth2 Company Assignment Log';
$string['report_notable']    = 'The log table does not exist yet. Run admin/cli/upgrade.php or visit Site Administration → Notifications to install the plugin database tables.';
$string['report_nologs']     = 'No assignment log records found.';
$string['report_col_time']   = 'Time';
$string['report_col_user']   = 'User';
$string['report_col_company']= 'Company ID';
$string['report_col_issuer'] = 'Issuer ID';
$string['report_col_action'] = 'Action';
$string['report_col_details']= 'Details';

// Privacy API.
$string['privacy:metadata:local_oauth2company_log']              = 'Stores a log of automatic company assignments triggered by OAuth2 logins.';
$string['privacy:metadata:local_oauth2company_log:userid']       = 'The ID of the Moodle user who was assigned.';
$string['privacy:metadata:local_oauth2company_log:companyid']    = 'The IOMAD company ID the user was assigned to.';
$string['privacy:metadata:local_oauth2company_log:issuerid']     = 'The OAuth2 issuer ID used for the login.';
$string['privacy:metadata:local_oauth2company_log:action']       = 'The result of the assignment attempt (assigned / skipped / error).';
$string['privacy:metadata:local_oauth2company_log:timecreated']  = 'The timestamp of the log entry.';
$string['privacy:metadata:local_oauth2company_log:details']      = 'Additional diagnostic details about the assignment.';
