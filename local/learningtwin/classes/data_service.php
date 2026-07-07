<?php
namespace local_learningtwin;

defined('MOODLE_INTERNAL') || die();

/**
 * Data Service — central data access layer for all dashboards.
 * All JSON vars required by templates are explicitly built here.
 */
class data_service {

    // ── LEARNER ───────────────────────────────────────────────────────────────

    public static function get_learner_data(int $userid): array {
        global $DB;

        $cache    = \cache::make('local_learningtwin', 'dashboard');
        $cachekey = "learner_{$userid}";

        if ($cached = $cache->get($cachekey)) {
            return $cached;
        }

        $profile = $DB->get_record('learningtwin_profile', ['userid' => $userid]);

        // Build skill vector array.
        $skill_vector = [];
        if ($profile && !empty($profile->skill_vector)) {
            $raw = json_decode($profile->skill_vector, true) ?? [];
            foreach ($raw as $slug => $info) {
                $mastery = (float)($info['mastery'] ?? 0) * 100.0;
                $skill_vector[] = [
                    'topic'   => $info['name'] ?? $slug,
                    'mastery' => round($mastery, 1),
                    'weak'    => $mastery < 60,
                ];
            }
        }

        $predictions     = self::get_user_course_predictions($userid);
        $recommendations = self::get_user_recommendations($userid, 5);
        $engagement_days = self::get_engagement_trend($userid, 30);
        $next_action     = self::get_next_best_action($recommendations);

        $formatted_profile = $profile
            ? self::format_profile($profile)
            : self::empty_profile($userid);

        // Pre-encode JSON for AMD JS data.
        $data = [
            'profile'          => $formatted_profile,
            'skill_vector'     => $skill_vector,
            'predictions'      => $predictions,
            'recommendations'  => $recommendations,
            'engagement_trend' => $engagement_days,
            'next_action'      => $next_action,
            // JSON blobs for AMD modules — must be set here.
            'engagement_json'  => json_encode($engagement_days),
            'skills_json'      => json_encode($skill_vector),
            'gauge_score'      => (int)($formatted_profile['twin_score'] ?? 0),
        ];

        $cache->set($cachekey, $data);
        return $data;
    }

    // ── MANAGER ───────────────────────────────────────────────────────────────

    public static function get_manager_data(int $manager_userid): array {
        global $DB;

        $cache    = \cache::make('local_learningtwin', 'dashboard');
        $cachekey = "manager_{$manager_userid}";

        if ($cached = $cache->get($cachekey)) {
            return $cached;
        }

        $team_engine = new engine\team_mapping_engine();
        $team_ids    = $team_engine->get_team($manager_userid);

        if (empty($team_ids)) {
            $empty = [
                'team_size'            => 0,
                'team_members'         => [],
                'avg_completion_prob'  => 0,
                'risk_distribution'    => ['high' => 0, 'medium' => 0, 'low' => 0],
                'heatmap'              => [],
                'course_effectiveness' => [],
                'interventions'        => [],
                'risk_json'            => '{"high":0,"medium":0,"low":0}',
                'effectiveness_json'   => '[]',
                'heatmap_json'         => '[]',
            ];
            return $empty;
        }

        [$in_sql, $in_params] = $DB->get_in_or_equal($team_ids, SQL_PARAMS_NAMED, 'uid');

        $members_raw = $DB->get_records_sql(
            "SELECT p.*, u.firstname, u.lastname, u.email
               FROM {learningtwin_profile} p
               JOIN {user} u ON u.id = p.userid
              WHERE p.userid $in_sql",
            $in_params
        );

        $avg_completion = 0.0;
        $risk_dist      = ['high' => 0, 'medium' => 0, 'low' => 0];
        $team_data      = [];

        foreach ($members_raw as $m) {
            $risk = self::risk_level_from_score((float)$m->risk_score);
            $risk_dist[$risk]++;
            $avg_completion += (float)$m->completion_probability;

            $team_data[] = [
                'userid'                 => (int)$m->userid,
                'fullname'               => fullname((object)[
                    'firstname' => $m->firstname,
                    'lastname'  => $m->lastname,
                ]),
                'email'                  => $m->email,
                'twin_score'             => round((float)$m->twin_score, 1),
                'completion_probability' => round((float)$m->completion_probability * 100, 1),
                'risk_score'             => round((float)$m->risk_score * 100, 1),
                'risk_level'             => $risk,
                'learning_pattern'       => $m->learning_pattern ?? 'unknown',
                'completed_courses'      => (int)$m->completed_courses,
                'total_courses'          => (int)$m->total_courses,
                'avg_score'              => round((float)$m->avg_score, 1),
            ];
        }

        if (!empty($members_raw)) {
            $avg_completion = round($avg_completion / count($members_raw) * 100, 1);
        }

        $heatmap              = self::build_team_heatmap($team_ids);
        $course_effectiveness = self::get_team_course_effectiveness($team_ids);
        $interventions        = self::get_intervention_suggestions($team_data);

        $data = [
            'team_size'            => count($team_ids),
            'team_members'         => $team_data,
            'avg_completion_prob'  => $avg_completion,
            'risk_distribution'    => $risk_dist,
            'heatmap'              => $heatmap,
            'course_effectiveness' => $course_effectiveness,
            'interventions'        => $interventions,
            // JSON blobs for AMD.
            'risk_json'            => json_encode($risk_dist),
            'effectiveness_json'   => json_encode($course_effectiveness),
            'heatmap_json'         => json_encode($heatmap),
        ];

        $cache->set($cachekey, $data);
        return $data;
    }

    // ── ADMIN ─────────────────────────────────────────────────────────────────

    public static function get_admin_data(): array {
        global $DB;

        $cache    = \cache::make('local_learningtwin', 'dashboard');
        $cachekey = 'admin_platform';

        if ($cached = $cache->get($cachekey)) {
            return $cached;
        }

        $total_users   = (int)$DB->count_records_select('user', 'deleted = 0 AND id != 1');
        $tracked_users = (int)$DB->get_field_sql(
            'SELECT COUNT(DISTINCT userid) FROM {learningtwin_events}'
        );
        $total_events   = (int)$DB->count_records('learningtwin_events');
        $total_profiles = (int)$DB->count_records('learningtwin_profile');

        $avg_twin_raw = $DB->get_field_sql('SELECT COALESCE(AVG(twin_score), 0) FROM {learningtwin_profile}');
        $avg_twin     = round((float)$avg_twin_raw, 1);

        $high_risk   = (int)$DB->count_records_select('learningtwin_profile', 'risk_score >= 0.6');
        $medium_risk = (int)$DB->count_records_select('learningtwin_profile', 'risk_score >= 0.3 AND risk_score < 0.6');
        $low_risk    = (int)$DB->count_records_select('learningtwin_profile', 'risk_score < 0.3');

        $risk_dist    = ['high' => $high_risk, 'medium' => $medium_risk, 'low' => $low_risk];
        $course_ranks = self::get_course_effectiveness_ranking();
        $ai_stats     = self::get_ai_stats();
        $trend        = self::get_platform_engagement_trend(30);
        $accuracy     = self::get_prediction_accuracy();

        // Add rank to each course.
        $i = 1;
        foreach ($course_ranks as &$cr) {
            $cr['rank'] = $i++;
        }
        unset($cr);

        $data = [
            'total_users'          => $total_users,
            'tracked_users'        => $tracked_users,
            'total_events'         => number_format($total_events),
            'total_profiles'       => $total_profiles,
            'avg_twin_score'       => $avg_twin,
            'risk_distribution'    => $risk_dist,
            'course_rankings'      => $course_ranks,
            'ai_stats'             => $ai_stats,
            'engagement_trend'     => $trend,
            'prediction_accuracy'  => $accuracy,
            // JSON blobs for AMD.
            'trend_json'           => json_encode($trend),
            'risk_json'            => json_encode($risk_dist),
        ];

        $cache->set($cachekey, $data);
        return $data;
    }

    // ── Private Helpers ───────────────────────────────────────────────────────

    private static function format_profile(\stdClass $p): array {
        $risk = self::risk_level_from_score((float)$p->risk_score);
        return [
            'userid'                 => (int)$p->userid,
            'twin_score'             => round((float)$p->twin_score, 1),
            'confidence_score'       => round((float)$p->confidence_score * 100, 1),
            'risk_score'             => round((float)$p->risk_score * 100, 1),
            'risk_level'             => $risk,
            'risk_high'              => ($risk === 'high'),
            'risk_medium'            => ($risk === 'medium'),
            'risk_low'               => ($risk === 'low'),
            'completion_probability' => round((float)$p->completion_probability * 100, 1),
            'learning_pattern'       => $p->learning_pattern ?? 'unknown',
            'engagement_pattern'     => $p->engagement_pattern ?? 'unknown',
            'total_courses'          => (int)$p->total_courses,
            'completed_courses'      => (int)$p->completed_courses,
            'avg_score'              => round((float)$p->avg_score, 1),
            'total_time_hours'       => round((int)$p->total_time / 3600, 1),
        ];
    }

    private static function empty_profile(int $userid): array {
        return [
            'userid' => $userid, 'twin_score' => 0, 'confidence_score' => 0,
            'risk_score' => 0, 'risk_level' => 'low', 'risk_high' => false,
            'risk_medium' => false, 'risk_low' => true,
            'completion_probability' => 0, 'learning_pattern' => 'unknown',
            'engagement_pattern' => 'unknown', 'total_courses' => 0,
            'completed_courses' => 0, 'avg_score' => 0, 'total_time_hours' => 0,
        ];
    }

    private static function risk_level_from_score(float $score): string {
        if ($score >= 0.6) { return 'high'; }
        if ($score >= 0.3) { return 'medium'; }
        return 'low';
    }

    private static function get_user_course_predictions(int $userid): array {
        global $DB;

        $sql = "SELECT p.*, c.fullname AS coursename
                  FROM {learningtwin_predictions} p
                  JOIN {course} c ON c.id = p.courseid
                 WHERE p.userid = :userid
              ORDER BY p.completion_probability ASC";

        $rows   = $DB->get_records_sql($sql, ['userid' => $userid], 0, 10);
        $result = [];

        foreach ($rows as $row) {
            $factors = json_decode($row->risk_factors ?? '[]', true);
            $result[] = [
                'courseid'               => (int)$row->courseid,
                'coursename'             => $row->coursename,
                'completion_probability' => round((float)$row->completion_probability * 100, 1),
                'predicted_score'        => round((float)$row->predicted_score, 1),
                'actual_score'           => $row->actual_score !== null ? round((float)$row->actual_score, 1) : null,
                'has_actual'             => $row->actual_score !== null,
                'risk_level'             => $row->risk_level ?? 'low',
                'risk_factors'           => is_array($factors) ? $factors : [],
            ];
        }

        return $result;
    }

    private static function get_user_recommendations(int $userid, int $limit = 5): array {
        global $DB;

        $sql = "SELECT r.id, r.courseid, r.cmid, r.reason, r.ai_insight, r.priority, r.rtype,
                       c.fullname AS coursename,
                       m.name AS modname,
                       cm.id AS cmid_actual
                  FROM {learningtwin_recommendations} r
                  JOIN {course} c ON c.id = r.courseid
                  JOIN {course_modules} cm ON cm.id = r.cmid
                  JOIN {modules} m ON m.id = cm.module
                 WHERE r.userid = :userid AND r.status = 'pending'
              ORDER BY r.priority DESC";

        $rows   = $DB->get_records_sql($sql, ['userid' => $userid], 0, $limit);
        $result = [];

        foreach ($rows as $row) {
            $url = new \moodle_url('/mod/' . $row->modname . '/view.php', ['id' => $row->cmid]);
            $result[] = [
                'id'         => (int)$row->id,
                'coursename' => $row->coursename,
                'cmid'       => (int)$row->cmid,
                'modname'    => ucfirst($row->modname),
                'reason'     => $row->reason ?? '',
                'ai_insight' => $row->ai_insight ?? '',
                'has_insight'=> !empty($row->ai_insight),
                'rtype'      => $row->rtype ?? 'retry',
                'priority'   => (int)$row->priority,
                'url'        => $url->out(false),
            ];
        }

        return $result;
    }

    /**
     * Get engagement events grouped by day — DB-agnostic using PHP-side grouping.
     */
    private static function get_engagement_trend(int $userid, int $days): array {
        global $DB;

        $since = time() - ($days * DAYSECS);

        // Fetch raw timestamps — PHP groups by day (avoids DATE_FORMAT / TO_CHAR).
        $events = $DB->get_records_select(
            'learningtwin_events',
            'userid = :userid AND timecreated >= :since',
            ['userid' => $userid, 'since' => $since],
            '',
            'timecreated'
        );

        $by_day = [];
        foreach ($events as $e) {
            $day = date('Y-m-d', (int)$e->timecreated);
            $by_day[$day] = ($by_day[$day] ?? 0) + 1;
        }

        ksort($by_day);

        $result = [];
        foreach ($by_day as $day => $count) {
            $result[] = ['day' => $day, 'count' => $count];
        }

        return $result;
    }

    private static function get_next_best_action(array $recommendations): array {
        if (empty($recommendations)) {
            return [
                'text' => 'Explore new courses to build your Learning Twin profile.',
                'url'  => '/course/index.php',
                'has_action' => false,
            ];
        }
        $top = $recommendations[0];
        return [
            'text'       => 'Resume: ' . $top['coursename'] . ' — ' . ($top['reason'] ?: 'Strengthen your weak topics.'),
            'url'        => $top['url'],
            'has_action' => true,
        ];
    }

    private static function build_team_heatmap(array $team_ids): array {
        global $DB;

        if (empty($team_ids)) {
            return [];
        }

        [$in_sql, $in_params] = $DB->get_in_or_equal($team_ids, SQL_PARAMS_NAMED, 'hid');

        $sql = "SELECT m.userid, tm.topicname,
                       COALESCE(AVG(m.success_rate), 0) AS mastery
                  FROM {learningtwin_metrics} m
                  JOIN {learningtwin_topic_map} tm ON tm.cmid = m.cmid
                 WHERE m.userid $in_sql
              GROUP BY m.userid, tm.topicname";

        $rows    = $DB->get_records_sql($sql, $in_params);
        $heatmap = [];

        foreach ($rows as $row) {
            $heatmap[] = [
                'userid'  => (int)$row->userid,
                'topic'   => $row->topicname,
                'mastery' => round((float)$row->mastery * 100, 1),
            ];
        }

        return $heatmap;
    }

    private static function get_team_course_effectiveness(array $team_ids): array {
        global $DB;

        if (empty($team_ids)) {
            return [];
        }

        [$in_sql, $in_params] = $DB->get_in_or_equal($team_ids, SQL_PARAMS_NAMED, 'ceid');

        $sql = "SELECT p.courseid, c.fullname,
                       AVG(p.completion_probability) AS avg_completion,
                       AVG(p.predicted_score)        AS avg_score,
                       COUNT(p.userid)               AS learner_count
                  FROM {learningtwin_predictions} p
                  JOIN {course} c ON c.id = p.courseid
                 WHERE p.userid $in_sql
              GROUP BY p.courseid, c.fullname
              ORDER BY avg_completion DESC";

        $rows   = $DB->get_records_sql($sql, $in_params, 0, 10);
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'courseid'       => (int)$row->courseid,
                'coursename'     => $row->fullname,
                'avg_completion' => round((float)$row->avg_completion * 100, 1),
                'avg_score'      => round((float)$row->avg_score, 1),
                'learner_count'  => (int)$row->learner_count,
            ];
        }

        return $result;
    }

    private static function get_intervention_suggestions(array $team_data): array {
        $interventions = [];
        foreach ($team_data as $m) {
            if ($m['risk_level'] === 'high') {
                $interventions[] = [
                    'userid'   => $m['userid'],
                    'fullname' => $m['fullname'],
                    'action'   => 'Immediate 1:1 check-in recommended. This learner has been inactive and shows low success rates.',
                    'priority' => 'urgent',
                ];
            } elseif ($m['risk_level'] === 'medium' && $m['completion_probability'] < 50) {
                $interventions[] = [
                    'userid'   => $m['userid'],
                    'fullname' => $m['fullname'],
                    'action'   => 'Consider a learning support session to address knowledge gaps.',
                    'priority' => 'high',
                ];
            }
        }
        return $interventions;
    }

    private static function get_course_effectiveness_ranking(): array {
        global $DB;

        $sql = "SELECT p.courseid, c.fullname,
                       AVG(p.completion_probability) AS avg_completion,
                       AVG(p.predicted_score)        AS avg_score,
                       COUNT(DISTINCT p.userid)       AS learner_count
                  FROM {learningtwin_predictions} p
                  JOIN {course} c ON c.id = p.courseid
              GROUP BY p.courseid, c.fullname
                HAVING COUNT(DISTINCT p.userid) >= 1
              ORDER BY avg_completion DESC";

        $rows   = $DB->get_records_sql($sql, [], 0, 20);
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'courseid'       => (int)$row->courseid,
                'coursename'     => $row->fullname,
                'avg_completion' => round((float)$row->avg_completion * 100, 1),
                'avg_score'      => round((float)$row->avg_score, 1),
                'learner_count'  => (int)$row->learner_count,
            ];
        }

        return $result;
    }

    private static function get_ai_stats(): array {
        global $DB;

        $total   = (int)$DB->count_records('learningtwin_ai_log');
        $success = (int)$DB->count_records('learningtwin_ai_log', ['success' => 1]);
        $avg_lat = $DB->get_field_sql('SELECT COALESCE(AVG(latency_ms), 0) FROM {learningtwin_ai_log}');

        return [
            'total_calls'    => $total,
            'success_rate'   => $total > 0 ? round($success / $total * 100, 1) : 0,
            'avg_latency_ms' => (int)round((float)$avg_lat),
        ];
    }

    private static function get_platform_engagement_trend(int $days): array {
        global $DB;

        $since  = time() - ($days * DAYSECS);
        $events = $DB->get_records_select(
            'learningtwin_events',
            'timecreated >= :since',
            ['since' => $since],
            '',
            'timecreated'
        );

        $by_day = [];
        foreach ($events as $e) {
            $day = date('Y-m-d', (int)$e->timecreated);
            $by_day[$day] = ($by_day[$day] ?? 0) + 1;
        }
        ksort($by_day);

        $result = [];
        foreach ($by_day as $day => $count) {
            $result[] = ['day' => $day, 'count' => $count];
        }

        return $result;
    }

    private static function get_prediction_accuracy(): array {
        global $DB;

        $sql = "SELECT COUNT(id) AS total,
                       SUM(CASE WHEN actual_score IS NOT NULL THEN 1 ELSE 0 END) AS with_actual,
                       AVG(CASE WHEN actual_score IS NOT NULL THEN ABS(predicted_score - actual_score) ELSE NULL END) AS avg_error
                  FROM {learningtwin_predictions}";

        $row = $DB->get_record_sql($sql);

        $avg_err = round((float)($row->avg_error ?? 0), 2);

        return [
            'total_predictions' => (int)($row->total ?? 0),
            'evaluated'         => (int)($row->with_actual ?? 0),
            'avg_error'         => $avg_err,
            'accuracy_pct'      => $avg_err > 0 ? round(max(0, 100 - $avg_err), 1) : 0,
        ];
    }
}
