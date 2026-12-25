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
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use invalid_parameter_exception;

/**
 * Returns the snippets a grader can insert in an assignment, with placeholders resolved for one student.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_snippets extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userid' => new external_value(
                PARAM_INT,
                'Student whose details fill the placeholders, 0 for none',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Returns the snippet library of the current grader.
     *
     * @param int $cmid Course module id of the assignment.
     * @param int $userid Student, 0 for none.
     * @return array
     */
    public static function execute(int $cmid, int $userid = 0): array {
        global $USER;

        ['cmid' => $cmid, 'userid' => $userid] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'userid' => $userid,
        ]);
        [$assign, $context] = self::load_assignment($cmid);
        // The placeholders carry the name and grade of the student, so the group rules of the assignment apply as well.
        if (
            $userid > 0 && (!$assign->get_participant($userid)
                || !groups_user_groups_visible($assign->get_course(), $userid, $assign->get_course_module()))
        ) {
            throw new invalid_parameter_exception('The user is not a participant of this assignment.');
        }

        $snippets = snippet_manager::get_available_snippets($context, (int)$USER->id);

        $scopes = [];
        foreach (snippet_manager::SCOPES as $scope) {
            try {
                $scopecontext = snippet_manager::get_scope_context($scope, $context, (int)$USER->id);
                $available = true;
                $canmanage = snippet_manager::can_manage_scope($scope, $scopecontext, $context, (int)$USER->id);
            } catch (invalid_parameter_exception $e) {
                $available = false;
                $canmanage = false;
            }
            $scopes[] = [
                'scope' => $scope,
                'name' => get_string('scope' . $scope, 'assignfeedback_quickclip'),
                'available' => $available,
                'canmanage' => $canmanage,
            ];
        }

        $plugin = $assign->get_feedback_plugin_by_type('quickclip');
        return [
            'snippets' => self::export_snippets(array_values($snippets), $assign, $userid),
            'scopes' => $scopes,
            'placeholders' => snippet_manager::PLACEHOLDERS,
            'destination' => (string)$plugin->get_config_for_external()['destination'],
            'deltas' => $plugin->are_deltas_enabled(),
        ];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'snippets' => self::snippet_list_structure(),
            'scopes' => new external_multiple_structure(new external_single_structure([
                'scope' => new external_value(PARAM_ALPHA, 'Library: user, assign, course or category'),
                'name' => new external_value(PARAM_TEXT, 'Display name'),
                'available' => new external_value(PARAM_BOOL, 'Whether the library exists for this assignment'),
                'canmanage' => new external_value(PARAM_BOOL, 'Whether the current user can add, change and reorder snippets'),
            ])),
            'placeholders' => new external_multiple_structure(new external_value(PARAM_ALPHAEXT, 'Placeholder name')),
            'destination' => new external_value(PARAM_ALPHA, 'Where snippets are inserted: card or comments'),
            'deltas' => new external_value(PARAM_BOOL, 'Whether point adjustments change the grade'),
        ]);
    }
}
