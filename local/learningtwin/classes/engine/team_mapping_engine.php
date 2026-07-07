<?php
namespace local_learningtwin\engine;

defined('MOODLE_INTERNAL') || die();

/**
 * Team Mapping Engine.
 * Priority: custom user field → manual map → cohort → department
 */
class team_mapping_engine {

    const SOURCE_CUSTOM_FIELD = 'custom_field';
    const SOURCE_MANUAL       = 'manual';
    const SOURCE_COHORT       = 'cohort';
    const SOURCE_DEPARTMENT   = 'department';

    /**
     * Rebuild the full team cache table.
     */
    public function rebuild_cache(): void {
        global $DB;

        $DB->delete_records('learningtwin_team_cache');

        $inserted = 0;
        $now      = time();

        // 1. Custom profile field: reporting_manager.
        $field_shortname = get_config('local_learningtwin', 'manager_field_shortname') ?: 'reporting_manager';
        $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => $field_shortname]);

        if ($fieldid) {
            $rows = $DB->get_records('user_info_data', ['fieldid' => $fieldid], '', 'userid, data');

            foreach ($rows as $row) {
                $manager_username = trim($row->data ?? '');
                if ($manager_username === '') {
                    continue;
                }

                $manager = $DB->get_record('user', ['username' => $manager_username, 'deleted' => 0], 'id', IGNORE_MISSING);
                if (!$manager) {
                    continue;
                }

                if ($this->insert_cache($manager->id, (int)$row->userid, self::SOURCE_CUSTOM_FIELD, $now)) {
                    $inserted++;
                }
            }
        }

        // 2. Manual map table.
        $manual_rows = $DB->get_records('learningtwin_manual_map');
        foreach ($manual_rows as $map) {
            if (!$DB->record_exists('learningtwin_team_cache', [
                'manager_userid' => (int)$map->manager_userid,
                'learner_userid' => (int)$map->learner_userid,
            ])) {
                if ($this->insert_cache((int)$map->manager_userid, (int)$map->learner_userid, self::SOURCE_MANUAL, $now)) {
                    $inserted++;
                }
            }
        }

        // 3. Cohorts named "team_<manager_username>".
        $cohorts = $DB->get_records_select(
            'cohort',
            $DB->sql_like('name', ':pattern'),
            ['pattern' => 'team_%'],
            '',
            'id, name'
        );

        foreach ($cohorts as $cohort) {
            $manager_username = substr($cohort->name, 5);
            $manager = $DB->get_record('user', ['username' => $manager_username, 'deleted' => 0], 'id', IGNORE_MISSING);
            if (!$manager) {
                continue;
            }

            $members = $DB->get_records('cohort_members', ['cohortid' => $cohort->id], '', 'userid');
            foreach ($members as $member) {
                if ((int)$member->userid === (int)$manager->id) {
                    continue;
                }
                if (!$DB->record_exists('learningtwin_team_cache', [
                    'manager_userid' => (int)$manager->id,
                    'learner_userid' => (int)$member->userid,
                ])) {
                    if ($this->insert_cache((int)$manager->id, (int)$member->userid, self::SOURCE_COHORT, $now)) {
                        $inserted++;
                    }
                }
            }
        }

        // 4. Department fallback (only if cache is still empty).
        if ($inserted === 0) {
            $this->map_by_department($now, $inserted);
        }

        debugging("learningtwin: team cache rebuilt with {$inserted} entries", DEBUG_DEVELOPER);
    }

    /**
     * Get learner IDs for a manager.
     */
    public function get_team(int $manager_userid): array {
        global $DB;
        $rows = $DB->get_records('learningtwin_team_cache', ['manager_userid' => $manager_userid], '', 'learner_userid');
        return array_map(fn($r) => (int)$r->learner_userid, array_values($rows));
    }

    /**
     * Get manager IDs for a learner.
     */
    public function get_managers(int $learner_userid): array {
        global $DB;
        $rows = $DB->get_records('learningtwin_team_cache', ['learner_userid' => $learner_userid], '', 'manager_userid');
        return array_map(fn($r) => (int)$r->manager_userid, array_values($rows));
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function insert_cache(int $manager_id, int $learner_id, string $source, int $now): bool {
        global $DB;
        try {
            $rec = new \stdClass();
            $rec->manager_userid = $manager_id;
            $rec->learner_userid = $learner_id;
            $rec->source         = $source;
            $rec->timecreated    = $now;
            $DB->insert_record('learningtwin_team_cache', $rec);
            return true;
        } catch (\Throwable $e) {
            // Likely duplicate key — ignore silently.
            return false;
        }
    }

    private function map_by_department(int $now, int &$inserted): void {
        global $DB;

        $sql = "SELECT department
                  FROM {user}
                 WHERE deleted = 0
                   AND department != ''
              GROUP BY department
                HAVING COUNT(id) > 1";

        $depts = $DB->get_records_sql($sql);

        foreach ($depts as $dept) {
            // Manager = earliest-created user in dept.
            $manager = $DB->get_record_sql(
                "SELECT id FROM {user}
                  WHERE department = :dept
                    AND deleted    = 0
               ORDER BY timecreated ASC",
                ['dept' => $dept->department],
                0,
                1
            );

            if (!$manager) {
                continue;
            }

            $members = $DB->get_records_select(
                'user',
                'department = :dept AND deleted = 0 AND id != :mid',
                ['dept' => $dept->department, 'mid' => $manager->id],
                '',
                'id'
            );

            foreach ($members as $member) {
                if ($this->insert_cache((int)$manager->id, (int)$member->id, self::SOURCE_DEPARTMENT, $now)) {
                    $inserted++;
                }
            }
        }
    }
}
