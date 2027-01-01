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
 * QuickClip assignment feedback plugin class.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use assignfeedback_quickclip\bank\analytics_engine;
use assignfeedback_quickclip\bank\snippet_manager;
use assignfeedback_quickclip\event\feedback_saved;
use assignfeedback_quickclip\media\audio_processor;
use assignfeedback_quickclip\output\grader_drawer;
use assignfeedback_quickclip\output\student_feedback;
use assignfeedback_quickclip\task\transcribe_voice_note;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Snippet, voice note and screen clip feedback for assignments.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_feedback_quickclip extends assign_feedback_plugin {
    /** @var string Plugin component name. */
    public const COMPONENT = 'assignfeedback_quickclip';

    /** @var string File area for voice notes. */
    public const FILEAREA_AUDIO = 'quickclip_audio';

    /** @var string File area for annotated screen clips. */
    public const FILEAREA_CLIPS = 'quickclip_clips';

    /** @var string[] Allowed snippet categories, in display order. */
    public const CATEGORIES = ['strength', 'improve', 'critical', 'resource'];

    /** @var int Largest number of snippet references stored for one submission. */
    public const MAX_SNIPPETS = 100;

    /** @var int Largest transcript length in characters. */
    public const MAX_TRANSCRIPT = 20000;

    /** @var int Largest accepted size of the hidden payload field in bytes. */
    public const MAX_PAYLOAD = 65536;

    /** @var string Form element prefix shared by every QuickClip field. */
    public const PREFIX = 'assignfeedbackquickclip';

    /**
     * Returns the localised plugin name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', self::COMPONENT);
    }

    /**
     * Loads the QuickClip feedback record of one grade.
     *
     * @param int $gradeid assign_grades.id
     * @return stdClass|null
     */
    public function get_feedback(int $gradeid): ?stdClass {
        global $DB;

        if ($gradeid <= 0) {
            return null;
        }
        $record = $DB->get_record('assignfeedback_quickclip_grade', ['grade' => $gradeid]);
        return $record ?: null;
    }

    /**
     * Adds the per-assignment QuickClip options to the assignment settings form.
     *
     * @param MoodleQuickForm $mform Assignment settings form.
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        $enabled = self::COMPONENT . '_enabled';

        $name = self::COMPONENT . '_destination';
        $mform->addElement('select', $name, get_string('destination', self::COMPONENT), [
            'card' => get_string('destinationcard', self::COMPONENT),
            'comments' => get_string('destinationcomments', self::COMPONENT),
        ]);
        $mform->addHelpButton($name, 'destination', self::COMPONENT);
        $mform->setDefault($name, $this->get_setting_or_default('destination'));
        $mform->hideIf($name, $enabled, 'notchecked');

        $toggles = [
            'voice' => 'allowvoice',
            'clips' => 'allowclips',
            'deltas' => 'allowdeltas',
        ];
        foreach ($toggles as $setting => $sitesetting) {
            if (!get_config(self::COMPONENT, $sitesetting)) {
                continue;
            }
            $name = self::COMPONENT . '_' . $setting;
            $mform->addElement('selectyesno', $name, get_string('enable' . $setting, self::COMPONENT));
            $mform->addHelpButton($name, 'enable' . $setting, self::COMPONENT);
            $mform->setDefault($name, $this->get_setting_or_default($setting));
            $mform->hideIf($name, $enabled, 'notchecked');
        }
    }

    /**
     * Stores the per-assignment QuickClip options.
     *
     * @param stdClass $data Assignment settings form data.
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $destination = $data->{self::COMPONENT . '_destination'} ?? 'card';
        $this->set_config('destination', $destination === 'comments' ? 'comments' : 'card');

        foreach (['voice', 'clips', 'deltas'] as $setting) {
            $field = self::COMPONENT . '_' . $setting;
            $value = property_exists($data, $field) ? (int)!empty($data->$field) : (int)$this->get_setting_or_default($setting);
            $this->set_config($setting, $value);
        }
        return true;
    }

    /**
     * Returns the plugin settings for external functions and the mobile app.
     *
     * @return array
     */
    public function get_config_for_external() {
        return [
            'destination' => $this->get_setting_or_default('destination'),
            'voice' => (int)$this->is_voice_enabled(),
            'clips' => (int)$this->is_clips_enabled(),
            'deltas' => (int)$this->are_deltas_enabled(),
            'maxduration' => $this->get_max_duration(),
        ];
    }

    /**
     * Grading fields accepted by mod_assign_save_grade and mod_assign_save_grades in plugindata.
     *
     * @return array
     */
    public function get_external_parameters() {
        $editor = new external_single_structure([
            'text' => new external_value(PARAM_RAW, 'Feedback note'),
            'format' => new external_value(PARAM_INT, 'Text format of the note'),
        ], 'QuickClip feedback note', VALUE_OPTIONAL);

        return [
            self::PREFIX . '_editor' => $editor,
            self::PREFIX . '_transcript' => new external_value(PARAM_RAW, 'Voice note transcript, plain text', VALUE_OPTIONAL),
            self::PREFIX . '_payload' => new external_value(
                PARAM_RAW,
                'JSON with the inserted snippets [{id, category, delta}] and the recorded voice note length in seconds',
                VALUE_OPTIONAL
            ),
            self::PREFIX . '_audio_filemanager' => new external_value(
                PARAM_INT,
                'Draft area with the voice note',
                VALUE_OPTIONAL
            ),
            self::PREFIX . '_clips_filemanager' => new external_value(
                PARAM_INT,
                'Draft area with the screen clips',
                VALUE_OPTIONAL
            ),
        ];
    }

    /**
     * Whether voice notes can be recorded in this assignment.
     *
     * @return bool
     */
    public function is_voice_enabled(): bool {
        return get_config(self::COMPONENT, 'allowvoice') && $this->get_setting_or_default('voice');
    }

    /**
     * Whether screen clips can be attached in this assignment.
     *
     * @return bool
     */
    public function is_clips_enabled(): bool {
        return get_config(self::COMPONENT, 'allowclips') && $this->get_setting_or_default('clips');
    }

    /**
     * Whether snippet point deltas may adjust the grade in this assignment.
     *
     * @return bool
     */
    public function are_deltas_enabled(): bool {
        return get_config(self::COMPONENT, 'allowdeltas') && $this->get_setting_or_default('deltas');
    }

    /**
     * Longest voice note in seconds, as set by the site administrator.
     *
     * @return int
     */
    public function get_max_duration(): int {
        $seconds = (int)get_config(self::COMPONENT, 'maxduration');
        return $seconds > 0 ? $seconds : 90;
    }

    /**
     * Returns an assignment setting, falling back to the site default when it was never saved.
     *
     * @param string $name destination, voice, clips or deltas.
     * @return string|int
     */
    protected function get_setting_or_default(string $name) {
        $value = $this->get_config($name);
        if ($value !== false && $value !== null) {
            return $value;
        }
        if ($name === 'destination') {
            return get_config(self::COMPONENT, 'destination') ?: 'card';
        }
        // Voice notes and screen clips are on unless switched off, point deltas are opt-in.
        return $name === 'deltas' ? 0 : 1;
    }

    /**
     * File manager options for the voice note area.
     *
     * @return array
     */
    protected function get_audio_options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => $this->get_max_bytes(),
            'accepted_types' => ['web_audio', '.webm', '.ogg', '.mp3', '.m4a', '.wav'],
            'return_types' => FILE_INTERNAL,
        ];
    }

    /**
     * File manager options for the screen clip area.
     *
     * @return array
     */
    protected function get_clip_options(): array {
        $maxclips = (int)get_config(self::COMPONENT, 'maxclips');
        return [
            'subdirs' => 0,
            'maxfiles' => $maxclips > 0 ? $maxclips : 5,
            'maxbytes' => $this->get_max_bytes(),
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.webp'],
            'return_types' => FILE_INTERNAL,
        ];
    }

    /**
     * Upload size limit inherited from the course and site.
     *
     * @return int
     */
    protected function get_max_bytes(): int {
        global $CFG;

        $course = $this->assignment->get_course();
        return (int)get_user_max_upload_file_size($this->assignment->get_context(), $CFG->maxbytes, $course->maxbytes);
    }

    /**
     * Editor options for the feedback note.
     *
     * @return array
     */
    protected function get_editor_options(): array {
        return [
            'maxfiles' => 0,
            'noclean' => false,
            'context' => $this->assignment->get_context(),
        ];
    }

    /**
     * Adds the QuickClip fields to the grading form.
     *
     * @param stdClass|null $grade Grade record, null before the first grade exists.
     * @param MoodleQuickForm $mform Grading form.
     * @param stdClass $data Form data.
     * @param int $userid Student being graded.
     * @return bool
     */
    public function get_form_elements_for_user($grade, MoodleQuickForm $mform, stdClass $data, $userid) {
        $gradeid = $grade ? (int)$grade->id : 0;
        $feedback = $this->get_feedback($gradeid);
        $this->prepare_form_data($data, $feedback, $gradeid);

        $this->add_drawer($mform, (int)$userid, $gradeid);
        $mform->addElement('html', html_writer::start_div('qclip-form', [
            'data-region' => 'assignfeedback_quickclip',
            'data-userid' => (int)$userid,
            'data-gradeid' => $gradeid,
            'data-destination' => $this->get_setting_or_default('destination'),
            'data-maxduration' => $this->get_max_duration(),
        ]));

        $mform->addElement(
            'editor',
            self::PREFIX . '_editor',
            get_string('feedbacknote', self::COMPONENT),
            null,
            $this->get_editor_options()
        );
        $mform->addHelpButton(self::PREFIX . '_editor', 'feedbacknote', self::COMPONENT);

        if ($this->is_voice_enabled()) {
            $mform->addElement(
                'filemanager',
                self::PREFIX . '_audio_filemanager',
                get_string('voicenote', self::COMPONENT),
                null,
                $this->get_audio_options()
            );
            $mform->addHelpButton(self::PREFIX . '_audio_filemanager', 'voicenote', self::COMPONENT);
            $mform->addElement(
                'textarea',
                self::PREFIX . '_transcript',
                get_string(empty($feedback->transcriptdraft) ? 'transcript' : 'transcriptdraft', self::COMPONENT),
                ['rows' => 3, 'class' => 'qclip-transcript']
            );
            $mform->setType(self::PREFIX . '_transcript', PARAM_RAW);
        }

        if ($this->is_clips_enabled()) {
            $mform->addElement(
                'filemanager',
                self::PREFIX . '_clips_filemanager',
                get_string('screenclips', self::COMPONENT),
                null,
                $this->get_clip_options()
            );
            $mform->addHelpButton(self::PREFIX . '_clips_filemanager', 'screenclips', self::COMPONENT);
        }

        $mform->addElement('hidden', self::PREFIX . '_payload');
        $mform->setType(self::PREFIX . '_payload', PARAM_RAW);
        $mform->addElement('html', html_writer::end_div());

        return true;
    }

    /**
     * Adds the grading drawer above the QuickClip fields and starts its script.
     *
     * @param MoodleQuickForm $mform Grading form.
     * @param int $userid Student being graded.
     * @param int $gradeid assign_grades.id or 0.
     * @return void
     */
    protected function add_drawer(MoodleQuickForm $mform, int $userid, int $gradeid): void {
        global $PAGE;

        $drawer = new grader_drawer($this, $this->assignment, $userid, $gradeid);
        $output = $PAGE->get_renderer('core');
        $mform->addElement('html', $output->render($drawer));
        $PAGE->requires->js_call_amd('assignfeedback_quickclip/grader_drawer', 'init', [$drawer->get_id()]);
    }

    /**
     * Where inserted snippets go: card or comments.
     *
     * @return string
     */
    public function get_destination(): string {
        return $this->get_setting_or_default('destination') === 'comments' ? 'comments' : 'card';
    }

    /**
     * Largest number of screen clips per submission.
     *
     * @return int
     */
    public function get_max_clips(): int {
        return (int)$this->get_clip_options()['maxfiles'];
    }

    /**
     * Upload size limit for voice notes and screen clips.
     *
     * @return int
     */
    public function get_upload_limit(): int {
        return $this->get_max_bytes();
    }

    /**
     * Fills the grading form data with stored feedback and draft file areas.
     *
     * Values already present in $data, for example after a failed validation, are kept.
     *
     * @param stdClass $data Form data, changed in place.
     * @param stdClass|null $feedback Stored QuickClip feedback.
     * @param int $gradeid assign_grades.id or 0.
     * @return void
     */
    protected function prepare_form_data(stdClass $data, ?stdClass $feedback, int $gradeid): void {
        $context = $this->assignment->get_context();

        if (empty($data->{self::PREFIX . '_editor'}['text'])) {
            $data->{self::PREFIX} = $feedback->renderedhtml ?? '';
            $data->{self::PREFIX . 'format'} = $feedback->renderedformat ?? FORMAT_HTML;
            file_prepare_standard_editor($data, self::PREFIX, $this->get_editor_options(), $context);
        }
        if (!isset($data->{self::PREFIX . '_transcript'})) {
            $data->{self::PREFIX . '_transcript'} = $feedback->transcript ?? '';
        }
        if (!isset($data->{self::PREFIX . '_payload'})) {
            $data->{self::PREFIX . '_payload'} = json_encode([
                'snippets' => $this->decode_snippets($feedback->snippetsjson ?? null),
                'audioduration' => (int)($feedback->audioduration ?? 0),
            ]);
        }

        if ($this->is_voice_enabled()) {
            file_prepare_standard_filemanager(
                $data,
                self::PREFIX . '_audio',
                $this->get_audio_options(),
                $context,
                self::COMPONENT,
                self::FILEAREA_AUDIO,
                $gradeid
            );
        }
        if ($this->is_clips_enabled()) {
            file_prepare_standard_filemanager(
                $data,
                self::PREFIX . '_clips',
                $this->get_clip_options(),
                $context,
                self::COMPONENT,
                self::FILEAREA_CLIPS,
                $gradeid
            );
        }
    }

    /**
     * Whether the grader changed any QuickClip field.
     *
     * @param stdClass $grade Grade record.
     * @param stdClass $data Grading form data.
     * @return bool
     */
    public function is_feedback_modified(stdClass $grade, stdClass $data) {
        $feedback = $this->get_feedback((int)$grade->id);
        $values = $this->extract_values($data, $feedback);

        if (trim((string)($feedback->renderedhtml ?? '')) !== trim($values->renderedhtml)) {
            return true;
        }
        if ($values->transcript !== null && (string)($feedback->transcript ?? '') !== $values->transcript) {
            return true;
        }
        if ($values->transcript !== null && !empty($feedback->transcriptdraft)) {
            // Saving an unchanged draft is how the grader confirms it.
            return true;
        }
        if ($this->decode_snippets($feedback->snippetsjson ?? null) != $values->snippets) {
            return true;
        }

        $areas = [
            self::FILEAREA_AUDIO => self::PREFIX . '_audio_filemanager',
            self::FILEAREA_CLIPS => self::PREFIX . '_clips_filemanager',
        ];
        foreach ($areas as $filearea => $field) {
            if (!empty($data->$field) && $this->draft_differs((int)$data->$field, $filearea, (int)$grade->id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Compares a draft area with the stored files of one grade.
     *
     * @param int $draftitemid Draft item id from the form.
     * @param string $filearea QuickClip file area.
     * @param int $gradeid assign_grades.id
     * @return bool True when files were added, removed or replaced.
     */
    protected function draft_differs(int $draftitemid, string $filearea, int $gradeid): bool {
        global $USER;

        $fs = get_file_storage();
        $draft = $fs->get_area_files(context_user::instance($USER->id)->id, 'user', 'draft', $draftitemid, 'id', false);
        $stored = $fs->get_area_files($this->assignment->get_context()->id, self::COMPONENT, $filearea, $gradeid, 'id', false);

        $signature = static function (array $files): array {
            $list = [];
            foreach ($files as $file) {
                $list[] = $file->get_filepath() . $file->get_filename() . ':' . $file->get_contenthash();
            }
            sort($list);
            return $list;
        };
        return $signature($draft) !== $signature($stored);
    }

    /**
     * Saves the QuickClip feedback of one grade.
     *
     * @param stdClass $grade Grade record.
     * @param stdClass $data Grading form data.
     * @return bool
     */
    public function save(stdClass $grade, stdClass $data) {
        global $DB, $USER;

        $gradeid = (int)$grade->id;
        $context = $this->assignment->get_context();
        $feedback = $this->get_feedback($gradeid);
        $values = $this->extract_values($data, $feedback);

        $known = array_map(
            static fn(stored_file $file): string => $file->get_contenthash(),
            get_file_storage()->get_area_files($context->id, self::COMPONENT, self::FILEAREA_AUDIO, $gradeid, 'id', false)
        );
        if (!empty($data->{self::PREFIX . '_audio_filemanager'}) && $this->is_voice_enabled()) {
            $draftid = (int)$data->{self::PREFIX . '_audio_filemanager'};
            if ($this->draft_differs($draftid, self::FILEAREA_AUDIO, $gradeid)) {
                // The stored length belongs to the recording that is replaced here.
                $values->audioduration = $values->audioduration ?? 0;
                if (!empty($feedback->transcriptdraft) && $values->transcript === (string)$feedback->transcript) {
                    // So does an automatic transcript that nobody has changed. The new recording gets its own.
                    $values->transcript = '';
                }
            }
            file_save_draft_area_files(
                $draftid,
                $context->id,
                self::COMPONENT,
                self::FILEAREA_AUDIO,
                $gradeid,
                $this->get_audio_options()
            );
        }
        if (!empty($data->{self::PREFIX . '_clips_filemanager'}) && $this->is_clips_enabled()) {
            file_save_draft_area_files(
                (int)$data->{self::PREFIX . '_clips_filemanager'},
                $context->id,
                self::COMPONENT,
                self::FILEAREA_CLIPS,
                $gradeid,
                $this->get_clip_options()
            );
        }

        $audio = audio_processor::process_area(
            $context,
            $gradeid,
            $values->audioduration ?? (int)($feedback->audioduration ?? 0),
            $this->get_max_duration(),
            $known
        );
        $this->notify_rejected_audio($audio->rejected);

        $available = snippet_manager::get_available_snippets($context, (int)$USER->id);
        $snippets = snippet_manager::freeze_references(
            $values->snippets,
            $this->decode_snippets($feedback->snippetsjson ?? null),
            $available
        );
        $now = time();

        $record = $feedback ?? (object)[
            'assignment' => (int)$this->assignment->get_instance()->id,
            'grade' => $gradeid,
            'timecreated' => $now,
        ];
        $record->renderedhtml = $values->renderedhtml;
        $record->renderedformat = $values->renderedformat;
        $record->snippetsjson = json_encode($snippets);
        if ($values->transcript !== null) {
            $record->transcript = $values->transcript;
            $record->transcriptdraft = 0;
        }
        $record->audioduration = $audio->duration;
        $record->timemodified = $now;

        $transaction = $DB->start_delegated_transaction();
        try {
            if (!empty($record->id)) {
                $DB->update_record('assignfeedback_quickclip_grade', $record);
            } else {
                $record->id = $DB->insert_record('assignfeedback_quickclip_grade', $record);
            }
            if (analytics_engine::is_enabled()) {
                snippet_manager::record_usage(
                    (int)$record->assignment,
                    (int)$grade->userid,
                    (int)$USER->id,
                    array_column($snippets, 'id'),
                    $available
                );
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }

        feedback_saved::create_from_feedback($this->assignment, $record, $grade, [
            'snippets' => count($snippets),
            'voice' => $this->count_files($gradeid, self::FILEAREA_AUDIO) > 0,
            'clips' => $this->count_files($gradeid, self::FILEAREA_CLIPS),
        ])->trigger();

        if ($this->is_voice_enabled()) {
            transcribe_voice_note::queue_if_needed($context, $gradeid);
        }
        return true;
    }

    /**
     * Tells the grader which voice notes were not kept.
     *
     * @param array $rejected File name => audio_processor::REJECT_* reason.
     * @return void
     */
    protected function notify_rejected_audio(array $rejected): void {
        foreach ($rejected as $filename => $reason) {
            if ($reason === audio_processor::REJECT_LENGTH) {
                $message = get_string('audioremovedlength', self::COMPONENT, (object)[
                    'name' => $filename,
                    'max' => self::format_duration($this->get_max_duration()),
                ]);
            } else {
                $message = get_string('audioremovedtype', self::COMPONENT, $filename);
            }
            \core\notification::warning(s($message));
        }
    }

    /**
     * Reads and validates the QuickClip values of a grading form submission or a web service call.
     *
     * Only the grading form sends all fields. Web services, the app and other grading tools often send some or none of
     * them, so the stored value counts for a field that was not sent or cannot be read.
     *
     * @param stdClass $data Grading form data.
     * @param stdClass|null $feedback Stored QuickClip feedback.
     * @return stdClass renderedhtml, renderedformat, snippets, and transcript and audioduration, which are null when not sent.
     */
    protected function extract_values(stdClass $data, ?stdClass $feedback): stdClass {
        $editor = $data->{self::PREFIX . '_editor'} ?? null;
        if (!is_array($editor) || !isset($editor['text'])) {
            $editor = ['text' => $feedback->renderedhtml ?? '', 'format' => $feedback->renderedformat ?? FORMAT_HTML];
        }

        $raw = (string)($data->{self::PREFIX . '_payload'} ?? '');
        $payload = strlen($raw) <= self::MAX_PAYLOAD ? json_decode($raw, true, 4) : null;
        $snippets = is_array($payload) ? ($payload['snippets'] ?? null) : null;
        $duration = is_array($payload) ? ($payload['audioduration'] ?? null) : null;

        $transcript = null;
        if (isset($data->{self::PREFIX . '_transcript'})) {
            $transcript = core_text::substr(trim((string)$data->{self::PREFIX . '_transcript'}), 0, self::MAX_TRANSCRIPT);
        }

        return (object)[
            'renderedhtml' => (string)$editor['text'],
            'renderedformat' => (int)($editor['format'] ?? FORMAT_HTML),
            'transcript' => $transcript,
            'snippets' => is_array($snippets)
                ? $this->clean_snippets($snippets)
                : $this->decode_snippets($feedback->snippetsjson ?? null),
            'audioduration' => is_numeric($duration) ? max(0, (int)$duration) : null,
        ];
    }

    /**
     * Normalises a list of snippet references.
     *
     * Each entry keeps the snippet id, its category and the point delta that applied when it was used,
     * so later edits to the snippet library do not change released feedback. Id 0 marks a reference whose
     * snippet is not available on this site, for example after a restore from another site.
     *
     * @param mixed $snippets Decoded payload value.
     * @return array List of ['id' => int, 'category' => string, 'delta' => float|null].
     */
    protected function clean_snippets($snippets): array {
        if (!is_array($snippets)) {
            return [];
        }

        $clean = [];
        foreach (array_slice(array_values($snippets), 0, self::MAX_SNIPPETS) as $entry) {
            if (!is_array($entry) || !isset($entry['id']) || !is_numeric($entry['id']) || (int)$entry['id'] < 0) {
                continue;
            }
            $category = (string)($entry['category'] ?? '');
            $delta = $entry['delta'] ?? null;
            $clean[] = [
                'id' => (int)$entry['id'],
                'category' => in_array($category, self::CATEGORIES, true) ? $category : 'improve',
                'delta' => is_numeric($delta) ? round((float)$delta, 2) : null,
            ];
        }
        return $clean;
    }

    /**
     * Decodes stored snippet references.
     *
     * @param string|null $json snippetsjson column value.
     * @return array
     */
    protected function decode_snippets(?string $json): array {
        if ($json === null || $json === '') {
            return [];
        }
        return $this->clean_snippets(json_decode($json, true));
    }

    /**
     * Counts the files of one QuickClip area.
     *
     * @param int $gradeid assign_grades.id
     * @param string $filearea QuickClip file area.
     * @return int
     */
    protected function count_files(int $gradeid, string $filearea): int {
        $fs = get_file_storage();
        $files = $fs->get_area_files($this->assignment->get_context()->id, self::COMPONENT, $filearea, $gradeid, 'id', false);
        return count($files);
    }

    /**
     * Short summary for the grading table and the student feedback status.
     *
     * @param stdClass $grade Grade record.
     * @param bool $showviewlink Set to true to offer the full feedback view.
     * @return string
     */
    public function view_summary(stdClass $grade, &$showviewlink) {
        $feedback = $this->get_feedback((int)$grade->id);
        $parts = [];

        $notes = count($this->decode_snippets($feedback->snippetsjson ?? null));
        if ($notes === 0 && $this->has_note_text($feedback)) {
            $notes = 1;
        }
        if ($notes > 0) {
            $parts[] = get_string($notes === 1 ? 'summarynote' : 'summarynotes', self::COMPONENT, $notes);
        }

        if ($this->count_files((int)$grade->id, self::FILEAREA_AUDIO) > 0) {
            $parts[] = get_string('summaryvoice', self::COMPONENT, self::format_duration((int)($feedback->audioduration ?? 0)));
        }

        $clips = $this->count_files((int)$grade->id, self::FILEAREA_CLIPS);
        if ($clips > 0) {
            $parts[] = get_string($clips === 1 ? 'summaryclip' : 'summaryclips', self::COMPONENT, $clips);
        }

        $showviewlink = !empty($parts);
        return implode(' · ', $parts);
    }

    /**
     * Full feedback view: category pills, note, voice note with transcript and screen clips.
     *
     * @param stdClass $grade Grade record.
     * @return string
     */
    public function view(stdClass $grade) {
        global $PAGE;

        $gradeid = (int)$grade->id;
        $feedback = $this->get_feedback($gradeid);
        $card = new student_feedback(
            $this->assignment->get_context(),
            $gradeid,
            $feedback,
            $this->decode_snippets($feedback->snippetsjson ?? null),
            $this->has_note_text($feedback)
        );
        if ($card->is_empty()) {
            return '';
        }
        $PAGE->requires->js_call_amd('assignfeedback_quickclip/feedback_card', 'init', [$card->get_id()]);
        return $PAGE->get_renderer('core')->render($card);
    }

    /**
     * Text fields shown by the Moodle app and returned by mod_assign web services.
     *
     * @return array Field name => description.
     */
    public function get_editor_fields() {
        return [
            'quickclip' => get_string('feedbacknote', self::COMPONENT),
            'transcript' => get_string('transcript', self::COMPONENT),
        ];
    }

    /**
     * Text of one field returned by get_editor_fields().
     *
     * @param string $name Field name.
     * @param int $gradeid assign_grades.id
     * @param int|null $markid Marker record on sites with several markers; QuickClip feedback belongs to the grade.
     * @return string
     */
    public function get_editor_text($name, $gradeid, ?int $markid = null) {
        $feedback = $this->get_feedback((int)$gradeid);
        if (!$feedback) {
            return '';
        }
        if ($name === 'quickclip') {
            return (string)$feedback->renderedhtml;
        }
        if ($name === 'transcript') {
            return self::get_checked_transcript($feedback);
        }
        return '';
    }

    /**
     * Format of one field returned by get_editor_fields().
     *
     * @param string $name Field name.
     * @param int $gradeid assign_grades.id
     * @return int
     */
    public function get_editor_format($name, $gradeid) {
        if ($name === 'transcript') {
            return FORMAT_PLAIN;
        }
        $feedback = $this->get_feedback((int)$gradeid);
        return (int)($feedback->renderedformat ?? FORMAT_HTML);
    }

    /**
     * Transcript that may be shown outside of the grading form.
     *
     * @param stdClass|null $feedback Stored QuickClip feedback.
     * @return string Empty while the transcript is an automatic draft that no grader has saved.
     */
    public static function get_checked_transcript(?stdClass $feedback): string {
        if (!$feedback || !empty($feedback->transcriptdraft)) {
            return '';
        }
        return trim((string)($feedback->transcript ?? ''));
    }

    /**
     * Whether the stored feedback has a non-empty note.
     *
     * @param stdClass|null $feedback Stored QuickClip feedback.
     * @return bool
     */
    protected function has_note_text(?stdClass $feedback): bool {
        if (!$feedback || $feedback->renderedhtml === null) {
            return false;
        }
        return trim(html_to_text((string)$feedback->renderedhtml, 0, false)) !== '';
    }

    /**
     * Formats a voice note length as m:ss.
     *
     * @param int $seconds Length in seconds.
     * @return string
     */
    public static function format_duration(int $seconds): string {
        $seconds = max(0, $seconds);
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * Whether this grade has no QuickClip feedback at all.
     *
     * @param stdClass $grade Grade record.
     * @return bool
     */
    public function is_empty(stdClass $grade) {
        $gradeid = (int)$grade->id;
        $feedback = $this->get_feedback($gradeid);

        if ($this->has_note_text($feedback) || $this->decode_snippets($feedback->snippetsjson ?? null)) {
            return false;
        }
        if (self::get_checked_transcript($feedback) !== '') {
            return false;
        }
        return $this->count_files($gradeid, self::FILEAREA_AUDIO) === 0
            && $this->count_files($gradeid, self::FILEAREA_CLIPS) === 0;
    }

    /**
     * Removes the feedback of the assignment.
     *
     * Moodle calls this for a deleted assignment and also when a course reset deletes all submissions. The snippets of the
     * teachers must outlive a reset, so the observer removes them once the activity is gone.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;

        $assignmentid = (int)$this->assignment->get_instance()->id;
        $context = $this->assignment->get_context();

        $DB->delete_records('assignfeedback_quickclip_usage', ['assignment' => $assignmentid]);
        $DB->delete_records('assignfeedback_quickclip_grade', ['assignment' => $assignmentid]);

        $fs = get_file_storage();
        $fs->delete_area_files($context->id, self::COMPONENT, self::FILEAREA_AUDIO);
        $fs->delete_area_files($context->id, self::COMPONENT, self::FILEAREA_CLIPS);

        return true;
    }

    /**
     * File areas used by this plugin.
     *
     * @return array File area => description.
     */
    public function get_file_areas() {
        return [
            self::FILEAREA_AUDIO => get_string('voicenote', self::COMPONENT),
            self::FILEAREA_CLIPS => get_string('screenclips', self::COMPONENT),
        ];
    }
}
