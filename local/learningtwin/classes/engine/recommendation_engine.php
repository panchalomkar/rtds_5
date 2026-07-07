<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * Recommendation Engine.
 * Steps: identify weak topics → map activities → rank → build path → personalise.
 */
class recommendation_engine {

    const WEAK_THRESHOLD = 0.60;

    public function run(?int $userid = null): void {
        global $DB;

        $where  = '';
        $params = [];

        if ($userid !== null) {
            $where  = 'WHERE userid = :userid';
            $params = ['userid' => $userid];
        }

        $profiles = $DB->get_records_sql(
            "SELECT userid FROM {learningtwin_profile} $where",
            $params
        );

        foreach ($profiles as $p) {
            try {
                $this->generate_for_user((int)$p->userid);
            } catch (\Throwable $e) {
                debugging('learningtwin reco error uid=' . $p->userid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    public function generate_for_user(int $userid): void {
        global $DB;

        $profile = $DB->get_record('learningtwin_profile', ['userid' => $userid]);
        $pattern = $profile ? ($profile->learning_pattern ?? 'consistent') : 'consistent';

        $courses = enrol_get_users_courses($userid, true);

        foreach ($courses as $course) {
            try {
                $this->generate_for_user_course($userid, (int)$course->id, $pattern);
            } catch (\Throwable $e) {
                debugging('learningtwin reco course error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    public function generate_for_user_course(int $userid, int $courseid, string $pattern = 'consistent'): void {
        global $DB;

        $weak_topics = $this->get_weak_topics($userid, $courseid);

        if (empty($weak_topics)) {
            return;
        }

        $recommendations = [];

        foreach ($weak_topics as $topic) {
            $cms = $this->get_cms_for_topic($topic->topicslug, $courseid);

            foreach ($cms as $cm) {
                $priority = $this->rank_activity($cm, $topic, $pattern);
                $rtype    = $this->determine_type($cm, $pattern);
                $mastery  = (float)($topic->mastery ?? 0);

                $rec               = new \stdClass();
                $rec->userid       = $userid;
                $rec->courseid     = $courseid;
                $rec->cmid         = (int)$cm->cmid;
                $rec->reason       = $this->build_reason($topic->topicname ?? 'this topic', $mastery);
                $rec->ai_insight   = null;
                $rec->priority     = $priority;
                $rec->rtype        = $rtype;
                $rec->status       = 'pending';
                $rec->timecreated  = time();
                $rec->timemodified = time();

                $recommendations[] = $rec;
            }
        }

        if (empty($recommendations)) {
            return;
        }

        usort($recommendations, fn($a, $b) => $b->priority <=> $a->priority);
        $recommendations = array_slice($recommendations, 0, 10);

        // Clear old pending recommendations for this user+course.
        $DB->delete_records('learningtwin_recommendations', [
            'userid'   => $userid,
            'courseid' => $courseid,
            'status'   => 'pending',
        ]);

        foreach ($recommendations as $rec) {
            $DB->insert_record('learningtwin_recommendations', $rec);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function get_weak_topics(int $userid, int $courseid): array {
        global $DB;

        // Avoid HAVING alias issue by wrapping in subquery.
        $sql = "SELECT topicslug, topicname, difficulty, mastery
                  FROM (
                    SELECT tm.topicslug,
                           tm.topicname,
                           tm.difficulty,
                           COALESCE(AVG(m.success_rate), 0) AS mastery
                      FROM {learningtwin_topic_map} tm
                 LEFT JOIN {learningtwin_metrics} m
                        ON m.cmid = tm.cmid AND m.userid = :userid
                     WHERE tm.courseid = :courseid
                  GROUP BY tm.topicslug, tm.topicname, tm.difficulty
                  ) subq
                 WHERE mastery < :threshold
              ORDER BY mastery ASC";

        return array_values($DB->get_records_sql($sql, [
            'userid'    => $userid,
            'courseid'  => $courseid,
            'threshold' => self::WEAK_THRESHOLD,
        ]));
    }

    private function get_cms_for_topic(string $topicslug, int $courseid): array {
        global $DB;

        $sql = "SELECT cm.id AS cmid, tm.difficulty
                  FROM {course_modules} cm
                  JOIN {learningtwin_topic_map} tm ON tm.cmid = cm.id
                 WHERE tm.topicslug = :topicslug
                   AND cm.course    = :courseid
                   AND cm.visible   = 1
              ORDER BY tm.difficulty ASC, cm.added ASC";

        return array_values($DB->get_records_sql($sql, ['topicslug' => $topicslug, 'courseid' => $courseid]));
    }

    private function rank_activity(\stdClass $cm, \stdClass $topic, string $pattern): int {
        $score   = 50;
        $mastery = (float)($topic->mastery ?? 0);
        $diff    = $cm->difficulty ?? 'medium';

        if ($pattern === 'fast'   && $diff === 'hard')  { $score += 20; }
        elseif ($pattern === 'slow' && $diff === 'easy') { $score += 20; }
        else                                             { $score += 10; }

        $score += (int)((1.0 - $mastery) * 20.0);

        return max(0, min(100, $score));
    }

    private function determine_type(\stdClass $cm, string $pattern): string {
        $diff = $cm->difficulty ?? 'medium';
        if ($pattern === 'high_failure')  { return 'micro'; }
        if ($diff === 'easy')             { return 'weak_topic'; }
        if ($diff === 'hard')             { return 'next_step'; }
        return 'retry';
    }

    private function build_reason(string $topicname, float $mastery): string {
        $pct = round($mastery * 100.0);
        return "Your mastery of \"{$topicname}\" is at {$pct}%. " .
               'Completing this activity will strengthen your knowledge in this area.';
    }
}
