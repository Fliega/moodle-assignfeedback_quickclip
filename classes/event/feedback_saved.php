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

use stdClass;

/**
 * QuickClip feedback was saved for a student.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int assignid: assign.id
 *      - int gradeid: assign_grades.id
 *      - int snippets: number of snippets in the feedback.
 *      - int voice: 1 when a voice note is attached.
 *      - int clips: number of screen clips.
 * }
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback_saved extends \core\event\base {
    /**
     * Initialises the event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'assignfeedback_quickclip_grade';
    }

    /**
     * Builds the event for a saved feedback record.
     *
     * @param \assign $assign Assignment.
     * @param stdClass $feedback assignfeedback_quickclip_grade record.
     * @param stdClass $grade assign_grades record.
     * @param array $counts snippets, voice and clips.
     * @return self
     */
    public static function create_from_feedback(\assign $assign, stdClass $feedback, stdClass $grade, array $counts): self {
        $event = self::create([
            'objectid' => (int)$feedback->id,
            'context' => $assign->get_context(),
            'relateduserid' => (int)$grade->userid,
            'other' => [
                'assignid' => (int)$assign->get_instance()->id,
                'gradeid' => (int)$grade->id,
                'snippets' => (int)($counts['snippets'] ?? 0),
                'voice' => (int)!empty($counts['voice']),
                'clips' => (int)($counts['clips'] ?? 0),
            ],
        ]);
        if ($assign->is_blind_marking()) {
            $event->data['anonymous'] = 1;
        }
        return $event;
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventfeedbacksaved', 'assignfeedback_quickclip');
    }

    /**
     * Description of the event for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' saved QuickClip feedback for the user with id '$this->relateduserid' " .
            "in the assignment with course module id '$this->contextinstanceid'.";
    }

    /**
     * Link to the grader for this student.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/assign/view.php', [
            'id' => $this->contextinstanceid,
            'action' => 'grader',
            'userid' => $this->relateduserid,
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
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if ($this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE.');
        }
        foreach (['assignid', 'gradeid'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    /**
     * Restore mapping of the object id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'assignfeedback_quickclip_grade', 'restore' => 'assignfeedback_quickclip_grade'];
    }

    /**
     * Restore mapping of the other values.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'assignid' => ['db' => 'assign', 'restore' => 'assign'],
            'gradeid' => ['db' => 'assign_grades', 'restore' => 'grade'],
        ];
    }
}
