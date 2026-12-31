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

namespace assignfeedback_quickclip\privacy;

use context_module;
use context_user;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;
use mod_assign\privacy\useridlist;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the QuickClip privacy provider.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var context_module Assignment context. */
    protected $context;

    /** @var \assign Assignment. */
    protected $assign;

    /** @var \stdClass Grader. */
    protected $teacher;

    /** @var \stdClass[] Students. */
    protected $students = [];

    /** @var \stdClass[] Grades by student id. */
    protected $grades = [];

    /** @var \stdClass Personal snippet of the teacher. */
    protected $personal;

    /** @var \stdClass Assignment snippet written by the teacher. */
    protected $shared;

    /**
     * Creates an assignment with QuickClip feedback for two students.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', ['course' => $course->id, 'assignfeedback_quickclip_enabled' => 1]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($cm->id);
        $this->assign = new \assign($this->context, $cm, $course);

        $this->teacher = $dg->create_and_enrol($course, 'editingteacher');
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $this->personal = $generator->create_snippet(['contextid' => context_user::instance($this->teacher->id)->id,
            'title' => 'Base case missing']);
        $this->shared = $generator->create_snippet(['contextid' => $this->context->id, 'userid' => $this->teacher->id,
            'title' => 'Clear structure', 'category' => 'strength']);

        $this->setUser($this->teacher);
        $fs = get_file_storage();
        foreach (['Lena', 'Tom'] as $name) {
            $student = $dg->create_and_enrol($course, 'student', ['firstname' => $name]);
            $grade = $this->assign->get_user_grade((int)$student->id, true);
            $DB->insert_record('assignfeedback_quickclip_grade', [
                'assignment' => $module->id,
                'grade' => $grade->id,
                'renderedhtml' => "<p>Good work, $name.</p>",
                'renderedformat' => FORMAT_HTML,
                'snippetsjson' => json_encode([['id' => (int)$this->shared->id, 'category' => 'strength', 'delta' => null]]),
                'transcript' => 'Your recursion terminates correctly.',
                'audioduration' => 42,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
            $fs->create_file_from_string([
                'contextid' => $this->context->id,
                'component' => 'assignfeedback_quickclip',
                'filearea' => 'quickclip_audio',
                'itemid' => $grade->id,
                'filepath' => '/',
                'filename' => 'voice.ogg',
            ], 'OggS audio');
            $generator->create_usage([
                'assignment' => $module->id,
                'snippetid' => $this->shared->id,
                'userid' => $student->id,
                'graderid' => $this->teacher->id,
            ]);
            $this->students[$name] = $student;
            $this->grades[$student->id] = $grade;
        }
    }

    /**
     * Metadata lists the three tables, the files and AI subsystems and the transcription service.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('assignfeedback_quickclip'))->get_collection();
        $names = array_map(static fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing([
            'assignfeedback_quickclip_grade',
            'assignfeedback_quickclip_usage',
            'assignfeedback_quickclip_bank',
            'core_files',
            'core_ai',
            'transcription',
        ], $names);
    }

    /**
     * Student feedback is exported with its files.
     *
     * @return void
     */
    public function test_export_feedback_user_data(): void {
        $student = $this->students['Lena'];
        $grade = $this->grades[$student->id];
        $request = new assign_plugin_request_data($this->context, $this->assign, $grade, ['Attempt 1'], $student);
        provider::export_feedback_user_data($request);

        $writer = writer::with_context($this->context);
        $path = ['Attempt 1', get_string('privacy:path:feedback', 'assignfeedback_quickclip')];
        $data = $writer->get_data($path);
        $this->assertStringContainsString('Good work, Lena.', $data->note);
        $this->assertSame('Your recursion terminates correctly.', $data->transcript);
        $this->assertSame('0:42', $data->audioduration);
        $this->assertSame([get_string('categorystrength', 'assignfeedback_quickclip')], $data->categories);
        $this->assertArrayHasKey('voice.ogg', $writer->get_files($path));
    }

    /**
     * An export does not show the student a transcript that no grader has checked.
     *
     * @return void
     */
    public function test_export_leaves_out_draft(): void {
        global $DB;

        $student = $this->students['Lena'];
        $grade = $this->grades[$student->id];
        $DB->set_field('assignfeedback_quickclip_grade', 'transcriptdraft', 1, ['grade' => $grade->id]);
        $request = new assign_plugin_request_data($this->context, $this->assign, $grade, ['Attempt 1'], $student);
        provider::export_feedback_user_data($request);
        $data = writer::with_context($this->context)->get_data(
            ['Attempt 1', get_string('privacy:path:feedback', 'assignfeedback_quickclip')]
        );
        $this->assertSame('', $data->transcript);
        $this->assertSame(get_string('yes'), $data->transcriptdraft);
    }

    /**
     * Deleting one grade removes its feedback, files and usage only.
     *
     * @return void
     */
    public function test_delete_feedback_for_grade(): void {
        global $DB;

        $lena = $this->students['Lena'];
        $tom = $this->students['Tom'];
        $request = new assign_plugin_request_data($this->context, $this->assign, $this->grades[$lena->id], [], $lena);
        provider::delete_feedback_for_grade($request);

        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_grade', ['grade' => $this->grades[$lena->id]->id]));
        $this->assertTrue($DB->record_exists('assignfeedback_quickclip_grade', ['grade' => $this->grades[$tom->id]->id]));
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_usage', ['userid' => $lena->id]));
        $this->assertTrue($DB->record_exists('assignfeedback_quickclip_usage', ['userid' => $tom->id]));
        $fs = get_file_storage();
        $this->assertTrue($fs->is_area_empty(
            $this->context->id,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $this->grades[$lena->id]->id
        ));
        $this->assertFalse($fs->is_area_empty(
            $this->context->id,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $this->grades[$tom->id]->id
        ));
    }

    /**
     * Deleting several grades and a whole assignment.
     *
     * @return void
     */
    public function test_delete_feedback_for_grades_and_context(): void {
        global $DB;

        $lena = $this->students['Lena'];
        $request = new assign_plugin_request_data($this->context, $this->assign);
        $request->set_userids([$lena->id]);
        $request->populate_submissions_and_grades();
        provider::delete_feedback_for_grades($request);
        $this->assertSame(1, $DB->count_records('assignfeedback_quickclip_grade'));
        $this->assertSame(1, $DB->count_records('assignfeedback_quickclip_usage'));

        provider::delete_feedback_for_context(new assign_plugin_request_data($this->context, $this->assign));
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_grade'));
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_usage'));
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'assignfeedback_quickclip', 'quickclip_audio'));
    }

    /**
     * A grader's contexts, users and students are found.
     *
     * @return void
     */
    public function test_contexts_and_users(): void {
        $userctx = context_user::instance($this->teacher->id);
        $contexts = provider::get_contexts_for_userid((int)$this->teacher->id)->get_contextids();
        $this->assertEqualsCanonicalizing([(int)$userctx->id, (int)$this->context->id], array_map('intval', $contexts));

        $userlist = new userlist($this->context, 'assignfeedback_quickclip');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int)$this->teacher->id], array_map('intval', $userlist->get_userids()));

        $useridlist = new useridlist((int)$this->teacher->id, (int)$this->assign->get_instance()->id);
        provider::get_student_user_ids($useridlist);
        $ids = array_map(static fn($row) => (int)$row->id, $useridlist->get_userids());
        $this->assertEqualsCanonicalizing([(int)$this->students['Lena']->id, (int)$this->students['Tom']->id], $ids);
    }

    /**
     * A grader's snippets and insertions are exported.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $userctx = context_user::instance($this->teacher->id);
        $this->export_context_data_for_user((int)$this->teacher->id, $userctx, 'assignfeedback_quickclip');
        $this->export_context_data_for_user((int)$this->teacher->id, $this->context, 'assignfeedback_quickclip');

        $base = get_string('pluginname', 'assignfeedback_quickclip');
        $snippetspath = [$base, get_string('privacy:path:snippets', 'assignfeedback_quickclip')];
        $personal = writer::with_context($userctx)->get_data($snippetspath);
        $this->assertSame('Base case missing', $personal->snippets[0]->title);

        $usagepath = [$base, get_string('privacy:path:usage', 'assignfeedback_quickclip')];
        $usage = writer::with_context($this->context)->get_data($usagepath);
        $this->assertCount(2, $usage->inserted);
        $this->assertSame('Clear structure', $usage->inserted[0]->snippet);
    }

    /**
     * A grader's deletion removes personal snippets and the authorship of shared data.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        $userctx = context_user::instance($this->teacher->id);
        $contextlist = new approved_contextlist(
            $this->teacher,
            'assignfeedback_quickclip',
            [$userctx->id, $this->context->id]
        );
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $this->personal->id]));
        $shared = $DB->get_record('assignfeedback_quickclip_bank', ['id' => $this->shared->id]);
        $this->assertSame(0, (int)$shared->userid);
        $this->assertSame(0, (int)$shared->usermodified);
        $this->assertSame(0, $DB->count_records('assignfeedback_quickclip_usage', ['graderid' => $this->teacher->id]));
        $this->assertSame(2, $DB->count_records('assignfeedback_quickclip_usage'));
    }

    /**
     * Deleting users and whole contexts on the grader side.
     *
     * @return void
     */
    public function test_delete_data_for_users_and_context(): void {
        global $DB;

        $userlist = new approved_userlist($this->context, 'assignfeedback_quickclip', [$this->teacher->id]);
        provider::delete_data_for_users($userlist);
        $this->assertSame(0, (int)$DB->get_field('assignfeedback_quickclip_bank', 'userid', ['id' => $this->shared->id]));
        $this->assertTrue($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $this->personal->id]));

        provider::delete_data_for_all_users_in_context(context_user::instance($this->teacher->id));
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $this->personal->id]));
        $this->assertTrue($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $this->shared->id]));
    }

    /**
     * The export of a grader holds whole titles, also with a "<".
     *
     * @return void
     */
    public function test_export_titles_with_signs(): void {
        global $DB;

        $DB->set_field('assignfeedback_quickclip_bank', 'title', 'p<0.05 & more', []);
        $userctx = context_user::instance($this->teacher->id);
        foreach ([$userctx, $this->context] as $context) {
            $this->export_context_data_for_user((int)$this->teacher->id, $context, 'assignfeedback_quickclip');
        }
        // The export is shown as a web page, so titles are HTML.
        $base = get_string('pluginname', 'assignfeedback_quickclip');
        $snippets = [$base, get_string('privacy:path:snippets', 'assignfeedback_quickclip')];
        $usage = [$base, get_string('privacy:path:usage', 'assignfeedback_quickclip')];
        $title = 'p&lt;0.05 &amp; more';
        $this->assertSame($title, writer::with_context($userctx)->get_data($snippets)->snippets[0]->title);
        $this->assertSame($title, writer::with_context($this->context)->get_data($snippets)->snippets[0]->title);
        $this->assertSame($title, writer::with_context($this->context)->get_data($usage)->inserted[0]->snippet);
    }
}
