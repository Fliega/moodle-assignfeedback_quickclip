# Upgrading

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
