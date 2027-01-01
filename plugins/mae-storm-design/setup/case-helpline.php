<?php

declare(strict_types=1);

namespace MaeStormDesign;

$title = 'National Teen Dating Abuse Helpline Campaign';
$lead = 'Love is Respect';
$summary = 'Building an Accessible Identity for Teens Seeking Support';
$body = self::design(
  'section',
  ['alignment' => 'center'],
  self::heading('A New Identity for a Growing Resource')
  . self::paragraph('Love is Respect was preparing to launch the National Teen Dating Abuse Helpline, a dedicated service for teens experiencing dating abuse. The helpline needed a distinct identity while remaining clearly connected to both Love is Respect and the National Domestic Violence Hotline.')
  . self::paragraph('At the same time, the organization needed a flexible visual system that could support everything from social media to in-person outreach. With young people seeking critical resources, accessibility and readability were especially important across every application.'),
);
$body .= self::design(
  'content-media-split',
  ['surface' => 'brand', 'padding' => 'roomy'],
  self::design('section', ['width' => 'compact'], self::heading('Creating Connection Through Design')
    . self::paragraph('A new logo gave the National Teen Dating Abuse Helpline its own recognizable identity while aligning with the visual language of Love is Respect. Consistent typography, color relationships, and graphic elements created a clear connection between the two brands, allowing the helpline to feel distinct without appearing separate from the larger organization.'))
  . self::design('layout', ['variant' => 'stack', 'gap' => 'roomy'], self::design(
    'layout',
    ['keepColumns' => true, 'className' => 'mae-parent-logos'],
    self::design('media', ['slot' => 'logo', 'displayWidth' => 'small'])
    . self::design('media', ['slot' => 'logo', 'displayWidth' => 'small']),
  )
    . self::design('media', ['slot' => 'logo', 'displayWidth' => 'medium'])),
);
$body .= self::design(
  'section',
  ['alignment' => 'center'],
  self::heading('Building an Accessible Future')
  . self::paragraph('An accessibility review conducted during the design process revealed that several existing brand colors did not provide sufficient contrast. To address this, the primary orange and blue were darkened for greater readability, while turquoise shifted from a primary color to a supporting accent. The refreshed palette preserved the brand’s recognizable personality while creating a more inclusive and accessible foundation for digital and print communications.'),
);
$body .= self::design('palette-comparison', [
  'original' => [
    ['label' => 'Primary blue', 'color' => '#009cd0', 'cmyk' => '77 22 4 0'],
    ['label' => 'Primary turquoise', 'color' => '#32c8db', 'cmyk' => '64 0 15 0'],
    ['label' => 'Primary orange', 'color' => '#ffa843', 'cmyk' => '0 40 82 0'],
    ['label' => 'Secondary magenta', 'color' => '#ba0079', 'cmyk' => '28 100 17 0'],
    ['label' => 'Secondary gray', 'color' => '#7d7d7d', 'cmyk' => '53 44 44 9'],
  ],
  'revised' => [
    ['label' => 'Primary blue', 'color' => '#007ea8', 'cmyk' => '86 41 19 1'],
    ['label' => 'Primary orange', 'color' => '#e67300', 'cmyk' => '6 66 100 0'],
    ['label' => 'Secondary turquoise', 'color' => '#32c8db', 'cmyk' => '64 0 15 0'],
    ['label' => 'Secondary magenta', 'color' => '#ba0079', 'cmyk' => '28 100 17 0'],
    ['label' => 'Secondary gray', 'color' => '#757575', 'cmyk' => '55 44 46 12'],
  ],
]);
$body .= self::design(
  'content-media-split',
  ['variant' => 'asymmetric', 'gap' => 'roomy'],
  self::design('section', ['width' => 'compact'], self::heading('Creating a Foundation for Growth')
    . self::paragraph('The refreshed identity established a scalable visual system for both Love is Respect and the National Teen Dating Abuse Helpline. The new service could stand on its own while remaining immediately recognizable as part of the broader brand family. Together, the updated palette and brand architecture created a more cohesive, accessible foundation for future campaigns, social content, and outreach.'))
  . self::design('media', ['slot' => 'half']),
);
$body .= self::design(
  'layout',
  ['gap' => 'compact', 'carousel' => true],
  self::design('media', ['slot' => 'half', 'crop' => 'landscape', 'focalPoint' => ['x' => .5, 'y' => .59]])
  . self::design('media', ['slot' => 'half', 'crop' => 'landscape', 'focalPoint' => ['x' => .5, 'y' => .58]]),
);
$id = $this->post(
  Content::CASE_STUDY,
  'teen-dating-abuse-helpline-campaign',
  $title,
  'publish',
  $body . $closing,
  self::hero(['lead' => $lead, 'copy' => $summary])
  + ['mae_brand_color' => '#007ea8'],
  ['post_excerpt' => $summary],
);
return ['card' => ['id' => $id, 'lead' => $lead, 'labels' => 'Non-Profit, Conference']];
