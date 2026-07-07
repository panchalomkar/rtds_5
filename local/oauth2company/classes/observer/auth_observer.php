<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Event observer for auth and user events.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oauth2company\observer;

defined('MOODLE_INTERNAL') || die();

use local_oauth2company\company_manager;

/**
 * Listens for login / user-created events and triggers company assignment.
 */
class auth_observer {

    /**
     * Handles \core\event\user_loggedin.
     *
     * Extracts the OAuth2 issuer id from the event's other data when present.
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        $issuerid = self::extract_issuerid($event);
        $manager  = new company_manager();
        $manager->maybe_assign_company((int)$event->objectid, $issuerid, false);
    }

    /**
     * Handles \core\event\user_created.
     *
     * Marks the assignment as "first login" so it always runs even when the
     * only_first_login setting is on.
     */
    public static function user_created(\core\event\user_created $event): void {
        // user_created fires before user_loggedin for new OAuth2 accounts.
        // We pass isnew=true; a second pass from user_loggedin will be skipped
        // by the "already has company" guard.
        $issuerid = self::extract_issuerid($event);
        $manager  = new company_manager();
        $manager->maybe_assign_company((int)$event->objectid, $issuerid, true);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Try to find the OAuth2 issuer id stored in the event's other[] array.
     *
     * Moodle's OAuth2 auth plugin stores the issuer id under the key
     * 'issuerid' in the event's other data since Moodle 3.11+.
     *
     * @param \core\event\base $event
     * @return int|null
     */
    private static function extract_issuerid(\core\event\base $event): ?int {
        $other = $event->other;

        if (!empty($other['issuerid'])) {
            return (int)$other['issuerid'];
        }

        // Moodle 4.3+ may store it under a different key — check both.
        if (!empty($other['oauth2issuerid'])) {
            return (int)$other['oauth2issuerid'];
        }

        // Last-resort: inspect the user record's auth-linked identity.
        return self::issuerid_from_user((int)$event->objectid);
    }

    /**
     * Retrieve the issuer id from the user_info or linked login table.
     *
     * Falls back to NULL when not determinable (user may have multiple linked
     * accounts; we return the first found).
     */
    private static function issuerid_from_user(int $userid): ?int {
        global $DB;

        // auth_oauth2_linked_login table exists since Moodle 3.3.
        if ($DB->get_manager()->table_exists('auth_oauth2_linked_login')) {
            $row = $DB->get_record(
                'auth_oauth2_linked_login',
                ['userid' => $userid],
                'issuerid',
                IGNORE_MULTIPLE
            );
            if ($row) {
                return (int)$row->issuerid;
            }
        }

        return null;
    }
}
