<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * Prediction Engine.
 * Computes completion_probability, predicted_score, and risk_level.
 */
class prediction_engine {

    const MODEL_VERSION = '1.0.0';

    public function run(?int $userid = null): void {
        global $DB;

        $params  = [];
        $usersql = '';

        if ($userid !== null) {
            $usersql = 'AND ue.userid = :userid';
            $params['userid'] = $userid;
        }

        $sql = "SELECT DISTINCT ue.userid, e.courseid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                  JOIN {course} c ON c.id = e.courseid
                 WHERE ue.status = 0
                   AND e.status  = 0
                   AND c.visible = 1
                   AND c.id     != " . SITEID . "
                   $usersql";

        $enrolments = $DB->get_records_sql($sql, $params);

        foreach ($enrolments as $enrolment) {
            try {
                $this->predict_for_user_course((int)$enrolment->userid, (int)$enrolment->courseid);
            } catch (\Throwable $e) {
                debugging(
                    'learningtwin prediction error uid=' . $enrolment->userid .
                    ' cid=' . $enrolment->courseid . ': ' . $e->getMessage(),
                    DEBUG_DEVELOPER
                );
            }
        }
    }

    public function predict_for_user_course(int $userid, int $courseid): void {
        global $DB;

        $agg        = $this->get_course_aggregates($userid, $courseid);
        $historical = $this->get_historical_data($userid);
        $eng_ratio  = $this->calc_engagement_time_ratio($userid, $courseid);
        $topic_mast = $this->get_topic_mastery($userid, $courseid);

        // Completion probability formula.
        $prob = (
            (0.25 * (float)$agg->avg_consistency)   +
            (0.20 * $eng_ratio)                     +
            (0.20 * $historical->past_completion_rate) +
            (0.15 * (float)$agg->avg_velocity)      +
            (0.20 * (float)$agg->avg_success_rate)
        );
        $prob = (float)round(max(0.0, min(1.0, $prob)), 4);

        // Predicted score formula.
        $pscore = (
            (0.50 * $historical->avg_score)                     +
            (0.30 * ((float)$agg->avg_success_rate * 100.0))   +
            (0.20 * ($topic_mast * 100.0))
        );
        $pscore = (float)round(max(0.0, min(100.0, $pscore)), 2);

        [$risk_level, $risk_factors] = $this->calculate_risk($userid, $courseid, $agg, $historical);

        // Actual course grade (if exists).
        $actual_score = null;
        $course_grade = $DB->get_record_sql(
            "SELECT gg.finalgrade, gi.grademax
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id
              WHERE gi.courseid  = :courseid
                AND gi.itemtype  = 'course'
                AND gg.userid    = :userid
                AND gg.finalgrade IS NOT NULL",
            ['courseid' => $courseid, 'userid' => $userid]
        );
        if ($course_grade && (float)$course_grade->grademax > 0) {
            $actual_score = round((float)$course_grade->finalgrade / (float)$course_grade->grademax * 100.0, 2);
        }

        $now = time();
        $rec = new \stdClass();
        $rec->userid                 = $userid;
        $rec->courseid               = $courseid;
        $rec->completion_probability = $prob;
        $rec->predicted_score        = $pscore;
        $rec->actual_score           = $actual_score;
        $rec->risk_level             = $risk_level;
        $rec->risk_factors           = json_encode($risk_factors);
        $rec->model_version          = self::MODEL_VERSION;
        $rec->timemodified           = $now;

        $existing = $DB->get_record('learningtwin_predictions', ['userid' => $userid, 'courseid' => $courseid]);

        if ($existing) {
            $rec->id = $existing->id;
            $DB->update_record('learningtwin_predictions', $rec);
        } else {
            $rec->timecreated = $now;
            $DB->insert_record('learningtwin_predictions', $rec);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function get_course_aggregates(int $userid, int $courseid): \stdClass {
        global $DB;

        $sql = "SELECT COALESCE(AVG(consistency_score), 0) AS avg_consistency,
                       COALESCE(AVG(success_rate), 0)      AS avg_success_rate,
                       COALESCE(AVG(velocity), 0)          AS avg_velocity,
                       COALESCE(AVG(engagement_time), 0)   AS avg_engagement_time,
                       COALESCE(AVG(struggle_index), 0)    AS avg_struggle,
                       COALESCE(AVG(confidence_score), 0)  AS avg_confidence,
                       COUNT(id)                            AS metric_count
                  FROM {learningtwin_metrics}
                 WHERE userid = :userid AND courseid = :courseid";

        $result = $DB->get_record_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);

        if (!$result) {
            return (object)[
                'avg_consistency'    => 0.0,
                'avg_success_rate'   => 0.0,
                'avg_velocity'       => 0.0,
                'avg_engagement_time'=> 0.0,
                'avg_struggle'       => 0.0,
                'avg_confidence'     => 0.0,
                'metric_count'       => 0,
            ];
        }

        return $result;
    }

    private function get_historical_data(int $userid): \stdClass {
        global $DB;

        $total = (int)$DB->count_records_select('course_completions', 'userid = :uid', ['uid' => $userid]);
        $done  = (int)$DB->count_records_select(
            'course_completions',
            'userid = :uid AND timecompleted > 0',
            ['uid' => $userid]
        );

        $past_rate = $total > 0 ? round($done / $total, 4) : 0.5;

        $avg = $DB->get_field_sql(
            "SELECT COALESCE(AVG(gg.finalgrade / gi.grademax * 100), 50)
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id
              WHERE gi.itemtype     = 'course'
                AND gg.userid       = :userid
                AND gg.finalgrade   IS NOT NULL
                AND gi.grademax     > 0",
            ['userid' => $userid]
        );

        return (object)[
            'past_completion_rate' => $past_rate,
            'avg_score'            => (float)round($avg ?? 50.0, 2),
        ];
    }

    private function calc_engagement_time_ratio(int $userid, int $courseid): float {
        global $DB;

        $cm_count = (int)$DB->count_records('course_modules', ['course' => $courseid, 'visible' => 1]);
        $expected  = max(1, $cm_count * 1800); // 30 min per module.

        $actual = $DB->get_field_sql(
            "SELECT COALESCE(SUM(engagement_time), 0)
               FROM {learningtwin_metrics}
              WHERE userid = :userid AND courseid = :courseid",
            ['userid' => $userid, 'courseid' => $courseid]
        );

        return (float)round(min(1.0, (float)$actual / $expected), 4);
    }

    private function get_topic_mastery(int $userid, int $courseid): float {
        global $DB;

        $sql = "SELECT COALESCE(AVG(m.success_rate), 0) AS avg_mastery
                  FROM {learningtwin_metrics} m
                  JOIN {learningtwin_topic_map} tm ON tm.cmid = m.cmid
                 WHERE m.userid = :userid AND m.courseid = :courseid";

        $result = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $courseid]);
        return (float)round(max(0.0, min(1.0, (float)$result)), 4);
    }

    private function calculate_risk(int $userid, int $courseid, \stdClass $agg, \stdClass $hist): array {
        global $DB;

        $factors    = [];
        $risk_score = 0.0;

        // Last event.
        $last = $DB->get_field_sql(
            "SELECT MAX(timecreated) FROM {learningtwin_events}
              WHERE userid = :userid AND courseid = :courseid",
            ['userid' => $userid, 'courseid' => $courseid]
        );

        $days_inactive = $last ? (time() - (int)$last) / DAYSECS : 999;

        if ($days_inactive > 14) {
            $factors[]   = 'long_inactivity';
            $risk_score += 0.35;
        } elseif ($days_inactive > 7) {
            $factors[]   = 'inactivity';
            $risk_score += 0.15;
        }

        if ((float)$agg->avg_success_rate < 0.4) {
            $factors[]   = 'low_success_rate';
            $risk_score += 0.30;
        } elseif ((float)$agg->avg_success_rate < 0.6) {
            $factors[]   = 'below_average_success';
            $risk_score += 0.10;
        }

        if ((float)$agg->avg_struggle > 0.6) {
            $factors[]   = 'high_struggle';
            $risk_score += 0.20;
        }

        if ($hist->past_completion_rate < 0.3) {
            $factors[]   = 'poor_completion_history';
            $risk_score += 0.15;
        }

        $risk_score = min(1.0, $risk_score);
        $level      = $risk_score >= 0.6 ? 'high' : ($risk_score >= 0.3 ? 'medium' : 'low');

        return [$level, $factors];
    }
}
