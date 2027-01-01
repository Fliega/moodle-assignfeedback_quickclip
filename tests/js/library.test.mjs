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
 * The snippet library in the drawer: inserting, searching, changing, deleting and moving.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, refusal, seen, send, server, settle, text, texts, type} from './kit/moodle.mjs';
import {grade, snippet} from './grading.mjs';

const click = async(element, detail = 1) => {
    send(element, 'click', {detail});
    await settle();
};
const card = (page, id) => page.find(`[data-region="snippet-list"] [data-snippetid="${id}"]`);
const button = (page, action, id) => card(page, id).querySelector(`[data-action="${action}"]`);
const write = (modal, values) => Object.entries(values).forEach(([name, value]) => {
    modal.root.querySelector(`[name="${name}"]`).value = value;
});

test('A click inserts the text once and changes the points once, a double click too', async() => {
    const page = await grade({list: [snippet(1, 'Missing base case', {pointdelta: -2.5}), snippet(2, 'Praise')]});
    send(button(page, 'insert', 1), 'click', {detail: 1});
    send(button(page, 'insert', 1), 'click', {detail: 2});
    await settle();
    assert.equal(page.note.value, 'Text of 1 ');
    assert.equal(page.points.value, '57.5');
    assert.equal(page.payload().snippets.length, 1);
    assert.ok(card(page, 1).classList.contains('qclip-used'));
    // The keyboard has no click count.
    await click(button(page, 'insert', 1), 0);
    assert.equal(page.points.value, '55');
    assert.equal(await page.said(), `${text('snippetinserted', undefined, 'Missing base case')} ${text('gradeadjusted', undefined, '55')}`);
});

test('Points stay between 0 and the best mark, keep the comma, and leave an empty or strange field alone', async() => {
    const page = await grade({list: [snippet(1, 'Less', {pointdelta: -3}), snippet(2, 'More', {pointdelta: 7})]});
    for (const [before, id, after] of [['2', 1, '0'], ['98', 2, '100'], ['4,5', 1, '1,5'], ['', 1, ''], ['good', 1, 'good']]) {
        page.points.value = before;
        await click(button(page, 'insert', id));
        assert.equal(page.points.value, after, before);
    }
});

test('Titles are shown as they were typed, never as HTML', async() => {
    const titles = ['p<0.05 & more', '<img src=x onerror=alert(1)>', 'Say "why"'];
    const page = await grade({list: titles.map((title, index) => snippet(index + 1, title))});
    assert.deepEqual(page.titles(), titles);
    assert.equal(page.root.querySelectorAll('img').length, 0);
    await click(button(page, 'delete-snippet', 2));
    assert.ok(seen.questions[0].question.includes('&lt;img src=x onerror=alert(1)&gt;'));
});

test('The search looks at titles, texts and short forms, and Enter inserts the best match', async() => {
    const page = await grade({list: [snippet(1, 'Naming'), snippet(2, 'Missing base case'), snippet(3, 'Sources', {html: '<p>Quote the base paper</p>'})]});
    const look = async(words) => {
        type(page.find('[data-region="search"]'), words);
        await settle();
        return page.titles();
    };
    assert.deepEqual(await look('base'), ['Missing base case', 'Sources']);
    assert.deepEqual(await look('mbc'), ['Missing base case']);
    assert.deepEqual(await look('xyz'), []);
    assert.equal(page.find('[data-region="empty"]').textContent, texts.nosnippetsmatch);
    await look('nam');
    key(page.find('[data-region="search"]'), 'Enter');
    await settle();
    assert.equal(page.note.value, 'Text of 1 ');
});

test('Filters for category and library work together and count', async() => {
    const page = await grade({list: [snippet(1, 'A', {category: 'strength'}), snippet(2, 'B', {scope: 'user'}), snippet(3, 'C')]});
    const select = page.find('[data-region="scope-filter"]');
    assert.deepEqual([...select.options].map((option) => option.textContent.trim()), [texts.scopeall, 'My snippets', 'This assignment', 'R & D <2027>']);
    choose(select, 'assign');
    assert.deepEqual(page.titles(), ['A', 'C']);
    await click(page.find('[data-filter="strength"]'));
    assert.deepEqual(page.titles(), ['A']);
    assert.equal(page.find('[data-count="all"]').textContent, '(2)');
    assert.equal(page.find('[data-count="improve"]').textContent, '(1)');
});

test('A new snippet is saved once, also after a double click on "Save snippet"', async() => {
    const page = await grade();
    await click(page.action('add-snippet'));
    const modal = seen.modals[0];
    modal.press('save');
    await settle();
    assert.ok(modal.root.querySelector('[name="title"]').classList.contains('is-invalid'));
    assert.equal(server.named('save_snippet').length, 0);
    write(modal, {title: 'R & D <2027>', body: 'With p<0.05', pointdelta: '-1.5', hotkey: '3', criterionid: '4'});
    modal.press('save');
    modal.press('save');
    await settle();
    assert.equal(server.named('save_snippet').length, 1);
    const {args} = server.named('save_snippet')[0];
    assert.deepEqual([args.id, args.scope, args.title, args.body, args.pointdelta, args.hotkey, args.criterionid],
        [0, 'user', 'R & D <2027>', 'With p<0.05', -1.5, 3, 4]);
    assert.ok(modal.isdestroyed);
    assert.ok(page.titles().includes('R & D <2027>'));
});

test('What was typed stays when saving fails, and can be sent again', async() => {
    for (const [state, message] of [['refused', texts.errorunreachable], ['down', texts.errorunreachable], ['loggedout', texts.errorloggedout]]) {
        const page = await grade();
        await click(page.action('add-snippet'));
        const modal = seen.modals[0];
        write(modal, {title: 'Long title', body: 'Long text'});
        server.state = state;
        modal.press('save');
        await settle();
        const error = modal.root.querySelector('[data-region="form-error"]');
        assert.equal(error.hidden, false, state);
        assert.equal(error.textContent, message, state);
        assert.equal(modal.root.querySelector('[name="body"]').value, 'Long text', state);
        server.state = 'ok';
        modal.press('save');
        await settle();
        assert.ok(modal.isdestroyed, state);
        assert.equal(page.stored.length, 3, state);
    }
});

test('A double click opens one dialogue', async() => {
    for (const action of ['add-snippet', 'transfer-library']) {
        const page = await grade();
        page.action(action).click();
        page.action(action).click();
        await settle();
        assert.equal(seen.modals.length, 1, action);
        // Closed again, it opens a second time.
        seen.modals[0].hide();
        page.action(action).click();
        await settle();
        assert.equal(seen.modals.length, 2, action);
    }
    const page = await grade();
    for (const [action, list] of [['edit-snippet', seen.modals], ['move-snippet', seen.modals], ['delete-snippet', seen.questions]]) {
        const before = list.length;
        button(page, action, 1).click();
        button(page, action, 1).click();
        await settle();
        assert.equal(list.length, before + 1, action);
    }
});

test('Changing a snippet offers its present values and keeps its library', async() => {
    const page = await grade({list: [snippet(1, 'Old', {scope: 'user', category: 'critical', pointdelta: 0, hotkey: 9, bodyformat: 1})]});
    await click(button(page, 'edit-snippet', 1));
    const {root} = seen.modals[0];
    const value = (name) => root.querySelector(`[name="${name}"]`).value;
    assert.deepEqual(['title', 'body', 'category', 'pointdelta', 'hotkey'].map(value), ['Old', 'Text of 1', 'critical', '0', '9']);
    assert.equal(root.querySelector('[name="scope"]').disabled, true);
    root.querySelector('[data-placeholder="firstname"]').click();
    assert.match(value('body'), /\{\{firstname\}\}/);
    seen.modals[0].press('save');
    await settle();
    const {args} = server.named('save_snippet')[0];
    assert.deepEqual([args.id, args.scope, args.bodyformat, args.pointdelta], [1, 'user', 1, 0]);
});

test('A snippet is deleted after the question only, and a failure is told', async() => {
    const page = await grade();
    await click(button(page, 'delete-snippet', 1));
    seen.questions[0].answer(false);
    await settle();
    assert.equal(server.named('delete_snippet').length, 0);
    // The question closed with Escape gives no answer at all.
    await click(button(page, 'delete-snippet', 1));
    await click(button(page, 'delete-snippet', 1));
    assert.equal(seen.questions.length, 3);
    server.state = 'refused';
    seen.questions[2].answer(true);
    await settle();
    assert.deepEqual(seen.notifications.map((one) => one.message), [texts.errorunreachable]);
    assert.equal(page.titles().length, 2);
    server.state = 'ok';
    await click(button(page, 'delete-snippet', 1));
    seen.questions[3].answer(true);
    await settle();
    assert.deepEqual(page.titles(), ['p<0.05 & more']);
});

test('Everything for the question before deleting is there before the connection can be lost', async() => {
    await grade({list: [snippet(1, 'Naming')]});
    for (const name of ['assignfeedback_quickclip/deletesnippettitle', 'assignfeedback_quickclip/deletesnippetconfirm', 'core/delete',
        'core/modal_delete_cancel']) {
        assert.ok(seen.prefetched.includes(name), name);
    }
});

test('Snippets move with the dialogue and with the keyboard, and go back when the server refuses', async() => {
    const page = await grade({list: ['One', 'Two', 'Three'].map((title, index) => snippet(index + 1, title))});
    await click(button(page, 'move-snippet', 1));
    await click(seen.modals[0].root.querySelector('[data-position="2"]'));
    assert.deepEqual(page.titles(), ['Two', 'Three', 'One']);
    assert.deepEqual(server.named('reorder').at(-1).args.ids, [2, 3, 1]);
    assert.equal(document.activeElement, button(page, 'move-snippet', 1));

    key(button(page, 'move-snippet', 1), 'ArrowUp', {altKey: true});
    await settle();
    assert.deepEqual(page.titles(), ['Two', 'One', 'Three']);
    // Already at the top: nothing to send.
    const sent = server.named('reorder').length;
    key(button(page, 'move-snippet', 2), 'ArrowUp', {altKey: true});
    key(button(page, 'move-snippet', 2), 'ArrowUp');
    await settle();
    assert.equal(server.named('reorder').length, sent);

    server.answers({assignfeedback_quickclip_reorder_snippets: refusal('nopermissions', 'Not in <this> library')});
    key(button(page, 'move-snippet', 3), 'ArrowUp', {altKey: true});
    await settle();
    assert.deepEqual(page.titles(), ['Two', 'One', 'Three']);
    assert.equal(seen.notifications[0].message, 'Not in &lt;this&gt; library');
});

test('A library that cannot be loaded says so in its place', async() => {
    for (const [state, message] of [['refused', texts.errorunreachable], ['loggedout', texts.errorloggedout]]) {
        const page = await grade({before: () => {
            server.state = state;
        }});
        const place = page.find('[data-region="loading"]');
        assert.equal(place.textContent, message);
        assert.equal(place.getAttribute('role'), 'alert');
        assert.equal(page.find('[data-region="snippet-list"]').getAttribute('aria-busy'), 'false');
        assert.equal(seen.exceptions.length, 0);
    }
});

test('Somebody who may change no library is told so', async() => {
    const page = await grade({libraries: [{scope: 'assign', name: 'This assignment', available: true, canmanage: false}]});
    await click(page.action('add-snippet'));
    assert.equal(seen.modals.length, 0);
    assert.equal(seen.notifications[0].message, texts.errornopermission);
});

test('Shortcuts insert pinned snippets, but not while somebody types', async() => {
    const page = await grade({list: [snippet(1, 'Pinned', {hotkey: 4})]});
    key(page.note, '4', {code: 'Digit4'});
    await settle();
    assert.equal(page.note.value, '');
    key(document.body, '4', {code: 'Digit4'});
    await settle();
    assert.equal(page.note.value, 'Text of 1 ');
    key(page.note, '4', {code: 'Digit4', altKey: true});
    await settle();
    assert.equal(page.payload().snippets.length, 2);
    page.action('toggle-drawer').click();
    key(document.body, '4', {code: 'Digit4'});
    await settle();
    assert.equal(page.payload().snippets.length, 2);
    key(document.body, 'q', {code: 'KeyQ', altKey: true});
    assert.equal(document.activeElement, page.find('[data-region="search"]'));
});

test('The tabs work with the arrow keys', async() => {
    const page = await grade({drawer: {analytics: false}});
    const now = () => page.find('[role="tab"][aria-selected="true"]').dataset.tab;
    page.find('[data-tab="snippets"]').focus();
    const walk = (name) => {
        key(document.activeElement, name);
        return now();
    };
    assert.deepEqual(['ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowLeft', 'Home', 'End'].map(walk),
        ['media', 'rubric', 'snippets', 'rubric', 'snippets', 'rubric']);
    assert.equal(page.find('[data-pane="rubric"]').hidden, false);
    assert.equal(page.find('[data-pane="snippets"]').hidden, true);
});

test('The next student gets a drawer of their own, and shortcuts reach only that one', async() => {
    const page = await grade({list: [snippet(1, 'Pinned', {hotkey: 4})]});
    const next = page.root.closest('[data-region="grade-panel"]').cloneNode(true);
    next.querySelector('#qclip').id = 'qclip2';
    page.root.closest('[data-region="grade-panel"]').replaceWith(next);
    page.init('qclip2');
    await settle();
    key(document.body, '4', {code: 'Digit4'});
    await settle();
    assert.equal(next.querySelector('#id_assignfeedbackquickclip_editor').value, 'Text of 1 ');
    assert.equal(page.note.value, '');
});
