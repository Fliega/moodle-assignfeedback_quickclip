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

use assignfeedback_quickclip\bank\library_transfer;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Exports one snippet library as a file.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_library extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'scope' => new external_value(PARAM_ALPHA, 'Library: user, assign, course or category'),
        ]);
    }

    /**
     * Builds the export file of a library.
     *
     * @param int $cmid Course module id of the assignment.
     * @param string $scope Library.
     * @return array
     */
    public static function execute(int $cmid, string $scope): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'scope' => $scope,
        ]);
        [, $context] = self::load_assignment($params['cmid']);
        return library_transfer::export($context, $params['scope']);
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'filename' => new external_value(PARAM_FILE, 'Suggested file name'),
            'content' => new external_value(PARAM_RAW, 'File content, JSON'),
            'count' => new external_value(PARAM_INT, 'Number of snippets in the file'),
        ]);
    }
}
