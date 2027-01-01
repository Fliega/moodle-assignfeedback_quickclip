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

use context;
use stdClass;
use stored_file;

/**
 * Checks voice notes: container type, MIME type and length.
 *
 * The container is recognised from the first bytes of the file, so a renamed document is never accepted as audio.
 * Length is read from the container headers in pure PHP (WAV, Ogg Opus/Vorbis, WebM, MP4/M4A and MP3), without
 * external tools. Browser recordings that carry no length, such as streamed WebM, fall back to the length the
 * recorder reported, capped at the site limit.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audio_processor {
    /** @var array<string, string[]> Accepted MIME types per container. */
    public const MIMETYPES = [
        'webm' => ['audio/webm', 'video/webm'],
        'ogg' => ['audio/ogg', 'application/ogg', 'video/ogg'],
        'mp3' => ['audio/mpeg', 'audio/mp3'],
        'mp4' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'audio/aac', 'video/mp4'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave'],
    ];

    /** @var int Seconds a voice note may run over the limit before it is rejected. */
    public const TOLERANCE = 2;

    /** @var int Largest file read completely to find its length. */
    public const MAX_PARSE_BYTES = 52428800;

    /** @var string Rejected because the file is not audio. */
    public const REJECT_TYPE = 'type';

    /** @var string Rejected because the voice note is too long. */
    public const REJECT_LENGTH = 'length';

    /**
     * Recognises the container from the first bytes of a file.
     *
     * @param string $header At least the first 12 bytes.
     * @return string|null webm, ogg, mp3, mp4 or wav; null when the data is not a supported audio container.
     */
    public static function detect_format(string $header): ?string {
        if (strlen($header) < 12) {
            return null;
        }
        if (strncmp($header, "\x1A\x45\xDF\xA3", 4) === 0) {
            return 'webm';
        }
        if (strncmp($header, 'OggS', 4) === 0) {
            return 'ogg';
        }
        if (strncmp($header, 'RIFF', 4) === 0 && substr($header, 8, 4) === 'WAVE') {
            return 'wav';
        }
        if (substr($header, 4, 4) === 'ftyp') {
            return 'mp4';
        }
        if (strncmp($header, 'ID3', 3) === 0 || (ord($header[0]) === 0xFF && (ord($header[1]) & 0xE0) === 0xE0)) {
            return 'mp3';
        }
        return null;
    }

    /**
     * Whether a stored file is a supported voice note: known container with a matching MIME type.
     *
     * @param stored_file $file File to check.
     * @return bool
     */
    public static function is_valid(stored_file $file): bool {
        $format = self::detect_format(self::read_header($file));
        return $format !== null && in_array((string)$file->get_mimetype(), self::MIMETYPES[$format], true);
    }

    /**
     * Length of a stored voice note.
     *
     * @param stored_file $file Voice note.
     * @return int|null Whole seconds, rounded up; null when the container does not say.
     */
    public static function get_duration(stored_file $file): ?int {
        if ($file->get_filesize() > self::MAX_PARSE_BYTES) {
            return null;
        }
        $seconds = self::measure($file->get_content());
        return $seconds === null ? null : (int)ceil($seconds);
    }

    /**
     * Length of audio data.
     *
     * @param string $data Complete file content.
     * @return float|null Seconds; null when unknown.
     */
    public static function measure(string $data): ?float {
        $seconds = null;
        switch (self::detect_format($data)) {
            case 'wav':
                $seconds = self::wav_duration($data);
                break;
            case 'ogg':
                $seconds = self::ogg_duration($data);
                break;
            case 'webm':
                $seconds = self::webm_duration($data);
                break;
            case 'mp4':
                $seconds = self::mp4_duration($data);
                break;
            case 'mp3':
                $seconds = self::mp3_duration($data);
                break;
        }
        return $seconds !== null && $seconds >= 0 && is_finite($seconds) ? $seconds : null;
    }

    /**
     * Checks the voice notes of one grade and removes the ones that break the rules.
     *
     * @param context $context Assignment module context.
     * @param int $gradeid assign_grades.id, the file item id.
     * @param int $reported Length the recorder reported, in seconds.
     * @param int $maxduration Longest allowed voice note in seconds.
     * @param string[] $known Content hashes of recordings that were accepted earlier. They stay as they are.
     * @return stdClass duration (seconds of the kept voice note, 0 when none) and rejected (file name => REJECT_* reason).
     */
    public static function process_area(
        context $context,
        int $gradeid,
        int $reported,
        int $maxduration,
        array $known = []
    ): stdClass {
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'assignfeedback_quickclip', 'quickclip_audio', $gradeid, 'id', false);

        $result = (object)['duration' => 0, 'rejected' => []];
        foreach ($files as $file) {
            if (in_array($file->get_contenthash(), $known, true)) {
                // A shorter limit counts for new recordings only.
                $result->duration = self::get_duration($file) ?? max(0, $reported);
                continue;
            }
            if (!self::is_valid($file)) {
                $result->rejected[$file->get_filename()] = self::REJECT_TYPE;
                $file->delete();
                continue;
            }
            $measured = self::get_duration($file);
            if ($measured !== null && $measured > $maxduration + self::TOLERANCE) {
                $result->rejected[$file->get_filename()] = self::REJECT_LENGTH;
                $file->delete();
                continue;
            }
            $result->duration = min($measured ?? max(0, $reported), $maxduration);
        }
        return $result;
    }

    /**
     * First bytes of a stored file.
     *
     * @param stored_file $file File.
     * @return string
     */
    protected static function read_header(stored_file $file): string {
        $handle = $file->get_content_file_handle();
        if (!$handle) {
            return '';
        }
        $header = (string)fread($handle, 16);
        fclose($handle);
        return $header;
    }

    /**
     * Length of a RIFF WAVE file from its fmt and data chunks.
     *
     * @param string $data File content.
     * @return float|null
     */
    protected static function wav_duration(string $data): ?float {
        $byterate = 0;
        $datasize = null;
        $length = strlen($data);
        $pos = 12;
        while ($pos + 8 <= $length) {
            $id = substr($data, $pos, 4);
            $size = unpack('V', $data, $pos + 4)[1];
            if ($id === 'fmt ' && $pos + 20 <= $length) {
                $byterate = unpack('V', $data, $pos + 16)[1];
            } else if ($id === 'data') {
                $datasize = min($size, $length - $pos - 8);
                break;
            }
            $pos += 8 + $size + ($size % 2);
        }
        return $byterate > 0 && $datasize !== null ? $datasize / $byterate : null;
    }

    /**
     * Length of an Ogg Opus or Ogg Vorbis file from the last granule position.
     *
     * @param string $data File content.
     * @return float|null
     */
    protected static function ogg_duration(string $data): ?float {
        $rate = 0;
        $preskip = 0;
        if (($pos = strpos($data, 'OpusHead')) !== false && strlen($data) >= $pos + 12) {
            $rate = 48000;
            $preskip = unpack('v', $data, $pos + 10)[1];
        } else if (($pos = strpos($data, "\x01vorbis")) !== false && strlen($data) >= $pos + 16) {
            $rate = unpack('V', $data, $pos + 12)[1];
        }

        $last = strrpos($data, 'OggS');
        if ($rate <= 0 || $last === false || strlen($data) < $last + 14) {
            return null;
        }
        $granule = unpack('P', $data, $last + 6)[1];
        return $granule > $preskip ? ($granule - $preskip) / $rate : null;
    }

    /**
     * Length of a WebM or Matroska file from the Duration element of its segment information.
     *
     * @param string $data File content.
     * @return float|null Null for live recordings, which carry no Duration element.
     */
    protected static function webm_duration(string $data): ?float {
        $pos = strpos(substr($data, 0, 65536), "\x15\x49\xA9\x66");
        if ($pos === false) {
            return null;
        }
        [$size, $width] = self::read_vint($data, $pos + 4);
        $start = $pos + 4 + $width;
        $end = min(strlen($data), $start + ($size ?? 0));

        $scale = 1000000;
        $duration = null;
        $cursor = $start;
        while ($cursor < $end) {
            [$id, $idwidth] = self::read_element_id($data, $cursor);
            [$length, $lengthwidth] = self::read_vint($data, $cursor + $idwidth);
            if ($id === null || $length === null) {
                return null;
            }
            // Numbers have up to 8 bytes. A prepared file can announce megabytes.
            $value = $length <= 8 ? substr($data, $cursor + $idwidth + $lengthwidth, $length) : '';
            if ($id === 0x2AD7B1) {
                $scale = self::read_uint_be($value);
            } else if ($id === 0x4489) {
                $duration = self::read_float_be($value);
            }
            $cursor += $idwidth + $lengthwidth + $length;
        }
        return $duration !== null && $scale > 0 ? $duration * $scale / 1e9 : null;
    }

    /**
     * Length of an MP4 or M4A file from its movie header box.
     *
     * @param string $data File content.
     * @return float|null
     */
    protected static function mp4_duration(string $data): ?float {
        $pos = strpos($data, 'mvhd');
        if ($pos === false || strlen($data) < $pos + 36) {
            return null;
        }
        if (ord($data[$pos + 4]) === 1) {
            $timescale = unpack('N', $data, $pos + 24)[1];
            $duration = unpack('J', $data, $pos + 28)[1];
        } else {
            $timescale = unpack('N', $data, $pos + 16)[1];
            $duration = unpack('N', $data, $pos + 20)[1];
        }
        return $timescale > 0 ? $duration / $timescale : null;
    }

    /**
     * Length of an MP3 file from its Xing or Info frame count, or from the bitrate of its first frame.
     *
     * @param string $data File content.
     * @return float|null
     */
    protected static function mp3_duration(string $data): ?float {
        $offset = 0;
        if (strncmp($data, 'ID3', 3) === 0 && strlen($data) >= 10) {
            $bytes = array_map('ord', str_split(substr($data, 6, 4)));
            $offset = 10 + (($bytes[0] << 21) | ($bytes[1] << 14) | ($bytes[2] << 7) | $bytes[3]);
        }
        $frame = self::read_mp3_frame($data, $offset);
        if ($frame === null) {
            return null;
        }

        $xing = strpos(substr($data, $offset, 64), 'Xing') ?: strpos(substr($data, $offset, 64), 'Info');
        if ($xing !== false && strlen($data) >= $offset + $xing + 12) {
            $flags = unpack('N', $data, $offset + $xing + 4)[1];
            if ($flags & 1) {
                $frames = unpack('N', $data, $offset + $xing + 8)[1];
                return $frames * $frame['samples'] / $frame['rate'];
            }
        }
        return (strlen($data) - $offset) * 8 / $frame['bitrate'];
    }

    /**
     * Decodes the header of the MPEG audio frame at an offset.
     *
     * @param string $data File content.
     * @param int $offset Offset of the frame.
     * @return array|null bitrate (bits per second), rate (samples per second) and samples (per frame).
     */
    protected static function read_mp3_frame(string $data, int $offset): ?array {
        if (strlen($data) < $offset + 4) {
            return null;
        }
        $header = unpack('N', $data, $offset)[1];
        if (($header & 0xFFE00000) !== 0xFFE00000) {
            return null;
        }
        $version = ($header >> 19) & 3;
        $layer = ($header >> 17) & 3;
        $bitrateindex = ($header >> 12) & 15;
        $rateindex = ($header >> 10) & 3;
        if ($layer !== 1 || $version === 1 || $rateindex === 3 || $bitrateindex === 0 || $bitrateindex === 15) {
            return null;
        }

        $mpeg1 = $version === 3;
        $bitrates = $mpeg1
            ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
            : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        $rates = [44100, 48000, 32000];
        $divisor = [0 => 4, 2 => 2, 3 => 1][$version];

        return [
            'bitrate' => $bitrates[$bitrateindex] * 1000,
            'rate' => intdiv($rates[$rateindex], $divisor),
            'samples' => $mpeg1 ? 1152 : 576,
        ];
    }

    /**
     * Reads an EBML element id, keeping its length marker.
     *
     * @param string $data Content.
     * @param int $pos Offset.
     * @return array [id or null, width in bytes]
     */
    protected static function read_element_id(string $data, int $pos): array {
        if ($pos >= strlen($data)) {
            return [null, 1];
        }
        $first = ord($data[$pos]);
        $width = 1;
        while ($width <= 4 && !($first & (0x80 >> ($width - 1)))) {
            $width++;
        }
        if ($width > 4 || $pos + $width > strlen($data)) {
            return [null, 1];
        }
        return [self::read_uint_be(substr($data, $pos, $width)), $width];
    }

    /**
     * Reads an EBML variable length integer.
     *
     * @param string $data Content.
     * @param int $pos Offset.
     * @return array [value or null when unknown or truncated, width in bytes]
     */
    protected static function read_vint(string $data, int $pos): array {
        if ($pos >= strlen($data)) {
            return [null, 1];
        }
        $first = ord($data[$pos]);
        $width = 1;
        while ($width <= 8 && !($first & (0x80 >> ($width - 1)))) {
            $width++;
        }
        if ($width > 8 || $pos + $width > strlen($data)) {
            return [null, 1];
        }
        $value = $first & (0xFF >> $width);
        $allones = $value === (0xFF >> $width);
        for ($i = 1; $i < $width; $i++) {
            $byte = ord($data[$pos + $i]);
            $allones = $allones && $byte === 0xFF;
            $value = ($value << 8) | $byte;
        }
        return [$allones ? null : $value, $width];
    }

    /**
     * Reads a big-endian unsigned integer of up to eight bytes.
     *
     * @param string $bytes Raw bytes.
     * @return int
     */
    protected static function read_uint_be(string $bytes): int {
        $value = 0;
        foreach (str_split($bytes) as $byte) {
            $value = ($value << 8) | ord($byte);
        }
        return $value;
    }

    /**
     * Reads a big-endian IEEE float of four or eight bytes.
     *
     * @param string $bytes Raw bytes.
     * @return float|null
     */
    protected static function read_float_be(string $bytes): ?float {
        if (strlen($bytes) === 4) {
            return unpack('G', $bytes)[1];
        }
        if (strlen($bytes) === 8) {
            return unpack('E', $bytes)[1];
        }
        return null;
    }
}
