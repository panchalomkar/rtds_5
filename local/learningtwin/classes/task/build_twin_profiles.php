<?php
namespace local_learningtwin\task;
defined('MOODLE_INTERNAL') || die();
class build_twin_profiles extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_build_twin_profiles', 'local_learningtwin');
    }
    public function execute(): void {
        $engine = new \local_learningtwin\engine\twin_profile_engine();
        $engine->run();
    }
}
