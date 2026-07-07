<?php
defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\user_loggedin',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\core\event\course_viewed',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\core\event\course_module_viewed',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\core\event\course_module_completion_updated',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\core\event\user_graded',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\core\event\course_completed',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_reviewed',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_assign\event\submission_created',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_assign\event\submission_updated',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_forum\event\post_created',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_scorm\event\status_submitted',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_lesson\event\page_viewed',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
    [
        'eventname' => '\mod_workshop\event\submission_created',
        'callback'  => '\local_learningtwin\event_observer::handle',
        'priority'  => 100,
        'internal'  => true,
    ],
];
