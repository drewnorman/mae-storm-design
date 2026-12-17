<?php

/**
 * Plugin Name: Mae Storm Design
 * Description: Content and editor features for the Mae Storm Design website.
 * x-release-please-start-version
 * Version: 0.1.1
 * x-release-please-end
 * Requires PHP: 8.3
 * Text Domain: mae-storm-design
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
  exit;
}

require_once __DIR__ . '/features/Feature.php';
foreach (['Admin', 'Content', 'Blocks', 'Media', 'Mail', 'Seo'] as $name) {
  require_once __DIR__ . '/features/' . $name . '.php';
  $feature = 'MaeStormDesign\\' . $name;
  (new $feature())->register_hooks();
}
register_activation_hook(__FILE__, static function (): void {
  \MaeStormDesign\Content::register_case_study();
  flush_rewrite_rules(false);
});

require_once __DIR__ . '/setup/Forms.php';
require_once __DIR__ . '/setup/CaseStudyLayouts.php';
require_once __DIR__ . '/setup/Setup.php';
(new \MaeStormDesign\Setup())->register_hooks();
