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

/**
 * The snippets of one QuickClip library were put in a new order.
 *
 * The event context is the context that holds the library: the grader's user context for personal snippets,
 * the assignment, course or category context for shared ones.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string scope: user, assign, course or category.
 *      - int count: number of snippets in the library.
 * }
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snippets_reordered extends \core\event\base {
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
     * Builds the event for one library.
     *
     * @param string $scope user, assign, course or category.
     * @param context $context Context that holds the library.
     * @param int $userid User who reordered the library.
     * @param int $count Number of snippets in the library.
     * @return self
     */
    public static function create_from_scope(string $scope, context $context, int $userid, int $count): self {
        return self::create([
            'context' => $context,
            'userid' => $userid,
            'other' => [
                'scope' => $scope,
                'count' => $count,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsnippetsreordered', 'assignfeedback_quickclip');
    }

    /**
     * Description of the event for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' reordered the {$this->other['count']} snippets of the " .
            "{$this->other['scope']} QuickClip library.";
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
        if (!isset($this->other['count'])) {
            throw new \coding_exception('The \'count\' value must be set in other.');
        }
    }

    /**
     * Restore mapping of the other values. Scope and count need none.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
