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

namespace assignfeedback_quickclip\bank;

use context_module;
use stdClass;

/**
 * Keeps a copy of the assignment snippets in the assignment settings so they travel with every backup.
 *
 * Moodle backs up assignment feedback plugins only together with user data, while the settings of each plugin are
 * always included. The assignment library is therefore copied into the plugin setting "bank" whenever it changes.
 * After a restore or duplication the copy still names the context it came from; import() then creates the snippets
 * in the new assignment and points restored feedback and usage records at them.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bank_mirror {
    /** @var string Name of the assignment plugin setting that holds the copy. */
    public const CONFIG = 'bank';

    /** @var int Format version of the copy. */
    public const VERSION = 1;

    /** @var array<int, bool> Contexts checked during this request. */
    protected static $checked = [];

    /**
     * Assignment id of a module context.
     *
     * @param context_module $context Assignment module context.
     * @return int 0 when the module is not an assignment.
     */
    public static function get_assignment_id(context_module $context): int {
        global $DB;

        $sql = "SELECT cm.instance
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE cm.id = :cmid";
        return (int)$DB->get_field_sql($sql, ['modname' => 'assign', 'cmid' => $context->instanceid]);
    }

    /**
     * Writes the current assignment library into the plugin setting, or removes the setting when it is empty.
     *
     * @param context_module $context Assignment module context.
     * @return void
     */
    public static function sync(context_module $context): void {
        global $DB;

        $assignmentid = self::get_assignment_id($context);
        if (!$assignmentid) {
            return;
        }
        $conditions = [
            'assignment' => $assignmentid,
            'plugin' => 'quickclip',
            'subtype' => 'assignfeedback',
            'name' => self::CONFIG,
        ];

        $snippets = [];
        $definition = self::get_active_definition($context);
        foreach (snippet_manager::get_context_snippets((int)$context->id) as $snippet) {
            $snippets[] = [
                'id' => $snippet->id,
                'title' => $snippet->title,
                'body' => $snippet->body,
                'bodyformat' => $snippet->bodyformat,
                'category' => $snippet->category,
                'pointdelta' => $snippet->pointdelta,
                'hotkey' => $snippet->hotkey,
                'sortorder' => $snippet->sortorder,
                'criterion' => self::describe_criterion($definition, $snippet->criterionid),
            ];
        }

        $existing = $DB->get_record('assign_plugin_config', $conditions);
        if (!$snippets) {
            if ($existing) {
                $DB->delete_records('assign_plugin_config', ['id' => $existing->id]);
            }
            return;
        }

        $value = json_encode(['version' => self::VERSION, 'contextid' => (int)$context->id, 'snippets' => $snippets]);
        if ($existing) {
            if ($existing->value !== $value) {
                $DB->set_field('assign_plugin_config', 'value', $value, ['id' => $existing->id]);
            }
        } else {
            $DB->insert_record('assign_plugin_config', (object)($conditions + ['value' => $value]));
        }
    }

    /**
     * Reads the stored copy of an assignment.
     *
     * @param int $assignmentid assign.id
     * @return array|null Decoded copy, null when there is none or it cannot be read.
     */
    public static function read(int $assignmentid): ?array {
        global $DB;

        $value = $DB->get_field('assign_plugin_config', 'value', [
            'assignment' => $assignmentid,
            'plugin' => 'quickclip',
            'subtype' => 'assignfeedback',
            'name' => self::CONFIG,
        ]);
        if (!$value) {
            return null;
        }
        $data = json_decode((string)$value, true);
        if (!is_array($data) || (int)($data['version'] ?? 0) !== self::VERSION || !is_array($data['snippets'] ?? null)) {
            return null;
        }
        return $data;
    }

    /**
     * Imports the copied library once when the copy was made in another context.
     *
     * Called whenever the library of an assignment is read or changed, so an assignment restored or duplicated
     * without user data gets its snippets the first time a grader opens it.
     *
     * @param context_module $context Assignment module context.
     * @return void
     */
    public static function ensure_current(context_module $context): void {
        $contextid = (int)$context->id;
        if (isset(self::$checked[$contextid])) {
            return;
        }
        $assignmentid = self::get_assignment_id($context);
        $copy = $assignmentid ? self::read($assignmentid) : null;
        if ($copy && (int)$copy['contextid'] !== $contextid) {
            self::import($context, null);
        }
        self::$checked[$contextid] = true;
    }

    /**
     * Creates the copied snippets in an assignment and points its feedback and usage records at them.
     *
     * References to snippets that are not part of the copy are kept on the same site when the snippet still exists.
     * Otherwise feedback keeps the category and point adjustment of the reference without a snippet id, and the
     * usage record is removed. Without a known origin, other references are left as they are.
     *
     * @param context_module $context Assignment module context of the restored assignment.
     * @param bool|null $samesite Whether the backup was made on this site, null when unknown.
     * @return array<int, int> Old snippet id => new snippet id.
     */
    public static function import(context_module $context, ?bool $samesite): array {
        global $DB;

        $assignmentid = self::get_assignment_id($context);
        if (!$assignmentid) {
            return [];
        }

        $factory = \core\lock\lock_config::get_lock_factory('assignfeedback_quickclip');
        $lock = $factory->get_lock('bank_' . $context->id, 10);
        if (!$lock) {
            throw new \moodle_exception('errorbusy', 'assignfeedback_quickclip');
        }

        $map = [];
        try {
            $copy = self::read($assignmentid);
            $transaction = $DB->start_delegated_transaction();
            try {
                if ($copy && (int)$copy['contextid'] !== (int)$context->id) {
                    $map = self::create_snippets($context, $copy['snippets']);
                }
                self::remap_references($assignmentid, $map, $samesite, $context->get_parent_context_ids(true));
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                if (!$transaction->is_disposed()) {
                    $transaction->rollback($e);
                }
                throw $e;
            }
            snippet_manager::purge_cache((int)$context->id);
            self::sync($context);
        } finally {
            $lock->release();
        }
        self::$checked[(int)$context->id] = true;
        return $map;
    }

    /**
     * Inserts copied snippets into an assignment context.
     *
     * @param context_module $context Assignment module context.
     * @param array $snippets Snippets from the copy.
     * @return array<int, int> Old snippet id => new snippet id.
     */
    protected static function create_snippets(context_module $context, array $snippets): array {
        global $DB;

        $definition = self::get_active_definition($context);
        $now = time();
        $map = [];
        foreach ($snippets as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            try {
                $record = snippet_manager::clean_data((object)[
                    'title' => $entry['title'] ?? '',
                    'body' => $entry['body'] ?? '',
                    'bodyformat' => $entry['bodyformat'] ?? FORMAT_HTML,
                    'category' => $entry['category'] ?? 'improve',
                    'pointdelta' => $entry['pointdelta'] ?? null,
                    'hotkey' => $entry['hotkey'] ?? null,
                ]);
            } catch (\invalid_parameter_exception $e) {
                continue;
            }
            $record->criterionid = self::find_criterion($definition, $entry['criterion'] ?? null);
            $record->scope = snippet_manager::SCOPE_ASSIGN;
            $record->contextid = (int)$context->id;
            $record->userid = 0;
            $record->usermodified = 0;
            $record->sortorder = max(0, (int)($entry['sortorder'] ?? 0));
            $record->timecreated = $now;
            $record->timemodified = $now;

            $newid = (int)$DB->insert_record(snippet_manager::TABLE, $record);
            if (!empty($entry['id'])) {
                $map[(int)$entry['id']] = $newid;
            }
        }
        return $map;
    }

    /**
     * Points restored feedback and usage records of an assignment at the imported snippets.
     *
     * @param int $assignmentid assign.id
     * @param int[] $map Old snippet id => new snippet id.
     * @param bool|null $samesite True keeps existing references to other snippets, false detaches them, null keeps them.
     * @param int[] $contextids Contexts whose shared snippets are kept on the same site: the assignment and its parents.
     * @return void
     */
    public static function remap_references(int $assignmentid, array $map, ?bool $samesite, array $contextids = []): void {
        $resolve = new snippet_resolver($map, $samesite, $contextids);
        self::remap_feedback($assignmentid, $resolve);
        self::remap_usage($assignmentid, $resolve);
    }

    /**
     * Rewrites the snippet references stored with the feedback of an assignment.
     *
     * @param int $assignmentid assign.id
     * @param snippet_resolver $resolve Old snippet id => new snippet id, 0 to detach.
     * @return void
     */
    protected static function remap_feedback(int $assignmentid, snippet_resolver $resolve): void {
        global $DB;

        $grades = $DB->get_recordset('assignfeedback_quickclip_grade', ['assignment' => $assignmentid], 'id', 'id, snippetsjson');
        foreach ($grades as $grade) {
            $entries = json_decode((string)$grade->snippetsjson, true);
            if (!is_array($entries)) {
                continue;
            }
            $changed = false;
            foreach ($entries as $key => $entry) {
                $id = (int)($entry['id'] ?? 0);
                $newid = $resolve($id);
                if ($newid !== $id) {
                    $entries[$key]['id'] = $newid;
                    $changed = true;
                }
            }
            if ($changed) {
                $DB->set_field('assignfeedback_quickclip_grade', 'snippetsjson', json_encode(array_values($entries)), [
                    'id' => $grade->id,
                ]);
            }
        }
        $grades->close();
    }

    /**
     * Rewrites the snippet ids of the usage records of an assignment and removes those without a snippet.
     *
     * @param int $assignmentid assign.id
     * @param snippet_resolver $resolve Old snippet id => new snippet id, 0 to detach.
     * @return void
     */
    protected static function remap_usage(int $assignmentid, snippet_resolver $resolve): void {
        global $DB;

        $usages = $DB->get_records_menu(snippet_manager::USAGE_TABLE, ['assignment' => $assignmentid], 'id', 'id, snippetid');
        foreach ($usages as $usageid => $snippetid) {
            $newid = $resolve((int)$snippetid);
            if ($newid === 0) {
                $DB->delete_records(snippet_manager::USAGE_TABLE, ['id' => $usageid]);
            } else if ($newid !== (int)$snippetid) {
                $DB->set_field(snippet_manager::USAGE_TABLE, 'snippetid', $newid, ['id' => $usageid]);
            }
        }
    }

    /**
     * Active rubric or marking guide of an assignment.
     *
     * @param context_module $context Assignment module context.
     * @return stdClass|null id and method, null when advanced grading is not used.
     */
    protected static function get_active_definition(context_module $context): ?stdClass {
        global $DB;

        $sql = "SELECT gd.id, gd.method
                  FROM {grading_definitions} gd
                  JOIN {grading_areas} ga ON ga.id = gd.areaid AND ga.activemethod = gd.method
                 WHERE ga.contextid = :contextid AND ga.component = :component AND ga.areaname = :areaname
                       AND gd.method IN ('rubric', 'guide')";
        $definition = $DB->get_record_sql($sql, [
            'contextid' => $context->id,
            'component' => 'mod_assign',
            'areaname' => 'submissions',
        ]);
        return $definition ?: null;
    }

    /**
     * Criterion table of a grading method.
     *
     * @param string $method rubric or guide.
     * @return string
     */
    protected static function get_criteria_table(string $method): string {
        return $method === 'rubric' ? 'gradingform_rubric_criteria' : 'gradingform_guide_criteria';
    }

    /**
     * Describes a linked criterion by grading method and position, which survive a restore.
     *
     * @param stdClass|null $definition Active grading definition.
     * @param int|null $criterionid Criterion id.
     * @return array|null method and sortorder.
     */
    protected static function describe_criterion(?stdClass $definition, ?int $criterionid): ?array {
        global $DB;

        if (!$definition || !$criterionid) {
            return null;
        }
        $sortorder = $DB->get_field(self::get_criteria_table($definition->method), 'sortorder', [
            'id' => $criterionid,
            'definitionid' => $definition->id,
        ]);
        return $sortorder === false ? null : ['method' => $definition->method, 'sortorder' => (int)$sortorder];
    }

    /**
     * Finds the criterion at the described position of the active grading form.
     *
     * @param stdClass|null $definition Active grading definition.
     * @param mixed $criterion Description from describe_criterion().
     * @return int|null
     */
    protected static function find_criterion(?stdClass $definition, $criterion): ?int {
        global $DB;

        if (!$definition || !is_array($criterion) || ($criterion['method'] ?? '') !== $definition->method) {
            return null;
        }
        $ids = $DB->get_fieldset_select(
            self::get_criteria_table($definition->method),
            'id',
            'definitionid = :definitionid AND sortorder = :sortorder',
            ['definitionid' => $definition->id, 'sortorder' => (int)($criterion['sortorder'] ?? -1)]
        );
        return $ids ? (int)reset($ids) : null;
    }

    /**
     * Forgets which contexts were checked during this request.
     *
     * @return void
     */
    public static function reset(): void {
        self::$checked = [];
    }
}
