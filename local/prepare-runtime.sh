#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
runtime=dist/local-runtime
mkdir -p "$runtime"
work=$(mktemp -d "$runtime/.download.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT

fetch() {
  local url="$1" checksum="$2" target="$3"
  curl --fail --silent --show-error --location --retry 2 "$url" -o "$target"
  printf '%s  %s\n' "$checksum" "$target" | sha256sum -c --status
}

plugin() {
  local slug="$1" version="$2" checksum="$3"
  if [[ -f "$runtime/$slug/.mae-version" && $(cat "$runtime/$slug/.mae-version") == "$version" ]]; then
    return
  fi
  fetch "https://downloads.wordpress.org/plugin/$slug.$version.zip" "$checksum" "$work/$slug.zip"
  php -r '$zip = new ZipArchive(); exit($zip->open($argv[1]) === true && $zip->extractTo($argv[2]) ? 0 : 1);' "$work/$slug.zip" "$work"
  printf '%s\n' "$version" > "$work/$slug/.mae-version"
  rm -rf -- "$runtime/$slug"
  mv "$work/$slug" "$runtime/"
}

plugin forminator 1.58.6 1c40062413b33f0a6c4d4eb7ca6f14e643f60512976544b576b490950eee933c
plugin wordpress-seo 28.9 1f1af9d3dff70288b37e6edc04e27cff4979b258f62960c0b91c092614bf2301
if [[ ! -x "$runtime/wp" ]]; then
  fetch https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c "$work/wp"
  chmod 0755 "$work/wp"
  mv "$work/wp" "$runtime/wp"
fi
