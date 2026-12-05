Feature: Admitting people at the gate
  Committee members, the event's admins, the treasurer and super admins
  scan tickets at the entrance with a phone. Each ticket lets one person in,
  once. A second scan says when and by whom it was first admitted, so a
  copied ticket is caught. Cancelled tickets and tickets for another event
  are refused. A ticket can also be found by its number, the buyer's name or
  phone, for a guest whose phone has died. The gate opens on the day of the
  event and stays open until noon the next day.

  Background:
    Given today is "2027-03-15 18:30"
    And the following logins exist:
      | email           | name           | roles            |
      | sunil@ppa.test  | Sunil Fernando | committee-member |
      | nimal@ppa.test  | Nimal Silva    | event-admin      |
      | kamala@ppa.test | Kamala Perera  | event-admin      |
      | piyal@ppa.test  | Piyal Gunasena | member           |
    And the following events exist:
      | name              | starts           | status  | admins          |
      | Dinner dance 2027 | 2027-03-15 19:00 | on_sale | nimal@ppa.test  |
      | Cricket match     | 2027-04-01 09:00 | on_sale | kamala@ppa.test |
      | Walk 2027         | 2027-03-15 06:00 | draft   |                 |
    And the event "Dinner dance 2027" has these ticket types:
      | name   | price  | people |
      | Couple | 15,000 | 2      |
      | Single | 7,500  | 1      |
    And the event "Cricket match" has these ticket types:
      | name      | price | people |
      | Spectator | 500   | 1      |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer        | type   | quantity | voided     |
      | Ruwan Dias   | Couple | 1        |            |
      | Amali Perera | Couple | 1        | Paid twice |
      | Kasun Silva  | Single | 1        |            |
    And the following ticket sales exist for "Cricket match":
      | buyer        | type      | quantity |
      | Saman Kumara | Spectator | 1        |

  Scenario: A committee member opens the gate
    Given I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.dinner}/gate"
    Then I should see the "events/gate" page
    And the page prop "event.name" should be "Dinner dance 2027"
    And the page prop "gate.open" should be true
    And the page prop "counts.expected" should be 3
    And the page prop "counts.admitted" should be 0

  Scenario: Scanning a ticket admits its holder
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.2} |
    Then I should see the message "T-0002 admitted: Couple, 2 of 2, Ruwan Dias."
    And the page prop "counts.admitted" should be 1
    And the page prop "recent.0.number" should be "T-0002"
    And the page prop "recent.0.admitted_by" should be "Sunil Fernando"

  Scenario: The scanner may send the whole link the QR code holds
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | https://ppa.example/t/{ticket.kasun.1} |
    Then I should see the message "T-0005 admitted: Single, Kasun Silva."

  Scenario: A ticket scanned a second time is refused, saying when and by whom it was admitted
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.1} |
    And it is "2027-03-15 19:10"
    And I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.1} |
    Then the form should have an error for "form" saying "T-0001 was already admitted at 6:30 pm by Sunil Fernando."
    And the page prop "counts.admitted" should be 1

  Scenario: A cancelled ticket is refused
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.amali.1} |
    Then the form should have an error for "form" saying "T-0003 was cancelled. It does not let anyone in."

  Scenario: A ticket for another event is refused
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.saman.1} |
    Then the form should have an error for "form" saying "This ticket is for Cricket match, not this event."

  Scenario: A code that is not a ticket is refused
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | https://example.com/menu |
    Then the form should have an error for "form" saying "This is not one of our tickets."

  Scenario: A guest without their phone is found by name and admitted
    Given I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.dinner}/gate?q=ruwan"
    Then the page prop "matches" should have 2 items
    And the page prop "matches.0.number" should be "T-0001"
    And the page should not mention "0770000000"
    When I remember the page prop "matches.0.id" as "found"
    And I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | ticket_id | {found} |
    Then I should see the message "T-0001 admitted: Couple, 1 of 2, Ruwan Dias."

  Scenario: A ticket is found by its number
    Given I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.dinner}/gate?q=T-0005"
    Then the page prop "matches" should have 1 item
    And the page prop "matches.0.holder" should be "Kasun Silva"

  Scenario: A ticket is found by the buyer's phone number
    Given I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.dinner}/gate?q=077 000 0000"
    Then the page prop "matches" should have 5 items
    And the page prop "matches.2.status" should be "cancelled"

  Scenario: The gate is not open before the day of the event
    Given it is "2027-03-14 20:00"
    And I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.dinner}/gate"
    Then the page prop "gate.open" should be false
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.1} |
    Then the form should have an error for "form" saying "The gate opens on Monday 15 March."

  Scenario: The gate closes at noon the day after the event
    Given it is "2027-03-16 12:01"
    And I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    When I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.1} |
    Then the form should have an error for "form" saying "The gate for this event has closed."

  Scenario: An event admin works the gate of their own event
    Given I am signed in as "nimal@ppa.test"
    When I visit "/events/{event.dinner}/gate"
    Then I should see the "events/gate" page

  Scenario: An admin of another event cannot work this gate
    Given I am signed in as "kamala@ppa.test"
    When I visit "/events/{event.dinner}/gate"
    Then I should be refused

  Scenario: A member who is not on the committee cannot work the gate
    Given I am signed in as "piyal@ppa.test"
    When I visit "/events/{event.dinner}/gate"
    Then I should be refused

  Scenario: Nobody signed out can work the gate
    Given I am signed out
    When I visit "/events/{event.dinner}/gate"
    Then I should be asked to sign in

  Scenario: An event still in draft has no gate
    Given I am signed in as "sunil@ppa.test"
    When I visit "/events/{event.walk}/gate"
    Then the page should not be found

  Scenario: The event page counts who has come in
    Given I am signed in as "sunil@ppa.test"
    And I am on "/events/{event.dinner}/gate"
    And I send the form to "POST" "/events/{event.dinner}/gate/admit" with:
      | code | {ticket.ruwan.1} |
    And I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/tickets"
    Then the page prop "summary.admitted" should be 1
