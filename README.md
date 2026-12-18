# QuickClip Snippets & Voice for Moodle assignments

[![Moodle Plugin CI](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-orange)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

`assignfeedback_quickclip` is an assignment feedback plugin that speeds up grading. Graders insert reusable feedback snippets with the student's name already filled in, record short voice notes in the browser, and attach annotated screen clips. Students see everything together in one feedback card.

The plugin is in alpha and is being built in stages. The current release provides the feedback type itself: a feedback note, a voice note with transcript, screen clips, per-assignment options, site defaults and the database for the snippet library and class insights. The keyboard-driven grading drawer follows in a later release.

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
| Voice note transcripts | Off, or drafted through the site's Moodle AI provider. |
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

## Roadmap

* Backup and restore of assignment snippets, feedback, usage and files
* Web services for the grading drawer and class insights, Moodle app support
* Keyboard-driven grading drawer with fuzzy search, pinned snippets, voice recorder with live waveform and screen clip annotation
* Class insights with a draft announcement for the course forum

## License

Copyright 2026 Fliega. Licensed under the [GNU General Public License v3 or later](LICENSE).

Use at your own risk.
