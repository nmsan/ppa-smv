Feature: Event reminders
  Ticket holders are reminded two days before the event and on its
  morning, by the daily 7 am run. Each reminder goes to each buyer once,
  even if they bought more than once. Buyers who gave no email are listed
  on the Notices tab with their phone number, so someone can call them.
  Overdue tasks are also sent to the event's admins (BR-13).

  Background:
    Given today is "2027-03-01 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price |
      | Member | 7,500 |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer         | type   | quantity | email              |
      | Ruwan Dias    | Member | 2        | ruwan@example.test |
      | Ruwan Dias    | Member | 1        | ruwan@example.test |
      | Walk In Buyer | Member | 1        |                    |

  Scenario: Ticket holders are reminded two days before
    Given it is "2027-03-13 07:00"
    When the daily reminders go out
    Then an email "Reminder: Dinner dance 2027 on Monday 15 March" should have gone to "ruwan@example.test"
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/notices"
    Then the page prop "notices.0.title" should be "Reminder two days before"
    And the page prop "notices.0.sent" should be 1
    And the page prop "notices.0.failed.0.name" should be "Walk In Buyer"
    And the page prop "notices.0.failed.0.phone" should be "0770000000"

  Scenario: Ticket holders are reminded on the morning, once
    Given it is "2027-03-15 07:00"
    When the daily reminders go out
    And the daily reminders go out
    Then an email "Today: Dinner dance 2027" should have gone to "ruwan@example.test"
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/notices"
    Then the page prop "notices" should have 1 item
    And the page prop "notices.0.sent" should be 1

  Scenario: No reminders for a cancelled event
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}"
    And I send the form to "POST" "/admin/events/{event.dinner}/cancel" with:
      | reason | The hotel has closed. |
    And it is "2027-03-13 07:00"
    When the daily reminders go out
    Then no email "Reminder: Dinner dance 2027 on Monday 15 March" should have been sent

  Scenario: An overdue task is also sent to the event admins
    Given the following members exist:
      | name         | email              |
      | Kamal Perera | kamal@example.test |
    And the event "Dinner dance 2027" has this committee:
      | member       | responsibility |
      | Kamal Perera | Music          |
    And the event "Dinner dance 2027" has these tasks:
      | title         | for          | due        |
      | Book the band | Kamal Perera | 2027-02-25 |
    When the daily reminders go out
    Then an email "Overdue: Book the band" should have gone to "kamal@example.test"
    And an email "Overdue: Book the band" should have gone to "nimal@ppa.test"
