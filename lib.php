<?php
defined('MOODLE_INTERNAL') || die();

function local_rennixtutorbotplus_extend_navigation_course($navigation, $course, $context) {
    // Superseded by the LTI "Rennix Analytics" External Tool activity -- nav link
    // disabled so the course doesn't show both entry points side by side.
    return;

    if (!has_capability('local/rennixtutorbotplus:view', $context)) {
        return;
    }
    $url = new moodle_url('/local/rennixtutorbotplus/index.php', ['id' => $course->id]);
    $navigation->add(
        get_string('navlink', 'local_rennixtutorbotplus'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'rennixtutorbotplus',
        new pix_icon('i/report', '')
    );
}
