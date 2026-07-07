<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * RAP Mobile API — Complete External Library
 * All functions for mobile app screens
 * Created by Omkar
 *
 * @package    local_rapmobile
 * @copyright  2024 RAP Tech Solutions
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir  . '/externallib.php');
require_once($CFG->dirroot . '/enrol/externallib.php');
require_once($CFG->dirroot . '/local/mydashboard/lib.php'); // reuse existing lib.php
require_once($CFG->dirroot . '/grade/querylib.php');
require_once($CFG->libdir  . '/gradelib.php');

class local_rapmobile_external extends external_api {

public static function get_user_courses_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_user_courses($userid) {
        global $CFG;

        $wstoken = optional_param('wstoken', '', PARAM_ALPHANUM);

        // Call core function
        $courses = core_enrol_external::get_users_courses($userid);

        // Fix courseimage URL in each course
        foreach ($courses as &$course) {
            if (!empty($course['courseimage'])) {
                $course['courseimage'] = str_replace(
                    $CFG->wwwroot . '/pluginfile.php',
                    $CFG->wwwroot . '/webservice/pluginfile.php',
                    $course['courseimage']
                ) . '?token=' . $wstoken;
            }
        }

        return $courses;
    }

    public static function get_user_courses_returns() {
        return core_enrol_external::get_users_courses_returns();
    }
    // =========================================================
    // ░░ AUTH & USER ░░
    // =========================================================

    // ----- get_user_profile -----
    public static function get_user_profile_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_user_profile($userid) {
        global $DB, $CFG;
        $params = self::validate_parameters(self::get_user_profile_parameters(), ['userid' => $userid]);
        $user   = $DB->get_record('user', ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);
        $ctx    = context_user::instance($user->id);
        return [
            'userid'       => (int)$user->id,
            'username'     => $user->username,
            'fullname'     => fullname($user),
            'firstname'    => $user->firstname,
            'lastname'     => $user->lastname,
            'email'        => $user->email,
            'phone'        => $user->phone1 ?? '',
            'department'   => $user->department ?? '',
            'designation'  => $user->institution ?? '',
           'profileimage' => $CFG->wwwroot . "/webservice/pluginfile.php/{$ctx->id}/user/icon/f1?token=" . $params['wstoken'],
            'lastlogin'    => (int)$user->lastlogin,
        ];
    }

    public static function get_user_profile_returns() {
        return new external_single_structure([
            'userid'       => new external_value(PARAM_INT,   'User ID'),
            'username'     => new external_value(PARAM_TEXT,  'Username'),
            'fullname'     => new external_value(PARAM_TEXT,  'Full name'),
            'firstname'    => new external_value(PARAM_TEXT,  'First name'),
            'lastname'     => new external_value(PARAM_TEXT,  'Last name'),
            'email'        => new external_value(PARAM_EMAIL, 'Email'),
            'phone'        => new external_value(PARAM_TEXT,  'Phone'),
            'department'   => new external_value(PARAM_TEXT,  'Department'),
            'designation'  => new external_value(PARAM_TEXT,  'Designation'),
            'profileimage' => new external_value(PARAM_RAW,   'Profile image URL'),
            'lastlogin'    => new external_value(PARAM_INT,   'Last login timestamp'),
        ]);
    }

    // ----- change_password -----
    public static function change_password_parameters() {
        return new external_function_parameters([
            'userid'          => new external_value(PARAM_INT,  'User ID'),
            'newpassword'     => new external_value(PARAM_TEXT, 'New password'),
            'confirmpassword' => new external_value(PARAM_TEXT, 'Confirm password'),
        ]);
    }

    public static function change_password($userid, $newpassword, $confirmpassword) {
        global $DB;
        $params = self::validate_parameters(self::change_password_parameters(),
            ['userid' => $userid, 'newpassword' => $newpassword, 'confirmpassword' => $confirmpassword]);

        if ($params['newpassword'] !== $params['confirmpassword']) {
            return ['status' => '0', 'message' => 'Passwords do not match'];
        }
        $user = $DB->get_record('user', ['id' => $params['userid'], 'deleted' => 0, 'suspended' => 0]);
        if (!$user) {
            return ['status' => '0', 'message' => 'Invalid user'];
        }
        $upd           = new stdClass();
        $upd->id       = $user->id;
        $upd->password = hash_internal_user_password($params['newpassword']);
        $DB->update_record('user', $upd);
        return ['status' => '1', 'message' => 'Password changed successfully'];
    }

    public static function change_password_returns() {
        return new external_single_structure([
            'status'  => new external_value(PARAM_TEXT, '1=success 0=fail'),
            'message' => new external_value(PARAM_TEXT, 'Result message'),
        ]);
    }

    // =========================================================
    // ░░ DASHBOARD ░░
    // =========================================================

    // ----- get_dashboard -----
    public static function get_dashboard_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_dashboard($userid) {
        global $CFG;
        $params  = self::validate_parameters(self::get_dashboard_parameters(), ['userid' => $userid]);
        $courses = enrol_get_users_courses($params['userid'], true);
        $now     = time();
        $week    = $now + (7  * 86400);
        $month   = $now + (30 * 86400);

        $past_due  = 0;
        $due_soon  = 0;
        $due_later = 0;

        foreach ($courses as $c) {
            if ($c->enddate > 0) {
                if ($c->enddate < $now)         $past_due++;
                elseif ($c->enddate <= $week)   $due_soon++;
                elseif ($c->enddate <= $month)  $due_later++;
            }
        }

        return [
            'userid'           => (int)$params['userid'],
            'past_due_count'   => $past_due,
            'due_soon_count'   => $due_soon,
            'due_later_count'  => $due_later,
            'total_enrolled'   => count($courses),
        ];
    }

    public static function get_dashboard_returns() {
        return new external_single_structure([
            'userid'          => new external_value(PARAM_INT, 'User ID'),
            'past_due_count'  => new external_value(PARAM_INT, 'Past due (red card)'),
            'due_soon_count'  => new external_value(PARAM_INT, 'Due soon within 7 days (blue card)'),
            'due_later_count' => new external_value(PARAM_INT, 'Due later within 30 days (dark card)'),
            'total_enrolled'  => new external_value(PARAM_INT, 'Total enrolled courses'),
        ]);
    }

    // =========================================================
    // ░░ LEARNING — COURSES ░░
    // =========================================================

    // ----- get_my_courses -----
    public static function get_my_courses_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_my_courses($userid) {
        global $DB, $CFG;
        $params  = self::validate_parameters(self::get_my_courses_parameters(), ['userid' => $userid]);
        $courses = enrol_get_users_courses($params['userid'], true);
        $output  = [];

        foreach ($courses as $c) {
            $progress = \core_completion\progress::get_course_progress_percentage($c, $params['userid']);
            $output[] = [
                'id'          => (int)$c->id,
                'fullname'    => $c->fullname,
                'shortname'   => $c->shortname,
                'progress'    => (int)round($progress ?? 0),
                'enddate'     => (int)($c->enddate ?? 0),
                'startdate'   => (int)($c->startdate ?? 0),
                'courseimage' => self::get_course_image($c),
                'category'    => (int)$c->category,
            ];
        }

        return ['courses' => $output, 'total' => count($output)];
    }

    public static function get_my_courses_returns() {
        return new external_single_structure([
            'courses' => new external_multiple_structure(
                new external_single_structure([
                    'id'          => new external_value(PARAM_INT,  'Course ID'),
                    'fullname'    => new external_value(PARAM_TEXT, 'Course full name'),
                    'shortname'   => new external_value(PARAM_TEXT, 'Course short name'),
                    'progress'    => new external_value(PARAM_INT,  'Progress 0-100'),
                    'enddate'     => new external_value(PARAM_INT,  'Due date unix timestamp'),
                    'startdate'   => new external_value(PARAM_INT,  'Start date unix timestamp'),
                    'courseimage' => new external_value(PARAM_RAW,  'Course thumbnail URL'),
                    'category'    => new external_value(PARAM_INT,  'Category ID'),
                ])
            ),
            'total' => new external_value(PARAM_INT, 'Total courses'),
        ]);
    }

    // ----- get_inprogress_courses -----
    public static function get_inprogress_courses_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_inprogress_courses($userid) {
        global $DB, $CFG;
        $params  = self::validate_parameters(self::get_inprogress_courses_parameters(), ['userid' => $userid]);
        $courses = enrol_get_users_courses($params['userid'], true);
        $output  = [];

        foreach ($courses as $c) {
            $progress = (int)round(\core_completion\progress::get_course_progress_percentage($c, $params['userid']) ?? 0);
            // In-progress = started but not completed
            if ($progress > 0 && $progress < 100) {
                $output[] = [
                    'id'          => (int)$c->id,
                    'fullname'    => $c->fullname,
                    'shortname'   => $c->shortname,
                    'progress'    => $progress,
                    'enddate'     => (int)($c->enddate ?? 0),
                    'courseimage' => self::get_course_image($c),
                ];
            }
        }

        return ['courses' => $output, 'total' => count($output)];
    }

    public static function get_inprogress_courses_returns() {
        return new external_single_structure([
            'courses' => new external_multiple_structure(
                new external_single_structure([
                    'id'          => new external_value(PARAM_INT,  'Course ID'),
                    'fullname'    => new external_value(PARAM_TEXT, 'Course name'),
                    'shortname'   => new external_value(PARAM_TEXT, 'Short name'),
                    'progress'    => new external_value(PARAM_INT,  'Progress %'),
                    'enddate'     => new external_value(PARAM_INT,  'Due date'),
                    'courseimage' => new external_value(PARAM_RAW,  'Thumbnail URL'),
                ])
            ),
            'total' => new external_value(PARAM_INT, 'Total in-progress courses'),
        ]);
    }

    // ----- get_course_activities -----
    public static function get_course_activities_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_course_activities($userid) {
        global $DB;
        $params  = self::validate_parameters(self::get_course_activities_parameters(), ['userid' => $userid]);
        $courses = enrol_get_users_courses($params['userid'], true);

        $total_activities = 0;
        $completed        = 0;

        foreach ($courses as $course) {
            try {
                $info = new \completion_info($course);
                if (!$info->is_enabled()) continue;
                $activities = $info->get_activities();
                foreach ($activities as $cm) {
                    $total_activities++;
                    $data = $info->get_data($cm, false, $params['userid']);
                    if ($data->completionstate == COMPLETION_COMPLETE ||
                        $data->completionstate == COMPLETION_COMPLETE_PASS) {
                        $completed++;
                    }
                }
            } catch (Exception $e) {
                continue;
            }
        }

        return [
            'userid'            => (int)$params['userid'],
            'total_activities'  => $total_activities,
            'completed'         => $completed,
            'incomplete'        => max(0, $total_activities - $completed),
        ];
    }

    public static function get_course_activities_returns() {
        return new external_single_structure([
            'userid'           => new external_value(PARAM_INT, 'User ID'),
            'total_activities' => new external_value(PARAM_INT, 'Total activity count → top left card (6)'),
            'completed'        => new external_value(PARAM_INT, 'Completed activities → top right card (0)'),
            'incomplete'       => new external_value(PARAM_INT, 'Remaining activities'),
        ]);
    }

    // ----- search_courses -----
    public static function search_courses_parameters() {
        return new external_function_parameters([
            'userid'  => new external_value(PARAM_INT,  'User ID'),
            'keyword' => new external_value(PARAM_TEXT, 'Search keyword'),
        ]);
    }

    public static function search_courses($userid, $keyword) {
        global $DB;
        $params  = self::validate_parameters(self::search_courses_parameters(),
            ['userid' => $userid, 'keyword' => $keyword]);

        $enrolled = enrol_get_users_courses($params['userid'], true);
        $kw       = strtolower(trim($params['keyword']));
        $output   = [];

        foreach ($enrolled as $c) {
            if (str_contains(strtolower($c->fullname), $kw) ||
                str_contains(strtolower($c->shortname), $kw)) {
                $progress = (int)round(\core_completion\progress::get_course_progress_percentage($c, $params['userid']) ?? 0);
                $output[] = [
                    'id'          => (int)$c->id,
                    'fullname'    => $c->fullname,
                    'shortname'   => $c->shortname,
                    'progress'    => $progress,
                    'enddate'     => (int)($c->enddate ?? 0),
                    'courseimage' => self::get_course_image($c),
                ];
            }
        }

        return ['courses' => $output, 'total' => count($output), 'keyword' => $params['keyword']];
    }

    public static function search_courses_returns() {
        return new external_single_structure([
            'courses' => new external_multiple_structure(
                new external_single_structure([
                    'id'          => new external_value(PARAM_INT,  'Course ID'),
                    'fullname'    => new external_value(PARAM_TEXT, 'Full name'),
                    'shortname'   => new external_value(PARAM_TEXT, 'Short name'),
                    'progress'    => new external_value(PARAM_INT,  'Progress %'),
                    'enddate'     => new external_value(PARAM_INT,  'Due date'),
                    'courseimage' => new external_value(PARAM_RAW,  'Thumbnail'),
                ])
            ),
            'total'   => new external_value(PARAM_INT,  'Results count'),
            'keyword' => new external_value(PARAM_TEXT, 'Search keyword used'),
        ]);
    }

    // =========================================================
    // ░░ ILT SESSIONS ░░
    // =========================================================

    // ----- get_ilt_sessions -----
    public static function get_ilt_sessions_parameters() {
        return new external_function_parameters([
            'userid'   => new external_value(PARAM_INT, 'User ID'),
            'upcoming' => new external_value(PARAM_INT, '1=upcoming only, 0=all', VALUE_DEFAULT, 1),
        ]);
    }

    public static function get_ilt_sessions($userid, $upcoming = 1) {
        global $DB, $CFG;
        $params  = self::validate_parameters(self::get_ilt_sessions_parameters(),
            ['userid' => $userid, 'upcoming' => $upcoming]);

        $enrolled = enrol_get_users_courses($params['userid'], true);
        if (empty($enrolled)) return ['sessions' => [], 'total' => 0];

        $course_ids = array_keys($enrolled);
        list($in_sql, $in_params) = $DB->get_in_or_equal($course_ids);

        $now         = time();
        $time_filter = $params['upcoming'] ? "AND s.timestart >= $now" : '';

        // Try to detect ILT sessions table
        $sessions_table = self::detect_table(['ilt_sessions', 'ilt_session', 'ilt_dates']);
        $ilt_table      = self::detect_table(['ilt']);
        $signup_table   = self::detect_table(['ilt_signups', 'ilt_signup', 'ilt_attendance', 'ilt_bookings']);

        if (!$sessions_table || !$ilt_table) {
            // Fallback: return ILT activities from course_modules
            return self::get_ilt_from_course_modules($enrolled, $params['userid'], $params['upcoming']);
        }

        $sql = "SELECT s.*, i.course AS courseid, i.name AS iltname,
                       c.fullname AS coursefullname,
                       cm.id AS cmid
                FROM {{$sessions_table}} s
                JOIN {{$ilt_table}} i  ON i.id = s.iltid
                JOIN {course} c        ON c.id = i.course
                JOIN {course_modules} cm ON cm.instance = i.id
                JOIN {modules} m       ON m.id = cm.module AND m.name = 'ilt'
                WHERE i.course $in_sql
                $time_filter
                ORDER BY s.timestart ASC";

        $records = $DB->get_records_sql($sql, $in_params);
        $output  = [];

        foreach ($records as $row) {
            $signed_up = false;
            if ($signup_table) {
                $signed_up = $DB->record_exists($signup_table, [
                    'userid'    => $params['userid'],
                    'sessionid' => $row->id,
                ]);
            }

            // Get instructor name
            $instructor = $row->instructor ?? '';
            if (!$instructor && !empty($row->instructorid)) {
                $inst = $DB->get_record('user', ['id' => $row->instructorid]);
                $instructor = $inst ? fullname($inst) : '';
            }

            $output[] = [
                'session_id'   => (int)$row->id,
                'ilt_id'       => (int)($row->iltid ?? 0),
                'cmid'         => (int)($row->cmid ?? 0),
                'name'         => (string)($row->sessionname ?? $row->name ?? $row->iltname ?? 'ILT Session'),
                'course_id'    => (int)($row->courseid ?? 0),
                'course_name'  => (string)($row->coursefullname ?? ''),
                'timestart'    => (int)($row->timestart ?? 0),
                'timefinish'   => (int)($row->timefinish ?? 0),
                'instructor'   => (string)$instructor,
                'location'     => (string)($row->location ?? $row->venue ?? ''),
                'capacity'     => (int)($row->capacity ?? $row->maxattendees ?? 0),
                'booked'       => (int)($row->booked ?? $row->signupcount ?? 0),
                'status'       => (string)($row->status ?? 'open'),
                'mode'         => (string)($row->sessiontype ?? $row->deliverymode ?? 'Online'),
                'description'  => strip_tags($row->details ?? $row->description ?? ''),
                'joinurl'      => (string)($row->joinurl ?? $row->meetingurl ?? ''),
                'is_signed_up' => $signed_up,
                'bookingopen'  => true,
                'view_url'     => $CFG->wwwroot . '/mod/ilt/view.php?id=' . ($row->cmid ?? 0),
            ];
        }

        return ['sessions' => $output, 'total' => count($output)];
    }

    public static function get_ilt_sessions_returns() {
        return new external_single_structure([
            'sessions' => new external_multiple_structure(
                new external_single_structure([
                    'session_id'   => new external_value(PARAM_INT,  'Session ID'),
                    'ilt_id'       => new external_value(PARAM_INT,  'ILT activity ID'),
                    'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                    'name'         => new external_value(PARAM_TEXT, 'Session name'),
                    'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                    'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                    'timestart'    => new external_value(PARAM_INT,  'Start unix timestamp'),
                    'timefinish'   => new external_value(PARAM_INT,  'End unix timestamp'),
                    'instructor'   => new external_value(PARAM_TEXT, 'Instructor name'),
                    'location'     => new external_value(PARAM_TEXT, 'Location/venue'),
                    'capacity'     => new external_value(PARAM_INT,  'Max capacity'),
                    'booked'       => new external_value(PARAM_INT,  'Current bookings'),
                    'status'       => new external_value(PARAM_TEXT, 'open/closed/full'),
                    'mode'         => new external_value(PARAM_TEXT, 'Online/Offline/ILT'),
                    'description'  => new external_value(PARAM_TEXT, 'Description'),
                    'joinurl'      => new external_value(PARAM_TEXT, 'Online join URL'),
                    'is_signed_up' => new external_value(PARAM_BOOL, 'User booked?'),
                    'bookingopen'  => new external_value(PARAM_BOOL, 'Can book?'),
                    'view_url'     => new external_value(PARAM_TEXT, 'Moodle view URL'),
                ])
            ),
            'total' => new external_value(PARAM_INT, 'Total sessions'),
        ]);
    }

    // ----- get_ilt_session_detail -----
    public static function get_ilt_session_detail_parameters() {
        return new external_function_parameters([
            'userid'    => new external_value(PARAM_INT, 'User ID'),
            'sessionid' => new external_value(PARAM_INT, 'Session ID'),
        ]);
    }

    public static function get_ilt_session_detail($userid, $sessionid) {
        global $DB, $CFG;
        $params = self::validate_parameters(self::get_ilt_session_detail_parameters(),
            ['userid' => $userid, 'sessionid' => $sessionid]);

        $sessions_table = self::detect_table(['ilt_sessions', 'ilt_session', 'ilt_dates']);
        $signup_table   = self::detect_table(['ilt_signups', 'ilt_signup', 'ilt_attendance']);

        $row = $sessions_table ? $DB->get_record($sessions_table, ['id' => $params['sessionid']]) : null;
        if (!$row) throw new moodle_exception('invalidsessionid', 'local_rapmobile');

        $cm = $DB->get_record_sql(
            "SELECT cm.id FROM {course_modules} cm
             JOIN {modules} m ON m.id = cm.module AND m.name = 'ilt'
             WHERE cm.instance = ?", [$row->iltid ?? $row->id]);

        $signed_up = $signup_table
            ? $DB->record_exists($signup_table, ['userid' => $params['userid'], 'sessionid' => $params['sessionid']])
            : false;

        return [
            'session_id'   => (int)$params['sessionid'],
            'ilt_id'       => (int)($row->iltid ?? 0),
            'cmid'         => (int)($cm->id ?? 0),
            'name'         => (string)($row->sessionname ?? $row->name ?? ''),
            'course_id'    => (int)($row->courseid ?? 0),
            'timestart'    => (int)($row->timestart ?? 0),
            'timefinish'   => (int)($row->timefinish ?? 0),
            'instructor'   => (string)($row->instructor ?? ''),
            'location'     => (string)($row->location ?? ''),
            'capacity'     => (int)($row->capacity ?? 0),
            'booked'       => (int)($row->booked ?? 0),
            'status'       => (string)($row->status ?? 'open'),
            'mode'         => (string)($row->sessiontype ?? 'Online'),
            'description'  => strip_tags($row->details ?? $row->description ?? ''),
            'joinurl'      => (string)($row->joinurl ?? ''),
            'is_signed_up' => $signed_up,
            'bookingopen'  => true,
            'view_url'     => $CFG->wwwroot . '/mod/ilt/view.php?id=' . ($cm->id ?? 0),
        ];
    }

    public static function get_ilt_session_detail_returns() {
        return new external_single_structure([
            'session_id'   => new external_value(PARAM_INT,  'Session ID'),
            'ilt_id'       => new external_value(PARAM_INT,  'ILT ID'),
            'cmid'         => new external_value(PARAM_INT,  'CMID'),
            'name'         => new external_value(PARAM_TEXT, 'Name'),
            'course_id'    => new external_value(PARAM_INT,  'Course ID'),
            'timestart'    => new external_value(PARAM_INT,  'Start time'),
            'timefinish'   => new external_value(PARAM_INT,  'End time'),
            'instructor'   => new external_value(PARAM_TEXT, 'Instructor'),
            'location'     => new external_value(PARAM_TEXT, 'Location'),
            'capacity'     => new external_value(PARAM_INT,  'Capacity'),
            'booked'       => new external_value(PARAM_INT,  'Booked'),
            'status'       => new external_value(PARAM_TEXT, 'Status'),
            'mode'         => new external_value(PARAM_TEXT, 'Mode'),
            'description'  => new external_value(PARAM_TEXT, 'Description'),
            'joinurl'      => new external_value(PARAM_TEXT, 'Join URL'),
            'is_signed_up' => new external_value(PARAM_BOOL, 'Signed up'),
            'bookingopen'  => new external_value(PARAM_BOOL, 'Booking open'),
            'view_url'     => new external_value(PARAM_TEXT, 'View URL'),
        ]);
    }

    // ----- signup_ilt_session -----
    public static function signup_ilt_session_parameters() {
        return new external_function_parameters([
            'userid'    => new external_value(PARAM_INT, 'User ID'),
            'sessionid' => new external_value(PARAM_INT, 'Session ID'),
        ]);
    }

    public static function signup_ilt_session($userid, $sessionid) {
        global $DB;
        $params       = self::validate_parameters(self::signup_ilt_session_parameters(),
            ['userid' => $userid, 'sessionid' => $sessionid]);
        $signup_table = self::detect_table(['ilt_signups', 'ilt_signup', 'ilt_attendance', 'ilt_bookings']);

        if (!$signup_table) return ['success' => false, 'message' => 'Signup table not found — contact admin'];

        if ($DB->record_exists($signup_table, ['userid' => $params['userid'], 'sessionid' => $params['sessionid']])) {
            return ['success' => false, 'message' => 'Already signed up'];
        }

        $signup              = new stdClass();
        $signup->userid      = $params['userid'];
        $signup->sessionid   = $params['sessionid'];
        $signup->timecreated = time();
        $signup->status      = 'booked';

        try {
            $DB->insert_record($signup_table, $signup);
            return ['success' => true, 'message' => 'Booked successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Booking failed: ' . $e->getMessage()];
        }
    }

    public static function signup_ilt_session_returns() {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'message' => new external_value(PARAM_TEXT, 'Message'),
        ]);
    }

    // ----- cancel_ilt_signup -----
    public static function cancel_ilt_signup_parameters() {
        return new external_function_parameters([
            'userid'    => new external_value(PARAM_INT, 'User ID'),
            'sessionid' => new external_value(PARAM_INT, 'Session ID'),
        ]);
    }

    public static function cancel_ilt_signup($userid, $sessionid) {
        global $DB;
        $params       = self::validate_parameters(self::cancel_ilt_signup_parameters(),
            ['userid' => $userid, 'sessionid' => $sessionid]);
        $signup_table = self::detect_table(['ilt_signups', 'ilt_signup', 'ilt_attendance', 'ilt_bookings']);

        if (!$signup_table) return ['success' => false, 'message' => 'Signup table not found'];
        $deleted = $DB->delete_records($signup_table, ['userid' => $params['userid'], 'sessionid' => $params['sessionid']]);
        return ['success' => (bool)$deleted, 'message' => $deleted ? 'Booking cancelled' : 'No booking found'];
    }

    public static function cancel_ilt_signup_returns() {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'message' => new external_value(PARAM_TEXT, 'Message'),
        ]);
    }

    // =========================================================
    // ░░ GAMIFICATION ░░
    // =========================================================

    // ----- get_game_dashboard -----
    public static function get_game_dashboard_parameters() {
        return new external_function_parameters([
            'username' => new external_value(PARAM_USERNAME, 'Username'),
        ]);
    }

    public static function get_game_dashboard($username) {
        global $DB, $CFG;
        $params = self::validate_parameters(self::get_game_dashboard_parameters(), ['username' => $username]);
        $user   = $DB->get_record('user', ['username' => $params['username'], 'deleted' => 0], '*', MUST_EXIST);

        self::ensure_user_points($user->id);
        set_my_rank($user->id);

        $ctx       = context_user::instance($user->id);
        $nextlevel = get_next_level($user->id);
        $badges    = $DB->get_records('badge_issued', ['userid' => $user->id, 'visible' => 1]);

        $leaderboard = get_leaderboard_api();
        $lb_output   = [];
        $rank = 1;
        foreach ($leaderboard as $row) {
            $lb_output[] = [
                'rank'             => $rank,
                'name'             => (string)($row['name'] ?? ''),
                'image'            => (string)($row['image'] ?? ''),
                'user_rank'        => (string)($row['user_rank'] ?? '-'),
                'department'       => (string)($row['department'] ?? ''),
                'available_points' => (int)($row['available_points'] ?? 0),
            ];
            $rank++;
        }

        return [
            'userid'           => (int)$user->id,
            'username'         => $user->username,
            'fullname'         => fullname($user),
            'profileimage'     => $CFG->wwwroot . "/pluginfile.php/{$ctx->id}/user/icon/f1",
            'total_points'     => (int)get_total_points($user->id),
            'available_points' => (int)get_available_points($user->id),
            'redeemed_points'  => (int)get_redeemed_points($user->id),
            'badge_count'      => count($badges),
            'my_rank'          => (string)(get_my_rank($user->id) ?? '-'),
            'nextlevel'        => (string)($nextlevel[2] ?? '-'),
            'points_needed'    => (string)($nextlevel[0] ?? '-'),
            'spinbutton'       => (string)get_spinwheel_button_api($user->id),
            'login_points'     => (int)get_points($user->id, 'login'),
            'quiz_points'      => (int)get_points($user->id, 'quiz'),
            'spinwheel_points' => (int)get_points($user->id, 'spinwheel'),
            'leaderboard'      => $lb_output,
        ];
    }

    public static function get_game_dashboard_returns() {
        return new external_single_structure([
            'userid'           => new external_value(PARAM_INT,   'User ID'),
            'username'         => new external_value(PARAM_TEXT,  'Username'),
            'fullname'         => new external_value(PARAM_TEXT,  'Full name'),
            'profileimage'     => new external_value(PARAM_RAW,   'Avatar URL'),
            'total_points'     => new external_value(PARAM_INT,   'Total points → Points card'),
            'available_points' => new external_value(PARAM_INT,   'Available to redeem'),
            'redeemed_points'  => new external_value(PARAM_INT,   'Already redeemed'),
            'badge_count'      => new external_value(PARAM_INT,   'Badge count → Badges card'),
            'my_rank'          => new external_value(PARAM_TEXT,  'Current level → Level card'),
            'nextlevel'        => new external_value(PARAM_TEXT,  'Next level name'),
            'points_needed'    => new external_value(PARAM_TEXT,  'Points to next level'),
            'spinbutton'       => new external_value(PARAM_TEXT,  '"true"=can spin, else=message'),
            'login_points'     => new external_value(PARAM_INT,   'Points from login'),
            'quiz_points'      => new external_value(PARAM_INT,   'Points from quiz'),
            'spinwheel_points' => new external_value(PARAM_INT,   'Points from spin'),
            'leaderboard'      => new external_multiple_structure(
                new external_single_structure([
                    'rank'             => new external_value(PARAM_INT,  'Position'),
                    'name'             => new external_value(PARAM_TEXT, 'Name'),
                    'image'            => new external_value(PARAM_RAW,  'Avatar URL'),
                    'user_rank'        => new external_value(PARAM_TEXT, 'Rank name'),
                    'department'       => new external_value(PARAM_TEXT, 'Department'),
                    'available_points' => new external_value(PARAM_INT,  'Points'),
                ])
            ),
        ]);
    }

    // ----- spin_wheel -----
    public static function spin_wheel_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
            'points' => new external_value(PARAM_INT, 'Points won from spin segment'),
        ]);
    }

    public static function spin_wheel($userid, $points) {
        global $DB;
        $params = self::validate_parameters(self::spin_wheel_parameters(),
            ['userid' => $userid, 'points' => $points]);

        // Check already spun today
        $SQL = "SELECT * FROM {user_points_log}
                WHERE userid = {$params['userid']} AND point_type = 'spinwheel'
                AND DATE_FORMAT(FROM_UNIXTIME(timecreated), '%Y-%m-%d') = CURDATE()";
        if ($DB->record_exists_sql($SQL)) {
            return [
                'success'      => false,
                'message'      => 'Already spun today. Come back tomorrow!',
                'points_won'   => 0,
                'total_points' => (int)get_total_points($params['userid']),
            ];
        }

        self::ensure_user_points($params['userid']);
        add_point_log($params['userid'], 'spinwheel', 'added', $params['points']);

        return [
            'success'      => true,
            'message'      => 'You won ' . $params['points'] . ' points!',
            'points_won'   => (int)$params['points'],
            'total_points' => (int)get_total_points($params['userid']),
        ];
    }

    public static function spin_wheel_returns() {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL, 'Success'),
            'message'      => new external_value(PARAM_TEXT, 'Result message'),
            'points_won'   => new external_value(PARAM_INT,  'Points won'),
            'total_points' => new external_value(PARAM_INT,  'Updated total points'),
        ]);
    }

    // ----- get_scratch_cards -----
    public static function get_scratch_cards_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_scratch_cards($userid) {
        global $DB;
        $params = self::validate_parameters(self::get_scratch_cards_parameters(), ['userid' => $userid]);
        $cards  = get_my_scratchcard_api($params['userid']);

        $total_sql       = "SELECT COUNT(*) FROM {user_scratchcard} WHERE userid = ? AND redeemed = 0 AND card_type = 'rank'";
        $total_remaining = (int)$DB->count_records_sql($total_sql, [$params['userid']]);

        $output = [];
        foreach ($cards as $card) {
            $output[] = [
                'scid'         => (int)($card['scid'] ?? 0),
                'point'        => (int)($card['point'] ?? 0),
                'pointimage'   => (string)($card['pointimage'] ?? ''),
                'scratchimage' => (string)($card['scratchimage'] ?? ''),
            ];
        }

        return [
            'cards'           => $output,
            'cards_shown'     => count($output),
            'total_remaining' => $total_remaining,
        ];
    }

    public static function get_scratch_cards_returns() {
        return new external_single_structure([
            'cards' => new external_multiple_structure(
                new external_single_structure([
                    'scid'         => new external_value(PARAM_INT,  'Card ID'),
                    'point'        => new external_value(PARAM_INT,  'Prize points'),
                    'pointimage'   => new external_value(PARAM_RAW,  'Prize image URL'),
                    'scratchimage' => new external_value(PARAM_RAW,  'Cover/scratch image URL'),
                ])
            ),
            'cards_shown'     => new external_value(PARAM_INT, 'Cards shown (max 3)'),
            'total_remaining' => new external_value(PARAM_INT, 'Total unscratched — shown as "3 scratches remaining"'),
        ]);
    }

    // ----- get_leaderboard -----
    public static function get_leaderboard_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Requesting user ID'),
        ]);
    }

    public static function get_leaderboard($userid) {
        $params = self::validate_parameters(self::get_leaderboard_parameters(), ['userid' => $userid]);
        $data   = get_leaderboard_api();
        $output = [];
        $rank   = 1;

        foreach ($data as $row) {
            $output[] = [
                'rank'             => $rank,
                'name'             => (string)($row['name'] ?? ''),
                'image'            => (string)($row['image'] ?? ''),
                'rank_icon'        => (string)($row['rank_icon'] ?? ''),
                'user_rank'        => (string)($row['user_rank'] ?? '-'),
                'department'       => (string)($row['department'] ?? ''),
                'available_points' => (int)($row['available_points'] ?? 0),
            ];
            $rank++;
        }

        return ['leaderboard' => $output, 'total' => count($output)];
    }

    public static function get_leaderboard_returns() {
        return new external_single_structure([
            'leaderboard' => new external_multiple_structure(
                new external_single_structure([
                    'rank'             => new external_value(PARAM_INT,  'Rank'),
                    'name'             => new external_value(PARAM_TEXT, 'Name'),
                    'image'            => new external_value(PARAM_RAW,  'Avatar URL'),
                    'rank_icon'        => new external_value(PARAM_RAW,  'Rank icon URL'),
                    'user_rank'        => new external_value(PARAM_TEXT, 'Level name'),
                    'department'       => new external_value(PARAM_TEXT, 'Department'),
                    'available_points' => new external_value(PARAM_INT,  'Points'),
                ])
            ),
            'total' => new external_value(PARAM_INT, 'Total users'),
        ]);
    }

    // ----- redeem_points -----
    public static function redeem_points_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
            'points' => new external_value(PARAM_INT, 'Points to redeem'),
        ]);
    }

    public static function redeem_points($userid, $points) {
        $params    = self::validate_parameters(self::redeem_points_parameters(),
            ['userid' => $userid, 'points' => $points]);
        $available = get_available_points($params['userid']);

        if ($params['points'] > $available) {
            return [
                'success'          => false,
                'message'          => 'Insufficient points. Available: ' . $available,
                'available_points' => (int)$available,
            ];
        }

        self::ensure_user_points($params['userid']);
        add_point_log($params['userid'], 'redeem', 'redeemed', abs($params['points']));

        return [
            'success'          => true,
            'message'          => 'Successfully redeemed ' . $params['points'] . ' points',
            'available_points' => (int)get_available_points($params['userid']),
        ];
    }

    public static function redeem_points_returns() {
        return new external_single_structure([
            'success'          => new external_value(PARAM_BOOL, 'Success'),
            'message'          => new external_value(PARAM_TEXT, 'Message'),
            'available_points' => new external_value(PARAM_INT,  'Updated available points'),
        ]);
    }

    // ----- add_point -----
    public static function add_point_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
            'type'   => new external_value(PARAM_RAW, 'Type: login/quiz/spinwheel/course_complete'),
            'point'  => new external_value(PARAM_INT, 'Points to add'),
        ]);
    }

    public static function add_point($userid, $type, $point) {
        $params = self::validate_parameters(self::add_point_parameters(),
            ['userid' => $userid, 'type' => $type, 'point' => $point]);

        $allowed = ['login', 'quiz', 'spinwheel', 'course_complete', 'poll', 'scratchcard'];
        if (!in_array($params['type'], $allowed)) {
            return ['success' => false, 'message' => 'Invalid type. Use: ' . implode(', ', $allowed),
                    'total_points' => (int)get_total_points($params['userid'])];
        }

        self::ensure_user_points($params['userid']);
        $result = add_point_log($params['userid'], $params['type'], 'added', $params['point']);

        return [
            'success'      => (bool)$result,
            'message'      => $result ? $params['point'] . ' points added' : 'Failed',
            'total_points' => (int)get_total_points($params['userid']),
        ];
    }

    public static function add_point_returns() {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL, 'Success'),
            'message'      => new external_value(PARAM_TEXT, 'Message'),
            'total_points' => new external_value(PARAM_INT,  'Updated total points'),
        ]);
    }

    // =========================================================
    // ░░ POLLS ░░
    // =========================================================

    // ----- get_polls -----
    public static function get_polls_parameters() {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    public static function get_polls($userid) {
        global $DB;
        $params   = self::validate_parameters(self::get_polls_parameters(), ['userid' => $userid]);
        $enrolled = enrol_get_users_courses($params['userid'], true);
        if (empty($enrolled)) return ['polls' => [], 'total_polls' => 0];

        $course_ids = array_keys($enrolled);
        list($in_sql, $in_params) = $DB->get_in_or_equal($course_ids);

        $sql = "SELECT c.id, c.name, c.intro, c.timeopen, c.timeclose, cm.id as cmid
                FROM {choice} c
                JOIN {course_modules} cm ON cm.instance = c.id
                JOIN {modules} m ON m.id = cm.module AND m.name = 'choice'
                WHERE c.course $in_sql
                AND (c.timeclose = 0 OR c.timeclose > ?)
                AND cm.visible = 1
                ORDER BY c.timeopen DESC";

        $polls  = $DB->get_records_sql($sql, array_merge($in_params, [time()]));
        $output = [];

        foreach ($polls as $poll) {
            $answered = $DB->record_exists('choice_answers', [
                'choiceid' => $poll->id, 'userid' => $params['userid'],
            ]);
            $options = $DB->get_records('choice_options', ['choiceid' => $poll->id], 'id ASC');
            $opt_out = [];
            foreach ($options as $opt) {
                $opt_out[] = ['option_id' => (int)$opt->id, 'text' => format_string($opt->text)];
            }
            $output[] = [
                'poll_id'   => (int)$poll->id,
                'cmid'      => (int)$poll->cmid,
                'name'      => format_string($poll->name),
                'intro'     => strip_tags($poll->intro ?? ''),
                'answered'  => $answered,
                'timeopen'  => (int)$poll->timeopen,
                'timeclose' => (int)$poll->timeclose,
                'options'   => $opt_out,
            ];
        }

        return ['polls' => $output, 'total_polls' => count($output)];
    }

    public static function get_polls_returns() {
        return new external_single_structure([
            'polls' => new external_multiple_structure(
                new external_single_structure([
                    'poll_id'   => new external_value(PARAM_INT,  'Poll ID'),
                    'cmid'      => new external_value(PARAM_INT,  'Course module ID'),
                    'name'      => new external_value(PARAM_TEXT, 'Poll title'),
                    'intro'     => new external_value(PARAM_TEXT, 'Description'),
                    'answered'  => new external_value(PARAM_BOOL, 'User already answered?'),
                    'timeopen'  => new external_value(PARAM_INT,  'Open time'),
                    'timeclose' => new external_value(PARAM_INT,  'Close time'),
                    'options'   => new external_multiple_structure(
                        new external_single_structure([
                            'option_id' => new external_value(PARAM_INT,  'Option ID'),
                            'text'      => new external_value(PARAM_TEXT, 'Option text'),
                        ])
                    ),
                ])
            ),
            'total_polls' => new external_value(PARAM_INT, 'Total active polls'),
        ]);
    }

    // ----- submit_poll -----
    public static function submit_poll_parameters() {
        return new external_function_parameters([
            'userid'   => new external_value(PARAM_INT, 'User ID'),
            'choiceid' => new external_value(PARAM_INT, 'Poll/Choice ID'),
            'optionid' => new external_value(PARAM_INT, 'Selected option ID'),
        ]);
    }

    public static function submit_poll($userid, $choiceid, $optionid) {
        global $DB;
        $params = self::validate_parameters(self::submit_poll_parameters(),
            ['userid' => $userid, 'choiceid' => $choiceid, 'optionid' => $optionid]);

        if ($DB->record_exists('choice_answers', ['choiceid' => $params['choiceid'], 'userid' => $params['userid']])) {
            return ['success' => false, 'message' => 'Already answered', 'points_earned' => 0,
                    'total_points' => (int)get_total_points($params['userid'])];
        }

        $option = $DB->get_record('choice_options', ['id' => $params['optionid'], 'choiceid' => $params['choiceid']]);
        if (!$option) {
            return ['success' => false, 'message' => 'Invalid option', 'points_earned' => 0,
                    'total_points' => (int)get_total_points($params['userid'])];
        }

        $ans              = new stdClass();
        $ans->choiceid    = $params['choiceid'];
        $ans->userid      = $params['userid'];
        $ans->optionid    = $params['optionid'];
        $ans->timemodified = time();
        $DB->insert_record('choice_answers', $ans);

        // Award 10 pts for poll participation
        self::ensure_user_points($params['userid']);
        add_point_log($params['userid'], 'quiz', 'added', 10);

        return [
            'success'      => true,
            'message'      => 'Poll submitted! You earned 10 points.',
            'points_earned'=> 10,
            'total_points' => (int)get_total_points($params['userid']),
        ];
    }

    public static function submit_poll_returns() {
        return new external_single_structure([
            'success'       => new external_value(PARAM_BOOL, 'Success'),
            'message'       => new external_value(PARAM_TEXT, 'Message'),
            'points_earned' => new external_value(PARAM_INT,  'Points earned'),
            'total_points'  => new external_value(PARAM_INT,  'Updated total points'),
        ]);
    }

    // =========================================================
    // ░░ PRIVATE HELPERS ░░
    // =========================================================

    /** Get course thumbnail URL */
    private static function get_course_image($course) {
        global $CFG;
        $context = context_course::instance($course->id);
        $fs      = get_file_storage();
        $files   = $fs->get_area_files($context->id, 'course', 'overviewfiles', 0);
        foreach ($files as $f) {
            if (!$f->is_directory()) {
                return $CFG->wwwroot . '/pluginfile.php/' . $context->id
                    . '/course/overviewfiles/' . $f->get_filename();
            }
        }
        return $CFG->wwwroot . '/theme/image.php/remui/core/1/course_defaultimage';
    }

    /** Ensure user_points row exists before any add_point_log() call */
    private static function ensure_user_points($userid) {
        global $DB;
        if (!$DB->record_exists('user_points', ['userid' => $userid])) {
            $r              = new stdClass();
            $r->userid      = $userid;
            $r->available_points = 0;
            $r->total_points     = 0;
            $r->userrank         = '-';
            $r->timecreated      = time();
            $DB->insert_record('user_points', $r);
        }
    }

    /** Detect which table name exists in DB */
    private static function detect_table(array $candidates) {
        global $DB;
        foreach ($candidates as $t) {
            if ($DB->get_manager()->table_exists($t)) return $t;
        }
        return null;
    }

    /** Fallback: get ILT activities from course_modules when sessions table unknown */
    private static function get_ilt_from_course_modules($enrolled, $userid, $upcoming) {
        global $DB, $CFG;
        $output = [];
        foreach ($enrolled as $c) {
            $modinfo = get_fast_modinfo($c);
            foreach ($modinfo->get_instances_of('ilt') as $cm) {
                $ilt = $DB->get_record('ilt', ['id' => $cm->instance]);
                if (!$ilt) continue;
                $output[] = [
                    'session_id'   => (int)$cm->instance,
                    'ilt_id'       => (int)$cm->instance,
                    'cmid'         => (int)$cm->id,
                    'name'         => $cm->name,
                    'course_id'    => (int)$c->id,
                    'course_name'  => $c->fullname,
                    'timestart'    => (int)($ilt->timestart ?? 0),
                    'timefinish'   => (int)($ilt->timefinish ?? 0),
                    'instructor'   => '',
                    'location'     => '',
                    'capacity'     => (int)($ilt->capacity ?? 0),
                    'booked'       => 0,
                    'status'       => 'open',
                    'mode'         => 'Online',
                    'description'  => strip_tags($ilt->intro ?? ''),
                    'joinurl'      => '',
                    'is_signed_up' => false,
                    'bookingopen'  => true,
                    'view_url'     => $CFG->wwwroot . '/mod/ilt/view.php?id=' . $cm->id,
                ];
            }
        }
        return ['sessions' => $output, 'total' => count($output)];
    }

    // user dashboard stat card 
    public static function get_user_stats_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'filter' => new external_value(PARAM_TEXT,
            'Filter: all | today | thisweek | thismonth',
            VALUE_DEFAULT, 'all'),
    ]);
}
 
public static function get_user_stats($userid, $filter = 'all') {
    global $DB, $CFG;
 
    require_once($CFG->libdir . '/completionlib.php');
 
    $params = self::validate_parameters(
        self::get_user_stats_parameters(),
        ['userid' => $userid, 'filter' => $filter]
    );
 
    // ---- Get user ----
    $user = $DB->get_record('user',
        ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);
 
    // ---- Get enrolled courses ----
    $courses = enrol_get_users_courses(
        $params['userid'], true,
        'id, fullname, startdate, enddate'
    );
 
    // ---- Apply date filter (same logic as core_renderer.php) ----
    $now = time();
    if ($params['filter'] !== 'all') {
        $filtered = [];
        foreach ($courses as $course) {
            $include = false;
            switch ($params['filter']) {
                case 'today':
                    if (!empty($course->startdate) &&
                        date('Y-m-d', $course->startdate) == date('Y-m-d', $now)) {
                        $include = true;
                    }
                    break;
                case 'thisweek':
                    $weekstart = strtotime('monday this week', $now);
                    $weekend   = strtotime('sunday this week', $now);
                    if (!empty($course->startdate) &&
                        $course->startdate >= $weekstart &&
                        $course->startdate <= $weekend) {
                        $include = true;
                    }
                    break;
                case 'thismonth':
                    if (!empty($course->startdate) &&
                        date('Y-m', $course->startdate) == date('Y-m', $now)) {
                        $include = true;
                    }
                    break;
            }
            if ($include) $filtered[] = $course;
        }
        $courses = $filtered;
    }
 
    // ---- Counters ----
    $totalcourses        = count($courses);
    $completedcourses    = 0;
    $totalactivities     = 0;
    $completedactivities = 0;
    $totalcertificates   = 0;
    $earnedcertificates  = 0;
    $notstarted          = 0;
    $inprogress          = 0;
 
    // ---- Per-course stats (exact logic from core_renderer.php) ----
    foreach ($courses as $course) {
        $completion = new \completion_info($course);
        $progress   = \core_completion\progress::get_course_progress_percentage(
            $course, $params['userid']);
 
        // Course status
        if ($progress == 100)       $completedcourses++;
        elseif ($progress > 0)      $inprogress++;
        else                        $notstarted++;
 
        // Activities — exact copy of renderer logic
        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->get_cms() as $cm) {
            // Skip section 0 (intro)
            if (isset($cm->sectionnum) && $cm->sectionnum == 0) continue;
            // Skip news forum
            if ($cm->modname === 'forum' &&
                isset($course->newsforum) &&
                $cm->instance == $course->newsforum) continue;
            // Skip deleted
            if (!empty($cm->deletioninprogress)) continue;
            if (method_exists($cm, 'is_deleted') && $cm->is_deleted()) continue;
            // Skip invisible
            if (!$cm->is_visible_on_course_page()) continue;
 
            $totalactivities++;
 
            if (!empty($cm->completion) && $cm->completion > 0) {
                $modcompletion = $completion->get_data($cm, false, $params['userid']);
                if (!empty($modcompletion->completionstate) &&
                    $modcompletion->completionstate != COMPLETION_INCOMPLETE) {
                    $completedactivities++;
                }
            }
        }
 
        // Custom Certificates — exact copy of renderer logic
        if ($DB->get_manager()->table_exists('customcert')) {
            $sql = "SELECT cc.id
                    FROM {customcert} cc
                    JOIN {course_modules} cm ON cm.instance = cc.id
                    JOIN {modules} m ON m.id = cm.module
                    WHERE cc.course = :courseid
                      AND m.name = 'customcert'
                      AND cm.deletioninprogress = 0
                      AND cm.visible = 1";
            $customcerts = $DB->get_records_sql($sql, ['courseid' => $course->id]);
            $totalcertificates += count($customcerts);
            foreach ($customcerts as $cert) {
                if ($DB->record_exists('customcert_issues', [
                    'customcertid' => $cert->id,
                    'userid'       => $params['userid'],
                ])) {
                    $earnedcertificates++;
                }
            }
        }
 
        // IOMAD Certificates — exact copy of renderer logic
        if ($DB->get_manager()->table_exists('iomadcertificate')) {
            $sql = "SELECT ic.id
                    FROM {iomadcertificate} ic
                    JOIN {course_modules} cm ON cm.instance = ic.id
                    JOIN {modules} m ON m.id = cm.module
                    WHERE ic.course = :courseid
                      AND m.name = 'iomadcertificate'
                      AND cm.deletioninprogress = 0
                      AND cm.visible = 1";
            $iomadcerts = $DB->get_records_sql($sql, ['courseid' => $course->id]);
            $totalcertificates += count($iomadcerts);
            foreach ($iomadcerts as $cert) {
                if ($DB->record_exists('iomadcertificate_issues', [
                    'iomadcertificateid' => $cert->id,
                    'userid'             => $params['userid'],
                ])) {
                    $earnedcertificates++;
                }
            }
        }
    }
 
    // ---- Build stat cards (same structure as renderer) ----
    $stats = [
        [
            'label'       => 'Courses Completed',
            'earned'      => $completedcourses,
            'total'       => $totalcourses,
            'value'       => "$completedcourses / $totalcourses",
            'percentage'  => $totalcourses
                             ? (int)round($completedcourses / $totalcourses * 100)
                             : 0,
            'icon'        => 'bi bi-check-circle',
            'color'       => 'rgb(30, 58, 138)',
        ],
        [
            'label'       => 'Activities Completed',
            'earned'      => $completedactivities,
            'total'       => $totalactivities,
            'value'       => "$completedactivities / $totalactivities",
            'percentage'  => $totalactivities
                             ? (int)round($completedactivities / $totalactivities * 100)
                             : 0,
            'icon'        => 'bi bi-activity',
            'color'       => 'rgb(132, 204, 22)',
        ],
        [
            'label'       => 'Certificates Earned',
            'earned'      => $earnedcertificates,
            'total'       => $totalcertificates,
            'value'       => "$earnedcertificates / $totalcertificates",
            'percentage'  => $totalcertificates
                             ? (int)round($earnedcertificates / $totalcertificates * 100)
                             : 0,
            'icon'        => 'bi bi-award',
            'color'       => 'rgb(239, 68, 68)',
        ],
    ];
 
    // ---- Course status breakdown ----
    $course_status = [
        'total'      => $totalcourses,
        'notstarted' => $notstarted,
        'inprogress' => $inprogress,
        'completed'  => $completedcourses,
    ];
 
    return [
        'userid'        => (int)$params['userid'],
        'fullname'      => fullname($user),
        'filter'        => $params['filter'],
        'stats'         => $stats,
        'course_status' => $course_status,
    ];
}
 
public static function get_user_stats_returns() {
    return new external_single_structure([
        'userid'   => new external_value(PARAM_INT,  'User ID'),
        'fullname' => new external_value(PARAM_TEXT, 'User full name'),
        'filter'   => new external_value(PARAM_TEXT, 'Filter applied'),
 
        // ---- The 3 stat cards ----
        'stats' => new external_multiple_structure(
            new external_single_structure([
                'label'      => new external_value(PARAM_TEXT, 'Card label'),
                'earned'     => new external_value(PARAM_INT,  'Earned/completed count'),
                'total'      => new external_value(PARAM_INT,  'Total count'),
                'value'      => new external_value(PARAM_TEXT, 'Display value e.g. "3 / 6"'),
                'percentage' => new external_value(PARAM_INT,  'Completion percentage 0-100'),
                'icon'       => new external_value(PARAM_TEXT, 'Bootstrap icon class'),
                'color'      => new external_value(PARAM_TEXT, 'CSS color value'),
            ])
        ),
 
        // ---- Course status breakdown ----
        'course_status' => new external_single_structure([
            'total'      => new external_value(PARAM_INT, 'Total enrolled courses'),
            'notstarted' => new external_value(PARAM_INT, 'Not started (progress = 0)'),
            'inprogress' => new external_value(PARAM_INT, 'In progress (0 < progress < 100)'),
            'completed'  => new external_value(PARAM_INT, 'Completed (progress = 100)'),
        ]),
    ]);
}

// ----- get_course_status_counts -----
public static function get_course_status_counts_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_course_status_counts($userid) {
    global $DB, $CFG;

    require_once($CFG->libdir . '/completionlib.php');

    $params = self::validate_parameters(
        self::get_course_status_counts_parameters(),
        ['userid' => $userid]
    );

    // Validate user exists
    $DB->get_record('user', ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);

    // Get all enrolled courses
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname, shortname, enablecompletion');

    $notstarted  = 0;
    $inprogress  = 0;
    $completed   = 0;

    foreach ($courses as $course) {
        // Skip courses with completion disabled
        $completion = new \completion_info($course);
        if (!$completion->is_enabled()) {
            // No completion tracking — count as not started
            $notstarted++;
            continue;
        }

        $progress = \core_completion\progress::get_course_progress_percentage(
            $course, $params['userid']
        );

        // Normalize null to 0
        $progress = $progress ?? 0;

        if ($progress >= 100) {
            $completed++;
        } elseif ($progress > 0) {
            $inprogress++;
        } else {
            $notstarted++;
        }
    }

    $total = count($courses);

    return [
        'userid'      => (int)$params['userid'],
        'total'       => $total,
        'notstarted'  => $notstarted,
        'inprogress'  => $inprogress,
        'completed'   => $completed,
        'notstarted_percent' => $total ? (int)round($notstarted / $total * 100) : 0,
        'inprogress_percent' => $total ? (int)round($inprogress / $total * 100) : 0,
        'completed_percent'  => $total ? (int)round($completed  / $total * 100) : 0,
    ];
}

public static function get_course_status_counts_returns() {
    return new external_single_structure([
        'userid'             => new external_value(PARAM_INT, 'User ID'),
        'total'              => new external_value(PARAM_INT, 'Total enrolled courses'),
        'notstarted'         => new external_value(PARAM_INT, 'Not started (progress = 0)'),
        'inprogress'         => new external_value(PARAM_INT, 'In progress (0 < progress < 100)'),
        'completed'          => new external_value(PARAM_INT, 'Completed (progress = 100)'),
        'notstarted_percent' => new external_value(PARAM_INT, 'Not started %'),
        'inprogress_percent' => new external_value(PARAM_INT, 'In progress %'),
        'completed_percent'  => new external_value(PARAM_INT, 'Completed %'),
    ]);
}

// =========================================================
// ░░ CUSTOM CERTIFICATE ░░
// =========================================================

// ----- get_my_certificates -----
public static function get_my_certificates_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_my_certificates($userid) {
    global $DB, $CFG;

    require_once($CFG->libdir . '/completionlib.php');

    $params = self::validate_parameters(
        self::get_my_certificates_parameters(),
        ['userid' => $userid]
    );

    $user = $DB->get_record('user',
        ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);

    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname, shortname');

    $output = [];

    foreach ($courses as $course) {

        // ---- Custom Certificate ----
        if ($DB->get_manager()->table_exists('customcert')) {
            $sql = "SELECT cc.id, cc.name, cc.course,
                           cm.id AS cmid,
                           ci.timecreated AS issuedate,
                           ci.code
                    FROM {customcert} cc
                    JOIN {course_modules} cm ON cm.instance = cc.id
                    JOIN {modules} m         ON m.id = cm.module AND m.name = 'customcert'
                    LEFT JOIN {customcert_issues} ci
                           ON ci.customcertid = cc.id AND ci.userid = :userid
                    WHERE cc.course = :courseid
                      AND cm.visible = 1
                      AND cm.deletioninprogress = 0";

            $certs = $DB->get_records_sql($sql, [
                'userid'   => $params['userid'],
                'courseid' => $course->id,
            ]);

            foreach ($certs as $cert) {
                $earned = !empty($cert->issuedate);

                // Build download URL only if earned
                $download_url = '';
                if ($earned) {
                    $download_url = $CFG->wwwroot
                        . '/mod/customcert/view.php?id=' . $cert->cmid
                        . '&downloadown=1';
                }

                $output[] = [
                    'cert_id'       => (int)$cert->id,
                    'cmid'          => (int)$cert->cmid,
                    'name'          => format_string($cert->name),
                    'course_id'     => (int)$course->id,
                    'course_name'   => $course->fullname,
                    'type'          => 'customcert',
                    'earned'        => $earned,
                    'issuedate'     => (int)($cert->issuedate ?? 0),
                    'code'          => (string)($cert->code ?? ''),
                    'download_url'  => $download_url,
                    'view_url'      => $CFG->wwwroot . '/mod/customcert/view.php?id=' . $cert->cmid,
                ];
            }
        }

        // ---- IOMAD Certificate ----
        if ($DB->get_manager()->table_exists('iomadcertificate')) {
            $sql = "SELECT ic.id, ic.name, ic.course,
                           cm.id AS cmid,
                           ii.timecreated AS issuedate,
                           ii.code
                    FROM {iomadcertificate} ic
                    JOIN {course_modules} cm ON cm.instance = ic.id
                    JOIN {modules} m         ON m.id = cm.module AND m.name = 'iomadcertificate'
                    LEFT JOIN {iomadcertificate_issues} ii
                           ON ii.iomadcertificateid = ic.id AND ii.userid = :userid
                    WHERE ic.course = :courseid
                      AND cm.visible = 1
                      AND cm.deletioninprogress = 0";

            $certs = $DB->get_records_sql($sql, [
                'userid'   => $params['userid'],
                'courseid' => $course->id,
            ]);

            foreach ($certs as $cert) {
                $earned = !empty($cert->issuedate);

                $download_url = '';
                if ($earned) {
                    $download_url = $CFG->wwwroot
                        . '/mod/iomadcertificate/view.php?id=' . $cert->cmid
                        . '&action=get';
                }

                $output[] = [
                    'cert_id'      => (int)$cert->id,
                    'cmid'         => (int)$cert->cmid,
                    'name'         => format_string($cert->name),
                    'course_id'    => (int)$course->id,
                    'course_name'  => $course->fullname,
                    'type'         => 'iomadcertificate',
                    'earned'       => $earned,
                    'issuedate'    => (int)($cert->issuedate ?? 0),
                    'code'         => (string)($cert->code ?? ''),
                    'download_url' => $download_url,
                    'view_url'     => $CFG->wwwroot . '/mod/iomadcertificate/view.php?id=' . $cert->cmid,
                ];
            }
        }
    }

    // Split into earned and pending
    $earned  = array_values(array_filter($output, fn($c) => $c['earned']));
    $pending = array_values(array_filter($output, fn($c) => !$c['earned']));

    return [
        'userid'        => (int)$params['userid'],
        'fullname'      => fullname($user),
        'certificates'  => $output,
        'earned'        => $earned,
        'pending'       => $pending,
        'total'         => count($output),
        'total_earned'  => count($earned),
        'total_pending' => count($pending),
    ];
}

public static function get_my_certificates_returns() {
    $cert_structure = new external_single_structure([
        'cert_id'      => new external_value(PARAM_INT,  'Certificate ID'),
        'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
        'name'         => new external_value(PARAM_TEXT, 'Certificate name'),
        'course_id'    => new external_value(PARAM_INT,  'Course ID'),
        'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
        'type'         => new external_value(PARAM_TEXT, 'customcert or iomadcertificate'),
        'earned'       => new external_value(PARAM_BOOL, 'User earned this cert?'),
        'issuedate'    => new external_value(PARAM_INT,  'Issue unix timestamp (0 if not earned)'),
        'code'         => new external_value(PARAM_TEXT, 'Certificate unique code'),
        'download_url' => new external_value(PARAM_RAW,  'PDF download URL (empty if not earned)'),
        'view_url'     => new external_value(PARAM_RAW,  'View page URL'),
    ]);

    return new external_single_structure([
        'userid'        => new external_value(PARAM_INT,  'User ID'),
        'fullname'      => new external_value(PARAM_TEXT, 'User full name'),
        'certificates'  => new external_multiple_structure($cert_structure, 'All certificates'),
        'earned'        => new external_multiple_structure($cert_structure, 'Earned certificates only'),
        'pending'       => new external_multiple_structure($cert_structure, 'Pending certificates only'),
        'total'         => new external_value(PARAM_INT,  'Total certificates'),
        'total_earned'  => new external_value(PARAM_INT,  'Total earned'),
        'total_pending' => new external_value(PARAM_INT,  'Total pending'),
    ]);
}
// =========================================================
// ░░ PDFJSFOLDER — PDF Folder Viewer ░░
// =========================================================

// ----- get_pdfjsfolder_list -----
public static function get_pdfjsfolder_list_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_pdfjsfolder_list($userid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_pdfjsfolder_list_parameters(),
        ['userid' => $userid]
    );

    $user = $DB->get_record('user',
        ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);

    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname, shortname');

    $output = [];

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);

        // Check if pdfjsfolder module exists in this course
        if (!array_key_exists('pdfjsfolder', $modinfo->get_instances())) {
            continue;
        }

        foreach ($modinfo->get_instances_of('pdfjsfolder') as $cm) {
            if (!$cm->uservisible) continue;

            $folder = $DB->get_record('pdfjsfolder', ['id' => $cm->instance]);
            if (!$folder) continue;

            // Get all PDF files in this folder
            $context = context_module::instance($cm->id);
            $fs      = get_file_storage();
            $files   = $fs->get_area_files(
                $context->id,
                'mod_pdfjsfolder',
                'content',
                false,
                'filename ASC',
                false
            );

            $file_list = [];
            foreach ($files as $file) {
                if ($file->is_directory()) continue;

                $file_url = $CFG->wwwroot
                    . '/pluginfile.php/' . $context->id
                    . '/mod_pdfjsfolder/content/'
                    . $file->get_itemid() . '/'
                    . rawurlencode($file->get_filename());

                // Build viewer URL
                $viewer_url = $CFG->wwwroot
                    . '/mod/pdfjsfolder/view.php?id=' . $cm->id;

                $file_list[] = [
                    'file_id'    => (int)$file->get_id(),
                    'filename'   => $file->get_filename(),
                    'filesize'   => (int)$file->get_filesize(),
                    'mimetype'   => (string)$file->get_mimetype(),
                    'file_url'   => $file_url,
                    'viewer_url' => $viewer_url,
                    'timemodified' => (int)$file->get_timemodified(),
                ];
            }

            // Completion status
            $completion      = new \completion_info($course);
            $completiondata  = null;
            $is_completed    = false;
            if ($completion->is_enabled() && $cm->completion) {
                $completiondata = $completion->get_data($cm, false, $params['userid']);
                $is_completed   = ($completiondata->completionstate == COMPLETION_COMPLETE ||
                                   $completiondata->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $output[] = [
                'id'           => (int)$folder->id,
                'cmid'         => (int)$cm->id,
                'name'         => format_string($folder->name),
                'intro'        => strip_tags($folder->intro ?? ''),
                'course_id'    => (int)$course->id,
                'course_name'  => $course->fullname,
                'file_count'   => count($file_list),
                'files'        => $file_list,
                'is_completed' => $is_completed,
                'view_url'     => $CFG->wwwroot . '/mod/pdfjsfolder/view.php?id=' . $cm->id,
                'timemodified' => (int)($folder->timemodified ?? 0),
            ];
        }
    }

    return [
        'userid'   => (int)$params['userid'],
        'folders'  => $output,
        'total'    => count($output),
    ];
}

public static function get_pdfjsfolder_list_returns() {
    return new external_single_structure([
        'userid'  => new external_value(PARAM_INT, 'User ID'),
        'folders' => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'PDFJSFolder ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Folder name'),
                'intro'        => new external_value(PARAM_TEXT, 'Description'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'file_count'   => new external_value(PARAM_INT,  'Number of PDF files'),
                'files'        => new external_multiple_structure(
                    new external_single_structure([
                        'file_id'      => new external_value(PARAM_INT,  'File ID'),
                        'filename'     => new external_value(PARAM_TEXT, 'File name'),
                        'filesize'     => new external_value(PARAM_INT,  'File size in bytes'),
                        'mimetype'     => new external_value(PARAM_TEXT, 'MIME type'),
                        'file_url'     => new external_value(PARAM_RAW,  'Direct file URL'),
                        'viewer_url'   => new external_value(PARAM_RAW,  'PDF viewer URL'),
                        'timemodified' => new external_value(PARAM_INT,  'Last modified timestamp'),
                    ])
                ),
                'is_completed' => new external_value(PARAM_BOOL, 'User completed this activity?'),
                'view_url'     => new external_value(PARAM_RAW,  'Module view URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total folders'),
    ]);
}

// ----- get_pdfjsfolder_detail -----
public static function get_pdfjsfolder_detail_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'cmid'   => new external_value(PARAM_INT, 'Course module ID'),
    ]);
}

public static function get_pdfjsfolder_detail($userid, $cmid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_pdfjsfolder_detail_parameters(),
        ['userid' => $userid, 'cmid' => $cmid]
    );

    // Get course module
    $cm     = get_coursemodule_from_id('pdfjsfolder', $params['cmid'], 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $folder = $DB->get_record('pdfjsfolder', ['id' => $cm->instance], '*', MUST_EXIST);

    // Get files
    $context = context_module::instance($cm->id);
    $fs      = get_file_storage();
    $files   = $fs->get_area_files(
        $context->id,
        'mod_pdfjsfolder',
        'content',
        false,
        'filename ASC',
        false
    );

    $file_list = [];
    foreach ($files as $file) {
        if ($file->is_directory()) continue;

        $file_url = $CFG->wwwroot
            . '/pluginfile.php/' . $context->id
            . '/mod_pdfjsfolder/content/'
            . $file->get_itemid() . '/'
            . rawurlencode($file->get_filename());

        $file_list[] = [
            'file_id'      => (int)$file->get_id(),
            'filename'     => $file->get_filename(),
            'filesize'     => (int)$file->get_filesize(),
            'mimetype'     => (string)$file->get_mimetype(),
            'file_url'     => $file_url,
            'viewer_url'   => $CFG->wwwroot . '/mod/pdfjsfolder/view.php?id=' . $cm->id,
            'timemodified' => (int)$file->get_timemodified(),
        ];
    }

    // Mark as viewed
    $modinfo = get_fast_modinfo($course);
    $cm_info = $modinfo->get_cm($cm->id);
    \core_completion\cm_completion_details::get_instance(
        $cm_info, $params['userid']
    );

    // Completion
    $completion     = new \completion_info($course);
    $is_completed   = false;
    if ($completion->is_enabled() && $cm->completion) {
        $data         = $completion->get_data($cm_info, false, $params['userid']);
        $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                         $data->completionstate == COMPLETION_COMPLETE_PASS);
    }

    return [
        'id'           => (int)$folder->id,
        'cmid'         => (int)$cm->id,
        'name'         => format_string($folder->name),
        'intro'        => strip_tags($folder->intro ?? ''),
        'course_id'    => (int)$course->id,
        'course_name'  => $course->fullname,
        'file_count'   => count($file_list),
        'files'        => $file_list,
        'is_completed' => $is_completed,
        'view_url'     => $CFG->wwwroot . '/mod/pdfjsfolder/view.php?id=' . $cm->id,
        'timemodified' => (int)($folder->timemodified ?? 0),
    ];
}

public static function get_pdfjsfolder_detail_returns() {
    return new external_single_structure([
        'id'           => new external_value(PARAM_INT,  'PDFJSFolder ID'),
        'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
        'name'         => new external_value(PARAM_TEXT, 'Folder name'),
        'intro'        => new external_value(PARAM_TEXT, 'Description'),
        'course_id'    => new external_value(PARAM_INT,  'Course ID'),
        'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
        'file_count'   => new external_value(PARAM_INT,  'Number of files'),
        'files'        => new external_multiple_structure(
            new external_single_structure([
                'file_id'      => new external_value(PARAM_INT,  'File ID'),
                'filename'     => new external_value(PARAM_TEXT, 'File name'),
                'filesize'     => new external_value(PARAM_INT,  'File size in bytes'),
                'mimetype'     => new external_value(PARAM_TEXT, 'MIME type'),
                'file_url'     => new external_value(PARAM_RAW,  'Direct file URL'),
                'viewer_url'   => new external_value(PARAM_RAW,  'PDF viewer URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
        'view_url'     => new external_value(PARAM_RAW,  'View URL'),
        'timemodified' => new external_value(PARAM_INT,  'Last modified'),
    ]);
}

// ----- mark_pdfjsfolder_complete -----
public static function mark_pdfjsfolder_complete_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'cmid'   => new external_value(PARAM_INT, 'Course module ID'),
    ]);
}

public static function mark_pdfjsfolder_complete($userid, $cmid) {
    global $DB;

    $params = self::validate_parameters(
        self::mark_pdfjsfolder_complete_parameters(),
        ['userid' => $userid, 'cmid' => $cmid]
    );

    $cm     = get_coursemodule_from_id('pdfjsfolder', $params['cmid'], 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);

    $completion = new \completion_info($course);

    if (!$completion->is_enabled()) {
        return ['success' => false, 'message' => 'Completion not enabled for this course'];
    }

    $modinfo = get_fast_modinfo($course);
    $cm_info = $modinfo->get_cm($cm->id);

    $completion->update_state($cm_info, COMPLETION_COMPLETE, $params['userid']);

    return [
        'success' => true,
        'message' => 'Marked as complete',
        'cmid'    => (int)$params['cmid'],
        'userid'  => (int)$params['userid'],
    ];
}

public static function mark_pdfjsfolder_complete_returns() {
    return new external_single_structure([
        'success' => new external_value(PARAM_BOOL, 'Success'),
        'message' => new external_value(PARAM_TEXT, 'Message'),
        'cmid'    => new external_value(PARAM_INT,  'Course module ID'),
        'userid'  => new external_value(PARAM_INT,  'User ID'),
    ]);
}
// =========================================================
// ░░ PAGE ACTIVITY ░░
// =========================================================

public static function get_page_activities_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_page_activities($userid) {
    global $DB, $CFG;
    $params  = self::validate_parameters(self::get_page_activities_parameters(), ['userid' => $userid]);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname');
    $output  = [];

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);
        if (!array_key_exists('page', $modinfo->get_instances())) continue;

        foreach ($modinfo->get_instances_of('page') as $cm) {
            if (!$cm->uservisible) continue;
            $page = $DB->get_record('page', ['id' => $cm->instance]);
            if (!$page) continue;

            // Completion
            $completion    = new \completion_info($course);
            $is_completed  = false;
            if ($completion->is_enabled() && $cm->completion) {
                $data         = $completion->get_data($cm, false, $params['userid']);
                $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                                 $data->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $output[] = [
                'id'           => (int)$page->id,
                'cmid'         => (int)$cm->id,
                'name'         => format_string($page->name),
                'intro'        => strip_tags($page->intro ?? ''),
                'content'      => format_text($page->content ?? ''),
                'course_id'    => (int)$course->id,
                'course_name'  => $course->fullname,
                'is_completed' => $is_completed,
                'view_url'     => $CFG->wwwroot . '/mod/page/view.php?id=' . $cm->id,
                'timemodified' => (int)($page->timemodified ?? 0),
            ];
        }
    }

    return ['userid' => (int)$params['userid'], 'pages' => $output, 'total' => count($output)];
}

public static function get_page_activities_returns() {
    return new external_single_structure([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'pages'  => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'Page ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Page title'),
                'intro'        => new external_value(PARAM_TEXT, 'Intro/description'),
                'content'      => new external_value(PARAM_RAW,  'Full HTML content'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
                'view_url'     => new external_value(PARAM_RAW,  'View URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total pages'),
    ]);
}

// =========================================================
// ░░ URL ACTIVITY ░░
// =========================================================

public static function get_url_activities_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_url_activities($userid) {
    global $DB, $CFG;
    $params  = self::validate_parameters(self::get_url_activities_parameters(), ['userid' => $userid]);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname');
    $output  = [];

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);
        if (!array_key_exists('url', $modinfo->get_instances())) continue;

        foreach ($modinfo->get_instances_of('url') as $cm) {
            if (!$cm->uservisible) continue;
            $url = $DB->get_record('url', ['id' => $cm->instance]);
            if (!$url) continue;

            $completion   = new \completion_info($course);
            $is_completed = false;
            if ($completion->is_enabled() && $cm->completion) {
                $data         = $completion->get_data($cm, false, $params['userid']);
                $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                                 $data->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $output[] = [
                'id'           => (int)$url->id,
                'cmid'         => (int)$cm->id,
                'name'         => format_string($url->name),
                'intro'        => strip_tags($url->intro ?? ''),
                'externalurl'  => (string)$url->externalurl,
                'course_id'    => (int)$course->id,
                'course_name'  => $course->fullname,
                'is_completed' => $is_completed,
                'view_url'     => $CFG->wwwroot . '/mod/url/view.php?id=' . $cm->id,
                'timemodified' => (int)($url->timemodified ?? 0),
            ];
        }
    }

    return ['userid' => (int)$params['userid'], 'urls' => $output, 'total' => count($output)];
}

public static function get_url_activities_returns() {
    return new external_single_structure([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'urls'   => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'URL ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Name'),
                'intro'        => new external_value(PARAM_TEXT, 'Description'),
                'externalurl'  => new external_value(PARAM_RAW,  'The actual URL'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
                'view_url'     => new external_value(PARAM_RAW,  'Moodle view URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total URLs'),
    ]);
}

// =========================================================
// ░░ ZOOM MEETING ░░
// =========================================================

public static function get_zoom_meetings_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_zoom_meetings($userid) {
    global $DB, $CFG;
    $params  = self::validate_parameters(self::get_zoom_meetings_parameters(), ['userid' => $userid]);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname');
    $output  = [];

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);
        if (!array_key_exists('zoom', $modinfo->get_instances())) continue;

        foreach ($modinfo->get_instances_of('zoom') as $cm) {
            if (!$cm->uservisible) continue;
            $zoom = $DB->get_record('zoom', ['id' => $cm->instance]);
            if (!$zoom) continue;

            $completion   = new \completion_info($course);
            $is_completed = false;
            if ($completion->is_enabled() && $cm->completion) {
                $data         = $completion->get_data($cm, false, $params['userid']);
                $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                                 $data->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $now        = time();
            $status     = 'upcoming';
            if ($zoom->start_time <= $now && ($zoom->start_time + ($zoom->duration * 60)) >= $now) {
                $status = 'live';
            } elseif (($zoom->start_time + ($zoom->duration * 60)) < $now) {
                $status = 'ended';
            }

            $output[] = [
                'id'            => (int)$zoom->id,
                'cmid'          => (int)$cm->id,
                'name'          => format_string($zoom->name),
                'intro'         => strip_tags($zoom->intro ?? ''),
                'course_id'     => (int)$course->id,
                'course_name'   => $course->fullname,
                'meeting_id'    => (string)($zoom->meeting_id ?? ''),
                'join_url'      => (string)($zoom->join_url ?? ''),
                'start_time'    => (int)($zoom->start_time ?? 0),
                'duration'      => (int)($zoom->duration ?? 0),
                'status'        => $status,
                'meeting_type'  => (int)($zoom->type ?? 2),
                'is_webinar'    => (bool)($zoom->webinar ?? false),
                'password'      => (string)($zoom->password ?? ''),
                'is_completed'  => $is_completed,
                'view_url'      => $CFG->wwwroot . '/mod/zoom/view.php?id=' . $cm->id,
                'timemodified'  => (int)($zoom->timemodified ?? 0),
            ];
        }
    }

    return ['userid' => (int)$params['userid'], 'meetings' => $output, 'total' => count($output)];
}

public static function get_zoom_meetings_returns() {
    return new external_single_structure([
        'userid'   => new external_value(PARAM_INT, 'User ID'),
        'meetings' => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'Zoom activity ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Meeting name'),
                'intro'        => new external_value(PARAM_TEXT, 'Description'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'meeting_id'   => new external_value(PARAM_TEXT, 'Zoom meeting ID'),
                'join_url'     => new external_value(PARAM_RAW,  'Join URL'),
                'start_time'   => new external_value(PARAM_INT,  'Start unix timestamp'),
                'duration'     => new external_value(PARAM_INT,  'Duration in minutes'),
                'status'       => new external_value(PARAM_TEXT, 'upcoming/live/ended'),
                'meeting_type' => new external_value(PARAM_INT,  '1=instant 2=scheduled 3=recurring'),
                'is_webinar'   => new external_value(PARAM_BOOL, 'Is webinar?'),
                'password'     => new external_value(PARAM_TEXT, 'Meeting password'),
                'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
                'view_url'     => new external_value(PARAM_RAW,  'Moodle view URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total meetings'),
    ]);
}

// =========================================================
// ░░ GOOGLE MEET ░░
// =========================================================

public static function get_googlemeet_activities_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_googlemeet_activities($userid) {
    global $DB, $CFG;
    $params  = self::validate_parameters(self::get_googlemeet_activities_parameters(), ['userid' => $userid]);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname');
    $output  = [];

    // Detect Google Meet table name
    $meet_table = self::detect_table(['googlemeet', 'google_meet', 'mod_googlemeet']);
    $mod_name   = $meet_table ?? 'googlemeet';

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);
        if (!array_key_exists($mod_name, $modinfo->get_instances())) continue;

        foreach ($modinfo->get_instances_of($mod_name) as $cm) {
            if (!$cm->uservisible) continue;
            $meet = $meet_table ? $DB->get_record($meet_table, ['id' => $cm->instance]) : null;
            if (!$meet) continue;

            $completion   = new \completion_info($course);
            $is_completed = false;
            if ($completion->is_enabled() && $cm->completion) {
                $data         = $completion->get_data($cm, false, $params['userid']);
                $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                                 $data->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $now    = time();
            $status = 'upcoming';
            if (!empty($meet->started) && $meet->started) {
                $status = 'live';
            } elseif (!empty($meet->starttime) && $meet->starttime < $now) {
                $status = 'ended';
            }

            $output[] = [
                'id'           => (int)$meet->id,
                'cmid'         => (int)$cm->id,
                'name'         => format_string($meet->name),
                'intro'        => strip_tags($meet->intro ?? ''),
                'course_id'    => (int)$course->id,
                'course_name'  => $course->fullname,
                'meeting_url'  => (string)($meet->url ?? $meet->meetingurl ?? $meet->joinurl ?? ''),
                'start_time'   => (int)($meet->starttime ?? $meet->timestart ?? 0),
                'status'       => $status,
                'is_completed' => $is_completed,
                'view_url'     => $CFG->wwwroot . '/mod/' . $mod_name . '/view.php?id=' . $cm->id,
                'timemodified' => (int)($meet->timemodified ?? 0),
            ];
        }
    }

    return ['userid' => (int)$params['userid'], 'meetings' => $output, 'total' => count($output)];
}

public static function get_googlemeet_activities_returns() {
    return new external_single_structure([
        'userid'   => new external_value(PARAM_INT, 'User ID'),
        'meetings' => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'Activity ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Meeting name'),
                'intro'        => new external_value(PARAM_TEXT, 'Description'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'meeting_url'  => new external_value(PARAM_RAW,  'Google Meet join URL'),
                'start_time'   => new external_value(PARAM_INT,  'Start timestamp'),
                'status'       => new external_value(PARAM_TEXT, 'upcoming/live/ended'),
                'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
                'view_url'     => new external_value(PARAM_RAW,  'Moodle view URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total Google Meet activities'),
    ]);
}

// =========================================================
// ░░ GO1 CONTENT ░░
// =========================================================

public static function get_go1_content_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_go1_content($userid) {
    global $DB, $CFG;
    $params  = self::validate_parameters(self::get_go1_content_parameters(), ['userid' => $userid]);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname');
    $output  = [];

    // Detect GO1 table
    $go1_table  = self::detect_table(['go1', 'go1content', 'go1_content']);
    $go1_modname = $go1_table ?? 'go1';

    foreach ($courses as $course) {
        $modinfo = get_fast_modinfo($course);
        if (!array_key_exists($go1_modname, $modinfo->get_instances())) continue;

        foreach ($modinfo->get_instances_of($go1_modname) as $cm) {
            if (!$cm->uservisible) continue;
            $go1 = $go1_table ? $DB->get_record($go1_table, ['id' => $cm->instance]) : null;
            if (!$go1) continue;

            $completion   = new \completion_info($course);
            $is_completed = false;
            if ($completion->is_enabled() && $cm->completion) {
                $data         = $completion->get_data($cm, false, $params['userid']);
                $is_completed = ($data->completionstate == COMPLETION_COMPLETE ||
                                 $data->completionstate == COMPLETION_COMPLETE_PASS);
            }

            $output[] = [
                'id'           => (int)$go1->id,
                'cmid'         => (int)$cm->id,
                'name'         => format_string($go1->name),
                'intro'        => strip_tags($go1->intro ?? ''),
                'course_id'    => (int)$course->id,
                'course_name'  => $course->fullname,
                'lo_id'        => (string)($go1->lo_id ?? $go1->loid ?? ''),
                'content_type' => (string)($go1->type ?? $go1->content_type ?? 'course'),
                'launch_url'   => (string)($go1->url ?? $go1->launchurl ?? ''),
                'thumbnail'    => (string)($go1->image ?? $go1->thumbnail ?? ''),
                'duration'     => (int)($go1->duration ?? 0),
                'is_completed' => $is_completed,
                'view_url'     => $CFG->wwwroot . '/mod/' . $go1_modname . '/view.php?id=' . $cm->id,
                'timemodified' => (int)($go1->timemodified ?? 0),
            ];
        }
    }

    return ['userid' => (int)$params['userid'], 'content' => $output, 'total' => count($output)];
}

public static function get_go1_content_returns() {
    return new external_single_structure([
        'userid'  => new external_value(PARAM_INT, 'User ID'),
        'content' => new external_multiple_structure(
            new external_single_structure([
                'id'           => new external_value(PARAM_INT,  'GO1 activity ID'),
                'cmid'         => new external_value(PARAM_INT,  'Course module ID'),
                'name'         => new external_value(PARAM_TEXT, 'Content name'),
                'intro'        => new external_value(PARAM_TEXT, 'Description'),
                'course_id'    => new external_value(PARAM_INT,  'Course ID'),
                'course_name'  => new external_value(PARAM_TEXT, 'Course name'),
                'lo_id'        => new external_value(PARAM_TEXT, 'GO1 learning object ID'),
                'content_type' => new external_value(PARAM_TEXT, 'Type: course/video/document'),
                'launch_url'   => new external_value(PARAM_RAW,  'GO1 launch URL'),
                'thumbnail'    => new external_value(PARAM_RAW,  'Thumbnail image URL'),
                'duration'     => new external_value(PARAM_INT,  'Duration in seconds'),
                'is_completed' => new external_value(PARAM_BOOL, 'Completed?'),
                'view_url'     => new external_value(PARAM_RAW,  'Moodle view URL'),
                'timemodified' => new external_value(PARAM_INT,  'Last modified'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total GO1 content items'),
    ]);
}
public static function get_ilt_activities_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}
public static function get_ilt_activities($userid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_ilt_activities_parameters(),
        ['userid' => $userid]
    );

    $courses = enrol_get_users_courses(
        $params['userid'],
        true,
        'id,fullname'
    );

    $output = [];

    foreach ($courses as $course) {

        $modinfo = get_fast_modinfo($course);

        if (!isset($modinfo->instances['ilt'])) {
            continue;
        }

        foreach ($modinfo->instances['ilt'] as $cm) {

            if (!$cm->uservisible) {
                continue;
            }

            $ilt = $DB->get_record('ilt', [
                'id' => $cm->instance
            ]);

            if (!$ilt) {
                continue;
            }

            $completion = new completion_info($course);

            $completed = false;

            if ($completion->is_enabled() && $cm->completion) {

                $data = $completion->get_data(
                    $cm,
                    false,
                    $params['userid']
                );

                $completed =
                    $data->completionstate == COMPLETION_COMPLETE ||
                    $data->completionstate == COMPLETION_COMPLETE_PASS;
            }

            $sessions = $DB->get_records(
                'ilt_sessions',
                ['ilt' => $ilt->id]
            );

            $sessiondata = [];

            foreach ($sessions as $session) {

                $sessiondata[] = [
                    'sessionid' => (int)$session->id,
                    'startdate' => (int)($session->datetimeknown ?? 0),
                    'capacity'  => (int)($session->capacity ?? 0),
                ];
            }

            $output[] = [
                'id'            => (int)$ilt->id,
                'cmid'          => (int)$cm->id,
                'name'          => format_string($ilt->name),
                'intro'         => strip_tags($ilt->intro ?? ''),
                'courseid'      => (int)$course->id,
                'coursename'    => $course->fullname,
                'sessions'      => $sessiondata,
                'is_completed'  => $completed,
                'view_url'      => $CFG->wwwroot .
                                   '/mod/ilt/view.php?id=' .
                                   $cm->id,
            ];
        }
    }

    return [
        'userid' => (int)$params['userid'],
        'activities' => $output,
        'total' => count($output)
    ];
}
public static function get_ilt_activities_returns() {
    return new external_single_structure([
        'userid' => new external_value(PARAM_INT, 'User ID'),

        'activities' => new external_multiple_structure(
            new external_single_structure([

                'id' => new external_value(
                    PARAM_INT,
                    'ILT ID'
                ),

                'cmid' => new external_value(
                    PARAM_INT,
                    'Course Module ID'
                ),

                'name' => new external_value(
                    PARAM_TEXT,
                    'ILT Name'
                ),

                'intro' => new external_value(
                    PARAM_RAW,
                    'Description'
                ),

                'courseid' => new external_value(
                    PARAM_INT,
                    'Course ID'
                ),

                'coursename' => new external_value(
                    PARAM_TEXT,
                    'Course Name'
                ),

                'sessions' => new external_multiple_structure(
                    new external_single_structure([
                        'sessionid' => new external_value(
                            PARAM_INT,
                            'Session ID'
                        ),
                        'startdate' => new external_value(
                            PARAM_INT,
                            'Start Date'
                        ),
                        'capacity' => new external_value(
                            PARAM_INT,
                            'Capacity'
                        ),
                    ])
                ),

                'is_completed' => new external_value(
                    PARAM_BOOL,
                    'Completed'
                ),

                'view_url' => new external_value(
                    PARAM_RAW,
                    'View URL'
                ),
            ])
        ),

        'total' => new external_value(
            PARAM_INT,
            'Total activities'
        ),
    ]);
}
private static function lp_seconds_to_time($inputSeconds) {
    if ($inputSeconds <= 0) return '';
    $sections = [
        'day'    => (int)floor($inputSeconds / 86400),
        'hour'   => (int)floor(($inputSeconds % 86400) / 3600),
        'minute' => (int)floor(($inputSeconds % 3600) / 60),
        'second' => (int)ceil($inputSeconds % 60),
    ];
    $parts = [];
    foreach ($sections as $name => $value) {
        if ($value > 0) {
            $parts[] = $value . ' ' . $name . ($value == 1 ? '' : 's');
        }
    }
    return implode(', ', $parts);
}
 
// ----- HELPER: get course thumbnail URL -----
private static function lp_get_course_image($courseid) {
    global $CFG, $DB, $OUTPUT;
    $context = \context_course::instance($courseid);
    $fs      = get_file_storage();
    $files   = $fs->get_area_files($context->id, 'course', 'overviewfiles', 0);
    foreach ($files as $f) {
        if (!$f->is_directory()) {
            return $CFG->wwwroot . '/pluginfile.php/' . $context->id
                 . '/course/overviewfiles/' . $f->get_filename();
        }
    }
    return $CFG->wwwroot . '/theme/image.php/remui/core/1/course_defaultimage';
}
 
// =========================================================
// 1. GET LEARNING PATHS LIST
//    Based on: main.php → get_activity_data()
//    Tables: learningpaths, learningpath_users, learningpath_courses
//    Screen: Learning Path list (name, description, progress, course count)
// =========================================================
 
public static function get_learning_paths_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}
 
public static function get_learning_paths($userid) {
    global $DB, $CFG;
 
    $params = self::validate_parameters(
        self::get_learning_paths_parameters(),
        ['userid' => $userid]
    );
 
    $uid = $params['userid'];
 
    // Get LPs assigned to this user — exact query from main.php
    $sql = "SELECT l.*
            FROM {learningpaths} l
            INNER JOIN {learningpath_users} lu ON l.id = lu.learningpathid
            WHERE lu.userid = :userid
              AND l.publish = 1
              AND l.deleted = 0
            ORDER BY l.id ASC";
 
    $lps = $DB->get_records_sql($sql, ['userid' => $uid]);
 
    $output = [];
 
    foreach ($lps as $lp) {
 
        // Course count
        $courses = $DB->get_records('learningpath_courses', ['learningpathid' => $lp->id]);
        $totalcourses    = 0;
        $completedcourses = 0;
 
        foreach ($courses as $c) {
            $course = $DB->get_record('course', ['id' => $c->courseid]);
            if (!$course) continue;
            $progress = \core_completion\progress::get_course_progress_percentage($course, $uid);
            $progress = (int)floor($progress ?? 0);
            $totalcourses++;
            if ($progress >= 100) $completedcourses++;
        }
 
        // Progress percentage — exact logic from main.php
        $progressRounded = ($totalcourses > 0)
            ? (int)round(($completedcourses / $totalcourses) * 100)
            : 0;
 
        // Status label
        if ($progressRounded >= 100) {
            $statuslabel = 'Completed';
            $buttontext  = 'Review';
        } else if ($progressRounded > 0) {
            $statuslabel = 'In Progress';
            $buttontext  = 'Continue Learning';
        } else {
            $statuslabel = 'Not Started';
            $buttontext  = 'Start Learning';
        }
 
        // Description — stored as JSON {text: "..."}
        $description = '';
        if (!empty($lp->description)) {
            $decoded = json_decode($lp->description, true);
            $description = $decoded['text'] ?? strip_tags($lp->description);
        }
 
        // Duration from start/end dates
        $differenceInSeconds = ($lp->enddate > 0 && $lp->startdate > 0)
            ? ($lp->enddate - $lp->startdate) : 0;
        $duration = self::lp_seconds_to_time($differenceInSeconds);
 
        // LP image URL
        $imageurl = $CFG->wwwroot . '/local/learningpaths/pluginfile.php?learningpathid=' . $lp->id . '&t=';
 
        // View URL
        $viewurl = $CFG->wwwroot . '/blocks/learningpathview/lp_view_course.php?id=' . $lp->id;
 
        $output[] = [
            'lpid'          => (int)$lp->id,
            'lpname'        => (string)$lp->name,
            'description'   => (string)$description,
            'imageurl'      => (string)$imageurl,
            'nocourses'     => $totalcourses,
            'duration'      => (string)$duration,
            'startdate'     => date('Y-m-d', $lp->startdate),
            'enddate'       => date('Y-m-d', $lp->enddate),
            'credits'       => (string)($lp->credits ?? ''),
            'progress'      => $progressRounded,
            'statuslabel'   => $statuslabel,
            'buttontext'    => $buttontext,
            'viewurl'       => $viewurl,
        ];
    }
 
    return [
        'learningpaths' => $output,
        'total'         => count($output),
    ];
}
 
public static function get_learning_paths_returns() {
    return new external_single_structure([
        'learningpaths' => new external_multiple_structure(
            new external_single_structure([
                'lpid'        => new external_value(PARAM_INT,  'Learning Path ID'),
                'lpname'      => new external_value(PARAM_TEXT, 'LP name → card title'),
               'description' => new external_value(PARAM_RAW, 'Description'),
                'imageurl'    => new external_value(PARAM_RAW,  'LP image URL'),
                'nocourses'   => new external_value(PARAM_INT,  'Number of courses → "2 courses"'),
                'duration'    => new external_value(PARAM_TEXT, 'Duration string'),
                'startdate'   => new external_value(PARAM_TEXT, 'Start date Y-m-d'),
                'enddate'     => new external_value(PARAM_TEXT, 'End date Y-m-d'),
                'credits'     => new external_value(PARAM_TEXT, 'Credits'),
                'progress'    => new external_value(PARAM_INT,  'Progress % → progress bar + "38%"'),
                'statuslabel' => new external_value(PARAM_TEXT, 'Not Started / In Progress / Completed'),
                'buttontext'  => new external_value(PARAM_TEXT, 'Start / Continue / Review'),
                'viewurl'     => new external_value(PARAM_TEXT, 'Web view URL'),
            ])
        ),
        'total' => new external_value(PARAM_INT, 'Total learning paths'),
    ]);
}
 
// =========================================================
// 2. GET COURSES INSIDE A LEARNING PATH
//    Based on: lpviewcourse.php → get_course_data()
//    Tables: learningpath_courses, course, learningpath_course_prereq
//    Screen: LP detail — Step 1, Step 2 with lock/progress
// =========================================================
 
public static function get_lp_courses_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'lpid'   => new external_value(PARAM_INT, 'Learning Path ID'),
    ]);
}
 
public static function get_lp_courses($userid, $lpid) {
    global $DB, $CFG;
 
    $params = self::validate_parameters(
        self::get_lp_courses_parameters(),
        ['userid' => $userid, 'lpid' => $lpid]
    );
 
    $uid  = $params['userid'];
    $lpid = $params['lpid'];
 
    // Verify LP exists
    $lp = $DB->get_record('learningpaths', ['id' => $lpid, 'deleted' => 0], '*', MUST_EXIST);
 
    // Get LP header info
    $description = '';
    if (!empty($lp->description)) {
        $decoded = json_decode($lp->description, true);
        $description = $decoded['text'] ?? strip_tags($lp->description);
    }
 
    // Get LP overall progress
    $all_courses   = $DB->get_records('learningpath_courses', ['learningpathid' => $lpid]);
    $total_lp      = 0;
    $completed_lp  = 0;
    foreach ($all_courses as $c) {
        $course = $DB->get_record('course', ['id' => $c->courseid]);
        if (!$course) continue;
        $prog = (int)floor(\core_completion\progress::get_course_progress_percentage($course, $uid) ?? 0);
        $total_lp++;
        if ($prog >= 100) $completed_lp++;
    }
    $lp_progress = $total_lp > 0 ? (int)round(($completed_lp / $total_lp) * 100) : 0;
 
    // Get courses IN ORDER — exact from lpviewcourse.php
    $course_modules = $DB->get_records_sql(
        "SELECT * FROM {learningpath_courses}
         WHERE learningpathid = ?
         ORDER BY id ASC",
        [$lpid]
    );
 
    $courses_output = [];
    $step = 1;
 
    foreach ($course_modules as $keyvalue) {
 
        $getcour = $DB->get_record('course', ['id' => $keyvalue->courseid]);
        if (!$getcour) { $step++; continue; }
 
        // Progress for this course
        $progressdata = \core_completion\progress::get_course_progress_percentage($getcour, $uid);
        $percentage   = (int)floor($progressdata ?? 0);
 
        // Prerequisite check — exact from lpviewcourse.php
        $courserepre = $DB->get_record('learningpath_course_prereq', [
            'learningpath_courseid' => $keyvalue->id
        ]);
 
        $islocked   = false;
        $prereqname = '';
 
        if (!empty($courserepre) && !empty($courserepre->prerequisite)) {
            $precourse = $DB->get_record('course', ['id' => $courserepre->prerequisite]);
            if ($precourse) {
                $prereqname = $precourse->fullname;
                $preprogress = (int)floor(
                    \core_completion\progress::get_course_progress_percentage($precourse, $uid) ?? 0
                );
                if ($preprogress < 100) {
                    $islocked = true;
                }
            }
        }
 
        // Duration
        $diffSecs = ($getcour->enddate > 0 && $getcour->startdate > 0)
            ? ($getcour->enddate - $getcour->startdate) : 0;
        $duration = self::lp_seconds_to_time($diffSecs);
 
        // Status — exact match from lpviewcourse.php
        if ($percentage >= 100) {
            $status         = 'completed';
            $timelineicon   = 'check';
            $statuslabel    = 'Done';
            $courselink     = $CFG->wwwroot . '/local/incourse/index.php?id=' . $getcour->id;
        } else if ($islocked) {
            $status         = 'locked';
            $timelineicon   = 'lock';
            $statuslabel    = 'Locked';
            $courselink     = '';
        } else if ($percentage > 0) {
            $status         = 'inprogress';
            $timelineicon   = 'play';
            $statuslabel    = 'In Progress';
            $courselink     = $CFG->wwwroot . '/local/incourse/index.php?id=' . $getcour->id;
        } else {
            $status         = 'notstarted';
            $timelineicon   = 'play';
            $statuslabel    = 'Not Started';
            $courselink     = $CFG->wwwroot . '/local/incourse/index.php?id=' . $getcour->id;
        }
 
        $courses_output[] = [
            'step'          => $step,
            'courseid'      => (int)$getcour->id,
            'coursename'    => (string)$getcour->fullname,
            'coursedesc'    => strip_tags($getcour->summary ?? ''),
            'courseimage'   => (string)self::lp_get_course_image($getcour->id),
            'courselink'    => (string)$courselink,
            'progress'      => $percentage,
            'duration'      => (string)$duration,
            'startdate'     => date('Y-m-d', $getcour->startdate),
            'enddate'       => $getcour->enddate ? date('Y-m-d', $getcour->enddate) : '',
            'status'        => $status,
            'statuslabel'   => $statuslabel,
            'timelineicon'  => $timelineicon,
            'islocked'      => $islocked,
            'prereqname'    => (string)$prereqname,
            'locktext'      => $islocked ? 'Complete previous courses' : '',
        ];
 
        $step++;
    }
 
    // Find start/resume button URL — exact from lpviewcourse.php
    $mainurl    = '';
    $buttontext = 'Start Learning';
 
    if (!empty($courses_output)) {
        // Find resume course (first in-progress)
        $resumecourse = null;
        foreach ($courses_output as $c) {
            if ($c['progress'] > 0 && $c['progress'] < 100) {
                $resumecourse = $c;
                break;
            }
        }
 
        if ($lp_progress == 0) {
            $buttontext = 'Start Learning';
            $mainurl    = $courses_output[0]['courselink'];
        } else if ($resumecourse) {
            $buttontext = 'Resume Learning';
            $mainurl    = $resumecourse['courselink'];
        } else {
            $buttontext = 'Review';
            $mainurl    = $courses_output[0]['courselink'];
        }
    }
 
    return [
        'lpid'        => (int)$lpid,
        'lpname'      => (string)$lp->name,
        'description' => (string)$description,
        'lp_progress' => $lp_progress,
        'buttontext'  => $buttontext,
        'mainurl'     => $mainurl,
        'courses'     => $courses_output,
        'totalcourses'=> count($courses_output),
    ];
}
 
public static function get_lp_courses_returns() {
    return new external_single_structure([
        'lpid'         => new external_value(PARAM_INT,  'LP ID'),
        'lpname'       => new external_value(PARAM_TEXT, 'LP name'),
        'description' => new external_value(PARAM_RAW, 'Description'),
        'lp_progress'  => new external_value(PARAM_INT,  'Overall LP progress %'),
        'buttontext'   => new external_value(PARAM_TEXT, 'Start / Resume / Review'),
        'mainurl'      => new external_value(PARAM_TEXT, 'Main action URL'),
        'totalcourses' => new external_value(PARAM_INT,  'Number of courses'),
        'courses' => new external_multiple_structure(
            new external_single_structure([
                'step'         => new external_value(PARAM_INT,  'Step number → Step 1, Step 2'),
                'courseid'     => new external_value(PARAM_INT,  'Course ID'),
                'coursename'   => new external_value(PARAM_TEXT, 'Course name'),
                'coursedesc'   => new external_value(PARAM_TEXT, 'Course description'),
                'courseimage'  => new external_value(PARAM_RAW,  'Course thumbnail URL'),
                'courselink'   => new external_value(PARAM_TEXT, 'Course URL (empty if locked)'),
                'progress'     => new external_value(PARAM_INT,  'Progress % → progress bar'),
                'duration'     => new external_value(PARAM_TEXT, 'Duration string'),
                'startdate'    => new external_value(PARAM_TEXT, 'Start date'),
                'enddate'      => new external_value(PARAM_TEXT, 'End date'),
                'status'       => new external_value(PARAM_TEXT, 'completed/inprogress/notstarted/locked'),
                'statuslabel'  => new external_value(PARAM_TEXT, 'Done / In Progress / Not Started / Locked'),
                'timelineicon' => new external_value(PARAM_TEXT, 'check/play/lock → timeline icon'),
                'islocked'     => new external_value(PARAM_BOOL, 'Is course locked by prerequisite?'),
                'prereqname'   => new external_value(PARAM_TEXT, 'Prerequisite course name'),
                'locktext'     => new external_value(PARAM_TEXT, '"Complete previous courses" if locked'),
            ])
        ),
    ]);
}
 
// =========================================================
// 3. MARK LP COURSE COMPLETE
//    Triggers course completion manually
// =========================================================
 
public static function finish_lp_course_parameters() {
    return new external_function_parameters([
        'userid'   => new external_value(PARAM_INT, 'User ID'),
        'courseid' => new external_value(PARAM_INT, 'Course ID'),
        'lpid'     => new external_value(PARAM_INT, 'Learning Path ID'),
    ]);
}
 
public static function finish_lp_course($userid, $courseid, $lpid) {
    global $DB,$CFG;
 require_once($CFG->libdir . '/completionlib.php');
    $params = self::validate_parameters(
        self::finish_lp_course_parameters(),
        ['userid' => $userid, 'courseid' => $courseid, 'lpid' => $lpid]
    );
 
    // Mark course complete using Moodle completion API
    $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
    $completion = new \completion_info($course);
 
    if ($completion->is_enabled()) {
        $completion->mark_course_completions(false, false, $params['userid']);
    }
 
    // Recalculate LP progress
    $courses = $DB->get_records('learningpath_courses', ['learningpathid' => $params['lpid']]);
    $total = 0; $completed = 0;
    foreach ($courses as $c) {
        $c2 = $DB->get_record('course', ['id' => $c->courseid]);
        if (!$c2) continue;
        $prog = (int)floor(\core_completion\progress::get_course_progress_percentage($c2, $params['userid']) ?? 0);
        $total++;
        if ($prog >= 100) $completed++;
    }
    $new_progress = $total > 0 ? (int)round(($completed / $total) * 100) : 0;
 
    return [
        'success'      => true,
        'message'      => 'Course marked complete',
        'lp_progress'  => $new_progress,
    ];
}
 
public static function finish_lp_course_returns() {
    return new external_single_structure([
        'success'     => new external_value(PARAM_BOOL, 'Success'),
        'message'     => new external_value(PARAM_TEXT, 'Message'),
        'lp_progress' => new external_value(PARAM_INT,  'Updated LP progress %'),
    ]);
}
// =========================================================
// ░░ ATTENDANCE — USER SCREEN ░░
// =========================================================

public static function get_my_attendance_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
        'filter' => new external_value(PARAM_TEXT,
            'all | attended | pending | absent',
            VALUE_DEFAULT, 'all'),
    ]);
}

public static function get_my_attendance($userid, $filter = 'all') {
    global $DB, $CFG;

    $params  = self::validate_parameters(
        self::get_my_attendance_parameters(),
        ['userid' => $userid, 'filter' => $filter]
    );

    $user    = $DB->get_record('user',
        ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);
    $courses = enrol_get_users_courses($params['userid'], true, 'id, fullname, shortname');

    $output        = [];
    $total_attended = 0;
    $total_pending  = 0;
    $total_absent   = 0;
    $total_points   = 0;

    foreach ($courses as $course) {
        // Get all attendance instances in this course
        $attendances = $DB->get_records('attendance', ['course' => $course->id]);

        foreach ($attendances as $attendance) {
            $cm = get_coursemodule_from_instance('attendance', $attendance->id, $course->id);
            if (!$cm || !$cm->visible) continue;

            // Get all sessions for this attendance
            $sessions = $DB->get_records('attendance_sessions',
                ['attendanceid' => $attendance->id],
                'sessdate ASC'
            );

            foreach ($sessions as $session) {

                // Get user's log for this session
                $log = $DB->get_record('attendance_log', [
                    'sessionid' => $session->id,
                    'studentid' => $params['userid'],
                ]);

                // Get status details
                $status_obj  = null;
                $status_text = 'Pending';
                $status_code = 'pending';
                $points      = 0;
                $method      = '';

                if ($log && !empty($log->statusid)) {
                    $status_obj = $DB->get_record('attendance_statuses',
                        ['id' => $log->statusid]);
                }

                if ($status_obj) {
                    $acronym = strtoupper(trim($status_obj->acronym ?? ''));
                    $grade   = (float)($status_obj->grade ?? 0);
                    $points  = (int)$grade;

                    // Map status acronym to screen tags
                    if (in_array($acronym, ['P', 'A', 'ATT', 'ATTENDED', 'PRESENT'])) {
                        $status_text = 'Attended';
                        $status_code = 'attended';
                        $total_attended++;
                        $total_points += $points;
                    } elseif (in_array($acronym, ['AB', 'ABS', 'ABSENT'])) {
                        $status_text = 'Absent';
                        $status_code = 'absent';
                        $total_absent++;
                    } elseif (in_array($acronym, ['L', 'LATE'])) {
                        $status_text = 'Late';
                        $status_code = 'late';
                        $total_attended++;
                        $total_points += $points;
                    } elseif (in_array($acronym, ['E', 'EX', 'EXCUSED'])) {
                        $status_text = 'Excused';
                        $status_code = 'excused';
                    } else {
                        $status_text = $status_obj->description ?? $acronym;
                        $status_code = 'attended';
                        $total_attended++;
                        $total_points += $points;
                    }

                    // Attendance method
                    if (!empty($log->timetaken)) {
                        if (!empty($session->automark) && $session->automark == 2) {
                            $method = 'QR scanned';
                        } elseif (!empty($log->ipaddress)) {
                            $method = 'QR scanned';
                        } else {
                            $method = 'Marked by trainer';
                        }
                        // Check remarks
                        if (!empty($log->remarks)) {
                            $method = $log->remarks;
                        }
                    } else {
                        $method = 'Marked by trainer';
                    }

                } else {
                    // No log = Pending (future) or Absent (past)
                    $now = time();
                    if ($session->sessdate > $now) {
                        $status_text = 'Pending';
                        $status_code = 'pending';
                        $total_pending++;
                    } else {
                        $status_text = 'Pending';
                        $status_code = 'pending';
                        $total_pending++;
                    }
                    $method = 'Regular class session';
                }

                // Apply filter
                if ($params['filter'] !== 'all' && $params['filter'] !== $status_code) {
                    continue;
                }

                // Build time string — e.g. "1PM - 3PM"
                $start_time  = userdate($session->sessdate, '%I%p');
                $end_time    = userdate(
                    $session->sessdate + ($session->duration ?? 0),
                    '%I%p'
                );
                // Remove leading zero — 01PM → 1PM
                $start_time  = ltrim($start_time, '0');
                $end_time    = ltrim($end_time, '0');
                $time_range  = $start_time . ' - ' . $end_time;

                $output[] = [
                    'session_id'    => (int)$session->id,
                    'attendance_id' => (int)$attendance->id,
                    'cmid'          => (int)$cm->id,
                    'course_id'     => (int)$course->id,
                    'course_name'   => $course->fullname,

                    // ---- Screen fields ----
                    'title'         => format_string($attendance->name),
                    'status_text'   => $status_text,       // Attended / Pending / Absent
                    'status_code'   => $status_code,       // attended / pending / absent / late
                    'date'          => userdate($session->sessdate, '%a %d %b %Y'), // Thu 28 May 2026
                    'date_timestamp'=> (int)$session->sessdate,
                    'time_range'    => $time_range,        // 1PM - 3PM
                    'duration'      => (int)($session->duration ?? 0),
                    'method'        => $method,            // QR scanned / Marked by trainer / Regular class session
                    'points'        => $points,            // 50 pts / 0 pts
                    'description'   => strip_tags($session->description ?? ''),
                    'is_attended'   => ($status_code === 'attended' || $status_code === 'late'),
                    'is_pending'    => ($status_code === 'pending'),
                    'view_url'      => $CFG->wwwroot . '/mod/attendance/view.php?id=' . $cm->id,
                ];
            }
        }
    }

    // Sort by date DESC — latest first
    usort($output, fn($a, $b) => $b['date_timestamp'] - $a['date_timestamp']);

    return [
        'userid'         => (int)$params['userid'],
        'fullname'       => fullname($user),
        'filter'         => $params['filter'],
        'sessions'       => $output,
        'total'          => count($output),
        'total_attended' => $total_attended,
        'total_pending'  => $total_pending,
        'total_absent'   => $total_absent,
        'total_points'   => $total_points,
    ];
}

public static function get_my_attendance_returns() {
    return new external_single_structure([
        'userid'         => new external_value(PARAM_INT,  'User ID'),
        'fullname'       => new external_value(PARAM_TEXT, 'User full name'),
        'filter'         => new external_value(PARAM_TEXT, 'Filter applied'),
        'sessions'       => new external_multiple_structure(
            new external_single_structure([
                'session_id'     => new external_value(PARAM_INT,  'Session ID'),
                'attendance_id'  => new external_value(PARAM_INT,  'Attendance activity ID'),
                'cmid'           => new external_value(PARAM_INT,  'Course module ID'),
                'course_id'      => new external_value(PARAM_INT,  'Course ID'),
                'course_name'    => new external_value(PARAM_TEXT, 'Course name'),
                'title'          => new external_value(PARAM_TEXT, 'Session/Course title → Blended Learning Course'),
                'status_text'    => new external_value(PARAM_TEXT, 'Attended / Pending / Absent / Late'),
                'status_code'    => new external_value(PARAM_TEXT, 'attended / pending / absent / late / excused'),
                'date'           => new external_value(PARAM_TEXT, 'Thu 28 May 2026'),
                'date_timestamp' => new external_value(PARAM_INT,  'Unix timestamp'),
                'time_range'     => new external_value(PARAM_TEXT, '1PM - 3PM'),
                'duration'       => new external_value(PARAM_INT,  'Duration in seconds'),
                'method'         => new external_value(PARAM_TEXT, 'QR scanned / Marked by trainer / Regular class session'),
                'points'         => new external_value(PARAM_INT,  'Points earned e.g. 50'),
                'description'    => new external_value(PARAM_TEXT, 'Session description'),
                'is_attended'    => new external_value(PARAM_BOOL, 'True if attended/late'),
                'is_pending'     => new external_value(PARAM_BOOL, 'True if pending'),
                'view_url'       => new external_value(PARAM_RAW,  'Moodle view URL'),
            ])
        ),
        'total'          => new external_value(PARAM_INT, 'Total sessions'),
        'total_attended' => new external_value(PARAM_INT, 'Attended count'),
        'total_pending'  => new external_value(PARAM_INT, 'Pending count'),
        'total_absent'   => new external_value(PARAM_INT, 'Absent count'),
        'total_points'   => new external_value(PARAM_INT, 'Total points earned'),
    ]);
}
// =========================================================
// ░░ QR SCAN — MARK ATTENDANCE ░░
// =========================================================

// ----- get_session_qr_info -----
// Called first to check if session allows QR scanning
public static function get_session_qr_info_parameters() {
    return new external_function_parameters([
        'userid'    => new external_value(PARAM_INT,  'User ID'),
        'sessionid' => new external_value(PARAM_INT,  'Session ID'),
    ]);
}

public static function get_session_qr_info($userid, $sessionid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_session_qr_info_parameters(),
        ['userid' => $userid, 'sessionid' => $sessionid]
    );

    // Get session
    $session = $DB->get_record('attendance_sessions',
        ['id' => $params['sessionid']], '*', MUST_EXIST);

    // Get attendance activity
    $attendance = $DB->get_record('attendance',
        ['id' => $session->attendanceid], '*', MUST_EXIST);

    $course = $DB->get_record('course',
        ['id' => $attendance->course], '*', MUST_EXIST);

    $cm = get_coursemodule_from_instance('attendance', $attendance->id, $course->id);

    // Check if already marked
    $existing_log = $DB->get_record('attendance_log', [
        'sessionid' => $params['sessionid'],
        'studentid' => $params['userid'],
    ]);

    $already_marked = !empty($existing_log) && !empty($existing_log->statusid);

    // Get current status if already marked
    $current_status = '';
    if ($already_marked && $existing_log->statusid) {
        $status = $DB->get_record('attendance_statuses',
            ['id' => $existing_log->statusid]);
        $current_status = $status->description ?? $status->acronym ?? '';
    }

    // Check session is active (within time window)
    $now       = time();
    $sess_end  = $session->sessdate + ($session->duration ?? 0);
    $is_active = ($session->sessdate <= $now && $sess_end >= $now);

    // Check if QR automark is enabled (automark=2 means QR)
    $qr_enabled = (!empty($session->automark) && $session->automark == 2)
               || (!empty($session->studentpassword)); // password-based QR

    // Get available statuses for this attendance
    $statuses     = $DB->get_records('attendance_statuses',
        ['attendanceid' => $attendance->id, 'deleted' => 0],
        'grade DESC'
    );
    $status_list  = [];
    foreach ($statuses as $s) {
        $status_list[] = [
            'id'          => (int)$s->id,
            'acronym'     => $s->acronym,
            'description' => $s->description,
            'grade'       => (float)$s->grade,
        ];
    }

    return [
        'session_id'      => (int)$session->id,
        'attendance_id'   => (int)$attendance->id,
        'cmid'            => (int)($cm->id ?? 0),
        'course_id'       => (int)$course->id,
        'course_name'     => $course->fullname,
        'title'           => format_string($attendance->name),
        'date'            => userdate($session->sessdate, '%a %d %b %Y'),
        'date_timestamp'  => (int)$session->sessdate,
        'time_range'      => ltrim(userdate($session->sessdate, '%I%p'), '0')
                            . ' - '
                            . ltrim(userdate($sess_end, '%I%p'), '0'),
        'description'     => strip_tags($session->description ?? ''),
        'is_active'       => $is_active,
        'qr_enabled'      => $qr_enabled,
        'already_marked'  => $already_marked,
        'current_status'  => $current_status,
        'statuses'        => $status_list,
        'can_scan'        => (!$already_marked && $is_active),
        'view_url'        => $CFG->wwwroot . '/mod/attendance/view.php?id=' . ($cm->id ?? 0),
    ];
}

public static function get_session_qr_info_returns() {
    return new external_single_structure([
        'session_id'     => new external_value(PARAM_INT,  'Session ID'),
        'attendance_id'  => new external_value(PARAM_INT,  'Attendance ID'),
        'cmid'           => new external_value(PARAM_INT,  'Course module ID'),
        'course_id'      => new external_value(PARAM_INT,  'Course ID'),
        'course_name'    => new external_value(PARAM_TEXT, 'Course name'),
        'title'          => new external_value(PARAM_TEXT, 'Session title'),
        'date'           => new external_value(PARAM_TEXT, 'Thu 28 May 2026'),
        'date_timestamp' => new external_value(PARAM_INT,  'Unix timestamp'),
        'time_range'     => new external_value(PARAM_TEXT, '1PM - 3PM'),
        'description'    => new external_value(PARAM_TEXT, 'Session description'),
        'is_active'      => new external_value(PARAM_BOOL, 'Session is currently active'),
        'qr_enabled'     => new external_value(PARAM_BOOL, 'QR scan allowed'),
        'already_marked' => new external_value(PARAM_BOOL, 'Already marked attendance'),
        'current_status' => new external_value(PARAM_TEXT, 'Current status if marked'),
        'statuses'       => new external_multiple_structure(
            new external_single_structure([
                'id'          => new external_value(PARAM_INT,   'Status ID'),
                'acronym'     => new external_value(PARAM_TEXT,  'P/A/L etc'),
                'description' => new external_value(PARAM_TEXT,  'Present/Absent/Late'),
                'grade'       => new external_value(PARAM_FLOAT, 'Points for this status'),
            ])
        ),
        'can_scan'       => new external_value(PARAM_BOOL, 'User can scan now'),
        'view_url'       => new external_value(PARAM_RAW,  'View URL'),
    ]);
}

// ----- mark_attendance_by_qr -----
// Called after QR code is scanned successfully
public static function mark_attendance_by_qr_parameters() {
    return new external_function_parameters([
        'userid'     => new external_value(PARAM_INT,  'User ID'),
        'sessionid'  => new external_value(PARAM_INT,  'Session ID'),
        'qrpassword' => new external_value(PARAM_TEXT, 'QR code password/token from scan',
                        VALUE_DEFAULT, ''),
    ]);
}

public static function mark_attendance_by_qr($userid, $sessionid, $qrpassword = '') {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::mark_attendance_by_qr_parameters(),
        ['userid' => $userid, 'sessionid' => $sessionid, 'qrpassword' => $qrpassword]
    );

    // Get session
    $session = $DB->get_record('attendance_sessions',
        ['id' => $params['sessionid']], '*', MUST_EXIST);

    $attendance = $DB->get_record('attendance',
        ['id' => $session->attendanceid], '*', MUST_EXIST);

    // ---- Validate session is active ----
    $now      = time();
    $sess_end = $session->sessdate + ($session->duration ?? 3600);

    if ($now < $session->sessdate) {
        return [
            'success'      => false,
            'message'      => 'Session has not started yet',
            'status_text'  => '',
            'points'       => 0,
            'total_points' => 0,
            'method'       => '',
        ];
    }

    if ($now > $sess_end) {
        return [
            'success'      => false,
            'message'      => 'Session has already ended',
            'status_text'  => '',
            'points'       => 0,
            'total_points' => 0,
            'method'       => '',
        ];
    }

    // ---- Check if already marked ----
    $existing = $DB->get_record('attendance_log', [
        'sessionid' => $params['sessionid'],
        'studentid' => $params['userid'],
    ]);

    if ($existing && !empty($existing->statusid)) {
        $status = $DB->get_record('attendance_statuses',
            ['id' => $existing->statusid]);
        return [
            'success'      => false,
            'message'      => 'Attendance already marked as: '
                            . ($status->description ?? 'Attended'),
            'status_text'  => $status->description ?? 'Attended',
            'points'       => (int)($status->grade ?? 0),
            'total_points' => self::get_attendance_total_points(
                                $params['userid'], $attendance->id),
            'method'       => 'QR scanned',
        ];
    }

    // ---- Validate QR password if session requires it ----
    if (!empty($session->studentpassword) && !empty($params['qrpassword'])) {
        if (trim($session->studentpassword) !== trim($params['qrpassword'])) {
            return [
                'success'      => false,
                'message'      => 'Invalid QR code. Please scan the correct QR code.',
                'status_text'  => '',
                'points'       => 0,
                'total_points' => 0,
                'method'       => '',
            ];
        }
    }

    // ---- Find best "present" status for this attendance ----
    // Get highest grade status = "Present"
    $present_status = $DB->get_record_sql(
        "SELECT * FROM {attendance_statuses}
         WHERE attendanceid = ?
           AND deleted = 0
         ORDER BY grade DESC
         LIMIT 1",
        [$attendance->id]
    );

    // Fallback: find by acronym P or Present
    if (!$present_status) {
        $present_status = $DB->get_record_sql(
            "SELECT * FROM {attendance_statuses}
             WHERE attendanceid = ?
               AND deleted = 0
               AND (UPPER(acronym) = 'P' OR UPPER(acronym) = 'ATT')
             LIMIT 1",
            [$attendance->id]
        );
    }

    if (!$present_status) {
        return [
            'success'      => false,
            'message'      => 'No attendance status configured. Contact admin.',
            'status_text'  => '',
            'points'       => 0,
            'total_points' => 0,
            'method'       => '',
        ];
    }

    // ---- Write or update attendance log ----
    if ($existing) {
        // Update existing empty log
        $existing->statusid   = $present_status->id;
        $existing->timetaken  = $now;
        $existing->takenby    = $params['userid']; // self-marked via QR
        $existing->ipaddress  = getremoteaddr();
        $existing->remarks    = 'QR scanned';
        $DB->update_record('attendance_log', $existing);
    } else {
        // Insert new log
        $log              = new stdClass();
        $log->sessionid   = $params['sessionid'];
        $log->studentid   = $params['userid'];
        $log->statusid    = $present_status->id;
        $log->timetaken   = $now;
        $log->takenby     = $params['userid'];
        $log->ipaddress   = getremoteaddr();
        $log->remarks     = 'QR scanned';
        $DB->insert_record('attendance_log', $log);
    }

    // ---- Update attendance grade ----
    try {
        $course = $DB->get_record('course',
            ['id' => $attendance->course], '*', MUST_EXIST);
        $cm     = get_coursemodule_from_instance(
            'attendance', $attendance->id, $course->id);

        if ($cm) {
            // Trigger grade recalculation
            require_once($CFG->dirroot . '/mod/attendance/locallib.php');
            $att_obj = new mod_attendance_structure(
                $attendance, $cm, $course,
                context_module::instance($cm->id)
            );
            attendance_update_users_grade($att_obj);
        }
    } catch (Exception $e) {
        // Grade update failed but attendance was marked — still success
    }

    $points = (int)($present_status->grade ?? 0);

    return [
        'success'      => true,
        'message'      => 'QR scanned successfully! Attendance marked.',
        'status_text'  => $present_status->description ?? 'Attended',
        'points'       => $points,
        'total_points' => self::get_attendance_total_points(
                            $params['userid'], $attendance->id),
        'method'       => 'QR scanned',
    ];
}

public static function mark_attendance_by_qr_returns() {
    return new external_single_structure([
        'success'      => new external_value(PARAM_BOOL, 'Success'),
        'message'      => new external_value(PARAM_TEXT, 'QR scanned successfully! / error'),
        'status_text'  => new external_value(PARAM_TEXT, 'Attended / Absent / Late'),
        'points'       => new external_value(PARAM_INT,  'Points earned from this session'),
        'total_points' => new external_value(PARAM_INT,  'Total attendance points'),
        'method'       => new external_value(PARAM_TEXT, 'QR scanned'),
    ]);
}

// ---- Helper: get total attendance points for user ----
private static function get_attendance_total_points($userid, $attendanceid) {
    global $DB;
    $sql = "SELECT COALESCE(SUM(ats.grade), 0) AS total
            FROM {attendance_log} al
            JOIN {attendance_statuses} ats ON ats.id = al.statusid
            JOIN {attendance_sessions} ass  ON ass.id = al.sessionid
            WHERE al.studentid    = ?
              AND ass.attendanceid = ?";
    $result = $DB->get_record_sql($sql, [$userid, $attendanceid]);
    return (int)($result->total ?? 0);
}
public static function logout_parameters() {
    return new external_function_parameters([
        'token' => new external_value(PARAM_RAW, 'User token')
    ]);
}
public static function logout($token) {
    global $DB;

    self::validate_parameters(
        self::logout_parameters(),
        ['token' => $token]
    );

    if ($DB->record_exists('external_tokens', ['token' => $token])) {
        $DB->delete_records('external_tokens', ['token' => $token]);
    }

    return [
        'status' => true,
        'message' => 'Logout successful'
    ];
}
public static function logout_returns() {
    return new external_single_structure([
        'status'  => new external_value(PARAM_BOOL, 'Status'),
        'message' => new external_value(PARAM_TEXT, 'Message')
    ]);
}
// =========================================================
// ░░ SKILLGAP — MY SKILLS DASHBOARD ░░
// =========================================================

public static function get_my_skills_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'User ID'),
    ]);
}

public static function get_my_skills($userid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_my_skills_parameters(), ['userid' => $userid]
    );

    $user = $DB->get_record('user',
        ['id' => $params['userid'], 'deleted' => 0], '*', MUST_EXIST);

    // ---- Designation ----
    $designation = '';
    $desig_field = $DB->get_record('user_info_field',
        ['shortname' => 'designation']);
    if ($desig_field) {
        $d = $DB->get_record('user_info_data',
            ['userid' => $params['userid'], 'fieldid' => $desig_field->id]);
        $designation = $d->data ?? $user->institution ?? '';
    } else {
        $designation = $user->institution ?? '';
    }

    $dept   = $user->department ?? '';
    $deptid = $DB->get_field('local_skillgap_dept', 'id', ['name' => $dept]);

    // ---- Resolve desig hierarchy ----
    $desig_rec = $deptid && $designation
        ? $DB->get_record('local_skillgap_desig_hierarchy', [
            'designation_name' => $designation,
            'department'       => $dept,
          ], 'id', IGNORE_MISSING)
        : null;
    $desigid = $desig_rec ? (int)$desig_rec->id : 0;

    // ---- Latest scores per competency ----
    $score_params = ['uid' => $params['userid']];
    $score_join   = '';
    if ($deptid && $desigid) {
        $score_join = "AND EXISTS (
            SELECT 1 FROM {local_skillgap_assess_comp} ac2
              JOIN {local_skillgap_assessment} a2 ON a2.id = ac2.assessmentid
             WHERE ac2.compid = s.compid
               AND a2.deptid = :deptid AND a2.desigid = :desigid
               AND a2.status = 'active'
        )";
        $score_params['deptid']  = $deptid;
        $score_params['desigid'] = $desigid;
    }

    $sql = "SELECT s.compid, c.name AS compname,
                   s.score, s.maxscore, s.status, s.timecreated, s.attemptid
              FROM {local_skillgap_score} s
              JOIN {local_skillgap_comp} c ON c.id = s.compid
             WHERE s.userid = :uid
               AND s.timecreated = (
                   SELECT MAX(s2.timecreated)
                     FROM {local_skillgap_score} s2
                    WHERE s2.userid = s.userid AND s2.compid = s.compid
               )
               $score_join
             ORDER BY c.name ASC";
    $latest_scores = $DB->get_records_sql($sql, $score_params);

    $competencies   = [];
    $total_score    = 0;
    $competent_count = 0;
    $radar_labels   = [];
    $radar_values   = [];

    foreach ($latest_scores as $s) {
        $pct = ($s->maxscore > 0)
            ? min(100, round(($s->score / $s->maxscore) * 100))
            : 0;

        // Progress vs previous attempt
        $prev_sql = "SELECT score FROM {local_skillgap_score}
                      WHERE userid = :uid AND compid = :cid
                      ORDER BY timecreated DESC LIMIT 1 OFFSET 1";
        $prev = $DB->get_record_sql($prev_sql,
            ['uid' => $params['userid'], 'cid' => $s->compid]);
        $progress = $prev
            ? round((float)$s->score - (float)$prev->score, 1)
            : null;

        $status_labels = [
            'competent'         => 'Competent',
            'moderate'          => 'Moderate',
            'needs_improvement' => 'Needs Improvement',
        ];

        if ($s->status === 'competent') $competent_count++;
        $total_score += (float)$s->score;

        $competencies[] = [
            'compid'       => (int)$s->compid,
            'name'         => $s->compname,
            'score'        => round((float)$s->score, 1),
            'maxscore'     => (int)$s->maxscore,
            'pct'          => $pct,
            'score_label'  => round((float)$s->score, 1) . '/' . $s->maxscore,
            'status'       => $s->status,
            'status_label' => $status_labels[$s->status] ?? ucfirst($s->status),
            'is_competent' => $s->status === 'competent',
            'progress'     => $progress !== null
                ? ($progress >= 0 ? '+' : '') . number_format($progress, 1)
                : 'First Attempt',
            'trend_up'     => $progress !== null && $progress > 0,
            'trend_down'   => $progress !== null && $progress < 0,
            'is_first'     => $progress === null,
        ];

        // Radar chart data
        $radar_labels[] = $s->compname;
        $radar_values[] = (float)round((float)$s->score, 1);
    }

    $total_comps = count($latest_scores);
    $avg_score   = $total_comps > 0
        ? round($total_score / $total_comps / 5 * 100)
        : 0;

    // ---- Pending assessments ----
    $pending_list = [];
    if ($deptid && $desigid) {
        $assessments = $DB->get_records_sql(
            "SELECT a.id, a.title, a.frequency
               FROM {local_skillgap_assessment} a
              WHERE a.deptid = :deptid AND a.desigid = :desigid
                AND a.status = 'active'",
            ['deptid' => $deptid, 'desigid' => $desigid]
        );
        foreach ($assessments as $a) {
            $completed = $DB->record_exists('local_skillgap_attempt', [
                'userid'       => $params['userid'],
                'assessmentid' => $a->id,
                'status'       => 'completed',
            ]);
            if (!$completed) {
                $pending_list[] = [
                    'assessment_id' => (int)$a->id,
                    'title'         => $a->title,
                    'frequency'     => $a->frequency ?? '',
                    'url'           => $CFG->wwwroot
                        . '/local/skillgap/user/assessment.php?id=' . $a->id,
                ];
            }
        }
    }

    // ---- Completed assessments ----
    $completed_list = [];
    $completed_sql  = "SELECT att.id AS attemptid, att.assessmentid,
                              att.timecompleted, a.title, a.frequency,
                              d.name AS dept_name
                         FROM {local_skillgap_attempt} att
                         JOIN {local_skillgap_assessment} a ON a.id = att.assessmentid
                         JOIN {local_skillgap_dept} d ON d.id = a.deptid
                        WHERE att.userid = :uid AND att.status = 'completed'
                        ORDER BY att.timecompleted DESC";
    $completed_rows = $DB->get_records_sql($completed_sql,
        ['uid' => $params['userid']]);

    foreach ($completed_rows as $row) {
        $avg_sql = "SELECT AVG(s.score/s.maxscore)*100 AS avg_pct
                      FROM {local_skillgap_score} s
                     WHERE s.userid = :uid AND s.attemptid = :aid";
        $avg_rec = $DB->get_record_sql($avg_sql, [
            'uid' => $params['userid'],
            'aid' => $row->attemptid,
        ]);
        $avg_pct = round((float)($avg_rec->avg_pct ?? 0));

        $completed_list[] = [
            'attempt_id'    => (int)$row->attemptid,
            'assessment_id' => (int)$row->assessmentid,
            'title'         => $row->title,
            'dept_name'     => $row->dept_name,
            'frequency'     => $row->frequency ?? '',
            'date'          => userdate($row->timecompleted, '%d %b %Y'),
            'date_timestamp'=> (int)$row->timecompleted,
            'avg_pct'       => $avg_pct,
            'can_retake'    => true,
            'retake_url'    => $CFG->wwwroot
                . '/local/skillgap/user/assessment.php?id=' . $row->assessmentid,
        ];
    }

    // ---- Promotion info ----
    $next_desig   = '';
    $is_promoted  = false;
    $promo_label  = '';

    $promo_rec = $DB->get_record_sql(
        "SELECT p.id, p.timepromoted, hf.designation_name AS from_desig,
                ht.designation_name AS to_desig
           FROM {local_skillgap_promotion} p
           LEFT JOIN {local_skillgap_desig_hierarchy} hf ON hf.id = p.from_desigid
           LEFT JOIN {local_skillgap_desig_hierarchy} ht ON ht.id = p.to_desigid
          WHERE p.userid = :uid AND p.status = 'promoted'
          ORDER BY p.timepromoted DESC LIMIT 1",
        ['uid' => $params['userid']]
    );
    if ($promo_rec) {
        $is_promoted = true;
        $promo_label = '↑ Promoted → ' . ($promo_rec->to_desig ?? '');
        $next_desig  = $promo_rec->to_desig ?? '';
    }

    // ---- Promotion history ----
    $promo_history_rows = $DB->get_records_sql(
        "SELECT p.id, p.timepromoted,
                hf.designation_name AS from_desig,
                ht.designation_name AS to_desig
           FROM {local_skillgap_promotion} p
           LEFT JOIN {local_skillgap_desig_hierarchy} hf ON hf.id = p.from_desigid
           LEFT JOIN {local_skillgap_desig_hierarchy} ht ON ht.id = p.to_desigid
          WHERE p.userid = :uid AND p.status = 'promoted'
          ORDER BY p.timepromoted ASC",
        ['uid' => $params['userid']]
    );
    $promo_history = [];
    foreach ($promo_history_rows as $ph) {
        $promo_history[] = [
            'from_desig'     => $ph->from_desig ?? '—',
            'to_desig'       => $ph->to_desig ?? '—',
            'label'          => ($ph->from_desig ?? '—') . ' → ' . ($ph->to_desig ?? '—'),
            'date'           => userdate($ph->timepromoted, '%d/%m/%y'),
            'date_timestamp' => (int)$ph->timepromoted,
        ];
    }

    // ---- Past competency snapshots (Past Assessment Records) ----
    $past_snapshots = [];
    $snap_sql = "SELECT att.id AS attemptid, att.assessmentid,
                        att.timecompleted, a.title,
                        AVG(s.score/s.maxscore)*100 AS avg_pct
                   FROM {local_skillgap_attempt} att
                   JOIN {local_skillgap_assessment} a  ON a.id = att.assessmentid
                   JOIN {local_skillgap_score} s       ON s.attemptid = att.id
                  WHERE att.userid = :uid AND att.status = 'completed'
                  GROUP BY att.id, att.assessmentid, att.timecompleted, a.title
                  ORDER BY att.timecompleted DESC";
    $snap_rows = $DB->get_records_sql($snap_sql, ['uid' => $params['userid']]);

    foreach ($snap_rows as $snap) {
        // Get competency tags for this attempt
        $comp_tags = [];
        $comp_sql  = "SELECT c.name, s.score, s.maxscore, s.status
                        FROM {local_skillgap_score} s
                        JOIN {local_skillgap_comp} c ON c.id = s.compid
                       WHERE s.userid = :uid AND s.attemptid = :aid";
        $comp_rows = $DB->get_records_sql($comp_sql, [
            'uid' => $params['userid'],
            'aid' => $snap->attemptid,
        ]);
        foreach ($comp_rows as $cr) {
            $pct = $cr->maxscore > 0
                ? round((float)$cr->score / $cr->maxscore * 100)
                : 0;
            $status_labels = [
                'competent'         => 'Competent',
                'moderate'          => 'Moderate',
                'needs_improvement' => 'Needs Improvement',
            ];
            $comp_tags[] = [
                'name'         => $cr->name,
                'pct'          => $pct,
                'status'       => $cr->status,
                'status_label' => $status_labels[$cr->status] ?? ucfirst($cr->status),
                'tag_label'    => $cr->name . ': ' . $pct . '% — '
                    . ($status_labels[$cr->status] ?? ucfirst($cr->status)),
            ];
        }

        $past_snapshots[] = [
            'attempt_id'    => (int)$snap->attemptid,
            'assessment_id' => (int)$snap->assessmentid,
            'title'         => $snap->title,
            'date'          => userdate($snap->timecompleted, '%d/%m/%y'),
            'date_timestamp'=> (int)$snap->timecompleted,
            'avg_pct'       => round((float)$snap->avg_pct),
            'comp_tags'     => $comp_tags,
        ];
    }

    // ---- Next promotion track ----
    $next_desig_name = '';
    $readiness_pct   = 0;
    if ($desigid) {
        $next_level = $DB->get_record_sql(
    "SELECT designation_name
       FROM {local_skillgap_desig_hierarchy}
      WHERE department = :dept
        AND sort_order > (
            SELECT sort_order
              FROM {local_skillgap_desig_hierarchy}
             WHERE id = :did
        )
      ORDER BY sort_order ASC",
    [
        'dept' => $dept,
        'did'  => $desigid
    ]
);
        $next_desig_name = $next_level->designation_name ?? '';
        $readiness_pct   = $total_comps > 0
            ? round($competent_count / $total_comps * 100)
            : 0;
    }

    return [
        'userid'           => (int)$params['userid'],
        'fullname'         => fullname($user),
        'department'       => $dept,
        'designation'      => $designation,
        'is_promoted'      => $is_promoted,
        'promo_label'      => $promo_label,

        // ---- Stat cards (Image 1) ----
        'avg_score'        => $avg_score,           // 92%
        'competencies_met' => $competent_count . '/' . $total_comps, // 5/5
        'pending_count'    => count($pending_list),  // 0
        'completed_count'  => count($completed_list), // 5

        // ---- Pending assessments (Start button) ----
        'pending_assessments'  => $pending_list,
        'has_pending'          => !empty($pending_list),
        'first_pending_id'     => !empty($pending_list)
            ? $pending_list[0]['assessment_id'] : 0,
        'first_pending_title'  => !empty($pending_list)
            ? $pending_list[0]['title'] : '',

        // ---- Completed assessments (Retake) ----
        'completed_assessments' => $completed_list,

        // ---- Assigned competencies + Radar (Image 2) ----
        'competencies'     => $competencies,
        'radar_labels'     => implode(',', $radar_labels),
        'radar_values'     => implode(',', $radar_values),

        // ---- Promotion history (Image 4) ----
        'promo_history'    => $promo_history,
        'has_promo_history'=> !empty($promo_history),

        // ---- Past assessment records (Image 4) ----
        'past_snapshots'   => $past_snapshots,

        // ---- Next promotion track (Image 3) ----
        'next_designation' => $next_desig_name,
        'readiness_pct'    => $readiness_pct,
    ];
}

public static function get_my_skills_returns() {
    $comp_tag_struct = new external_single_structure([
        'name'         => new external_value(PARAM_TEXT,  'Competency name'),
        'pct'          => new external_value(PARAM_INT,   'Percentage score'),
        'status'       => new external_value(PARAM_TEXT,  'competent/moderate/needs_improvement'),
        'status_label' => new external_value(PARAM_TEXT,  'Competent/Moderate/Needs Improvement'),
        'tag_label'    => new external_value(PARAM_TEXT,  'e.g. Communication: 100% — Competent'),
    ]);

    return new external_single_structure([
        'userid'           => new external_value(PARAM_INT,  'User ID'),
        'fullname'         => new external_value(PARAM_TEXT, 'Full name → Emma Brown'),
        'department'       => new external_value(PARAM_TEXT, 'Department → Operations'),
        'designation'      => new external_value(PARAM_TEXT, 'Designation → Assistant'),
        'is_promoted'      => new external_value(PARAM_BOOL, 'Recently promoted?'),
        'promo_label'      => new external_value(PARAM_TEXT, '↑ Promoted → Assistant'),

        // Stat cards
        'avg_score'        => new external_value(PARAM_INT,  '92 → shown as 92%'),
        'competencies_met' => new external_value(PARAM_TEXT, '5/5 → COMPETENCIES MET'),
        'pending_count'    => new external_value(PARAM_INT,  '0 → PENDING ASSESSMENTS'),
        'completed_count'  => new external_value(PARAM_INT,  '5 → COMPLETED'),

        // Pending
        'has_pending'         => new external_value(PARAM_BOOL, 'Has pending assessments'),
        'first_pending_id'    => new external_value(PARAM_INT,  'First pending assessment ID'),
        'first_pending_title' => new external_value(PARAM_TEXT, 'Customer Acquisition'),
        'pending_assessments' => new external_multiple_structure(
            new external_single_structure([
                'assessment_id' => new external_value(PARAM_INT,  'Assessment ID'),
                'title'         => new external_value(PARAM_TEXT, 'Title'),
                'frequency'     => new external_value(PARAM_TEXT, 'Frequency'),
                'url'           => new external_value(PARAM_RAW,  'Start URL'),
            ])
        ),

        // Completed
        'completed_assessments' => new external_multiple_structure(
            new external_single_structure([
                'attempt_id'    => new external_value(PARAM_INT,  'Attempt ID'),
                'assessment_id' => new external_value(PARAM_INT,  'Assessment ID'),
                'title'         => new external_value(PARAM_TEXT, 'Title'),
                'dept_name'     => new external_value(PARAM_TEXT, 'Dept name'),
                'frequency'     => new external_value(PARAM_TEXT, 'Frequency'),
                'date'          => new external_value(PARAM_TEXT, '20 May 2026'),
                'date_timestamp'=> new external_value(PARAM_INT,  'Unix timestamp'),
                'avg_pct'       => new external_value(PARAM_INT,  'Avg score %'),
                'can_retake'    => new external_value(PARAM_BOOL, 'Can retake'),
                'retake_url'    => new external_value(PARAM_RAW,  'Retake URL'),
            ])
        ),

        // Competencies + Radar
        'competencies' => new external_multiple_structure(
            new external_single_structure([
                'compid'       => new external_value(PARAM_INT,   'Comp ID'),
                'name'         => new external_value(PARAM_TEXT,  'Analytical Thinking'),
                'score'        => new external_value(PARAM_FLOAT, 'Score'),
                'maxscore'     => new external_value(PARAM_INT,   'Max score'),
                'pct'          => new external_value(PARAM_INT,   'Percentage'),
                'score_label'  => new external_value(PARAM_TEXT,  '5/5'),
                'status'       => new external_value(PARAM_TEXT,  'competent'),
                'status_label' => new external_value(PARAM_TEXT,  'Competent'),
                'is_competent' => new external_value(PARAM_BOOL,  'Is competent'),
                'progress'     => new external_value(PARAM_TEXT,  '+1.0 / First Attempt'),
                'trend_up'     => new external_value(PARAM_BOOL,  'Trending up'),
                'trend_down'   => new external_value(PARAM_BOOL,  'Trending down'),
                'is_first'     => new external_value(PARAM_BOOL,  'First attempt'),
            ])
        ),
        'radar_labels' => new external_value(PARAM_TEXT, 'Comma-sep competency names for radar'),
        'radar_values' => new external_value(PARAM_TEXT, 'Comma-sep score values for radar'),

        // Promotion history
        'has_promo_history' => new external_value(PARAM_BOOL, 'Has promotion history'),
        'promo_history'     => new external_multiple_structure(
            new external_single_structure([
                'from_desig'     => new external_value(PARAM_TEXT, 'Trainee'),
                'to_desig'       => new external_value(PARAM_TEXT, 'Junior'),
                'label'          => new external_value(PARAM_TEXT, 'Trainee → Junior'),
                'date'           => new external_value(PARAM_TEXT, '22/05/26'),
                'date_timestamp' => new external_value(PARAM_INT,  'Unix timestamp'),
            ])
        ),

        // Past assessment records
        'past_snapshots' => new external_multiple_structure(
            new external_single_structure([
                'attempt_id'    => new external_value(PARAM_INT,  'Attempt ID'),
                'assessment_id' => new external_value(PARAM_INT,  'Assessment ID'),
                'title'         => new external_value(PARAM_TEXT, 'Assessment title'),
                'date'          => new external_value(PARAM_TEXT, '20/05/26'),
                'date_timestamp'=> new external_value(PARAM_INT,  'Unix timestamp'),
                'avg_pct'       => new external_value(PARAM_INT,  'Avg score %'),
                'comp_tags'     => new external_multiple_structure($comp_tag_struct),
            ])
        ),

        // Promotion track
        'next_designation' => new external_value(PARAM_TEXT, 'Senior Manager'),
        'readiness_pct'    => new external_value(PARAM_INT,  '100 → 100% readiness'),
    ]);
}

// =========================================================
// ░░ SKILLGAP — START / GET ASSESSMENT QUIZ ░░
// =========================================================

public static function get_assessment_quiz_parameters() {
    return new external_function_parameters([
        'userid'       => new external_value(PARAM_INT, 'User ID'),
        'assessmentid' => new external_value(PARAM_INT, 'Assessment ID'),
    ]);
}

public static function get_assessment_quiz($userid, $assessmentid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_assessment_quiz_parameters(),
        ['userid' => $userid, 'assessmentid' => $assessmentid]
    );

    $assessment = $DB->get_record('local_skillgap_assessment',
        ['id' => $params['assessmentid']], '*', MUST_EXIST);

    // ---- Get or create attempt ----
    $attempt = $DB->get_record('local_skillgap_attempt', [
        'userid'       => $params['userid'],
        'assessmentid' => $params['assessmentid'],
        'status'       => 'inprogress',
    ]);
    if (!$attempt) {
        $attempt_num = $DB->count_records('local_skillgap_attempt', [
            'userid'       => $params['userid'],
            'assessmentid' => $params['assessmentid'],
        ]) + 1;
        $attempt_id = $DB->insert_record('local_skillgap_attempt', [
            'userid'       => $params['userid'],
            'assessmentid' => $params['assessmentid'],
            'attemptnum'   => $attempt_num,
            'status'       => 'inprogress',
            'timecreated'  => time(),
        ]);
        $attempt = $DB->get_record('local_skillgap_attempt', ['id' => $attempt_id]);
    }

    // ---- Adaptive mode: only show weak competencies on retry ----
    $is_adaptive = $attempt->attemptnum > 1;
    $acs         = $DB->get_records('local_skillgap_assess_comp',
        ['assessmentid' => $params['assessmentid']]);

    if ($is_adaptive) {
        $active_acs = [];
        foreach ($acs as $ac) {
            $latest = $DB->get_record_sql(
                "SELECT status FROM {local_skillgap_score}
                  WHERE userid = :uid AND compid = :cid
                  ORDER BY timecreated DESC LIMIT 1",
                ['uid' => $params['userid'], 'cid' => $ac->compid]
            );
            if (!$latest || $latest->status !== 'competent') {
                $active_acs[] = $ac;
            }
        }
        if (empty($active_acs)) $active_acs = array_values($acs);
    } else {
        $active_acs = array_values($acs);
    }

    // ---- Build question blocks ----
    $comp_blocks = [];
    $total_q     = 0;
    $letters     = ['A', 'B', 'C', 'D'];

    foreach ($active_acs as $ac) {
        $comp_type = (!empty($ac->comp_type) && $ac->comp_type !== '')
            ? $ac->comp_type : 'main';
        $subcompid = (!empty($ac->subcompid) && (int)$ac->subcompid > 0)
            ? (int)$ac->subcompid : null;

        if ($comp_type === 'main' || !$subcompid) {
            $comp_name = $DB->get_field('local_skillgap_comp', 'name',
                ['id' => $ac->compid]) ?: '?';
            $questions = $DB->get_records_select('local_skillgap_question',
                'compid = :cid AND (subcompid IS NULL OR subcompid = 0)',
                ['cid' => $ac->compid], 'id ASC');
        } else {
            $comp_name = $DB->get_field('local_skillgap_subcomp', 'name',
                ['id' => $subcompid]) ?: '?';
            $questions = $DB->get_records('local_skillgap_question',
                ['compid' => $ac->compid, 'subcompid' => $subcompid], 'id ASC');
        }

        $q_rows = [];
        foreach ($questions as $q) {
            $options  = $DB->get_records('local_skillgap_qoption',
                ['questionid' => $q->id]);
            $opt_rows = [];
            $i = 0;
            foreach ($options as $o) {
                $opt_rows[] = [
                    'option_id'  => (int)$o->id,
                    'letter'     => $letters[$i] ?? chr(65 + $i),
                    'text'       => $o->optiontext,
                    'questionid' => (int)$q->id,
                    'attemptid'  => (int)$attempt->id,
                ];
                $i++;
            }

            // Already answered?
            $existing_resp = $DB->get_record('local_skillgap_response', [
                'attemptid'  => $attempt->id,
                'questionid' => $q->id,
            ]);

            $type_labels = [
                'main'   => 'Main Competency',
                'sub'    => 'Sub-Competency',
                'subsub' => 'Sub-Sub Competency',
            ];

            $q_rows[] = [
                'question_id'    => (int)$q->id,
                'text'           => $q->questiontext,
                'compid'         => (int)$ac->compid,
                'subcompid'      => (int)($subcompid ?? 0),
                'comp_name'      => $comp_name,
                'comp_type'      => $comp_type,
                'comp_type_label'=> $type_labels[$comp_type] ?? 'Main Competency',
                'attemptid'      => (int)$attempt->id,
                'answered'       => !empty($existing_resp),
                'selected_option'=> $existing_resp ? (int)$existing_resp->optionid : 0,
                'options'        => $opt_rows,
            ];
            $total_q++;
        }

        if (!empty($q_rows)) {
            $comp_blocks[] = [
                'compid'          => (int)$ac->compid,
                'subcompid'       => (int)($subcompid ?? 0),
                'compname'        => $comp_name,
                'comp_type'       => $comp_type,
                'comp_type_label' => $type_labels[$comp_type] ?? 'Main Competency',
                'is_sub_level'    => $comp_type !== 'main',
                'question_count'  => count($q_rows),
                'questions'       => $q_rows,
            ];
        }
    }

    // Answered so far
    $answered_count = (int)$DB->count_records('local_skillgap_response',
        ['attemptid' => $attempt->id]);

    return [
        'attemptid'        => (int)$attempt->id,
        'assessmentid'     => (int)$params['assessmentid'],
        'assessment_title' => $assessment->title,
        'userid'           => (int)$params['userid'],
        'is_adaptive'      => $is_adaptive,
        'adaptive_label'   => $is_adaptive ? 'Adaptive mode — weak competencies only' : '',
        'total_q'          => $total_q,
        'answered_count'   => $answered_count,
        'comp_blocks'      => $comp_blocks,
        'comp_count'       => count($comp_blocks),
        'submit_url'       => $CFG->wwwroot
            . '/local/skillgap/user/assessment.php?action=submit&attemptid='
            . $attempt->id . '&sesskey=' . sesskey(),
    ];
}

public static function get_assessment_quiz_returns() {
    $option_struct = new external_single_structure([
        'option_id'  => new external_value(PARAM_INT,  'Option ID'),
        'letter'     => new external_value(PARAM_TEXT, 'A/B/C/D'),
        'text'       => new external_value(PARAM_TEXT, 'Option text'),
        'questionid' => new external_value(PARAM_INT,  'Question ID'),
        'attemptid'  => new external_value(PARAM_INT,  'Attempt ID'),
    ]);

    $question_struct = new external_single_structure([
        'question_id'    => new external_value(PARAM_INT,  'Question ID'),
        'text'           => new external_value(PARAM_TEXT, 'Question text'),
        'compid'         => new external_value(PARAM_INT,  'Competency ID'),
        'subcompid'      => new external_value(PARAM_INT,  'Sub-comp ID (0 if main)'),
        'comp_name'      => new external_value(PARAM_TEXT, 'Customer Acquisition'),
        'comp_type'      => new external_value(PARAM_TEXT, 'main/sub/subsub'),
        'comp_type_label'=> new external_value(PARAM_TEXT, 'Main Competency'),
        'attemptid'      => new external_value(PARAM_INT,  'Attempt ID'),
        'answered'       => new external_value(PARAM_BOOL, 'Already answered?'),
        'selected_option'=> new external_value(PARAM_INT,  'Selected option ID (0=none)'),
        'options'        => new external_multiple_structure($option_struct),
    ]);

    $block_struct = new external_single_structure([
        'compid'          => new external_value(PARAM_INT,  'Competency ID'),
        'subcompid'       => new external_value(PARAM_INT,  'Sub-comp ID'),
        'compname'        => new external_value(PARAM_TEXT, 'Customer Acquisition'),
        'comp_type'       => new external_value(PARAM_TEXT, 'main/sub/subsub'),
        'comp_type_label' => new external_value(PARAM_TEXT, 'Main Competency'),
        'is_sub_level'    => new external_value(PARAM_BOOL, 'Is sub/subsub?'),
        'question_count'  => new external_value(PARAM_INT,  'Questions in this block'),
        'questions'       => new external_multiple_structure($question_struct),
    ]);

    return new external_single_structure([
        'attemptid'        => new external_value(PARAM_INT,  'Attempt ID'),
        'assessmentid'     => new external_value(PARAM_INT,  'Assessment ID'),
        'assessment_title' => new external_value(PARAM_TEXT, 'Customer Acquisition'),
        'userid'           => new external_value(PARAM_INT,  'User ID'),
        'is_adaptive'      => new external_value(PARAM_BOOL, 'Adaptive mode?'),
        'adaptive_label'   => new external_value(PARAM_TEXT, 'Adaptive mode — weak competencies only'),
        'total_q'          => new external_value(PARAM_INT,  '25 questions total'),
        'answered_count'   => new external_value(PARAM_INT,  'Answered so far'),
        'comp_count'       => new external_value(PARAM_INT,  'Number of competency blocks'),
        'comp_blocks'      => new external_multiple_structure($block_struct),
        'submit_url'       => new external_value(PARAM_RAW,  'Submit URL'),
    ]);
}

// =========================================================
// ░░ SKILLGAP — SUBMIT QUIZ ANSWER ░░
// =========================================================

public static function skillgap_save_response_parameters() {
    return new external_function_parameters([
        'attemptid'  => new external_value(PARAM_INT, 'Attempt ID'),
        'questionid' => new external_value(PARAM_INT, 'Question ID'),
        'optionid'   => new external_value(PARAM_INT, 'Selected option ID'),
    ]);
}

public static function skillgap_save_response($attemptid, $questionid, $optionid) {
    global $DB;

    $params = self::validate_parameters(
        self::skillgap_save_response_parameters(),
        ['attemptid' => $attemptid, 'questionid' => $questionid, 'optionid' => $optionid]
    );

    $attempt  = $DB->get_record('local_skillgap_attempt',
        ['id' => $params['attemptid']], '*', MUST_EXIST);
    $question = $DB->get_record('local_skillgap_question',
        ['id' => $params['questionid']], '*', MUST_EXIST);
    $option   = $DB->get_record('local_skillgap_qoption',
        ['id' => $params['optionid']], '*', MUST_EXIST);

    if ($attempt->status === 'completed') {
        return ['status' => 'error', 'message' => 'Attempt already completed',
                'iscorrect' => false, 'answered_count' => 0];
    }

    // Upsert
    $DB->delete_records('local_skillgap_response', [
        'attemptid' => $params['attemptid'],
        'questionid' => $params['questionid'],
    ]);
    $DB->insert_record('local_skillgap_response', [
        'attemptid'   => $params['attemptid'],
        'questionid'  => $params['questionid'],
        'optionid'    => $params['optionid'],
        'iscorrect'   => (int)(bool)$option->iscorrect,
        'compid'      => $question->compid,
        'timecreated' => time(),
    ]);

    $answered_count = (int)$DB->count_records('local_skillgap_response',
        ['attemptid' => $params['attemptid']]);

    return [
        'status'         => 'saved',
        'message'        => 'Answer saved',
        'iscorrect'      => (bool)$option->iscorrect,
        'answered_count' => $answered_count,
    ];
}

public static function skillgap_save_response_returns() {
    return new external_single_structure([
        'status'         => new external_value(PARAM_TEXT, 'saved/error'),
        'message'        => new external_value(PARAM_TEXT, 'Message'),
        'iscorrect'      => new external_value(PARAM_BOOL, 'Was answer correct'),
        'answered_count' => new external_value(PARAM_INT,  'Total answered so far'),
    ]);
}

// =========================================================
// ░░ SKILLGAP — SUBMIT ASSESSMENT (final) ░░
// =========================================================

public static function skillgap_submit_assessment_parameters() {
    return new external_function_parameters([
        'userid'    => new external_value(PARAM_INT, 'User ID'),
        'attemptid' => new external_value(PARAM_INT, 'Attempt ID'),
    ]);
}

public static function skillgap_submit_assessment($userid, $attemptid) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::skillgap_submit_assessment_parameters(),
        ['userid' => $userid, 'attemptid' => $attemptid]
    );

    $attempt = $DB->get_record('local_skillgap_attempt',
        ['id' => $params['attemptid'], 'userid' => $params['userid']], '*', MUST_EXIST);

    if ($attempt->status === 'completed') {
        return ['success' => false, 'message' => 'Already submitted',
                'scores' => [], 'avg_pct' => 0, 'all_competent' => false];
    }

    // Mark completed
    $DB->set_field('local_skillgap_attempt', 'status',
        'completed', ['id' => $params['attemptid']]);
    $DB->set_field('local_skillgap_attempt', 'timecompleted',
        time(), ['id' => $params['attemptid']]);

    // Compute scores
    require_once($CFG->dirroot . '/local/skillgap/lib.php');
    local_skillgap_compute_scores($params['attemptid']);

    // Return new scores
    $scores    = $DB->get_records_sql(
        "SELECT s.compid, c.name, s.score, s.maxscore, s.status
           FROM {local_skillgap_score} s
           JOIN {local_skillgap_comp} c ON c.id = s.compid
          WHERE s.attemptid = :aid",
        ['aid' => $params['attemptid']]
    );

    $score_out    = [];
    $total_pct    = 0;
    $all_competent = true;
    $status_labels = [
        'competent'         => 'Competent',
        'moderate'          => 'Moderate',
        'needs_improvement' => 'Needs Improvement',
    ];

    foreach ($scores as $s) {
        $pct = $s->maxscore > 0
            ? min(100, round((float)$s->score / $s->maxscore * 100))
            : 0;
        $total_pct += $pct;
        if ($s->status !== 'competent') $all_competent = false;

        $score_out[] = [
            'compid'       => (int)$s->compid,
            'name'         => $s->name,
            'score'        => round((float)$s->score, 1),
            'maxscore'     => (int)$s->maxscore,
            'pct'          => $pct,
            'score_label'  => round((float)$s->score, 1) . '/' . $s->maxscore,
            'status'       => $s->status,
            'status_label' => $status_labels[$s->status] ?? ucfirst($s->status),
            'is_competent' => $s->status === 'competent',
        ];
    }

    $avg_pct = count($scores) > 0
        ? round($total_pct / count($scores))
        : 0;

    return [
        'success'       => true,
        'message'       => 'Assessment submitted! Your scores have been recorded.',
        'scores'        => $score_out,
        'avg_pct'       => $avg_pct,
        'all_competent' => $all_competent,
    ];
}

public static function skillgap_submit_assessment_returns() {
    return new external_single_structure([
        'success'       => new external_value(PARAM_BOOL, 'Success'),
        'message'       => new external_value(PARAM_TEXT, 'Message'),
        'scores'        => new external_multiple_structure(
            new external_single_structure([
                'compid'       => new external_value(PARAM_INT,   'Comp ID'),
                'name'         => new external_value(PARAM_TEXT,  'Competency name'),
                'score'        => new external_value(PARAM_FLOAT, 'Score'),
                'maxscore'     => new external_value(PARAM_INT,   'Max score'),
                'pct'          => new external_value(PARAM_INT,   'Percentage'),
                'score_label'  => new external_value(PARAM_TEXT,  '5/5'),
                'status'       => new external_value(PARAM_TEXT,  'competent'),
                'status_label' => new external_value(PARAM_TEXT,  'Competent'),
                'is_competent' => new external_value(PARAM_BOOL,  'Is competent'),
            ])
        ),
        'avg_pct'       => new external_value(PARAM_INT,  'Overall average %'),
        'all_competent' => new external_value(PARAM_BOOL, 'All competencies passed?'),
    ]);
}

// =========================================================
// ░░ SKILLGAP — TEAM ANALYTICS ░░
// =========================================================

public static function get_team_analytics_parameters() {
    return new external_function_parameters([
        'userid' => new external_value(PARAM_INT, 'Manager user ID'),
        'deptid' => new external_value(PARAM_INT, 'Dept filter (0=all)',
            VALUE_DEFAULT, 0),
        'compid' => new external_value(PARAM_INT, 'Comp filter (0=all)',
            VALUE_DEFAULT, 0),
    ]);
}

public static function get_team_analytics($userid, $deptid = 0, $compid = 0) {
    global $DB, $CFG;

    $params = self::validate_parameters(
        self::get_team_analytics_parameters(),
        ['userid' => $userid, 'deptid' => $deptid, 'compid' => $compid]
    );

    // Get team members (reportees)
    require_once($CFG->dirroot . '/local/skillgap/lib.php');
    $team = local_skillgap_get_team($params['userid']);

    if (empty($team)) {
        return [
            'manager_name'     => fullname($DB->get_record('user',
                ['id' => $params['userid']])),
            'team_count'       => 0,
            'team_readiness'   => 0,
            'most_failing'     => '',
            'most_improved'    => '',
            'comp_performance' => [],
            'members'          => [],
        ];
    }

    $team_ids    = array_column($team, 'id');
    $team_count  = count($team);

    // Team readiness = avg % competent across team
    list($in_sql, $in_params) = $DB->get_in_or_equal($team_ids);
    $readiness_sql = "SELECT AVG(CASE WHEN s.status='competent' THEN 100 ELSE 0 END) AS readiness
                        FROM {local_skillgap_score} s
                       WHERE s.userid $in_sql
                         AND s.timecreated = (
                             SELECT MAX(s2.timecreated)
                               FROM {local_skillgap_score} s2
                              WHERE s2.userid = s.userid AND s2.compid = s.compid
                         )";
    $r = $DB->get_record_sql($readiness_sql, $in_params);
    $team_readiness = round((float)($r->readiness ?? 0));

    // Competency performance
    $comps_sql = "SELECT c.id, c.name,
                         COUNT(DISTINCT s.userid) AS total,
                         SUM(CASE WHEN s.status='competent' THEN 1 ELSE 0 END) AS competent_count,
                         SUM(CASE WHEN s.status!='competent' THEN 1 ELSE 0 END) AS non_count,
                         AVG(s.score/s.maxscore)*100 AS avg_pct
                    FROM {local_skillgap_score} s
                    JOIN {local_skillgap_comp} c ON c.id = s.compid
                   WHERE s.userid $in_sql
                     AND s.timecreated = (
                         SELECT MAX(s2.timecreated)
                           FROM {local_skillgap_score} s2
                          WHERE s2.userid = s.userid AND s2.compid = s.compid
                     )";
    if ($params['compid']) {
        $comps_sql .= " AND c.id = " . (int)$params['compid'];
    }
    $comps_sql .= " GROUP BY c.id, c.name ORDER BY c.name ASC";
    $comp_rows  = $DB->get_records_sql($comps_sql, $in_params);

    $comp_performance = [];
    $most_failing_name  = '-';
    $most_improved_name = '-';
    $min_pct = 999;
    $max_improvement = -999;

    foreach ($comp_rows as $cr) {
        $avg_pct = round((float)$cr->avg_pct);
        if ($avg_pct < $min_pct) {
            $min_pct = $avg_pct;
            $most_failing_name = $cr->name;
        }
        $comp_performance[] = [
            'compid'          => (int)$cr->id,
            'name'            => $cr->name,
            'avg_pct'         => $avg_pct,
            'total'           => (int)$cr->total,
            'competent_count' => (int)$cr->competent_count,
            'non_count'       => (int)$cr->non_count,
            'label'           => 'Total: ' . $cr->total
                . '  Competent: ' . $cr->competent_count
                . '  Non: ' . $cr->non_count,
        ];
    }

    // Team member drilldown
    $members = [];
    foreach ($team as $u) {
        $member_sql = "SELECT AVG(CASE WHEN s.status='competent' THEN 100 ELSE 0 END) AS readiness,
                              AVG(s.score/s.maxscore)*100 AS avg_pct
                         FROM {local_skillgap_score} s
                        WHERE s.userid = :uid
                          AND s.timecreated = (
                              SELECT MAX(s2.timecreated)
                                FROM {local_skillgap_score} s2
                               WHERE s2.userid = s.userid AND s2.compid = s.compid
                          )";
        $mr = $DB->get_record_sql($member_sql, ['uid' => $u->id]);
        $member_pct    = round((float)($mr->avg_pct ?? 0));
        $member_status = $member_pct >= 80 ? 'competent'
            : ($member_pct >= 60 ? 'moderate' : 'needs_improvement');
        $status_labels = [
            'competent'         => 'Competent',
            'moderate'          => 'Moderate',
            'needs_improvement' => 'Needs Improvement',
        ];

        // Member competency detail
        $mem_comps_sql = "SELECT c.name, s.score, s.maxscore, s.status
                            FROM {local_skillgap_score} s
                            JOIN {local_skillgap_comp} c ON c.id = s.compid
                           WHERE s.userid = :uid
                             AND s.timecreated = (
                                 SELECT MAX(s2.timecreated)
                                   FROM {local_skillgap_score} s2
                                  WHERE s2.userid = s.userid AND s2.compid = s.compid
                             )
                           ORDER BY c.name ASC";
        $mem_comps = $DB->get_records_sql($mem_comps_sql, ['uid' => $u->id]);
        $mem_comp_list = [];
        foreach ($mem_comps as $mc) {
            $pct = $mc->maxscore > 0
                ? min(100, round((float)$mc->score / $mc->maxscore * 100))
                : 0;
            $mem_comp_list[] = [
                'name'         => $mc->name,
                'pct'          => $pct,
                'score_label'  => round((float)$mc->score, 1) . '/' . $mc->maxscore,
                'status'       => $mc->status,
                'status_label' => $status_labels[$mc->status] ?? ucfirst($mc->status),
                'is_competent' => $mc->status === 'competent',
            ];
        }

        $members[] = [
            'userid'       => (int)$u->id,
            'fullname'     => fullname($u),
            'department'   => $u->department ?? '',
            'avg_pct'      => $member_pct,
            'status'       => $member_status,
            'status_label' => $status_labels[$member_status],
            'competencies' => $mem_comp_list,
        ];
    }

    return [
        'manager_name'     => fullname($DB->get_record('user',
            ['id' => $params['userid']])),
        'team_count'       => $team_count,
        'team_readiness'   => $team_readiness,
        'most_failing'     => $most_failing_name,
        'most_improved'    => $most_improved_name,
        'comp_performance' => $comp_performance,
        'members'          => $members,
    ];
}

public static function get_team_analytics_returns() {
    return new external_single_structure([
        'manager_name'   => new external_value(PARAM_TEXT, 'Manager name'),
        'team_count'     => new external_value(PARAM_INT,  '2 → TEAM MEMBERS'),
        'team_readiness' => new external_value(PARAM_INT,  '80 → 80% TEAM READINESS'),
        'most_failing'   => new external_value(PARAM_TEXT, 'Most failing competency name'),
        'most_improved'  => new external_value(PARAM_TEXT, 'Most improved competency name'),
        'comp_performance' => new external_multiple_structure(
            new external_single_structure([
                'compid'          => new external_value(PARAM_INT,  'Comp ID'),
                'name'            => new external_value(PARAM_TEXT, 'Analytical Thinking'),
                'avg_pct'         => new external_value(PARAM_INT,  '100%'),
                'total'           => new external_value(PARAM_INT,  'Total: 1'),
                'competent_count' => new external_value(PARAM_INT,  'Competent: 1'),
                'non_count'       => new external_value(PARAM_INT,  'Non: 0'),
                'label'           => new external_value(PARAM_TEXT, 'Total: 1  Competent: 1  Non: 0'),
            ])
        ),
        'members' => new external_multiple_structure(
            new external_single_structure([
                'userid'       => new external_value(PARAM_INT,  'User ID'),
                'fullname'     => new external_value(PARAM_TEXT, 'Pankaj Kichloo'),
                'department'   => new external_value(PARAM_TEXT, 'Department'),
                'avg_pct'      => new external_value(PARAM_INT,  '60%'),
                'status'       => new external_value(PARAM_TEXT, 'moderate'),
                'status_label' => new external_value(PARAM_TEXT, 'Moderate'),
                'competencies' => new external_multiple_structure(
                    new external_single_structure([
                        'name'         => new external_value(PARAM_TEXT,  'Comp name'),
                        'pct'          => new external_value(PARAM_INT,   'Pct'),
                        'score_label'  => new external_value(PARAM_TEXT,  '5/5'),
                        'status'       => new external_value(PARAM_TEXT,  'competent'),
                        'status_label' => new external_value(PARAM_TEXT,  'Competent'),
                        'is_competent' => new external_value(PARAM_BOOL,  'Is competent'),
                    ])
                ),
            ])
        ),
    ]);
}

}