<?php
defined('MOODLE_INTERNAL') || die();

class local_learningtwin_renderer extends plugin_renderer_base {

    public function render_learner_dashboard(array $data): string {
        $data['wwwroot']    = (new moodle_url('/'))->out(false);
        $data['sesskey']    = sesskey();
        $data['is_learner'] = true;
        // Ensure JSON blobs are always set.
        if (!isset($data['engagement_json'])) {
            $data['engagement_json'] = json_encode($data['engagement_trend'] ?? []);
        }
        if (!isset($data['skills_json'])) {
            $data['skills_json'] = json_encode($data['skill_vector'] ?? []);
        }
        if (!isset($data['gauge_score'])) {
            $data['gauge_score'] = (int)(($data['profile']['twin_score'] ?? 0));
        }
        return $this->render_from_template('local_learningtwin/learner_dashboard', $data);
    }

    public function render_manager_dashboard(array $data): string {
        $data['wwwroot']    = (new moodle_url('/'))->out(false);
        $data['sesskey']    = sesskey();
        $data['is_manager'] = true;
        if (!isset($data['risk_json'])) {
            $data['risk_json'] = json_encode($data['risk_distribution'] ?? []);
        }
        if (!isset($data['effectiveness_json'])) {
            $data['effectiveness_json'] = json_encode($data['course_effectiveness'] ?? []);
        }
        if (!isset($data['heatmap_json'])) {
            $data['heatmap_json'] = json_encode($data['heatmap'] ?? []);
        }
        return $this->render_from_template('local_learningtwin/manager_dashboard', $data);
    }

    public function render_admin_dashboard(array $data): string {
        $data['wwwroot']   = (new moodle_url('/'))->out(false);
        $data['sesskey']   = sesskey();
        $data['is_admin']  = true;
        if (!isset($data['trend_json'])) {
            $data['trend_json'] = json_encode($data['engagement_trend'] ?? []);
        }
        if (!isset($data['risk_json'])) {
            $data['risk_json'] = json_encode($data['risk_distribution'] ?? []);
        }
        return $this->render_from_template('local_learningtwin/admin_dashboard', $data);
    }

    public function render_simulation_tool(array $data): string {
        $data['wwwroot']  = (new moodle_url('/'))->out(false);
        $data['sesskey']  = sesskey();
        $data['is_simulation'] = true;
        return $this->render_from_template('local_learningtwin/simulation_tool', $data);
    }
}
