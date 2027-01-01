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
 * Recording a voice note: the microphone, the connection, the login, and people who are too fast.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {seen, send, server, settle, texts} from './kit/moodle.mjs';
import {blank, drafts, files, grade, microphone} from './grading.mjs';

const UPLOAD = 'repository_ajax.php?action=upload';
const error = (page) => page.find('[data-region="recorder-error"]');
const preview = (page) => page.find('[data-region="preview"]');

/** Lets the server take its time with uploads. */
const slowly = () => {
    const waiting = [];
    server.answers({[UPLOAD]: (body) => new Promise((resolve) => {
        waiting.push(() => resolve(files[UPLOAD](body)));
    })});
    return waiting;
};

test('A recording is listened to, saved and replaces the one before', async() => {
    const page = await grade({before: () => {
        drafts[71] = ['old.webm'];
    }});
    assert.ok(page.find('audio[aria-label="old.webm"]'));
    page.action('record').click();
    await settle();
    assert.equal(page.action('record').getAttribute('aria-pressed'), 'true');
    assert.equal(await page.said(), texts.recordingstarted);
    page.action('record').click();
    await settle();
    assert.equal(preview(page).hidden, false);
    assert.equal(microphone.tracks[0].live, false);
    page.action('keep-recording').click();
    await settle();
    assert.equal(drafts[71].length, 1);
    assert.match(drafts[71][0], /^voice-note-\d{14}\.webm$/);
    assert.equal(preview(page).hidden, true);
    assert.equal(await page.said(), texts.voicesaved);
    assert.ok(blank.changes > 0);
    assert.deepEqual(seen.pending, []);
});

test('A blocked microphone is explained, and the next try works', async() => {
    const page = await grade();
    microphone.blocked = true;
    page.action('record').click();
    await settle();
    assert.equal(error(page).textContent, texts.recordnomicrophone);
    microphone.blocked = false;
    page.action('record').click();
    await settle();
    assert.equal(error(page).hidden, true);
    assert.equal(page.action('record').getAttribute('aria-pressed'), 'true');
});

test('A double click on "Record" asks for the microphone once', async() => {
    const page = await grade();
    page.action('record').click();
    page.action('record').click();
    await settle();
    assert.equal(microphone.tracks.length, 1);
});

test('The microphone is released when the next student is shown before it was allowed', async() => {
    const page = await grade();
    let allow = null;
    microphone.asking = new Promise((resolve) => {
        allow = resolve;
    });
    page.action('record').click();
    const next = page.root.cloneNode(true);
    next.id = 'qclip2';
    page.root.replaceWith(next);
    page.init('qclip2');
    allow();
    await settle();
    assert.deepEqual(microphone.tracks.map((track) => track.live), [false]);
});

test('Without a connection, with a server in maintenance or an ended login the recording stays', async() => {
    for (const [state, message] of [['refused', texts.errorunreachable], ['down', texts.errorunreachable], ['garbage', texts.errorunreachable]]) {
        const page = await grade();
        await page.record();
        server.state = state;
        page.action('keep-recording').click();
        await settle();
        assert.equal(preview(page).hidden, false, state);
        assert.equal(seen.notifications.at(-1).message, message, state);
        server.state = 'ok';
        page.action('keep-recording').click();
        await settle();
        assert.equal(drafts[71].length, 1, state);
        assert.equal(preview(page).hidden, true, state);
    }
    const page = await grade();
    await page.record();
    server.answers({'draftfiles_ajax.php?action=list': {error: 'Course or activity not accessible.', errorcode: 'requireloginerror'}});
    page.action('keep-recording').click();
    await settle();
    assert.equal(preview(page).hidden, false);
    assert.equal(seen.notifications.at(-1).message, texts.errorloggedout);
});

test('A double click on "Save voice note" sends it once', async() => {
    const page = await grade();
    await page.record();
    page.action('keep-recording').click();
    page.action('keep-recording').click();
    await settle();
    assert.equal(server.named('action=upload').length, 1);
});

test('A recording made while the one before is still being sent is not lost', async() => {
    const page = await grade();
    const waiting = slowly();
    await page.record();
    page.action('keep-recording').click();
    await settle();
    await page.record();
    waiting.shift()();
    await settle();
    assert.equal(preview(page).hidden, false);
    page.action('keep-recording').click();
    await settle();
    waiting.shift()();
    await settle();
    assert.equal(drafts[71].length, 1);
    assert.equal(preview(page).hidden, true);
});

test('A file chosen while a recording is being sent has to wait', async() => {
    const page = await grade();
    const waiting = slowly();
    await page.record();
    page.action('keep-recording').click();
    await settle();
    globalThis.URL.createObjectURL = () => 'blob:1';
    const input = page.find('[data-region="audio-upload"]');
    const create = document.createElement.bind(document);
    document.createElement = (name) => {
        const element = create(name);
        if (name === 'audio') {
            Object.defineProperty(element, 'src', {set: () => queueMicrotask(() => element.onerror?.())});
        }
        return element;
    };
    input.files = [Object.assign(new Blob(['y']), {name: 'other.mp3'})];
    send(input, 'change');
    await settle();
    document.createElement = create;
    assert.equal(seen.notifications.at(-1).message, texts.uploadunfinished);
    waiting.shift()();
    await settle();
    assert.equal(drafts[71].length, 1);
});

test('The grade is not saved while a recording is running, waits or is being sent', async() => {
    const page = await grade();
    assert.equal(page.saves(), true);
    page.action('record').click();
    await settle();
    assert.equal(page.saves(), false);
    assert.equal(error(page).textContent, texts.recordingunsaved);
    assert.equal(page.find('[data-pane="media"]').hidden, false);
    page.action('record').click();
    await settle();
    assert.equal(page.saves(), false);
    const waiting = slowly();
    page.action('keep-recording').click();
    await settle();
    assert.equal(page.saves(), false);
    assert.equal(error(page).textContent, texts.uploadunfinished);
    waiting.shift()();
    await settle();
    assert.equal(page.saves(), true);
});

test('"Cancel" and "Record again" throw the recording away', async() => {
    const page = await grade();
    page.action('record').click();
    await settle();
    page.action('cancel-recording').click();
    await settle();
    assert.equal(preview(page).hidden, true);
    assert.equal(page.saves(), true);
    await page.record();
    page.action('discard-recording').click();
    assert.equal(preview(page).hidden, true);
    assert.equal(page.saves(), true);
    assert.equal(server.named('action=upload').length, 0);
});

test('A recording ends by itself at the limit', async() => {
    const page = await grade({drawer: {maxduration: 0.05}});
    page.action('record').click();
    await new Promise((resolve) => {
        setTimeout(resolve, 200);
    });
    await settle();
    assert.equal(preview(page).hidden, false);
    assert.equal(page.action('record').getAttribute('aria-pressed'), 'false');
});

test('A voice note is removed with its button', async() => {
    const page = await grade({before: () => {
        drafts[71] = ['Lena & "Tom".webm'];
    }});
    const button = page.find('[data-action="remove-file"]');
    assert.equal(button.dataset.filename, 'Lena & "Tom".webm');
    server.state = 'refused';
    button.click();
    await settle();
    assert.equal(seen.notifications.at(-1).message, texts.errorunreachable);
    assert.ok(button.isConnected);
    server.state = 'ok';
    button.click();
    await settle();
    assert.deepEqual(drafts[71], []);
    assert.equal(page.find('[data-region="voice-files"]').children.length, 0);
    assert.equal(page.payload().audioduration, 0);
});

test('Without a microphone in the browser the button says so', async() => {
    const page = await grade();
    navigator.mediaDevices = undefined;
    page.action('record').click();
    await settle();
    assert.equal(error(page).textContent, texts.recordunsupported);
});
