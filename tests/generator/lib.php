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
 * Data generator for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates snippets and usage records directly, without permission checks.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignfeedback_quickclip_generator extends component_generator_base {
    /** @var int Number of snippets created so far. */
    protected $snippetcount = 0;

    /**
     * Resets the counters between tests.
     *
     * @return void
     */
    public function reset() {
        $this->snippetcount = 0;
    }

    /**
     * Creates a snippet.
     *
     * @param array $record contextid is required; userid defaults to the owner of a user context.
     * @return stdClass
     */
    public function create_snippet(array $record): stdClass {
        global $DB;

        $this->snippetcount++;
        $context = context::instance_by_id($record['contextid']);
        $scopes = [CONTEXT_USER => 'user', CONTEXT_MODULE => 'assign', CONTEXT_COURSE => 'course', CONTEXT_COURSECAT => 'category'];
        $now = time();

        $record = (object)array_merge([
            'scope' => $scopes[$context->contextlevel],
            'userid' => $context->contextlevel == CONTEXT_USER ? $context->instanceid : 0,
            'title' => 'Snippet ' . $this->snippetcount,
            'body' => 'Feedback text ' . $this->snippetcount,
            'bodyformat' => FORMAT_HTML,
            'category' => 'improve',
            'criterionid' => null,
            'pointdelta' => null,
            'hotkey' => null,
            'sortorder' => $this->snippetcount,
            'timecreated' => $now,
            'timemodified' => $now,
        ], $record);
        $record->usermodified = $record->usermodified ?? $record->userid;

        $record->id = $DB->insert_record('assignfeedback_quickclip_bank', $record);
        \assignfeedback_quickclip\bank\snippet_manager::purge_cache((int)$record->contextid);
        return $record;
    }

    /**
     * Creates a usage record.
     *
     * @param array $record assignment, snippetid, userid and graderid.
     * @return stdClass
     */
    public function create_usage(array $record): stdClass {
        global $DB;

        $record = (object)array_merge(['timecreated' => time()], $record);
        $record->id = $DB->insert_record('assignfeedback_quickclip_usage', $record);
        return $record;
    }
}
