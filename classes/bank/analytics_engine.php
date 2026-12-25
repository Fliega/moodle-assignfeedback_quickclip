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

namespace assignfeedback_quickclip\bank;

use stdClass;

/**
 * Class insights: the most frequent issues in an assignment and how consistently graders use snippets.
 *
 * All figures are aggregates. No student is identified in the results.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analytics_engine {
    /** @var string[] Categories that count as issues. */
    public const ISSUE_CATEGORIES = ['improve', 'critical'];

    /** @var int Default number of issues returned. */
    public const TOP_LIMIT = 5;

    /** @var float Share of the class average above which a grader's point adjustments are flagged. */
    public const DEVIATION_THRESHOLD = 0.25;

    /**
     * Whether class insights are switched on for the site.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)get_config('assignfeedback_quickclip', 'analytics');
    }

    /**
     * Students the current user may see in an assignment. With separate groups these are the members of the own groups.
     *
     * @param \assign $assign Assignment.
     * @return int[]|null User ids, null without a limit.
     */
    public static function get_visible_students(\assign $assign): ?array {
        $cm = $assign->get_course_module();
        if (
            groups_get_activity_groupmode($cm, $assign->get_course()) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $assign->get_context())
        ) {
            return null;
        }
        $groups = groups_get_activity_allowed_groups($cm);
        return $groups ? array_map('intval', array_keys(groups_get_groups_members(array_keys($groups)))) : [];
    }

    /**
     * Condition that limits the use records to some students.
     *
     * @param int[]|null $userids User ids, null without a limit.
     * @param string $column Column with the student.
     * @return array SQL that starts with AND, or an empty string, and its parameters.
     */
    protected static function student_condition(?array $userids, string $column): array {
        global $DB;
        if ($userids === null) {
            return ['', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'student', true, 0);
        return [" AND $column $insql", $params];
    }

    /**
     * Totals of one assignment.
     *
     * @param int $assignmentid assign.id
     * @param int[]|null $userids Students to count, null for all.
     * @return stdClass students (with at least one snippet), uses, snippets (distinct), graders.
     */
    public static function get_summary(int $assignmentid, ?array $userids = null): stdClass {
        global $DB;

        [$students, $params] = self::student_condition($userids, 'userid');
        $sql = "SELECT COUNT(1) AS uses,
                       COUNT(DISTINCT userid) AS students,
                       COUNT(DISTINCT snippetid) AS snippets,
                       COUNT(DISTINCT graderid) AS graders
                  FROM {" . snippet_manager::USAGE_TABLE . "}
                 WHERE assignment = :assignment $students";
        $row = $DB->get_record_sql($sql, ['assignment' => $assignmentid] + $params);

        return (object)[
            'students' => (int)($row->students ?? 0),
            'uses' => (int)($row->uses ?? 0),
            'snippets' => (int)($row->snippets ?? 0),
            'graders' => (int)($row->graders ?? 0),
        ];
    }

    /**
     * Most frequent issues of an assignment, by the number of students whose feedback contains them.
     *
     * Personal snippets of other graders are private, so they appear under a neutral title or not at all.
     *
     * @param int $assignmentid assign.id
     * @param int $limit Largest number of issues.
     * @param string[] $categories Snippet categories that count.
     * @param bool $otherspersonal Whether personal snippets of other graders are included, under a neutral title.
     * @param int[]|null $userids Students to count, null for all.
     * @return stdClass[] snippetid, title, category, pointdelta, students, share (percent of students with feedback).
     */
    public static function get_top_issues(
        int $assignmentid,
        int $limit = self::TOP_LIMIT,
        array $categories = self::ISSUE_CATEGORIES,
        bool $otherspersonal = true,
        ?array $userids = null
    ): array {
        global $DB, $USER;

        $categories = array_values(array_intersect($categories, snippet_manager::CATEGORIES));
        if (!$categories || $limit <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($categories, SQL_PARAMS_NAMED, 'cat');
        [$visible, $studentparams] = self::student_condition($userids, 'u.userid');
        $params += ['assignment' => $assignmentid] + $studentparams;
        if (!$otherspersonal) {
            $visible .= ' AND (b.scope <> :userscope OR b.userid = :viewer)';
            $params += ['userscope' => snippet_manager::SCOPE_USER, 'viewer' => (int)$USER->id];
        }

        $sql = "SELECT b.id, b.scope, b.userid, b.title, b.category, b.pointdelta, COUNT(DISTINCT u.userid) AS students
                  FROM {" . snippet_manager::USAGE_TABLE . "} u
                  JOIN {" . snippet_manager::TABLE . "} b ON b.id = u.snippetid
                 WHERE u.assignment = :assignment AND b.category $insql $visible
              GROUP BY b.id, b.scope, b.userid, b.title, b.category, b.pointdelta
              ORDER BY COUNT(DISTINCT u.userid) DESC, b.id ASC";
        $rows = $DB->get_records_sql($sql, $params, 0, $limit);

        $total = self::get_summary($assignmentid, $userids)->students;
        $issues = [];
        foreach ($rows as $row) {
            $students = (int)$row->students;
            $private = $row->scope === snippet_manager::SCOPE_USER && (int)$row->userid !== (int)$USER->id;
            $issues[] = (object)[
                'snippetid' => (int)$row->id,
                'title' => $private ? get_string('otherspersonal', 'assignfeedback_quickclip')
                    : format_string($row->title, true, ['escape' => false]),
                'category' => $row->category,
                'pointdelta' => $row->pointdelta === null ? null : round((float)$row->pointdelta, 2),
                'students' => $students,
                'share' => $total > 0 ? (int)round($students * 100 / $total) : 0,
            ];
        }
        return $issues;
    }

    /**
     * Snippet use per grader, compared with the whole marking team.
     *
     * A grader is flagged when their average point adjustment per student differs from the team average
     * by more than DEVIATION_THRESHOLD of its size, or by more than one point when the team average is small.
     *
     * @param int $assignmentid assign.id
     * @param int[]|null $userids Students to count, null for all.
     * @return stdClass[] graderid, fullname, students, uses, perstudent, categories, avgdelta, deviation, flagged.
     */
    public static function get_grader_consistency(int $assignmentid, ?array $userids = null): array {
        global $DB;

        [$visible, $params] = self::student_condition($userids, 'u.userid');
        $sql = "SELECT u.graderid,
                       COUNT(1) AS uses,
                       COUNT(DISTINCT u.userid) AS students,
                       SUM(CASE WHEN b.category = 'strength' THEN 1 ELSE 0 END) AS nstrength,
                       SUM(CASE WHEN b.category = 'improve' THEN 1 ELSE 0 END) AS nimprove,
                       SUM(CASE WHEN b.category = 'critical' THEN 1 ELSE 0 END) AS ncritical,
                       SUM(CASE WHEN b.category = 'resource' THEN 1 ELSE 0 END) AS nresource,
                       SUM(COALESCE(b.pointdelta, 0)) AS deltasum
                  FROM {" . snippet_manager::USAGE_TABLE . "} u
                  JOIN {" . snippet_manager::TABLE . "} b ON b.id = u.snippetid
                 WHERE u.assignment = :assignment $visible
              GROUP BY u.graderid
              ORDER BY u.graderid";
        $rows = $DB->get_records_sql($sql, ['assignment' => $assignmentid] + $params);
        if (!$rows) {
            return [];
        }

        $students = array_sum(array_column($rows, 'students'));
        $teamdelta = $students > 0 ? array_sum(array_column($rows, 'deltasum')) / $students : 0.0;
        $tolerance = max(1.0, abs($teamdelta) * self::DEVIATION_THRESHOLD);

        $graders = [];
        foreach ($rows as $row) {
            $count = max(1, (int)$row->students);
            $avgdelta = round((float)$row->deltasum / $count, 2);
            $deviation = round($avgdelta - $teamdelta, 2);
            $graders[] = (object)[
                'graderid' => (int)$row->graderid,
                'fullname' => self::get_grader_name((int)$row->graderid),
                'students' => (int)$row->students,
                'uses' => (int)$row->uses,
                'perstudent' => round((int)$row->uses / $count, 2),
                'categories' => [
                    'strength' => (int)$row->nstrength,
                    'improve' => (int)$row->nimprove,
                    'critical' => (int)$row->ncritical,
                    'resource' => (int)$row->nresource,
                ],
                'avgdelta' => $avgdelta,
                'deviation' => $deviation,
                'flagged' => count($rows) > 1 && abs($deviation) > $tolerance,
            ];
        }
        return $graders;
    }

    /**
     * Display name of a grader, empty when the account no longer exists.
     *
     * @param int $userid Grader.
     * @return string
     */
    protected static function get_grader_name(int $userid): string {
        $user = $userid > 0 ? \core_user::get_user($userid) : false;
        return $user && empty($user->deleted) ? fullname($user) : '';
    }
}
