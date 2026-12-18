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

namespace assignfeedback_quickclip\event;

use context;
use stdClass;

/**
 * Common behaviour of the snippet library events.
 *
 * The event context is the context that holds the snippet: the grader's user context for personal snippets,
 * the assignment, course or category context for shared ones. Only the scope and category are logged, never
 * the snippet text.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class snippet_base extends \core\event\base {
    /**
     * Sets the CRUD type of the event.
     *
     * @return string c, u or d.
     */
    abstract protected static function get_crud(): string;

    /**
     * Initialises the event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = static::get_crud();
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'assignfeedback_quickclip_bank';
    }

    /**
     * Builds the event for one snippet.
     *
     * @param stdClass $snippet Snippet record.
     * @param context $context Context that holds the snippet.
     * @param int $userid User who acted.
     * @return static
     */
    public static function create_from_snippet(stdClass $snippet, context $context, int $userid): self {
        return static::create([
            'objectid' => (int)$snippet->id,
            'context' => $context,
            'userid' => $userid,
            'other' => [
                'scope' => (string)$snippet->scope,
                'category' => (string)$snippet->category,
            ],
        ]);
    }

    /**
     * Checks the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['scope'])) {
            throw new \coding_exception('The \'scope\' value must be set in other.');
        }
        if (!isset($this->other['category'])) {
            throw new \coding_exception('The \'category\' value must be set in other.');
        }
    }

    /**
     * Restore mapping of the object id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'assignfeedback_quickclip_bank', 'restore' => 'assignfeedback_quickclip_bank'];
    }

    /**
     * Restore mapping of the other values. Scope and category need none.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
