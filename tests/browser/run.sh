#!/usr/bin/env bash
set -uo pipefail
cd "$(dirname "$(readlink -f "$0")")" || exit 1

: "${ADZERCMS_URL:?instance address}"
: "${ADZERCMS_LOGIN:?operator login}"
: "${ADZERCMS_PASSWORD:?operator password}"

flock . sh -c '[ -d node_modules ] || npm install --no-audit --no-fund >/dev/null' || exit 1
npx playwright install chromium-headless-shell >/dev/null 2>&1

results=$(realpath -m ../../var/test-results)
mkdir -p "$results"
find "$results" -mindepth 1 -maxdepth 1 -mtime +7 -exec rm -r {} +
ADZERCMS_RUN=$(mktemp -d "$results/run.XXXXXX") || exit 1
export ADZERCMS_RUN NODE_PATH="$PWD/node_modules"
npx playwright test "$@"
outcome=$?
[ "$outcome" -ne 0 ] || rm -r "$ADZERCMS_RUN"
exit "$outcome"
