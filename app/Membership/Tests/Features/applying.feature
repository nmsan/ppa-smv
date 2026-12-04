Feature: Applying for membership
  A past pupil signs in and asks to join on the annual or life plan. The fee
  at that moment is kept with the request, so later price changes do not affect it.

  Background:
    Given I am signed in as a past pupil without any role
    And I am on "/my-membership"

  Scenario: A past pupil applies and waits for the committee
    When I send the form to "POST" "/my-membership/apply" with:
      | full_name | Kasun Perera       |
      | email     | kasun@example.test |
      | phone     | 077 123 4567       |
      | nic       | 199812345678       |
      | ol_year   | 2014               |
      | al_year   | 2017               |
      | category  | life               |
    Then I should be on "/my-membership"
    And I should see the message "Request sent. The committee will review it"
    And the page prop "membership.status" should be "applied"
    And the page prop "membership.batchKey" should be 2017
    And the page prop "membership.category" should be "life"
    And the page prop "membership.feeCents" should be 1500000
    And the page prop "membership.number" should be null

  Scenario: Someone who left after O/L belongs to the batch three years on
    When I send the form to "POST" "/my-membership/apply" with:
      | full_name | Nimal Silva        |
      | email     | nimal@example.test |
      | phone     | 0771234567         |
      | nic       | 199912345678       |
      | ol_year   | 2015               |
      | category  | annual             |
    Then the page prop "membership.batchKey" should be 2018

  Scenario: The phone number and NIC must look real
    When I send the form to "POST" "/my-membership/apply" with:
      | full_name | Kasun Perera       |
      | email     | kasun@example.test |
      | phone     | 12345              |
      | nic       | 123                |
      | al_year   | 2017               |
      | category  | annual             |
    Then the form should have an error for "phone" saying "077 123 4567"
    And the form should have an error for "nic" saying "12 digits"
    And the "members" table should have 0 rows

  Scenario: A NIC already on the register cannot apply again
    Given the following members exist:
      | name         | number | nic          |
      | Sunil Fernando | M-010 | 199812345678 |
    When I send the form to "POST" "/my-membership/apply" with:
      | full_name | Kasun Perera       |
      | email     | kasun@example.test |
      | phone     | 0771234567         |
      | nic       | 199812345678       |
      | al_year   | 2017               |
      | category  | annual             |
    Then the form should have an error for "form" saying "This NIC is already registered"
    And the "members" table should have 1 row
