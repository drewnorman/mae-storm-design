#!/usr/bin/env bash
set -euo pipefail

if [[ "$1" = apache2-foreground ]]; then
    uploads=/var/www/html/wp-content/uploads
    mkdir -p -- "$uploads"
    chown www-data:www-data -- "$uploads"
fi
exec docker-entrypoint.sh "$@"
