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

$string['addsnippet'] = 'Add snippet';
$string['allowclips'] = 'Allow screen clips';
$string['allowclips_help'] = 'What this means: graders can capture a browser tab or window, mark it up with arrows and boxes, and attach the image to their feedback. Teachers can still switch it off per assignment.';
$string['allowdeltas'] = 'Allow point adjustments from snippets';
$string['allowdeltas_help'] = 'What this means: snippets can carry a suggested point change, for example -2 or +1.5. When an assignment turns this on, inserting such a snippet adjusts the grade field. Graders can always change the grade afterwards.';
$string['allowvoice'] = 'Allow voice notes';
$string['allowvoice_help'] = 'What this means: graders can record a short spoken comment in the browser. Nothing is installed and no external service is used. Teachers can still switch it off per assignment.';
$string['analytics'] = 'Class insights';
$string['analytics_help'] = 'What this means: QuickClip counts which snippets are used in each assignment and shows the most frequent issues to graders with the "View class insights" capability. Students do not see these counts.';
$string['annotationcanvas'] = 'Screen clip with your callouts. Drag to draw.';
$string['annotationtools'] = 'Callout tools';
$string['announcementai'] = 'Drafted by the site AI provider from the most frequent issues. Read it through before posting.';
$string['announcementclosing'] = 'If anything is unclear, bring your questions to the next session or post them in the course forum.';
$string['announcementcopied'] = 'Announcement copied.';
$string['announcementcopy'] = 'Copy text';
$string['announcementintro'] = 'Thank you for your submissions to {$a}. While grading, a few points came up in many of them. Please read through them before your next task:';
$string['announcementitem'] = '{$a->title} ({$a->share}% of submissions)';
$string['announcementnone'] = 'No common issues have been recorded for {$a} yet.';
$string['announcementpost'] = 'Open course announcements';
$string['announcementsubject'] = 'Common points from the feedback on {$a}';
$string['announcementtemplate'] = 'Drafted from the most frequent issues. Edit it as you like before posting.';
$string['attachclip'] = 'Attach to feedback';
$string['audioremovedlength'] = 'The voice note "{$a->name}" is longer than {$a->max} and was not saved. Record a shorter note and save again.';
$string['audioremovedtype'] = 'The file "{$a}" is not a supported audio recording and was not saved.';
$string['cachedef_snippets'] = 'QuickClip snippets of one library';
$string['capturefailed'] = 'The screen could not be captured. Try again or upload an image instead.';
$string['capturescreen'] = 'Capture screen';
$string['categorycritical'] = 'Critical error';
$string['categoryimprove'] = 'Needs work';
$string['categoryresource'] = 'Resource';
$string['categorystrength'] = 'Strength';
$string['clipattached'] = 'Screen clip attached.';
$string['clipnotimage'] = 'Choose a PNG, JPEG or WebP image.';
$string['clipready'] = 'Screen clip ready. Draw boxes or arrows, then attach it.';
$string['clipsheading'] = 'Screen clips';
$string['clipsheading_desc'] = 'Annotated screenshots that graders attach to their feedback.';
$string['clipslimit'] = 'You can attach up to {$a} screen clips. Remove one first.';
$string['collapsedrawer'] = 'Show or hide QuickClip';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, QuickClip feedback is enabled for all new assignments.';
$string['deletesnippet'] = 'Delete snippet {$a}';
$string['deletesnippetconfirm'] = 'Delete the snippet "{$a}"? Feedback that already uses it keeps its text.';
$string['deletesnippettitle'] = 'Delete snippet';
$string['destination'] = 'Insert snippets into';
$string['destination_help'] = 'What this means: "QuickClip feedback card" keeps snippets, voice notes and screen clips together in one card on the student\'s assignment page. "Feedback comments" adds snippet text to the standard feedback comments instead, which suits courses that already rely on that field.';
$string['destinationcard'] = 'QuickClip feedback card';
$string['destinationcomments'] = 'Feedback comments';
$string['discard'] = 'Discard';
$string['draftannouncement'] = 'Draft class announcement';
$string['dragsnippet'] = 'Drag to change the order';
$string['drawertitle'] = 'QuickClip feedback';
$string['editsnippet'] = 'Edit snippet {$a}';
$string['editsnippettitle'] = 'Edit snippet';
$string['enableclips'] = 'Screen clips';
$string['enableclips_help'] = 'Lets graders attach annotated screenshots to their feedback in this assignment.';
$string['enabled'] = 'QuickClip';
$string['enabled_help'] = 'If enabled, graders get a library of reusable feedback snippets, voice notes and screen clips while grading.';
$string['enabledeltas'] = 'Point adjustments from snippets';
$string['enabledeltas_help'] = 'When a snippet has a suggested point change, inserting it adjusts the grade in this assignment. Leave this off to use snippets for comments only.';
$string['enablevoice'] = 'Voice notes';
$string['enablevoice_help'] = 'Lets graders record a short voice note for each submission in this assignment.';
$string['enlargeclip'] = 'Enlarge screen clip';
$string['errorbody'] = 'Enter the snippet text, up to {$a} characters.';
$string['errorbodyshort'] = 'Enter the snippet text.';
$string['errorbusy'] = 'The snippet library of this assignment is being updated. Try again in a moment.';
$string['errorcategory'] = 'Choose one of the snippet categories.';
$string['errorcriterion'] = 'The linked criterion is not valid.';
$string['errordelta'] = 'The point adjustment must be a number between -{$a} and {$a}.';
$string['errorhotkey'] = 'Pinned slots run from 1 to 9.';
$string['errornocategory'] = 'This course is not in a course category, so department snippets are not available here.';
$string['errornopermission'] = 'You do not have permission to change snippets in this library.';
$string['errornotenabled'] = 'QuickClip feedback is not enabled in this assignment.';
$string['errorreorder'] = 'The new order includes a snippet that is not in this library.';
$string['errorscope'] = 'Unknown snippet library.';
$string['errortitle'] = 'Enter a title of up to 255 characters.';
$string['errortranscriptionoff'] = 'Voice note transcripts are not set up on this site.';
$string['errortranscriptionrequest'] = 'The transcription service did not return a transcript.';
$string['errortranscriptionsize'] = 'The voice note is larger than {$a} and cannot be transcribed.';
$string['eventfeedbacksaved'] = 'QuickClip feedback saved';
$string['eventsnippetcreated'] = 'QuickClip snippet created';
$string['eventsnippetdeleted'] = 'QuickClip snippet deleted';
$string['eventsnippetsreordered'] = 'QuickClip snippets reordered';
$string['eventsnippetupdated'] = 'QuickClip snippet updated';
$string['eventtranscriptdrafted'] = 'QuickClip voice note transcript drafted';
$string['feedbacknote'] = 'QuickClip note';
$string['feedbacknote_help'] = 'The written part of the QuickClip feedback. Snippets you insert land here with the student\'s name and grade already filled in, and you can edit the text freely before saving.';
$string['fileremoved'] = '{$a} removed.';
$string['filterall'] = 'All';
$string['filtercategory'] = 'Show snippets of one category';
$string['filterscope'] = 'Snippet library';
$string['gradeadjusted'] = 'Grade is now {$a}.';
$string['hotkeylabel'] = 'Key {$a}';
$string['inserted'] = 'Inserted';
$string['insertsnippet'] = 'Insert snippet {$a}';
$string['loadingpulse'] = 'Loading class pulse…';
$string['loadingsnippets'] = 'Loading snippets…';
$string['maxclips'] = 'Screen clips per submission';
$string['maxclips_help'] = 'The largest number of screen clips a grader can attach to one submission.';
$string['maxduration'] = 'Longest voice note';
$string['maxduration_help'] = 'What happens if I change this: recording stops automatically at this length. Shorter notes keep storage use low and are quicker for students to listen to. Notes already saved are not changed.';
$string['moveafter'] = 'After {$a}';
$string['movecurrent'] = 'Current position';
$string['movekeyboardhint'] = 'Tip: with the move button focused, Alt+Up and Alt+Down move a snippet one place.';
$string['movesnippet'] = 'Move snippet {$a}';
$string['movesnippetintro'] = 'Choose where {$a->title} goes in {$a->library}.';
$string['movesnippettitle'] = 'Move snippet';
$string['movetotop'] = 'To the top';
$string['nosnippets'] = 'No snippets yet. Add one, or select text in your feedback and choose "Save to QuickClip".';
$string['nosnippetsmatch'] = 'No snippets match. Try another word or category.';
$string['placeholders'] = 'Insert placeholder:';
$string['playbackspeed'] = 'Playback speed';
$string['pluginname'] = 'QuickClip Snippets & Voice';
$string['pointsdelta'] = '{$a} pts';
$string['privacy:metadata:ai'] = 'Class announcement drafts can be written by the site AI provider. Only snippet titles and how often they were used are sent, no student data.';
$string['privacy:metadata:bank'] = 'Reusable feedback snippets written by graders.';
$string['privacy:metadata:bank:body'] = 'The text of the snippet.';
$string['privacy:metadata:bank:title'] = 'The title of the snippet.';
$string['privacy:metadata:bank:userid'] = 'The grader who wrote the snippet. Personal snippets belong to this grader.';
$string['privacy:metadata:bank:usermodified'] = 'The user who last changed the snippet.';
$string['privacy:metadata:files'] = 'Voice notes and screen clips attached to feedback are stored with the files subsystem.';
$string['privacy:metadata:grade'] = 'QuickClip feedback for a graded submission.';
$string['privacy:metadata:grade:assignment'] = 'The assignment the feedback belongs to.';
$string['privacy:metadata:grade:audioduration'] = 'The length of the voice note.';
$string['privacy:metadata:grade:grade'] = 'The grade the feedback belongs to.';
$string['privacy:metadata:grade:renderedhtml'] = 'The written feedback, with the inserted snippets.';
$string['privacy:metadata:grade:snippetsjson'] = 'The snippets used, with their category and point adjustment at the time of grading.';
$string['privacy:metadata:grade:transcript'] = 'The transcript of the voice note.';
$string['privacy:metadata:timecreated'] = 'When the record was created.';
$string['privacy:metadata:timemodified'] = 'When the record was last changed.';
$string['privacy:metadata:transcription'] = 'When voice note transcripts are switched on, voice notes are sent to the speech-to-text service configured by the site administrator.';
$string['privacy:metadata:transcription:language'] = 'The language of the course, when the course forces one.';
$string['privacy:metadata:transcription:voicenote'] = 'The recorded voice note.';
$string['privacy:metadata:usage'] = 'Which snippets each student received, used for class insights and grading consistency.';
$string['privacy:metadata:usage:assignment'] = 'The assignment.';
$string['privacy:metadata:usage:graderid'] = 'The grader who inserted the snippet.';
$string['privacy:metadata:usage:snippetid'] = 'The snippet that was inserted.';
$string['privacy:metadata:usage:userid'] = 'The student whose feedback contains the snippet.';
$string['privacy:path:feedback'] = 'QuickClip feedback';
$string['privacy:path:snippets'] = 'Snippets';
$string['privacy:path:usage'] = 'Snippets inserted while grading';
$string['pulseavgdelta'] = 'Avg. points';
$string['pulseconsistency'] = 'Grading consistency';
$string['pulsedisabled'] = 'Class insights are switched off for this site.';
$string['pulseflagged'] = 'Differs from team';
$string['pulsegrader'] = 'Grader';
$string['pulsegraders'] = 'Graders';
$string['pulsenoissues'] = 'No issues recorded yet. They appear here as you insert "Needs work" and "Critical error" snippets.';
$string['pulseperstudent'] = 'Snippets per student';
$string['pulseshare'] = 'Students: {$a->students} · {$a->share}%';
$string['pulsestudents'] = 'Students';
$string['pulsetopissues'] = 'Most frequent issues';
$string['pulseuses'] = 'Snippets used';
$string['quickclip:managecategorysnippets'] = 'Manage department snippet templates';
$string['quickclip:manageownsnippets'] = 'Manage own QuickClip snippets';
$string['quickclip:managesharedsnippets'] = 'Manage course and assignment QuickClip snippets';
$string['quickclip:viewanalytics'] = 'View QuickClip class insights';
$string['recordagain'] = 'Record again';
$string['recordingstarted'] = 'Recording started.';
$string['recordingstopped'] = 'Recording stopped at {$a}. Listen to it, then save or record again.';
$string['recordnomicrophone'] = 'No microphone is available, or access to it was blocked. Allow microphone access for this site and try again.';
$string['recordshortcut'] = 'Start or stop recording (Alt+R)';
$string['recordstart'] = 'Record';
$string['recordstop'] = 'Stop';
$string['recordunsupported'] = 'This browser cannot record audio. Upload a recording instead.';
$string['removeclip'] = 'Remove screen clip';
$string['removevoicenote'] = 'Remove voice note';
$string['rubricintro'] = 'Snippets linked to each criterion. Insert them while you fill in the rubric.';
$string['savesnippet'] = 'Save snippet';
$string['savetoquickclip'] = 'Save to QuickClip';
$string['savevoicenote'] = 'Save voice note';
$string['scopeall'] = 'All libraries';
$string['scopeassign'] = 'This assignment';
$string['scopecategory'] = 'Department';
$string['scopecourse'] = 'This course';
$string['scopeuser'] = 'My snippets';
$string['screenclipalt'] = 'Screen clip {$a}';
$string['screenclips'] = 'Screen clips';
$string['screenclips_help'] = 'Annotated screenshots shown to the student with the feedback. PNG, JPEG and WebP images are accepted.';
$string['searchplaceholder'] = 'Search snippets (e.g. recursion, logic)';
$string['searchsnippets'] = 'Search snippets';
$string['shortcuthint'] = 'Alt+Q search · 1–9 pinned snippets · Alt+R record · Alt+S save and show next';
$string['showrubric'] = 'Go to rubric';
$string['snippetbody'] = 'Text';
$string['snippetcategory'] = 'Category';
$string['snippetcriterion'] = 'Linked criterion';
$string['snippetdeleted'] = 'Snippet {$a} deleted.';
$string['snippetdelta'] = 'Point adjustment';
$string['snippetdelta_off'] = 'Shown with the snippet. Point adjustments do not change grades in this assignment.';
$string['snippetdelta_on'] = 'Added to the grade when you insert the snippet, for example -2 or 1.5.';
$string['snippethotkey'] = 'Pinned key';
$string['snippetinserted'] = 'Snippet {$a} inserted.';
$string['snippetmoved'] = '{$a->title} moved to position {$a->position} of {$a->total} in {$a->library}.';
$string['snippetsaved'] = 'Snippet {$a} saved.';
$string['snippetscope'] = 'Library';
$string['snippettitle'] = 'Title';
$string['summaryclip'] = '1 screen clip';
$string['summaryclips'] = '{$a} screen clips';
$string['summarynote'] = '1 feedback note';
$string['summarynotes'] = '{$a} feedback notes';
$string['summaryvoice'] = '1 voice clip ({$a})';
$string['tabmedia'] = 'Voice & clips';
$string['tabpulse'] = 'Class pulse';
$string['tabrubric'] = 'Rubric';
$string['tabsnippets'] = 'Snippets';
$string['tasktranscribe'] = 'Draft QuickClip voice note transcripts';
$string['toolarrow'] = 'Arrow';
$string['toolbox'] = 'Box';
$string['toolcrop'] = 'Crop';
$string['toolpen'] = 'Pen';
$string['transcript'] = 'Transcript';
$string['transcription'] = 'Voice note transcripts';
$string['transcription_help'] = 'What this means: with "Whisper-compatible service" a transcript is drafted in the background for each voice note that has none, and the grader can edit it before releasing feedback. Transcripts make voice feedback accessible to students who are deaf or hard of hearing. With "Off" graders can still type a transcript by hand.';
$string['transcriptionnone'] = 'Off';
$string['transcriptionwhisper'] = 'Whisper-compatible service';
$string['trimfailed'] = 'Silence could not be trimmed from this recording.';
$string['trimmed'] = 'Silence trimmed. The voice note is now {$a} long.';
$string['trimsilence'] = 'Trim silence';
$string['undo'] = 'Undo';
$string['uploadaudio'] = 'Upload a recording';
$string['uploadimage'] = 'Upload image';
$string['voiceheading'] = 'Voice notes';
$string['voiceheading_desc'] = 'Spoken feedback recorded in the browser while grading.';
$string['voicenote'] = 'Voice note';
$string['voicenote_help'] = 'A short spoken comment for the student. Students can play it back at different speeds and read the transcript underneath.';
$string['voicesaved'] = 'Voice note saved. It is sent with the feedback when you save the grade.';
$string['whisperapikey'] = 'Transcription API key';
$string['whisperapikey_help'] = 'Sent as a bearer token with each request. Leave empty for a local service that needs no key.';
$string['whisperendpoint'] = 'Transcription service URL';
$string['whisperendpoint_help'] = 'Address of a speech-to-text service with a Whisper-compatible API, for example https://whisper.example.edu/v1 for a self-hosted whisper.cpp or faster-whisper server. Voice notes are sent to /audio/transcriptions on this address. Requests follow the site\'s proxy and blocked hosts settings, so an internal address may need to be allowed under HTTP security.';
$string['whispermodel'] = 'Transcription model';
$string['whispermodel_help'] = 'Model name sent with each request, for example whisper-1 or the model loaded on your own server.';
