Feature: Naming the guests on each ticket
  A couple or a table is bought by one person, but each ticket lets in a
  different guest. The buyer, on their order page, or the seller can put
  each guest's name on their ticket, so the ticket says who it is for and
  the gate can find a guest by their own name. A ticket with no guest name
  carries the buyer's name. A ticket already used at the entrance, or
  cancelled, keeps its name.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email           | name          | roles       |
      | nimal@ppa.test  | Nimal Silva   | event-admin |
      | kamala@ppa.test | Kamala Perera | event-admin |
    And the following events exist:
      | name              | starts           | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Couple | 15,000 | 2      |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |

  Scenario: The seller names the guests on a sale
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "PUT" "/admin/events/sales/{sale.ruwan}/names" with:
      | names.0.ticket_id | {ticket.ruwan.2.id} |
      | names.0.name      | Nadeesha  Dias |
    Then I should see the message "Guest names saved."
    And the page prop "sales.0.tickets.1.holder" should be "Nadeesha Dias"
    And the page prop "sales.0.tickets.0.holder" should be "Ruwan Dias"
    When I visit "/t/{ticket.ruwan.2}"
    Then the page prop "ticket.holder" should be "Nadeesha Dias"

  Scenario: Clearing a guest's name puts the buyer's name back
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "PUT" "/admin/events/sales/{sale.ruwan}/names" with:
      | names.0.ticket_id | {ticket.ruwan.2.id} |
      | names.0.name      | Nadeesha Dias |
    And I send the form to "PUT" "/admin/events/sales/{sale.ruwan}/names" with:
      | names.0.ticket_id | {ticket.ruwan.2.id} |
      | names.0.name      |          |
    Then the page prop "sales.0.tickets.1.holder" should be "Ruwan Dias"

  Scenario: The online buyer names their guests on the order page
    Given the following online orders exist for "Dinner dance 2027":
      | buyer       | email              | type   | quantity | status |
      | Kasun Silva | kasun@example.test | Couple | 1        | paid   |
    And I am signed out
    And I am on "/orders/{order.kasun.code}"
    And I remember the page prop "order.tickets.1.id" as "second"
    When I send the form to "PUT" "/orders/{order.kasun.code}/names" with:
      | names.0.ticket_id | {second}     |
      | names.0.name      | Dilini Silva |
    Then I should see the message "Guest names saved."
    And the page prop "order.tickets.1.holder" should be "Dilini Silva"
    And the page prop "order.tickets.0.holder" should be "Kasun Silva"

  Scenario: An order's page cannot name tickets of another sale
    Given the following online orders exist for "Dinner dance 2027":
      | buyer       | email              | type   | quantity | status |
      | Kasun Silva | kasun@example.test | Couple | 1        | paid   |
    And I am signed out
    And I am on "/orders/{order.kasun.code}"
    When I send the form to "PUT" "/orders/{order.kasun.code}/names" with:
      | names.0.ticket_id | {ticket.ruwan.1.id} |
      | names.0.name      | Someone   |
    Then the page should not be found

  Scenario: The gate finds a guest by their own name
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    And I send the form to "PUT" "/admin/events/sales/{sale.ruwan}/names" with:
      | names.0.ticket_id | {ticket.ruwan.2.id} |
      | names.0.name      | Nadeesha Dias |
    And it is "2027-03-15 18:00"
    When I visit "/events/{event.dinner}/gate?q=nadeesha"
    Then the page prop "matches" should have 1 item
    And the page prop "matches.0.number" should be "T-0002"

  Scenario: An admin of another event cannot name a sale's guests
    Given I am signed in as "kamala@ppa.test"
    When I send the form to "PUT" "/admin/events/sales/{sale.ruwan}/names" with:
      | names.0.ticket_id | anything |
      | names.0.name      | Someone  |
    Then I should be refused
