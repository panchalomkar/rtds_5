<?php
namespace local_learningtwin\task;
defined('MOODLE_INTERNAL') || die();
class generate_recommendations extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_generate_recommendations', 'local_learningtwin');
    }
    public function execute(): void {
        $engine = new \local_learningtwin\engine\recommendation_engine();
        $engine->run();
    }
}
