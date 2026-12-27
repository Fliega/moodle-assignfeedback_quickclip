<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Creates the course, people and submissions for the trial that docs/TEST_PLAN.md describes. For test sites only.
 *
 * php mod/assign/feedback/quickclip/tests/real/seed.php --password='...' [--students=120] [--graded=80]
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

[$options] = cli_get_params(['password' => '', 'students' => 120, 'graded' => 80]);
if (empty($CFG->debugdeveloper)) {
    cli_error('This script creates people and courses. It only runs on a test site with developer debugging.');
}
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the trial: --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'QCLIP'])) {
    cli_error('The course QCLIP exists already. Delete it first.');
}

/**
 * One second of a tone as a WAV file.
 *
 * @return string
 */
function quickclip_seed_tone(): string {
    $samples = '';
    for ($i = 0; $i < 8000; $i++) {
        $samples .= pack('v', (int)(8000 * sin($i * 2 * M_PI * 440 / 8000)) & 0xFFFF);
    }
    return 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        . 'data' . pack('V', strlen($samples)) . $samples;
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$quickclip = $generator->get_plugin_generator('assignfeedback_quickclip');
$category = $generator->create_category(['name' => 'Marking & feedback']);
$course = $generator->create_course([
    'shortname' => 'QCLIP', 'fullname' => 'Lab course A & B', 'category' => $category->id, 'groupmode' => SEPARATEGROUPS,
]);

// People: a teacher, a tutor of one group, a tutor without a group, and learners in six separate groups.
$people = [
    'qc_teacher' => ['Tara', 'Teacher', 'editingteacher'],
    'qc_tutor' => ['Tom', 'Tutor', 'teacher'],
    'qc_nogroup' => ['Nora', 'Nogroup', 'teacher'],
];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $people['qc_s' . $i] = [['Zoë', 'Łukasz', 'محمد', '王', "D'Arcy"][$i % 5], 'Learner ' . $i, 'student'];
}
$people['qc_s1'][0] = 'Ann "Nan" & Co';
$ids = [];
foreach ($people as $username => [$firstname, $lastname, $role]) {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $firstname, 'lastname' => $lastname,
        'password' => hash_internal_user_password($options['password']),
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    $ids[$username] = (int)$user->id;
}
$groups = [];
for ($i = 0; $i < 6; $i++) {
    $groups[$i] = (int)$generator->create_group([
        'courseid' => $course->id, 'name' => $i === 1 ? 'Lab "B" & <i>co</i>' : 'Lab ' . ($i + 1),
    ])->id;
}
for ($i = 1; $i <= (int)$options['students']; $i++) {
    if ($i % 50) {
        groups_add_member($groups[$i % 6], $ids['qc_s' . $i]);
    }
}
groups_add_member($groups[1], $ids['qc_tutor']);

// Two assignments, the second with hidden names.
$assigns = [];
foreach (['Lab report: p<0.05' => 0, 'Blind essay' => 1] as $name => $blind) {
    $module = $generator->create_module('assign', [
        'course' => $course->id, 'name' => $name, 'blindmarking' => $blind, 'groupmode' => SEPARATEGROUPS,
        'assignsubmission_onlinetext_enabled' => 1, 'assignfeedback_quickclip_enabled' => 1, 'submissiondrafts' => 0,
    ]);
    [$cmcourse, $cm] = get_course_and_cm_from_cmid($module->cmid, 'assign');
    $assigns[$name] = new assign(context_module::instance($module->cmid), $cm, $cmcourse);
}

// Snippets in all four libraries.
$first = reset($assigns);
$snippets = [];
$scopes = [
    'category' => [context_coursecat::instance($category->id), 60], 'course' => [$first->get_course_context(), 60],
    'assign' => [$first->get_context(), 40], 'user' => [context_user::instance($ids['qc_teacher']), 40],
];
foreach ($scopes as $scope => [$context, $count]) {
    for ($i = 1; $i <= $count; $i++) {
        $snippets[] = $quickclip->create_snippet([
            'contextid' => $context->id, 'title' => ucfirst($scope) . " $i: sample n<30",
            'body' => "<p>The sample is small (n&lt;30), so p&lt;0.05 says little. See chapter $i & table \"B\".</p>",
            'category' => ['strength', 'improve', 'critical', 'resource'][$i % 4],
            'pointdelta' => $i % 3 ? null : -0.5, 'usermodified' => $ids['qc_teacher'],
        ]);
    }
}

// The copy that a backup takes along. The plugin writes it when a snippet is saved in the drawer.
\assignfeedback_quickclip\bank\bank_mirror::sync($first->get_context());

// Submissions of everybody, and marked ones with a note, snippets and a voice note.
foreach ($assigns as $assign) {
    for ($i = 1; $i <= (int)$options['students']; $i++) {
        $userid = $ids['qc_s' . $i];
        $submission = $assign->get_user_submission($userid, true);
        $submission->status = ASSIGN_SUBMISSION_STATUS_SUBMITTED;
        $DB->update_record('assign_submission', $submission);
        $DB->insert_record('assignsubmission_onlinetext', (object)[
            'assignment' => $assign->get_instance()->id, 'submission' => $submission->id,
            'onlinetext' => "<p>Report $i. The difference is significant (p&lt;0.05).</p>", 'onlineformat' => FORMAT_HTML,
        ]);
    }
}
\core\session\manager::set_user($DB->get_record('user', ['id' => $ids['qc_teacher']]));
$tone = quickclip_seed_tone();
for ($i = 1; $i <= min((int)$options['graded'], (int)$options['students']); $i++) {
    $draft = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_string([
        'contextid' => context_user::instance($ids['qc_teacher'])->id, 'component' => 'user', 'filearea' => 'draft',
        'itemid' => $draft, 'filepath' => '/', 'filename' => 'voice-note.wav',
    ], $tone);
    $used = [$snippets[$i % count($snippets)], $snippets[($i * 7) % count($snippets)]];
    $first->save_grade($ids['qc_s' . $i], (object)[
        'grade' => 40 + $i % 60, 'attemptnumber' => -1, 'applytoall' => 0, 'addattempt' => 0, 'workflowstate' => '',
        'assignfeedbackquickclip_editor' => ['text' => "<p>Note $i: is n&lt;30 enough?</p>", 'format' => FORMAT_HTML],
        'assignfeedbackquickclip_audio_filemanager' => $draft,
        'assignfeedbackquickclip_transcript' => "Transcript $i: the value p<0.05 is not enough.",
        'assignfeedbackquickclip_payload' => json_encode(['audioduration' => 1, 'snippets' => array_map(
            fn($snippet) => ['id' => (int)$snippet->id, 'category' => $snippet->category, 'delta' => $snippet->pointdelta],
            $used
        )]),
    ]);
}
cli_writeln("Course {$course->id}: " . implode(', ', array_map(
    fn($name, $assign) => "$name is activity " . $assign->get_course_module()->id,
    array_keys($assigns),
    $assigns
)) . '. ' . count($snippets) . ' snippets.');
