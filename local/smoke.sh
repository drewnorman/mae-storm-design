#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

scratch="$(mktemp -d)"
export MAE_STORM_DESIGN_DEV_PROJECT="mae-storm-design-smoke-$$"
export MAE_STORM_DESIGN_DEV_HOST="wordpress.$MAE_STORM_DESIGN_DEV_PROJECT.localhost"
export MAE_STORM_DESIGN_DEV_ADMIN_USER=smoke-admin
export MAE_STORM_DESIGN_DEV_ADMIN_PASSWORD=initial-smoke-password
export MAE_STORM_DESIGN_DEV_ADMIN_EMAIL=initial@mae-storm-design.localhost

cleanup() {
  local status=$?
  local/compose.sh down -v >/dev/null || status=1
  rm -rf -- "$scratch"
  exit "$status"
}
trap cleanup EXIT

local/up.sh --detach
local/compose.sh exec -T wordpress php /dev/stdin customize < local/smoke-wordpress.php > "$scratch/before.json"

local/up.sh --detach
local/compose.sh exec -T wordpress php /dev/stdin < local/smoke-wordpress.php > "$scratch/after.json"
cmp "$scratch/before.json" "$scratch/after.json"

page_id="$(php -r 'echo json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR)["page"];' "$scratch/after.json")"
url="http://$MAE_STORM_DESIGN_DEV_HOST"
assets_path='/wp-content/themes/mae-storm-design/assets/dist'
fetch=(curl --fail --silent --show-error --noproxy '*' --resolve "$MAE_STORM_DESIGN_DEV_HOST:80:127.0.0.1" --max-time 15)

expect() {
  if ! grep -Fq -- "$1" "$2"; then
    printf 'Expected %s in %s\n' "$1" "${2##*/}" >&2
    exit 1
  fi
}

admin_redirect="$("${fetch[@]}" "$url/wp-admin/" -o /dev/null -w '%{redirect_url}')"
[[ "$admin_redirect" == "$url/wp-login.php?"* ]]

"${fetch[@]}" --location "$url/?page_id=$page_id" -o "$scratch/page.html"
expect '<main id="content"' "$scratch/page.html"
expect '<h1>Edited sample page</h1>' "$scratch/page.html"
if ! grep -Eq '<p([[:space:]][^>]*)?>Local Timber smoke content\.</p>' "$scratch/page.html"; then
  echo 'Expected the WordPress paragraph block to render as HTML.' >&2
  sed -n '/<article>/,/<\/article>/p' "$scratch/page.html" >&2
  exit 1
fi

"${fetch[@]}" "$url/" -o "$scratch/home.html"
expect 'Hello world!' "$scratch/home.html"

for asset in app.css app.js; do
  expect "$url$assets_path/$asset?ver=" "$scratch/page.html"
  "${fetch[@]}" "$url$assets_path/$asset" -o "$scratch/$asset"
  cmp "themes/mae-storm-design/assets/dist/$asset" "$scratch/$asset"
done

echo 'Local Traefik routing, WordPress admin redirect, Timber page, assets, and setup rerun passed.'
