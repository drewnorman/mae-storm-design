<?php

declare(strict_types=1);

// Load WordPress on an empty database without redirecting to the web installer.
define('WP_INSTALLING', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$plugin = 'mae-storm-design/mae-storm-design.php';
$theme = 'mae-storm-design';
$autoload = WP_CONTENT_DIR . '/vendor/autoload.php';

if (!is_readable(WP_PLUGIN_DIR . '/' . $plugin) || !wp_get_theme($theme)->exists() || !is_readable($autoload)) {
  fwrite(STDERR, "Check the local plugin, theme, and Composer mounts.\n");
  exit(1);
}

require_once $autoload;
if (!class_exists(\Timber\Timber::class)) {
  fwrite(STDERR, "Timber is missing from the Composer dependencies.\n");
  exit(1);
}

if (!is_blog_installed()) {
  add_filter('pre_wp_mail', '__return_true');
  $result = wp_install(
    getenv('MAE_STORM_DESIGN_DEV_SITE_TITLE'),
    getenv('MAE_STORM_DESIGN_DEV_ADMIN_USER'),
    getenv('MAE_STORM_DESIGN_DEV_ADMIN_EMAIL'),
    false,
    '',
    getenv('MAE_STORM_DESIGN_DEV_ADMIN_PASSWORD'),
  );

  if (empty($result['user_id'])) {
    fwrite(STDERR, "WordPress did not create the local administrator.\n");
    exit(1);
  }
}

if (!is_plugin_active($plugin)) {
  $result = activate_plugin($plugin);
  if (is_wp_error($result)) {
    fwrite(STDERR, $result->get_error_message() . "\n");
    exit(1);
  }
}

if (get_stylesheet() !== $theme) {
  switch_theme($theme);
}

if (!is_plugin_active($plugin) || get_stylesheet() !== $theme) {
  fwrite(STDERR, "WordPress did not retain the expected plugin and theme.\n");
  exit(1);
}
