Feature: Ticket pages and graphics
  Every ticket has its own link, which is what the QR code holds. Anyone with
  the link sees the ticket and can download it as a picture for WhatsApp or a
  PDF to print. The link cannot be guessed, and the page never shows the
  buyer's phone or email. Each event can have its own artwork, and a ticket
  type can have its own instead (a gold VIP ticket).

  Background:
    Given today is "2027-01-10"
    And the following logins exist:
      | email           | name          | roles       |
      | nimal@ppa.test  | Nimal Silva   | event-admin |
      | kamala@ppa.test | Kamala Perera | event-admin |
    And the following events exist:
      | name              | starts           | venue        | status  | admins         |
      | Dinner dance 2027 | 2027-03-15 19:00 | Waters Edge  | on_sale | nimal@ppa.test |
    And the event "Dinner dance 2027" has these ticket types:
      | name      | price  | people |
      | Couple    | 15,000 | 2      |
      | VIP table | 90,000 | 10     |
    And the following ticket sales exist for "Dinner dance 2027":
      | buyer      | type   | quantity |
      | Ruwan Dias | Couple | 1        |

  Scenario: Anyone with the link sees the ticket
    Given I am signed out
    When I visit "/t/{ticket.ruwan.2}"
    Then I should see the "public/ticket" page
    And the page prop "ticket.number" should be "T-0002"
    And the page prop "ticket.type" should be "Couple"
    And the page prop "ticket.place" should be 2
    And the page prop "ticket.of" should be 2
    And the page prop "ticket.holder" should be "Ruwan Dias"
    And the page prop "ticket.status" should be "valid"
    And the page prop "ticket.event.name" should be "Dinner dance 2027"
    And the page prop "ticket.event.venue" should be "Waters Edge"
    And the page should not mention "0770000000"

  Scenario: A link that is not a ticket is not found
    Given I am signed out
    When I visit "/t/AbCdEfGhIjKlMnOpQrStUvWxYz012345"
    Then the page should not be found

  Scenario: A cancelled ticket says so
    Given the following ticket sales exist for "Dinner dance 2027":
      | buyer       | type   | quantity | voided     |
      | Amali Perera | Couple | 1        | Paid twice |
    And I am signed out
    When I visit "/t/{ticket.amali.1}"
    Then the page prop "ticket.status" should be "cancelled"

  Scenario: The ticket downloads as a picture and as a PDF
    Given I am signed out
    When I visit "/t/{ticket.ruwan.1}.png"
    Then I should get a "image/png" file called "T-0001.png"
    When I visit "/t/{ticket.ruwan.1}.pdf"
    Then I should get a "application/pdf" file called "T-0001.pdf"

  Scenario: The seller downloads all of a sale's tickets as one PDF
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/sales/{sale.ruwan}/tickets.pdf"
    Then I should get a "application/pdf" file called "Dinner dance 2027 - Ruwan Dias.pdf"

  Scenario: An admin of another event cannot download a sale's tickets
    Given I am signed in as "kamala@ppa.test"
    When I visit "/admin/events/sales/{sale.ruwan}/tickets.pdf"
    Then I should be refused

  Scenario: The event page links to each ticket for sharing
    Given I am signed in as "nimal@ppa.test"
    When I visit "/admin/events/{event.dinner}/tickets"
    Then the page prop "sales.0.tickets.0.url" should contain "/t/"

  Scenario: An event admin uploads the event's artwork
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | image | @image:poster.jpg |
    Then I should see the message "Ticket artwork saved."
    And the page prop "event.artwork_url" should contain "/storage/events/"
    When I visit "/t/{ticket.ruwan.1}"
    Then the page prop "ticket.artwork_url" should contain "/storage/events/"

  Scenario: A ticket type's own artwork is used instead of the event's
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | image | @image:poster.jpg |
    And I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | image          | @image:gold.jpg |
      | ticket_type_id | {type.vip}      |
    Then the page prop "ticket_types.1.artwork_url" should contain "/storage/events/"
    And the page prop "ticket_types.0.artwork_url" should be null

  Scenario: Artwork can be removed, going back to the plain design
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | image | @image:poster.jpg |
    And I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | remove | 1 |
    Then I should see the message "Ticket artwork removed. Tickets use the plain design."
    And the page prop "event.artwork_url" should be null

  Scenario: Only pictures can be uploaded as artwork
    Given I am signed in as "nimal@ppa.test"
    And I am on "/admin/events/{event.dinner}/tickets"
    When I send the form to "POST" "/admin/events/{event.dinner}/artwork" with:
      | image | not a file |
    Then the form should have an error for "image"
