Feature: The cash book
  The treasurer keeps the association's books here instead of a spreadsheet.
  On screen it is a cash book: money received, money paid, money moved
  between the bank and cash. Underneath, every entry is double entry and
  balances, so the books always add up. Entries are numbered through the
  financial year and never changed or deleted: a mistake is reversed, and
  entered again. The finance reviewer checks the books but cannot change them.

  Background:
    Given today is "2025-03-20 10:00"
    And the books were opened on "2025-01-01" with:
      | account        | amount  |
      | bank           | 295,195 |
      | loans-received | 72,500  |

  Scenario: The opening position leaves the rest in the general fund
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I visit "/admin/accounts"
    Then the page prop "opening.signed_off" should be false
    And the books should show "bank" at "295,195"
    And the books should show "loans-received" at "72,500"
    And the books should show "General fund" at "222,695"

  Scenario: One deposit that is part donation and part loan
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-03-03                |
      | money_account_id   | {account.bank}            |
      | counterparty       | M. Kumara                 |
      | description        | Donation and loan         |
      | lines.0.account_id | {account.donations}       |
      | lines.0.amount     | 200,000                   |
      | lines.1.account_id | {account.loans-received}  |
      | lines.1.amount     | 300,000                   |
    Then I should see the message "Receipt R2025-0001 for Rs. 500,000.00 recorded."
    And the books should show "bank" at "795,195"
    And the books should show "loans-received" at "372,500"
    And the books should show "General fund" at "422,695"

  Scenario: Taking cash from the bank changes no fund
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/transfers" with:
      | entered_on      | 2025-03-06                  |
      | from_account_id | {account.bank}              |
      | to_account_id   | {account.cash-treasurer}    |
      | amount          | 175,000                     |
      | description     | Cheque withdrawal for the band |
      | cheque_number   | 12134                       |
    Then I should see the message "Transfer J2025-0002 recorded."
    And the books should show "bank" at "120,195"
    And the books should show "cash-treasurer" at "175,000"
    And the books should show "General fund" at "222,695"

  Scenario: Cash cannot be spent before it is there
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-04               |
      | money_account_id   | {account.cash-treasurer} |
      | counterparty       | Kasun Printers           |
      | description        | Flex printing            |
      | lines.0.account_id | {account.printing}       |
      | lines.0.amount     | 28,000                   |
      | no_evidence_reason | Bill to follow           |
    Then the form should have an error for "form" saying "Cash – Treasurer would go below zero. Record the money that came in first, or check the amount."
    And there should be 1 entries in the books

  Scenario: A payment needs the bill, or a reason there is none
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-04         |
      | money_account_id   | {account.bank}     |
      | counterparty       | Kasun Printers     |
      | description        | Flex printing      |
      | lines.0.account_id | {account.printing} |
      | lines.0.amount     | 28,000             |
    Then the form should have an error for "evidence" saying "Attach the bill or receipt, or say why there is none."

  Scenario: A mistake is reversed, not edited, and the numbers run on
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    And I send the form to "POST" "/admin/accounts/receipts" with:
      | entered_on         | 2025-03-03                |
      | money_account_id   | {account.bank}            |
      | counterparty       | A past pupil              |
      | description        | Membership fee            |
      | lines.0.account_id | {account.membership-fees} |
      | lines.0.amount     | 1,000                     |
    And I remember entry "R2025-0001"
    When I send the form to "POST" "/admin/accounts/entries/{entry.R2025-0001}/reverse" with:
      | reason | Entered twice |
    Then I should see the message "Reversed by J2025-0002."
    And the books should show "bank" at "295,195"
    And there should be 3 entries in the books
    When I send the form to "POST" "/admin/accounts/entries/{entry.R2025-0001}/reverse" with:
      | reason | Again |
    Then the form should have an error for "form" saying "This entry has already been reversed."

  Scenario: The finance reviewer signs off the opening position
    Given I am signed in as a finance reviewer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/entries/{entry.opening}/sign-off"
    Then I should see the message "J2025-0001 signed off."
    When I visit "/admin/accounts"
    Then the page prop "opening.signed_off" should be true

  Scenario: The treasurer cannot sign off their own books
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    When I send the form to "POST" "/admin/accounts/entries/{entry.opening}/sign-off"
    Then I should be refused

  Scenario: The finance reviewer sees the books but cannot write in them
    Given I am signed in as a finance reviewer
    And I am on "/admin/accounts"
    When I visit "/admin/accounts"
    Then the page prop "can.keep" should be false
    When I send the form to "POST" "/admin/accounts/transfers" with:
      | entered_on      | 2025-03-06               |
      | from_account_id | {account.bank}           |
      | to_account_id   | {account.cash-treasurer} |
      | amount          | 1,000                    |
      | description     | Test                     |
    Then I should be refused

  Scenario: A member without a finance role cannot see the books
    Given I am signed in as a committee member
    When I visit "/admin/accounts"
    Then I should be refused

  Scenario: The month's cash book carries the balance down
    Given I am signed in as a treasurer
    And I am on "/admin/accounts"
    And I send the form to "POST" "/admin/accounts/transfers" with:
      | entered_on      | 2025-02-10               |
      | from_account_id | {account.bank}           |
      | to_account_id   | {account.cash-treasurer} |
      | amount          | 10,000                   |
      | description     | Petty cash               |
    And I send the form to "POST" "/admin/accounts/payments" with:
      | entered_on         | 2025-03-18                 |
      | money_account_id   | {account.cash-treasurer}   |
      | counterparty       | Card printer               |
      | description        | Membership cards           |
      | lines.0.account_id | {account.membership-cards} |
      | lines.0.amount     | 4,000                      |
      | no_evidence_reason | Bill lost                  |
    When I visit "/admin/accounts/books/{account.cash-treasurer}?month=2025-03"
    Then I should see the "admin/accounts/book" page
    And the page prop "book.brought_down_cents" should be "1000000"
    And the page prop "book.carried_down_cents" should be "600000"
    And the page prop "book.rows" should have 1 item
