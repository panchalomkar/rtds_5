<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Privacy provider — GDPR compliance.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oauth2company\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\context;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for local_oauth2company.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    // -----------------------------------------------------------------------
    // Metadata
    // -----------------------------------------------------------------------

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_oauth2company_log',
            [
                'userid'      => 'privacy:metadata:local_oauth2company_log:userid',
                'companyid'   => 'privacy:metadata:local_oauth2company_log:companyid',
                'issuerid'    => 'privacy:metadata:local_oauth2company_log:issuerid',
                'action'      => 'privacy:metadata:local_oauth2company_log:action',
                'timecreated' => 'privacy:metadata:local_oauth2company_log:timecreated',
                'details'     => 'privacy:metadata:local_oauth2company_log:details',
            ],
            'privacy:metadata:local_oauth2company_log'
        );
        return $collection;
    }

    // -----------------------------------------------------------------------
    // Context list
    // -----------------------------------------------------------------------

    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_system_context();
        return $contextlist;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_system) {
            return;
        }
        $sql = 'SELECT userid FROM {local_oauth2company_log} GROUP BY userid';
        $userlist->add_from_sql('userid', $sql, []);
    }

    // -----------------------------------------------------------------------
    // Export
    // -----------------------------------------------------------------------

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (empty($contextlist->count())) {
            return;
        }

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_system) {
                continue;
            }
            $rows = $DB->get_records('local_oauth2company_log', ['userid' => $contextlist->get_user()->id]);
            foreach ($rows as $row) {
                $row->timecreated = transform::datetime($row->timecreated);
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_oauth2company')],
                    $row
                );
            }
        }
    }

    // -----------------------------------------------------------------------
    // Delete
    // -----------------------------------------------------------------------

    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->delete_records('local_oauth2company_log');
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $DB->delete_records('local_oauth2company_log', ['userid' => $contextlist->get_user()->id]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_system) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_oauth2company_log', "userid $insql", $params);
    }
}
