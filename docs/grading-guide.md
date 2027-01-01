# Grading with QuickClip

How graders work with snippets, voice notes, screen clips and class insights, and what students see. Settings
are described in the [reference](reference.md).

## Grading a submission

1. In the assignment settings, under *Feedback types*, select **QuickClip** and choose where snippets go: the QuickClip
   feedback card, or the standard feedback comments.
2. Open a submission in the grader. The **QuickClip feedback** drawer is in the grading panel above the QuickClip note.
3. Search for a snippet, or filter by category or library, and select **+** to insert it. The name and grade of the
   student are filled in, and a snippet with a point adjustment changes the grade if the assignment allows it.
4. Add snippets with **Add snippet**, or select text in the feedback editor and choose **Save to QuickClip**.
5. To change the order, drag a snippet by its handle, or select **Move snippet** (the arrows icon) and choose its new
   place. Snippets move within their own library, and the order is saved at once for everyone who uses that library.
6. On **Voice & clips**, record a voice note and attach annotated screen clips. They are saved with the grade.
7. Open **Class pulse** to see the most frequent issues of the assignment and to draft an announcement to the class.

The **Rubric** tab appears if the assignment uses a rubric or marking guide. It groups snippets by the criterion they
are linked to and jumps to the rubric.

## Keyboard shortcuts

| Shortcut | Action |
| --- | --- |
| Alt+Q | Open the drawer and focus the search; Enter inserts the first match |
| 1 to 9 | Insert the snippet pinned to that key (Alt+1 to Alt+9 inside the editor) |
| Alt+R | Start or stop a voice note |
| Alt+S | Save and show the next student |
| Alt+Up, Alt+Down | On the **Move snippet** button of a snippet: move the snippet one place up or down |

## Snippet placeholders

Snippets can use `{{firstname}}`, `{{lastname}}`, `{{fullname}}`, `{{grade}}`, `{{maxgrade}}`, `{{attemptnumber}}` and
`{{criterion_name}}`. The last one is the name of the rubric or marking guide criterion the snippet is linked to. Values
are escaped before they are inserted. While an assignment is marked anonymously, the three name placeholders stay empty
for every grader.

When feedback is saved, the category and point adjustment of each snippet are stored with it. Later changes to the
library therefore never change feedback a student has already received.

## Exporting and importing a library

Select **Export or import snippets** (the two arrows in the header of the drawer), choose the library and select
**Download file**. To import, choose the library, the file and the import mode, check the summary and select **Import**.

The file is a JSON document with the snippets of one library in their order: title, text, text format, category, point
adjustment, pinned key and the name of the linked criterion. The export adds no student, grader, course or site details.

| Import mode | Effect |
| --- | --- |
| Merge (default) | Snippets whose title is not in the library yet are added at its end. Snippets already in the library stay as they are. |
| Replace | The library matches the file afterwards. Snippets with the same title are updated and keep their class insight counts, new ones are added, snippets missing from the file are deleted, and the order follows the file. |

Titles are matched without regard to case. A pinned key that another snippet of the library already uses is left off the
imported snippet. Linked criteria are matched by name against the rubric or marking guide of the assignment from which
the import is started; without a match, the snippet is imported without a link. A file holds up to 500 snippets. If one
snippet in the file is not valid, nothing is imported and the message names that snippet.

Any grader can export the libraries they see. Importing needs the same capability as editing the library:
`manageownsnippets` for *My snippets*, `managesharedsnippets` for the assignment and course, and
`managecategorysnippets` for the department.

## Voice note transcripts

If transcripts are switched on and a grader saves a voice note without typing a transcript, an ad hoc task sends the
recording to the configured service and stores the result as an editable draft. The grading form marks the draft. The student does not see it before a grader
has checked it and saved the form. The task never replaces text typed by
the grader, skips notes that were replaced in the meantime, and is retried by cron if the service is unavailable. The
course language is sent to the service if the course forces one.

Requests use the HTTP client of Moodle, so the site proxy and the blocked hosts under *HTTP security* apply. A service
on an internal address may have to be allowed there.

## What students see

Once feedback is released, students see a summary such as "2 feedback notes · 1 voice clip (0:38) · 1 screen clip" on
the assignment page. Expanding it shows the feedback card: categories, the note, the voice note with playback at 1×,
1.25× and 1.5× speed and a collapsible transcript, and screen clips that open enlarged.

With a marking workflow, nothing is shown until the feedback is released, and voice notes and screen clips cannot be
downloaded before that either. The same is true while the mark of the student is hidden in the gradebook. The Moodle App shows the note, the transcript, the voice note and the screen clips.
