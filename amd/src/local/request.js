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
 * Requests of the drawer.
 *
 * The module core/ajax opens the login page when the session has ended, and a grade, feedback or snippet that was just written
 * is lost. Here the request fails with a message, and the page stays as it is.
 *
 * @module     assignfeedback_quickclip/local/request
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Notification from 'core/notification';
import {getString} from 'core/str';

/** @type {number} Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/** @type {Promise<string>} Loaded with the page: without a connection it could not be fetched any more. */
const unreachable = getString('errorunreachable', 'assignfeedback_quickclip');
const loggedout = getString('errorloggedout', 'assignfeedback_quickclip');

// What Moodle answers when the login has ended, or when somebody has logged in again in another tab.
const LOGIN_ENDED = ['servicerequireslogin', 'requireloginerror', 'invalidsesskey'];

/**
 * Turns the error of a server into one that says what to do when the login has ended.
 *
 * @param {Object} error Error with message and, if known, errorcode.
 * @return {Promise<Error|Object>} The error to throw.
 */
export const explain = async(error) => (LOGIN_ENDED.includes(error.errorcode) ? new Error(await loggedout) : error);

/**
 * Turns a text into HTML, for places of Moodle that take HTML only.
 *
 * @param {string} text Plain text.
 * @return {string}
 */
export const escapeText = (text) => {
    const holder = document.createElement('div');
    holder.textContent = text;
    return holder.innerHTML;
};

/**
 * Shows an error as a notification of the page. Unlike the dialogue for exceptions it carries no technical details.
 *
 * @param {Error|Object|null} error Error, or null when the server did not answer.
 */
export const showError = async(error) => {
    const message = error ? error.message || error.error || String(error) : await unreachable;
    Notification.addNotification({message: escapeText(message), type: 'error'});
};

/**
 * Sends a request and decodes the reply.
 *
 * A lost connection, no reply in time and the reply of a server in trouble all give the same sentence: the texts of the
 * browser, such as "Failed to fetch", help nobody.
 *
 * @param {string} url Address.
 * @param {object} options Options of fetch.
 * @param {number} timeout Longest wait for a reply, in milliseconds.
 * @returns {Promise<*>} Decoded reply.
 */
export const send = async(url, options, timeout = TIMEOUT) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), timeout);
    try {
        const response = await fetch(url, {...options, method: 'POST', signal: abort.signal});
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        return await response.json();
    } catch (error) {
        throw new Error(await unreachable);
    } finally {
        clearTimeout(timer);
    }
};

/**
 * Calls a web service.
 *
 * @param {string} methodname Name of the function.
 * @param {object} args Arguments.
 * @param {number} timeout Longest wait for a reply, in milliseconds.
 * @returns {Promise<object>} Result.
 */
export const request = async(methodname, args, timeout = TIMEOUT) => {
    const reply = await send(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, timeout);
    const result = Array.isArray(reply) ? reply[0] : reply;
    if (result.error) {
        throw await explain(result.exception || new Error(result.error));
    }
    return result.data;
};
