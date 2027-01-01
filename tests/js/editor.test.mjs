// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Shortcuts inside of an editor that appears after the drawer. A file of its own: the drawers of other pages look for editors too.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {send, settle, stub} from './kit/moodle.mjs';
import {grade} from './grading.mjs';

const click = async(element) => {
    send(element, 'click', {detail: 1});
    await settle();
};
const insert = (page, id) => page.find(`[data-region="snippet-list"] [data-snippetid="${id}"] [data-action="insert"]`);

/** A TinyMCE editor, as far as the drawer uses it. */
const tinyEditor = () => ({
    listeners: {}, inserted: '', saved: 0,
    on(names, listener) {
        names.split(' ').forEach((name) => (this.listeners[name] ??= []).push(listener));
    },
    focus: () => undefined,
    insertContent(html) {
        this.inserted += html;
    },
    save() {
        this.saved++;
    },
    /** Presses Alt+S in the editor and tells whether a letter would be typed. */
    types() {
        let typed = true;
        const event = {code: 'KeyS', altKey: true, stopPropagation: () => undefined, preventDefault: () => {
            typed = false;
        }};
        (this.listeners.keydown ?? []).forEach((listener) => listener(event));
        return typed;
    },
});

test('An editor that needs half a minute to load gets the shortcuts too', async() => {
    const waiting = [];
    const ready = {};
    const page = await grade({before: () => {
        stub('editor_tiny/editor', {getInstanceForElementId: (id) => ready[id] ?? null});
        const original = window.setTimeout;
        window.setTimeout = (callback, delay) => (delay === 600 ? waiting.push(callback) : original(callback, delay));
    }});
    for (let i = 0; i < 50; i++) {
        assert.equal(waiting.length, 1, `look ${i}`);
        waiting.shift()();
    }
    const editor = ready[page.note.id] = tinyEditor();
    assert.equal(editor.types(), true);
    waiting.shift()();
    assert.equal(editor.types(), false);
    assert.equal(waiting.length, 0);
});

test('Alt+S right after a snippet saves, although the editor has only just appeared', async() => {
    const ready = {};
    const page = await grade({before: () => stub('editor_tiny/editor', {getInstanceForElementId: (id) => ready[id] ?? null})});
    const editor = ready[page.note.id] = tinyEditor();
    let next = 0;
    document.querySelector('[name="saveandshownext"]').addEventListener('click', () => next++);
    await click(insert(page, 1));
    assert.match(editor.inserted, /Text of 1/);
    assert.deepEqual([editor.types(), next, editor.saved > 0], [false, 1, true]);
    // A second snippet does not bind the editor again.
    await click(insert(page, 2));
    assert.deepEqual([editor.types(), next], [false, 2]);
});
