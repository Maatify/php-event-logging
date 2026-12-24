<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Exception;

/** Implemented by every exception class of this package, so a host can catch them together. */
interface EventLoggingExceptionInterface extends \Throwable {}
