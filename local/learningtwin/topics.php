<?php
// Learning Twin — Topic Mapping Manager
require_once(__DIR__ . '/../../config.php');
require_login();

global $DB, $PAGE, $OUTPUT, $USER;

$context = context_system::instance();
require_capability('local/learningtwin:managetopics', $context);

$courseid = optional_param('courseid', 0, PARAM_INT);
$action   = optional_param('action', '', PARAM_ALPHA);
$mid      = optional_param('mid', 0, PARAM_INT);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/learningtwin/topics.php'));
$PAGE->set_title(get_string('manage_topics', 'local_learningtwin'));
$PAGE->set_heading(get_string('manage_topics', 'local_learningtwin'));
$PAGE->set_pagelayout('report');
$PAGE->requires->css('/local/learningtwin/styles.css');

// Handle save.
if ($action === 'save' && confirm_sesskey()) {
    $cmid       = required_param('cmid', PARAM_INT);
    $topicname  = required_param('topicname', PARAM_TEXT);
    $difficulty = required_param('difficulty', PARAM_ALPHA);
    $cid_save   = required_param('courseid', PARAM_INT);

    $topicname = clean_param(trim($topicname), PARAM_TEXT);
    if ($topicname === '') {
        redirect(new moodle_url('/local/learningtwin/topics.php', ['courseid' => $cid_save]),
            'Topic name cannot be empty.', null, \core\output\notification::NOTIFY_ERROR);
    }

    $topicslug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $topicname));

    $existing = $DB->get_record('learningtwin_topic_map', ['cmid' => $cmid], '*', IGNORE_MISSING);
    $now = time();

    if ($existing) {
        $existing->topicname   = $topicname;
        $existing->topicslug   = $topicslug;
        $existing->difficulty  = $difficulty;
        $existing->source      = 'manual';
        $existing->timemodified = $now;
        $DB->update_record('learningtwin_topic_map', $existing);
    } else {
        $cm_record = $DB->get_record('course_modules', ['id' => $cmid], 'course', MUST_EXIST);
        $rec = new stdClass();
        $rec->cmid         = $cmid;
        $rec->courseid     = (int)$cm_record->course;
        $rec->topicname    = $topicname;
        $rec->topicslug    = $topicslug;
        $rec->difficulty   = $difficulty;
        $rec->source       = 'manual';
        $rec->timecreated  = $now;
        $rec->timemodified = $now;
        $DB->insert_record('learningtwin_topic_map', $rec);
    }

    redirect(new moodle_url('/local/learningtwin/topics.php', ['courseid' => $cid_save]),
        get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Handle delete.
if ($action === 'delete' && confirm_sesskey() && $mid > 0) {
    $DB->delete_records('learningtwin_topic_map', ['id' => $mid]);
    redirect(new moodle_url('/local/learningtwin/topics.php', ['courseid' => $courseid]),
        'Mapping deleted.', null, \core\output\notification::NOTIFY_SUCCESS);
}

// Fetch courses.
$courses = $DB->get_records_select('course', 'id != ' . SITEID, [], 'fullname ASC', 'id,fullname');

// Fetch CMs with topic mappings for selected course.
$cms_with_topics = [];
if ($courseid > 0) {
    $sql = "SELECT cm.id AS cmid, m.name AS modtype, cm.instance,
                   tm.id AS mapping_id, tm.topicname, tm.topicslug,
                   tm.difficulty, tm.source
              FROM {course_modules} cm
              JOIN {modules} m ON m.id = cm.module
         LEFT JOIN {learningtwin_topic_map} tm ON tm.cmid = cm.id
             WHERE cm.course = :courseid AND cm.visible = 1
          ORDER BY cm.added ASC";

    $rows = $DB->get_records_sql($sql, ['courseid' => $courseid]);

    foreach ($rows as $row) {
        // Get human-readable name from module's own table.
        $mod_name = '';
        try {
            $mod_name = $DB->get_field($row->modtype, 'name', ['id' => $row->instance]);
        } catch (\Throwable $e) {
            $mod_name = ucfirst($row->modtype) . ' ' . $row->cmid;
        }

        $cms_with_topics[] = [
            'cmid'       => (int)$row->cmid,
            'modtype'    => $row->modtype,
            'name'       => $mod_name ?: (ucfirst($row->modtype) . ' ' . $row->cmid),
            'mapping_id' => (int)($row->mapping_id ?? 0),
            'topicname'  => $row->topicname ?? '',
            'difficulty' => $row->difficulty ?? 'medium',
            'source'     => $row->source ?? '',
            'mapped'     => !empty($row->topicname),
        ];
    }
}

$admin_url = (new moodle_url('/local/learningtwin/admin.php'))->out(false);
$sesskey   = sesskey();

echo $OUTPUT->header();
?>
<div class="lt-wrap">
<nav class="lt-topnav" role="navigation">
    <div class="lt-topnav__brand">Learning Twin</div>
    <a href="<?php echo $admin_url ?>" class="lt-topnav__tab">
        <?php echo get_string('admin_dashboard', 'local_learningtwin') ?>
    </a>
    <a href="#" class="lt-topnav__tab lt-topnav__tab--active">
        <?php echo get_string('manage_topics', 'local_learningtwin') ?>
    </a>
</nav>
<div class="lt-container">

    <div class="lt-page-header">
        <div>
            <h1 class="lt-page-header__title"><?php echo get_string('manage_topics', 'local_learningtwin') ?></h1>
            <p class="lt-page-header__subtitle">Map course activities to learning topics for skill tracking.</p>
        </div>
    </div>

    <div class="lt-card lt-mb-3">
        <div class="lt-card__body">
            <form method="get" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
                <div class="lt-form-group" style="flex:1;min-width:240px;margin:0">
                    <label class="lt-label">Select Course</label>
                    <select class="lt-select" name="courseid">
                        <option value="">-- Select a course --</option>
                        <?php foreach ($courses as $c): ?>
                        <option value="<?php echo (int)$c->id ?>"
                            <?php echo ($courseid == $c->id) ? 'selected' : '' ?>>
                            <?php echo htmlspecialchars($c->fullname, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endforeach ?>
                    </select>
                </div>
                <button type="submit" class="lt-btn lt-btn--primary">Load</button>
            </form>
        </div>
    </div>

    <?php if ($courseid > 0 && !empty($cms_with_topics)): ?>
    <div class="lt-card">
        <div class="lt-card__header">
            <h3 class="lt-card__title">Course Modules — Topic Mapping</h3>
            <span class="lt-badge lt-badge--info"><?php echo count($cms_with_topics) ?> modules</span>
        </div>
        <div class="lt-card__body" style="padding:0">
            <div style="overflow-x:auto">
                <table class="lt-team-table">
                    <thead>
                        <tr>
                            <th>Module</th><th>Type</th>
                            <th>Topic Name</th><th>Difficulty</th>
                            <th>Source</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($cms_with_topics as $cm): ?>
                    <tr>
                        <td class="lt-fw-600"><?php echo htmlspecialchars($cm['name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="lt-badge lt-badge--info"><?php echo htmlspecialchars($cm['modtype'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td colspan="2">
                            <form method="post" style="display:flex;gap:8px;align-items:center">
                                <input type="hidden" name="cmids"     value="<?php echo (int)$cm['cmid'] ?>">
                                <input type="hidden" name="sesskeys"  value="<?php echo $sesskey ?>">
                                <input type="hidden" name="actions"   value="save">
                                <input type="hidden" name="courseids" value="<?php echo (int)$courseid ?>">
                                <input class="lt-input" type="text" name="topicname"
                                       style="width:180px;padding:5px 8px;font-size:12px"
                                       value="<?php echo htmlspecialchars($cm['topicname'], ENT_QUOTES, 'UTF-8') ?>"
                                       placeholder="Enter topic name&hellip;">
                                <select class="lt-select" name="difficulty"
                                        style="width:100px;padding:5px 8px;font-size:12px">
                                    <option value="easy"   <?php echo $cm['difficulty'] === 'easy'   ? 'selected' : '' ?>>Easy</option>
                                    <option value="medium" <?php echo $cm['difficulty'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                                    <option value="hard"   <?php echo $cm['difficulty'] === 'hard'   ? 'selected' : '' ?>>Hard</option>
                                </select>
                                <button type="submits" class="lt-btn lt-btn--primary lt-btn--sm">Save</button>
                            </form>
                        </td>
                        <td>
                            <?php if ($cm['source']): ?>
                            <span class="lt-badge lt-badge--info"><?php echo htmlspecialchars($cm['source'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif ?>
                        </td>
                        <td>
                            <?php if ($cm['mapping_id'] > 0): ?>
                            <a href="<?php echo (new moodle_url('/local/learningtwin/topics.php', [
                                'action'   => 'delete',
                                'mid'      => $cm['mapping_id'],
                                'courseid' => $courseid,
                                'sesskey'  => $sesskey,
                            ]))->out(false) ?>"
                               class="lt-btn lt-btn--ghost lt-btn--sm"
                               onclick="return confirm('Remove this topic mapping?')">Delete</a>
                            <?php endif ?>
                        </td>
                    </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php elseif ($courseid > 0): ?>
    <div class="lt-card">
        <div class="lt-card__body">
            <div class="lt-empty">
                <div class="lt-empty__title">No visible modules found in this course.</div>
            </div>
        </div>
    </div>
    <?php endif ?>

</div>
</div>
<?php
echo $OUTPUT->footer();
