Feature: Loans, advances, gifts in kind and equipment
  Money lent to the association is owed back, never income: each lender's
  balance is kept, repaying it is not an expense, and a loan the lender
  forgives becomes a donation on that day to what it was lent for. Money
  paid to a supplier ahead of the bill waits in Advances paid until the
  bill is set against it; an event's bill is set against its advance on the
  event's own page, so the event's accounts show it. The fee agreed with a
  supplier is a reminder for the committee, not a debt. A gift given instead
  of money is income and the cost it replaced, and moves no money. Equipment
  is listed with who has it; what is on the balance sheet leaves it at cost,
  with any loss or gain, when it is sold or given away.

  Background:
    Given today is "2025-04-10 10:00"
    And the following logins exist:
      | email             | name            | roles       |
      | nimal@ppa.test    | Nimal Silva     | event-admin |
      | tharindu@ppa.test | Tharindu Perera | treasurer   |
    And the following events exist:
      | name           | starts           | status  | admins         |
      | WAYO with Sena | 2025-04-29 18:00 | on_sale | nimal@ppa.test |
    And the books were opened on "2025-03-01" with:
      | account        | amount  |
      | bank           | 500,000 |
      | loans-received | 72,500  |

  Scenario: A loan is received, part repaid, and the rest forgiven
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/loans"
    When I send the form to "POST" "/admin/accounts/loans" with:
      | lender           | M. Kumara      |
      | received_on      | 2025-04-01     |
      | amount           | 300,000        |
      | event_id         | {event.wayo}   |
      | money_account_id | {account.bank} |
    Then I should see the message "Loan from M. Kumara recorded."
    And the books should show "bank" at "800,000"
    And the books should show "WAYO with Sena (29 Apr 2025)" at "0"
    When I visit "/admin/accounts/loans"
    Then the page prop "outstanding_cents" should be "30000000"
    And the page prop "opening_unclaimed_cents" should be "7250000"
    When I remember the page prop "loans.0.id" as "loan"
    And I send the form to "POST" "/admin/accounts/loans/{loan}/repayments" with:
      | entered_on         | 2025-04-05     |
      | money_account_id   | {account.bank} |
      | amount             | 350,000        |
      | no_evidence_reason | Signed for it  |
    Then the form should have an error for "amount" saying "Only Rs. 300,000.00 is still owed on this loan."
    When I send the form to "POST" "/admin/accounts/loans/{loan}/repayments" with:
      | entered_on         | 2025-04-05     |
      | money_account_id   | {account.bank} |
      | amount             | 200,000        |
      | no_evidence_reason | Signed for it  |
    Then I should see the message "Repayment V2025-0001 recorded."
    And the books should show "WAYO with Sena (29 Apr 2025)" at "0"
    When I send the form to "POST" "/admin/accounts/loans/{loan}/forgive" with:
      | entered_on | 2025-04-08 |
      | amount     | 100,000    |
    Then I should see the message "Rs. 100,000.00 forgiven: entered as a donation in J2025-0002."
    And the books should show "WAYO with Sena (29 Apr 2025)" at "100,000"
    And the books should show "loans-received" at "72,500"

  Scenario: Loans and advances are kept on their own pages
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-04-02              |
      | money_account_id   | {account.bank}          |
      | counterparty       | M. Kumara               |
      | description        | Loan repaid             |
      | lines.0.account_id | {account.loans-received} |
      | lines.0.amount     | 50,000                  |
      | no_evidence_reason | Signed for it           |
    Then the form should have an error for "lines" saying "Loans received is kept on the Loans page, so each one stays with who it belongs to. Enter it there."

  Scenario: The band is paid in advances and its bill set against them on the event
    Given I am signed in as "tharindu@ppa.test"
    And I am on "/admin/accounts/advances"
    When I send the form to "POST" "/admin/accounts/advances" with:
      | supplier    | Flashback                 |
      | description | Band for the dinner dance |
      | event_id    | {event.wayo}              |
      | agreed      | 350,000                   |
    Then I should see the message "Flashback added."
    When I visit "/admin/accounts/advances"
    And I remember the page prop "advances.0.id" as "band"
    And I send the form to "POST" "/admin/accounts/advances/{band}/payments" with:
      | entered_on         | 2025-04-02     |
      | money_account_id   | {account.bank} |
      | amount             | 100,000        |
      | cheque_number      | 000301         |
      | no_evidence_reason | Receipt to follow |
    Then I should see the message "Advance V2025-0001 recorded."
    And the books should show "advances-paid" at "100,000"
    And the books should show "WAYO with Sena (29 Apr 2025)" at "0"
    When I visit "/admin/accounts/advances"
    Then the page prop "advances.0.due_cents" should be "25000000"
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.wayo}/money"
    And I send the form to "POST" "/admin/events/{event.wayo}/expenses" with:
      | amount   | 100,000      |
      | category | sound_lights |
      | payee    | Flashback    |
      | spent_on | 2025-04-09   |
    And I remember the page prop "expenses.0.id" as "bill"
    Given I am signed in as "tharindu@ppa.test"
    When I visit "/admin/events/{event.wayo}/money"
    Then the page prop "books.advances.0.name" should be "Advance to Flashback (Band for the dinner dance)"
    When I remember the page prop "books.advances.0.id" as "from-advance"
    And I send the form to "POST" "/admin/events/{event.wayo}/expenses/{bill}/verify" with:
      | paid_from_account_id | {from-advance} |
    Then the books should show "advances-paid" at "0"
    And the books should show "WAYO with Sena (29 Apr 2025)" at "-100,000"
    And the books should show "bank" at "400,000"

  Scenario: Trophies given instead of money
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/gifts-in-kind"
    When I send the form to "POST" "/admin/accounts/gifts-in-kind" with:
      | received_on | 2025-04-05       |
      | giver       | Lanka Sports     |
      | description | 12 trophies      |
      | account_id  | {account.prizes} |
      | value       | 45,000           |
      | event_id    | {event.wayo}     |
    Then I should see the message "Gift in kind J2025-0002 recorded."
    And the books should show "sponsorships-in-kind" at "45,000"
    And the books should show "prizes" at "45,000"
    And the books should show "WAYO with Sena (29 Apr 2025)" at "0"
    And the books should show "bank" at "500,000"

  Scenario: A projector is bought, handed over and sold
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/equipment"
    When I send the form to "POST" "/admin/accounts/equipment" with:
      | name               | Epson projector |
      | how                | bought          |
      | acquired_on        | 2025-04-02      |
      | cost               | 85,000          |
      | money_account_id   | {account.bank}  |
      | bought_from        | Abans           |
      | no_evidence_reason | Bill to follow  |
    Then I should see the message "Epson projector added to the register."
    And the books should show "equipment" at "85,000"
    When I visit "/admin/accounts/equipment"
    And I remember the page prop "items.0.id" as "projector"
    And I send the form to "POST" "/admin/accounts/equipment/{projector}/holder" with:
      | holder   | Nimal Silva   |
      | location | School office |
    Then I should see the message "Epson projector is now with Nimal Silva."
    When I send the form to "POST" "/admin/accounts/equipment/{projector}/disposal" with:
      | disposed_on      | 2025-04-09     |
      | how              | sold           |
      | proceeds         | 60,000         |
      | money_account_id | {account.bank} |
    Then I should see the message "Taken off the register in R2025-0001."
    And the books should show "equipment" at "0"
    And the books should show "other-expenses" at "25,000"
    And the books should show "bank" at "475,000"
