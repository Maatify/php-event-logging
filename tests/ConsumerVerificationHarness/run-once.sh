#!/usr/bin/env bash
#
# One clean consumer run. run.sh starts it with a disposable MySQL server.

set -euo pipefail

harness_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
package_root="$(cd -- "${harness_root}/../.." && pwd)"

consumer_root="$(mktemp -d)"
trap 'rm -rf -- "${consumer_root}"' EXIT

sed "s|__PACKAGE_ROOT__|${package_root}|g" "${harness_root}/composer.json" > "${consumer_root}/composer.json"
cp "${harness_root}"/{consumer,verify,examples,HarnessLogger,HarnessContainer}.php "${consumer_root}/"

composer update --working-dir="${consumer_root}" --no-interaction --prefer-dist --no-progress
composer check-platform-reqs --working-dir="${consumer_root}" --no-interaction

# The examples expect vendor/ next to them, so they run on the consumer's own autoloader.
cp -R "${consumer_root}/vendor/maatify/php-event-logging/examples" "${consumer_root}/examples"

php "${consumer_root}/verify.php"
php "${consumer_root}/examples.php"
