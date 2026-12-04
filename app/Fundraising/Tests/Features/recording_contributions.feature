Feature: Recording contributions
  The treasurer keeps an account for each sponsor and donor. Every payment is
  a ledger line: it is never edited, only voided with a reason, and a voided
  line stays in the history without counting.

  Background:
    Given today is "2026-11-25"
    And the following supporters exist:
      | name           | kind     |
      | Lanka Hardware | business |

  Scenario: A sponsorship for a new event adds to the account
    Given I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.lanka}"
    When I send the form to "POST" "/admin/supporters/{supporter.lanka}/contributions" with:
      | type        | sponsorship         |
      | amount      | Rs. 100,000         |
      | received_on | 2026-03-01          |
      | event_id    | new                 |
      | new_event   | Wayo with Sena 2026 |
    Then I should see the message "Sponsorship recorded."
    And the page prop "account.total_cents" should be 10000000
    And the page prop "account.by_event.0.name" should be "Wayo with Sena 2026"
    And the "fundraising_events" table should have a row with:
      | name | Wayo with Sena 2026 |

  Scenario: A voided line stays in the history but no longer counts
    Given the following contributions exist:
      | supporter      | amount | received   |
      | Lanka Hardware | 10,000 | 2026-03-01 |
      | Lanka Hardware | 10,000 | 2026-03-01 |
    And I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.lanka}"
    And I remember the page prop "account.contributions.0.id" as "duplicate"
    When I send the form to "POST" "/admin/supporters/contributions/{duplicate}/void" with:
      | reason | Entered twice |
    Then I should see the message "Contribution voided."
    And the page prop "account.total_cents" should be 1000000
    And the page prop "account.contributions" should have 2 items

  Scenario: A line cannot be voided twice
    Given the following contributions exist:
      | supporter      | amount | received   | voided        |
      | Lanka Hardware | 10,000 | 2026-03-01 | Entered twice |
    And I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.lanka}"
    And I remember the page prop "account.contributions.0.id" as "line"
    When I send the form to "POST" "/admin/supporters/contributions/{line}/void" with:
      | reason | Again |
    Then the form should have an error for "form" saying "already voided"

  Scenario: Money not yet received cannot be recorded
    Given I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.lanka}"
    When I send the form to "POST" "/admin/supporters/{supporter.lanka}/contributions" with:
      | type        | donation   |
      | amount      | 5,000      |
      | received_on | 2026-12-01 |
    Then the form should have an error for "form" saying "cannot be in the future"
    And the "contributions" table should have 0 rows

  Scenario: An amount that cannot be read is sent back
    Given I am signed in as a treasurer
    And I am on "/admin/supporters/{supporter.lanka}"
    When I send the form to "POST" "/admin/supporters/{supporter.lanka}/contributions" with:
      | type        | donation   |
      | amount      | about 10k  |
      | received_on | 2026-03-01 |
    Then the form should have an error for "amount" saying "Enter an amount such as 25,000"

  Scenario Outline: Only the treasurer and super admins open supporter accounts
    Given I am signed in as a <role>
    When I visit "/admin/supporters"
    Then the status should be <status>

    Examples:
      | role                 | status |
      | treasurer            | 200    |
      | super admin          | 200    |
      | membership secretary | 403    |
      | content editor       | 403    |
