<?php
defined('MOODLE_INTERNAL') || die();

// All data comes straight from Moodle's own tables (enrolments, groups, quiz grades)
// plus this plugin's own watch-progress table -- no external service involved.
class local_rennixtutorbotplus_helper {

    /** Enrolled students = enrolled users who don't hold the instructor capability. */
    public static function get_students(int $courseid, \context $context): array {
        $enrolled = get_enrolled_users($context, '', 0, 'u.id, u.firstname, u.lastname, u.email', 'u.lastname, u.firstname');
        $students = [];
        foreach ($enrolled as $user) {
            if (!has_capability('local/rennixtutorbotplus:view', $context, $user->id)) {
                $students[$user->id] = $user;
            }
        }
        return $students;
    }

    /** userid => first group name (our stand-in for "Section A/B"). */
    public static function get_groups_by_user(int $courseid): array {
        global $DB;
        $groups = groups_get_all_groups($courseid);
        $map = [];
        foreach ($groups as $group) {
            $members = groups_get_members($group->id, 'u.id');
            foreach ($members as $member) {
                if (!isset($map[$member->id])) {
                    $map[$member->id] = $group->name;
                }
            }
        }
        return $map;
    }

    /** Course modules of type "page" outside section 0 -- our stand-in for "lecture videos". */
    public static function get_video_cms(int $courseid): array {
        global $DB;
        // Restricted to pages that actually embed a <video> element -- a plain
        // "module = page" filter also catches non-lecture utility pages (IDE
        // views, JDK setup instructions, the Ask Tutor / Assignment Workspace
        // pages), which would otherwise dilute the watch-% and attendance math
        // with pages that were never meant to carry watch progress.
        $sql = "SELECT cm.id AS cmid, cm.section AS sectionid, cs.section AS sectionnum, cs.name AS sectionname
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                  JOIN {page} p ON p.id = cm.instance
                  JOIN {course_sections} cs ON cs.id = cm.section
                 WHERE cm.course = :courseid AND m.name = 'page' AND cs.section > 0 AND cm.deletioninprogress = 0
                   AND p.content LIKE '%<video%'
              ORDER BY cs.section ASC, cm.id ASC";
        return $DB->get_records_sql($sql, ['courseid' => $courseid]);
    }

    /** [cmid][userid] => percent watched. */
    public static function get_watch_map(int $courseid): array {
        global $DB;
        $rows = $DB->get_records('local_rennixtutorbotplus_watch', ['courseid' => $courseid]);
        $map = [];
        foreach ($rows as $row) {
            $map[$row->cmid][$row->userid] = (float) $row->percent;
        }
        return $map;
    }

    /** userid => ['accuracy' => 0-100, 'attempts' => n] from Moodle's own quiz_grades. */
    public static function get_quiz_accuracy(int $courseid): array {
        global $DB;
        $sql = "SELECT qg.userid, SUM(qg.grade) AS totalgrade, SUM(q.grade) AS totalmax, COUNT(*) AS attempts
                  FROM {quiz_grades} qg
                  JOIN {quiz} q ON q.id = qg.quiz
                 WHERE q.course = :courseid
              GROUP BY qg.userid";
        $rows = $DB->get_records_sql($sql, ['courseid' => $courseid]);
        $out = [];
        foreach ($rows as $row) {
            $max = (float) $row->totalmax;
            $out[$row->userid] = [
                'accuracy' => $max > 0 ? round(((float) $row->totalgrade / $max) * 100) : null,
                'attempts' => (int) $row->attempts,
            ];
        }
        return $out;
    }

    public static function get_policy(int $courseid): \stdClass {
        global $DB;
        $policy = $DB->get_record('local_rennixtutorbotplus_policy', ['courseid' => $courseid]);
        if (!$policy) {
            $policy = (object) ['courseid' => $courseid, 'enabled' => 0, 'threshold' => 50, 'absencesallowed' => 5];
        }
        return $policy;
    }

    public static function save_policy(int $courseid, int $enabled, int $threshold, int $absencesallowed): void {
        global $DB;
        $existing = $DB->get_record('local_rennixtutorbotplus_policy', ['courseid' => $courseid]);
        $data = (object) [
            'courseid' => $courseid,
            'enabled' => $enabled,
            'threshold' => max(0, min(100, $threshold)),
            'absencesallowed' => max(0, $absencesallowed),
        ];
        if ($existing) {
            $data->id = $existing->id;
            $DB->update_record('local_rennixtutorbotplus_policy', $data);
        } else {
            $DB->insert_record('local_rennixtutorbotplus_policy', $data);
        }
    }

    /** sectionid => unix timestamp (0 = not set). */
    public static function get_duedates(int $courseid): array {
        global $DB;
        $rows = $DB->get_records('local_rennixtutorbotplus_duedate', ['courseid' => $courseid]);
        $map = [];
        foreach ($rows as $row) {
            $map[$row->sectionid] = (int) $row->duedate;
        }
        return $map;
    }

    public static function save_duedate(int $courseid, int $sectionid, int $duedate): void {
        global $DB;
        $existing = $DB->get_record('local_rennixtutorbotplus_duedate', ['sectionid' => $sectionid]);
        if ($existing) {
            $existing->duedate = $duedate;
            $DB->update_record('local_rennixtutorbotplus_duedate', $existing);
        } else {
            $DB->insert_record('local_rennixtutorbotplus_duedate', (object) [
                'courseid' => $courseid, 'sectionid' => $sectionid, 'duedate' => $duedate,
            ]);
        }
    }

    /** Groups video cms by their section, in section order. */
    public static function group_videos_by_section(array $videocms): array {
        $sections = [];
        foreach ($videocms as $cm) {
            $sid = $cm->sectionid;
            if (!isset($sections[$sid])) {
                $sections[$sid] = ['sectionid' => $sid, 'name' => $cm->sectionname ?: ('Section ' . $cm->sectionnum), 'cms' => []];
            }
            $sections[$sid]['cms'][] = $cm->cmid;
        }
        return $sections;
    }

    public static function build_overview(int $courseid, \context $context): array {
        $students = self::get_students($courseid, $context);
        $videocms = self::get_video_cms($courseid);
        $watchmap = self::get_watch_map($courseid);

        $watchedvalues = [];
        foreach ($videocms as $cm) {
            foreach ($watchmap[$cm->cmid] ?? [] as $userid => $pct) {
                if (isset($students[$userid]) && $pct > 0) {
                    $watchedvalues[] = $pct;
                }
            }
        }
        $avgwatched = count($watchedvalues) ? round(array_sum($watchedvalues) / count($watchedvalues)) : 0;

        return [
            'students' => count($students),
            'videos' => count($videocms),
            'avgwatched' => $avgwatched,
        ];
    }

    /** Students flagged as needing attention: low quiz accuracy, or active-but-not-completing. */
    public static function build_who_needs_you(int $courseid, \context $context): array {
        $students = self::get_students($courseid, $context);
        $groups = self::get_groups_by_user($courseid);
        $videocms = self::get_video_cms($courseid);
        $watchmap = self::get_watch_map($courseid);
        $accuracy = self::get_quiz_accuracy($courseid);

        $out = [];
        foreach ($students as $userid => $user) {
            $maxpercent = 0;
            $anywatched = false;
            foreach ($videocms as $cm) {
                $pct = $watchmap[$cm->cmid][$userid] ?? 0;
                if ($pct > 0) {
                    $anywatched = true;
                }
                $maxpercent = max($maxpercent, $pct);
            }

            $reason = null;
            $acc = $accuracy[$userid] ?? null;
            if ($acc && $acc['accuracy'] !== null && $acc['attempts'] >= 1 && $acc['accuracy'] < 60) {
                $reason = "Quiz accuracy is {$acc['accuracy']}% across {$acc['attempts']} quizzes.";
            } else if ($anywatched && $maxpercent < 90) {
                $reason = "Active in the course but hasn't completed any lecture video.";
            }

            if ($reason) {
                $out[] = [
                    'userid' => $userid,
                    'fullname' => fullname($user),
                    'email' => $user->email,
                    'section' => $groups[$userid] ?? 'Unassigned',
                    'reason' => $reason,
                ];
            }
        }
        return $out;
    }

    /** Full attendance table: per student, per section engagement % against that section's due date. */
    public static function build_attendance(int $courseid, \context $context): array {
        $students = self::get_students($courseid, $context);
        $groups = self::get_groups_by_user($courseid);
        $videocms = self::get_video_cms($courseid);
        $watchmap = self::get_watch_map($courseid);
        $policy = self::get_policy($courseid);
        $duedates = self::get_duedates($courseid);
        $sections = self::group_videos_by_section($videocms);
        $now = time();

        $rows = [];
        foreach ($students as $userid => $user) {
            $sectionpercents = [];
            $notengagedcount = 0;
            $countedsections = 0;
            foreach ($sections as $sid => $section) {
                $due = $duedates[$sid] ?? 0;
                if (!$due || $due > $now) {
                    // No due date set yet, or not due yet -- don't count it either way.
                    $sectionpercents[$sid] = null;
                    continue;
                }
                $vals = [];
                foreach ($section['cms'] as $cmid) {
                    $vals[] = $watchmap[$cmid][$userid] ?? 0;
                }
                $pct = count($vals) ? round(array_sum($vals) / count($vals)) : 0;
                $sectionpercents[$sid] = $pct;
                $countedsections++;
                if ($pct < $policy->threshold) {
                    $notengagedcount++;
                }
            }
            $absences = intdiv($notengagedcount, 2);
            $overallvals = array_filter($sectionpercents, fn($v) => $v !== null);
            $avgpercent = count($overallvals) ? round(array_sum($overallvals) / count($overallvals)) : 0;

            $rows[] = [
                'userid' => $userid,
                'fullname' => fullname($user),
                'section' => $groups[$userid] ?? 'Unassigned',
                'absences' => $absences,
                'avgpercent' => $avgpercent,
                'disqualified' => $absences > $policy->absencesallowed,
                'sectionpercents' => $sectionpercents,
            ];
        }

        return ['policy' => $policy, 'sections' => $sections, 'rows' => $rows];
    }
}
