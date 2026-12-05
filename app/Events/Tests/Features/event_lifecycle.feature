Feature: An event's life
  An event is a draft until sales open, then it is on sale, then sales close
  and it is held. The treasurer can cancel it at any point before then, with
  a reason that every ticket holder is sent. Held and cancelled events keep
  all their records but can no longer be changed. Moving the date or venue
  after sales open tells every ticket holder.

  Background:
    Given today is "2027-01-10"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |

  Scenario: Sales cannot open until the event has a venue
    Given the following events exist:
      | name              | starts           |
      | Dinner dance 2027 | 2027-03-15 19:00 |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/open"
    Then the form should have an error for "form" saying "Add the venue before opening sales."

  Scenario: The overview says what is still missing before sales can open
    Given the following events exist:
      | name              | starts           |
      | Dinner dance 2027 | 2027-03-15 19:00 |
    And I am signed in as a treasurer
    When I visit "/admin/events/{event.dinner}"
    Then the page prop "needs.0.title" should be "Add the venue"
    And the page prop "needs.1.title" should be "Add ticket types"

  Scenario: The treasurer cancels an event and every ticket holder is told why
    Given the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer         | type   | email               |
      | Ruwan Dias    | Member | ruwan@example.test  |
      | Kamala Perera | Member |                     |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/cancel" with:
      | reason | The hotel closed for repairs |
    Then I should see the message "Event cancelled. Ticket holders and the event admins have been told."
    And the page prop "event.status" should be "cancelled"
    And the page prop "event.cancel_reason" should be "The hotel closed for repairs"
    And an email "Cancelled: Dinner dance 2027" should have gone to "ruwan@example.test"
    And an email "Cancelled: Dinner dance 2027" should have gone to "nimal@ppa.test"
    And the page prop "notices.0.sent" should be 2
    And the page prop "notices.0.failed.0.name" should be "Kamala Perera"
    And the page prop "notices.0.failed.0.reason" should be "No email address"
    And the page prop "needs.0.title" should be "2 sales to refund"

  Scenario: An event admin cannot cancel the event
    Given the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/cancel" with:
      | reason | Not enough sales |
    Then I should be refused

  Scenario: A cancelled event can no longer be changed
    Given the following events exist:
      | name              | starts           | venue       | status    |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | cancelled |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}" with:
      | name      | Dinner dance 2027 |
      | starts_at | 2027-03-22 19:00  |
    Then the form should have an error for "form" saying "This event is cancelled, so it can no longer be changed."

  Scenario: Moving the date after sales open tells every ticket holder
    Given the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | email              |
      | Ruwan Dias | Member | ruwan@example.test |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}" with:
      | name      | Dinner dance 2027 |
      | starts_at | 2027-03-22 19:00  |
      | venue     | Waters Edge       |
    Then I should see the message "Event details saved."
    And an email "Changed: Dinner dance 2027" should have gone to "ruwan@example.test"

  Scenario: An event that has taken place is marked as held
    Given today is "2027-03-16"
    And the following events exist:
      | name              | starts           | venue       | status | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | closed | nimal@ppa.test |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/held"
    Then I should see the message "Marked as held."
    And the page prop "event.status" should be "held"

  Scenario: Next year's event starts as a copy of this one
    Given the following events exist:
      | name              | starts           | venue       | status | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | held   | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Member | 7,500  | 1      |
      | Couple | 14,000 | 2      |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/duplicate"
    Then I should see the message "Copy made as a draft. Set its date before opening sales."
    And the page prop "event.name" should be "Copy of Dinner dance 2027"
    And the page prop "event.status" should be "draft"
    And the page prop "summary.ticket_types" should be 2
    And the page prop "admins.0.email" should be "nimal@ppa.test"

  Scenario: A members' event is not on the public Tickets page
    Given the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
      | Batch reunion     | 2027-04-01 18:00 | School hall | on_sale |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And the event "Batch reunion" has these ticket types:
      | name   | price |
      | Member | 2,000 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.batch}"
    When I send the form to "PUT" "/admin/events/{event.batch}" with:
      | name       | Batch reunion    |
      | starts_at  | 2027-04-01 18:00 |
      | venue      | School hall      |
      | visibility | members          |
    Then the page prop "event.visibility" should be "members"
    Given I am signed out
    And I visit "/events"
    Then the page prop "events" should have 1 item
    And the page prop "events.0.name" should be "Dinner dance 2027"
