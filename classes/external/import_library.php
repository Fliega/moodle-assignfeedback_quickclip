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
 * Imports a library file into one snippet library, merging or replacing, or reports what that would change.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_library extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'scope' => new external_value(PARAM_ALPHA, 'Library: user, assign, course or category'),
            'content' => new external_value(PARAM_RAW, 'Content of the library file, JSON'),
            'mode' => new external_value(PARAM_ALPHA, 'merge or replace'),
            'dryrun' => new external_value(PARAM_BOOL, 'Only report what would change', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Imports a library file.
     *
     * @param int $cmid Course module id of the assignment.
     * @param string $scope Library.
     * @param string $content File content.
     * @param string $mode merge or replace.
     * @param bool $dryrun Only report what would change.
     * @return array
     */
    public static function execute(int $cmid, string $scope, string $content, string $mode, bool $dryrun = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'scope' => $scope,
            'content' => $content,
            'mode' => $mode,
            'dryrun' => $dryrun,
        ]);
        [, $context] = self::load_assignment($params['cmid']);
        $result = library_transfer::import($context, $params['scope'], $params['content'], $params['mode'], $params['dryrun']);
        return (array)$result + ['dryrun' => $params['dryrun']];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Snippets in the file'),
            'added' => new external_value(PARAM_INT, 'Snippets added to the library'),
            'updated' => new external_value(PARAM_INT, 'Snippets of the library changed to match the file'),
            'unchanged' => new external_value(PARAM_INT, 'Snippets of the file already in the library'),
            'removed' => new external_value(PARAM_INT, 'Snippets deleted because the file does not have them'),
            'dryrun' => new external_value(PARAM_BOOL, 'Whether nothing was changed'),
        ]);
    }
}
