<?php
namespace local_learningtwin\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\local\request\transform;

/**
 * Privacy API provider — GDPR compliance for local_learningtwin.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('learningtwin_events', [
            'userid'      => 'privacy:metadata:learningtwin_events:userid',
            'eventname'   => 'privacy:metadata:learningtwin_events:eventname',
            'timecreated' => 'privacy:metadata:learningtwin_events:timecreated',
        ], 'privacy:metadata:learningtwin_events');

        $collection->add_database_table('learningtwin_profile', [
            'userid'                 => 'privacy:metadata:learningtwin_profile:userid',
            'skill_vector'           => 'privacy:metadata:learningtwin_profile:skill_vector',
            'confidence_score'       => 'privacy:metadata:learningtwin_profile:confidence_score',
            'risk_score'             => 'privacy:metadata:learningtwin_profile:risk_score',
            'completion_probability' => 'privacy:metadata:learningtwin_profile:completion_probability',
        ], 'privacy:metadata:learningtwin_profile');

        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $list = new contextlist();

        if ($DB->record_exists_select('learningtwin_events', 'userid = :uid', ['uid' => $userid]) ||
            $DB->record_exists('learningtwin_profile', ['userid' => $userid])) {
            $list->add_system_context();
        }

        return $list;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!($context instanceof \context_system)) {
            return;
        }

        $sql = "SELECT DISTINCT userid FROM {learningtwin_events}
                UNION
                SELECT DISTINCT userid FROM {learningtwin_profile}";

        $userlist->add_from_sql('userid', $sql, []);
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int)$contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }

            $profile = $DB->get_record('learningtwin_profile', ['userid' => $userid]);
            if ($profile) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_learningtwin'), 'Profile'],
                    (object)[
                        'twin_score'             => $profile->twin_score,
                        'confidence_score'       => $profile->confidence_score,
                        'risk_score'             => $profile->risk_score,
                        'completion_probability' => $profile->completion_probability,
                        'learning_pattern'       => $profile->learning_pattern,
                        'timecreated'            => transform::datetime((int)$profile->timecreated),
                    ]
                );
            }

            $count = $DB->count_records('learningtwin_events', ['userid' => $userid]);
            if ($count) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_learningtwin'), 'Activity Events'],
                    (object)['total_events_tracked' => $count]
                );
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        if (!($context instanceof \context_system)) {
            return;
        }
        global $DB;

        $tables = [
            'learningtwin_events', 'learningtwin_metrics', 'learningtwin_profile',
            'learningtwin_predictions', 'learningtwin_recommendations',
            'learningtwin_team_cache', 'learningtwin_simulations', 'learningtwin_ai_log',
        ];
        foreach ($tables as $t) {
            $DB->delete_records($t);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!($context instanceof \context_system)) {
                continue;
            }
            self::delete_user_data($userid, $DB);
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!($context instanceof \context_system)) {
            return;
        }
        foreach ($userlist->get_userids() as $uid) {
            self::delete_user_data((int)$uid, $DB);
        }
    }

    private static function delete_user_data(int $userid, \moodle_database $DB): void {
        $tables = [
            'learningtwin_events', 'learningtwin_metrics', 'learningtwin_profile',
            'learningtwin_predictions', 'learningtwin_recommendations', 'learningtwin_simulations',
        ];
        foreach ($tables as $t) {
            $DB->delete_records($t, ['userid' => $userid]);
        }
        $DB->delete_records('learningtwin_team_cache', ['manager_userid' => $userid]);
        $DB->delete_records('learningtwin_team_cache', ['learner_userid'  => $userid]);
    }
}
