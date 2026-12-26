<?php

declare(strict_types=1);

require_once __DIR__ . '/00-bootstrap.php';

use Maatify\EventLogging\Common\RequestContext;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryChannelEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryOperationTypeEnum;
use Maatify\EventLogging\DeliveryOperations\Enum\DeliveryStatusEnum;
use Maatify\EventLogging\Factory\EventLoggingProviderFactory;

/**
 * 15 - Request Context
 *
 * Give the data of a request once, instead of repeating it in each event.
 */

$logger = example_logger();
$provider = EventLoggingProviderFactory::createDefault(example_pdo(), example_clock(), $logger);

// Create this at the start of each request. $provider itself does not change.
$logging = $provider->withRequestContext(new RequestContext(
    correlationId: 'corr-2024-0001',
    requestId: 'req-2024-0001',
    routeName: 'customers.update',
    ipAddress: '203.0.113.10',
    userAgent: 'Example/1.0',
));

$logging->behaviorTrace()->record(
    action: 'customer.update',
    actorType: 'admin',
    actorId: 42,
    entityType: 'customer',
    entityId: 123,
);

// DeliveryOperations stores only the two identifiers of the context.
$logging->deliveryOperations()->record(
    channel: DeliveryChannelEnum::EMAIL,
    operationType: DeliveryOperationTypeEnum::NOTIFICATION,
    status: DeliveryStatusEnum::QUEUED,
);

example_require_no_reports($logger);
echo "Recorded two events of one request.\n";
