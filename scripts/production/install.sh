#!/usr/bin/env bash
set -euo pipefail

project="${1:?usage: install.sh PROJECT_ID BACKUP_BUCKET}"
bucket="${2:?backup bucket is required}"
[[ "$project" =~ ^[a-z][a-z0-9-]+$ && "$bucket" == "$project-mae-storm-design-backups" ]]
[[ "$(id -u)" = 0 ]]
mountpoint -q /var/lib/shared
if ! podman container exists mae-storm-design &&
    [[ -n "$(ss -H -ltn 'sport = :8081')" ]]; then
    echo 'Port 8081 is already in use.' >&2
    exit 1
fi

repo="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
root=/var/lib/shared/mae-storm-design
install -d -m 0700 "$root" "$root"/{database,uploads,runtime,backups,releases}
install -d -m 0755 /opt/mae-storm-design/bin /etc/containers/systemd /etc/systemd/system
install -d -m 0700 /etc/mae-storm-design
install -m 0755 "$repo"/scripts/production/{deploy,rollback,hydrate-secrets,backup,restore}.sh /opt/mae-storm-design/bin/
install -m 0644 "$repo"/deploy/quadlet/* /etc/containers/systemd/
install -m 0644 "$repo"/deploy/systemd/* /etc/systemd/system/
umask 077
temp="$(mktemp /etc/mae-storm-design/.host.XXXXXXXX)"
trap 'rm -f -- "$temp"' EXIT
printf 'DESIGN_PROJECT_ID=%s\nDESIGN_BACKUP_BUCKET=%s\n' "$project" "$bucket" > "$temp"
mv -fT -- "$temp" /etc/mae-storm-design/host.env
systemctl daemon-reload
for unit in mae-storm-design.service mae-storm-design-db.service mae-storm-design-backup.timer; do
    systemctl cat "$unit" >/dev/null
done
