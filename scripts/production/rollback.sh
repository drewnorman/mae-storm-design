#!/usr/bin/env bash
set -euo pipefail

case "$#" in
    0) set -- --previous ;;
    2) ;;
    *) echo 'usage: rollback.sh [IMAGE_DIGEST GIT_SHA]' >&2; exit 2 ;;
esac
exec "$(dirname -- "$0")/deploy.sh" "$@"
