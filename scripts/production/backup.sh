#!/usr/bin/env bash
set -euo pipefail
umask 077

root="${MAE_STORM_DESIGN_ROOT:-/var/lib/shared/mae-storm-design}"
db="${MAE_STORM_DESIGN_DB_CONTAINER:-mae-storm-design-db}"
upload=0
case "${1:-}" in
    '') ;;
    --upload)
        : "${DESIGN_PROJECT_ID:?DESIGN_PROJECT_ID is required}"
        : "${DESIGN_BACKUP_BUCKET:?DESIGN_BACKUP_BUCKET is required}"
        upload=1
        ;;
    *) echo 'usage: backup.sh [--upload]' >&2; exit 2 ;;
esac
[[ "$#" -le 1 ]]
exec 9>"$root/releases/operation.lock"
flock 9
staging="$(mktemp -d "$root/backups/.backup.XXXXXXXX")"
trap 'rm -rf -- "$staging"' EXIT
archive="mae-storm-design-$(date -u +%Y%m%dT%H%M%SZ)-${staging##*.}.tar.gz"

podman exec "$db" sh -ec '
    export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    exec mariadb-dump --user=root --single-transaction --quick --no-tablespaces --add-drop-table "$MARIADB_DATABASE"
' > "$staging/database.sql"
test -s "$staging/database.sql"
tar -C "$root/uploads" -czf "$staging/uploads.tar.gz" .
(
    cd -- "$staging"
    sha256sum database.sql uploads.tar.gz > SHA256SUMS
    tar -czf "$archive" database.sql uploads.tar.gz SHA256SUMS
)
if (( upload )); then
    CLOUDSDK_STORAGE_PARALLEL_COMPOSITE_UPLOAD_ENABLED=False \
        gcloud storage cp --quiet --if-generation-match=0 \
            "$staging/$archive" "gs://$DESIGN_BACKUP_BUCKET/$archive"
    gcloud logging write mae-storm-design-backup "Uploaded Design backup $archive" \
        --severity=INFO --project="$DESIGN_PROJECT_ID"
fi
mv -fT -- "$staging/$archive" "$root/backups/$archive"
# Keep a short local recovery window; the bucket retains longer history.
if (( upload )); then
    find "$root/backups" -maxdepth 1 -type f -name 'mae-storm-design-*.tar.gz' -mtime +7 -delete
fi
printf '%s\n' "$root/backups/$archive"
