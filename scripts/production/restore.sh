#!/usr/bin/env bash
set -euo pipefail
umask 077

archive="${1:?usage: restore.sh ARCHIVE ISOLATED_DB_CONTAINER ISOLATED_UPLOADS_PATH}"
target_db="${2:?isolated MariaDB container is required}"
target_uploads="${3:?isolated uploads path is required}"
root="${MAE_STORM_DESIGN_ROOT:-/var/lib/shared/mae-storm-design}"
live_db="${MAE_STORM_DESIGN_DB_CONTAINER:-mae-storm-design-db}"
target_id="$(podman inspect --type container --format '{{.Id}}' "$target_db")"
live_id="$(podman inspect --type container --format '{{.Id}}' "$live_db" 2>/dev/null || true)"
[[ "$target_id" != "$live_id" && "$target_db" != "$live_db" ]]
[[ "$(podman inspect --type container --format '{{ index .Config.Labels "org.maestorm.design.restore" }}' "$target_db")" == true ]] || {
    echo 'The isolated MariaDB container needs the org.maestorm.design.restore=true label.' >&2
    exit 1
}
[[ "$target_uploads" == /* && -d "$(dirname -- "$target_uploads")" ]]
target_uploads="$(realpath -m -- "$target_uploads")"
live_root="$(realpath -m -- "$root")"
[[ "$target_uploads" != "$live_root" && "$target_uploads" != "$live_root/"* ]]
[[ ! -e "$target_uploads" && ! -L "$target_uploads" ]]

staging="$(mktemp -d "$(dirname -- "$target_uploads")/.design-restore.XXXXXXXX")"
trap 'rm -rf -- "$staging"' EXIT
# Extract only regular members. Python's data filter also rejects archive paths
# that escape the destination and strips unsafe metadata.
python3 - "$archive" "$staging" <<'PY'
from pathlib import Path
import sys
import tarfile

archive, staging = sys.argv[1], Path(sys.argv[2])
with tarfile.open(archive, "r:gz") as saved:
    members = saved.getmembers()
    required = {"database.sql", "uploads.tar.gz", "SHA256SUMS"}
    if {member.name for member in members} != required or len(members) != len(required):
        sys.exit("Unexpected entries in the Design backup.")
    if any(not member.isfile() for member in members):
        sys.exit("The Design backup must contain regular files.")
    saved.extractall(staging, filter="data")
PY
(
    cd -- "$staging"
    # Generate the same manifest rather than reading paths supplied by the archive.
    sha256sum database.sql uploads.tar.gz | cmp - SHA256SUMS
)
mkdir -- "$staging/uploads"
python3 - "$staging" <<'PY'
from pathlib import Path
import sys
import tarfile

staging = Path(sys.argv[1])
with tarfile.open(staging / "uploads.tar.gz", "r:gz") as uploads:
    members = uploads.getmembers()
    if any(not (member.isfile() or member.isdir()) for member in members):
        sys.exit("The uploads backup must contain only files and directories.")
    uploads.extractall(staging / "uploads", filter="data")
PY
mariadb=(podman exec -i "$target_db" sh -ec '
    export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    exec mariadb --user=root --database="${MARIADB_DATABASE:?}" "$@"
' sh)
[[ -z "$("${mariadb[@]}" --batch --skip-column-names --execute='SHOW TABLES' </dev/null)" ]] || {
    echo 'The isolated database must be empty.' >&2
    exit 1
}
"${mariadb[@]}" < "$staging/database.sql"
# The target must be new so it can never overwrite existing uploads.
mv -nT -- "$staging/uploads" "$target_uploads"
test ! -d "$staging/uploads"
printf 'Restored Design into %s and %s\n' "$target_db" "$target_uploads"
