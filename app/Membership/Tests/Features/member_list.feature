Feature: The member list
  The secretary sees every member. A batch representative sees only the
  members of their own batch, whatever batch they ask for. The NIC is never shown.

  Background:
    Given the following logins exist:
      | email        | roles                |
      | rep@ppa.test | batch-representative |
      | sec@ppa.test | membership-secretary |
    And the following members exist:
      | name           | number | batch | login        | nic          |
      | Ravi Rep       | M-100  | 2017  | rep@ppa.test | 199011111111 |
      | Kasun Perera   | M-101  | 2017  |              | 199812345678 |
      | Amal Jayasuriya | M-050 | 2005  |              | 198512345678 |

  Scenario: The secretary sees everyone, in number order
    Given I am signed in as "sec@ppa.test"
    When I visit "/admin/members"
    Then the page prop "members.total" should be 3
    And the page prop "members.data.0.number" should be "M-050"
    And the page prop "canEdit" should be true
    And the page should not mention "198512345678"

  Scenario: A batch representative sees only their batch
    Given I am signed in as "rep@ppa.test"
    When I visit "/admin/members?batch=2005"
    Then the page prop "lockedBatch" should be 2017
    And the page prop "members.total" should be 2
    And each item in "members.data" should have "batch" equal to 2017
    And the page prop "canEdit" should be false

  Scenario: Searching by number finds M-101 from "101"
    Given I am signed in as "sec@ppa.test"
    When I visit "/admin/members?search=101"
    Then the page prop "members.data" should have 1 item
    And the page prop "members.data.0.name" should be "Kasun Perera"
