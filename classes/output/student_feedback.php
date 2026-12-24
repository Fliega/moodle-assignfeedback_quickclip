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

namespace assignfeedback_quickclip\output;

use context_module;
use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;
use stdClass;
use stored_file;

/**
 * Feedback card shown to the student: category pills, note, voice note with transcript and screen clips.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class student_feedback implements named_templatable, renderable {
    /** @var string[] Playback speeds offered for voice notes. */
    public const SPEEDS = ['1', '1.25', '1.5'];

    /** @var string Unique id of the card element. */
    protected string $id;

    /** @var stored_file[] Voice note files. */
    protected array $audio;

    /** @var stored_file[] Screen clip files. */
    protected array $clips;

    /**
     * Constructor.
     *
     * @param context_module $context Assignment context.
     * @param int $gradeid assign_grades.id
     * @param stdClass|null $feedback Stored QuickClip feedback.
     * @param array $snippets Cleaned snippet references.
     * @param bool $hasnote Whether the note has text.
     */
    public function __construct(
        /** @var context_module Assignment context. */
        protected context_module $context,
        /** @var int assign_grades.id */
        protected int $gradeid,
        /** @var stdClass|null Stored QuickClip feedback. */
        protected ?stdClass $feedback,
        /** @var array Cleaned snippet references. */
        protected array $snippets,
        /** @var bool Whether the note has text. */
        protected bool $hasnote
    ) {
        $this->id = 'qclip-card-' . random_string(8);
        $this->audio = $this->get_files(\assign_feedback_quickclip::FILEAREA_AUDIO);
        $this->clips = $this->get_files(\assign_feedback_quickclip::FILEAREA_CLIPS);
    }

    /**
     * Id of the card element, passed to the card script.
     *
     * @return string
     */
    public function get_id(): string {
        return $this->id;
    }

    /**
     * Whether there is nothing to show.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return !$this->snippets && !$this->hasnote && !$this->audio && !$this->clips && $this->get_transcript() === '';
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer Renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'assignfeedback_quickclip/student_feedback';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $note = '';
        if ($this->hasnote) {
            $note = format_text($this->feedback->renderedhtml, (int)$this->feedback->renderedformat, ['context' => $this->context]);
        }

        $audio = [];
        foreach ($this->audio as $file) {
            $audio[] = ['url' => $this->file_url($file)->out(false), 'mimetype' => $file->get_mimetype()];
        }

        $clips = [];
        foreach ($this->clips as $index => $file) {
            $clips[] = [
                'url' => $this->file_url($file)->out(false),
                'alt' => get_string('screenclipalt', 'assignfeedback_quickclip', $index + 1),
                'filename' => $file->get_filename(),
            ];
        }

        $speeds = [];
        foreach (self::SPEEDS as $speed) {
            $speeds[] = [
                'value' => $speed,
                'label' => format_float((float)$speed, 2, true, true) . '×',
                'active' => $speed === '1',
            ];
        }

        $transcript = $this->get_transcript();
        $duration = (int)($this->feedback->audioduration ?? 0);
        return [
            'id' => $this->id,
            'pills' => $this->export_pills(),
            'hasnote' => $note !== '',
            'note' => $note,
            'hasaudio' => !empty($audio),
            'audio' => $audio,
            'duration' => $duration > 0 ? \assign_feedback_quickclip::format_duration($duration) : '',
            'speeds' => $speeds,
            'hastranscript' => $transcript !== '',
            'transcript' => $transcript,
            'hasclips' => !empty($clips),
            'clips' => $clips,
        ];
    }

    /**
     * One pill per snippet category used, with its count.
     *
     * @return array
     */
    protected function export_pills(): array {
        $counts = array_count_values(array_column($this->snippets, 'category'));
        $pills = [];
        foreach (\assign_feedback_quickclip::CATEGORIES as $category) {
            if (empty($counts[$category])) {
                continue;
            }
            $pills[] = [
                'category' => $category,
                'name' => get_string('category' . $category, 'assignfeedback_quickclip'),
                'count' => $counts[$category],
            ];
        }
        return $pills;
    }

    /**
     * Transcript of the voice note, empty without one and while it is an unchecked draft.
     *
     * @return string
     */
    protected function get_transcript(): string {
        return \assign_feedback_quickclip::get_checked_transcript($this->feedback);
    }

    /**
     * Files of one QuickClip area, sorted by name.
     *
     * @param string $filearea File area.
     * @return stored_file[]
     */
    protected function get_files(string $filearea): array {
        if ($this->gradeid <= 0) {
            return [];
        }
        $fs = get_file_storage();
        $files = $fs->get_area_files(
            $this->context->id,
            \assign_feedback_quickclip::COMPONENT,
            $filearea,
            $this->gradeid,
            'filename',
            false
        );
        return array_values($files);
    }

    /**
     * Public address of a feedback file.
     *
     * @param stored_file $file File.
     * @return moodle_url
     */
    protected function file_url(stored_file $file): moodle_url {
        return moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }
}
