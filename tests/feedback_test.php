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

use assignfeedback_quickclip\event\feedback_saved;
use context_module;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assign_feedback_quickclip::class)]
/**
 * Tests for saving QuickClip feedback and removing an assignment.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assign_feedback_quickclip
 */
final class feedback_test extends \advanced_testcase {
    /** @var \assign Assignment. */
    protected $assign;

    /** @var \assign_feedback_quickclip Plugin. */
    protected $plugin;

    /** @var \stdClass Grader. */
    protected $teacher;

    /** @var \stdClass Student. */
    protected $student;

    /** @var \stdClass Assignment snippet. */
    protected $snippet;

    /**
     * Creates an assignment with QuickClip enabled and one snippet.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('analytics', 1, 'assignfeedback_quickclip');

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', ['course' => $course->id, 'assignfeedback_quickclip_enabled' => 1]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $context = context_module::instance($cm->id);
        $this->assign = new \assign($context, $cm, $course);
        $this->plugin = $this->assign->get_feedback_plugin_by_type('quickclip');

        $this->teacher = $dg->create_and_enrol($course, 'editingteacher');
        $this->student = $dg->create_and_enrol($course, 'student');
        $this->snippet = $dg->get_plugin_generator('assignfeedback_quickclip')->create_snippet([
            'contextid' => $context->id,
            'category' => 'critical',
            'pointdelta' => -2,
        ]);
        $this->setUser($this->teacher);
    }

    /**
     * Builds a silent 8 kHz mono 16-bit WAV file.
     *
     * @param int $seconds Length.
     * @return string
     */
    protected static function wav(int $seconds): string {
        $samples = str_repeat("\0\0", 8000 * $seconds);
        $fmt = 'fmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16);
        $data = 'data' . pack('V', strlen($samples)) . $samples;
        return 'RIFF' . pack('V', 4 + strlen($fmt) + strlen($data)) . 'WAVE' . $fmt . $data;
    }

    /**
     * Builds grading form data.
     *
     * @param array $snippets Snippet references.
     * @param int $audioduration Reported voice note length.
     * @return \stdClass
     */
    protected function form_data(array $snippets, int $audioduration = 0): \stdClass {
        return (object)[
            'assignfeedbackquickclip_editor' => ['text' => '<p>Check the base case.</p>', 'format' => FORMAT_HTML],
            'assignfeedbackquickclip_transcript' => 'Check the base case.',
            'assignfeedbackquickclip_payload' => json_encode(['snippets' => $snippets, 'audioduration' => $audioduration]),
        ];
    }

    /**
     * Saving freezes snippet data, records usage and fires an event.
     *
     * @return void
     */
    public function test_save(): void {
        global $DB;

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $context = $this->assign->get_context();
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => $grade->id,
            'filepath' => '/',
            'filename' => 'note.wav',
        ], self::wav(14));

        $sink = $this->redirectEvents();
        $this->assertTrue($this->plugin->save($grade, $this->form_data([
            ['id' => (int)$this->snippet->id, 'category' => 'strength', 'delta' => 5],
        ], 80)));
        $events = array_values(array_filter($sink->get_events(), static fn($event) => $event instanceof feedback_saved));
        $sink->close();

        $feedback = $this->plugin->get_feedback((int)$grade->id);
        $this->assertSame('<p>Check the base case.</p>', $feedback->renderedhtml);
        $this->assertSame('Check the base case.', $feedback->transcript);
        $this->assertSame(14, (int)$feedback->audioduration);
        $this->assertEquals(
            [['id' => (int)$this->snippet->id, 'category' => 'critical', 'delta' => -2]],
            json_decode($feedback->snippetsjson, true)
        );

        $usage = $DB->get_records('assignfeedback_quickclip_usage', ['assignment' => $this->assign->get_instance()->id]);
        $this->assertCount(1, $usage);
        $this->assertSame((int)$this->teacher->id, (int)reset($usage)->graderid);

        $this->assertCount(1, $events);
        $this->assertSame((int)$this->student->id, (int)$events[0]->relateduserid);
        $this->assertSame(1, $events[0]->other['snippets']);
        $this->assertSame(1, $events[0]->other['voice']);
        $this->assertSame((int)$feedback->id, (int)$events[0]->objectid);

        $this->assertTrue($this->plugin->save($grade, $this->form_data([])));
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_usage'));
        $this->assertSame(1, $DB->count_records('assignfeedback_quickclip_grade'));
    }

    /**
     * No usage is recorded while class insights are off.
     *
     * @return void
     */
    public function test_save_without_analytics(): void {
        global $DB;

        set_config('analytics', 0, 'assignfeedback_quickclip');
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $this->plugin->save($grade, $this->form_data([['id' => (int)$this->snippet->id]]));
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_usage'));
        $this->assertFalse($this->plugin->is_empty($grade));
    }

    /**
     * A course reset removes feedback and usage. The snippets go with the assignment.
     *
     * @return void
     */
    public function test_delete_instance(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $this->plugin->save($grade, $this->form_data([['id' => (int)$this->snippet->id]]));
        $courseid = (int)$this->assign->get_course()->id;
        $context = $this->assign->get_context();
        $this->setAdminUser();
        reset_course_userdata((object)['id' => $courseid, 'courseid' => $courseid, 'reset_assign_submissions' => 1]);

        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_grade'));
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_usage'));
        $this->assertCount(1, bank\snippet_manager::get_context_snippets((int)$context->id));

        // The function course_delete_module() is deprecated since Moodle 5.2.
        $actions = \core_courseformat\formatactions::cm($courseid);
        method_exists($actions, 'delete')
            ? $actions->delete((int)$context->instanceid)
            : course_delete_module($context->instanceid);
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $this->snippet->id]));
        $this->assertSame([], bank\snippet_manager::get_context_snippets((int)$context->id));
    }

    /**
     * Deleting a course removes the snippets of the course and of its assignments, but not personal ones.
     *
     * @return void
     */
    public function test_delete_course(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('assignfeedback_quickclip');
        $generator->create_snippet(['contextid' => $this->assign->get_course_context()->id, 'scope' => 'course']);
        $personal = $generator->create_snippet([
            'contextid' => \context_user::instance($this->teacher->id)->id,
            'scope' => 'user',
            'userid' => $this->teacher->id,
        ]);
        delete_course($this->assign->get_course(), false);
        $this->assertSame([(int)$personal->id], array_map('intval', $DB->get_fieldset('assignfeedback_quickclip_bank', 'id')));
    }

    /**
     * With separate groups a voice note is not sent to a grader of another group.
     *
     * @return void
     */
    public function test_pluginfile_separate_groups(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/mod/assign/feedback/quickclip/lib.php');

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $context = $this->assign->get_context();
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => $grade->id,
            'filepath' => '/',
            'filename' => 'note.wav',
        ], self::wav(1));
        $courseid = (int)$this->assign->get_course()->id;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $context->instanceid]);
        rebuild_course_cache($courseid, true);
        [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid, 'assign');

        $dg = $this->getDataGenerator();
        $tutor = $dg->create_and_enrol($course, 'teacher');
        $dg->create_group_member(['groupid' => $dg->create_group(['courseid' => $courseid])->id, 'userid' => $tutor->id]);
        $this->setUser($tutor);
        // On MySQL the welcome mail of the enrolment is sent at once and has set up the theme of the page.
        $PAGE = new \moodle_page();
        $this->assertFalse(assignfeedback_quickclip_pluginfile(
            $course,
            $cm,
            $context,
            'quickclip_audio',
            [(string)$grade->id, 'note.wav'],
            false,
            ['dontdie' => true]
        ));
    }

    /**
     * The grading fields are accepted by mod_assign_save_grade.
     *
     * @return void
     */
    public function test_get_external_parameters(): void {
        $params = $this->plugin->get_external_parameters();
        $this->assertSame([
            'assignfeedbackquickclip_editor',
            'assignfeedbackquickclip_transcript',
            'assignfeedbackquickclip_payload',
            'assignfeedbackquickclip_audio_filemanager',
            'assignfeedbackquickclip_clips_filemanager',
        ], array_keys($params));
    }

    /**
     * Stores a file as voice note of a grade, or puts it into a new draft area of the current user.
     *
     * @param string $content Content of the recording.
     * @param int $gradeid Grade, 0 for a draft area.
     * @param string $name File name.
     * @return int Item id of the area.
     */
    protected function add_note(string $content, int $gradeid = 0, string $name = 'note.wav'): int {
        global $USER;

        $itemid = $gradeid ?: file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => $gradeid ? $this->assign->get_context()->id : \context_user::instance($USER->id)->id,
            'component' => $gradeid ? 'assignfeedback_quickclip' : 'user',
            'filearea' => $gradeid ? 'quickclip_audio' : 'draft',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $name,
        ], $content);
        return $itemid;
    }

    /**
     * Names of the voice notes of a grade.
     *
     * @param int $gradeid Grade.
     * @return string[]
     */
    protected function notes(int $gradeid): array {
        $files = get_file_storage()->get_area_files(
            $this->assign->get_context()->id,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $gradeid,
            'filename',
            false
        );
        return array_values(array_map(static fn($file) => $file->get_filename(), $files));
    }

    /**
     * A shorter limit of the site counts for new recordings. Correcting a typing error does not remove an older one.
     *
     * @return void
     */
    public function test_shorter_limit_keeps_saved_note(): void {
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        set_config('maxduration', 30, 'assignfeedback_quickclip');
        $data = $this->form_data([]);
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(20));
        $this->plugin->save($grade, $data);
        $this->assertSame(['note.wav'], $this->notes((int)$grade->id));

        set_config('maxduration', 10, 'assignfeedback_quickclip');
        $draftid = 0;
        file_prepare_draft_area(
            $draftid,
            $this->assign->get_context()->id,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $grade->id
        );
        $data = $this->form_data([]);
        $data->assignfeedbackquickclip_editor['text'] = '<p>Check the base case first.</p>';
        $data->assignfeedbackquickclip_audio_filemanager = $draftid;
        $this->plugin->save($grade, $data);
        $this->assertSame(['note.wav'], $this->notes((int)$grade->id));
        $this->assertSame(20, (int)$this->plugin->get_feedback((int)$grade->id)->audioduration);

        // A new recording of the same length is refused.
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(21), 0, 'second.wav');
        $this->plugin->save($grade, $data);
        $this->assertSame([], $this->notes((int)$grade->id));
        $this->assertSame(0, (int)$this->plugin->get_feedback((int)$grade->id)->audioduration);
    }

    /**
     * An automatic transcript that nobody has checked goes with its recording.
     *
     * @return void
     */
    public function test_replaced_note_drops_automatic_transcript(): void {
        global $DB;

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $data = $this->form_data([]);
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(5));
        $data->assignfeedbackquickclip_transcript = '';
        $this->plugin->save($grade, $data);
        $draft = ['transcript' => 'Great work.', 'transcriptdraft' => 1];
        $id = $this->plugin->get_feedback((int)$grade->id)->id;
        $DB->update_record('assignfeedback_quickclip_grade', ['id' => $id] + $draft);

        // The form still holds the text about the first recording.
        $this->plugin = $this->assign->get_feedback_plugin_by_type('quickclip');
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(6), 0, 'new.wav');
        $data->assignfeedbackquickclip_transcript = $draft['transcript'];
        $this->plugin->save($grade, $data);
        $feedback = $DB->get_record('assignfeedback_quickclip_grade', ['id' => $id]);
        $this->assertSame('', (string)$feedback->transcript);
        $this->assertSame(0, (int)$feedback->transcriptdraft);

        // A text the grader has written for the new recording is kept.
        $DB->update_record('assignfeedback_quickclip_grade', ['id' => $id] + $draft);
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(7), 0, 'newer.wav');
        $data->assignfeedbackquickclip_transcript = 'Please look at p<0.05 again.';
        $this->plugin->save($grade, $data);
        $this->assertSame(
            'Please look at p<0.05 again.',
            $DB->get_field('assignfeedback_quickclip_grade', 'transcript', ['id' => $id])
        );
    }

    /**
     * Personal snippets of a deleted person and those of a deleted course category do not stay behind.
     *
     * @return void
     */
    public function test_delete_snippets_without_owner(): void {
        global $DB;

        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $category = $dg->create_category();
        $leaver = $dg->create_user();
        $gone = [\context_coursecat::instance($category->id), \context_user::instance($leaver->id)];
        foreach ($gone as $context) {
            $generator->create_snippet(['contextid' => $context->id]);
        }
        $kept = $generator->create_snippet(['contextid' => \context_user::instance($this->teacher->id)->id]);
        $category->delete_full(false);
        delete_user($leaver);
        // Moodle removes the context of a deleted person with a nightly task.
        \context_helper::cleanup_instances();

        delete_course($this->assign->get_course(), false);
        $this->assertSame([(int)$kept->id], array_map('intval', $DB->get_fieldset('assignfeedback_quickclip_bank', 'id')));
    }

    /**
     * The limits of the course and of the site also count when the page of the grader does not check them.
     *
     * @return void
     */
    public function test_limits_on_save(): void {
        global $DB, $USER;

        set_config('maxclips', 2, 'assignfeedback_quickclip');
        $DB->set_field('course', 'maxbytes', 100 * 1024, ['id' => $this->assign->get_course()->id]);
        $this->assign = new \assign($this->assign->get_context(), null, null);
        $this->plugin = $this->assign->get_feedback_plugin_by_type('quickclip');
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);

        $clips = file_get_unused_draft_itemid();
        foreach (['a.png' => 10, 'b.png' => 200 * 1024, 'c.png' => 10, 'd.png' => 10] as $name => $size) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $clips,
                'filepath' => '/',
                'filename' => $name,
            ], str_repeat($name[0], $size));
        }
        $data = $this->form_data([]);
        $data->assignfeedbackquickclip_audio_filemanager = $this->add_note(self::wav(10));
        $data->assignfeedbackquickclip_clips_filemanager = $clips;
        $this->plugin->save($grade, $data);

        $this->assertSame([], $this->notes((int)$grade->id));
        $files = get_file_storage()->get_area_files(
            $this->assign->get_context()->id,
            'assignfeedback_quickclip',
            'quickclip_clips',
            $grade->id,
            'filename',
            false
        );
        $names = array_map(static fn($file) => $file->get_filename(), $files);
        $this->assertCount(2, $names);
        $this->assertNotContains('b.png', $names);
    }
}
