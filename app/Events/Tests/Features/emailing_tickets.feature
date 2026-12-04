Feature: Emailing tickets
  When a buyer gives an email, their tickets are emailed to them as soon as
  they are issued: one PDF with every ticket, and a link to each ticket for
  WhatsApp. A seller can send them again, to a corrected address if the first
  one was wrong. If the email cannot be sent, the sale still stands and the
  seller can send it later.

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

  Scenario: A sale with an email sends the tickets
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias         |
      | buyer_email            | ruwan@example.test |
      | payment_method         | cash               |
      | lines.0.ticket_type_id | {type.couple}      |
      | lines.0.quantity       | 1                  |
    Then I should see the message "2 tickets issued to Ruwan Dias."
    And an email with the tickets "T-0001, T-0002" should have gone to "ruwan@example.test"
    And the page prop "sales.0.tickets_sent_at" should be "2027-01-10 10:00"

  Scenario: A sale with only a phone number sends no email
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 1             |
    Then no email should have been sent
    And the page prop "sales.0.tickets_sent_at" should be null

  Scenario: Paying online emails the tickets with a link to the order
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
    Then an email with the tickets "T-0001, T-0002" should have gone to "ruwan@example.test"
    And the email should link to "/orders/"

  Scenario: A declined payment sends no email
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
    Then no email should have been sent

  Scenario: The seller sends the tickets again to a corrected address
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/send" with:
      | email | ruwan.dias@example.test |
    Then I should see the message "Tickets emailed to ruwan.dias@example.test."
    And an email with the tickets "T-0001, T-0002" should have gone to "ruwan.dias@example.test"
    And the page prop "sales.0.tickets_sent_at" should be "2027-01-10 10:00"

  Scenario: Tickets cannot be sent without an email
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/send"
    Then the form should have an error for "email" saying "Give an email to send the tickets to."
    And no email should have been sent

  Scenario: A voided sale's tickets cannot be sent
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity | voided     |
      | Ruwan Dias | Couple | 1        | Paid twice |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/send" with:
      | email | ruwan@example.test |
    Then the form should have an error for "form" saying "This sale is voided, so its tickets are cancelled."
    And no email should have been sent

  Scenario: An admin of another event cannot send a sale's tickets
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |
    And I am signed in as "kamala@ppa.test"
    When I send the form to "POST" "/admin/events/sales/{sale.ruwan}/send" with:
      | email | ruwan@example.test |
    Then I should be refused
    And no email should have been sent
