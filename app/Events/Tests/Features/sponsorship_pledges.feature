Feature: Sponsorship packages and pledges
  An event offers packages (Gold, Silver) with a price and benefits. When a
  sponsor agrees, a pledge records the package or an agreed amount and the
  benefits promised, copied so later changes to the package leave it alone.
  Payments count toward the pledge, so what is still owed is always known
  (BR-10). Each benefit is ticked when it has been given.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the following supporters exist:
      | name             | kind     |
      | Madampe Hardware | business |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/sponsors"
    And I send the form to "POST" "/admin/events/{event.dinner}/packages" with:
      | name       | Gold               |
      | amount     | 250,000            |
      | benefits[] | Logo on the banner |
      | benefits[] | Table for 10       |

  Scenario: A sponsor pledges a package and pays part of it
    Given I remember the page prop "packages.0.id" as "gold"
    When I send the form to "POST" "/admin/events/{event.dinner}/pledges" with:
      | supporter_id | {supporter.madampe} |
      | package_id   | {gold}              |
      | agreed_on    | 2027-01-05          |
    Then I should see the message "Pledge of Rs. 250,000.00 from Madampe Hardware recorded."
    And the page prop "sponsors.0.package" should be "Gold"
    And the page prop "sponsors.0.benefits" should have 2 items
    When I remember the page prop "sponsors.0.pledge_id" as "pledge"
    And I send the form to "POST" "/admin/events/{event.dinner}/contributions" with:
      | type         | sponsorship         |
      | supporter_id | {supporter.madampe} |
      | pledge_id    | {pledge}            |
      | amount       | 100,000             |
      | received_on  | 2027-01-09          |
    Then the page prop "summary.pledged_cents" should be 25000000
    And the page prop "summary.owed_cents" should be 15000000
    And the page prop "sponsors.0.owed_cents" should be 15000000
    When I visit "/admin/events/{event.dinner}/money"
    Then the page prop "statement.outstanding.pledges_cents" should be 15000000

  Scenario: A benefit is ticked when it has been given
    Given I remember the page prop "packages.0.id" as "gold"
    And I send the form to "POST" "/admin/events/{event.dinner}/pledges" with:
      | supporter_id | {supporter.madampe} |
      | package_id   | {gold}              |
      | agreed_on    | 2027-01-05          |
    And I remember the page prop "sponsors.0.benefits.0.id" as "banner"
    When I send the form to "PUT" "/admin/events/{event.dinner}/benefits/{banner}" with:
      | delivered | 1 |
    Then I should see the message "Marked as given."
    And the page prop "sponsors.0.benefits.0.delivered" should be true

  Scenario: A package with pledges cannot be removed
    Given I remember the page prop "packages.0.id" as "gold"
    And I send the form to "POST" "/admin/events/{event.dinner}/pledges" with:
      | supporter_id | {supporter.madampe} |
      | package_id   | {gold}              |
      | agreed_on    | 2027-01-05          |
    When I send the form to "DELETE" "/admin/events/{event.dinner}/packages/{gold}"
    Then the form should have an error for "form" saying "Sponsors have pledged this package, so it stays. You can still change it."

  Scenario: A pledge needs a package or an amount
    When I send the form to "POST" "/admin/events/{event.dinner}/pledges" with:
      | supporter_id | {supporter.madampe} |
      | agreed_on    | 2027-01-05          |
    Then the form should have an error for "package_id" saying "Choose a package or give the amount agreed."

  Scenario: Only the treasurer voids a pledge
    Given I send the form to "POST" "/admin/events/{event.dinner}/pledges" with:
      | supporter_id | {supporter.madampe} |
      | amount       | 75,000              |
      | agreed_on    | 2027-01-05          |
    And I remember the page prop "sponsors.0.pledge_id" as "pledge"
    When I send the form to "POST" "/admin/events/{event.dinner}/pledges/{pledge}/void" with:
      | reason | Withdrew |
    Then I should be refused
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/sponsors"
    When I send the form to "POST" "/admin/events/{event.dinner}/pledges/{pledge}/void" with:
      | reason | Withdrew |
    Then I should see the message "Pledge voided. It no longer counts as owed."
    And the page prop "summary.owed_cents" should be 0
