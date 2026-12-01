<?php

declare(strict_types=1);

namespace MaeStormDesign;

$title = '30th Anniversary Gala';
$lead = 'National Domestic Violence Hotline';
$body = self::design(
  'section',
  ['alignment' => 'center'],
  self::heading('Honoring three decades of impact')
  . self::paragraph('To celebrate 30 years of providing support, connection, and hope to survivors of domestic violence, the Hotline needed an event experience that honored its history while looking toward the future. The challenge was to create an identity that reflected the organization’s lasting impact while keeping the people at the heart of its mission front and center.'),
);
$body .= self::design('content-media-split', ['surface' => 'brand'], self::design(
  'section',
  [],
  self::heading('Defining the Brand Direction')
  . self::paragraph('The visual direction focused on celebrating the strength of the Hotline community, creating a balance between honoring the organization’s 30-year history and celebrating the continued impact of its work. Every element was designed to feel welcoming, meaningful, and connected to the mission.'),
)
  . self::design('media', ['slot' => 'half', 'displayWidth' => 'large']));
$body .= self::design('content-media-split', ['variant' => 'media-first'], self::design(
  'section',
  [],
  self::heading('Creative Direction')
  . self::paragraph('Building a Visual Language of Hope', 'mae-lead')
  . self::paragraph('The strategy came to life through a cohesive identity that extended across every event touchpoint. Connection and forward momentum guided the visual system, creating an experience that felt grounded in the Hotline’s mission. From receiving a save-the-date to arriving at the gala, guests encountered a consistent visual story. Each interaction worked together to honor the organization’s legacy and carry its mission into the future.'),
)
  . self::design('media', ['slot' => 'half']));
$body .= self::design(
  'layout',
  ['gap' => 'compact'],
  self::design('media', ['slot' => 'half', 'crop' => 'landscape', 'focalPoint' => ['x' => .5, 'y' => .24]])
  . self::design('media', ['slot' => 'half', 'crop' => 'landscape', 'focalPoint' => ['x' => .5, 'y' => .52]]),
);
$body .= self::design('media', []);
$id = $this->post(
  Content::CASE_STUDY,
  '30th-anniversary-gala',
  $title,
  'publish',
  $body . $closing,
  self::hero(['lead' => $lead, 'headline' => $title, 'copy' => 'Celebrating 30 Years of Connection, Support, and Impact'])
  + ['mae_brand_color' => '#451964'],
  ['post_excerpt' => 'Celebrating three decades of hope with a cohesive event experience.'],
);
return ['card' => ['id' => $id, 'lead' => $lead, 'labels' => 'Non-Profit, Gala']];
