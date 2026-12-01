<?php

declare(strict_types=1);

define('WP_ENVIRONMENT_TYPE', 'production');
define('DISALLOW_FILE_EDIT', true);
define('DISALLOW_FILE_MODS', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);

$site_url = getenv('MAE_STORM_DESIGN_SITE_URL');
if ($site_url !== false && str_starts_with($site_url, 'https://')) {
  define('FORCE_SSL_ADMIN', true);
}
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
  $_SERVER['HTTPS'] = 'on';
}
