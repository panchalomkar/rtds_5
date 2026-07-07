<?php
namespace local_learningtwin\task;
defined('MOODLE_INTERNAL') || die();
class calculate_metrics extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_calculate_metrics', 'local_learningtwin');
    }
    public function execute(): void {
        $engine = new \local_learningtwin\engine\normalisation_engine();
        $engine->run();
    }
}
