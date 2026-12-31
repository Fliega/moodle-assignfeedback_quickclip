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
 * The class pulse and the announcement drafted from it.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {seen, server, settle, texts} from './kit/moodle.mjs';
import {grade} from './grading.mjs';

const pulse = {
    enabled: true, summary: {students: 24, uses: 61, snippets: 5, graders: 2},
    issues: [{snippetid: 2, title: 'p<0.05 & more', category: 'critical', students: 14, share: 58, pointdelta: -2}],
    graders: [{fullname: 'Ann <b>Hughes</b>', students: 12, perstudent: 2.5, avgdelta: -1.25}, {fullname: 'Tom Becker', students: 12, perstudent: 1, avgdelta: 0}],
};
const draft = {subject: 'Sheet 3: R & D', message: '<p>14 of you missed that p&lt;0.05 is not enough.</p>', source: 'ai'};

const open = async(answers = {}) => {
    const page = await grade();
    server.answers({assignfeedback_quickclip_get_analytics: pulse, assignfeedback_quickclip_draft_announcement: draft, ...answers});
    page.find('[data-tab="pulse"]').click();
    await settle();
    return page;
};

test('Titles and names appear as typed', async() => {
    const page = await open();
    const region = page.find('[data-region="pulse"]');
    assert.ok(region.textContent.includes('p<0.05 & more'));
    assert.ok(region.textContent.includes('Ann <b>Hughes</b>'));
    assert.equal(region.querySelectorAll('b').length, 0);
    assert.equal(server.named('get_analytics').length, 1);
    page.find('[data-tab="snippets"]').click();
    page.find('[data-tab="pulse"]').click();
    await settle();
    assert.equal(server.named('get_analytics').length, 1);
});

test('Without a connection the reason stands where the numbers would be, and the next visit tries again', async() => {
    const page = await grade();
    server.answers({assignfeedback_quickclip_get_analytics: pulse});
    server.state = 'refused';
    page.find('[data-tab="pulse"]').click();
    await settle();
    const region = page.find('[data-region="pulse"]');
    assert.equal(region.textContent.trim(), texts.errorunreachable);
    server.state = 'ok';
    page.find('[data-tab="snippets"]').click();
    page.find('[data-tab="pulse"]').click();
    await settle();
    assert.ok(region.textContent.includes('p<0.05 & more'));
    // Numbers that are there stay there when an update fails.
    server.state = 'loggedout';
    page.action('refresh-pulse').click();
    await settle();
    assert.ok(region.textContent.includes('p<0.05 & more'));
    assert.equal(seen.notifications.at(-1).message, texts.errorloggedout);
});

test('A double click asks for one draft, which can be copied as text', async() => {
    const page = await open();
    page.action('draft-announcement').click();
    page.action('draft-announcement').click();
    await settle();
    assert.equal(server.named('draft_announcement').length, 1);
    assert.equal(seen.modals.length, 1);
    seen.modals[0].root.querySelector('[data-action="copy-announcement"]').click();
    await settle();
    assert.deepEqual(seen.copied, ['Sheet 3: R & D\n\n14 of you missed that p<0.05 is not enough.']);
    page.action('draft-announcement').click();
    await settle();
    assert.equal(seen.modals.length, 2);
});

test('A draft that fails says why, and can be asked for again', async() => {
    const page = await open();
    server.state = 'refused';
    page.action('draft-announcement').click();
    await settle();
    assert.equal(seen.notifications.at(-1).message, texts.errorunreachable);
    server.state = 'ok';
    page.action('draft-announcement').click();
    await settle();
    assert.equal(seen.modals.length, 1);
});
