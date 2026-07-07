<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Admin page: assignment log viewer.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/tablelib.php');

require_login();
require_capability('moodle/site:config', context_system::instance());

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oauth2company/report.php'));
$PAGE->set_title(get_string('report_title', 'local_oauth2company'));
$PAGE->set_heading(get_string('report_title', 'local_oauth2company'));
$PAGE->set_pagelayout('admin');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report_title', 'local_oauth2company'));

if (!$DB->get_manager()->table_exists('local_oauth2company_log')) {
    echo $OUTPUT->notification(get_string('report_notable', 'local_oauth2company'), 'warning');
    echo $OUTPUT->footer();
    exit;
}

// Build a simple flexible table.
$table = new flexible_table('local-oauth2company-log');
$table->define_columns(['timecreated', 'userid', 'companyid', 'issuerid', 'action', 'details']);
$table->define_headers([
    get_string('report_col_time',      'local_oauth2company'),
    get_string('report_col_user',      'local_oauth2company'),
    get_string('report_col_company',   'local_oauth2company'),
    get_string('report_col_issuer',    'local_oauth2company'),
    get_string('report_col_action',    'local_oauth2company'),
    get_string('report_col_details',   'local_oauth2company'),
]);
$table->define_baseurl($PAGE->url);
$table->set_attribute('class', 'generaltable');
$table->sortable(true, 'timecreated', SORT_DESC);
$table->no_sorting('details');
$table->setup();

$sort  = $table->get_sql_sort();
$rows  = $DB->get_records('local_oauth2company_log', null, $sort ?: 'timecreated DESC');

if (empty($rows)) {
    echo $OUTPUT->notification(get_string('report_nologs', 'local_oauth2company'), 'info');
} else {
    foreach ($rows as $row) {
        $user    = $DB->get_record('user', ['id' => $row->userid], 'id,firstname,lastname,email', IGNORE_MISSING);
        $uname   = $user ? fullname($user) . ' (' . $user->email . ')' : '#' . $row->userid;
        $ulink   = $user ? html_writer::link(new moodle_url('/user/profile.php', ['id' => $user->id]), $uname) : $uname;
        $time    = userdate($row->timecreated);
        $action  = $row->action;

        $table->add_data([
            $time,
            $ulink,
            $row->companyid,
            $row->issuerid ?? '-',
            $action,
            s($row->details ?? ''),
        ]);
    }
    $table->finish_output();
}

echo $OUTPUT->footer();
