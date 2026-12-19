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

use assignfeedback_quickclip\event\library_exported;
use assignfeedback_quickclip\event\library_imported;
use context;
use context_module;
use core_text;
use invalid_parameter_exception;
use moodle_exception;
use stdClass;

/**
 * Exports one snippet library to a file and imports such a file into a library, merging or replacing.
 *
 * The file is JSON that carries the snippets only: no user, course or site details. Linked rubric or marking
 * guide criteria travel by name and are linked again when the receiving assignment has a criterion of that name.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library_transfer {
    /** @var string Format name written into every file. */
    public const FORMAT = 'assignfeedback_quickclip_library';

    /** @var int Newest file version this release reads and the one it writes. */
    public const VERSION = 1;

    /** @var int Most snippets one file may hold. */
    public const MAX_SNIPPETS = 500;

    /** @var int Largest file in bytes. */
    public const MAX_BYTES = 8388608;

    /** @var string Adds snippets whose title is not in the library yet and keeps every existing snippet. */
    public const MODE_MERGE = 'merge';

    /** @var string Makes the library match the file: same titles are updated, missing ones deleted. */
    public const MODE_REPLACE = 'replace';

    /** @var string[] Import modes. */
    public const MODES = [self::MODE_MERGE, self::MODE_REPLACE];

    /** @var string[] Fields compared to tell whether an imported snippet changes an existing one. */
    protected const FIELDS = ['title', 'body', 'bodyformat', 'category', 'pointdelta', 'hotkey', 'criterionid'];

    /**
     * Builds the export file of one library.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param string $scope One of the snippet_manager::SCOPE_* constants.
     * @param int $userid Grader, defaults to the current user.
     * @return array filename, content (JSON) and count.
     * @throws moodle_exception When the user cannot use QuickClip here or the library does not exist.
     */
    public static function export(context_module $context, string $scope, int $userid = 0): array {
        global $USER;

        $userid = $userid ?: (int)$USER->id;
        $scopecontext = self::get_library_context($context, $scope, $userid);
        if (!snippet_manager::can_use($context, $userid)) {
            throw new moodle_exception('errornopermission', 'assignfeedback_quickclip');
        }

        $criteria = snippet_manager::get_criteria($context);
        $entries = [];
        foreach (self::get_library($scopecontext, $scope, $userid) as $snippet) {
            $entries[] = [
                'title' => $snippet->title,
                'body' => $snippet->body,
                'bodyformat' => $snippet->bodyformat,
                'category' => $snippet->category,
                'pointdelta' => $snippet->pointdelta,
                'hotkey' => $snippet->hotkey,
                'criterion' => $snippet->criterionid === null ? null : ($criteria[$snippet->criterionid] ?? null),
            ];
        }
        $document = [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'library' => $scope,
            'exported' => date('c'),
            'snippets' => $entries,
        ];
        $content = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

        library_exported::create_from_scope($scope, $scopecontext, $userid, count($entries))->trigger();
        return [
            'filename' => self::get_filename($scope, $scopecontext),
            'content' => $content,
            'count' => count($entries),
        ];
    }

    /**
     * Imports a library file, or only reports what an import would do.
     *
     * Merge adds the snippets whose title is not in the library yet, at its end, and leaves every existing snippet
     * as it is. Replace makes the library match the file: snippets with the same title are updated in place, so
     * class insights keep their counts, new ones are added, the rest are deleted, and the order follows the file.
     * Titles match without regard to case. A pinned key already taken in the library is dropped.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param string $scope One of the snippet_manager::SCOPE_* constants.
     * @param string $content File content.
     * @param string $mode merge or replace.
     * @param bool $dryrun Only count what would change.
     * @param int $userid Grader, defaults to the current user.
     * @return stdClass total, added, updated, unchanged and removed.
     * @throws moodle_exception When the user lacks permission or the file is not valid.
     */
    public static function import(
        context_module $context,
        string $scope,
        string $content,
        string $mode,
        bool $dryrun = false,
        int $userid = 0
    ): stdClass {
        global $USER;

        $userid = $userid ?: (int)$USER->id;
        if (!in_array($mode, self::MODES, true)) {
            throw new moodle_exception('errorimportmode', 'assignfeedback_quickclip');
        }
        $scopecontext = self::get_library_context($context, $scope, $userid);
        if (!snippet_manager::can_manage_scope($scope, $scopecontext, $context, $userid)) {
            throw new moodle_exception('errornopermission', 'assignfeedback_quickclip');
        }
        if ($scope === snippet_manager::SCOPE_ASSIGN) {
            bank_mirror::ensure_current($context);
        }
        $entries = self::parse($content, $context);

        if ($dryrun) {
            $plan = self::plan($entries, self::get_library($scopecontext, $scope, $userid), $mode);
            return self::summarise($plan, count($entries));
        }

        $factory = \core\lock\lock_config::get_lock_factory('assignfeedback_quickclip');
        $lock = $factory->get_lock('library_' . $scopecontext->id, 10);
        if (!$lock) {
            throw new moodle_exception('errorbusy', 'assignfeedback_quickclip');
        }
        try {
            $plan = self::plan($entries, self::get_library($scopecontext, $scope, $userid), $mode);
            self::apply($plan, $scope, $scopecontext, $userid);
        } finally {
            $lock->release();
        }
        snippet_manager::purge_cache((int)$scopecontext->id);
        if ($scope === snippet_manager::SCOPE_ASSIGN) {
            bank_mirror::sync($context);
        }

        $result = self::summarise($plan, count($entries));
        library_imported::create_from_result($scope, $scopecontext, $userid, $mode, $result)->trigger();
        return $result;
    }

    /**
     * Reads and validates a library file.
     *
     * @param string $content File content.
     * @param context_module $context Assignment whose rubric or marking guide criteria are matched by name.
     * @return stdClass[] Clean snippet fields in file order, with criterionid.
     * @throws moodle_exception When the file or one of its snippets is not valid.
     */
    public static function parse(string $content, context_module $context): array {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (trim($content) === '' || strlen($content) > self::MAX_BYTES) {
            throw new moodle_exception('errorimportsize', 'assignfeedback_quickclip', '', display_size(self::MAX_BYTES));
        }
        $document = json_decode($content, true, 16);
        if (!is_array($document) || ($document['format'] ?? null) !== self::FORMAT || !is_array($document['snippets'] ?? null)) {
            throw new moodle_exception('errorimportformat', 'assignfeedback_quickclip');
        }
        $version = $document['version'] ?? null;
        if (!is_int($version) || $version < 1 || $version > self::VERSION) {
            throw new moodle_exception('errorimportversion', 'assignfeedback_quickclip');
        }
        if (count($document['snippets']) > self::MAX_SNIPPETS) {
            throw new moodle_exception('errorimportcount', 'assignfeedback_quickclip', '', self::MAX_SNIPPETS);
        }

        $criteria = [];
        foreach (snippet_manager::get_criteria($context) as $id => $name) {
            $criteria[self::key($name)] = $criteria[self::key($name)] ?? $id;
        }
        $records = [];
        foreach (array_values($document['snippets']) as $index => $entry) {
            $records[] = self::parse_entry($entry, $index + 1, $criteria);
        }
        return $records;
    }

    /**
     * Validates one snippet of a library file.
     *
     * @param mixed $entry Decoded snippet.
     * @param int $number Position in the file, from 1.
     * @param array $criteria Criterion ids keyed by lower case name.
     * @return stdClass Clean fields with criterionid.
     * @throws moodle_exception When the snippet is not valid.
     */
    protected static function parse_entry($entry, int $number, array $criteria): stdClass {
        if (!is_array($entry)) {
            throw new moodle_exception('errorimportentry', 'assignfeedback_quickclip', '', (object)[
                'number' => $number,
                'reason' => get_string('errorimportformat', 'assignfeedback_quickclip'),
            ]);
        }
        $fields = [];
        foreach (['title', 'body', 'bodyformat', 'category', 'pointdelta', 'hotkey'] as $field) {
            if (isset($entry[$field]) && !is_scalar($entry[$field])) {
                $entry[$field] = '';
            }
            $fields[$field] = $entry[$field] ?? null;
        }
        $fields['bodyformat'] = $fields['bodyformat'] ?? FORMAT_HTML;
        try {
            $record = snippet_manager::clean_data((object)$fields);
        } catch (invalid_parameter_exception $e) {
            throw new moodle_exception('errorimportentry', 'assignfeedback_quickclip', '', (object)[
                'number' => $number,
                'reason' => $e->debuginfo,
            ]);
        }
        $criterion = $entry['criterion'] ?? null;
        $record->criterionid = is_string($criterion) ? ($criteria[self::key($criterion)] ?? null) : null;
        return $record;
    }

    /**
     * Works out which snippets an import adds, changes, keeps and deletes.
     *
     * @param stdClass[] $entries Clean snippets from the file.
     * @param stdClass[] $library Snippets of the library in display order.
     * @param string $mode merge or replace.
     * @return array create, update (records with id), changed (ids with new content), unchanged (count), delete (ids).
     */
    protected static function plan(array $entries, array $library, string $mode): array {
        $plan = ['create' => [], 'update' => [], 'changed' => [], 'unchanged' => 0, 'delete' => []];
        $matches = [];
        foreach ($library as $snippet) {
            $matches[self::key($snippet->title)][] = $snippet;
        }
        if ($mode === self::MODE_MERGE) {
            return self::plan_merge($plan, $entries, $library, $matches);
        }
        return self::plan_replace($plan, $entries, $matches);
    }

    /**
     * Merge plan: new titles are appended, known titles keep the library's version.
     *
     * @param array $plan Empty plan.
     * @param stdClass[] $entries Clean snippets from the file.
     * @param stdClass[] $library Snippets of the library in display order.
     * @param array $matches Library snippets grouped by title key.
     * @return array
     */
    protected static function plan_merge(array $plan, array $entries, array $library, array $matches): array {
        $hotkeys = array_filter(array_column($library, 'hotkey'));
        $sortorder = $library ? max(array_column($library, 'sortorder')) : 0;
        foreach ($entries as $entry) {
            $key = self::key($entry->title);
            if (isset($matches[$key])) {
                $plan['unchanged']++;
                continue;
            }
            $matches[$key] = [];
            $entry = self::claim_hotkey($entry, $hotkeys);
            $entry->sortorder = ++$sortorder;
            $plan['create'][] = $entry;
        }
        return $plan;
    }

    /**
     * Replace plan: the library ends up holding the snippets of the file, in file order.
     *
     * @param array $plan Empty plan.
     * @param stdClass[] $entries Clean snippets from the file.
     * @param array $matches Library snippets grouped by title key.
     * @return array
     */
    protected static function plan_replace(array $plan, array $entries, array $matches): array {
        $hotkeys = [];
        $seen = [];
        $position = 0;
        foreach ($entries as $entry) {
            $key = self::key($entry->title);
            if (isset($seen[$key])) {
                $plan['unchanged']++;
                continue;
            }
            $seen[$key] = true;
            $entry = self::claim_hotkey($entry, $hotkeys);
            $entry->sortorder = ++$position;
            $current = isset($matches[$key]) ? array_shift($matches[$key]) : null;
            if (!$current) {
                $plan['create'][] = $entry;
                continue;
            }
            $entry->id = $current->id;
            $same = self::same_content($entry, $current);
            if ($same) {
                $plan['unchanged']++;
            } else {
                $plan['changed'][] = $current->id;
            }
            if (!$same || $current->sortorder !== $entry->sortorder) {
                $plan['update'][] = $entry;
            }
        }
        foreach ($matches as $left) {
            foreach ($left as $snippet) {
                $plan['delete'][] = $snippet->id;
            }
        }
        return $plan;
    }

    /**
     * Keeps the pinned key of an imported snippet unless another snippet of the library already has it.
     *
     * @param stdClass $entry Clean snippet.
     * @param array $hotkeys Keys in use, updated in place.
     * @return stdClass
     */
    protected static function claim_hotkey(stdClass $entry, array &$hotkeys): stdClass {
        if ($entry->hotkey !== null && in_array($entry->hotkey, $hotkeys, true)) {
            $entry->hotkey = null;
        } else if ($entry->hotkey !== null) {
            $hotkeys[] = $entry->hotkey;
        }
        return $entry;
    }

    /**
     * Whether an imported snippet has the same content as a library snippet.
     *
     * @param stdClass $entry Clean snippet from the file.
     * @param stdClass $snippet Library snippet.
     * @return bool
     */
    protected static function same_content(stdClass $entry, stdClass $snippet): bool {
        foreach (self::FIELDS as $field) {
            $old = $snippet->$field;
            $new = $entry->$field;
            if ($field === 'pointdelta' && $old !== null && $new !== null) {
                $old = round((float)$old, 2);
                $new = round((float)$new, 2);
            }
            if ($old !== $new) {
                return false;
            }
        }
        return true;
    }

    /**
     * Writes a plan in one transaction.
     *
     * @param array $plan Plan from plan().
     * @param string $scope Library.
     * @param context $scopecontext Context that holds the library.
     * @param int $userid Grader importing.
     * @return void
     */
    protected static function apply(array $plan, string $scope, context $scopecontext, int $userid): void {
        global $DB;

        $now = time();
        $transaction = $DB->start_delegated_transaction();
        try {
            if ($plan['delete']) {
                [$insql, $params] = $DB->get_in_or_equal($plan['delete'], SQL_PARAMS_NAMED);
                $DB->delete_records_select(snippet_manager::USAGE_TABLE, "snippetid $insql", $params);
                $DB->delete_records_select(snippet_manager::TABLE, "id $insql", $params);
            }
            foreach ($plan['update'] as $record) {
                $record->usermodified = $userid;
                $record->timemodified = $now;
                $DB->update_record(snippet_manager::TABLE, $record);
            }
            foreach ($plan['create'] as $record) {
                $record->scope = $scope;
                $record->contextid = (int)$scopecontext->id;
                $record->userid = $userid;
                $record->usermodified = $userid;
                $record->timecreated = $now;
                $record->timemodified = $now;
                $DB->insert_record(snippet_manager::TABLE, $record);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }
    }

    /**
     * Counts of a plan.
     *
     * @param array $plan Plan from plan().
     * @param int $total Snippets in the file.
     * @return stdClass total, added, updated, unchanged and removed.
     */
    protected static function summarise(array $plan, int $total): stdClass {
        return (object)[
            'total' => $total,
            'added' => count($plan['create']),
            'updated' => count($plan['changed']),
            'unchanged' => $plan['unchanged'],
            'removed' => count($plan['delete']),
        ];
    }

    /**
     * Context of a library, seen from an assignment.
     *
     * @param context_module $context Assignment module context.
     * @param string $scope One of the snippet_manager::SCOPE_* constants.
     * @param int $userid Grader.
     * @return context
     * @throws invalid_parameter_exception When the library does not exist for this assignment.
     */
    protected static function get_library_context(context_module $context, string $scope, int $userid): context {
        if (!in_array($scope, snippet_manager::SCOPES, true)) {
            throw new invalid_parameter_exception(get_string('errorscope', 'assignfeedback_quickclip'));
        }
        return snippet_manager::get_scope_context($scope, $context, $userid);
    }

    /**
     * Snippets of one library in display order.
     *
     * @param context $scopecontext Context that holds the library.
     * @param string $scope Library.
     * @param int $userid Grader, owner of personal snippets.
     * @return stdClass[]
     */
    protected static function get_library(context $scopecontext, string $scope, int $userid): array {
        $snippets = [];
        foreach (snippet_manager::get_context_snippets((int)$scopecontext->id) as $snippet) {
            if ($snippet->scope === $scope && ($scope !== snippet_manager::SCOPE_USER || $snippet->userid === $userid)) {
                $snippets[] = $snippet;
            }
        }
        return $snippets;
    }

    /**
     * File name of an export: library, its name and the date.
     *
     * @param string $scope Library.
     * @param context $scopecontext Context that holds the library.
     * @return string
     */
    public static function get_filename(string $scope, context $scopecontext): string {
        $name = $scope === snippet_manager::SCOPE_USER ? '' : $scopecontext->get_context_name(false, true);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(core_text::specialtoascii($name))), '-');
        $slug = substr($slug, 0, 40);
        return 'quickclip-' . $scope . ($slug === '' ? '' : '-' . rtrim($slug, '-')) . '-' . date('Ymd') . '.json';
    }

    /**
     * Matching key of a title or criterion name.
     *
     * @param string $text Title or name.
     * @return string
     */
    protected static function key(string $text): string {
        return core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }
}
