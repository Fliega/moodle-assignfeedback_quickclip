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
 * Drag and drop of snippet cards within their library.
 *
 * Cards become draggable only while the pointer is down on their handle, so text in a card can still be
 * selected. While dragging, a drop marker shows where the card will land; the card itself moves only on drop.
 * A card can be dropped next to cards of its own library only.
 *
 * @module     assignfeedback_quickclip/local/reorder
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @var {String} Selector of a card that can be moved. */
const MOVABLE = '.qclip-snippet[data-canmove]';

export default class Reorder {
    /**
     * Constructor.
     *
     * @param {HTMLElement} list Snippet list.
     * @param {Object} options Callbacks.
     * @param {Function} options.enabled Returns whether dragging is possible now.
     * @param {Function} options.onDrop Called with the moved snippet id, the target snippet id and whether it goes after it.
     */
    constructor(list, {enabled, onDrop}) {
        this.list = list;
        this.enabled = enabled;
        this.onDrop = onDrop;
        this.dragged = null;
        this.target = null;
        this.marker = document.createElement('div');
        this.marker.className = 'qclip-drop-marker';
        this.marker.setAttribute('aria-hidden', 'true');
    }

    /**
     * Adds the listeners.
     */
    init() {
        this.list.addEventListener('pointerdown', (e) => this.arm(e));
        this.list.addEventListener('pointerup', () => this.disarm());
        this.list.addEventListener('dragstart', (e) => this.start(e));
        this.list.addEventListener('dragover', (e) => this.over(e));
        this.list.addEventListener('drop', (e) => this.drop(e));
        this.list.addEventListener('dragend', () => this.cleanup());
    }

    /**
     * Makes a card draggable while the pointer is down on its handle.
     *
     * @param {PointerEvent} e Pointer event.
     */
    arm(e) {
        this.disarm();
        const handle = e.target.closest('[data-region="drag-handle"]');
        const card = handle?.closest(MOVABLE);
        if (card && this.enabled()) {
            card.draggable = true;
        }
    }

    /**
     * Ends the draggable state when the pointer is released without dragging.
     */
    disarm() {
        if (!this.dragged) {
            this.list.querySelectorAll('.qclip-snippet[draggable="true"]').forEach((card) => {
                card.draggable = false;
            });
        }
    }

    /**
     * Starts dragging a card.
     *
     * @param {DragEvent} e Drag event.
     */
    start(e) {
        const card = e.target.closest?.(MOVABLE);
        if (!card || !card.draggable) {
            return;
        }
        this.dragged = card;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.dataset.snippetid);
        // Style the card once the browser has taken its drag image.
        window.requestAnimationFrame(() => this.dragged?.classList.add('qclip-dragging'));
    }

    /**
     * Shows where the card would land.
     *
     * @param {DragEvent} e Drag event.
     */
    over(e) {
        if (!this.dragged) {
            return;
        }
        if (e.target === this.marker) {
            e.preventDefault();
            return;
        }
        const card = e.target.closest('.qclip-snippet');
        if (!card || card === this.dragged || card.hidden || card.dataset.scope !== this.dragged.dataset.scope
                || !card.dataset.canmove) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        const rect = card.getBoundingClientRect();
        const after = e.clientY > rect.top + rect.height / 2;
        if (this.target?.card !== card || this.target.after !== after) {
            this.target = {card, after};
            card.insertAdjacentElement(after ? 'afterend' : 'beforebegin', this.marker);
        }
    }

    /**
     * Moves the card to the marked place.
     *
     * @param {DragEvent} e Drag event.
     */
    drop(e) {
        if (!this.dragged || !this.target) {
            return;
        }
        e.preventDefault();
        const id = Number(this.dragged.dataset.snippetid);
        const targetid = Number(this.target.card.dataset.snippetid);
        const after = this.target.after;
        this.cleanup();
        this.onDrop(id, targetid, after);
    }

    /**
     * Removes the marker and the dragging state.
     */
    cleanup() {
        this.marker.remove();
        if (this.dragged) {
            this.dragged.classList.remove('qclip-dragging');
            this.dragged.draggable = false;
        }
        this.dragged = null;
        this.target = null;
        this.disarm();
    }
}
