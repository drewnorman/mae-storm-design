#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.."
fonts_dir=themes/mae-storm-design/assets/fonts
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
archive="${1:-$scratch/clash-display.zip}"
if (( $# == 0 )); then
    curl --fail --silent --show-error --location --retry 2 --max-time 60 \
        https://api.fontshare.com/v2/fonts/download/clash-display -o "$archive"
fi

extract() {
    php -r '
        $zip = new ZipArchive();
        if ($zip->open($argv[1]) !== true) exit(1);
        $entry = $zip->getFromName("ClashDisplay_Complete/" . $argv[2]);
        if ($entry === false) exit(1);
        fwrite(STDOUT, $entry);
    ' "$archive" "$1" > "$scratch/$2"
}

extract Fonts/WEB/fonts/ClashDisplay-Regular.woff2 clash-display-regular.woff2
extract Fonts/WEB/fonts/ClashDisplay-Bold.woff2 clash-display-bold.woff2
extract License/FFL.txt clash-display-ffl.txt
(
    cd -- "$scratch"
    sha256sum --check --status <<'CHECKSUMS'
83d63947984877131473081b396aa65530f1c8429741bfdd93284a2a67dd3c0c  clash-display-regular.woff2
aee84bf2818acb62280d04e7e1cf5d9d704c6b65e0930385709b9805fe470331  clash-display-bold.woff2
CHECKSUMS
)
mkdir -p "$fonts_dir"
install -m 0644 "$scratch/"{clash-display-regular.woff2,clash-display-bold.woff2,clash-display-ffl.txt} "$fonts_dir/"
