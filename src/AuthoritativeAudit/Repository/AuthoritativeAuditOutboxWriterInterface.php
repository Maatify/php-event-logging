<?php

declare(strict_types=1);

namespace Maatify\EventLogging\AuthoritativeAudit\Repository;

use Maatify\EventLogging\AuthoritativeAudit\DTO\AuthoritativeAuditOutboxWriteDTO;

interface AuthoritativeAuditOutboxWriterInterface
{
    public function write(AuthoritativeAuditOutboxWriteDTO $dto): void;
}
