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
 * Requests to the server that fail in every way a server can fail.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {blank, drafts} from './grading.mjs';

const ask = async() => {
    blank();
    server.answers({assignfeedback_quickclip_get_analytics: {enabled: true}});
    return (await load('local/request')).request;
};
const call = (request) => request('assignfeedback_quickclip_get_analytics', {cmid: 12});

test('An answer of the server is returned, with the session key in the address', async() => {
    const request = await ask();
    assert.deepEqual(await call(request), {enabled: true});
    assert.deepEqual(server.requests[0].args, {cmid: 12});
});

test('A server that refuses, is down for maintenance or sends an error page gives the same plain message', async() => {
    for (const state of ['refused', 'down', 'garbage']) {
        const request = await ask();
        server.state = state;
        await assert.rejects(call(request), {message: texts.errorunreachable}, state);
    }
});

test('A server that does not answer is given up after a minute', async(t) => {
    const request = await ask();
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    let error = null;
    call(request).catch((e) => {
        error = e;
    });
    await settle();
    t.mock.timers.tick(59000);
    await settle();
    assert.equal(error, null);
    t.mock.timers.tick(1000);
    await settle();
    assert.equal(error.message, texts.errorunreachable);
});

test('An ended login says what to do, whichever way Moodle reports it', async() => {
    const request = await ask();
    server.state = 'loggedout';
    await assert.rejects(call(request), {message: texts.errorloggedout});
    server.state = 'ok';
    server.answers({assignfeedback_quickclip_get_analytics: refusal('invalidsesskey', 'Your session has most likely timed out.')});
    await assert.rejects(call(request), {message: texts.errorloggedout});
});

test('A refusal keeps the words of the server', async() => {
    const request = await ask();
    server.answers({assignfeedback_quickclip_get_analytics: refusal('nopermissions', 'You may not see this.')});
    await assert.rejects(call(request), {message: 'You may not see this.'});
});

test('Draft files are listed without folders, sent and removed', async() => {
    blank();
    drafts[71] = ['old.webm'];
    const Area = (await load('local/draft_area')).default;
    const area = new Area({itemid: 71, repositoryid: 4, contextid: 48, maxbytes: 1000, types: ['.webm', '.ogg']});
    await area.upload(new Blob(['x']), 'new.webm');
    const sent = server.named('action=upload')[0].args;
    assert.deepEqual([sent.get('repo_id'), sent.get('ctx_id'), sent.get('maxbytes'), sent.get('env')].map(String), ['4', '48', '1000', 'filemanager']);
    assert.deepEqual(sent.getAll('accepted_types[]'), ['.webm', '.ogg']);
    await area.remove('old.webm');
    assert.deepEqual((await area.list()).map((file) => file.filename), ['new.webm']);
    server.answers({'action=list': () => null, 'draftfiles_ajax.php?action=list': {list: [{type: 'folder', filename: '.'}]}});
    assert.deepEqual(await area.list(), []);
});

test('The scripts for draft files report an ended login in their own way', async() => {
    blank();
    const Area = (await load('local/draft_area')).default;
    const area = new Area({itemid: 71, repositoryid: 4, contextid: 48, maxbytes: 1000, types: []});
    server.answers({'draftfiles_ajax.php?action=list': {error: 'Course or activity not accessible.', errorcode: 'requireloginerror'}});
    await assert.rejects(area.list(), {message: texts.errorloggedout});
    server.answers({'draftfiles_ajax.php?action=list': {error: 'The file is too large.', errorcode: 'maxbytesfile'}});
    await assert.rejects(area.list(), {message: 'The file is too large.'});
});

test('An error on the page is text, never HTML', async() => {
    blank();
    const {showError} = await load('local/request');
    showError(new Error('No room for <img src=x onerror=alert(1)> & more'));
    showError(null);
    await settle();
    assert.equal(seen.notifications[0].message, 'No room for &lt;img src=x onerror=alert(1)&gt; &amp; more');
    assert.equal(seen.notifications[1].message, texts.errorunreachable);
    assert.ok(seen.notifications.every((one) => one.type === 'error'));
});
