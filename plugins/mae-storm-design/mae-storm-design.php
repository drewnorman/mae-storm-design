<?php

/**
 * Plugin Name: Mae Storm Design
 * Description: Content and editor features for the Mae Storm Design website.
 * Version: 0.1.0
 * Requires PHP: 8.3
 * Text Domain: mae-storm-design
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
  exit;
}

require_once __DIR__ . '/features/Feature.php';
foreach (['Admin', 'Media'] as $name) {
  require_once __DIR__ . '/features/' . $name . '.php';
  $feature = 'MaeStormDesign\\' . $name;
  (new $feature())->register_hooks();
}
