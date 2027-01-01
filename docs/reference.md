# QuickClip reference

Settings, capabilities, stored data, web services, privacy, limitations and test tools. Installation is described in the
[README](../README.md).

## Compatibility

| | |
| --- | --- |
| Component | `assignfeedback_quickclip` |
| Install path | `mod/assign/feedback/quickclip` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Release | 1.0.1 |
| Dependencies | None |

Automated tests run on Moodle 4.5, 5.0, 5.2 and 5.3 and on the development branch. Recording needs a current version of
Firefox, Chrome, Edge or Safari and a site served over HTTPS.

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

## Data

| Table | Contents |
| --- | --- |
| `assignfeedback_quickclip_bank` | Snippets in the personal, assignment, course and category libraries |
| `assignfeedback_quickclip_grade` | Feedback note, snippets used, transcript, whether it is an unchecked draft, and length of the voice note for each graded submission |
| `assignfeedback_quickclip_usage` | Use of snippets in each assignment for class insights |

Voice notes and screen clips are stored in the `quickclip_audio` and `quickclip_clips` file areas of the assignment.
Students can open them only once their feedback has been released. Deleting an assignment deletes its QuickClip
feedback, usage records, assignment snippets and files.

After a restore on the same site, feedback keeps referring to personal snippets and to the course and department
snippets that the restored assignment can use.

## Web services

All functions are available to AJAX calls and to the web service layer. They take the course module id of the
assignment, require `mod/assign:grade` and work only where QuickClip is enabled.

| Function | Purpose |
| --- | --- |
| `assignfeedback_quickclip_get_snippets` | Snippets the grader can insert, with placeholders filled for a student, and the libraries they can manage |
| `assignfeedback_quickclip_save_snippet` | Create a snippet in a library, or change one |
| `assignfeedback_quickclip_delete_snippet` | Delete a snippet. Feedback already given keeps its text. |
| `assignfeedback_quickclip_reorder_snippets` | Set the order of one library |
| `assignfeedback_quickclip_export_library` | Export one library as a file |
| `assignfeedback_quickclip_import_library` | Import a library file into one library, merging or replacing. With `dryrun` it only reports what would be added, changed, kept and deleted. |
| `assignfeedback_quickclip_get_analytics` | Class insights: totals, the most frequent issues and snippet use for each grader. Personal snippets of other graders appear without their title. Needs `viewanalytics`. |
| `assignfeedback_quickclip_draft_announcement` | Draft a course announcement about the most frequent issues. The AI provider of the site writes it if text generation is available, the grader has accepted the AI policy and may generate text in the editor (`aiplacement/editor:generate_text`); otherwise a template is used. Returns a link to post it in the course announcements. Needs `viewanalytics`. |

QuickClip fields can also be sent with `mod_assign_save_grade` and `mod_assign_save_grades` in `plugindata`:
`assignfeedbackquickclip_editor`, `_transcript`, `_payload`, `_audio_filemanager` and `_clips_filemanager`.

## Events

| Event | Logged when |
| --- | --- |
| `\assignfeedback_quickclip\event\feedback_saved` | QuickClip feedback was saved for a student |
| `\assignfeedback_quickclip\event\snippet_created` | A snippet was added to a library |
| `\assignfeedback_quickclip\event\snippet_updated` | A snippet was changed |
| `\assignfeedback_quickclip\event\snippet_deleted` | A snippet was deleted |
| `\assignfeedback_quickclip\event\snippets_reordered` | The snippets of a library were put in a new order |
| `\assignfeedback_quickclip\event\library_exported` | A library was exported to a file |
| `\assignfeedback_quickclip\event\library_imported` | A file was imported into a library, with the number of snippets added, updated and deleted |
| `\assignfeedback_quickclip\event\transcript_drafted` | A voice note transcript was drafted automatically |

## Security and privacy

- **Privacy API:** feedback text, transcripts, voice notes, screen clips and snippet use of a student are exported and
  deleted with the assignment data of the student. Personal snippets of a grader are exported and deleted with their
  user data. Shared snippets stay for the marking team without the name of the author.
- **Release of feedback:** with a marking workflow, students see nothing, and cannot download files, until the feedback
  is released. While the mark is hidden in the gradebook, the files are closed to the student as well.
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

## Tests

PHPUnit tests cover the snippet library, class insights, voice note checks, web services, the transcript task, backup
and restore, the renderables and the Privacy API. Behat features cover the grading drawer, the feedback card and the
assignment settings. The commands to run them are in [CONTRIBUTING.md](../CONTRIBUTING.md).

Acceptance tests can create snippets and class insight data with the generator of the plugin:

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

The library is `personal` (with `owner`), `assignment` (activity name), `course` (short name) or `department` (category
idnumber in `department`).

Features of other plugins can use the steps `I expand the QuickClip feedback`, `I choose the QuickClip library file
"..."`, `the QuickClip note should contain "..."` and `the feedback comments should contain "..."`, and the selectors
`"QuickClip feedback" "assignfeedback_quickclip > drawer"` and `"<title>" "assignfeedback_quickclip > snippet"`.
