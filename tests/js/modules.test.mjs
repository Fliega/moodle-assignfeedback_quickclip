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
 * Every module can be loaded, and names only modules of Moodle that exist.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, modules} from './kit/moodle.mjs';
import {blank} from './grading.mjs';

test('All modules load', async() => {
    const names = modules();
    assert.ok(names.includes('grader_drawer') && names.includes('local/request'));
    for (const name of names) {
        blank();
        assert.ok(Object.keys(await load(name)).length, name);
    }
});

test('A page without the drawer or the card is left alone', async() => {
    for (const name of ['grader_drawer', 'feedback_card']) {
        blank('<p>Nothing here</p>');
        (await load(name)).init('qclip');
        assert.equal(document.body.innerHTML, '<p>Nothing here</p>');
    }
});
