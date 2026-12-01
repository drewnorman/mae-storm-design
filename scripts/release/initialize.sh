#!/usr/bin/env bash
set -euo pipefail

site_url="${MAE_STORM_DESIGN_SITE_URL:?site URL is required}"
wp=(wp --path=/var/www/html --url="$site_url")
if (( EUID == 0 )); then
    wp=(runuser -u www-data -- "${wp[@]}")
fi
if ! "${wp[@]}" core is-installed; then
    # WP-CLI echoes prompt input. Suppress it and keep the password off the
    # process command line by supplying only that option over stdin.
    if ! printf '%s\n' "${MAE_STORM_DESIGN_ADMIN_PASSWORD:?administrator password is required}" |
        "${wp[@]}" core install --title='Mae Storm Design' \
            --admin_user="${MAE_STORM_DESIGN_ADMIN_USER:?administrator login is required}" \
            --admin_email="${MAE_STORM_DESIGN_ADMIN_EMAIL:?administrator email is required}" \
            --skip-email --prompt=admin_password >/dev/null 2>&1; then
        echo 'Initial Design WordPress installation failed.' >&2
        exit 1
    fi
fi

"${wp[@]}" core update-db
"${wp[@]}" option update home "$site_url"
"${wp[@]}" option update siteurl "$site_url"
for plugin in mae-storm-design forminator wordpress-seo; do
    "${wp[@]}" plugin is-active "$plugin" || "${wp[@]}" plugin activate "$plugin"
done
"${wp[@]}" theme is-active mae-storm-design || "${wp[@]}" theme activate mae-storm-design
"${wp[@]}" rewrite structure '/%postname%/'
"${wp[@]}" eval 'exit(class_exists(Timber\Timber::class) ? 0 : 1);'
