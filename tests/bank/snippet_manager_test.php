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

namespace assignfeedback_quickclip\bank;

use assignfeedback_quickclip\event\snippet_created;
use assignfeedback_quickclip\event\snippet_deleted;
use assignfeedback_quickclip\event\snippet_updated;
use assignfeedback_quickclip\event\snippets_reordered;
use context_coursecat;
use context_module;
use context_user;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(snippet_manager::class)]
/**
 * Tests for the snippet library.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\bank\snippet_manager
 */
final class snippet_manager_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /** @var context_module Assignment context. */
    protected $context;

    /** @var \assign Assignment. */
    protected $assign;

    /** @var \stdClass Editing teacher. */
    protected $editor;

    /** @var \stdClass Non-editing teacher. */
    protected $marker;

    /** @var \stdClass Student. */
    protected $student;

    /** @var \assignfeedback_quickclip_generator Plugin generator. */
    protected $generator;

    /**
     * Creates a category, a course, an assignment and its users.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $dg = $this->getDataGenerator();
        $category = $dg->create_category(['name' => 'Computer Science']);
        $this->course = $dg->create_course(['category' => $category->id, 'fullname' => 'Introduction to Programming']);
        $module = $dg->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'Lab 3: Recursion',
            'grade' => 20,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($cm->id);
        $this->assign = new \assign($this->context, $cm, $this->course);

        $this->editor = $dg->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Margaret', 'lastname' => 'Hughes']);
        $this->marker = $dg->create_and_enrol($this->course, 'teacher', ['firstname' => 'Jonas', 'lastname' => 'Becker']);
        $this->student = $dg->create_and_enrol($this->course, 'student', ['firstname' => 'Lena', 'lastname' => 'Schmidt']);
        $this->generator = $dg->get_plugin_generator('assignfeedback_quickclip');
    }

    /**
     * Personal snippets are stored in the grader's user context and fire an event.
     *
     * @return void
     */
    public function test_create_personal_snippet(): void {
        $this->setUser($this->marker);
        $sink = $this->redirectEvents();

        $snippet = snippet_manager::create($this->context, (object)[
            'scope' => 'user',
            'title' => 'Base case missing',
            'body' => '{{firstname}}, your recursion has no base case.',
            'category' => 'critical',
            'pointdelta' => '-2',
            'hotkey' => 3,
        ]);

        $events = $sink->get_events();
        $sink->close();

        $this->assertSame((int)context_user::instance($this->marker->id)->id, $snippet->contextid);
        $this->assertSame('critical', $snippet->category);
        $this->assertSame(-2.0, $snippet->pointdelta);
        $this->assertSame(3, $snippet->hotkey);
        $this->assertSame(1, $snippet->sortorder);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(snippet_created::class, $events[0]);
        $this->assertSame($snippet->id, (int)$events[0]->objectid);
        $this->assertSame('user', $events[0]->other['scope']);
        $this->assertEquals(context_user::instance($this->marker->id), $events[0]->get_context());
    }

    /**
     * Each scope requires its own capability.
     *
     * @return void
     */
    public function test_scope_permissions(): void {
        $this->setUser($this->marker);
        $this->assertTrue(snippet_manager::can_manage_scope(
            'user',
            context_user::instance($this->marker->id),
            $this->context,
            (int)$this->marker->id
        ));
        $this->assertFalse(snippet_manager::can_manage_scope('assign', $this->context, $this->context, (int)$this->marker->id));
        $this->assertFalse(snippet_manager::can_manage_scope(
            'course',
            $this->context->get_course_context(),
            $this->context,
            (int)$this->marker->id
        ));

        $this->assertTrue(snippet_manager::can_manage_scope('assign', $this->context, $this->context, (int)$this->editor->id));
        $this->assertTrue(snippet_manager::can_manage_scope(
            'course',
            $this->context->get_course_context(),
            $this->context,
            (int)$this->editor->id
        ));
        $category = context_coursecat::instance($this->course->category);
        $this->assertFalse(snippet_manager::can_manage_scope('category', $category, $this->context, (int)$this->editor->id));
        $this->assertFalse(snippet_manager::can_manage_scope(
            'user',
            context_user::instance($this->marker->id),
            $this->context,
            (int)$this->editor->id
        ));

        $this->expectException(\moodle_exception::class);
        snippet_manager::create($this->context, (object)['scope' => 'course', 'title' => 'Shared', 'body' => 'Text']);
    }

    /**
     * Category snippets need the department capability in the category.
     *
     * @return void
     */
    public function test_category_snippet_by_department_lead(): void {
        $lead = $this->getDataGenerator()->create_user();
        $category = context_coursecat::instance($this->course->category);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('assignfeedback/quickclip:managecategorysnippets', CAP_ALLOW, $roleid, $category->id);
        role_assign($roleid, $lead->id, $category->id);

        $this->setUser($lead);
        $snippet = snippet_manager::create($this->context, (object)[
            'scope' => 'category',
            'title' => 'Cite your sources',
            'body' => 'Use the department referencing guide.',
            'category' => 'resource',
        ]);
        $this->assertSame((int)$category->id, $snippet->contextid);
        $this->assertSame('category', $snippet->scope);
    }

    /**
     * Graders see their own personal snippets and every shared snippet above the assignment, nothing else.
     *
     * @return void
     */
    public function test_get_available_snippets(): void {
        $dg = $this->getDataGenerator();
        $own = $this->generator->create_snippet(['contextid' => context_user::instance($this->marker->id)->id]);
        $other = $this->generator->create_snippet(['contextid' => context_user::instance($this->editor->id)->id]);
        $assign = $this->generator->create_snippet(['contextid' => $this->context->id]);
        $course = $this->generator->create_snippet(['contextid' => $this->context->get_course_context()->id]);
        $category = $this->generator->create_snippet(['contextid' => context_coursecat::instance($this->course->category)->id]);

        $othercourse = $dg->create_course();
        $elsewhere = $this->generator->create_snippet(['contextid' => \context_course::instance($othercourse->id)->id]);

        $available = snippet_manager::get_available_snippets($this->context, (int)$this->marker->id);
        $this->assertSame([(int)$own->id, (int)$assign->id, (int)$course->id, (int)$category->id], array_keys($available));
        $this->assertArrayNotHasKey((int)$other->id, $available);
        $this->assertArrayNotHasKey((int)$elsewhere->id, $available);

        $this->assertTrue(snippet_manager::can_view($available[(int)$course->id], $this->context, (int)$this->marker->id));
        $this->assertFalse(snippet_manager::can_view(
            snippet_manager::get_snippet((int)$other->id),
            $this->context,
            (int)$this->marker->id
        ));
        $this->assertFalse(snippet_manager::can_view($available[(int)$course->id], $this->context, (int)$this->student->id));
    }

    /**
     * Updates change the cached library and fire an event; deletes remove usage records.
     *
     * @return void
     */
    public function test_update_and_delete(): void {
        $this->setUser($this->editor);
        $snippet = snippet_manager::create($this->context, (object)['scope' => 'assign', 'title' => 'Old', 'body' => 'Text']);
        $this->assertSame('Old', snippet_manager::get_context_snippets((int)$this->context->id)[0]->title);

        $sink = $this->redirectEvents();
        $changes = (object)['title' => 'Off-by-one error', 'scope' => 'user'];
        $updated = snippet_manager::update($this->context, $snippet->id, $changes);
        $this->assertSame('Off-by-one error', $updated->title);
        $this->assertSame('assign', $updated->scope);
        $this->assertSame('Text', $updated->body);
        $this->assertSame('Off-by-one error', snippet_manager::get_context_snippets((int)$this->context->id)[0]->title);

        $usage = $this->generator->create_usage([
            'assignment' => $this->assign->get_instance()->id,
            'snippetid' => $snippet->id,
            'userid' => $this->student->id,
            'graderid' => $this->editor->id,
        ]);
        snippet_manager::delete($this->context, $snippet->id);
        $events = $sink->get_events();
        $sink->close();

        global $DB;
        $this->assertFalse($DB->record_exists(snippet_manager::TABLE, ['id' => $snippet->id]));
        $this->assertFalse($DB->record_exists(snippet_manager::USAGE_TABLE, ['id' => $usage->id]));
        $this->assertSame([], snippet_manager::get_context_snippets((int)$this->context->id));
        $this->assertInstanceOf(snippet_updated::class, $events[0]);
        $this->assertInstanceOf(snippet_deleted::class, $events[1]);
    }

    /**
     * Nobody else can change a personal snippet, not even an editing teacher.
     *
     * @return void
     */
    public function test_personal_snippet_is_private(): void {
        $snippet = $this->generator->create_snippet(['contextid' => context_user::instance($this->marker->id)->id]);
        $this->setUser($this->editor);

        $this->assertFalse(snippet_manager::can_manage(
            snippet_manager::get_snippet((int)$snippet->id),
            $this->context,
            (int)$this->editor->id
        ));
        $this->expectException(\moodle_exception::class);
        snippet_manager::delete($this->context, (int)$snippet->id);
    }

    /**
     * Invalid fields.
     *
     * @return array
     */
    public static function invalid_data_provider(): array {
        return [
            'empty title' => [['title' => '  ', 'body' => 'Text']],
            'long title' => [['title' => str_repeat('a', 256), 'body' => 'Text']],
            'empty body' => [['title' => 'Title', 'body' => '']],
            'unknown category' => [['title' => 'Title', 'body' => 'Text', 'category' => 'praise']],
            'delta out of range' => [['title' => 'Title', 'body' => 'Text', 'pointdelta' => 1000.5]],
            'delta not a number' => [['title' => 'Title', 'body' => 'Text', 'pointdelta' => 'two']],
            'hotkey out of range' => [['title' => 'Title', 'body' => 'Text', 'hotkey' => 10]],
            'negative criterion' => [['title' => 'Title', 'body' => 'Text', 'criterionid' => -4]],
        ];
    }

    /**
     * Invalid fields are refused.
     *
     * @dataProvider invalid_data_provider
     * @param array $data Submitted fields.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_data_provider')]
    public function test_clean_data_rejects(array $data): void {
        $this->expectException(\invalid_parameter_exception::class);
        snippet_manager::clean_data((object)$data);
    }

    /**
     * Valid fields are normalised.
     *
     * @return void
     */
    public function test_clean_data_normalises(): void {
        $clean = snippet_manager::clean_data((object)[
            'title' => ' <b>Strong thesis</b> ',
            'body' => 'Well argued.',
            'bodyformat' => 42,
            'category' => 'strength',
            'pointdelta' => '1.505',
            'hotkey' => '',
            'criterionid' => 0,
        ]);
        $this->assertSame('Strong thesis', $clean->title);
        $this->assertSame((int)FORMAT_HTML, $clean->bodyformat);
        $this->assertSame(1.51, $clean->pointdelta);
        $this->assertNull($clean->hotkey);
        $this->assertNull($clean->criterionid);
        $this->assertNull(snippet_manager::clean_data((object)['title' => 'T', 'body' => 'B', 'pointdelta' => '0'])->pointdelta);
    }

    /**
     * Reordering puts the listed snippets first and keeps the rest in order.
     *
     * @return void
     */
    public function test_reorder(): void {
        $usercontext = context_user::instance($this->marker->id)->id;
        $first = $this->generator->create_snippet(['contextid' => $usercontext]);
        $second = $this->generator->create_snippet(['contextid' => $usercontext]);
        $third = $this->generator->create_snippet(['contextid' => $usercontext]);

        $this->setUser($this->marker);
        $result = snippet_manager::reorder($this->context, 'user', [$third->id]);
        $this->assertSame([(int)$third->id, (int)$first->id, (int)$second->id], array_column($result, 'id'));
        $this->assertSame([1, 2, 3], array_column($result, 'sortorder'));

        $course = $this->generator->create_snippet(['contextid' => $this->context->get_course_context()->id]);
        $this->expectException(\invalid_parameter_exception::class);
        snippet_manager::reorder($this->context, 'user', [$course->id]);
    }

    /**
     * Reordering logs one event in the library's context, and none when the order stays the same.
     *
     * @return void
     */
    public function test_reorder_event(): void {
        $usercontext = context_user::instance($this->marker->id);
        $first = $this->generator->create_snippet(['contextid' => $usercontext->id]);
        $second = $this->generator->create_snippet(['contextid' => $usercontext->id]);
        $third = $this->generator->create_snippet(['contextid' => $usercontext->id]);

        $this->setUser($this->marker);
        $sink = $this->redirectEvents();
        snippet_manager::reorder($this->context, 'user', [$first->id, $second->id, $third->id]);
        $this->assertCount(0, $sink->get_events());

        snippet_manager::reorder($this->context, 'user', [$second->id, $third->id, $first->id]);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(snippets_reordered::class, $events[0]);
        $this->assertSame((int)$usercontext->id, (int)$events[0]->contextid);
        $this->assertSame((int)$this->marker->id, (int)$events[0]->userid);
        $this->assertSame(['scope' => 'user', 'count' => 3], $events[0]->other);
        $this->assertStringContainsString('reordered the 3 snippets', $events[0]->get_description());
    }

    /**
     * Only snippets of a library the grader manages, and that the assignment edits directly, can move.
     *
     * @return void
     */
    public function test_can_reorder(): void {
        $own = $this->generator->create_snippet(['contextid' => context_user::instance($this->marker->id)->id]);
        $course = $this->generator->create_snippet(['contextid' => $this->context->get_course_context()->id]);
        $own = snippet_manager::get_snippet((int)$own->id);
        $course = snippet_manager::get_snippet((int)$course->id);

        $this->assertTrue(snippet_manager::can_reorder($own, $this->context, (int)$this->marker->id));
        $this->assertFalse(snippet_manager::can_reorder($own, $this->context, (int)$this->editor->id));
        $this->assertFalse(snippet_manager::can_reorder($course, $this->context, (int)$this->marker->id));
        $this->assertTrue(snippet_manager::can_reorder($course, $this->context, (int)$this->editor->id));

        // Department snippets of a parent category keep the order set in that category.
        $dg = $this->getDataGenerator();
        $faculty = $dg->create_category(['name' => 'Faculty of Engineering']);
        $department = $dg->create_category(['name' => 'Software Engineering', 'parent' => $faculty->id]);
        $seminar = $dg->create_course(['category' => $department->id, 'fullname' => 'Software Design Seminar']);
        $module = $dg->create_module('assign', ['course' => $seminar->id, 'assignfeedback_quickclip_enabled' => 1]);
        $context = context_module::instance(get_coursemodule_from_instance('assign', $module->id)->id);

        $lead = $dg->create_user(['firstname' => 'Katharina', 'lastname' => 'Vogel']);
        $dg->enrol_user($lead->id, $seminar->id, 'editingteacher');
        $roleid = $dg->create_role();
        $facultycontext = context_coursecat::instance($faculty->id);
        assign_capability('assignfeedback/quickclip:managecategorysnippets', CAP_ALLOW, $roleid, $facultycontext->id);
        role_assign($roleid, $lead->id, $facultycontext->id);

        $nearest = $this->generator->create_snippet(['contextid' => context_coursecat::instance($department->id)->id]);
        $parent = $this->generator->create_snippet(['contextid' => $facultycontext->id]);
        $this->assertTrue(snippet_manager::can_reorder(snippet_manager::get_snippet((int)$nearest->id), $context, (int)$lead->id));
        $this->assertTrue(snippet_manager::can_manage(snippet_manager::get_snippet((int)$parent->id), $context, (int)$lead->id));
        $this->assertFalse(snippet_manager::can_reorder(snippet_manager::get_snippet((int)$parent->id), $context, (int)$lead->id));
    }

    /**
     * Placeholders are resolved and escaped; unknown ones stay.
     *
     * @return void
     */
    public function test_interpolate(): void {
        $values = ['firstname' => 'Zoë <O\'Brien>', 'grade' => '17'];
        $this->assertSame(
            'Well done Zoë &lt;O&#039;Brien&gt;, 17/ {{unknown}}',
            snippet_manager::interpolate('Well done {{firstname}}, {{ grade }}/{{maxgrade}} {{unknown}}', $values)
        );
        $this->assertSame('Zoë <O\'Brien>', snippet_manager::interpolate('{{firstname}}', $values, (int)FORMAT_PLAIN));
    }

    /**
     * Placeholder values come from the student, the grade and the submission.
     *
     * @return void
     */
    public function test_build_placeholders(): void {
        $this->setUser($this->editor);
        $grade = $this->assign->get_user_grade((int)$this->student->id, true);
        $grade->grade = 17.5;
        $grade->attemptnumber = 1;

        $values = snippet_manager::build_placeholders($this->assign, (int)$this->student->id, $grade);
        $this->assertSame('Lena', $values['firstname']);
        $this->assertSame('Schmidt', $values['lastname']);
        $this->assertSame('Lena Schmidt', $values['fullname']);
        $this->assertSame(format_float(17.5, 2, true, true), $values['grade']);
        $this->assertSame('20', $values['maxgrade']);
        $this->assertSame('2', $values['attemptnumber']);
        $this->assertSame('', $values['criterion_name']);

        $snippet = (object)[
            'body' => 'Hi {{firstname}}, attempt {{attemptnumber}}',
            'bodyformat' => FORMAT_HTML,
            'criterionid' => null,
        ];
        $this->assertSame('Hi Lena, attempt 1', snippet_manager::render($snippet, $this->assign, (int)$this->student->id));
    }

    /**
     * Name placeholders stay empty until the identities of an anonymously marked assignment are revealed.
     *
     * @return void
     */
    public function test_build_placeholders_anonymous(): void {
        global $DB;

        $this->setUser($this->marker);
        $instance = $this->assign->get_instance();
        $cm = $this->assign->get_course_module();
        $names = array_flip(['firstname', 'lastname', 'fullname']);
        $snippet = (object)['body' => 'Hi {{fullname}}!', 'bodyformat' => FORMAT_HTML, 'criterionid' => null];

        $DB->set_field('assign', 'blindmarking', 1, ['id' => $instance->id]);
        $assign = new \assign($this->context, $cm, $this->course);
        $values = snippet_manager::build_placeholders($assign, (int)$this->student->id);
        $this->assertSame(['firstname' => '', 'lastname' => '', 'fullname' => ''], array_intersect_key($values, $names));
        $this->assertSame('20', $values['maxgrade']);
        $this->assertSame('Hi !', snippet_manager::render($snippet, $assign, (int)$this->student->id));

        $DB->set_field('assign', 'revealidentities', 1, ['id' => $instance->id]);
        $assign = new \assign($this->context, $cm, $this->course);
        $this->assertSame('Hi Lena Schmidt!', snippet_manager::render($snippet, $assign, (int)$this->student->id));
    }

    /**
     * criterion_name resolves criteria of the active rubric only.
     *
     * @return void
     */
    public function test_criterion_name(): void {
        global $DB;

        $this->setUser($this->editor);
        $rubric = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $controller = $rubric->create_instance($this->context, 'mod_assign', 'submissions', 'Lab rubric', '', [
            'Correctness of the base case' => ['Missing' => 0, 'Present' => 5],
        ]);
        $criterionid = (int)$DB->get_field(
            'gradingform_rubric_criteria',
            'id',
            ['definitionid' => $controller->get_definition()->id]
        );

        $this->assertSame('Correctness of the base case', snippet_manager::get_criterion_name($this->context, $criterionid));
        $this->assertSame('', snippet_manager::get_criterion_name($this->context, $criterionid + 1000));

        $values = snippet_manager::build_placeholders($this->assign, (int)$this->student->id, null, $criterionid);
        $this->assertSame('Correctness of the base case', $values['criterion_name']);
    }

    /**
     * New references take category and delta from the library, stored ones keep theirs.
     *
     * @return void
     */
    public function test_freeze_references(): void {
        $available = [
            5 => (object)['id' => 5, 'category' => 'critical', 'pointdelta' => -3.0],
            6 => (object)['id' => 6, 'category' => 'strength', 'pointdelta' => null],
        ];
        $entries = [
            ['id' => 5, 'category' => 'strength', 'delta' => 10.0],
            ['id' => 6, 'category' => 'improve', 'delta' => 1.0],
            ['id' => 7, 'category' => 'resource', 'delta' => null],
        ];
        $previous = [['id' => 6, 'category' => 'improve', 'delta' => 1.0]];

        $this->assertSame([
            ['id' => 5, 'category' => 'critical', 'delta' => -3.0],
            ['id' => 6, 'category' => 'improve', 'delta' => 1.0],
            ['id' => 7, 'category' => 'resource', 'delta' => null],
        ], snippet_manager::freeze_references($entries, $previous, $available));
    }

    /**
     * Usage records follow the snippets of the feedback, once per snippet and student.
     *
     * @return void
     */
    public function test_record_usage(): void {
        global $DB;

        $assignid = (int)$this->assign->get_instance()->id;
        $a = $this->generator->create_snippet(['contextid' => $this->context->id]);
        $b = $this->generator->create_snippet(['contextid' => $this->context->id]);
        $foreign = $this->generator->create_snippet(['contextid' => context_user::instance($this->editor->id)->id]);
        $available = snippet_manager::get_available_snippets($this->context, (int)$this->marker->id);

        snippet_manager::record_usage(
            $assignid,
            (int)$this->student->id,
            (int)$this->marker->id,
            [$a->id, $a->id, $foreign->id],
            $available
        );
        $this->assertSame([(int)$a->id], array_map(
            'intval',
            $DB->get_fieldset_select(snippet_manager::USAGE_TABLE, 'snippetid', 'assignment = ?', [$assignid])
        ));

        snippet_manager::record_usage($assignid, (int)$this->student->id, (int)$this->editor->id, [$b->id], $available);
        $rows = array_values($DB->get_records(snippet_manager::USAGE_TABLE, ['assignment' => $assignid]));
        $this->assertCount(1, $rows);
        $this->assertSame((int)$b->id, (int)$rows[0]->snippetid);
        $this->assertSame((int)$this->editor->id, (int)$rows[0]->graderid);
    }

    /**
     * Deleting the snippets of a context removes them and their usage.
     *
     * @return void
     */
    public function test_delete_context_snippets(): void {
        global $DB;

        $snippet = $this->generator->create_snippet(['contextid' => $this->context->id]);
        $kept = $this->generator->create_snippet(['contextid' => $this->context->get_course_context()->id]);
        $this->generator->create_usage([
            'assignment' => $this->assign->get_instance()->id,
            'snippetid' => $snippet->id,
            'userid' => $this->student->id,
            'graderid' => $this->editor->id,
        ]);
        $this->assertCount(1, snippet_manager::get_context_snippets((int)$this->context->id));

        snippet_manager::delete_context_snippets($this->context);
        $this->assertSame([], snippet_manager::get_context_snippets((int)$this->context->id));
        $this->assertFalse($DB->record_exists(snippet_manager::USAGE_TABLE, ['snippetid' => $snippet->id]));
        $this->assertTrue($DB->record_exists(snippet_manager::TABLE, ['id' => $kept->id]));
    }

    /**
     * Courses outside a category have no department library.
     *
     * @return void
     */
    public function test_scope_context(): void {
        $this->assertEquals(
            context_coursecat::instance($this->course->category),
            snippet_manager::get_scope_context('category', $this->context, (int)$this->marker->id)
        );
        $this->expectException(\invalid_parameter_exception::class);
        snippet_manager::get_scope_context('site', $this->context, (int)$this->marker->id);
    }
}
