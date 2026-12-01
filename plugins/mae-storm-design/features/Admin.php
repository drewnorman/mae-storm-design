<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Admin implements Feature
{
  public function register_hooks(): void
  {
    add_action('admin_menu', static function (): void {
      remove_menu_page('edit.php');
      remove_menu_page('edit-comments.php');
      remove_submenu_page('options-general.php', 'options-discussion.php');
    }, 999);
    add_action('admin_bar_menu', static function (\WP_Admin_Bar $bar): void {
      $bar->remove_node('new-post');
      $bar->remove_node('comments');
    }, 999);
    add_action('wp_dashboard_setup', static function (): void {
      remove_meta_box('dashboard_quick_press', 'dashboard', 'side');
      remove_meta_box('dashboard_activity', 'dashboard', 'normal');
    }, 999);
    add_action('init', static function (): void {
      foreach (get_post_types() as $type) {
        remove_post_type_support($type, 'comments');
        remove_post_type_support($type, 'trackbacks');
      }
    }, 100);
    add_filter('comments_open', '__return_false', 20);
    add_filter('pings_open', '__return_false', 20);
    add_filter('comments_array', '__return_empty_array');
    add_filter('login_headerurl', static fn(): string => home_url('/'));
    add_filter('login_headertext', static fn(): string => get_bloginfo('name'));
    add_action('login_head', static function (): void {
      add_filter('gettext_default', static fn(string $translation, string $text): string => $text === 'Username or Email Address' ? __('Username') : $translation, 20, 2);
    });
    add_action('login_enqueue_scripts', [$this, 'login']);
  }

  public function login(): void
  {
    $file = 'assets/login.css';
    if (!is_readable(get_theme_file_path($file))) {
      return;
    }
    wp_enqueue_style('mae-login', get_theme_file_uri($file), ['login'], (string) filemtime(get_theme_file_path($file)));
    $logo = (int) (get_theme_mod('mae_design_footer_logo') ?: get_theme_mod('custom_logo'));
    $url = wp_get_attachment_image_url($logo, 'full');
    if ($url) {
      wp_add_inline_style('mae-login', '#login h1 a{background-image:url("' . esc_url_raw($url) . '")}');
    } else {
      wp_add_inline_style('mae-login', '#login h1 a{background:none;color:white;text-indent:0;width:auto;height:auto}');
    }
  }
}
