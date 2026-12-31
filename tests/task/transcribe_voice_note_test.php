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

namespace assignfeedback_quickclip\task;

use assignfeedback_quickclip\media\transcriber;
use context_module;
use core\http_client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(transcribe_voice_note::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(transcriber::class)]
/**
 * Tests for drafting voice note transcripts.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\task\transcribe_voice_note
 * @covers     \assignfeedback_quickclip\media\transcriber
 */
final class transcribe_voice_note_test extends \advanced_testcase {
    /** @var context_module Assignment context. */
    protected $context;

    /** @var \stdClass Grade record. */
    protected $grade;

    /** @var \stored_file Voice note. */
    protected $file;

    /** @var array Requests sent to the mock service. */
    protected $history = [];

    /**
     * Creates a graded submission with a voice note and an empty transcript.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        set_config('allowvoice', 1, 'assignfeedback_quickclip');
        set_config('transcription', 'whisper', 'assignfeedback_quickclip');
        set_config('whisperendpoint', 'https://whisper.example.edu/v1/', 'assignfeedback_quickclip');
        set_config('whisperapikey', 'secret', 'assignfeedback_quickclip');

        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['lang' => 'de']);
        $module = $dg->create_module('assign', ['course' => $course->id, 'assignfeedback_quickclip_enabled' => 1]);
        $cm = get_coursemodule_from_instance('assign', $module->id);
        $this->context = context_module::instance($cm->id);
        $assign = new \assign($this->context, $cm, $course);
        $student = $dg->create_and_enrol($course, 'student');
        $this->grade = $assign->get_user_grade((int)$student->id, true);

        $DB->insert_record('assignfeedback_quickclip_grade', (object)[
            'assignment' => $module->id,
            'grade' => $this->grade->id,
            'renderedhtml' => '',
            'renderedformat' => FORMAT_HTML,
            'snippetsjson' => '[]',
            'transcript' => '',
            'audioduration' => 12,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->file = get_file_storage()->create_file_from_string([
            'contextid' => $this->context->id,
            'component' => 'assignfeedback_quickclip',
            'filearea' => 'quickclip_audio',
            'itemid' => $this->grade->id,
            'filepath' => '/',
            'filename' => 'note.webm',
        ], 'voice note');
    }

    /**
     * Task with a mock transcription service.
     *
     * @param Response|callable|\Throwable $response Response of the service, a function that makes one, or an error.
     * @return transcribe_voice_note
     */
    protected function make_task($response): transcribe_voice_note {
        $mock = new MockHandler([$response]);
        $client = new http_client(['mock' => $mock]);
        $client->getConfig('handler')->push(Middleware::history($this->history));

        $task = transcribe_voice_note::create($this->context, (int)$this->grade->id, $this->file->get_contenthash());
        $task->set_transcriber(new transcriber($client));
        return $task;
    }

    /**
     * The transcript is stored and the request carries file, model, language and key.
     *
     * @return void
     */
    public function test_execute(): void {
        global $DB;

        $task = $this->make_task(new Response(200, [], json_encode(['text' => ' Gute Gliederung, aber die Quellen fehlen. '])));
        $sink = $this->redirectEvents();
        $this->expectOutputRegex('/Transcript drafted/');
        $task->execute();

        $this->assertSame(
            'Gute Gliederung, aber die Quellen fehlen.',
            $DB->get_field('assignfeedback_quickclip_grade', 'transcript', ['grade' => $this->grade->id])
        );
        $this->assertEquals(
            1,
            $DB->get_field('assignfeedback_quickclip_grade', 'transcriptdraft', ['grade' => $this->grade->id])
        );
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\assignfeedback_quickclip\event\transcript_drafted::class, $events[0]);
        $this->assertEquals(0, $events[0]->anonymous);

        $request = $this->history[0]['request'];
        $this->assertSame('https://whisper.example.edu/v1/audio/transcriptions', (string)$request->getUri());
        $this->assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
        $body = (string)$request->getBody();
        $this->assertStringContainsString('voice note', $body);
        $this->assertStringContainsString('whisper-1', $body);
        $this->assertMatchesRegularExpression('/name="language".*?\r\n\r\nde\r\n/s', $body);
    }

    /**
     * The log entry does not link the student to the feedback while the assignment is marked anonymously.
     *
     * @return void
     */
    public function test_execute_anonymous(): void {
        global $DB;

        $DB->set_field('assign', 'blindmarking', 1, ['id' => $this->grade->assignment]);
        $task = $this->make_task(new Response(200, [], json_encode(['text' => 'Gute Gliederung.'])));
        $sink = $this->redirectEvents();
        $this->expectOutputRegex('/Transcript drafted/');
        $task->execute();

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertEquals(1, $events[0]->anonymous);
    }

    /**
     * A transcript typed by the grader is never replaced.
     *
     * @return void
     */
    public function test_keeps_grader_transcript(): void {
        global $DB;

        $DB->set_field('assignfeedback_quickclip_grade', 'transcript', 'Typed by the grader.', ['grade' => $this->grade->id]);
        $task = $this->make_task(new Response(200, [], json_encode(['text' => 'Drafted.'])));
        $this->expectOutputRegex('/already has a transcript/');
        $task->execute();

        $this->assertSame(
            'Typed by the grader.',
            $DB->get_field('assignfeedback_quickclip_grade', 'transcript', ['grade' => $this->grade->id])
        );
        $this->assertCount(0, $this->history);
    }

    /**
     * A replaced voice note is not transcribed by the task queued for the old one.
     *
     * @return void
     */
    public function test_skips_replaced_note(): void {
        $task = $this->make_task(new Response(200, [], json_encode(['text' => 'Drafted.'])));
        $this->file->delete();
        $this->expectOutputRegex('/replaced or removed/');
        $task->execute();
        $this->assertCount(0, $this->history);
    }

    /**
     * A failed request throws so the task is retried.
     *
     * @return void
     */
    public function test_failed_request(): void {
        $task = $this->make_task(new Response(500, [], 'error'));
        $this->expectException(\moodle_exception::class);
        $task->execute();
    }

    /**
     * Saving feedback queues one task only while transcription is on and the transcript is empty.
     *
     * @return void
     */
    public function test_queue_if_needed(): void {
        $this->assertTrue(transcribe_voice_note::queue_if_needed($this->context, (int)$this->grade->id));
        $this->assertTrue(transcribe_voice_note::queue_if_needed($this->context, (int)$this->grade->id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(transcribe_voice_note::class));

        set_config('transcription', 'none', 'assignfeedback_quickclip');
        $this->assertFalse(transcribe_voice_note::queue_if_needed($this->context, (int)$this->grade->id));
    }

    /**
     * Endpoint and language helpers.
     *
     * @return void
     */
    public function test_helpers(): void {
        $this->assertSame('https://whisper.example.edu/v1/audio/transcriptions', transcriber::get_endpoint());
        set_config('whisperendpoint', 'http://10.0.0.5:8000/v1/audio/transcriptions', 'assignfeedback_quickclip');
        $this->assertSame('http://10.0.0.5:8000/v1/audio/transcriptions', transcriber::get_endpoint());
        set_config('whisperendpoint', 'ftp://example.edu', 'assignfeedback_quickclip');
        $this->assertSame('', transcriber::get_endpoint());
        $this->assertFalse(transcriber::is_enabled());

        $this->assertSame('de', transcriber::clean_language('de_kids'));
        $this->assertSame('', transcriber::clean_language(''));
    }

    /**
     * Answers of a service that cannot be used.
     *
     * @return array[]
     */
    public static function unusable_answer_provider(): array {
        $request = new Request('POST', 'https://whisper.example.edu/v1/audio/transcriptions');
        return [
            'connection refused' => [new ConnectException('cURL error 7: Failed to connect', $request)],
            'no answer in time' => [new ConnectException('cURL error 28: Operation timed out', $request)],
            'login page of a proxy' => [new Response(200, ['Content-Type' => 'text/html'], '<html><title>Sign in</title></html>')],
            'empty body' => [new Response(200, [], '')],
            'error with status 200' => [new Response(200, [], '{"error":{"message":"model not found"}}')],
            'text is a list' => [new Response(200, [], '{"text":["Good","work"]}')],
            'text is null' => [new Response(200, [], '{"text":null}')],
            'wrong key' => [new Response(401, [], '{"error":"invalid key"}')],
            'too many requests' => [new Response(429, [], '{"text":"Slow down"}')],
        ];
    }

    /**
     * The task fails and is repeated later. No answer reaches the student, and the key is not written to the log.
     *
     * @dataProvider unusable_answer_provider
     * @param Response|\Throwable $answer Answer of the service.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_answer_provider')]
    public function test_unusable_answers($answer): void {
        global $DB;

        $before = $DB->get_record('assignfeedback_quickclip_grade', ['grade' => $this->grade->id]);
        try {
            $this->make_task($answer)->execute();
            $this->fail('The answer was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('errortranscriptionrequest', $e->errorcode);
            $this->assertStringNotContainsString('secret', $e->getMessage() . $e->debuginfo);
        }
        $this->assertEquals($before, $DB->get_record('assignfeedback_quickclip_grade', ['grade' => $this->grade->id]));
    }

    /**
     * Strange texts are cleaned, cut to the limit, and shown as text.
     *
     * @return void
     */
    public function test_strange_texts(): void {
        global $DB;

        $this->expectOutputRegex('/Transcript drafted.*No speech found/s');
        $long = str_repeat("Pr\u{FC}fung ", 5000);
        $this->make_task(new Response(200, [], json_encode(['text' => $long])))->execute();
        $where = ['grade' => $this->grade->id];
        $stored = $DB->get_field('assignfeedback_quickclip_grade', 'transcript', $where);
        $this->assertSame(\assign_feedback_quickclip::MAX_TRANSCRIPT, \core_text::strlen($stored));
        $this->assertStringStartsWith("Pr\u{FC}fung", $stored);

        $DB->set_field('assignfeedback_quickclip_grade', 'transcript', '', $where);
        $this->make_task(new Response(200, [], json_encode(['text' => " \n "])))->execute();
        $this->assertSame('', (string)$DB->get_field('assignfeedback_quickclip_grade', 'transcript', $where));

        $this->make_task(new Response(200, [], json_encode(['text' => 'With p<0.05 & <b>n</b> = 12'])))->execute();
        $this->assertSame(
            'With p<0.05 & <b>n</b> = 12',
            $DB->get_field('assignfeedback_quickclip_grade', 'transcript', $where)
        );
    }

    /**
     * The text a grader types while the service is working wins.
     *
     * @return void
     */
    public function test_grader_types_meanwhile(): void {
        global $DB;

        $where = ['grade' => $this->grade->id];
        $task = $this->make_task(static function () use ($DB, $where): Response {
            $DB->set_field('assignfeedback_quickclip_grade', 'transcript', 'My own words.', $where);
            return new Response(200, [], json_encode(['text' => 'Machine words.']));
        });
        $this->expectOutputRegex('/in the meantime/');
        $task->execute();
        $row = $DB->get_record('assignfeedback_quickclip_grade', $where);
        $this->assertSame('My own words.', $row->transcript);
        $this->assertEquals(0, $row->transcriptdraft);
    }

    /**
     * The recording of an assignment that was deleted after the task was queued is not sent anywhere.
     *
     * @return void
     */
    public function test_deleted_assignment(): void {
        $task = $this->make_task(new Response(200, [], json_encode(['text' => 'Too late.'])));
        $this->setAdminUser();
        delete_course($this->context->get_course_context()->instanceid, false);
        $this->expectOutputRegex('/no longer exists/');
        $task->execute();
        $this->assertCount(0, $this->history);
    }

    /**
     * Switched off by the administrator, the service gets no recording that is still in the queue.
     *
     * @return void
     */
    public function test_switched_off_meanwhile(): void {
        $task = $this->make_task(new Response(200, [], json_encode(['text' => 'Too late.'])));
        set_config('transcription', 'none', 'assignfeedback_quickclip');
        $this->expectOutputRegex('/transcription is off/');
        $task->execute();
        $this->assertCount(0, $this->history);
    }
}
