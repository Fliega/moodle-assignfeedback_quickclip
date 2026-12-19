# QuickClip Snippets & Voice for Moodle assignments

[![Moodle Plugin CI](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-orange)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

`assignfeedback_quickclip` is an assignment feedback plugin that speeds up grading. Graders insert reusable feedback snippets with the student's name already filled in, record short voice notes in the browser, and attach annotated screen clips. Students see everything together in one feedback card.

The plugin is in alpha. It provides the feedback type itself (a feedback note, a voice note with transcript, screen clips, per-assignment options and site defaults), the snippet library and class insights with their web services, automatic voice note transcripts, full backup and restore, the keyboard-driven grading drawer, the student feedback card and Moodle app support.

## Requirements

* Moodle 4.5 LTS or later (tested up to 5.3)
* PHP 8.1 or later

## Installation

1. Download the latest `assignfeedback_quickclip-v<version>.zip` from the [releases page](https://github.com/Fliega/moodle-assignfeedback_quickclip/releases).
2. In Moodle, go to *Site administration > Plugins > Install plugins* and upload the zip, or extract it to `mod/assign/feedback/quickclip` (`public/mod/assign/feedback/quickclip` on Moodle 5.1 and later).
3. Visit *Site administration > Notifications* to finish the installation.

## Configuration

Site settings are under *Site administration > Plugins > Activity modules > Assignment > Feedback plugins > QuickClip Snippets & Voice*.

| Setting | What it does |
| :--- | :--- |
| Enabled by default | Turns QuickClip on for new assignments. |
| Insert snippets into | QuickClip feedback card, or the standard feedback comments. |
| Allow point adjustments from snippets | Lets snippets with a suggested point change adjust the grade. Off by default. |
| Class insights | Counts snippet use per assignment to show the most common issues to graders. |
| Allow voice notes | Voice notes recorded in the browser, with no external service. |
| Longest voice note | Recording stops at this length. Default 90 seconds. |
| Voice note transcripts | Off, or drafted in the background by a speech-to-text service with a Whisper-compatible API, such as a self-hosted whisper.cpp or faster-whisper server. Set the service URL, an optional API key and the model name. |
| Allow screen clips | Annotated screenshots attached to feedback. |
| Screen clips per submission | Default 5. |

Teachers choose the destination and switch voice notes, screen clips and point adjustments on or off for each assignment.

## Capabilities

| Capability | Default roles | Purpose |
| :--- | :--- | :--- |
| `assignfeedback/quickclip:manageownsnippets` | Non-editing teacher, Teacher, Manager | Keep a personal snippet library. |
| `assignfeedback/quickclip:managesharedsnippets` | Teacher, Manager | Maintain snippets shared in a course or assignment. |
| `assignfeedback/quickclip:managecategorysnippets` | Manager | Maintain read-only department templates. |
| `assignfeedback/quickclip:viewanalytics` | Non-editing teacher, Teacher, Manager | View class insights. |

## Data

| Table | Contents |
| :--- | :--- |
| `assignfeedback_quickclip_bank` | Snippets in personal, assignment, course and category scopes. |
| `assignfeedback_quickclip_grade` | Feedback note, snippets used, transcript and voice note length per graded submission. |
| `assignfeedback_quickclip_usage` | Snippet use per assignment for class insights. |

Voice notes and screen clips are stored in the `quickclip_audio` and `quickclip_clips` file areas of the assignment. Students can only open them once their feedback has been released. Deleting an assignment deletes its QuickClip feedback, usage records, assignment snippets and files.

Voice notes are checked when feedback is saved. A file is only kept when its first bytes show a WebM, Ogg, MP3, MP4/M4A or WAV recording with a matching MIME type, and when the length in its container does not exceed the site limit. The grader is told which files were not kept.

## Voice note transcripts

When transcripts are switched on and a grader saves a voice note without typing a transcript, an ad hoc task sends the recording to the configured service and stores the result as an editable draft. The task never replaces text the grader typed, skips notes that were replaced in the meantime, and is retried by cron when the service is unavailable. The course language is passed to the service when the course forces one. Requests use Moodle's HTTP client, so the site proxy and *HTTP security* blocked hosts apply; allow the service host there if it runs on an internal address.

Moodle's AI subsystem has no speech-to-text action in 4.5 to 5.3, which is why transcripts use their own service. The AI subsystem is used for the class announcement draft instead.

## Web services

All functions are available to AJAX and to the web service layer. They take the course module id of the assignment, require `mod/assign:grade` and only work where QuickClip is enabled.

| Function | Purpose |
| :--- | :--- |
| `assignfeedback_quickclip_get_snippets` | Snippets the grader can insert, with placeholders filled for a student, and which libraries they can manage. |
| `assignfeedback_quickclip_save_snippet` | Create a snippet in a library, or change one. |
| `assignfeedback_quickclip_delete_snippet` | Delete a snippet. Feedback already given keeps its text. |
| `assignfeedback_quickclip_reorder_snippets` | Set the order of one library. |
| `assignfeedback_quickclip_get_analytics` | Class insights: totals, the most frequent issues and snippet use per grader. Needs `viewanalytics`. |
| `assignfeedback_quickclip_draft_announcement` | Draft a course announcement about the most frequent issues. Written by the site AI provider when text generation is available and the grader accepted the AI policy, otherwise from a template. Returns a link to post it in the course announcements. Needs `viewanalytics`. |

QuickClip fields can also be sent with `mod_assign_save_grade` and `mod_assign_save_grades` in `plugindata`: `assignfeedbackquickclip_editor`, `_transcript`, `_payload`, `_audio_filemanager` and `_clips_filemanager`.

## Backup and restore

Feedback, transcripts, voice notes, screen clips and snippet usage are included in backups with user data. Assignment snippets are always included, also when an assignment is duplicated or a course is copied without user data. After a restore the feedback and class insights point at the restored snippets, and snippets linked to a rubric or marking guide criterion are linked to the same criterion again. Personal, course and department snippets are not part of an assignment backup; on the same site restored feedback keeps referring to them.

## Snippet placeholders

Snippets can use `{{firstname}}`, `{{lastname}}`, `{{fullname}}`, `{{grade}}`, `{{maxgrade}}`, `{{attemptnumber}}` and `{{criterion_name}}`. The last one is the name of the rubric or marking guide criterion the snippet is linked to. Values are escaped before they are inserted. When feedback is saved, the category and point adjustment of each snippet are stored with it, so later changes to the library never change feedback a student has already received.

## Privacy

QuickClip implements the Privacy API. Feedback text, transcripts, voice notes, screen clips and snippet usage of a student are exported and deleted with the student's assignment data. A grader's personal snippets are exported and deleted with their user data. Shared snippets a grader wrote and the snippets they inserted are exported; on deletion the shared snippets stay for the marking team without the author's name, and usage records lose the grader.

## Events

| Event | When |
| :--- | :--- |
| `\assignfeedback_quickclip\event\feedback_saved` | QuickClip feedback was saved for a student. |
| `\assignfeedback_quickclip\event\snippet_created` | A snippet was added to a library. |
| `\assignfeedback_quickclip\event\snippet_updated` | A snippet was changed. |
| `\assignfeedback_quickclip\event\snippet_deleted` | A snippet was deleted. |
| `\assignfeedback_quickclip\event\transcript_drafted` | A voice note transcript was drafted automatically. |

## Grading drawer

The drawer sits in the QuickClip section of the grading panel and has four tabs:

* **Snippets:** fuzzy search, category and library filters, one-click insertion into the QuickClip note or, when the assignment sends snippets to feedback comments, into the feedback comments editor. Snippets carrying a point adjustment change the grade field when the assignment allows it. Snippets can be added, changed and deleted from the drawer.
* **Voice & clips:** in-browser recording with a live waveform, the site's length limit, preview, silence trimming and an editable transcript; screen capture of a tab or window with box, arrow, pen and crop tools; uploads of existing recordings and images.
* **Rubric:** snippets grouped by the rubric or marking guide criterion they are linked to, shown when the assignment uses one.
* **Class pulse:** the most frequent issues, grading consistency across graders and a draft class announcement, for users with the "View class insights" capability.

Selecting text in the feedback editor shows a "Save to QuickClip" button that turns the selection into a new snippet.

| Shortcut | Action |
| --- | --- |
| Alt+Q | Open the drawer and focus the search |
| 1 to 9 | Insert the snippet pinned to that key (Alt+1 to Alt+9 inside the editor) |
| Alt+R | Start or stop a voice note |
| Alt+S | Save and show the next student |

Students see a feedback card with category pills, the note, the voice note with 1×, 1.25× and 1.5× playback speed and a collapsible transcript, and screen clips that open enlarged. The Moodle app shows the note, the transcript, the voice note and the screen clips.

## Roadmap

* Behat scenarios for the drawer and the feedback card
* Screenshots and a full user guide

## License

Copyright 2026 Fliega. Licensed under the [GNU General Public License v3 or later](LICENSE).

Use at your own risk.
