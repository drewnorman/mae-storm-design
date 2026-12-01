#!/usr/bin/env bash
set -euo pipefail

container_name() {
    case "$1" in
        mae-storm-eats|mae-storm-eats-db|mae-storm-design|mae-storm-design-db)
            printf '%s-%s\n' "$DRILL_PREFIX" "$1"
            ;;
        "$DRILL_PREFIX"-restore) printf '%s\n' "$1" ;;
        *) echo "Unexpected drill container: $1" >&2; return 1 ;;
    esac
}

run_container() {
    local role="$1" name network image root
    name="$(container_name "$role")"
    case "$role" in
        mae-storm-eats*) root="$MAE_STORM_EATS_SHARED_ROOT"; network="$DRILL_PREFIX-eats" ;;
        mae-storm-design*) root="$MAE_STORM_DESIGN_ROOT"; network="$DRILL_PREFIX-design" ;;
    esac

    case "$role" in
        *-db)
            if "$DRILL_PODMAN" container exists "$name"; then return; fi
            "$DRILL_PODMAN" run -d --pull=never --name "$name" --network "$network" \
                --network-alias "$role" --env-file "$root/runtime/database.env" \
                --volume "$name:/var/lib/mysql" "$DRILL_DB_IMAGE" >/dev/null
            ;;
        mae-storm-eats)
            image="$(sed -n 's/^Image=//p' "$MAE_STORM_EATS_QUADLET_PATH")"
            "$DRILL_PODMAN" run -d --replace --pull=never --name "$name" --network "$network" \
                --env-file "$root/runtime/wordpress.env" --publish "127.0.0.1:$DRILL_EATS_PORT:80" \
                --volume "$root/uploads:/var/www/html/wp-content/uploads:Z" \
                --volume "$root/runtime:/run/secrets:ro,Z" "$image" >/dev/null
            ;;
        mae-storm-design)
            image="$(sed -n 's/^Image=//p' "$MAE_STORM_DESIGN_QUADLET_DIR/90-release.conf")"
            "$DRILL_PODMAN" run -d --replace --pull=never --name "$name" --network "$network" \
                --env-file "$root/runtime/wordpress.env" --publish "127.0.0.1:$DRILL_DESIGN_PORT:80" \
                --volume "$root/uploads:/var/www/html/wp-content/uploads:Z" "$image" >/dev/null
            ;;
    esac
}

# Run production commands through adapters for the host-specific edges. All
# app processes, HTTPS traffic, SQL and upload data are real.
case "${0##*/}" in
    systemctl)
        # Systemd launches units from the manager, outside the caller's file descriptors.
        exec 9>&-
        case "$1 ${2:-}" in
            'daemon-reload ') exit ;;
            'start mae-storm-eats-secrets.service'|'enable --now') exit ;;
            'start mae-storm-eats-db.service'|'start mae-storm-design-db.service'|\
            'restart mae-storm-eats.service'|'restart mae-storm-design.service')
                run_container "${2%.service}"
                ;;
            'stop '*)
                shift
                for unit; do "$DRILL_PODMAN" rm -f --ignore "$(container_name "${unit%.service}")" >/dev/null; done
                ;;
            *) echo "Unexpected drill systemctl command: $*" >&2; exit 1 ;;
        esac
        exit
        ;;
    podman)
        case "$1" in
            pull)
                case "$2" in
                    "$DRILL_EATS_OLD"|"$DRILL_EATS_NEW"|"$DRILL_DESIGN_OLD"|"$DRILL_DESIGN_NEW")
                        exec "$DRILL_PODMAN" image exists "$2"
                        ;;
                esac
                ;;
            exec)
                shift
                flags=()
                while [[ "$1" == -* ]]; do
                    case "$1" in
                        -i) flags+=("$1"); shift ;;
                        --user) flags+=("$1" "$2"); shift 2 ;;
                        *) echo "Unexpected drill podman exec flag: $1" >&2; exit 1 ;;
                    esac
                done
                mapped="$(container_name "$1")"
                shift
                exec "$DRILL_PODMAN" exec "${flags[@]}" "$mapped" "$@"
                ;;
            image)
                [[ "$2" == inspect ]]
                exec "$DRILL_PODMAN" "$@"
                ;;
            inspect)
                args=("$@")
                args[-1]="$(container_name "${args[-1]}")"
                exec "$DRILL_PODMAN" "${args[@]}"
                ;;
        esac
        echo "Unexpected drill podman command: $*" >&2
        exit 1
        ;;
    curl)
        args=()
        while (( $# )); do
            if [[ "$1" == --resolve && "$2" == eats.maestorm.com:443:127.0.0.1 ]]; then
                args+=(--connect-to "eats.maestorm.com:443:127.0.0.1:$DRILL_TLS_PORT"
                    --cacert "$DRILL_CA" --noproxy '*')
                shift 2
            else
                args+=("$1")
                shift
            fi
        done
        exec "$DRILL_CURL" "${args[@]}"
        ;;
    gcloud)
        case "$1 $2" in
            'storage cp') cp -- "$3" "$DRILL_TMP/eats-upload.tar.gz" ;;
            'logging write') printf '%s\n' "$*" >"$DRILL_TMP/eats-backup.log" ;;
            *) echo "Unexpected drill gcloud command: $*" >&2; exit 1 ;;
        esac
        exit
        ;;
esac

check_origin() {
    local host="$1" path="$2"
    shift 2
    "$DRILL_CURL" --fail --silent --show-error --max-time 4 --noproxy '*' \
        --cacert "$DRILL_CA" --connect-to "$host:443:127.0.0.1:$DRILL_TLS_PORT" \
        "$@" "https://$host$path"
}

check_http_redirect() {
    local host="$1" path="$2"
    "$DRILL_CURL" --fail --silent --show-error --max-time 4 --noproxy '*' \
        --connect-to "$host:80:127.0.0.1:$DRILL_HTTP_PORT" \
        --output /dev/null --write-out '%{http_code} %{redirect_url}' "http://$host$path"
}

while_peer_serves() {
    local host="$1" child http_status count=0 failed=0 status=0
    shift
    timeout --kill-after=5s 240s "$@" &
    child=$!
    while kill -0 "$child" 2>/dev/null; do
        if ! http_status="$(check_origin "$host" /wp-login.php --output /dev/null --write-out '%{http_code}')" \
            || [[ "$http_status" != 200 ]]; then
            failed=1
        fi
        (( count += 1 ))
        sleep 0.2
    done
    wait "$child" || status=$?
    if (( failed || status || ! count )); then
        printf '%s failed the operation or the peer HTTPS check (%s probe attempts).\n' "$host" "$count" >&2
        return 1
    fi
    printf '%s served all %s HTTPS probes while %s ran.\n' "$host" "$count" "${1##*/}"
}

design_root="$(cd -- "$(dirname -- "$0")/.." && pwd)"
eats_root="$(realpath -- "${1:?usage: tests/shared-host.sh EATS_CHECKOUT [DESIGN_IMAGE]}")"
design_base="${2:-localhost/mae-storm-design:release-smoke}"
eats_repository=ghcr.io/drewnorman/mae-storm-eats
test -f "$eats_root/config/production/sites/eats.caddy"
DRILL_PODMAN="$(type -P podman)"
DRILL_CURL="$(type -P curl)"
DRILL_TMP="$(mktemp -d)"
DRILL_PREFIX="mae-shared-${DRILL_TMP##*.}"
export DRILL_PODMAN DRILL_CURL DRILL_TMP DRILL_PREFIX
DRILL_PREFIX="${DRILL_PREFIX,,}"
DRILL_DB_IMAGE="$(sed -n 's/^Image=//p' "$design_root/deploy/quadlet/mae-storm-design-db.container")"
export DRILL_DB_IMAGE
caddy_image="$(sed -n 's/^Image=//p' "$eats_root/deploy/quadlet/mae-storm-eats-proxy.container")"
export MAE_STORM_DESIGN_IMAGE_REPOSITORY="localhost/$DRILL_PREFIX-design"
caddy="$DRILL_PREFIX-caddy"
restore_db="$DRILL_PREFIX-restore"
cleanup() {
    local status=$?
    if (( status != 0 )); then
        for name in "$caddy" "$(container_name mae-storm-eats)" "$(container_name mae-storm-design)"; do
            if "$DRILL_PODMAN" container exists "$name"; then
                "$DRILL_PODMAN" logs --tail 12 "$name" >&2 || true
            fi
        done
    fi
    "$DRILL_PODMAN" rm -f --ignore "$caddy" "$restore_db" \
        "$(container_name mae-storm-eats)" "$(container_name mae-storm-eats-db)" \
        "$(container_name mae-storm-design)" "$(container_name mae-storm-design-db)" >/dev/null || true
    for volume in "$restore_db" "$(container_name mae-storm-eats-db)" "$(container_name mae-storm-design-db)"; do
        if "$DRILL_PODMAN" volume exists "$volume"; then "$DRILL_PODMAN" volume rm "$volume" >/dev/null || true; fi
    done
    "$DRILL_PODMAN" network rm "$DRILL_PREFIX-eats" "$DRILL_PREFIX-design" >/dev/null 2>&1 || true
    "$DRILL_PODMAN" image rm --ignore "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:old" \
        "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:new" >/dev/null || true
    rm -rf -- "$DRILL_TMP" 2>/dev/null || "$DRILL_PODMAN" unshare rm -rf -- "$DRILL_TMP"
}
trap cleanup EXIT

read -r DRILL_HTTP_PORT DRILL_TLS_PORT DRILL_EATS_PORT DRILL_DESIGN_PORT < <(python3 - <<'PY'
import socket

ports = [socket.socket(socket.AF_INET, socket.SOCK_STREAM) for _ in range(4)]
for listener in ports:
    listener.bind(("127.0.0.1", 0))
print(*(listener.getsockname()[1] for listener in ports))
PY
)
export DRILL_HTTP_PORT DRILL_TLS_PORT DRILL_EATS_PORT DRILL_DESIGN_PORT

export MAE_STORM_EATS_SHARED_ROOT="$DRILL_TMP/eats"
export MAE_STORM_EATS_QUADLET_PATH="$DRILL_TMP/eats/wordpress.container"
export MAE_STORM_EATS_BIN_DIR="$DRILL_TMP/eats/bin"
export MAE_STORM_DESIGN_ROOT="$DRILL_TMP/design"
export MAE_STORM_DESIGN_QUADLET_DIR="$DRILL_TMP/design/wordpress.container.d"
export MAE_STORM_DESIGN_ORIGIN="http://127.0.0.1:$DRILL_DESIGN_PORT"
export MAE_STORM_DESIGN_HTTP_HOST=maestormdesign.com
export MAE_STORM_DESIGN_DB_CONTAINER=mae-storm-design-db
export DRILL_CA="$DRILL_TMP/caddy-data/caddy/pki/authorities/local/root.crt"
design_ops="$DRILL_TMP/design-ops"

mkdir -p "$design_ops" "$DRILL_TMP/bin" "$DRILL_TMP/caddy/sites" "$DRILL_TMP/caddy-data" \
    "$MAE_STORM_EATS_SHARED_ROOT"/{uploads,runtime} "$MAE_STORM_EATS_BIN_DIR" \
    "$MAE_STORM_DESIGN_ROOT"/{uploads,runtime,releases,backups}
# Model the existing Eats uploads tree on the shared host. The container
# entrypoint assigns the mounted folders to www-data before WP-CLI starts.
mkdir -p "$MAE_STORM_EATS_SHARED_ROOT/uploads/$(date -u +%Y/%m)"
cp -- "$design_root/scripts/production/"{deploy,rollback,backup,restore}.sh "$design_ops/"
for adapter in systemctl podman curl gcloud; do
    ln -s "$design_root/tests/shared-host.sh" "$DRILL_TMP/bin/$adapter"
done
for helper in backup smoke; do
    ln -s "$eats_root/scripts/production/$helper.sh" "$MAE_STORM_EATS_BIN_DIR/$helper"
done
cp -- "$eats_root/deploy/quadlet/mae-storm-eats.container" "$MAE_STORM_EATS_QUADLET_PATH"

cat >"$MAE_STORM_EATS_SHARED_ROOT/runtime/database.env" <<'ENV'
MARIADB_DATABASE=wordpress
MARIADB_USER=wordpress
MARIADB_PASSWORD=eats-disposable-db
MARIADB_ROOT_PASSWORD=eats-disposable-root
ENV
cat >"$MAE_STORM_DESIGN_ROOT/runtime/database.env" <<'ENV'
MARIADB_DATABASE=wordpress
MARIADB_USER=wordpress
MARIADB_PASSWORD=design-disposable-db
MARIADB_ROOT_PASSWORD=design-disposable-root
ENV
cat >"$MAE_STORM_EATS_SHARED_ROOT/runtime/wordpress.env" <<'ENV'
WORDPRESS_DB_HOST=mae-storm-eats-db
WORDPRESS_DB_NAME=wordpress
WORDPRESS_DB_USER=wordpress
WORDPRESS_DB_PASSWORD=eats-disposable-db
MAE_STORM_EATS_SITE_URL=https://eats.maestorm.com
MAE_STORM_EATS_SITE_TITLE=Mae-Storm-Eats-Drill
MAE_STORM_EATS_ADMIN_USER=drill-admin
MAE_STORM_EATS_ADMIN_PASSWORD=eats-disposable-admin
MAE_STORM_EATS_ADMIN_EMAIL=eats-admin@example.invalid
MAE_STORM_EATS_IMPORTER_EMAIL=eats-importer@example.invalid
MAE_STORM_EATS_SHARED_PASSWORD=eats-disposable-frontend
MAE_STORM_EATS_BACKUP_BUCKET=local-drill
ENV
cat >"$MAE_STORM_DESIGN_ROOT/runtime/wordpress.env" <<'ENV'
WORDPRESS_DB_HOST=mae-storm-design-db
WORDPRESS_DB_NAME=wordpress
WORDPRESS_DB_USER=wordpress
WORDPRESS_DB_PASSWORD=design-disposable-db
MAE_STORM_DESIGN_SITE_URL=https://maestormdesign.com
MAE_STORM_DESIGN_ADMIN_USER=drill-admin
MAE_STORM_DESIGN_ADMIN_PASSWORD=design-disposable-admin
MAE_STORM_DESIGN_ADMIN_EMAIL=design-admin@example.invalid
ENV

{
    printf '{\n\tlocal_certs\n\tskip_install_trust\n\tdefault_bind 127.0.0.1\n'
    printf '\thttp_port %s\n\thttps_port %s\n}\n\n' "$DRILL_HTTP_PORT" "$DRILL_TLS_PORT"
    cat "$eats_root/config/production/Caddyfile"
} >"$DRILL_TMP/caddy/Caddyfile"
sed "s/127.0.0.1:8080/127.0.0.1:$DRILL_EATS_PORT/" "$eats_root/config/production/sites/eats.caddy" \
    >"$DRILL_TMP/caddy/sites/eats.caddy"
sed "s/127.0.0.1:8081/127.0.0.1:$DRILL_DESIGN_PORT/" "$design_root/deploy/caddy/mae-storm-design.caddy" \
    >"$DRILL_TMP/caddy/sites/design.caddy"

for image in "$caddy_image" "$DRILL_DB_IMAGE" "$eats_repository:0.10.0" "$eats_repository:0.10.1"; do
    "$DRILL_PODMAN" image exists "$image" || "$DRILL_PODMAN" pull "$image" >/dev/null
done
DRILL_EATS_OLD="$eats_repository@$("$DRILL_PODMAN" image inspect --format '{{.Digest}}' "$eats_repository:0.10.0")"
DRILL_EATS_NEW="$eats_repository@$("$DRILL_PODMAN" image inspect --format '{{.Digest}}' "$eats_repository:0.10.1")"

export DRILL_EATS_OLD DRILL_EATS_NEW

# Distinct test manifests exercise digest selection without publishing CI images.
old_revision="$(printf '1%.0s' {1..40})"
new_revision="$(printf '2%.0s' {1..40})"
mkdir "$DRILL_TMP/image"
cat >"$DRILL_TMP/image/Containerfile" <<'DOCKER'
ARG BASE
FROM ${BASE}
DOCKER
"$DRILL_PODMAN" build --quiet --pull=never --build-arg "BASE=$design_base" \
    --label "org.opencontainers.image.revision=$old_revision" \
    --tag "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:old" "$DRILL_TMP/image" >/dev/null
"$DRILL_PODMAN" build --quiet --pull=never --build-arg "BASE=$design_base" \
    --label "org.opencontainers.image.revision=$new_revision" \
    --tag "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:new" "$DRILL_TMP/image" >/dev/null
DRILL_DESIGN_OLD="$MAE_STORM_DESIGN_IMAGE_REPOSITORY@$("$DRILL_PODMAN" image inspect --format '{{.Digest}}' "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:old")"
DRILL_DESIGN_NEW="$MAE_STORM_DESIGN_IMAGE_REPOSITORY@$("$DRILL_PODMAN" image inspect --format '{{.Digest}}' "$MAE_STORM_DESIGN_IMAGE_REPOSITORY:new")"
export DRILL_DESIGN_OLD DRILL_DESIGN_NEW
[[ "$DRILL_DESIGN_OLD" != "$DRILL_DESIGN_NEW" ]]

"$DRILL_PODMAN" network create "$DRILL_PREFIX-eats" >/dev/null
"$DRILL_PODMAN" network create "$DRILL_PREFIX-design" >/dev/null
"$DRILL_PODMAN" run -d --pull=never --name "$caddy" --network host \
    --volume "$DRILL_TMP/caddy:/etc/caddy:ro,Z" --volume "$DRILL_TMP/caddy-data:/data:Z" \
    "$caddy_image" >/dev/null
for _ in {1..30}; do
    if [[ -f "$DRILL_CA" ]]; then break; fi
    sleep 1
done
test -s "$DRILL_CA"

export PATH="$DRILL_TMP/bin:$PATH"
infra_sha="$(printf '3%.0s' {1..40})"
"$eats_root/scripts/production/deploy.sh" 0.10.0 "$DRILL_EATS_OLD" "$infra_sha"
while_peer_serves eats.maestorm.com "$design_ops/deploy.sh" "$DRILL_DESIGN_OLD" "$old_revision"
while_peer_serves eats.maestorm.com "$design_ops/deploy.sh" "$DRILL_DESIGN_NEW" "$new_revision"
while_peer_serves eats.maestorm.com "$design_ops/rollback.sh"
grep -Fxq "$DRILL_DESIGN_OLD"$'\t'"$old_revision" "$MAE_STORM_DESIGN_ROOT/releases/deployed"
while_peer_serves maestormdesign.com "$eats_root/scripts/production/deploy.sh" 0.10.1 "$DRILL_EATS_NEW" "$infra_sha"
while_peer_serves maestormdesign.com "$eats_root/scripts/production/deploy.sh" 0.10.0 "$DRILL_EATS_OLD" "$infra_sha"
grep -Fxq "IMAGE=$DRILL_EATS_OLD" "$MAE_STORM_EATS_SHARED_ROOT/releases/deployed.env"

check_origin maestormdesign.com / >"$DRILL_TMP/design-page"
grep -Fq 'Mae Storm Design' "$DRILL_TMP/design-page"
check_origin eats.maestorm.com /wp-login.php >/dev/null
query='ref=one%2Ftwo&ref=three'
for alias in maestorm.design www.maestorm.design www.maestormdesign.com; do
    result="$(check_origin "$alias" '/wp-login.php?drill=1' --output /dev/null --write-out '%{http_code} %{redirect_url}')"
    test "$result" = '301 https://maestormdesign.com/wp-login.php?drill=1'
done
for host in maestorm.design maestormdesign.com www.maestorm.design www.maestormdesign.com; do
    result="$(check_origin "$host" "/home?$query" --output /dev/null --write-out '%{http_code} %{redirect_url}')"
    test "$result" = "301 https://maestormdesign.com/?$query"
    test "$(check_http_redirect "$host" "/home?$query")" = "$result"
    result="$(check_origin "$host" /home --output /dev/null --write-out '%{http_code} %{redirect_url}')"
    test "$result" = '301 https://maestormdesign.com/'
    for path in /sitemap.xml /wp-sitemap.xml; do
        result="$(check_origin "$host" "$path?$query" --output /dev/null --write-out '%{http_code} %{redirect_url}')"
        test "$result" = "301 https://maestormdesign.com/sitemap_index.xml?$query"
        test "$(check_http_redirect "$host" "$path?$query")" = "$result"
    done
    for path in presentations blog-headers hand-lettering motion-graphics live-events email print websites social-media; do
        result="$(check_origin "$host" "/home/$path?$query" --output /dev/null --write-out '%{http_code} %{redirect_url}')"
        test "$result" = "301 https://maestormdesign.com/case-studies/?$query"
        test "$(check_http_redirect "$host" "/home/$path?$query")" = "$result"
    done
done

sha256sum "$DRILL_CA" >"$DRILL_TMP/ca.sha256"
"$DRILL_PODMAN" restart "$caddy" >/dev/null
for _ in {1..20}; do
    if check_origin eats.maestorm.com /wp-login.php >/dev/null 2>&1 \
        && check_origin maestormdesign.com / >/dev/null 2>&1; then break; fi
    sleep 1
done
check_origin eats.maestorm.com /wp-login.php >/dev/null
check_origin maestormdesign.com / >/dev/null
sha256sum --check "$DRILL_TMP/ca.sha256"
printf '%s\n' 'Both sites returned after restarting the same Caddy container with its persistent configuration and CA.'

"$DRILL_PODMAN" exec "$(container_name mae-storm-design)" wp --allow-root --path=/var/www/html \
    post create --post_type=post --post_status=publish --post_title='Design restore fixture' --porcelain >/dev/null
"$DRILL_PODMAN" exec --user www-data "$(container_name mae-storm-design)" sh -c \
    'printf "%s\n" "Design upload fixture" > /var/www/html/wp-content/uploads/design-drill.txt'
archive="$("$design_ops/backup.sh")"

"$DRILL_PODMAN" run -d --pull=never --name "$restore_db" --network none \
    --label org.maestorm.design.restore=true \
    --env-file "$MAE_STORM_DESIGN_ROOT/runtime/database.env" \
    --volume "$restore_db:/var/lib/mysql" "$DRILL_DB_IMAGE" >/dev/null
for _ in {1..60}; do
    if "$DRILL_PODMAN" exec "$restore_db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
    sleep 1
done
"$DRILL_PODMAN" exec "$restore_db" healthcheck.sh --connect --innodb_initialized
"$design_ops/restore.sh" "$archive" "$restore_db" "$DRILL_TMP/restore-uploads"
"$DRILL_PODMAN" exec "$restore_db" sh -ec '
    export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    mariadb --user=root --database="$MARIADB_DATABASE" --batch --skip-column-names \
        --execute="SELECT post_title FROM wp_posts WHERE post_title = '\''Design restore fixture'\''"
' >"$DRILL_TMP/restore-post"
grep -Fxq 'Design restore fixture' "$DRILL_TMP/restore-post"
cmp "$MAE_STORM_DESIGN_ROOT/uploads/design-drill.txt" "$DRILL_TMP/restore-uploads/design-drill.txt"
check_origin maestormdesign.com / >/dev/null
check_origin eats.maestorm.com /wp-login.php >/dev/null
printf '%s\n' 'Shared-host drill passed, including both rollbacks, persistent Caddy restart, alias redirects, and an isolated Design SQL and uploads restore.'
