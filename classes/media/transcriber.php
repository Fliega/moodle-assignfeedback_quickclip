<?php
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

namespace assignfeedback_quickclip\media;

use core\http_client;
use core_text;
use GuzzleHttp\Exception\GuzzleException;
use moodle_exception;
use stored_file;

/**
 * Drafts voice note transcripts through a speech-to-text service with a Whisper-compatible API.
 *
 * The service is configured by the site administrator: a self-hosted server such as whisper.cpp or
 * faster-whisper, or a hosted service that offers the same /audio/transcriptions endpoint. Requests go through
 * Moodle's HTTP client, so the site's proxy and blocked host settings apply.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transcriber {
    /** @var string Setting value for the Whisper-compatible service. */
    public const ENGINE_WHISPER = 'whisper';

    /** @var int Largest voice note sent for transcription, in bytes. */
    public const MAX_BYTES = 26214400;

    /** @var int Longest transcript in characters, the same limit as the grading form. */
    public const MAX_TRANSCRIPT = 20000;

    /** @var int Request timeout in seconds. */
    public const TIMEOUT = 180;

    /** @var http_client|null HTTP client, injected by tests. */
    protected $client;

    /**
     * Constructor.
     *
     * @param http_client|null $client HTTP client; a default client is created when none is given.
     */
    public function __construct(?http_client $client = null) {
        $this->client = $client;
    }

    /**
     * Whether transcripts are drafted automatically on this site.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return get_config('assignfeedback_quickclip', 'allowvoice')
            && get_config('assignfeedback_quickclip', 'transcription') === self::ENGINE_WHISPER
            && self::get_endpoint() !== '';
    }

    /**
     * Full URL of the transcription endpoint.
     *
     * The setting may name the service root (https://host/v1) or the endpoint itself.
     *
     * @return string Empty when not configured.
     */
    public static function get_endpoint(): string {
        $url = rtrim(trim((string)get_config('assignfeedback_quickclip', 'whisperendpoint')), '/');
        if ($url === '' || !preg_match('~^https?://~i', $url)) {
            return '';
        }
        if (!preg_match('~/audio/transcriptions$~', $url)) {
            $url .= '/audio/transcriptions';
        }
        return $url;
    }

    /**
     * Transcribes one voice note.
     *
     * @param stored_file $file Voice note.
     * @param string $language Optional ISO 639-1 language code, empty to let the service detect it.
     * @return string Transcript, trimmed and cut to the largest stored length.
     * @throws moodle_exception When the service is not configured, the file is too large or the request fails.
     */
    public function transcribe(stored_file $file, string $language = ''): string {
        $endpoint = self::get_endpoint();
        if ($endpoint === '') {
            throw new moodle_exception('errortranscriptionoff', 'assignfeedback_quickclip');
        }
        if ($file->get_filesize() > self::MAX_BYTES) {
            throw new moodle_exception('errortranscriptionsize', 'assignfeedback_quickclip', '', display_size(self::MAX_BYTES));
        }

        $multipart = [
            ['name' => 'file', 'contents' => $file->get_content_file_handle(), 'filename' => $file->get_filename()],
            ['name' => 'model', 'contents' => self::get_model()],
            ['name' => 'response_format', 'contents' => 'json'],
        ];
        $language = self::clean_language($language);
        if ($language !== '') {
            $multipart[] = ['name' => 'language', 'contents' => $language];
        }

        $headers = ['Accept' => 'application/json'];
        $apikey = trim((string)get_config('assignfeedback_quickclip', 'whisperapikey'));
        if ($apikey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apikey;
        }

        try {
            $response = $this->get_client()->post($endpoint, [
                'multipart' => $multipart,
                'headers' => $headers,
                'timeout' => self::TIMEOUT,
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new moodle_exception('errortranscriptionrequest', 'assignfeedback_quickclip', '', null, $e->getMessage());
        }

        $status = $response->getStatusCode();
        $data = json_decode((string)$response->getBody(), true);
        if ($status !== 200 || !is_array($data) || !isset($data['text']) || !is_string($data['text'])) {
            throw new moodle_exception('errortranscriptionrequest', 'assignfeedback_quickclip', '', null, 'HTTP ' . $status);
        }

        $text = trim(clean_param($data['text'], PARAM_TEXT));
        return core_text::substr($text, 0, self::MAX_TRANSCRIPT);
    }

    /**
     * Model name sent with each request.
     *
     * @return string
     */
    protected static function get_model(): string {
        $model = trim((string)get_config('assignfeedback_quickclip', 'whispermodel'));
        return $model !== '' ? $model : 'whisper-1';
    }

    /**
     * Turns a Moodle language code such as de_kids or en_us into an ISO 639-1 code.
     *
     * @param string $language Moodle language code.
     * @return string Two-letter code, or empty when none can be derived.
     */
    public static function clean_language(string $language): string {
        $code = strtolower(substr(trim($language), 0, 2));
        return preg_match('/^[a-z]{2}$/', $code) ? $code : '';
    }

    /**
     * HTTP client for the request.
     *
     * @return http_client
     */
    protected function get_client(): http_client {
        if ($this->client === null) {
            $this->client = new http_client();
        }
        return $this->client;
    }
}
