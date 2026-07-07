<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
global $USER, $DB, $PAGE, $OUTPUT;
$userid  = optional_param('userid', $USER->id, PARAM_INT);
$context = context_system::instance();
if ((int)$userid !== (int)$USER->id) {
    require_capability('local/learningtwin:viewall', $context);
} else {
    require_capability('local/learningtwin:viewown', $context);
}
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/learningtwin/dashboard.php', ['userid' => $userid]));
$PAGE->set_title(get_string('learner_dashboard', 'local_learningtwin'));
$PAGE->set_heading(get_string('learner_dashboard', 'local_learningtwin'));
$PAGE->set_pagelayout('report');
$PAGE->requires->css('/local/learningtwin/styles.css');
$data = \local_learningtwin\data_service::get_learner_data($userid);
$PAGE->requires->js_call_amd('local_learningtwin/dashboard', 'init', [[
    'userid'     => $userid,
    'engagement' => $data['engagement_trend'] ?? [],
    'skills'     => $data['skill_vector']     ?? [],
    'gauge'      => (int)($data['profile']['twin_score'] ?? 0),
    'ajaxurl'    => (new moodle_url('/local/learningtwin/ajax.php'))->out(false),
    'sesskey'    => sesskey(),
]]);
$renderer = $PAGE->get_renderer('local_learningtwin');
$viewuser = $DB->get_record('user', ['id' => $userid], 'id,firstname,lastname,email', MUST_EXIST);
$data['viewuser']         = ['id' => (int)$viewuser->id, 'fullname' => fullname($viewuser)];
$data['show_manager_tab'] = has_capability('local/learningtwin:viewteam', $context);
$data['show_admin_tab']   = has_capability('local/learningtwin:admin', $context);
$data['dashboard_url']    = (new moodle_url('/local/learningtwin/dashboard.php'))->out(false);
$data['manager_url']      = (new moodle_url('/local/learningtwin/manager.php'))->out(false);
$data['admin_url']        = (new moodle_url('/local/learningtwin/admin.php'))->out(false);
$data['simulation_url']   = (new moodle_url('/local/learningtwin/simulate.php'))->out(false);
$data['topics_url']       = (new moodle_url('/local/learningtwin/topics.php'))->out(false);
$data['is_learner']       = true;
echo $OUTPUT->header();
echo $renderer->render_learner_dashboard($data);
echo $OUTPUT->footer();
