<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Builder;

use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;

/**
 * Builds the trusted SQL of an admin page: the total count, the filtered count and the rows. Reports use its filters.
 *
 * The filtered count and the rows share the same conditions and parameters. The paginator adds sorting and limits.
 *
 * @internal
 */
final class SecuritySignalsAdminQueryDescriptorBuilder
{
    /** Combines the given filters with AND. An omitted filter adds no condition. */
    public function build(SecuritySignalsAdminQueryRequestDTO $request): PdoPaginationQueryDescriptor
    {
        $filter = $this->buildFilteredWhereAndParams($request);
        $whereClause = $filter['whereSql'];
        $params = $filter['params'];

        $totalSql = 'SELECT COUNT(*) FROM maa_event_logging_security_signals';
        $filteredCountSql = 'SELECT COUNT(*) FROM maa_event_logging_security_signals' . $whereClause;
        $dataSql = 'SELECT id, event_id, actor_type, actor_id, signal_type, severity, '
            . 'correlation_id, request_id, route_name, ip_address, user_agent, metadata, '
            . 'occurred_at FROM maa_event_logging_security_signals' . $whereClause;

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
     * Combines the given filters with AND.
     *
     * `whereSql` is empty without filters; otherwise it starts with ` WHERE `.
     *
     * @return array{
     *     whereSql: string,
     *     params: array<string, string>
     * }
     */
    public function buildFilteredWhereAndParams(SecuritySignalsAdminQueryRequestDTO $request): array
    {
        $where = [];
        $params = [];

        if ($request->actorType !== null) {
            $where[] = 'actor_type = :actor_type';
            $params['actor_type'] = $request->actorType;
        }

        if ($request->actorId !== null) {
            $where[] = 'actor_id = :actor_id';
            $params['actor_id'] = $request->actorId;
        }

        if ($request->signalType !== null) {
            $where[] = 'signal_type = :signal_type';
            $params['signal_type'] = $request->signalType;
        }

        if ($request->severity !== null) {
            $where[] = 'severity = :severity';
            $params['severity'] = $request->severity;
        }

        if ($request->requestId !== null) {
            $where[] = 'request_id = :request_id';
            $params['request_id'] = $request->requestId;
        }

        if ($request->correlationId !== null) {
            $where[] = 'correlation_id = :correlation_id';
            $params['correlation_id'] = $request->correlationId;
        }

        if ($request->after !== null) {
            $where[] = 'occurred_at >= :after';
            $params['after'] = DateTimeFormat::toUtcStorage($request->after);
        }

        if ($request->before !== null) {
            $where[] = 'occurred_at <= :before';
            $params['before'] = DateTimeFormat::toUtcStorage($request->before);
        }

        return [
            'whereSql' => $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            'params' => $params,
        ];
    }
}
