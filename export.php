<?php
require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/helper.php');

$courseid = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA); // 'whoneeds' or 'attendance'

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/rennixtutorbotplus:view', $context);

$lines = [];
if ($type === 'whoneeds') {
    $students = local_rennixtutorbotplus_helper::build_who_needs_you($courseid, $context);
    $lines[] = ['Name', 'Section', 'Reason', 'Email'];
    foreach ($students as $s) {
        $lines[] = [$s['fullname'], $s['section'], $s['reason'], $s['email']];
    }
    $filename = 'students-who-need-attention.csv';
} else if ($type === 'attendance') {
    $data = local_rennixtutorbotplus_helper::build_attendance($courseid, $context);
    $header = ['Student', 'Section', 'Absences', 'Avg %'];
    foreach ($data['sections'] as $section) {
        $header[] = $section['name'];
    }
    $lines[] = $header;
    foreach ($data['rows'] as $row) {
        $line = [$row['fullname'], $row['section'], $row['absences'], $row['avgpercent']];
        foreach ($data['sections'] as $sid => $section) {
            $pct = $row['sectionpercents'][$sid] ?? null;
            $line[] = $pct === null ? 'N/A' : $pct . '%';
        }
        $lines[] = $line;
    }
    $filename = 'attendance.csv';
} else {
    throw new moodle_exception('invalidparameter');
}

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');
foreach ($lines as $line) {
    fputcsv($out, $line);
}
fclose($out);
