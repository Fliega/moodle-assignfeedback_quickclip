@mod @mod_assign @assignfeedback @assignfeedback_quickclip
Feature: Teachers set up QuickClip for each assignment
  In order to match QuickClip to the way my course gives feedback
  As a teacher
  I need to switch QuickClip and its features on or off for each assignment

  Background:
    Given the following "users" exist:
      | username | firstname | lastname  | email                |
      | teacher1 | Sarah     | Whitfield | teacher1@example.com |
      | student1 | Lukas     | Brenner   | student1@example.com |
    And the following "courses" exist:
      | fullname                    | shortname |
      | Introduction to Programming | CS101     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CS101  | editingteacher |
      | student1 | CS101  | student        |
    And the following "activities" exist:
      | activity | course | name          | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | submissiondrafts |
      | assign   | CS101  | Recursion lab | 1                                   | 1                               | 0                |
    And the following "mod_assign > submissions" exist:
      | assign        | user     | onlinetext                          |
      | Recursion lab | student1 | def total(items): return sum(items) |

  Scenario: Per-assignment options are saved
    Given I am on the "Recursion lab" "assign activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | QuickClip             | 1                 |
      | Insert snippets into  | Feedback comments |
      | Voice notes           | No                |
      | Screen clips          | Yes               |
    And I press "Save and display"
    And I am on the "Recursion lab" "assign activity editing" page
    Then the following fields match these values:
      | QuickClip            | 1                 |
      | Insert snippets into | Feedback comments |
      | Voice notes          | No                |
      | Screen clips         | Yes               |

  Scenario: Point adjustments can only be switched on when the site allows them
    Given I am on the "Recursion lab" "assign activity editing" page logged in as teacher1
    Then I should not see "Point adjustments from snippets"
    And the following config values are set as admin:
      | allowdeltas | 1 | assignfeedback_quickclip |
    And I am on the "Recursion lab" "assign activity editing" page
    And I should see "Point adjustments from snippets"

  @javascript
  Scenario: The grading form only shows QuickClip where it is enabled
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    When I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    Then "QuickClip feedback" "assignfeedback_quickclip > drawer" should not exist
    And I am on the "Recursion lab" "assign activity editing" page
    And I expand all fieldsets
    And I set the field "QuickClip" to "1"
    And I press "Save and display"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And "QuickClip feedback" "assignfeedback_quickclip > drawer" should exist

  @javascript
  Scenario: Voice notes and screen clips are hidden when the site switches them off
    Given the following config values are set as admin:
      | allowvoice | 0 | assignfeedback_quickclip |
      | allowclips | 0 | assignfeedback_quickclip |
    And the following "activities" exist:
      | activity | course | name         | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | submissiondrafts |
      | assign   | CS101  | Sorting quiz | 1                                   | 1                                | 0                |
    And I am on the "Sorting quiz" Activity page logged in as teacher1
    And I change window size to "large"
    When I go to "Lukas Brenner" "Sorting quiz" activity advanced grading page
    Then "QuickClip feedback" "assignfeedback_quickclip > drawer" should exist
    And "Voice & clips" "button" should not exist in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Transcript"
