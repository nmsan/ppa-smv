Feature: Selling tickets
  A sale is one buyer and one payment. It issues one ticket for each person,
  so a couple ticket gives two tickets and a table of ten gives ten. The total
  comes from the ticket types, never typed in. A sale is never edited: a
  mistake is voided by the treasurer with a reason, which cancels its tickets.

  Background:
    Given today is "2027-01-10"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following members exist:
      | name          | number | batch |
      | Kasun Perera  | M-118  | 2004  |
    And the following events exist:
      | name              | starts           | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name        | price  | people | quantity | members only |
      | Member      | 7,500  | 1      |          | yes          |
      | Couple      | 15,000 | 2      |          |              |
      | VIP table   | 90,000 | 10     | 2        |              |

  Scenario: Selling two couple tickets issues four tickets
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name               | Ruwan Dias    |
      | buyer_phone              | 0771234567    |
      | payment_method           | cash          |
      | lines.0.ticket_type_id   | {type.couple} |
      | lines.0.quantity         | 2             |
    Then I should see the message "4 tickets issued to Ruwan Dias."
    And the page prop "sales.0.total_cents" should be 3000000
    And the page prop "sales.0.tickets" should have 4 items
    And the page prop "sales.0.tickets.1.place" should be 2
    And the page prop "sales.0.tickets.1.of" should be 2
    And the page prop "summary.people_sold" should be 4
    And the page prop "summary.income_cents" should be 3000000

  Scenario: A members-only ticket needs the buyer's membership number
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.member} |
      | lines.0.quantity       | 1             |
    Then the form should have an error for "membership_number" saying "Member tickets are for members"

  Scenario: A member buys a member ticket
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Kasun Perera  |
      | buyer_email            | kasun@example.test |
      | membership_number      | m118          |
      | payment_method         | bank_transfer |
      | reference              | BOC 554120    |
      | lines.0.ticket_type_id | {type.member} |
      | lines.0.quantity       | 1             |
    Then I should see the message "1 ticket issued to Kasun Perera."
    And the page prop "sales.0.member_number" should be "M-118"

  Scenario: A sale needs a phone number or an email to send the tickets to
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 1             |
    Then the form should have an error for "buyer_phone" saying "phone number or an email"

  Scenario: A ticket type cannot sell more than its limit
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer          | type      | quantity |
      | Lanka Hardware | VIP table | 1        |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias       |
      | buyer_phone            | 0771234567       |
      | payment_method         | cash             |
      | lines.0.ticket_type_id | {type.vip}       |
      | lines.0.quantity       | 2                |
    Then the form should have an error for "form" saying "Only 1 VIP table left"

  Scenario: The event cannot sell more people than its capacity
    Given the event "Dinner dance 2027" has a capacity of 5
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 2        |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Amali Jayasuriya |
      | buyer_phone            | 0711234567       |
      | payment_method         | cash             |
      | lines.0.ticket_type_id | {type.couple}    |
      | lines.0.quantity       | 1                |
    Then the form should have an error for "form" saying "Only 1 place left"

  Scenario: Tickets cannot be sold before sales open
    Given the following events exist:
      | name          | starts           | status | admins         |
      | Cricket match | 2027-04-01 09:00 | draft  | nimal@ppa.test |
    And the event "Cricket match" has these ticket types:
      | name     | price |
      | Entrance | 500   |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.cricket}/tickets"
    When I send the form to "POST" "/admin/events/{event.cricket}/sales" with:
      | buyer_name             | Ruwan Dias      |
      | buyer_phone            | 0771234567      |
      | payment_method         | cash            |
      | lines.0.ticket_type_id | {type.entrance} |
      | lines.0.quantity       | 1               |
    Then the form should have an error for "form" saying "Tickets are not on sale"

  Scenario: Tickets cannot be sold after the sales close date
    Given the event "Dinner dance 2027" stops selling on "2027-01-09 23:59"
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 1             |
    Then the form should have an error for "form" saying "Ticket sales closed on"

  Scenario: A new price applies only to new sales
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "PUT" "/admin/events/{event.dinner}/ticket-types/{type.couple}" with:
      | name   | Couple |
      | price  | 18,000 |
      | people | 2      |
    Then I should see the message "Couple tickets saved."
    And the page prop "ticket_types.1.price_cents" should be 1800000
    And the page prop "sales.0.total_cents" should be 1500000
    And the page prop "summary.income_cents" should be 1500000

  Scenario: The number of people on a ticket type is fixed once it has sold
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "PUT" "/admin/events/{event.dinner}/ticket-types/{type.couple}" with:
      | name   | Couple |
      | price  | 15,000 |
      | people | 3      |
    Then the form should have an error for "people" saying "already been sold"

  Scenario: The treasurer voids a sale, which cancels its tickets
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/void" with:
      | reason | Paid twice, refunded |
    Then I should see the message "Sale voided. Its tickets are cancelled."
    And the page prop "sales.0.voided" should be true
    And each item in "sales.0.tickets" should have "cancelled" equal to true
    And the page prop "summary.people_sold" should be 0
    And the page prop "summary.income_cents" should be 0

  Scenario: An event admin cannot void a sale
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/void" with:
      | reason | Paid twice |
    Then I should be refused

  Scenario: A sale cannot be voided twice
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity | voided     |
      | Ruwan Dias | Couple | 1        | Paid twice |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/void" with:
      | reason | Again |
    Then the form should have an error for "form" saying "already voided"
