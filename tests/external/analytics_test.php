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

use context_module;
use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

#[\PHPUnit\Framework\Attributes\CoversClass(get_analytics::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(draft_announcement::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_quickclip\bank\announcement_writer::class)]
/**
 * Tests for the class insights and announcement web services.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\external\get_analytics
 * @covers     \assignfeedback_quickclip\external\draft_announcement
 * @covers     \assignfeedback_quickclip\bank\announcement_writer
 */
final class analytics_test extends \externallib_advanced_testcase {
    /** @var \stdClass Course module. */
    protected $cm;

    /** @var \stdClass Teacher. */
    protected $teacher;

    /**
     * Creates an assignment where two of three students received the same critical snippet.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('analytics', 1, 'assignfeedback_quickclip');

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $dg->create_module('forum', ['course' => $course->id, 'type' => 'news']);
        $module = $dg->create_module('assign', [
            'course' => $course->id,
            'name' => 'Essay on the Weimar Republic',
            'assignfeedback_quickclip_enabled' => 1,
        ]);
        $this->cm = get_coursemodule_from_instance('assign', $module->id);
        $context = context_module::instance($this->cm->id);
        $this->teacher = $dg->create_and_enrol($course, 'editingteacher');

        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $critical = $generator->create_snippet([
            'contextid' => $context->id,
            'title' => 'Sources not cited',
            'category' => 'critical',
            'pointdelta' => -2,
        ]);
        $strength = $generator->create_snippet(['contextid' => $context->id, 'title' => 'Clear thesis', 'category' => 'strength']);
        foreach (['student', 'student', 'student'] as $index => $role) {
            $student = $dg->create_and_enrol($course, $role);
            $generator->create_usage([
                'assignment' => $module->id,
                'snippetid' => $index < 2 ? $critical->id : $strength->id,
                'userid' => $student->id,
                'graderid' => $this->teacher->id,
            ]);
        }
        $this->setUser($this->teacher);
    }

    /**
     * Class insights list the most frequent issue with its share.
     *
     * @return void
     */
    public function test_get_analytics(): void {
        $result = external_api::clean_returnvalue(
            get_analytics::execute_returns(),
            get_analytics::execute($this->cm->id, 5)
        );
        $this->assertTrue($result['enabled']);
        $this->assertSame(3, $result['summary']['students']);
        $this->assertCount(1, $result['issues']);
        $this->assertSame('Sources not cited', $result['issues'][0]['title']);
        $this->assertSame(67, $result['issues'][0]['share']);
        $this->assertSame(2, $result['graders'][0]['categories']['critical']);
    }

    /**
     * Without an AI provider the announcement is built from the template.
     *
     * @return void
     */
    public function test_draft_announcement_template(): void {
        $result = external_api::clean_returnvalue(
            draft_announcement::execute_returns(),
            draft_announcement::execute($this->cm->id, true)
        );
        $this->assertSame('template', $result['source']);
        $this->assertSame(1, $result['issues']);
        $this->assertStringContainsString('Essay on the Weimar Republic', $result['subject']);
        $this->assertStringContainsString('Sources not cited (67% of submissions)', $result['message']);
        $this->assertStringContainsString('/mod/forum/post.php', $result['posturl']);
    }

    /**
     * Class insights need their own capability.
     *
     * @return void
     */
    public function test_capability(): void {
        $context = context_module::instance($this->cm->id);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->cm->course), 'student'));
        $this->assignUserCapability('mod/assign:grade', $context->id);
        $this->expectException(\required_capability_exception::class);
        get_analytics::execute($this->cm->id, 5);
    }
}
