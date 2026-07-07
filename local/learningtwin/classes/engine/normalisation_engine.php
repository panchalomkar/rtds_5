<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * Normalisation Engine.
 * Converts raw mdl_learningtwin_events into structured metrics.
 */
class normalisation_engine {

    /**
     * Process events and build/update metrics.
     * @param int|null $userid   Limit to one user (null = all).
     * @param int|null $since    Only events newer than this timestamp.
     */
    public function run(?int $userid = null, ?int $since = null): void {
        global $DB;

        $since = $since ?? (time() - 7 * DAYSECS);
        $params = ['timecreated' => $since];
        $usercond = '';

        if ($userid !== null) {
            $usercond = ' AND userid = :userid';
            $params['userid'] = $userid;
        }

        $sql = "SELECT DISTINCT userid, courseid, cmid
                  FROM {learningtwin_events}
                 WHERE timecreated >= :timecreated
                   AND courseid > 0
                   AND cmid > 0
                   $usercond";

        $combos = $DB->get_records_sql($sql, $params);

        foreach ($combos as $combo) {
            try {
                $this->calculate_for_cm((int)$combo->userid, (int)$combo->courseid, (int)$combo->cmid);
            } catch (\Throwable $e) {
                debugging('learningtwin normalisation error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Calculate metrics for a single user+course+cm.
     */
    public function calculate_for_cm(int $userid, int $courseid, int $cmid): void {
        global $DB;

        $events = $DB->get_records(
            'learningtwin_events',
            ['userid' => $userid, 'courseid' => $courseid, 'cmid' => $cmid],
            'timecreated ASC'
        );

        if (empty($events)) {
            return;
        }

        $metrics = $this->compute_metrics(array_values($events), $userid, $courseid, $cmid);

        $existing = $DB->get_record('learningtwin_metrics', [
            'userid'   => $userid,
            'courseid' => $courseid,
            'cmid'     => $cmid,
        ]);

        $now = time();

        if ($existing) {
            $metrics->id           = $existing->id;
            $metrics->timemodified = $now;
            $DB->update_record('learningtwin_metrics', $metrics);
        } else {
            $metrics->timecreated  = $now;
            $metrics->timemodified = $now;
            $DB->insert_record('learningtwin_metrics', $metrics);
        }
    }

    /**
     * Core computation: raw events → metrics object.
     */
    private function compute_metrics(array $events, int $userid, int $courseid, int $cmid): \stdClass {
        $m = new \stdClass();
        $m->userid   = $userid;
        $m->courseid = $courseid;
        $m->cmid     = $cmid;

        $timestamps = array_map(fn($e) => (int)$e->timecreated, $events);
        sort($timestamps);

        // Engagement time.
        $m->engagement_time = $this->calc_engagement_time($timestamps);

        // Attempts.
        $attempt_actions = ['submitted', 'created', 'updated', 'completed', 'passed'];
        $m->attempts = max(1, count(array_filter($events, fn($e) => in_array($e->action, $attempt_actions, true))));

        // Completion status.
        $m->completion_status = $this->get_completion_status($events);

        // Success rate from gradebook.
        $m->success_rate = $this->calc_success_rate($userid, $cmid);

        // Interaction depth.
        $unique_actions = count(array_unique(array_column($events, 'action')));
        $m->interaction_depth = min(1.0, round($unique_actions / 5.0, 4));

        // Drop-off point.
        $m->drop_off_point = ($m->completion_status >= 1)
            ? 1.0
            : (float)round(min(1.0, count($events) / 10.0), 4);

        // Consistency.
        $m->consistency_score = $this->calc_consistency($timestamps);

        // Velocity: events per day.
        $span_days = max(1, ($timestamps[count($timestamps) - 1] - $timestamps[0]) / DAYSECS);
        $m->velocity = (float)round(min(1.0, (count($events) / $span_days) / 10.0), 4);

        // Struggle index.
        $m->struggle_index = (float)round(min(1.0,
            (($m->attempts - 1) * 0.15) + ((1 - $m->success_rate) * 0.85)
        ), 4);

        // Confidence score.
        $m->confidence_score = (float)round(max(0.0, min(1.0,
            ($m->success_rate        * 0.60) +
            (($m->completion_status > 0 ? 1.0 : 0.0) * 0.20) +
            ((1 - $m->struggle_index) * 0.20)
        )), 4);

        return $m;
    }

    /**
     * Estimate engagement time from sorted timestamps.
     * Gap > 30 min = new session boundary.
     */
    private function calc_engagement_time(array $sorted): int {
        if (count($sorted) < 2) {
            return 60;
        }
        $total = 0;
        $gap   = 1800;
        for ($i = 1; $i < count($sorted); $i++) {
            $diff = $sorted[$i] - $sorted[$i - 1];
            if ($diff < $gap) {
                $total += $diff;
            }
        }
        return max(60, $total);
    }

    /**
     * Derive completion status (0=not started, 1=in progress, 2=complete).
     */
    private function get_completion_status(array $events): int {
        $complete_actions = ['completed', 'submitted', 'passed', 'graded'];
        foreach ($events as $e) {
            if (in_array($e->action, $complete_actions, true)) {
                return 2;
            }
            // Check completion_updated event's other data.
            if (strpos($e->eventname, 'completion_updated') !== false && !empty($e->other)) {
                $other = json_decode($e->other, true);
                if (!empty($other['completionstate']) && (int)$other['completionstate'] >= 1) {
                    return 2;
                }
            }
        }
        return count($events) > 0 ? 1 : 0;
    }

    /**
     * Get actual success rate from gradebook.
     * Uses grade_items.iteminstance (the module's instance id, not cmid).
     */
    private function calc_success_rate(int $userid, int $cmid): float {
        global $DB;

        // Get module instance from course_modules.
        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id,instance,module,course', IGNORE_MISSING);
        if (!$cm) {
            return 0.0;
        }

        $sql = "SELECT gg.finalgrade, gi.grademax
                  FROM {grade_items} gi
                  JOIN {grade_grades} gg ON gg.itemid = gi.id
                 WHERE gi.iteminstance = :instance
                   AND gi.courseid     = :courseid
                   AND gg.userid       = :userid
                   AND gi.grademax     > 0
                   AND gg.finalgrade   IS NOT NULL
              ORDER BY gg.timemodified DESC";

        $grades = $DB->get_records_sql($sql, [
            'instance' => (int)$cm->instance,
            'courseid' => (int)$cm->course,
            'userid'   => $userid,
        ], 0, 1);

        if (!empty($grades)) {
            $grade = reset($grades);
            return (float)round($grade->finalgrade / $grade->grademax, 4);
        }

        return 0.0;
    }

    /**
     * Consistency: ratio of unique access days to total span days.
     */
    private function calc_consistency(array $sorted): float {
        if (count($sorted) < 2) {
            return 0.0;
        }
        $days      = array_unique(array_map(fn($ts) => date('Y-m-d', $ts), $sorted));
        $span_days = max(1, (end($sorted) - reset($sorted)) / DAYSECS);
        return (float)round(min(1.0, count($days) / $span_days), 4);
    }
}
