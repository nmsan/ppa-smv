Feature: A member's tickets on their membership page
  A member sees the tickets they bought on "My membership", grouped by event,
  coming events first, each ticket with its link to show at the entrance or
  share with a guest. A purchase is the member's when it carries their
  membership number, when it was made while they were signed in, or when the
  tickets were sent to the email on their membership record. Voided sales
  are not shown.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name         | roles  |
      | kasun@ppa.test | Kasun Perera | member |
      | amali@ppa.test | Amali Perera | member |
    And the following members exist:
      | name         | number | batch | email              | login          |
      | Kasun Perera | M-118  | 2004  | kasun@example.test | kasun@ppa.test |
      | Amali Perera | M-200  | 2006  | amali@example.test | amali@ppa.test |
    And the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
      | Reunion dinner 2026 | 2026-12-01 19:00 |           | closed  |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people | members only |
      | Member | 7,500  | 1      | yes          |
      | Couple | 15,000 | 2      |              |
    And the event "Reunion dinner 2026" has these ticket types:
      | name   | price  | people |
      | Couple | 12,000 | 2      |

  Scenario: Tickets sold at the desk with the membership number are on the member's page
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | member |
      | Kasun Perera | Couple | 1        | M-118  |
    And I am signed in as "kasun@ppa.test"
    When I visit "/my-membership"
    Then the page prop "events" should have 1 item
    And the page prop "events.0.name" should be "Dinner dance 2027"
    And the page prop "events.0.venue" should be "Waters Edge"
    And the page prop "events.0.upcoming" should be true
    And the page prop "events.0.tickets" should have 2 items
    And the page prop "events.0.tickets.0.number" should be "T-0001"
    And the page prop "events.0.tickets.1.place" should be 2
    And the page prop "events.0.tickets.0.url" should contain "/t/"

  Scenario: Tickets sent to the member's email are on their page
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | email              |
      | Kasun Perera | Couple | 1        | KASUN@example.test |
    And I am signed in as "kasun@ppa.test"
    When I visit "/my-membership"
    Then the page prop "events.0.tickets" should have 2 items

  Scenario: Tickets bought online while signed in are on the member's page
    Given I am signed in as "kasun@ppa.test"
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Kasun Perera     |
      | buyer_email            | kasun@other.test |
      | lines.0.ticket_type_id | {type.member}    |
      | lines.0.quantity       | 1                |
    And I remember the page prop "payment.reference" as "payment"
    And I send the form to "POST" "/fake-gateway/{payment}" with:
      | outcome | paid |
    And I visit "/my-membership"
    Then the page prop "events.0.tickets" should have 1 item
    And the page prop "events.0.tickets.0.type" should be "Member"

  Scenario: The ticket page fills in a signed-in member's details
    Given I am signed in as "kasun@ppa.test"
    When I visit "/events/{event.dinner}/tickets"
    Then the page prop "buyer.name" should be "Kasun Perera"
    And the page prop "buyer.email" should be "kasun@example.test"
    And the page prop "buyer.membership_number" should be "M-118"

  Scenario: Coming events are listed before past ones
    Given the following ticket sales exist for "Reunion dinner 2026":
      | buyer        | type   | quantity | member |
      | Kasun Perera | Couple | 1        | M-118  |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | member |
      | Kasun Perera | Couple | 1        | M-118  |
    And I am signed in as "kasun@ppa.test"
    When I visit "/my-membership"
    Then the page prop "events" should have 2 items
    And the page prop "events.0.name" should be "Dinner dance 2027"
    And the page prop "events.1.name" should be "Reunion dinner 2026"
    And the page prop "events.1.upcoming" should be false

  Scenario: A member does not see another member's tickets
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | member | email              |
      | Kasun Perera | Couple | 1        | M-118  | kasun@example.test |
    And I am signed in as "amali@ppa.test"
    When I visit "/my-membership"
    Then the page prop "events" should have 0 items

  Scenario: A voided sale is not shown
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | member | voided     |
      | Kasun Perera | Couple | 1        | M-118  | Paid twice |
    And I am signed in as "kasun@ppa.test"
    When I visit "/my-membership"
    Then the page prop "events" should have 0 items
