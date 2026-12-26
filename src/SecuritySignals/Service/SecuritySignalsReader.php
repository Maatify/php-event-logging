<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Service;

use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsAdminQueryRequestDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsCursorDTO;
use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsAdminPageResultDTO;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsAdminQueryInterface;
use Maatify\EventLogging\SecuritySignals\Repository\SecuritySignalsQueryInterface;

/**
 * Reads stored security signal events.
 *
 * Use `paginate()` for screens, and `find()` or `read()` for large amounts of events.
 */
final readonly class SecuritySignalsReader implements SecuritySignalsAdminQueryInterface, SecuritySignalsQueryInterface
{
    public function __construct(
        private SecuritySignalsAdminQueryInterface $pages,
        private SecuritySignalsQueryInterface $cursorReads,
    ) {}

    public function paginate(SecuritySignalsAdminQueryRequestDTO $request): SecuritySignalsAdminPageResultDTO
    {
        return $this->pages->paginate($request);
    }

    public function find(SecuritySignalsQueryDTO $query): array
    {
        return $this->cursorReads->find($query);
    }

    public function read(?SecuritySignalsCursorDTO $cursor = null, int $limit = 100): iterable
    {
        return $this->cursorReads->read($cursor, $limit);
    }
}
