Feature: Reports and the year end
  The reports are drawn from the books, so they always agree with them.
  Receipts and payments counts only money that came in or went out: moving
  money between the association's own accounts, and gifts in kind, are left
  out. Income and expenditure shows gifts in kind apart. On the balance
  sheet, what the association has less what it owes is always its funds.
  At the year end the treasurer adds bills still unpaid and money still owed
  to us; they count in that year and are taken out on the first day of the
  next, so the payment that follows is not counted twice. A year is closed
  once every month in it is closed, its months then stay closed, and the
  finance reviewer, never the person who closed it, signs it off. Committee
  members read the statements, not the ledger behind them.

  Background:
    Given today is "2026-02-10 10:00"
    And the following logins exist:
      | email             | name            | roles            |
      | tharindu@ppa.test | Tharindu Perera | treasurer        |
      | saman@ppa.test    | Saman Fernando  | finance-reviewer |
      | kamal@ppa.test    | Kamal Jayasena  | committee-member |
    And the books were opened on "2025-01-01" with:
      | account | amount  |
      | bank    | 500,000 |

  Scenario: Receipts and payments count only money in and out
    Given I am signed in as "tharindu@ppa.test"
    When I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-02-01          |
      | money_account_id   | {account.bank}      |
      | counterparty       | Old boys of 1998    |
      | description        | Donation            |
      | lines.0.account_id | {account.donations} |
      | lines.0.amount   | 50,000              |
    And I send the form to "POST" "/admin/accounts/transfers" with:
      | entered_on      | 2025-02-02                |
      | from_account_id | {account.bank}            |
      | to_account_id   | {account.cash-treasurer}  |
      | amount          | 5,000                     |
      | description     | Float for the dinner      |
    And I send the form to "POST" "/admin/accounts/gifts-in-kind" with:
      | received_on | 2025-02-03       |
      | giver       | Lanka Trophies   |
      | description | 12 trophies      |
      | account_id  | {account.prizes} |
      | value       | 45,000           |
    And I visit "/admin/accounts/reports/receipts-and-payments?year=2025"
    Then the report should show "Total receipts" at "50,000"
    And the report should show "Total payments" at "0"
    And the report should show "Total at the start" at "500,000"
    And the report should show "Total at the end" at "550,000"
    When I visit "/admin/accounts/reports/income-and-expenditure?year=2025"
    Then the report should show "Sponsorships in kind" under "Gifts in kind" at "45,000"
    And the report should show "Surplus for the year" at "50,000"
    When I visit "/admin/accounts/reports/balance-sheet?year=2025"
    Then the report should show "What it has less what it owes" at "550,000"
    And the report should show "Total funds" at "550,000"

  Scenario: A bill unpaid at the year end counts in its year, and once only
    Given I am signed in as "tharindu@ppa.test"
    And I am on "/admin/accounts/year-end"
    When I send the form to "POST" "/admin/accounts/year-end/2025/adjustments" with:
      | type         | bill_owed                    |
      | account_id   | {account.sound-lights}       |
      | amount       | 25,000                       |
      | description  | Sound for the December dinner |
      | counterparty | Ravi Sounds                  |
    Then I should see the message "Year-end adjustment J2025-0002 recorded."
    When I visit "/admin/accounts/reports/balance-sheet?year=2025"
    Then the report should show "Bills owed" at "25,000"
    When I visit "/admin/accounts/reports/income-and-expenditure?year=2025"
    Then the report should show "Deficit for the year" at "-25,000"
    Given every month from "2025-01" to "2025-12" has been closed
    When I send the form to "POST" "/admin/accounts/year-end/2025/close"
    Then I should see the message "The year is closed. Its months stay closed and its year-end adjustments are taken out on the first day of the next year."
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on           | 2026-01-20             |
      | money_account_id     | {account.bank}         |
      | counterparty         | Ravi Sounds            |
      | description          | Sound hire             |
      | lines.0.account_id | {account.sound-lights} |
      | lines.0.amount     | 25,000                 |
      | no_evidence_reason   | Bill to follow         |
    And I visit "/admin/accounts/reports/income-and-expenditure?year=2026"
    Then the report should show "Surplus for the year" at "0"
    When I visit "/admin/accounts/reports/balance-sheet?year=2026&to=2026-01-31"
    Then the report should show "Total" under "What it owes" at "0"

  Scenario: A year closes only when every month is closed, and someone else signs it off
    Given every month from "2025-01" to "2025-11" has been closed
    And I am signed in as "tharindu@ppa.test"
    And I am on "/admin/accounts/year-end"
    When I send the form to "POST" "/admin/accounts/year-end/2025/close"
    Then the form should have an error for "form" saying "Close every month of the year first. Still open: December 2025."
    Given every month from "2025-12" to "2025-12" has been closed
    When I send the form to "POST" "/admin/accounts/year-end/2025/close"
    And I am signed in as "saman@ppa.test"
    And I am on "/admin/accounts/year-end"
    And I send the form to "POST" "/admin/accounts/months/2025-12/reopen" with:
      | reason | A late bank charge |
    Then the form should have an error for "form" saying "The 2025 financial year is closed, so its months stay closed. Correct it in the year that is open."
    When I send the form to "POST" "/admin/accounts/year-end/2025/sign-off"
    Then I should see the message "The year is signed off."
    When I visit "/admin/accounts/year-end?year=2025"
    Then the page prop "status.closed_by" should be "Tharindu Perera"
    And the page prop "status.signed_off_by" should be "Saman Fernando"

  Scenario: A committee member reads the statements but not the ledger
    Given I am signed in as "kamal@ppa.test"
    When I visit "/admin/accounts/reports/income-and-expenditure?year=2025"
    Then I should see the "admin/accounts/reports" page
    When I visit "/admin/accounts/reports/ledger?year=2025"
    Then I should be refused
    When I visit "/admin/accounts"
    Then I should be refused
