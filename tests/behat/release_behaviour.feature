@mod @mod_coassemble
Feature: Coassemble linked activity behaviour
  Teachers can manage publication and learners can open a course within Moodle navigation.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname      | shortname |
      | Safety course | SAFETY    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | SAFETY | editingteacher |
      | student1 | SAFETY | student        |
    And the following "activities" exist:
      | activity   | name          | course | idnumber | coassemblecourseid | grademethod |
      | coassemble | Safety lesson | SAFETY | lesson   | 123                | 1           |
    And the Coassemble Headless fixture is running

  @javascript
  Scenario: The linked player keeps Moodle navigation and a compact toolbar
    When I am on the "Safety lesson" "coassemble activity" page logged in as student1
    And I change window size to "1440x900"
    Then the Coassemble player toolbar fits on one row
    And "body.pagelayout-incourse .navbar" "css_element" should exist
    And I should see "Safety lesson" in the ".coassemble-player-chrome" "css_element"
    And the only Coassemble toolbar control is the "Back to course" link
    And the Coassemble iframe fits within the viewport without scrolling

  @javascript
  Scenario: Teacher preview and builder keep their return link as the only toolbar control
    Given I am on the "Safety lesson" "coassemble activity" page logged in as teacher1
    And I change window size to "1440x900"
    Then "#coassemble-embed-frame[title='Coassemble course teacher preview']" "css_element" should exist
    And the Coassemble player toolbar fits on one row
    And the only Coassemble toolbar control is the "Back to course" link
    And the Coassemble iframe fits within the viewport without scrolling
    When I navigate to "Edit in Coassemble" in current page administration
    Then "#coassemble-embed-frame[title='Coassemble course builder']" "css_element" should exist
    And the Coassemble player toolbar fits on one row
    And the only Coassemble toolbar control is the "Back to teacher preview" link
    And the Coassemble iframe fits within the viewport without scrolling

  Scenario: A teacher publishes without confirmation when there is no learner progress
    Given I am on the "Safety lesson" "coassemble activity" page logged in as teacher1
    When I navigate to "Manage content" in current page administration
    Then I should see "The linked course has no scored quiz in its course outline."
    When I press "Publish"
    Then I should see "This Coassemble course is published."
    And I should not see "Publish this course?"

  Scenario: A teacher can cancel publishing after seeing the learner count
    Given "student1" has started the Coassemble activity "lesson"
    And I am on the "Safety lesson" "coassemble activity" page logged in as teacher1
    And I navigate to "Manage content" in current page administration
    When I press "Publish"
    Then I should see "1 learner has already started or completed this activity."
    When I press "Cancel"
    Then I should see "This Coassemble course is not published yet."
    When I press "Publish"
    And I press "Publish"
    Then I should see "This Coassemble course is published."
