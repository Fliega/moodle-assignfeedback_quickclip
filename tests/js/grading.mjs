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
 * A grading page with the drawer, a draft area that keeps files, a microphone and a screen to share.
 *
 * @module     assignfeedback_quickclip/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {after} from 'node:test';
import * as dom from './kit/dom.mjs';
import {load, page, server, settle, stub, template} from './kit/moodle.mjs';

/** Snippets as the web service returns them. */
export const snippet = (id, title, more = {}) => ({
    id, title, html: `<p>Text of ${id}</p>`, body: `Text of ${id}`, bodyformat: 0, scope: 'assign', category: 'improve', pointdelta: null,
    hotkey: null, criterionid: null, criterionname: '', canedit: true, canmove: true, ...more,
});

const LIBRARIES = [
    {scope: 'user', name: 'My snippets', available: true, canmanage: true},
    {scope: 'assign', name: 'This assignment', available: true, canmanage: true},
    {scope: 'course', name: 'R & D <2027>', available: true, canmanage: false},
    {scope: 'category', name: 'Department', available: false, canmanage: false},
];

/** Draft areas of the server: item id and the files in it. */
export const drafts = {};

const field = (body, name) => body.get(name);

/** What the two scripts for draft files answer. They report problems with status 200 and an "error". */
export const files = {
    'draftfiles_ajax.php?action=list': (body) => ({list: (drafts[field(body, 'itemid')] ?? []).map((filename) => ({
        filename, type: 'file', url: `https://moodle.test/draftfile.php/5/user/draft/${field(body, 'itemid')}/${encodeURIComponent(filename)}`,
    }))}),
    'draftfiles_ajax.php?action=delete': (body) => {
        const id = field(body, 'itemid');
        drafts[id] = (drafts[id] ?? []).filter((name) => name !== field(body, 'filename'));
        return {filepath: '/'};
    },
    'repository_ajax.php?action=upload': (body) => {
        const id = field(body, 'itemid');
        const name = field(body, 'title');
        // Like Moodle, a second file of the same name gets another one.
        const free = (drafts[id] = drafts[id] ?? []).includes(name) ? name.replace(/(\.\w+)$/, ' (1)$1') : name;
        drafts[id].push(free);
        return {url: '#', id, file: free};
    },
};

/** The microphone. "blocked" refuses, "asking" waits for the answer of the person. */
export const microphone = {blocked: false, asking: null, tracks: []};

const track = () => {
    const one = {live: true, stop: () => {
        one.live = false;
    }};
    microphone.tracks.push(one);
    return one;
};

class Recorder extends dom.EventTarget {
    static made = [];
    static isTypeSupported(type) {
        return type.startsWith('audio/webm');
    }
    constructor(stream, options) {
        super();
        this.stream = stream;
        this.mimeType = options.mimeType;
        this.state = 'inactive';
        Recorder.made.push(this);
    }
    start() {
        this.state = 'recording';
    }
    stop() {
        this.state = 'inactive';
        this.dispatchEvent(Object.assign(new dom.Event('dataavailable'), {data: new Blob([`sound ${Recorder.made.length}`])}));
        this.dispatchEvent(new dom.Event('stop'));
    }
}

// A running recording draws its waveform for ever, and Node would wait for it.
const stopAll = () => Recorder.made.filter((one) => one.state === 'recording').forEach((one) => one.stop());
after(stopAll);

/** Fields of the grading form that belong to the drawer, as the form prints them. */
const fields = ({payload = '', voice = true, clips = true} = {}) => `
    <input type="number" name="grade" value="60" max="100">
    <div class="fitem"><textarea id="id_assignfeedbackquickclip_editor"></textarea></div>
    ${voice ? `<div class="fitem"><input type="hidden" name="assignfeedbackquickclip_audio_filemanager" value="71"></div>
    <div class="fitem"><textarea name="assignfeedbackquickclip_transcript"></textarea></div>` : ''}
    ${clips ? '<div class="fitem"><input type="hidden" name="assignfeedbackquickclip_clips_filemanager" value="72"></div>' : ''}
    <input type="hidden" name="assignfeedbackquickclip_payload" value='${payload}'>
    <button type="button" name="savechanges">Save changes</button>
    <button type="button" name="saveandshownext">Save and show next</button>`;

const drawer = (more = {}) => template('grader_drawer', {
    id: 'qclip', cmid: 12, contextid: 48, userid: 7, gradeid: 31, destination: 'card', deltas: true, voice: true, clips: true, media: true,
    uploads: true, uploadrepoid: 4, maxbytes: 2097152, maxclips: 2, maxduration: 90, maxdurationlabel: '1:30', analytics: true,
    hascriteria: true, criteria: [{id: 3, name: 'Correctness'}, {id: 4, name: 'A & B <1>'}],
    categories: ['strength', 'improve', 'critical', 'resource'].map((key) => ({key, name: key})), ...more,
});

/** An empty page with everything a module of the plugin may ask the browser for. */
export const blank = (html = '') => {
    stopAll();
    page(html);
    Object.keys(drafts).forEach((id) => delete drafts[id]);
    Object.assign(microphone, {blocked: false, asking: null, tracks: []});
    Recorder.made = [];
    stub('editor_tiny/editor', {getInstanceForElementId: () => null});
    stub('mod_assign/grading_form_change_checker', {checkFormForChanges: () => false, saveFormState: () => undefined});
    navigator.mediaDevices = {
        getUserMedia: async() => {
            await microphone.asking;
            if (microphone.blocked) {
                throw Object.assign(new Error('Permission denied'), {name: 'NotAllowedError'});
            }
            const own = track();
            return {getTracks: () => [own]};
        },
        getDisplayMedia: async() => {
            const own = track();
            return {getTracks: () => [own]};
        },
    };
    Object.assign(globalThis, {MediaRecorder: Recorder, Option: class {
        constructor(text, value) {
            return Object.assign(document.createElement('option'), {textContent: text, value});
        }
    }});
    window.MediaRecorder = Recorder;
    window.AudioContext = undefined;
    window.webkitAudioContext = undefined;
    delete globalThis.AudioContext;
    // The drawer looks for an editor for one minute, and Node would wait for it.
    const later = window.setTimeout;
    window.setTimeout = (callback, delay) => {
        const timer = later(callback, delay);
        return delay === 600 ? timer.unref() : timer;
    };
    window.M.core_formchangechecker.set_form_changed = () => {
        blank.changes++;
    };
    blank.changes = 0;
    server.answers(files);
    // The kit has no list of files in a file field.
    Object.defineProperty(dom.Element.prototype, 'files', {configurable: true, writable: true, value: []});
};

/** Opens the grading page of one student. */
export const grade = async({list = [snippet(1, 'Missing base case'), snippet(2, 'p<0.05 & more')], libraries = LIBRARIES, ...more} = {}) => {
    blank(`<div data-region="grade-panel"><form class="gradeform">${drawer(more.drawer)}${fields(more)}</form></div>`);
    const stored = structuredClone(list);
    server.answers({
        assignfeedback_quickclip_get_snippets: () => ({scopes: libraries, snippets: stored}),
        assignfeedback_quickclip_save_snippet: (args) => {
            stored.push(snippet(stored.length + 1, args.title, {category: args.category}));
            return {id: stored.length};
        },
        assignfeedback_quickclip_delete_snippet: ({id}) => {
            stored.splice(stored.findIndex((one) => one.id === id), 1);
            return {deleted: true};
        },
        assignfeedback_quickclip_reorder_snippets: () => ({}),
    });
    more.before?.();
    const {init} = await load('grader_drawer');
    init('qclip');
    await settle();
    const root = document.getElementById('qclip');
    const own = {
        root, init, stored,
        find: (selector) => root.querySelector(selector),
        action: (name) => root.querySelector(`[data-action="${name}"]`),
        cards: () => [...root.querySelectorAll('[data-region="snippet-list"] .qclip-snippet:not([hidden])')],
        titles: () => own.cards().map((card) => card.querySelector('.fw-semibold').textContent),
        note: document.getElementById('id_assignfeedbackquickclip_editor'),
        payload: () => JSON.parse(document.querySelector('[name="assignfeedbackquickclip_payload"]').value || '{}'),
        points: document.querySelector('[name="grade"]'),
        said: async() => {
            await new Promise((resolve) => {
                setTimeout(resolve, 60);
            });
            return root.querySelector('[data-region="announce"]').textContent;
        },
        /** Presses "Save changes" and tells whether Moodle would get the click. */
        saves: () => {
            const button = document.querySelector('[name="savechanges"]');
            let reached = false;
            const listener = () => {
                reached = true;
            };
            button.addEventListener('click', listener);
            button.click();
            button.removeEventListener('click', listener);
            return reached;
        },
        /** Records and stops, so that the recording waits for "Save voice note". */
        record: async() => {
            own.action('record').click();
            await settle();
            own.action('record').click();
            await settle();
        },
    };
    return own;
};
