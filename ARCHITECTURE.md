# Architecture

The PPA platform is a Laravel 12 + Inertia 2 + React 19 app organised **by
feature**. Each feature is a module under `app/`, and inside a module code is
split by **layer**: what the association's records are (Entities), what
people can do with them (UseCases), and how the outside world reaches them
(IO). Every page action is one use case.

The layout follows `it-qube/boss/boss-api` (see [ADR 0002](docs/adr/0002-feature-modules.md)).

## Modules

| Module | What it owns |
|---|---|
| `Foundation` | Shared kernel: base controller, `HandleInertiaRequests`, the app service provider (all bindings, the morph map), `Money`, `ImageStore`, `ClientAwareException`, base `TestCase`, the shared Behat steps, `db:import-sqlite` |
| `IAM` | Logins (`User`), roles, sign-in and password reset, settings (profile, password, photo), the admin-portal middleware, the `user:*` commands |
| `Membership` | Members and applicants, membership numbers and batches, plans and fees, fee payments, claiming a register record, the register import, and `BatchAccess` (the batch tenancy rule) |
| `Fundraising` | Supporters (sponsors and donors), fundraising events, the contribution ledger, the public sponsor and donor boards, the old-list import |
| `Website` | The public pages and the content editor: content types and their fields, `ContentEntry`, `SiteContent`, share previews, `content:import` |
| `Reporting` | The dashboard (read-only figures by role) |

Modules may use each other's entities (a supporter can be a member) and use
cases where one page really shows another module's figures (My membership
shows the member's giving; the home page shows the giving totals).

## Inside a module

```
app/<Module>/
├── Entities/          Eloquent models (the entities), enums, value objects
│   └── Models/
│       └── Factories/ model factories (each model declares newFactory())
├── UseCases/          one *Interactor per action, plus small shared helpers
│   ├── Requests/      input: spatie/laravel-data classes, validation lives here
│   ├── Responses/     output data classes, where a model or array is not enough
│   ├── Contracts/     interfaces for anything outside (notifications, file storage)
│   ├── Concerns/      traits shared by the module's interactors
│   └── Exceptions/    named refusals (extend Foundation ClientAwareException)
├── IO/                adapters
│   ├── Http/Controllers, Http/Middleware
│   ├── Commands/      artisan commands (registered in bootstrap/app.php)
│   └── <Kind>/        implementations of the Contracts (Storage/, Notifications/, Import/)
├── Testing/           fakes of the Contracts and shared test set-ups
│   └── Behat/         the module's own Behat steps ("Given the following members exist:")
└── Tests/             PHPUnit tests (one suite per module in phpunit.xml)
    └── Features/      Behat scenarios in plain language (one suite per module in behat.yml)
```

`deptrac.yaml` enforces the direction inside every module: Entities use only
other entities and the refusals in `UseCases/Exceptions`; UseCases never use
IO; IO may use both.

## How a request flows

```
route (routes/*.php, auth and role middleware)
  -> IO/Http/Controllers/XController@action
       XRequest::validateAndCreate($request->all())   bad input: errors on the form
  -> UseCases/DoSomethingInteractor::execute($user, ..., $xRequest)
       role and batch checks, business rules, Eloquent
       throws XException::reason()                     rendered once in bootstrap/app.php
  -> returns a model, an array of props or nothing
  -> Inertia::render('page', props)  or  back()->with('success', '...')
```

- **Controllers** only build the request, call one interactor and render the
  page or redirect with a flash message.
- **Interactors** never see `Illuminate\Http\Request`. The acting `User`
  comes first, then route ids, then the request data class.
- **Refusals** are exceptions with named constructors
  (`MembershipException::notYourBatch()`). A 422 becomes a form error on the
  page the person came from (`form` unless a field is named), so what they
  typed is kept; 403 and 404 are error pages.
- **Batch tenancy** is one rule, `Membership\UseCases\BatchAccess`: the
  secretary and super admins see every batch, a batch representative only
  their own, whatever batch they ask for.

## Decisions worth knowing

- **Eloquent models are the entities.** There are no separate domain objects,
  mappers or one-repository-per-model. A contract is added only where a fake
  is needed or the thing is outside the app (`Notifier`, `ImageStore`).
- **Rules that must hold however a record is written stay on the model**:
  a member's NIC is stored encrypted with a lookup hash and their batch key
  follows their O/L and A/L years; fee payments are append-only; a
  contribution is never edited or deleted, only voided once with a reason;
  only an individual supporter can be linked to a member.
- **Membership numbers continue from the highest issued** (`Member::nextNumber()`,
  under a lock), so imported register members keep theirs.
- **Read pages return their props.** The dashboard, the supporter accounts and
  the public boards are read models; their interactors return the arrays the
  React pages expect.
- **Polymorphic owners use aliases** (`user`, `member`, `supporter`...), not
  class names, so models can move without breaking stored rows. The migration
  `use_morph_aliases_in_polymorphic_columns` rewrote existing rows, and
  `db:import-sqlite` translates class names in older files.
- **The UI contract is unchanged.** URLs, route names, Inertia page names,
  props and flash messages stayed the same through the restructuring; the
  tests and Behat scenarios were green after every step.

## Working on it

- New page action: write the test in `app/<Module>/Tests` (and a scenario if
  it is a business rule), then a `Requests/` data class, an `*Interactor`, a
  thin controller action and the route.
- New outside service: a contract in `UseCases/Contracts`, an adapter in
  `IO/<Kind>`, a binding in `Foundation/IO/Providers/AppServiceProvider::$singletons`,
  and a fake in `Testing/`.
- New module: add its `Tests` folder to `phpunit.xml`, a suite to `behat.yml`,
  and its `IO/Commands` folder to `withCommands()` in `bootstrap/app.php` if it
  has commands.
- Run `php artisan test`, `composer behat`, `vendor/bin/deptrac analyse` and `vendor/bin/pint`.

## Behat scenarios

`app/<Module>/Tests/Features/*.feature` describe the rules the way the
committee would: who may approve whom, what a fee is, what the public pages
show. They drive the real app in-process (routes, middleware, Inertia
responses), signed in as real users, on a fresh in-memory SQLite database per
scenario.

- Behat is installed in `tools/behat` with its own `vendor/`, so it never
  changes the app's production packages. Install it once with
  `composer --working-dir=tools/behat install`.
- Run all with `composer behat`, one module with `composer behat -- --suite=membership`,
  one file or line with `composer behat -- app/Membership/Tests/Features/approving.feature:12`.
- Shared steps (visits, forms, page props, flash messages, form errors,
  database rows, time, `{remembered}` values) are in
  `Foundation/Testing/Behat/PageContext`. A module's set-up steps are in its
  own `Testing/Behat/<Module>Context`, extending `ModuleContext`.
- A form step goes back to the page the person was on, so open the page first
  (`And I am on "/admin/applicants"`): refusals come back as form errors there.
- `Then print the page` shows the Inertia page while writing a scenario.
- The harness refuses to start unless the database is in-memory SQLite.
