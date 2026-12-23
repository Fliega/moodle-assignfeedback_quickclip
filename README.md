# QuickClip Snippets & Voice for Moodle assignments

[![Moodle Plugin CI](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-assignfeedback_quickclip/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-orange)
![PHP 8.1 to 8.4](https://img.shields.io/badge/PHP-8.1%20to%208.4-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

`assignfeedback_quickclip` is an assignment feedback plugin that speeds up grading. Graders insert reusable feedback snippets with the student's name already filled in, record short voice notes in the browser, and attach annotated screen clips. Students see everything together in one feedback card, and the marking team sees which issues come up most often across the class.

![The QuickClip drawer in the grading panel, with two snippets inserted and the grade adjusted](docs/screenshots/grading-drawer.png)

## Contents

* [Features](#features)
* [Requirements](#requirements)
* [Installation](#installation)
* [Grading with QuickClip](#grading-with-quickclip)
* [What students see](#what-students-see)
* [Configuration](#configuration)
* [Capabilities](#capabilities)
* [Data](#data)
* [Voice note transcripts](#voice-note-transcripts)
* [Web services](#web-services)
* [Backup and restore](#backup-and-restore)
* [Snippet placeholders](#snippet-placeholders)
* [Privacy](#privacy)
* [Events](#events)
* [Testing](#testing)
* [Limitations](#limitations)
* [Roadmap](#roadmap)
* [Contributing and support](#contributing-and-support)
* [License](#license)

## Features

* **Snippet library** in four scopes: personal ("My snippets"), this assignment, this course and the department (course category). Each snippet has a category (Strength, Needs work, Critical error, Resource), an optional point adjustment, an optional pinned key and an optional link to a rubric or marking guide criterion.
* **Placeholders** such as `{{firstname}}` and `{{grade}}` are filled in for the student being graded.
* **Grading drawer** in the grading panel with fuzzy search, category and library filters, one-click insertion and keyboard shortcuts.
* **Your order, your way**: drag snippets into the order you grade in, or use **Move snippet** and Alt+Up / Alt+Down from the keyboard.
* **Library export and import**: download any library as a file and import it into another assignment, course or site, merging with or replacing what is there. The import shows what it will add, change and delete before anything changes.
* **Voice notes** recorded in the browser with a live waveform, a length limit, silence trimming and an editable transcript, optionally drafted by a Whisper-compatible speech-to-text service.
* **Screen clips** captured from a tab or window, or uploaded, and annotated with box, arrow, pen and crop tools.
* **Class pulse** with the most frequent issues of an assignment, grading consistency across the marking team and a draft class announcement.
* **Feedback card** for students with category pills, the note, the voice note with playback speed, the transcript and enlarged screen clips. Also shown in the Moodle app.
* Respects the marking workflow of the assignment, and supports backup, restore, duplication and the Privacy API.

## Requirements

* Moodle 4.5 LTS or later (tested up to 5.3, and against the development branch)
* PHP 8.1 or later
* For recording in the browser: a current version of Firefox, Chrome, Edge or Safari, and a site served over HTTPS

## Installation

1. Download the latest `assignfeedback_quickclip-v<version>.zip` from the [releases page](https://github.com/Fliega/moodle-assignfeedback_quickclip/releases).
2. In Moodle, go to *Site administration > Plugins > Install plugins* and upload the zip, or extract it to `mod/assign/feedback/quickclip` (`public/mod/assign/feedback/quickclip` on Moodle 5.1 and later).
3. Visit *Site administration > Notifications* to finish the installation.
4. Optional: review the site defaults under *Site administration > Plugins > Activity modules > Assignment > Feedback plugins > QuickClip Snippets & Voice*.

## Grading with QuickClip

1. In the assignment settings, under *Feedback types*, tick **QuickClip** and choose where snippets go: the QuickClip feedback card, or the standard feedback comments.
2. Open a submission in the grader. The **QuickClip feedback** drawer sits in the grading panel above the QuickClip note.
3. Search for a snippet, or filter by category or library, and select **+** to insert it. The student's name and grade are filled in, and a snippet with a point adjustment changes the grade when the assignment allows it.
4. Add your own snippets with **Add snippet**, or select text you have written in the feedback editor and choose **Save to QuickClip**.
5. Put the snippets you use most at the top: drag a snippet by its handle, or select **Move snippet** (the arrows icon) and pick its new place. Snippets move within their own library, and the order is saved straight away for everyone who uses that library.
6. Share a library with colleagues or move it to another course: select **Export or import snippets** (the two arrows in the drawer header), pick the library and choose **Download file**. To import, pick the library, choose the file and how to import it, check the summary and select **Import**.
7. On **Voice & clips**, record a voice note and attach annotated screen clips. They are saved with the grade.
8. Open **Class pulse** to see the most frequent issues of the assignment and draft an announcement for the whole class.

| Shortcut | Action |
| :--- | :--- |
| Alt+Q | Open the drawer and focus the search; Enter inserts the first match |
| 1 to 9 | Insert the snippet pinned to that key (Alt+1 to Alt+9 inside the editor) |
| Alt+R | Start or stop a voice note |
| Alt+S | Save and show the next student |
| Alt+Up / Alt+Down | On a snippet's **Move snippet** button: move the snippet one place up or down |

The **Rubric** tab appears when the assignment uses a rubric or marking guide. It groups snippets by the criterion they are linked to and jumps to the rubric.

### Exporting and importing a library

The file is a small JSON document with the snippets of one library in their order: title, text, text format, category, point adjustment, pinned key and the name of the linked criterion. It holds no student, grader, course or site details, so it can be shared freely.

| Import mode | What happens |
| :--- | :--- |
| Merge (default) | Snippets whose title is not in the library yet are added at its end. Snippets already in the library stay as they are. |
| Replace | The library ends up matching the file. Snippets with the same title are updated in place and keep their class insight counts, new ones are added, snippets missing from the file are deleted, and the order follows the file. |

Titles are matched without regard to case. A pinned key that another snippet of the library already uses is left off the imported snippet. Linked criteria are matched by name against the rubric or marking guide of the assignment you import from; without a match the snippet is imported unlinked. A file holds up to 500 snippets. If one snippet in the file is not valid, nothing is imported and the message names that snippet.

![The Export or import snippets dialogue, with a file checked before merging it into the assignment library](docs/screenshots/library-transfer.png)

Any grader can export the libraries they see. Importing needs the same capability as editing the library: `manageownsnippets` for My snippets, `managesharedsnippets` for the assignment and course, `managecategorysnippets` for the department.

![Class pulse with the most frequent issues and grading consistency across two graders](docs/screenshots/class-pulse.png)

## What students see

Once feedback is released, students see a summary such as "2 feedback notes · 1 voice clip (0:38) · 1 screen clip" on the assignment page. Expanding it shows the feedback card: category pills, the note, the voice note with 1×, 1.25× and 1.5× playback speed and a collapsible transcript, and screen clips that open enlarged. With a marking workflow, nothing is shown until the feedback is released, and voice notes and screen clips cannot be downloaded before that either. The Moodle app shows the note, the transcript, the voice note and the screen clips.

Snippets keep the category and point adjustment they had when the feedback was saved, so changing the library later never changes feedback a student has already received.

![The feedback card on the student's assignment page](docs/screenshots/student-feedback.png)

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
| `assignfeedback_quickclip_export_library` | Export one library as a file. |
| `assignfeedback_quickclip_import_library` | Import a library file into one library, merging or replacing. With `dryrun` it only reports what would be added, changed, kept and deleted. |
| `assignfeedback_quickclip_get_analytics` | Class insights: totals, the most frequent issues and snippet use per grader. Personal snippets of other graders appear without their title. Needs `viewanalytics`. |
| `assignfeedback_quickclip_draft_announcement` | Draft a course announcement about the most frequent issues. Written by the site AI provider when text generation is available, the grader accepted the AI policy and may generate text in the editor (`aiplacement/editor:generate_text`), otherwise from a template. Returns a link to post it in the course announcements. Needs `viewanalytics`. |

QuickClip fields can also be sent with `mod_assign_save_grade` and `mod_assign_save_grades` in `plugindata`: `assignfeedbackquickclip_editor`, `_transcript`, `_payload`, `_audio_filemanager` and `_clips_filemanager`.

## Backup and restore

Feedback, transcripts, voice notes, screen clips and snippet usage are included in backups with user data. Assignment snippets are always included, also when an assignment is duplicated or a course is copied without user data. After a restore the feedback and class insights point at the restored snippets, and snippets linked to a rubric or marking guide criterion are linked to the same criterion again. Personal, course and department snippets are not part of an assignment backup; on the same site restored feedback keeps referring to personal snippets and to the course and department snippets that the restored assignment can use.

## Snippet placeholders

Snippets can use `{{firstname}}`, `{{lastname}}`, `{{fullname}}`, `{{grade}}`, `{{maxgrade}}`, `{{attemptnumber}}` and `{{criterion_name}}`. The last one is the name of the rubric or marking guide criterion the snippet is linked to. Values are escaped before they are inserted. While an assignment is marked anonymously, the three name placeholders stay empty for every grader. When feedback is saved, the category and point adjustment of each snippet are stored with it, so later changes to the library never change feedback a student has already received.

## Privacy

QuickClip implements the Privacy API. Feedback text, transcripts, voice notes, screen clips and snippet usage of a student are exported and deleted with the student's assignment data. A grader's personal snippets are exported and deleted with their user data. Shared snippets a grader wrote and the snippets they inserted are exported; on deletion the shared snippets stay for the marking team without the author's name, and usage records lose the grader.

## Events

| Event | When |
| :--- | :--- |
| `\assignfeedback_quickclip\event\feedback_saved` | QuickClip feedback was saved for a student. |
| `\assignfeedback_quickclip\event\snippet_created` | A snippet was added to a library. |
| `\assignfeedback_quickclip\event\snippet_updated` | A snippet was changed. |
| `\assignfeedback_quickclip\event\snippet_deleted` | A snippet was deleted. |
| `\assignfeedback_quickclip\event\snippets_reordered` | The snippets of a library were put in a new order. |
| `\assignfeedback_quickclip\event\library_exported` | A library was exported to a file. |
| `\assignfeedback_quickclip\event\library_imported` | A file was imported into a library, with the number of snippets added, updated and deleted. |
| `\assignfeedback_quickclip\event\transcript_drafted` | A voice note transcript was drafted automatically. |

## Testing

The plugin ships PHPUnit tests for the snippet library, class insights, voice note checks, web services, the transcript task, backup and restore, the renderables and the Privacy API, and Behat features for the grading drawer, the feedback card and the assignment settings. CI runs them with [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on Moodle 4.5 to 5.3 and the development branch, with PostgreSQL, MariaDB and MySQL.

```
vendor/bin/phpunit --testsuite assignfeedback_quickclip_testsuite
vendor/bin/behat --config <behat_dataroot>/behatrun/behat/behat.yml --tags=@assignfeedback_quickclip
```

Acceptance tests can create snippets and class insight data with the plugin's generator:

```gherkin
Given the following "assignfeedback_quickclip > snippets" exist:
  | library    | owner    | course | assignment    | title             | category | body                                | hotkey | pointdelta |
  | personal   | teacher1 |        |               | Base case missing | improve  | {{firstname}}, add a base case.     | 1      | -2         |
  | course     | teacher1 | CS101  |               | Clear names       | strength | Well chosen variable names.         |        |            |
  | assignment | teacher1 |        | Recursion lab | Slicing           | critical | Pass an index instead of slicing.   |        |            |
And the following "assignfeedback_quickclip > snippet uses" exist:
  | assignment    | snippet           | student  | grader   |
  | Recursion lab | Base case missing | student1 | teacher1 |
```

The library is `personal` (with `owner`), `assignment` (activity name), `course` (short name) or `department` (category idnumber in `department`). The steps `I expand the QuickClip feedback`, `I choose the QuickClip library file "..."`, `the QuickClip note should contain "..."` and `the feedback comments should contain "..."`, and the selectors `"QuickClip feedback" "assignfeedback_quickclip > drawer"` and `"<title>" "assignfeedback_quickclip > snippet"`, are available to other plugins' features.

## Limitations

* Recording needs a secure (HTTPS) site and microphone or screen sharing permission in the browser. Graders can always upload an existing recording or image instead.
* Recordings and clips are added through Moodle's upload repository. When that repository is disabled, the drawer shows the standard file pickers.
* Point adjustments apply to simple direct grading. With a rubric or marking guide they are shown on the snippet but do not change the grade.
* Moodle's AI subsystem has no speech-to-text action in 4.5 to 5.3, so automatic transcripts need a separate Whisper-compatible service.
* Personal, course and department snippets are not part of an assignment backup. Restored feedback keeps its text and categories either way. Use library export and import to move them.

## Roadmap

* Report builder source for snippet use across a course or category
* Text and voice feedback templates per rubric level
* Speech-to-text through Moodle's AI subsystem once it offers such an action

## Contributing and support

Bug reports and feature requests are welcome in the [issue tracker](https://github.com/Fliega/moodle-assignfeedback_quickclip/issues). See [CONTRIBUTING.md](CONTRIBUTING.md) for how to propose a change, [SUPPORT.md](SUPPORT.md) for where to ask questions and [SECURITY.md](SECURITY.md) for reporting a vulnerability privately.

## License

Copyright 2026 Fliega. Licensed under the [GNU General Public License v3 or later](LICENSE).

Developed and maintained by [Fliega](https://github.com/Fliega).

Use at your own risk.
