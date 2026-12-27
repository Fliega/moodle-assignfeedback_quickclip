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
 * Upgrade steps for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion Version installed before the upgrade.
 * @return bool
 */
function xmldb_assignfeedback_quickclip_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026121802) {
        // Transcripts are now drafted by a Whisper-compatible service; the former option had no backend.
        if (get_config('assignfeedback_quickclip', 'transcription') === 'coreai') {
            set_config('transcription', 'none', 'assignfeedback_quickclip');
        }

        // Copy existing assignment snippets into the assignment settings so backups include them.
        $contextids = $DB->get_fieldset_select(
            'assignfeedback_quickclip_bank',
            'DISTINCT contextid',
            'scope = :scope',
            ['scope' => 'assign']
        );
        foreach ($contextids as $contextid) {
            $context = context::instance_by_id((int)$contextid, IGNORE_MISSING);
            if ($context instanceof context_module) {
                \assignfeedback_quickclip\bank\bank_mirror::sync($context);
            }
        }

        upgrade_plugin_savepoint(true, 2026121802, 'assignfeedback', 'quickclip');
    }

    if ($oldversion < 2026122301) {
        // Automatic transcripts are held back from students until a grader has saved them.
        $table = new xmldb_table('assignfeedback_quickclip_grade');
        $field = new xmldb_field('transcriptdraft', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'transcript');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122301, 'assignfeedback', 'quickclip');
    }

    if ($oldversion < 2026122601) {
        // The snippets of deleted courses were kept.
        \assignfeedback_quickclip\bank\snippet_manager::delete_orphaned_snippets();
        upgrade_plugin_savepoint(true, 2026122601, 'assignfeedback', 'quickclip');
    }

    return true;
}
