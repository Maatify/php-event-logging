# Primitive Read/Query Support Design

**Status:** Approved
**Phase:** 3


## Scope Boundary Notice

*   This document governs only the primitive cursor read/query path, first shipped in legacy `maatify/event-logging` `v1.0.0`.
*   That release is not a compatibility target. Until the first versioned release, [EL-DEC-001](../decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) allows this contract to change.
*   It does not indicate that `maatify/php-event-logging` has a published Stable release.
*   Its cursor requirements do not govern the separate post-legacy-v1 Admin Query API.
*   It must not be used to justify extending the superseded cursor-wrapper experiment.

## 1. Overview
This design document outlines the required primitive read/query support for the
`maatify/php-event-logging` library. It defines strict boundaries: the package provides the
primitive query contracts and DTOs, while the host application owns controllers, dashboard UI,
presentation, permissions, localization, exports, and complex host-specific analytics.

The package also provides a separate current Admin Query path for all six domains. That additive
path is governed by `ADMIN_QUERY_API_ARCHITECTURE.md`; it does not change the primitive contract
defined here. Future domain-scoped reporting and dashboard summary contracts remain deferred.

## 2. Public Read/Query Contracts
Each domain MUST implement its own isolated query interface. There MUST NOT be any shared or generic readers.

### Expected Contracts
*   `AuthoritativeAuditQueryInterface`
*   `AuditTrailQueryInterface`
*   `SecuritySignalsQueryInterface`
*   `BehaviorTraceQueryInterface`
*   `DiagnosticsTelemetryQueryInterface`
*   `DeliveryOperationsQueryInterface`

Each interface MUST expose a primary search/find method accepting a domain-specific `QueryDTO` and returning an array or iterable of `ViewDTO`s.

## 3. DTO Definitions

### Query DTOs
Each domain MUST have a dedicated `QueryDTO` (e.g., `AuditTrailQueryDTO`). These DTOs hold the allowed filter criteria.

### View DTOs
Each domain MUST have a dedicated `ViewDTO` (or `EventDTO` if completely overlapping) representing the structured output record. Metadata must be safely decoded to an array, defaulting to `null` on corruption, per the fail-open metadata policy.

### Cursor Pagination Shape
Pagination MUST be implemented using cursor-based pagination to support large datasets safely. The required shape for ALL domain `QueryDTO`s is:
*   `cursorOccurredAt` (`?DateTimeImmutable`)
*   `cursorId` (`?int`)
*   `limit` (`int`, default: `50`)

Ordering MUST be stable across all domains: `ORDER BY occurred_at DESC, id DESC`.

## 4. Allowed Filters Per Domain

| Filter / Dimension | AuthoritativeAudit | AuditTrail | SecuritySignals | BehaviorTrace | DiagnosticsTelemetry | DeliveryOperations |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| Date Range (`after`, `before`) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Actor (`actorType`, `actorId`) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Request ID | ❌ (not in schema) | ✅ | ✅ | ✅ | ✅ | ✅ |
| Correlation ID | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Event/Action/Signal Type | ✅ (`action`) | ✅ (`eventKey`) | ✅ (`signalType`) | ✅ (`action`) | ✅ (`eventKey`) | ✅ (`operationType`) |
| Target/Entity | ✅ (`targetType`, `targetId`) | ✅ (`entityType`, `entityId`, `subjectType`, `subjectId`) | ❌ | ✅ (`entityType`, `entityId`) | ❌ | ✅ (`targetType`, `targetId`) |
| Severity | ❌ | ❌ | ✅ (`severity`) | ❌ | ✅ (`severity`) | ❌ |
| Channel | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ (`channel`) |
| Status | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ (`status`) |

*(Note: `AuthoritativeAudit` schema does not store `request_id`, so it is excluded).*

## 5. Library vs. Host Responsibilities

**Library (Event Logging Package) owns:**
*   Domain-specific `QueryInterface` and `QueryMysqlRepository`.
*   Domain-specific `QueryDTO` and `ViewDTO`.
*   Cursor pagination SQL logic.
*   Safe JSON metadata decoding behavior.

**Host Application owns:**
*   Controllers, routing, and middleware.
*   Dashboard UI and presentation.
*   HTTP/controllers/routes.
*   Permissions and authorization.
*   Actor/entity name resolution.
*   Localization.
*   Export generation.
*   Host-specific orchestration and cross-system analytics.

## 6. Architecture Constraints
To strictly maintain domain isolation and align with `PACKAGE_BUILDING_STANDARD.md`:
*   **NO** GenericReader or GenericQueryRepository.
*   **NO** GenericLogViewer or UI controllers.
*   **NO** GenericLogDTO.
*   **NO** Shared cross-domain query endpoints.
*   **NO** Framework-specific bindings (e.g., Slim, Laravel).

## 7. Exception Policy
*   **Domain-Specific:** All read and query methods MUST throw domain-specific exceptions (e.g., `AuditTrailStorageException`).
*   **Inheritance:** Domain exceptions MUST inherit from `Maatify\Exceptions\Exception\System\SystemMaatifyException` and use named constructors where appropriate.
*   **No Swallowing in Repositories:** Repositories and infrastructure layers MUST NOT swallow `Throwable` or `PDOException`. Exceptions must be caught and wrapped in the domain's storage exception.
*   **Fail-Open Write Path:** The fail-open swallowing (for non-authoritative domains) applies strictly at the `Recorder` boundary, not the read path.
*   **Metadata:** Read mapping MUST swallow `JsonException` and return `null` for corrupted metadata fields, ensuring the rest of the record is still readable.
