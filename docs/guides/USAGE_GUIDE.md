# Usage Guide

This guide shows how to use `maatify/php-event-logging` in a host application. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) defines the exact contract, including every limit, filter and exception.

## Is this package a good fit?

Use it when a PHP application needs to store events in MySQL, keep different kinds of events apart, and read them back for administrators, exports or investigations.

It does not provide screens, routes, permissions, reports, archiving or a general-purpose logger. The host builds these on top of the package.

You need:

- PHP `^8.4` with `ext-json`, `ext-mbstring`, `ext-pdo` and `ext-pdo_mysql`;
- a MySQL database, version 8.0 or later, and a `PDO` connection that uses `utf8mb4` and [strict SQL mode](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#12-database-schema);
- a clock that implements `Maatify\SharedCommon\Contracts\ClockInterface`. `Maatify\SharedCommon\Infrastructure\SystemClock` is ready to use;
- optionally, a PSR-3 logger that receives recording problems.

## The main calls

| Call | You pass | You get | Boundary |
|---|---|---|---|
| `record()` or `recordCommand()` of a recorder | The values of one event, or a command object | Nothing. The event is stored | AuthoritativeAudit throws when it rejects the event or cannot store it. The other five domains never throw, except for an argument of the wrong type |
| `paginate()` of an Admin Query | A request with filters, page and order | One page of events with totals | Throws when the database fails or a stored event is invalid |
| `find()` of a cursor query | A query with filters, a limit and the position of the last event | A list of events, newest first | Throws when the database fails or a stored event is invalid |
| `read()` of a cursor query | A cursor or `null`, and a limit | Events one by one, oldest first | Throws while you iterate |

## Capabilities

| I want to | Walkthrough | Example |
|---|---|---|
| Install the package and create the tables | [Install](#install) | [00-bootstrap.php](../../examples/00-bootstrap.php) |
| Get the recorders | [Create the recorders](#create-the-recorders) | [01-factory-provider.php](../../examples/01-factory-provider.php) |
| Wire one domain myself | [Create the recorders](#create-the-recorders) | [02-manual-wiring.php](../../examples/02-manual-wiring.php) |
| Use a dependency injection container | [Use a container](#use-a-container) | [14-di-bindings.php](../../examples/14-di-bindings.php) |
| Record a security or governance change | [Record an authoritative audit event](#record-an-authoritative-audit-event) | [03-authoritative-audit-record.php](../../examples/03-authoritative-audit-record.php) |
| Record who accessed which data | [Record in the other domains](#record-in-the-other-domains) | [04-audit-trail-record.php](../../examples/04-audit-trail-record.php) |
| Record a security signal | [Record in the other domains](#record-in-the-other-domains) | [05-security-signal-record.php](../../examples/05-security-signal-record.php) |
| Record an operational change | [Record in the other domains](#record-in-the-other-domains) | [06-behavior-trace-record.php](../../examples/06-behavior-trace-record.php) |
| Record a technical condition | [Record in the other domains](#record-in-the-other-domains) | [07-diagnostics-telemetry-record.php](../../examples/07-diagnostics-telemetry-record.php) |
| Record the state of a delivery | [Record in the other domains](#record-in-the-other-domains) | [08-delivery-operation-record.php](../../examples/08-delivery-operation-record.php) |
| Give the data of a request once | [Give the request data once](#give-the-request-data-once) | [15-request-context.php](../../examples/15-request-context.php) |
| Remove secrets from a URL that I log | [Record in the other domains](#record-in-the-other-domains) | [04-audit-trail-record.php](../../examples/04-audit-trail-record.php) |
| Notice events that were not stored | [Notice lost events](#notice-lost-events) | [13-psr-fallback-logger.php](../../examples/13-psr-fallback-logger.php) |
| Show events on an administrative screen | [Read pages](#read-pages) | [09-admin-read-audit-trail.php](../../examples/09-admin-read-audit-trail.php), [10-admin-read-authoritative-audit.php](../../examples/10-admin-read-authoritative-audit.php) |
| Read many events in sequence | [Read by cursor](#read-by-cursor) | [11-cursor-pagination.php](../../examples/11-cursor-pagination.php) |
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

**Boundary:** The container must pass itself, or another object with a `get()` method, to each closure. A container that calls factories in another way needs an adapter. If the logger is optional in your container, it also needs a `has()` method. The definitions cover the provider, the recorders and the cursor query interfaces. Bind the Admin Query interfaces that you use to their MySQL classes yourself.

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

The event is stored in the outbox table. The package reads authoritative audit events from the log table, and it does not copy events between the two. If you want to read them through the package, you need your own worker that fills the log. The [pipeline document](../architecture/AUTHORITATIVE_AUDIT_PIPELINE.md) explains the two tables.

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

## Read pages

Use Admin Query for a screen with page numbers and totals:

```php
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Exception\AuditTrailAdminQueryInvalidArgumentException;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailAdminQueryMysqlRepository;

$events = new AuditTrailAdminQueryMysqlRepository($pdo);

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

$page = $events->paginate($request);
```

**Result:** `$page->items` holds the events, newest first. `$page->filtered`, `$page->totalPages`, `$page->hasNext` and `$page->hasPrevious` describe the pages. The result can be passed to `json_encode()`.

**Boundary:** Check the user's permissions before you query. Reads throw a storage exception when the database fails. The message contains database details, so do not show it to users.

The other domains follow the same pattern with their own [filters](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#9-admin-query).

## Read by cursor

Use a cursor to process many events in sequence, such as for an export. Pass the time and ID of the last event to continue after it:

```php
use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailQueryDTO;
use Maatify\EventLogging\AuditTrail\Repository\Mysql\AuditTrailQueryMysqlRepository;

$events = new AuditTrailQueryMysqlRepository($pdo);
$last = null;

do {
    $batch = $events->find(new AuditTrailQueryDTO(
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

`read()` starts at the oldest event and moves forward. It has no filters. You can save the cursor and continue from it later:

```php
use Maatify\EventLogging\BehaviorTrace\Criteria\BehaviorTraceCursorDTO;
use Maatify\EventLogging\BehaviorTrace\Repository\Mysql\BehaviorTraceQueryMysqlRepository;

$cursor = null; // Or a cursor that you saved.

foreach ((new BehaviorTraceQueryMysqlRepository($pdo))->read($cursor, 1000) as $event) {
    // ... process the event ...
    $cursor = new BehaviorTraceCursorDTO($event->occurredAt, $event->id);
}
```

**Boundary:** `read()` queries the database while you iterate, so keep the whole loop inside your error handling.

### Read while events are being written

A cursor marks a time, and events do not always become visible in time order. A slow transaction or a server with a slower clock can add an event behind a position that you have already passed. Neither method then returns it, and a saved cursor alone does not tell you.

- **For one consistent export,** run all batches in one `REPEATABLE READ` transaction. You then read the events that were visible at its first read.
- **For repeated runs,** start each run somewhat before the saved cursor and skip the event IDs that you have already processed. Choose an overlap that is longer than your slowest transaction and your clock differences. An event that arrives even later is still missed.
- **Save the cursor after the work is done.** If the job stops in between, it processes some events again, so repeating the work must be harmless.

Do not use cursor reads where every event must be processed exactly once.

## Use your own policy

A policy decides which actor types and severities a domain records and how large metadata may be, within the [fixed limits](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#metadata-and-secrets). Implement the domain's policy interface and pass it to the domain factory:

```php
use Maatify\EventLogging\AuditTrail\Factory\AuditTrailFactory;

$auditTrail = AuditTrailFactory::create($pdo, $clock, $psrLogger, new MyAuditTrailPolicy());
```

An AuthoritativeAudit policy also decides whether a payload is safe. If you replace it, check the whole payload, including nested arrays.

**Boundary:** A policy applies only to recording, and events are returned as they were stored. In BehaviorTrace and DiagnosticsTelemetry, make sure that the policy returns values that fit the columns, because the recorder does not shorten them.
