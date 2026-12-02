Feature: The dashboard
  Each office bearer sees the sections their role needs. A batch
  representative's membership figures cover their own batch only.

  Background:
    Given the website content is in place
    And the following logins exist:
      | email        | roles                |
      | rep@ppa.test | batch-representative |
    And the following members exist:
      | name         | number | batch | login        | status   |
      | Ravi Rep     | M-100  | 2017  | rep@ppa.test | active   |
      | Kasun Perera | M-101  | 2017  |              | active   |
      | Amal Silva   | M-050  | 2005  |              | approved |
      | Nimal Fernando |      | 2005  |              | applied  |

  Scenario: A super admin sees every section
    Given I am signed in as a super admin
    When I visit "/dashboard"
    Then the page prop "dashboard.membership.scope" should be "All batches"
    And the page prop "dashboard.membership.totals.members" should be 3
    And the page prop "dashboard.membership.totals.pending" should be 1
    And the page should have prop "dashboard.website"
    And the page should have prop "dashboard.roles"

  Scenario: A batch representative sees their own batch
    Given I am signed in as "rep@ppa.test"
    When I visit "/dashboard"
    Then the page prop "dashboard.membership.scope" should be "A/L 2017 batch"
    And the page prop "dashboard.membership.totals.members" should be 2
    And the page prop "dashboard.membership.totals.pending" should be 0
    And the page prop "dashboard.me.number" should be "M-100"
    And the page should not have prop "dashboard.website"

  Scenario: A content editor sees the website, not the members
    Given I am signed in as a content editor
    When I visit "/dashboard"
    Then the page should have prop "dashboard.website"
    And the page should not have prop "dashboard.membership"
    And the page should not have prop "dashboard.roles"
