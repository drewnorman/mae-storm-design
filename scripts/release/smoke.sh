#!/usr/bin/env bash
set -euo pipefail

image="${1:?usage: smoke.sh IMAGE}"
engine="${CONTAINER_ENGINE:-docker}"
db_image=docker.io/library/mariadb:11.4.8@sha256:bc474f00629f0123c10f9e1bca193a45d18af15a274cf0656acda64f1086c3b6
test_dir="$(mktemp -d)"
name="design-release-${test_dir##*.}"
db="$name-db"
app="$name-app"

cleanup() {
    local result=$?
    if (( result != 0 )); then
        "$engine" logs "$app" >&2 || true
        "$engine" logs "$db" >&2 || true
    fi
    "$engine" rm -fv "$app" "$db" >/dev/null 2>&1 || true
    "$engine" network rm "$name" >/dev/null 2>&1 || true
    rm -rf -- "$test_dir"
}
trap cleanup EXIT

"$engine" network create "$name" >/dev/null
"$engine" run -d --name "$db" --network "$name" \
    -e MARIADB_DATABASE=wordpress -e MARIADB_USER=wordpress \
    -e MARIADB_PASSWORD=disposable-db-user -e MARIADB_ROOT_PASSWORD=disposable-db-root "$db_image" >/dev/null
for attempt in {1..60}; do
    if "$engine" exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi
    sleep 1
done
"$engine" exec "$db" healthcheck.sh --connect --innodb_initialized
"$engine" run -d --name "$app" --network "$name" -p 127.0.0.1::80 \
    -e WORDPRESS_DB_HOST="$db" -e WORDPRESS_DB_NAME=wordpress \
    -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=disposable-db-user "$image" >/dev/null

address="$("$engine" port "$app" 80/tcp)"
site_url="http://$address"
for attempt in {1..60}; do
    if curl -sS -o /dev/null "$site_url/wp-admin/install.php" 2>/dev/null; then break; fi
    sleep 1
done
curl -fsS -o /dev/null "$site_url/wp-admin/install.php"

"$engine" exec \
    -e MAE_STORM_DESIGN_SITE_URL="$site_url" \
    -e MAE_STORM_DESIGN_ADMIN_USER=design-admin \
    -e MAE_STORM_DESIGN_ADMIN_EMAIL=design@example.test \
    -e MAE_STORM_DESIGN_ADMIN_PASSWORD=disposable-site-admin "$app" initialize.sh
wp=("$engine" exec "$app" wp --allow-root)
"${wp[@]}" plugin is-active mae-storm-design
"${wp[@]}" theme is-active mae-storm-design
post_id="$("${wp[@]}" post create --post_type=page --post_status=publish \
    --post_title='Release smoke page' --post_content='Release fixture rendered by Timber' --porcelain)"
url="$("${wp[@]}" post url "$post_id")"
curl -fsS "$site_url/wp-json/wp/v2/pages/$post_id" -o "$test_dir/rest"
grep -Fq "Release smoke page" "$test_dir/rest"
curl -fsS "$url" -o "$test_dir/page"
grep -Fq 'Release fixture rendered by Timber' "$test_dir/page"
for extension in css js; do
    asset="/wp-content/themes/mae-storm-design/assets/dist/app.$extension"
    grep -Fq "$asset" "$test_dir/page"
    curl -fsS "$site_url$asset" -o "$test_dir/app.$extension"
    "$engine" exec "$app" cat "/var/www/html$asset" | cmp - "$test_dir/app.$extension"
    test -s "$test_dir/app.$extension"
done
printf '%s\n' 'Release image passed WordPress, Timber and HTTP asset checks.'
