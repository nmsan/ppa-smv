Feature: Event reports
  Each event has a Reports tab for the committee: ticket sales, who came,
  payments, income and expenses, sponsorship and tasks. Every list can be
  downloaded as a spreadsheet, and the statement as a PDF for the
  treasurer's report. Downloads carry names only, never phone numbers,
  emails or NICs. An events report sets every event side by side for the
  committee and the AGM (BR-14).

  Background:
    Given today is "2027-03-01 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
      | ayesh@ppa.test | Ayesh Dias  | event-admin |
    And the following events exist:
      | name              | starts           | venue          | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge    | on_sale | nimal@ppa.test |
      | Sports meet 2027  | 2027-06-01 08:00 | School grounds | draft   | ayesh@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Member | 7,500  | 1      |
      | Couple | 14,000 | 2      |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer         | type   | quantity | voided       |
      | Ruwan Dias    | Member | 2        |              |
      | Kamala Perera | Couple | 1        |              |
      | Mistake       | Member | 1        | Typed twice  |

  Scenario: The report counts people and money by ticket type
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/reports"
    Then I should see the "admin/events/reports" page
    And the page prop "tickets.people" should be 4
    And the page prop "tickets.revenue_cents" should be 2900000
    And the page prop "tickets.types.0.name" should be "Member"
    And the page prop "tickets.types.0.people" should be 2
    And the page prop "tickets.types.0.cancelled" should be 1
    And the page prop "payments.voided_sales.count" should be 1
    And the page prop "participation.no_shows" should be null

  Scenario: After the event, people never let in are no-shows
    Given it is "2027-03-15 22:00"
    And I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/reports"
    Then the page prop "participation.no_shows" should be 4
    When I visit "/admin/events/{event.dinner}/reports/no-shows.csv"
    Then I should get a "text/csv" file called "dinner-dance-2027-no-shows.csv"

  Scenario: The participant list and the statement can be downloaded
    Given I am signed in as a treasurer
    When I visit "/admin/events/{event.dinner}/reports/participants.csv"
    Then I should get a "text/csv" file called "dinner-dance-2027-participants.csv"
    And the download should contain "T-0001,Member,"
    And the download should contain "Kamala Perera"
    And the download should not contain "0770000000"
    When I visit "/admin/events/{event.dinner}/reports/statement.pdf"
    Then I should get a "application/pdf" file called "dinner-dance-2027-statement.pdf"

  Scenario: Another event's admin cannot see the report
    Given I am signed in as "ayesh@ppa.test"
    When I visit "/admin/events/{event.dinner}/reports"
    Then I should be refused
    When I visit "/admin/events/{event.dinner}/reports/sales.csv"
    Then I should be refused

  Scenario: The events report sets events side by side
    Given I am signed in as a treasurer
    When I visit "/admin/reports/events?from=2027-01-01&to=2027-12-31"
    Then I should see the "admin/reports/events" page
    And the page prop "events" should have 2 items
    And the page prop "events.0.name" should be "Dinner dance 2027"
    And the page prop "events.0.income_cents" should be 2900000
    And the page prop "totals.people" should be 4
    And the page prop "upcoming.0.name" should be "Dinner dance 2027"
    When I visit "/admin/reports/events.csv?from=2027-01-01&to=2027-12-31"
    Then I should get a "text/csv" file called "events-2027-01-01-to-2027-12-31.csv"

  Scenario: An event admin's events report shows only their events
    Given I am signed in as "ayesh@ppa.test"
    When I visit "/admin/reports/events"
    Then the page prop "events" should have 1 item
    And the page prop "events.0.name" should be "Sports meet 2027"
