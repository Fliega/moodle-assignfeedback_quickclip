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

use assignfeedback_quickclip\bank\announcement_writer;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Drafts a course announcement about the most frequent issues of an assignment.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_announcement extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'useai' => new external_value(
                PARAM_BOOL,
                'Let the site AI provider write the draft when available',
                VALUE_DEFAULT,
                true
            ),
        ]);
    }

    /**
     * Drafts the announcement. Nothing is posted.
     *
     * @param int $cmid Course module id of the assignment.
     * @param bool $useai Whether to use the site AI provider.
     * @return array
     */
    public static function execute(int $cmid, bool $useai = true): array {
        ['cmid' => $cmid, 'useai' => $useai] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'useai' => $useai,
        ]);
        [$assign, $context] = self::load_assignment($cmid);
        require_capability('assignfeedback/quickclip:viewanalytics', $context);

        return (array)announcement_writer::draft($assign, $useai);
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'subject' => new external_value(PARAM_TEXT, 'Subject of the announcement'),
            'message' => new external_value(PARAM_RAW, 'Announcement text, HTML'),
            'messageformat' => new external_value(PARAM_INT, 'Text format of the message'),
            'source' => new external_value(PARAM_ALPHA, 'ai when written by the site AI provider, template otherwise'),
            'issues' => new external_value(PARAM_INT, 'Number of issues covered'),
            'posturl' => new external_value(PARAM_URL, 'Page to post it in the course announcements, empty when not allowed'),
        ]);
    }
}
