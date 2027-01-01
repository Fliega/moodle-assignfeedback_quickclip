@mod @mod_assign @assignfeedback @assignfeedback_quickclip @javascript
Feature: Graders give feedback with snippets from the QuickClip drawer
  In order to give detailed feedback quickly
  As a teacher
  I need to search, insert and manage reusable snippets while grading

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Sarah     | Whitfield | teacher1@example.com |
      | student1 | Lukas     | Brenner  | student1@example.com |
      | student2 | Amelia    | Hart     | student2@example.com |
    And the following "courses" exist:
      | fullname                     | shortname |
      | Introduction to Programming | CS101     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CS101  | editingteacher |
      | student1 | CS101  | student        |
      | student2 | CS101  | student        |
    And the following "activities" exist:
      | activity | course | name          | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | assignfeedback_quickclip_enabled | submissiondrafts |
      | assign   | CS101  | Recursion lab | 1                                   | 1                               | 1                                | 0                |
    And the following "mod_assign > submissions" exist:
      | assign        | user     | onlinetext                                        |
      | Recursion lab | student1 | def total(items): return items[0] + total(items[1:]) |
      | Recursion lab | student2 | def total(items): return sum(items)                |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | owner    | course | assignment    | title                | category | body                                                                                         | hotkey |
      | personal   | teacher1 |        |               | Base case missing    | improve  | {{firstname}}, your function never stops for an empty list. Add a base case first.           | 1      |
      | course     | teacher1 | CS101  |               | Clear variable names | strength | Well chosen variable names, {{firstname}}. The code reads easily.                           |        |
      | course     | teacher1 | CS101  |               | Recursion visualiser | resource | Step through your function at https://pythontutor.com to see each call on the stack.        |        |
      | assignment | teacher1 |        | Recursion lab | Slicing copies lists | critical | Each call to items[1:] copies the list. Pass an index instead to keep the solution linear. |        |

  Scenario: Insert a snippet with the student's name filled in and show it to the student
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    When I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    Then "QuickClip feedback" "assignfeedback_quickclip > drawer" should exist
    And I should see "Lukas, your function never stops for an empty list." in the "Base case missing" "assignfeedback_quickclip > snippet"
    And I should see "Key 1" in the "Base case missing" "assignfeedback_quickclip > snippet"
    And I click on "Insert snippet Base case missing" "button"
    And I should see "Inserted" in the "Base case missing" "assignfeedback_quickclip > snippet"
    And the QuickClip note should contain "Lukas, your function never stops for an empty list. Add a base case first."
    And I set the field "Grade out of 100" to "72"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I log out
    And I am on the "Recursion lab" Activity page logged in as student1
    And I should see "1 feedback note"
    And I expand the QuickClip feedback
    And I should see "Needs work · 1" in the "QuickClip Snippets & Voice" "table_row"
    And I should see "Lukas, your function never stops for an empty list. Add a base case first." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: Search and filter the snippet library
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I set the field "Search snippets" to "variable"
    Then I should see "Clear variable names" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Search snippets" to "stack"
    And I should see "Recursion visualiser" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Clear variable names" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Search snippets" to "quicksort"
    And I should see "No snippets match. Try another word or category." in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Search snippets" to ""
    And I click on "Critical error" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should see "Slicing copies lists" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I click on "All" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Snippet library" to "My snippets"
    And I should see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Clear variable names" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Slicing copies lists" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: Keyboard shortcuts search and insert pinned snippets
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Amelia Hart" "Recursion lab" activity advanced grading page
    When I press the alt q key
    And I type "variable"
    And I press the enter key
    Then the QuickClip note should contain "Well chosen variable names, Amelia."
    And I set the field "Search snippets" to ""
    And I click on "Snippets" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I press the 1 key
    And the QuickClip note should contain "Amelia, your function never stops for an empty list."
    And I should see "Inserted" in the "Base case missing" "assignfeedback_quickclip > snippet"

  Scenario: The save shortcut keeps the text of the feedback editor
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And I set the field "Grade out of 100" to "72"
    And I click on "Insert snippet Base case missing" "button"
    And the QuickClip note should contain "Lukas, your function never stops for an empty list."
    When I press the alt s key
    And I should see "Amelia Hart" in the "[data-region='user-info']" "css_element"
    And I log out
    And I am on the "Recursion lab" Activity page logged in as student1
    And I expand the QuickClip feedback
    Then I should see "Lukas, your function never stops for an empty list." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: Point adjustments of snippets change the grade when the assignment allows them
    Given the following config values are set as admin:
      | allowdeltas | 1 | assignfeedback_quickclip |
    And the following "activities" exist:
      | activity | course | name         | assignsubmission_onlinetext_enabled | assignfeedback_quickclip_enabled | assignfeedback_quickclip_deltas | submissiondrafts |
      | assign   | CS101  | Sorting quiz | 1                                   | 1                                | 1                               | 0                |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | owner    | assignment   | title               | category | body                                      | pointdelta |
      | assignment | teacher1 | Sorting quiz | Unstable sort       | critical | The sort does not keep equal keys in order. | -2.5       |
      | assignment | teacher1 | Sorting quiz | Complexity analysis | strength | Your Big O analysis is spot on.            | 1          |
    And I am on the "Sorting quiz" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Sorting quiz" activity advanced grading page
    And I set the field "Grade out of 100" to "80"
    When I click on "Insert snippet Unstable sort" "button"
    Then the field "Grade out of 100" matches value "77.5"
    And I should see "-2.5 pts" in the "Unstable sort" "assignfeedback_quickclip > snippet"
    And I click on "Insert snippet Complexity analysis" "button"
    And the field "Grade out of 100" matches value "78.5"

  Scenario: Snippets go into the feedback comments when the assignment asks for it
    Given the following "activities" exist:
      | activity | course | name           | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | assignfeedback_quickclip_enabled | assignfeedback_quickclip_destination | submissiondrafts |
      | assign   | CS101  | Linked lists   | 1                                   | 1                               | 1                                | comments                             | 0                |
    And I am on the "Linked lists" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Linked lists" activity advanced grading page
    When I click on "Insert snippet Clear variable names" "button"
    Then the feedback comments should contain "Well chosen variable names, Lukas."
    And the QuickClip note should not contain "Well chosen variable names"

  Scenario: Add, edit and delete snippets from the drawer
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Add snippet" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the following fields in the "Add snippet" "dialogue" to these values:
      | Title    | Missing docstring                                     |
      | Text     | Add a docstring that explains what the function returns. |
      | Category | Needs work                                            |
      | Library  | This course                                           |
    And I click on "Save snippet" "button" in the "Add snippet" "dialogue"
    Then I should see "Missing docstring" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should see "This course" in the "Missing docstring" "assignfeedback_quickclip > snippet"
    And I click on "Edit snippet Missing docstring" "button"
    And I set the field "Title" in the "Edit snippet" "dialogue" to "Missing function docstring"
    And I click on "Save snippet" "button" in the "Edit snippet" "dialogue"
    And I should see "Missing function docstring" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I click on "Delete snippet Missing function docstring" "button"
    And I click on "Delete" "button" in the "Delete snippet" "dialogue"
    And "Missing function docstring" "assignfeedback_quickclip > snippet" should not exist

  Scenario: Reorder a library with the Move snippet dialogue and the keyboard
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    And "Clear variable names" "assignfeedback_quickclip > snippet" should appear before "Recursion visualiser" "assignfeedback_quickclip > snippet"
    And "Move snippet Base case missing" "button" should not exist
    When I click on "Move snippet Recursion visualiser" "button"
    And I should see "Choose where Recursion visualiser goes in This course." in the "Move snippet" "dialogue"
    And I click on "To the top" "button" in the "Move snippet" "dialogue"
    Then "Recursion visualiser" "assignfeedback_quickclip > snippet" should appear before "Clear variable names" "assignfeedback_quickclip > snippet"
    And I reload the page
    And "Recursion visualiser" "assignfeedback_quickclip > snippet" should appear before "Clear variable names" "assignfeedback_quickclip > snippet"
    And I set the focus on the "Move snippet Recursion visualiser" "button"
    And I press the alt down key
    And "Clear variable names" "assignfeedback_quickclip > snippet" should appear before "Recursion visualiser" "assignfeedback_quickclip > snippet"
    And I reload the page
    And "Clear variable names" "assignfeedback_quickclip > snippet" should appear before "Recursion visualiser" "assignfeedback_quickclip > snippet"

  Scenario: A snippet needs a title and a text
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Add snippet" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Title" in the "Add snippet" "dialogue" to "Empty snippet"
    And I click on "Save snippet" "button" in the "Add snippet" "dialogue"
    Then "Add snippet" "dialogue" should be visible
    And the "class" attribute of "Text" "field" should contain "is-invalid"

  Scenario: Non-editing teachers cannot change course snippets
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | marker1  | Jonas     | Keller   | marker1@example.com  |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | marker1 | CS101  | teacher |
    And I am on the "Recursion lab" Activity page logged in as marker1
    And I change window size to "large"
    When I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    Then I should see "Clear variable names" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And "Edit snippet Clear variable names" "button" should not exist
    And "Move snippet Clear variable names" "button" should not exist
    And I should not see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: Class pulse shows the most frequent issues of the assignment
    Given the following "assignfeedback_quickclip > snippet uses" exist:
      | assignment    | snippet              | student  | grader   |
      | Recursion lab | Base case missing    | student1 | teacher1 |
      | Recursion lab | Base case missing    | student2 | teacher1 |
      | Recursion lab | Slicing copies lists | student1 | teacher1 |
      | Recursion lab | Clear variable names | student2 | teacher1 |
    And I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Class pulse" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    Then I should see "Most frequent issues" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should see "Base case missing" in the "//div[@class='qclip-pulse']//ol/li[1]" "xpath_element"
    And I should see "Slicing copies lists" in the "//div[@class='qclip-pulse']//ol/li[2]" "xpath_element"
    And I should not see "Clear variable names" in the ".qclip-pulse ol" "css_element"
    And I click on "Draft class announcement" "button"
    And "Draft class announcement" "dialogue" should be visible
    And I should see "Base case missing" in the "Draft class announcement" "dialogue"

  Scenario: The drawer stays collapsed once a grader collapses it
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Show or hide QuickClip" "button"
    Then I should not see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I reload the page
    And "QuickClip feedback" "assignfeedback_quickclip > drawer" should exist
    And I should not see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: Merge a library file into the assignment library
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Export or import snippets" "button"
    Then "Export or import snippets" "dialogue" should be visible
    And I set the field "Library" in the "Export or import snippets" "dialogue" to "This assignment"
    And I choose the QuickClip library file "mod/assign/feedback/quickclip/tests/fixtures/recursion_library.json"
    And I should see "In the file: 3. New: 2 · Changed: 0 · Already in the library: 1." in the "Export or import snippets" "dialogue"
    And I click on "Import" "button" in the "Export or import snippets" "dialogue"
    And "Export or import snippets" "dialogue" should not exist
    And I should see "Lukas, Python stops at about 1000 nested calls." in the "Stack overflow risk" "assignfeedback_quickclip > snippet"
    And I should see "Key 2" in the "Stack overflow risk" "assignfeedback_quickclip > snippet"
    And I should see "Memoise repeated calls" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should see "Base case missing" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: Replacing a library shows the deletions before importing
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Export or import snippets" "button"
    And I set the field "Library" in the "Export or import snippets" "dialogue" to "This course"
    And I click on "Replace" "radio" in the "Export or import snippets" "dialogue"
    And I choose the QuickClip library file "mod/assign/feedback/quickclip/tests/fixtures/recursion_library.json"
    Then I should see "In the file: 3. New: 3 · Changed: 0 · Already in the library: 0." in the "Export or import snippets" "dialogue"
    And I should see "Not in the file, so deleted: 2." in the "Export or import snippets" "dialogue"
    And I click on "Import" "button" in the "Export or import snippets" "dialogue"
    And "Export or import snippets" "dialogue" should not exist
    And I should see "Memoise repeated calls" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Recursion visualiser" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should not see "Clear variable names" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"

  Scenario: Non-editing teachers can export a shared library but not import into it
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | marker1  | Jonas     | Keller   | marker1@example.com |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | marker1 | CS101  | teacher |
    And I am on the "Recursion lab" Activity page logged in as marker1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I click on "Export or import snippets" "button"
    And I set the field "Library" in the "Export or import snippets" "dialogue" to "This course"
    Then I should see "You can export this library, but only graders who manage it can import into it." in the "Export or import snippets" "dialogue"
    And "Download file" "button" in the "Export or import snippets" "dialogue" should be visible
    And "Import" "button" in the "Export or import snippets" "dialogue" should not be visible

  Scenario: Impatient double clicks save a snippet once and insert it once
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    When I double click the "Add snippet" button of the QuickClip drawer
    And I set the field "Title" in the "Add snippet" "dialogue" to "p<0.05 & effect size"
    And I set the field "Text" in the "Add snippet" "dialogue" to "With p<0.05 you still need the effect size."
    And I double click the "Save snippet" button of the QuickClip dialogue
    Then I should see "p<0.05 & effect size" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I reload the page
    And I set the field "Search snippets" to "effect size"
    And the QuickClip library should show "1" snippet
    And I double click the "Insert snippet p<0.05 & effect size" button of the QuickClip drawer
    And I set the field "Grade out of 100" to "58"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I click on "Class pulse" "button" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I should see "p<0.05 & effect size" in the "[data-region='pulse']" "css_element"
    And I log out
    And I am on the "Recursion lab" Activity page logged in as student1
    And I should see "1 feedback note"
    And I expand the QuickClip feedback
    And I should see "With p<0.05 you still need the effect size." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: Each student gets their own feedback
    Given I am on the "Recursion lab" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Amelia Hart" "Recursion lab" activity advanced grading page
    When I click on "Insert snippet Base case missing" "button"
    And I set the field "Grade out of 100" to "81"
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I go to "Lukas Brenner" "Recursion lab" activity advanced grading page
    Then I should see "Lukas, your function never stops" in the "Base case missing" "assignfeedback_quickclip > snippet"
    And I should not see "Inserted" in the "Base case missing" "assignfeedback_quickclip > snippet"
    And the QuickClip note should not contain "Amelia"
    And I log out
    And I am on the "Recursion lab" Activity page logged in as student1
    And I should not see "feedback note"
    And I log out
    And I am on the "Recursion lab" Activity page logged in as student2
    And I should see "1 feedback note"
    And I expand the QuickClip feedback
    And I should see "Amelia, your function never stops for an empty list." in the "QuickClip Snippets & Voice" "table_row"

  Scenario: The library stays usable when the connection is lost
    Given the following config values are set as admin:
      | allowdeltas | 1 | assignfeedback_quickclip |
    And the following "activities" exist:
      | activity | course | name         | assignfeedback_quickclip_enabled | assignfeedback_quickclip_deltas |
      | assign   | CS101  | Sorting quiz | 1                                | 1                               |
    And the following "assignfeedback_quickclip > snippets" exist:
      | library    | owner    | assignment   | title         | category | body                                        | pointdelta |
      | assignment | teacher1 | Sorting quiz | Unstable sort | critical | The sort does not keep equal keys in order. | -2.5       |
    And I am on the "Sorting quiz" Activity page logged in as teacher1
    And I change window size to "large"
    And I go to "Lukas Brenner" "Sorting quiz" activity advanced grading page
    And I should see "Unstable sort" in the "QuickClip feedback" "assignfeedback_quickclip > drawer"
    And I set the field "Grade out of 100" to "80"
    When the connection is lost beside the QuickClip drawer
    And I click on "Delete snippet Unstable sort" "button"
    And I click on "Delete" "button" in the "Delete snippet" "dialogue"
    Then I should see "The server cannot be reached at the moment"
    And I click on "Insert snippet Unstable sort" "button"
    And the QuickClip note should contain "The sort does not keep equal keys in order."
    And the field "Grade out of 100" matches value "77.5"
