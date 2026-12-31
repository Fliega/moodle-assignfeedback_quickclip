<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Have I not written this before? A comment written for the 31st time becomes the key 1, which inserts it with the name of the student. Or say it in 38 seconds, or show it on a marked screen clip."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-assignfeedback_quickclip/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/grading-guide.md"><img src="docs/images/button-guide.svg" width="150" alt="Grading guide"></a>
</p>

QuickClip puts a drawer into the grading page of Moodle assignments. Your usual comments are in it, and it records your voice and
your screen. Most of it works from the keyboard:

| Press | and |
|---|---|
| <kbd>1</kbd> to <kbd>9</kbd> | the comment you pinned to that key is inserted, with the name of the student |
| <kbd>Alt</kbd> <kbd>Q</kbd> | you search all comments, <kbd>Enter</kbd> takes the first one |
| <kbd>Alt</kbd> <kbd>R</kbd> | you talk, and press again to stop |
| <kbd>Alt</kbd> <kbd>S</kbd> | the grade is saved and the next student opens |

### And the student?

<img src="docs/screenshots/student-feedback.png" width="440" alt="Feedback of a student: two labels, the note, a voice note of 38 seconds with its transcript, and a screen clip">

One card with everything: note, voice, transcript, screen clip. With a marking workflow it stays closed until you release it.

### And my colleagues?

A comment can belong to you, to the assignment, the course or the department. *Class pulse* shows which problems came up most, and
drafts an announcement about them. You read it and post it, or you do not.

<details>
<summary><b>Does anything leave my site?</b> Not by default.</summary>

<br>

Recording and screen clips work without an outside service. Two extras can send data, if they are set up:

- **Transcripts** (off by default): the voice note goes to the speech service your administrator enters. Students see the draft only
  after a grader has checked and saved it.
- **Draft of an announcement:** the AI provider of the site gets the name of the assignment and the titles of the most frequent
  comments. No student data. Without a provider, a template is used.

</details>

<details>
<summary><b>What it cannot do</b>: change rubric scores, or record without HTTPS</summary>

<br>

- A comment can carry points, such as -2. They change the grade only with simple grading, not with a rubric or marking guide.
- Recording needs HTTPS and permission for the microphone or the screen. Existing files can be uploaded instead.
- Moodle has no speech-to-text of its own, so transcripts need a separate service, and notes over 25 MB are not transcribed.

</details>

### Install

Moodle 4.5 to 5.3. Upload the [ZIP](https://github.com/Fliega/moodle-assignfeedback_quickclip/releases) under *Site administration >
Plugins > Install plugins*. Then tick *QuickClip* under *Feedback types* in an assignment.

## Quality

<details>
<summary>135 unit tests, and an assignment with 120 submissions and 200 comments. Not tried on Safari, phones or a real speech service.</summary>

<br>

| What | How much (version 1.0.1; the rows marked * were measured with earlier versions) |
|---|---|
| Unit tests | 135 tests with 602 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 33 scenarios with 631 steps in Chrome on Moodle 4.5 and 5.3 |
| JavaScript tests | 58 tests, also with a server that refuses, hangs or has ended the login |
| Data * | 120 submissions, 80 of them marked with voice notes, 200 snippets in four libraries, backup, restore, copy of an activity and course reset |
| Roles * | grader, two non-editing teachers with and without a group, learners and anonymous marking, also with voice notes of other people |
| Recording * | sound from the test microphone of Chrome, a blocked microphone, a file of 18 MB and one over the upload limit |
| Outages * | cut connection and ended session during an upload, answers after 6 seconds, a transcription service that refuses, hangs or answers with an error |

The figures of the trials come from version 0.7.4, before the corrections of 1.0.1. Not tested: this version in Firefox, Safari, phones, a real transcription service
and screen readers. Try it on your own site first; the
[test plan](https://github.com/Fliega/moodle-assignfeedback_quickclip/blob/main/docs/TEST_PLAN.md) has the cases.

</details>

---

<p align="center"><a href="docs/reference.md">Settings and reference</a> | <a href="CHANGELOG.md">Changes</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="CONTRIBUTING.md">Contribute</a> | <a href="LICENSE">GPL v3 or later</a>, by <a href="http://fliega.com">Fliega</a>, no warranty</p>
