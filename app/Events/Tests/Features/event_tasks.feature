Feature: Tasks for an event
  The treasurer, super admins and the event's admins hand out work to the
  event's committee. A task goes to someone on that committee, or to nobody
  yet. Tasks are grouped by when they are due, because volunteers think in
  "what's next". Whoever is given a task is emailed, and reminded the day
  before it is due and once when it is overdue. A done task is a record of
  who did the work, so it cannot be deleted.

  Background:
    Given today is "2027-01-10 10:00"
    And the following members exist:
      | name            | number | batch | email               |
      | Kamal Silva     | M-118  | 2004  | kamal@example.test  |
      | Ayesha Fernando | M-200  | 2006  | ayesha@example.test |
      | Ruwan Dias      | M-300  | 2001  | ruwan@example.test  |
    And the following events exist:
      | name              | starts           | venue       |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge |
    And the event "Dinner dance 2027" has this committee:
      | member          | responsibility |
      | Kamal Silva     | Food           |
      | Ayesha Fernando | Tickets        |

  Scenario: A task given to someone is emailed to them
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tasks"
    When I send the form to "POST" "/admin/events/{event.dinner}/tasks" with:
      | title       | Confirm the menu with the hotel |
      | assignee_id | {committee.kamal}               |
      | due_on      | 2027-03-04                      |
      | priority    | high                            |
    Then I should see the message "Task added and sent to Kamal Silva."
    And the page prop "tasks.0.title" should be "Confirm the menu with the hotel"
    And the page prop "tasks.0.priority" should be "high"
    And an email "New task: Confirm the menu with the hotel" should have gone to "kamal@example.test"

  Scenario: Quick add needs only a title
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tasks"
    When I send the form to "POST" "/admin/events/{event.dinner}/tasks" with:
      | title | Think about the decor |
    Then I should see the message "Task added."
    And the page prop "tasks.0.assignee" should be null
    And the page prop "tasks.0.group" should be "no_date"
    And no email should have been sent

  Scenario: Tasks are grouped by when they are due, with progress
    Given the event "Dinner dance 2027" has these tasks:
      | title            | for             | due        | status |
      | Taste the menu   | Kamal Silva     | 2027-01-08 | to_do  |
      | Confirm menu     | Kamal Silva     | 2027-01-14 | doing  |
      | Order drinks     | Kamal Silva     | 2027-02-20 | to_do  |
      | Collect quotes   | Kamal Silva     | 2027-01-05 | done   |
    And I am signed in as a treasurer
    When I visit "/admin/events/{event.dinner}/tasks"
    Then the page prop "tasks.0.group" should be "overdue"
    And the page prop "tasks.1.group" should be "this_week"
    And the page prop "tasks.2.group" should be "later"
    And the page prop "tasks.3.group" should be "done"
    And the page prop "progress.done" should be 1
    And the page prop "progress.total" should be 4
    When I visit "/admin/events/{event.dinner}"
    Then the page prop "needs.1.title" should be "1 overdue task"

  Scenario: A task can only go to someone on the committee
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tasks"
    When I send the form to "POST" "/admin/events/{event.dinner}/tasks" with:
      | title       | Book the band   |
      | assignee_id | {member.ruwan}  |
    Then the form should have an error for "assignee_id" saying "Give the task to someone on this event's committee."

  Scenario: Giving a task to someone else tells them
    Given the event "Dinner dance 2027" has these tasks:
      | title         | for         |
      | Book the band | Kamal Silva |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tasks"
    When I send the form to "PUT" "/admin/events/{event.dinner}/tasks/{task.book}/assignee" with:
      | assignee_id | {committee.ayesha} |
    Then I should see the message "Task given to Ayesha Fernando."
    And an email "New task: Book the band" should have gone to "ayesha@example.test"

  Scenario: A done task cannot be deleted, an open one can
    Given the event "Dinner dance 2027" has these tasks:
      | title          | status |
      | Collect quotes | done   |
      | Hire a DJ      | to_do  |
    And I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/tasks"
    When I send the form to "DELETE" "/admin/events/{event.dinner}/tasks/{task.collect}"
    Then the form should have an error for "form" saying "This task is done, so it is kept as a record. Reopen it first if it was ticked by mistake."
    When I send the form to "DELETE" "/admin/events/{event.dinner}/tasks/{task.hire}"
    Then I should see the message "Task deleted."
    And the page prop "tasks" should have 1 item

  Scenario: Reminders go out the day before a task is due, and once when it is overdue
    Given the event "Dinner dance 2027" has these tasks:
      | title            | for             | due        |
      | Confirm menu     | Kamal Silva     | 2027-01-11 |
      | Taste the menu   | Ayesha Fernando | 2027-01-08 |
      | Order drinks     | Kamal Silva     | 2027-02-20 |
    When the daily task reminders go out
    Then an email "Due tomorrow: Confirm menu" should have gone to "kamal@example.test"
    And an email "Overdue: Taste the menu" should have gone to "ayesha@example.test"
    And the "event_notices" table should have 2 rows
    When the daily task reminders go out
    Then the "event_notices" table should have 2 rows
