Feature: Accounts
  Anyone can open an account. It has no office until one is given, so a new
  account goes to "My membership" to apply or find their record.

  Scenario: Signing up goes to My membership
    Given I am signed out
    And I am on "/register"
    When I send the form to "POST" "/register" with:
      | name                  | Kasun Perera       |
      | email                 | kasun@example.test |
      | password              | a-good-password    |
      | password_confirmation | a-good-password    |
    Then I should see the "member/my-membership" page
    And the page prop "auth.user.email" should be "kasun@example.test"
    And the page prop "auth.adminPortal" should be false

  Scenario: An email can have only one account
    Given the following logins exist:
      | email              |
      | kasun@example.test |
    And I am signed out
    And I am on "/register"
    When I send the form to "POST" "/register" with:
      | name                  | Someone Else       |
      | email                 | kasun@example.test |
      | password              | a-good-password    |
      | password_confirmation | a-good-password    |
    Then the form should have an error for "email" saying "already been taken"
    And the "users" table should have 1 row

  Scenario: An office bearer signs in to the dashboard
    Given the following logins exist:
      | email        | roles     |
      | tre@ppa.test | treasurer |
    And I am signed out
    And I am on "/login"
    When I send the form to "POST" "/login" with:
      | email    | tre@ppa.test |
      | password | password     |
    Then I should be on "/dashboard"
    And the page prop "auth.adminPortal" should be true

  Scenario: A wrong password signs nobody in
    Given the following logins exist:
      | email        |
      | tre@ppa.test |
    And I am signed out
    And I am on "/login"
    When I send the form to "POST" "/login" with:
      | email    | tre@ppa.test |
      | password | wrong        |
    Then the form should have an error for "email" saying "do not match our records"

  Scenario: Changing my password needs the current one
    Given I am signed in as a member
    And I am on "/settings/password"
    When I send the form to "PUT" "/settings/password" with:
      | current_password      | not-my-password |
      | password              | a-new-password  |
      | password_confirmation | a-new-password  |
    Then the form should have an error for "current_password" saying "password is incorrect"
