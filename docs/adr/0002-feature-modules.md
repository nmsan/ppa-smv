# ADR 0002: Feature modules with use-case interactors

**Status:** accepted · 2026-12-02 · supersedes [ADR 0001](0001-clean-architecture.md)

## Decision

The platform is organised by feature, the same way as `it-qube/boss/boss-api`:

```
app/<Module>/{Entities, UseCases, IO, Testing, Tests}
```

with the modules Foundation, IAM, Membership, Fundraising, Website and Reporting.

- **Entities** are the Eloquent models, enums and value objects. Rules that must
  hold however a record is written live on the model.
- **UseCases** hold one `final readonly <Verb><Noun>Interactor` per action, its
  laravel-data request, the module's refusals (`ClientAwareException`
  subclasses) and contracts for anything outside the app.
- **IO** holds controllers, middleware, artisan commands and the adapters that
  implement the contracts.
- **Tests** are PHPUnit classes per module, plus Behat scenarios for the
  business rules in `Tests/Features`.

Deptrac enforces the direction inside each module: Entities use only entities
and refusals; UseCases never use IO.

## Why

- ADR 0001's layers (Domain, Application, Infrastructure, Http) spread one
  feature over four folders, and every rule needed a domain object, a mapper, a
  repository port and its Eloquent adapter. Most of that code only copied
  fields between shapes.
- Use cases stay the unit of work and stay testable, but against a real
  (in-memory) database, which is how the rules actually run.
- One feature in one folder makes it easier to find, review and hand over, and
  matches the team's other project.
- Behat scenarios state the rules in the committee's words (who may approve
  whom, when a fee is due) and run against the real pages.

## Consequences

- Dropped: the domain objects and mappers, the repository and read-model ports,
  `Actor`/`ActorResolver` (interactors take the `User`), `Clock` and `UnitOfWork`
  (Carbon's test clock and `DB::transaction`), domain events nobody listened
  to, `tests/Fakes`, and Pest.
- Kept as contracts: `Notifier` (email/SMS later) and `ImageStore`.
- Polymorphic columns store aliases instead of class names; the migration
  `2026_12_02_090000_use_morph_aliases_in_polymorphic_columns` must run on
  every existing database.
- Website content, which ADR 0001 left without use cases, now has interactors
  too, so every module reads the same way.
