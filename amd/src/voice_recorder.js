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
 * Voice note recorder for the grading drawer: MediaRecorder capture, live waveform,
 * duration limit, preview and silence trimming.
 *
 * @module     assignfeedback_quickclip/voice_recorder
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString, getStrings} from 'core/str';
import Pending from 'core/pending';

/** @var {Array} Recording formats in order of preference, with the file extension each produces. */
const FORMATS = [
    ['audio/webm;codecs=opus', 'webm'],
    ['audio/ogg;codecs=opus', 'ogg'],
    ['audio/webm', 'webm'],
    ['audio/mp4', 'm4a'],
];

/** @var {Number} Amplitude below which audio counts as silence when trimming. */
const SILENCE = 0.02;

/** @var {Array} Texts that are needed while a recording runs. */
const TEXTS = ['recordstart', 'recordstop', 'recordingstarted', 'recordingstopped', 'recordnomicrophone', 'recordunsupported',
    'trimmed', 'trimfailed'];

/** @var {Number} Sample rate of trimmed recordings. */
const TRIM_RATE = 16000;

/**
 * Formats a number of seconds as m:ss.
 *
 * @param {Number} seconds Seconds.
 * @returns {String}
 */
const formatDuration = (seconds) => {
    const whole = Math.max(0, Math.floor(seconds));
    return Math.floor(whole / 60) + ':' + String(whole % 60).padStart(2, '0');
};

/**
 * Encodes mono samples as a 16-bit PCM WAV file.
 *
 * @param {Float32Array} samples Samples between -1 and 1.
 * @param {Number} rate Sample rate.
 * @returns {Blob}
 */
const encodeWav = (samples, rate) => {
    const buffer = new ArrayBuffer(44 + samples.length * 2);
    const view = new DataView(buffer);
    const text = (offset, value) => [...value].forEach((char, i) => view.setUint8(offset + i, char.charCodeAt(0)));
    text(0, 'RIFF');
    view.setUint32(4, 36 + samples.length * 2, true);
    text(8, 'WAVE');
    text(12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);
    view.setUint16(22, 1, true);
    view.setUint32(24, rate, true);
    view.setUint32(28, rate * 2, true);
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    text(36, 'data');
    view.setUint32(40, samples.length * 2, true);
    samples.forEach((sample, i) => {
        const clamped = Math.max(-1, Math.min(1, sample));
        view.setInt16(44 + i * 2, clamped < 0 ? clamped * 0x8000 : clamped * 0x7fff, true);
    });
    return new Blob([buffer], {type: 'audio/wav'});
};

export default class VoiceRecorder {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Recorder region.
     * @param {Object} options
     * @param {Number} options.maxDuration Longest recording in seconds.
     * @param {Function} options.onSave Called with (Blob, seconds, filename) when the grader keeps a recording. Its
     *     promise is true when the note was saved.
     * @param {Function} options.onResult Called when a recording waits in the preview.
     * @param {Function} options.announce Called with a message for screen readers.
     */
    constructor(root, {maxDuration, onSave, onResult, announce}) {
        this.root = root;
        this.maxDuration = maxDuration;
        this.onSave = onSave;
        this.onResult = onResult;
        this.announce = announce;
        this.recorder = null;
        this.stream = null;
        this.chunks = [];
        this.result = null;
        this.frame = null;
        this.audioContext = null;
        this.cancelled = false;
        this.starting = false;
        this.destroyed = false;
        this.seconds = null;
        // Loaded with the drawer: without a connection they could not be fetched when a recording ends.
        getStrings(TEXTS.map((key) => ({key, component: 'assignfeedback_quickclip'}))).catch(() => null);

        this.button = root.querySelector('[data-action="record"]');
        this.label = root.querySelector('[data-region="record-label"]');
        this.timer = root.querySelector('[data-region="timer"]');
        this.canvas = root.querySelector('[data-region="waveform"]');
        this.preview = root.querySelector('[data-region="preview"]');
        this.previewAudio = root.querySelector('[data-region="preview-audio"]');
        this.cancelButton = root.querySelector('[data-action="cancel-recording"]');
        this.error = root.querySelector('[data-region="recorder-error"]');

        root.addEventListener('click', (e) => this.handleClick(e));
        this.drawIdle();
    }

    /**
     * Whether the browser can record audio.
     *
     * @returns {Boolean}
     */
    static isSupported() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
    }

    /**
     * Whether a recording is running.
     *
     * @returns {Boolean}
     */
    isRecording() {
        return !!this.recorder && this.recorder.state === 'recording';
    }

    /**
     * Whether a recording is running or waits in the preview.
     *
     * @returns {Boolean}
     */
    hasUnsaved() {
        return this.isRecording() || !!this.result;
    }

    /**
     * Click handler for the recorder buttons.
     *
     * @param {Event} e Click event.
     */
    handleClick(e) {
        const action = e.target.closest('[data-action]')?.dataset.action;
        if (action === 'record') {
            this.toggle();
        } else if (action === 'cancel-recording') {
            this.cancel();
        } else if (action === 'keep-recording') {
            this.keep();
        } else if (action === 'discard-recording') {
            this.discard();
        } else if (action === 'trim-recording') {
            this.trim();
        }
    }

    /**
     * Starts or stops recording.
     */
    toggle() {
        if (this.isRecording()) {
            this.stop();
        } else {
            this.start();
        }
    }

    /**
     * Asks for the microphone and starts recording.
     */
    async start() {
        if (!VoiceRecorder.isSupported()) {
            this.showError(await getString('recordunsupported', 'assignfeedback_quickclip'));
            return;
        }
        if (this.starting) {
            return;
        }
        this.starting = true;
        const pending = new Pending('assignfeedback_quickclip/voice_recorder:start');
        this.discard();
        let stream = null;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                audio: {echoCancellation: true, noiseSuppression: true, autoGainControl: true},
            });
            if (this.destroyed) {
                // The grader went on to another student while the browser asked for the permission.
                stream.getTracks().forEach((track) => track.stop());
                return;
            }
            this.stream = stream;
            this.startRecorder();
            await this.setRecordingState(true);
            this.announce(await getString('recordingstarted', 'assignfeedback_quickclip'));
        } catch (e) {
            if (!this.isRecording()) {
                stream?.getTracks().forEach((track) => track.stop());
                this.showError(await getString(stream ? 'recordunsupported' : 'recordnomicrophone', 'assignfeedback_quickclip'));
            }
        } finally {
            this.starting = false;
            pending.resolve();
        }
    }

    /**
     * Records the sound of the microphone.
     */
    startRecorder() {
        const format = FORMATS.find(([type]) => MediaRecorder.isTypeSupported(type)) || ['', 'webm'];
        this.extension = format[1];
        this.recorder = new MediaRecorder(this.stream, format[0] ? {mimeType: format[0], audioBitsPerSecond: 48000} : {});
        this.chunks = [];
        this.cancelled = false;
        this.recorder.addEventListener('dataavailable', (e) => e.data.size && this.chunks.push(e.data));
        this.recorder.addEventListener('stop', () => this.finish());
        this.recorder.start(250);
        this.starting = false;
        this.seconds = null;
        this.startedAt = performance.now();
        this.startVisualiser();
    }

    /**
     * Stops recording and keeps the result for preview.
     */
    stop() {
        if (this.isRecording()) {
            this.seconds = (performance.now() - this.startedAt) / 1000;
            this.recorder.stop();
        }
    }

    /**
     * Stops recording and throws the result away.
     */
    cancel() {
        this.cancelled = true;
        this.stop();
    }

    /**
     * Called when the recorder has delivered all data.
     */
    async finish() {
        // Without a length the browser ended the recording, for example because the microphone was unplugged.
        this.seconds = this.seconds ?? (performance.now() - this.startedAt) / 1000;
        this.stream.getTracks().forEach((track) => track.stop());
        this.stopVisualiser();
        if (this.cancelled || !this.chunks.length) {
            this.discard();
            await this.setRecordingState(false);
            return;
        }
        // The recording comes first: the texts below may need the server.
        const type = this.recorder.mimeType || this.chunks[0].type || 'audio/webm';
        this.setResult(new Blob(this.chunks, {type: type.split(';')[0]}), Math.min(this.seconds, this.maxDuration),
            this.extension);
        this.onResult();
        await this.setRecordingState(false);
        this.announce(await getString('recordingstopped', 'assignfeedback_quickclip', formatDuration(this.seconds)));
    }

    /**
     * Shows a recording for preview.
     *
     * @param {Blob} blob Audio.
     * @param {Number} seconds Length.
     * @param {String} extension File extension.
     */
    setResult(blob, seconds, extension) {
        if (this.result) {
            URL.revokeObjectURL(this.result.url);
        }
        this.result = {blob, seconds, extension, url: URL.createObjectURL(blob)};
        this.previewAudio.src = this.result.url;
        this.preview.hidden = false;
        this.timer.textContent = formatDuration(seconds) + ' / ' + formatDuration(this.maxDuration);
        this.preview.querySelector('[data-action="trim-recording"]').hidden = !window.AudioContext;
    }

    /**
     * Hands the previewed recording to the drawer.
     */
    async keep() {
        if (!this.result) {
            return;
        }
        const {blob, seconds, extension} = this.result;
        const stamp = new Date().toISOString().slice(0, 19).replace(/[^0-9]/g, '');
        const button = this.preview.querySelector('[data-action="keep-recording"]');
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        const saved = await this.onSave(blob, Math.round(seconds), 'voice-note-' + stamp + '.' + extension);
        button.disabled = false;
        // A recording that could not be uploaded stays, so that it can be sent again. So does one made in the meantime.
        if (saved && this.result?.blob === blob) {
            this.discard();
        }
    }

    /**
     * Throws the previewed recording away.
     */
    discard() {
        if (this.result) {
            URL.revokeObjectURL(this.result.url);
            this.result = null;
        }
        this.previewAudio.removeAttribute('src');
        this.preview.hidden = true;
        this.timer.textContent = formatDuration(0) + ' / ' + formatDuration(this.maxDuration);
        this.error.hidden = true;
        this.drawIdle();
    }

    /**
     * Cuts silence from the start and end of the previewed recording.
     */
    async trim() {
        if (!this.result) {
            return;
        }
        const pending = new Pending('assignfeedback_quickclip/voice_recorder:trim');
        const {blob} = this.result;
        try {
            const context = new AudioContext();
            const decoded = await context.decodeAudioData(await blob.arrayBuffer());
            context.close();
            if (this.result?.blob !== blob) {
                // The grader has thrown the recording away or made another one.
                return;
            }
            const samples = decoded.getChannelData(0);
            let first = samples.findIndex((value) => Math.abs(value) > SILENCE);
            let last = samples.length - 1;
            while (last > first && Math.abs(samples[last]) <= SILENCE) {
                last--;
            }
            if (first < 0) {
                first = 0;
            }
            // Keep a quarter second of lead-in and fade-out so words are not clipped.
            const margin = Math.round(decoded.sampleRate / 4);
            const start = Math.max(0, first - margin);
            const end = Math.min(samples.length, last + margin);
            const ratio = decoded.sampleRate / TRIM_RATE;
            const out = new Float32Array(Math.floor((end - start) / ratio));
            for (let i = 0; i < out.length; i++) {
                out[i] = samples[start + Math.floor(i * ratio)];
            }
            this.setResult(encodeWav(out, TRIM_RATE), out.length / TRIM_RATE, 'wav');
            this.announce(await getString('trimmed', 'assignfeedback_quickclip', formatDuration(out.length / TRIM_RATE)));
        } catch (e) {
            this.showError(await getString('trimfailed', 'assignfeedback_quickclip'));
        } finally {
            pending.resolve();
        }
    }

    /**
     * Updates the record button and the cancel button.
     *
     * @param {Boolean} recording Whether recording runs.
     */
    async setRecordingState(recording) {
        this.button.setAttribute('aria-pressed', recording ? 'true' : 'false');
        this.button.classList.toggle('qclip-recording', recording);
        this.cancelButton.hidden = !recording;
        this.root.closest('[data-region="qclip-drawer"]')?.classList.toggle('qclip-is-recording', recording);
        this.label.textContent = await getString(recording ? 'recordstop' : 'recordstart', 'assignfeedback_quickclip');
    }

    /**
     * Shows an error under the recorder.
     *
     * @param {String} message Message.
     */
    showError(message) {
        this.error.textContent = message;
        this.error.hidden = false;
    }

    /**
     * Starts the live waveform and the timer.
     */
    startVisualiser() {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        let analyser = null;
        if (AudioCtx) {
            this.audioContext = new AudioCtx();
            analyser = this.audioContext.createAnalyser();
            analyser.fftSize = 1024;
            this.audioContext.createMediaStreamSource(this.stream).connect(analyser);
        }
        const data = analyser ? new Uint8Array(analyser.fftSize) : null;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const draw = () => {
            const seconds = (performance.now() - this.startedAt) / 1000;
            this.timer.textContent = formatDuration(seconds) + ' / ' + formatDuration(this.maxDuration);
            if (seconds >= this.maxDuration) {
                this.stop();
                return;
            }
            if (analyser && !reduce) {
                analyser.getByteTimeDomainData(data);
                this.drawWave(data);
            }
            this.frame = window.requestAnimationFrame(draw);
        };
        draw();
    }

    /**
     * Stops the waveform.
     */
    stopVisualiser() {
        if (this.frame) {
            window.cancelAnimationFrame(this.frame);
            this.frame = null;
        }
        if (this.audioContext) {
            this.audioContext.close();
            this.audioContext = null;
        }
        this.drawIdle();
    }

    /**
     * Sizes the waveform canvas to its box and returns its 2D context.
     *
     * @returns {CanvasRenderingContext2D}
     */
    prepareCanvas() {
        const ratio = window.devicePixelRatio || 1;
        const width = Math.max(1, this.canvas.clientWidth);
        const height = Math.max(1, this.canvas.clientHeight);
        if (this.canvas.width !== width * ratio) {
            this.canvas.width = width * ratio;
            this.canvas.height = height * ratio;
        }
        const ctx = this.canvas.getContext('2d');
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = getComputedStyle(this.canvas).color;
        return ctx;
    }

    /**
     * Draws a flat line while nothing is recorded.
     */
    drawIdle() {
        const ctx = this.prepareCanvas();
        ctx.globalAlpha = 0.35;
        ctx.fillRect(0, this.canvas.clientHeight / 2 - 1, this.canvas.clientWidth, 2);
        ctx.globalAlpha = 1;
    }

    /**
     * Draws bars for the current amplitude.
     *
     * @param {Uint8Array} data Time domain data.
     */
    drawWave(data) {
        const ctx = this.prepareCanvas();
        const width = this.canvas.clientWidth;
        const height = this.canvas.clientHeight;
        const bars = Math.max(8, Math.floor(width / 4));
        const step = Math.floor(data.length / bars);
        for (let i = 0; i < bars; i++) {
            let peak = 0;
            for (let j = 0; j < step; j++) {
                peak = Math.max(peak, Math.abs(data[i * step + j] - 128) / 128);
            }
            const bar = Math.max(2, peak * height);
            ctx.fillRect(i * 4, (height - bar) / 2, 2, bar);
        }
    }

    /**
     * Stops everything, for example when the grader moves to another student.
     */
    destroy() {
        this.destroyed = true;
        this.cancel();
        if (this.stream) {
            this.stream.getTracks().forEach((track) => track.stop());
        }
        this.stopVisualiser();
    }
}
