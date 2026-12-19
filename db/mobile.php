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
 * Moodle app support for QuickClip feedback.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;

$addons = [
    'assignfeedback_quickclip' => [
        'handlers' => [
            'quickclip' => [
                'delegate' => 'AddonModAssignFeedbackDelegate',
                'method' => 'mobile_feedback_view',
                'offlinefunctions' => [
                    'mobile_feedback_view' => [],
                ],
                'styles' => [
                    'url' => $CFG->wwwroot . '/mod/assign/feedback/quickclip/mobile.css',
                    'version' => 2026121900,
                ],
            ],
        ],
        'lang' => [
            ['pluginname', 'assignfeedback_quickclip'],
            ['transcript', 'assignfeedback_quickclip'],
            ['voicenote', 'assignfeedback_quickclip'],
            ['screenclips', 'assignfeedback_quickclip'],
        ],
    ],
];
