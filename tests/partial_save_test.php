<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace assignfeedback_quickclip;

use context_user;
use mod_assign_external;

#[\PHPUnit\Framework\Attributes\CoversClass(\assign_feedback_quickclip::class)]
/**
 * Tests for grading tools that send no QuickClip fields, or only some of them.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assign_feedback_quickclip
 */
final class partial_save_test extends \advanced_testcase {
    /** @var string Note stored before each test. */
    protected const NOTE = '<p>Check the base case for n&lt;30 &amp; 細胞.</p>';

    /** @var \mod_assign_testable_assign Assignment. */
    protected $assign;

    /** @var \assign_feedback_quickclip Plugin. */
    protected $plugin;

    /** @var \stdClass Student. */
    protected $student;

    /** @var \stdClass[] Two assignment snippets. */
    protected $snippets = [];

    /** @var array Stored feedback before the call that is tested. */
    protected $before = [];

    /**
     * Creates an assignment with a grade, a note, a snippet, a recording and a screen clip.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->dirroot . '/mod/assign/externallib.php');
        require_once($CFG->dirroot . '/mod/assign/tests/fixtures/testable_assign.php');
        require_once($CFG->libdir . '/csvlib.class.php');
        require_once($CFG->dirroot . '/mod/assign/feedback/offline/importgradeslib.php');

        parent::setUp();
        $this->resetAfterTest();
        set_config('analytics', 1, 'assignfeedback_quickclip');

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', [
            'course' => $course->id,
            'assignfeedback_quickclip_enabled' => 1,
            // Moodle's own comments need their field in every call, so they are switched on only where they are used.
            'assignfeedback_comments_enabled' => 0,
            'assignfeedback_offline_enabled' => 1,
        ]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $context = \context_module::instance($cm->id);
        $this->assign = new \mod_assign_testable_assign($context, $cm, $course);
        $this->plugin = $this->assign->get_feedback_plugin_by_type('quickclip');
        $this->student = $dg->create_and_enrol($course, 'student');
        for ($i = 0; $i < 2; $i++) {
            $this->snippets[] = $dg->get_plugin_generator('assignfeedback_quickclip')->create_snippet([
                'contextid' => $context->id,
                'category' => 'critical',
                'pointdelta' => -2,
            ]);
        }
        $this->setUser($dg->create_and_enrol($course, 'editingteacher'));

        $this->grade(60, [
            'assignfeedbackquickclip_editor' => ['text' => self::NOTE, 'format' => FORMAT_HTML],
            'assignfeedbackquickclip_transcript' => 'Check the base case.',
            'assignfeedbackquickclip_payload' => $this->payload([0], 14),
            'assignfeedbackquickclip_audio_filemanager' => $this->draft('note.mp3', "ID3\x03\0\0\0\0\0\0" . str_repeat('a', 100)),
            'assignfeedbackquickclip_clips_filemanager' => $this->draft('clip.png', 'clip'),
        ]);
        $this->before = $this->state();
        $this->assertSame(self::NOTE, $this->before['note']);
        $this->assertSame([(int)$this->snippets[0]->id], $this->before['snippets']);
        $this->assertSame(['note.mp3'], array_keys($this->before['audio']));
        $this->assertSame(['clip.png'], array_keys($this->before['clips']));
        $this->assertSame(14, $this->before['duration']);
    }

    /**
     * Saves a grade with the web service that the app and other systems use.
     *
     * @param float $grade Grade.
     * @param array $plugindata Feedback fields.
     * @return void
     */
    protected function grade(float $grade, array $plugindata): void {
        $id = (int)$this->assign->get_instance()->id;
        mod_assign_external::save_grade($id, (int)$this->student->id, $grade, -1, false, '', false, $plugindata);
    }

    /**
     * Hidden field of the grading form.
     *
     * @param int[] $used Keys of $this->snippets.
     * @param int $duration Length of the recording.
     * @return string
     */
    protected function payload(array $used, int $duration): string {
        $list = array_map(fn(int $key): array => ['id' => (int)$this->snippets[$key]->id, 'category' => 'critical',
            'delta' => -2], $used);
        return json_encode(['snippets' => $list, 'audioduration' => $duration]);
    }

    /**
     * Creates a draft area, with one file or empty.
     *
     * @param string $name File name, empty for no file.
     * @param string $content File content.
     * @return int
     */
    protected function draft(string $name = '', string $content = ''): int {
        global $USER;
        $itemid = file_get_unused_draft_itemid();
        if ($name !== '') {
            get_file_storage()->create_file_from_string([
                'contextid' => context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => $name,
            ], $content);
        }
        return $itemid;
    }

    /**
     * Everything QuickClip has stored for the student.
     *
     * @return array
     */
    protected function state(): array {
        global $DB;

        $grade = $this->assign->get_user_grade((int)$this->student->id, false);
        $feedback = $this->plugin->get_feedback((int)$grade->id);
        $contextid = $this->assign->get_context()->id;
        $fs = get_file_storage();
        $files = [];
        foreach (['audio', 'clips'] as $area) {
            $files[$area] = [];
            $found = $fs->get_area_files($contextid, 'assignfeedback_quickclip', 'quickclip_' . $area, $grade->id, 'id', false);
            foreach ($found as $file) {
                $files[$area][$file->get_filename()] = $file->get_contenthash();
            }
        }
        $usage = $DB->get_fieldset_select('assignfeedback_quickclip_usage', 'snippetid', 'userid = ?', [$this->student->id]);
        return [
            'note' => $feedback->renderedhtml,
            'format' => (int)$feedback->renderedformat,
            'snippets' => array_column(json_decode($feedback->snippetsjson, true), 'id'),
            'usage' => array_map('intval', $usage),
            'transcript' => $feedback->transcript,
            'duration' => (int)$feedback->audioduration,
        ] + $files;
    }

    /**
     * Checks the grade and what changed in the stored feedback.
     *
     * @param float $grade Expected grade.
     * @param array $changes Expected new values, everything else has to be as before.
     * @return void
     */
    protected function assert_kept(float $grade, array $changes = []): void {
        $this->assertEquals($grade, $this->assign->get_user_grade((int)$this->student->id, false)->grade);
        $this->assertEquals(array_merge($this->before, $changes), $this->state());
    }

    /**
     * A grade without any feedback field, for one and for several students.
     *
     * @return void
     */
    public function test_grade_only(): void {
        $this->grade(71, []);
        $this->assert_kept(71);

        mod_assign_external::save_grades((int)$this->assign->get_instance()->id, false, [[
            'userid' => (int)$this->student->id,
            'grade' => 72,
            'attemptnumber' => -1,
            'addattempt' => false,
            'workflowstate' => '',
            'plugindata' => [],
        ]]);
        $this->assert_kept(72);
    }

    /**
     * The app and other grading tools send the feedback comment with the grade, and nothing else.
     *
     * @return void
     */
    public function test_comment_only(): void {
        global $DB;

        $this->assign->get_feedback_plugin_by_type('comments')->enable();
        $this->grade(73, ['assignfeedbackcomments_editor' => ['text' => 'Good.', 'format' => FORMAT_HTML]]);
        $this->assert_kept(73);
        $this->assertSame('Good.', $DB->get_field('assignfeedback_comments', 'commenttext', []));

        // The same without a web service, as a grading tool on this site does it.
        $this->assign->save_grade((int)$this->student->id, (object)[
            'attemptnumber' => -1,
            'grade' => 74,
            'assignfeedbackcomments_editor' => ['text' => 'Better.', 'format' => FORMAT_HTML],
        ]);
        $this->assert_kept(74);
    }

    /**
     * The table of all submissions with quick grading.
     *
     * @return void
     */
    public function test_quick_grading(): void {
        $this->assign->get_feedback_plugin_by_type('comments')->enable();
        $userid = (int)$this->student->id;
        $grade = $this->assign->get_user_grade($userid, false);
        $this->assign->testable_process_save_quick_grades([
            'sesskey' => sesskey(),
            'grademodified_' . $userid => $grade->timemodified,
            'gradeattempt_' . $userid => $grade->attemptnumber,
            'quickgrade_' . $userid => '75',
            'quickgrade_comments_' . $userid => 'From the table',
        ]);
        $this->assert_kept(75);
    }

    /**
     * The offline grading worksheet, without the columns of QuickClip.
     *
     * @return void
     */
    public function test_offline_worksheet(): void {
        global $PAGE;

        $PAGE->set_url('/mod/assign/view.php', ['id' => $this->assign->get_course_module()->id]);
        $_POST['sesskey'] = sesskey();
        $number = get_string('hiddenuser', 'assign') . $this->assign->get_uniqueid_for_user((int)$this->student->id);
        $rows = [
            [get_string('recordid', 'assign'), get_string('gradenoun'), get_string('lastmodifiedgrade', 'assign')],
            [$number, '76', '-'],
        ];
        $csv = implode("\n", array_map(fn(array $row): string => '"' . implode('","', $row) . '"', $rows)) . "\n";
        $draft = $this->draft('worksheet.csv', $csv);
        $importid = \csv_import_reader::get_new_iid('assignfeedback_offline');
        $level = ob_get_level();
        $this->assign->get_feedback_plugin_by_type('offline')->process_import_grades($draft, $importid, true);
        while (ob_get_level() > $level) {
            // The header of the page that is returned was opened without its footer.
            ob_end_clean();
        }
        $this->assert_kept(76);
    }

    /**
     * Calls with some of the QuickClip fields change these fields only.
     *
     * @return void
     */
    public function test_some_fields(): void {
        $prefix = 'assignfeedbackquickclip';
        $this->grade(77, [$prefix . '_editor' => ['text' => '<p>New note</p>', 'format' => FORMAT_HTML]]);
        $this->assert_kept(77, ['note' => '<p>New note</p>']);
        $this->before = $this->state();

        $this->grade(78, [$prefix . '_transcript' => 'New transcript']);
        $this->assert_kept(78, ['transcript' => 'New transcript']);
        $this->before = $this->state();

        $second = (int)$this->snippets[1]->id;
        $this->grade(79, [$prefix . '_payload' => json_encode(['snippets' => [['id' => $second]]])]);
        $this->assert_kept(79, ['snippets' => [$second], 'usage' => [$second]]);
        $this->before = $this->state();

        // A length without a list of snippets, a list that is none, a text that is no JSON, and no draft areas.
        foreach (['{"audioduration":14}', '{"snippets":null}', 'broken', ''] as $i => $payload) {
            $this->grade(80, [$prefix . '_payload' => $payload, $prefix . '_audio_filemanager' => 0,
                $prefix . '_clips_filemanager' => 0, $prefix . '_transcript' => 'Transcript ' . $i]);
            $this->assert_kept(80, ['transcript' => 'Transcript ' . $i]);
        }
        $this->before = $this->state();

        $this->grade(81, [$prefix . '_clips_filemanager' => $this->draft('second.png', 'second clip')]);
        $this->assert_kept(81, ['clips' => ['second.png' => sha1('second clip')]]);
        $this->before = $this->state();

        // The stored length does not belong to another recording.
        $content = "ID3\x03\0\0\0\0\0\0" . str_repeat('b', 100);
        $this->grade(82, [$prefix . '_audio_filemanager' => $this->draft('second.mp3', $content)]);
        $this->assert_kept(82, ['audio' => ['second.mp3' => sha1($content)], 'duration' => 0]);
    }

    /**
     * Fields that are sent empty, as by the grading form, still remove what was stored.
     *
     * @return void
     */
    public function test_clear_on_purpose(): void {
        $prefix = 'assignfeedbackquickclip';
        $this->grade(83, [$prefix . '_editor' => ['text' => '', 'format' => FORMAT_HTML]]);
        $this->assert_kept(83, ['note' => '']);

        $this->grade(84, [
            $prefix . '_editor' => ['text' => '', 'format' => FORMAT_HTML],
            $prefix . '_transcript' => '',
            $prefix . '_payload' => $this->payload([], 0),
            $prefix . '_audio_filemanager' => $this->draft(),
            $prefix . '_clips_filemanager' => $this->draft(),
        ]);
        $this->assert_kept(84, ['note' => '', 'snippets' => [], 'usage' => [], 'transcript' => '', 'duration' => 0,
            'audio' => [], 'clips' => []]);
        $this->assertTrue($this->plugin->is_empty($this->assign->get_user_grade((int)$this->student->id, false)));
    }
}
