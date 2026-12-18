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

/**
 * Site administration settings for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$settings->add(new admin_setting_configcheckbox(
    'assignfeedback_quickclip/default',
    new lang_string('default', 'assignfeedback_quickclip'),
    new lang_string('default_help', 'assignfeedback_quickclip'),
    0
));

$settings->add(new admin_setting_configselect(
    'assignfeedback_quickclip/destination',
    new lang_string('destination', 'assignfeedback_quickclip'),
    new lang_string('destination_help', 'assignfeedback_quickclip'),
    'card',
    [
        'card' => new lang_string('destinationcard', 'assignfeedback_quickclip'),
        'comments' => new lang_string('destinationcomments', 'assignfeedback_quickclip'),
    ]
));

$settings->add(new admin_setting_configcheckbox(
    'assignfeedback_quickclip/allowdeltas',
    new lang_string('allowdeltas', 'assignfeedback_quickclip'),
    new lang_string('allowdeltas_help', 'assignfeedback_quickclip'),
    0
));

$settings->add(new admin_setting_configcheckbox(
    'assignfeedback_quickclip/analytics',
    new lang_string('analytics', 'assignfeedback_quickclip'),
    new lang_string('analytics_help', 'assignfeedback_quickclip'),
    1
));

$settings->add(new admin_setting_heading(
    'assignfeedback_quickclip/voiceheading',
    new lang_string('voiceheading', 'assignfeedback_quickclip'),
    new lang_string('voiceheading_desc', 'assignfeedback_quickclip')
));

$settings->add(new admin_setting_configcheckbox(
    'assignfeedback_quickclip/allowvoice',
    new lang_string('allowvoice', 'assignfeedback_quickclip'),
    new lang_string('allowvoice_help', 'assignfeedback_quickclip'),
    1
));

$durations = [];
foreach ([30, 60, 90, 120, 180, 300] as $seconds) {
    $durations[$seconds] = format_time($seconds);
}
$settings->add(new admin_setting_configselect(
    'assignfeedback_quickclip/maxduration',
    new lang_string('maxduration', 'assignfeedback_quickclip'),
    new lang_string('maxduration_help', 'assignfeedback_quickclip'),
    90,
    $durations
));
$settings->hide_if('assignfeedback_quickclip/maxduration', 'assignfeedback_quickclip/allowvoice');

$settings->add(new admin_setting_configselect(
    'assignfeedback_quickclip/transcription',
    new lang_string('transcription', 'assignfeedback_quickclip'),
    new lang_string('transcription_help', 'assignfeedback_quickclip'),
    'none',
    [
        'none' => new lang_string('transcriptionnone', 'assignfeedback_quickclip'),
        'whisper' => new lang_string('transcriptionwhisper', 'assignfeedback_quickclip'),
    ]
));
$settings->hide_if('assignfeedback_quickclip/transcription', 'assignfeedback_quickclip/allowvoice');

$settings->add(new admin_setting_configtext(
    'assignfeedback_quickclip/whisperendpoint',
    new lang_string('whisperendpoint', 'assignfeedback_quickclip'),
    new lang_string('whisperendpoint_help', 'assignfeedback_quickclip'),
    '',
    PARAM_URL,
    60
));
$settings->hide_if('assignfeedback_quickclip/whisperendpoint', 'assignfeedback_quickclip/transcription', 'neq', 'whisper');

$settings->add(new admin_setting_configpasswordunmask(
    'assignfeedback_quickclip/whisperapikey',
    new lang_string('whisperapikey', 'assignfeedback_quickclip'),
    new lang_string('whisperapikey_help', 'assignfeedback_quickclip'),
    ''
));
$settings->hide_if('assignfeedback_quickclip/whisperapikey', 'assignfeedback_quickclip/transcription', 'neq', 'whisper');

$settings->add(new admin_setting_configtext(
    'assignfeedback_quickclip/whispermodel',
    new lang_string('whispermodel', 'assignfeedback_quickclip'),
    new lang_string('whispermodel_help', 'assignfeedback_quickclip'),
    'whisper-1',
    PARAM_TEXT,
    30
));
$settings->hide_if('assignfeedback_quickclip/whispermodel', 'assignfeedback_quickclip/transcription', 'neq', 'whisper');

$settings->add(new admin_setting_heading(
    'assignfeedback_quickclip/clipsheading',
    new lang_string('clipsheading', 'assignfeedback_quickclip'),
    new lang_string('clipsheading_desc', 'assignfeedback_quickclip')
));

$settings->add(new admin_setting_configcheckbox(
    'assignfeedback_quickclip/allowclips',
    new lang_string('allowclips', 'assignfeedback_quickclip'),
    new lang_string('allowclips_help', 'assignfeedback_quickclip'),
    1
));

$settings->add(new admin_setting_configselect(
    'assignfeedback_quickclip/maxclips',
    new lang_string('maxclips', 'assignfeedback_quickclip'),
    new lang_string('maxclips_help', 'assignfeedback_quickclip'),
    5,
    array_combine(range(1, 10), range(1, 10))
));
$settings->hide_if('assignfeedback_quickclip/maxclips', 'assignfeedback_quickclip/allowclips');
