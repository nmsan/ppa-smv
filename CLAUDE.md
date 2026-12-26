# PPA platform: guide for AI assistants

Members' platform and public website for the Past Pupils' Association of
Senanayake Central College, Madampe. Laravel 12 / PHP 8.4+, Inertia 2,
React 19 + TypeScript in `resources/js`. Read `ARCHITECTURE.md` first.

## Commands

- Tests: `php artisan test` (SQLite in memory). One module: `php artisan test --testsuite=Membership`
- Behat (business scenarios): `composer behat`. One module: `composer behat -- --suite=fundraising`.
  First time: `composer --working-dir=tools/behat install`
- Browser tests (Playwright, `e2e/`): `npm run e2e`. Debug: `npm run e2e:ui`.
  First time: `npx playwright install chromium`. They reset and seed their own
  `database/e2e.sqlite` and serve the app on port 8765; they never touch
  `database.sqlite`. They build the frontend first (skip with `E2E_SKIP_BUILD=1`),
  and a test fails on any console error.
- Architecture rules: `vendor/bin/deptrac analyse`
- Style: `vendor/bin/pint` (Laravel preset). Check only: `vendor/bin/pint --test`
- Frontend: `npm run build`, `npm run lint`, `npm run format:check`
- Routes: `php artisan route:list`

## Structure

Code is organised by feature module: `app/<Module>/{Entities,UseCases,IO,Testing,Tests}`.
Modules: Foundation, IAM, Membership, Fundraising, Website, Reporting. Keep to
this structure; don't add new top-level folders under `app/` without agreeing
it first.

## Rules

- **Test first.** For a bug, write the failing test before the fix. For a
  change to existing behaviour, pin the current behaviour with a test before
  refactoring. Tests live in `app/<Module>/Tests`, extend
  `App\Foundation\Testing\TestCase`, use `#[Test]` and are named
  `when_<condition>_then_<outcome>`.
- **Business rules get a Behat scenario.** A new or changed rule goes in
  `app/<Module>/Tests/Features/*.feature`, in the committee's words, next to
  the PHPUnit test.
- **The UI contract is fixed.** URLs, route names, Inertia page names, props
  and flash messages must not change unless the task says so. The React pages
  read them.
- **One use case per action**: `final readonly class <Verb><Noun>Interactor`
  with one `execute(...)` method. The acting `User` comes first, then route
  ids, then a request data class. Interactors never take `Illuminate\Http\Request`.
- **Inputs** are `spatie/laravel-data` classes in `UseCases/Requests`, with
  `#[MapInputName(SnakeCaseMapper::class)]`, validation in `rules()` (keyed by
  the snake_case input name), messages in `messages()` and tidying in
  `prepareForPipeline()`. Controllers call `XRequest::validateAndCreate($request->all())`.
- **Refusals** are named constructors on a module exception extending
  `Foundation\UseCases\Exceptions\ClientAwareException`. Don't build error
  responses in controllers; `abort()` only for a page the controller itself cannot find.
- **Batch tenancy** goes through `Membership\UseCases\BatchAccess`. Never
  re-implement "a batch representative sees only their batch".
- **Outside services** (email/SMS, file storage, payment gateways) sit behind
  a contract in `UseCases/Contracts`, bound in
  `Foundation/IO/Providers/AppServiceProvider::$singletons`, with a fake in `Testing/`.
- **Personal data**: NICs are stored encrypted and searched by `nic_hash`;
  never send a NIC to a page or a log. Changes to members, money and content
  are recorded by spatie/activitylog on the models.
- `declare(strict_types=1);` in every PHP file; typed properties, parameters
  and return types; constructor promotion.
- Use `Model::query()`; avoid raw `DB::` unless it is a deliberate bulk,
  aggregate or locking operation (`Member::nextNumber()`).
- Comments explain *why* (a business rule, a race, a past bug), not what.

## Things that look odd but are deliberate

- A member's `batch_key` is their A/L year, or O/L year + 3 when they left
  after O/L (`Batch::key()`).
- Membership numbers continue from the highest issued, so the imported
  register keeps its M-numbers; `M-2`, `m2` and `2` all mean M-002.
- A failed claim of a register record gives the same answer whatever was
  wrong, so numbers cannot be guessed.
- Morph columns store aliases (`member`, not a class name); see `AppServiceProvider::MORPH_MAP`.
- Rules that must hold on every write stay on the model (NIC hash, batch key,
  append-only fee payments, contributions only voided, never edited).
- Behat lives in `tools/behat` with its own vendor folder on purpose.
