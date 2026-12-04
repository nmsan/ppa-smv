# Events module: UI/UX direction

Status: proposal · 5 December 2026 · Applies to every phase in [events-roadmap](events-roadmap.md)

The people using this are committee volunteers. They open it a few evenings
a month, often on a phone, often while doing something else (at a meeting,
at the gate, on a call with a sponsor). The screens must be obvious to
someone who last used them three weeks ago.

## 1. Principles

1. **One question per screen.** Each page answers one thing: "how are
   sales going?", "what's left to do?", "are we making money?". If a page
   needs a scroll bar to reach the second question, split it.
2. **Status first, details on demand.** Every page opens with a few
   numbers or a short "what needs you" list. Tables and forms come after.
3. **The next action is obvious.** One primary button per page (Sell
   tickets, Add task, Record sponsorship), top right on desktop and fixed at
   the bottom on a phone. Everything else is secondary or in a ⋯ menu.
4. **Committee words, not system words.** "Held", "Sales closed", "Owed",
   "Not done yet". Never "void", "pledge_id", "status: on_sale". (We keep
   "Void" only where the treasurer already uses it for contributions.)
5. **Forgiving.** Draft by default, confirm only what moves money or
   messages people, show what *will* happen before it happens ("This will
   email 184 ticket holders").
6. **Phone first for doers, desktop first for the treasurer.** Gate, My
   tasks, recording a sale or a sponsorship: designed at 375 px. Budget,
   reports, statements: designed at desktop width, readable on a phone.
7. **Consistent with what exists.** Same shadcn/ui kit, colours, flash
   messages and dialogs as Membership and Fundraising. No new look.

## 2. Information architecture: the event workspace

Today `admin/events/show.tsx` is one 822-line page holding details, ticket
types, the summary, sales and admins. Each new phase would make it longer.
Instead, every event gets a **workspace**: a fixed header plus tabs, and each
tab is its own Inertia page and URL. That makes them quick to load,
bookmarkable and shareable in WhatsApp ("check the Tasks tab").

```
┌──────────────────────────────────────────────────────────────────────┐
│ ← Events                                                             │
│ Dinner Dance 2027                         [On sale]   [Sell tickets] │
│ Sat 15 Mar 2027 · 7.00 pm · Waters Edge                    ⋯         │
├──────────────────────────────────────────────────────────────────────┤
│ Overview  Tickets  Committee  Tasks  Money  Sponsors  Notices  Reports│
└──────────────────────────────────────────────────────────────────────┘
```

| Tab | URL (new routes; the current URL stays as Overview) | Phase |
|---|---|---|
| Overview | `/admin/events/{event}` | 2 |
| Tickets | `/admin/events/{event}/tickets` (types, sales, refunds) | moved |
| Committee | `/admin/events/{event}/committee` | 3 |
| Tasks | `/admin/events/{event}/tasks` | 3 |
| Money | `/admin/events/{event}/money` (budget, expenses, statement) | 4 |
| Sponsors | `/admin/events/{event}/sponsors` (sponsors, donations, packages) | 5 |
| Notices | `/admin/events/{event}/notices` (sent and scheduled) | 6 |
| Reports | `/admin/events/{event}/reports` | 6 |

- Tabs appear only once their phase ships, and only for people allowed to
  see them (the Money tab is hidden from a committee member without rights).
- On a phone the tab bar scrolls sideways, and the current tab stays in view.
- The ⋯ menu holds rarely used actions: Edit details, Duplicate, Close
  sales, Mark held, Cancel event (red, last).
- The status badge always shows the event's state in words, with one
  colour each: Draft grey, On sale green, Sales closed amber, Held blue,
  Cancelled red.

**Contract note:** the existing route, page name and props of
`admin/events/show` change in phase 2 (they become Overview, and the
ticket parts move to the Tickets tab). The phase 2 task must say so
explicitly, as CLAUDE.md requires.

## 3. Key screens

### Events list (`admin/events`)
- Two groups: **Coming up** (cards, soonest first) and **Past** (compact
  table, collapsed).
- Each card: name, date, status badge, a thin bar "142 / 200 people", and
  for those who can see it, "Rs 1.2m in, Rs 640k out". An event with
  overdue tasks shows "3 overdue tasks" in amber.
- Primary button: **New event** (super-admin, treasurer only).
- Empty state: one sentence and the New event button, no blank table.

### Overview tab, the "is everything OK?" page
```
┌─ People ─────┐ ┌─ Money ───────┐ ┌─ Tasks ──────┐ ┌─ Sponsors ───┐
│ 142 / 200    │ │ +Rs 420,000   │ │ 18 / 25 done │ │ Rs 350k of   │
│ ▓▓▓▓▓▓▓░░░   │ │ surplus so far│ │ 3 overdue    │ │ 500k received│
└──────────────┘ └───────────────┘ └──────────────┘ └──────────────┘
Needs you
 • 3 tasks overdue (Food, Sound)                       → Tasks
 • 2 expenses waiting for the treasurer                → Money
 • 5 online payments came in after sales closed        → Refunds
 • Dialog Axiata owes Rs 150,000                       → Sponsors
Coming up
 • Tue 4 Mar  Confirm menu with hotel      Nimal
 • Sat 15 Mar Event day: gate opens 6.30 pm
```
- Four stat tiles at most. Each tile is a link to its tab.
- **Needs you** lists only things the viewer can act on. When it's empty
  it says "Nothing needs you right now ✓", and that is the goal state.

### Tickets tab
- Today's content, regrouped: a short summary row (sold, people, revenue,
  places left), then **Ticket types** as a compact list with a coloured
  dot, then **Sales** as a searchable table (buyer, tickets, amount,
  method, when) with actions in a ⋯ menu per row (Email tickets, Guest
  names, Void).
- **Sell tickets** opens a side sheet (not a centred dialog) on desktop and
  a full-screen sheet on a phone, with steps: tickets → buyer → payment →
  done ("4 tickets issued · Email them · WhatsApp link").

### Committee tab
```
Coordinator
 (NP) Nimal Perera · M-0142 · 2005 batch          Coordinator   ⋯
Committee · 8
 (KS) Kamal Silva       Food & drinks      3 open tasks   ⋯
 (AF) Ayesha Fernando   Tickets · admin    1 open task    ⋯
 …                                              [+ Add member]
```
- **Add member**: one search box (name, M-number or phone) with results as
  you type, then pick a responsibility (suggested chips: Food, Sound,
  Decor, Tickets, Sponsors, Transport, plus free text). Two clicks, no form.
- Admins are labelled "admin" so it's clear who can manage the event.
- A member with no account shows a small "no login" tag and a tooltip
  explaining they won't see tasks online.

### Tasks tab
- Default view: **a list grouped by due date** (Overdue · This week ·
  Later · No date · Done), because volunteers think in "what's next", not in
  kanban columns. A toggle offers **By person**.
- Each row: checkbox (tick = done), title, assignee avatar, due date (red
  when overdue), priority shown only when high (a small flag).
- **Quick add** at the top: type a title, press Enter, then set the person
  and date inline. Details are optional in a side sheet.
- Filters as chips: Mine · Overdue · High priority · person.
- Progress bar at the top: "18 of 25 done".

### My event tasks (member's My account page, phone first)
```
Dinner Dance 2027 · Food & drinks
 ☐ Confirm menu with hotel          due Tue 4 Mar   [Start] [Done]
 ☐ Collect 3 quotes for drinks      overdue 2 days  [Done]
 ✓ Book the hall                    done 12 Jan
```
- Large tap targets. Done is one tap, and Undo stays in a toast for 5 seconds.
- Shown only when the member is on at least one committee.

### Money tab (desktop first)
- Top: **Statement** card with Income, Expenses and Result, each "estimated
  → actual" with a small difference arrow. Surplus is green, deficit red,
  in words too ("Rs 40,000 short of budget").
- Below: two tables side by side (stacked on a phone), Income and
  Expenses by category, with columns Budget, Actual and Difference. Click
  a category to see its lines.
- **Add expense**: a side sheet with amount, category chips, payee, date,
  and a receipt photo (the phone's camera opens directly). Unverified
  expenses show a dotted amber "Waiting for treasurer" badge. The
  treasurer gets a **Verify** button inline.
- **Download statement (PDF)** as a secondary action.

### Sponsors tab
- Summary: Pledged · Received · Owed, plus a bar.
- **Sponsors** table: name, package (a coloured chip like Gold or Silver),
  pledged, received, owed (bold when > 0), benefits "3/5 delivered".
  Clicking a row opens a side sheet with the sponsor's details,
  payments, the benefits checklist and the agreement file.
- **Donations**: a compact list. Anonymous donors show as "Anonymous" with
  a lock icon, and the real name is visible to the treasurer on hover.
- Primary: **Record sponsorship or donation**, a single sheet. First
  choose Sponsorship or Donation, then search or add the supporter inline,
  and for a sponsor pick the pledge it pays toward.
- **Packages** live in a secondary "Manage packages" sheet; they're set up once.

### Notices tab
- A timeline of sent notices ("Reminder · 184 sent · 3 failed · Fri 14 Mar
  9.00 am") and scheduled ones ("Reminder · goes Sat 15 Mar 8.00 am").
- **Announce event** shows a **preview** of the email exactly as members
  will see it, the audience count ("1,240 members with email"), and then
  the confirm button. Nothing is sent without the preview.
- Failed recipients can be expanded to see the reason and the person's phone, so someone can call them.

### Reports tab
- A short menu of reports on the left (a dropdown on a phone), the report
  on the right. Each report has one chart at most (bar or line, using our
  colours) and the table under it.
- **Export CSV** and, for the statement, **PDF**, top right of each report.
- Date and filter controls only where they change something.

### Gate (already built)
Keep it as it is. A later polish: a bigger result panel (green ADMIT / red
REFUSED, filling the screen) and a sound or vibration on scan.

## 4. Patterns to use everywhere

| Need | Pattern |
|---|---|
| Create or edit something with more than 3 fields | Side **Sheet** (`ui/sheet.tsx`), full screen on a phone |
| Short confirm (void, cancel, send) | `ConfirmDialog`, stating the consequence and the count |
| Lists | Table on desktop, cards on a phone (same component, responsive) |
| Empty list | One-line explanation + the primary action button |
| Loading | `Skeleton` rows, never a blank page |
| Money | Always `Rs 1,250,000`, right-aligned, tabular numbers; negative in red with a minus sign |
| Dates | "Sat 15 Mar", plus the year only when it's not this year; relative for tasks ("in 3 days", "2 days overdue") |
| People | Avatar initials + name + M-number in muted text |
| Feedback | Existing flash messages, phrased as what happened ("4 tickets issued to K. Perera") |
| Errors | `form-error-summary` at the top and the field message under the field, in plain words |

**New shared components** (in `components/admin/`): `EventHeader`,
`EventTabs`, `StatTile`, `NeedsYouList`, `ProgressBar`, `MemberPicker`
(reused by Committee, Tasks and supporter search), `MoneyCell`,
`EmptyState`, `ResponsiveTable`.

## 5. Accessibility and quality bar

- Contrast AA. Status is never shown by colour alone; there is always a word or icon.
- Everything reachable by keyboard. Sheets and dialogs trap focus and close with Esc.
- Tap targets at least 44 px on phone screens.
- Works in dark mode (the app already has the appearance toggle).
- Every page checked at 375 px and 1280 px before it is merged.

## 6. How each phase uses this

1. Before code: a clickable **mockup** of that phase's screens (as done for
   the ticket design), agreed with the user.
2. Shared components first, then pages.
3. Behat covers the behaviour, and a browser check at both widths covers the look.
4. Phase 2 also does the **workspace refactor** (header + tabs, Overview,
   and moving tickets to their tab). Every later phase only adds a tab.
