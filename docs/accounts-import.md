# Bringing the spreadsheet into the books

How the treasurer moves the lines of the old Google Sheet into the Accounts
module (accounts plan, phase 6). Nothing is guessed: the platform drafts a
mapping file, the treasurer says what each line was, and a check shows
exactly what will be entered before anything is kept.

## Before you start

1. **Open the books** on Accounts → Setup: the opening position on the start
   date (open question 2), with the bank balance agreed to the statement.
   Only lines from that date on can be brought in.
2. **Add the restricted funds** (for example *School building*) on Setup, so
   lines can name them.
3. **Record loans still owed at the start** on the Loans page, so repayments
   in the sheet find their lender. A loan received after the start date is
   made by the import itself from the line that brings the money in.

## 1. Draft a mapping

On Accounts → Bring in the spreadsheet, or on the server:

```
php artisan accounts:draft-import "Bank Details.csv" --by=treasurer@example.org --from=2025-02-01
php artisan accounts:draft-import "Event 04 - Sena.csv" --cash-book --prefix=E04 --by=treasurer@example.org --from=2025-02-01
```

Export each tab from Google Sheets with *File → Download → Comma-separated
values (.csv)*.

- **Bank Details**: one row for each line the bank printed. Whether money
  came in or went out is read from the running balance. The sheet's own
  reference (`2025-03-R14`) becomes the row's `ref`; lines without one get
  `bank-row-N`.
- **An event cash book**: only the CASH columns, because the BANK columns
  repeat the Bank Details tab. A line with cash on one side and bank on the
  other (a cheque cashed, cash banked) is marked `skip`: it is in the bank
  file already, as the cash withdrawal.

Filled in only where certain: bank charges (service charge, cheque book,
`Chg -` lines) → `bank-charges`; a cheque written as *CASH WITHDRAWAL* →
`cash-treasurer`; the bank's *CREDIT REVERSAL* → `kind` reversal of the line
it cancels. Every other row has an empty `account` for you to fill.

NIC numbers, phone numbers and account numbers in the sheet's descriptions
are removed. The import refuses a row that still has one.

## 2. Complete the mapping

Open the mapping in Google Sheets or Excel. One row is one line of an entry;
**rows with the same `ref` make one entry**.

| Column | What to put |
|---|---|
| `ref` | The sheet's reference. Give the extra rows of a split line the same ref. |
| `date` | 2025-03-14. Only the first row of an entry counts. |
| `kind` | Empty for an ordinary line. `skip` to leave a line out. `reversal` when the bank cancelled an earlier line. |
| `money_account` | Where the money went in or out: `bank`, `cash-treasurer`, or another cash account's code. |
| `account` | What it was for, as a code: `membership-fees`, `donations`, `sponsorships`, `tickets`, `stalls-sales`, `loans-received`, `advances-paid`, `venue`, `food`, `sound-lights`, `printing`, `provider-fees`, `bank-charges`, `other-income`, `other-expenses`… A money account's code (`cash-treasurer`) makes it a transfer. `to-be-placed` for money already recorded elsewhere in the platform and brought in by `accounts:backfill`. |
| `amount` | This row's part, **plus for money in, minus for money out**. |
| `banked` | What the bank or cash book shows for the whole entry, on its first row. Leave it as drafted. |
| `fund` | For income and spending: the name of a restricted fund, or empty for the general fund. |
| `event` | For income and spending of an event: the event's name exactly. |
| `party` | For `loans-received` the lender; for `advances-paid` the supplier. |
| `counterparty` | Who paid or was paid, if you want it on the entry. |
| `description` | What the entry was, as it will read in the cash book. |
| `memo` | A note on this row, such as one person's name in a shared deposit. |
| `cheque` | The cheque number, if any. |
| `reverses` | For a reversal: the `ref` it cancels. |
| `note` | The draft's notes to you. Ignored when bringing in. |

The amounts of an entry's rows must add up to `banked`. That is how a
netted line is grossed up and a combined line is split.

**A netted ticket sale** (2025-04-R18: ticket takings of Rs 353,250 less
Rs 300,000 handed back to a lender, Rs 53,250 banked):

| ref | account | amount | banked | event | party |
|---|---|---|---|---|---|
| 2025-04-R18 | tickets | 353,250.00 | 53,250.00 | WAYO with Sena | |
| 2025-04-R18 | loans-received | -300,000.00 | | | M. Kumara |

**Online sales less the provider's 8%** (2025-04-R19, Rs 46,000 banked):

| ref | account | amount | banked | event |
|---|---|---|---|---|
| 2025-04-R19 | tickets | 50,000.00 | 46,000.00 | WAYO with Sena |
| 2025-04-R19 | provider-fees | -4,000.00 | | WAYO with Sena |

**Several people in one deposit** (2025-04-R07, Rs 65,000): one row each,
with their names in `memo`, all with ref 2025-04-R07.

**A loan received** (2025-03-R26): account `loans-received`, party
`M. Kumara`. The loan is made on the Loans page at the same time.

## 3. Events

Events in the sheet that are not on the platform yet (Event 01 to 05) are
made as held events from a small events file:

| name | held_on | venue |
|---|---|---|
| T-Shirts | 2024-03-01 | |
| Cricket Trophy | 2024-03-23 | School grounds |

Give their names in the mapping's `event` column exactly as here. An event
that already exists with that name is used, not made again.

## 4. Check, then bring in

```
php artisan accounts:import-sheet mapping.csv --events=events.csv --by=treasurer@example.org
php artisan accounts:import-sheet mapping.csv --events=events.csv --by=treasurer@example.org --write
```

Or on the page: *Check (changes nothing)*, then *Bring it in*.

The check enters everything through the same rules as the forms, then undoes
it: entries balance, cash never goes below zero, nothing is dated in a
closed month, no more is repaid to a lender than they lent. It lists every
problem with its line number. When it passes it shows each entry with the
number it will get, the trial balance, and each bank and cash balance on
the last date. **Agree the bank balance to the statement before bringing it
in.**

Bringing in keeps the sheet's reference on each entry (shown as its
reference) and numbers the entries in date order as the books do. The same
file cannot be brought in twice.

## 5. Sign-off

The finance reviewer signs the import off on the same page, as they do the
opening position. Someone other than the person who brought it in must sign
it off. A mistake found later is corrected the usual way, with a reversal in
an open month.
