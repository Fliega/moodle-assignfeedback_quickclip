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

/**
 * A feedback snippet was created.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string scope: user, assign, course or category.
 *      - string category: strength, improve, critical or resource.
 * }
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snippet_created extends snippet_base {
    /**
     * CRUD type of the event.
     *
     * @return string
     */
    protected static function get_crud(): string {
        return 'c';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsnippetcreated', 'assignfeedback_quickclip');
    }

    /**
     * Description of the event for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' created the {$this->other['scope']} QuickClip snippet with id '$this->objectid'.";
    }
}
