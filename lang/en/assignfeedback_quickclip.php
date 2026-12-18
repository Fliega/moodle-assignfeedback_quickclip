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
 * English language strings for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowclips'] = 'Allow screen clips';
$string['allowclips_help'] = 'What this means: graders can capture a browser tab or window, mark it up with arrows and boxes, and attach the image to their feedback. Teachers can still switch it off per assignment.';
$string['allowdeltas'] = 'Allow point adjustments from snippets';
$string['allowdeltas_help'] = 'What this means: snippets can carry a suggested point change, for example -2 or +1.5. When an assignment turns this on, inserting such a snippet adjusts the grade field. Graders can always change the grade afterwards.';
$string['allowvoice'] = 'Allow voice notes';
$string['allowvoice_help'] = 'What this means: graders can record a short spoken comment in the browser. Nothing is installed and no external service is used. Teachers can still switch it off per assignment.';
$string['analytics'] = 'Class insights';
$string['analytics_help'] = 'What this means: QuickClip counts which snippets are used in each assignment and shows the most frequent issues to graders with the "View class insights" capability. Students do not see these counts.';
$string['categorycritical'] = 'Critical error';
$string['categoryimprove'] = 'Needs work';
$string['categoryresource'] = 'Resource';
$string['categorystrength'] = 'Strength';
$string['clipsheading'] = 'Screen clips';
$string['clipsheading_desc'] = 'Annotated screenshots that graders attach to their feedback.';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, QuickClip feedback is enabled for all new assignments.';
$string['destination'] = 'Insert snippets into';
$string['destination_help'] = 'What this means: "QuickClip feedback card" keeps snippets, voice notes and screen clips together in one card on the student\'s assignment page. "Feedback comments" adds snippet text to the standard feedback comments instead, which suits courses that already rely on that field.';
$string['destinationcard'] = 'QuickClip feedback card';
$string['destinationcomments'] = 'Feedback comments';
$string['enableclips'] = 'Screen clips';
$string['enableclips_help'] = 'Lets graders attach annotated screenshots to their feedback in this assignment.';
$string['enabled'] = 'QuickClip';
$string['enabled_help'] = 'If enabled, graders get a library of reusable feedback snippets, voice notes and screen clips while grading.';
$string['enabledeltas'] = 'Point adjustments from snippets';
$string['enabledeltas_help'] = 'When a snippet has a suggested point change, inserting it adjusts the grade in this assignment. Leave this off to use snippets for comments only.';
$string['enablevoice'] = 'Voice notes';
$string['enablevoice_help'] = 'Lets graders record a short voice note for each submission in this assignment.';
$string['feedbacknote'] = 'QuickClip note';
$string['feedbacknote_help'] = 'The written part of the QuickClip feedback. Snippets you insert land here with the student\'s name and grade already filled in, and you can edit the text freely before saving.';
$string['maxclips'] = 'Screen clips per submission';
$string['maxclips_help'] = 'The largest number of screen clips a grader can attach to one submission.';
$string['maxduration'] = 'Longest voice note';
$string['maxduration_help'] = 'What happens if I change this: recording stops automatically at this length. Shorter notes keep storage use low and are quicker for students to listen to. Notes already saved are not changed.';
$string['pluginname'] = 'QuickClip Snippets & Voice';
$string['quickclip:managecategorysnippets'] = 'Manage department snippet templates';
$string['quickclip:manageownsnippets'] = 'Manage own QuickClip snippets';
$string['quickclip:managesharedsnippets'] = 'Manage course and assignment QuickClip snippets';
$string['quickclip:viewanalytics'] = 'View QuickClip class insights';
$string['screenclipalt'] = 'Screen clip {$a}';
$string['screenclips'] = 'Screen clips';
$string['screenclips_help'] = 'Annotated screenshots shown to the student with the feedback. PNG, JPEG and WebP images are accepted.';
$string['summaryclip'] = '1 screen clip';
$string['summaryclips'] = '{$a} screen clips';
$string['summarynote'] = '1 feedback note';
$string['summarynotes'] = '{$a} feedback notes';
$string['summaryvoice'] = '1 voice clip ({$a})';
$string['transcript'] = 'Transcript';
$string['transcription'] = 'Voice note transcripts';
$string['transcription_help'] = 'What this means: with "Moodle AI" a text transcript is drafted for each voice note through the AI provider configured on this site, and the grader can edit it before releasing. Transcripts make voice feedback accessible to students who are deaf or hard of hearing. With "Off" graders can still type a transcript by hand.';
$string['transcriptioncoreai'] = 'Moodle AI';
$string['transcriptionnone'] = 'Off';
$string['voiceheading'] = 'Voice notes';
$string['voiceheading_desc'] = 'Spoken feedback recorded in the browser while grading.';
$string['voicenote'] = 'Voice note';
$string['voicenote_help'] = 'A short spoken comment for the student. Students can play it back at different speeds and read the transcript underneath.';
