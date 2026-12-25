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
 * Moodle callbacks for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serves voice notes and screen clips attached to QuickClip feedback.
 *
 * Students only get files once their feedback is released; graders always do.
 *
 * @param stdClass $course Course record.
 * @param stdClass $cm Course module record.
 * @param context $context Module context.
 * @param string $filearea quickclip_audio or quickclip_clips.
 * @param array $args Item id (assign_grades.id) followed by the file path.
 * @param bool $forcedownload Whether the browser should download the file.
 * @param array $options Additional send_stored_file() options.
 * @return bool False when the file is not available. Sends the file and exits otherwise.
 */
function assignfeedback_quickclip_pluginfile(
    $course,
    $cm,
    context $context,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
) {
    global $CFG, $DB, $USER;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }
    if (!in_array($filearea, ['quickclip_audio', 'quickclip_clips'], true)) {
        return false;
    }

    require_once($CFG->dirroot . '/mod/assign/locallib.php');
    require_login($course, false, $cm);

    $itemid = (int)array_shift($args);
    $record = $DB->get_record('assign_grades', ['id' => $itemid], 'id, userid, assignment', MUST_EXIST);
    $userid = (int)$record->userid;

    $assign = new assign($context, $cm, $course);
    if ((int)$assign->get_instance()->id !== (int)$record->assignment) {
        return false;
    }
    if (!$assign->can_view_submission($userid)) {
        return false;
    }
    if ($userid !== (int)$USER->id && !groups_user_groups_visible($course, $userid, $cm)) {
        return false;
    }

    // Students see QuickClip feedback only after it has been released through the marking workflow.
    $isgrader = has_capability('mod/assign:grade', $context);
    if (!$isgrader && $userid === (int)$USER->id && $assign->get_instance()->markingworkflow) {
        $flags = $assign->get_user_flags($userid, false);
        if (!$flags || $flags->workflowstate !== ASSIGN_MARKING_WORKFLOW_STATE_RELEASED) {
            return false;
        }
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'assignfeedback_quickclip', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    // Audio and raster images play inline. Anything else is always downloaded.
    $mimetype = (string)$file->get_mimetype();
    $inline = str_starts_with($mimetype, 'audio/')
        || (str_starts_with($mimetype, 'image/') && $mimetype !== 'image/svg+xml');

    send_stored_file($file, DAYSECS, 0, $forcedownload || !$inline, $options);
}
