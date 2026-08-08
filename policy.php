<?php
require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/helper.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/rennixtutorbotplus:view', $context);
require_sesskey();

$enabled = optional_param('enabled', 0, PARAM_BOOL) ? 1 : 0;
$threshold = required_param('threshold', PARAM_INT);
$absencesallowed = required_param('absencesallowed', PARAM_INT);

local_rennixtutorbotplus_helper::save_policy($courseid, $enabled, $threshold, $absencesallowed);

// Optional per-section due dates, submitted as duedate_<sectionid> fields.
foreach ($_POST as $key => $value) {
    if (strpos($key, 'duedate_') === 0 && $value !== '') {
        $sectionid = (int) substr($key, strlen('duedate_'));
        $timestamp = strtotime($value);
        if ($sectionid > 0 && $timestamp !== false) {
            local_rennixtutorbotplus_helper::save_duedate($courseid, $sectionid, $timestamp);
        }
    }
}

redirect(new moodle_url('/local/rennixtutorbotplus/index.php', ['id' => $courseid, 'tab' => 'attendance']));
