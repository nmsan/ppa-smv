Feature: An event's committee
  Each event has its own committee: the members organising it, each looking
  after something (food, sound, tickets), with at most one coordinator. The
  treasurer, super admins and the event's own admins choose who is on it.
  Being on a committee does not open the admin portal; it is how work is
  handed out. Someone with no login can still be on it and be given tasks.

  Background:
    Given today is "2027-01-10"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
      | kamal@ppa.test | Kamal Silva | member      |
    And the following members exist:
      | name            | number | batch | email              | login          |
      | Kamal Silva     | M-118  | 2004  | kamal@example.test | kamal@ppa.test |
      | Ayesha Fernando | M-200  | 2006  | ayesha@example.test |               |
    And the following events exist:
      | name              | starts           | venue       | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | nimal@ppa.test |
      | Cricket 2027      | 2027-04-06 09:00 | School      |                |

  Scenario: The treasurer finds a member and puts them on the committee
    Given I am signed in as a treasurer
    When I visit "/admin/events/{event.dinner}/committee?search=m118"
    Then the page prop "candidates.0.name" should be "Kamal Silva"
    When I send the form to "POST" "/admin/events/{event.dinner}/committee" with:
      | member_id      | {member.kamal} |
      | responsibility | Food & drinks  |
    Then I should see the message "Kamal Silva is on the committee."
    And the page prop "committee.0.name" should be "Kamal Silva"
    And the page prop "committee.0.responsibility" should be "Food & drinks"
    And the page prop "committee.0.has_login" should be true

  Scenario: Someone without a login can be on the committee
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/committee"
    When I send the form to "POST" "/admin/events/{event.dinner}/committee" with:
      | member_id      | {member.ayesha} |
      | responsibility | Tickets         |
    Then the page prop "committee.0.name" should be "Ayesha Fernando"
    And the page prop "committee.0.has_login" should be false

  Scenario: Nobody is on the committee twice
    Given the event "Dinner dance 2027" has this committee:
      | member      | responsibility |
      | Kamal Silva | Food           |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/committee"
    When I send the form to "POST" "/admin/events/{event.dinner}/committee" with:
      | member_id | {member.kamal} |
    Then the form should have an error for "member_id" saying "Kamal Silva is already on this event's committee."

  Scenario: Being on the committee does not open the admin portal
    Given the event "Dinner dance 2027" has this committee:
      | member      | responsibility |
      | Kamal Silva | Food           |
    And I am signed in as "kamal@ppa.test"
    When I visit "/admin/events/{event.dinner}/committee"
    Then I should be refused

  Scenario: The event's own admin looks after its committee, but not another event's
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/committee"
    When I send the form to "POST" "/admin/events/{event.dinner}/committee" with:
      | member_id | {member.kamal} |
    Then the page prop "committee" should have 1 item
    When I visit "/admin/events/{event.cricket}/committee"
    Then I should be refused

  Scenario: Naming a new coordinator replaces the old one
    Given the event "Dinner dance 2027" has this committee:
      | member          | responsibility | coordinator |
      | Kamal Silva     | Coordinator    | yes         |
      | Ayesha Fernando | Tickets        |             |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/committee"
    When I send the form to "PUT" "/admin/events/{event.dinner}/committee/{committee.ayesha}" with:
      | responsibility | Coordinator |
      | is_coordinator | 1           |
    Then the page prop "committee.0.name" should be "Ayesha Fernando"
    And the page prop "committee.0.is_coordinator" should be true
    And the page prop "committee.1.is_coordinator" should be false

  Scenario: Someone leaving hands their open tasks to another committee member
    Given the event "Dinner dance 2027" has this committee:
      | member          | responsibility |
      | Kamal Silva     | Food           |
      | Ayesha Fernando | Tickets        |
    And the event "Dinner dance 2027" has these tasks:
      | title             | for         | status |
      | Order drinks      | Kamal Silva | to_do  |
      | Collect quotes    | Kamal Silva | done   |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/committee"
    When I send the form to "DELETE" "/admin/events/{event.dinner}/committee/{committee.kamal}" with:
      | reassign_to | {committee.ayesha} |
    Then I should see the message "Removed from the committee. Their 1 open task went to the person you chose."
    And the page prop "committee" should have 1 item
    And the page prop "committee.0.open_tasks" should be 1
    And an email "New task: Order drinks" should have gone to "ayesha@example.test"
