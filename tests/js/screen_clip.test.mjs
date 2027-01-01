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
 * Screen clips: marks, cropping, sending, and pictures a browser cannot handle.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, seen, send, server, settle, texts} from './kit/moodle.mjs';
import {drafts, grade} from './grading.mjs';

/** Shares a screen of 1000 x 500 pixels; the browser can make pictures of it unless "limit" is set. */
const share = async(page, {limit = false, webp = true} = {}) => {
    const create = document.createElement.bind(document);
    document.createElement = (name) => {
        const element = create(name);
        if (name === 'video') {
            Object.assign(element, {videoWidth: 1000, videoHeight: 500});
        }
        return element;
    };
    const canvas = page.find('[data-region="canvas"]');
    canvas.getBoundingClientRect = () => ({left: 0, top: 0, width: 500, height: 250});
    Object.getPrototypeOf(canvas).toBlob = function(done, type) {
        share.size = [this.width, this.height];
        done(limit ? null : new Blob(['picture'], {type: webp ? type : 'image/png'}));
    };
    page.action('capture').click();
    await new Promise((resolve) => {
        setTimeout(resolve, 180);
    });
    await settle();
    return canvas;
};
const draw = (canvas, tool, from, to) => {
    document.querySelector(`[data-tool="${tool}"]`).click();
    send(canvas, 'pointerdown', {clientX: from[0], clientY: from[1], button: 0, pointerId: 1});
    send(canvas, 'pointermove', {clientX: to[0], clientY: to[1], pointerId: 1});
    send(canvas, 'pointerup', {clientX: to[0], clientY: to[1], pointerId: 1});
};
const annotator = (page) => page.find('[data-region="annotator"]');

test('A shared screen is marked, cropped and attached once', async() => {
    const page = await grade();
    const canvas = await share(page);
    assert.equal(annotator(page).hidden, false);
    draw(canvas, 'arrow', [10, 10], [60, 40]);
    draw(canvas, 'crop', [100, 50], [300, 150]);
    page.action('attach-clip').click();
    page.action('attach-clip').click();
    await settle();
    assert.equal(drafts[72].length, 1);
    assert.match(drafts[72][0], /^screen-clip-\d{14}\.webp$/);
    assert.deepEqual(share.size, [400, 200]);
    assert.equal(annotator(page).hidden, true);
    assert.equal(await page.said(), texts.clipattached);
});

test('A browser without WebP sends PNG', async() => {
    const page = await grade();
    await share(page, {webp: false});
    page.action('attach-clip').click();
    await settle();
    assert.match(drafts[72][0], /\.png$/);
});

test('A picture that is too large for the browser says so and does not block the button', async() => {
    const page = await grade();
    await share(page, {limit: true});
    page.action('attach-clip').click();
    await settle();
    assert.equal(seen.notifications[0].message, texts.cliptoolarge);
    assert.equal(annotator(page).hidden, false);
    await share(page);
    page.action('attach-clip').click();
    await settle();
    assert.equal(drafts[72].length, 1);
    assert.deepEqual(seen.pending, []);
});

test('A clip that could not be sent stays open with its marks', async() => {
    const page = await grade();
    const canvas = await share(page);
    draw(canvas, 'crop', [100, 50], [300, 150]);
    server.state = 'refused';
    page.action('attach-clip').click();
    await settle();
    assert.equal(annotator(page).hidden, false);
    assert.equal(seen.notifications[0].message, texts.errorunreachable);
    server.state = 'ok';
    page.action('attach-clip').click();
    await settle();
    assert.deepEqual(share.size, [400, 200]);
    assert.equal(drafts[72].length, 1);
});

test('The largest number of clips is kept', async() => {
    const page = await grade({before: () => {
        drafts[72] = ['a.png', 'b.png'];
    }});
    await share(page);
    page.action('attach-clip').click();
    await settle();
    assert.equal(drafts[72].length, 2);
    assert.ok(seen.notifications[0].message.includes('2'));
});

test('The grade waits for a clip that is being sent', async() => {
    const page = await grade({drawer: {voice: false}, voice: false});
    await share(page);
    let done = null;
    server.answers({'repository_ajax.php?action=upload': () => new Promise((resolve) => {
        done = () => resolve({url: '#'});
    })});
    page.action('attach-clip').click();
    await settle();
    assert.equal(page.saves(), false);
    await settle();
    assert.equal(seen.notifications[0].message, texts.uploadunfinished);
    done();
    await settle();
    assert.equal(page.saves(), true);
});

test('Saying no to sharing the screen is not an error, other failures are', async() => {
    const page = await grade();
    for (const [name, shown] of [['NotAllowedError', 0], ['NotReadableError', 1]]) {
        navigator.mediaDevices.getDisplayMedia = async() => {
            throw Object.assign(new Error('No'), {name});
        };
        page.action('capture').click();
        await settle();
        assert.equal(seen.notifications.length, shown, name);
    }
    assert.equal(seen.notifications[0].message, texts.capturefailed);
});

test('Undo takes back the last mark', async() => {
    const page = await grade();
    const canvas = await share(page);
    draw(canvas, 'box', [10, 10], [60, 40]);
    draw(canvas, 'pen', [10, 10], [60, 40]);
    const marks = () => {
        canvas.drawn.length = 0;
        page.action('undo-annotation').click();
        return canvas.drawn.filter(([name]) => name === 'stroke').length;
    };
    assert.equal(marks(), 2);
    assert.equal(marks(), 0);
});

test('Students enlarge a clip and choose the speed of the recording', async() => {
    const {page: open, template} = await import('./kit/moodle.mjs');
    open(template('student_feedback', {
        id: 'card', hasaudio: true, audio: [{url: 'https://moodle.test/a.webm', mimetype: 'audio/webm'}],
        speeds: [{value: 1, label: '1x', active: true}, {value: 1.5, label: '1.5x'}],
        hasclips: true, clips: [{url: 'https://moodle.test/clip.png?a=1&b=2', alt: 'Figure "2"'}],
    }));
    (await load('feedback_card')).init('card');
    const audio = document.querySelector('audio');
    document.querySelector('[data-speed="1.5"]').click();
    assert.equal(audio.playbackRate, 1.5);
    audio.playbackRate = 1;
    send(audio, 'play');
    assert.equal(audio.playbackRate, 1.5);
    document.querySelector('[data-action="zoom-clip"] img').click();
    await settle();
    const image = seen.modals[0].root.querySelector('img');
    assert.equal(image.getAttribute('src'), 'https://moodle.test/clip.png?a=1&b=2');
    assert.equal(image.alt, 'Figure "2"');
});
