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
wp=("$engine" exec --user www-data "$app" wp)
"${wp[@]}" plugin is-active mae-storm-design
"${wp[@]}" plugin is-active forminator
"${wp[@]}" plugin is-active wordpress-seo
test "$("${wp[@]}" plugin get forminator --field=version)" = 1.58.6
test "$("${wp[@]}" plugin get wordpress-seo --field=version)" = 28.9
"${wp[@]}" theme is-active mae-storm-design
curl -fsS "$site_url/wp-content/themes/mae-storm-design/screenshot.jpg" -o "$test_dir/screenshot.jpg"
cmp themes/mae-storm-design/screenshot.jpg "$test_dir/screenshot.jpg"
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
editor='/wp-content/plugins/mae-storm-design/build/index.js'
curl -fsS "$site_url$editor" -o "$test_dir/editor.js"
test -s "$test_dir/editor.js"
"$engine" exec "$app" test -s /var/www/html/wp-content/plugins/mae-storm-design/build/index.asset.php
printf '%s\n' '<!-- wp:paragraph -->' '<p>Disposable privacy policy.</p>' '<!-- /wp:paragraph -->' |
    "$engine" exec --user www-data -i "$app" sh -c 'cat > /tmp/mae-privacy-smoke.blocks'
"${wp[@]}" mae setup --privacy=/tmp/mae-privacy-smoke.blocks
icon_id="$("${wp[@]}" option get site_icon)"
"${wp[@]}" mae setup
test "$icon_id" = "$("${wp[@]}" option get site_icon)"
curl -fsS "$site_url/" -o "$test_dir/home"
grep -Fq 'Unforgettable Experiences' "$test_dir/home"
"${wp[@]}" eval '
    $icon = wp_get_attachment_metadata((int) get_option("site_icon"));
    if (!isset($icon["sizes"]["site_icon-32"], $icon["sizes"]["site_icon-192"])) {
        WP_CLI::error("Missing WordPress site icon sizes.");
    }
    $home = (int) get_option("page_on_front");
    if (comments_open($home) || pings_open($home) || post_type_supports("page", "comments")) {
        WP_CLI::error("Discussion is still enabled.");
    }
    if (apply_filters("pre_wp_mail", null, []) !== false) {
        WP_CLI::error("Unconfigured mail must not reach the host mailer.");
    }
    foreach (["teen-dating-abuse-helpline-campaign", "ndvh-conference", "lils-legacy-challenge"] as $slug) {
        $post = get_page_by_path($slug, OBJECT, "mae_case_study");
        $blocks = array_values(array_filter(parse_blocks($post->post_content), fn($block) => $block["blockName"] === "mae-storm-design/layout"));
        $gallery = end($blocks);
        $slides = $gallery["innerBlocks"];
        if ($slug === "lils-legacy-challenge") {
            if (empty($slides[1]["attrs"]["expandable"])) WP_CLI::error("Missing email viewer.");
            if (($slides[1]["attrs"]["expandLabel"] ?? "") !== "View full email") WP_CLI::error("Unexpected email preview label.");
        } elseif (empty($gallery["attrs"]["carousel"]) || count($slides) !== 2) {
            WP_CLI::error("Expected a separate two-photo carousel on " . $slug);
        }
    }
'
for prompt in 'First Name' 'Email Address'; do
    grep -Fq "placeholder=\"$prompt\"" "$test_dir/home"
done
if grep -Fq 'name="consent-1"' "$test_dir/home"; then
    echo 'Newsletter signup still requires the old checkbox.' >&2
    exit 1
fi
curl -fsS "$site_url/start-your-project/" -o "$test_dir/inquiry"
grep -Fq 'forminator-button-submit">Get in Touch</button>' "$test_dir/inquiry"
for prompt in 'First Name' 'Last Name' 'Email' 'What are you looking to accomplish?'; do
    grep -Fq "placeholder=\"$prompt\"" "$test_dir/inquiry"
done
grep -Fq 'https://www.instagram.com/maestormdesign/' "$test_dir/home"
grep -Fq 'https://www.linkedin.com/in/maestormdesign/' "$test_dir/home"
curl -fsS "$site_url/privacy-policy/" -o "$test_dir/privacy"
grep -Fq 'Disposable privacy policy.' "$test_dir/privacy"
gala_url="$site_url/case-studies/30th-anniversary-gala/"
gala_id="$("${wp[@]}" post list --post_type=mae_case_study --name=30th-anniversary-gala --field=ID)"
test -z "$("${wp[@]}" eval "echo get_post_meta($gala_id, 'mae_hero_image', true);")"
# Populate the same attachment fields an editor uses, with a disposable image.
"$engine" exec "$app" php -r '$image = new Imagick(); $image->newImage(96, 48, "white", "png"); $image->writeImage("/tmp/cms-fixture.png");'
gala_image="$("${wp[@]}" media import /tmp/cms-fixture.png --porcelain)"
"${wp[@]}" post meta update "$gala_id" mae_hero_image "$gala_image"
"${wp[@]}" post meta update "$gala_id" _thumbnail_id "$gala_image"
"${wp[@]}" theme mod set custom_logo "$gala_image"
"${wp[@]}" mae setup
curl -fsS "$gala_url" -o "$test_dir/gala"
grep -Fq '/uploads/' "$test_dir/gala"
grep -Fq 'fetchpriority="high"' "$test_dir/gala"
"${wp[@]}" mae media optimize "$gala_image"
curl -fsS "$gala_url" -o "$test_dir/gala"
grep -Fq 'type="image/avif"' "$test_dir/gala"
grep -Fq 'type="image/webp"' "$test_dir/gala"
curl -fsS "$site_url/case-studies/" -o "$test_dir/cases"
case_slugs=(30th-anniversary-gala teen-dating-abuse-helpline-campaign ndvh-conference lils-legacy-challenge)
for slug in "${case_slugs[@]}"; do
    printf '%s/case-studies/%s/\n' "$site_url" "$slug"
done > "$test_dir/expected-links"
grep -oE 'class="mae-case-link" href="[^"]+"' "$test_dir/cases" | cut -d '"' -f 4 > "$test_dir/card-links"
diff -u "$test_dir/expected-links" "$test_dir/card-links"
curl -fsS "$site_url/case-studies/ndvh-conference/" -o "$test_dir/conference"
grep -Fq 'Bringing the Identity to Life' "$test_dir/conference"
grep -Fq '2026 National Conference on Domestic Violence' "$test_dir/conference"
curl -fsS "$site_url/case-studies/teen-dating-abuse-helpline-campaign/" -o "$test_dir/helpline"
grep -Fq 'Original palette' "$test_dir/helpline"
grep -Fq 'New palette' "$test_dir/helpline"
grep -Fq 'name="format-detection" content="telephone=no"' "$test_dir/helpline"
curl -fsS "$site_url/case-studies/lils-legacy-challenge/" -o "$test_dir/lil"
grep -Fq "Defining the Brand Direction" "$test_dir/lil"
grep -Fq "og:image" "$test_dir/home"
grep -Fq "assets/social.jpg" "$test_dir/home"
curl -fsS "$site_url/wp-content/themes/mae-storm-design/assets/social.jpg" -o "$test_dir/social.jpg"
grep -Fq 'name="twitter:card" content="summary_large_image"' "$test_dir/home"
grep -Fq "name=\"description\"" "$test_dir/lil"
curl -fsS "$site_url/mae_case_study-sitemap.xml" -o "$test_dir/sitemap"
for slug in "${case_slugs[@]}"; do
    grep -Fq "/case-studies/$slug/" "$test_dir/sitemap"
done
if grep -Eq 'design-error-page' "$test_dir/sitemap"; then
    echo 'A nonpublic page appeared in the case study sitemap.' >&2
    exit 1
fi
test "$(curl -sS "$site_url/design-missing-smoke/" -o "$test_dir/404" -w '%{http_code}')" = 404
grep -Fq 'Wrong Place. Right Time.' "$test_dir/404"
for page in home 404; do
    grep -oE '<a class="mae-button" href="[^"]+">[^<]+</a>' "$test_dir/$page" > "$test_dir/hero-links"
    diff -u - "$test_dir/hero-links" <<'LINKS'
<a class="mae-button" href="/start-your-project/">Start Your Project</a>
<a class="mae-button" href="/case-studies/">View Work</a>
LINKS
done
printf '%s\n' 'Release image passed WordPress, theme and editor assets, pinned plugins, content setup, sitemap, and 404 checks.'
