<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

use PDOException;
use Throwable;

/**
 * Describes a failure by its class and codes. Its message, its trace and the object itself can contain values of an
 * event, so they are never part of the description.
 *
 * @internal
 */
final class FailureDescription
{
    /**
     * The database codes come from the first `PDOException` in the chain, because storage exceptions wrap it. A code
     * that does not have the expected form is left out, because an exception can hold any text there.
     *
     * @return array<string, int|string>
     */
    public static function of(Throwable $failure): array
    {
        // The class name of an anonymous class continues with a null byte and the path of its file.
        $description = ['exception_class' => explode("\0", $failure::class, 2)[0]];
        if (is_int($failure->getCode())) {
            $description['exception_code'] = $failure->getCode();
        }

        $database = $failure;
        while ($database !== null && ! $database instanceof PDOException) {
            $database = $database->getPrevious();
        }
        if ($database === null) {
            return $description;
        }

        try {
            // A subclass can run its own code here, so the value is read only once.
            $errorInfo = $database->errorInfo;
        } catch (Throwable) {
            $errorInfo = null;
        }

        foreach ([$errorInfo[0] ?? null, $database->getCode()] as $state) {
            if (is_string($state) && preg_match('/^[0-9A-Z]{5}$/D', $state) === 1) {
                $description['sqlstate'] = $state;
                break;
            }
        }
        if (is_int($errorInfo[1] ?? null)) {
            $description['driver_code'] = $errorInfo[1];
        }

        return $description;
    }
}
