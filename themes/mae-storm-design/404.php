<?php

declare(strict_types=1);

use Timber\Timber;

status_header(404);
nocache_headers();

$title_case = static fn(string $title): string => preg_replace('/^Page not found\b/', 'Page Not Found', $title);
add_filter('document_title', $title_case);
add_filter('wpseo_frontend_presentation', static function ($presentation) use ($title_case) {
  $presentation->title = $title_case($presentation->title);
  return $presentation;
});

$context = mae_design_context();
$record = get_post((int) get_option('mae_design_404_page'));
$id = $record && $record->post_type === 'page' && $record->post_status === 'private' ? $record->ID : 0;
$context['hero'] = mae_design_hero($id, [
  'lead' => __('404 error', 'mae-storm-design'),
  'headline' => __('Wrong Place. Right Time.', 'mae-storm-design'),
  'copy' => __('The page you’re looking for isn’t here, but the rest of the experience is still on.', 'mae-storm-design'),
  'link_one_text' => __('Start Your Project', 'mae-storm-design'),
  'link_one_url' => home_url('/start-your-project/'),
  'link_two_text' => __('View Work', 'mae-storm-design'),
  'link_two_url' => home_url('/case-studies/'),
]);
$context['hero_picture'] = mae_design_picture((int) $context['hero']['image'], 'min(93vw, 960px)', true);
Timber::render('404.twig', $context);
