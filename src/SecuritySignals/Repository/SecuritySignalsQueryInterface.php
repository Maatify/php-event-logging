<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository;

use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsQueryDTO;
use Maatify\EventLogging\SecuritySignals\DTO\SecuritySignalsViewDTO;
use Maatify\EventLogging\SecuritySignals\Exception\SecuritySignalsStorageException;

/** Reads security signals by cursor. */
interface SecuritySignalsQueryInterface
{
    /**
     * Returns the matching events, newest first, up to the limit of the query.
     *
     * @return array<SecuritySignalsViewDTO>
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     */
    public function find(SecuritySignalsQueryDTO $query): array;
}
