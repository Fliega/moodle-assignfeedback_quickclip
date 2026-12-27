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

namespace assignfeedback_quickclip\external;

use assignfeedback_quickclip\bank\bank_mirror;
use context_module;
use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

#[\PHPUnit\Framework\Attributes\CoversClass(get_snippets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(save_snippet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delete_snippet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reorder_snippets::class)]
/**
 * Tests for the snippet web services.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\external\get_snippets
 * @covers     \assignfeedback_quickclip\external\save_snippet
 * @covers     \assignfeedback_quickclip\external\delete_snippet
 * @covers     \assignfeedback_quickclip\external\reorder_snippets
 */
final class snippets_test extends \externallib_advanced_testcase {
    /** @var \stdClass Course module. */
    protected $cm;

    /** @var context_module Assignment context. */
    protected $context;

    /** @var \stdClass Editing teacher. */
    protected $teacher;

    /** @var \stdClass Student. */
    protected $student;

    /**
     * Creates an assignment with QuickClip enabled.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        bank_mirror::reset();

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', [
            'course' => $course->id,
            'grade' => 20,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $this->cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($this->cm->id);
        $this->teacher = $dg->create_and_enrol($course, 'editingteacher');
        $this->student = $dg->create_and_enrol($course, 'student', ['firstname' => 'Hannah', 'lastname' => 'Becker']);
        $this->setUser($this->teacher);
    }

    /**
     * Calls a web service the way the AJAX layer does and returns the cleaned result.
     *
     * @param string $class Web service class.
     * @param array $args Arguments.
     * @return mixed
     */
    protected function call(string $class, array $args) {
        $result = $class::execute(...$args);
        return external_api::clean_returnvalue($class::execute_returns(), $result);
    }

    /**
     * A snippet can be created, listed with placeholders filled, changed and deleted.
     *
     * @return void
     */
    public function test_snippet_lifecycle(): void {
        $created = $this->call(save_snippet::class, [
            $this->cm->id, 0, 'user', 'Base case', '<p>{{firstname}}, check the base case.</p>', FORMAT_HTML, 'critical',
            -1.5, 3, null,
        ]);
        $this->assertSame('user', $created['scope']);
        $this->assertSame('critical', $created['category']);
        $this->assertEquals(-1.5, $created['pointdelta']);
        $this->assertSame(3, $created['hotkey']);
        $this->assertTrue($created['canedit']);
        $this->assertTrue($created['canmove']);

        $list = $this->call(get_snippets::class, [$this->cm->id, (int)$this->student->id]);
        $this->assertCount(1, $list['snippets']);
        $this->assertStringContainsString('Hannah, check the base case.', $list['snippets'][0]['text']);
        $this->assertStringContainsString('{{firstname}}', $list['snippets'][0]['body']);
        $this->assertSame('card', $list['destination']);
        $scopes = array_column($list['scopes'], null, 'scope');
        $this->assertTrue($scopes['user']['canmanage']);
        $this->assertTrue($scopes['assign']['canmanage']);
        $this->assertFalse($scopes['category']['canmanage']);
        $this->assertContains('criterion_name', $list['placeholders']);

        $updated = $this->call(save_snippet::class, [
            $this->cm->id, $created['id'], 'user', 'Base case missing', 'Check the base case.', FORMAT_PLAIN, 'improve',
            null, null, null,
        ]);
        $this->assertSame($created['id'], $updated['id']);
        $this->assertSame('Base case missing', $updated['title']);
        $this->assertNull($updated['pointdelta']);
        $this->assertNull($updated['hotkey']);

        $this->assertTrue($this->call(delete_snippet::class, [$this->cm->id, $created['id']])['deleted']);
        $this->assertCount(0, $this->call(get_snippets::class, [$this->cm->id, 0])['snippets']);
    }

    /**
     * A "<" in a title is text and stops neither the drawer nor saving.
     *
     * @return void
     */
    public function test_less_than_sign_in_texts(): void {
        $created = $this->call(save_snippet::class, [
            $this->cm->id, 0, 'user', 'p<0.05 is <b>not</b> n<30', 'Check x<y.', FORMAT_PLAIN, 'improve',
        ]);
        $this->assertSame('p<0.05 is not n<30', $created['title']);
        $list = $this->call(get_snippets::class, [$this->cm->id, 0]);
        $this->assertSame(['p<0.05 is not n<30'], array_column($list['snippets'], 'title'));

        // No tag is left when another one inside of it is removed.
        $created = $this->call(save_snippet::class, [
            $this->cm->id, 0, 'user', 'A <<b>img src=x>', 'Text', FORMAT_PLAIN, 'improve',
        ]);
        $this->assertSame('A', $created['title']);
    }

    /**
     * With separate groups a grader only gets the details of students in the own groups.
     *
     * @return void
     */
    public function test_separate_groups(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $courseid = (int)$this->cm->course;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->cm->id]);
        rebuild_course_cache($courseid, true);
        $course = get_course($courseid);
        $tutor = $dg->create_and_enrol($course, 'teacher');
        $other = $dg->create_and_enrol($course, 'student');
        $group = $dg->create_group(['courseid' => $courseid]);
        $dg->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        $dg->create_group_member(['groupid' => $group->id, 'userid' => $this->student->id]);

        $this->setUser($tutor);
        $this->assertArrayHasKey('snippets', $this->call(get_snippets::class, [$this->cm->id, (int)$this->student->id]));
        $this->expectException(\invalid_parameter_exception::class);
        $this->call(get_snippets::class, [$this->cm->id, (int)$other->id]);
    }

    /**
     * Assignment snippets can be reordered and are copied into the assignment settings.
     *
     * @return void
     */
    public function test_reorder_and_mirror(): void {
        $ids = [];
        foreach (['Strong thesis', 'Weak evidence', 'Missing citations'] as $title) {
            $ids[] = $this->call(save_snippet::class, [
                $this->cm->id, 0, 'assign', $title, $title . '.', FORMAT_HTML, 'improve', null, null, null,
            ])['id'];
        }

        $result = $this->call(reorder_snippets::class, [$this->cm->id, 'assign', [$ids[2], $ids[0]]]);
        $this->assertSame([$ids[2], $ids[0], $ids[1]], array_column($result['snippets'], 'id'));

        $copy = bank_mirror::read((int)$this->cm->instance);
        $this->assertSame((int)$this->context->id, $copy['contextid']);
        $this->assertSame(['Missing citations', 'Strong thesis', 'Weak evidence'], array_column($copy['snippets'], 'title'));

        foreach ($ids as $id) {
            delete_snippet::execute($this->cm->id, $id);
        }
        $this->assertNull(bank_mirror::read((int)$this->cm->instance));
    }

    /**
     * Students cannot use the snippet library.
     *
     * @return void
     */
    public function test_student_denied(): void {
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        get_snippets::execute($this->cm->id, 0);
    }

    /**
     * Non-editing teachers cannot add shared snippets.
     *
     * @return void
     */
    public function test_shared_scope_needs_capability(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($this->cm->course), 'teacher');
        $this->setUser($teacher);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errornopermission', 'assignfeedback_quickclip'));
        save_snippet::execute($this->cm->id, 0, 'course', 'Shared', 'Text', FORMAT_HTML, 'improve', null, null, null);
    }

    /**
     * Placeholders are only filled for participants.
     *
     * @return void
     */
    public function test_non_participant_rejected(): void {
        $other = $this->getDataGenerator()->create_user();
        $this->expectException(\invalid_parameter_exception::class);
        get_snippets::execute($this->cm->id, (int)$other->id);
    }

    /**
     * The services refuse assignments without QuickClip.
     *
     * @return void
     */
    public function test_not_enabled(): void {
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $this->cm->course]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errornotenabled', 'assignfeedback_quickclip'));
        get_snippets::execute($cm->id, 0);
    }
}
