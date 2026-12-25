#!/usr/bin/env bash
#
# Runs one command against a new, disposable MySQL server and removes the server afterwards.
# Usage: bash tests/Infrastructure/with-mysql.sh COMMAND [ARGUMENT...]

set -euo pipefail

if [[ $# -eq 0 ]]; then
  echo "Usage: with-mysql.sh COMMAND [ARGUMENT...]" >&2
  exit 64
fi

for tool in docker php; do
  if ! command -v "${tool}" > /dev/null; then
    echo "Missing required tool: ${tool}" >&2
    exit 1
  fi
done
docker compose version > /dev/null
if ! php -r 'exit(extension_loaded("pdo_mysql") ? 0 : 1);'; then
  echo "Missing required PHP extension: pdo_mysql" >&2
  exit 1
fi

compose_file="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)/compose.yaml"
project="event-logging-test-$(php -r 'echo bin2hex(random_bytes(6));')"
EVENT_LOGGING_TEST_MYSQL_USER="event_logging"
EVENT_LOGGING_TEST_MYSQL_PASSWORD="$(php -r 'echo bin2hex(random_bytes(16));')"
export EVENT_LOGGING_TEST_MYSQL_USER EVENT_LOGGING_TEST_MYSQL_PASSWORD

compose() {
  docker compose --project-name "${project}" --file "${compose_file}" "$@"
}

teardown() {
  local status=$?
  trap - EXIT
  if ! compose down --volumes --remove-orphans --timeout 5 > /dev/null 2>&1; then
    echo "The disposable MySQL project ${project} could not be removed." >&2
    [[ ${status} -ne 0 ]] || status=1
  fi
  exit "${status}"
}
trap teardown EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if ! compose up --detach --wait --wait-timeout 150; then
  compose logs --tail 40 mysql >&2 || echo "MySQL logs are not available." >&2
  exit 1
fi

endpoint="$(compose port mysql 3306)"
export EVENT_LOGGING_TEST_MYSQL_DSN="mysql:host=127.0.0.1;port=${endpoint##*:};dbname=event_logging_test;charset=utf8mb4"

php -r '
  $pdo = new PDO(getenv("EVENT_LOGGING_TEST_MYSQL_DSN"), getenv("EVENT_LOGGING_TEST_MYSQL_USER"), getenv("EVENT_LOGGING_TEST_MYSQL_PASSWORD"));
  echo "MySQL server version: ", $pdo->query("SELECT VERSION()")->fetchColumn(), PHP_EOL;
'

"$@"

leftovers="$(php -r '
  $pdo = new PDO(getenv("EVENT_LOGGING_TEST_MYSQL_DSN"), getenv("EVENT_LOGGING_TEST_MYSQL_USER"), getenv("EVENT_LOGGING_TEST_MYSQL_PASSWORD"));
  echo implode(" ", $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN));
')"
if [[ -n "${leftovers}" ]]; then
  echo "The command left database objects behind: ${leftovers}" >&2
  exit 1
fi
