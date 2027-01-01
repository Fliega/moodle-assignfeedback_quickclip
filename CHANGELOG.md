# Changelog

All notable changes to `assignfeedback_quickclip` are listed here. Versions follow semantic versioning.

## 1.0.3

* Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.2

* Alt+S, Alt+Q and Alt+1 to Alt+9 typed a letter or digit into the feedback instead of doing their work when they were pressed right after the editor had appeared. They work from the first inserted snippet on.
* On slow connections, where the editor needs more than six seconds to load, these shortcuts never worked inside of it. The drawer waits for one minute now.

## 1.0.1

* A voice note or screen clip could still be opened by its address while the mark of the student was hidden in the gradebook. It is refused now, as the feedback itself is.
* After an administrator had set a shorter "Longest voice note", saving a grade again deleted recordings that were longer. The limit counts for new recordings only.
* When a voice note was replaced, the automatic transcript of the old one was stored as checked and shown to the student. It is removed now, and the new recording gets its own.
* A double click on "Save snippet" saved the snippet twice, and one on the insert button inserted the text twice and changed the grade twice. Double clicks on other buttons opened two dialogues or asked for two announcement drafts.
* A recording was lost when it was made while the one before was still being sent.
* A grade saved while a voice note or clip was still being sent left the file behind. Saving waits now, with a message.
* When the login has ended, the message says what to do with the recording and the texts. Before, it was "Web service is not available".
* Without a connection, most buttons of the drawer did nothing at all, and the list of snippets kept saying "Loading". Both say now that the server cannot be reached.
* The question before a snippet is deleted did not open when the connection was already lost. Its texts are loaded with the drawer now.
* A screen clip that was too large for the browser blocked the button "Attach clip" without a message.
* Titles with a "<", such as "p<0.05", were cut in class insights, announcement drafts and the export of personal data.
* Snippets of deleted people and deleted course categories stayed in the database. They are removed with the next deleted activity or course.
* A damaged WAV file caused a warning, and a prepared WebM file could use more than a gigabyte of memory.

## 1.0.0

Released on 2026-12-27. First stable version. The code is the same as in 0.7.4.

* All browser tests also run in Firefox now.

## 0.7.4

* A grade saved without the QuickClip fields no longer deletes the note and the snippets of a student. This happened with other grading tools, for example GradeFlow, and with the web services `mod_assign_save_grade` and `mod_assign_save_grades`. A field that is not sent, or cannot be read, now keeps its stored value. Empty fields of the grading form still clear it.
* On slow connections, Moodle asked about unsaved changes when a grader went to the next learner without having changed anything. This no longer happens.
* Resetting a course with "Delete all submissions" no longer deletes the snippets of its assignments. They go only with the assignment or the course.
* The snippets of a deleted course are removed from the database.
* A recording stays in the grading form when its upload fails, and can be sent again. Before, it was lost.
* A recording that was not saved is no longer lost without a word. Saving the grade stops with a message, and Moodle asks before another learner is shown or the page is left.
* A recording is kept when the connection is lost before it is stopped.
* The record button works again after the browser could not start a recording, and no recording starts for a student whose page was left while the browser asked for the microphone.
* Without a connection, the drawer says in a plain sentence that the server cannot be reached.
* Saving a snippet after the session has ended no longer replaces the grading page by the login page. The text stays in the form with a message.
* Snippets, titles and transcripts with a "<", such as "p<0.05", are kept. Before, the list of snippets stayed empty or the text was cut.
* A reply of the speech-to-text service with broken characters no longer stops the transcript.
* Text on coloured buttons is readable in dark mode.
* Moodle 4.5: the badge *Inserted* and the mark for unusual graders have their colours, the list of libraries looks like the other fields, and the button to remove a clip sits in its corner.

## 0.7.3

* Security: in assignments with separate groups, a grader could read the name and grade of students in other groups through the snippets service, and download their voice notes and clips. Both follow the group rules now.
* Class insights and announcement drafts count only the students a grader may see.
* The shortcut for "Save and show next" also saves text that was just typed in the feedback editor. Before, the grade was stored and the text was lost.
* Titles with characters such as `&` are shown correctly in class insights and announcement drafts.
* Category and point labels have enough contrast in Boost, and the icon buttons of a snippet are large enough for a finger.

## 0.7.2

* Security: a transcript drafted by the speech-to-text service stays hidden from the student until a grader has saved it with the grading form. Before, students could see an unchecked draft if the feedback was already released. The form marks such a draft.
* Drafts stored by earlier versions cannot be told apart from checked transcripts and stay visible.
* The privacy registry names everything an announcement draft sends to the AI provider: name of the assignment, snippet titles, their share of submissions and the language code.

## 0.7.1

* Security: the placeholders `{{firstname}}`, `{{lastname}}` and `{{fullname}}` stay empty while an assignment is marked anonymously. Before, they showed graders the name of the student.
* The log entry of an automatic transcript is marked as anonymous in assignments with anonymous marking.
* Class insights show personal snippets of other graders under a neutral title, and announcement drafts leave them out.
* An announcement is only drafted by the site AI provider for graders who may generate text in the editor (`aiplacement/editor:generate_text`). Others get the template.
* Feedback restored on the same site keeps its link to a course or department snippet only where the restored assignment can use that snippet. Text, category and point adjustment are kept in every case.
* The capability to view class insights is marked with the personal information risk.
* Behat faildump artefacts are named after the Moodle branch, PHP version and database.

## 0.7.0

* Export and import snippet libraries. **Export or import snippets** in the grading drawer downloads any library you see as a JSON file, and imports such a file into a library you manage.
* Two import modes: **Merge** adds snippets with new titles and keeps the rest, **Replace** makes the library match the file, updating snippets with the same title in place so their class insight counts stay. Before importing, the dialogue shows how many snippets will be added, changed and deleted.
* Files carry no student, grader, course or site details. Linked rubric and marking guide criteria travel by name and are linked again where the receiving assignment has a criterion of that name. Invalid files are refused as a whole, naming the snippet at fault.
* New web services `assignfeedback_quickclip_export_library` and `assignfeedback_quickclip_import_library`, and events `library_exported` and `library_imported`.

## 0.6.0

* Reorder snippets in the grading drawer: drag a snippet by its handle, or use **Move snippet** to pick its new place from a list. Alt+Up and Alt+Down on the move button move a snippet one place. The new order is shown at once, saved for everyone who uses the library, and announced to screen readers.
* Snippets move within their own library. Department snippets of a parent category keep the order set in that category, and dragging pauses while a search ranks the list.
* New event `snippets_reordered`, logged in the context of the library when its order changes.

## 0.5.0

* Behat features for the grading drawer (insertion with placeholders, search and filters, keyboard shortcuts, point adjustments, feedback comments as destination, adding, changing and deleting snippets, permissions, class pulse, collapsed state), the student feedback card (category pills, transcript, marking workflow release, frozen snippet categories) and the assignment settings.
* Behat data generator for snippets and snippet use, the steps `I expand the QuickClip feedback`, `the QuickClip note should contain` and `the feedback comments should contain`, and the selectors `assignfeedback_quickclip > drawer` and `assignfeedback_quickclip > snippet`.
* The search icon no longer overlaps the search text on Moodle 4.5.
* The record button keeps its label on one line, and the transcript field spans the drawer.
* Full README with screenshots, a grading guide, limitations and testing notes.
* Maturity raised to beta.

## 0.4.0

* Grading drawer in the QuickClip section of the grading panel with Snippets, Voice & clips, Rubric and Class pulse tabs.
* Fuzzy snippet search, category and library filters, one-click insertion into the QuickClip note or the feedback comments, and point adjustments applied to the grade field.
* Add, change and delete snippets from the drawer, and "Save to QuickClip" on text selected in the feedback editor.
* Keyboard shortcuts: Alt+Q search, 1 to 9 pinned snippets, Alt+R record, Alt+S save and show next.
* Voice recorder with live waveform, length limit, preview and silence trimming; screen capture with box, arrow, pen and crop tools. Recordings and clips are saved with the grade.
* Class pulse tab with the most frequent issues, grading consistency and a draft class announcement.
* Student feedback card rendered from a template, with playback speed for voice notes and enlarged screen clips.
* Moodle app support: note, transcript, voice note and screen clips.

## 0.3.0

* Web services for the grading drawer: list snippets with placeholders filled for a student, create, change, delete and reorder snippets, class insights, and a draft course announcement about the most frequent issues.
* The announcement is written by the site AI provider when text generation is available and the grader accepted the AI policy, otherwise from a template.
* Voice note transcripts are drafted in the background by a speech-to-text service with a Whisper-compatible API. Grader text is never replaced.
* Backup and restore of feedback, transcripts, voice notes, screen clips and snippet usage. Assignment snippets are included in every backup and duplicate, and restored feedback points at the restored snippets.
* QuickClip fields can be saved through `mod_assign_save_grade`.
* New event `transcript_drafted`.

## 0.2.0

* Snippet library service: personal, assignment, course and department scopes with their own capabilities, create, change, delete and reorder, cached per library.
* Placeholders `{{firstname}}`, `{{lastname}}`, `{{fullname}}`, `{{grade}}`, `{{maxgrade}}`, `{{attemptnumber}}` and `{{criterion_name}}` for rubric and marking guide criteria.
* Saving feedback stores the category and point adjustment of each snippet from the library and records snippet usage for class insights when they are enabled.
* Class insights: the five most frequent issues of an assignment and snippet use per grader, with graders flagged whose point adjustments differ clearly from the team.
* Voice notes are checked on save. Files that are not audio, or that run longer than the site limit, are not kept and the grader is told.
* Events for saved feedback and for created, changed and deleted snippets.
* Privacy API provider for student feedback and for graders' snippets and usage.

## 0.1.0

* New assignment feedback plugin `assignfeedback_quickclip`.
* Feedback note, voice note with transcript and screen clips in the grading form, with a summary such as "3 feedback notes · 1 voice clip (0:42)" for students and graders.
* Per-assignment options for where snippets are inserted, voice notes, screen clips and point adjustments, with site-wide defaults and limits.
* Database tables for the snippet library, feedback per graded submission and snippet usage.
* Capabilities for personal, shared and department snippets and for class insights.
* Voice notes and screen clips are only served to students once feedback is released. All QuickClip data of an assignment is removed when it is deleted.
