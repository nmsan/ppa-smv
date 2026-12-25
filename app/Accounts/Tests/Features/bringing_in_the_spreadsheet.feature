Feature: Bringing in the spreadsheet
  The old sheet's lines come into the books through a mapping file the
  treasurer checks, so nothing is guessed. Rows with the same reference make
  one entry, and their amounts must add up to what the bank or cash book
  shows: a netted line is grossed up, a combined one split. A check enters
  everything by the usual rules and then undoes it, listing every problem
  with its line. NIC and phone numbers never come in. The sheet's reference
  stays on each entry. The finance reviewer signs the import off, never the
  person who brought it in.

  Background:
    Given today is "2025-06-10 10:00"
    And the following logins exist:
      | email             | name            | roles            |
      | tharindu@ppa.test | Tharindu Perera | treasurer        |
      | saman@ppa.test    | Saman Fernando  | finance-reviewer |
    And the following events exist:
      | name           | starts           | status |
      | WAYO with Sena | 2025-03-29 18:00 | held   |
    And the books were opened on "2025-02-01" with:
      | account | amount  |
      | bank    | 400,000 |

  Scenario: A ticket sale banked less a loan repayment is entered in full
    Given I am signed in as "tharindu@ppa.test"
    And I am on "/admin/accounts/imports"
    When I bring in this mapping:
      """
      ref,date,kind,money_account,account,amount,banked,fund,event,party,counterparty,description,memo
      2025-03-R26,2025-03-24,,bank,loans-received,"500,000.00","500,000.00",,,M. Kumara,,Loan for the concert,
      2025-04-R18,2025-04-02,,bank,tickets,"353,250.00","53,250.00",,WAYO with Sena,,,Ticket sale,
      2025-04-R18,,,bank,loans-received,"-300,000.00",,,,M. Kumara,,,Paid back from the takings
      """
    Then I should see the message "Brought in 2 entries. The finance reviewer signs the import off."
    And the books should show "bank" at "953,250"
    And the books should show "WAYO with Sena (29 Mar 2025)" at "353,250"
    When I visit "/admin/accounts/loans"
    Then the page prop "loans.0.lender" should be "M. Kumara"
    And the page prop "outstanding_cents" should be "20000000"

  Scenario: A check lists every problem and keeps nothing
    Given I am signed in as "tharindu@ppa.test"
    When I check this mapping:
      """
      ref,date,kind,money_account,account,amount,banked,fund,event,party,counterparty,description,memo
      2025-04-R19,2025-04-02,,bank,tickets,"50,000.00","46,000.00",,WAYO with Sena,,,Online sales,
      2025-04-R20,2025-04-02,,bank,donations,"1,000.00","1,000.00",,,,,Anoma 900000001V,
      """
    Then the page prop "check.ok" should be "false"
    And the page prop "check.errors.0" should be "Line 2 (2025-04-R19): its lines add up to 50,000.00 but 46,000.00 was banked. Gross it up or split it so they agree."
    And the page prop "check.errors.1" should be "Line 3 (2025-04-R20): remove the NIC, phone or account number from description."
    And there should be 1 entries in the books
    When I check this mapping:
      """
      ref,date,kind,money_account,account,amount,banked,fund,event,party,counterparty,description,memo
      2025-04-R19,2025-04-02,,bank,tickets,"50,000.00","46,000.00",,WAYO with Sena,,,Online sales,
      2025-04-R19,,,bank,provider-fees,"-4,000.00",,,WAYO with Sena,,,,The provider's 8%
      """
    Then the page prop "check.ok" should be "true"
    And the page prop "check.entries.0.number" should be "R2025-0001"
    And the page prop "check.balances.0.cents" should be "44600000"
    And there should be 1 entries in the books

  Scenario: The reviewer signs off the import, not the treasurer who brought it in
    Given I am signed in as "tharindu@ppa.test"
    And I am on "/admin/accounts/imports"
    When I bring in this mapping:
      """
      ref,date,kind,money_account,account,amount,banked,fund,event,party,counterparty,description,memo
      2025-02-R01,2025-02-03,,bank,donations,"25,000.00","25,000.00",,,,Kamal Silva,Donation,
      """
    Then the page prop "imports.0.can_sign_off" should be "false"
    Given I am signed in as "saman@ppa.test"
    And I am on "/admin/accounts/imports"
    When I remember the page prop "imports.0.id" as "import"
    And I send the form to "POST" "/admin/accounts/imports/{import}/sign-off"
    Then I should see the message "The import of mapping.csv is signed off."
    And the page prop "imports.0.signed_off_by" should be "Saman Fernando"
