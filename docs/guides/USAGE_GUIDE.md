# Usage Guide

This guide shows how to use `maatify/php-event-logging` in a host application. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) defines the exact contract, including every limit, filter and exception.

## Is this package a good fit?

Use it when a PHP application needs to store events in MySQL, keep different kinds of events apart, and read them back for administrators, exports or investigations.

It does not provide screens, routes, permissions or a general-purpose logger. The host builds these on top of the package.

You need:

- PHP `^8.4` with `ext-json`, `ext-mbstring`, `ext-pdo` and `ext-pdo_mysql`;
- a MySQL database, version 8.0 or later, and a `PDO` connection that uses `utf8mb4` and [strict SQL mode](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#12-database-schema);
- a clock that implements `Maatify\SharedCommon\Contracts\ClockInterface`. `Maatify\SharedCommon\Infrastructure\SystemClock` is ready to use;
- optionally, a PSR-3 logger that receives recording problems.

## The main calls

| Call | You pass | You get | Boundary |
|---|---|---|---|
| `record()` or `recordCommand()` of a recorder | The values of one event, or a command object | Nothing. The event is stored | AuthoritativeAudit throws when it rejects the event or cannot store it. The other five domains never throw, except for an argument of the wrong type |
| `paginate()` of a reader | A request with filters, page and order | One page of events with totals | Throws when the database fails or a stored event is invalid |
| `find()` of a reader, for large amounts of events | A query with filters, a limit and the position of the last event | A list of events, newest first | Throws when the database fails or a stored event is invalid |
| `read()` of a reader, for large amounts of events | Optionally a cursor and a limit | Events one by one, oldest first | Throws while you iterate |
| `summarize()` and `trend()` of a reader | A request with filters and a range of dates | Counts of events | Throws when the arguments are not valid or the database fails |
| `archive()`, `deleteArchived()` and `deleteWithoutArchiving()` of an audit trail or behavior trace archiver, regularly | An age in days and optionally a limit | The number of moved or deleted events, and whether more are left | Throws when the database fails. Deleted events cannot be restored |
| `run()` of the outbox worker, regularly | Optionally a limit | The numbers of copied, failed and waiting events | Throws when a database cannot be reached |

## Capabilities

| I want to | Walkthrough | Example |
|---|---|---|
| Install the package and create the tables | [Install](#install) | [00-bootstrap.php](../../examples/00-bootstrap.php) |
| Get the recorders | [Create the recorders](#create-the-recorders) | [01-factory-provider.php](../../examples/01-factory-provider.php) |
| Wire one domain myself | [Create the recorders](#create-the-recorders) | [02-manual-wiring.php](../../examples/02-manual-wiring.php) |
| Use a dependency injection container | [Use a container](#use-a-container) | [14-di-bindings.php](../../examples/14-di-bindings.php) |
| Record a security or governance change | [Record an authoritative audit event](#record-an-authoritative-audit-event) | [03-authoritative-audit-record.php](../../examples/03-authoritative-audit-record.php) |
| Make authoritative audit events readable | [Make authoritative audit events readable](#make-authoritative-audit-events-readable) | [16-outbox-worker.php](../../examples/16-outbox-worker.php) |
| Record who accessed which data | [Record in the other domains](#record-in-the-other-domains) | [04-audit-trail-record.php](../../examples/04-audit-trail-record.php) |
| Record a security signal | [Record in the other domains](#record-in-the-other-domains) | [05-security-signal-record.php](../../examples/05-security-signal-record.php) |
| Record an operational change | [Record in the other domains](#record-in-the-other-domains) | [06-behavior-trace-record.php](../../examples/06-behavior-trace-record.php) |
| Record a technical condition | [Record in the other domains](#record-in-the-other-domains) | [07-diagnostics-telemetry-record.php](../../examples/07-diagnostics-telemetry-record.php) |
| Record the state of a delivery | [Record in the other domains](#record-in-the-other-domains) | [08-delivery-operation-record.php](../../examples/08-delivery-operation-record.php) |
| Give the data of a request once | [Give the request data once](#give-the-request-data-once) | [15-request-context.php](../../examples/15-request-context.php) |
| Remove secrets from a URL that I log | [Record in the other domains](#record-in-the-other-domains) | [04-audit-trail-record.php](../../examples/04-audit-trail-record.php) |
| Notice events that were not stored | [Notice lost events](#notice-lost-events) | [13-psr-fallback-logger.php](../../examples/13-psr-fallback-logger.php) |
| Get the readers | [Get the readers](#get-the-readers) | [09-admin-read-audit-trail.php](../../examples/09-admin-read-audit-trail.php) |
| Show or search events on a screen | [Read pages](#read-pages) | [09-admin-read-audit-trail.php](../../examples/09-admin-read-audit-trail.php), [10-admin-read-authoritative-audit.php](../../examples/10-admin-read-authoritative-audit.php) |
| Show counts and charts on a dashboard | [Count events for reports](#count-events-for-reports) | [17-audit-trail-report.php](../../examples/17-audit-trail-report.php) |
| Export or migrate large amounts of events | [Read by cursor](#read-by-cursor) | [11-cursor-pagination.php](../../examples/11-cursor-pagination.php) |
| Archive or delete old events | [Archive and delete old events](#archive-and-delete-old-events) | [18-archive.php](../../examples/18-archive.php) |
| Change the rules of a domain | [Use your own policy](#use-your-own-policy) | [12-custom-policy.php](../../examples/12-custom-policy.php) |

## Install

No version has been released yet, so `composer require maatify/php-event-logging` finds only development branches. To try the package, use its repository:

```bash
git clone https://github.com/Maatify/php-event-logging.git
cd php-event-logging
composer install
```

Then create the tables. Apply the files of the domains you use from [`schema/`](../../schema/README.md) with your own migration tool. In an installed copy they are in `vendor/maatify/php-event-logging/schema/`.

To run the examples, create an empty MySQL database, apply every file in `schema/` to it, and set `DB_DSN`, `DB_USER` and `DB_PASSWORD`.

## Create the recorders

A recorder stores the events of one domain. The provider gives you all six:

```php
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;
use Maatify\SharedCommon\Infrastructure\SystemClock;

$provider = EventLoggingProviderFactory::createDefault(
    $pdo,
    new SystemClock(new DateTimeZone('UTC')),
    $psrLogger, // Optional. AuthoritativeAudit never uses it.
);

$auditTrail = $provider->auditTrail();
```

If you need only one domain, or your own policy, use that domain's factory, such as `AuditTrailFactory::create($pdo, $clock, $psrLogger, $policy)`. You can also construct the recorder and its storage class yourself, as example 02 does.

**Boundary:** The package does not open, configure or close the connection.

### Use a container

`EventLoggingBindings::definitions()` returns one plain closure per service. Each closure receives the container and asks it for what that service needs. This example uses PHP-DI:

```php
use DI\ContainerBuilder;
use Maatify\EventLogging\Adapter\EventLoggingBindings;
use Maatify\EventLogging\AuditTrail\Service\AuditTrailRecorder;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\SharedCommon\Infrastructure\SystemClock;

$builder = new ContainerBuilder();
$builder->addDefinitions([
    PDO::class => static fn(): PDO => $pdo,
    ClockInterface::class => static fn(): ClockInterface => new SystemClock(new DateTimeZone('UTC')),
    ...EventLoggingBindings::definitions(),
]);

$auditTrail = $builder->build()->get(AuditTrailRecorder::class);
```

Add a definition for `Psr\Log\LoggerInterface` to receive recording problems.

This example needs `php-di/php-di`, which the package only suggests. Install it in your application if you use it.

**Boundary:** The container must pass itself, or another object with a `get()` method, to each closure. A container that calls factories in another way needs an adapter. If the logger is optional in your container, it also needs a `has()` method. The definitions cover both providers, the recorders, the readers, the outbox worker, the audit trail and behavior trace archivers and the interfaces for reading. All of them use the one `PDO` of the container. To use your own implementation of one of these interfaces, define it after `...EventLoggingBindings::definitions()`, so that it replaces the entry of the package. The reader and the reading provider then use it. To read from another connection, build the readers with `EventLoggingProviderFactory::createReader()` yourself.

## Choose the domain

| The event tells you | Domain |
|---|---|
| Who changed security or governance settings, such as a role assignment | AuthoritativeAudit |
| Who viewed, searched or exported which data | AuditTrail |
| That activity was suspicious or denied | SecuritySignals |
| Who created, updated or deleted something in daily operations | BehaviorTrace |
| That something technical happened, such as an error or a slow query | DiagnosticsTelemetry |
| Which state a notification, job or webhook reached | DeliveryOperations |

Record each event in one domain. The [domain rules](../architecture/LOGGING_DOMAIN_RULES.md) help with difficult cases.

Never pass passwords, tokens, one-time codes, session IDs or other secrets. The package recognizes them only by the name of an array key, so a secret in a text value is stored as it is.

## Record an authoritative audit event

Record the event in the same transaction as the change, on the same connection:

```php
$pdo->beginTransaction();

try {
    // ... change the role ...

    $provider->authoritativeAudit()->record(
        action: 'role.assign',
        riskLevel: 'HIGH', // LOW, MEDIUM, HIGH or CRITICAL
        actorType: 'admin',
        actorId: 123,
        targetType: 'user',
        targetId: 456,
        payload: ['role' => 'editor', 'reason' => 'Ticket 102'],
        correlationId: $correlationId,
    );

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();

    throw $e;
}
```

**Result:** The change and its audit event are both stored, or neither is.

**Boundary:** Every failure throws. Do not catch it and continue, because the change would then have no audit event.

The event is stored in an outbox table. You can read it after the outbox worker has run.

## Make authoritative audit events readable

The outbox worker copies events from the outbox to the log table, which the reader uses. Run it regularly, such as every minute from cron:

```php
use Maatify\EventLogging\AuthoritativeAudit\Factory\AuthoritativeAuditFactory;

$worker = AuthoritativeAuditFactory::createOutboxWorker($pdo, $clock);
$result = $worker->run(limit: 500);

if ($result->status->setAside > 0 || ($result->status->oldestPendingSeconds ?? 0) > 300) {
    // ... alert your operators ...
}
```

**Result:** The events are in the log, and `$result` tells you how many were copied, failed and still wait. If more events wait than the limit allows, the next run continues.

An event that cannot be copied is tried again later and does not stop the others. After 10 failed attempts it is set aside. Its row in `maa_event_logging_authoritative_audit_pending` shows the class and codes of the last failure. Fix the cause, and call `$worker->retrySetAside()`. If the row says `The outbox has no row for the event.`, follow the [maintenance steps](../architecture/AUTHORITATIVE_AUDIT_PIPELINE.md#maintenance) instead.

**Boundary:** Do not call `run()` or `retrySetAside()` inside a transaction. A worker that does not run cannot raise an alert, so check `$worker->status()` from somewhere else, such as your health check.

If the log is in another database, pass its connection as `logPdo:` and create the reader with the same connection. The container definition uses one connection and 10 attempts, so use the factory for other settings. The [pipeline document](../architecture/AUTHORITATIVE_AUDIT_PIPELINE.md) explains the tables and how to rebuild the log.

## Record in the other domains

The other five recorders work alike. This example records that an administrator viewed a customer:

```php
$provider->auditTrail()->record(
    eventKey: 'customer.view',
    actorType: 'admin',
    actorId: 123,
    entityType: 'customer',
    entityId: 456,
    metadata: ['section' => 'billing'],
);
```

An ID can be an integer or text, such as a UUID. It is stored and returned as text, and letter case counts, so always write an ID in the same form. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#host-identifiers) has the exact rules.

Each domain has its own arguments, which examples 04 to 08 show. They follow [one order](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#argument-order). Name the arguments, as here, because several of them have the same type. `recordCommand()` accepts the same data as a command object. A command validates its data when you create it, so creating an invalid command throws, but `record()` does not.

**Result:** One event is stored with a generated event ID and the time of the clock.

**Boundary:** These recorders never throw. If the event cannot be stored, your request continues without it. The one exception is PHP's own `TypeError`, for an argument of the wrong type, such as an array for an ID.

If you log a URL yourself, such as in metadata, log only its path, and pass it through `UrlSanitizer::sanitizePath()` first. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#url-and-metadata-sanitizers) describes what it can recognize.

### Give the request data once

Events can also store the correlation ID, request ID, route, IP address and user agent. AuditTrail also stores the referrer, and DeliveryOperations stores only the two IDs. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#request-context) lists the values of each domain. Instead of repeating them, create a provider for the request:

```php
use Maatify\EventLogging\Common\RequestContext;

$logging = $provider->withRequestContext(new RequestContext(
    correlationId: $correlationId,
    requestId: $requestId,
    routeName: 'customers.show',
    ipAddress: $clientIp,
    userAgent: $userAgent,
));

$logging->auditTrail()->record(
    eventKey: 'customer.view',
    actorType: 'admin',
    actorId: 123,
    entityType: 'customer',
    entityId: 456,
);
```

**Result:** The event has the request data. A value that you pass to `record()` yourself replaces the shared one for that event. `$provider` does not change, so create a new `$logging` for each request, also when one process serves many.

If your container gives you a recorder, call `withRequestContext()` on the recorder.

**Boundary:** AuthoritativeAudit does not use the shared data, so pass its `correlationId` with each event. For an event without the data, use `$provider`.

### Notice lost events

Pass a PSR-3 logger when you create the provider or the recorder. It receives an error for each event that was not stored, and a warning when metadata was replaced, a SecuritySignals severity was blank or a DiagnosticsTelemetry duration was out of range. Without a logger, you cannot tell that an event was lost.

A report names the class and codes of the failure, such as the SQLSTATE and the MySQL error number, and never its message. If `record()` rejected the event, the report has a `reason`, such as a blank event key. It also carries the request and correlation ID of the event, when it has them. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#7-failure-behavior) lists the context keys.

## Get the readers

A reader returns the stored events of one domain. The reading provider needs only a connection and gives you all six:

```php
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

$events = EventLoggingProviderFactory::createReader($pdo);

$auditTrail = $events->auditTrail();
```

If you need only one domain, use its factory, such as `AuditTrailFactory::createReader($pdo)`. Every reader has these three methods:

- `paginate()` for screens and searches. Start here.
- `find()` and `read()` for [large amounts of events](#read-by-cursor), such as an export.

The readers also [count events for reports](#count-events-for-reports).

**Boundary:** Code that only records needs no reader. The connection can differ from the one that records. A read replica can be a moment behind, so an event that you have just recorded may be missing there. AuthoritativeAudit returns or counts an event only after the [outbox worker](#make-authoritative-audit-events-readable) has copied it.

## Read pages

Use `paginate()` for a screen with filters, page numbers and totals:

```php
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryInvalidArgumentException;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

$events = EventLoggingProviderFactory::createReader($pdo);

try {
    $request = new AuditTrailAdminQueryRequestDTO(
        actorType: 'admin',
        actorId: 123,
        after: new DateTimeImmutable('-7 days'),
        page: $requestedPage, // An integer, numeric text or null
        perPage: 20,
    );
} catch (AuditTrailAdminQueryInvalidArgumentException $e) {
    // Tell the user that the filters are not valid.
    throw $e;
}

$page = $events->auditTrail()->paginate($request);
```

**Result:** `$page->items` holds the events, newest first. `$page->filtered`, `$page->totalPages`, `$page->hasNext` and `$page->hasPrevious` describe the pages. The result can be passed to `json_encode()`.

**Boundary:** Check the user's permissions before you query. Reads throw a storage exception when the database fails. The message contains database details, so do not show it to users.

The other domains follow the same pattern with their own [filters](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#9-admin-query).

## Count events for reports

Use `summarize()` and `trend()` for a dashboard. Both take the request of [`paginate()`](#read-pages) with its filters. The dates are required, and the page and order are ignored:

```php
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\Common\Enum\TrendIntervalEnum;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

$auditTrail = EventLoggingProviderFactory::createReader($pdo)->auditTrail();
$zone = new DateTimeZone('Africa/Cairo');

$request = new AuditTrailAdminQueryRequestDTO(
    entityType: 'customer',
    after: new DateTimeImmutable('today -29 days', $zone),
    before: new DateTimeImmutable('now', $zone),
);

$summary = $auditTrail->summarize($request, top: 5);
$days = $auditTrail->trend($request, TrendIntervalEnum::DAY, $zone);
```

**Result:** `$summary->events` and `$summary->actors` are totals. `$summary->topEventKeys`, `$summary->topActors` and `$summary->topEntityTypes` start with the highest count. `$days` has one entry for each of the 30 days, with its `start` and its number of `events`, which can be 0. All of them can be passed to `json_encode()`. The readers of the other domains work the same way, with [their own lists](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#reports). AuthoritativeAudit has `topActions`, `topRiskLevels`, `topActors` and `topTargetTypes`. SecuritySignals has `topSignalTypes`, `topSeverities`, `topActors` and `topIpAddresses`. BehaviorTrace has `topActions`, `topActors` and `topEntityTypes`. DiagnosticsTelemetry has `topEventKeys`, `topSeverities` and `topRouteNames`, and each of its event keys also has `averageDurationMs` and `longestDurationMs`. DeliveryOperations has `topStatuses`, `topChannelStatuses`, `topProviderStatuses` and `topErrorCodes`. Events without an IP address, an entity type, a route name or an error code are counted under a `value` of null, and events without a provider under a `provider` of null.

**Boundary:** DeliveryOperations counts events and not messages, because one message has an event for each status that you record. A report reads every event that matches, so a long range on a large table takes time. Offer your users ranges that your database can answer quickly. The first and last period contain only the events inside the range. `before` is inclusive: midnight of the next day as `before` adds a period for that day.

## Read by cursor

You need this only for large amounts of events, such as an export or a migration, where counting the events and skipping to a page would be slow. For everything else, [read pages](#read-pages).

`find()` returns one batch at a time. Pass the time and ID of the last event to continue after it:

```php
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

$events = EventLoggingProviderFactory::createReader($pdo);
$last = null;

do {
    $batch = $events->auditTrail()->find(new AuditTrailQueryDTO(
        entityType: 'customer',
        cursorOccurredAt: $last?->occurredAt,
        cursorId: $last?->id,
        limit: 500,
    ));

    foreach ($batch as $event) {
        // ... export the event ...
        $last = $event;
    }
} while (count($batch) === 500);
```

**Result:** The matching events, newest first. If the stored events do not change while you read, each one is returned once.

`read()` starts at the oldest event and moves forward. It has no filters, and it returns at most the number of events that you ask for. You can save the cursor and continue from it later:

```php
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;

$cursor = null; // Or a cursor that you saved.

foreach ($events->behaviorTrace()->read($cursor, limit: 1000) as $event) {
    // ... process the event ...
    $cursor = new BehaviorTraceCursorDTO($event->occurredAt, $event->id);
}
```

**Boundary:** `read()` queries the database while you iterate, so keep the whole loop inside your error handling.

### Read while events are being written

A cursor marks a time, and events do not always become visible in time order. A slow transaction or a server with a slower clock can add an event behind a position that you have already passed. Neither method then returns it, and a saved cursor alone does not tell you.

- **For one consistent export,** run all batches in one `REPEATABLE READ` transaction. You then read the events that were visible at its first read.
- **For repeated runs,** start each run somewhat before the saved cursor and skip the event IDs that you have already processed. Choose an overlap that is longer than your slowest transaction and your clock differences. An event that arrives even later is still missed. In AuthoritativeAudit, the overlap must also cover the delay of the outbox worker, which includes the time between runs and repeated attempts. An event that was set aside can be older than any overlap.
- **Save the cursor after the work is done.** If the job stops in between, it processes some events again, so repeating the work must be harmless.

Do not use cursor reads where every event must be processed exactly once.

## Archive and delete old events

An archive keeps the table of recent events small. Only AuditTrail and BehaviorTrace have one so far. This example is for AuditTrail, and `BehaviorTraceFactory` has the same methods. Create the archive table from its file in the [schema index](../../schema/README.md#canonical-table-names) in the same database, and run the archiver regularly, such as once a day from cron:

```php
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;

$archiver = AuditTrailFactory::createArchiver($pdo, $clock);

do {
    $result = $archiver->archive(olderThanDays: 90);
} while ($result->events > 0 && $result->hasMore);

$archiver->deleteArchived(olderThanDays: 730); // Deletes events permanently
```

To show archived events as well, create the reader with `includeArchive`:

```php
$auditTrail = AuditTrailFactory::createReader($pdo, includeArchive: true);
```

**Result:** Events older than 90 days are in the archive table, and the reader returns and counts the events of both tables as if they were in one. A reader without `includeArchive` sees only the recent ones, and is faster on a large archive.

If you do not need old events at all, call `$archiver->deleteWithoutArchiving(olderThanDays: 90)` instead. It needs no archive table.

**Boundary:** You decide how long events are kept, and your legal duties apply. The package has no default and never deletes an event by itself. Do not call the archiver inside a transaction. When you change a column of one table, change the other as well, or `archive()` throws. Use a reader with `includeArchive` for an export that can run at the same time as the archiver, because an event that is moved during the export disappears from the other reader.

## Use your own policy

A policy decides which actor types and severities a domain records and how large metadata may be, within the [fixed limits](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#metadata-and-secrets). Implement the domain's policy interface and pass it to the domain factory:

```php
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;

$auditTrail = AuditTrailFactory::create($pdo, $clock, $psrLogger, new MyAuditTrailPolicy());
```

An AuthoritativeAudit policy also decides whether a payload is safe. If you replace it, check the whole payload, including nested arrays.

**Boundary:** A policy applies only to recording, and events are returned as they were stored. In BehaviorTrace and DiagnosticsTelemetry, make sure that the policy returns values that fit the columns, because the recorder does not shorten them.
