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
 * Screen clips for the grading drawer: capture a tab or window, mark it up with boxes,
 * arrows and free-hand lines, crop it and hand the image to the drawer.
 *
 * @module     assignfeedback_quickclip/screen_capture
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Notification from 'core/notification';
import Pending from 'core/pending';

/** @var {Number} Widest stored clip in pixels; larger captures are scaled down. */
const MAX_WIDTH = 1920;

/** @var {String} Colour of the callouts. */
const INK = '#e03131';

/**
 * Loads an image from a Blob.
 *
 * @param {Blob} blob Image file.
 * @returns {Promise<HTMLImageElement>}
 */
const loadImage = (blob) => new Promise((resolve, reject) => {
    const image = new Image();
    const url = URL.createObjectURL(blob);
    image.onload = () => {
        URL.revokeObjectURL(url);
        resolve(image);
    };
    image.onerror = () => {
        URL.revokeObjectURL(url);
        reject(new Error('image'));
    };
    image.src = url;
});

/**
 * Exports a canvas as WebP, or PNG where the browser cannot write WebP.
 *
 * @param {HTMLCanvasElement} canvas Canvas.
 * @returns {Promise<Blob>}
 */
const toBlob = (canvas) => new Promise((resolve) => {
    canvas.toBlob((blob) => {
        if (blob && blob.type === 'image/webp') {
            resolve(blob);
        } else {
            canvas.toBlob(resolve, 'image/png');
        }
    }, 'image/webp', 0.9);
});

export default class ScreenCapture {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Clip region of the drawer.
     * @param {Object} options
     * @param {Function} options.onAttach Called with (Blob, filename) when the grader attaches a clip.
     * @param {Function} options.announce Called with a message for screen readers.
     */
    constructor(root, {onAttach, announce}) {
        this.root = root;
        this.onAttach = onAttach;
        this.announce = announce;
        this.annotator = root.querySelector('[data-region="annotator"]');
        this.canvas = root.querySelector('[data-region="canvas"]');
        this.tool = 'box';
        this.shapes = [];
        this.current = null;
        this.base = null;
        this.attaching = false;

        const capture = root.querySelector('[data-action="capture"]');
        if (capture && !ScreenCapture.isSupported()) {
            capture.hidden = true;
        }
        root.addEventListener('click', (e) => this.handleClick(e));
        root.querySelector('[data-region="clip-upload"]')?.addEventListener('change', (e) => this.handleUpload(e));
        this.canvas.addEventListener('pointerdown', (e) => this.pointerDown(e));
        this.canvas.addEventListener('pointermove', (e) => this.pointerMove(e));
        this.canvas.addEventListener('pointerup', (e) => this.pointerUp(e));
        this.canvas.addEventListener('pointercancel', () => {
            this.current = null;
            this.redraw();
        });
    }

    /**
     * Whether the browser can capture the screen.
     *
     * @returns {Boolean}
     */
    static isSupported() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
    }

    /**
     * Click handler for the clip buttons.
     *
     * @param {Event} e Click event.
     */
    handleClick(e) {
        const button = e.target.closest('[data-action], [data-tool]');
        if (!button) {
            return;
        }
        if (button.dataset.tool) {
            this.setTool(button.dataset.tool);
            return;
        }
        const actions = {
            'capture': () => this.capture(),
            'undo-annotation': () => this.undo(),
            'attach-clip': () => this.attach(),
            'discard-clip': () => this.close(),
        };
        actions[button.dataset.action]?.();
    }

    /**
     * Opens an uploaded image in the annotator.
     *
     * @param {Event} e Change event of the file input.
     */
    async handleUpload(e) {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) {
            return;
        }
        try {
            this.open(await loadImage(file));
        } catch (error) {
            Notification.addNotification({message: await getString('clipnotimage', 'assignfeedback_quickclip'), type: 'error'});
        }
    }

    /**
     * Asks the browser for a tab or window and grabs one frame of it.
     */
    async capture() {
        const pending = new Pending('assignfeedback_quickclip/screen_capture:capture');
        let stream = null;
        try {
            stream = await navigator.mediaDevices.getDisplayMedia({video: {displaySurface: 'browser'}, audio: false});
            const video = document.createElement('video');
            video.muted = true;
            video.playsInline = true;
            video.srcObject = stream;
            await video.play();
            // Give the browser one frame to paint the shared surface.
            await new Promise((resolve) => window.requestAnimationFrame(() => window.setTimeout(resolve, 150)));
            const frame = document.createElement('canvas');
            frame.width = video.videoWidth;
            frame.height = video.videoHeight;
            frame.getContext('2d').drawImage(video, 0, 0);
            this.open(frame);
        } catch (error) {
            if (error && error.name !== 'NotAllowedError' && error.name !== 'AbortError') {
                const message = await getString('capturefailed', 'assignfeedback_quickclip');
                Notification.addNotification({message, type: 'error'});
            }
        } finally {
            stream?.getTracks().forEach((track) => track.stop());
            pending.resolve();
        }
    }

    /**
     * Shows an image in the annotator, scaled down to the largest stored width.
     *
     * @param {CanvasImageSource} source Image or canvas.
     */
    async open(source) {
        const width = source.naturalWidth || source.width;
        const height = source.naturalHeight || source.height;
        const scale = Math.min(1, MAX_WIDTH / width);
        this.base = document.createElement('canvas');
        this.base.width = Math.round(width * scale);
        this.base.height = Math.round(height * scale);
        this.base.getContext('2d').drawImage(source, 0, 0, this.base.width, this.base.height);
        this.canvas.width = this.base.width;
        this.canvas.height = this.base.height;
        this.shapes = [];
        this.setTool('box');
        this.annotator.hidden = false;
        this.redraw();
        this.annotator.scrollIntoView({block: 'nearest'});
        this.annotator.querySelector('[data-tool="box"]').focus();
        this.announce(await getString('clipready', 'assignfeedback_quickclip'));
    }

    /**
     * Hides the annotator and forgets the image.
     */
    close() {
        this.annotator.hidden = true;
        this.base = null;
        this.shapes = [];
        this.current = null;
    }

    /**
     * Chooses the drawing tool.
     *
     * @param {String} tool box, arrow, pen or crop.
     */
    setTool(tool) {
        this.tool = tool;
        this.annotator.querySelectorAll('[data-tool]').forEach((button) => {
            const active = button.dataset.tool === tool;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    /**
     * Removes the last callout or crop.
     */
    undo() {
        this.shapes.pop();
        this.redraw();
    }

    /**
     * Canvas coordinates of a pointer event.
     *
     * @param {PointerEvent} e Event.
     * @returns {Object} x and y.
     */
    point(e) {
        const rect = this.canvas.getBoundingClientRect();
        return {
            x: (e.clientX - rect.left) * (this.canvas.width / rect.width),
            y: (e.clientY - rect.top) * (this.canvas.height / rect.height),
        };
    }

    /**
     * Starts a callout.
     *
     * @param {PointerEvent} e Event.
     */
    pointerDown(e) {
        if (!this.base || e.button !== 0) {
            return;
        }
        e.preventDefault();
        this.canvas.setPointerCapture(e.pointerId);
        const start = this.point(e);
        this.current = {tool: this.tool, start, end: start, points: [start]};
    }

    /**
     * Extends the callout being drawn.
     *
     * @param {PointerEvent} e Event.
     */
    pointerMove(e) {
        if (!this.current) {
            return;
        }
        const point = this.point(e);
        this.current.end = point;
        if (this.current.tool === 'pen') {
            this.current.points.push(point);
        }
        this.redraw();
    }

    /**
     * Finishes the callout. Clicks without movement are ignored.
     *
     * @param {PointerEvent} e Event.
     */
    pointerUp(e) {
        if (!this.current) {
            return;
        }
        this.current.end = this.point(e);
        const {start, end} = this.current;
        if (Math.hypot(end.x - start.x, end.y - start.y) > 4) {
            if (this.current.tool === 'crop') {
                this.shapes = this.shapes.filter((shape) => shape.tool !== 'crop');
            }
            this.shapes.push(this.current);
        }
        this.current = null;
        this.redraw();
    }

    /**
     * Paints the image with every callout.
     */
    redraw() {
        if (!this.base) {
            return;
        }
        const ctx = this.canvas.getContext('2d');
        ctx.drawImage(this.base, 0, 0);
        const shapes = this.current ? [...this.shapes, this.current] : this.shapes;
        const weight = Math.max(3, this.canvas.width / 320);
        shapes.filter((shape) => shape.tool !== 'crop').forEach((shape) => this.paint(ctx, shape, weight));
        const crop = shapes.filter((shape) => shape.tool === 'crop').pop();
        if (crop) {
            const box = this.box(crop);
            ctx.save();
            ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
            ctx.beginPath();
            ctx.rect(0, 0, this.canvas.width, this.canvas.height);
            ctx.rect(box.x, box.y, box.w, box.h);
            ctx.fill('evenodd');
            ctx.restore();
        }
    }

    /**
     * Paints one callout with a light outline so it stays visible on dark and light screens.
     *
     * @param {CanvasRenderingContext2D} ctx Context.
     * @param {Object} shape Callout.
     * @param {Number} weight Line width.
     */
    paint(ctx, shape, weight) {
        ctx.save();
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        [['rgba(255, 255, 255, 0.85)', weight + 3], [INK, weight]].forEach(([colour, width]) => {
            ctx.strokeStyle = colour;
            ctx.lineWidth = width;
            ctx.beginPath();
            if (shape.tool === 'box') {
                const box = this.box(shape);
                ctx.rect(box.x, box.y, box.w, box.h);
            } else if (shape.tool === 'pen') {
                shape.points.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
            } else {
                const {start, end} = shape;
                const angle = Math.atan2(end.y - start.y, end.x - start.x);
                const head = weight * 4;
                ctx.moveTo(start.x, start.y);
                ctx.lineTo(end.x, end.y);
                ctx.moveTo(end.x - head * Math.cos(angle - Math.PI / 6), end.y - head * Math.sin(angle - Math.PI / 6));
                ctx.lineTo(end.x, end.y);
                ctx.lineTo(end.x - head * Math.cos(angle + Math.PI / 6), end.y - head * Math.sin(angle + Math.PI / 6));
            }
            ctx.stroke();
        });
        ctx.restore();
    }

    /**
     * Normalised rectangle of a two-point shape.
     *
     * @param {Object} shape Shape with start and end points.
     * @returns {Object} x, y, w, h.
     */
    box(shape) {
        const {start, end} = shape;
        return {
            x: Math.min(start.x, end.x),
            y: Math.min(start.y, end.y),
            w: Math.abs(end.x - start.x),
            h: Math.abs(end.y - start.y),
        };
    }

    /**
     * Flattens image and callouts, applies the crop and hands the result to the drawer.
     */
    async attach() {
        if (!this.base || this.attaching) {
            return;
        }
        this.attaching = true;
        const pending = new Pending('assignfeedback_quickclip/screen_capture:attach');
        const crop = this.shapes.filter((shape) => shape.tool === 'crop').pop();
        this.shapes = this.shapes.filter((shape) => shape.tool !== 'crop');
        this.redraw();
        let output = this.canvas;
        if (crop) {
            const box = this.box(crop);
            output = document.createElement('canvas');
            output.width = Math.max(1, Math.round(box.w));
            output.height = Math.max(1, Math.round(box.h));
            output.getContext('2d').drawImage(this.canvas, box.x, box.y, box.w, box.h, 0, 0, output.width, output.height);
        }
        const stamp = new Date().toISOString().slice(0, 19).replace(/[^0-9]/g, '');
        try {
            // Browsers return nothing for a picture above their size limit.
            const blob = await toBlob(output);
            if (!blob) {
                Notification.addNotification({message: await getString('cliptoolarge', 'assignfeedback_quickclip'), type: 'error'});
            }
            // A clip that could not be uploaded stays open with its marks.
            const extension = blob?.type === 'image/webp' ? 'webp' : 'png';
            if (blob && await this.onAttach(blob, 'screen-clip-' + stamp + '.' + extension)) {
                this.close();
            } else if (crop) {
                this.shapes.push(crop);
                this.redraw();
            }
        } finally {
            this.attaching = false;
            pending.resolve();
        }
    }
}
