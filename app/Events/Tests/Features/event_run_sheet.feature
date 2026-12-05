Feature: The run sheet for the day
  The run sheet is the timetable for the day of the event: what happens at
  what time and who on the event committee looks after it. Lines after
  midnight come at the end. It is printed for the helpers, with the
  committee's phone numbers, and kept as it was once the event is over
  (BR-03).

  Background:
    Given today is "2027-03-01 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the following members exist:
      | name         | email              |
      | Kamal Perera | kamal@example.test |
    And the event "Dinner dance 2027" has this committee:
      | member       | responsibility |
      | Kamal Perera | Music          |

  Scenario: The evening is set out in order, past midnight included
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/run-sheet"
    When I send the form to "POST" "/admin/events/{event.dinner}/run-sheet" with:
      | starts_at | 00:30     |
      | title     | Last song |
    Then I should see the message "00:30 Last song added."
    When I remember the page prop "committee.0.id" as "kamal"
    And I send the form to "POST" "/admin/events/{event.dinner}/run-sheet" with:
      | starts_at | 19:00          |
      | ends_at   | 19:30          |
      | title     | Welcome drinks |
      | lead_id   | {kamal}        |
    Then the page prop "items.0.title" should be "Welcome drinks"
    And the page prop "items.0.lead.name" should be "Kamal Perera"
    And the page prop "items.1.title" should be "Last song"
    When I visit "/admin/events/{event.dinner}/run-sheet.pdf"
    Then I should get a "application/pdf" file called "dinner-dance-2027-run-sheet.pdf"

  Scenario: A time has to be a time
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/run-sheet"
    When I send the form to "POST" "/admin/events/{event.dinner}/run-sheet" with:
      | starts_at | 7pm     |
      | title     | Welcome |
    Then the form should have an error for "starts_at" saying "Give the time as 18:30."

  Scenario: A line can be changed and taken off
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/run-sheet"
    And I send the form to "POST" "/admin/events/{event.dinner}/run-sheet" with:
      | starts_at | 19:00   |
      | title     | Welcome |
    And I remember the page prop "items.0.id" as "welcome"
    When I send the form to "PUT" "/admin/events/{event.dinner}/run-sheet/{welcome}" with:
      | starts_at | 19:15                           |
      | title     | Welcome speech by the President |
    Then I should see the message "Saved."
    And the page prop "items.0.starts_at" should be "19:15"
    When I send the form to "DELETE" "/admin/events/{event.dinner}/run-sheet/{welcome}"
    Then I should see the message "Taken off the run sheet."
    And the page prop "items" should have 0 items

  Scenario: Once the event is held the run sheet stays as it was
    Given I am signed in as a treasurer
    And it is "2027-03-15 20:00"
    And I am on "/admin/events/{event.dinner}"
    And I send the form to "POST" "/admin/events/{event.dinner}/held"
    When I visit "/admin/events/{event.dinner}/run-sheet"
    Then the page prop "can.organise" should be false
    When I send the form to "POST" "/admin/events/{event.dinner}/run-sheet" with:
      | starts_at | 19:00   |
      | title     | Welcome |
    Then the form should have an error for "form"
