Feature: The secretary adds a member
  For people who join at a meeting and do not use the website. With a number
  they are approved at once and owe the plan's fee; without one they wait
  under Applicants.

  Background:
    Given the following members exist:
      | name          | number | nic          |
      | Legacy Member | M-270  | 197012345678 |

  Scenario: Adding a member with the next number
    Given I am signed in as a membership secretary
    And I am on "/admin/members"
    When I send the form to "POST" "/admin/members" with:
      | full_name   | Nimal Silva  |
      | phone       | 077 555 0101 |
      | al_year     | 2001         |
      | category    | annual       |
      | give_number | 1            |
    Then I should see the message "Nimal Silva is added as M-271"
    And the "members" table should have a row with:
      | full_name | Nimal Silva |
      | phone     | 0775550101  |
      | status    | approved    |
      | source    | secretary   |
      | fee_cents | 100000      |

  Scenario: A NIC already on file is refused
    Given I am signed in as a membership secretary
    And I am on "/admin/members"
    When I send the form to "POST" "/admin/members" with:
      | full_name | Someone      |
      | nic       | 197012345678 |
      | al_year   | 2001         |
      | category  | annual       |
    Then the form should have an error for "form" saying "already registered to another member"

  Scenario: A batch representative cannot add members
    Given I am signed in as a batch representative
    And I am on "/admin/applicants"
    When I send the form to "POST" "/admin/members" with:
      | full_name | Someone |
      | al_year   | 2001    |
      | category  | annual  |
    Then I should be refused
