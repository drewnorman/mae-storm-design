#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

exec podman-compose \
  -p "${MAE_STORM_DESIGN_DEV_PROJECT:-mae-storm-design-dev}" \
  -f local/compose.yaml "$@"
