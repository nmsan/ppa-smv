Feature: The public website
  Visitors read the association's pages without signing in. Each page tells
  editors where it is changed, and shared links show the right preview.

  Background:
    Given the website content is in place

  Scenario Outline: Every public page opens for visitors
    When I visit "<page>"
    Then I should see the "<component>" page

    Examples:
      | page                        | component                        |
      | /                           | public/home                      |
      | /college/history            | public/college/history           |
      | /association/office-bearers | public/association/office-bearers |
      | /membership                 | public/membership                |
      | /projects                   | public/projects/index            |
      | /news                       | public/news/index                |
      | /contact                    | public/contact                   |

  Scenario: A page says where editors change it
    When I visit "/association/goals"
    Then the page prop "editContent" should be "goals"

  Scenario: A news post has its own page with a share preview
    Given the following news exist:
      | title            | date       |
      | Prize giving day | 2026-11-20 |
    When I visit "/news/{news.prize}"
    Then the page prop "item.title" should be "Prize giving day"
    And the page prop "share.title" should contain "Prize giving day"

  Scenario: A news post that does not exist is not found
    When I visit "/news/01aaaaaaaaaaaaaaaaaaaaaaaa"
    Then the page should not be found
