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

add_action('init', static function (): void {
  register_block_style('core/button', ['name' => 'arrow', 'label' => __('Arrow', 'mae-storm-design')]);
});

// Forminator marks required name and email inputs, but only marks the textarea's label.
add_filter('forminator_field_text_markup', static function (string $html, array $field): string {
  if (($field['type'] ?? '') === 'textarea' && filter_var($field['required'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
    $tags = new WP_HTML_Tag_Processor($html);
    if ($tags->next_tag('textarea')) {
      $tags->set_attribute('aria-required', 'true');
      return $tags->get_updated_html();
    }
  }
  return $html;
}, 10, 2);

add_action('wp_enqueue_scripts', static function (): void {
  $css = 'assets/dist/app.css';
  $js = 'assets/dist/app.js';
  $cssPath = get_theme_file_path($css);
  $jsPath = get_theme_file_path($js);

  if (is_file($cssPath)) {
    wp_enqueue_style('mae-storm-design', get_theme_file_uri($css), [], (string) filemtime($cssPath));
    wp_add_inline_style('mae-storm-design', mae_design_fonts());
  }

  if (is_file($jsPath)) {
    wp_enqueue_script('mae-storm-design', get_theme_file_uri($js), [], (string) filemtime($jsPath), true);
  }
});

add_action('after_setup_theme', static function (): void {
  add_theme_support('post-thumbnails');
  add_theme_support('custom-logo', ['flex-width' => true, 'flex-height' => true]);
  add_theme_support('editor-styles');
  add_editor_style('assets/dist/editor.css');
  register_nav_menus([
    'primary' => __('Primary navigation', 'mae-storm-design'),
    'footer' => __('Footer navigation', 'mae-storm-design'),
  ]);
});

add_action('customize_register', static function (WP_Customize_Manager $customizer): void {
  $add_image = static function (string $setting, string $section, string $label) use ($customizer): void {
    $customizer->add_setting($setting, ['sanitize_callback' => 'absint']);
    $customizer->add_control(new WP_Customize_Media_Control($customizer, $setting, [
      'section' => $section, 'label' => $label, 'mime_type' => 'image',
    ]));
  };
  $add_image('mae_design_footer_logo', 'title_tagline', __('Footer logo', 'mae-storm-design'));
  $customizer->add_section('mae_design_social', ['title' => __('Social profiles', 'mae-storm-design')]);
  foreach (mae_design_social_profiles() as $key => $label) {
    $setting = 'mae_design_social_' . $key;
    $customizer->add_setting($setting, ['sanitize_callback' => 'esc_url_raw']);
    $customizer->add_control($setting, ['section' => 'mae_design_social', 'type' => 'url', 'label' => $label]);
    $add_image($setting . '_icon', 'mae_design_social', sprintf(__('%s icon', 'mae-storm-design'), $label));
  }
});

function mae_design_social_profiles(): array
{
  return ['instagram' => 'Instagram', 'behance' => 'Behance', 'dribbble' => 'Dribbble', 'linkedin' => 'LinkedIn'];
}

function mae_design_hero(int $id, array $defaults = []): array
{
  $hero = [];
  foreach (['lead', 'headline', 'copy', 'image', 'link_one_text', 'link_one_url', 'link_two_text', 'link_two_url'] as $field) {
    $hero[$field] = $id ? get_post_meta($id, 'mae_hero_' . $field, true) : ($defaults[$field] ?? '');
  }
  $hero['headline'] = $hero['headline'] ?: ($id ? get_the_title($id) : ($defaults['headline'] ?? ''));
  $hero['links'] = [];
  foreach (['one', 'two'] as $number) {
    $text = $hero['link_' . $number . '_text'];
    $url = esc_url($hero['link_' . $number . '_url']);
    if ($text !== '' && $url !== '') {
      $hero['links'][] = ['text' => $text, 'url' => $url];
    }
  }
  return $hero;
}

function mae_design_picture(int $id, string $sizes, bool $eager = false, ?string $alt = null): string
{
  if (class_exists(\MaeStormDesign\Media::class)) {
    return \MaeStormDesign\Media::picture($id, $sizes, $eager, $alt);
  }
  return wp_get_attachment_image($id, 'full', false, ['sizes' => $sizes, 'loading' => $eager ? 'eager' : 'lazy']);
}

function mae_design_luminance(string $hex): float
{
  $hex = ltrim($hex, '#');
  if (strlen($hex) === 3) {
    $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
  }
  $channels = array_map(static function (string $pair): float {
    $value = hexdec($pair) / 255;
    return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
  }, str_split($hex, 2));
  return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function mae_design_brand(int $id): string
{
  $start = sanitize_hex_color((string) get_post_meta($id, 'mae_brand_color', true)) ?: '#451964';
  $end = sanitize_hex_color((string) get_post_meta($id, 'mae_brand_gradient_end', true)) ?: $start;
  $luminances = array_map('mae_design_luminance', [$start, $end]);
  $white = 1.05 / (max($luminances) + 0.05);
  $black = (min($luminances) + 0.05) / 0.05;
  $overlaid = max($black, $white) < 4.5;
  $foreground = $overlaid || $white >= $black ? '#fff' : '#000';
  $overlay = $overlaid ? 'linear-gradient(#0009, #0009), ' : '';
  return "--case-brand:{$start};--case-brand-surface:{$overlay}linear-gradient(120deg, {$start}, {$end});--case-brand-ink:{$foreground}";
}

function mae_design_context(): array
{
  $context = Timber::context();
  foreach (['primary', 'footer'] as $location) {
    $context[$location . '_menu'] = wp_nav_menu([
      'theme_location' => $location, 'container' => false, 'fallback_cb' => false, 'echo' => false, 'depth' => 1,
    ]);
  }
  $context['privacy_url'] = get_privacy_policy_url();
  $context['copyright_year'] = wp_date('Y');
  $logo_alt = get_bloginfo('name');
  $context['header_logo'] = mae_design_picture((int) get_theme_mod('custom_logo'), '62px', true, $logo_alt);
  $context['footer_logo'] = mae_design_picture((int) get_theme_mod('mae_design_footer_logo'), '162px', false, $logo_alt);
  $context['social'] = [];
  foreach (mae_design_social_profiles() as $key => $label) {
    $url = esc_url(get_theme_mod('mae_design_social_' . $key, ''));
    $icon = mae_design_picture((int) get_theme_mod('mae_design_social_' . $key . '_icon'), '44px', false, '');
    if ($url !== '' || $icon !== '') {
      $context['social'][] = ['key' => $key, 'label' => $label, 'url' => $url ?: '#', 'icon' => $icon];
    }
  }
  return $context;
}

function mae_design_fonts(): string
{
  $css = '';
  foreach ([
    ['Clash Display', 400, 'clash-display-regular'],
    ['Clash Display', 700, 'clash-display-bold'],
    ['Gotham', 400, 'gotham-book'],
  ] as [$family, $weight, $file]) {
    $font = 'assets/fonts/' . $file . '.woff2';
    if (is_readable(get_theme_file_path($font))) {
      $css .= sprintf(
        '@font-face{font-family:"%s";font-weight:%d;font-display:swap;src:url("%s") format("woff2")}',
        $family,
        $weight,
        esc_url_raw(get_theme_file_uri($font)),
      );
    }
  }
  return $css;
}

add_filter('block_editor_settings_all', static function (array $settings, $context): array {
  $id = $context->post->ID ?? 0;
  $brand = get_post_type($id) === 'mae_case_study' ? mae_design_brand($id) : '';
  $settings['styles'][] = ['css' => mae_design_fonts() . 'body{' . $brand . '}'];
  return $settings;
}, 10, 2);

add_action('enqueue_block_editor_assets', static function (): void {
  $path = 'assets/controls.css';
  wp_enqueue_style('mae-design-controls', get_theme_file_uri($path), [], (string) filemtime(get_theme_file_path($path)));
});
