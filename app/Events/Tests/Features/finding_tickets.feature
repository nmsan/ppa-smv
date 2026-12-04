Feature: Finding tickets on the website
  The website's Tickets page lists every event whose tickets are on sale,
  soonest first, each with a link to buy. The home page shows the same
  events. Events still being planned, with sales closed or already over are
  not listed.

  Background:
    Given today is "2027-01-10 10:00"
    And the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
      | Cricket match     | 2027-02-01 09:00 |             | on_sale |
      | Walk 2027         | 2027-04-01 06:00 |             | draft   |
      | Carol night       | 2027-02-20 18:00 |             | closed  |
      | New year party    | 2027-01-01 20:00 |             | on_sale |
      | Quiz night        | 2027-02-10 18:00 |             | on_sale |
    And the event "Dinner dance 2027" has these ticket types:
      | name     | price  | people | on sale |
      | Couple   | 15,000 | 2      |         |
      | Single   | 7,500  | 1      |         |
      | Old type | 1,000  | 1      | no      |
    And the event "Cricket match" has these ticket types:
      | name      | price | people | quantity |
      | Spectator | 500   | 1      | 1        |
    And the event "Quiz night" has these ticket types:
      | name | price | people |
      | Team | 2,000 | 4      |
    And the event "Quiz night" stops selling on "2027-01-05 00:00"
    And the following ticket sales exist for "Cricket match":
      | buyer        | type      | quantity |
      | Saman Kumara | Spectator | 1        |

  Scenario: The Tickets page lists the events on sale, soonest first
    Given I am signed out
    When I visit "/events"
    Then I should see the "public/events" page
    And the page prop "events" should have 2 items
    And the page prop "events.0.name" should be "Cricket match"
    And the page prop "events.1.name" should be "Dinner dance 2027"
    And the page prop "events.1.venue" should be "Waters Edge"
    And the page prop "events.1.from_price_cents" should be 750000
    And the page prop "events.1.sold_out" should be false
    And the page prop "events.1.tickets_url" should contain "/events/"

  Scenario: A sold-out event is listed as sold out
    Given I am signed out
    When I visit "/events"
    Then the page prop "events.0.sold_out" should be true

  Scenario: The home page shows the events with tickets on sale
    Given the website content is in place
    And I am signed out
    When I visit "/"
    Then the page prop "ticket_events" should have 2 items
    And the page prop "ticket_events.0.name" should be "Cricket match"

  Scenario: With nothing on sale the Tickets page says so
    Given the event "Dinner dance 2027" stops selling on "2027-01-09 00:00"
    And the event "Cricket match" stops selling on "2027-01-09 00:00"
    And I am signed out
    When I visit "/events"
    Then the page prop "events" should have 0 items
