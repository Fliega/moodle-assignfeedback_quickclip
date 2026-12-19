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

#[\PHPUnit\Framework\Attributes\CoversClass(export_library::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(import_library::class)]
/**
 * Tests for the library export and import web services.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\external\export_library
 * @covers     \assignfeedback_quickclip\external\import_library
 */
final class library_test extends \externallib_advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /** @var \stdClass Course module. */
    protected $cm;

    /** @var context_module Assignment context. */
    protected $context;

    /** @var \stdClass Editing teacher. */
    protected $teacher;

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
        $this->course = $dg->create_course();
        $module = $dg->create_module('assign', [
            'course' => $this->course->id,
            'grade' => 20,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $this->cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($this->cm->id);
        $this->teacher = $dg->create_and_enrol($this->course, 'editingteacher');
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
     * A library exported from one assignment can be checked and imported into another.
     *
     * @return void
     */
    public function test_export_and_import(): void {
        $this->call(save_snippet::class, [
            $this->cm->id, 0, 'assign', 'Base case missing', '{{firstname}}, check the base case.', FORMAT_MOODLE,
            'critical', -1.5, 3, null,
        ]);
        $this->call(save_snippet::class, [
            $this->cm->id, 0, 'assign', 'Clear names', 'Good naming throughout.', FORMAT_MOODLE, 'strength', null, null, null,
        ]);

        $export = $this->call(export_library::class, [$this->cm->id, 'assign']);
        $this->assertSame(2, $export['count']);
        $this->assertStringEndsWith('.json', $export['filename']);

        $module = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'grade' => 20,
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $target = get_coursemodule_from_instance('assign', $module->id);

        $preview = $this->call(import_library::class, [$target->id, 'assign', $export['content'], 'merge', true]);
        $this->assertSame(
            ['total' => 2, 'added' => 2, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'dryrun' => true],
            $preview
        );
        $this->assertCount(0, $this->call(get_snippets::class, [$target->id, 0])['snippets']);

        $result = $this->call(import_library::class, [$target->id, 'assign', $export['content'], 'merge', false]);
        $this->assertSame(2, $result['added']);
        $this->assertFalse($result['dryrun']);

        $snippets = $this->call(get_snippets::class, [$target->id, 0])['snippets'];
        $this->assertSame(['Base case missing', 'Clear names'], array_column($snippets, 'title'));
        $this->assertEquals(-1.5, $snippets[0]['pointdelta']);
        $this->assertSame(3, $snippets[0]['hotkey']);
    }

    /**
     * Graders without the grade capability cannot export.
     *
     * @return void
     */
    public function test_export_needs_grader(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        export_library::execute($this->cm->id, 'user');
    }
}
