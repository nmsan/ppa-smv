# Digital event tickets: research

Status: research, not yet agreed · December 2026

## The problem today

The association sells paper tickets for its events (dinner dances, reunions,
tournaments). Paper tickets have these problems:

- Books of tickets are handed to batch representatives and sellers, and
  someone has to chase each book for its cash and unsold stubs.
- Nobody knows how many tickets are sold, or who bought them, until the
  books come back.
- Tickets can be copied or lost. At the gate, the only check is "does it
  look real".
- Printing costs money and takes time, and the numbers have to be
  reconciled by hand afterwards.

## Options

| Option | What it is | Cost | Good | Bad |
|---|---|---|---|---|
| **A. Third-party ticketing platform** (PickMe Explore, tickets.lk, Dialog EventTags, Eventbrite) | The platform sells the tickets and runs the scanning | Commission per ticket. One industry guide gives roughly 8–12% + LKR 50 per ticket for local platforms (not verified) | Nothing to build; it can be ready for the next event | Commission on every ticket; buyer data sits outside our register; no member pricing; batch reps can't sell through it |
| **B. Google Forms + QR generator** | A form plus a spreadsheet, with QR codes emailed | Free | Quick | Manual, error-prone, no real check at the gate, does not scale past one event |
| **C. Build tickets into the PPA platform** (recommended) | A new `Events` module: ticket types, orders, QR tickets, a gate scanner page | Our time, plus gateway fees only on online payments (PayHere Lite 3.30%, HelaPay 1.99%, no setup fee) | Uses the member register (member prices, batch reporting); batch reps can sell; money is in one ledger with fundraising; no commission | Build effort; we run the gate tooling ourselves |

**Recommendation: C, in phases.** The platform already has most of the
pieces: members, batches and `BatchAccess`, roles, a treasurer's ledger,
`FundraisingEvent`, and a `Notifier` contract for email/SMS. A ticket is
"who paid how much for which event". That is close to what the
platform already records.

## What digital tickets look like (option C)

### Selling, three ways (most important first)

1. **Recorded sale by a batch rep or committee member** (the way it works
   today, without paper). The rep takes cash or a bank transfer, records the sale
   on the admin portal, and the platform issues the ticket by SMS/email/WhatsApp
   link. Reps see only their own batch's sales (through `BatchAccess`). This gives
   no gateway fees and fits how the association works now.
2. **Bank transfer / LankaQR with a slip upload.** The buyer reserves tickets,
   pays, and uploads the slip. The treasurer confirms the payment and the
   tickets are issued.
3. **Online card payment (PayHere).** Later, if demand justifies the
   3.3% fee. It goes behind a `PaymentGateway` contract in `UseCases/Contracts`
   with a fake in `Testing/`, as the CLAUDE.md rules require for outside services.

### The ticket

- Each ticket has a random, unguessable code (≥128 bits) stored hashed, the
  way NICs are searched by `nic_hash`. The QR encodes a URL such as
  `/t/{code}`, so opening it on any phone shows the ticket page (name,
  event, ticket type, admitted or not).
- Optional: sign the QR payload (HMAC) so a scanner can check that a
  ticket is genuine without a network connection.
- Ticket types per event: member / non-member / couple / table of 10,
  with a quantity cap and a sales close date.
- A ticket can be cancelled (voided with a reason) or refunded. It is never
  deleted or edited, the same rule as contributions.

### At the gate

- A **check-in page** in the admin portal for a "gate" role. It uses the phone
  camera through a browser QR library (no app to install). Scanning shows a
  green result with the name and ticket type, or red with the reason
  (*already admitted at 19:42 by gate 2*, *cancelled*, *not for this event*).
- Search by name or phone as a fallback, for someone whose phone is dead.
- **Duplicate entry is the hard part, not forgery.** A signature proves a
  ticket is genuine but cannot tell whether it was already scanned. Online
  scanning against the server (with a row lock) settles it. Venue Wi-Fi in
  Madampe may be weak, so the offline plan is:
  - pre-load the event's ticket list onto each gate phone,
  - queue scans locally and sync when back online,
  - record any double admission as a conflict for the committee. Don't
    claim offline duplicates are impossible.
  - Simplest option: use one gate, or use mobile data, for events under ~500 people.

### Reports

- Sold / paid / admitted per event, per ticket type, per batch.
- Each rep's outstanding cash (replacing chasing ticket books).
- Ticket income joins the event's figures in Fundraising, either as a new
  `ContributionType::TicketSale` or as a separate ticket ledger linked to
  `FundraisingEvent`. To decide: the public sponsor/donor boards must not
  list ticket buyers.

## Where it lives

A new `app/Events` module. The **Event** is at the centre, and tickets are its
first feature. Later the same module gains event planning (tasks, owners,
deadlines), a budget and expenses, and links to sponsors in Fundraising.
Each of these attaches to an Event, so the module is named after the event
rather than after tickets.

## Suggested phases

1. **Phase 1 (next event):** events, ticket types, sales recorded by reps or
   committee, QR ticket page sent by SMS/email, online gate scanner,
   reports. No payment gateway.
2. **Phase 2:** buyers reserve online and pay by bank transfer/LankaQR, upload
   a slip, and the treasurer confirms.
3. **Phase 3:** PayHere card payments, offline scanner mode, Apple/Google
   Wallet passes if wanted.

## Commercial Bank (ComBank) payment gateway

ComBank runs its own Internet Payment Gateway (IPG). It was the first
Sri Lankan bank to offer Mastercard Payment Gateway Services (MPGS), in 2007.
Daraz, Keells, Ceylinco Life, ICBT and others use it.

**What it offers**
- Accepts Visa, Mastercard and UnionPay, with JCB and the national card scheme planned. ComBank
  also lists LankaQR and other non-card methods.
- 3-D Secure, PCI-DSS compliance, and card tokenisation, so card numbers never
  touch our server.
- Dynamic Currency Conversion (launched around the end of 2025). Past pupils
  abroad would see the charge in their own currency. This is useful for an alumni
  association with members overseas.

**How we would integrate (MPGS Hosted Checkout)**
1. Our server creates a checkout session through the gateway's REST API,
   giving the order id and amount.
2. The buyer is sent to the gateway's hosted payment page, or it opens over our
   page with Mastercard's `checkout.js`. Only our name and logo can be
   customised.
3. The gateway returns the buyer to our site, and our server retrieves the order
   from the API (or receives a webhook) to confirm it was paid before issuing tickets.
   Don't trust the browser redirect alone.

The steps are the same for any MPGS bank (BOC uses MPGS too), so a
`PaymentGateway` contract with an `MpgsGateway` adapter keeps the bank
replaceable.

**Requirements and cost (confirm with the bank; the published figures are secondary or old)**

| | ComBank IPG | PayHere |
|---|---|---|
| Account | Settlement into a ComBank current account | Any local bank |
| Who can apply | A registered entity. The merchant form asks for registration documents, KYC on the principals and a board resolution | Individuals and businesses; quick online sign-up |
| Setup fee | About LKR 10,000 (comparison site) | None |
| Per transaction | About 2.5–3.0% on local cards (undated comparison); 4% in 2019 | 3.30% Lite; 1.99% HelaPay |
| Website | HTTPS, plus published terms, refund and privacy pages (usual bank checklist) | Same |
| Setup time | Reported as about 2 days once approved (2019) | Days |

**Decision: deferred.** The gateway will be chosen later. Ticketing is built
so that it doesn't depend on that choice: phases 1–2 need no gateway, and
phase 3 adds one adapter behind a `PaymentGateway` contract.

**To ask ComBank's merchant team:** the current tariff (setup fee, monthly fee, %
per card type, refund fees); whether the association qualifies, and with which
documents; the settlement period; whether LankaQR is available on the IPG;
the sandbox (test) credentials; and the MPGS API version and regional host.

## Questions for the committee

- How many tickets does a typical event sell, and how many entrances does the venue have?
- Do members get a different price from non-members and guests?
- Who may sell tickets: batch reps, any committee member, or only the treasurer?
- Is the cost of SMS delivery acceptable, or are email and WhatsApp links enough?
- Should ticket income count towards the fundraising totals shown on the website?
- Refund policy: can tickets be refunded, transferred to someone else, or neither?

## Sources

- PayHere fees: https://www.payhere.lk/fees, https://support.payhere.lk/limits-and-fees
- PickMe QR ticketing: https://www.ft.lk/business/PickMe-expands-into-entertainment-and-lifestyle-Launches-QR-ticketing-for-events/34-781486
- Dialog EventTags: https://ft.lk/entertainment-art/Dialog-unveils-EventTags-feature-packed-digital-event-management-app/10405-689582
- Local platform commission estimate (unverified blog): https://adsqr.pages.dev/blog/event-ticketing-guide-sri-lanka
- ComBank IPG merchant form: https://www.combank.lk/downloads/file/64/merchant-information-form-internet-payment-gateway
- ComBank MPGS tokenisation: https://ft.lk/financial-services/Combank-first-to-provide-tokenised-Mastercard-Payment-Gateway-Services-in-SL/42-657340
- ComBank DCC: https://www.ft.lk/financial-services/ComBank-Mastercard-launch-Lanka-s-first-Dynamic-Currency-Conversion-for-online-payments/42-786314
- ComBank IPG fees and requirements (secondary): https://paymentgateways.org/country/sri-lanka, https://www.independent.lk/sri-lankan-internet-payment-gateways-2019/
- MPGS Hosted Checkout: https://ap-gateway.mastercard.com/api/documentation/integrationGuidelines/hostedCheckout/integrationModelHostedCheckout.html
- Offline check-in and duplicates: https://docs.pretix.eu/en/latest/user/events/ticket_secrets.html,
  https://dev.to/animesh_gupta_705a19fc6f8/designing-event-qr-check-in-that-works-when-the-venues-wi-fi-doesnt-i1l
