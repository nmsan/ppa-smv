Feature: An event's money
  Each event has a budget: the income it expects and what it expects to
  spend, by category. The people running the event record what they spend,
  with the receipt, and the treasurer verifies each expense (BR-010). The
  Money tab sets budget against actual, so the committee sees whether the
  event will make a surplus or a deficit. A wrong expense is voided with a
  reason and entered again, never changed or deleted (BR-008).

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
      | ayesh@ppa.test | Ayesh Dias  | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |

  Scenario: The budget is set against what actually came in and went out
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Member | 4        |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/budget" with:
      | kind     | income    |
      | category | tickets   |
      | amount   | 1,500,000 |
    And I send the form to "POST" "/admin/events/{event.dinner}/budget" with:
      | kind        | expense          |
      | category    | food             |
      | amount      | 600,000          |
      | description | Dinner for 200   |
    And I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount   | 45,000            |
      | category | food              |
      | payee    | Waters Edge Hotel |
      | spent_on | 2027-01-09        |
    Then the page prop "statement.income.budget_cents" should be 150000000
    And the page prop "statement.income.actual_cents" should be 3000000
    And the page prop "statement.expenses.budget_cents" should be 60000000
    And the page prop "statement.expenses.actual_cents" should be 4500000
    And the page prop "statement.result.actual_cents" should be -1500000
    And the page prop "budget" should have 2 items

  Scenario: An event admin records an expense with its receipt, and the treasurer verifies it
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount      | 45,000                  |
      | category    | food                    |
      | payee       | Waters Edge Hotel       |
      | spent_on    | 2027-01-09              |
      | description | Deposit for the dinner  |
      | receipt     | @image:receipt.jpg      |
    Then I should see the message "Rs. 45,000.00 to Waters Edge Hotel recorded. It waits for the treasurer to verify it."
    And the page prop "expenses.0.verified" should be false
    And the page prop "expenses.0.has_receipt" should be true
    And the page prop "statement.expenses.unverified_cents" should be 4500000
    And I remember the page prop "expenses.0.id" as "expense.deposit"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses/{expense.deposit}/verify"
    Then I should be refused
    Given I am signed in as a treasurer
    When I visit "/admin/events/{event.dinner}"
    Then the page prop "needs.0.title" should be "1 expense to verify"
    When I visit "/admin/events/{event.dinner}/expenses/{expense.deposit}/receipt"
    Then I should get a "image/jpeg" file called "receipt-2027-01-09.jpg"
    Given I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses/{expense.deposit}/verify"
    Then I should see the message "Expense verified."
    And the page prop "expenses.0.verified" should be true
    And the page prop "statement.expenses.unverified_cents" should be 0

  Scenario: A mistake is voided with a reason and stays on the list
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount   | 4,500             |
      | category | printing          |
      | payee    | Madampe Printers  |
      | spent_on | 2027-01-08        |
    And I remember the page prop "expenses.0.id" as "expense.print"
    And I send the form to "POST" "/admin/events/{event.dinner}/expenses/{expense.print}/void" with:
      | reason | Should have been 45,000 |
    Then I should see the message "Expense voided. It no longer counts."
    And the page prop "expenses.0.voided" should be true
    And the page prop "expenses.0.void_reason" should be "Should have been 45,000"
    And the page prop "statement.expenses.actual_cents" should be 0

  Scenario: Only the treasurer can void an expense that has been verified
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount   | 20,000      |
      | category | sound_lights |
      | payee    | DJ Ravi     |
      | spent_on | 2027-01-09  |
    Then I should see the message "Rs. 20,000.00 to DJ Ravi recorded."
    And the page prop "expenses.0.verified" should be true
    And I remember the page prop "expenses.0.id" as "expense.dj"
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses/{expense.dj}/void" with:
      | reason | Wrong amount |
    Then I should be refused

  Scenario: Bills that arrive after the event can still be entered, but the budget is fixed
    Given the following events exist:
      | name             | starts           | venue  | status | admins         |
      | Get-together 2026 | 2026-12-13 18:00 | School | held   | nimal@ppa.test |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.get-together}/money"
    When I send the form to "POST" "/admin/events/{event.get-together}/expenses" with:
      | amount   | 8,000          |
      | category | transport      |
      | payee    | Kamal Transport |
      | spent_on | 2027-01-05     |
    Then the page prop "statement.expenses.actual_cents" should be 800000
    And the page prop "can.plan_budget" should be false
    When I send the form to "POST" "/admin/events/{event.get-together}/budget" with:
      | kind     | expense |
      | category | food    |
      | amount   | 10,000  |
    Then the form should have an error for "form" saying "This event is held, so it can no longer be changed."

  Scenario: Receipts are only for those who manage the event
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount   | 45,000            |
      | category | food              |
      | payee    | Waters Edge Hotel |
      | spent_on | 2027-01-09        |
      | receipt  | @image:bill.jpg   |
    And I remember the page prop "expenses.0.id" as "expense.bill"
    Given I am signed in as "ayesh@ppa.test"
    When I visit "/admin/events/{event.dinner}/expenses/{expense.bill}/receipt"
    Then I should be refused
