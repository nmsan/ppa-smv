Feature: Donations, managed from the event
  Donations for the event are recorded on its page and kept as Fundraising
  contributions. A donor can ask to stay anonymous: the gift still counts,
  and the treasurer still sees who gave it, but it is kept off the public
  donors page.

  Background:
    Given today is "2027-01-10 10:00"
    And the following events exist:
      | name              | starts           | venue       | status  |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale |
    And the following supporters exist:
      | name          | kind       | email             |
      | Kamala Perera | individual | kamala@mail.test  |

  Scenario: A donation counts toward the event's income
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | donation           |
      | supporter_id | {supporter.kamala} |
      | amount       | 10,000             |
      | received_on  | 2027-01-08         |
    Then I should see the message "Donation of Rs. 10,000.00 from Kamala Perera recorded. A thank-you email has gone to them."
    And the page prop "summary.donation_cents" should be 1000000
    And the page prop "donations.0.supporter.name" should be "Kamala Perera"
    When I visit "/admin/events/{event.dinner}/money"
    Then the page prop "statement.income.rows.0.label" should be "Donations"
    And the page prop "statement.income.actual_cents" should be 1000000

  Scenario: An anonymous donation is kept off the public donors page
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | donation           |
      | supporter_id | {supporter.kamala} |
      | amount       | 10,000             |
      | received_on  | 2027-01-08         |
      | anonymous    | 1                  |
    Then the page prop "donations.0.anonymous" should be true
    And the page prop "donations.0.supporter.name" should be "Kamala Perera"
    Given the website content is in place
    And I am signed out
    When I visit "/projects/donors"
    Then the page should not mention "Kamala Perera"
