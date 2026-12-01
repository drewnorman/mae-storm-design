ARG WORDPRESS_IMAGE=docker.io/library/wordpress:7.0.2-php8.3-apache@sha256:9fac4d47b61186131ffefb5d966f0045d0eea94bfd7bd40cafae29b78a709d1b

FROM docker.io/library/node:24.7.0-bookworm-slim@sha256:7cffa1b5307fcd0089c55ad60ec55de500cfc0e2c6e4440b1c44af68d288b1b5 AS assets
WORKDIR /app
COPY package.json yarn.lock .yarnrc.yml ./
RUN corepack enable && yarn install --immutable
COPY themes/mae-storm-design/assets/src/ themes/mae-storm-design/assets/src/
COPY plugins/mae-storm-design/src/ plugins/mae-storm-design/src/
COPY scripts/generate-scss-breakpoints.mjs scripts/
COPY plugins/mae-storm-design/breakpoints.json plugins/mae-storm-design/
RUN yarn build \
    && test -s themes/mae-storm-design/assets/dist/app.css \
    && test -s themes/mae-storm-design/assets/dist/app.js \
    && test -s plugins/mae-storm-design/build/index.js \
    && test -s plugins/mae-storm-design/build/index.asset.php

FROM docker.io/library/composer:2.8.11@sha256:6133e78c003c0625fb763aa131622f537cd696ed14d98b5caa108db9be02ae9b AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM ${WORDPRESS_IMAGE} AS wordpress-plugins
ADD --checksum=sha256:1c40062413b33f0a6c4d4eb7ca6f14e643f60512976544b576b490950eee933c https://downloads.wordpress.org/plugin/forminator.1.58.6.zip /tmp/forminator.zip
ADD --checksum=sha256:1f1af9d3dff70288b37e6edc04e27cff4979b258f62960c0b91c092614bf2301 https://downloads.wordpress.org/plugin/wordpress-seo.28.9.zip /tmp/wordpress-seo.zip
RUN php -r 'foreach (array_slice($argv, 1) as $file) { $zip = new ZipArchive(); if ($zip->open($file) !== true || !$zip->extractTo("/plugins")) exit(1); $zip->close(); }' /tmp/forminator.zip /tmp/wordpress-seo.zip

FROM ${WORDPRESS_IMAGE}
ARG APP_REVISION
LABEL org.opencontainers.image.revision="${APP_REVISION}"
ADD --chmod=0755 --checksum=sha256:ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar /usr/local/bin/wp
COPY --from=dependencies /app/vendor /usr/src/wordpress/wp-content/vendor
COPY --from=wordpress-plugins /plugins/ /usr/src/wordpress/wp-content/plugins/
COPY --from=assets /app/plugins/mae-storm-design/build/ /usr/src/wordpress/wp-content/plugins/mae-storm-design/build/
COPY plugins/mae-storm-design/ /usr/src/wordpress/wp-content/plugins/mae-storm-design/
COPY themes/mae-storm-design/ /usr/src/wordpress/wp-content/themes/mae-storm-design/
COPY --from=assets /app/themes/mae-storm-design/assets/dist/ /usr/src/wordpress/wp-content/themes/mae-storm-design/assets/dist/
COPY scripts/release/wp-config-extra.php /usr/local/etc/mae-storm-design/wp-config-extra.php
COPY scripts/release/uploads.conf /etc/apache2/conf-enabled/mae-storm-design-uploads.conf
COPY scripts/release/wordpress.htaccess /usr/src/wordpress/.htaccess
COPY --chmod=0755 scripts/release/image-entrypoint.sh scripts/release/initialize.sh /usr/local/bin/
RUN php -r 'require "/usr/src/wordpress/wp-content/vendor/autoload.php"; exit(class_exists("Timber\\Timber") ? 0 : 1);'
ENV WORDPRESS_CONFIG_EXTRA="require '/usr/local/etc/mae-storm-design/wp-config-extra.php';"
ENTRYPOINT ["image-entrypoint.sh"]
CMD ["apache2-foreground"]
