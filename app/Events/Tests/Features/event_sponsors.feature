Feature: Sponsors, managed from the event
  Sponsorships are recorded on the event's page but are ordinary Fundraising
  contributions, so the supporter's account and the public sponsors page
  show them and nothing is counted twice. The first one recorded starts the
  event's own fundraising records. Those who manage the event record them,
  as they sell tickets; only the treasurer voids them. A sponsor is thanked
  by email unless that is turned off.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the following supporters exist:
      | name             | kind     | email                  |
      | Madampe Hardware | business | accounts@hardware.test |

  Scenario: An event admin records a sponsorship and the sponsor is thanked
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | sponsorship           |
      | supporter_id | {supporter.madampe}   |
      | amount       | 50,000                |
      | received_on  | 2027-01-09            |
      | reference    | RCPT-0042             |
    Then I should see the message "Sponsorship of Rs. 50,000.00 from Madampe Hardware recorded. A thank-you email has gone to them."
    And the page prop "summary.sponsorship_cents" should be 5000000
    And the page prop "sponsors.0.supporter.name" should be "Madampe Hardware"
    And the page prop "linked.name" should be "Dinner dance 2027"
    And an email "Thank you for supporting Dinner dance 2027" should have gone to "accounts@hardware.test"
    When I visit "/admin/events/{event.dinner}/money"
    Then the page prop "statement.income.actual_cents" should be 5000000

  Scenario: The sponsorship shows on the supporter's account and the event in Fundraising
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | sponsorship         |
      | supporter_id | {supporter.madampe} |
      | amount       | 50,000              |
      | received_on  | 2027-01-09          |
      | send_thanks  | 0                   |
    Then no email should have been sent
    When I visit "/admin/supporters"
    Then the page prop "events.0.name" should be "Dinner dance 2027"
    And the page prop "events.0.sponsorship_cents" should be 5000000
    And the page prop "events.0.linked_event.name" should be "Dinner dance 2027"

  Scenario: A new sponsor can be added while recording
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type                | sponsorship  |
      | new_supporter_name  | Madampe Prints |
      | new_supporter_kind  | business     |
      | amount              | 15,000       |
      | received_on         | 2027-01-09   |
    Then the page prop "sponsors.0.supporter.name" should be "Madampe Prints"

  Scenario: Only the treasurer voids a sponsorship
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | sponsorship         |
      | supporter_id | {supporter.madampe} |
      | amount       | 50,000              |
      | received_on  | 2027-01-09          |
    And I remember the page prop "sponsors.0.payments.0.id" as "payment"
    And I send the form to "POST" "/admin/events/{event.dinner}/contributions/{payment}/void" with:
      | reason | Cheque bounced |
    Then I should be refused
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions/{payment}/void" with:
      | reason | Cheque bounced |
    Then I should see the message "Voided. It no longer counts."
    And the page prop "summary.sponsorship_cents" should be 0

  Scenario: The treasurer links the event to a fundraising event already in use
    Given the following contributions exist:
      | supporter        | type        | amount | event         | received   |
      | Madampe Hardware | sponsorship | 30,000 | Annual dinner | 2026-12-20 |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    Then the page prop "unlinked_fundraising_events.0.name" should be "Annual dinner"
    When I remember the page prop "unlinked_fundraising_events.0.id" as "annual"
    And I send the form to "POST" "/admin/events/{event.dinner}/fundraising" with:
      | fundraising_event_id | {annual} |
    Then I should see the message "Linked. Its sponsorships and donations now show here."
    And the page prop "summary.sponsorship_cents" should be 3000000
