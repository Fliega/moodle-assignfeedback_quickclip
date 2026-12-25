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
 * Inserts text into a grading form editor and reports text selections in it.
 *
 * Works with TinyMCE and with plain text areas.
 *
 * @module     assignfeedback_quickclip/local/editor
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getInstanceForElementId} from 'editor_tiny/editor';

export default class FeedbackEditor {
    /**
     * Plain text of an HTML fragment.
     *
     * @param {String} html HTML.
     * @returns {String}
     */
    static htmlToText(html) {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        return (doc.body.textContent || '').trim();
    }

    /**
     * Constructor.
     *
     * @param {String} elementid Id of the editor text area.
     */
    constructor(elementid) {
        this.elementid = elementid;
        this.bound = new WeakSet();
    }

    /**
     * The text area behind the editor.
     *
     * @returns {HTMLTextAreaElement|null}
     */
    getTextarea() {
        return document.getElementById(this.elementid);
    }

    /**
     * Whether the editor exists on the page.
     *
     * @returns {Boolean}
     */
    exists() {
        return this.getTextarea() !== null;
    }

    /**
     * The TinyMCE instance, null for a plain text area or while TinyMCE is still loading.
     *
     * @returns {Object|null}
     */
    getTiny() {
        try {
            return getInstanceForElementId(this.elementid) || null;
        } catch (e) {
            return null;
        }
    }

    /**
     * Inserts HTML at the cursor.
     *
     * @param {String} html Snippet HTML.
     */
    insert(html) {
        const tiny = this.getTiny();
        if (tiny) {
            tiny.focus();
            tiny.insertContent(html + ' ');
            return;
        }
        const textarea = this.getTextarea();
        if (!textarea) {
            return;
        }
        const text = FeedbackEditor.htmlToText(html);
        const start = textarea.selectionStart ?? textarea.value.length;
        const end = textarea.selectionEnd ?? start;
        const before = textarea.value.slice(0, start);
        const glue = before && !/\s$/.test(before) ? ' ' : '';
        textarea.value = before + glue + text + ' ' + textarea.value.slice(end);
        const caret = before.length + glue.length + text.length + 1;
        textarea.setSelectionRange(caret, caret);
        textarea.dispatchEvent(new Event('input', {bubbles: true}));
        textarea.dispatchEvent(new Event('change', {bubbles: true}));
        textarea.focus();
    }

    /**
     * Copies the content of TinyMCE to the form field. TinyMCE itself does this only when it loses the focus.
     */
    save() {
        this.getTiny()?.save();
    }

    /**
     * Calls back whenever the grader selects text in the editor, and forwards key presses.
     *
     * Safe to call repeatedly: an editor is only bound once.
     *
     * @param {Function} onSelect Called with (text, DOMRect in viewport coordinates) or (null) when nothing is selected.
     * @param {Function} onKeydown Called with keydown events from inside the editor.
     * @returns {String} tiny or textarea for the editor that is bound, empty while nothing could be bound.
     */
    watch(onSelect, onKeydown) {
        const tiny = this.getTiny();
        if (tiny) {
            if (!this.bound.has(tiny)) {
                this.bound.add(tiny);
                const report = () => onSelect(...this.getTinySelection(tiny));
                tiny.on('mouseup keyup', report);
                tiny.on('blur', () => window.setTimeout(() => onSelect(null), 200));
                tiny.on('keydown', onKeydown);
            }
            return 'tiny';
        }
        const textarea = this.getTextarea();
        if (!textarea || textarea.hidden || textarea.style.display === 'none') {
            return '';
        }
        if (!this.bound.has(textarea)) {
            this.bound.add(textarea);
            const report = () => {
                const text = textarea.value.slice(textarea.selectionStart, textarea.selectionEnd).trim();
                onSelect(text || null, textarea.getBoundingClientRect());
            };
            textarea.addEventListener('mouseup', report);
            textarea.addEventListener('keyup', report);
            textarea.addEventListener('blur', () => window.setTimeout(() => onSelect(null), 200));
        }
        return 'textarea';
    }

    /**
     * Selected text in TinyMCE and where it is on the page.
     *
     * @param {Object} tiny TinyMCE editor.
     * @returns {Array} [text or null, DOMRect]
     */
    getTinySelection(tiny) {
        const text = (tiny.selection.getContent({format: 'text'}) || '').trim();
        if (!text) {
            return [null, null];
        }
        const range = tiny.selection.getRng().getBoundingClientRect();
        const iframe = (tiny.iframeElement || tiny.getContentAreaContainer()).getBoundingClientRect();
        return [text, new DOMRect(iframe.left + range.left, iframe.top + range.top, range.width, range.height)];
    }
}
