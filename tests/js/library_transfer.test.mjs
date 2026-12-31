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
 * Exporting and importing a snippet library.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, refusal, seen, send, server, settle, text, texts} from './kit/moodle.mjs';
import {grade} from './grading.mjs';

const counts = (added, updated = 0, removed = 0) => ({added, updated, removed, unchanged: 0, total: added + updated});

const open = async(answers = {}) => {
    const page = await grade();
    server.answers({assignfeedback_quickclip_import_library: counts(3), ...answers});
    page.action('transfer-library').click();
    await settle();
    const {root} = seen.modals[0];
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    return {
        page, root, region,
        run: root.querySelector('[data-action="import-library"]'),
        pick: async(content) => {
            region('import-file').files = [new Blob([content])];
            send(region('import-file'), 'change');
            await settle();
        },
    };
};

test('A file is checked first, then imported once', async() => {
    const {page, region, run, pick} = await open();
    assert.equal(run.disabled, true);
    await pick('{"snippets":[]}');
    assert.equal(server.named('import_library')[0].args.dryrun, true);
    assert.ok(region('import-preview').textContent.includes('3'));
    run.click();
    run.click();
    await settle();
    const real = server.named('import_library').filter((one) => !one.args.dryrun);
    assert.equal(real.length, 1);
    assert.equal(real[0].args.content, '{"snippets":[]}');
    assert.ok(seen.modals[0].isdestroyed);
    assert.equal(seen.toasts.length, 1);
    assert.equal(server.named('get_snippets').length, 2);
    assert.equal(page.titles().length, 2);
});

test('Replacing asks again and says how many snippets go', async() => {
    const {root, region, run, pick} = await open({assignfeedback_quickclip_import_library: ({mode}) => counts(1, 0, mode === 'replace' ? 7 : 0)});
    await pick('{}');
    const replace = root.querySelector('[value="replace"]');
    root.querySelector('[value="merge"]').checked = false;
    replace.checked = true;
    send(replace, 'change');
    await settle();
    assert.ok(region('import-preview').textContent.includes(text('importpreviewremove', undefined, 7)));
    assert.equal(run.disabled, false);
});

test('A file without news, a wrong file and an unreachable server cannot be imported', async() => {
    const {region, run, pick} = await open({assignfeedback_quickclip_import_library: counts(0)});
    await pick('{}');
    assert.equal(region('import-preview').textContent, texts.importnochanges);
    assert.equal(run.disabled, true);
    server.answers({assignfeedback_quickclip_import_library: refusal('invalidfile', 'Entry 2 <b>has no title.')});
    await pick('[]');
    assert.equal(region('import-error').textContent, 'Entry 2 <b>has no title.');
    assert.equal(region('import-preview').hidden, true);
    server.state = 'refused';
    await pick('{}');
    assert.equal(region('import-error').textContent, texts.errorunreachable);
    assert.equal(run.disabled, true);
});

test('The answer for an earlier file does not count any more', async() => {
    const waiting = [];
    const {region, pick} = await open({assignfeedback_quickclip_import_library: () => new Promise((resolve) => {
        waiting.push(resolve);
    })});
    await pick('first');
    await pick('second');
    waiting[1](counts(2));
    await settle();
    waiting[0](counts(99));
    await settle();
    assert.ok(!region('import-preview').textContent.includes('99'));
});

test('An import that fails keeps the dialogue and can be repeated', async() => {
    const {region, run, pick} = await open();
    await pick('{}');
    server.state = 'loggedout';
    run.click();
    await settle();
    assert.equal(region('import-error').textContent, texts.errorloggedout);
    assert.equal(run.disabled, false);
    server.state = 'ok';
    run.click();
    await settle();
    assert.ok(seen.modals[0].isdestroyed);
});

test('A library that may only be read can be exported, not imported into', async() => {
    const {root, region} = await open({assignfeedback_quickclip_export_library: {filename: 'quickclip-course.json', content: '{}', count: 4}});
    choose(region('transfer-library'), 'course');
    assert.equal(region('import-denied').hidden, false);
    assert.equal(region('import-form').hidden, true);
    let saved = '';
    document.addEventListener('click', (e) => {
        saved = e.target.download || saved;
    });
    root.querySelector('[data-action="export-library"]').click();
    await settle();
    assert.equal(server.named('export_library')[0].args.scope, 'course');
    assert.equal(saved, 'quickclip-course.json');
    server.state = 'refused';
    root.querySelector('[data-action="export-library"]').click();
    await settle();
    assert.deepEqual(seen.toasts.at(-1), {message: texts.errorunreachable, type: 'danger'});
});
