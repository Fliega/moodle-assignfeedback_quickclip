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

use context_module;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/feedback/quickclip/lib.php');

#[\PHPUnit\Framework\Attributes\CoversFunction('assignfeedback_quickclip_find_file')]
/**
 * Tests for who may open a voice note, and when.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::assignfeedback_quickclip_find_file
 */
final class pluginfile_test extends \advanced_testcase {
    /** @var string What the recording contains here. */
    private const SOUND = 'OggS recording for Lena';

    /** @var \stdClass Course. */
    protected $course;

    /** @var \stdClass Teacher. */
    protected $teacher;

    /** @var \stdClass Student with the voice note. */
    protected $lena;

    /** @var \stdClass Another student of the course. */
    protected $tom;

    /**
     * Creates the course and its people.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $this->course = $dg->create_course();
        $this->teacher = $dg->create_and_enrol($this->course, 'editingteacher');
        $this->lena = $dg->create_and_enrol($this->course, 'student', ['firstname' => 'Lena']);
        $this->tom = $dg->create_and_enrol($this->course, 'student', ['firstname' => 'Tom']);
    }

    /**
     * Creates an assignment and grades Lena with a voice note.
     *
     * @param array $settings Settings of the assignment.
     * @return array{\assign, \stdClass} Assignment and grade.
     */
    protected function graded(array $settings = []): array {
        $module = $this->getDataGenerator()->create_module('assign', $settings + [
            'course' => $this->course->id,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $assign = new \assign(context_module::instance($cm->id), $cm, $this->course);
        $this->setUser($this->teacher);
        $grade = $assign->get_user_grade((int)$this->lena->id, true);
        $grade->grade = 62;
        $assign->update_grade($grade);
        get_file_storage()->create_file_from_string([
            'contextid' => $assign->get_context()->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => $grade->id,
            'filepath' => '/',
            'filename' => 'note.ogg',
        ], self::SOUND);
        return [$assign, $grade];
    }

    /**
     * Opens the address of the voice note.
     *
     * @param \stdClass $user Who opens it.
     * @param \assign $assign Assignment in the address.
     * @param int $gradeid Grade in the address.
     * @param string $area File area in the address.
     * @return string What the file holds, empty when the file is refused.
     */
    protected function open(\stdClass $user, \assign $assign, int $gradeid, string $area = 'quickclip_audio'): string {
        global $PAGE;

        $this->setUser($user);
        $PAGE = new \moodle_page();
        [$course, $cm] = get_course_and_cm_from_cmid($assign->get_course_module()->id, 'assign');
        $args = [(string)$gradeid, 'note.ogg'];
        $file = assignfeedback_quickclip_find_file($course, $cm, $assign->get_context(), $area, $args);
        return $file ? $file->get_content() : '';
    }

    /**
     * The student and the teacher hear the note, another student does not.
     *
     * @return void
     */
    public function test_own_note_only(): void {
        [$assign, $grade] = $this->graded();
        $this->assertSame(self::SOUND, $this->open($this->lena, $assign, (int)$grade->id));
        $this->assertSame(self::SOUND, $this->open($this->teacher, $assign, (int)$grade->id));
        $this->assertSame('', $this->open($this->tom, $assign, (int)$grade->id));
        $this->assertSame('', $this->open($this->lena, $assign, (int)$grade->id, 'somethingelse'));
    }

    /**
     * People who are not in the course are sent away, also when guests may enter the site.
     *
     * @return void
     */
    public function test_outsiders(): void {
        [$assign, $grade] = $this->graded();
        $this->assert_sent_away($this->getDataGenerator()->create_user(), $assign, $grade);
        $this->assert_sent_away(guest_user(), $assign, $grade);
    }

    /**
     * Checks that Moodle sends somebody to another page, which is an exception in tests.
     *
     * @param \stdClass $user Who opens the voice note.
     * @param \assign $assign Assignment.
     * @param \stdClass $grade Grade.
     * @return void
     */
    protected function assert_sent_away(\stdClass $user, \assign $assign, \stdClass $grade): void {
        try {
            $this->open($user, $assign, (int)$grade->id);
            $this->fail('The voice note was open to ' . $user->username . '.');
        } catch (\moodle_exception $e) {
            $this->assertContains($e->errorcode, ['requireloginerror', 'redirecterrordetected']);
        }
    }

    /**
     * The number of a grade does not open the note through another assignment.
     *
     * @return void
     */
    public function test_grade_of_another_assignment(): void {
        [, $grade] = $this->graded(['name' => 'Essay']);
        [$other] = $this->graded(['name' => 'Report']);
        $this->assertSame('', $this->open($this->teacher, $other, (int)$grade->id));
        $this->assertSame('', $this->open($this->lena, $other, (int)$grade->id));
    }

    /**
     * With marking workflow the note waits for the release, and is closed again when the release is taken back.
     *
     * @return void
     */
    public function test_marking_workflow(): void {
        [$assign, $grade] = $this->graded(['markingworkflow' => 1]);
        $this->assertSame('', $this->open($this->lena, $assign, (int)$grade->id));

        $flags = $assign->get_user_flags((int)$this->lena->id, true);
        foreach (
            [
                ASSIGN_MARKING_WORKFLOW_STATE_READYFORRELEASE => '',
                ASSIGN_MARKING_WORKFLOW_STATE_RELEASED => self::SOUND,
                ASSIGN_MARKING_WORKFLOW_STATE_INREVIEW => '',
            ] as $state => $expected
        ) {
            $flags->workflowstate = $state;
            $assign->update_user_flags($flags);
            $this->assertSame($expected, $this->open($this->lena, $assign, (int)$grade->id), $state);
            $this->assertSame(self::SOUND, $this->open($this->teacher, $assign, (int)$grade->id), $state);
        }
    }

    /**
     * A mark hidden in the gradebook hides the feedback on the page of the assignment, and the file with it.
     *
     * @return void
     */
    public function test_hidden_grade(): void {
        [$assign, $grade] = $this->graded();
        $item = \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $assign->get_instance()->id,
        ]);

        $item->set_hidden(1);
        $this->assertSame('', $this->open($this->lena, $assign, (int)$grade->id));
        $this->assertSame(self::SOUND, $this->open($this->teacher, $assign, (int)$grade->id));

        // Hidden until a date in the future, then until one in the past.
        $item->set_hidden(time() + HOURSECS);
        $this->assertSame('', $this->open($this->lena, $assign, (int)$grade->id));
        $item->set_hidden(time() - HOURSECS);
        $this->assertSame(self::SOUND, $this->open($this->lena, $assign, (int)$grade->id));

        // Only the mark of Lena is hidden.
        $item->set_hidden(0);
        $mark = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->lena->id]);
        $mark->set_hidden(1);
        $this->assertSame('', $this->open($this->lena, $assign, (int)$grade->id));
        $mark->set_hidden(0);
        $this->assertSame(self::SOUND, $this->open($this->lena, $assign, (int)$grade->id));
    }

    /**
     * An assignment without a mark has nothing in the gradebook that could be hidden.
     *
     * @return void
     */
    public function test_assignment_without_grade(): void {
        [$assign, $grade] = $this->graded(['grade' => GRADE_TYPE_NONE]);
        $this->assertSame(self::SOUND, $this->open($this->lena, $assign, (int)$grade->id));
    }

    /**
     * An activity hidden from students keeps its files to the teachers.
     *
     * @return void
     */
    public function test_hidden_activity(): void {
        [$assign, $grade] = $this->graded();
        set_coursemodule_visible($assign->get_course_module()->id, 0);
        $this->assertSame(self::SOUND, $this->open($this->teacher, $assign, (int)$grade->id));
        $this->assert_sent_away($this->lena, $assign, $grade);
    }
}
