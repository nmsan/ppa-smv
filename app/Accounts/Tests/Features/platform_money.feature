Feature: Money recorded elsewhere reaches the books
  A fee, a contribution, a ticket sale or a verified event expense is
  entered in the books as it is recorded, so nobody types it twice. Cash
  goes to the person who took it: each collector has their own cash
  account, made the first time they take cash, and hands it to the
  treasurer or banks it. A handover moves in the books only once the person
  receiving it confirms it. Cash kept more than 14 days is shown to the
  treasurer. Records made before the books took them in are brought in once,
  into "To be placed", and moved from there to where the money really is.

  Background:
    Given today is "2025-03-20 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name           | starts           | status  | admins         |
      | WAYO with Sena | 2025-03-29 18:00 | on_sale | nimal@ppa.test |
    And the event "WAYO with Sena" has these ticket types:
      | name   | price | people |
      | Couple | 5,000 | 1      |
    And the following members exist:
      | name         | number | status   |
      | Kasun Perera | M-271  | approved |

  Scenario: A fee received in cash is in the treasurer's cash
    Given the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as a treasurer
    And I am on "/admin/membership/payments"
    When I send the form to "POST" "/admin/membership/payments/{member.kasun}" with:
      | amount      | 2500       |
      | channel     | cash       |
      | received_on | 2025-03-05 |
    Then the books should show "cash-treasurer" at "2,500"
    And the books should show "membership-fees" at "2,500"
    And the books should show "General fund" at "297,695"

  Scenario: Until the books are open, nothing is entered and no account is asked for
    Given the books have not been opened
    And I am signed in as a treasurer
    When I visit "/admin/membership/payments"
    Then the page prop "books" should be null
    When I send the form to "POST" "/admin/membership/payments/{member.kasun}" with:
      | amount      | 2500       |
      | channel     | cash       |
      | received_on | 2025-03-05 |
    Then there should be 0 entries in the books

  Scenario: A collector's cash is theirs until the treasurer confirms the handover
    Given the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.wayo}/tickets"
    When I send the form to "POST" "/admin/events/{event.wayo}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 2             |
    Then the books should show "Cash – Nimal Silva" at "10,000"
    And the books should show "WAYO with Sena (29 Mar 2025)" at "10,000"
    When I visit "/admin/my-cash"
    Then I should see the "admin/my-cash" page
    And the page prop "accounts.0.balance_cents" should be "1000000"
    When I remember the page prop "accounts.0.id" as "float"
    And I send the form to "POST" "/admin/my-cash/handovers" with:
      | from_account_id | {float}                   |
      | to_account_id   | {account.cash-treasurer}  |
      | amount          | 12,000                    |
      | handed_on       | 2025-03-20                |
    Then the form should have an error for "amount" saying "You hold Rs. 10,000.00, less any handover still waiting. Hand over no more than that."
    When I send the form to "POST" "/admin/my-cash/handovers" with:
      | from_account_id | {float}                   |
      | to_account_id   | {account.cash-treasurer}  |
      | amount          | 10,000                    |
      | handed_on       | 2025-03-20                |
    Then I should see the message "Handover of Rs. 10,000.00 to Cash – Treasurer noted. It is entered in the books once they confirm it."
    And the books should show "Cash – Nimal Silva" at "10,000"
    Given I am signed in as a treasurer
    When I visit "/admin/accounts"
    Then the page prop "handovers_waiting" should have 1 item
    When I remember the page prop "handovers_waiting.0.id" as "handover"
    And I send the form to "POST" "/admin/my-cash/handovers/{handover}/confirm"
    Then I should see the message "Received Rs. 10,000.00 from Cash – Nimal Silva."
    And the books should show "Cash – Nimal Silva" at "0"
    And the books should show "cash-treasurer" at "10,000"

  Scenario: A collector cannot put money in someone else's cash
    Given the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.wayo}/tickets"
    When I send the form to "POST" "/admin/events/{event.wayo}/sales" with:
      | buyer_name             | Ruwan Dias               |
      | buyer_phone            | 0771234567               |
      | payment_method         | cash                     |
      | money_account_id       | {account.cash-treasurer} |
      | lines.0.ticket_type_id | {type.couple}            |
      | lines.0.quantity       | 1                        |
    Then the form should have an error for "money_account_id"
    And there should be 1 entries in the books

  Scenario: Cash kept more than 14 days is shown to the treasurer
    Given today is "2025-03-01 10:00"
    And the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.wayo}/tickets"
    And I send the form to "POST" "/admin/events/{event.wayo}/sales" with:
      | buyer_name             | Ruwan Dias    |
      | buyer_phone            | 0771234567    |
      | payment_method         | cash          |
      | lines.0.ticket_type_id | {type.couple} |
      | lines.0.quantity       | 1             |
    Given today is "2025-03-20 10:00"
    And I am signed in as a treasurer
    When I visit "/admin/accounts"
    Then the page prop "held_too_long.0.name" should be "Cash – Nimal Silva"
    And the page prop "held_too_long.0.held_too_long_cents" should be "500000"

  Scenario: A verified expense is paid from the bank, and voiding it reverses the payment
    Given the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.wayo}/money"
    And I send the form to "POST" "/admin/events/{event.wayo}/expenses" with:
      | amount   | 28,000         |
      | category | printing       |
      | payee    | Kasun Printers |
      | spent_on | 2025-03-10     |
    And I remember the page prop "expenses.0.id" as "expense"
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.wayo}/money"
    When I send the form to "POST" "/admin/events/{event.wayo}/expenses/{expense}/verify"
    Then the books should show "bank" at "267,195"
    And the books should show "WAYO with Sena (29 Mar 2025)" at "-28,000"
    When I send the form to "POST" "/admin/events/{event.wayo}/expenses/{expense}/void" with:
      | reason | Paid twice |
    Then the event "WAYO with Sena" should have no expenses that count
    And the books should show "bank" at "295,195"

  Scenario: Records made before the books took them in are brought in once
    Given the following ticket sales exist for "WAYO with Sena":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 2        |
    And the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |
    And I am signed in as a treasurer
    When I visit "/admin/accounts/setup"
    Then the page prop "not_yet_in_books.ticket_sales" should be "1"
    When I send the form to "POST" "/admin/accounts/backfill"
    Then I should see the message "1 records from the rest of the platform entered in To be placed."
    And the books should show "To be placed" at "10,000"
    And the books should show "WAYO with Sena (29 Mar 2025)" at "10,000"
    When I send the form to "POST" "/admin/accounts/backfill"
    Then the books should show "To be placed" at "10,000"

  Scenario: A payout from the payment provider reaches the bank less its fee
    Given the books were opened on "2025-01-01" with:
      | account  | amount  |
      | bank     | 295,195 |
      | provider | 10,000  |
    And I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payouts" with:
      | entered_on      | 2025-03-20     |
      | bank_account_id | {account.bank} |
      | amount          | 10,000         |
      | fee             | 300            |
    Then the books should show "provider" at "0"
    And the books should show "bank" at "304,895"
    And the books should show "provider-fees" at "300"
