Feature: Recording a membership fee
  An office bearer collects the fee by cash, bank transfer or cheque, and the
  treasurer records it. Recording it makes the membership active.

  Background:
    Given the following members exist:
      | name         | number | status   |
      | Kasun Perera | M-271  | approved |
      | Nimal Silva  |        | applied  |

  Scenario: The treasurer records a fee and the member becomes active
    Given I am signed in as a treasurer
    And I am on "/admin/membership/payments"
    When I send the form to "POST" "/admin/membership/payments/{member.kasun}" with:
      | amount      | 1000       |
      | channel     | cash       |
      | received_on | 2026-11-30 |
    Then I should be on "/admin/membership/payments"
    And I should see the message "Kasun Perera (M-271) is now an active member"
    And the "members" table should have a row with:
      | id     | {member.kasun} |
      | status | active         |
    And the "membership_payments" table should have 1 row

  Scenario: No fee is recorded before the request is approved
    Given I am signed in as a treasurer
    And I am on "/admin/membership/payments"
    When I send the form to "POST" "/admin/membership/payments/{member.nimal}" with:
      | amount      | 1000       |
      | channel     | cash       |
      | received_on | 2026-11-30 |
    Then the form should have an error for "form" saying "has not been approved yet"
    And the "membership_payments" table should have 0 rows

  Scenario: Only the treasurer manages fees
    Given I am signed in as a membership secretary
    When I visit "/admin/membership/payments"
    Then I should be refused
