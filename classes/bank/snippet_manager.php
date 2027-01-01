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

use assignfeedback_quickclip\event\snippet_created;
use assignfeedback_quickclip\event\snippet_deleted;
use assignfeedback_quickclip\event\snippet_updated;
use assignfeedback_quickclip\event\snippets_reordered;
use context;
use context_module;
use context_user;
use core_text;
use invalid_parameter_exception;
use moodle_exception;
use stdClass;

/**
 * Snippet library: loading, permissions, create, update, delete, reorder and placeholder interpolation.
 *
 * Snippets live in one of four scopes. Personal snippets belong to the grader's user context and follow
 * them into every course. Assignment and course snippets are shared by everyone who grades there.
 * Category snippets are department templates, readable by every grader below the category.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snippet_manager {
    /** @var string Snippet table. */
    public const TABLE = 'assignfeedback_quickclip_bank';

    /** @var string Usage table. */
    public const USAGE_TABLE = 'assignfeedback_quickclip_usage';

    /** @var string Personal scope. */
    public const SCOPE_USER = 'user';

    /** @var string Assignment scope. */
    public const SCOPE_ASSIGN = 'assign';

    /** @var string Course scope. */
    public const SCOPE_COURSE = 'course';

    /** @var string Course category scope. */
    public const SCOPE_CATEGORY = 'category';

    /** @var string[] Scopes in the order the grader sees them. */
    public const SCOPES = [self::SCOPE_USER, self::SCOPE_ASSIGN, self::SCOPE_COURSE, self::SCOPE_CATEGORY];

    /** @var string[] Allowed categories. */
    public const CATEGORIES = ['strength', 'improve', 'critical', 'resource'];

    /** @var string[] Placeholders that interpolate() resolves. */
    public const PLACEHOLDERS = ['firstname', 'lastname', 'fullname', 'grade', 'maxgrade', 'attemptnumber', 'criterion_name'];

    /** @var int Longest snippet text in characters. */
    public const MAX_BODY = 10000;

    /** @var int Longest snippet title in characters. */
    public const MAX_TITLE = 255;

    /** @var float Largest absolute point adjustment. */
    public const MAX_DELTA = 1000.0;

    /** @var string Cache definition holding the snippets of one context. */
    protected const CACHE = 'snippets';

    /**
     * Resolves the context that holds snippets of one scope, seen from an assignment.
     *
     * @param string $scope One of the SCOPE_* constants.
     * @param context_module $context Assignment module context.
     * @param int $userid Grader, owner of personal snippets.
     * @return context
     * @throws invalid_parameter_exception When the scope is unknown or the course has no category.
     */
    public static function get_scope_context(string $scope, context_module $context, int $userid): context {
        switch ($scope) {
            case self::SCOPE_USER:
                return context_user::instance($userid);
            case self::SCOPE_ASSIGN:
                return $context;
            case self::SCOPE_COURSE:
                return $context->get_course_context();
            case self::SCOPE_CATEGORY:
                $parent = $context->get_course_context()->get_parent_context();
                if ($parent && (int)$parent->contextlevel === CONTEXT_COURSECAT) {
                    return $parent;
                }
                throw new invalid_parameter_exception(get_string('errornocategory', 'assignfeedback_quickclip'));
        }
        throw new invalid_parameter_exception(get_string('errorscope', 'assignfeedback_quickclip'));
    }

    /**
     * Ids of every category context above the course of an assignment, nearest first.
     *
     * @param context_module $context Assignment module context.
     * @return int[]
     */
    protected static function get_category_context_ids(context_module $context): array {
        $ids = [];
        foreach ($context->get_course_context()->get_parent_contexts() as $parent) {
            if ((int)$parent->contextlevel === CONTEXT_COURSECAT) {
                $ids[] = (int)$parent->id;
            }
        }
        return $ids;
    }

    /**
     * Ids of every context whose snippets a grader sees in an assignment, in display order.
     *
     * @param context_module $context Assignment module context.
     * @param int $userid Grader.
     * @return int[]
     */
    protected static function get_visible_context_ids(context_module $context, int $userid): array {
        $ids = [];
        $usercontext = $userid > 0 ? context_user::instance($userid, IGNORE_MISSING) : false;
        if ($usercontext) {
            $ids[] = (int)$usercontext->id;
        }
        $ids[] = (int)$context->id;
        $ids[] = (int)$context->get_course_context()->id;
        return array_merge($ids, self::get_category_context_ids($context));
    }

    /**
     * Whether a user may use the snippet library in an assignment.
     *
     * @param context_module $context Assignment module context.
     * @param int $userid User to check.
     * @return bool
     */
    public static function can_use(context_module $context, int $userid): bool {
        return has_capability('mod/assign:grade', $context, $userid);
    }

    /**
     * Every snippet a grader can insert in an assignment, personal first, then assignment, course and categories.
     *
     * @param context_module $context Assignment module context.
     * @param int $userid Grader.
     * @return stdClass[] Snippet records keyed by id.
     */
    public static function get_available_snippets(context_module $context, int $userid): array {
        bank_mirror::ensure_current($context);
        $snippets = [];
        foreach (self::get_visible_context_ids($context, $userid) as $contextid) {
            foreach (self::get_context_snippets($contextid) as $snippet) {
                if ($snippet->scope === self::SCOPE_USER && (int)$snippet->userid !== $userid) {
                    continue;
                }
                $snippets[(int)$snippet->id] = $snippet;
            }
        }
        return $snippets;
    }

    /**
     * Snippets stored in one context, in display order, served from the application cache.
     *
     * @param int $contextid Context id.
     * @return stdClass[]
     */
    public static function get_context_snippets(int $contextid): array {
        global $DB;

        $cache = \cache::make('assignfeedback_quickclip', self::CACHE);
        $snippets = $cache->get($contextid);
        if ($snippets === false) {
            $snippets = array_values($DB->get_records(self::TABLE, ['contextid' => $contextid], 'sortorder ASC, id ASC'));
            $cache->set($contextid, $snippets);
        }
        return array_map([self::class, 'normalise'], $snippets);
    }

    /**
     * Loads one snippet.
     *
     * @param int $id Snippet id.
     * @return stdClass
     * @throws \dml_missing_record_exception When the snippet does not exist.
     */
    public static function get_snippet(int $id): stdClass {
        global $DB;

        return self::normalise($DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Casts the numeric columns of a snippet record.
     *
     * @param stdClass $record Database record.
     * @return stdClass Copy of the record.
     */
    protected static function normalise(stdClass $record): stdClass {
        $snippet = clone $record;
        $ints = ['id', 'contextid', 'userid', 'bodyformat', 'sortorder', 'timecreated', 'timemodified', 'usermodified'];
        foreach ($ints as $field) {
            $snippet->$field = (int)$snippet->$field;
        }
        $snippet->criterionid = $snippet->criterionid === null ? null : (int)$snippet->criterionid;
        $snippet->hotkey = $snippet->hotkey === null ? null : (int)$snippet->hotkey;
        $snippet->pointdelta = $snippet->pointdelta === null ? null : round((float)$snippet->pointdelta, 2);
        return $snippet;
    }

    /**
     * Whether a grader can see and insert a snippet in an assignment.
     *
     * @param stdClass $snippet Snippet record.
     * @param context_module $context Assignment module context.
     * @param int $userid Grader.
     * @return bool
     */
    public static function can_view(stdClass $snippet, context_module $context, int $userid): bool {
        if (!self::can_use($context, $userid)) {
            return false;
        }
        if ($snippet->scope === self::SCOPE_USER) {
            return (int)$snippet->userid === $userid;
        }
        return in_array((int)$snippet->contextid, self::get_visible_context_ids($context, $userid), true);
    }

    /**
     * Whether a user can create, change or delete snippets of a scope, seen from an assignment.
     *
     * @param string $scope One of the SCOPE_* constants.
     * @param context $scopecontext Context that holds the snippets.
     * @param context_module $context Assignment module context.
     * @param int $userid User to check.
     * @return bool
     */
    public static function can_manage_scope(string $scope, context $scopecontext, context_module $context, int $userid): bool {
        switch ($scope) {
            case self::SCOPE_USER:
                return (int)$scopecontext->id === (int)context_user::instance($userid)->id
                    && has_capability('assignfeedback/quickclip:manageownsnippets', $context, $userid);
            case self::SCOPE_ASSIGN:
                return (int)$scopecontext->id === (int)$context->id
                    && has_capability('assignfeedback/quickclip:managesharedsnippets', $context, $userid);
            case self::SCOPE_COURSE:
                return (int)$scopecontext->id === (int)$context->get_course_context()->id
                    && has_capability('assignfeedback/quickclip:managesharedsnippets', $scopecontext, $userid);
            case self::SCOPE_CATEGORY:
                return in_array((int)$scopecontext->id, self::get_category_context_ids($context), true)
                    && has_capability('assignfeedback/quickclip:managecategorysnippets', $scopecontext, $userid);
        }
        return false;
    }

    /**
     * Whether a user can change or delete one snippet, seen from an assignment.
     *
     * @param stdClass $snippet Snippet record.
     * @param context_module $context Assignment module context.
     * @param int $userid User to check.
     * @return bool
     */
    public static function can_manage(stdClass $snippet, context_module $context, int $userid): bool {
        if ($snippet->scope === self::SCOPE_USER && (int)$snippet->userid !== $userid) {
            return false;
        }
        $scopecontext = context::instance_by_id((int)$snippet->contextid, IGNORE_MISSING);
        return $scopecontext && self::can_manage_scope($snippet->scope, $scopecontext, $context, $userid);
    }

    /**
     * Whether a user can move one snippet within its library, seen from an assignment.
     *
     * Only the library that the assignment edits directly can be reordered: snippets of a parent category
     * further up keep the order set in that category.
     *
     * @param stdClass $snippet Snippet record.
     * @param context_module $context Assignment module context.
     * @param int $userid User to check.
     * @return bool
     */
    public static function can_reorder(stdClass $snippet, context_module $context, int $userid): bool {
        if (!in_array($snippet->scope, self::SCOPES, true) || !self::can_manage($snippet, $context, $userid)) {
            return false;
        }
        try {
            $scopecontext = self::get_scope_context($snippet->scope, $context, $userid);
        } catch (invalid_parameter_exception $e) {
            return false;
        }
        return (int)$scopecontext->id === (int)$snippet->contextid;
    }

    /**
     * Throws unless the user can manage the given scope.
     *
     * @param string $scope One of the SCOPE_* constants.
     * @param context $scopecontext Context that holds the snippets.
     * @param context_module $context Assignment module context.
     * @param int $userid User to check.
     * @return void
     * @throws moodle_exception
     */
    protected static function require_manage_scope(
        string $scope,
        context $scopecontext,
        context_module $context,
        int $userid
    ): void {
        if (!self::can_manage_scope($scope, $scopecontext, $context, $userid)) {
            throw new moodle_exception('errornopermission', 'assignfeedback_quickclip');
        }
    }

    /**
     * Creates a snippet.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param stdClass $data scope, title, body and optionally bodyformat, category, criterionid, pointdelta, hotkey.
     * @param int $userid Author, defaults to the current user.
     * @return stdClass The new snippet.
     * @throws moodle_exception When the user lacks permission or the data is invalid.
     */
    public static function create(context_module $context, stdClass $data, int $userid = 0): stdClass {
        global $DB, $USER;

        $userid = $userid ?: (int)$USER->id;
        $scope = (string)($data->scope ?? self::SCOPE_USER);
        if (!in_array($scope, self::SCOPES, true)) {
            throw new invalid_parameter_exception(get_string('errorscope', 'assignfeedback_quickclip'));
        }
        $scopecontext = self::get_scope_context($scope, $context, $userid);
        self::require_manage_scope($scope, $scopecontext, $context, $userid);
        if ($scope === self::SCOPE_ASSIGN) {
            bank_mirror::ensure_current($context);
        }

        $record = self::clean_data($data);
        $record->scope = $scope;
        $record->contextid = (int)$scopecontext->id;
        $record->userid = $userid;
        $record->usermodified = $userid;
        $record->timecreated = time();
        $record->timemodified = $record->timecreated;
        $record->sortorder = 1 + (int)$DB->get_field_sql(
            'SELECT COALESCE(MAX(sortorder), 0) FROM {' . self::TABLE . '} WHERE contextid = :contextid',
            ['contextid' => $record->contextid]
        );

        $record->id = (int)$DB->insert_record(self::TABLE, $record);
        self::purge_cache((int)$scopecontext->id);
        self::sync_mirror($scope, $context);

        $snippet = self::get_snippet($record->id);
        snippet_created::create_from_snippet($snippet, $scopecontext, $userid)->trigger();
        return $snippet;
    }

    /**
     * Changes a snippet. The scope of a snippet never changes.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param int $id Snippet id.
     * @param stdClass $data Fields to change: title, body, bodyformat, category, criterionid, pointdelta, hotkey.
     * @param int $userid Editor, defaults to the current user.
     * @return stdClass The changed snippet.
     * @throws moodle_exception When the user lacks permission or the data is invalid.
     */
    public static function update(context_module $context, int $id, stdClass $data, int $userid = 0): stdClass {
        global $DB, $USER;

        $userid = $userid ?: (int)$USER->id;
        $current = self::get_snippet($id);
        if (!self::can_manage($current, $context, $userid)) {
            throw new moodle_exception('errornopermission', 'assignfeedback_quickclip');
        }

        $record = self::clean_data($data, $current);
        $record->id = $current->id;
        $record->usermodified = $userid;
        $record->timemodified = time();
        $DB->update_record(self::TABLE, $record);
        self::purge_cache($current->contextid);
        self::sync_mirror($current->scope, $context);

        $snippet = self::get_snippet($id);
        snippet_updated::create_from_snippet($snippet, context::instance_by_id($snippet->contextid), $userid)->trigger();
        return $snippet;
    }

    /**
     * Deletes a snippet and its usage records. Released feedback keeps the text it was given.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param int $id Snippet id.
     * @param int $userid User deleting the snippet, defaults to the current user.
     * @return void
     * @throws moodle_exception When the user lacks permission.
     */
    public static function delete(context_module $context, int $id, int $userid = 0): void {
        global $DB, $USER;

        $userid = $userid ?: (int)$USER->id;
        $snippet = self::get_snippet($id);
        if (!self::can_manage($snippet, $context, $userid)) {
            throw new moodle_exception('errornopermission', 'assignfeedback_quickclip');
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::USAGE_TABLE, ['snippetid' => $id]);
            $DB->delete_records(self::TABLE, ['id' => $id]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }
        self::purge_cache($snippet->contextid);
        self::sync_mirror($snippet->scope, $context);

        $scopecontext = context::instance_by_id($snippet->contextid);
        $event = snippet_deleted::create_from_snippet($snippet, $scopecontext, $userid);
        $event->add_record_snapshot(self::TABLE, $snippet);
        $event->trigger();
    }

    /**
     * Sets the display order of the snippets of one scope.
     *
     * Snippets not listed keep their relative order after the listed ones. The snippets_reordered event
     * fires only when the order changes.
     *
     * @param context_module $context Assignment module context the grader works in.
     * @param string $scope One of the SCOPE_* constants.
     * @param int[] $ids Snippet ids in their new order.
     * @param int $userid User reordering, defaults to the current user.
     * @return stdClass[] The snippets of the scope in their new order.
     * @throws moodle_exception When the user lacks permission or an id is not in the scope.
     */
    public static function reorder(context_module $context, string $scope, array $ids, int $userid = 0): array {
        global $DB, $USER;

        $userid = $userid ?: (int)$USER->id;
        $scopecontext = self::get_scope_context($scope, $context, $userid);
        self::require_manage_scope($scope, $scopecontext, $context, $userid);
        if ($scope === self::SCOPE_ASSIGN) {
            bank_mirror::ensure_current($context);
        }

        $current = [];
        foreach (self::get_context_snippets((int)$scopecontext->id) as $snippet) {
            $current[$snippet->id] = $snippet;
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (array_diff($ids, array_keys($current))) {
            throw new invalid_parameter_exception(get_string('errorreorder', 'assignfeedback_quickclip'));
        }

        $order = array_merge($ids, array_values(array_diff(array_keys($current), $ids)));
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($order as $position => $id) {
                if ($current[$id]->sortorder !== $position + 1) {
                    $DB->set_field(self::TABLE, 'sortorder', $position + 1, ['id' => $id]);
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }
        self::purge_cache((int)$scopecontext->id);
        self::sync_mirror($scope, $context);

        if ($order !== array_keys($current)) {
            snippets_reordered::create_from_scope($scope, $scopecontext, $userid, count($order))->trigger();
        }
        return self::get_context_snippets((int)$scopecontext->id);
    }

    /**
     * Removes tags from a title. A "<" that starts no tag, such as in "p<0.05", stays.
     *
     * @param string $title Title as entered.
     * @return string Clean title.
     */
    protected static function clean_title(string $title): string {
        // The replacement sign belongs to the private use area of Unicode.
        $sign = "\u{E000}";
        $title = preg_replace('~<(?![a-z/!?])~i', $sign, str_replace($sign, '', fix_utf8($title)));
        $title = str_replace($sign, '<', clean_param($title, PARAM_TEXT));
        // Removing one tag can leave another one, as in "<<b>i>".
        return trim(preg_match('~<[a-z/!?]~i', $title) ? clean_param($title, PARAM_TEXT) : $title);
    }

    /**
     * Prepares a title for display, with filters applied. A "<" that starts no tag, such as in "p<0.05", stays.
     *
     * @param string $title Stored title.
     * @param context|null $context Context for the filters.
     * @return string Plain text, to be escaped on output.
     */
    public static function format_title(string $title, ?context $context = null): string {
        // The function format_string() cuts everything after such a sign.
        $sign = "\u{E000}";
        $title = preg_replace('~<(?![a-z/!?])~i', $sign, str_replace($sign, '', $title));
        $options = ['escape' => false] + ($context ? ['context' => $context] : []);
        return str_replace($sign, '<', format_string($title, true, $options));
    }

    /**
     * Validates and normalises the editable fields of a snippet.
     *
     * @param stdClass $data Submitted fields.
     * @param stdClass|null $current Current snippet when updating; missing fields keep their value.
     * @return stdClass Clean fields.
     * @throws invalid_parameter_exception When a field is invalid.
     */
    public static function clean_data(stdClass $data, ?stdClass $current = null): stdClass {
        $merged = (object)array_merge((array)($current ?? []), (array)$data);
        $record = new stdClass();

        $record->title = self::clean_title((string)($merged->title ?? ''));
        if ($record->title === '' || core_text::strlen($record->title) > self::MAX_TITLE) {
            throw new invalid_parameter_exception(get_string('errortitle', 'assignfeedback_quickclip'));
        }

        $record->body = trim((string)($merged->body ?? ''));
        if ($record->body === '' || core_text::strlen($record->body) > self::MAX_BODY) {
            throw new invalid_parameter_exception(get_string('errorbody', 'assignfeedback_quickclip', self::MAX_BODY));
        }
        $format = (int)($merged->bodyformat ?? FORMAT_HTML);
        $formats = array_map('intval', [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN]);
        $record->bodyformat = in_array($format, $formats, true) ? $format : (int)FORMAT_HTML;

        $record->category = (string)($merged->category ?? 'improve');
        if (!in_array($record->category, self::CATEGORIES, true)) {
            throw new invalid_parameter_exception(get_string('errorcategory', 'assignfeedback_quickclip'));
        }

        $record->pointdelta = self::clean_delta($merged->pointdelta ?? null);
        $record->hotkey = self::clean_optional_int($merged->hotkey ?? null, 1, 9, 'errorhotkey');
        $record->criterionid = self::clean_optional_int($merged->criterionid ?? null, 1, PHP_INT_MAX, 'errorcriterion');
        return $record;
    }

    /**
     * Validates a point adjustment.
     *
     * @param mixed $value Submitted value; null or an empty string means no adjustment.
     * @return float|null
     * @throws invalid_parameter_exception When the value is not a number in range.
     */
    protected static function clean_delta($value): ?float {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || abs((float)$value) > self::MAX_DELTA) {
            throw new invalid_parameter_exception(get_string('errordelta', 'assignfeedback_quickclip', self::MAX_DELTA));
        }
        $delta = round((float)$value, 2);
        return $delta == 0 ? null : $delta;
    }

    /**
     * Validates an optional whole number.
     *
     * @param mixed $value Submitted value; null, 0 or an empty string means none.
     * @param int $min Smallest allowed value.
     * @param int $max Largest allowed value.
     * @param string $error Language string used when the value is invalid.
     * @return int|null
     * @throws invalid_parameter_exception When the value is out of range.
     */
    protected static function clean_optional_int($value, int $min, int $max, string $error): ?int {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        if (!is_numeric($value) || (int)$value != $value || (int)$value < $min || (int)$value > $max) {
            throw new invalid_parameter_exception(get_string($error, 'assignfeedback_quickclip'));
        }
        return (int)$value;
    }

    /**
     * Placeholder values for one student in an assignment.
     *
     * The name placeholders stay empty while the assignment is marked anonymously. This holds for every grader,
     * because the text is stored with the feedback, where the whole marking team reads it.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Student.
     * @param stdClass|null $grade assign_grades record, null before the first grade.
     * @param int|null $criterionid Rubric or marking guide criterion linked to the snippet.
     * @return array<string, string> Placeholder name => value, for every name in PLACEHOLDERS.
     */
    public static function build_placeholders(
        \assign $assign,
        int $userid,
        ?stdClass $grade = null,
        ?int $criterionid = null
    ): array {
        $user = $assign->is_blind_marking() ? null : \core_user::get_user($userid, '*', MUST_EXIST);
        $instance = $assign->get_instance();

        $attempt = $grade->attemptnumber ?? null;
        if ($attempt === null) {
            $submission = $assign->get_user_submission($userid, false);
            $attempt = $submission->attemptnumber ?? 0;
        }

        return [
            'firstname' => $user ? (string)$user->firstname : '',
            'lastname' => $user ? (string)$user->lastname : '',
            'fullname' => $user ? fullname($user) : '',
            'grade' => self::format_grade($instance, $grade),
            'maxgrade' => (int)$instance->grade > 0 ? format_float((float)$instance->grade, 2, true, true) : '',
            'attemptnumber' => (string)((int)$attempt + 1),
            'criterion_name' => $criterionid ? self::get_criterion_name($assign->get_context(), $criterionid) : '',
        ];
    }

    /**
     * Formats the current grade of a student: points, or the scale item for scale grading.
     *
     * @param stdClass $instance assign record.
     * @param stdClass|null $grade assign_grades record.
     * @return string Empty when not graded yet.
     */
    protected static function format_grade(stdClass $instance, ?stdClass $grade): string {
        global $DB;

        if (!$grade || $grade->grade === null || (float)$grade->grade < 0) {
            return '';
        }
        if ((int)$instance->grade >= 0) {
            return format_float((float)$grade->grade, 2, true, true);
        }

        $scale = $DB->get_field('scale', 'scale', ['id' => -(int)$instance->grade]);
        $items = $scale ? array_map('trim', explode(',', $scale)) : [];
        return $items[(int)$grade->grade - 1] ?? '';
    }

    /**
     * Active rubric or marking guide definition of an assignment.
     *
     * @param context $context Assignment module context.
     * @return stdClass|null id and method, null when the assignment uses simple direct grading.
     */
    protected static function get_active_definition(context $context): ?stdClass {
        global $DB;

        $sql = "SELECT gd.id, gd.method
                  FROM {grading_definitions} gd
                  JOIN {grading_areas} ga ON ga.id = gd.areaid AND ga.activemethod = gd.method
                 WHERE ga.contextid = :contextid AND ga.component = :component AND ga.areaname = :areaname";
        $definition = $DB->get_record_sql($sql, [
            'contextid' => $context->id,
            'component' => 'mod_assign',
            'areaname' => 'submissions',
        ]);
        if (!$definition || !in_array($definition->method, ['rubric', 'guide'], true)) {
            return null;
        }
        return $definition;
    }

    /**
     * Criteria of the active rubric or marking guide of an assignment.
     *
     * @param context $context Assignment module context.
     * @return array<int, string> Criterion id => plain text name, in display order. Empty without a rubric or guide.
     */
    public static function get_criteria(context $context): array {
        global $DB;

        $definition = self::get_active_definition($context);
        if (!$definition) {
            return [];
        }
        if ($definition->method === 'rubric') {
            $records = $DB->get_records_menu(
                'gradingform_rubric_criteria',
                ['definitionid' => $definition->id],
                'sortorder, id',
                'id, description'
            );
        } else {
            $records = $DB->get_records_menu(
                'gradingform_guide_criteria',
                ['definitionid' => $definition->id],
                'sortorder, id',
                'id, shortname'
            );
        }

        $criteria = [];
        foreach ($records as $id => $name) {
            $criteria[(int)$id] = trim(html_to_text((string)$name, 0, false));
        }
        return $criteria;
    }

    /**
     * Name of a criterion of the active rubric or marking guide of an assignment.
     *
     * @param context $context Assignment module context.
     * @param int $criterionid Criterion id.
     * @return string Empty when the criterion does not belong to the active grading form.
     */
    public static function get_criterion_name(context $context, int $criterionid): string {
        global $DB;

        $definition = self::get_active_definition($context);
        if (!$definition) {
            return '';
        }

        $conditions = ['id' => $criterionid, 'definitionid' => $definition->id];
        if ($definition->method === 'rubric') {
            $name = $DB->get_field('gradingform_rubric_criteria', 'description', $conditions);
        } else {
            $name = $DB->get_field('gradingform_guide_criteria', 'shortname', $conditions);
        }
        return $name === false ? '' : trim(html_to_text((string)$name, 0, false));
    }

    /**
     * Replaces {{placeholder}} tokens. Unknown tokens are left as they are.
     *
     * @param string $text Snippet text.
     * @param array $values Placeholder name => value, as returned by build_placeholders().
     * @param int $format Text format; values are HTML-escaped unless the format is plain text.
     * @return string
     */
    public static function interpolate(string $text, array $values, int $format = 1): string {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static function (array $match) use ($values, $format): string {
            if (!in_array($match[1], self::PLACEHOLDERS, true)) {
                return $match[0];
            }
            $value = (string)($values[$match[1]] ?? '');
            return $format === (int)FORMAT_PLAIN ? $value : s($value);
        }, $text);
    }

    /**
     * Snippet text with every placeholder resolved for one student.
     *
     * @param stdClass $snippet Snippet record.
     * @param \assign $assign Assignment.
     * @param int $userid Student.
     * @param stdClass|null $grade assign_grades record.
     * @return string
     */
    public static function render(stdClass $snippet, \assign $assign, int $userid, ?stdClass $grade = null): string {
        $criterionid = $snippet->criterionid === null ? null : (int)$snippet->criterionid;
        $values = self::build_placeholders($assign, $userid, $grade, $criterionid);
        return self::interpolate((string)$snippet->body, $values, (int)$snippet->bodyformat);
    }

    /**
     * Fixes category and point adjustment of snippet references at grading time.
     *
     * References already stored keep their values. New references take them from the library when the grader
     * can see the snippet there, so the student's feedback does not change when the library is edited later.
     *
     * @param array $entries Cleaned references from the grading form: id, category, delta.
     * @param array $previous References stored before this save.
     * @param stdClass[] $available Snippets the grader can see, keyed by id.
     * @return array
     */
    public static function freeze_references(array $entries, array $previous, array $available): array {
        $known = array_column($previous, null, 'id');
        $frozen = [];
        foreach ($entries as $entry) {
            $id = (int)$entry['id'];
            if ($id > 0 && isset($known[$id])) {
                $entry = $known[$id];
            } else if (isset($available[$id])) {
                $entry['category'] = $available[$id]->category;
                $entry['delta'] = $available[$id]->pointdelta;
            }
            $frozen[] = $entry;
        }
        return $frozen;
    }

    /**
     * Brings the usage records of one student in one assignment in line with the snippets in their feedback.
     *
     * Each snippet counts once per student. Records of snippets removed from the feedback are deleted; new ones
     * are only added for snippets the grader can see, so ids from elsewhere never reach the class insights.
     *
     * @param int $assignmentid assign.id
     * @param int $userid Student.
     * @param int $graderid Grader saving the feedback.
     * @param int[] $snippetids Snippets now in the feedback.
     * @param stdClass[] $available Snippets the grader can see, keyed by id.
     * @return void
     */
    public static function record_usage(int $assignmentid, int $userid, int $graderid, array $snippetids, array $available): void {
        global $DB;

        $snippetids = array_values(array_unique(array_map('intval', $snippetids)));
        $conditions = ['assignment' => $assignmentid, 'userid' => $userid];
        $existing = $DB->get_records_menu(self::USAGE_TABLE, $conditions, 'id', 'id, snippetid');

        $seen = [];
        foreach ($existing as $id => $snippetid) {
            $snippetid = (int)$snippetid;
            if (!in_array($snippetid, $snippetids, true) || isset($seen[$snippetid])) {
                $DB->delete_records(self::USAGE_TABLE, ['id' => $id]);
                continue;
            }
            $seen[$snippetid] = true;
        }

        $now = time();
        foreach ($snippetids as $snippetid) {
            if (isset($seen[$snippetid]) || !isset($available[$snippetid])) {
                continue;
            }
            $DB->insert_record(self::USAGE_TABLE, [
                'assignment' => $assignmentid,
                'snippetid' => $snippetid,
                'userid' => $userid,
                'graderid' => $graderid,
                'timecreated' => $now,
            ]);
        }
    }

    /**
     * Deletes every snippet stored in a context, with its usage records.
     *
     * @param context $context Context whose snippets are removed.
     * @return void
     */
    public static function delete_context_snippets(context $context): void {
        global $DB;

        $ids = $DB->get_fieldset_select(self::TABLE, 'id', 'contextid = :contextid', ['contextid' => $context->id]);
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $DB->delete_records_select(self::USAGE_TABLE, "snippetid $insql", $params);
            $DB->delete_records_select(self::TABLE, "id $insql", $params);
        }
        self::purge_cache((int)$context->id);
    }

    /**
     * Removes the snippets of assignments, courses, course categories and people that no longer exist.
     *
     * @return void
     */
    public static function delete_orphaned_snippets(): void {
        global $DB;

        $sql = "SELECT b.id, b.contextid
                  FROM {" . self::TABLE . "} b
             LEFT JOIN {context} ctx ON ctx.id = b.contextid
                 WHERE ctx.id IS NULL";
        $orphans = $DB->get_records_sql_menu($sql);
        foreach (array_chunk(array_keys($orphans), 1000) as $ids) {
            $DB->delete_records_list(self::USAGE_TABLE, 'snippetid', $ids);
            $DB->delete_records_list(self::TABLE, 'id', $ids);
        }
        foreach (array_unique($orphans) as $contextid) {
            self::purge_cache((int)$contextid);
        }
    }

    /**
     * Refreshes the copy of the assignment library kept for backups after a change in the assignment scope.
     *
     * @param string $scope Scope of the changed snippet.
     * @param context_module $context Assignment module context.
     * @return void
     */
    protected static function sync_mirror(string $scope, context_module $context): void {
        if ($scope === self::SCOPE_ASSIGN) {
            bank_mirror::sync($context);
        }
    }

    /**
     * Drops the cached snippets of one context.
     *
     * @param int $contextid Context id.
     * @return void
     */
    public static function purge_cache(int $contextid): void {
        \cache::make('assignfeedback_quickclip', self::CACHE)->delete($contextid);
    }
}
