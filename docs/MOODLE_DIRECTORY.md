# Listing for the Moodle Marketplace

## Name

QuickClip Snippets & Voice Assignment Feedback

## Short summary

Assignment feedback plugin for Moodle: a comment bank with keyboard shortcuts, voice notes recorded in the browser and marked screenshots, inside the grading page. For teachers and marking teams, Moodle 4.5 to 5.3.

## Description

"Please give a source for this claim." You have written this under thirty essays today, and there are ten more to go.

QuickClip keeps such comments for you. It adds a drawer to the page where you grade Moodle assignments. In it are your usual comments, a button to record your voice and a tool for marked screenshots. It is made for teachers and assistants who grade many submissions, alone or as a team.

**Essay number 31**

You pinned the comment about sources to key 1. You wrote it once, with a placeholder for the first name. Now you press 1, and the feedback reads "Mara, please give a source for this claim." If the cursor is already in the text editor, it is Alt and 1.

The argument in the middle is muddled, and that is easier to say than to write. Press Alt+R, talk for 38 seconds, press it again. Then Alt+S saves the grade and opens essay 32.

Mara finds one card on the assignment page with your comment, the voice note and, if you typed one, its transcript. It is also shown in the Moodle app. If you use a marking workflow, the card stays closed until you release the feedback.

**When four people mark the same assignment**

Comments can belong to you alone, to the assignment, to the course or to the whole department. Assistants without editing rights can use the shared ones but not change them. A library can be saved as a file and loaded into next year's assignment.

The tab Class pulse shows which problems came up most often. It can draft an announcement about them. You read it, change it and post it yourself, or you leave it.

**Can a comment take off points?**

Yes, if you switch this on for the assignment. A comment can carry -2, for example. It changes the grade only with simple grading. With a rubric or a marking guide the points are shown, but you still set the grade yourself.

**Recording**

Your site needs HTTPS, and the browser asks for permission to use the microphone. A note may last 90 seconds; the administrator can allow up to five minutes. If recording is not possible, upload a file instead.

I tried QuickClip with 120 submissions and 200 comments, in Chrome and Firefox. I have not tried it in Safari, on phones, with a screen reader or with a real speech service.

**Does a recording leave our server?**

Not unless your administrator sets it up. There are two extras. Transcripts can be drafted by a speech service whose address you enter, and this can be one on your own server. It then receives the voice note, and students see the draft only after a grader has checked it. The announcement can be drafted by the AI provider of your site. It gets the name of the assignment and the titles of the most frequent comments, nothing about students. Both can stay off; without a provider, a fixed template writes the announcement.

Feedback, recordings and screenshots are stored in Moodle with the submission, and the Privacy API exports and deletes them with it.

**Where to tick the box**

It works on its own, without any other plugin. After installing it, open the settings of an assignment and tick QuickClip under Feedback types. If you want it in every new assignment, there is a default under Site administration > Plugins > Activity modules > Assignment > Feedback plugins.

One thing to remember when you move courses: your own comments and those of the course and department are not part of an assignment backup. Take them along as a file.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Have I not written this before? A comment written for the 31st time becomes the key 1, which inserts it with the name of the student. Or say it in 38 seconds, or show it on a marked screen clip.
2. The marking page of a Moodle assignment with the QuickClip panel: saved comments with type and points, a search field, and a button that puts a comment into the feedback.
3. What the student sees: the grade, the written feedback, a voice note with player and transcript, and a small picture of the marked code.
4. Class pulse: the four most frequent problems of 13 students with their share, and a table that compares how two teachers mark.
5. The dialog to export the saved comments as a file or import one, with a preview of what is new, changed or there already.

## Tags

assignment feedback, comment bank, audio feedback, voice comments, grading, marking, annotated screenshots, rubric

## Links

- Source code: https://github.com/Fliega/moodle-assignfeedback_quickclip
- Documentation: https://github.com/Fliega/moodle-assignfeedback_quickclip#readme
- Issue tracker: https://github.com/Fliega/moodle-assignfeedback_quickclip/issues
