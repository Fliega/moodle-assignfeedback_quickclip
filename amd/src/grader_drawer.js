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
 * QuickClip grading drawer: snippet library with fuzzy search, keyboard shortcuts,
 * insertion into the feedback editor, point adjustments, "Save to QuickClip" on selection,
 * reordering by drag and drop or the "Move snippet" dialogue, library export and import,
 * voice notes, screen clips, rubric shortcuts and class pulse.
 *
 * @module     assignfeedback_quickclip/grader_drawer
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {prefetchStrings, prefetchTemplates} from 'core/prefetch';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';
import FeedbackEditor from 'assignfeedback_quickclip/local/editor';
import LibraryTransfer from 'assignfeedback_quickclip/local/library_transfer';

const htmlToText = (html) => FeedbackEditor.htmlToText(html);
import MediaPanel from 'assignfeedback_quickclip/local/media_panel';
import Reorder from 'assignfeedback_quickclip/local/reorder';
import {escapeText, request, showError} from 'assignfeedback_quickclip/local/request';

/** @var {String} Component name. */
const COMPONENT = 'assignfeedback_quickclip';

/** @var {String} Prefix of the QuickClip form fields. */
const PREFIX = 'assignfeedbackquickclip';

/** @var {Number} Largest number of snippet references the server keeps. */
const MAX_SNIPPETS = 100;

/** @var {Number} How often the drawer looks for an editor that is still loading, every 600 ms: one minute. */
const EDITOR_ATTEMPTS = 100;

/** @var {String} Local storage key for the collapsed state. */
const COLLAPSED_KEY = 'assignfeedback_quickclip_collapsed';

/** @var {Number} FORMAT_MOODLE: new snippets keep line breaks and turn addresses into links. */
const FORMAT_MOODLE = 0;

/** @var {Drawer|null} Drawer of the student currently shown. */
let current = null;

/**
 * Whether an element takes text input.
 *
 * @param {Element} element Element.
 * @returns {Boolean}
 */
const isEditable = (element) => !!element
    && (element.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(element.tagName));

/**
 * Score of a snippet for a search; 0 when it does not match.
 *
 * Every word of the query has to appear in the snippet, or its letters in order in the title, so
 * that "lgwarn" still finds "Logic warning". Matches in the title count more.
 *
 * @param {Object} snippet Snippet with a lower case search text.
 * @param {String[]} words Lower case query words.
 * @returns {Number}
 */
const score = (snippet, words) => {
    let total = 0;
    for (const word of words) {
        if (snippet.searchtitle.includes(word)) {
            total += snippet.searchtitle.startsWith(word) ? 6 : 4;
            continue;
        }
        if (snippet.searchtext.includes(word)) {
            total += 2;
            continue;
        }
        // Letters in order within the title, so abbreviations still match without matching everything.
        let position = 0;
        for (const char of word) {
            position = snippet.searchtitle.indexOf(char, position) + 1;
            if (!position) {
                return 0;
            }
        }
        total += 1;
    }
    return total;
};

class Drawer {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Drawer element.
     */
    constructor(root) {
        const data = root.dataset;
        this.root = root;
        this.form = root.closest('form') || document;
        this.cmid = Number(data.cmid);
        this.userid = Number(data.userid);
        this.destination = data.destination;
        this.deltas = data.deltas === '1';
        this.snippets = [];
        this.scopes = [];
        this.filter = 'all';
        this.scopeFilter = '';
        this.query = '';
        this.strings = {};
        this.pulseLoaded = false;
        this.opening = false;
        this.drafting = false;
        this.selection = null;
        this.payloadField = this.form.querySelector(`[name="${PREFIX}_payload"]`);
        this.payload = this.readPayload();
        this.used = new Set(this.payload.snippets.map((snippet) => snippet.id));
        this.note = new FeedbackEditor(`id_${PREFIX}_editor`);
        this.comments = new FeedbackEditor('id_assignfeedbackcomments_editor');
        this.search = root.querySelector('[data-region="search"]');
        this.list = root.querySelector('[data-region="snippet-list"]');
        this.reorder = new Reorder(this.list, {
            enabled: () => this.query === '',
            onDrop: (id, targetid, after) => this.dropSnippet(id, targetid, after),
        });
        this.media = new MediaPanel(root, {
            form: this.form,
            announce: (message) => this.announce(message),
            setAudioDuration: (seconds) => this.updatePayload({audioduration: seconds}),
            onChange: () => this.updatePayload({revision: (this.payload.revision || 0) + 1}),
        });
    }

    /**
     * Wires up the drawer and loads the snippet library.
     */
    async init() {
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:init');
        try {
            await this.loadStrings();
            this.bindEvents();
            this.guard = (e) => this.guardRecording(e);
            ['click', 'submit'].forEach((type) => document.addEventListener(type, this.guard, true));
            this.reorder.init();
            this.restoreCollapsed();
            this.media.init();
            await this.loadSnippets();
            this.watchEditors(EDITOR_ATTEMPTS);
        } catch (e) {
            showError(e);
        }
        pending.resolve();
    }

    /**
     * Loads the strings used while rendering cards.
     */
    async loadStrings() {
        const keys = [
            'recordingunsaved', 'uploadunfinished',
            'categorystrength', 'categoryimprove', 'categorycritical', 'categoryresource',
            'scopeuser', 'scopeassign', 'scopecourse', 'scopecategory',
            'nosnippets', 'nosnippetsmatch', 'savetoquickclip', 'movesnippettitle', 'movetotop',
        ];
        // Questions and messages of the drawer have to work after the connection is lost, so they are fetched now.
        prefetchStrings(COMPONENT, [
            'deletesnippettitle', 'deletesnippetconfirm', 'snippetdeleted', 'snippetinserted', 'gradeadjusted', 'snippetsaved',
            'addsnippet', 'editsnippettitle', 'savesnippet', 'movesnippetintro', 'moveafter', 'snippetmoved',
        ]);
        prefetchStrings('core', ['delete', 'cancel']);
        prefetchTemplates(['core/modal_delete_cancel', 'core/modal_backdrop']);
        const values = await getStrings(keys.map((key) => ({key, component: COMPONENT})));
        this.strings.unsavedchanges = await getString('unsavedchanges', 'mod_assign');
        keys.forEach((key, index) => {
            this.strings[key] = values[index];
        });
    }

    /**
     * Event listeners inside the drawer.
     */
    bindEvents() {
        this.root.addEventListener('click', (e) => this.handleClick(e));
        this.root.querySelector('[role="tablist"]').addEventListener('keydown', (e) => this.handleTabKey(e));
        this.search.addEventListener('input', () => {
            this.query = this.search.value.trim().toLowerCase();
            this.root.classList.toggle('qclip-searching', this.query !== '');
            this.applyFilters();
        });
        this.list.addEventListener('keydown', (e) => this.handleMoveKey(e));
        this.search.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const first = this.list.querySelector('.qclip-snippet:not([hidden])');
                if (first) {
                    this.insert(Number(first.dataset.snippetid));
                }
            }
        });
        this.root.querySelector('[data-region="scope-filter"]').addEventListener('change', (e) => {
            this.scopeFilter = e.target.value;
            this.applyFilters();
        });
    }

    /**
     * Click handler for every button of the drawer.
     *
     * @param {Event} e Click event.
     */
    handleClick(e) {
        const tab = e.target.closest('[role="tab"]');
        if (tab) {
            this.showTab(tab.dataset.tab);
            return;
        }
        const filter = e.target.closest('[data-filter]');
        if (filter) {
            this.setFilter(filter.dataset.filter);
            return;
        }
        const button = e.target.closest('[data-action]');
        if (!button) {
            return;
        }
        const id = Number(button.dataset.snippetid);
        const actions = {
            // The second click of a double click would insert the text twice and change the grade twice.
            'insert': () => (e.detail > 1 ? null : this.insert(id)),
            'edit-snippet': () => this.openOnce(() => this.openForm(this.find(id))),
            'delete-snippet': () => this.openOnce(() => this.confirmDelete(this.find(id))),
            'move-snippet': () => this.openOnce(() => this.openMoveDialog(this.find(id))),
            'add-snippet': () => this.openOnce(() => this.openForm(null)),
            'transfer-library': () => this.openOnce(() => this.openTransfer()),
            'add-criterion-snippet': () => this.openOnce(
                () => this.openForm(null, {criterionid: Number(button.dataset.criterionid)})),
            'toggle-drawer': () => this.setCollapsed(!this.isCollapsed()),
            'show-rubric': () => this.showRubric(),
            'refresh-pulse': () => this.loadPulse(),
            'draft-announcement': () => this.draftAnnouncement(),
        };
        if (actions[button.dataset.action]) {
            e.preventDefault();
            actions[button.dataset.action]();
        }
    }

    /**
     * Opens a dialogue. Its texts may take a while, so further clicks do nothing until it is there.
     *
     * @param {Function} open Opens the dialogue.
     */
    async openOnce(open) {
        if (this.opening) {
            return;
        }
        this.opening = true;
        try {
            await open();
        } catch (e) {
            showError(null);
        }
        this.opening = false;
    }

    /**
     * Arrow key navigation between tabs.
     *
     * @param {KeyboardEvent} e Key event.
     */
    handleTabKey(e) {
        const tabs = [...this.root.querySelectorAll('[role="tab"]')];
        const index = tabs.indexOf(e.target);
        const moves = {ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1};
        if (index < 0 || !(e.key in moves)) {
            return;
        }
        e.preventDefault();
        const next = tabs[(moves[e.key] + tabs.length) % tabs.length];
        this.showTab(next.dataset.tab);
        next.focus();
    }

    /**
     * Shows one tab.
     *
     * @param {String} name snippets, media, rubric or pulse.
     */
    showTab(name) {
        this.root.querySelectorAll('[role="tab"]').forEach((tab) => {
            const selected = tab.dataset.tab === name;
            tab.classList.toggle('active', selected);
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
        });
        this.root.querySelectorAll('[data-pane]').forEach((pane) => {
            pane.hidden = pane.dataset.pane !== name;
        });
        if (name === 'pulse' && !this.pulseLoaded) {
            this.loadPulse();
        }
    }

    /**
     * Whether the drawer body is collapsed.
     *
     * @returns {Boolean}
     */
    isCollapsed() {
        return this.root.querySelector('[data-region="drawer-body"]').hidden;
    }

    /**
     * Collapses or expands the drawer and remembers the choice.
     *
     * @param {Boolean} collapsed Collapsed.
     */
    setCollapsed(collapsed) {
        this.root.querySelector('[data-region="drawer-body"]').hidden = collapsed;
        this.root.classList.toggle('qclip-collapsed', collapsed);
        this.root.querySelector('[data-action="toggle-drawer"]').setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        try {
            window.localStorage.setItem(COLLAPSED_KEY, collapsed ? '1' : '0');
        } catch (e) {
            // Storage can be blocked; the drawer then simply opens expanded next time.
        }
    }

    /**
     * Applies the remembered collapsed state.
     */
    restoreCollapsed() {
        try {
            if (window.localStorage.getItem(COLLAPSED_KEY) === '1') {
                this.setCollapsed(true);
            }
        } catch (e) {
            // Storage can be blocked; keep the drawer expanded.
        }
    }

    /**
     * Loads the grader's snippets with the student's details filled in.
     */
    async loadSnippets() {
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:load');
        this.list.setAttribute('aria-busy', 'true');
        try {
            const result = await request('assignfeedback_quickclip_get_snippets', {cmid: this.cmid, userid: this.userid});
            this.scopes = result.scopes;
            this.snippets = result.snippets.map((snippet) => ({
                ...snippet,
                searchtitle: snippet.title.toLowerCase(),
                searchtext: [snippet.title, htmlToText(snippet.html), snippet.criterionname,
                    this.strings['category' + snippet.category]].join(' ').toLowerCase(),
            }));
            this.renderScopeFilter();
            await this.renderSnippets();
        } catch (e) {
            this.showLoadError(this.list.querySelector('[data-region="loading"]'), e);
        }
        this.list.setAttribute('aria-busy', 'false');
        pending.resolve();
    }

    /**
     * Says that something could not be loaded, in the place where it would stand.
     *
     * @param {HTMLElement|null} place Element that says "Loading", null once there is older content to keep.
     * @param {Error|Object} error Error.
     */
    showLoadError(place, error) {
        if (!place) {
            showError(error);
            return;
        }
        place.textContent = error.message || error.error || String(error);
        place.setAttribute('role', 'alert');
    }

    /**
     * Fills the library filter with the libraries available in this assignment.
     */
    renderScopeFilter() {
        const select = this.root.querySelector('[data-region="scope-filter"]');
        [...select.options].slice(1).forEach((option) => option.remove());
        this.scopes.filter((scope) => scope.available).forEach((scope) => {
            select.append(new Option(scope.name, scope.scope, false, scope.scope === this.scopeFilter));
        });
    }

    /**
     * Data for one snippet card.
     *
     * @param {Object} snippet Snippet.
     * @returns {Promise<Object>}
     */
    async cardContext(snippet) {
        const delta = snippet.pointdelta;
        const [insertlabel, editlabel, deletelabel, movelabel, deltalabel] = await Promise.all([
            getString('insertsnippet', COMPONENT, snippet.title),
            getString('editsnippet', COMPONENT, snippet.title),
            getString('deletesnippet', COMPONENT, snippet.title),
            getString('movesnippet', COMPONENT, snippet.title),
            delta === null ? '' : getString('pointsdelta', COMPONENT, (delta > 0 ? '+' : '') + delta),
        ]);
        return {
            ...snippet,
            categoryname: this.strings['category' + snippet.category],
            scopename: this.strings['scope' + snippet.scope],
            used: this.used.has(snippet.id),
            canmove: snippet.canmove && this.library(snippet.scope).length > 1,
            insertlabel,
            editlabel,
            deletelabel,
            movelabel,
            deltalabel,
        };
    }

    /**
     * Renders one card.
     *
     * @param {Object} snippet Snippet.
     * @returns {Promise<String>}
     */
    async renderCard(snippet) {
        const {html} = await Templates.renderForPromise(`${COMPONENT}/snippet_card`, await this.cardContext(snippet));
        return html;
    }

    /**
     * Renders all cards of the snippet tab and the rubric tab.
     */
    async renderSnippets() {
        const cards = await Promise.all(this.snippets.map((snippet) => this.renderCard(snippet)));
        this.list.innerHTML = cards.join('');
        this.root.querySelectorAll('[data-criterion]').forEach((region) => {
            const criterionid = Number(region.dataset.criterion);
            const html = this.snippets.map((snippet, index) => (snippet.criterionid === criterionid ? cards[index] : ''));
            region.querySelector('[data-region="criterion-snippets"]').innerHTML = html.join('');
        });
        this.applyFilters();
    }

    /**
     * Sets the category filter.
     *
     * @param {String} filter all or a category.
     */
    setFilter(filter) {
        this.filter = filter;
        this.root.querySelectorAll('[data-filter]').forEach((chip) => {
            const active = chip.dataset.filter === filter;
            chip.classList.toggle('active', active);
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        this.applyFilters();
    }

    /**
     * Shows the cards that match library, category and search, best matches first, and updates the counts.
     */
    applyFilters() {
        const words = this.query.split(/\s+/).filter(Boolean);
        const inscope = this.snippets.filter((snippet) => !this.scopeFilter || snippet.scope === this.scopeFilter);
        const counts = {all: inscope.length};
        inscope.forEach((snippet) => {
            counts[snippet.category] = (counts[snippet.category] || 0) + 1;
        });
        this.root.querySelectorAll('[data-count]').forEach((badge) => {
            badge.textContent = '(' + (counts[badge.dataset.count] || 0) + ')';
        });

        const ranked = inscope
            .filter((snippet) => this.filter === 'all' || snippet.category === this.filter)
            .map((snippet) => ({snippet, score: words.length ? score(snippet, words) : 1}))
            .filter((entry) => entry.score > 0)
            .sort((a, b) => b.score - a.score);
        const visible = new Set(ranked.map((entry) => entry.snippet.id));
        const cards = new Map([...this.list.querySelectorAll('.qclip-snippet')]
            .map((card) => [Number(card.dataset.snippetid), card]));
        cards.forEach((card, id) => {
            card.hidden = !visible.has(id);
        });
        ranked.forEach((entry) => cards.get(entry.snippet.id) && this.list.append(cards.get(entry.snippet.id)));
        this.renderEmptyState(ranked.length === 0);
    }

    /**
     * Shows or hides the "no snippets" message.
     *
     * @param {Boolean} empty Whether nothing is visible.
     */
    renderEmptyState(empty) {
        let message = this.list.querySelector('[data-region="empty"]');
        if (!message) {
            message = document.createElement('p');
            message.dataset.region = 'empty';
            message.className = 'text-body-secondary small py-3 text-center mb-0';
            this.list.append(message);
        }
        message.textContent = this.snippets.length ? this.strings.nosnippetsmatch : this.strings.nosnippets;
        message.hidden = !empty;
        this.list.querySelector('[data-region="loading"]')?.remove();
    }

    /**
     * Snippet by id.
     *
     * @param {Number} id Snippet id.
     * @returns {Object|undefined}
     */
    find(id) {
        return this.snippets.find((snippet) => snippet.id === id);
    }

    /**
     * Snippet pinned to a number key.
     *
     * @param {Number} hotkey 1 to 9.
     * @returns {Object|undefined}
     */
    findPinned(hotkey) {
        return this.snippets.find((snippet) => snippet.hotkey === hotkey);
    }

    /**
     * Editor that receives inserted snippets.
     *
     * @returns {FeedbackEditor}
     */
    getTargetEditor() {
        return this.destination === 'comments' && this.comments.exists() ? this.comments : this.note;
    }

    /**
     * Inserts a snippet, records it for the feedback card and class insights and applies its point adjustment.
     *
     * @param {Number} id Snippet id.
     */
    async insert(id) {
        const snippet = this.find(id);
        if (!snippet) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:insert');
        this.getTargetEditor().insert(snippet.html);
        // The cursor is in the editor now, so the next key has to reach the shortcuts.
        this.bindEditors();
        if (this.payload.snippets.length < MAX_SNIPPETS) {
            this.payload.snippets.push({id: snippet.id, category: snippet.category, delta: snippet.pointdelta});
            this.updatePayload({});
        }
        // The grade changes together with the text. What follows may need the server, and the connection may be lost.
        const grade = this.applyDelta(snippet.pointdelta);
        try {
            const messages = [await getString('snippetinserted', COMPONENT, snippet.title)];
            if (grade !== null) {
                messages.push(await getString('gradeadjusted', COMPONENT, grade));
            }
            this.announce(messages.join(' '));
            if (!this.used.has(id)) {
                this.used.add(id);
                await this.refreshCard(snippet);
            }
        } catch (error) {
            window.console.warn(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Draws the card of a snippet again, in every list that shows it.
     *
     * @param {Object} snippet Snippet.
     */
    async refreshCard(snippet) {
        const html = await this.renderCard(snippet);
        this.root.querySelectorAll(`.qclip-snippet[data-snippetid="${snippet.id}"]`).forEach((card) => {
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const fresh = template.content.firstElementChild;
            fresh.hidden = card.hidden;
            card.replaceWith(fresh);
        });
    }

    /**
     * Adds a point adjustment to the simple grade field.
     *
     * @param {Number|null} delta Adjustment.
     * @returns {String|null} New grade, null when nothing changed.
     */
    applyDelta(delta) {
        const input = this.form.querySelector('input[name="grade"]');
        if (!this.deltas || delta === null || !input || input.value.trim() === '') {
            return null;
        }
        const raw = input.value.trim();
        const value = parseFloat(raw.replace(',', '.'));
        if (Number.isNaN(value)) {
            return null;
        }
        const max = parseFloat(input.getAttribute('max'));
        let next = Math.max(0, Math.round((value + delta) * 100) / 100);
        if (!Number.isNaN(max)) {
            next = Math.min(max, next);
        }
        input.value = raw.includes(',') ? String(next).replace('.', ',') : String(next);
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
        return input.value;
    }

    /**
     * Payload stored in the hidden form field.
     *
     * @returns {Object}
     */
    readPayload() {
        let payload = {};
        try {
            payload = JSON.parse(this.payloadField?.value || '{}') || {};
        } catch (e) {
            payload = {};
        }
        return {
            snippets: Array.isArray(payload.snippets) ? payload.snippets : [],
            audioduration: Number(payload.audioduration) || 0,
        };
    }

    /**
     * Changes the payload and writes it back to the hidden field.
     *
     * @param {Object} changes Values to merge.
     */
    updatePayload(changes) {
        Object.assign(this.payload, changes);
        if (this.payloadField) {
            this.payloadField.value = JSON.stringify(this.payload);
            this.payloadField.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    /**
     * Opens the add or edit snippet dialogue.
     *
     * @param {Object|null} snippet Snippet to change, null to create one.
     * @param {Object} defaults Values for a new snippet: body, title, criterionid.
     */
    async openForm(snippet, defaults = {}) {
        const scopes = this.scopes.filter((scope) => scope.canmanage);
        if (!snippet && !scopes.length) {
            Notification.addNotification({message: await getString('errornopermission', COMPONENT), type: 'error'});
            return;
        }
        const values = snippet || {
            title: defaults.title || '',
            body: defaults.body || '',
            category: this.filter === 'all' ? 'improve' : this.filter,
            scope: scopes.some((scope) => scope.scope === this.scopeFilter) ? this.scopeFilter : scopes[0].scope,
            pointdelta: null,
            hotkey: null,
            criterionid: defaults.criterionid || null,
        };
        const modal = await ModalSaveCancel.create({
            title: await getString(snippet ? 'editsnippettitle' : 'addsnippet', COMPONENT),
            body: Templates.render(`${COMPONENT}/snippet_form`, this.formContext(values, snippet ? this.scopes : scopes, !snippet)),
            large: true,
            removeOnClose: true,
            buttons: {save: await getString('savesnippet', COMPONENT)},
        });
        modal.getRoot().on(ModalEvents.save, (e) => {
            e.preventDefault();
            this.submitForm(modal, snippet);
        });
        modal.getRoot().on('click', '[data-placeholder]', (e) => {
            const textarea = modal.getRoot()[0].querySelector('[name="body"]');
            const token = `{{${e.currentTarget.dataset.placeholder}}}`;
            textarea.setRangeText(token, textarea.selectionStart, textarea.selectionEnd, 'end');
            textarea.focus();
        });
        modal.show();
    }

    /**
     * Opens the "Export or import snippets" dialogue on the library shown in the drawer.
     */
    async openTransfer() {
        const transfer = new LibraryTransfer({
            cmid: this.cmid,
            id: this.root.id + '-transfer',
            scopes: this.scopes,
            scope: this.scopeFilter,
            onImported: async(scope) => {
                await this.loadSnippets();
                this.announce(await getString('importfinished', COMPONENT, this.strings['scope' + scope]));
            },
        });
        await transfer.open();
    }

    /**
     * Template data of the snippet dialogue.
     *
     * @param {Object} values Current values.
     * @param {Object[]} scopes Libraries to offer.
     * @param {Boolean} isnew Whether a snippet is created.
     * @returns {Object}
     */
    formContext(values, scopes, isnew) {
        const criteria = [...this.root.querySelectorAll('[data-criterion]')].map((region) => ({
            id: Number(region.dataset.criterion),
            name: region.querySelector('.fw-semibold').textContent,
            selected: Number(region.dataset.criterion) === values.criterionid,
        }));
        return {
            id: this.root.id + '-form',
            title: values.title,
            body: values.body,
            pointdelta: values.pointdelta === null ? '' : values.pointdelta,
            isnew,
            scopes: scopes.map((scope) => ({...scope, selected: scope.scope === values.scope})),
            categories: ['strength', 'improve', 'critical', 'resource'].map((key) => ({
                key,
                name: this.strings['category' + key],
                selected: key === values.category,
            })),
            hotkeys: [1, 2, 3, 4, 5, 6, 7, 8, 9].map((value) => ({value, selected: value === values.hotkey})),
            hascriteria: criteria.length > 0,
            criteria,
            deltas: this.deltas,
            placeholders: ['firstname', 'lastname', 'fullname', 'grade', 'maxgrade', 'attemptnumber', 'criterion_name']
                .map((name) => ({name})),
        };
    }

    /**
     * Validates and saves the snippet dialogue.
     *
     * @param {Object} modal Dialogue.
     * @param {Object|null} snippet Snippet being changed.
     */
    async submitForm(modal, snippet) {
        const form = modal.getRoot()[0].querySelector('[data-region="snippet-form"]');
        const error = form.querySelector('[data-region="form-error"]');
        const value = (name) => (form.elements[name] ? form.elements[name].value.trim() : '');
        const title = form.elements.title;
        const body = form.elements.body;
        title.classList.toggle('is-invalid', !value('title'));
        body.classList.toggle('is-invalid', !value('body'));
        if (!value('title') || !value('body')) {
            (value('title') ? body : title).focus();
            return;
        }
        if (form.dataset.saving) {
            return;
        }
        form.dataset.saving = '1';
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:save');
        const optional = (name, parse) => (value(name) === '' ? null : parse(value(name)));
        try {
            await request('assignfeedback_quickclip_save_snippet', {
                cmid: this.cmid,
                id: snippet ? snippet.id : 0,
                scope: snippet ? snippet.scope : value('scope'),
                title: value('title'),
                body: value('body'),
                bodyformat: snippet ? snippet.bodyformat : FORMAT_MOODLE,
                category: value('category'),
                pointdelta: optional('pointdelta', parseFloat),
                hotkey: optional('hotkey', (v) => parseInt(v, 10)),
                criterionid: optional('criterionid', (v) => parseInt(v, 10)),
            });
            modal.destroy();
            await this.loadSnippets();
            this.announce(await getString('snippetsaved', COMPONENT, value('title')));
        } catch (e) {
            error.textContent = e.message || e.error || String(e);
            error.hidden = false;
        }
        delete form.dataset.saving;
        pending.resolve();
    }

    /**
     * Asks before deleting a snippet.
     *
     * @param {Object} snippet Snippet.
     */
    async confirmDelete(snippet) {
        if (!snippet) {
            return;
        }
        // Not deleteCancelPromise(): closed with Escape, it never ends.
        await Notification.deleteCancel(
            await getString('deletesnippettitle', COMPONENT),
            await getString('deletesnippetconfirm', COMPONENT, escapeText(snippet.title)),
            await getString('delete', 'core'),
            () => this.deleteSnippet(snippet),
            () => null,
        );
    }

    /**
     * Deletes a snippet.
     *
     * @param {Object} snippet Snippet.
     */
    async deleteSnippet(snippet) {
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:delete');
        try {
            await request('assignfeedback_quickclip_delete_snippet', {cmid: this.cmid, id: snippet.id});
            await this.loadSnippets();
            this.announce(await getString('snippetdeleted', COMPONENT, snippet.title));
        } catch (e) {
            showError(e);
        }
        pending.resolve();
    }

    /**
     * Snippets of the library a snippet can be moved in, in display order.
     *
     * @param {String} scope Library.
     * @returns {Object[]}
     */
    library(scope) {
        return this.snippets.filter((snippet) => snippet.scope === scope && snippet.canmove);
    }

    /**
     * Opens the dialogue that lists every place a snippet can go in its library.
     *
     * @param {Object} snippet Snippet.
     */
    async openMoveDialog(snippet) {
        if (!snippet) {
            return;
        }
        const library = this.library(snippet.scope);
        const current = library.findIndex((item) => item.id === snippet.id);
        const others = library.filter((item) => item.id !== snippet.id);
        const labels = await Promise.all(others.map((item) => getString('moveafter', COMPONENT, item.title)));
        const positions = [this.strings.movetotop, ...labels].map((label, position) => ({
            position,
            label,
            current: position === current,
        }));
        const intro = await getString('movesnippetintro', COMPONENT, {
            title: snippet.title,
            library: this.strings['scope' + snippet.scope],
        });
        const modal = await Modal.create({
            title: this.strings.movesnippettitle,
            body: Templates.render(`${COMPONENT}/move_snippet`, {intro, positions}),
            removeOnClose: true,
        });
        const trigger = document.activeElement;
        modal.getRoot().on('click', '[data-action="move-to"]', async(e) => {
            const position = Number(e.currentTarget.dataset.position);
            modal.destroy();
            await this.moveSnippet(snippet.id, position);
            this.focusMoveButton(snippet.id, trigger);
        });
        modal.show();
    }

    /**
     * Moves a snippet one place up or down with Alt+Up and Alt+Down on its move button.
     *
     * @param {KeyboardEvent} e Key event.
     */
    async handleMoveKey(e) {
        const button = e.target.closest('[data-action="move-snippet"]');
        const steps = {ArrowUp: -1, ArrowDown: 1};
        if (!button || !e.altKey || e.ctrlKey || e.metaKey || !(e.key in steps)) {
            return;
        }
        e.preventDefault();
        const id = Number(button.dataset.snippetid);
        const snippet = this.find(id);
        if (!snippet) {
            return;
        }
        const position = this.library(snippet.scope).findIndex((item) => item.id === id) + steps[e.key];
        if (position >= 0 && position < this.library(snippet.scope).length) {
            await this.moveSnippet(id, position);
            this.focusMoveButton(id, button);
        }
    }

    /**
     * Moves a dropped snippet before or after another snippet of its library.
     *
     * @param {Number} id Moved snippet.
     * @param {Number} targetid Snippet it was dropped on.
     * @param {Boolean} after Whether it goes after the target.
     */
    dropSnippet(id, targetid, after) {
        const snippet = this.find(id);
        const others = this.library(snippet.scope).filter((item) => item.id !== id);
        const index = others.findIndex((item) => item.id === targetid);
        if (index >= 0) {
            this.moveSnippet(id, index + (after ? 1 : 0));
        }
    }

    /**
     * Puts a snippet at a new place in its library, shows it at once and saves the order.
     *
     * The previous order comes back when the server refuses the change.
     *
     * @param {Number} id Snippet id.
     * @param {Number} position New place, counted from 0, within the library without the snippet.
     */
    async moveSnippet(id, position) {
        const snippet = this.find(id);
        const library = this.library(snippet.scope);
        const order = library.filter((item) => item.id !== id);
        order.splice(position, 0, snippet);
        if (order.every((item, index) => item === library[index])) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:move');
        const previous = this.snippets;
        const queue = [...order];
        this.snippets = this.snippets.map((item) => (library.includes(item) ? queue.shift() : item));
        this.applyFilters();
        try {
            await request('assignfeedback_quickclip_reorder_snippets', {
                cmid: this.cmid,
                scope: snippet.scope,
                ids: order.map((item) => item.id),
            });
            this.announce(await getString('snippetmoved', COMPONENT, {
                title: snippet.title,
                position: position + 1,
                total: order.length,
                library: this.strings['scope' + snippet.scope],
            }));
        } catch (e) {
            this.snippets = previous;
            this.applyFilters();
            showError(e);
        }
        pending.resolve();
    }

    /**
     * Gives focus back to the move button of a snippet after it moved.
     *
     * @param {Number} id Snippet id.
     * @param {Element|null} fallback Element that had focus before.
     */
    focusMoveButton(id, fallback) {
        const button = this.list.querySelector(`.qclip-snippet[data-snippetid="${id}"] [data-action="move-snippet"]`);
        const target = button || fallback;
        if (target) {
            target.focus();
        }
    }

    /**
     * Scrolls to the rubric or marking guide of the grading form.
     */
    showRubric() {
        const rubric = document.querySelector('.gradingform_rubric, .gradingform_guide, #fitem_id_advancedgrading');
        if (rubric) {
            rubric.scrollIntoView({behavior: 'smooth', block: 'start'});
            rubric.querySelector('input, textarea, button, [tabindex]')?.focus({preventScroll: true});
        }
    }

    /**
     * Loads and shows the class pulse.
     */
    async loadPulse() {
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:pulse');
        const region = this.root.querySelector('[data-region="pulse"]');
        try {
            const result = await request('assignfeedback_quickclip_get_analytics', {cmid: this.cmid});
            const decimal = (number) => (Math.round(number * 10) / 10).toLocaleString(document.documentElement.lang || undefined);
            const context = {
                enabled: result.enabled,
                summary: result.summary,
                hasissues: result.issues.length > 0,
                issues: result.issues.map((issue) => ({...issue, categoryname: this.strings['category' + issue.category]})),
                hasgraders: result.graders.length > 1,
                graders: result.graders.map((grader) => ({
                    ...grader,
                    perstudent: decimal(grader.perstudent),
                    avgdelta: decimal(grader.avgdelta),
                })),
            };
            const {html, js} = await Templates.renderForPromise(`${COMPONENT}/class_pulse`, context);
            Templates.replaceNodeContents(region, html, js);
            this.pulseLoaded = true;
        } catch (e) {
            this.showLoadError(this.pulseLoaded ? null : region.firstElementChild, e);
        }
        pending.resolve();
    }

    /**
     * Drafts the class announcement and shows it in a dialogue.
     */
    async draftAnnouncement() {
        if (this.drafting) {
            return;
        }
        this.drafting = true;
        const pending = new Pending('assignfeedback_quickclip/grader_drawer:announcement');
        try {
            const draft = await request('assignfeedback_quickclip_draft_announcement', {cmid: this.cmid, useai: true}, 300000);
            const modal = await Modal.create({
                title: await getString('draftannouncement', COMPONENT),
                body: Templates.render(`${COMPONENT}/announcement`, {...draft, ai: draft.source === 'ai'}),
                large: true,
                removeOnClose: true,
            });
            modal.getRoot().on('click', '[data-action="copy-announcement"]', async() => {
                await navigator.clipboard.writeText(draft.subject + '\n\n' + htmlToText(draft.message));
                this.announce(await getString('announcementcopied', COMPONENT));
            });
            modal.show();
        } catch (e) {
            showError(e);
        }
        this.drafting = false;
        pending.resolve();
    }

    /**
     * Binds selection and shortcut handling to the feedback editors that are ready.
     *
     * @returns {Boolean} Whether every editor is a TinyMCE editor and bound.
     */
    bindEditors() {
        const onSelect = (text, rect) => this.showSelectionButton(text, rect);
        const onKeydown = (e) => this.handleKey(e, true);
        // No every() on the editors themselves: it would leave out the second one while the first is still loading.
        return [this.note, this.comments]
            .filter((editor) => editor.exists())
            .map((editor) => editor.watch(onSelect, onKeydown))
            .every((kind) => kind === 'tiny');
    }

    /**
     * Binds the editors, retrying while TinyMCE loads.
     *
     * TinyMCE starts after the form and can take long on a slow connection. Plain text areas stay bound meanwhile,
     * and sites that have only those stop retrying in the end.
     *
     * @param {Number} attempts Attempts left.
     */
    watchEditors(attempts) {
        if (!this.bindEditors() && attempts > 0 && this.root.isConnected) {
            window.setTimeout(() => this.watchEditors(attempts - 1), 600);
        }
    }

    /**
     * Shows the "Save to QuickClip" button next to selected feedback text.
     *
     * @param {String|null} text Selected text.
     * @param {DOMRect|null} rect Where the selection is.
     */
    showSelectionButton(text, rect) {
        if (!this.selectionButton) {
            this.selectionButton = this.createSelectionButton();
        }
        const button = this.selectionButton;
        const canSave = this.scopes.some((scope) => scope.canmanage);
        if (!text || text.length < 3 || !rect || !canSave || !this.root.isConnected) {
            button.hidden = true;
            return;
        }
        this.selection = text;
        button.hidden = false;
        const top = Math.min(window.innerHeight - button.offsetHeight - 8, rect.bottom + 8);
        const left = Math.min(window.innerWidth - button.offsetWidth - 8, Math.max(8, rect.left));
        button.style.top = top + 'px';
        button.style.left = left + 'px';
    }

    /**
     * Creates the floating "Save to QuickClip" button.
     *
     * @returns {HTMLButtonElement}
     */
    createSelectionButton() {
        const button = document.createElement('button');
        button.type = 'button';
        button.hidden = true;
        button.className = 'btn btn-primary btn-sm shadow qclip-selection-button';
        button.textContent = this.strings.savetoquickclip;
        const open = () => {
            button.hidden = true;
            const words = this.selection.split(/\s+/);
            const title = words.slice(0, 6).join(' ') + (words.length > 6 ? '…' : '');
            this.openOnce(() => this.openForm(null, {body: this.selection, title}));
        };
        // Act on mousedown so the editor keeps its selection; keyboard users get the click.
        button.addEventListener('mousedown', (e) => {
            e.preventDefault();
            open();
        });
        button.addEventListener('click', (e) => e.detail === 0 && open());
        document.body.append(button);
        return button;
    }

    /**
     * Keyboard shortcuts.
     *
     * @param {KeyboardEvent} e Key event.
     * @param {Boolean} fromEditor Whether the event comes from inside TinyMCE.
     * @returns {Boolean} Whether the key was handled.
     */
    handleKey(e, fromEditor = false) {
        if (e.ctrlKey || e.metaKey || !this.root.isConnected) {
            return false;
        }
        const digit = /^Digit([1-9])$/.exec(e.code);
        let handled = false;
        if (e.altKey && e.code === 'KeyQ') {
            this.focusSearch();
            handled = true;
        } else if (e.altKey && e.code === 'KeyR') {
            this.showTab('media');
            handled = this.media.toggleRecording();
        } else if (e.altKey && e.code === 'KeyS') {
            handled = this.saveAndNext();
        } else if (digit && (e.altKey || (!fromEditor && !isEditable(e.target)))) {
            const pinned = this.findPinned(Number(digit[1]));
            if (pinned && !this.isCollapsed()) {
                this.insert(pinned.id);
                handled = true;
            }
        }
        if (handled) {
            e.preventDefault();
            e.stopPropagation();
        }
        return handled;
    }

    /**
     * Opens the drawer on the snippet tab and focuses the search.
     */
    focusSearch() {
        this.setCollapsed(false);
        this.showTab('snippets');
        this.search.focus();
        this.search.select();
    }

    /**
     * Stops the grade from being saved while a recording is not saved or a file not sent yet: Moodle then replaces the form.
     *
     * @param {Event} e Click on a save button, or submit event of the form.
     */
    guardRecording(e) {
        const unsaved = this.root.isConnected ? this.media.getUnsaved() : '';
        if (!unsaved) {
            return;
        }
        // Moodle offers "Save and continue" before it shows another learner.
        const question = e.type === 'click' && e.target.closest?.('.modal [data-action="save"]')?.closest('.modal');
        const continuing = question
            && question.querySelector('[data-region="title"]')?.textContent.trim() === this.strings.unsavedchanges;
        const saving = e.type === 'submit' ? e.target === this.form
            : e.target.closest?.('[name="savechanges"], [name="saveandshownext"]');
        if (!saving && !continuing) {
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        if (continuing) {
            question.querySelector('[data-action="cancel"]')?.click();
        }
        this.setCollapsed(false);
        this.showTab('media');
        this.media.showUnsaved(this.strings[unsaved]);
    }

    /**
     * Presses "Save and show next" of the grading page.
     *
     * @returns {Boolean} Whether the button exists.
     */
    saveAndNext() {
        const button = document.querySelector('[name="saveandshownext"]');
        if (!button || button.disabled) {
            return false;
        }
        // The shortcut leaves the focus in the editor.
        this.note.save();
        this.comments.save();
        button.click();
        return true;
    }

    /**
     * Tells screen reader users what happened.
     *
     * @param {String} message Message.
     */
    announce(message) {
        const region = this.root.querySelector('[data-region="announce"]');
        region.textContent = '';
        window.setTimeout(() => {
            region.textContent = message;
        }, 50);
    }

    /**
     * Releases the microphone and removes floating elements when another student is shown.
     */
    destroy() {
        this.media.destroy();
        ['click', 'submit'].forEach((type) => document.removeEventListener(type, this.guard, true));
        this.selectionButton?.remove();
    }
}

/**
 * Starts the drawer of the grading form shown now.
 *
 * @param {String} id Id of the drawer element.
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (!root) {
        return;
    }
    if (current && current.root !== root) {
        current.destroy();
    }
    current = new Drawer(root);
    current.init();

    if (!document.body.dataset.qclipShortcuts) {
        document.body.dataset.qclipShortcuts = '1';
        document.addEventListener('keydown', (e) => current && current.handleKey(e));
    }
};
