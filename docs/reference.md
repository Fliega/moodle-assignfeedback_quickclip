# QuickClip reference

Stored data, web services, events and test tools. Installation and settings are described in the [README](../README.md).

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
