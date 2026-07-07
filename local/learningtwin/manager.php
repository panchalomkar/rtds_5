<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
global $USER, $PAGE, $OUTPUT;
$context = context_system::instance();
require_capability('local/learningtwin:viewteam', $context);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/learningtwin/manager.php'));
$PAGE->set_title(get_string('manager_dashboard', 'local_learningtwin'));
$PAGE->set_heading(get_string('manager_dashboard', 'local_learningtwin'));
$PAGE->set_pagelayout('report');
$PAGE->requires->css('/local/learningtwin/styles.css');
$data = \local_learningtwin\data_service::get_manager_data($USER->id);
$PAGE->requires->js_call_amd('local_learningtwin/manager_dashboard', 'init', [[
    'userid'        => $USER->id,
    'risk'          => $data['risk_distributions']    ?? [],
    'effectiveness' => $data['course_effectivenes'] ?? [],
    'heatmap'       => $data['heatmaps']              ?? [],
    'members'       => $data['team_member']         ?? [],
]]);

$renderer = $PAGE->get_renderer('local_learningtwin');
$data['show_manager_tab'] = true;
$data['show_admin_tab']   = has_capability('local/learningtwin:admin', $context);
$data['dashboard_url']    = (new moodle_url('/local/learningtwin/dashboard.php'))->out(false);
$data['manager_url']      = (new moodle_url('/local/learningtwin/manager.php'))->out(false);
$data['admin_url']        = (new moodle_url('/local/learningtwin/admin.php'))->out(false);
$data['simulation_url']   = (new moodle_url('/local/learningtwin/simulate.php'))->out(false);
$data['topics_url']       = (new moodle_url('/local/learningtwin/topics.php'))->out(false);
$data['is_manager']       = true;
echo $OUTPUT->header();
echo $renderer->render_manager_dashboard($data);
echo $OUTPUT->footer();
