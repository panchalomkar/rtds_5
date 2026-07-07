<?php
namespace local_learningtwin;

defined('MOODLE_INTERNAL') || die();

/**
 * CSV Export Service.
 */
class export_service {

    public static function export(string $type): void {
        global $DB, $USER;

        switch ($type) {
            case 'team':
                self::export_team($DB, $USER);
                break;
            case 'profiles':
                self::export_profiles($DB);
                break;
            case 'predictions':
                self::export_predictions($DB);
                break;
            default:
                throw new \moodle_exception('invalidparameter', 'error');
        }
    }

    private static function export_team(\moodle_database $DB, \stdClass $USER): void {
        require_capability('local/learningtwin:export', \context_system::instance());

        $engine   = new engine\team_mapping_engine();
        $team_ids = $engine->get_team((int)$USER->id);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="team_report_' . date('Ymd') . '.csv"');
        header('Cache-Control: no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'User ID', 'Full Name', 'Email', 'Twin Score',
            'Completion Probability %', 'Avg Score %', 'Risk Level',
            'Learning Pattern', 'Completed Courses', 'Total Courses',
        ]);

        if (!empty($team_ids)) {
            [$in_sql, $in_params] = $DB->get_in_or_equal($team_ids, SQL_PARAMS_NAMED, 'te');
            $members = $DB->get_records_sql(
                "SELECT p.*, u.firstname, u.lastname, u.email
                   FROM {learningtwin_profile} p
                   JOIN {user} u ON u.id = p.userid
                  WHERE p.userid $in_sql",
                $in_params
            );

            foreach ($members as $m) {
                $risk = (float)$m->risk_score >= 0.6 ? 'high' : ((float)$m->risk_score >= 0.3 ? 'medium' : 'low');
                fputcsv($out, [
                    $m->userid,
                    fullname((object)['firstname' => $m->firstname, 'lastname' => $m->lastname]),
                    $m->email,
                    round((float)$m->twin_score, 1),
                    round((float)$m->completion_probability * 100, 1),
                    round((float)$m->avg_score, 1),
                    $risk,
                    $m->learning_pattern ?? '',
                    (int)$m->completed_courses,
                    (int)$m->total_courses,
                ]);
            }
        }

        fclose($out);
        exit;
    }

    private static function export_profiles(\moodle_database $DB): void {
        require_capability('local/learningtwin:admin', \context_system::instance());

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="profiles_' . date('Ymd') . '.csv"');
        header('Cache-Control: no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'User ID', 'Full Name', 'Twin Score', 'Confidence %',
            'Risk %', 'Completion Prob %', 'Pattern', 'Engagement Pattern',
            'Total Time (hrs)', 'Avg Score %', 'Completed Courses',
        ]);

        $profiles = $DB->get_records_sql(
            "SELECT p.*, u.firstname, u.lastname
               FROM {learningtwin_profile} p
               JOIN {user} u ON u.id = p.userid
              ORDER BY p.twin_score DESC"
        );

        foreach ($profiles as $p) {
            fputcsv($out, [
                (int)$p->userid,
                fullname((object)['firstname' => $p->firstname, 'lastname' => $p->lastname]),
                round((float)$p->twin_score, 1),
                round((float)$p->confidence_score * 100, 1),
                round((float)$p->risk_score * 100, 1),
                round((float)$p->completion_probability * 100, 1),
                $p->learning_pattern ?? '',
                $p->engagement_pattern ?? '',
                round((int)$p->total_time / 3600, 1),
                round((float)$p->avg_score, 1),
                (int)$p->completed_courses,
            ]);
        }

        fclose($out);
        exit;
    }

    private static function export_predictions(\moodle_database $DB): void {
        require_capability('local/learningtwin:admin', \context_system::instance());

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="predictions_' . date('Ymd') . '.csv"');
        header('Cache-Control: no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'User ID', 'Course ID', 'Course Name', 'Completion Probability %',
            'Predicted Score %', 'Actual Score %', 'Risk Level', 'Risk Factors',
        ]);

        $preds = $DB->get_records_sql(
            "SELECT p.*, c.fullname AS coursename
               FROM {learningtwin_predictions} p
               JOIN {course} c ON c.id = p.courseid
              ORDER BY p.completion_probability ASC"
        );

        foreach ($preds as $p) {
            fputcsv($out, [
                (int)$p->userid,
                (int)$p->courseid,
                $p->coursename,
                round((float)$p->completion_probability * 100, 1),
                round((float)$p->predicted_score, 1),
                $p->actual_score !== null ? round((float)$p->actual_score, 1) : '',
                $p->risk_level ?? '',
                $p->risk_factors ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}
