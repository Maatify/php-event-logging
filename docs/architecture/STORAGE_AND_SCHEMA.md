# Storage and Schema

This document owns the design rules for storage. The [schema index](../../schema/README.md) lists the files and tables, and the header of each SQL file records the policies of its tables.

## Database

- MySQL is the only supported storage, in production and in tests. SQLite, MongoDB, Redis and writing to two databases at once are not supported.
- **The minimum MySQL version is not decided.** The tests run on MySQL 8.0.46. Earlier documents named MySQL 5.7 and later, but no test proves that, and nothing shows that the support was withdrawn. This is a pending decision, to be settled before the first release in Phase D of the [release closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md).
- The host creates and configures the `PDO` connection. The package never opens a connection or changes the database structure.

## Tables

- The prefix `maa_event_logging_` is mandatory. It keeps the package's tables apart from the host's.
- Every table belongs to one domain. A domain may have several tables, and AuthoritativeAudit has two. There is no shared or generic event table.
- Fields that a search uses are typed columns. JSON holds only the additional details of an event.
- A domain stores only the context that its schema defines. AuthoritativeAudit, for example, has no request ID.
- Identifiers of actors, targets, entities and subjects have no foreign keys, because the host owns those records.
- Times are stored in UTC with microseconds. Converting them for display belongs to the host.
- Indexes follow the way events are investigated: by actor and time, and by event name and time.

## Reading rows

PDO can return a numeric column as text. A row mapper must accept such a value and convert it safely instead of requiring a PHP integer.

Every read uses one domain's tables. The [cursor design](PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) and the [Admin Query architecture](ADMIN_QUERY_API_ARCHITECTURE.md) own the two ways to read.

[Deferred scope](DEFERRED_SCOPE.md) owns archiving and retention.
