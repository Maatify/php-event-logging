<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/**
 * Request data that the events of one request share.
 *
 * Pass it to `withRequestContext()` of the provider or of a recorder. Each event then gets the values that its own
 * arguments leave out, as far as its domain stores them. The values are cut and cleaned like those of an event.
 *
 * The host must not pass secrets.
 */
final readonly class RequestContext
{
    /**
     * @param string|null $correlationId Connects the requests and background work of one business operation.
     * @param string|null $requestId Identifies one HTTP request.
     * @param string|null $ipAddress The address of the client. The host decides which proxies it trusts.
     * @param string|null $referrerRouteName Stored only by AuditTrail, like the other two referrer values.
     * @param string|null $referrerPath Only the path is kept, without sensitive segments.
     */
    public function __construct(
        public ?string $correlationId = null,
        public ?string $requestId = null,
        public ?string $routeName = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?string $referrerRouteName = null,
        public ?string $referrerPath = null,
        public ?string $referrerHost = null,
    ) {}
}
