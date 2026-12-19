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

use assignfeedback_quickclip\bank\snippet_manager;
use context_module;
use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\util;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Shared helpers of the QuickClip web services.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Loads an assignment with QuickClip enabled and checks that the current user can grade it.
     *
     * @param int $cmid Course module id of the assignment.
     * @return array [\assign $assign, context_module $context]
     * @throws moodle_exception When QuickClip is not enabled in the assignment.
     */
    protected static function load_assignment(int $cmid): array {
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);

        $assign = new \assign($context, $cm, $course);
        $plugin = $assign->get_feedback_plugin_by_type('quickclip');
        if (!$plugin || !$plugin->is_enabled()) {
            throw new moodle_exception('errornotenabled', 'assignfeedback_quickclip');
        }
        return [$assign, $context];
    }

    /**
     * Description of one snippet in a web service response.
     *
     * @return external_single_structure
     */
    protected static function snippet_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Snippet id'),
            'scope' => new external_value(PARAM_ALPHA, 'Library: user, assign, course or category'),
            'title' => new external_value(PARAM_TEXT, 'Title'),
            'body' => new external_value(PARAM_RAW, 'Snippet text with placeholders, for editing'),
            'bodyformat' => new external_value(PARAM_INT, 'Text format of the body'),
            'text' => new external_value(PARAM_RAW, 'Text with placeholders resolved for the student, in bodyformat'),
            'html' => new external_value(PARAM_RAW, 'Text with placeholders resolved for the student, formatted as HTML'),
            'category' => new external_value(PARAM_ALPHA, 'strength, improve, critical or resource'),
            'criterionid' => new external_value(
                PARAM_INT,
                'Linked rubric or marking guide criterion',
                VALUE_REQUIRED,
                null,
                NULL_ALLOWED
            ),
            'criterionname' => new external_value(PARAM_TEXT, 'Name of the linked criterion'),
            'pointdelta' => new external_value(PARAM_FLOAT, 'Suggested point adjustment', VALUE_REQUIRED, null, NULL_ALLOWED),
            'hotkey' => new external_value(PARAM_INT, 'Pinned keyboard slot 1 to 9', VALUE_REQUIRED, null, NULL_ALLOWED),
            'sortorder' => new external_value(PARAM_INT, 'Position within its library'),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the current user can change or delete the snippet'),
            'canmove' => new external_value(PARAM_BOOL, 'Whether the current user can move the snippet within its library'),
        ]);
    }

    /**
     * Description of a list of snippets.
     *
     * @return external_multiple_structure
     */
    protected static function snippet_list_structure(): external_multiple_structure {
        return new external_multiple_structure(self::snippet_structure(), 'Snippets in display order');
    }

    /**
     * Prepares snippets for a response.
     *
     * @param stdClass[] $snippets Snippet records.
     * @param \assign $assign Assignment.
     * @param int $studentid Student whose details fill the placeholders, 0 to leave placeholders empty.
     * @return array[]
     */
    protected static function export_snippets(array $snippets, \assign $assign, int $studentid = 0): array {
        global $USER;

        $context = $assign->get_context();
        $values = array_fill_keys(snippet_manager::PLACEHOLDERS, '');
        if ($studentid > 0) {
            $grade = $assign->get_user_grade($studentid, false) ?: null;
            $values = snippet_manager::build_placeholders($assign, $studentid, $grade);
        }

        $criteria = [];
        $result = [];
        foreach ($snippets as $snippet) {
            $criterionname = '';
            if ($snippet->criterionid) {
                if (!isset($criteria[$snippet->criterionid])) {
                    $criteria[$snippet->criterionid] = snippet_manager::get_criterion_name($context, $snippet->criterionid);
                }
                $criterionname = $criteria[$snippet->criterionid];
            }
            $text = $snippet->body;
            if ($studentid > 0) {
                $text = snippet_manager::interpolate(
                    $snippet->body,
                    ['criterion_name' => $criterionname] + $values,
                    $snippet->bodyformat
                );
            }
            [$html] = util::format_text($text, $snippet->bodyformat, $context, 'assignfeedback_quickclip', '', 0);

            $result[] = [
                'id' => $snippet->id,
                'scope' => $snippet->scope,
                'title' => $snippet->title,
                'body' => $snippet->body,
                'bodyformat' => $snippet->bodyformat,
                'text' => $text,
                'html' => $html,
                'category' => $snippet->category,
                'criterionid' => $snippet->criterionid,
                'criterionname' => $criterionname,
                'pointdelta' => $snippet->pointdelta,
                'hotkey' => $snippet->hotkey,
                'sortorder' => $snippet->sortorder,
                'canedit' => snippet_manager::can_manage($snippet, $context, (int)$USER->id),
                'canmove' => snippet_manager::can_reorder($snippet, $context, (int)$USER->id),
            ];
        }
        return $result;
    }
}
