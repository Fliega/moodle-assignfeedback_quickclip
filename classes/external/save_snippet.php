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
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Creates or changes a snippet.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_snippet extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'id' => new external_value(PARAM_INT, 'Snippet to change, 0 to create one', VALUE_DEFAULT, 0),
            'scope' => new external_value(
                PARAM_ALPHA,
                'Library of a new snippet: user, assign, course or category',
                VALUE_DEFAULT,
                snippet_manager::SCOPE_USER
            ),
            'title' => new external_value(PARAM_TEXT, 'Title'),
            'body' => new external_value(PARAM_RAW, 'Snippet text, may contain placeholders such as {{firstname}}'),
            'bodyformat' => new external_value(PARAM_INT, 'Text format', VALUE_DEFAULT, FORMAT_HTML),
            'category' => new external_value(PARAM_ALPHA, 'strength, improve, critical or resource', VALUE_DEFAULT, 'improve'),
            'pointdelta' => new external_value(PARAM_FLOAT, 'Suggested point adjustment', VALUE_DEFAULT, null, NULL_ALLOWED),
            'hotkey' => new external_value(PARAM_INT, 'Pinned keyboard slot 1 to 9', VALUE_DEFAULT, null, NULL_ALLOWED),
            'criterionid' => new external_value(
                PARAM_INT,
                'Linked rubric or marking guide criterion',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ]);
    }

    /**
     * Creates or changes a snippet. The library of an existing snippet never changes.
     *
     * @param int $cmid Course module id of the assignment.
     * @param int $id Snippet id, 0 to create one.
     * @param string $scope Library of a new snippet.
     * @param string $title Title.
     * @param string $body Snippet text.
     * @param int $bodyformat Text format.
     * @param string $category Category.
     * @param float|null $pointdelta Suggested point adjustment.
     * @param int|null $hotkey Pinned keyboard slot.
     * @param int|null $criterionid Linked criterion.
     * @return array The saved snippet.
     */
    public static function execute(
        int $cmid,
        int $id,
        string $scope,
        string $title,
        string $body,
        int $bodyformat = FORMAT_HTML,
        string $category = 'improve',
        ?float $pointdelta = null,
        ?int $hotkey = null,
        ?int $criterionid = null
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'id' => $id,
            'scope' => $scope,
            'title' => $title,
            'body' => $body,
            'bodyformat' => $bodyformat,
            'category' => $category,
            'pointdelta' => $pointdelta,
            'hotkey' => $hotkey,
            'criterionid' => $criterionid,
        ]);
        [$assign, $context] = self::load_assignment($params['cmid']);

        $data = (object)[
            'title' => $params['title'],
            'body' => $params['body'],
            'bodyformat' => $params['bodyformat'],
            'category' => $params['category'],
            'pointdelta' => $params['pointdelta'],
            'hotkey' => $params['hotkey'],
            'criterionid' => $params['criterionid'],
        ];
        if ($params['id'] > 0) {
            $snippet = snippet_manager::update($context, $params['id'], $data);
        } else {
            $data->scope = $params['scope'];
            $snippet = snippet_manager::create($context, $data);
        }
        return self::export_snippets([$snippet], $assign)[0];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::snippet_structure();
    }
}
