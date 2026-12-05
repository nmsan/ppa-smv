Feature: An event's documents
  The files that belong to an event are kept with it: the poster, the hotel
  agreement, quotations, the minutes. Only the treasurer and the event's
  admins can open them. Whoever added a document, or the treasurer, can
  remove it. Documents can still be added after the event (BR-01).

  Background:
    Given today is "2027-03-01 10:00"
    And the following logins exist:
      | email          | name        | roles       |
      | nimal@ppa.test | Nimal Silva | event-admin |
      | ayesh@ppa.test | Ayesh Dias  | event-admin |
      | kumu@ppa.test  | Kumu Perera | event-admin |
    And the following events exist:
      | name              | starts           | venue       | status  | admins                        |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge | on_sale | nimal@ppa.test,ayesh@ppa.test |

  Scenario: A document is added, listed and downloaded
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/documents"
    When I send the form to "POST" "/admin/events/{event.dinner}/documents" with:
      | file  | @image:poster-final.jpg |
      | kind  | poster                  |
      | title | Poster                  |
    Then I should see the message "Poster added."
    And the page prop "documents.0.kind_label" should be "Poster or flyer"
    And the page prop "documents.0.uploaded_by" should be "Nimal Silva"
    When I remember the page prop "documents.0.id" as "poster"
    And I visit "/admin/events/{event.dinner}/documents/{poster}"
    Then I should get a "image/jpeg" file called "Poster.jpg"

  Scenario: Only whoever added it, or the treasurer, can remove a document
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/documents"
    And I send the form to "POST" "/admin/events/{event.dinner}/documents" with:
      | file | @image:menu.jpg |
      | kind | quotation       |
    And I remember the page prop "documents.0.id" as "menu"
    Given I am signed in as "ayesh@ppa.test"
    And I am on "/admin/events/{event.dinner}/documents"
    Then the page prop "documents.0.can_delete" should be false
    When I send the form to "DELETE" "/admin/events/{event.dinner}/documents/{menu}"
    Then I should be refused
    Given I am signed in as a treasurer
    And I am on "/admin/events/{event.dinner}/documents"
    When I send the form to "DELETE" "/admin/events/{event.dinner}/documents/{menu}"
    Then I should see the message "menu removed."
    And the page prop "documents" should have 0 items

  Scenario: An admin of another event cannot open the documents
    Given I am signed in as "kumu@ppa.test"
    When I visit "/admin/events/{event.dinner}/documents"
    Then I should be refused
