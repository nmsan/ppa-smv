Feature: Membership plans and fees
  The treasurer sets the annual and life fees. A request keeps the fee of the
  day it was made, and a plan can be closed to new requests.

  Scenario: Changing a fee leaves requests already made alone
    Given I am signed in as a past pupil without any role
    And I am on "/my-membership"
    And I send the form to "POST" "/my-membership/apply" with:
      | full_name | Kasun Perera       |
      | email     | kasun@example.test |
      | phone     | 0771234567         |
      | nic       | 199812345678       |
      | al_year   | 2017               |
      | category  | annual             |
    And I am signed in as a treasurer
    And I am on "/admin/membership/plans"
    When I send the form to "PUT" "/admin/membership/plans/annual" with:
      | name   | Annual member |
      | fee    | 1500          |
      | active | 1             |
    Then I should see the message "New requests use Rs. 1,500.00"
    And the "members" table should have a row with:
      | full_name | Kasun Perera |
      | fee_cents | 100000       |

  Scenario: A closed plan takes no new requests
    Given the "life" plan is closed to new requests
    And I am signed in as a past pupil without any role
    And I am on "/my-membership"
    When I send the form to "POST" "/my-membership/apply" with:
      | full_name | Kasun Perera       |
      | email     | kasun@example.test |
      | phone     | 0771234567         |
      | nic       | 199812345678       |
      | al_year   | 2017               |
      | category  | life               |
    Then the form should have an error for "form" saying "not open for new requests"
    And the page prop "plans" should have 1 item
