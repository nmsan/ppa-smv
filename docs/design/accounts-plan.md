# Accounts module: plan

Status: proposal, revised after an accountant's review · 24 December 2026 ·
Source: the treasurer's "PPA SCC" Google Sheet (Cash Book, Bank Details,
Membership/Donations, the Event 01–05 tabs, Tickets, WWSena Summary) ·
Related: [events-roadmap](events-roadmap.md)

The association keeps its books in a spreadsheet today. This plan turns what
that spreadsheet does into a module, keeps the rules in
[CLAUDE.md](../../CLAUDE.md), and connects the money the platform already
records (fees, contributions, tickets, event expenses) to the place it
actually sits: the bank account, the payment provider or someone's cash in hand.

> `app/Accounts` is a new top-level folder under `app/`. CLAUDE.md asks for
> that to be agreed first: agreeing this plan is that decision.

**In one sentence:** the books are kept in double entry underneath, so the
association gets proper funds, a balance sheet and a trial balance for the
auditor, while volunteers only ever see the cash book they know: Receive, Pay
and Transfer.

## 1. What the spreadsheet does today

| Sheet | What it really is | What goes wrong |
|---|---|---|
| **Cash Book** | Double-column cash book (cash and bank), receipts left, payments right, closed each month with *balance c/d* and *b/d* | Stopped in May 2024 and restarted in Feb 2025; four cheques and five deposits in between were never written in. Rows without dates. |
| **Bank Details** | A copy of the ComBank statement, every line, with the association's own reference (`2025-03-R14`) and who paid and why | Kept by hand from the statement; the only reconciliation is eyeballing the running balance. One bank credit often stands for several things (a donation and a loan in one transfer; four people's money in one deposit). |
| **Membership/Donations** | Fee and donation register for early 2024 | Membership numbers live only in bank notes ("M-140 to M-209"). The platform's Membership module already replaces this. |
| **Event 02 / 022 / Copy of 02** | Three versions of one cricket event's accounts | The three disagree ("Please Check Values"). Gifts in kind (trophies, souvenirs) are written as both a sponsorship and an expense. |
| **Event 04 – Sena** | A cash book for one event with running *cash in hand* and *cash in bank* | Event money and association money are mixed; the bank column is the whole bank account. Cash in hand goes **negative** (−Rs 29,977.50), which means receipts were missed or entered out of order. Many lines are **net**: ticket takings less a loan repayment, online sales less the provider's 8%, parking less costs. |
| **WWSena Summary** | The event's income and expenditure statement for the committee | Built by hand from the cash book; pending income and unpaid bills listed underneath. |
| **Event 01 – T-Shirts** | Loans from members to buy stock, sales, repayments, stock left | Loans, stock and sales in one running column; Rs 72,500 of loans still owed. |
| **Tickets / 29 Tickets** | Printed ticket books issued to sellers, sold, returned, settled in cash or by deposit | The settlement column says whose hand the cash is in ("My Hand"). |

The practices worth keeping:

1. **Separate places money sits**, bank and cash, each with its own balance.
2. **Receipts and payment vouchers are numbered** (`2025-03-R14`, `E02-001`).
3. **Moving money between bank and cash is one movement on both sides**
   (a cheque withdrawal is a bank payment and a cash receipt).
4. **Every line says what it was for**: membership, a donation, an event, a
   bank charge, a loan.
5. **The bank statement is checked line by line** against the book.
6. **Loans and advances are followed until settled.** For the WWSena event, one
   member's Rs 300,000 loan was repaid in cash from a cheque withdrawal on
   17 March, before the concert; another
   member's Rs 500,000 was repaid Rs 300,000 out of ticket takings and
   Rs 200,000 later. The band was paid in three advances and a balance.
7. **The committee wants a statement**: per event, and for the year at the AGM.

And the habits to stop: recording net amounts, putting several things in
one line, letting cash go negative, and keeping a separate copy of the books
for each event.

## 2. How it fits with what is built

Money already enters the platform in four places, each with its own rules:

| Module | Record | Says how it was paid | Says where the money went |
|---|---|---|---|
| Membership | `MembershipPayment` | `channel`: cash, bank transfer, cheque | no |
| Fundraising | `Contribution` | `reference` only | no |
| Events | `TicketSale`, `TicketOrder` (+ refunds) | `payment_method`: cash, bank transfer, online | no |
| Events | `EventExpense` | no | no |

The events roadmap left accounting out on purpose ("anything that would need a
ledger"). **Accounts is that ledger.** It does not replace these records; it
adds the accounting each one causes.

- **The source module stays the record of *why*.** A fee is still a
  `MembershipPayment`, a sponsorship still a `Contribution`, an event bill still
  an `EventExpense` with its receipt and the treasurer's verification. The
  event statement keeps reading them as it does now.
- **Accounts records *where* and *whose*.** Each of them posts one journal entry
  in the same transaction, pointing back at its source with a morph alias
  (`membership_payment`, `contribution`, `ticket_sale`, `ticket_order`,
  `event_expense`, see `AppServiceProvider::MORPH_MAP`).
- **Money that has no other home is entered in Accounts directly**: bank
  charges, cheque books, transfers, loans, advances, stall and parking
  takings, anything else.
- One rule, so nothing is entered twice: **an event bill is always an
  `EventExpense`**. The cash book's Pay form, given an event, calls
  `RecordEventExpenseInteractor`, which writes both.
- All posting goes through one class, `Ledger`, so the rules in section 4 hold
  however an entry is made.

## 3. How the books are kept

### Double entry underneath, a cash book on screen

Every entry is stored as balanced lines (what came in equals what went out,
debits equal credits), checked on the model. Nobody outside the treasurer's
advanced screen ever sees a debit or a credit:

| What the volunteer does | What is stored |
|---|---|
| **Receive** Rs 1,000 membership fee in cash | Treasurer's cash up 1,000 · Membership fees income 1,000 · General fund |
| **Pay** Rs 20,000 for sound by cheque, for the WWSena event | Sound & lights expense 20,000 · Bank down 20,000 · WWSena event fund |
| **Transfer** Rs 175,000 cheque withdrawal | Treasurer's cash up 175,000 · Bank down 175,000 (no income, no expense) |

This is what makes possible what a cash book can't do: closing an event
into general funds, settling an advance against a bill, gifts in kind, a
balance sheet, and the trial balance and ledger listing the auditor will ask for.

### The ledger accounts

A short, fixed chart of accounts, seeded by a migration. The treasurer can add
money accounts, funds and lenders; the structure itself does not change.

| Group | Accounts |
|---|---|
| **Money** (assets) | Bank – ComBank Madampe · Cash – Treasurer · Cash – each person holding money · Held by the payment provider |
| **Owed to us** (assets) | Advances paid (one per supplier) · Money owed to us (year-end only) · Equipment |
| **We owe** (liabilities) | Loans received (one per lender) · Bills owed (year-end only) · Money held for others |
| **Funds** | General fund · one fund per event (automatic) · restricted funds (e.g. School building) |
| **Income** | Membership fees · Donations · Sponsorships · Sponsorships in kind · Tickets · Stalls & sales · Interest · Other income |
| **Expenditure** | The event expense categories, plus Bank charges · Payment provider fees · Printing & stationery · Membership cards · Gifts & souvenirs · Cash over/short · Other |

The bank account number is stored on its account, not in code.

### Funds: whose money it is

Every line says which fund it belongs to. A fund balance is not cash; it is
the share of the association's money that belongs to that purpose.

- **General fund**: fees, bank charges, everything not for a particular purpose.
- **Event funds** are created automatically the first time money is posted
  to an event (see *Many events* below).
- **Restricted funds** hold money given for a stated purpose, such as the
  school building. It can only be spent on that purpose, and the fund
  shows what is left. Money the association only collects and passes on to
  the school is not income at all: it is *money held for others* until it is
  paid over (open question 6 decides which applies).
- A **fund transfer** moves a balance from one fund to another and moves no
  money: closing an event's surplus into the general fund, or the general
  fund covering an event's deficit. It never appears in receipts and payments.

### Many events, added over the years

The sheet needed a new tab for every event (Event 01 to 05), copied from a
template, and the copies drifted apart. Here an event needs **no set-up in
Accounts at all**:

- Every event created in the Events module can be chosen on Receive and Pay
  from the day it exists, however many there are. Its fund is made the first
  time money is posted to it.
- **Each event gets its own fund page automatically**: the money in and out
  for that event, split into cash and bank, and its balance, which is the
  event's surplus or deficit so far. It is what the "Event 04 – Sena" tab
  tried to be, without the whole bank balance mixed in.
- **Each event's figures are checked against the Events module automatically**:
  the event funds report (phase 5) puts the fund beside the event statement,
  so any difference shows (a sale not yet banked, an expense not yet paid).
- **Closing an event**: after its last bill is paid, the treasurer closes the
  fund with a fund transfer to the general fund (or from it, for a deficit).
  A closed event fund is read-only.
- **Loans and advances can belong to an event.** Repaying an event's loan
  doesn't change its surplus; the loan was never income.
- **Events that are not ticketed** (a cricket tournament, a T-shirt sale, a
  school project) are created as events too, with no ticket types.
- Events stay in the pickers while planned or running and for 90 days after
  they are held, then drop out of the pickers (never out of the reports), so
  the list stays short as the years add up.
- **Past events** (Event 01 to 05 in the sheet) are created as held events by
  the import in phase 6.

### Accounting policies

Written in the app, printed with the yearly accounts, and agreed by the
committee before phase 5. The proposed policies:

1. **Basis**: the books are kept as money moves (cash basis). At the year end
   the treasurer adds known unpaid bills and money owed to the association,
   and those adjustments reverse on the first day of the next year.
2. **Financial year**: decided by the committee (open question 1).
3. **Gross amounts**: income and costs are recorded in full, never netted. A
   provider's fee, a cost paid from takings or a loan repaid from takings is
   its own line.
4. **Membership fees**, including life membership, are income in the year
   received.
5. **Pledges** are not income until the money arrives; they are listed as
   outstanding.
6. **Gifts in kind** (trophies, a generator, a discount on dinner packs) are
   recorded at the value agreed by the treasurer when they replace something
   the association would otherwise have bought, as both income (Sponsorships
   in kind) and the matching expense. They are shown apart and never appear
   in receipts and payments.
7. **Equipment** lasting more than a year and costing more than an agreed
   amount (open question 7) goes on the equipment register and the balance
   sheet; cheaper items are expenses.
8. **Restricted money** is spent only on its stated purpose; money collected
   for someone else is held, not income.
9. **Loans** from members are interest-free unless agreed in writing. A loan
   the lender forgives becomes a donation on the day it is forgiven.
10. **Foreign money** is recorded at the rupees received.

## 4. The model

```
LedgerAccount   the chart of accounts above (kind: money, owed_to_us, we_owe, income, expenditure)
Fund            general · event (event_id) · restricted
JournalEntry    one receipt, payment, transfer, fund transfer, adjustment, opening, reversal
  └─ JournalLine  ledger account, fund, event?, amount in (debit) or out (credit), in cents
Loan            lender (member or supporter), fund, amount; repayments and forgiveness are entries
Advance         supplier, fund; paid out, then settled by expenses and refunds
Commitment      a supplier's agreed fee for an event: contract amount, paid, balance due (memo only)
Equipment       item, cost, date, fund, who holds it, disposed
CashCount       a cash account counted on a day: counted, book, difference, counted by, witnessed by
StatementLine   one imported bank statement row
Match           links one or more statement lines to one or more bank lines of equal total
Handover        collector → treasurer or bank: started by the collector, confirmed by the receiver
Period          a month: open, closed (with reviewer sign-off), reopened (with reason)
```

### Journal entries

- **Balanced**: the lines of an entry add up to zero, checked on the model.
- **Split lines**: one receipt can be part donation, part loan; one deposit can
  carry four people's payments. Each line has its own category, fund and event.
- **Numbered when saved**, in one unbroken series per financial year for each
  kind: receipts `R2025-0142`, payment vouchers `V2025-0087`, journals
  `J2025-0012`. Numbers continue under a lock (as `Member::nextNumber()` does)
  and are never reused; a reversed entry keeps its number. Imported numbers
  (`2025-03-R14`) are kept as they were.
- **Paper receipt number**: while paper receipt books are in use, the paper
  receipt number is recorded too, and spoiled paper receipts are recorded as
  cancelled, so the receipt book can be audited.
- `entered_on` (the day it happened) and, for the bank, the value date from the
  statement once matched; cheque number on cheque payments, so the cheque
  register falls out of it.
- **Evidence**: a payment needs a bill or receipt attached (on the private disk,
  behind a contract like Events' `ReceiptStore`) or a written reason why
  there is none. Payers can be given an official receipt, printed or emailed.
- **Append-only**: never edited or deleted, enforced on the model and logged by
  activitylog. A mistake is corrected by a **reversal**: a new entry, dated in
  the current open month, that cancels the old one, then the right entry. If
  the source record (a fee, a sale, an expense) is voided, its entry is
  reversed the same way, in the same transaction.
- **Closed months** take no entries dated in them. Corrections to a closed
  month are reversals dated now.

### Rules on every posting (in `Ledger`)

- A **cash account never goes below zero**; the entry that would take it there
  is refused. (Event 04's negative cash in hand could not happen.)
- A **restricted fund never goes below zero**.
- Nobody, including a super-admin, **approves or signs off their own entry**.
- A payment above the approval amount (open question 3) waits as **awaiting
  approval** and posts only when a reviewer approves it.

## 5. Controls

- **Who holds our money**: each person holding the association's cash has a
  cash account. A float given to a committee member is a transfer to their
  account; they pay event expenses from it and hand back the rest.
- **Two-sided handovers**: the collector starts the handover, the treasurer
  confirms the cash received (or the bank deposit is matched). Only then does
  the money move between accounts. Money held for more than 14 days is listed
  on the treasurer's dashboard.
- **Cash counts**: the treasurer counts each cash account, with a witness. A
  difference is posted to Cash over/short and needs the reviewer's sign-off.
- **Bank reconciliation every month** (phase 3), signed off by the reviewer.
- **Month close**: the treasurer closes a month after reconciling the bank and
  counting the cash; a reviewer (president or secretary) signs it off.
  Reopening needs the reviewer and a reason, and is logged.
- **Number gaps**: a register of every receipt, voucher and journal number,
  including reversed ones, so a missing number is visible.

## 6. Who does what

| Role | Can |
|---|---|
| `treasurer` | Enter receipts, payments, transfers, loans, advances; reconcile; count cash; close months and events; reports |
| `super-admin` | Same as the treasurer |
| `finance-reviewer` (new, open question 4) | Approve payments above the limit; sign off reconciliations, cash counts and month closes; reopen a month. Never their own entries |
| `event-admin` (for their event) | See the event's fund; record sales and expenses as now; see their own cash account and start handovers |
| `committee-member` | Read the reports and statements |
| `auditor` (new, open question 9) | Read everything, change nothing, export |
| `membership-secretary` | Record fees as now; see the fee entries |
| `batch-representative` | Record fees for their batch as now (through `BatchAccess`) |

Checks live in one place, `AccountsAccess`, as `EventAccess` does for events.

## 7. Phases

Each phase ships on its own with PHPUnit tests, Behat scenarios in the
committee's words, and no change to existing URLs, page names, props or flash
messages. Double entry, funds and reversals are in phase 1 because adding
them later would mean rewriting every entry.

### Phase 1: the ledger and the cash book

- `ledger_accounts` (seeded chart), `funds`, `journal_entries`, `journal_lines`,
  `periods`; the `Ledger` posting class with the rules in section 4.
- **Receive**, **Pay** and **Transfer** forms, with split lines; **Fund
  transfer** and **Adjustment** on the treasurer's advanced screen.
- Numbering per financial year; reversals; attachments on payments; the
  official receipt PDF.
- **Opening position** on the start date, as one opening entry the reviewer
  signs off: the bank balance (agreed to the statement), each cash account
  (counted), loans still owed per lender, open advances, restricted fund
  balances, unpaid bills. What remains is the general fund.
- Pages under `/admin/accounts`: money accounts with balances; one account's
  cash book for a month (receipts, payments, running balance, *b/d* and *c/d*
  as on the sheet); each event's fund page at
  `/admin/accounts/events/{event}`, linked as "Money" from the event workspace.
- A trial balance page, as a check that the books balance.
- Cash book and event fund as PDF (same look as the sheet).
- Scenarios: a deposit moves money from cash to bank and changes no fund; a
  payment that would take cash below zero is refused; a correction is a
  reversal in the open month; numbers run on through the year; an event
  created today can be chosen at once, and its fund shows only its money; a
  receipt split between a donation and a loan shows in both.

### Phase 2: money from the rest of the platform

- Recording a fee, a contribution, a ticket sale or a refund also posts the
  entry. The forms ask "Into/out of which account?" with a sensible default:
  cash → the person recording it; bank transfer or cheque → the bank.
- A contribution also asks **which fund** (defaulting to its event's fund, or
  general), so money given for the school building lands in its restricted fund.
- **Online payments**: a ticket order paid online goes to *Held by the payment
  provider*. When the provider pays out, the treasurer records the bank
  receipt and the provider's fee as separate lines, gross, and the holding
  balance clears.
- An event expense says what paid it: the bank, the treasurer's cash, a
  person's cash account (their float) or a supplier advance.
- Voiding the source reverses the entry, in the same transaction.
- A backfill command posts entries for records made before this phase into a
  "To be placed" account that the treasurer clears with transfers.
- **Collectors**: two-sided handovers and the "held more than 14 days" list.
- This is the one phase that touches the other modules' interactors; their
  pages gain an account (and fund) picker but keep every existing prop.

### Phase 3: reconciliation and controls

- Upload the ComBank statement (CSV, or Excel exported from online banking)
  behind a `BankStatementReader` contract with a fake in `Testing/`.
- **Many-to-many matching**: one statement line to several entries (four
  people's money in one deposit), several lines to one entry, or one to one.
  Exact matches by amount, date (± 3 days) and reference are made
  automatically; likely groups are suggested; the rest are matched by hand
  or turned into an entry in one click (bank charges, interest, an unknown
  deposit to follow up).
- The monthly **reconciliation statement**: book balance, statement balance,
  cheques not yet presented, deposits not yet on the statement, difference
  nil. The reviewer signs it off.
- **Cash counts** with over/short; **payment approval** above the limit;
  **month close** and reopening with sign-off.
- This is what would have caught the 2024 gap.

### Phase 4: loans, advances, gifts in kind, commitments, equipment

- **Loans received**: lender (a member or a supporter), fund, amount, date.
  Repayments are payments; forgiveness is an adjustment to Donations. The
  outstanding balance per lender is shown and listed on the balance sheet.
- **Supplier advances** (the band): paid out to *Advances paid*, then settled
  by the event expenses recorded against them, with any remainder refunded
  or paid. Open advances are listed with their age.
- **Gifts in kind**: value, giver (a supporter), what it replaced, evidence;
  posted as income and expense together.
- **Commitments**: a supplier's agreed fee for an event, with paid so far and
  balance due. A memo for the committee, not a liability until the bill is due.
- **Equipment register**: cameras, the projector, chairs; who holds them;
  disposals.

### Phase 5: reports and the year end

- **Receipts and payments account** for any period: money only, so no fund
  transfers, gifts in kind or adjustments, and transfers between the
  association's own accounts left out.
- **Income and expenditure** by category, with gifts in kind and year-end
  adjustments shown apart, and the year before alongside.
- **Balance sheet**: money in each account, advances, equipment, loans owed,
  money held for others, and each fund's balance.
- **Fund statements**: for each fund, opening balance, income, spending,
  transfers, closing balance.
- **Event funds**: every event, past and present, beside the Events module's
  statement, so any difference shows. Filter by year; compare events.
- **Trial balance** and **ledger listing** for the auditor; registers of
  receipt, voucher and journal numbers (with gaps), cheques, loans, advances,
  equipment and cash held by collectors.
- **Year end**: year-end adjustments (unpaid bills, money owed to us) that
  reverse on the first day of the next year; closing the year carries each
  fund's result into its balance.
- The accounting policies page, printed with the accounts.
- PDF and Excel exports.

### Phase 6: bringing in the spreadsheet

- Creates Event 01 to 05 as held events where they don't exist yet.
- `accounts:import-sheet` reads an export of the Bank Details tab (it has a
  reference for every line from Feb 2025) and the Event 04 cash book, and
  creates entries from the start date with their original numbers.
- It **grosses up** the netted lines (ticket takings less a loan repayment,
  online sales less the provider's 8%, parking less costs) and **splits**
  combined lines (a donation and a loan in one transfer; several people in
  one deposit), from a mapping file the treasurer checks, so nothing is
  guessed.
- Cheque withdrawals and deposits become transfers; the credit reversal
  becomes a reversal.
- Personal data in the sheet (NICs and phone numbers inside descriptions) is
  removed: descriptions keep names and purpose only.
- A dry run prints what it would create, the trial balance and the balances
  it would reach, to check against the bank statement before anything is
  written. The reviewer signs off the import as they do the opening position.

## 8. Out of scope

- **Debits and credits on screen for volunteers.** The books are double
  entry; the screens are a cash book. Only the treasurer's advanced screen
  shows fund transfers and adjustments.
- **Stock** (the T-shirts). Stock bought is an expense when paid; what is
  left unsold is noted for the AGM. Counting stock can come later if the
  association sells goods again.
- **Printed ticket books** (issuing books to sellers, returns). That belongs
  in Events next to ticket sales; once there, a seller's settlement is a
  handover in Accounts.
- An annual budget for the association (events already have budgets).
- Payroll and tax.

## 9. Open questions for the committee

1. **Financial year**: January–December, or April–March?
2. **Start date** for the books: the first day of a financial year, at a point
   where the bank can be reconciled. 1 January 2025 puts the WWSena event
   inside; the go-live date means less history to import.
3. **Payment approval**: above what amount does a payment need a second
   person's approval?
4. **Reviewer**: who approves payments and signs off reconciliations and month
   closes (the president, the secretary, both)? They get the new
   `finance-reviewer` role.
5. **Collectors**: who may hold the association's cash (the treasurer, event
   admins, ticket sellers)?
6. **Money for the school**: when past pupils give "for the school building",
   does the association spend it itself (a restricted fund) or collect it and
   pass it to the school (money held for others, not income)?
7. **Equipment**: above what amount does an item go on the balance sheet, and
   does the auditor want it depreciated?
8. **Gifts in kind**: record them at value as proposed, or only note them?
9. **Auditor**: does the external auditor get read-only access (the `auditor`
   role), or only the exports?
10. **Module name**: `Accounts` is used here as asked; in code "account" already
    means a login (`My account`) and a supporter account, so the entities are
    named `LedgerAccount`, `JournalEntry` and so on to keep them apart.
