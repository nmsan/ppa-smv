# Senanayake PPA Platform

Members' platform for the Past Pupils' Association of Senanayake Central College, Madampe.
Laravel 12 · Inertia 2 · React 19 · TypeScript · Tailwind · shadcn/ui.

## Run locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed     # roles, local logins and the website content
php artisan storage:link       # makes uploaded images public
composer run dev               # Laravel + Vite + queue + logs
```

Local logins (seeded, development only): `admin@ppa.test` (super admin) and
`editor@ppa.test` (content editor), password `password`.

## Checks

```bash
php artisan test               # PHPUnit, one suite per module (--testsuite=Membership)
composer behat                 # business scenarios (first: composer --working-dir=tools/behat install)
vendor/bin/deptrac analyse     # architecture rules
vendor/bin/pint                # code style
```

## Deployment

- [Going live](docs/runbooks/go-live.md): set up an Ubuntu server with MySQL and move the
  current data and uploaded images onto it.
- [Backups: setup and restore](docs/runbooks/backups.md): encrypted backup, made by hand, of the
  database, uploaded images and `.env` on the server, and how to restore it.

## Architecture

Feature modules with one use case (interactor) per action, the same way as
boss-api. See [ARCHITECTURE.md](ARCHITECTURE.md) and
[ADR 0002](docs/adr/0002-feature-modules.md); `CLAUDE.md` has the working rules.

```
app/Foundation/      shared kernel: base controller, Inertia props, bindings, Money, test harness
app/IAM/             logins, roles, sign-in, settings
app/Membership/      members, applicants, plans, fees, register import, BatchAccess
app/Fundraising/     supporters, events, the contribution ledger, public boards
app/Website/         public pages, the content editor, site content
app/Reporting/       the dashboard
resources/js/pages/  public/, member/, admin/ React pages (Inertia)
```

Each module has `Entities/` (Eloquent models and value objects), `UseCases/`
(interactors, laravel-data requests, refusals, contracts), `IO/` (controllers,
commands, adapters), `Testing/` (fakes, Behat steps) and `Tests/` (PHPUnit,
and Behat scenarios in `Tests/Features`).

### Reference slice: membership applications

| Step | File |
|---|---|
| Page | `resources/js/pages/member/my-membership.tsx` |
| Route | `routes/member.php` (`POST /my-membership/apply`) |
| Controller | `app/Membership/IO/Http/Controllers/MyMembershipController.php` |
| Validation | `app/Membership/UseCases/Requests/SubmitApplicationRequest.php` |
| Use case | `app/Membership/UseCases/SubmitApplicationInteractor.php` |
| Rules | `app/Membership/Entities/Models/Member.php`, `app/Membership/Entities/Batch.php` |
| Refusals | `app/Membership/UseCases/Exceptions/MembershipException.php` |
| Tests | `app/Membership/Tests/ApplicationFlowTest.php`, `app/Membership/Tests/Features/applying.feature` |

Approval (`ApproveApplicantInteractor`) follows the same path from `/admin/applicants`.
Batch representatives can approve only their own batch (`BatchAccess`); numbers
continue from the highest existing M-number, so imported legacy members keep theirs.

## Public website

Pages live in `resources/js/pages/public/` and share `layouts/public-layout.tsx`.
Their content is stored in the `content_entries` table and read through
`App\Website\UseCases\SiteContent`. The starting content, extracted from the old
senanayakeppa.lk site, is in `resources/content/*.json` and is loaded with
`php artisan content:import` (run by the seeder; it never overwrites edited content).

## Website content editor

`/admin/content`, for the **content-editor** and **super-admin** roles.

- Every editable part of the site is defined once in `app/Website/Entities/ContentTypes.php`:
  its fields, and whether it is a single page or a list (news, projects).
- The React editor (`resources/js/components/admin/content-fields.tsx`) draws the form
  from those fields, including repeating groups (slides, officers, donors, clauses).
- `app/Website/Entities/ContentSchema.php` turns the same fields into server-side validation.
- Images are uploaded to `storage/app/public/content` (run `php artisan storage:link`).
- Every save is recorded in the activity log with who made it.

To make something new editable, add a type or field in `ContentTypes.php`; no new
screens are needed. Local editor login: `editor@ppa.test` / `password`.

| URL | Page |
|---|---|
| `/` | Home: highlights, 80th anniversary, message, join, upcoming event, news, projects |
| `/college/history`, `/college/principals` | Founder and history; all 29 principals |
| `/association/goals`, `/association/office-bearers` | Goals (clause 3); 2026/2027 committee |
| `/membership` | Fees and constitution clause 4 |
| `/projects`, `/projects/sponsors`, `/projects/donors` | Projects, sponsors, donors, bank details |
| `/news`, `/contact` | News and notices; contacts |

## Not built yet

PayHere gateway (`Membership\Entities\PaymentStatus` holds its states),
email/SMS notifiers (`LogNotifier` stands in behind the `Notifier` contract),
Sinhala translations.
