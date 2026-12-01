<?php

declare(strict_types=1);

use Timber\Timber;

if (!defined('ABSPATH')) {
  exit;
}

if (!class_exists(Timber::class)) {
  wp_die(esc_html__('The theme requires its Composer dependencies.', 'mae-storm-design'), '', ['response' => 503]);
}

$context = mae_design_context();
if (is_singular()) {
  $id = get_queried_object_id();
  $is_case = is_singular('mae_case_study');
  $context['layout'] = match (true) {
    $is_case => 'case',
    is_front_page() => 'home',
    is_page('about') => 'about',
    is_page('start-your-project') => 'project',
    is_page('case-studies') => 'collection',
    default => 'standard',
  };
  $context['hero'] = mae_design_hero($id);
  $context['hero_picture'] = mae_design_picture((int) $context['hero']['image'], '100vw', true);
  $context['password_required'] = post_password_required($id);
  $context['overlay_header'] = $is_case && !$context['password_required'] && $context['hero_picture'] !== '';
  $context['brand_style'] = $is_case ? mae_design_brand($id) : '';
  Timber::render('singular.twig', $context);
  return;
}

Timber::render('index.twig', $context);
