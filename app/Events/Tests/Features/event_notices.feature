Feature: Telling people about an event
  Once tickets are on sale, whoever runs the event can announce it to
  members: to everyone, or to one batch. They see how many people it will
  reach before anything is sent, and nothing goes until they confirm. Each
  member hears once, however many times it is sent. The Notices tab lists
  everything sent about the event and who could not be reached, so someone
  can phone them (BR-13).

  Background:
    Given today is "2027-03-01 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test |
    And the following members exist:
      | name            | batch | email               | status |
      | Kamal Perera    | 2005  | kamal@example.test  | active |
      | Ayesha Fernando | 2005  | ayesha@example.test | active |
      | Ruwan Dias      | 2010  | ruwan@example.test  | active |
      | Old Friend      | 2005  | old@example.test    | lapsed |

  Scenario: The notices page says how many an announcement will reach
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/notices"
    Then I should see the "admin/events/notices" page
    And the page prop "announce.all" should be 3
    And the page prop "announce.batches.0.key" should be 2010
    And the page prop "announce.batches.1.members" should be 2

  Scenario: An announcement goes to one batch, then to everyone else
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/notices"
    When I send the form to "POST" "/admin/events/{event.dinner}/announce" with:
      | audience  | batch                        |
      | batch_key | 2005                         |
      | message   | Tables of ten for the batch. |
      | confirmed | 1                            |
    Then I should see the message "Announcement sent to 2 members."
    And an email "Tickets on sale: Dinner dance 2027" should have gone to "kamal@example.test"
    And the page prop "announce.all" should be 1
    When I send the form to "POST" "/admin/events/{event.dinner}/announce" with:
      | audience  | all |
      | confirmed | 1   |
    Then I should see the message "Announcement sent to 1 member."
    And an email "Tickets on sale: Dinner dance 2027" should have gone to "ruwan@example.test"
    And the page prop "notices.0.title" should be "Tickets on sale: announced to all members"
    And the page prop "notices.1.title" should be "Tickets on sale: announced to the 2005 batch"
    When I send the form to "POST" "/admin/events/{event.dinner}/announce" with:
      | audience  | all |
      | confirmed | 1   |
    Then I should see the message "Nobody new to tell: everyone in that group has been told already."

  Scenario: Nothing is sent until it is confirmed
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/notices"
    When I send the form to "POST" "/admin/events/{event.dinner}/announce" with:
      | audience | all |
    Then the form should have an error for "confirmed" saying "Check the number of people it will go to, then confirm."
    And no email should have been sent

  Scenario: A draft event cannot be announced
    Given the following events exist:
      | name             | starts           | venue          | status | admins         |
      | Sports meet 2027 | 2027-06-01 08:00 | School grounds | draft  | nimal@ppa.test |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.sports}/notices"
    Then the page prop "announce" should be null
    When I send the form to "POST" "/admin/events/{event.sports}/announce" with:
      | audience  | all |
      | confirmed | 1   |
    Then the form should have an error for "form" saying "An event is announced when its tickets are on sale. Open sales first."

  Scenario: The treasurer is asked to verify an expense an event admin entered
    Given the following logins exist:
      | email              | name            | roles     |
      | treasurer@ppa.test | Saman Treasurer | treasurer |
    And I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/money"
    When I send the form to "POST" "/admin/events/{event.dinner}/expenses" with:
      | amount      | 12,500        |
      | category    | decorations   |
      | payee       | Flower Shop   |
      | description | Table flowers |
      | spent_on    | 2027-02-28    |
    Then an email "Expense to verify: Dinner dance 2027" should have gone to "treasurer@ppa.test"
    When I visit "/admin/events/{event.dinner}/notices"
    Then the page prop "notices.0.title" should be "Expense to verify: Table flowers"
    And the page prop "notices.0.to" should be "Saman Treasurer"
