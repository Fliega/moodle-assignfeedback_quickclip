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
 * Backup of QuickClip feedback, voice notes, screen clips and snippet usage.
 *
 * The assignment snippet library travels in the assignment settings, which are backed up with or without user data;
 * see \assignfeedback_quickclip\bank\bank_mirror.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assignfeedback_quickclip_subplugin extends backup_subplugin {
    /**
     * Structure attached to each grade.
     *
     * @return backup_subplugin_element
     */
    protected function define_grade_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());

        $feedback = new backup_nested_element('feedback_quickclip', null, [
            'grade', 'renderedhtml', 'renderedformat', 'snippetsjson', 'transcript', 'transcriptdraft',
            'audioduration', 'timecreated', 'timemodified',
        ]);
        $usages = new backup_nested_element('quickclip_usages');
        $usage = new backup_nested_element('quickclip_usage', ['id'], ['snippetid', 'userid', 'graderid', 'timecreated']);

        $subplugin->add_child($wrapper);
        $wrapper->add_child($feedback);
        $wrapper->add_child($usages);
        $usages->add_child($usage);

        $feedback->set_source_table('assignfeedback_quickclip_grade', ['grade' => backup::VAR_PARENTID]);

        // Usage records belong to a student, not to one attempt: back them up with the latest grade only.
        $usage->set_source_sql("
            SELECT u.id, u.snippetid, u.userid, u.graderid, u.timecreated
              FROM {assignfeedback_quickclip_usage} u
              JOIN {assign_grades} g ON g.assignment = u.assignment AND g.userid = u.userid
             WHERE g.id = ?
                   AND g.attemptnumber = (
                       SELECT MAX(g2.attemptnumber)
                         FROM {assign_grades} g2
                        WHERE g2.assignment = g.assignment AND g2.userid = g.userid
                   )
          ORDER BY u.id", [backup::VAR_PARENTID]);

        $usage->annotate_ids('user', 'userid');
        $usage->annotate_ids('user', 'graderid');
        $feedback->annotate_files('assignfeedback_quickclip', 'quickclip_audio', 'grade');
        $feedback->annotate_files('assignfeedback_quickclip', 'quickclip_clips', 'grade');

        return $subplugin;
    }
}
