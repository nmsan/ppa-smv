Feature: Approving applicants
  The membership secretary approves anyone. A batch representative approves
  only applicants from their own batch. Numbers continue from the highest
  M-number already issued, so members imported from the old register keep theirs.

  Background:
    Given the following logins exist:
      | email          | roles                |
      | rep@ppa.test   | batch-representative |
      | sec@ppa.test   | membership-secretary |
    And the following members exist:
      | name           | number | batch | status  | login        |
      | Legacy Member  | M-270  | 1990  | active  |              |
      | Ravi Rep       | M-100  | 2017  | active  | rep@ppa.test |
      | Kasun Perera   |        | 2017  | applied |              |
      | Amal Jayasuriya |       | 2005  | applied |              |

  Scenario: The next number follows the highest one issued
    Given I am signed in as "sec@ppa.test"
    When I visit "/admin/applicants"
    Then the page prop "nextNumber" should be "M-271"
    And the page prop "applicants" should have 2 items

  Scenario: A batch representative approves an applicant from their batch
    Given I am signed in as "rep@ppa.test"
    And I am on "/admin/applicants"
    When I send the form to "POST" "/admin/applicants/{member.kasun}/approve"
    Then I should see the message "Kasun Perera approved as M-271 (annual)"
    And the "members" table should have a row with:
      | id                | {member.kasun} |
      | membership_number | M-271          |
      | status            | approved       |

  Scenario: A batch representative cannot approve another batch
    Given I am signed in as "rep@ppa.test"
    When I send the form to "POST" "/admin/applicants/{member.amal}/approve"
    Then I should be refused
    And the "members" table should have a row with:
      | id     | {member.amal} |
      | status | applied       |

  Scenario: The secretary can approve on another plan than the one asked for
    Given I am signed in as "sec@ppa.test"
    And I am on "/admin/applicants"
    When I send the form to "POST" "/admin/applicants/{member.amal}/approve" with:
      | category | life |
    Then I should see the message "Amal Jayasuriya approved as M-271 (life)"
