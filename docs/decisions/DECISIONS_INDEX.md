# Repository Decision Index

This is the canonical current-state discovery surface for durable engineering decisions in `Maatify/php-event-logging`, as required by the pinned [Decision Governance Standard](https://github.com/Maatify/php-event-logging/blob/fea06a0c6cc417337e16d8c840b17aed5e82d9be/docs/php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md).

| Decision ID | Title | Status | Scope / Concern | Decision Record | Canonical Contract / Current Owner | Supersedes | Superseded By |
|---|---|---|---|---|---|---|---|
| EL-DEC-001 | Pre-release contract freedom | ACTIVE | Public contract compatibility before the first versioned release | [EL-DEC-001](EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) | — | — |
| EL-DEC-002 | Multi Capability source topology | ACTIVE | Layout and namespaces of `src/` | [EL-DEC-002](EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §3 | — | — |
| EL-DEC-003 | Incremental integration into `main` | SUPERSEDED | How the pre-RC work reaches `main` | [EL-DEC-003](EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md) | [Consolidation Blueprint](../blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md) | — | EL-DEC-004 |
| EL-DEC-004 | Squash delivery to `main` | ACTIVE | How the pre-RC work reaches `main` | [EL-DEC-004](EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md) | [Consolidation Blueprint](../blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md) | EL-DEC-003 | — |

## Owner decisions recorded before this index

Owner decisions made before this index existed remain in the architecture documents that recorded them and keep their authority under [AGENTS.md](https://github.com/Maatify/php-event-logging/blob/main/AGENTS.md) §2.5. They have no Decision IDs here. Check them during Decision Preflight for work in the matching scope:

- [SecuritySignals post-legacy-v1 wrapper retirement](../architecture/ADMIN_QUERY_SECURITY_SIGNALS_POST_V1_RETIREMENT_DECISION.md)
- [SecuritySignals Admin Query](../architecture/ADMIN_QUERY_SECURITY_SIGNALS_REBUILD_BLUEPRINT.md)
- [AuthoritativeAudit Admin Query](../architecture/ADMIN_QUERY_AUTHORITATIVE_AUDIT_REBUILD_BLUEPRINT.md)
- [AuditTrail Admin Query](../architecture/ADMIN_QUERY_AUDIT_TRAIL_POC_BLUEPRINT.md)
- [BehaviorTrace Admin Query](../architecture/ADMIN_QUERY_BEHAVIOR_TRACE_REBUILD_BLUEPRINT.md)
- [DiagnosticsTelemetry Admin Query](../architecture/ADMIN_QUERY_DIAGNOSTICS_TELEMETRY_BLUEPRINT.md)
- [DeliveryOperations Admin Query](../architecture/ADMIN_QUERY_DELIVERY_OPERATIONS_BLUEPRINT.md)

Registering any of them as a Decision Record requires a separate Owner-approved scope.
