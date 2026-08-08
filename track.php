<?php
require(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$percent = required_param('percent', PARAM_FLOAT);
$seconds = optional_param('seconds', 0, PARAM_INT);

$cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);

$context = context_course::instance($cm->course);
require_capability('local/rennixtutorbotplus:track', $context);
require_sesskey();

global $DB, $USER;

$percent = max(0, min(100, $percent));
$now = time();

$existing = $DB->get_record('local_rennixtutorbotplus_watch', ['cmid' => $cmid, 'userid' => $USER->id]);
if ($existing) {
    if ($percent > $existing->percent || $seconds > $existing->seconds) {
        $existing->percent = max($percent, $existing->percent);
        $existing->seconds = max($seconds, $existing->seconds);
        $existing->timemodified = $now;
        $DB->update_record('local_rennixtutorbotplus_watch', $existing);
    }
} else {
    $DB->insert_record('local_rennixtutorbotplus_watch', (object) [
        'courseid' => $cm->course,
        'cmid' => $cmid,
        'userid' => $USER->id,
        'percent' => $percent,
        'seconds' => $seconds,
        'timecreated' => $now,
        'timemodified' => $now,
    ]);
}

header('Content-Type: application/json');
echo json_encode(['ok' => true]);
