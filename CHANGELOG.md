# Changelog

All notable changes to `assignfeedback_quickclip` are listed here. Versions follow semantic versioning.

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
