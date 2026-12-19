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
 * Web services of the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'assignfeedback_quickclip_get_snippets' => [
        'classname' => \assignfeedback_quickclip\external\get_snippets::class,
        'description' => 'Returns the snippets a grader can insert in an assignment, with placeholders filled for a student.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade',
    ],
    'assignfeedback_quickclip_save_snippet' => [
        'classname' => \assignfeedback_quickclip\external\save_snippet::class,
        'description' => 'Creates or changes a snippet in one of the grader\'s libraries.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:manageownsnippets, '
            . 'assignfeedback/quickclip:managesharedsnippets, assignfeedback/quickclip:managecategorysnippets',
    ],
    'assignfeedback_quickclip_delete_snippet' => [
        'classname' => \assignfeedback_quickclip\external\delete_snippet::class,
        'description' => 'Deletes a snippet.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:manageownsnippets, '
            . 'assignfeedback/quickclip:managesharedsnippets, assignfeedback/quickclip:managecategorysnippets',
    ],
    'assignfeedback_quickclip_reorder_snippets' => [
        'classname' => \assignfeedback_quickclip\external\reorder_snippets::class,
        'description' => 'Sets the display order of the snippets of one library.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:manageownsnippets, '
            . 'assignfeedback/quickclip:managesharedsnippets, assignfeedback/quickclip:managecategorysnippets',
    ],
    'assignfeedback_quickclip_export_library' => [
        'classname' => \assignfeedback_quickclip\external\export_library::class,
        'description' => 'Exports the snippets of one library as a file.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade',
    ],
    'assignfeedback_quickclip_import_library' => [
        'classname' => \assignfeedback_quickclip\external\import_library::class,
        'description' => 'Imports a library file into one snippet library, merging or replacing.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:manageownsnippets, '
            . 'assignfeedback/quickclip:managesharedsnippets, assignfeedback/quickclip:managecategorysnippets',
    ],
    'assignfeedback_quickclip_get_analytics' => [
        'classname' => \assignfeedback_quickclip\external\get_analytics::class,
        'description' => 'Returns the class insights of an assignment.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:viewanalytics',
    ],
    'assignfeedback_quickclip_draft_announcement' => [
        'classname' => \assignfeedback_quickclip\external\draft_announcement::class,
        'description' => 'Drafts a course announcement about the most frequent issues of an assignment.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/quickclip:viewanalytics',
    ],
];
