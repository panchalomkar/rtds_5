<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * Twin Profile Engine.
 * Builds / updates the per-user Learning Twin composite profile.
 */
class twin_profile_engine {

    public function run(?int $userid = null): void {
        global $DB;

        $where  = '';
        $params = [];

        if ($userid !== null) {
            $where  = 'WHERE userid = :userid';
            $params = ['userid' => $userid];
        }

        $users = $DB->get_records_sql(
            "SELECT DISTINCT userid FROM {learningtwin_metrics} $where",
            $params
        );

        foreach ($users as $u) {
            try {
                $this->build_profile((int)$u->userid);
            } catch (\Throwable $e) {
                debugging('learningtwin profile error uid=' . $u->userid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    public function build_profile(int $userid): void {
        global $DB;

        $now = time();

        // Aggregated metrics across all courses.
        $agg = $DB->get_record_sql(
            "SELECT COALESCE(AVG(confidence_score), 0) AS avg_confidence,
                    COALESCE(AVG(success_rate), 0)      AS avg_success,
                    COALESCE(AVG(consistency_score), 0) AS avg_consistency,
                    COALESCE(AVG(struggle_index), 0)    AS avg_struggle,
                    COALESCE(AVG(velocity), 0)          AS avg_velocity,
                    COALESCE(SUM(engagement_time), 0)   AS total_time,
                    COUNT(DISTINCT courseid)             AS total_courses
               FROM {learningtwin_metrics}
              WHERE userid = :userid",
            ['userid' => $userid]
        );

        if (!$agg) {
            return;
        }

        $skill_vector = $this->build_skill_vector($userid);

        // Completed courses.
        $completed = (int)$DB->count_records_select(
            'course_completions',
            'userid = :uid AND timecompleted > 0',
            ['uid' => $userid]
        );

        // Average course score.
        $avg_score_raw = $DB->get_field_sql(
            "SELECT COALESCE(AVG(gg.finalgrade / gi.grademax * 100), 0)
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id
              WHERE gi.itemtype   = 'course'
                AND gg.userid     = :userid
                AND gg.finalgrade IS NOT NULL
                AND gi.grademax   > 0",
            ['userid' => $userid]
        );

        $risk_score             = $this->compute_risk_score($userid, $agg);
        $completion_probability = (float)round(max(0.0, min(1.0,
            ((float)$agg->avg_consistency * 0.25) +
            ((float)$agg->avg_success     * 0.30) +
            ((float)$agg->avg_velocity    * 0.20) +
            ((1.0 - (float)$agg->avg_struggle) * 0.25)
        )), 4);

        $learning_pattern   = $this->detect_learning_pattern($agg);
        $engagement_pattern = $this->detect_engagement_pattern($userid);

        $twin_score = (float)round(
            ((float)$agg->avg_confidence   * 25.0) +
            ($completion_probability        * 25.0) +
            ((float)$agg->avg_consistency  * 25.0) +
            ((1.0 - $risk_score)            * 25.0),
            2
        );

        $rec = new \stdClass();
        $rec->userid                 = $userid;
        $rec->skill_vector           = json_encode($skill_vector);
        $rec->confidence_score       = (float)round((float)$agg->avg_confidence, 4);
        $rec->risk_score             = (float)round($risk_score, 4);
        $rec->completion_probability = $completion_probability;
        $rec->learning_pattern       = $learning_pattern;
        $rec->engagement_pattern     = $engagement_pattern;
        $rec->twin_score             = $twin_score;
        $rec->total_courses          = (int)$agg->total_courses;
        $rec->completed_courses      = $completed;
        $rec->avg_score              = (float)round((float)($avg_score_raw ?? 0), 2);
        $rec->total_time             = (int)$agg->total_time;
        $rec->timemodified           = $now;

        $existing = $DB->get_record('learningtwin_profile', ['userid' => $userid]);

        if ($existing) {
            $rec->id = $existing->id;
            $DB->update_record('learningtwin_profile', $rec);
        } else {
            $rec->timecreated = $now;
            $DB->insert_record('learningtwin_profile', $rec);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function build_skill_vector(int $userid): array {
        global $DB;

        $sql = "SELECT tm.topicslug, tm.topicname,
                       COALESCE(AVG(m.success_rate), 0) AS mastery
                  FROM {learningtwin_topic_map} tm
             LEFT JOIN {learningtwin_metrics} m
                    ON m.cmid = tm.cmid AND m.userid = :userid
              GROUP BY tm.topicslug, tm.topicname
              ORDER BY mastery ASC";

        $rows   = $DB->get_records_sql($sql, ['userid' => $userid]);
        $vector = [];

        foreach ($rows as $row) {
            $vector[$row->topicslug] = [
                'name'    => $row->topicname,
                'mastery' => (float)round((float)$row->mastery, 4),
            ];
        }

        return $vector;
    }

    private function compute_risk_score(int $userid, \stdClass $agg): float {
        global $DB;

        $risk = 0.0;

        if ((float)$agg->avg_success < 0.4)    { $risk += 0.30; }
        if ((float)$agg->avg_struggle > 0.6)   { $risk += 0.20; }
        if ((float)$agg->avg_consistency < 0.2) { $risk += 0.25; }

        // Days since last event.
        $last = $DB->get_field_sql(
            "SELECT MAX(timecreated) FROM {learningtwin_events} WHERE userid = :userid",
            ['userid' => $userid]
        );

        if ($last) {
            $days = (time() - (int)$last) / DAYSECS;
            if ($days > 14)     { $risk += 0.25; }
            elseif ($days > 7) { $risk += 0.10; }
        } else {
            $risk += 0.25;
        }

        return (float)min(1.0, $risk);
    }

    private function detect_learning_pattern(\stdClass $agg): string {
        if ((float)$agg->avg_velocity > 0.7 && (float)$agg->avg_success > 0.75) {
            return 'fast';
        }
        if ((float)$agg->avg_velocity < 0.3) {
            return 'slow';
        }
        if ((float)$agg->avg_struggle > 0.6) {
            return 'high_failure';
        }
        if ((float)$agg->avg_consistency > 0.7) {
            return 'consistent';
        }
        return 'binge';
    }

    private function detect_engagement_pattern(int $userid): string {
        global $DB;

        // Fetch last 200 event timestamps — PHP side grouping avoids DB-specific date functions.
        $events = $DB->get_records_select(
            'learningtwin_events',
            'userid = :userid',
            ['userid' => $userid],
            'timecreated DESC',
            'timecreated',
            0,
            200
        );

        if (empty($events)) {
            return 'random';
        }

        $hours = array_map(fn($e) => (int)date('G', (int)$e->timecreated), array_values($events));
        $avg   = array_sum($hours) / count($hours);

        if ($avg >= 6  && $avg < 12) { return 'morning'; }
        if ($avg >= 12 && $avg < 18) { return 'afternoon'; }
        if ($avg >= 18)              { return 'evening'; }

        return 'random';
    }
}
