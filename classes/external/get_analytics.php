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

use assignfeedback_quickclip\bank\analytics_engine;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Class insights of an assignment: totals, most frequent issues and snippet use per grader.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_analytics extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'limit' => new external_value(PARAM_INT, 'Largest number of issues', VALUE_DEFAULT, analytics_engine::TOP_LIMIT),
        ]);
    }

    /**
     * Returns the class insights.
     *
     * @param int $cmid Course module id of the assignment.
     * @param int $limit Largest number of issues.
     * @return array
     */
    public static function execute(int $cmid, int $limit = analytics_engine::TOP_LIMIT): array {
        ['cmid' => $cmid, 'limit' => $limit] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'limit' => $limit,
        ]);
        [$assign, $context] = self::load_assignment($cmid);
        require_capability('assignfeedback/quickclip:viewanalytics', $context);

        $enabled = analytics_engine::is_enabled();
        $assignmentid = (int)$assign->get_instance()->id;
        $visible = analytics_engine::get_visible_students($assign);
        $summary = $enabled ? analytics_engine::get_summary($assignmentid, $visible) : (object)[
            'students' => 0, 'uses' => 0, 'snippets' => 0, 'graders' => 0,
        ];
        $issues = $enabled
            ? analytics_engine::get_top_issues($assignmentid, max(1, min(20, $limit)), userids: $visible) : [];
        $graders = $enabled ? analytics_engine::get_grader_consistency($assignmentid, $visible) : [];

        return [
            'enabled' => $enabled,
            'summary' => (array)$summary,
            'issues' => array_map(static fn($issue) => (array)$issue, $issues),
            'graders' => array_map(static function ($grader): array {
                $row = (array)$grader;
                $row['categories'] = $grader->categories;
                return $row;
            }, $graders),
        ];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $count = static fn(string $desc) => new external_value(PARAM_INT, $desc);
        return new external_single_structure([
            'enabled' => new external_value(PARAM_BOOL, 'Whether class insights are switched on for the site'),
            'summary' => new external_single_structure([
                'students' => $count('Students with at least one snippet'),
                'uses' => $count('Snippet insertions'),
                'snippets' => $count('Different snippets used'),
                'graders' => $count('Graders who used snippets'),
            ]),
            'issues' => new external_multiple_structure(new external_single_structure([
                'snippetid' => $count('Snippet id'),
                'title' => new external_value(PARAM_TEXT, 'Snippet title'),
                'category' => new external_value(PARAM_ALPHA, 'improve or critical'),
                'pointdelta' => new external_value(PARAM_FLOAT, 'Point adjustment', VALUE_REQUIRED, null, NULL_ALLOWED),
                'students' => $count('Students whose feedback contains the snippet'),
                'share' => $count('Share of students with feedback, in percent'),
            ])),
            'graders' => new external_multiple_structure(new external_single_structure([
                'graderid' => $count('Grader id'),
                'fullname' => new external_value(PARAM_TEXT, 'Grader name, empty when the account was removed'),
                'students' => $count('Students who received snippets from this grader'),
                'uses' => $count('Snippet insertions'),
                'perstudent' => new external_value(PARAM_FLOAT, 'Snippets per student'),
                'categories' => new external_single_structure([
                    'strength' => $count('Strength snippets'),
                    'improve' => $count('Needs work snippets'),
                    'critical' => $count('Critical error snippets'),
                    'resource' => $count('Resource snippets'),
                ]),
                'avgdelta' => new external_value(PARAM_FLOAT, 'Average point adjustment per student'),
                'deviation' => new external_value(PARAM_FLOAT, 'Difference from the team average'),
                'flagged' => new external_value(PARAM_BOOL, 'Whether the difference is notable'),
            ])),
        ]);
    }
}
