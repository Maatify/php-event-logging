<?php

declare(strict_types=1);

namespace Maatify\EventLogging\SecuritySignals\Repository;

use Maatify\EventLogging\SecuritySignals\Criteria\SecuritySignalsCursorDTO;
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

    /**
     * Reads events oldest first, starting after the cursor. Null starts at the oldest event.
     *
     * The query runs while the result is iterated, so a failure also appears there. The result can
     * be iterated only once.
     *
     * An event can be stored after later ones were read. A saved cursor that has passed its position never returns it.
     *
     * @return iterable<SecuritySignalsViewDTO>
     * @throws SecuritySignalsStorageException When the database fails or a stored row is invalid.
     */
    public function read(?SecuritySignalsCursorDTO $cursor, int $limit = 100): iterable;
}
