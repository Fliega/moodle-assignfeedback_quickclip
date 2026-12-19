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

use assignfeedback_quickclip\bank\analytics_engine;
use assignfeedback_quickclip\bank\snippet_manager;
use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use repository;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/repository/lib.php');

/**
 * Grading drawer: snippet library, voice notes, screen clips, rubric shortcuts and class pulse.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grader_drawer implements named_templatable, renderable {
    /** @var string Unique id of the drawer element. */
    protected string $id;

    /**
     * Constructor.
     *
     * @param \assign_feedback_quickclip $plugin QuickClip plugin of the assignment.
     * @param \assign $assign Assignment.
     * @param int $userid Student being graded.
     * @param int $gradeid assign_grades.id or 0.
     */
    public function __construct(
        /** @var \assign_feedback_quickclip QuickClip plugin of the assignment. */
        protected \assign_feedback_quickclip $plugin,
        /** @var \assign Assignment. */
        protected \assign $assign,
        /** @var int Student being graded. */
        protected int $userid,
        /** @var int assign_grades.id or 0. */
        protected int $gradeid
    ) {
        $this->id = 'qclip-drawer-' . random_string(8);
    }

    /**
     * Id of the drawer element, passed to the drawer script.
     *
     * @return string
     */
    public function get_id(): string {
        return $this->id;
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer Renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'assignfeedback_quickclip/grader_drawer';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $context = $this->assign->get_context();
        $voice = $this->plugin->is_voice_enabled();
        $clips = $this->plugin->is_clips_enabled();
        $uploadrepoid = ($voice || $clips) ? $this->get_upload_repository_id() : 0;
        $maxduration = $this->plugin->get_max_duration();

        $criteria = [];
        foreach (snippet_manager::get_criteria($context) as $id => $name) {
            $criteria[] = ['id' => $id, 'name' => $name];
        }

        $categories = [];
        foreach (snippet_manager::CATEGORIES as $category) {
            $categories[] = ['key' => $category, 'name' => get_string('category' . $category, 'assignfeedback_quickclip')];
        }

        return [
            'id' => $this->id,
            'cmid' => (int)$this->assign->get_course_module()->id,
            'contextid' => (int)$context->id,
            'userid' => $this->userid,
            'gradeid' => $this->gradeid,
            'destination' => $this->plugin->get_destination(),
            'deltas' => $this->plugin->are_deltas_enabled(),
            'voice' => $voice,
            'clips' => $clips,
            'media' => $voice || $clips,
            'uploads' => $uploadrepoid > 0,
            'uploadrepoid' => $uploadrepoid,
            'maxbytes' => $this->plugin->get_upload_limit(),
            'maxclips' => $this->plugin->get_max_clips(),
            'maxduration' => $maxduration,
            'maxdurationlabel' => \assign_feedback_quickclip::format_duration($maxduration),
            'analytics' => analytics_engine::is_enabled()
                && has_capability('assignfeedback/quickclip:viewanalytics', $context),
            'criteria' => $criteria,
            'hascriteria' => !empty($criteria),
            'categories' => $categories,
        ];
    }

    /**
     * Upload repository the drawer saves recordings and captures through.
     *
     * @return int Repository instance id, 0 when uploads are switched off for this context.
     */
    protected function get_upload_repository_id(): int {
        $context = $this->assign->get_context();
        $instances = repository::get_instances([
            'type' => 'upload',
            'currentcontext' => $context,
            'onlyvisible' => true,
        ]);
        $instance = reset($instances);
        return $instance ? (int)$instance->id : 0;
    }
}
