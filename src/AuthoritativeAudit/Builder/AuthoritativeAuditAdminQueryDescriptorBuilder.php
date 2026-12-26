<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Builder;

use Maatify\EventLogging\AuthoritativeAudit\Criteria\AuthoritativeAuditAdminQueryRequestDTO;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;

/**
 * Builds the trusted SQL of an admin page: the total count, the filtered count and the rows.
 *
 * The filtered count and the rows share the same conditions and parameters. The paginator adds sorting and limits.
 *
 * @internal
 */
final class AuthoritativeAuditAdminQueryDescriptorBuilder
{
    /** Combines the given filters with AND. An omitted filter adds no condition. */
    public function build(AuthoritativeAuditAdminQueryRequestDTO $request): PdoPaginationQueryDescriptor
    {
        $filtered = $this->buildFilteredWhereAndParams($request);
        $whereSql = $filtered['whereSql'];
        $params = $filtered['params'];

        $totalSql = 'SELECT COUNT(*) FROM maa_event_logging_authoritative_audit_log';
        $filteredCountSql = 'SELECT COUNT(*) FROM maa_event_logging_authoritative_audit_log' . $whereSql;
        $dataSql = 'SELECT id, event_id, actor_type, actor_id, action, target_type, target_id, risk_level, ip_address, user_agent, correlation_id, changes, occurred_at FROM maa_event_logging_authoritative_audit_log' . $whereSql;

        return new PdoPaginationQueryDescriptor(
            totalSql: $totalSql,
            totalParams: [],
            filteredCountSql: $filteredCountSql,
            filteredCountParams: $params,
            dataSql: $dataSql,
            dataParams: $params,
        );
    }

    /**
     * `whereSql` is empty without filters; otherwise it starts with ` WHERE `.
     *
     * @return array{whereSql: string, params: array<string, string|int|bool|null>}
     */
    private function buildFilteredWhereAndParams(AuthoritativeAuditAdminQueryRequestDTO $request): array
    {
        $conditions = [];
        $params = [];

        if ($request->eventId !== null) {
            $conditions[] = 'event_id = :event_id';
            $params['event_id'] = $request->eventId;
        }
        if ($request->actorType !== null) {
            $conditions[] = 'actor_type = :actor_type';
            $params['actor_type'] = $request->actorType;
        }
        if ($request->actorId !== null) {
            $conditions[] = 'actor_id = :actor_id';
            $params['actor_id'] = $request->actorId;
        }
        if ($request->targetType !== null) {
            $conditions[] = 'target_type = :target_type';
            $params['target_type'] = $request->targetType;
        }
        if ($request->targetId !== null) {
            $conditions[] = 'target_id = :target_id';
            $params['target_id'] = $request->targetId;
        }
        if ($request->action !== null) {
            $conditions[] = 'action = :action';
            $params['action'] = $request->action;
        }
        if ($request->correlationId !== null) {
            $conditions[] = 'correlation_id = :correlation_id';
            $params['correlation_id'] = $request->correlationId;
        }
        if ($request->after !== null) {
            $conditions[] = 'occurred_at >= :after';
            $params['after'] = DateTimeFormat::toUtcStorage($request->after);
        }
        if ($request->before !== null) {
            $conditions[] = 'occurred_at <= :before';
            $params['before'] = DateTimeFormat::toUtcStorage($request->before);
        }

        $whereSql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        return [
            'whereSql' => $whereSql,
            'params' => $params,
        ];
    }
}
