# Events module: roadmap after tickets

Status: proposal · 5 December 2026 · Source: [OSA_Event_Management_BRD](../OSA_Event_Management_BRD.md) ·
Phase 1 design: [events-tickets](events-tickets.md) · UI/UX: [events-ux](events-ux.md)

The BRD came from another platform and treats this as a module with nothing
built yet. This plan maps it onto what `app/Events` already does, keeps the
rules in [CLAUDE.md](../../CLAUDE.md), and drops the parts that would add
weight without helping a past pupils' committee.

## 1. Where we stand against the BRD

| BRD capability | State here | Notes |
|---|---|---|
| BR-01 Event management | **Partly** | Name, venue, date, description, capacity, artwork, history (activitylog). Missing: categories, visibility, posters/attachments, duplicate as template, cancel. |
| BR-02 Event approval | **Not needed** | Decided 5 Dec 2026: only super-admin and the treasurer create events, so creating one is the approval. No approval workflow. |
| BR-03/04/05 Planning, committee, tasks | **Missing** | `event_admins` are the few people who manage the event in the admin portal. There is no organising committee of members, and no tasks or schedule. Planned as phase 3. |
| BR-06 Budget | **Missing** | |
| BR-07 Registration | **Done, as tickets** | A free ticket type (price 0) is a registration. Members-only types, capacity, closing time, confirmations by email. |
| BR-08 Tickets | **Done** | Types, prices, quantities, tables/couples, QR tickets, PNG/PDF, offline sales. |
| BR-09 Payments | **Done for tickets** | Cash, bank transfer, online orders behind `PaymentGateway`, refunds of late payments, voids. |
| BR-10 Sponsorship | **Partly, in Fundraising** | Supporters and `sponsorship` contributions exist against a `FundraisingEvent`, but they aren't linked to an `Events\Event`. No packages, pledges or benefits. Phase 5 links them and lets them be managed from the event page. |
| BR-11 Donations | **Partly, in Fundraising** | `donation` contributions, with the same link missing. Phase 5 records them from the event page. |
| BR-12 Attendance | **Done** | The gate: QR and manual search, `admitted_at`. No-show list not shown yet. |
| BR-13 Notifications | **Partly** | Ticket emails only. No announcements, reminders, cancellation notices, task alerts. |
| BR-14 Reporting | **Partly** | Per-event sales summary. No financial statement, participation or exports. |

## 2. How the BRD is adapted to this project

- **No new roles for each BRD role.** We map them onto the roles we have:

  | BRD role | Here |
  |---|---|
  | System / OSA Administrator | `super-admin` |
  | Finance Officer | `treasurer` |
  | Event Coordinator, Ticketing Officer | `event-admin` appointed to the event |
  | Sponsorship Officer | `treasurer` for now; an event admin may record pledges for their event |
  | Event Approver | none: `super-admin` and `treasurer` create events, which stands in for approval |
  | General Member / Public | `member` / a buyer with no account |

  All checks stay in `EventAccess`, as they do now.
- **Registration is a ticket.** We don't build a second registration system.
  "Free registration" is a ticket type priced 0. "Collect participant
  information" is the guest names we already take.
- **Sponsors and donations are stored in Fundraising and managed from the event too.**
  We link `events.fundraising_event_id` to `FundraisingEvent` and don't copy
  Supporter or Contribution into Events. The event page records and lists
  them through Events use cases that write the same Fundraising records (phase 5).
- **Attendance is the gate.** Reports read `tickets.admitted_at`. No separate
  attendance table.
- **No approval workflow.** Only `super-admin` and `treasurer` can create
  events (`EventAccess::canCreateEvents`, already in place), so an event
  that exists is authorised. That meets BR-003 without a review step.
- **Money follows the contributions rule.** Expenses and pledges are never
  edited or deleted, only voided once with a reason, and logged by activitylog
  (BR-008, BR-010).
- **Out of scope**, as the BRD says, plus anything that would need a ledger:
  this is event-level tracking, not accounting.

## 3. Phases

Every screen follows [events-ux](events-ux.md): an event workspace with
tabs, a mockup agreed before code, and checks at phone and desktop width.

Each phase ships on its own (OQ-06: incremental releases) with PHPUnit tests,
a Behat feature in the committee's words, and no change to existing URLs, props
or flash messages unless that phase says so.

### Phase 2: lifecycle (BR-01, BR-004, BR-009)

Small. No approval step: events are created only by super-admin and the treasurer.

**Built (branch `feature/events-lifecycle`):** the Cancelled and Held statuses,
cancelling with a reason (treasurer and super-admin only), marking an event held,
the venue rule, category and members-only visibility, duplicating, the
`EventNotifier` with its notice log, cancel and reschedule notices, and the
workspace with Overview and Tickets tabs. **Moved to later:** attachments,
which come with phase 7 (documents), and the scheduled `events:send-due-notices`
command, which comes with the first notice that needs it (task reminders, phase 3).

- `EventStatus` gains `Cancelled` and `Completed` (shown as **Held**). Flow:
  `draft → on_sale → closed → completed`, with `cancelled` reachable from
  any state before `completed`.
- Use cases: `CancelEvent` (with a reason), `MarkEventHeld`.
- Rule: opening sales needs a date and a venue (BR-004).
- Changing the date or venue after sales open sends the reschedule notice.
- **Workspace refactor:** event header + tabs, a new Overview tab, and ticket types and sales moved to a Tickets tab (changes the `admin/events/show` page contract on purpose).
- Builds the `EventNotifier` contract, notice log and scheduled command (see phase 6), and sends the cancellation and reschedule notices.
- Cancelling an event with sales stops sales and the gate, and lists the paid
  sales as refunds due. It reuses the refund records we already have.
  Only super-admin and the treasurer can cancel, since it moves money.
- Smaller items: `category` (Reunion, Sports, Music show, Fundraiser,
  Education, School project, Social), `visibility` (public / members only)
  on the event, **Duplicate event** (copies details and ticket types, not
  sales), and attachments through `ImageStore` or a new file store contract.
- **Migration:** none for existing events; the new statuses are only added.

### Phase 3: event committee and tasks (BR-03, BR-04, BR-05)

Brought forward on 5 Dec 2026: the committee wants to hand out work for each
event and see that it gets done.

**Event committee.** A new list of the members organising one event, separate from:
- the association's `committee-member` role (people who help at every gate), and
- `event_admins` (the people who manage tickets and sales in the admin portal).

`event_committee_members`:

| Field | Notes |
|---|---|
| event_id, member_id | a registered member (looked up by name or M-number); one row per member per event |
| responsibility | free text: "Coordinator", "Food", "Sound", "Tickets" |
| is_coordinator | at most one per event; the BRD's event coordinator |
| added_by, removed_at | removing someone keeps the row, so tasks they did keep their name |

- Who can add or remove committee members: super-admin, the treasurer, and
  the event's admins (`EventAccess::canManage`).
- Event admins are shown on the committee automatically and can be given
  tasks. Adding someone to the committee does **not** give them the admin portal.
- A committee member who has no user account can still be listed and given
  tasks. They just can't see the tasks online until they claim their account.
- Optional, to confirm: committee members of an event may also work its gate
  (`canWorkGate`).

**Tasks.** `event_tasks`:

| Field | Notes |
|---|---|
| title, details | |
| assignee | a current committee member of that event (or nobody yet) |
| due_on, priority | priority: low / normal / high |
| status | `to_do → doing → done`; `done_at`, `done_by` |
| created_by | |

- Super-admin, the treasurer and the event's admins create, edit, reassign
  and delete tasks. Deleting is allowed only while a task is not done.
- The assignee sees **My event tasks** on the My account page (public site,
  like My tickets). They can move their own tasks to doing or done and add a note.
- On the event page: the committee list, the task list (filters by person
  and status, overdue shown in red), and progress (done / total).
- Removing a committee member asks for their open tasks to be reassigned,
  or leaves them unassigned.
- Notifications (through `EventNotifier` from phase 2): task assigned,
  due tomorrow, overdue.
- Activitylog on committee members and tasks.

**Use cases:** `AddCommitteeMember`, `RemoveCommitteeMember`,
`ChangeCommitteeResponsibility`, `CreateEventTask`, `UpdateEventTask`,
`AssignEventTask`, `DeleteEventTask`, `UpdateMyTaskStatus`,
`ListEventTasks`, `ListMyEventTasks`.

**Behat:** `event_committee.feature`, `event_tasks.feature`, `my_event_tasks.feature`.

**Built (Dec 2026).** As planned, with these choices:
- Event admins do **not** appear on the committee automatically: admins are
  logins, the committee is members. A committee member whose login is one of
  the event's admins is labelled "admin". Tasks go to committee members only.
- A removed member who is added again gets their old row back, so their past
  tasks stay theirs.
- Admins can also tick tasks done or reopen them from the Tasks tab
  (`SetEventTaskStatusInteractor`). Undo on the member's page moves the task
  back to where it was.
- Task notices are logged in `event_notices` (kinds `task_assigned`,
  `task_due`, `task_overdue`, batch = task id and date), so each goes once.
  The Overview's notices and "not reached" count show event-wide kinds only.
- `events:send-due-notices` runs daily at 07:00 (`routes/console.php`); it
  needs the scheduler (`php artisan schedule:run` every minute) in production.
- Not built yet: a member adding a note to their task, and whether committee
  members may work the gate (still to confirm).

### Phase 4: budget, expenses and the event statement (BR-06, BR-09, BR-007/8/10)

What the treasurer gets the most out of.

- `event_budget_lines`: kind (income/expense), category, description, estimated amount.
- `event_expenses`: category, payee, amount, date, receipt file, entered by,
  **verified by the treasurer** (BR-010), voided with a reason.
  Event admins can enter expenses for their event, and only the treasurer
  verifies them.
- **Event statement** (a query, not stored): estimated against actual for
  income and expenditure. Actual income = valid ticket sales (net of
  refunds) + Fundraising contributions for the linked event. Outstanding =
  pending orders + unpaid sponsor pledges (phase 5). Surplus or deficit.
- Expense categories as an enum to start with (Venue, Food, Sound & lights,
  Decorations, Printing, Prizes, Transport, Other).

**Built (Dec 2026).** As planned, with these choices:
- Income budget categories: Tickets, Sponsorships, Donations, Other. Only
  ticket income has an actual figure for now (valid tickets, so voided sales
  drop out); sponsorships and donations get theirs in phase 5.
- An expense counts as soon as it is entered; the statement shows how much
  is not verified yet. An expense the treasurer enters is verified at once.
- Whoever manages the event can void an unverified expense (to fix their own
  mistake); a verified one only the treasurer can void. A saved expense can
  never be edited or deleted, enforced on the model.
- Expenses can still be entered after the event is held or cancelled (bills
  come later); the budget is fixed once the event is over.
- Receipts (photo or PDF, up to 10 MB) are kept on the private disk behind
  `ReceiptStore` and only downloaded through the app by those who manage the event.
- "Download statement (PDF)" is left for phase 6 (reports).

### Phase 5: sponsors and donations, managed from the event (BR-10, BR-11)

Decided 5 Dec 2026: sponsors and donations are linked to the event and can be
managed **from the event page**, not only from the Fundraising pages.

**One set of records, two ways in.** A sponsorship or donation is still a
Fundraising `Contribution` from a `Supporter`, so the supporter's account,
the public giving board and the member's giving page keep working, and
nothing is counted twice. The event links to its fundraising event:

- `events.fundraising_event_id` (nullable, unique: one fundraising event per event).
- When an event is created, the creator can link it to an existing
  fundraising event or leave it empty. Recording the first sponsorship or
  donation from the event page creates the fundraising event automatically,
  named after the event.
- Fundraising pages show "Linked to event: Dinner Dance 2027" with a link
  to the event, and the event page links back.

**On the event page: a Sponsors & donations tab**
- **Record a sponsorship or donation.** Pick an existing supporter (search
  by name or member) or add a new one there, then enter the type, amount,
  date and reference. This saves a normal `Contribution` against the
  linked fundraising event.
- **Void** with a reason: super-admin and the treasurer only, as now.
- **Lists:** sponsors with their package, pledged, received and outstanding
  amounts and benefits delivered; donations with the donor (or
  "Anonymous"), amount and date; totals.

**New in Fundraising.** These attach to the fundraising event, so they also
work for project drives that have no event:
- `sponsorship_packages`: name (Gold, Silver), amount, benefits list
  ("logo on the banner", "table for 10", "mention on stage").
- `sponsorship_pledges`: supporter, package or a custom amount, agreed on,
  agreement file, notes, voided with a reason.
- `pledge_benefits`: one row per promised benefit, ticked when delivered (by, at).
- `contributions.pledge_id` (nullable): a payment can count against a
  pledge, so outstanding = pledged − received (BR-10 "outstanding amounts").
- Anonymous donations: `contributions.anonymous`, hiding the name on the
  public board and in reports, but never from the treasurer.

**Who does what (to confirm)**

| Action | Who |
|---|---|
| Packages, pledges, benefits ticked | super-admin, treasurer, the event's admins |
| Record a sponsorship or donation received | super-admin, treasurer, the event's admins (as with ticket sales). **Today only the treasurer and super-admin can record contributions.** |
| Void a contribution or pledge | super-admin, treasurer |

**Code.** Events use cases use Fundraising entities directly, which deptrac
allows between modules, and check `EventAccess`:
`RecordEventContributionInteractor`, `AddSponsorshipPackageInteractor`,
`RecordSponsorshipPledgeInteractor`, `MarkBenefitDeliveredInteractor`,
`GetEventSupportInteractor`. The existing Fundraising use cases and pages
don't change, except for the link back and the new fields.

**Behat:** `event_sponsors.feature`, `event_donations.feature`, `sponsorship_pledges.feature`.

**Built (Dec 2026).** As planned, with these choices:
- The event is linked from its Sponsors tab ("Link a fundraising event",
  treasurer and super-admin only), not when it is created. The first
  sponsorship, pledge or package recorded from the event takes over an
  unlinked fundraising event with the same name, or creates one.
- The event's admins can record sponsorships, donations, packages and
  pledges and tick benefits; only the treasurer and super-admin void.
- Typing a new supporter name that already exists is refused, so the same
  sponsor is not added twice; pick them from the search instead.
- A thank-you email goes to the supporter when a contribution is recorded
  (a tick box, on by default); supporters without an email are skipped.
  It is logged like other event notices, so it is never sent twice.
- Anonymous gifts count in every total and show their name to the
  committee, but are left off the public sponsors and donors pages.
- A pledge, like a contribution, is never edited: void it and record it again.
- The statement now shows sponsorship and donation actuals, and
  "outstanding" includes pledges not yet paid.
- Not done: an agreement file on a pledge (left for the documents work in phase 7).
- There is no member email opt-out yet, so notices go to everyone with an email.

### Phase 6: notifications and reports (BR-13, BR-14)

Required (5 Dec 2026). Notices are built in two steps: the sending
machinery comes early (phase 2) so each phase can send its own notices, and
phase 6 adds the rest of the notices and the reports.

#### Notifications (BR-13)

**What exists today:** ticket emails (`TicketMailer`, real email). The
member `Notifier` only writes to the log. There is no SMS provider and no
scheduled jobs.

**Machinery (built in phase 2):**
- `Events\UseCases\Contracts\EventNotifier`, bound in `AppServiceProvider`,
  with a `SpyEventNotifier` in `Testing/` for tests and Behat.
- The email adapter uses queued Laravel mailables. SMS sits behind the same
  contract and is switched on when a provider is chosen (like the payment gateway).
- `event_notifications` log: event, kind, recipient, channel, sent_at,
  failed reason. It's shown on the event page ("Reminder sent to 184
  people, 3 failed"), and it stops the same notice going to the same person
  twice (BRD data integrity).
- Scheduled command `events:send-due-notices` (hourly) for reminders and
  task deadlines, added to `routes/console.php`.
- Members who have opted out of email are respected. A ticket buyer with no
  account gets only notices about their own tickets.

**Notices:**

| Notice | To | When | Phase |
|---|---|---|---|
| Event cancelled | everyone holding a valid ticket, plus the committee | on cancel, with refund information | 2 |
| Event rescheduled (date or venue changed after sales open) | ticket holders, committee | on save | 2 |
| Task assigned / reassigned | the committee member | on assign | 3 |
| Task due tomorrow, task overdue | the assignee; overdue tasks also to the event admins | daily, by the scheduled command | 3 |
| Expense waiting for verification | treasurer | when an event admin enters one | 4 |
| Sponsorship received, thank you | sponsor contact | when a contribution is recorded (can be turned off for each one) | 5 |
| New event published | members (all, or a batch), when the event is public or members-only | when sales open, **sent only after the person opening sales confirms it** | 6 |
| Event reminder | ticket holders | 2 days before and on the morning of the event | 6 |
| Payment received | buyer | already part of the ticket email | done |

#### Reports (BR-14)

Two places, both read-only queries in `UseCases` (a `*Figures` class like
`DashboardFigures`), with nothing extra stored:

**On each event's page (Reports tab).** Super-admin, treasurer and the
event's admins see:

| Report | Contents |
|---|---|
| Ticket sales | by ticket type: sold, people, revenue, refunded, left; by payment method; by day |
| Participation | tickets sold vs admitted, no-shows list, admitted by hour |
| Payments | received, pending online orders, refunds due/done |
| Income & expenses | estimated vs actual by category (phase 4) |
| Profitability | income − expenses = surplus/deficit (phase 4) |
| Sponsorship & donations | pledged, received, outstanding, benefits delivered (phase 5) |
| Task progress | done/total, overdue, by committee member (phase 3) |

**Across all events (in the Reporting module, admin portal).** Super-admin
and the treasurer see all events. An event admin sees only their own events.

| Report | Contents |
|---|---|
| Event summary | every event in a date range: status, people, income, expenses, result |
| Upcoming events | next events with sales so far and places left |
| Year view | totals for each year: events held, attendance, net raised (for the AGM) |
| Dashboard tiles | next event, tickets sold this week, outstanding sponsorship |

**Exports:**
- CSV for every table: participant list, sales, no-shows, expenses, sponsors.
- PDF of the event statement (dompdf, already installed) for the treasurer's
  report to the committee.
- Exports follow the personal data rule: no NICs. A participant list for the
  gate has names and ticket numbers only.

**Use cases:** `GetEventReportInteractor`, `ExportEventReportInteractor`
(by report name), `GetEventsSummaryInteractor`, `ExportEventStatementPdfInteractor`.

**Behat:** `event_notices.feature`, `event_reminders.feature`, `event_reports.feature`.

**Built (Dec 2026).** As planned, with these choices:
- **Notices tab**: every notice sent about the event, newest first, with how
  many it reached and, for those it did not, their phone number to call.
  "Not reached" filters to the failures. The Overview's "not reached" need
  now links here.
- **Announce**: from the Notices tab while sales are open, by whoever
  manages the event (not only the person who opened sales). Choose all
  members or one batch, add a line, see the email and how many it will
  reach, then confirm in a dialog; the server refuses it unconfirmed. Goes to
  members in good standing with an email. Each member is told once per
  event, whatever audience it was sent to.
- **Reminders** run in the daily 07:00 command (not hourly), so "on the
  day" arrives in the morning. They go to buyers of sales that still count,
  once per email; not to event admins.
- **Expense to verify** goes to every login with the treasurer role.
- **Reports tab**: tickets by type, payment method and day; who came,
  no-shows (only once the event has started) and arrivals by hour;
  payments, pending online orders and refunds; income and expenses with the
  result; sponsorship and benefits given; tasks by person.
- **Downloads** (CSV, opening in Excel): participants, no-shows, sales,
  expenses, sponsors and donations. Names only; cells that look like
  formulas are kept as text. The statement PDF has budget against actual,
  the result, what is still to come in and the sponsorship summary.
- **Events report** (`/admin/reports/events`, linked from the Events list):
  events in a date range (this year by default) with people, came, income,
  expenses and result; coming up; year by year (events held, came, net
  raised by held events); CSV download. Cancelled events are listed but not
  counted. An event admin sees only their own events.
- Not done: dashboard tiles for events, and SMS. A member email opt-out
  still does not exist.

### Phase 7: run sheet (rest of BR-03)

- `event_schedule_items`: time, item, which committee member (the timetable for the day).
- Documents use the attachments from phase 2.

**Built (Dec 2026).**
- **Run sheet tab**: lines with a start time, an optional end time, what
  happens, notes and who on the event committee looks after it. Lines more
  than six hours before the start count as after midnight, so they sort to
  the end. "Print (PDF)" gives a sheet with tick boxes and the committee's
  phone numbers, for the committee only. The run sheet is fixed once the
  event is held or cancelled, like the committee and tasks.
- **Documents tab** (the attachments moved here from phase 2): poster,
  agreement, quotation, minutes, photo or other; PDF, photos and Office
  files up to 20 MB, kept on the private disk behind `DocumentStore` and
  downloaded only by the treasurer and the event's admins. Documents can
  be added after the event. Whoever added a document, or the treasurer,
  can remove it; the activity log keeps the record.
- A pledge's agreement goes on the Documents tab as an "Agreement"; it is
  not linked to the pledge itself.
- **Behat:** `event_run_sheet.feature`, `event_documents.feature`.

## 4. Suggested order and size

| Phase | Value | Size | Status |
|---|---|---|---|
| 2 Lifecycle | Cancel and mark held, categories, visibility, duplicate | S | Built |
| 3 Event committee and tasks | Hand out work for each event and follow it up | M | Built |
| 4 Budget and expenses | Treasurer's transparency goal (BO-05) | M | Built |
| 5 Sponsors and donations on the event | Manage support from the event page, on top of Fundraising's records | M | Built |
| 6 Notifications and reports | Required. Sending machinery comes in phase 2; each phase adds its notices; phase 6 adds announcements, reminders and all reports | M–L | Built |
| 7 Run sheet and documents | Nice to have | S | Built |

## 5. Open questions for the committee (BRD §11), with recommendations

| ID | Recommendation |
|---|---|
| OQ-01 Who approves? | **Decided:** no approval step. Only super-admin and the treasurer create events. |
| OQ-02 Who can take part? | Already per event and per ticket type (members-only types). Phase 2 adds event visibility. |
| OQ-03 Finances | Event-level tracking, with sponsors and donations read from Fundraising. No ledger. |
| OQ-04 Ticketing | Done: free, paid, offline and online. |
| OQ-05 Sponsorship | Basic records exist. Packages and pledges in phase 5. |
| OQ-06 Approach | Incremental releases, as above. |

Also to confirm: whether event admins may enter expenses or only the treasurer.
