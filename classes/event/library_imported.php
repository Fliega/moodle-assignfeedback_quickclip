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
 * A file was imported into a QuickClip snippet library.
 *
 * The event context is the context that holds the library: the grader's user context for personal snippets,
 * the assignment, course or category context for shared ones. Only counts are logged, never snippet text.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string scope: user, assign, course or category.
 *      - string mode: merge or replace.
 *      - int added: snippets added.
 *      - int updated: snippets changed.
 *      - int removed: snippets deleted.
 * }
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library_imported extends \core\event\base {
    /** @var string[] Keys required in other. */
    protected const OTHER = ['scope', 'mode', 'added', 'updated', 'removed'];

    /**
     * Initialises the event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Builds the event for one import.
     *
     * @param string $scope user, assign, course or category.
     * @param context $context Context that holds the library.
     * @param int $userid User who imported the file.
     * @param string $mode merge or replace.
     * @param stdClass $result Counts: added, updated, removed.
     * @return self
     */
    public static function create_from_result(string $scope, context $context, int $userid, string $mode, stdClass $result): self {
        return self::create([
            'context' => $context,
            'userid' => $userid,
            'other' => [
                'scope' => $scope,
                'mode' => $mode,
                'added' => (int)$result->added,
                'updated' => (int)$result->updated,
                'removed' => (int)$result->removed,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventlibraryimported', 'assignfeedback_quickclip');
    }

    /**
     * Description of the event for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' imported a file into the {$this->other['scope']} QuickClip library " .
            "({$this->other['mode']}): {$this->other['added']} snippets added, {$this->other['updated']} updated " .
            "and {$this->other['removed']} deleted.";
    }

    /**
     * Checks the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (self::OTHER as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    /**
     * Restore mapping of the other values. Scope, mode and counts need none.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
