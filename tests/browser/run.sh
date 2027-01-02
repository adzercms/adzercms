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
if [ -n "${ADZERCMS_CA:-}" ]; then
  export NODE_EXTRA_CA_CERTS=$ADZERCMS_CA ADZERCMS_HOME=$ADZERCMS_RUN/home
  store=$ADZERCMS_HOME/.pki/nssdb
  mkdir -p "$store" && certutil -N --empty-password -d "sql:$store" || exit 1
  awk -v file="$ADZERCMS_HOME/ca" '/^-----BEGIN/ { n++ } n { print > (file n ".pem") }' "$ADZERCMS_CA"
  for root in "$ADZERCMS_HOME"/ca*.pem; do
    certutil -A -d "sql:$store" -n "${root##*/}" -t C,, -i "$root" || exit 1
  done
fi
# ACMS-TEST-0221
asked=() before=
for argument in "$@"; do
  if [[ $before != -* || $before == *=* ]] && [ -f "${ADZERCMS_SPECS:-specs}/$argument.spec.js" ]; then
    asked+=("/$argument\\.spec\\.js\$")
  else
    asked+=("$argument")
  fi
  before=$argument
done
npx playwright test "${asked[@]}"
outcome=$?
[ "$outcome" -ne 0 ] || rm -r "$ADZERCMS_RUN"
exit "$outcome"
