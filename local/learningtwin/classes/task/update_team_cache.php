<?php
namespace local_learningtwin\task;
defined('MOODLE_INTERNAL') || die();
class update_team_cache extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_update_team_cache', 'local_learningtwin');
    }
    public function execute(): void {
        $engine = new \local_learningtwin\engine\team_mapping_engine();
        $engine->rebuild_cache();
    }
}
