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
 * Draft file area of a grading form field: list, upload and delete files.
 *
 * Files go through the upload repository exactly like the file manager, so the grading form
 * saves them with its normal draft item id.
 *
 * @module     assignfeedback_quickclip/local/draft_area
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Sends a request to one of the file endpoints and returns the decoded answer.
 *
 * @param {String} path Path below wwwroot.
 * @param {FormData} body Request body.
 * @param {Number} timeout Longest wait for a reply, in milliseconds.
 * @returns {Promise<Object>}
 */
const post = async(path, body, timeout = 60000) => {
    body.append('sesskey', M.cfg.sesskey);
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), timeout);
    try {
        const response = await fetch(M.cfg.wwwroot + path, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            signal: abort.signal,
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        const data = await response.json();
        if (data && data.error) {
            throw new Error(data.error);
        }
        return data;
    } finally {
        clearTimeout(timer);
    }
};

export default class DraftArea {
    /**
     * Constructor.
     *
     * @param {Object} options
     * @param {Number} options.itemid Draft item id of the form field.
     * @param {Number} options.repositoryid Upload repository instance.
     * @param {Number} options.contextid Context of the grading page.
     * @param {Number} options.maxbytes Largest file size.
     * @param {String[]} options.types Accepted file extensions.
     */
    constructor({itemid, repositoryid, contextid, maxbytes, types}) {
        this.itemid = itemid;
        this.repositoryid = repositoryid;
        this.contextid = contextid;
        this.maxbytes = maxbytes;
        this.types = types;
    }

    /**
     * Files in the draft area.
     *
     * @returns {Promise<Object[]>} Entries with filename and url.
     */
    async list() {
        const body = new FormData();
        body.append('itemid', this.itemid);
        body.append('filepath', '/');
        const data = await post('/repository/draftfiles_ajax.php?action=list', body);
        return (data.list || []).filter((file) => file.type !== 'folder');
    }

    /**
     * Uploads a file into the draft area.
     *
     * @param {Blob} blob File content.
     * @param {String} filename File name.
     * @returns {Promise<Object>}
     */
    async upload(blob, filename) {
        const body = new FormData();
        body.append('repo_upload_file', blob, filename);
        body.append('title', filename);
        body.append('itemid', this.itemid);
        body.append('repo_id', this.repositoryid);
        body.append('ctx_id', this.contextid);
        body.append('maxbytes', this.maxbytes);
        body.append('savepath', '/');
        body.append('env', 'filemanager');
        this.types.forEach((type) => body.append('accepted_types[]', type));
        return post('/repository/repository_ajax.php?action=upload', body, 600000);
    }

    /**
     * Removes a file from the draft area.
     *
     * @param {String} filename File name.
     * @returns {Promise<Object>}
     */
    async remove(filename) {
        const body = new FormData();
        body.append('itemid', this.itemid);
        body.append('filepath', '/');
        body.append('filename', filename);
        return post('/repository/draftfiles_ajax.php?action=delete', body);
    }
}
