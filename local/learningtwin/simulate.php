<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_login();

global $USER, $DB, $PAGE, $OUTPUT;

$context  = context_system::instance();
require_capability('local/learningtwin:simulate', $context);

$userid   = optional_param('userid',   $USER->id, PARAM_INT);
$courseid = optional_param('courseid', 0,          PARAM_INT);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/learningtwin/simulate.php'));
$PAGE->set_title(get_string('simulation_tool', 'local_learningtwin'));
$PAGE->set_heading(get_string('simulation_tool', 'local_learningtwin'));
$PAGE->set_pagelayout('report');
$PAGE->requires->css('/local/learningtwin/styles.css');

$ajaxurl = (new moodle_url('/local/learningtwin/ajax.php'))->out(false);

$PAGE->requires->js_call_amd('local_learningtwin/simulation', 'init', [[
    'userid'   => $userid,
    'courseid' => $courseid,
    'ajaxurl'  => $ajaxurl,
    'sesskey'  => sesskey(),
]]);

$renderer = $PAGE->get_renderer('local_learningtwin');

$courses = enrol_get_users_courses($userid, true);
$course_options = [];
foreach ($courses as $c) {
    $course_options[] = [
        'id'       => (int)$c->id,
        'name'     => $c->fullname,
        'selected' => ($c->id == $courseid),
    ];
}

$data = [
    'userid'           => $userid,
    'courseid'         => $courseid,
    'courses'          => $course_options,
    'ajaxurl'          => $ajaxurl,
    'sesskey'          => sesskey(),
    'dashboard_url'    => (new moodle_url('/local/learningtwin/dashboard.php'))->out(false),
    'manager_url'      => (new moodle_url('/local/learningtwin/manager.php'))->out(false),
    'admin_url'        => (new moodle_url('/local/learningtwin/admin.php'))->out(false),
    'topics_url'       => (new moodle_url('/local/learningtwin/topics.php'))->out(false),
    'simulation_url'   => (new moodle_url('/local/learningtwin/simulate.php'))->out(false),
    'show_manager_tab' => has_capability('local/learningtwin:viewteam', $context),
    'show_admin_tab'   => has_capability('local/learningtwin:admin', $context),
    'is_simulation'    => true,
];

echo $OUTPUT->header();
echo $renderer->render_simulation_tool($data);
echo $OUTPUT->footer();
