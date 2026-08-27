@mod @mod_labdefence @javascript
Feature: Configure Lab Defence Lab Defence Mode
  In order to route defence grades into stable per-laboratory grade items
  As a course editing teacher
  I need to enable Lab Defence Mode and configure laboratories

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  Scenario: Create two laboratories with independent maximum grades
    When I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Lab Defence" to section "1" and I fill the form with:
      | Lab Defence name   | Lab defences |
      | Lab Defence Mode | 1            |
    And I am on the "Lab defences" "labdefence activity" page
    And I follow "Configure laboratories"
    And I set the following fields to these values:
      | Short name    | LR1          |
      | Name          | Laboratory 1 |
      | Maximum grade | 3.5          |
      | Sort order    | 10           |
    And I press "Save changes"
    Then I should see "LR1"
    And I should see "Laboratory 1"
    And I should see "3.5"
    And I set the following fields to these values:
      | Short name    | LR2          |
      | Name          | Laboratory 2 |
      | Maximum grade | 5            |
      | Sort order    | 20           |
    And I press "Save changes"
    Then I should see "LR2"
    And I should see "Laboratory 2"
    And I should see "5"
