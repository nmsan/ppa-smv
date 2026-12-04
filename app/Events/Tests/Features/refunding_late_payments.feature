Feature: Refunding late online payments
  An online buyer's places are held for a short while as they pay. If the
  payment arrives after the hold ran out and the places have gone to someone
  else, no tickets are issued and the payment must be refunded. The
  treasurer sees these payments in one list, refunds each one through the
  gateway or the bank, and records the refund's reference here. Refunds move
  money, so only the treasurer and super admins see the list.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Couple | 15,000 | 2      |
    And the following online orders exist for "Dinner dance 2027":
      | buyer        | email             | phone      | type   | quantity | status       |
      | Ruwan Dias   | ruwan@example.test | 0771234567 | Couple | 1        | needs_refund |
      | Amali Perera | amali@example.test |            | Couple | 2        | needs_refund |
      | Kasun Silva  | kasun@example.test |            | Couple | 1        | paid         |

  Scenario: Payments arriving after the places sold out are listed for refund
    Given I am signed in as a treasurer
    When I visit "/admin/events/refunds"
    Then I should see the "admin/events/refunds" page
    And the page prop "due" should have 2 items
    And the page prop "due.0.buyer_name" should be "Ruwan Dias"
    And the page prop "due.0.buyer_email" should be "ruwan@example.test"
    And the page prop "due.0.buyer_phone" should be "0771234567"
    And the page prop "due.0.total_cents" should be 1500000
    And the page prop "due.0.event" should be "Dinner dance 2027"
    And the page prop "due.1.total_cents" should be 3000000

  Scenario: The treasurer records a refund
    Given I am signed in as a treasurer
    And I am on "/admin/events/refunds"
    When I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference | REF-88213              |
      | note      | Refunded to the card   |
    Then I should see the message "Refund to Ruwan Dias recorded."
    And the page prop "due" should have 1 item
    And the page prop "refunded.0.buyer_name" should be "Ruwan Dias"
    And the page prop "refunded.0.refund_reference" should be "REF-88213"
    And the page prop "refunded.0.refunded_at" should be "2027-01-10 10:00"

  Scenario: The buyer's order page says the payment was refunded
    Given I am signed in as a treasurer
    And I am on "/admin/events/refunds"
    And I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference | REF-88213 |
    And I am signed out
    When I visit "/orders/{order.ruwan.code}"
    Then the page prop "order.status" should be "refunded"

  Scenario: A refund needs its reference
    Given I am signed in as a treasurer
    And I am on "/admin/events/refunds"
    When I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference |  |
    Then the form should have an error for "reference" saying "Give the refund's reference from the gateway or the bank."

  Scenario: A refund is recorded only once
    Given I am signed in as a treasurer
    And I am on "/admin/events/refunds"
    When I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference | REF-88213 |
    And I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference | REF-88214 |
    Then the form should have an error for "form" saying "This order is not waiting for a refund."

  Scenario: A paid order with tickets cannot be marked refunded
    Given I am signed in as a treasurer
    And I am on "/admin/events/refunds"
    When I send the form to "POST" "/admin/events/orders/{order.kasun}/refunded" with:
      | reference | REF-1 |
    Then the form should have an error for "form" saying "This order is not waiting for a refund."

  Scenario: The events list tells the treasurer refunds are due
    Given I am signed in as a treasurer
    When I visit "/admin/events"
    Then the page prop "refunds_due" should be 2

  Scenario: An event admin does not see refunds
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/refunds"
    Then I should be refused
    When I visit "/admin/events"
    Then the page prop "refunds_due" should be null

  Scenario: An event admin cannot record a refund
    Given I am signed in as "nimal@ppa.test"
    When I send the form to "POST" "/admin/events/orders/{order.ruwan}/refunded" with:
      | reference | REF-88213 |
    Then I should be refused
