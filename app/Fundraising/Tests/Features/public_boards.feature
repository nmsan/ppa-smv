Feature: The public sponsors and donors pages
  Sponsorships and donations each have their own public page, largest first.
  Supporters who asked not to be shown are left out of the public pages and
  the home page, but stay in the treasurer's accounts.

  Background:
    Given the website content is in place
    And the following supporters exist:
      | name           | kind       | shown | note     |
      | Lanka Hardware | business   | yes   |          |
      | Well Wisher    | individual | yes   | A/L 1996 |
      | Quiet Donor    | individual | no    |          |
    And the following contributions exist:
      | supporter      | type        | amount  | event               |
      | Lanka Hardware | sponsorship | 100,000 | Wayo with Sena 2026 |
      | Lanka Hardware | sponsorship | 50,000  | Cricket Trophy 2026 |
      | Well Wisher    | sponsorship | 10,000  |                     |
      | Well Wisher    | donation    | 4,000   |                     |
      | Quiet Donor    | donation    | 9,000   |                     |
      | Quiet Donor    | donation    | 1,000   |                     |

  Scenario: Sponsors are listed with what they gave to each event
    When I visit "/projects/sponsors"
    Then the page prop "sponsors" should have 2 items
    And the page prop "sponsors.0.name" should be "Lanka Hardware"
    And the page prop "sponsors.0.total_cents" should be 15000000
    And the page prop "sponsors.0.events" should have 2 items

  Scenario: Donations have their own page, without hidden donors
    When I visit "/projects/donors"
    Then the page prop "donors" should have 1 item
    And the page prop "donors.0.name" should be "Well Wisher"
    And the page prop "donors.0.note" should be "A/L 1996"
    And the page prop "donors.0.events.0.name" should be "General donation"
    And the page should not mention "Quiet Donor"

  Scenario: The treasurer still sees the hidden donor
    Given I am signed in as a treasurer
    When I visit "/admin/supporters"
    Then the page prop "supporters" should have 3 items
    And the page prop "supporters.0.name" should be "Lanka Hardware"
    And the page prop "supporters.2.name" should be "Quiet Donor"
