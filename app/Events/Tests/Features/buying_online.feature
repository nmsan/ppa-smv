Feature: Buying tickets online
  Anyone can buy tickets for an event that is on sale, and pay online. The
  places they choose are held for a short while as they pay, so nobody else
  can take them. Tickets are issued only when the payment gateway confirms
  the payment. Until a real gateway is chosen, a fake one lets testers pay,
  decline or cancel without moving money.

  Background:
    Given today is "2027-01-10 10:00"
    And the following members exist:
      | name         | number | batch |
      | Kasun Perera | M-118  | 2004  |
    And the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
      | Cricket match     | 2027-04-01 09:00 |             | draft   |
    And the event "Dinner dance 2027" has these ticket types:
      | name     | price  | people | members only | on sale |
      | Member   | 7,500  | 1      | yes          |         |
      | Couple   | 15,000 | 2      |              |         |
      | Old type | 1,000  | 1      |              | no      |

  Scenario: A visitor sees the tickets on sale
    Given I am signed out
    When I visit "/events/{event.dinner}/tickets"
    Then I should see the "public/buy-tickets" page
    And the page prop "event.name" should be "Dinner dance 2027"
    And the page prop "ticket_types" should have 2 items
    And the page prop "online" should be true

  Scenario: An event that is not on sale has no ticket page
    Given I am signed out
    When I visit "/events/{event.cricket}/tickets"
    Then the page should not be found

  Scenario: Paying online issues the tickets
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | buyer_phone            | 0771234567         |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    Then I should see the "fake-gateway" page
    And the page prop "payment.amount_cents" should be 1500000
    And I remember the page prop "payment.reference" as "payment"
    When I send the form to "POST" "/fake-gateway/{payment}" with:
      | outcome | paid |
    Then I should see the "public/order" page
    And the page prop "order.status" should be "paid"
    And the page prop "order.tickets" should have 2 items
    And the page prop "order.tickets.0.number" should be "T-0001"
    And the page should not mention "ruwan@example.test"
    And the page should not mention "0771234567"
    And the "ticket_sales" table should have a row with:
      | buyer_name     | Ruwan Dias |
      | payment_method | online     |
      | total_cents    | 1500000    |

  Scenario: A declined payment issues no tickets
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    And I remember the page prop "payment.reference" as "payment"
    And I send the form to "POST" "/fake-gateway/{payment}" with:
      | outcome | declined |
    Then the page prop "order.status" should be "declined"
    And the page prop "order.tickets" should have 0 items
    And the "ticket_sales" table should have 0 rows

  Scenario: A cancelled payment issues no tickets
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    And I remember the page prop "payment.reference" as "payment"
    And I send the form to "POST" "/fake-gateway/{payment}" with:
      | outcome | cancelled |
    Then the page prop "order.status" should be "cancelled"
    And the "ticket_sales" table should have 0 rows

  Scenario: A payment result that cannot be verified is refused
    Given I am signed out
    When I visit "/payments/return?reference=FAKE-1&order=01ARZ3NDEKTSV4RRFFQ69G5FAV&outcome=paid&amount=1500000&signature=forged"
    Then I should be refused
    And the "ticket_sales" table should have 0 rows

  Scenario: A members-only ticket bought online needs a membership number
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Kasun Perera       |
      | buyer_email            | kasun@example.test |
      | lines.0.ticket_type_id | {type.member}      |
      | lines.0.quantity       | 1                  |
    Then the form should have an error for "membership_number" saying "Member tickets are for members"

  Scenario: A ticket type that is off sale cannot be bought
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.old}         |
      | lines.0.quantity       | 1                  |
    Then the form should have an error for "form" saying "Old type tickets are not on sale"

  Scenario: Places are held while the buyer pays
    Given the event "Dinner dance 2027" has a capacity of 2
    And I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    And I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Amali Jayasuriya |
      | buyer_phone            | 0711234567       |
      | payment_method         | cash             |
      | lines.0.ticket_type_id | {type.couple}    |
      | lines.0.quantity       | 1                |
    Then the form should have an error for "form" saying "The event is full"

  Scenario: A hold that runs out frees the places
    Given the event "Dinner dance 2027" has a capacity of 2
    And I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    And it is "2027-01-10 10:20"
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    And I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Amali Jayasuriya |
      | buyer_phone            | 0711234567       |
      | payment_method         | cash             |
      | lines.0.ticket_type_id | {type.couple}    |
      | lines.0.quantity       | 1                |
    Then I should see the message "2 tickets issued to Amali Jayasuriya."

  Scenario: The event page shows online sales
    Given I am signed out
    And I am on "/events/{event.dinner}/tickets"
    When I send the form to "POST" "/events/{event.dinner}/orders" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    And I remember the page prop "payment.reference" as "payment"
    And I send the form to "POST" "/fake-gateway/{payment}" with:
      | outcome | paid |
    And I am signed in as a treasurer
    And I visit "/admin/events/{event.dinner}/tickets"
    Then the page prop "sales.0.payment_method" should be "online"
    And the page prop "sales.0.sold_by" should be null
    And the page prop "public_url" should contain "/events/"

  Scenario: A seller cannot record a sale as paid online
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | online        |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 1             |
    Then the form should have an error for "payment_method"
