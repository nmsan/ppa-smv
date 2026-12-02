Feature: Editing the website
  Content editors change the public pages themselves. A save shows on the
  website at once, every field the page needs must be filled in, and nobody
  else can change the content.

  Background:
    Given the website content is in place

  Scenario: An editor rewrites the goals page
    Given I am signed in as a content editor
    And I am on "/admin/content/goals"
    When I send the form to "PUT" "/admin/content/goals" with:
      | data.title           | What we stand for            |
      | data.intro           | Our aims, agreed at the AGM. |
      | data.items.0.marker  | A                            |
      | data.items.0.text    | Support the school.          |
    Then I should see the message "Goals and objectives saved."
    When I visit "/association/goals"
    Then the page prop "goals.title" should be "What we stand for"
    And the page prop "goals.items" should have 1 item

  Scenario: A goal without text is sent back, naming the field
    Given I am signed in as a content editor
    And I am on "/admin/content/goals"
    When I send the form to "PUT" "/admin/content/goals" with:
      | data.title          | What we stand for            |
      | data.intro          | Our aims, agreed at the AGM. |
      | data.items.0.marker | A                            |
      | data.items.0.text   |                              |
    Then the form should have an error for "data.items.0.text" saying "The Goal field is required."

  Scenario: An upcoming event shows on the home page
    Given today is "2026-12-02"
    And I am signed in as a content editor
    And I am on "/admin/content/news"
    When I send the form to "POST" "/admin/content/news/entries" with:
      | data.type   | event                       |
      | data.title  | Annual general meeting 2027 |
      | data.date   | 2027-01-10                  |
      | data.body.0 | All members are welcome.    |
      | data.gallery | []                          |
    Then I should be on "/admin/content/news"
    And I should see the message "Added. It is now on the website."
    When I visit "/"
    Then the page prop "events.0.title" should be "Annual general meeting 2027"

  Scenario: News moves up the list
    Given the following news exist:
      | title          | date       |
      | Second story   | 2026-11-01 |
      | Top story      | 2026-11-02 |
    And I am signed in as a content editor
    And I am on "/admin/content/news"
    When I send the form to "POST" "/admin/content/news/{news.second}/move" with:
      | direction | up |
    Then the page prop "entries.0.id" should be "{news.second}"

  Scenario: Only editors change the website
    Given I am signed in as a treasurer
    When I visit "/admin/content"
    Then I should be refused

  Scenario: There is no content editor for things that are not content
    Given I am signed in as a content editor
    When I visit "/admin/content/passwords"
    Then the page should not be found
