Feature: Who may use the admin portal
  Office bearers work in the admin portal. Ordinary past pupils use
  "My membership" on the public site and are kept out of /admin.

  Scenario: A past pupil without an office cannot open the applicants list
    Given I am signed in as a past pupil without any role
    When I visit "/admin/applicants"
    Then I should be refused

  Scenario: Someone signed out is asked to sign in
    Given I am signed out
    When I visit "/admin/members"
    Then I should be asked to sign in

  Scenario: The membership secretary sees the applicants list
    Given I am signed in as a membership secretary
    When I visit "/admin/applicants"
    Then I should see the "admin/applicants/index" page
