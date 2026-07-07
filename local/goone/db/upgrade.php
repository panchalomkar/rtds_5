<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_goone_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 20250923) {

        $table = new xmldb_table('goone_learning_sync_limits');

        $field = new xmldb_field(
            'sync_offset',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            null,
            null,
            0,
            'total_courses'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 20250923, 'local', 'goone');
    }

    return true;
}