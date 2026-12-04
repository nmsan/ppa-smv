Feature: Managing events
  The treasurer creates events and appoints event admins for each one. An
  event admin looks after only the events they were appointed to: its ticket
  types, its sales and opening or closing sales. Super admins and the
  treasurer look after every event.

  Background:
    Given today is "2027-01-10"
    And the following logins exist:
      | email           | name         | roles       |
      | nimal@ppa.test  | Nimal Silva  | event-admin |
      | kamala@ppa.test | Kamala Perera | event-admin |
      | sunil@ppa.test  | Sunil Fernando |            |

  Scenario: The treasurer creates an event
    Given I am signed in as a treasurer
    And I am on "/admin/events"
    When I send the form to "POST" "/admin/events" with:
      | name      | Dinner dance 2027          |
      | venue     | Waters Edge, Battaramulla  |
      | starts_at | 2027-03-15 19:00           |
      | capacity  | 400                        |
    Then I should see the message "Dinner dance 2027 created. Add its ticket types next."
    And the page prop "event.name" should be "Dinner dance 2027"
    And the page prop "event.status" should be "draft"
    And the page prop "event.capacity" should be 400

  Scenario: An event admin cannot create events
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events"
    When I send the form to "POST" "/admin/events" with:
      | name      | Cricket match    |
      | starts_at | 2027-04-01 09:00 |
    Then I should be refused

  Scenario: Appointing an event admin gives them that event only
    Given the following events exist:
      | name              | starts           |
      | Dinner dance 2027 | 2027-03-15 19:00 |
      | Cricket match     | 2027-04-01 09:00 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}/admins" with:
      | emails[] | sunil@ppa.test |
    Then I should see the message "Event admins saved."
    And the page prop "admins.0.email" should be "sunil@ppa.test"
    Given I am signed in as "sunil@ppa.test"
    When I visit "/admin/events"
    Then the page prop "events" should have 1 item
    And the page prop "events.0.name" should be "Dinner dance 2027"
    When I visit "/admin/events/{event.cricket}"
    Then I should be refused

  Scenario: Removing an event admin from their last event takes away the role
    Given the following events exist:
      | name              | starts           | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | nimal@ppa.test |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}/admins"
    Then the page prop "admins" should have 0 items
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events"
    Then I should be refused

  Scenario: An email nobody has signed up with is refused
    Given the following events exist:
      | name              | starts           |
      | Dinner dance 2027 | 2027-03-15 19:00 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}/admins" with:
      | emails[] | nobody@ppa.test |
    Then the form should have an error for "emails" saying "No one has signed up with nobody@ppa.test"

  Scenario: An event admin adds ticket types to their event
    Given the following events exist:
      | name              | starts           | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | nimal@ppa.test |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/ticket-types" with:
      | name   | Couple  |
      | price  | 15,000  |
      | people | 2       |
    Then I should see the message "Couple tickets added."
    And the page prop "ticket_types.0.name" should be "Couple"
    And the page prop "ticket_types.0.price_cents" should be 1500000
    And the page prop "ticket_types.0.people" should be 2

  Scenario: Two ticket types of one event cannot share a name
    Given the following events exist:
      | name              | starts           |
      | Dinner dance 2027 | 2027-03-15 19:00 |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/ticket-types" with:
      | name  | member |
      | price | 8,000  |
    Then the form should have an error for "name" saying "already has a ticket type called"

  Scenario: Sales cannot open before there is a ticket type
    Given the following events exist:
      | name              | starts           | venue       |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/open"
    Then the form should have an error for "form" saying "Add a ticket type"

  Scenario: Opening and closing sales
    Given the following events exist:
      | name              | starts           | venue       | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "POST" "/admin/events/{event.dinner}/open"
    Then I should see the message "Tickets are on sale."
    And the page prop "event.status" should be "on_sale"
    When I send the form to "POST" "/admin/events/{event.dinner}/close"
    Then I should see the message "Ticket sales closed."
    And the page prop "event.status" should be "closed"

  Scenario: The number of people sold cannot be more than a new capacity
    Given the following events exist:
      | name              | starts           | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | on_sale |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Couple | 15,000 | 2      |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer       | type   | quantity |
      | Ruwan Dias  | Couple | 3        |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    When I send the form to "PUT" "/admin/events/{event.dinner}" with:
      | name      | Dinner dance 2027 |
      | starts_at | 2027-03-15 19:00  |
      | capacity  | 5                 |
    Then the form should have an error for "capacity" saying "6 people already have tickets"
