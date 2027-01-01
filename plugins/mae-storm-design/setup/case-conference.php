<?php

declare(strict_types=1);

namespace MaeStormDesign;

$title = '2026 National Conference on Domestic Violence';
$lead = 'National Domestic Violence Hotline';
$summary = 'Creating a conference experience that informed, connected, and inspired advocates.';
$body = self::design(
  'section',
  ['alignment' => 'center'],
  self::heading('Amplifying hope in Austin, Texas')
  . self::paragraph('Each year, the Conference on Domestic Violence draws inspiration from its host city, reimagining local character through the Hotline’s visual language and message of hope. For the 2026 conference, the challenge was to create an identity that felt unmistakably Austin while capturing the optimism and collective purpose behind the theme, Amplifying Hope: Together Towards Tomorrow.'),
);
$body .= self::design('content-media-split', ['surface' => 'brand'], self::design(
  'section',
  [],
  self::heading('Visualizing Austin as the City of Hope')
  . self::paragraph('Early explorations centered on Austin’s skyline, continuing the visual approach established by previous conferences. Through the concept development process, however, it became clear that architecture alone could not fully capture the city’s character or the hopeful tone of the event. The direction evolved toward a more expressive combination of Austin’s music, Western culture, warmth, and creative spirit.')
  . self::paragraph('A cowboy boot became the foundation of the final mark, incorporating a Texas star, support ribbon, rising sun, and guitar silhouette. Together, these familiar symbols formed a more meaningful portrait of Austin—one rooted in community, resilience, and forward movement.'),
)
  . self::design('media', ['slot' => 'half', 'displayWidth' => 'large']));
$body .= self::design('content-media-split', ['variant' => 'media-first'], self::design(
  'section',
  [],
  self::heading('Bringing the Identity to Life')
  . self::paragraph('What began as a search for a recognizable Austin symbol became a full identity for the conference as a whole. Across every touchpoint, the system brought purpose and energy to the event without losing sight of the meaningful conversations at its center.'),
)
  . self::design('media', ['slot' => 'half']));
$body .= self::design('media', ['crop' => 'wide', 'focalPoint' => ['x' => .5, 'y' => 0], 'outset' => true]);
$body .= self::design(
  'layout',
  ['gap' => 'compact', 'carousel' => true],
  self::design('media', ['slot' => 'half', 'crop' => 'landscape'])
  . self::design('media', ['slot' => 'half', 'crop' => 'landscape']),
);
$id = $this->post(
  Content::CASE_STUDY,
  'ndvh-conference',
  $title,
  'publish',
  $body . $closing,
  self::hero([
    'lead' => $lead,
    'headline' => $title,
    'copy' => $summary,
  ]) + ['mae_brand_color' => '#592c5f', 'mae_brand_gradient_end' => '#9e3a8a'],
  ['post_excerpt' => $summary],
);
return ['card' => ['id' => $id, 'lead' => $lead, 'labels' => 'Non-Profit, Conference']];
