<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * What-If Simulation Engine.
 */
class simulation_engine {

    public function simulate(int $userid, int $courseid, array $scenario): array {
        $type   = $scenario['type']   ?? 'duration_change';
        $params = $scenario['params'] ?? [];

        switch ($type) {
            case 'duration_change':
                $result = $this->simulate_duration_change($userid, $courseid, $params);
                break;
            case 'module_removal':
                $result = $this->simulate_module_removal($userid, $courseid, $params);
                break;
            case 'module_reorder':
                $result = $this->simulate_module_reorder($userid, $courseid, $params);
                break;
            case 'language_change':
                $result = $this->simulate_language_change($userid, $courseid, $params);
                break;
            default:
                $result = $this->empty_result('Unknown scenario type.');
        }

        $this->persist($userid, $courseid, $scenario, $result);
        return $result;
    }

    private function simulate_duration_change(int $userid, int $courseid, array $params): array {
        $current      = $this->get_current_prediction($userid, $courseid);
        $delta_hours  = (float)($params['delta_hours'] ?? 0);
        $direction    = $delta_hours >= 0 ? 1 : -1;
        $magnitude    = min(abs($delta_hours) * 0.02, 0.15);

        $ci = round($direction * $magnitude * 100.0, 1);
        $si = round($direction * $magnitude * 50.0, 1);
        $ei = round($direction * $magnitude * 80.0, 1);

        if ($delta_hours > 10) { $ci -= 5; $ei -= 8; }

        $label = $delta_hours >= 0 ? "Adding {$delta_hours}h increases depth" : 'Reducing content reduces cognitive load';

        return $this->build_result($ci, $si, $ei, $label . ' and may affect learner completion rates.', $current);
    }

    private function simulate_module_removal(int $userid, int $courseid, array $params): array {
        global $DB;

        $cmid    = (int)($params['cmid'] ?? 0);
        $current = $this->get_current_prediction($userid, $courseid);

        if (!$cmid) {
            return $this->empty_result('No course module specified.');
        }

        $metrics = $DB->get_record('learningtwin_metrics', ['userid' => $userid, 'cmid' => $cmid]);
        $ci = 0.0; $si = 0.0; $ei = 0.0;
        $notes = [];

        if ($metrics) {
            if ((float)$metrics->success_rate > 0.7)  { $si -= 3.5; $notes[] = 'Module contributes positively to scores.'; }
            if ((float)$metrics->struggle_index > 0.6) { $ci += 4.0; $ei += 3.0; $notes[] = 'High-struggle module — removal may improve flow.'; }
            if ((int)$metrics->engagement_time > 1800) { $ei -= 2.0; }
        }

        return $this->build_result($ci, $si, $ei, 'Module removal simulation. ' . implode(' ', $notes), $current);
    }

    private function simulate_module_reorder(int $userid, int $courseid, array $params): array {
        $current      = $this->get_current_prediction($userid, $courseid);
        $easy_first   = (bool)($params['easy_first'] ?? true);

        if ($easy_first) {
            return $this->build_result(5.0, 2.0, 4.0,
                'Starting with easier content reduces early drop-off and builds learner confidence before advanced topics.',
                $current);
        }

        return $this->build_result(-2.0, 1.5, -1.0,
            'Hard-first ordering increases early cognitive load but may deepen understanding for high performers.',
            $current);
    }

    private function simulate_language_change(int $userid, int $courseid, array $params): array {
        global $DB;

        $current     = $this->get_current_prediction($userid, $courseid);
        $target_lang = $params['language'] ?? 'en';
        $user_lang   = $DB->get_field('user', 'lang', ['id' => $userid]) ?: 'en';

        if ($user_lang === $target_lang) {
            return $this->build_result(0, 0, 0, 'No language change — already using preferred language.', $current);
        }

        return $this->build_result(-8.0, -5.0, -3.0,
            "Switching to {$target_lang} (learner prefers {$user_lang}) may reduce comprehension and completion rates.",
            $current);
    }

    private function get_current_prediction(int $userid, int $courseid): \stdClass {
        global $DB;

        $pred = $DB->get_record('learningtwin_predictions', ['userid' => $userid, 'courseid' => $courseid]);
        if ($pred) {
            return $pred;
        }

        return (object)['completion_probability' => 0.5, 'predicted_score' => 50.0];
    }

    private function build_result(float $ci, float $si, float $ei, string $summary, \stdClass $current): array {
        $base_c = round((float)$current->completion_probability * 100.0, 1);
        $base_s = round((float)$current->predicted_score, 1);

        return [
            'completion_impact'    => round($ci, 1),
            'score_impact'         => round($si, 1),
            'engagement_impact'    => round($ei, 1),
            'baseline_completion'  => $base_c,
            'baseline_score'       => $base_s,
            'projected_completion' => (float)max(0, min(100, $base_c + $ci)),
            'projected_score'      => (float)max(0, min(100, $base_s + $si)),
            'summary'              => $summary,
        ];
    }

    private function empty_result(string $msg): array {
        return [
            'completion_impact' => 0, 'score_impact' => 0, 'engagement_impact' => 0,
            'baseline_completion' => 0, 'baseline_score' => 0,
            'projected_completion' => 0, 'projected_score' => 0, 'summary' => $msg,
        ];
    }

    private function persist(int $userid, int $courseid, array $scenario, array $result): void {
        global $DB;
        try {
            $rec = new \stdClass();
            $rec->userid      = $userid;
            $rec->courseid    = $courseid;
            $rec->scenario    = json_encode($scenario);
            $rec->result      = json_encode($result);
            $rec->timecreated = time();
            $DB->insert_record('learningtwin_simulations', $rec, false);
        } catch (\Throwable $e) {
            debugging('learningtwin simulation persist error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
