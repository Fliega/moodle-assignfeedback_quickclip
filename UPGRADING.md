# Upgrading

## 0.7.2

* New column `transcriptdraft` in `assignfeedback_quickclip_grade`, 1 while the transcript is an automatic draft that no grader has saved.
* New `assign_feedback_quickclip::get_checked_transcript()`. Code that shows the transcript outside of the grading form should use it instead of the `transcript` column. `get_editor_text('transcript', ...)`, and with it the web services of the assignment, return an empty text for a draft.

## 0.7.1

No database changes.

* `snippet_manager::build_placeholders()` returns empty names while an assignment is marked anonymously.
* `analytics_engine::get_top_issues()` replaces the titles of other graders' personal snippets, and takes a new last argument that leaves those snippets out.

## 0.7.0

No database changes.

* New class `\assignfeedback_quickclip\bank\library_transfer` with `export()`, `import()` (merge or replace, with a dry run) and `parse()`. The file format is `assignfeedback_quickclip_library`, version 1; files of a newer version are refused.
* New web services `assignfeedback_quickclip_export_library` and `assignfeedback_quickclip_import_library`, and events `\assignfeedback_quickclip\event\library_exported` and `\assignfeedback_quickclip\event\library_imported`.
* New AMD module `assignfeedback_quickclip/local/library_transfer` and template `assignfeedback_quickclip/library_transfer`. The template `assignfeedback_quickclip/grader_drawer` has a new header button with `data-action="transfer-library"`.
* New Behat step `I choose the QuickClip library file "<path>"`, with the path relative to the Moodle directory.

## 0.6.0

No database changes.

* Snippets returned by `assignfeedback_quickclip_get_snippets`, `_save_snippet` and `_reorder_snippets` carry a new field `canmove`: whether the current user can move the snippet within its library from this assignment.
* New `snippet_manager::can_reorder()` and the event `\assignfeedback_quickclip\event\snippets_reordered`. `snippet_manager::reorder()` now fires that event when the order changes.
* New AMD module `assignfeedback_quickclip/local/reorder` and template `assignfeedback_quickclip/move_snippet`. The template `assignfeedback_quickclip/snippet_card` takes `scope`, `canmove` and `movelabel`, and adds `data-scope` and `data-canmove` to the card.

## 0.5.0

No database or API changes.

* Acceptance tests of other plugins can create QuickClip data with the generator entities `assignfeedback_quickclip > snippets` and `assignfeedback_quickclip > snippet uses`, and use the steps and selectors listed in the README.
* Themes that restyle the drawer: the transcript field inside the drawer now spans the full width, and `.qclip-search .qclip-search-input` carries the search field padding.

## 0.4.0

No database changes.

* The student feedback view is rendered by `\assignfeedback_quickclip\output\student_feedback` and the template `assignfeedback_quickclip/student_feedback`. Themes that styled the former markup keep the `qclip-feedback`, `qclip-pill-*`, `qclip-note`, `qclip-voice` and `qclip-clips` classes.
* The grading drawer is `\assignfeedback_quickclip\output\grader_drawer` with the template `assignfeedback_quickclip/grader_drawer` and the AMD module `assignfeedback_quickclip/grader_drawer`. Recordings and clips are uploaded into the draft areas of the grading form through the site's upload repository; when that repository is disabled the standard file pickers stay in place.
* The QuickClip note and the transcript are returned as editor fields `quickclip` and `transcript` in `mod_assign_get_submission_status`, which the Moodle app uses.
* New `snippet_manager::get_criteria()` lists the criteria of the active rubric or marking guide.

## 0.3.0

* The transcript option "Moodle AI" is replaced by "Whisper-compatible service", because the AI subsystem offers no speech-to-text action. Sites that had chosen it are switched to "Off" by the upgrade; set the service URL and switch transcripts on again.
* The upgrade copies existing assignment snippets into the assignment settings (plugin setting `bank`) so that backups include them. The copy is kept up to date by `snippet_manager`; do not edit it directly.
* Snippet references in `snippetsjson` may carry id 0 after a restore from another site. They keep their category and point adjustment but no longer link to a snippet.
* New web services `assignfeedback_quickclip_get_snippets`, `_save_snippet`, `_delete_snippet`, `_reorder_snippets`, `_get_analytics` and `_draft_announcement`.
* New classes `\assignfeedback_quickclip\bank\bank_mirror`, `\assignfeedback_quickclip\bank\announcement_writer`, `\assignfeedback_quickclip\media\transcriber` and the ad hoc task `\assignfeedback_quickclip\task\transcribe_voice_note`.

## 0.2.0

No database changes. The upgrade registers the new `snippets` cache definition.

New PHP APIs for other plugins and later stages:

* `\assignfeedback_quickclip\bank\snippet_manager` for the snippet library and placeholders.
* `\assignfeedback_quickclip\bank\analytics_engine` for class insights.
* `\assignfeedback_quickclip\media\audio_processor` for voice note checks.

## 0.1.0

First release. No upgrade steps.
