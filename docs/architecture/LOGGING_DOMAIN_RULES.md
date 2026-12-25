# Logging Domain Rules

This document owns two things: how to choose the domain of an event, and what a host may put in an event. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) owns what the package does with it.

## One event, one domain

Every event belongs to exactly one of the six domains, by its **primary intent**: the main question that the event must answer later.

- Do not record the same intent in two domains.
- When one action has two intents, record two separate events, each in its own domain. Do not hide the second intent in metadata.
- There are exactly six domains. Adding, removing or redefining one needs an Owner decision.

| Action | Domain |
|---|---|
| A role or permission is assigned or revoked | AuthoritativeAudit |
| An administrator is created | Two events: AuthoritativeAudit for the new authority, BehaviorTrace for the operational change |
| An administrator opens a customer profile | AuditTrail |
| A customer report is exported | AuditTrail |
| A login fails, or access is denied | SecuritySignals |
| A customer record is edited | BehaviorTrace, or AuthoritativeAudit when the change is critical for governance |
| A request takes 3.2 seconds | DiagnosticsTelemetry |
| An email fails after several attempts | DeliveryOperations |

## The domains

### AuthoritativeAudit

**Question:** What changed security, governance or compliance?

**Use it for:** creating or deleting privileged accounts; assigning roles and permissions; changing system ownership; changing password, step-up or lockout policy; rotating keys; and ending all sessions of an account when policy requires it.

**Do not use it for:** failed logins, denied access, technical errors or routine edits.

It is the only domain whose record is authoritative, and the only one that fails closed. The [pipeline document](AUTHORITATIVE_AUDIT_PIPELINE.md) explains why.

### AuditTrail

**Question:** Who saw which data, and when?

**Use it for:** views, searches, exports, downloads and navigation that expose data. It is the only domain for reads. Record the subject as well when the data belongs to a person.

**Do not use it for:** any change of state.

### SecuritySignals

**Question:** Was there a suspicious or denied action?

**Use it for:** failed, blocked or throttled logins; denied permissions; session anomalies; failed step-up checks; recovery actions blocked by policy; and suspicious use of tokens.

**Do not use it for:** successful changes of security settings, which belong to AuthoritativeAudit.

A signal is an observation. It must not block an action, and the host must not make a decision depend on whether it was stored.

Signals must not be transactional. The host must record them outside the transaction of its business work, because a rollback would remove the signal as well. The package does not enforce this: the writer uses the connection it was given, together with any transaction that is open on it.

Every signal has a severity. It expresses risk, not authority:

| Severity | Meaning |
|---|---|
| `INFO` | Informational |
| `WARNING` | Suspicious behavior |
| `ERROR` | A security-relevant failure |
| `CRITICAL` | A high-risk incident |

The host can use other severities as text. They are recorded as given, in upper case.

### BehaviorTrace

**Question:** Who changed what in daily operations?

**Use it for:** successful changes that are not critical for governance, such as creating, editing, deleting, approving or rejecting a record, or changing an ordinary setting. Older documents call this domain Operational Activity.

**Do not use it for:** reads, failures, or events that seem to fit nowhere else. It is not a general-purpose logger.

### DiagnosticsTelemetry

**Question:** What happened technically?

**Use it for:** durations, slow queries, cache results, counters and summaries of errors.

**Do not use it for:** business events, changes of security settings, or tracking who accessed data.

These events must not contain personal data in names, metadata or error summaries. Where a person matters to the diagnosis, use an ID or a hash. The package does not detect personal data, so the host must keep to this rule.

### DeliveryOperations

**Question:** What happened to this message, job or webhook?

**Use it for:** each state that asynchronous work reaches, with the attempt number and the provider's message ID or error code.

**Do not use it for:** the business change that started the work.

Provider information must be safe to store: message IDs and cleaned error codes or messages, never a raw response.

## Names

Name events with stable keys, not free text, because searches depend on them.

| Domain | Fields | Example |
|---|---|---|
| AuthoritativeAudit | `action` | `role.assign` |
| AuditTrail | `eventKey` | `customer.view` |
| SecuritySignals | `signalType` | `login_failed` |
| BehaviorTrace | `action` | `customer.update` |
| DiagnosticsTelemetry | `eventKey` | `db.slow_query` |
| DeliveryOperations | `channel`, `operationType`, `status` | The values of the package enums |

A **request ID** identifies one HTTP request. A **correlation ID** connects the requests and background work of one business operation.

## What an event may contain

The host decides what it passes, so the host is responsible for these rules. The package redacts some values as a second line of defense, within the [limits in the Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#metadata-and-secrets).

- **No secrets:** passwords, one-time codes, access tokens, session secrets, encryption keys and signed URLs.
- **No raw dumps:** complete request bodies, complete stack traces or large debugging output.
- **Few personal data:** prefer an ID or a hash to a name, an address or a phone number.
- **Small metadata:** pass a known list of keys, not whatever is available.
- **URLs as paths only:** remove the query string, and mask path segments that can hold a token. Better, record the route name or a template such as `/reset-password/{token}`. The package does this only for the AuditTrail referrer path, and only for segments that follow a recognizable word.

Stored events describe what happened. The host must not read them to decide permissions, balances, ownership or other current state.

## The PSR-3 logger is not a domain

The optional PSR-3 logger receives problems of the logging system itself, such as an event that could not be stored. It does not replace an event in a domain.
