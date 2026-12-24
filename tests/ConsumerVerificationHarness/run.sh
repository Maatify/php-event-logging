#!/usr/bin/env bash
#
# Installs the package into a clean consumer project twice, each time with its own disposable MySQL server.

set -euo pipefail

harness_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

for run_number in 1 2; do
  EVENT_LOGGING_HARNESS_RUN="${run_number}" \
    bash "${harness_root}/../Infrastructure/with-mysql.sh" bash "${harness_root}/run-once.sh"
done

echo "Consumer Verification Harness completed two clean runs."
