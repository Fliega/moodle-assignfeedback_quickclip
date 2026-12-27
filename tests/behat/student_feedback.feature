@mod @mod_assign @assignfeedback @assignfeedback_quickclip @javascript
Feature: Students see QuickClip feedback as one card
  In order to understand my feedback
  As a student
  I need to see the snippets, notes and transcript my teacher gave me in one place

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

  Scenario: Feedback with several snippets and a transcript
    Given the following "activities" exist:
      | activity | course | name          | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | submissiondrafts |
      | assign   | CS101  | Recursion lab | 1                                   | 1                                | 0                |
    And the following "mod_assign > submissions" exist:
      | assign        | user     | onlinetext                                            |
      | Recursion lab | student1 | def total(items): return items[0] + total(items[1:]) |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | assignment    | title                | category | body                                                                |
      | assignment | Recursion lab | Base case missing    | improve  | {{firstname}}, add a base case for the empty list.                  |
      | assignment | Recursion lab | Slicing copies lists | critical | Each call to items[1:] copies the list. Pass an index instead.      |
      | assignment | Recursion lab | Clear variable names | strength | Well chosen variable names. The code reads easily.                  |
    And I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And I click on "Insert snippet Clear variable names" "button"
    And I click on "Insert snippet Base case missing" "button"
    And I click on "Insert snippet Slicing copies lists" "button"
    And I click on "Voice & clips" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Transcript" to "Good structure overall. Fix the base case and the slicing, then resubmit."
    And I set the field "Grade out of 100" to "64"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I am on the "Recursion lab" "assign activity" page
    And I navigate to "Submissions" in current page administration
    And I should see "3 feedback notes" in the "Lukas Brenner" "table_row"
    And I log out
    When I am on the "Recursion lab" Activity page logged in as student1
    Then I should see "3 feedback notes" in the "QuickClip Snippets & Voice" "table_row"
    And I expand the QuickClip feedback
    And I should see "Strength · 1" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Needs work · 1" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Critical error · 1" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Lukas, add a base case for the empty list." in the "QuickClip Snippets & Voice" "table_row"
    And I should not see "Good structure overall." in the "QuickClip Snippets & Voice" "table_row"
    And I click on "Transcript" "text" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Good structure overall. Fix the base case and the slicing, then resubmit." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: Students only see feedback once the marking workflow releases it
    Given the following "activities" exist:
      | activity | course | name         | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | markingworkflow | submissiondrafts |
      | assign   | CS101  | Sorting quiz | 1                                   | 1                                | 1               | 0                |
    And the following "mod_assign > submissions" exist:
      | assign       | user     | onlinetext                    |
      | Sorting quiz | student1 | Merge sort is O(n log n).     |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | assignment   | title               | category | body                             |
      | assignment | Sorting quiz | Complexity analysis | strength | Your Big O analysis is spot on. |
    And I am on the "Sorting quiz" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Sorting quiz" activity advanced grading page
    And I click on "Insert snippet Complexity analysis" "button"
    And I set the field "Grade out of 100" to "90"
    And I set the field "Marking workflow state" to "In review"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I log out
    And I am on the "Sorting quiz" Activity page logged in as student1
    And I should not see "1 feedback note"
    And I should not see "Your Big O analysis is spot on."
    And I log out
    And I am on the "Sorting quiz" Activity page logged in as teacher1
    And I go to "Lukas Brenner" "Sorting quiz" activity advanced grading page
    And I set the field "Marking workflow state" to "Released"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I log out
    When I am on the "Sorting quiz" Activity page logged in as student1
    Then I should see "1 feedback note" in the "QuickClip Snippets & Voice" "table_row"
    And I expand the QuickClip feedback
    And I should see "Your Big O analysis is spot on." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: Changing a snippet later does not change feedback already given
    Given the following "activities" exist:
      | activity | course | name          | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | submissiondrafts |
      | assign   | CS101  | Recursion lab | 1                                   | 1                                | 0                |
    And the following "mod_assign > submissions" exist:
      | assign        | user     | onlinetext                       |
      | Recursion lab | student1 | def total(items): return sum(items) |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | assignment    | title             | category | body                                 |
      | assignment | Recursion lab | Base case missing | improve  | Add a base case for the empty list. |
    And I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And I click on "Insert snippet Base case missing" "button"
    And I press "Save changes"
    And I click on "Edit snippet Base case missing" "button"
    And I set the following fields in the "Edit snippet" "dialogue" to these values:
      | Text     | Recursion needs a stopping condition. |
      | Category | Critical error                        |
    And I click on "Save snippet" "button" in the "Edit snippet" "dialogue"
    And I should see "Recursion needs a stopping condition." in the "Base case missing" "assignfeedback_quickclip > snippet"
    And I log out
    When I am on the "Recursion lab" Activity page logged in as student1
    And I expand the QuickClip feedback
    Then I should see "Needs work · 1" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Add a base case for the empty list." in the "QuickClip Snippets & Voice" "table_row"
    And I should not see "Recursion needs a stopping condition." in the "QuickClip Snippets & Voice" "table_row"
    And I should not see "Critical error" in the "QuickClip Snippets & Voice" "table_row"
