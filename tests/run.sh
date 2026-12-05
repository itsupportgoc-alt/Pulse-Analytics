#!/usr/bin/env bash
# Starts the dashboard + uptime target servers, runs the E2E suite and cleans up.
set -u
cd "$(dirname "$0")/.." || exit 1

mkdir -p storage/logs storage/tmp/testsite
printf '<html><body>uptime target</body></html>' > storage/tmp/testsite/index.html

php -S 127.0.0.1:8099 -t public > storage/logs/test-dashboard.log 2>&1 &
DASH_PID=$!
php -S 127.0.0.1:8098 -t storage/tmp/testsite > storage/logs/test-target.log 2>&1 &
TARGET_PID=$!

cleanup() {
    kill "$DASH_PID" "$TARGET_PID" 2>/dev/null
}
trap cleanup EXIT

sleep 1
php tests/e2e.php
STATUS=$?
exit $STATUS
