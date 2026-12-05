Feature: My event tasks
  A member on an event's committee sees the tasks given to them on their
  membership page, with what they look after and who coordinates the event.
  They can start a task or mark it done in one tap, and undo it. They cannot
  touch anyone else's tasks.

  Background:
    Given today is "2027-01-10 10:00"
    And the following logins exist:
      | email          | name            | roles  |
      | kamal@ppa.test | Kamal Silva     | member |
      | amali@ppa.test | Amali Perera    | member |
    And the following members exist:
      | name            | number | batch | email               | login          |
      | Kamal Silva     | M-118  | 2004  | kamal@example.test  | kamal@ppa.test |
      | Amali Perera    | M-120  | 2006  | amali@example.test  | amali@ppa.test |
      | Nimal Perera    | M-142  | 2005  | nimal@example.test  |                |
    And the following events exist:
      | name              | starts           | venue       |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge |
    And the event "Dinner dance 2027" has this committee:
      | member       | responsibility | coordinator |
      | Nimal Perera | Coordinator    | yes         |
      | Kamal Silva  | Food & drinks  |             |
    And the event "Dinner dance 2027" has these tasks:
      | title                 | for          | due        |
      | Confirm the menu      | Kamal Silva  | 2027-03-04 |
      | Book the photographer | Nimal Perera | 2027-02-01 |

  Scenario: A committee member sees their own tasks
    Given I am signed in as "kamal@ppa.test"
    When I visit "/my-membership"
    Then the page prop "event_tasks" should have 1 item
    And the page prop "event_tasks.0.event.name" should be "Dinner dance 2027"
    And the page prop "event_tasks.0.responsibility" should be "Food & drinks"
    And the page prop "event_tasks.0.coordinator" should be "Nimal Perera"
    And the page prop "event_tasks.0.tasks" should have 1 item
    And the page prop "event_tasks.0.tasks.0.title" should be "Confirm the menu"

  Scenario: A member on no committee sees no tasks
    Given I am signed in as "amali@ppa.test"
    When I visit "/my-membership"
    Then the page prop "event_tasks" should have 0 items

  Scenario: Starting a task, marking it done, and undoing it
    Given I am signed in as "kamal@ppa.test"
    And I am on "/my-membership"
    When I send the form to "PUT" "/my-membership/tasks/{task.confirm}" with:
      | status | doing |
    Then I should see the message "Marked as started."
    And the page prop "event_tasks.0.tasks.0.status" should be "doing"
    When I send the form to "PUT" "/my-membership/tasks/{task.confirm}" with:
      | status | done |
    Then I should see the message "Marked done."
    And the page prop "event_tasks.0.open" should be 0
    When I send the form to "PUT" "/my-membership/tasks/{task.confirm}" with:
      | status | to_do |
    Then the page prop "event_tasks.0.tasks.0.status" should be "to_do"

  Scenario: Someone else's task cannot be ticked off
    Given I am signed in as "amali@ppa.test"
    And I am on "/my-membership"
    When I send the form to "PUT" "/my-membership/tasks/{task.book}" with:
      | status | done |
    Then I should be refused
