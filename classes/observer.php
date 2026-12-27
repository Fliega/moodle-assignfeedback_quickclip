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

namespace assignfeedback_quickclip;

use assignfeedback_quickclip\bank\snippet_manager;

/**
 * Reacts to deleted activities and courses.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Removes the snippets that belonged to a deleted activity or course.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function context_removed(\core\event\base $event): void {
        if ($event instanceof \core\event\course_module_deleted && $event->other['modulename'] !== 'assign') {
            return;
        }
        snippet_manager::delete_orphaned_snippets();
    }
}
