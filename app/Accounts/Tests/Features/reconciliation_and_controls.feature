Feature: Reconciling the bank and closing the month
  Each month the bank's statement is read in and matched to the books:
  exact pairs match on their own, the rest are matched by hand, and what
  only the statement shows (bank charges, interest) is entered in one click.
  The reconciliation shows the statement balance, less cheques not yet
  presented, plus deposits not yet credited, coming to the balance in the
  books. Once the bank is reconciled and the treasurer's cash counted with a
  witness, the treasurer closes the month and nothing more can be dated in
  it. The finance reviewer signs off the reconciliation, any cash count that
  did not agree, and the month; only the reviewer can reopen it, saying why.
  A payment above the approval limit waits for the reviewer.

  Background:
    Given today is "2025-04-10 10:00"
    And the books were opened on "2025-03-01" with:
      | account        | amount  |
      | bank           | 100,000 |
      | cash-treasurer | 5,000   |

  Scenario: The statement is matched to the books and March reconciled
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/bank/{account.bank}?month=2025-03"
    And I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-03-03          |
      | money_account_id   | {account.bank}      |
      | counterparty       | A Perera            |
      | description        | Donation            |
      | reference          | CEFT-881            |
      | lines.0.account_id | {account.donations} |
      | lines.0.amount     | 25,000              |
    And I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-28         |
      | money_account_id   | {account.bank}     |
      | counterparty       | Kasun Printers     |
      | description        | Flex printing      |
      | cheque_number      | 000123             |
      | lines.0.account_id | {account.printing} |
      | lines.0.amount     | 28,000             |
      | no_evidence_reason | Bill to follow     |
    When I upload this CSV as "file" to "/admin/accounts/bank/{account.bank}/statements":
      """
      Commercial Bank of Ceylon PLC
      Txn Date,Description,Cheque No,Debit,Credit,Balance
      04/03/2025,CEFT 881 A PERERA,,,"25,000.00","125,000.00"
      31/03/2025,SERVICE CHARGE,,150.00,,"124,850.00"
      """
    Then I should see the message "Statement read: 2 new lines. 1 matched on their own."
    When I visit "/admin/accounts/bank/{account.bank}?month=2025-03"
    Then I should see the "admin/accounts/bank" page
    And the page prop "unmatched_statement" should have 1 item
    And the page prop "reconciliation.not_presented_cents" should be "2800000"
    And the page prop "reconciliation.statement_balance_cents" should be "12485000"
    When I remember the page prop "unmatched_statement.0.id" as "charge"
    And I send the form to "POST" "/admin/accounts/bank/lines/{charge}/entry" with:
      | as | charges |
    Then I should see the message "Entered as V2025-0002 and matched."
    And the books should show "bank-charges" at "150"
    When I send the form to "POST" "/admin/accounts/bank/{account.bank}/reconciliations/2025-03" with:
      | statement_balance | 124,000.00 |
    Then the form should have an error for "statement_balance" saying "The statement and the books differ by Rs. 850.00. Check the statement balance, then look for what is missing on either side."
    When I send the form to "POST" "/admin/accounts/bank/{account.bank}/reconciliations/2025-03" with:
      | statement_balance | 124,850.00 |
    Then I should see the message "Reconciliation for March 2025 prepared. It goes to the finance reviewer to sign off."

  Scenario: March closes once reconciled and counted, and is signed off and reopened by the reviewer
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/months"
    When I send the form to "POST" "/admin/accounts/months/2025-03/close"
    Then the form should have an error for "form" saying "Reconcile Bank – ComBank Madampe for the month first."
    When I send the form to "POST" "/admin/accounts/bank/{account.bank}/reconciliations/2025-03" with:
      | statement_balance | 100,000 |
    And I send the form to "POST" "/admin/accounts/cash-counts" with:
      | account_id | {account.cash-treasurer} |
      | counted_on | 2025-03-31               |
      | counted    | 5,000                    |
      | witness    | Nimal Silva              |
    Then I should see the message "Count recorded: it agrees with the books."
    When I send the form to "POST" "/admin/accounts/months/2025-03/close"
    Then I should see the message "March 2025 closed. Nothing can now be dated in it."
    When I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-03-20          |
      | money_account_id   | {account.bank}      |
      | counterparty       | A Perera            |
      | description        | Donation            |
      | lines.0.account_id | {account.donations} |
      | lines.0.amount     | 1,000               |
    Then the form should have an error for "entered_on" saying "March 2025 is closed, so nothing can be dated in it. Date it in an open month, or ask the finance reviewer to reopen March 2025."
    Given I am signed in as a finance reviewer
    And I am on "/admin/accounts/months"
    When I send the form to "POST" "/admin/accounts/months/2025-03/sign-off"
    Then the form should have an error for "form" saying "Sign off the Bank – ComBank Madampe reconciliation first."
    When I visit "/admin/accounts/bank/{account.bank}?month=2025-03"
    And I remember the page prop "prepared.id" as "reconciliation"
    And I send the form to "POST" "/admin/accounts/reconciliations/{reconciliation}/sign-off"
    And I send the form to "POST" "/admin/accounts/months/2025-03/sign-off"
    Then I should see the message "March 2025 signed off."
    When I send the form to "POST" "/admin/accounts/months/2025-03/reopen" with:
      | reason | |
    Then the form should have an error for "reason" saying "Say why the month is being reopened."
    When I send the form to "POST" "/admin/accounts/months/2025-03/reopen" with:
      | reason | A bank charge was missed |
    Then I should see the message "March 2025 reopened."

  Scenario: Cash found short is entered at once and signed off by someone else
    Given I am signed in as a treasurer
    And I am on "/admin/accounts/cash-counts"
    When I send the form to "POST" "/admin/accounts/cash-counts" with:
      | account_id | {account.cash-treasurer} |
      | counted_on | 2025-04-01               |
      | counted    | 4,750                    |
      | witness    | Nimal Silva              |
    Then I should see the message "Count recorded: Rs. 250.00 short. The books now show what was counted; the finance reviewer signs the difference off."
    And the books should show "cash-treasurer" at "4,750"
    And the books should show "cash-over-short" at "250"
    When I visit "/admin/accounts/cash-counts"
    And I remember the page prop "counts.0.id" as "count"
    And I send the form to "POST" "/admin/accounts/cash-counts/{count}/sign-off"
    Then I should be refused
    Given I am signed in as a finance reviewer
    And I am on "/admin/accounts/cash-counts"
    When I send the form to "POST" "/admin/accounts/cash-counts/{count}/sign-off"
    Then I should see the message "Cash count signed off."

  Scenario: A payment above the limit waits for the finance reviewer
    Given payments above "50,000" need the finance reviewer's approval
    And I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-04-02             |
      | money_account_id   | {account.bank}         |
      | counterparty       | Waters Edge            |
      | description        | Hall advance           |
      | lines.0.account_id | {account.venue}        |
      | lines.0.amount     | 75,000                 |
      | no_evidence_reason | Agreement to follow    |
    Then I should see the message "The payment of Rs. 75,000.00 is above the approval limit, so it waits for the finance reviewer before it is entered."
    And there should be 1 entries in the books
    Given I am signed in as a finance reviewer
    When I visit "/admin/accounts/approvals"
    Then I should see the "admin/accounts/approvals" page
    When I remember the page prop "waiting.0.id" as "payment"
    And I send the form to "POST" "/admin/accounts/approvals/{payment}/approve"
    Then I should see the message "Approved and entered as V2025-0001."
    And the books should show "bank" at "25,000"
