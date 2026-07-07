<?php
namespace local_learningtwin\task;
defined('MOODLE_INTERNAL') || die();
class update_predictions extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_update_predictions', 'local_learningtwin');
    }
    public function execute(): void {
        $engine = new \local_learningtwin\engine\prediction_engine();
        $engine->run();
    }
}
