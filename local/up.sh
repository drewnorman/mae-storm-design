#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

if (( $# > 1 )) || [[ -n "${1:-}" && "$1" != --detach ]]; then
  echo "Usage: $0 [--detach]" >&2
  exit 2
fi

for artifact in \
  vendor/autoload.php \
  themes/mae-storm-design/assets/dist/app.css \
  themes/mae-storm-design/assets/dist/app.js; do
  if [[ ! -s "$artifact" ]]; then
    echo "Missing $artifact. Run 'just bootstrap' first." >&2
    exit 1
  fi
done

host="${MAE_STORM_DESIGN_DEV_HOST:-wordpress.mae-storm-design.localhost}"
if [[ ! "$host" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+localhost$ ]]; then
  echo 'Set MAE_STORM_DESIGN_DEV_HOST to a lowercase .localhost hostname.' >&2
  exit 1
fi
url="http://$host"

if ! podman network exists local-proxy; then
  echo "The Podman network 'local-proxy' is missing. Start the shared local Traefik proxy first." >&2
  exit 1
fi

local/compose.sh up -d
if [[ "${1:-}" != --detach ]]; then
  trap 'local/compose.sh stop wordpress && local/compose.sh stop db' EXIT
  trap 'exit 130' INT
  trap 'exit 143' TERM
fi

for ((attempt = 1; attempt <= 60; attempt++)); do
  if curl --fail --silent --noproxy '*' --resolve "$host:80:127.0.0.1" --max-time 3 "$url/wp-login.php" >/dev/null; then
    local/compose.sh exec -T wordpress php /dev/stdin < local/setup-wordpress.php
    echo "WordPress is running at $url/"
    if [[ "${1:-}" != --detach ]]; then
      echo 'Press Ctrl+C to stop WordPress and MariaDB.'
      local/compose.sh logs -f &
      wait "$!"
    fi
    exit 0
  fi
  sleep 1
done

echo "WordPress did not respond at $url/. Check the shared Traefik service and run 'just dev-logs' for container output." >&2
exit 1
