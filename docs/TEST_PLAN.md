# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3 with PHP 8.1 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `mod/assign/feedback/quickclip` (from Moodle 5.1 on `public/mod/assign/feedback/quickclip`), installed under *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- A microphone. Chrome can also pretend to have one: start it with `--use-fake-device-for-media-stream
  --use-fake-ui-for-media-stream`.
- HTTPS or `localhost`. Browsers give no access to the microphone on other addresses.

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php mod/assign/feedback/quickclip/tests/real/seed.php --students=120 --graded=80 --password=choose-one
```

Delete the course and the people `qc_...` afterwards.

## Test data

| Data | Content |
|---|---|
| Course QCLIP, "Lab course A & B" | six separate groups, one named `Lab "B" & <i>co</i>` |
| "Lab report: p<0.05" | 120 submissions, 80 marked, each with a note, two snippets, a voice note of one second and a transcript |
| "Blind essay" | 120 submissions, names hidden from graders |
| Snippets | 60 of the department, 60 of the course, 40 of the assignment, 40 of `qc_teacher`, all with "n<30" |
| `qc_teacher` | teacher with editing rights |
| `qc_tutor`, `qc_nogroup` | non-editing teachers, one in the second group, one in no group |
| `qc_s1` to `qc_s120` | learners, names such as `Ann "Nan" & Co`, Łukasz, محمد and 王 |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite assignfeedback_quickclip_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_less_than_sign_in_texts` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@assignfeedback_quickclip` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the plugin, with Node 22.15 or newer | no failures |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 mod/assign/feedback/quickclip` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit, browser or JavaScript test.

## Short round

- [ ] TP-01 As `qc_teacher`, open the submission of `qc_s90`. The QuickClip drawer lists the snippets of four libraries.
- [ ] TP-02 Search for "n<30" and insert a snippet. The name of the learner stands in place of `{{firstname}}`. (automatic)
- [ ] TP-03 Record ten seconds, listen, *Save voice note*, save the grade. (automatic)
- [ ] TP-04 As `qc_s90`, open the assignment. Note, snippet and player are there, the recording can be heard. (automatic)
- [ ] TP-05 Take a screen clip, draw an arrow and save. The learner sees the picture.
- [ ] TP-06 Add the snippet "p<0.05 & more". Title and text are complete in the list. (automatic)
- [ ] TP-07 Open *Class pulse*. The most common issues are listed with their share. (automatic)
- [ ] TP-08 Press the shortcut for *Save and show next* after typing in the editor. The text is stored. (automatic)
- [ ] TP-69 Slow down the network in the developer tools of the browser ("Slow 3G") and open the grading page. As soon as the editor
  is there, insert *Base case missing* and press Alt+S at once. The next student appears, and the note of the first one has no "s" at
  its end. (automatic)
- [ ] TP-09 Open "Blind essay". No name appears in the drawer, in snippets or in file names.
- [ ] TP-10 Look at the grading page in dark mode. Text on coloured buttons is readable.
- [ ] TP-11 On Moodle 4.5, open the drawer, *Class pulse*, *Export or import snippets* and *Add snippet* at 390 and 1366 pixels. Badges have colours, icon
  buttons show no extra text, fields have a frame and gaps look like on Moodle 5.3.
- [ ] TP-12 Limit the connection to "Slow 4G" in the developer tools, open the grading page and go to the next learner without a change.
  Moodle does not ask about unsaved changes. Type a grade and go on: now it asks.
- [ ] TP-13 Double-click *Add snippet*, *Save snippet* and the insert button. One dialogue opens, one snippet is stored, the text
  is in the note once and the grade changes once. (automatic)

## Marking, as teacher

- [ ] TP-20 Let a recording run until the longest time. It stops by itself and can be saved.
- [ ] TP-21 *Record again* replaces the recording. Only the new one is stored.
- [ ] TP-22 Upload a recording instead of recording one. A file over the upload limit of the site is refused with the limit.
- [ ] TP-23 Change a snippet after it was used. Feedback already given stays as it was. (automatic)
- [ ] TP-24 With point adjustments on, insert a snippet with -0.5. The grade follows, never below 0. (automatic)
- [ ] TP-25 Move a snippet with the keyboard and with *Move snippet*. (automatic)
- [ ] TP-26 Export the course library, import it in the other assignment with *Merge*, then with *Replace*. The preview names
  what will be added, changed and deleted. (automatic)
- [ ] TP-27 With marking workflow, the learner sees note and recording only after the release. (automatic)
- [ ] TP-28 Save a note with a snippet, a recording and a clip and the grade 71. Then save another grade for the same learner without
  opening QuickClip: in GradeFlow, in the table of all submissions with quick grading, with the offline grading worksheet, and with
  `mod_assign_save_grade` without `plugindata`. Note, snippet, recording and clip are still there each time. (automatic, except GradeFlow)
- [ ] TP-29 Empty the note in the grading page and save. The note is gone, recording and clip stay until they are deleted too.
  (automatic)
- [ ] TP-35 Save a recording of 40 seconds. Set *Longest voice note* to 30 seconds, change one word of the note and save. The
  recording is still there. A new one of 40 seconds is refused. (automatic)
- [ ] TP-36 With transcripts on, save a recording and run the task. Replace the recording without touching the transcript and save.
  The learner does not see the old text, and a new draft appears after the next run. (automatic)
- [ ] TP-37 Make a clip of a page that is more than 16,000 pixels high and attach it. A message says that it is too large.
  Cropped to a part, it can be attached. (automatic)

## Groups and hidden names

- [ ] TP-30 `qc_tutor` sees and marks learners of the second group only. *Class pulse* counts only them (14 of 80).
- [ ] TP-31 As `qc_tutor`, open the address of a voice note of another group. It is refused. (automatic)
- [ ] TP-32 `qc_nogroup` gets no list of learners, and *Class pulse* counts nobody.
- [ ] TP-33 `qc_s8` hears the own voice note. The same address is refused for `qc_s7`. (automatic)
- [ ] TP-34 In "Blind essay", insert a snippet with `{{fullname}}`. The place stays empty. (automatic)
- [ ] TP-38 As `qc_s8`, copy the address of the own voice note. Hide the mark of `qc_s8` in the gradebook. The feedback is gone from
  the page of the assignment, and the address is refused. Show the mark again: both work. (automatic)
- [ ] TP-39 Mark two learners one after the other. Neither sees a text, name or recording of the other. (automatic)

## Refused access

- [ ] TP-40 As a learner, call any function named `assignfeedback_quickclip_...`. All refuse.
- [ ] TP-41 As `qc_tutor`, change a course snippet and a private snippet of `qc_teacher`. Both refuse. (automatic)
- [ ] TP-42 Save a snippet with a title of 100,000 characters and with 1e300 points. Both refuse.
- [ ] TP-43 Import a file that is not a library. The message says so, nothing changes. (automatic)

## Failures

- [ ] TP-50 Refuse the microphone. The drawer explains why it cannot record and offers the upload. (automatic)
- [ ] TP-51 Switch the network off after recording and save. The recording stays, a message appears, and saving works after the
  network is back. (automatic)
- [ ] TP-57 Switch the network off during a recording and click *Stop*. The recording is in the preview and can be saved after
  the network is back. (automatic)
- [ ] TP-58 Click *Record* and go to the next student while the browser asks for the microphone, then allow it. Nothing is
  recorded, and the sign for the microphone goes out. (automatic)
- [ ] TP-52 End the session in a second tab, then save a snippet. The text stays in the form, the page does not change to the
  login page. (automatic)
- [ ] TP-53 Slow the network down to 8 seconds per request and click *Save voice note* twice. One file is stored.
- [ ] TP-54 Save the grade while a recording runs or waits in the preview. A message asks to save or remove it first. Choose
  another learner instead: Moodle asks about unsaved changes, and *Save and continue* shows the same message. (automatic)
- [ ] TP-55 With transcripts on, stop the transcription service. The voice note is stored, the task tries again later.
  (automatic)
- [ ] TP-56 Open the same submission in two tabs and save both. The second one wins, as for all feedback in the grading form of
  Moodle, which gives no warning there.
- [ ] TP-59 End the session in a second tab during a recording, stop and save the voice note. The message explains how to keep the
  recording: with the menu of its player it can be saved as a file. (automatic)
- [ ] TP-65 Slow the network down, click *Save voice note* and at once *Save changes*. A message asks to wait. After the voice note
  has appeared, the grade can be saved, and the learner hears it. (automatic)
- [ ] TP-66 Click *Save voice note* on a slow network, record another one before the first has arrived. The second stays in the
  preview and can be saved. (automatic)
- [ ] TP-67 Switch the network off and click *Delete*, *Edit*, *Move*, *Export or import snippets* and *Class pulse*. Each says that
  the server cannot be reached. Inserting still works. (automatic)

## Copies and deletion

- [ ] TP-60 Back up QCLIP with user data and restore it twice as new courses. Each copy has the 80 marked submissions with
  voice notes and the 40 snippets of the assignment. (automatic)
- [ ] TP-61 Duplicate "Lab report: p<0.05". The copy has the 40 snippets and no feedback. (automatic)
- [ ] TP-62 Export the personal data of `qc_s5`. Note, transcript and voice note are in it.
- [ ] TP-63 Delete the personal data of `qc_s5`. The voice note is gone from the file table too. (automatic)
- [ ] TP-64 Reset the course with *Delete all submissions*. Feedback, files and counts are gone, snippets stay. (automatic)
- [ ] TP-68 Give a new user a personal snippet, delete the user, run the task *Cleanup contexts* and delete any activity. The snippet is
  gone from `assignfeedback_quickclip_bank`. (automatic)

## Real test

Use the data of the script with 120 learners.

1. Mark 20 submissions one after the other as `qc_teacher`, each with two snippets and a real recording of 30 seconds.
2. Let `qc_tutor` mark the second group at the same time.
3. Cut the network once during a recording and once during the upload. No recording may be lost.
4. Listen to three recordings as learners, on a phone too.
5. Open *Class pulse* and draft an announcement.

Figures from version 0.7.4, Moodle 5.3 with PostgreSQL, Chrome 156, on a laptop:

| What | Measured | Limit |
|---|---|---|
| List of 200 snippets | 0.1 to 0.2 s | 1 s |
| *Class pulse* for 80 marked submissions | 0.1 s | 1 s |
| List of 120 submissions | 2.2 s until the page is ready | 5 s |
| Backup and restore with 80 voice notes | 1.7 s and 2.7 s | 30 s |

## Tracing a problem

- No drawer: QuickClip is switched off in the settings of the assignment.
- No recording: look at the lock in the address bar, the permission for the microphone and the address (HTTPS).
- No transcript: *Site administration > Server > Tasks > Logs* shows the answer of the service.
- Missing snippets: the four libraries belong to the person, assignment, course and department. The filter may hide them.
- Tables: `assignfeedback_quickclip_bank` holds the snippets, `assignfeedback_quickclip_grade` the feedback.
- A report needs the versions of Moodle, plugin and browser, the settings of the assignment, the group mode and the browser
  console.
