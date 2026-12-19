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

/**
 * Behat data generator for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates snippets and snippet usage for acceptance tests.
 *
 * Snippets name their library in the "library" column: "personal" with "owner" (username), "assignment" with
 * "assignment" (activity name or idnumber), "course" with "course" (short name) or "department" with
 * "department" (category idnumber).
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_assignfeedback_quickclip_generator extends behat_generator_base {
    /**
     * Entities that Behat can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'snippets' => [
                'singular' => 'snippet',
                'datagenerator' => 'snippet',
                'required' => ['library', 'title'],
            ],
            'snippet uses' => [
                'singular' => 'snippet use',
                'datagenerator' => 'usage',
                'required' => ['assignment', 'snippet', 'student', 'grader'],
                'switchids' => ['student' => 'userid', 'grader' => 'graderid'],
            ],
        ];
    }

    /**
     * User id of a student, from the username.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_student_id(string $username): int {
        return (int)$this->get_user_id($username);
    }

    /**
     * User id of a grader, from the username.
     *
     * @param string $username Username.
     * @return int
     */
    protected function get_grader_id(string $username): int {
        return (int)$this->get_user_id($username);
    }

    /**
     * Resolves the library of a snippet to its context and owner.
     *
     * @param array $data Row of the table.
     * @return array
     */
    protected function preprocess_snippet(array $data): array {
        $library = $data['library'];
        unset($data['library']);
        switch ($library) {
            case 'personal':
                $userid = $this->get_user_id($data['owner']);
                $data['contextid'] = context_user::instance($userid)->id;
                $data['userid'] = $userid;
                break;
            case 'assignment':
                $cm = $this->get_cm_by_activity_name('assign', $data['assignment']);
                $data['contextid'] = context_module::instance($cm->id)->id;
                break;
            case 'course':
                $data['contextid'] = context_course::instance($this->get_course_id($data['course']))->id;
                break;
            case 'department':
                $data['contextid'] = context_coursecat::instance($this->get_category_id($data['department']))->id;
                break;
            default:
                throw new coding_exception("Unknown snippet library '{$library}'. Use personal, assignment, course or department.");
        }
        if (isset($data['owner']) && $library !== 'personal') {
            $data['usermodified'] = $this->get_user_id($data['owner']);
        }
        unset($data['owner'], $data['assignment'], $data['course'], $data['department']);

        foreach (['pointdelta', 'hotkey', 'criterionid'] as $optional) {
            if (isset($data[$optional]) && $data[$optional] === '') {
                unset($data[$optional]);
            }
        }
        if (!empty($data['body']) && empty($data['bodyformat'])) {
            $data['bodyformat'] = FORMAT_MOODLE;
        }
        return $data;
    }

    /**
     * Resolves the assignment and snippet of a usage record.
     *
     * @param array $data Row of the table.
     * @return array
     */
    protected function preprocess_usage(array $data): array {
        global $DB;

        $assignmentid = (int)$this->get_cm_by_activity_name('assign', $data['assignment'])->instance;
        $snippet = $DB->get_record('assignfeedback_quickclip_bank', ['title' => $data['snippet']], 'id', MUST_EXIST);
        return [
            'assignment' => $assignmentid,
            'snippetid' => (int)$snippet->id,
            'userid' => $data['userid'],
            'graderid' => $data['graderid'],
        ];
    }
}
