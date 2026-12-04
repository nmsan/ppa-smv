Feature: Members who give
  A donor who is a member is linked to their record: the public pages show
  their batch and their own My membership page shows what they have given.
  A member has one supporter account at most.

  Background:
    Given the following logins exist:
      | email          | name         |
      | kasun@ppa.test | Kasun Perera |
    And the following members exist:
      | name         | number | batch | login          |
      | Kasun Perera | M-002  | 2017  | kasun@ppa.test |
      | Nimal Silva  | M-003  | 2001  |                |

  Scenario: An account opened with a membership number takes the member's name
    Given I am signed in as a treasurer
    And I am on "/admin/supporters"
    When I send the form to "POST" "/admin/supporters" with:
      | kind              | individual |
      | membership_number | m-2        |
    Then I should see the message "Kasun Perera added."
    And the page prop "account.member.number" should be "M-002"
    And the page prop "account.member.batch" should be 2017

  Scenario: The member sees their giving on My membership
    Given the following supporters exist:
      | name         | kind       | member |
      | Kasun Perera | individual | M-002  |
    And the following contributions exist:
      | supporter    | type     | amount  |
      | Kasun Perera | donation | 100,000 |
    And I am signed in as "kasun@ppa.test"
    When I visit "/my-membership"
    Then the page prop "giving.donation_cents" should be 10000000
    And the page prop "giving.count" should be 1

  Scenario: A member cannot have two accounts
    Given the following supporters exist:
      | name         | kind       | member |
      | Kasun Perera | individual | M-002  |
      | Someone Else | individual |        |
    And I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.someone}"
    When I send the form to "PUT" "/admin/supporters/{supporter.someone}/member" with:
      | membership_number | M-002 |
    Then the form should have an error for "form" saying "Kasun Perera is already linked to the supporter"

  Scenario: A number nobody holds is refused
    Given the following supporters exist:
      | name         | kind       |
      | Someone Else | individual |
    And I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.someone}"
    When I send the form to "PUT" "/admin/supporters/{supporter.someone}/member" with:
      | membership_number | M-999 |
    Then the form should have an error for "form" saying "No member has the number M-999"

  Scenario: A business is never linked to a member
    Given the following supporters exist:
      | name         | kind       | member |
      | Nimal Silva  | individual | M-003  |
    And I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.nimal}"
    When I send the form to "PUT" "/admin/supporters/{supporter.nimal}" with:
      | name | Silva Traders |
      | kind | business      |
    Then I should see the message "Details saved."
    And the "supporters" table should have a row with:
      | name      | Silva Traders |
      | member_id | null          |
