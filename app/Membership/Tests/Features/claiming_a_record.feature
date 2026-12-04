Feature: Finding my record in the old register
  Someone already in the old register links their new account to their record
  by giving the phone number or NIC on file. Every failure gets the same answer,
  so the form cannot be used to find out who is a member.

  Background:
    Given the following members exist:
      | name         | number | nic          |
      | Kasun Perera | M-042  | 198512345678 |
    And I am signed in as a past pupil without any role
    And I am on "/my-membership"

  Scenario: The NIC on file proves the record is mine
    When I send the form to "POST" "/my-membership/claim" with:
      | membership_number | 42           |
      | nic               | 198512345678 |
    Then I should see the message "Your account is now linked to membership M-042"
    And the page prop "membership.number" should be "M-042"

  Scenario: Wrong details get the same answer as an unknown number
    When I send the form to "POST" "/my-membership/claim" with:
      | membership_number | M-042        |
      | nic               | 199900000000 |
    Then the form should have an error for "form" saying "We could not match those details"
    When I send the form to "POST" "/my-membership/claim" with:
      | membership_number | M-999        |
      | nic               | 198512345678 |
    Then the form should have an error for "form" saying "We could not match those details"
