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

namespace assignfeedback_quickclip\task;

use assignfeedback_quickclip\event\transcript_drafted;
use assignfeedback_quickclip\media\transcriber;
use context;
use context_module;
use core\task\adhoc_task;
use stored_file;

/**
 * Drafts the transcript of a saved voice note.
 *
 * Queued when a grader saves a voice note without typing a transcript. The transcript is only written while the
 * voice note is unchanged and the transcript field is still empty, so the task never overwrites the grader's text.
 * The draft stays hidden from the student until a grader has saved it with the grading form.
 * Failed requests are retried by the task manager.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transcribe_voice_note extends adhoc_task {
    /** @var transcriber|null Transcriber, injected by tests. */
    protected $transcriber = null;

    /**
     * Creates the task for one voice note.
     *
     * @param context_module $context Assignment module context.
     * @param int $gradeid assign_grades.id
     * @param string $contenthash Content hash of the voice note.
     * @return self
     */
    public static function create(context_module $context, int $gradeid, string $contenthash): self {
        $task = new self();
        $task->set_custom_data([
            'contextid' => (int)$context->id,
            'gradeid' => $gradeid,
            'contenthash' => $contenthash,
        ]);
        $task->set_component('assignfeedback_quickclip');
        return $task;
    }

    /**
     * Queues a transcript for the voice note of one grade when transcription is on and no transcript exists.
     *
     * @param context_module $context Assignment module context.
     * @param int $gradeid assign_grades.id
     * @return bool Whether a task was queued.
     */
    public static function queue_if_needed(context_module $context, int $gradeid): bool {
        global $DB;

        if (!transcriber::is_enabled()) {
            return false;
        }
        $transcript = $DB->get_field('assignfeedback_quickclip_grade', 'transcript', ['grade' => $gradeid]);
        if ($transcript === false || trim((string)$transcript) !== '') {
            return false;
        }
        $file = self::find_voice_note((int)$context->id, $gradeid, null);
        if (!$file) {
            return false;
        }
        \core\task\manager::queue_adhoc_task(self::create($context, $gradeid, $file->get_contenthash()), true);
        return true;
    }

    /**
     * Sets the transcriber used by execute().
     *
     * @param transcriber $transcriber Transcriber.
     * @return void
     */
    public function set_transcriber(transcriber $transcriber): void {
        $this->transcriber = $transcriber;
    }

    /**
     * Name of the task, shown on the ad hoc task admin page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('tasktranscribe', 'assignfeedback_quickclip');
    }

    /**
     * Drafts and stores the transcript.
     *
     * @return void
     */
    public function execute() {
        global $CFG, $DB;

        $data = $this->get_custom_data();
        $gradeid = (int)($data->gradeid ?? 0);
        $context = context::instance_by_id((int)($data->contextid ?? 0), IGNORE_MISSING);
        if (!$context instanceof context_module || !transcriber::is_enabled()) {
            mtrace('QuickClip transcription is off or the assignment no longer exists.');
            return;
        }

        $feedback = $DB->get_record('assignfeedback_quickclip_grade', ['grade' => $gradeid]);
        if (!$feedback || trim((string)$feedback->transcript) !== '') {
            mtrace('Voice note of grade ' . $gradeid . ' already has a transcript.');
            return;
        }
        $file = self::find_voice_note((int)$context->id, $gradeid, (string)($data->contenthash ?? ''));
        if (!$file) {
            mtrace('Voice note of grade ' . $gradeid . ' was replaced or removed.');
            return;
        }
        if ($file->get_filesize() > transcriber::MAX_BYTES) {
            mtrace('Voice note of grade ' . $gradeid . ' is too large to transcribe.');
            return;
        }

        $transcriber = $this->transcriber ?? new transcriber();
        $text = $transcriber->transcribe($file, $this->get_language($context));
        if ($text === '') {
            mtrace('No speech found in the voice note of grade ' . $gradeid . '.');
            return;
        }

        $select = 'id = :id AND (transcript IS NULL OR ' . $DB->sql_compare_text('transcript') . ' = :empty)';
        $params = ['id' => $feedback->id, 'empty' => ''];
        if (!$DB->record_exists_select('assignfeedback_quickclip_grade', $select, $params)) {
            mtrace('The grader added a transcript in the meantime; nothing changed.');
            return;
        }
        // Text and mark are written together, so students never see the draft in between.
        $DB->execute(
            "UPDATE {assignfeedback_quickclip_grade}
                SET transcript = :transcript, transcriptdraft = 1, timemodified = :now
              WHERE $select",
            $params + ['transcript' => $text, 'now' => time()]
        );

        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($context, null, null);
        transcript_drafted::create([
            'context' => $context,
            'anonymous' => $assign->is_blind_marking() ? 1 : 0,
            'objectid' => (int)$feedback->id,
            'relateduserid' => (int)$DB->get_field('assign_grades', 'userid', ['id' => $gradeid]),
            'userid' => 0,
            'other' => ['assignid' => (int)$feedback->assignment, 'gradeid' => $gradeid, 'automatic' => true],
        ])->trigger();
        mtrace('Transcript drafted for the voice note of grade ' . $gradeid . '.');
    }

    /**
     * Finds the voice note of a grade.
     *
     * @param int $contextid Assignment module context id.
     * @param int $gradeid assign_grades.id
     * @param string|null $contenthash Expected content hash, null for any.
     * @return stored_file|null
     */
    protected static function find_voice_note(int $contextid, int $gradeid, ?string $contenthash): ?stored_file {
        $files = get_file_storage()->get_area_files(
            $contextid,
            'assignfeedback_quickclip',
            'quickclip_audio',
            $gradeid,
            'id',
            false
        );
        foreach ($files as $file) {
            if ($contenthash === null || $file->get_contenthash() === $contenthash) {
                return $file;
            }
        }
        return null;
    }

    /**
     * Language of the course when it is forced, otherwise empty so the service detects it.
     *
     * @param context_module $context Assignment module context.
     * @return string
     */
    protected function get_language(context_module $context): string {
        $course = get_course($context->get_course_context()->instanceid);
        return transcriber::clean_language((string)($course->lang ?? ''));
    }
}
