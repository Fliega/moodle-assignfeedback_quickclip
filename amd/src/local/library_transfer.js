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
 * "Export or import snippets" dialogue of the grading drawer.
 *
 * Export downloads one library as a JSON file. Import reads a file in the browser, asks the server what it
 * would change (added, changed, deleted), shows that, and imports only when the grader confirms.
 *
 * @module     assignfeedback_quickclip/local/library_transfer
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';

/** @var {String} Component name. */
const COMPONENT = 'assignfeedback_quickclip';

/** @var {Number} Most snippets one file may hold, as on the server. */
const MAX_SNIPPETS = 500;

/**
 * Calls a web service.
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Readable message of a failed call.
 *
 * @param {Object} error Error.
 * @returns {String}
 */
const errorMessage = (error) => error.message || error.error || String(error);

/**
 * Saves text as a file through the browser.
 *
 * @param {String} filename File name.
 * @param {String} content File content.
 */
const download = (filename, content) => {
    const url = URL.createObjectURL(new Blob([content], {type: 'application/json'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

export default class LibraryTransfer {
    /**
     * Constructor.
     *
     * @param {Object} options Options.
     * @param {Number} options.cmid Course module id of the assignment.
     * @param {String} options.id Unique id prefix.
     * @param {Object[]} options.scopes Libraries of the assignment, as returned with the snippets.
     * @param {String} options.scope Library to select first, empty for the first one.
     * @param {Function} options.onImported Called after an import, returns a promise.
     */
    constructor({cmid, id, scopes, scope, onImported}) {
        this.cmid = cmid;
        this.id = id;
        this.scopes = scopes.filter((item) => item.available);
        this.scope = this.scopes.some((item) => item.scope === scope) ? scope : (this.scopes[0] || {}).scope;
        this.onImported = onImported;
        this.content = null;
        this.checks = 0;
    }

    /**
     * Opens the dialogue.
     */
    async open() {
        const body = await Templates.render(`${COMPONENT}/library_transfer`, {
            id: this.id,
            maxsnippets: MAX_SNIPPETS,
            scopes: this.scopes.map((item) => ({...item, selected: item.scope === this.scope})),
        });
        this.modal = await Modal.create({
            title: await getString('transferlibrary', COMPONENT),
            body,
            large: true,
            removeOnClose: true,
        });
        this.root = this.modal.getRoot()[0];
        this.root.addEventListener('change', (e) => this.handleChange(e));
        this.root.addEventListener('click', (e) => this.handleClick(e));
        this.modal.show();
        this.showLibrary();
    }

    /**
     * Element of a region of the dialogue.
     *
     * @param {String} name data-region value.
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Reacts to a new library, file or import mode.
     *
     * @param {Event} e Change event.
     */
    handleChange(e) {
        if (e.target.matches('[data-region="transfer-library"]')) {
            this.scope = e.target.value;
            this.showLibrary();
        }
        this.checkFile();
    }

    /**
     * Runs the export and import buttons.
     *
     * @param {Event} e Click event.
     */
    handleClick(e) {
        const button = e.target.closest('[data-action]');
        if (button && button.dataset.action === 'export-library') {
            this.exportLibrary(button);
        } else if (button && button.dataset.action === 'import-library') {
            this.importLibrary(button);
        }
    }

    /**
     * Whether the grader can import into the selected library.
     *
     * @returns {Boolean}
     */
    canImport() {
        return this.scopes.some((item) => item.scope === this.scope && item.canmanage);
    }

    /**
     * Shows the import form, or why import is not possible, for the selected library.
     */
    showLibrary() {
        this.region('import-denied').hidden = this.canImport();
        this.region('import-form').hidden = !this.canImport();
    }

    /**
     * Shows a message in the import form.
     *
     * @param {String} name import-preview or import-error.
     * @param {String} message Text, empty to hide the region.
     */
    setMessage(name, message) {
        const region = this.region(name);
        region.textContent = message;
        region.hidden = message === '';
    }

    /**
     * Reads the chosen file and shows what an import would change.
     */
    async checkFile() {
        const file = this.region('import-file').files[0];
        const button = this.root.querySelector('[data-action="import-library"]');
        const check = ++this.checks;
        button.disabled = true;
        this.content = null;
        this.setMessage('import-error', '');
        this.setMessage('import-preview', '');
        if (!file || !this.canImport()) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/library_transfer:check');
        this.setMessage('import-preview', await getString('importreading', COMPONENT));
        try {
            const content = await file.text();
            const result = await call('assignfeedback_quickclip_import_library', {
                cmid: this.cmid,
                scope: this.scope,
                content,
                mode: this.mode(),
                dryrun: true,
            });
            if (check === this.checks) {
                await this.showPreview(result);
                this.content = content;
                button.disabled = result.added + result.updated + result.removed === 0;
            }
        } catch (error) {
            if (check === this.checks) {
                this.setMessage('import-preview', '');
                this.setMessage('import-error', errorMessage(error));
            }
        }
        pending.resolve();
    }

    /**
     * Selected import mode.
     *
     * @returns {String} merge or replace.
     */
    mode() {
        return this.root.querySelector('[name="mode"]:checked').value;
    }

    /**
     * Shows what an import would change.
     *
     * @param {Object} result Counts from the dry run.
     */
    async showPreview(result) {
        if (result.added + result.updated + result.removed === 0) {
            this.setMessage('import-preview', await getString('importnochanges', COMPONENT));
            return;
        }
        const messages = [await getString('importpreview', COMPONENT, result)];
        if (result.removed > 0) {
            messages.push(await getString('importpreviewremove', COMPONENT, result.removed));
        }
        this.setMessage('import-preview', messages.join(' '));
    }

    /**
     * Downloads the selected library.
     *
     * @param {HTMLButtonElement} button Export button.
     */
    async exportLibrary(button) {
        const pending = new Pending('assignfeedback_quickclip/library_transfer:export');
        button.disabled = true;
        try {
            const result = await call('assignfeedback_quickclip_export_library', {cmid: this.cmid, scope: this.scope});
            download(result.filename, result.content);
            addToast(await getString('exportdone', COMPONENT, result));
        } catch (error) {
            addToast(errorMessage(error), {type: 'danger'});
        }
        button.disabled = false;
        pending.resolve();
    }

    /**
     * Imports the checked file into the selected library.
     *
     * @param {HTMLButtonElement} button Import button.
     */
    async importLibrary(button) {
        if (this.content === null) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/library_transfer:import');
        button.disabled = true;
        try {
            const result = await call('assignfeedback_quickclip_import_library', {
                cmid: this.cmid,
                scope: this.scope,
                content: this.content,
                mode: this.mode(),
                dryrun: false,
            });
            this.modal.destroy();
            await this.onImported(this.scope);
            addToast(await getString('importdone', COMPONENT, result));
        } catch (error) {
            this.setMessage('import-error', errorMessage(error));
            button.disabled = false;
        }
        pending.resolve();
    }
}
