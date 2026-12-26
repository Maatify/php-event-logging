-- ==========================================================================
-- BehaviorTrace archive schema
-- Package: maatify/php-event-logging
-- ==========================================================================
--
-- Purpose:
--   - Optional. Old behavior trace events that the host has moved out of maa_event_logging_behavior_trace.
--   - The columns must stay the same as in that table. When they differ, archive() of BehaviorTraceArchiver throws and moves
--     nothing. Its deletions do not compare them.
--
-- Tables:
--   - maa_event_logging_behavior_trace_archive
--
-- Rows and ownership:
--   - Only BehaviorTraceArchiver writes here, when the host runs it. It inserts rows with the id that they had, and deletes
--     old rows. The package never updates a row.
--
-- Uniqueness:
--   - event_id is unique. No other column or combination is unique.
--
-- Foreign keys:
--   - None. Actor, target, entity and subject identifiers are supplied by the host.
--
-- Soft delete:
--   - None. There is no deleted_at column.
--
-- Display order:
--   - None. Reads order by the event time and then by id.
--
-- Date and time:
--   - The application writes every timestamp in UTC. The database assigns no default.
--
-- ==========================================================================

CREATE TABLE maa_event_logging_behavior_trace_archive (
                                      id BIGINT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'Row identifier that the event had in the original table.',

                                      event_id CHAR(36) NOT NULL COMMENT 'Application event identifier used for idempotency and tracing.',

                                      actor_type VARCHAR(32) NOT NULL COMMENT 'Actor category supplied by the host application.',
                                      actor_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided actor identifier; no foreign key.',

    -- Examples: create/update/delete/bulk_action/report_run...
                                      action VARCHAR(128) NOT NULL COMMENT 'Mutation action performed by the operation.',

    -- Affected entity (optional)
                                      entity_type VARCHAR(64) NULL COMMENT 'Optional type of entity affected by the operation.',
                                      entity_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided affected-entity identifier; no foreign key.',

    -- Metadata about the operation (MUST NOT contain secrets)
                                      metadata JSON NOT NULL COMMENT 'Structured operation metadata; must not contain secrets.',

                                      correlation_id CHAR(36) NULL COMMENT 'Identifier correlating this event with related logs.',
                                      request_id VARCHAR(64) NULL COMMENT 'Host request identifier for pipeline tracing.',
                                      route_name VARCHAR(255) NULL COMMENT 'Application route name associated with the operation.',

                                      ip_address VARCHAR(45) NULL COMMENT 'Request IP address captured according to host policy.',
                                      user_agent VARCHAR(512) NULL COMMENT 'Request user-agent value captured according to host policy.',

                                      occurred_at DATETIME(6) NOT NULL COMMENT 'Timestamp when the operation occurred.',

                                      UNIQUE KEY uq_el_behavior_trace_archive_event_id (event_id),

    -- Cursor index for stable paging / future batch processing
                                      INDEX idx_el_behavior_trace_archive_time (occurred_at, id),

    -- Required search dimensions
                                      INDEX idx_el_behavior_trace_archive_actor_time (actor_type, actor_id, occurred_at),
                                      INDEX idx_el_behavior_trace_archive_action_time (action, occurred_at),

    -- Deep investigations
                                      INDEX idx_el_behavior_trace_archive_entity_time (entity_type, entity_id, occurred_at),

    -- Correlation helpers
                                      INDEX idx_el_behavior_trace_archive_corr_time (correlation_id, occurred_at),
                                      INDEX idx_el_behavior_trace_archive_request_time (request_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    COMMENT='Behavior Trace archive: old events moved from maa_event_logging_behavior_trace.';
