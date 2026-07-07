<?php
// This file is part of Moodle - http://moodle.org/
defined('MOODLE_INTERNAL') || die();

/**
 * Extend Moodle global navigation — adds Learning Twin to left nav.
 * Compatible with RemUI and standard themes using left navigation.
 */
function local_learningtwin_extend_navigation(global_navigation $nav): void {
    global $PAGE;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    $context = context_system::instance();

    if (!has_capability('local/learningtwin:viewown', $context)) {
        return;
    }

    $node = navigation_node::create(
        get_string('pluginname', 'local_learningtwin'),
        new moodle_url('/local/learningtwin/dashboard.php'),
        navigation_node::TYPE_CUSTOM,
        null,
        'learningtwin_nav',
        new pix_icon('i/stats', get_string('pluginname', 'local_learningtwin'))
    );
    $node->showinflatnavigation = true;
    $nav->add_node($node);
}

/**
 * Serve plugin CSS via Moodle's file serving (styles.css is auto-served
 * by Moodle from the plugin directory — this is for future filearea use).
 */
function local_learningtwin_pluginfile(
    $course, $cm, context $context, string $filearea,
    array $args, bool $forcedownload, array $options = []
): bool {
    if ($context->contextlevel !== CONTEXT_SYSTEM) {
        return false;
    }
    throw new \moodle_exception('filenotfound', 'error');
    return false;
}
