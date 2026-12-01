<?php

declare(strict_types=1);

use Timber\Timber;

if (!defined('ABSPATH')) {
  exit;
}

if (!class_exists(Timber::class)) {
  wp_die(esc_html__('The theme requires its Composer dependencies.', 'mae-storm-design'), '', ['response' => 503]);
}

$context = Timber::context();
$context['singular'] = is_singular();
Timber::render('index.twig', $context);
