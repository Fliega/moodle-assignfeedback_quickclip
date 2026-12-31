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
 * Voice & clips tab of the grading drawer: wires the recorder and the screen capture
 * to the draft areas of the grading form.
 *
 * @module     assignfeedback_quickclip/local/media_panel
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Pending from 'core/pending';
import {prefetchTemplates} from 'core/prefetch';
import ChangeChecker from 'mod_assign/grading_form_change_checker';
import DraftArea from 'assignfeedback_quickclip/local/draft_area';
import ScreenCapture from 'assignfeedback_quickclip/screen_capture';
import {showError} from 'assignfeedback_quickclip/local/request';
import VoiceRecorder from 'assignfeedback_quickclip/voice_recorder';

/** @var {String} Prefix of the QuickClip form fields. */
const PREFIX = 'assignfeedbackquickclip';

/** @var {String} Selector that Moodle uses for the grading form. */
const GRADING_FORM = '[data-region="grade-panel"] .gradeform';

/** @var {String[]} Accepted voice note extensions. */
const AUDIO_TYPES = ['.webm', '.ogg', '.mp3', '.m4a', '.wav'];

/** @var {String[]} Accepted screen clip extensions. */
const IMAGE_TYPES = ['.png', '.jpg', '.jpeg', '.webp'];

/**
 * Length of an audio file in whole seconds, 0 when the browser cannot tell.
 *
 * @param {Blob} blob Audio.
 * @returns {Promise<Number>}
 */
const audioLength = (blob) => new Promise((resolve) => {
    const audio = document.createElement('audio');
    const url = URL.createObjectURL(blob);
    const done = (seconds) => {
        URL.revokeObjectURL(url);
        resolve(Number.isFinite(seconds) ? Math.round(seconds) : 0);
    };
    audio.preload = 'metadata';
    audio.onloadedmetadata = () => done(audio.duration);
    audio.onerror = () => done(0);
    audio.src = url;
});

export default class MediaPanel {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Drawer element.
     * @param {Object} options
     * @param {HTMLFormElement} options.form Grading form.
     * @param {Function} options.announce Screen reader announcements.
     * @param {Function} options.setAudioDuration Stores the voice note length in the payload.
     * @param {Function} options.onChange Called after files were added or removed.
     */
    constructor(root, {form, announce, setAudioDuration, onChange}) {
        this.root = root;
        this.form = form;
        this.announce = announce;
        this.setAudioDuration = setAudioDuration;
        this.onChange = onChange;
        this.recorder = null;
        this.capture = null;
        this.audio = null;
        this.clips = null;
        this.uploads = 0;
        this.savingVoice = false;
        // A message about a lost connection must not need the connection to be shown.
        prefetchTemplates(['core/notification_error']);

        const data = root.dataset;
        this.options = {
            repositoryid: Number(data.uploadrepoid),
            contextid: Number(data.contextid),
            maxbytes: Number(data.maxbytes),
        };
        this.maxclips = Number(data.maxclips);
        this.maxduration = Number(data.maxduration);
    }

    /**
     * Moves the form fields into the tab and starts the recorder and capture tools.
     */
    init() {
        // Moodle compares the form as text, so moved fields would count as a change when another learner is shown.
        const isUnchanged = !ChangeChecker.checkFormForChanges(GRADING_FORM);
        this.initVoice();
        this.initClips();
        if (isUnchanged) {
            ChangeChecker.saveFormState(GRADING_FORM);
        }
    }

    /**
     * Form element wrapper of a field, or null.
     *
     * @param {String} name Field name.
     * @returns {HTMLElement|null}
     */
    fieldItem(name) {
        const field = this.form.querySelector(`[name="${PREFIX}${name}"]`);
        return field ? field.closest('.fitem, .form-group') : null;
    }

    /**
     * Draft item id of a file manager field.
     *
     * @param {String} name Field name.
     * @returns {Number}
     */
    draftItemId(name) {
        const field = this.form.querySelector(`input[name="${PREFIX}${name}"]`);
        return field ? Number(field.value) : 0;
    }

    /**
     * Sets up the voice note section.
     */
    initVoice() {
        const region = this.root.querySelector('[data-region="voice"]');
        if (!region) {
            return;
        }
        const target = region.querySelector('[data-region="voice-fields"]');
        const manager = this.fieldItem('_audio_filemanager');
        const transcript = this.fieldItem('_transcript');
        const itemid = this.draftItemId('_audio_filemanager');
        [manager, transcript].forEach((item) => item && target.append(item));
        if (!this.options.repositoryid || !itemid) {
            return;
        }
        manager.hidden = true;
        this.audio = new DraftArea({...this.options, itemid, types: AUDIO_TYPES});
        this.recorder = new VoiceRecorder(region.querySelector('[data-region="recorder"]'), {
            maxDuration: this.maxduration,
            onSave: (blob, seconds, filename) => this.saveVoice(blob, seconds, filename),
            // Moodle then asks before another learner is shown or the page is left.
            onResult: () => this.markChanged(),
            announce: this.announce,
        });
        region.querySelector('[data-region="audio-upload"]').addEventListener('change', (e) => this.uploadVoice(e));
        region.querySelector('[data-region="voice-files"]').addEventListener('click', (e) => this.handleFileClick(e));
        this.refreshVoice().catch(showError);
    }

    /**
     * Sets up the screen clip section.
     */
    initClips() {
        const region = this.root.querySelector('[data-region="clipper"]');
        if (!region) {
            return;
        }
        const manager = this.fieldItem('_clips_filemanager');
        const itemid = this.draftItemId('_clips_filemanager');
        if (manager) {
            region.querySelector('[data-region="clip-fields"]').append(manager);
        }
        if (!this.options.repositoryid || !itemid) {
            return;
        }
        manager.hidden = true;
        this.clips = new DraftArea({...this.options, itemid, types: IMAGE_TYPES});
        this.capture = new ScreenCapture(region, {
            onAttach: (blob, filename) => this.attachClip(blob, filename),
            announce: this.announce,
        });
        region.querySelector('[data-region="clip-files"]').addEventListener('click', (e) => this.handleFileClick(e));
        this.refreshClips().catch(showError);
    }

    /**
     * Starts or stops a recording.
     *
     * @returns {Boolean} Whether a recorder exists.
     */
    toggleRecording() {
        if (!this.recorder) {
            return false;
        }
        this.recorder.toggle();
        return true;
    }

    /**
     * What would be lost when the form is sent now.
     *
     * @returns {String} Key of the text that says so, empty when nothing would be lost.
     */
    getUnsaved() {
        if (this.uploads > 0) {
            return 'uploadunfinished';
        }
        return this.recorder?.hasUnsaved() ? 'recordingunsaved' : '';
    }

    /**
     * Says what has to be done before the grade can be saved.
     *
     * @param {String} message Message.
     */
    showUnsaved(message) {
        if (this.recorder) {
            this.recorder.showError(message);
        } else {
            showError(new Error(message));
        }
        this.announce(message);
        this.root.querySelector('[data-region="recorder"]')?.scrollIntoView({block: 'nearest'});
    }

    /**
     * Replaces the voice note with a new recording.
     *
     * @param {Blob} blob Audio.
     * @param {Number} seconds Length.
     * @param {String} filename File name.
     * @returns {Promise<Boolean>} Whether the note was saved.
     */
    async saveVoice(blob, seconds, filename) {
        if (this.savingVoice) {
            // Two at the same time would both stay, and Moodle keeps one of them by chance.
            showError(new Error(await getString('uploadunfinished', 'assignfeedback_quickclip')));
            return false;
        }
        const pending = new Pending('assignfeedback_quickclip/media_panel:voice');
        this.savingVoice = true;
        this.uploads++;
        try {
            // The new note is uploaded first: when that fails, the present one stays.
            const existing = await this.audio.list();
            await this.audio.upload(blob, filename);
            await Promise.all(existing.map((file) => this.audio.remove(file.filename)));
            this.setAudioDuration(seconds);
            this.markChanged();
            await this.refreshVoice();
            this.announce(await getString('voicesaved', 'assignfeedback_quickclip'));
            return true;
        } catch (e) {
            showError(e);
            return false;
        } finally {
            this.savingVoice = false;
            this.uploads--;
            pending.resolve();
        }
    }

    /**
     * Uses an audio file chosen by the grader as voice note.
     *
     * @param {Event} e Change event of the file input.
     */
    async uploadVoice(e) {
        const file = e.target.files[0];
        e.target.value = '';
        if (file) {
            await this.saveVoice(file, Math.min(await audioLength(file), this.maxduration + 2), file.name);
        }
    }

    /**
     * Adds an annotated clip, within the per-submission limit.
     *
     * @param {Blob} blob Image.
     * @param {String} filename File name.
     * @returns {Promise<Boolean>} Whether the clip was attached.
     */
    async attachClip(blob, filename) {
        const pending = new Pending('assignfeedback_quickclip/media_panel:clip');
        this.uploads++;
        try {
            const existing = await this.clips.list();
            if (this.maxclips > 0 && existing.length >= this.maxclips) {
                showError(new Error(await getString('clipslimit', 'assignfeedback_quickclip', this.maxclips)));
                return false;
            }
            await this.clips.upload(blob, filename);
            this.markChanged();
            await this.refreshClips();
            this.announce(await getString('clipattached', 'assignfeedback_quickclip'));
            return true;
        } catch (e) {
            showError(e);
            return false;
        } finally {
            this.uploads--;
            pending.resolve();
        }
    }

    /**
     * Delete buttons of the voice note and the clips.
     *
     * @param {Event} e Click event.
     */
    async handleFileClick(e) {
        const button = e.target.closest('[data-action="remove-file"]');
        if (!button) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/media_panel:remove');
        const isAudio = button.dataset.area === 'audio';
        try {
            await (isAudio ? this.audio : this.clips).remove(button.dataset.filename);
            if (isAudio) {
                this.setAudioDuration(0);
                await this.refreshVoice();
            } else {
                await this.refreshClips();
            }
            this.markChanged();
            this.announce(await getString('fileremoved', 'assignfeedback_quickclip', button.dataset.filename));
        } catch (error) {
            showError(error);
        }
        pending.resolve();
    }

    /**
     * Shows the current voice note.
     */
    async refreshVoice() {
        const list = this.root.querySelector('[data-region="voice-files"]');
        const files = await this.audio.list();
        const label = await getString('removevoicenote', 'assignfeedback_quickclip');
        list.replaceChildren(...files.map((file) => {
            const row = document.createElement('div');
            row.className = 'd-flex align-items-center gap-2 mb-1';
            const audio = document.createElement('audio');
            audio.controls = true;
            audio.preload = 'metadata';
            audio.className = 'qclip-audio flex-grow-1';
            audio.src = file.url;
            audio.setAttribute('aria-label', file.filename);
            row.append(audio, this.removeButton(label, file.filename, 'audio'));
            return row;
        }));
    }

    /**
     * Shows the attached clips.
     */
    async refreshClips() {
        const list = this.root.querySelector('[data-region="clip-files"]');
        const files = await this.clips.list();
        const label = await getString('removeclip', 'assignfeedback_quickclip');
        list.replaceChildren(...files.map((file) => {
            const item = document.createElement('div');
            item.className = 'qclip-clip-item position-relative';
            const image = document.createElement('img');
            image.src = file.url;
            image.alt = file.filename;
            image.className = 'img-thumbnail qclip-clip';
            const button = this.removeButton(label, file.filename, 'clips');
            button.classList.add('position-absolute', 'top-0', 'end-0');
            item.append(image, button);
            return item;
        }));
    }

    /**
     * Button that removes one draft file.
     *
     * @param {String} label Accessible label.
     * @param {String} filename File name.
     * @param {String} area audio or clips.
     * @returns {HTMLButtonElement}
     */
    removeButton(label, filename, area) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-link text-danger qclip-remove';
        button.dataset.action = 'remove-file';
        button.dataset.filename = filename;
        button.dataset.area = area;
        button.title = label;
        button.setAttribute('aria-label', label + ': ' + filename);
        const icon = document.createElement('i');
        icon.className = 'fa fa-trash';
        icon.setAttribute('aria-hidden', 'true');
        button.append(icon);
        return button;
    }

    /**
     * Tells the form change checker that the feedback changed.
     */
    markChanged() {
        this.onChange();
        if (M.core_formchangechecker) {
            M.core_formchangechecker.set_form_changed();
        }
    }

    /**
     * Stops recording and releases the microphone.
     */
    destroy() {
        this.recorder?.destroy();
    }
}
