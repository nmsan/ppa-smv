Feature: Giving people their offices
  A super admin decides who is treasurer, committee member and so on, on the
  Roles page. The roles themselves come from the system and are not made
  here. Super admin and member are not given out on this page: super admins
  are made from the command line, and membership comes with being a member.
  Event admins are appointed on each event's page.

  Background:
    Given the following logins exist:
      | email              | name         | roles  |
      | kasun@example.test | Kasun Perera | member |

  Scenario: The super admin makes someone a committee member
    Given I am signed in as a super admin
    And I am on "/admin/roles"
    When I send the form to "POST" "/admin/roles/committee-member/users" with:
      | user_id | {login.kasun@example.test} |
    Then I should see the message "Kasun Perera is now Committee member."

  Scenario: The super admin takes an office away
    Given I am signed in as a super admin
    And I am on "/admin/roles"
    And I send the form to "POST" "/admin/roles/treasurer/users" with:
      | user_id | {login.kasun@example.test} |
    When I send the form to "DELETE" "/admin/roles/treasurer/users/{login.kasun@example.test}"
    Then I should see the message "Kasun Perera is no longer Treasurer."

  Scenario: Super admin and member are not on the page
    Given I am signed in as a super admin
    When I visit "/admin/roles"
    Then I should see the "admin/roles/index" page
    And the roles offered should be "batch-representative, committee-member, content-editor, event-admin, finance-reviewer, membership-secretary, treasurer"

  Scenario: Only a super admin hands out offices
    Given I am signed in as a treasurer
    When I visit "/admin/roles"
    Then I should be refused
