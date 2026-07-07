<?php
namespace local_incourse\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

class get_data extends \external_api {

    public static function execute_parameters() {
        return new \external_function_parameters([]);
    }

    public static function execute() {
        return [
            'status' => true
        ];
    }

    public static function execute_returns() {
        return new \external_single_structure([
            'status' => new \external_value(PARAM_BOOL, 'status')
        ]);
    }
}