<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();
global $PAGE, $OUTPUT;
$context = context_system::instance();
require_capability('local/learningtwin:admin', $context);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/learningtwin/admin.php'));
$PAGE->set_title(get_string('admin_dashboard', 'local_learningtwin'));
$PAGE->set_heading(get_string('admin_dashboard', 'local_learningtwin'));
$PAGE->set_pagelayout('standard');
$PAGE->requires->css('/local/learningtwin/styles.css');
$data = \local_learningtwin\data_service::get_admin_data();
$PAGE->requires->js_call_amd('local_learningtwin/admin_dashboard', 'init', [[
    'trend' => $data['engagement_tren']  ?? [],
    'risk'  => $data['risk_distribution'] ?? [],
]]);
$renderer = $PAGE->get_renderer('local_learningtwin');
$data['show_manager_tab'] = has_capability('local/learningtwin:viewteam', $context);
$data['show_admin_tab']   = true;
$data['is_admin']         = true;
$data['dashboard_url']    = (new moodle_url('/local/learningtwin/dashboard.php'))->out(false);
$data['manager_url']      = (new moodle_url('/local/learningtwin/manager.php'))->out(false);
$data['admin_url']        = (new moodle_url('/local/learningtwin/admin.php'))->out(false);
$data['simulation_url']   = (new moodle_url('/local/learningtwin/simulate.php'))->out(false);
$data['export_url']       = (new moodle_url('/local/learningtwin/export.php'))->out(false);
$data['topics_url']       = (new moodle_url('/local/learningtwin/topics.php'))->out(false);
echo $OUTPUT->header();
echo $renderer->render_admin_dashboard($data);
echo $OUTPUT->footer();
