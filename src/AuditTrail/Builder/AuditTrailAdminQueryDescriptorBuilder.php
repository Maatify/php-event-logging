<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuditTrail\Builder;

use Maatify\EventLogging\AuditTrail\Criteria\AuditTrailAdminQueryRequestDTO;
use Maatify\EventLogging\AuditTrail\Mapper\AuditTrailRowMapper;
use Maatify\EventLogging\Common\DateTimeFormat;
use Maatify\EventLogging\Common\Repository\Mysql\EventTables;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;

/**
 * Builds the trusted SQL of an admin page: the total count, the filtered count and the rows. Reports use its filters.
 *
 * The filtered count and the rows share the same conditions and parameters. The paginator adds sorting and limits.
 *
 * @internal
 */
final class AuditTrailAdminQueryDescriptorBuilder
{
    private EventTables $tables;

    public function __construct(bool $includeArchive = false)
    {
        $this->tables = new EventTables('maa_event_logging_audit_trail', $includeArchive);
    }

    /** Combines the given filters with AND. An omitted filter adds no condition. */
    public function build(AuditTrailAdminQueryRequestDTO $request): PdoPaginationQueryDescriptor
    {
        $filtered = $this->buildFilteredWhereAndParams($request);
        $whereSql = $filtered['whereSql'];
        $params = $filtered['params'];

        [$totalSql, $totalParams] = $this->tables->count('', []);
        [$filteredCountSql, $filteredCountParams] = $this->tables->count($whereSql, $params);
        [$dataSql, $dataParams] = $this->tables->page(
            AuditTrailRowMapper::COLUMNS,
            $whereSql,
            $params,
            $request->page,
            $request->perPage,
            $request->sortDirection,
        );

        return new PdoPaginationQueryDescriptor(
            totalSql: $totalSql,
            totalParams: $totalParams,
            filteredCountSql: $filteredCountSql,
            filteredCountParams: $filteredCountParams,
            dataSql: $dataSql,
            dataParams: $dataParams,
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
    public function buildFilteredWhereAndParams(AuditTrailAdminQueryRequestDTO $request): array
    {
        $conditions = [];
        $params = [];

        if ($request->actorType !== null) {
            $conditions[] = 'actor_type = :actor_type';
            $params['actor_type'] = $request->actorType;
        }

        if ($request->actorId !== null) {
            $conditions[] = 'actor_id = :actor_id';
            $params['actor_id'] = $request->actorId;
        }

        if ($request->eventKey !== null) {
            $conditions[] = 'event_key = :event_key';
            $params['event_key'] = $request->eventKey;
        }

        if ($request->entityType !== null) {
            $conditions[] = 'entity_type = :entity_type';
            $params['entity_type'] = $request->entityType;
        }

        if ($request->entityId !== null) {
            $conditions[] = 'entity_id = :entity_id';
            $params['entity_id'] = $request->entityId;
        }

        if ($request->subjectType !== null) {
            $conditions[] = 'subject_type = :subject_type';
            $params['subject_type'] = $request->subjectType;
        }

        if ($request->subjectId !== null) {
            $conditions[] = 'subject_id = :subject_id';
            $params['subject_id'] = $request->subjectId;
        }

        if ($request->requestId !== null) {
            $conditions[] = 'request_id = :request_id';
            $params['request_id'] = $request->requestId;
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

        $whereSql = $conditions === []
            ? ''
            : ' WHERE ' . implode(' AND ', $conditions);

        return [
            'whereSql' => $whereSql,
            'params' => $params,
        ];
    }
}
