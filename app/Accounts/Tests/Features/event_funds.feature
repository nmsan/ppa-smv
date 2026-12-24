Feature: Each event has its own fund
  Money for an event is kept in that event's fund, so its surplus or
  deficit is always known. A new event can be chosen on the forms as soon
  as it is planned: its fund is made the first time money is received or
  paid for it. A bill paid for an event is also that event's expense, so it
  is entered once; to take it back, the payment is reversed in the books.
  When the event is over, its balance goes to the general fund and the
  event's fund is closed.

  Background:
    Given today is "2025-03-20 10:00"
    And the following logins exist:
      | email           | name         | roles       |
      | nimal@ppa.test  | Nimal Silva  | event-admin |
    And the following events exist:
      | name             | starts           | status  | admins         |
      | WAYO with Sena   | 2025-03-29 18:00 | on_sale | nimal@ppa.test |
      | Cricket carnival | 2025-03-17 08:00 | closed  |                |
    And the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 295,195 |

  Scenario: A new event can be chosen at once
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I visit "/admin/accounts"
    Then the page prop "options.events" should have 2 items

  Scenario: An event's bill is its expense too, and its fund shows only its money
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-10            |
      | money_account_id   | {account.bank}        |
      | counterparty       | Kasun Printers        |
      | description        | Flex printing         |
      | lines.0.account_id | {account.printing}    |
      | lines.0.event_id   | {event.wayo}          |
      | lines.0.amount     | 28,000                |
      | evidence           | @image:bill.jpg       |
    Then I should see the message "Payment V2025-0001 for Rs. 28,000.00 recorded."
    And the event "WAYO with Sena" should have an expense of "28,000" from "Kasun Printers"
    And the books should show "General fund" at "295,195"
    When I visit "/admin/accounts/events/{event.wayo}"
    Then I should see the "admin/accounts/event-fund" page
    And the page prop "book.balance_cents" should be "-2800000"
    And the page prop "book.rows" should have 1 item
    And the page prop "event_statement.expenses_cents" should be "2800000"

  Scenario: An expense paid through the books is taken back by reversing the payment
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    And I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-10            |
      | money_account_id   | {account.bank}        |
      | counterparty       | Kasun Printers        |
      | description        | Flex printing         |
      | lines.0.account_id | {account.printing}    |
      | lines.0.event_id   | {event.wayo}          |
      | lines.0.amount     | 28,000                |
      | no_evidence_reason | Bill to follow        |
    And I remember entry "V2025-0001"
    When I visit "/admin/events/{event.wayo}/money"
    And I remember the page prop "expenses.0.id" as "expense"
    And I send the form to "POST" "/admin/events/{event.wayo}/expenses/{expense}/void" with:
      | reason | Paid twice |
    Then the form should have an error for "form" saying "This expense was paid through the books (V2025-0001). The treasurer reverses that payment in Accounts, and the expense is voided with it."
    When I send the form to "POST" "/admin/accounts/entries/{entry.V2025-0001}/reverse" with:
      | reason | Paid twice |
    Then the event "WAYO with Sena" should have no expenses that count
    And the books should show "bank" at "295,195"

  Scenario: The event's committee sees its fund, but not the rest of the books
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/accounts/events/{event.wayo}"
    Then I should see the "admin/accounts/event-fund" page
    And the page prop "can_see_books" should be false
    When I visit "/admin/accounts"
    Then I should be refused
    When I visit "/admin/accounts/events/{event.cricket}"
    Then I should be refused

  Scenario: A closed event's surplus goes to the general fund
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    And I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-03-12             |
      | money_account_id   | {account.bank}         |
      | counterparty       | Lanka Hardware         |
      | description        | Sponsorship            |
      | lines.0.account_id | {account.sponsorships} |
      | lines.0.event_id   | {event.cricket}        |
      | lines.0.amount     | 50,000                 |
    And I visit "/admin/accounts/events/{event.cricket}"
    And I remember the page prop "fund.id" as "cricket-fund"
    When I send the form to "POST" "/admin/accounts/fund-transfers" with:
      | entered_on      | 2025-03-18         |
      | from_fund_id    | {cricket-fund}     |
      | to_fund_id      | {fund.general}     |
      | amount          | 50,000             |
      | reason          | Carnival surplus   |
      | close_from_fund | 1                  |
    Then I should see the message "Fund transfer J2025-0002 recorded."
    And the books should show "General fund" at "345,195"
    When I visit "/admin/accounts/events/{event.cricket}"
    Then the page prop "fund.closed" should be true
