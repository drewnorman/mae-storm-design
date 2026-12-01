#!/usr/bin/env bash
set -euo pipefail

root="${MAE_STORM_DESIGN_ROOT:-/var/lib/shared/mae-storm-design}"
quadlet="${MAE_STORM_DESIGN_QUADLET_DIR:-/etc/containers/systemd/mae-storm-design.container.d}"
repository="${MAE_STORM_DESIGN_IMAGE_REPOSITORY:-ghcr.io/drewnorman/mae-storm-design}"
origin="${MAE_STORM_DESIGN_ORIGIN:-http://127.0.0.1:8081}"
site_host="${MAE_STORM_DESIGN_HTTP_HOST:-maestormdesign.com}"
app=mae-storm-design
db=mae-storm-design-db
releases="$root/releases"
unit_override="$quadlet/90-release.conf"
current="$releases/deployed"
previous="$releases/previous"
marker="$releases/launch-enabled"

umask 077
exec 9>"$releases/operation.lock"
flock 9
if [[ "$#" = 1 && "$1" == --previous ]]; then
    if [[ ! -f "$previous" ]]; then
        echo 'Design has no recorded previous release.' >&2
        exit 1
    fi
    IFS=$'\t' read -r image revision < "$previous"
else
    image="${1:?usage: deploy.sh IMAGE_DIGEST GIT_SHA}"
    revision="${2:?full Git SHA is required}"
    [[ "$#" = 2 ]]
fi
[[ "$image" == "$repository@"* && "${image#"$repository@"}" =~ ^sha256:[0-9a-f]{64}$ ]]
[[ "$revision" =~ ^[0-9a-f]{40}$ ]]

podman pull "$image" 9>&-
[[ "$(podman image inspect --format '{{ index .Config.Labels "org.opencontainers.image.revision" }}' "$image")" == "$revision" ]]
install -d -m 0755 "$quadlet"
staging="$(mktemp -d "$releases/.deploy.XXXXXXXX")"
temp="$(mktemp "$quadlet/.release.XXXXXXXX")"
cp -p -- "$current" "$staging/deployed.old" 2>/dev/null || test ! -e "$current"
if [[ -e "$unit_override" ]]; then cp -p -- "$unit_override" "$staging/old.conf"; fi
if [[ -e "$marker" ]]; then touch "$staging/had-marker"; fi

cleanup() {
    local result=$?
    trap - EXIT
    if (( result != 0 )); then
        printf '%s\n' 'Design deployment failed. Reinstating its prior service configuration.' >&2
        if [[ -f "$staging/old.conf" ]]; then
            if ! install -m 0644 "$staging/old.conf" "$temp" ||
                ! mv -fT -- "$temp" "$unit_override"; then
                printf '%s\n' 'Could not restore the prior Design image override.' >&2
            fi
        else
            rm -f -- "$unit_override"
        fi
        systemctl daemon-reload 9>&- || true
        if [[ -f "$staging/had-marker" ]]; then
            systemctl restart "$app.service" 9>&- || true
        else
            rm -f -- "$marker"
            systemctl stop "$app.service" "$db.service" 9>&- || true
        fi
    fi
    rm -f -- "$temp"
    rm -rf -- "$staging"
    exit "$result"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Stage within the target filesystem so the override is replaced atomically.
printf '[Container]\nImage=%s\n' "$image" > "$temp"
chmod 0644 "$temp"
mv -fT -- "$temp" "$unit_override"
touch "$marker"
systemctl daemon-reload 9>&-
systemctl start "$db.service" 9>&-
for _ in {1..60}; do
    if podman exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
    sleep 1
done
podman exec "$db" healthcheck.sh --connect --innodb_initialized
systemctl restart "$app.service" 9>&-
for _ in {1..60}; do
    if curl -sS -o /dev/null --max-time 2 "$origin/wp-admin/install.php" 2>/dev/null; then break; fi
    sleep 1
done
podman exec "$app" initialize.sh 9>&-

http=(curl -fsS --max-time 15 -H "Host: $site_host" -H 'X-Forwarded-Proto: https')
for path in / /wp-content/themes/mae-storm-design/assets/dist/app.css /wp-content/themes/mae-storm-design/assets/dist/app.js; do
    test "$("${http[@]}" --write-out '%{http_code}' -o "$staging/response" "$origin$path")" = 200
    test -s "$staging/response"
done

printf '%s\t%s\n' "$image" "$revision" > "$staging/deployed"
if [[ -f "$staging/deployed.old" ]] && ! cmp -s "$staging/deployed.old" "$staging/deployed"; then
    mv -fT -- "$staging/deployed.old" "$previous"
fi
mv -fT -- "$staging/deployed" "$current"
trap - EXIT INT TERM
rm -rf -- "$staging"
printf 'Design serving %s (%s)\n' "$image" "$revision"
