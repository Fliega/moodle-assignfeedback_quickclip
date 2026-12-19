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
 * Student feedback card: voice note playback speed and enlarged screen clips.
 *
 * @module     assignfeedback_quickclip/feedback_card
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import {getString} from 'core/str';

/**
 * Sets the playback speed of every voice note of the card.
 *
 * @param {HTMLElement} card Card.
 * @param {HTMLElement} button Speed button pressed.
 */
const setSpeed = (card, button) => {
    const rate = Number(button.dataset.speed);
    card.querySelectorAll('audio').forEach((audio) => {
        audio.playbackRate = rate;
    });
    card.querySelectorAll('[data-action="speed"]').forEach((other) => {
        const active = other === button;
        other.classList.toggle('active', active);
        other.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
};

/**
 * Shows a screen clip in a dialogue.
 *
 * @param {HTMLAnchorElement} link Link around the thumbnail.
 */
const zoom = async(link) => {
    const thumbnail = link.querySelector('img');
    const image = document.createElement('img');
    image.src = link.href;
    image.alt = thumbnail.alt;
    image.className = 'img-fluid d-block mx-auto';
    const modal = await Modal.create({
        title: thumbnail.alt || await getString('screenclips', 'assignfeedback_quickclip'),
        body: image.outerHTML,
        large: true,
        removeOnClose: true,
    });
    modal.show();
};

/**
 * Starts the card script.
 *
 * @param {String} id Id of the card element.
 */
export const init = (id) => {
    const card = document.getElementById(id);
    if (!card) {
        return;
    }
    card.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action]');
        if (!button) {
            return;
        }
        if (button.dataset.action === 'speed') {
            setSpeed(card, button);
        } else if (button.dataset.action === 'zoom-clip') {
            e.preventDefault();
            zoom(button);
        }
    });
    // A new source resets the rate, so reapply the chosen speed when playback starts.
    card.addEventListener('play', (e) => {
        const active = card.querySelector('[data-action="speed"].active');
        if (active) {
            e.target.playbackRate = Number(active.dataset.speed);
        }
    }, true);
};
