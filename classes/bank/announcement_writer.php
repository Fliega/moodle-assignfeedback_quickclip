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
use moodle_url;
use stdClass;

/**
 * Drafts a course announcement about the most frequent issues of an assignment.
 *
 * When the site AI provider can generate text and the grader has accepted the AI policy, the draft is written by
 * the provider from the snippet titles and shares only, never from student data. Otherwise a plain draft is built
 * from language strings. The grader always reviews the text before posting.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class announcement_writer {
    /**
     * Drafts the announcement.
     *
     * @param \assign $assign Assignment.
     * @param bool $useai Whether the site AI provider may write the draft.
     * @return stdClass subject, message, messageformat, source (ai or template), issues, posturl.
     */
    public static function draft(\assign $assign, bool $useai = true): stdClass {
        $context = $assign->get_context();
        $name = format_string($assign->get_instance()->name, true, ['context' => $context, 'escape' => false]);
        // The draft is meant for students, so personal snippets of other graders stay out of it.
        $issues = analytics_engine::is_enabled()
            ? analytics_engine::get_top_issues(
                assignmentid: (int)$assign->get_instance()->id,
                otherspersonal: false,
                userids: analytics_engine::get_visible_students($assign)
            )
            : [];

        $message = null;
        if ($useai && $issues && self::can_use_ai($context)) {
            $message = self::generate($context, $name, $issues);
        }
        $source = $message === null ? 'template' : 'ai';

        return (object)[
            'subject' => get_string('announcementsubject', 'assignfeedback_quickclip', $name),
            'message' => $message ?? self::build_template($name, $issues),
            'messageformat' => FORMAT_HTML,
            'source' => $source,
            'issues' => count($issues),
            'posturl' => self::get_post_url((int)$assign->get_course()->id),
        ];
    }

    /**
     * Plain draft from language strings.
     *
     * @param string $name Assignment name.
     * @param stdClass[] $issues Issues from analytics_engine::get_top_issues(), titles as plain text.
     * @return string HTML.
     */
    public static function build_template(string $name, array $issues): string {
        if (!$issues) {
            return \html_writer::tag('p', get_string('announcementnone', 'assignfeedback_quickclip', s($name)));
        }
        $items = '';
        foreach ($issues as $issue) {
            $items .= \html_writer::tag('li', get_string('announcementitem', 'assignfeedback_quickclip', (object)[
                'title' => s($issue->title),
                'share' => (int)$issue->share,
            ]));
        }
        return \html_writer::tag('p', get_string('announcementintro', 'assignfeedback_quickclip', s($name)))
            . \html_writer::tag('ul', $items)
            . \html_writer::tag('p', get_string('announcementclosing', 'assignfeedback_quickclip'));
    }

    /**
     * Whether the site AI provider can write the draft for the current user.
     *
     * Asks for the same capability as text generation in the editor, so a site that takes it away from a role
     * takes it away here as well.
     *
     * @param context_module $context Assignment module context.
     * @return bool
     */
    protected static function can_use_ai(context_module $context): bool {
        global $USER;

        if (!class_exists(\core_ai\manager::class) || !class_exists(\core_ai\aiactions\generate_text::class)) {
            return false;
        }
        $capability = 'aiplacement/editor:generate_text';
        if (!get_capability_info($capability) || !has_capability($capability, $context)) {
            return false;
        }
        $manager = \core\di::get(\core_ai\manager::class);
        if (!$manager->is_action_available(\core_ai\aiactions\generate_text::class)) {
            return false;
        }
        if (
            method_exists($manager, 'is_action_enabled_in_context')
                && !$manager->is_action_enabled_in_context($context, \core_ai\aiactions\generate_text::class)
        ) {
            return false;
        }
        return (bool)\core_ai\manager::get_user_policy_status((int)$USER->id);
    }

    /**
     * Asks the site AI provider for the draft.
     *
     * @param context_module $context Assignment module context.
     * @param string $name Assignment name.
     * @param stdClass[] $issues Issues from analytics_engine::get_top_issues().
     * @return string|null HTML, null when the provider gave no usable answer.
     */
    protected static function generate(context_module $context, string $name, array $issues): ?string {
        global $USER;

        $lines = [];
        foreach ($issues as $issue) {
            $lines[] = '- ' . $issue->title . ' (' . (int)$issue->share . '%)';
        }
        $prompt = "Write a short, encouraging announcement for the students of a course about the assignment \"{$name}\". " .
            "While grading, these issues came up most often (share of submissions in brackets):\n" . implode("\n", $lines) .
            "\nExplain each issue in one or two sentences and how to avoid it next time. Do not name or single out any " .
            "student. Do not add a subject line. Use Markdown paragraphs and a bulleted list. Write in the language with " .
            "the code '" . current_language() . "'.";

        try {
            $action = new \core_ai\aiactions\generate_text(
                contextid: (int)$context->id,
                userid: (int)$USER->id,
                prompttext: $prompt,
            );
            $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        } catch (\Throwable $e) {
            debugging('QuickClip announcement draft failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        if (!$response->get_success()) {
            return null;
        }
        $text = trim((string)($response->get_response_data()['generatedcontent'] ?? ''));
        return $text === '' ? null : clean_text(markdown_to_html($text), FORMAT_HTML);
    }

    /**
     * Link to post in the course announcements forum, when the user may post there.
     *
     * @param int $courseid Course id.
     * @return string Empty when there is no announcements forum or the user cannot post.
     */
    protected static function get_post_url(int $courseid): string {
        global $DB;

        $forumid = $DB->get_field('forum', 'id', ['course' => $courseid, 'type' => 'news'], IGNORE_MULTIPLE);
        $cm = $forumid ? get_coursemodule_from_instance('forum', $forumid, $courseid) : false;
        if (!$cm || !has_capability('mod/forum:addnews', context_module::instance($cm->id))) {
            return '';
        }
        return (new moodle_url('/mod/forum/post.php', ['forum' => $forumid]))->out(false);
    }
}
