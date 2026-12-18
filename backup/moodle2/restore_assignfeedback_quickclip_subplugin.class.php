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
 * Restore of QuickClip feedback, voice notes, screen clips, snippet usage and the assignment snippet library.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assignfeedback_quickclip_subplugin extends restore_subplugin {
    /**
     * Paths handled below each grade.
     *
     * @return restore_path_element[]
     */
    protected function define_grade_subplugin_structure() {
        return [
            new restore_path_element($this->get_namefor('grade'), $this->get_pathfor('/feedback_quickclip')),
            new restore_path_element($this->get_namefor('usage'), $this->get_pathfor('/quickclip_usages/quickclip_usage')),
        ];
    }

    /**
     * Restores the feedback of one grade with its files.
     *
     * @param array $data Backed up record.
     * @return void
     */
    public function process_assignfeedback_quickclip_grade($data) {
        global $DB;

        $data = (object)$data;
        $oldgradeid = $data->grade;
        $data->assignment = $this->get_new_parentid('assign');
        $data->grade = $this->get_mappingid('grade', $oldgradeid);
        if (!$data->grade || $DB->record_exists('assignfeedback_quickclip_grade', ['grade' => $data->grade])) {
            return;
        }

        $newid = $DB->insert_record('assignfeedback_quickclip_grade', $data);
        $this->set_mapping('assignfeedback_quickclip_grade', $oldgradeid, $newid);
        $this->add_related_files('assignfeedback_quickclip', 'quickclip_audio', 'grade', null, $oldgradeid);
        $this->add_related_files('assignfeedback_quickclip', 'quickclip_clips', 'grade', null, $oldgradeid);
    }

    /**
     * Restores one usage record. Snippet ids are corrected once the whole assignment is restored.
     *
     * @param array $data Backed up record.
     * @return void
     */
    public function process_assignfeedback_quickclip_usage($data) {
        global $DB;

        $data = (object)$data;
        $data->assignment = $this->get_new_parentid('assign');
        $data->userid = $this->get_mappingid('user', $data->userid);
        $data->graderid = (int)$this->get_mappingid('user', $data->graderid, 0);
        if (!$data->userid) {
            return;
        }
        $DB->insert_record('assignfeedback_quickclip_usage', $data);
    }

    /**
     * Imports the assignment snippet library and points restored feedback and usage records at it.
     *
     * Runs after the whole restore, when rubrics and marking guides exist, so linked criteria are found again.
     *
     * @return void
     */
    public function after_restore_grade() {
        $context = context_module::instance($this->task->get_moduleid());
        \assignfeedback_quickclip\bank\bank_mirror::import($context, (bool)$this->task->is_samesite());
    }
}
