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

namespace assignfeedback_quickclip\output;

use assignfeedback_quickclip\bank\snippet_manager;
use context_module;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(grader_drawer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(student_feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mobile::class)]
/**
 * Tests for the grading drawer, the student feedback card and the Moodle app template.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\output\grader_drawer
 * @covers     \assignfeedback_quickclip\output\student_feedback
 * @covers     \assignfeedback_quickclip\output\mobile
 */
final class output_test extends \advanced_testcase {
    /** @var string One pixel PNG image, base64 encoded. */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** @var \assign Assignment. */
    protected $assign;

    /** @var \assign_feedback_quickclip Plugin. */
    protected $plugin;

    /** @var \stdClass Grader. */
    protected $teacher;

    /** @var \stdClass Student. */
    protected $student;

    /**
     * Creates an assignment with QuickClip enabled.
     *
     * @return void
     */
    protected function setUp(): void {
        global $PAGE;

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
        $this->student = $dg->create_and_enrol($course, 'student', ['firstname' => 'Sophie', 'lastname' => 'Wagner']);
        $this->setUser($this->teacher);
        $PAGE->set_url(new \moodle_url('/mod/assign/view.php', ['id' => $cm->id]));
        $PAGE->set_context($context);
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
     * The drawer offers the tabs, limits and switches of the assignment.
     *
     * @return void
     */
    public function test_grader_drawer(): void {
        global $PAGE;

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $drawer = new grader_drawer($this->plugin, $this->assign, (int)$this->student->id, (int)$grade->id);
        $output = $PAGE->get_renderer('core');
        $data = $drawer->export_for_template($output);

        $this->assertSame($drawer->get_id(), $data['id']);
        $this->assertSame((int)$this->assign->get_course_module()->id, $data['cmid']);
        $this->assertSame('card', $data['destination']);
        $this->assertTrue($data['voice']);
        $this->assertTrue($data['clips']);
        $this->assertFalse($data['deltas']);
        $this->assertTrue($data['analytics']);
        $this->assertGreaterThan(0, $data['uploadrepoid']);
        $this->assertSame('1:30', $data['maxdurationlabel']);
        $this->assertFalse($data['hascriteria']);
        $this->assertCount(4, $data['categories']);

        $html = $output->render($drawer);
        $this->assertStringContainsString('data-region="qclip-drawer"', $html);
        $this->assertStringContainsString('data-pane="pulse"', $html);

        set_config('analytics', 0, 'assignfeedback_quickclip');
        set_config('allowvoice', 0, 'assignfeedback_quickclip');
        $data = $drawer->export_for_template($output);
        $this->assertFalse($data['analytics']);
        $this->assertFalse($data['voice']);
        $this->assertTrue($data['media']);
    }

    /**
     * Rubric criteria are listed in order and named in plain text.
     *
     * @return void
     */
    public function test_rubric_criteria(): void {
        global $PAGE;

        $context = $this->assign->get_context();
        $this->assertSame([], snippet_manager::get_criteria($context));

        $this->getDataGenerator()->get_plugin_generator('gradingform_rubric')
            ->get_test_rubric($context, 'mod_assign', 'submissions');
        $criteria = snippet_manager::get_criteria($context);
        $this->assertSame(['Spelling is important', 'Pictures'], array_values($criteria));
        $this->assertSame('Pictures', snippet_manager::get_criterion_name($context, array_keys($criteria)[1]));

        $drawer = new grader_drawer($this->plugin, $this->assign, (int)$this->student->id, 0);
        $data = $drawer->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['hascriteria']);
        $this->assertSame('Spelling is important', $data['criteria'][0]['name']);
    }

    /**
     * The student card shows pills, note, voice note with speeds and transcript, and screen clips.
     *
     * @return void
     */
    public function test_student_feedback(): void {
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $this->assertSame('', $this->plugin->view($grade));

        $context = $this->assign->get_context();
        $fs = get_file_storage();
        $files = [
            'quickclip_audio' => ['note.wav', self::wav(3)],
            'quickclip_clips' => ['clip.png', base64_decode(self::PNG)],
        ];
        foreach ($files as $area => [$name, $content]) {
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'assignfeedback_quickclip',
                'filearea' => $area,
                'itemid' => $grade->id,
                'filepath' => '/',
                'filename' => $name,
            ], $content);
        }
        $snippet = $this->getDataGenerator()->get_plugin_generator('assignfeedback_quickclip')->create_snippet([
            'contextid' => $context->id,
            'category' => 'strength',
        ]);
        $this->plugin->save($grade, (object)[
            'assignfeedbackquickclip_editor' => ['text' => '<p>Sophie, the base case is clean.</p>', 'format' => FORMAT_HTML],
            'assignfeedbackquickclip_transcript' => 'Nice work on the insert method.',
            'assignfeedbackquickclip_payload' => json_encode([
                'snippets' => [['id' => (int)$snippet->id, 'category' => 'strength', 'delta' => null]],
                'audioduration' => 3,
            ]),
        ]);

        $html = $this->plugin->view($grade);
        $this->assertStringContainsString('qclip-pill-strength', $html);
        $this->assertStringContainsString('Sophie, the base case is clean.', $html);
        $this->assertStringContainsString('0:03', $html);
        $this->assertStringContainsString('data-speed="1.25"', $html);
        $this->assertStringContainsString('Nice work on the insert method.', $html);
        $this->assertStringContainsString('/quickclip_audio/' . $grade->id . '/note.wav', $html);
        $this->assertStringContainsString('/quickclip_clips/' . $grade->id . '/clip.png', $html);
    }

    /**
     * Note and transcript are exposed as text fields for the app and web services.
     *
     * @return void
     */
    public function test_editor_fields(): void {
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $this->assertSame(['quickclip', 'transcript'], array_keys($this->plugin->get_editor_fields()));
        $this->assertSame('', $this->plugin->get_editor_text('quickclip', $grade->id));

        $this->plugin->save($grade, (object)[
            'assignfeedbackquickclip_editor' => ['text' => '<p>Good structure.</p>', 'format' => FORMAT_HTML],
            'assignfeedbackquickclip_transcript' => 'Good structure overall.',
            'assignfeedbackquickclip_payload' => '{}',
        ]);
        $this->assertSame('<p>Good structure.</p>', $this->plugin->get_editor_text('quickclip', $grade->id));
        $this->assertSame((int)FORMAT_HTML, $this->plugin->get_editor_format('quickclip', $grade->id));
        $this->assertSame('Good structure overall.', $this->plugin->get_editor_text('transcript', $grade->id));
        $this->assertSame((int)FORMAT_PLAIN, (int)$this->plugin->get_editor_format('transcript', $grade->id));
        $this->assertSame('', $this->plugin->get_editor_text('unknown', $grade->id));
    }

    /**
     * An automatic transcript reaches the student only after a grader has saved it, also without a change.
     *
     * @return void
     */
    public function test_transcript_draft_is_hidden(): void {
        global $DB;

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $form = (object)[
            'assignfeedbackquickclip_editor' => ['text' => '<p>Good structure.</p>', 'format' => FORMAT_HTML],
            'assignfeedbackquickclip_payload' => '{}',
        ];
        $this->plugin->save($grade, $form);
        $DB->set_field('assignfeedback_quickclip_grade', 'transcript', 'Misheard words.', ['grade' => $grade->id]);
        $DB->set_field('assignfeedback_quickclip_grade', 'transcriptdraft', 1, ['grade' => $grade->id]);

        $this->assertStringNotContainsString('Misheard words.', $this->plugin->view($grade));
        $this->assertSame('', $this->plugin->get_editor_text('transcript', $grade->id));

        // Saving without the transcript field, as a web service may do, confirms nothing.
        $this->plugin->save($grade, $form);
        $this->assertSame('', $this->plugin->get_editor_text('transcript', $grade->id));

        $form->assignfeedbackquickclip_transcript = 'Misheard words.';
        $this->assertTrue($this->plugin->is_feedback_modified($grade, $form));
        $this->plugin->save($grade, $form);
        $this->assertFalse($this->plugin->is_feedback_modified($grade, $form));
        $this->assertSame('Misheard words.', $this->plugin->get_editor_text('transcript', $grade->id));
        $this->assertStringContainsString('Misheard words.', $this->plugin->view($grade));
    }

    /**
     * The grading form shows the draft to the grader and says that it is one.
     *
     * @return void
     */
    public function test_form_marks_draft(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/formslib.php');

        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $label = get_string('transcriptdraft', 'assignfeedback_quickclip');
        $this->plugin->save($grade, (object)['assignfeedbackquickclip_payload' => '{}']);
        foreach ([0, 1] as $draft) {
            $DB->set_field('assignfeedback_quickclip_grade', 'transcript', 'Some words.', ['grade' => $grade->id]);
            $DB->set_field('assignfeedback_quickclip_grade', 'transcriptdraft', $draft, ['grade' => $grade->id]);
            $mform = new \MoodleQuickForm('grading', 'post', '');
            $data = new \stdClass();
            $this->plugin->get_form_elements_for_user($grade, $mform, $data, (int)$this->student->id);
            $this->assertSame('Some words.', $data->assignfeedbackquickclip_transcript);
            $shown = $mform->getElement('assignfeedbackquickclip_transcript')->getLabel();
            $this->assertSame((bool)$draft, $shown === $label);
        }
    }

    /**
     * The app template binds the plugin data of the submission status.
     *
     * @return void
     */
    public function test_mobile_feedback_view(): void {
        $result = mobile::mobile_feedback_view([]);
        $this->assertSame('main', $result['templates'][0]['id']);
        $this->assertStringContainsString('plugin.editorfields', $result['templates'][0]['html']);
        $this->assertStringContainsString('plugin.fileareas', $result['templates'][0]['html']);
        $this->assertStringContainsString('Transcript', $result['templates'][0]['html']);
    }
}
