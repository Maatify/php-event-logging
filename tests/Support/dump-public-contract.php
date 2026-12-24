<?php

declare(strict_types=1);

// Prints the public contract. After an approved change of the contract, run:
// php tests/Support/dump-public-contract.php > tests/Fixtures/public-contract.txt

use Maatify\EventLogging\Tests\Support\PublicContract;

require __DIR__ . '/../../vendor/autoload.php';

echo PublicContract::describe();
