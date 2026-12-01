<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Setup implements Feature
{
  public function register_hooks(): void
  {
    if (defined('WP_CLI') && WP_CLI) {
      \WP_CLI::add_command('mae setup', [$this, 'run']);
      \WP_CLI::add_command('mae upgrade-case-layouts', [CaseStudyLayouts::class, 'run']);
    }
  }

  /**
   * Set up initial Design content, without overwriting saved editor changes.
   *
   * ## OPTIONS
   *
   * [--privacy=<file>]
   * : Path to approved privacy copy in WordPress block markup.
   */
  public function run(array $args, array $options): void
  {
    global $wpdb;
    $privacy = self::read_copy($options, 'privacy');
    $lock = 'mae-design-setup-' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 32);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) {
      \WP_CLI::error('Could not acquire the content setup lock.');
    }
    try {
      $this->site_icon();
      $this->privacy($privacy);
      Forms::seed();
      $pages = [];
      foreach (['homepage', 'case-studies', 'about', 'start-your-project', '404'] as $route) {
        if (is_readable(__DIR__ . '/' . $route . '.php')) {
          $pages[$route] = require __DIR__ . '/' . $route . '.php';
        }
      }
      if (isset($pages['homepage']) && get_option('show_on_front') === 'posts' && !get_option('page_on_front')) {
        update_option('page_on_front', $pages['homepage']);
        update_option('show_on_front', 'page');
      }
      if (isset($pages['404'])) {
        add_option('mae_design_404_page', $pages['404'], '', false);
      }
      $this->menus($pages);
      Seo::seed();
      foreach ([
        'instagram' => 'https://www.instagram.com/maestormdesign/',
        'linkedin' => 'https://www.linkedin.com/in/maestormdesign/',
      ] as $profile => $url) {
        $setting = 'mae_design_social_' . $profile;
        if (get_theme_mod($setting) === false) {
          set_theme_mod($setting, $url);
        }
      }
    } finally {
      $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
    \WP_CLI::success('Initial Design content is ready.');
  }

  private function site_icon(): void
  {
    if (get_option('site_icon')) {
      return;
    }

    require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $path = get_template_directory() . '/assets/site-icon.png';
    if (!is_readable($path)) {
      \WP_CLI::error('Missing the Mae Storm Design site icon.');
    }
    $upload = wp_upload_bits('mae-storm-design-icon.png', null, file_get_contents($path));
    if ($upload['error']) {
      \WP_CLI::error($upload['error']);
    }

    $icon = new \WP_Site_Icon();
    add_filter('intermediate_image_sizes_advanced', [$icon, 'additional_sizes']);
    try {
      $id = self::check_id($icon->insert_attachment([
        'post_title' => 'Mae Storm Design site icon',
        'post_mime_type' => 'image/png',
        'post_status' => 'inherit',
        'context' => 'site-icon',
        'guid' => $upload['url'],
      ], $upload['file']), 'site icon');
      update_option('site_icon', $id);
    } finally {
      remove_filter('intermediate_image_sizes_advanced', [$icon, 'additional_sizes']);
    }
  }

  private static function read_copy(array $options, string $key): ?string
  {
    if (!isset($options[$key])) {
      return null;
    }
    $value = is_readable($options[$key]) ? file_get_contents($options[$key]) : false;
    if (!$value || trim($value) === '') {
      \WP_CLI::error('Provide a readable, nonempty file for --' . $key . '.');
    }
    return trim($value);
  }

  private function privacy(?string $copy): void
  {
    require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
    $configured = (int) get_option('wp_page_for_privacy_policy');
    $page = $configured ? get_post($configured) : null;
    if (!$page || $page->post_type !== 'page') {
      $configured = $this->post('page', 'privacy-policy', 'Privacy Policy', 'draft');
      update_option('wp_page_for_privacy_policy', $configured);
      $page = get_post($configured);
    }
    $stock = \WP_Privacy_Policy_Content::get_default_content(false, true);
    if ($page->post_status === 'draft' && ($page->post_content === '' || $page->post_content === $stock)) {
      if ($copy !== null) {
        self::check_id(wp_update_post(wp_slash(['ID' => $configured, 'post_content' => $copy, 'post_status' => 'publish']), true), 'privacy policy');
      } elseif ($page->post_content === $stock) {
        self::check_id(wp_update_post(['ID' => $configured, 'post_content' => ''], true), 'privacy policy');
      }
    }
  }

  private function menus(array $pages): void
  {
    $locations = get_nav_menu_locations();
    foreach (['primary' => ['case-studies', 'about', 'start-your-project'], 'footer' => ['start-your-project', 'case-studies']] as $location => $routes) {
      if (isset($locations[$location]) || array_diff($routes, array_keys($pages))) {
        continue;
      }
      $name = $location === 'primary' ? 'Design primary navigation' : 'Design footer navigation';
      $menu = wp_get_nav_menu_object($name);
      $menu_id = $menu ? $menu->term_id : self::check_id(wp_create_nav_menu($name), $name);
      $items = wp_get_nav_menu_items($menu_id) ?: [];
      foreach ($routes as $route) {
        if (in_array($pages[$route], array_map('intval', wp_list_pluck($items, 'object_id')), true)) {
          continue;
        }
        self::check_id(wp_update_nav_menu_item($menu_id, 0, [
          'menu-item-object-id' => $pages[$route], 'menu-item-object' => 'page',
          'menu-item-type' => 'post_type', 'menu-item-status' => 'publish',
          'menu-item-classes' => $route === 'start-your-project' ? 'mae-nav-cta' : '',
        ]), $route . ' menu item');
      }
      $locations[$location] = $menu_id;
    }
    if ($locations !== get_nav_menu_locations()) {
      set_theme_mod('nav_menu_locations', $locations);
    }
  }

  public function post(string $type, string $slug, string $title, string $status, string $body = '', array $meta = [], array $other = []): int
  {
    $existing = get_posts([
      'post_type' => $type, 'post_status' => array_keys(get_post_stati()), 'meta_key' => '_mae_seed_key',
      'meta_value' => $slug, 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true,
    ])[0] ?? 0;
    if ($existing) {
      return (int) $existing;
    }
    $existing = get_page_by_path($slug, OBJECT, $type);
    if ($existing && $existing->post_type === $type) {
      return $existing->ID;
    }
    return self::check_id(wp_insert_post(wp_slash($other + [
      'post_type' => $type, 'post_name' => $slug, 'post_title' => $title, 'post_status' => $status,
      'post_content' => $body, 'meta_input' => $meta + ['_mae_seed_key' => $slug],
    ]), true), $slug);
  }

  public function pattern(string $slug, string $title, string $body): string
  {
    $id = $this->post('wp_block', $slug, $title, 'publish', $body);
    return self::block('block', ['ref' => $id]);
  }

  public static function hero(array $fields): array
  {
    $meta = [];
    foreach ($fields as $key => $value) {
      $meta['mae_hero_' . $key] = $value;
    }
    return $meta;
  }

  public static function block(string $name, array $attributes = [], ?string $body = null): string
  {
    return get_comment_delimited_block_content($name, $attributes, $body ?? '') . "\n\n";
  }

  public static function design(string $name, array $attributes = [], ?string $body = null): string
  {
    return self::block('mae-storm-design/' . $name, $attributes, $body);
  }

  public static function heading(string $text, int $level = 2, string $class = ''): string
  {
    $attrs = $level === 2 ? [] : ['level' => $level];
    $attrs += $class === '' ? [] : ['className' => $class];
    return self::block('heading', $attrs, "\n<h{$level} class=\"wp-block-heading" . ($class ? ' ' . esc_attr($class) : '') . '">'
      . esc_html($text) . "</h{$level}>\n");
  }

  public static function paragraph(string $text, string $class = ''): string
  {
    return self::block('paragraph', $class === '' ? [] : ['className' => $class], "\n<p" . ($class ? ' class="' . esc_attr($class) . '"' : '') . '>' . esc_html($text) . "</p>\n");
  }

  public static function button(string $text, string $url, string $style = '', string $justify = ''): string
  {
    $class = $style === '' ? '' : 'is-style-' . $style;
    $button_class = trim('wp-block-button ' . $class);
    $layout = $justify === '' ? [] : ['layout' => ['type' => 'flex', 'justifyContent' => $justify]];
    return self::block('buttons', $layout, "\n<div class=\"wp-block-buttons\">\n" . self::block(
      'button',
      $class === '' ? [] : ['className' => $class],
      "\n<div class=\"" . esc_attr($button_class) . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url($url) . '">' . esc_html($text) . "</a></div>\n",
    ) . "</div>\n");
  }

  public function newsletter(): string
  {
    return $this->pattern('design-newsletter', 'Design newsletter signup', self::design(
      'section',
      ['surface' => 'newsletter', 'alignment' => 'center', 'width' => 'narrow'],
      self::heading('Be the first to know') . self::paragraph('New services, resources, and the occasional update, straight to your inbox.')
      . self::design('form', ['formType' => 'newsletter']),
    ));
  }

  public function closing(string $type): string
  {
    $stories = $type === 'stories';
    return $this->pattern('design-closing-' . $type, $stories ? 'CTA — Stories worth sharing' : 'CTA — Build an experience', self::design(
      'callout',
      ['variant' => $type],
      self::paragraph($stories ? 'Let’s Create' : 'Build an experience', 'mae-lead')
      . self::heading($stories ? 'Stories worth sharing' : 'Worth talking about')
      . ($stories ? self::paragraph('Have a project in mind? Reach out and let’s get started.') : '')
      . self::button('Start Your Project', '/start-your-project/'),
    ));
  }

  public static function check_id($id, string $label): int
  {
    if (is_wp_error($id) || !is_numeric($id) || $id <= 0) {
      \WP_CLI::error('Could not create ' . $label . (is_wp_error($id) ? ': ' . $id->get_error_message() : '.'));
    }
    return (int) $id;
  }
}
