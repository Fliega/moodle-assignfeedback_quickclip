@mod @mod_assign @assignfeedback @assignfeedback_quickclip @javascript
Feature: Graders record voice notes in the QuickClip drawer
  In order to give spoken feedback
  As a teacher
  I need recordings that are not lost when something goes wrong

  Background:
    Given the following "users" exist:
      | username | firstname | lastname  |
      | teacher1 | Sarah     | Whitfield |
      | student1 | Lukas     | Brenner   |
      | student2 | Mira      | Osei      |
    And the following "courses" exist:
      | fullname                    | shortname |
      | Introduction to Programming | CS101     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CS101  | editingteacher |
      | student1 | CS101  | student        |
      | student2 | CS101  | student        |
    And the following "activities" exist:
      | activity | course | name          | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | submissiondrafts |
      | assign   | CS101  | Recursion lab | 1                                   | 1                                | 0                |
    And the following "mod_assign > submissions" exist:
      | assign        | user     | onlinetext                                          |
      | Recursion lab | student1 | def total(items): return items[0] + total(items[1:]) |
    And I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And I click on "Voice & clips" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: A recording stays when its upload fails and reaches the student afterwards
    Given the browser has a working microphone for QuickClip
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    And I wait "3" seconds
    And I click on "Stop" "button" in the "[data-region='recorder']" "css_element"
    And the connection is lost during the next QuickClip upload
    And I press "Save voice note"
    Then I should see "The server cannot be reached at the moment"
    And "Save voice note" "button" should be visible
    When I press "Save voice note"
    Then "Save voice note" "button" should not be visible
    And "[data-region='voice-files'] audio" "css_element" should exist
    And I set the field "Transcript" to "The mean is wrong, p<0.05 and n<30."
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I am on the "Recursion lab" Activity page logged in as student1
    And I expand the QuickClip feedback
    And "audio.qclip-audio" "css_element" should exist
    And I click on "Transcript" "text" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "The mean is wrong, p<0.05 and n<30."

  Scenario: The grade is not saved while a recording is not saved yet
    Given the browser has a working microphone for QuickClip
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    And I wait "2" seconds
    And I press "Save changes"
    Then I should see "There is a recording that is not saved yet"
    When I click on "Stop" "button" in the "[data-region='recorder']" "css_element"
    And I press "Save changes"
    Then I should see "There is a recording that is not saved yet"
    And "Save voice note" "button" should be visible
    When I click on "[data-action='next-user']" "css_element"
    And I click on "Save and continue" "button" in the "Unsaved changes" "dialogue"
    Then "Save voice note" "button" should be visible
    And I should see "There is a recording that is not saved yet"
    When I press "Record again"
    And I press "Save changes"
    Then I should see "The changes to the grade and feedback were saved"
    And I should not see "There is a recording that is not saved yet"

  Scenario: A recording is kept when the connection is lost before it is stopped
    Given the browser has a working microphone for QuickClip
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    And I wait "2" seconds
    And the connection is lost beside the QuickClip drawer
    And I click on "Stop" "button" in the "[data-region='recorder']" "css_element"
    Then "Save voice note" "button" should be visible
    And I should see "Record" in the "[data-region='record-label']" "css_element"
    When I press "Save voice note"
    Then I should see "The server cannot be reached at the moment"
    And "Save voice note" "button" should be visible

  Scenario: Recording works again after the browser could not start it
    Given the browser has a working microphone for QuickClip
    And the browser cannot start the next QuickClip recording
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    Then I should see "This browser cannot record audio"
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    And I wait "2" seconds
    And I click on "Stop" "button" in the "[data-region='recorder']" "css_element"
    Then "Save voice note" "button" should be visible

  Scenario: No recording starts for a student whose page was left
    Given the browser has a working microphone for QuickClip
    And the permission for the QuickClip microphone takes "4" seconds
    When I start a QuickClip recording and go to the next student before the microphone is allowed
    Then the QuickClip microphone should be off

  Scenario: The drawer says why it cannot record when the microphone is blocked
    Given the browser has a blocked microphone for QuickClip
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    Then I should see "access to it was blocked"
    And "Save voice note" "button" should not be visible

  Scenario: A snippet stays in its form when the session has ended
    When I click on "Snippets" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I click on "Add snippet" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Title" in the "Add snippet" "dialogue" to "Long thought"
    And I set the field "Text" in the "Add snippet" "dialogue" to "A text that took ten minutes."
    And the session of "teacher1" ends beside the QuickClip drawer
    And I click on "Save snippet" "button" in the "Add snippet" "dialogue"
    Then I should see "Your login has ended, so nothing was saved" in the "Add snippet" "dialogue"
    And the field "Title" in the "Add snippet" "dialogue" matches value "Long thought"

  Scenario: The login ends while a voice note is being recorded
    Given the browser has a working microphone for QuickClip
    When I click on "Record" "button" in the "[data-region='recorder']" "css_element"
    And I wait "2" seconds
    And the session of "teacher1" ends beside the QuickClip drawer
    And I click on "Stop" "button" in the "[data-region='recorder']" "css_element"
    And I press "Save voice note"
    Then I should see "Your login has ended, so nothing was saved"
    And "Save voice note" "button" should be visible
    And I should not see "Voice note saved"
