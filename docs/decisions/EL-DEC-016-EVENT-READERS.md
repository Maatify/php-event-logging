# EL-DEC-016: One reader for each domain

- **Decision ID:** EL-DEC-016
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Superseded By:** in its last consequence only, by [EL-DEC-018](EL-DEC-018-OUTBOX-WORKER.md)
- **Scope / Concern:** How a host gets the read methods of a domain
- **Canonical Contract / Current Owner:** [Package Reference §5](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#readers)

## Context

A host gets all six recorders from one provider. To read, it had to know and construct 12 classes: one for cursor reads and one for Admin Query in each domain. `EventLoggingBindings` did not cover Admin Query.

## Decision

1. Each domain has a `{Domain}Reader` with `paginate()`, `find()` and `read()`. It implements both reading interfaces of its domain and passes each call to them. In the reader, the cursor of `read()` is optional.
2. `EventReadingProvider` has one typed accessor for each reader. It is separate from `EventLoggingProvider`.
3. `EventLoggingProviderFactory::createReader()` builds it from a `PDO` connection alone, and `{Domain}Factory::createReader()` builds one reader.
4. `EventLoggingBindings` also covers the reading provider, the six readers and the six Admin Query interfaces.
5. The documentation presents `paginate()` as the normal way to read. `find()` and `read()` are for large amounts of events, such as an export.

This is part of the first release, in addition to the scope in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md).

## Rationale

- Code that only records events gets no access to stored events.
- Reading can use another connection than recording, such as one to a read replica.
- Pages are easier to use than a cursor and suit most screens. A cursor stays necessary where counting and skipping rows would be too slow, or where a job continues later.

## Consequences

- The existing interfaces and MySQL classes keep their contracts, and a host can still construct them itself.
- The readers are `final`, unlike the recorders in [EL-DEC-007](EL-DEC-007-EXTENSIBLE-CLASSES.md). A host replaces reading through the interfaces.
- There is still no shared reader and no query across domains.
- The AuthoritativeAudit reader reads the log table, so it returns nothing until the host fills that table.
