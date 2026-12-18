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

/**
 * Sets the display order of the snippets of one library.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reorder_snippets extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'scope' => new external_value(PARAM_ALPHA, 'Library: user, assign, course or category'),
            'ids' => new external_multiple_structure(new external_value(PARAM_INT, 'Snippet id'), 'Snippet ids in their new order'),
        ]);
    }

    /**
     * Reorders a library. Snippets not listed follow the listed ones in their current order.
     *
     * @param int $cmid Course module id of the assignment.
     * @param string $scope Library.
     * @param int[] $ids Snippet ids in their new order.
     * @return array
     */
    public static function execute(int $cmid, string $scope, array $ids): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'scope' => $scope,
            'ids' => $ids,
        ]);
        [$assign, $context] = self::load_assignment($params['cmid']);
        $snippets = snippet_manager::reorder($context, $params['scope'], $params['ids']);
        return ['snippets' => self::export_snippets($snippets, $assign)];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'snippets' => self::snippet_list_structure(),
        ]);
    }
}
