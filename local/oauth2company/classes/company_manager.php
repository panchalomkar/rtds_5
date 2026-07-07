<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Company assignment manager.
 *
 * @package    local_oauth2company
 * @copyright  2024 Your Organization
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oauth2company;

defined('MOODLE_INTERNAL') || die();

/**
 * Handles all company-assignment logic.
 */
class company_manager {

    /** @var \stdClass Plugin config object */
    private \stdClass $config;

    public function __construct() {
        $this->config = get_config('local_oauth2company');
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Attempt to assign a company to a user after an OAuth2 login.
     *
     * @param int      $userid    Moodle user id.
     * @param int|null $issuerid  OAuth2 issuer id (null when not available).
     * @param bool     $isnew     True when the account was just created.
     * @return void
     */
    public function maybe_assign_company(int $userid, ?int $issuerid, bool $isnew = false): void {
        if (empty($this->config->enabled)) {
            return;
        }

        $user = \core_user::get_user($userid, '*', MUST_EXIST);

        // Verify the user actually authenticated via OAuth2.
        if (!$this->is_oauth2_user($user)) {
            return;
        }

        // Issuer filter.
        if (!$this->issuer_is_allowed($issuerid)) {
            return;
        }

        // Determine target company id.
        $companyid = $this->resolve_company_id($issuerid);
        if ($companyid === null) {
            $this->write_log($userid, 0, $issuerid, 'skipped', 'No company id configured.');
            return;
        }

        // Only-first-login guard.
        if (!empty($this->config->only_first_login) && !$isnew) {
            if ($this->user_has_company($userid)) {
                $this->write_log($userid, $companyid, $issuerid, 'skipped', 'User already has a company assignment.');
                return;
            }
        }

        // Perform assignment.
        $this->assign_user_to_company($userid, $companyid, $issuerid);
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * True when the user's auth method is oauth2.
     */
    private function is_oauth2_user(\stdClass $user): bool {
        return $user->auth === 'oauth2';
    }

    /**
     * Check whether the given issuer id is in the allowed list (empty = all).
     */
    private function issuer_is_allowed(?int $issuerid): bool {
        $raw = trim($this->config->allowed_issuers ?? '');
        if ($raw === '') {
            return true; // All issuers allowed.
        }
        if ($issuerid === null) {
            return false;
        }
        $allowed = array_map('intval', array_filter(array_map('trim', explode(',', $raw))));
        return in_array($issuerid, $allowed, true);
    }

    /**
     * Resolve the company id to use: issuer-specific map first, then default.
     */
    private function resolve_company_id(?int $issuerid): ?int {
        // Try issuer → company map (stored as JSON: {"1": 5, "2": 12}).
        if ($issuerid !== null) {
            $mapraw = trim($this->config->issuer_company_map ?? '');
            if ($mapraw !== '') {
                $map = @json_decode($mapraw, true);
                if (is_array($map) && isset($map[(string)$issuerid])) {
                    return (int)$map[(string)$issuerid];
                }
            }
        }

        // Fall back to default.
        $default = trim($this->config->default_company_id ?? '');
        if ($default === '') {
            return null;
        }
        return (int)$default;
    }

    /**
     * True when the user already belongs to at least one IOMAD company.
     */
    private function user_has_company(int $userid): bool {
        global $DB;

        // IOMAD stores memberships in company_users.
        if ($DB->get_manager()->table_exists('company_users')) {
            return $DB->record_exists('company_users', ['userid' => $userid]);
        }
        return false;
    }

    /**
     * Assign the user to a company.
     *
     * Strategy (tried in order):
     *  1. company::add_user_to_company()        — IOMAD 3.x / 4.x class-based API
     *  2. iomad::assign_user_to_company()       — older static iomad class (some builds)
     *  3. Direct INSERT into company_users      — universal fallback
     */
    private function assign_user_to_company(int $userid, int $companyid, ?int $issuerid): void {
        global $CFG, $DB;

        try {
            // Validate company exists first.
            if (!$DB->record_exists('company', ['id' => $companyid])) {
                $this->write_log($userid, $companyid, $issuerid, 'error',
                    "Company ID $companyid does not exist in the company table.");
                return;
            }

            // ----------------------------------------------------------------
            // Strategy 1: company class (IOMAD 4.x standard)
            // File: local/iomad/lib/company.php  class company
            // ----------------------------------------------------------------
            $companyclass = $CFG->dirroot . '/local/iomad/lib/company.php';
            if (file_exists($companyclass)) {
                require_once($companyclass);
                if (class_exists('company') && method_exists('company', 'add_user_to_company')) {
                    $company = new \company($companyid);
                    $company->add_user_to_company($userid);
                    $this->write_log($userid, $companyid, $issuerid, 'assigned',
                        'Assigned via company::add_user_to_company().');
                    return;
                }
            }

            // ----------------------------------------------------------------
            // Strategy 2: iomad static class (older IOMAD builds)
            // File: local/iomad/lib/iomad.php  class iomad
            // ----------------------------------------------------------------
            $iomadlib = $CFG->dirroot . '/local/iomad/lib/iomad.php';
            if (file_exists($iomadlib)) {
                require_once($iomadlib);

                // Try known method signatures.
                if (class_exists('iomad')) {
                    if (method_exists('iomad', 'assign_user_to_company')) {
                        \iomad::assign_user_to_company($companyid, $userid);
                        $this->write_log($userid, $companyid, $issuerid, 'assigned',
                            'Assigned via iomad::assign_user_to_company().');
                        return;
                    }
                    if (method_exists('iomad', 'add_user_to_company')) {
                        \iomad::add_user_to_company($companyid, $userid);
                        $this->write_log($userid, $companyid, $issuerid, 'assigned',
                            'Assigned via iomad::add_user_to_company().');
                        return;
                    }
                }
            }

            // ----------------------------------------------------------------
            // Strategy 3: Direct DB insert — works on ALL IOMAD versions
            // ----------------------------------------------------------------
            $this->direct_db_assign($userid, $companyid, $issuerid);

        } catch (\Throwable $e) {
            // If IOMAD API failed, try direct DB before giving up.
            try {
                $this->direct_db_assign($userid, $companyid, $issuerid,
                    'IOMAD API failed (' . $e->getMessage() . '), used direct DB.');
            } catch (\Throwable $e2) {
                $this->write_log($userid, $companyid, $issuerid, 'error',
                    'All strategies failed. Last error: ' . $e2->getMessage());
                debugging('local_oauth2company: ' . $e2->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Insert directly into company_users — universal fallback.
     */
    private function direct_db_assign(int $userid, int $companyid, ?int $issuerid, string $note = ''): void {
        global $DB;

        if (!$DB->get_manager()->table_exists('company_users')) {
            $this->write_log($userid, $companyid, $issuerid, 'error',
                'company_users table does not exist. Is IOMAD installed?');
            return;
        }

        $existing = $DB->get_record('company_users', [
            'userid'    => $userid,
            'companyid' => $companyid,
        ]);

        if ($existing) {
            $this->write_log($userid, $companyid, $issuerid, 'skipped',
                'User already in company_users table.');
            return;
        }

        $record              = new \stdClass();
        $record->userid      = $userid;
        $record->companyid   = $companyid;
        $record->managertype = 0;
        $record->educator    = 0;
        $record->suspended   = 0;

        // department field exists in some IOMAD versions.
        if ($DB->get_manager()->field_exists('company_users', 'departmentid')) {
            $record->departmentid = 0;
        }

        $DB->insert_record('company_users', $record);

        $msg = 'Assigned via direct DB insert into company_users.';
        if ($note) {
            $msg .= ' Note: ' . $note;
        }
        $this->write_log($userid, $companyid, $issuerid, 'assigned', $msg);
    }

    /**
     * Write a log record (if logging is enabled and table exists).
     */
    private function write_log(int $userid, int $companyid, ?int $issuerid, string $action, string $details = ''): void {
        global $DB;

        if (empty($this->config->log_assignments)) {
            return;
        }
        if (!$DB->get_manager()->table_exists('local_oauth2company_log')) {
            return;
        }

        $record = new \stdClass();
        $record->userid      = $userid;
        $record->companyid   = $companyid;
        $record->issuerid    = $issuerid;
        $record->action      = $action;
        $record->timecreated = time();
        $record->details     = $details;

        try {
            $DB->insert_record('local_oauth2company_log', $record);
        } catch (\dml_exception $e) {
            debugging('local_oauth2company: could not write log — ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
