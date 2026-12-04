# Events module, phase 1: tickets

Status: agreed, including the ticket design mockup (2026-12-04) · December 2026 · Research: [digital-event-tickets](../research/digital-event-tickets.md)

Scope: events and their ticket types, recording sales, issuing QR tickets,
and admitting people at the gate. **Out of scope:** online payment (gateway
undecided), planning, budget, expenses and sponsors. These come later in the
same module.

## Records

```
Event 1──* TicketType 1──* Ticket *──1 TicketSale
                              │
                              └── admitted_at / admitted_by
```

### Event
| Field | Notes |
|---|---|
| name, venue, starts_at | starts_at is a date and time |
| description | optional, shown on the ticket page |
| status | `draft` → `on_sale` → `closed`; or `cancelled` |
| sales_close_at | optional; no sales after it, even if `on_sale` |
| capacity | optional limit on **people** across all ticket types |

### TicketType (an event has several)
| Field | Notes |
|---|---|
| name | "Member", "Non-member", "Couple", "Table of 10", "Student" |
| price_cents | price of one unit, using `Money` |
| people | people one unit admits: 1, 2 for a couple, 10 for a table |
| quantity | optional cap on units sold |
| members_only | the buyer must be a member; the sale records the member number |
| on_sale | can be withdrawn from sale. Never deleted once anything has been sold |
| position | display order |

The price can change, but only for new sales. A ticket keeps the price it was sold at.

### TicketSale (one buyer, one payment, one or more tickets)
| Field | Notes |
|---|---|
| event_id, buyer_name, buyer_phone, buyer_email | phone or email is needed to send the tickets |
| member_id | optional; required when any line is members-only |
| payment_method | `cash`, `bank_transfer`, `other` (a gateway is added later) |
| reference, note | slip or transfer reference |
| total_cents | sum of its lines; calculated, never typed in |
| sold_by, sold_at | the user who recorded the sale |
| voided_at, voided_by, void_reason | same rule as contributions: **never edited or deleted, only voided once with a reason**. Voiding cancels its tickets |

### Ticket (one per person who enters)
A "Table of 10" sale issues 10 tickets, each with its own QR code, so
guests can arrive separately and the gate counts heads correctly.

| Field | Notes |
|---|---|
| sale_id, ticket_type_id | |
| number | readable number for each event, such as `T-0042`, for phone calls and lists |
| code (encrypted) + code_hash | random 128-bit secret behind the QR. It is looked up by its hash and stored encrypted so the link can be resent (the same pattern as the NIC) |
| price_cents | its share of the unit price, so the per-type figures add up |
| admitted_at, admitted_by | set once at the gate |

## Ticket design (graphic)

Each ticket carries the event's artwork. Layout: an **artwork panel** on
the left (or on top on a phone) and a **stub** on the right. The stub shows the QR code,
the ticket type, the ticket number, the holder's name, the date, time and
venue, and the PPA crest.

```
┌──────────────────────────────────┬───────────────┐
│                                  │  ▓▓▓▓▓▓▓▓▓▓   │
│        event artwork             │  ▓▓  QR  ▓▓   │
│   (uploaded per event,           │  ▓▓▓▓▓▓▓▓▓▓   │
│    or per ticket type)           │  COUPLE       │
│                                  │  T-0042       │
│                                  │  K. Perera    │
│  Dinner Dance 2027               │  Sat 15 Mar   │
│  Waters Edge · 7.00 pm           │  7.00 pm      │
└──────────────────────────────────┴───────────────┘
```

- **Artwork:** uploaded on the event through the existing `ImageStore`, for
  example 1200×800. A ticket type can have its own artwork that replaces the
  event's (for example a gold VIP ticket). With no upload, a plain design in
  the school colours is used.
- **Accent colour** per ticket type (Member blue, VIP gold, …), so gate staff
  can tell types apart at a glance.
- The platform always draws the QR code and the text **beside** the artwork, never
  on top of it. Any image then works, and the QR code is always on plain white and
  easy to scan.
- **Three ways to get a ticket, all with the same design:**
  1. the ticket page `/t/{code}` (HTML, fits a phone screen);
  2. **Download PNG**, generated on the server with GD/Imagick, ready to
     share on WhatsApp or save to the phone's gallery;
  3. **Download PDF** (`barryvdh/laravel-dompdf`, already installed) for
     printing. A sale's PDF has one ticket per page; a table of 10 gives 10 pages.
- QR codes are drawn with `simplesoftwareio/simple-qrcode`, which is already
  installed.
- The email attaches the PDF and links to the ticket page.
- Who uploads artwork: the same people who manage ticket types (super-admin,
  treasurer, the event's admins).

New fields: `events.artwork_path`, `ticket_types.artwork_path` (optional),
`ticket_types.colour`. New use cases: `UploadEventArtworkInteractor`,
`RenderTicketImageInteractor` (PNG), `RenderTicketPdfInteractor`. Image and
PDF drawing sit behind a `TicketRenderer` contract with a fake in `Testing/`, so tests
check what is put on the ticket rather than the pixels.

## Who does what (agreed)

| Action | Who |
|---|---|
| Create an event, choose its event admins | super-admin, treasurer |
| Create and change ticket types (name, price, people, cap, members only), withdraw a type | super-admin and treasurer for **every** event; an **event admin** for **their events only** |
| Create tickets: record a sale, which issues the tickets, and resend them | super-admin and treasurer for **every** event; an **event admin** for **their events only** |
| Open or close sales, see the sales and the summary | super-admin and treasurer for **every** event; an **event admin** for **their events only** |
| Void a sale | super-admin, treasurer |
| Admit at the gate | committee members, plus super-admin, treasurer and that event's admins |
| See a ticket | anyone holding the link `/t/{code}` |

### Event admins

An event admin is a user appointed to one or more particular events. This
follows the batch representative pattern: **a role plus a scope.**

- A new role, `Role::EventAdmin` (`event-admin`), is added to
  `Role::adminPortal()` so the person can open the admin portal.
- A new table, `event_admins` (event_id, user_id), says which events they
  manage. Appointing someone gives them the role; removing them from their
  last event takes it away.
- One rule, `Events\UseCases\EventAccess`, decides access: super-admin and
  treasurer see every event, an event admin only their own, whatever event
  id they ask for. No other code repeats this check, the same as `BatchAccess`.

### Gate

Committee members are not in the admin portal, so the scanner is a standalone
page outside `/admin`: `GET /events/{event}/gate`, for super-admin, treasurer,
committee-member and that event's admins. It opens only while the event is
`on_sale` or `closed`, from the start of the event's day until noon the next
day (`Event::gateIsOpen`), so a dance that runs past midnight keeps its gate.
This window was chosen while building; the committee is still to confirm it.

The scanner reads QR codes with the phone's back camera (`jsqr`, in the
browser) and posts each code to `POST /events/{event}/gate/admit`. A guest
without a phone is found by ticket number, name or phone; phones are
searched but never shown. The admin event page links to the scanner, to
share with the committee at the entrance.

## Rules (each gets a Behat scenario)

1. Tickets can only be sold while the event is `on_sale` and before `sales_close_at`.
2. A ticket type cannot sell more units than its `quantity`, and the event
   cannot sell more people than its `capacity`. The check runs under a lock so two
   sellers cannot both sell the last ticket.
3. A members-only ticket needs a current member (membership number) on the sale.
4. A sale needs a phone or an email.
5. The sale's total is worked out from the ticket types; the seller does not type it.
6. A sale is never edited or deleted. Voiding needs a reason, happens once,
   and cancels all its tickets.
7. Each ticket is admitted once. A second scan says when and by whom it was
   first admitted.
8. A cancelled ticket, or a ticket for another event, is refused at the gate.
9. A ticket type that has sold tickets cannot be deleted, only withdrawn from sale.
10. A ticket's price stays as sold, even if the type's price changes later.

## Use cases

`CreateEventInteractor`, `UpdateEventInteractor`, `OpenTicketSalesInteractor`,
`CloseTicketSalesInteractor`, `CancelEventInteractor`, `AppointEventAdminsInteractor`, `ListEventsInteractor`,
`GetEventSummaryInteractor` (sold, income and admitted per type),
`AddTicketTypeInteractor`, `UpdateTicketTypeInteractor`,
`WithdrawTicketTypeInteractor`, `RecordTicketSaleInteractor`,
`VoidTicketSaleInteractor`, `ListTicketSalesInteractor`,
`SendTicketsInteractor`, `ShowTicketInteractor` (public),
`AdmitTicketInteractor`, `FindTicketAtGateInteractor` (by number, name or phone).

Refusals: `EventsException::salesClosed()`, `::soldOut()`, `::overCapacity()`,
`::membersOnly()`, `::needsContact()`, `::alreadyVoided()`, `::alreadyAdmitted()`,
`::ticketCancelled()`, `::wrongEvent()`, `::ticketTypeHasSales()`.

## Pages and routes

| Route | Page |
|---|---|
| `GET /admin/events` | list of events, with sold and capacity |
| `GET /admin/events/{event}` | details, ticket types, summary, sales |
| `POST /admin/events`, `PUT /admin/events/{event}`, `POST …/open`, `…/close`, `…/cancel` | |
| `POST/PUT /admin/events/{event}/ticket-types[/{type}]`, `POST …/{type}/withdraw` | |
| `POST /admin/events/{event}/sales`, `POST /admin/events/sales/{sale}/void`, `…/send` | |
| `PUT /admin/events/{event}/admins` | choose the event admins (super-admin, treasurer) |
| `GET /events/{event}/gate` | scanner: phone camera and a search box |
| `POST /events/{event}/gate/admit` | |
| `GET /t/{code}` | public ticket page with the QR code, event, type, holder and status |

## Sending tickets

There is a `TicketDelivery` contract in `Events/UseCases/Contracts` with a fake in
`Testing/`. Phase 1 sends **email** (Laravel mail), and the sale page has a
**"Share on WhatsApp"** button that opens `wa.me` with the ticket links. That
costs nothing and needs no provider. SMS can be added later as a second adapter.

## Refunds of late online payments

An online payment that arrives after its hold ran out, when the places have
gone, issues no tickets and is marked `needs_refund`. The treasurer and super
admins see these at `/admin/events/refunds` (the events list shows how many
are waiting), refund each one in the gateway's dashboard or at the bank, and
record the refund's reference and an optional note. The order becomes
`refunded`, once, with who and when; the buyer's order page says so. The
platform does not call a gateway's refund API: the gateway is not chosen yet.

## Wiring

- `app/Events/{Entities,UseCases,IO,Testing,Tests}`; add a suite to `phpunit.xml`, a suite to
  `behat.yml` and layers to `deptrac.yaml`.
- Morph aliases for the activity log: `event`, `ticket_type`, `ticket_sale`, `ticket`.
- Activity log on every model (`useLogName('events')`). Ticket sales also log to `finance`.
- Watch out: `App\Events` is also Laravel's default folder for `make:event`, so
  don't run it without a path. Alias the facade (`Event as EventBus`) wherever both are needed.

## Decisions

- Sellers: super-admin, treasurer, and the event admins appointed to that event.
- Group tickets: one QR code per person (a Table of 10 issues 10 tickets).
- Delivery: email plus a WhatsApp share button. SMS later.
- Gate: committee members, plus admins.

## Still open

1. Names per ticket: built as optional. A ticket carries the buyer's name
   unless the buyer (on their order page) or a seller (on the event page)
   puts a guest's name on it. A used or cancelled ticket keeps its name. The
   gate finds guests by their own name too. To confirm with the committee.
2. Should the gate page work only on the day of the event? Built as: from the
   start of the event's day until noon the next day. To confirm.
3. Can event admins void a sale on their own event, or only the treasurer? (Proposed: only the treasurer, as with contributions.)
