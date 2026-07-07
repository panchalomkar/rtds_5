<?php
// Learning Twin AJAX endpoint.
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_login();

global $USER, $DB;

header('Content-Type: application/json; charset=utf-8');

// Validate sesskey on all POST requests.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sesskey = required_param('sesskey', PARAM_RAW);
    if (!confirm_sesskey($sesskey)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid session key']);
        exit;
    }
}

$action  = required_param('action', PARAM_ALPHANUMEXT);
$context = context_system::instance();

try {
    switch ($action) {

        case 'simulate':
            require_capability('local/learningtwin:simulate', $context);
            $userid   = required_param('userid',   PARAM_INT);
            $courseid = required_param('courseid', PARAM_INT);
            $type     = required_param('type',     PARAM_ALPHANUMEXT);
            $params   = json_decode(required_param('params', PARAM_RAW), true) ?? [];

            $engine = new \local_learningtwin\engine\simulation_engine();
            $result = $engine->simulate($userid, $courseid, ['type' => $type, 'params' => $params]);
            echo json_encode(['success' => true, 'data' => $result]);
            break;

        case 'dismiss_recommendation':
            require_capability('local/learningtwin:viewown', $context);
            $rec_id = required_param('id', PARAM_INT);
            // Only allow dismissing own recommendations.
            $rec = $DB->get_record('learningtwin_recommendations', ['id' => $rec_id], 'id,userid', IGNORE_MISSING);
            if (!$rec || (int)$rec->userid !== (int)$USER->id) {
                throw new \moodle_exception('accessdenied', 'error');
            }
            $DB->set_field('learningtwin_recommendations', 'status', 'dismissed', ['id' => $rec_id]);
            echo json_encode(['success' => true]);
            break;

        case 'get_team_member':
            require_capability('local/learningtwin:viewteam', $context);
            $member_id  = required_param('userid', PARAM_INT);
            $team_engine = new \local_learningtwin\engine\team_mapping_engine();
            $team_ids   = $team_engine->get_team((int)$USER->id);
            if (!in_array($member_id, $team_ids, true)) {
                throw new \moodle_exception('accessdenied', 'error');
            }
            $member_data = \local_learningtwin\data_service::get_learner_data($member_id);
            echo json_encode(['success' => true, 'data' => $member_data]);
            break;

        case 'get_course_modules':
            require_capability('local/learningtwin:simulate', $context);
            $courseid = required_param('courseid', PARAM_INT);

            $sql = "SELECT cm.id, m.name AS modtype, cm.instance
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE cm.course = :courseid AND cm.visible = 1
                  ORDER BY cm.added ASC";

            $cms    = $DB->get_records_sql($sql, ['courseid' => $courseid]);
            $result = [];

            foreach ($cms as $cm) {
                $mod_name = $DB->get_field($cm->modtype, 'name', ['id' => $cm->instance]);
                $result[] = [
                    'id'   => (int)$cm->id,
                    'name' => $mod_name ?: ucfirst($cm->modtype) . ' ' . $cm->id,
                    'type' => $cm->modtype,
                ];
            }

            echo json_encode(['success' => true, 'data' => $result]);
            break;

        default:
            throw new \moodle_exception('invalidaction', 'error');
    }

} catch (\moodle_exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Internal error']);
    debugging('learningtwin ajax error: ' . $e->getMessage(), DEBUG_DEVELOPER);
}
