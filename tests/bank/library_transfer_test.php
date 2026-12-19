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

use assignfeedback_quickclip\event\library_exported;
use assignfeedback_quickclip\event\library_imported;
use context_module;
use context_user;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(library_transfer::class)]
/**
 * Tests for snippet library export and import.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\bank\library_transfer
 */
final class library_transfer_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /** @var context_module Assignment context. */
    protected $context;

    /** @var \stdClass Editing teacher. */
    protected $editor;

    /** @var \stdClass Non-editing teacher. */
    protected $marker;

    /** @var \stdClass Student. */
    protected $student;

    /** @var \assignfeedback_quickclip_generator Plugin generator. */
    protected $generator;

    /**
     * Creates a course with an assignment and its users.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        bank_mirror::reset();

        $dg = $this->getDataGenerator();
        $category = $dg->create_category(['name' => 'Computer Science']);
        $this->course = $dg->create_course(['category' => $category->id, 'shortname' => 'CS101']);
        $this->context = $this->create_assignment('Lab 3: Recursion');
        $this->editor = $dg->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Margaret', 'lastname' => 'Hughes']);
        $this->marker = $dg->create_and_enrol($this->course, 'teacher', ['firstname' => 'Jonas', 'lastname' => 'Becker']);
        $this->student = $dg->create_and_enrol($this->course, 'student', ['firstname' => 'Lena', 'lastname' => 'Schmidt']);
        $this->generator = $dg->get_plugin_generator('assignfeedback_quickclip');
    }

    /**
     * Creates an assignment with QuickClip enabled in the course.
     *
     * @param string $name Assignment name.
     * @return context_module
     */
    protected function create_assignment(string $name): context_module {
        $module = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => $name,
            'grade' => 20,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        return context_module::instance($module->cmid);
    }

    /**
     * Adds a rubric with the given criteria to an assignment.
     *
     * @param context_module $context Assignment context.
     * @param string[] $criteria Criterion names.
     * @return int[] Criterion ids keyed by name.
     */
    protected function add_rubric(context_module $context, array $criteria): array {
        global $DB;

        $rubric = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $levels = [];
        foreach ($criteria as $name) {
            $levels[$name] = ['Missing' => 0, 'Present' => 5];
        }
        $controller = $rubric->create_instance($context, 'mod_assign', 'submissions', 'Lab rubric', '', $levels);
        return array_map('intval', $DB->get_records_menu(
            'gradingform_rubric_criteria',
            ['definitionid' => $controller->get_definition()->id],
            '',
            'description, id'
        ));
    }

    /**
     * Builds a library file.
     *
     * @param array[] $snippets Snippet entries.
     * @param array $overrides Top level values to change.
     * @return string
     */
    protected function file(array $snippets, array $overrides = []): string {
        return json_encode(array_merge([
            'format' => library_transfer::FORMAT,
            'version' => 1,
            'library' => 'user',
            'snippets' => $snippets,
        ], $overrides));
    }

    /**
     * Titles of a library in display order.
     *
     * @param int $contextid Context of the library.
     * @return string[]
     */
    protected function titles(int $contextid): array {
        return array_column(snippet_manager::get_context_snippets($contextid), 'title');
    }

    /**
     * Export writes the snippets of one library in display order, without user or site details.
     *
     * @return void
     */
    public function test_export(): void {
        $this->setUser($this->marker);
        $usercontext = context_user::instance($this->marker->id);
        $this->generator->create_snippet([
            'contextid' => $usercontext->id,
            'title' => 'Base case missing',
            'body' => '{{firstname}}, your recursion has no base case.',
            'category' => 'critical',
            'pointdelta' => -2,
            'hotkey' => 3,
            'sortorder' => 2,
        ]);
        $this->generator->create_snippet([
            'contextid' => $usercontext->id,
            'title' => 'Clear variable names',
            'category' => 'strength',
            'sortorder' => 1,
        ]);
        $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Assignment only']);

        $sink = $this->redirectEvents();
        $result = library_transfer::export($this->context, 'user');
        $events = $sink->get_events();
        $sink->close();

        $document = json_decode($result['content'], true);
        $this->assertSame(2, $result['count']);
        $this->assertMatchesRegularExpression('/^quickclip-user-\d{8}\.json$/', $result['filename']);
        $this->assertSame(library_transfer::FORMAT, $document['format']);
        $this->assertSame(1, $document['version']);
        $this->assertSame('user', $document['library']);
        $this->assertSame(['Clear variable names', 'Base case missing'], array_column($document['snippets'], 'title'));
        $this->assertSame(-2, (int)$document['snippets'][1]['pointdelta']);
        $this->assertSame(3, $document['snippets'][1]['hotkey']);
        $this->assertSame(
            ['title', 'body', 'bodyformat', 'category', 'pointdelta', 'hotkey', 'criterion'],
            array_keys($document['snippets'][0])
        );
        $this->assertStringNotContainsString((string)$this->marker->id . ',', $result['content']);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(library_exported::class, $events[0]);
        $this->assertSame(2, $events[0]->other['count']);
        $this->assertEquals($usercontext, $events[0]->get_context());
    }

    /**
     * Shared libraries are named after their context in the file name.
     *
     * @return void
     */
    public function test_export_filename(): void {
        $this->setUser($this->marker);
        $result = library_transfer::export($this->context, 'course');
        $this->assertMatchesRegularExpression('/^quickclip-course-cs101-\d{8}\.json$/', $result['filename']);
        $this->assertSame(0, $result['count']);
    }

    /**
     * Merge appends new titles, keeps snippets already in the library and drops pinned keys in use.
     *
     * @return void
     */
    public function test_import_merge(): void {
        $this->setUser($this->marker);
        $usercontext = context_user::instance($this->marker->id);
        $existing = $this->generator->create_snippet([
            'contextid' => $usercontext->id,
            'title' => 'Base case missing',
            'body' => 'Original text.',
            'hotkey' => 1,
        ]);

        $file = $this->file([
            ['title' => 'BASE CASE MISSING', 'body' => 'Imported text.', 'category' => 'critical'],
            ['title' => 'Slicing copies lists', 'body' => 'Use indexes instead.', 'category' => 'improve', 'hotkey' => 1],
            ['title' => 'Great test coverage', 'body' => 'Well done, {{firstname}}.', 'category' => 'strength',
                'pointdelta' => 1.5, 'hotkey' => 2],
        ]);

        $sink = $this->redirectEvents();
        $result = library_transfer::import($this->context, 'user', $file, 'merge');
        $events = $sink->get_events();
        $sink->close();

        $this->assertEquals((object)['total' => 3, 'added' => 2, 'updated' => 0, 'unchanged' => 1, 'removed' => 0], $result);
        $snippets = snippet_manager::get_context_snippets((int)$usercontext->id);
        $this->assertSame(['Base case missing', 'Slicing copies lists', 'Great test coverage'], array_column($snippets, 'title'));
        $this->assertSame('Original text.', $snippets[0]->body);
        $this->assertSame((int)$existing->id, $snippets[0]->id);
        $this->assertNull($snippets[1]->hotkey);
        $this->assertSame(2, $snippets[2]->hotkey);
        $this->assertSame(1.5, $snippets[2]->pointdelta);
        $this->assertSame((int)$this->marker->id, $snippets[2]->userid);
        $this->assertSame('user', $snippets[2]->scope);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(library_imported::class, $events[0]);
        $this->assertSame(['scope' => 'user', 'mode' => 'merge', 'added' => 2, 'updated' => 0, 'removed' => 0], $events[0]->other);
    }

    /**
     * Replace updates matching titles in place, deletes the rest and follows the order of the file.
     *
     * @return void
     */
    public function test_import_replace(): void {
        global $DB;

        $this->setUser($this->editor);
        $assignmentid = bank_mirror::get_assignment_id($this->context);
        $kept = $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Base case missing',
            'body' => 'Old text.', 'sortorder' => 1]);
        $same = $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Clear names',
            'body' => 'Good naming.', 'bodyformat' => FORMAT_MOODLE, 'category' => 'strength', 'sortorder' => 2]);
        $dropped = $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Off by one', 'sortorder' => 3]);
        foreach ([$kept, $dropped] as $snippet) {
            $this->generator->create_usage([
                'assignment' => $assignmentid,
                'snippetid' => $snippet->id,
                'userid' => $this->student->id,
                'graderid' => $this->editor->id,
            ]);
        }

        $file = $this->file([
            ['title' => 'Clear names', 'body' => 'Good naming.', 'bodyformat' => FORMAT_MOODLE, 'category' => 'strength'],
            ['title' => 'Missing docstring', 'body' => 'Describe what the function returns.'],
            ['title' => 'Base case missing', 'body' => 'New text.', 'category' => 'critical'],
        ]);

        $preview = library_transfer::import($this->context, 'assign', $file, 'replace', true);
        $this->assertEquals((object)['total' => 3, 'added' => 1, 'updated' => 1, 'unchanged' => 1, 'removed' => 1], $preview);
        $this->assertSame(['Base case missing', 'Clear names', 'Off by one'], $this->titles((int)$this->context->id));

        $result = library_transfer::import($this->context, 'assign', $file, 'replace');
        $this->assertEquals($preview, $result);

        $snippets = snippet_manager::get_context_snippets((int)$this->context->id);
        $this->assertSame(['Clear names', 'Missing docstring', 'Base case missing'], array_column($snippets, 'title'));
        $this->assertSame((int)$same->id, $snippets[0]->id);
        $this->assertSame((int)$kept->id, $snippets[2]->id);
        $this->assertSame('New text.', $snippets[2]->body);
        $this->assertSame('critical', $snippets[2]->category);
        $this->assertSame([1, 2, 3], array_column($snippets, 'sortorder'));
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_bank', ['id' => $dropped->id]));
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_usage', ['snippetid' => $dropped->id]));
        $this->assertTrue($DB->record_exists('assignfeedback_quickclip_usage', ['snippetid' => $kept->id]));

        $mirror = bank_mirror::read($assignmentid);
        $this->assertSame(['Clear names', 'Missing docstring', 'Base case missing'], array_column($mirror['snippets'], 'title'));
    }

    /**
     * A library exported and imported again with replace does not change.
     *
     * @return void
     */
    public function test_round_trip(): void {
        $this->setUser($this->editor);
        $this->generator->create_snippet([
            'contextid' => $this->context->id,
            'title' => 'One',
            'pointdelta' => -0.5,
            'hotkey' => 4,
        ]);
        $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Two', 'category' => 'resource']);

        $export = library_transfer::export($this->context, 'assign');
        $result = library_transfer::import($this->context, 'assign', $export['content'], 'replace');
        $this->assertEquals((object)['total' => 2, 'added' => 0, 'updated' => 0, 'unchanged' => 2, 'removed' => 0], $result);
    }

    /**
     * Linked criteria travel by name and link to the criterion of the same name in the receiving assignment.
     *
     * @return void
     */
    public function test_criteria_by_name(): void {
        $this->setUser($this->editor);
        $source = $this->add_rubric($this->context, ['Correctness of the base case', 'Code style']);
        $this->generator->create_snippet([
            'contextid' => $this->context->id,
            'title' => 'Base case missing',
            'criterionid' => $source['Correctness of the base case'],
        ]);
        $this->generator->create_snippet([
            'contextid' => $this->context->id,
            'title' => 'Inconsistent indentation',
            'criterionid' => $source['Code style'],
        ]);
        $export = library_transfer::export($this->context, 'assign');
        $document = json_decode($export['content'], true);
        $this->assertSame(['Correctness of the base case', 'Code style'], array_column($document['snippets'], 'criterion'));

        $target = $this->create_assignment('Lab 4: Sorting');
        $criteria = $this->add_rubric($target, ['correctness of the base case', 'Efficiency']);
        library_transfer::import($target, 'assign', $export['content'], 'merge');

        $snippets = snippet_manager::get_context_snippets((int)$target->id);
        $this->assertSame($criteria['correctness of the base case'], $snippets[0]->criterionid);
        $this->assertNull($snippets[1]->criterionid);
    }

    /**
     * Graders can export a shared library they cannot change, but not import into it.
     *
     * @return void
     */
    public function test_import_needs_manage_permission(): void {
        $this->setUser($this->marker);
        $this->generator->create_snippet(['contextid' => $this->context->id, 'title' => 'Shared']);
        $this->assertSame(1, library_transfer::export($this->context, 'assign')['count']);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errornopermission', 'assignfeedback_quickclip'));
        library_transfer::import($this->context, 'assign', $this->file([['title' => 'New', 'body' => 'Text']]), 'merge');
    }

    /**
     * Files that cannot be imported.
     *
     * @return array
     */
    public static function invalid_file_provider(): array {
        $valid = ['title' => 'Title', 'body' => 'Text'];
        return [
            'empty' => ['', 'errorimportsize'],
            'not json' => ['title,body', 'errorimportformat'],
            'other format' => [json_encode(['format' => 'other', 'version' => 1, 'snippets' => []]), 'errorimportformat'],
            'no snippets' => [json_encode(['format' => library_transfer::FORMAT, 'version' => 1]), 'errorimportformat'],
            'newer version' => [
                json_encode(['format' => library_transfer::FORMAT, 'version' => 2, 'snippets' => [$valid]]),
                'errorimportversion',
            ],
            'too many' => [
                json_encode(['format' => library_transfer::FORMAT, 'version' => 1,
                    'snippets' => array_fill(0, library_transfer::MAX_SNIPPETS + 1, $valid)]),
                'errorimportcount',
            ],
            'bad entry' => [
                json_encode(['format' => library_transfer::FORMAT, 'version' => 1,
                    'snippets' => [$valid, ['title' => 'Bad', 'body' => 'Text', 'category' => 'praise']]]),
                'errorimportentry',
            ],
            'entry not an object' => [
                json_encode(['format' => library_transfer::FORMAT, 'version' => 1, 'snippets' => ['text']]),
                'errorimportentry',
            ],
        ];
    }

    /**
     * Invalid files are refused as a whole and leave the library unchanged.
     *
     * @dataProvider invalid_file_provider
     * @param string $content File content.
     * @param string $error Expected error string.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_file_provider')]
    public function test_invalid_files(string $content, string $error): void {
        $this->setUser($this->marker);
        $usercontext = context_user::instance($this->marker->id);
        $this->generator->create_snippet(['contextid' => $usercontext->id, 'title' => 'Kept']);

        try {
            library_transfer::import($this->context, 'user', $content, 'replace');
            $this->fail('The file was imported.');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
        $this->assertSame(['Kept'], $this->titles((int)$usercontext->id));
    }

    /**
     * The entry error names the position of the snippet and the reason.
     *
     * @return void
     */
    public function test_entry_error_message(): void {
        $this->setUser($this->marker);
        $file = $this->file([['title' => 'Fine', 'body' => 'Text'], ['title' => '', 'body' => 'Text']]);

        $this->expectExceptionMessage(get_string('errorimportentry', 'assignfeedback_quickclip', (object)[
            'number' => 2,
            'reason' => get_string('errortitle', 'assignfeedback_quickclip'),
        ]));
        library_transfer::import($this->context, 'user', $file, 'merge');
    }

    /**
     * Unknown modes are refused.
     *
     * @return void
     */
    public function test_unknown_mode(): void {
        $this->setUser($this->marker);
        $this->expectException(\moodle_exception::class);
        library_transfer::import($this->context, 'user', $this->file([]), 'append');
    }
}
