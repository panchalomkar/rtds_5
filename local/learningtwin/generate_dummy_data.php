<?php
/**
 * Dummy Data Generator for local_learningtwin.
 * Run from Moodle root: php local/learningtwin/generate_dummy_data.php
 */
define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB;

cli_writeln('Learning Twin: Generating dummy data...');

$MAX_USERS   = 20;
$MAX_COURSES = 5;

// Get users.
$users = $DB->get_records_select('user', 'deleted = 0 AND id != 1', [], 'id ASC', 'id,username', 0, $MAX_USERS);
if (empty($users)) {
    cli_error('No users found. Create Moodle users first.');
}

// Get courses.
$courses = $DB->get_records_select('course', 'id != ' . SITEID, [], 'id ASC', 'id,fullname', 0, $MAX_COURSES);
if (empty($courses)) {
    cli_error('No courses found. Create Moodle courses first.');
}

cli_writeln('Users: ' . count($users) . ' | Courses: ' . count($courses));

$now         = time();
$topic_names = [
    'Compliance Fundamentals', 'Leadership Skills', 'Data Privacy',
    'Communication', 'Technical Writing', 'Project Management',
    'Customer Service', 'Health & Safety', 'Finance Basics', 'Agile Methods',
];
$difficulties = ['easy', 'medium', 'hard'];

// 1. Topic mappings.
cli_writeln('Creating topic mappings...');
$inserted_topics = 0;

foreach ($courses as $course) {
    $cms = $DB->get_records('course_modules', ['course' => $course->id, 'visible' => 1], 'id ASC', 'id,instance,module', 0, 10);

    foreach ($cms as $cm) {
        if ($DB->record_exists('learningtwin_topic_map', ['cmid' => $cm->id])) {
            continue;
        }

        $topic    = $topic_names[array_rand($topic_names)];
        $slug     = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $topic));

        $rec = new stdClass();
        $rec->cmid         = (int)$cm->id;
        $rec->courseid     = (int)$course->id;
        $rec->topicname    = $topic;
        $rec->topicslug    = $slug;
        $rec->difficulty   = $difficulties[array_rand($difficulties)];
        $rec->source       = 'auto';
        $rec->keywords     = strtolower($topic);
        $rec->timecreated  = $now;
        $rec->timemodified = $now;

        $DB->insert_record('learningtwin_topic_map', $rec);
        $inserted_topics++;
    }
}

cli_writeln("  Topic mappings: $inserted_topics");

// 2. Events.
cli_writeln('Generating activity events...');
$inserted_events = 0;

$event_types = [
    ['eventname' => '\core\event\course_module_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course_module'],
    ['eventname' => '\mod_quiz\event\attempt_submitted', 'component' => 'mod_quiz', 'action' => 'submitted', 'target' => 'attempt'],
    ['eventname' => '\core\event\course_module_completion_updated', 'component' => 'core', 'action' => 'completed', 'target' => 'course_module'],
    ['eventname' => '\mod_forum\event\post_created', 'component' => 'mod_forum', 'action' => 'created', 'target' => 'post'],
    ['eventname' => '\mod_assign\event\submission_created', 'component' => 'mod_assign', 'action' => 'created', 'target' => 'submission'],
];

foreach ($users as $user) {
    foreach ($courses as $course) {
        if (rand(0, 9) >= 6) { continue; } // 60% chance to have activity.

        $cms = $DB->get_records('course_modules', ['course' => $course->id, 'visible' => 1], 'id ASC', 'id', 0, 5);

        foreach ($cms as $cm) {
            $n = rand(2, 10);
            for ($i = 0; $i < $n; $i++) {
                $et     = $event_types[array_rand($event_types)];
                $offset = rand(0, 60 * DAYSECS);

                $rec = new stdClass();
                $rec->userid       = (int)$user->id;
                $rec->courseid     = (int)$course->id;
                $rec->cmid         = (int)$cm->id;
                $rec->eventname    = $et['eventname'];
                $rec->component    = $et['component'];
                $rec->action       = $et['action'];
                $rec->target       = $et['target'];
                $rec->objectid     = (int)$cm->id;
                $rec->contextid    = 1;
                $rec->timecreated  = $now - $offset;
                $rec->timemodified = $now;
                $rec->other        = null;

                $DB->insert_record('learningtwin_events', $rec, false);
                $inserted_events++;
            }
        }
    }
}

cli_writeln("  Events: $inserted_events");

// 3. Run engines.
cli_writeln('Running normalisation engine...');
$norm = new \local_learningtwin\engine\normalisation_engine();
$norm->run(null, time() - 90 * DAYSECS);
cli_writeln('  Done.');

cli_writeln('Building twin profiles...');
$twin = new \local_learningtwin\engine\twin_profile_engine();
$twin->run();
cli_writeln('  Done.');

cli_writeln('Running prediction engine...');
$pred = new \local_learningtwin\engine\prediction_engine();
$pred->run();
cli_writeln('  Done.');

cli_writeln('Generating recommendations...');
$reco = new \local_learningtwin\engine\recommendation_engine();
$reco->run();
cli_writeln('  Done.');

cli_writeln('Rebuilding team cache...');
$team = new \local_learningtwin\engine\team_mapping_engine();
$team->rebuild_cache();
cli_writeln('  Done.');

cli_writeln('');
cli_writeln('Dummy data generation complete!');
cli_writeln('Events:          ' . $inserted_events);
cli_writeln('Topics:          ' . $inserted_topics);
cli_writeln('Profiles:        ' . $DB->count_records('learningtwin_profile'));
cli_writeln('Predictions:     ' . $DB->count_records('learningtwin_predictions'));
cli_writeln('Recommendations: ' . $DB->count_records('learningtwin_recommendations'));
cli_writeln('');
cli_writeln('Visit: /local/learningtwin/dashboard.php');
