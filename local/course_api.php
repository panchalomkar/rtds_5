<?php
/**
 * External (AJAX) functions — course, slides, flashcards, questions, quiz.
 * PHP 7.2+ / Moodle 3.9+/5.0+ compatible.
 * @package    local_rapcoursify
 * @copyright  2024 RAP Coursify AI
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_rapcoursify\external;
defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;
use external_multiple_structure;
use context_system;
use local_rapcoursify\ai\course_manager;

class course_api extends external_api {

    // ── create_course (synchronous) ───────────────────────────────────────────

    public static function create_course_parameters() {
        return new external_function_parameters(array(
            'coursename'    => new external_value(PARAM_TEXT,  'Course name'),
            'prompt'        => new external_value(PARAM_RAW,   'Prompt',          VALUE_DEFAULT, ''),
            'language'      => new external_value(PARAM_ALPHA, 'Language code',   VALUE_DEFAULT, 'en'),
            'accent'        => new external_value(PARAM_TEXT,  'Accent',          VALUE_DEFAULT, ''),
            'voice_persona' => new external_value(PARAM_TEXT,  'Voice persona',   VALUE_DEFAULT, ''),
            'template'      => new external_value(PARAM_TEXT,  'Template',        VALUE_DEFAULT, ''),
            'color_palette' => new external_value(PARAM_TEXT,  'Colour palette',  VALUE_DEFAULT, ''),
            'learning_flow' => new external_value(PARAM_ALPHA, 'Learning flow',   VALUE_DEFAULT, 'sequential'),
            'passing_score' => new external_value(PARAM_INT,   'Passing score',   VALUE_DEFAULT, 0),
            'documenttext'  => new external_value(PARAM_RAW,   'Document text',   VALUE_DEFAULT, ''),
        ));
    }
    public static function create_course_returns() {
        return new external_single_structure(array(
            'jobid'    => new external_value(PARAM_INT,  'Job ID'),
            'status'   => new external_value(PARAM_TEXT, 'done|failed'),
            'courseid' => new external_value(PARAM_INT,  'Course ID when done', VALUE_OPTIONAL),
        ));
    }
    public static function create_course($coursename,$prompt,$language,$accent,$voice_persona,
                                         $template,$color_palette,$learning_flow,$passing_score,$documenttext) {
        global $DB, $USER;
        $params = self::validate_parameters(self::create_course_parameters(), array(
            'coursename'=>$coursename,'prompt'=>$prompt,'language'=>$language,'accent'=>$accent,
            'voice_persona'=>$voice_persona,'template'=>$template,'color_palette'=>$color_palette,
            'learning_flow'=>$learning_flow,'passing_score'=>$passing_score,'documenttext'=>$documenttext,
        ));
        $ctx = context_system::instance();
        self::validate_context($ctx);
        require_capability('local/rapcoursify:createcourse', $ctx);

        $jobid = $DB->insert_record('rapcoursify_ai_jobs', (object)array(
            'userid'=>$USER->id,'job_type'=>'course_gen','payload'=>json_encode($params),
            'status'=>'processing','attempts'=>1,'timecreated'=>time(),'timestarted'=>time(),
        ));
        try {
            // Resolve document text: handle __DRAFTID__ and __DOCFILE__ signals from AMD.
            $doctext = $params['documenttext'];
            if (!empty($doctext) && strpos($doctext, '__DRAFTID__:') === 0) {
                $draftid = (int)substr($doctext, strlen('__DRAFTID__:'));
                $doctext = \local_rapcoursify\ai\document_extractor::extract_from_draft($draftid, $USER->id);
            } elseif (!empty($doctext) && strpos($doctext, '__DOCFILE__:') === 0) {
                // Format: __DOCFILE__:filename.ext:data:mimetype;base64,AAAA
                $rest     = substr($doctext, strlen('__DOCFILE__:'));
                $colonpos = strpos($rest, ':');
                $filename = substr($rest, 0, $colonpos);
                $dataurl  = substr($rest, $colonpos + 1);
                $doctext  = self::extract_text_from_dataurl($filename, $dataurl);
            }

            $svc  = new \local_rapcoursify\ai\ai_service();
            $data = $svc->generate_course(
                $params['coursename'], $params['prompt'], $params['language'], $doctext
            );
            $cid  = course_manager::save_generated_course($USER->id, $data, $params);
            $DB->update_record('rapcoursify_ai_jobs', (object)array(
                'id'=>$jobid,'status'=>'done','courseid'=>$cid,
                'result'=>json_encode(array('courseid'=>$cid)),'timefinished'=>time(),
            ));
            return array('jobid'=>$jobid,'status'=>'done','courseid'=>$cid);
        } catch (\Throwable $e) {
            $DB->update_record('rapcoursify_ai_jobs', (object)array(
                'id'=>$jobid,'status'=>'failed',
                'result'=>json_encode(array('error'=>$e->getMessage())),'timefinished'=>time(),
            ));
            throw new \moodle_exception('ai_api_failed','local_rapcoursify','',$e->getMessage(),$e->getMessage());
        }
    }

    /**
     * Extract plain text from a base64 data URL (txt only; PDF/DOCX require CLI tools).
     * Used when the browser sends a file as a data URL via AMD.
     */
    private static function extract_text_from_dataurl($filename, $dataurl) {
        if (!preg_match('/^data:([^;]+);base64,(.+)$/s', $dataurl, $m)) {
            return '';
        }
        $mimetype = $m[1];
        $binary   = base64_decode($m[2]);
        if ($binary === false) return '';

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // Plain text: return directly.
        if ($ext === 'txt' || $mimetype === 'text/plain') {
            $text = mb_convert_encoding($binary, 'UTF-8', 'auto');
            return mb_substr(trim($text), 0, 12000);
        }

        // PDF/DOCX: write temp file and use document_extractor.
        try {
            $tempdir  = make_temp_directory('rapcoursify_upload_' . uniqid());
            $tmpfile  = $tempdir . '/upload.' . $ext;
            file_put_contents($tmpfile, $binary);

            // Create a temporary stored_file-like object by writing to Moodle file storage.
            $ctx = \context_system::instance();
            $fs  = get_file_storage();
            $filerec = array(
                'contextid' => $ctx->id, 'component' => 'local_rapcoursify',
                'filearea'  => 'tmp_doc_extract', 'itemid' => time(),
                'filepath'  => '/', 'filename' => 'upload.' . $ext,
            );
            $stored = $fs->create_file_from_pathname($filerec, $tmpfile);
            $text   = \local_rapcoursify\ai\document_extractor::extract_from_stored_file($stored);
            $stored->delete();
            @unlink($tmpfile);
            @rmdir($tempdir);
            return $text;
        } catch (\Throwable $e) {
            debugging('RAP Coursify dataurl extract failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
    }

    // ── get_job_status ────────────────────────────────────────────────────────

    public static function get_job_status_parameters() {
        return new external_function_parameters(array('jobid'=>new external_value(PARAM_INT,'Job ID')));
    }
    public static function get_job_status_returns() {
        return new external_single_structure(array(
            'status'   => new external_value(PARAM_TEXT, 'Status'),
            'courseid' => new external_value(PARAM_INT,  'Course ID', VALUE_OPTIONAL),
            'error'    => new external_value(PARAM_TEXT, 'Error',     VALUE_OPTIONAL),
        ));
    }
    public static function get_job_status($jobid) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::get_job_status_parameters(), array('jobid'=>$jobid));
        self::validate_context(context_system::instance());
        $job = $DB->get_record('rapcoursify_ai_jobs',array('id'=>$p['jobid'],'userid'=>$USER->id),'*',MUST_EXIST);
        $out = array('status'=>$job->status);
        if ($job->status==='done')   { $d=json_decode($job->result,true); $out['courseid']=(int)($d['courseid']??0); }
        if ($job->status==='failed') { $d=json_decode($job->result,true); $out['error']=$d['error']??''; }
        return $out;
    }

    // ── get_course ────────────────────────────────────────────────────────────

    public static function get_course_parameters() {
        return new external_function_parameters(array('courseid'=>new external_value(PARAM_INT,'Course ID')));
    }
    public static function get_course_returns() {
        return new external_single_structure(array('course'=>new external_value(PARAM_RAW,'Full course JSON')));
    }
    public static function get_course($courseid) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::get_course_parameters(), array('courseid'=>$courseid));
        $ctx = context_system::instance();
        self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        if (!has_capability('local/rapcoursify:viewallcourses', $ctx)) {
            $DB->get_record('rapcoursify_courses',array('id'=>$p['courseid'],'userid'=>$USER->id),'*',MUST_EXIST);
        }
        return array('course'=>json_encode(course_manager::get_course_full($p['courseid'])));
    }

    // ── save_slide ────────────────────────────────────────────────────────────

    public static function save_slide_parameters() {
        return new external_function_parameters(array(
            'slideid'          => new external_value(PARAM_INT,  'Slide ID'),
            'title'            => new external_value(PARAM_TEXT, 'Title',            VALUE_OPTIONAL),
            'body'             => new external_value(PARAM_RAW,  'Body',             VALUE_OPTIONAL),
            'speaker_notes'    => new external_value(PARAM_RAW,  'Speaker notes',    VALUE_OPTIONAL),
            'voiceover_script' => new external_value(PARAM_RAW,  'Voiceover script', VALUE_OPTIONAL),
            'slide_type'       => new external_value(PARAM_TEXT, 'Slide type',       VALUE_OPTIONAL),
            'image_url'        => new external_value(PARAM_RAW,  'Image URL',        VALUE_OPTIONAL),
            'image_prompt'     => new external_value(PARAM_RAW,  'Image AI prompt',  VALUE_OPTIONAL),
        ));
    }
    public static function save_slide_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function save_slide($slideid,$title='',$body='',$speaker_notes='',$voiceover_script='',$slide_type='',$image_url='',$image_prompt='') {
        global $DB, $USER;
        $p   = self::validate_parameters(self::save_slide_parameters(), array(
            'slideid'=>$slideid,'title'=>$title,'body'=>$body,
            'speaker_notes'=>$speaker_notes,'voiceover_script'=>$voiceover_script,'slide_type'=>$slide_type,
            'image_url'=>$image_url,'image_prompt'=>$image_prompt,
        ));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        $sl = $DB->get_record('rapcoursify_slides',array('id'=>$p['slideid']),'*',MUST_EXIST);
        if (!has_capability('local/rapcoursify:viewallcourses',$ctx)) {
            $DB->get_record('rapcoursify_courses',array('id'=>$sl->courseid,'userid'=>$USER->id),'*',MUST_EXIST);
        }
        course_manager::save_slide($p['slideid'], $p);
        return array('success'=>true);
    }

    // ── add_slide ─────────────────────────────────────────────────────────────

    public static function add_slide_parameters() {
        return new external_function_parameters(array(
            'sectionid'     => new external_value(PARAM_INT, 'Section ID'),
            'courseid'      => new external_value(PARAM_INT, 'Course ID'),
            'afterslideid'  => new external_value(PARAM_INT, 'Insert after slide ID (0=append)', VALUE_DEFAULT, 0),
        ));
    }
    public static function add_slide_returns() {
        return new external_single_structure(array('slideid'=>new external_value(PARAM_INT,'New slide ID')));
    }
    public static function add_slide($sectionid,$courseid,$afterslideid=0) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::add_slide_parameters(),
            array('sectionid'=>$sectionid,'courseid'=>$courseid,'afterslideid'=>$afterslideid));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        if (!has_capability('local/rapcoursify:viewallcourses',$ctx)) {
            $DB->get_record('rapcoursify_courses',array('id'=>$p['courseid'],'userid'=>$USER->id),'*',MUST_EXIST);
        }
        $slid = course_manager::add_slide($p['sectionid'],$p['courseid'],$p['afterslideid']);
        return array('slideid'=>$slid);
    }

    // ── convert_to_flashcards ─────────────────────────────────────────────────

    public static function convert_to_flashcards_parameters() {
        return new external_function_parameters(array('slideid'=>new external_value(PARAM_INT,'Slide ID')));
    }
    public static function convert_to_flashcards_returns() {
        return new external_single_structure(array(
            'flashcards' => new external_value(PARAM_RAW, 'JSON array of flashcards'),
        ));
    }
    public static function convert_to_flashcards($slideid) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::convert_to_flashcards_parameters(), array('slideid'=>$slideid));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        $sl = $DB->get_record('rapcoursify_slides',array('id'=>$p['slideid']),'*',MUST_EXIST);
        if (!has_capability('local/rapcoursify:viewallcourses',$ctx)) {
            $DB->get_record('rapcoursify_courses',array('id'=>$sl->courseid,'userid'=>$USER->id),'*',MUST_EXIST);
        }
        $cards = course_manager::convert_to_flashcards($p['slideid']);
        return array('flashcards'=>json_encode($cards));
    }

    // ── save_flashcard ────────────────────────────────────────────────────────

    public static function save_flashcard_parameters() {
        return new external_function_parameters(array(
            'fcid'         => new external_value(PARAM_INT,  'Flashcard ID'),
            'front'        => new external_value(PARAM_RAW,  'Front text',   VALUE_OPTIONAL),
            'back'         => new external_value(PARAM_RAW,  'Back text',    VALUE_OPTIONAL),
            'icon_class'   => new external_value(PARAM_TEXT, 'FA icon class',VALUE_OPTIONAL),
            'icon_color'   => new external_value(PARAM_TEXT, 'Icon colour',  VALUE_OPTIONAL),
            'image_url'    => new external_value(PARAM_RAW,  'Image URL',    VALUE_OPTIONAL),
            'image_source' => new external_value(PARAM_TEXT, 'stock|upload', VALUE_OPTIONAL),
        ));
    }
    public static function save_flashcard_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function save_flashcard($fcid,$front='',$back='',$icon_class='',$icon_color='',$image_url='',$image_source='') {
        global $DB, $USER;
        $p = self::validate_parameters(self::save_flashcard_parameters(), array(
            'fcid'=>$fcid,'front'=>$front,'back'=>$back,'icon_class'=>$icon_class,
            'icon_color'=>$icon_color,'image_url'=>$image_url,'image_source'=>$image_source,
        ));
        self::validate_context(context_system::instance());
        require_capability('local/rapcoursify:editcourse', context_system::instance());
        course_manager::save_flashcard($p['fcid'], $p);
        return array('success'=>true);
    }

    // ── add_question ──────────────────────────────────────────────────────────

    public static function add_question_parameters() {
        return new external_function_parameters(array(
            'slideid'  => new external_value(PARAM_INT,  'Slide ID (0 for final quiz)'),
            'courseid' => new external_value(PARAM_INT,  'Course ID'),
            'position' => new external_value(PARAM_TEXT, 'inline|final_quiz', VALUE_DEFAULT, 'inline'),
        ));
    }
    public static function add_question_returns() {
        return new external_single_structure(array('questionid'=>new external_value(PARAM_INT,'New question ID')));
    }
    public static function add_question($slideid,$courseid,$position='inline') {
        global $DB, $USER;
        $p   = self::validate_parameters(self::add_question_parameters(),
            array('slideid'=>$slideid,'courseid'=>$courseid,'position'=>$position));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        $qid = course_manager::add_question($p['slideid'],$p['courseid'],$p['position']);
        return array('questionid'=>$qid);
    }

    // ── save_question ─────────────────────────────────────────────────────────

    public static function save_question_parameters() {
        return new external_function_parameters(array(
            'questionid'     => new external_value(PARAM_INT,  'Question ID'),
            'question_text'  => new external_value(PARAM_RAW,  'Question text',  VALUE_OPTIONAL),
            'question_type'  => new external_value(PARAM_TEXT, 'mcq|truefalse',  VALUE_OPTIONAL),
            'options'        => new external_value(PARAM_RAW,  'JSON options',   VALUE_OPTIONAL),
            'correct_answer' => new external_value(PARAM_TEXT, 'Correct answer', VALUE_OPTIONAL),
            'explanation'    => new external_value(PARAM_RAW,  'Explanation',    VALUE_OPTIONAL),
            'is_mandatory'   => new external_value(PARAM_INT,  '0 or 1',         VALUE_OPTIONAL),
        ));
    }
    public static function save_question_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function save_question($questionid,$question_text='',$question_type='',$options='',$correct_answer='',$explanation='',$is_mandatory=0) {
        global $USER;
        $p = self::validate_parameters(self::save_question_parameters(), array(
            'questionid'=>$questionid,'question_text'=>$question_text,'question_type'=>$question_type,
            'options'=>$options,'correct_answer'=>$correct_answer,'explanation'=>$explanation,'is_mandatory'=>$is_mandatory,
        ));
        self::validate_context(context_system::instance());
        require_capability('local/rapcoursify:editcourse', context_system::instance());
        $d = $p;
        if (!empty($d['options'])) $d['options'] = json_decode($d['options'],true);
        course_manager::save_question($p['questionid'], $d);
        return array('success'=>true);
    }

    // ── delete_question ───────────────────────────────────────────────────────

    public static function delete_question_parameters() {
        return new external_function_parameters(array('questionid'=>new external_value(PARAM_INT,'Question ID')));
    }
    public static function delete_question_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function delete_question($questionid) {
        $p = self::validate_parameters(self::delete_question_parameters(), array('questionid'=>$questionid));
        self::validate_context(context_system::instance());
        require_capability('local/rapcoursify:editcourse', context_system::instance());
        course_manager::delete_question($p['questionid']);
        return array('success'=>true);
    }

    // ── submit_quiz ───────────────────────────────────────────────────────────

    public static function submit_quiz_parameters() {
        return new external_function_parameters(array(
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'answers'  => new external_value(PARAM_RAW, 'JSON {questionid: answer}'),
        ));
    }
    public static function submit_quiz_returns() {
        return new external_single_structure(array(
            'total'     => new external_value(PARAM_INT,  'Total questions'),
            'correct'   => new external_value(PARAM_INT,  'Correct answers'),
            'score_pct' => new external_value(PARAM_INT,  'Percentage score'),
            'passed'    => new external_value(PARAM_BOOL, 'Passed?'),
            'results'   => new external_value(PARAM_RAW,  'JSON results array'),
        ));
    }
    public static function submit_quiz($courseid,$answers) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::submit_quiz_parameters(),array('courseid'=>$courseid,'answers'=>$answers));
        $ctx = context_system::instance(); self::validate_context($ctx);
        $ans = json_decode($p['answers'],true) ?: array();
        $course = $DB->get_record('rapcoursify_courses',array('id'=>$p['courseid']),'*',MUST_EXIST);
        $res  = course_manager::calculate_score($p['courseid'],$ans);
        $pass = $course->passing_score > 0 ? ($res['score_pct'] >= $course->passing_score) : true;
        return array(
            'total'=>$res['total'],'correct'=>$res['correct'],
            'score_pct'=>$res['score_pct'],'passed'=>$pass,
            'results'=>json_encode($res['results']),
        );
    }

    // ── reorder_sections ──────────────────────────────────────────────────────

    public static function reorder_sections_parameters() {
        return new external_function_parameters(array(
            'courseid'   => new external_value(PARAM_INT,'Course ID'),
            'sectionids' => new external_multiple_structure(new external_value(PARAM_INT,'Section ID')),
        ));
    }
    public static function reorder_sections_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function reorder_sections($courseid,$sectionids) {
        $p = self::validate_parameters(self::reorder_sections_parameters(),array('courseid'=>$courseid,'sectionids'=>$sectionids));
        self::validate_context(context_system::instance());
        require_capability('local/rapcoursify:editcourse', context_system::instance());
        course_manager::reorder_sections($p['courseid'],$p['sectionids']);
        return array('success'=>true);
    }

    // ── delete_course ──────────────────────────────────────────────────────────

    public static function delete_course_parameters() {
        return new external_function_parameters(array('courseid'=>new external_value(PARAM_INT,'Course ID')));
    }
    public static function delete_course_returns() {
        return new external_single_structure(array('success'=>new external_value(PARAM_BOOL,'OK')));
    }
    public static function delete_course($courseid) {
        global $DB,$USER;
        $p   = self::validate_parameters(self::delete_course_parameters(),array('courseid'=>$courseid));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:deletecourse',$ctx);
        if (!has_capability('local/rapcoursify:viewallcourses',$ctx)) {
            $DB->get_record('rapcoursify_courses',array('id'=>$p['courseid'],'userid'=>$USER->id),'*',MUST_EXIST);
        }
        course_manager::delete_course($p['courseid']);
        return array('success'=>true);
    }

    // ── branch_version ────────────────────────────────────────────────────────

    public static function branch_version_parameters() {
        return new external_function_parameters(array(
            'courseid'=>new external_value(PARAM_INT,'Course ID'),
            'label'   =>new external_value(PARAM_TEXT,'Label'),
        ));
    }
    public static function branch_version_returns() {
        return new external_single_structure(array('versionid'=>new external_value(PARAM_INT,'Version ID')));
    }
    public static function branch_version($courseid,$label) {
        $p = self::validate_parameters(self::branch_version_parameters(),array('courseid'=>$courseid,'label'=>$label));
        self::validate_context(context_system::instance());
        require_capability('local/rapcoursify:editcourse', context_system::instance());
        return array('versionid'=>course_manager::branch_version($p['courseid'],$p['label']));
    }

    // ── delete_slide ──────────────────────────────────────────────────────────
    public static function delete_slide_parameters() {
        return new external_function_parameters(array(
            'slideid'  => new external_value(PARAM_INT, 'Slide ID to delete'),
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
        ));
    }
    public static function delete_slide_returns() {
        return new external_single_structure(array('success' => new external_value(PARAM_BOOL, 'OK')));
    }
    public static function delete_slide($slideid, $courseid) {
        global $DB, $USER;
        $p   = self::validate_parameters(self::delete_slide_parameters(),
               array('slideid' => $slideid, 'courseid' => $courseid));
        $ctx = context_system::instance(); self::validate_context($ctx);
        require_capability('local/rapcoursify:editcourse', $ctx);
        if (!has_capability('local/rapcoursify:viewallcourses', $ctx)) {
            $DB->get_record('rapcoursify_courses',
                array('id' => $p['courseid'], 'userid' => $USER->id), '*', MUST_EXIST);
        }
        $DB->delete_records('rapcoursify_flashcards', array('slideid' => $p['slideid']));
        $DB->delete_records('rapcoursify_questions',  array('slideid' => $p['slideid']));
        $DB->delete_records('rapcoursify_slides',     array('id'      => $p['slideid']));
        $DB->execute('UPDATE {rapcoursify_courses} SET slide_count = GREATEST(slide_count - 1, 0) WHERE id = ?',
                     array($p['courseid']));
        return array('success' => true);
    }
}
