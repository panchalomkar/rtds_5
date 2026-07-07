<?php
namespace local_learningtwin;

defined('MOODLE_INTERNAL') || die();

/**
 * Universal event observer.
 * All subscribed events route through ::handle().
 * Designed to NEVER throw — silent fail to protect Moodle core.
 */
class event_observer {

    /**
     * Handle any Moodle event and persist it as a raw learningtwin event.
     */
    public static function handle(\core\event\base $event): void {
        global $DB;

        // Skip plugin's own events.
        if ($event->component === 'local_learningtwin') {
            return;
        }

        // Skip anonymous / invalid users.
        if (empty($event->userid) || $event->userid <= 0) {
            return;
        }

        // Skip if plugin is disabled.
        $enabled = get_config('local_learningtwin', 'enabled');
        if ($enabled !== false && !(bool)$enabled) {
            return;
        }

        try {
            $rec = new \stdClass();
            $rec->userid       = (int)$event->userid;
            $rec->courseid     = !empty($event->courseid)            ? (int)$event->courseid            : 0;
            $rec->cmid         = !empty($event->contextinstanceid)   ? (int)$event->contextinstanceid   : 0;
            $rec->eventname    = $event->eventname ?? '';
            $rec->component    = $event->component ?? '';
            $rec->action       = $event->action ?? '';
            $rec->target       = $event->target ?? '';
            $rec->objectid     = !empty($event->objectid)  ? (int)$event->objectid  : 0;
            $rec->contextid    = !empty($event->contextid) ? (int)$event->contextid : 0;
            $rec->timecreated  = !empty($event->timecreated) ? (int)$event->timecreated : time();
            $rec->timemodified = time();

            // Safe encode 'other'.
            try {
                $other = $event->other;
                $rec->other = $other ? json_encode($other, JSON_UNESCAPED_UNICODE) : null;
            } catch (\Throwable $oe) {
                $rec->other = null;
            }

            // Truncate eventname/component to DB field lengths.
            $rec->eventname = substr($rec->eventname, 0, 255);
            $rec->component = substr($rec->component, 0, 100);
            $rec->action    = substr($rec->action, 0, 100);
            $rec->target    = substr($rec->target, 0, 100);

            $DB->insert_record('learningtwin_events', $rec, false);

        } catch (\Throwable $e) {
            // Completely silent — never break Moodle.
            debugging(
                'local_learningtwin event_observer error: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }
}
