<?php
// Learning Twin — CSV Export
require_once(__DIR__ . '/../../config.php');
require_login();

global $USER, $PAGE;

$context = context_system::instance();
require_capability('local/learningtwin:export', $context);

$type = required_param('type', PARAM_ALPHA);

// Validate allowed export types.
$allowed = ['team', 'profiles', 'predictions'];
if (!in_array($type, $allowed, true)) {
    throw new moodle_exception('invalidparameter', 'error');
}

// confirm_sesskey() is the current API (the older function was deprecated in 4.4).
if (!confirm_sesskey()) {
    throw new moodle_exception('invalidsesskey', 'error');
}

\local_learningtwin\export_service::export($type);
