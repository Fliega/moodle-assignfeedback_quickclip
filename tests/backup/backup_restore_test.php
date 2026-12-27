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

namespace assignfeedback_quickclip\backup;

use assignfeedback_quickclip\bank\bank_mirror;
use assignfeedback_quickclip\bank\snippet_manager;
use backup;
use backup_controller;
use context_module;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(bank_mirror::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_quickclip\bank\snippet_resolver::class)]
/**
 * Tests for backup, restore and duplication of QuickClip data.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_assignfeedback_quickclip_subplugin
 * @covers     \restore_assignfeedback_quickclip_subplugin
 * @covers     \assignfeedback_quickclip\bank\bank_mirror
 * @covers     \assignfeedback_quickclip\bank\snippet_resolver
 */
final class backup_restore_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /** @var \stdClass Course module of the assignment. */
    protected $cm;

    /** @var context_module Assignment context. */
    protected $context;

    /** @var \stdClass Teacher. */
    protected $teacher;

    /** @var \stdClass Student. */
    protected $student;

    /** @var \stdClass[] Assignment snippets, keyed by title. */
    protected $snippets = [];

    /** @var \stdClass Personal snippet of the teacher. */
    protected $personal;

    /**
     * Creates an assignment with two assignment snippets, one personal snippet and feedback for one student.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        bank_mirror::reset();

        $dg = $this->getDataGenerator();
        $this->course = $dg->create_course();
        $module = $dg->create_module('assign', ['course' => $this->course->id, 'assignfeedback_quickclip_enabled' => 1]);
        $this->cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($this->cm->id);
        $this->teacher = $dg->create_and_enrol($this->course, 'editingteacher');
        $this->student = $dg->create_and_enrol($this->course, 'student');

        foreach (['Thesis unclear' => 'critical', 'Good use of sources' => 'strength'] as $title => $category) {
            $this->snippets[$title] = snippet_manager::create($this->context, (object)[
                'scope' => 'assign',
                'title' => $title,
                'body' => $title . ', {{firstname}}.',
                'category' => $category,
                'pointdelta' => $category === 'critical' ? -2 : null,
            ], (int)$this->teacher->id);
        }
        $this->personal = $dg->get_plugin_generator('assignfeedback_quickclip')->create_snippet([
            'contextid' => \context_user::instance($this->teacher->id)->id,
        ]);

        $assign = new \assign($this->context, $this->cm, $this->course);
        $grade = $assign->get_user_grade((int)$this->student->id, true);
        $references = [
            ['id' => (int)$this->snippets['Thesis unclear']->id, 'category' => 'critical', 'delta' => -2],
            ['id' => (int)$this->personal->id, 'category' => 'improve', 'delta' => null],
        ];
        $DB->insert_record('assignfeedback_quickclip_grade', (object)[
            'assignment' => $module->id,
            'grade' => $grade->id,
            'renderedhtml' => '<p>Thesis unclear.</p>',
            'renderedformat' => FORMAT_HTML,
            'snippetsjson' => json_encode($references),
            'transcript' => 'Your thesis needs a clearer claim.',
            'transcriptdraft' => 1,
            'audioduration' => 7,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        foreach ($references as $reference) {
            $DB->insert_record('assignfeedback_quickclip_usage', (object)[
                'assignment' => $module->id,
                'snippetid' => $reference['id'],
                'userid' => $this->student->id,
                'graderid' => $this->teacher->id,
                'timecreated' => time(),
            ]);
        }
        get_file_storage()->create_file_from_string([
            'contextid' => $this->context->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => $grade->id,
            'filepath' => '/',
            'filename' => 'note.webm',
        ], 'voice note');
    }

    /**
     * Backs up the course and restores it as a new course.
     *
     * @param bool $userinfo Whether user data is included.
     * @return int New course id.
     */
    protected function backup_and_restore(bool $userinfo): int {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($userinfo);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $bc->destroy();

        $courseid = \restore_dbops::create_new_course('Restored', 'RES', $this->course->category);
        $rc = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($userinfo);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $courseid;
    }

    /**
     * Restoring with user data brings back feedback, files and usage, pointing at the restored snippets.
     *
     * @return void
     */
    public function test_restore_with_user_data(): void {
        global $DB;

        $courseid = $this->backup_and_restore(true);
        $newassign = $DB->get_record('assign', ['course' => $courseid], '*', MUST_EXIST);
        $newcm = get_coursemodule_from_instance('assign', $newassign->id);
        $newcontext = context_module::instance($newcm->id);

        $snippets = array_column(snippet_manager::get_context_snippets((int)$newcontext->id), null, 'title');
        $this->assertCount(2, $snippets);
        $newid = $snippets['Thesis unclear']->id;
        $this->assertNotEquals($this->snippets['Thesis unclear']->id, $newid);
        $this->assertEquals(-2, $snippets['Thesis unclear']->pointdelta);

        $feedback = $DB->get_record('assignfeedback_quickclip_grade', ['assignment' => $newassign->id], '*', MUST_EXIST);
        $this->assertSame('Your thesis needs a clearer claim.', $feedback->transcript);
        $this->assertEquals(1, $feedback->transcriptdraft);
        $this->assertSame(
            [$newid, (int)$this->personal->id],
            array_column(json_decode($feedback->snippetsjson, true), 'id')
        );

        $usage = $DB->get_fieldset_select('assignfeedback_quickclip_usage', 'snippetid', 'assignment = ?', [$newassign->id]);
        sort($usage);
        $expected = [$newid, (int)$this->personal->id];
        sort($expected);
        $this->assertEquals($expected, array_map('intval', $usage));

        $files = get_file_storage()->get_area_files(
            $newcontext->id,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $feedback->grade,
            'id',
            false
        );
        $this->assertCount(1, $files);
        $this->assertSame((int)$newcontext->id, bank_mirror::read((int)$newassign->id)['contextid']);

        // The original assignment is unchanged.
        $this->assertCount(2, snippet_manager::get_context_snippets((int)$this->context->id));
    }

    /**
     * Restoring without user data still brings back the assignment snippets.
     *
     * @return void
     */
    public function test_restore_without_user_data(): void {
        global $DB;

        $courseid = $this->backup_and_restore(false);
        $newassign = $DB->get_record('assign', ['course' => $courseid], '*', MUST_EXIST);
        $newcontext = context_module::instance(get_coursemodule_from_instance('assign', $newassign->id)->id);

        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_grade', ['assignment' => $newassign->id]));
        $available = snippet_manager::get_available_snippets($newcontext, (int)$this->teacher->id);
        $titles = array_column(array_filter($available, fn($s) => $s->scope === 'assign'), 'title');
        sort($titles);
        $this->assertSame(['Good use of sources', 'Thesis unclear'], $titles);
    }

    /**
     * A duplicated assignment gets its own copy of the assignment snippets.
     *
     * @return void
     */
    public function test_duplicate(): void {
        // The function duplicate_module() is deprecated since Moodle 5.2.
        $actions = \core_courseformat\formatactions::cm($this->course);
        $newcm = method_exists($actions, 'duplicate')
            ? $actions->duplicate((int)$this->cm->id)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($this->cm->id));
        $newcontext = context_module::instance($newcm->id);

        bank_mirror::ensure_current($newcontext);
        $snippets = snippet_manager::get_context_snippets((int)$newcontext->id);
        $this->assertCount(2, $snippets);
        $this->assertSame('Thesis unclear, {{firstname}}.', $snippets[0]->body);

        // A second check does not import again.
        bank_mirror::reset();
        bank_mirror::ensure_current($newcontext);
        $this->assertCount(2, snippet_manager::get_context_snippets((int)$newcontext->id));
    }

    /**
     * References to snippets of another site are detached but keep their category.
     *
     * @return void
     */
    public function test_remap_other_site(): void {
        global $DB;

        bank_mirror::remap_references((int)$this->cm->instance, [], false);
        $entries = json_decode($DB->get_field('assignfeedback_quickclip_grade', 'snippetsjson', [
            'assignment' => $this->cm->instance,
        ]), true);
        $this->assertSame([0, 0], array_column($entries, 'id'));
        $this->assertSame(['critical', 'improve'], array_column($entries, 'category'));
        $this->assertFalse($DB->record_exists('assignfeedback_quickclip_usage', ['assignment' => $this->cm->instance]));
    }

    /**
     * On the same site only snippets that the assignment can use are kept.
     *
     * @return void
     */
    public function test_remap_same_site(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $contexts = [
            'course' => \context_course::instance($this->course->id),
            'category' => \context_coursecat::instance($this->course->category),
            'othercourse' => \context_course::instance($dg->create_course()->id),
            'othercategory' => \context_coursecat::instance($dg->create_category()->id),
        ];
        $ids = ['personal' => (int)$this->personal->id];
        foreach ($contexts as $name => $context) {
            $ids[$name] = (int)$generator->create_snippet(['contextid' => $context->id])->id;
        }
        $references = array_map(fn($id) => ['id' => $id, 'category' => 'improve', 'delta' => null], array_values($ids));
        $conditions = ['assignment' => $this->cm->instance];
        $DB->set_field('assignfeedback_quickclip_grade', 'snippetsjson', json_encode($references), $conditions);
        $generator->create_usage([
            'assignment' => $this->cm->instance,
            'snippetid' => $ids['othercourse'],
            'userid' => $this->student->id,
            'graderid' => $this->teacher->id,
        ]);

        bank_mirror::remap_references((int)$this->cm->instance, [], true, $this->context->get_parent_context_ids(true));
        $entries = json_decode($DB->get_field('assignfeedback_quickclip_grade', 'snippetsjson', $conditions), true);
        $this->assertSame([$ids['personal'], $ids['course'], $ids['category'], 0, 0], array_column($entries, 'id'));
        $this->assertFalse($DB->record_exists(
            'assignfeedback_quickclip_usage',
            $conditions + ['snippetid' => $ids['othercourse']]
        ));
    }
}
