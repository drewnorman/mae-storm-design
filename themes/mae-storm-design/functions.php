<?php

declare(strict_types=1);

use Timber\Timber;

if (!defined('ABSPATH')) {
  exit;
}

$autoload = WP_CONTENT_DIR . '/vendor/autoload.php';
if (is_readable($autoload)) {
  require_once $autoload;
}

if (class_exists(Timber::class)) {
  Timber::init();
}

add_action('after_setup_theme', static function (): void {
  add_theme_support('title-tag');
  add_theme_support('wp-block-styles');
  add_theme_support('responsive-embeds');
});

add_action('wp_enqueue_scripts', static function (): void {
  $css = 'assets/dist/app.css';
  $js = 'assets/dist/app.js';
  $cssPath = get_theme_file_path($css);
  $jsPath = get_theme_file_path($js);

  if (is_file($cssPath)) {
    wp_enqueue_style('mae-storm-design', get_theme_file_uri($css), [], (string) filemtime($cssPath));
  }

  if (is_file($jsPath)) {
    wp_enqueue_script('mae-storm-design', get_theme_file_uri($js), [], (string) filemtime($jsPath), true);
  }
});
