<?php

declare(strict_types=1);

require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

function smoke_check(bool $condition, string $message): void
{
  if (!$condition) {
    fwrite(STDERR, $message . "\n");
    exit(1);
  }
}

smoke_check(is_plugin_active('mae-storm-design/mae-storm-design.php'), 'The Design plugin is not active.');
smoke_check(get_stylesheet() === 'mae-storm-design', 'The Design theme is not active.');
smoke_check(defined('TIMBER_LOADED'), 'The active theme did not initialize Timber.');

$admin = get_user_by('login', 'smoke-admin');
$page = get_page_by_path('sample-page');
smoke_check($admin instanceof WP_User && in_array('administrator', $admin->roles, true), 'The test administrator is missing.');
smoke_check($page instanceof WP_Post, 'The WordPress sample page is missing.');

if (($argv[1] ?? '') === 'customize') {
  add_filter('pre_wp_mail', '__return_true');
  $userResult = wp_update_user([
    'ID' => $admin->ID,
    'user_email' => 'edited@mae-storm-design.localhost',
    'user_pass' => 'edited-smoke-password',
  ]);
  $postResult = wp_update_post([
    'ID' => $page->ID,
    'post_title' => 'Edited sample page',
    'post_content' => "<!-- wp:paragraph -->\n<p>Local Timber smoke content.</p>\n<!-- /wp:paragraph -->",
  ], true);
  smoke_check($userResult === $admin->ID && $postResult === $page->ID, 'Could not edit the smoke-test fixtures.');
}

$admin = get_userdata($admin->ID);
$page = get_post($page->ID);
smoke_check(
  $admin->user_email === 'edited@mae-storm-design.localhost'
  && wp_check_password('edited-smoke-password', $admin->user_pass, $admin->ID),
  'Setup reset the test administrator profile or password.',
);
smoke_check($page->post_title === 'Edited sample page' && str_contains($page->post_content, 'Local Timber smoke content.'), 'Setup reset the edited sample page.');

// Comparing the snapshots also verifies that both records kept their identities.
echo json_encode([
  'admin' => $admin->ID,
  'password_hash' => $admin->user_pass,
  'page' => $page->ID,
  'content' => $page->post_content,
], JSON_THROW_ON_ERROR);
