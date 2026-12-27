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
     * With separate groups the insights count only the students a grader may see.
     *
     * @return void
     */
    public function test_separate_groups(): void {
        global $DB;
        $courseid = (int)$this->cm->course;
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->cm->id]);
        rebuild_course_cache($courseid, true);
        $dg = $this->getDataGenerator();
        $tutor = $dg->create_and_enrol(get_course($courseid), 'teacher');
        $group = $dg->create_group(['courseid' => $courseid]);
        $snippetid = $DB->get_field('assignfeedback_quickclip_bank', 'id', ['title' => 'Sources not cited'], MUST_EXIST);
        $student = $DB->get_field_sql(
            'SELECT MIN(userid) FROM {' . \assignfeedback_quickclip\bank\snippet_manager::USAGE_TABLE . '} WHERE snippetid = ?',
            [$snippetid]
        );
        $dg->create_group_member(['groupid' => $group->id, 'userid' => $student]);

        $this->assertSame(3, get_analytics::execute($this->cm->id)['summary']['students']);

        $this->setUser($tutor);
        $result = get_analytics::execute($this->cm->id);
        $this->assertSame([0, [], []], [$result['summary']['students'], $result['issues'], $result['graders']]);
        $this->assertSame(0, draft_announcement::execute($this->cm->id, false)['issues']);

        $dg->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        $result = get_analytics::execute($this->cm->id);
        $this->assertSame([1, 100], [$result['summary']['students'], $result['issues'][0]['share']]);
        $this->assertSame(1, $result['graders'][0]['students']);
        $this->assertSame(1, draft_announcement::execute($this->cm->id, false)['issues']);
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
     * Special characters are escaped once in the message and not at all in plain text fields.
     *
     * @return void
     */
    public function test_special_characters(): void {
        global $DB;
        $DB->set_field('assign', 'name', 'Q & A', ['id' => $this->cm->instance]);
        $DB->set_field('assignfeedback_quickclip_bank', 'title', 'Speed & style', ['title' => 'Sources not cited']);

        $this->assertSame('Speed & style', get_analytics::execute($this->cm->id, 5)['issues'][0]['title']);
        $result = draft_announcement::execute($this->cm->id, false);
        $this->assertStringContainsString('Q & A', $result['subject']);
        $this->assertStringContainsString('Q &amp; A', $result['message']);
        $this->assertStringContainsString('Speed &amp; style (67% of submissions)', $result['message']);
        $this->assertStringNotContainsString('&amp;amp;', $result['message']);
    }

    /**
     * Personal snippets of another grader never reach the announcement for students.
     *
     * @return void
     */
    public function test_draft_announcement_skips_personal_snippets(): void {
        $dg = $this->getDataGenerator();
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $marker = $dg->create_and_enrol(get_course($this->cm->course), 'teacher');
        $personal = $generator->create_snippet([
            'contextid' => \context_user::instance($marker->id)->id,
            'title' => 'Did not listen in class',
            'category' => 'critical',
        ]);
        $generator->create_usage([
            'assignment' => $this->cm->instance,
            'snippetid' => $personal->id,
            'userid' => $dg->create_and_enrol(get_course($this->cm->course), 'student')->id,
            'graderid' => $marker->id,
        ]);

        $result = draft_announcement::execute($this->cm->id, false);
        $this->assertSame(1, $result['issues']);
        $this->assertStringNotContainsString('Did not listen in class', $result['message']);
        $this->assertStringNotContainsString(get_string('otherspersonal', 'assignfeedback_quickclip'), $result['message']);
    }

    /**
     * The AI provider writes the draft only for graders who may generate text.
     *
     * @return void
     */
    public function test_draft_announcement_needs_ai_capability(): void {
        global $DB;

        $this->set_ai_answer('Please cite your sources.');
        $context = context_module::instance($this->cm->id);
        \core_ai\manager::user_policy_accepted((int)$this->teacher->id, (int)$context->id);

        $result = draft_announcement::execute($this->cm->id, true);
        $this->assertSame('ai', $result['source']);
        $this->assertStringContainsString('Please cite your sources.', $result['message']);

        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('aiplacement/editor:generate_text', CAP_PROHIBIT, $roleid, $context->id);
        $result = draft_announcement::execute($this->cm->id, true);
        $this->assertSame('template', $result['source']);
    }

    /**
     * Lets the AI subsystem answer one request with a fixed text.
     *
     * @param string $text Answer.
     * @return void
     */
    protected function set_ai_answer(string $text): void {
        if ((new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            // The manager of Moodle 4.5 cannot be replaced: a real provider gets its answer from a prepared reply.
            \core\plugininfo\aiprovider::enable_plugin('openai', 1);
            set_config('apikey', 'test', 'aiprovider_openai');
            ['mock' => $mock] = $this->get_mocked_http_client();
            $mock->append(new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'test',
                'system_fingerprint' => 'test',
                'choices' => [['message' => ['content' => $text], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
            ])));
            return;
        }
        $response = new \core_ai\aiactions\responses\response_generate_text(true);
        $response->set_response_data(['generatedcontent' => $text]);
        $manager = $this->createMock(\core_ai\manager::class);
        $manager->method('is_action_available')->willReturn(true);
        if (method_exists(\core_ai\manager::class, 'is_action_enabled_in_context')) {
            $manager->method('is_action_enabled_in_context')->willReturn(true);
        }
        $manager->expects($this->once())->method('process_action')->willReturn($response);
        \core\di::set(\core_ai\manager::class, $manager);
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
