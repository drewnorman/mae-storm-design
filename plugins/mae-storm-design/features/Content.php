<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Content implements Feature
{
  public const CASE_STUDY = 'mae_case_study';

  public const HERO = [
    'lead' => ['string', 'sanitize_text_field'],
    'headline' => ['string', 'sanitize_text_field'],
    'copy' => ['string', 'sanitize_textarea_field'],
    'image' => ['integer', 'absint'],
    'link_one_text' => ['string', 'sanitize_text_field'],
    'link_one_url' => ['string', 'sanitize_url'],
    'link_two_text' => ['string', 'sanitize_text_field'],
    'link_two_url' => ['string', 'sanitize_url'],
  ];

  public const BRAND = [
    'color' => ['string', 'sanitize_hex_color'],
    'gradient_end' => ['string', 'sanitize_hex_color'],
  ];

  public function register_hooks(): void
  {
    add_action('init', [$this, 'register_content']);
    add_action('add_meta_boxes', static function (): void {
      add_meta_box('mae-page-hero', __('Page hero', 'mae-storm-design'), static function (): void {
        echo '<div id="mae-hero-fields"></div>';
      }, ['page', self::CASE_STUDY], 'normal', 'high');
    });
  }

  public function register_content(): void
  {
    self::register_case_study();
    add_post_type_support('page', 'custom-fields');
    foreach (['page', self::CASE_STUDY] as $type) {
      foreach (self::HERO as $key => [$data_type, $sanitize]) {
        self::register_meta($type, 'hero_' . $key, $data_type, $sanitize);
      }
    }
    foreach (self::BRAND as $key => [$data_type, $sanitize]) {
      self::register_meta(self::CASE_STUDY, 'brand_' . $key, $data_type, $sanitize);
    }
  }

  public static function register_case_study(): void
  {
    register_post_type(self::CASE_STUDY, [
      'labels' => [
        'name' => __('Case Studies', 'mae-storm-design'),
        'singular_name' => __('Case Study', 'mae-storm-design'),
        'add_new_item' => __('Add Case Study', 'mae-storm-design'),
        'edit_item' => __('Edit Case Study', 'mae-storm-design'),
      ],
      'public' => true,
      'show_in_rest' => true,
      'rest_base' => 'case-studies',
      'has_archive' => false,
      'rewrite' => ['slug' => 'case-studies', 'with_front' => false, 'feeds' => false],
      'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields'],
      'menu_icon' => 'dashicons-portfolio',
    ]);
  }

  private static function register_meta(string $type, string $key, string $data_type, callable $sanitize): void
  {
    register_post_meta($type, 'mae_' . $key, [
      'type' => $data_type,
      'single' => true,
      'show_in_rest' => true,
      'revisions_enabled' => true,
      'sanitize_callback' => static fn($value) => $sanitize($value) ?? '',
      'auth_callback' => static fn($allowed, $key, $post_id, $user_id): bool => user_can($user_id, 'edit_post', $post_id),
    ]);
  }
}
