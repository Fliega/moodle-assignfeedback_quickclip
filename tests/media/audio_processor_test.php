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

#[\PHPUnit\Framework\Attributes\CoversClass(audio_processor::class)]
/**
 * Tests for voice note checks.
 *
 * Audio samples are built in memory, so the tests carry no binary fixtures.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\media\audio_processor
 */
final class audio_processor_test extends \advanced_testcase {
    /**
     * Builds a silent 8 kHz mono 16-bit WAV file.
     *
     * @param float $seconds Length.
     * @return string
     */
    protected static function wav(float $seconds): string {
        $samples = str_repeat("\0\0", (int)round(8000 * $seconds));
        $fmt = 'fmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16);
        $data = 'data' . pack('V', strlen($samples)) . $samples;
        return 'RIFF' . pack('V', 4 + strlen($fmt) + strlen($data)) . 'WAVE' . $fmt . $data;
    }

    /**
     * Builds an Ogg page.
     *
     * @param string $payload Page payload, at most 255 bytes.
     * @param int $granule Granule position.
     * @return string
     */
    protected static function ogg_page(string $payload, int $granule): string {
        return 'OggS' . "\0\0" . pack('P', $granule) . pack('VVV', 1, 0, 0) . chr(1) . chr(strlen($payload)) . $payload;
    }

    /**
     * Builds an Ogg Opus stream with a given length.
     *
     * @param float $seconds Length.
     * @return string
     */
    protected static function opus(float $seconds): string {
        $head = 'OpusHead' . chr(1) . chr(1) . pack('v', 312) . pack('V', 48000) . pack('v', 0) . chr(0);
        return self::ogg_page($head, 0) . self::ogg_page('OpusTags', 0)
            . self::ogg_page(str_repeat("\0", 40), 312 + (int)round(48000 * $seconds));
    }

    /**
     * Builds a WebM header with an Info element.
     *
     * @param float|null $seconds Length, or null for a live recording without Duration.
     * @return string
     */
    protected static function webm(?float $seconds): string {
        $children = "\x2A\xD7\xB1\x83" . "\x0F\x42\x40";
        if ($seconds !== null) {
            $children .= "\x44\x89\x88" . pack('E', $seconds * 1000);
        }
        $info = "\x15\x49\xA9\x66" . chr(0x80 | strlen($children)) . $children;
        $ebml = "\x1A\x45\xDF\xA3\x84" . "\x42\x82\x84" . 'webm';
        return $ebml . "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . $info . str_repeat("\0", 32);
    }

    /**
     * Builds an M4A header with a version 0 movie header box.
     *
     * @param int $timescale Units per second.
     * @param int $duration Length in units.
     * @return string
     */
    protected static function m4a(int $timescale, int $duration): string {
        $ftyp = pack('N', 20) . 'ftypM4A ' . pack('N', 0) . 'isom';
        $mvhd = pack('N', 108) . 'mvhd' . pack('NNNNN', 0, 0, 0, $timescale, $duration) . str_repeat("\0", 80);
        return $ftyp . pack('N', 8 + strlen($mvhd)) . 'moov' . $mvhd;
    }

    /**
     * Builds a constant bitrate MP3 stream: MPEG-1 Layer III, 128 kbps, 44.1 kHz.
     *
     * @param int $bytes Size of the audio data.
     * @return string
     */
    protected static function mp3(int $bytes): string {
        $id3 = 'ID3' . "\x03\x00\x00" . "\x00\x00\x00\x0A" . str_repeat("\0", 10);
        return $id3 . "\xFF\xFB\x90\x64" . str_repeat("\0", $bytes - 4);
    }

    /**
     * Containers are recognised from their first bytes only.
     *
     * @return void
     */
    public function test_detect_format(): void {
        $this->assertSame('wav', audio_processor::detect_format(self::wav(0.1)));
        $this->assertSame('ogg', audio_processor::detect_format(self::opus(1)));
        $this->assertSame('webm', audio_processor::detect_format(self::webm(1)));
        $this->assertSame('mp4', audio_processor::detect_format(self::m4a(1000, 1000)));
        $this->assertSame('mp3', audio_processor::detect_format(self::mp3(100)));
        $this->assertNull(audio_processor::detect_format('%PDF-1.7 a document'));
        $this->assertNull(audio_processor::detect_format('short'));
    }

    /**
     * Lengths are read from every supported container.
     *
     * @return void
     */
    public function test_measure(): void {
        $this->assertEqualsWithDelta(2.5, audio_processor::measure(self::wav(2.5)), 0.001);
        $this->assertEqualsWithDelta(42.0, audio_processor::measure(self::opus(42)), 0.001);
        $this->assertEqualsWithDelta(61.25, audio_processor::measure(self::webm(61.25)), 0.001);
        $this->assertNull(audio_processor::measure(self::webm(null)));
        $this->assertEqualsWithDelta(30.0, audio_processor::measure(self::m4a(44100, 44100 * 30)), 0.001);
        // 128 kbps is 16000 bytes per second; the ID3 tag is skipped.
        $this->assertEqualsWithDelta(3.0, audio_processor::measure(self::mp3(48000)), 0.001);
        $this->assertNull(audio_processor::measure('not audio at all'));
    }

    /**
     * Files that are not audio or run too long are removed; the rest are measured.
     *
     * @return void
     */
    public function test_process_area(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($module->cmid);
        $fs = get_file_storage();
        $record = [
            'contextid' => $context->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => 7,
            'filepath' => '/',
        ];

        $fs->create_file_from_string($record + ['filename' => 'note.wav'], self::wav(12));
        $result = audio_processor::process_area($context, 7, 99, 90);
        $this->assertSame(12, $result->duration);
        $this->assertSame([], $result->rejected);

        $fs->delete_area_files($context->id, 'assignfeedback_quickclip', 'quickclip_audio', 7);
        $fs->create_file_from_string($record + ['filename' => 'long.wav'], self::wav(95));
        $fs->create_file_from_string($record + ['filename' => 'fake.webm'], '%PDF-1.7 renamed document');
        $result = audio_processor::process_area($context, 7, 10, 90);
        $this->assertSame(0, $result->duration);
        $this->assertEquals(['fake.webm' => 'type', 'long.wav' => 'length'], $result->rejected);
        $this->assertTrue($fs->is_area_empty($context->id, 'assignfeedback_quickclip', 'quickclip_audio', 7));

        $fs->create_file_from_string($record + ['filename' => 'live.webm'], self::webm(null));
        $result = audio_processor::process_area($context, 7, 120, 90);
        $this->assertSame(90, $result->duration);
        $this->assertSame([], $result->rejected);
    }

    /**
     * Files that were cut off or prepared on purpose are measured without a warning and without using much memory.
     *
     * @return void
     */
    public function test_measure_damaged_files(): void {
        // The transfer of a WAV file ended within the description of its format.
        $wav = self::wav(1);
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        foreach (range(12, 60) as $length) {
            audio_processor::measure(substr($wav, 0, $length));
        }
        restore_error_handler();
        $this->assertSame([], $warnings);

        // A WebM file whose time scale claims to be 24 MB long.
        $size = 24 * 1024 * 1024;
        $scale = "\x2A\xD7\xB1" . pack('N', 0x10000000 | $size) . str_repeat("\x01", $size);
        $info = "\x15\x49\xA9\x66" . pack('N', 0x10000000 | strlen($scale)) . $scale;
        $webm = "\x1A\x45\xDF\xA3\x84" . "\x42\x82\x84" . 'webm' . "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . $info;
        if (!function_exists('memory_reset_peak_usage')) {
            // PHP 8.1 cannot tell how much memory this call alone needed.
            $this->assertNull(audio_processor::measure($webm));
            return;
        }
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertNull(audio_processor::measure($webm));
        $this->assertLessThan(8 * $size, memory_get_peak_usage() - $before);
    }
}
