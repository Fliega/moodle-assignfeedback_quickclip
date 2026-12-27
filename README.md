# QuickClip Snippets & Voice for Moodle

An assignment feedback plugin for reusable feedback snippets, voice notes recorded in the browser and annotated screen
clips.

[![CI](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-assignfeedback_quickclip?include_prereleases&label=release)](https://github.com/Fliega/moodle-assignfeedback_quickclip/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Grading
guide](docs/grading-guide.md) · [Reference](docs/reference.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![QuickClip drawer in the grading panel with two inserted snippets and an adjusted grade](docs/screenshots/grading-drawer.png)

## Overview

Graders write the same comments many times, and written comments alone do not suit every kind of feedback. QuickClip
adds a drawer to the grading panel of the assignment activity. Graders insert snippets from shared libraries with the
name of the student filled in, record short voice notes and attach annotated screen clips.

Students see everything together in one feedback card on the assignment page. The marking team sees which issues occur
most often. The plugin follows the marking workflow of the assignment and supports backup, restore, duplication and the
Privacy API.

## Features

### Snippets

- Four libraries: personal, assignment, course and department (course category)
- Category for each snippet (strength, needs work, critical error, resource), with an optional point adjustment, pinned
  key and link to a rubric or marking guide criterion
- Placeholders such as `{{firstname}}` and `{{grade}}`, filled in for the student being graded
- Fuzzy search, filters, keyboard shortcuts, and ordering by drag and drop or keyboard
- Export and import of libraries as files, with a summary of the changes before anything is imported

### Voice notes and screen clips

- Recording in the browser with waveform, length limit, silence trimming and an editable transcript
- Optional transcript drafts by a speech-to-text service with a Whisper-compatible API that the administrator configures
- Screen clips captured from a tab or window, or uploaded, and annotated with box, arrow, pen and crop tools

### Class overview

- *Class pulse* with the most frequent issues of an assignment and the consistency of grading across the marking team
- Draft of an announcement to the class about the most frequent issues, from a template or by the AI provider of the
  site

### Feedback for students

- Feedback card with categories, note, voice note with three playback speeds, transcript and enlarged screen clips
- The feedback is also shown in the Moodle App

## Screenshots

**Feedback card on the assignment page of a student**

![Feedback card with category labels, the note, a voice note with transcript and screen clips](docs/screenshots/student-feedback.png)

**Class pulse**

![Class pulse with the most frequent issues and the grading consistency of two graders](docs/screenshots/class-pulse.png)

**Export and import of a library**

![Dialogue to export or import snippets, with a checked file before merging it into the assignment library](docs/screenshots/library-transfer.png)

## Compatibility

| | |
| --- | --- |
| Component | `assignfeedback_quickclip` |
| Install path | `mod/assign/feedback/quickclip` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Release | 1.0.0 |
| Dependencies | None |

Automated tests run on Moodle 4.5, 5.0, 5.2 and 5.3 and on the development branch. Recording needs a current version of
Firefox, Chrome, Edge or Safari and a site served over HTTPS.

## Quality

| What | How much, version 1.0.0 |
| --- | --- |
| Unit tests | 108 tests with 520 checks, on Moodle 5.3 with PostgreSQL and MariaDB, on Moodle 4.5 with PostgreSQL |
| Browser tests | 29 scenarios with 540 steps in Chrome and in Firefox on Moodle 5.3, in Chrome on Moodle 4.5 |
| Data | 120 submissions, 80 of them marked with voice notes, 200 snippets in four libraries, backup, restore, copy of an activity and course reset |
| Roles | grader, two non-editing teachers with and without a group, learners and anonymous marking, also with voice notes of other people |
| Recording | sound from the test microphone of Chrome, a blocked microphone, a file of 18 MB and one over the upload limit |
| Outages | cut connection and ended session during an upload, answers after 6 seconds, a transcription service that refuses, hangs or answers with an error |

The code is the same as in version 0.7.4, from which the figures of the trials come.
Not tested: Safari, phones, a real transcription service and screen readers. The figures do not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-assignfeedback_quickclip/blob/main/docs/TEST_PLAN.md) describes the cases, the test data and the
measured figures.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-assignfeedback_quickclip/releases)
   and upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `mod/assign/feedback/quickclip` (`public/mod/assign/feedback/quickclip` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. In the settings of an assignment, under *Feedback types*, select *QuickClip*.

## Configuration

*Site administration > Plugins > Activity modules > Assignment > Feedback plugins > QuickClip Snippets & Voice*

| Setting | Default | Purpose |
| --- | --- | --- |
| Enabled by default | Off | Turns QuickClip on for new assignments |
| Insert snippets into | QuickClip feedback card | The feedback card, or the standard feedback comments |
| Allow point adjustments from snippets | Off | Snippets with a suggested point change can adjust the grade |
| Class insights | On | Counts the use of snippets for each assignment and shows the most common issues to graders |
| Allow voice notes | On | Voice notes recorded in the browser |
| Longest voice note | 90 seconds | Recording stops at this length (30 to 300 seconds) |
| Voice note transcripts | Off | Off, or drafted in the background by a Whisper-compatible service, such as a self-hosted whisper.cpp or faster-whisper server |
| Transcription service URL, API key and model | Empty, model `whisper-1` | Connection to the transcription service. The key is optional. |
| Allow screen clips | On | Annotated screenshots attached to feedback |
| Screen clips per submission | 5 | Between 1 and 10 |

Teachers choose the destination and switch voice notes, screen clips and point adjustments on or off for each
assignment.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `assignfeedback/quickclip:manageownsnippets` | Non-editing teacher, editing teacher, manager | Keep a personal library |
| `assignfeedback/quickclip:managesharedsnippets` | Editing teacher, manager | Maintain the libraries of a course or assignment |
| `assignfeedback/quickclip:managecategorysnippets` | Manager | Maintain the department library, which is read-only for graders |
| `assignfeedback/quickclip:viewanalytics` | Non-editing teacher, editing teacher, manager | View class insights |

## Web services

All functions take the course module id of the assignment, require `mod/assign:grade` and work only where QuickClip is
enabled. The [reference](docs/reference.md#web-services) lists further conditions, fields for `mod_assign_save_grade`
and events.

| Function | Purpose |
| --- | --- |
| `assignfeedback_quickclip_get_snippets` | Snippets the grader can insert, with placeholders filled in |
| `assignfeedback_quickclip_save_snippet` | Create or change a snippet |
| `assignfeedback_quickclip_delete_snippet` | Delete a snippet |
| `assignfeedback_quickclip_reorder_snippets` | Set the order of a library |
| `assignfeedback_quickclip_export_library` | Export a library as a file |
| `assignfeedback_quickclip_import_library` | Import a file into a library, or report what it would change |
| `assignfeedback_quickclip_get_analytics` | Class insights of an assignment |
| `assignfeedback_quickclip_draft_announcement` | Draft an announcement about the most frequent issues |

## Security and privacy

- **Privacy API:** feedback text, transcripts, voice notes, screen clips and snippet use of a student are exported and
  deleted with the assignment data of the student. Personal snippets of a grader are exported and deleted with their
  user data. Shared snippets stay for the marking team without the name of the author.
- **Release of feedback:** with a marking workflow, students see nothing, and cannot download files, until the feedback
  is released.
- **Anonymous marking:** while an assignment is marked anonymously, the name placeholders stay empty for every grader.
- **File checks:** a voice note is kept only if its content is a WebM, Ogg, MP3, MP4/M4A or WAV recording with a
  matching MIME type and a length within the site limit. The grader is told which files were not kept.

### Data sent to other services

Voice notes and screen clips are recorded without an external service. Data leaves the site in two cases only, which
depend on the configuration of the site:

| Function | Condition | Data sent |
| --- | --- | --- |
| Transcript drafts | The administrator has switched on transcripts and configured a service. Off by default. | The voice note with its file name, the model name, and the course language if the course forces one |
| Announcement draft | The site has an AI provider for text generation, the grader has accepted the AI policy and holds `aiplacement/editor:generate_text`. Otherwise a template is used. | The name of the assignment, the titles of the most frequent snippets, their share of submissions, and the language. No student data and no feedback text. |

Graders can edit both drafts. An announcement is posted only by the grader. Students see a
transcript draft only after a grader has saved it with the grading form.

## Backup and restore

Feedback, transcripts, voice notes, screen clips and snippet use are included in backups with user data. Assignment
snippets are always included, also when an assignment is duplicated or a course is copied without user data. After a
restore, feedback and class insights refer to the restored snippets, and links to rubric or marking guide criteria are
restored. Personal, course and department snippets are not part of an assignment backup; libraries can be moved with
export and import.

## Known limitations

- Recording needs a secure (HTTPS) site and permission to use the microphone or share the screen. Existing recordings
  and images can be uploaded instead.
- Recordings and clips are added through the upload repository of Moodle. If it is disabled, the drawer shows the
  standard file pickers.
- Point adjustments apply to simple direct grading. With a rubric or marking guide they are shown on the snippet but do
  not change the grade.
- The AI subsystem of Moodle 4.5 to 5.3 has no speech-to-text action, so transcript drafts need a separate service.
  Voice notes larger than 25 MB are not transcribed.

## Roadmap

- Report builder source for snippet use across a course or category
- Text and voice feedback templates for each rubric level
- Speech-to-text through the AI subsystem of Moodle once it offers such an action

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
