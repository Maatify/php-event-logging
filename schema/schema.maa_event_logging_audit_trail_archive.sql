-- ==========================================================================
-- AuditTrail archive schema
-- Package: maatify/php-event-logging
-- ==========================================================================
--
-- Purpose:
--   - Optional. Old audit trail events that the host has moved out of maa_event_logging_audit_trail.
--   - The columns must stay the same as in that table. When they differ, archive() of AuditTrailArchiver throws and moves
--     nothing. Its deletions do not compare them.
--
-- Tables:
--   - maa_event_logging_audit_trail_archive
--
-- Rows and ownership:
--   - Only AuditTrailArchiver writes here, when the host runs it. It inserts rows with the id that they had, and deletes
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

CREATE TABLE maa_event_logging_audit_trail_archive (
                             id BIGINT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'Row identifier that the event had in the original table.',

    -- UUID per row/event (portable)
                             event_id CHAR(36) NOT NULL COMMENT 'Application event identifier used for idempotency and tracing.',

    -- Who performed the access
                             actor_type VARCHAR(32) NOT NULL COMMENT 'Actor category supplied by the host application.',
                             actor_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided actor identifier; no foreign key.',

    -- Examples: customer.view, customer.export, page.visit, invoice.download
                             event_key VARCHAR(255) NOT NULL COMMENT 'Application-defined key describing the accessed event.',

    -- Accessed resource (what was touched)
                             entity_type VARCHAR(64) NOT NULL COMMENT 'Type of resource accessed by the event.',
                             entity_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided resource identifier; no foreign key.',

    -- "On behalf of" / data subject (e.g., the customer whose data was viewed)
                             subject_type VARCHAR(64) NULL COMMENT 'Type of data subject represented by the event.',
                             subject_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided data subject identifier; no foreign key.',

    -- Navigation context (store sanitized values; DO NOT store sensitive query strings)
                             referrer_route_name VARCHAR(255) NULL COMMENT 'Sanitized route name that led to the access.',
                             referrer_path VARCHAR(1024) NULL COMMENT 'Sanitized referrer path without query secrets.',  -- recommended: path only, no query
                             referrer_host VARCHAR(255) NULL COMMENT 'Optional host portion of the sanitized referrer.',   -- optional

    -- Correlation to request pipeline
                             correlation_id CHAR(36) NULL COMMENT 'Identifier correlating this event with related logs.',
                             request_id VARCHAR(64) NULL COMMENT 'Host request identifier for pipeline tracing.',
                             route_name VARCHAR(255) NULL COMMENT 'Application route name associated with the request.',

    -- Request context
                             ip_address VARCHAR(45) NULL COMMENT 'Request IP address captured according to host policy.',
                             user_agent VARCHAR(512) NULL COMMENT 'Request user-agent value captured according to host policy.',

    -- Extra metadata (MUST NOT contain secrets)
                             metadata JSON NOT NULL COMMENT 'Structured event metadata; must not contain secrets.',

                             occurred_at DATETIME(6) NOT NULL COMMENT 'Timestamp when the access event occurred.',

                             UNIQUE KEY uq_el_audit_trail_archive_event_id (event_id),

    -- Cursor index for stable paging / future batch processing
                             INDEX idx_el_audit_trail_archive_time (occurred_at, id),

    -- Common investigations (two required search dimensions: actor+time and key+time)
                             INDEX idx_el_audit_trail_archive_actor_time (actor_type, actor_id, occurred_at),
                             INDEX idx_el_audit_trail_archive_event_time (event_key, occurred_at),

    -- Deep investigations
                             INDEX idx_el_audit_trail_archive_entity_time (entity_type, entity_id, occurred_at),
                             INDEX idx_el_audit_trail_archive_subject_time (subject_type, subject_id, occurred_at),

    -- Correlation helpers
                             INDEX idx_el_audit_trail_archive_corr_time (correlation_id, occurred_at),
                             INDEX idx_el_audit_trail_archive_request_time (request_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    COMMENT='Audit Trail archive: old events moved from maa_event_logging_audit_trail.';
