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

namespace assignfeedback_quickclip\privacy;

use assignfeedback_quickclip\bank\snippet_manager;
use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;
use mod_assign\privacy\useridlist;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Privacy provider for QuickClip feedback.
 *
 * Student data (feedback text, transcript, voice notes, screen clips and snippet usage) is handled through
 * mod_assign as feedback of a grade. Grader data (snippets they wrote and the snippets they inserted) is
 * handled by this plugin directly, because personal snippets live in the grader's user context.
 *
 * On a grader's deletion request personal snippets are deleted. Shared snippets stay for the rest of the
 * marking team but lose their author, and usage records lose their grader.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \mod_assign\privacy\assignfeedback_provider,
    \mod_assign\privacy\assignfeedback_user_provider {
    /** @var string Component name. */
    protected const COMPONENT = 'assignfeedback_quickclip';

    /** @var string[] File areas. */
    protected const FILEAREAS = ['quickclip_audio', 'quickclip_clips'];

    /**
     * Describes the personal data this plugin stores.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('assignfeedback_quickclip_grade', [
            'assignment' => 'privacy:metadata:grade:assignment',
            'grade' => 'privacy:metadata:grade:grade',
            'renderedhtml' => 'privacy:metadata:grade:renderedhtml',
            'snippetsjson' => 'privacy:metadata:grade:snippetsjson',
            'transcript' => 'privacy:metadata:grade:transcript',
            'transcriptdraft' => 'privacy:metadata:grade:transcriptdraft',
            'audioduration' => 'privacy:metadata:grade:audioduration',
            'timecreated' => 'privacy:metadata:timecreated',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:grade');

        $collection->add_database_table('assignfeedback_quickclip_usage', [
            'assignment' => 'privacy:metadata:usage:assignment',
            'snippetid' => 'privacy:metadata:usage:snippetid',
            'userid' => 'privacy:metadata:usage:userid',
            'graderid' => 'privacy:metadata:usage:graderid',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:usage');

        $collection->add_database_table('assignfeedback_quickclip_bank', [
            'userid' => 'privacy:metadata:bank:userid',
            'title' => 'privacy:metadata:bank:title',
            'body' => 'privacy:metadata:bank:body',
            'usermodified' => 'privacy:metadata:bank:usermodified',
            'timecreated' => 'privacy:metadata:timecreated',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:bank');

        $collection->link_subsystem('core_files', 'privacy:metadata:files');
        $collection->link_subsystem('core_ai', 'privacy:metadata:ai');
        $collection->add_external_location_link('transcription', [
            'voicenote' => 'privacy:metadata:transcription:voicenote',
            'language' => 'privacy:metadata:transcription:language',
        ], 'privacy:metadata:transcription');
        return $collection;
    }

    // Grader data, handled by this plugin.

    /**
     * Contexts with snippets written by the user or usage records of their grading.
     *
     * @param int $userid User.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT contextid FROM {assignfeedback_quickclip_bank} WHERE userid = :userid OR usermodified = :modifier",
            ['userid' => $userid, 'modifier' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {assignfeedback_quickclip_usage} u
               JOIN {course_modules} cm ON cm.instance = u.assignment
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
              WHERE u.graderid = :graderid",
            ['modname' => 'assign', 'contextlevel' => CONTEXT_MODULE, 'graderid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with snippets or grading usage in a context.
     *
     * @param userlist $userlist Userlist to fill.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        $params = ['contextid' => $context->id];
        $userlist->add_from_sql(
            'userid',
            "SELECT userid FROM {assignfeedback_quickclip_bank} WHERE contextid = :contextid",
            $params
        );
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {assignfeedback_quickclip_bank} WHERE contextid = :contextid",
            $params
        );

        if ($context->contextlevel == CONTEXT_MODULE) {
            $assignid = self::get_assignid($context);
            if ($assignid) {
                $userlist->add_from_sql(
                    'graderid',
                    "SELECT graderid FROM {assignfeedback_quickclip_usage} WHERE assignment = :assignment",
                    ['assignment' => $assignid]
                );
            }
        }
    }

    /**
     * Exports the snippets written by the user and the snippets they inserted while grading.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = (int)$contextlist->get_user()->id;
        $path = [get_string('pluginname', self::COMPONENT)];
        foreach ($contextlist->get_contexts() as $context) {
            $snippets = $DB->get_records_select(
                'assignfeedback_quickclip_bank',
                'contextid = :contextid AND (userid = :userid OR usermodified = :modifier)',
                ['contextid' => $context->id, 'userid' => $userid, 'modifier' => $userid],
                'sortorder, id'
            );
            if ($snippets) {
                writer::with_context($context)->export_data(
                    array_merge($path, [get_string('privacy:path:snippets', self::COMPONENT)]),
                    (object)['snippets' => array_values(array_map([self::class, 'export_snippet'], $snippets))]
                );
            }
            self::export_grader_usage($context, $userid, $path);
        }
    }

    /**
     * Formats one snippet for export.
     *
     * @param \stdClass $snippet Snippet record.
     * @return \stdClass
     */
    protected static function export_snippet(\stdClass $snippet): \stdClass {
        $context = context::instance_by_id((int)$snippet->contextid, IGNORE_MISSING) ?: \context_system::instance();
        return (object)[
            'scope' => $snippet->scope,
            'title' => s(snippet_manager::format_title($snippet->title, $context)),
            'body' => format_text($snippet->body, (int)$snippet->bodyformat, ['context' => $context]),
            'category' => get_string('category' . $snippet->category, self::COMPONENT),
            'pointdelta' => $snippet->pointdelta,
            'timecreated' => transform::datetime($snippet->timecreated),
            'timemodified' => transform::datetime($snippet->timemodified),
        ];
    }

    /**
     * Exports the snippets a grader inserted in one assignment, without naming the students.
     *
     * @param context $context Context.
     * @param int $userid Grader.
     * @param array $path Export path.
     * @return void
     */
    protected static function export_grader_usage(context $context, int $userid, array $path): void {
        global $DB;

        if ($context->contextlevel != CONTEXT_MODULE || !($assignid = self::get_assignid($context))) {
            return;
        }
        $sql = "SELECT u.id, u.timecreated, b.title
                  FROM {assignfeedback_quickclip_usage} u
             LEFT JOIN {assignfeedback_quickclip_bank} b ON b.id = u.snippetid
                 WHERE u.assignment = :assignment AND u.graderid = :graderid
              ORDER BY u.timecreated, u.id";
        $rows = $DB->get_records_sql($sql, ['assignment' => $assignid, 'graderid' => $userid]);
        if (!$rows) {
            return;
        }
        $usage = [];
        foreach ($rows as $row) {
            $usage[] = (object)[
                'snippet' => s(snippet_manager::format_title((string)$row->title, $context)),
                'timecreated' => transform::datetime($row->timecreated),
            ];
        }
        writer::with_context($context)->export_data(
            array_merge($path, [get_string('privacy:path:usage', self::COMPONENT)]),
            (object)['inserted' => $usage]
        );
    }

    /**
     * Removes grader data from a whole context.
     *
     * Personal snippets in a user context are deleted. Shared snippets are kept without author.
     *
     * @param context $context Context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;

        if ($context->contextlevel == CONTEXT_USER) {
            snippet_manager::delete_context_snippets($context);
            return;
        }
        $DB->set_field('assignfeedback_quickclip_bank', 'userid', 0, ['contextid' => $context->id]);
        $DB->set_field('assignfeedback_quickclip_bank', 'usermodified', 0, ['contextid' => $context->id]);
        snippet_manager::purge_cache((int)$context->id);

        if ($context->contextlevel == CONTEXT_MODULE && ($assignid = self::get_assignid($context))) {
            $DB->set_field('assignfeedback_quickclip_usage', 'graderid', 0, ['assignment' => $assignid]);
        }
    }

    /**
     * Removes the grader data of one user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_grader_data($context, [$userid]);
        }
    }

    /**
     * Removes the grader data of several users in one context.
     *
     * @param approved_userlist $userlist Approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_grader_data($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Deletes personal snippets and removes the authorship of shared snippets and usage records.
     *
     * @param context $context Context.
     * @param int[] $userids Users.
     * @return void
     */
    protected static function delete_grader_data(context $context, array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['contextid'] = $context->id;

        if ($context->contextlevel == CONTEXT_USER) {
            if (in_array((int)$context->instanceid, $userids, true)) {
                snippet_manager::delete_context_snippets($context);
            }
            return;
        }

        $DB->set_field_select('assignfeedback_quickclip_bank', 'userid', 0, "contextid = :contextid AND userid $insql", $params);
        $DB->set_field_select(
            'assignfeedback_quickclip_bank',
            'usermodified',
            0,
            "contextid = :contextid AND usermodified $insql",
            $params
        );
        snippet_manager::purge_cache((int)$context->id);

        if ($context->contextlevel == CONTEXT_MODULE && ($assignid = self::get_assignid($context))) {
            unset($params['contextid']);
            $params['assignment'] = $assignid;
            $DB->set_field_select(
                'assignfeedback_quickclip_usage',
                'graderid',
                0,
                "assignment = :assignment AND graderid $insql",
                $params
            );
        }
    }

    /**
     * Assignment id of a module context, or 0 when the context is not an assignment.
     *
     * @param context $context Module context.
     * @return int
     */
    protected static function get_assignid(context $context): int {
        global $DB;

        $sql = "SELECT cm.instance
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 WHERE cm.id = :cmid";
        return (int)$DB->get_field_sql($sql, ['modname' => 'assign', 'cmid' => $context->instanceid]);
    }

    // Student data, handled through mod_assign.

    /**
     * Adds assignment contexts where the user graded with QuickClip.
     *
     * @param int $userid User.
     * @param contextlist $contextlist Contextlist to fill.
     * @return void
     */
    public static function get_context_for_userid_within_feedback(int $userid, contextlist $contextlist) {
        $sql = "SELECT ctx.id
                  FROM {assignfeedback_quickclip_usage} u
                  JOIN {course_modules} cm ON cm.instance = u.assignment
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                 WHERE u.graderid = :graderid";
        $contextlist->add_from_sql($sql, ['modname' => 'assign', 'contextlevel' => CONTEXT_MODULE, 'graderid' => $userid]);
    }

    /**
     * Adds the students a grader gave QuickClip snippets to.
     *
     * @param useridlist $useridlist List to fill.
     * @return void
     */
    public static function get_student_user_ids(useridlist $useridlist) {
        $useridlist->add_from_sql(
            "SELECT DISTINCT userid AS id
               FROM {assignfeedback_quickclip_usage}
              WHERE graderid = :graderid AND assignment = :assignment",
            ['graderid' => $useridlist->get_teacherid(), 'assignment' => $useridlist->get_assignid()]
        );
    }

    /**
     * Adds the graders of an assignment, which this plugin reports through its own provider.
     *
     * @param userlist $userlist Userlist to fill.
     * @return void
     */
    public static function get_userids_from_context(userlist $userlist) {
        // Graders are reported by get_users_in_context(). Students come from assign_grades.
    }

    /**
     * Exports the QuickClip feedback of one grade.
     *
     * @param assign_plugin_request_data $exportdata Request data.
     * @return void
     */
    public static function export_feedback_user_data(assign_plugin_request_data $exportdata) {
        $grade = $exportdata->get_pluginobject();
        $context = $exportdata->get_context();
        $plugin = $exportdata->get_assign()->get_plugin_by_type('assignfeedback', 'quickclip');
        $feedback = $plugin->get_feedback((int)$grade->id);

        $path = array_merge($exportdata->get_subcontext(), [get_string('privacy:path:feedback', self::COMPONENT)]);
        $writer = writer::with_context($context);
        if ($feedback) {
            $snippets = json_decode((string)$feedback->snippetsjson, true);
            $categories = [];
            foreach (is_array($snippets) ? $snippets : [] as $snippet) {
                $categories[] = get_string('category' . ($snippet['category'] ?? 'improve'), self::COMPONENT);
            }
            $writer->export_data($path, (object)[
                'note' => format_text((string)$feedback->renderedhtml, (int)$feedback->renderedformat, ['context' => $context]),
                'categories' => $categories,
                'transcript' => \assign_feedback_quickclip::get_checked_transcript($feedback),
                'transcriptdraft' => transform::yesno((bool)$feedback->transcriptdraft),
                'audioduration' => \assign_feedback_quickclip::format_duration((int)$feedback->audioduration),
                'timecreated' => transform::datetime($feedback->timecreated),
                'timemodified' => transform::datetime($feedback->timemodified),
            ]);
        }
        foreach (self::FILEAREAS as $filearea) {
            $writer->export_area_files($path, self::COMPONENT, $filearea, (int)$grade->id);
        }
    }

    /**
     * Removes all QuickClip feedback of an assignment.
     *
     * @param assign_plugin_request_data $requestdata Request data.
     * @return void
     */
    public static function delete_feedback_for_context(assign_plugin_request_data $requestdata) {
        global $DB;

        $assignid = (int)$requestdata->get_assignid();
        $fs = get_file_storage();
        foreach (self::FILEAREAS as $filearea) {
            $fs->delete_area_files($requestdata->get_context()->id, self::COMPONENT, $filearea);
        }
        $DB->delete_records('assignfeedback_quickclip_usage', ['assignment' => $assignid]);
        $DB->delete_records('assignfeedback_quickclip_grade', ['assignment' => $assignid]);
    }

    /**
     * Removes the QuickClip feedback of one grade.
     *
     * @param assign_plugin_request_data $requestdata Request data.
     * @return void
     */
    public static function delete_feedback_for_grade(assign_plugin_request_data $requestdata) {
        $grade = $requestdata->get_pluginobject();
        self::delete_grades($requestdata->get_context(), (int)$requestdata->get_assignid(), [(int)$grade->id]);
    }

    /**
     * Removes the QuickClip feedback of several grades.
     *
     * @param assign_plugin_request_data $deletedata Request data.
     * @return void
     */
    public static function delete_feedback_for_grades(assign_plugin_request_data $deletedata) {
        $gradeids = array_map('intval', $deletedata->get_gradeids());
        self::delete_grades($deletedata->get_context(), (int)$deletedata->get_assignid(), $gradeids);
    }

    /**
     * Deletes feedback records, files and usage records of the given grades.
     *
     * @param context $context Assignment context.
     * @param int $assignid assign.id
     * @param int[] $gradeids assign_grades ids.
     * @return void
     */
    protected static function delete_grades(context $context, int $assignid, array $gradeids): void {
        global $DB;

        if (!$gradeids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($gradeids, SQL_PARAMS_NAMED);

        $fs = get_file_storage();
        foreach (self::FILEAREAS as $filearea) {
            $fs->delete_area_files_select($context->id, self::COMPONENT, $filearea, $insql, $params);
        }

        $userids = $DB->get_fieldset_select('assign_grades', 'DISTINCT userid', "id $insql", $params);
        if ($userids) {
            [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usr');
            $userparams['assignment'] = $assignid;
            $DB->delete_records_select(
                'assignfeedback_quickclip_usage',
                "assignment = :assignment AND userid $usersql",
                $userparams
            );
        }

        $params['assignment'] = $assignid;
        $DB->delete_records_select('assignfeedback_quickclip_grade', "assignment = :assignment AND grade $insql", $params);
    }
}
