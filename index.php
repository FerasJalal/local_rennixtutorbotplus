<?php
require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/helper.php');

$courseid = required_param('id', PARAM_INT);
$tab = optional_param('tab', 'analytics', PARAM_ALPHA);
if (!in_array($tab, ['analytics', 'attendance'], true)) {
    $tab = 'analytics';
}

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/rennixtutorbotplus:view', $context);

$PAGE->set_url(new moodle_url('/local/rennixtutorbotplus/index.php', ['id' => $courseid, 'tab' => $tab]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('navlink', 'local_rennixtutorbotplus') . ': ' . $course->shortname);
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();

$analyticsurl = new moodle_url('/local/rennixtutorbotplus/index.php', ['id' => $courseid, 'tab' => 'analytics']);
$attendanceurl = new moodle_url('/local/rennixtutorbotplus/index.php', ['id' => $courseid, 'tab' => 'attendance']);
$tabs = [
    new tabobject('analytics', $analyticsurl, get_string('tabanalytics', 'local_rennixtutorbotplus')),
    new tabobject('attendance', $attendanceurl, get_string('tabattendance', 'local_rennixtutorbotplus')),
];
echo $OUTPUT->tabtree($tabs, $tab);

echo html_writer::start_tag('style');
echo '.rxa-stats{display:flex;gap:16px;margin:16px 0;flex-wrap:wrap}
.rxa-stat{background:#f3f5f7;border-radius:8px;padding:14px 18px;min-width:120px}
.rxa-stat .num{font-size:24px;font-weight:700}
.rxa-stat .lbl{font-size:12px;color:#555}
.rxa-card{background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:16px}
.rxa-attn{border-bottom:1px solid #eee;padding:10px 0;display:flex;justify-content:space-between;gap:12px}
.rxa-attn:last-child{border-bottom:none}
table.rxa-table{width:100%;border-collapse:collapse}
table.rxa-table th, table.rxa-table td{padding:6px 10px;border-bottom:1px solid #eee;text-align:left;font-size:13px}
.rxa-badge{padding:2px 8px;border-radius:10px;font-size:12px}
.rxa-badge.ok{background:#e6f4ea;color:#1e7e34}
.rxa-badge.bad{background:#fde8e8;color:#c0392b}';
echo html_writer::end_tag('style');

if ($tab === 'attendance') {
    $data = local_rennixtutorbotplus_helper::build_attendance($courseid, $context);
    $policy = $data['policy'];

    echo html_writer::start_div('rxa-card');
    echo html_writer::tag('h4', 'Attendance policy');
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => new moodle_url('/local/rennixtutorbotplus/policy.php')]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $courseid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::tag('label',
        html_writer::empty_tag('input', array_merge(
            ['type' => 'checkbox', 'name' => 'enabled', 'value' => '1'],
            $policy->enabled ? ['checked' => 'checked'] : []
        )) . ' Enable engagement-based attendance'
    );
    echo '<br><br>';
    echo html_writer::tag('label', 'Watch threshold to count as "engaged" (%) ') .
        html_writer::empty_tag('input', ['type' => 'number', 'name' => 'threshold', 'value' => $policy->threshold, 'min' => 0, 'max' => 100]);
    echo '<br><br>';
    echo html_writer::tag('label', 'Absences allowed before disqualified ') .
        html_writer::empty_tag('input', ['type' => 'number', 'name' => 'absencesallowed', 'value' => $policy->absencesallowed, 'min' => 0]);
    echo '<br><br>';

    if (!empty($data['sections'])) {
        echo html_writer::tag('h5', 'Attendance due dates');
        $duedates = local_rennixtutorbotplus_helper::get_duedates($courseid);
        foreach ($data['sections'] as $sid => $section) {
            $val = !empty($duedates[$sid]) ? date('Y-m-d', $duedates[$sid]) : '';
            echo html_writer::tag('label', s($section['name']) . ' ') .
                html_writer::empty_tag('input', ['type' => 'date', 'name' => 'duedate_' . $sid, 'value' => $val]) . '<br>';
        }
        echo '<br>';
    }

    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => 'Save policy', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
    echo html_writer::end_div();

    $totalstudents = count($data['rows']);
    $avgpct = $totalstudents ? round(array_sum(array_column($data['rows'], 'avgpercent')) / $totalstudents) : 0;
    $below = count(array_filter($data['rows'], fn($r) => $r['avgpercent'] < $policy->threshold));

    echo html_writer::start_div('rxa-stats');
    echo html_writer::div('<div class="num">' . $totalstudents . '</div><div class="lbl">Enrolled</div>', 'rxa-stat');
    echo html_writer::div('<div class="num">' . $avgpct . '%</div><div class="lbl">Avg watched %</div>', 'rxa-stat');
    echo html_writer::div('<div class="num">' . $below . '</div><div class="lbl">Below threshold</div>', 'rxa-stat');
    echo html_writer::end_div();

    $exporturl = new moodle_url('/local/rennixtutorbotplus/export.php', ['id' => $courseid, 'type' => 'attendance']);
    echo html_writer::link($exporturl, 'Export CSV', ['class' => 'btn btn-secondary']);

    echo html_writer::start_div('rxa-card');
    echo html_writer::start_tag('table', ['class' => 'rxa-table']);
    echo '<tr><th>Student</th><th>Section</th><th>Absences</th><th>Avg %</th><th>Risk</th>';
    foreach ($data['sections'] as $section) {
        echo '<th>' . s($section['name']) . '</th>';
    }
    echo '</tr>';
    foreach ($data['rows'] as $row) {
        echo '<tr>';
        echo '<td>' . s($row['fullname']) . '</td>';
        echo '<td>' . s($row['section']) . '</td>';
        echo '<td>' . $row['absences'] . '/' . $policy->absencesallowed . '</td>';
        echo '<td>' . $row['avgpercent'] . '%</td>';
        echo '<td>' . ($row['disqualified']
            ? '<span class="rxa-badge bad">Disqualified</span>'
            : '<span class="rxa-badge ok">Good standing</span>') . '</td>';
        foreach ($data['sections'] as $sid => $section) {
            $pct = $row['sectionpercents'][$sid] ?? null;
            echo '<td>' . ($pct === null ? '—' : $pct . '%') . '</td>';
        }
        echo '</tr>';
    }
    echo html_writer::end_tag('table');
    echo html_writer::end_div();

} else {
    $overview = local_rennixtutorbotplus_helper::build_overview($courseid, $context);
    $whoneeds = local_rennixtutorbotplus_helper::build_who_needs_you($courseid, $context);

    echo html_writer::start_div('rxa-stats');
    echo html_writer::div('<div class="num">' . $overview['students'] . '</div><div class="lbl">Students</div>', 'rxa-stat');
    echo html_writer::div('<div class="num">' . $overview['avgwatched'] . '%</div><div class="lbl">Avg. watched, when watched</div>', 'rxa-stat');
    echo html_writer::div('<div class="num">' . $overview['videos'] . '</div><div class="lbl">Videos</div>', 'rxa-stat');
    echo html_writer::div('<div class="num">' . count($whoneeds) . '</div><div class="lbl">Need attention</div>', 'rxa-stat');
    echo html_writer::end_div();

    echo html_writer::start_div('rxa-card');
    echo html_writer::tag('h4', 'Who needs you');
    echo html_writer::tag('p', 'Students showing low quiz accuracy, or activity without completing lectures.');
    if ($whoneeds) {
        $exporturl = new moodle_url('/local/rennixtutorbotplus/export.php', ['id' => $courseid, 'type' => 'whoneeds']);
        echo html_writer::link($exporturl, 'Export CSV', ['class' => 'btn btn-secondary']) . '<br><br>';
        foreach ($whoneeds as $s) {
            echo '<div class="rxa-attn"><div><strong>' . s($s['fullname']) . '</strong><br><span style="color:#666">Section ' . s($s['section']) . '</span></div>' .
                '<div style="color:#555;max-width:60%">' . s($s['reason']) . '</div></div>';
        }
    } else {
        echo html_writer::tag('p', 'No students need outreach right now.');
    }
    echo html_writer::end_div();
}

echo $OUTPUT->footer();
