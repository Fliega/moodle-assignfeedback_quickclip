# Listing for the Moodle plugins directory

## Name

QuickClip Snippets & Voice Assignment Feedback

## Short summary

Assignment feedback plugin for Moodle 4.5 to 5.3: insert reusable comments from a shared comment bank, record audio feedback in the browser and attach annotated screenshots while grading. Beta release.

## Description

### Marking forty essays with the same ten comments

By the tenth submission, most markers have typed "please cite your sources" several times. Some keep a text file of standard comments and copy from it, but the file knows neither the student's name nor the rubric, and colleagues who mark the same assignment cannot use it.

QuickClip puts such comments into a drawer in the grading panel of the Moodle assignment. The same drawer records short voice notes and holds screenshots with arrows and boxes, for the points that are easier to say or show than to write.

### A comment bank with four levels

- My snippets belong to one marker
- Assignment and course libraries are shared by the marking team
- The department library belongs to a course category and is read-only for markers

A snippet has a category: strength, needs work, critical error or resource. It can be linked to a criterion of a rubric or marking guide. Placeholders fill in the first name, the grade or the attempt number of the student. Frequent snippets can be pinned to the keys 1 to 9, and search tolerates typing errors. A library can be downloaded as a file and imported in another assignment, with a summary of the changes before anything is saved.

### Audio feedback and marked screenshots

Voice notes are recorded in the browser, up to 90 seconds by default. The administrator can set the limit between 30 and 300 seconds. Markers can type a transcript for students who prefer to read. A screen clip shows a tab or window, or an uploaded image, and can be cropped and marked with a box, an arrow or a pen.

### What students receive

Students open one feedback card on the assignment page with the comments, the voice note with three playback speeds, its transcript and the screen clips. The Moodle App shows the feedback too. If the assignment uses a marking workflow, nothing is visible or can be downloaded before the feedback is released.

### Talking to the whole class

The Class pulse tab lists the most frequent issues in an assignment and compares how the members of the marking team use snippets and points. From this list, a marker can draft an announcement to the class, edit it and post it.

### Permissions

With the default roles, non-editing teachers keep their own snippets, insert shared ones and see the class overview. Editing teachers also maintain the course and assignment libraries. Only managers change the department library. Teachers decide for each assignment whether voice notes, screen clips and point adjustments are available.

### Data protection

Feedback, transcripts, recordings, screen clips and the record of which snippet was used for which student are stored in Moodle. The plugin implements the Moodle Privacy API, so this data is exported and deleted with the assignment data of the student. During anonymous marking, the name placeholders stay empty for every marker.

### Optional AI and transcription

Both functions depend on the setup of your site, and everything else works without them.

- Transcript drafts are off by default. An administrator can enter the address of a speech-to-text service with a Whisper-compatible API, which can run on your own server. The recording is then sent to that service. Students see the draft only after a marker has checked and saved it.
- The announcement draft uses the AI provider that an administrator has set up for text generation in Moodle. It receives the assignment name, the titles of the most frequent snippets, their share of submissions and the language, but no student data. Without a provider, a fixed template is used.

### Installation

1. Install the plugin and complete the upgrade.
2. Check the defaults under Site administration > Plugins > Activity modules > Assignment > Feedback plugins > QuickClip Snippets & Voice.
3. Open the settings of an assignment and select QuickClip under Feedback types.
4. Open a submission in the grader. The drawer is in the grading panel.

### Limits to know about

- This is a beta release. Try it on a test site first.
- Recording needs HTTPS, a current browser and permission to use the microphone or screen. Existing files can be uploaded instead.
- Point adjustments are off by default and change the grade only with simple direct grading. With a rubric or marking guide they are displayed, but do not alter the result.
- Personal, course and department libraries are not part of an assignment backup. Use the export for them.

## Tags

assignment feedback, comment bank, audio feedback, voice comments, grading, marking, annotated screenshots, rubric

## Links

- Source code: https://github.com/Fliega/moodle-assignfeedback_quickclip
- Documentation: https://github.com/Fliega/moodle-assignfeedback_quickclip#readme
- Issue tracker: https://github.com/Fliega/moodle-assignfeedback_quickclip/issues
