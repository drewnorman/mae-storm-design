<?php

declare(strict_types=1);

namespace MaeStormDesign;

$title = 'Lil’s Legacy Challenge';
$lead = 'UT Austin’s McCombs School of Business';
$summary = 'Celebrating Dean Lil’s legacy with a giving campaign for Texas McCombs.';
// Resolve existing Media Library selections without baking local IDs into the seed.
$art = static fn(string $slug): int => (int) (get_page_by_path($slug, OBJECT, 'attachment')->ID ?? 0);
$cover = $art('lils-legacy-challenge-artwork-featuring-a-participant-in-a-cowboy-hat');
$body = self::design(
  'section',
  ['alignment' => 'center'],
  self::heading('Three Years of Cards, Two Deans')
  . self::paragraph('For years, Dean Lil helped shape the Texas McCombs community. During 40 Hours for the Forty Acres, the school invited alumni and friends to honor her legacy with a gift to the McCombs Dean’s Discretionary Fund.'),
);
$body .= self::design('content-media-split', ['surface' => 'brand', 'padding' => 'roomy'], self::design(
  'section',
  [],
  self::heading('Defining the Brand Direction')
  . self::paragraph('A handwritten name, bold lettering and a row of Texas stars gave the challenge a signature of its own. Burnt orange tied the campaign together, from the first email invitation to the graphics donors could share and the thank-you cards they received.'),
)
  . self::design('media', ['mediaId' => $art('lils-legacy-challenge-wordmark'), 'slot' => 'half', 'displayWidth' => 'large']));
$body .= self::design(
  'layout',
  ['variant' => 'wide-first', 'alignItems' => 'start', 'className' => 'mae-campaign-gallery'],
  self::design(
    'layout',
    ['variant' => 'stack'],
    self::design('media', ['mediaId' => $art('lils-legacy-challenge-campaign-banner'), 'slot' => 'half'])
    . self::design('media', ['mediaId' => $art('i-donated-to-lils-legacy-challenge-social-graphic'), 'slot' => 'half'])
    . self::design('media', ['mediaId' => $art('lils-legacy-challenge-thank-you-envelope'), 'slot' => 'half']),
  )
  . self::design('media', ['mediaId' => $art('lils-legacy-challenge-fundraising-email'), 'slot' => 'half', 'expandable' => true, 'expandLabel' => 'View full email']),
);
$id = $this->post(
  Content::CASE_STUDY,
  'lils-legacy-challenge',
  $title,
  'publish',
  $body . $closing,
  self::hero(['lead' => $lead, 'copy' => $summary, 'image' => $cover]) + ['mae_brand_color' => '#df6f1d', '_thumbnail_id' => $cover],
  ['post_excerpt' => $summary],
);
return ['card' => ['id' => $id, 'lead' => $lead, 'labels' => 'Higher Education, Fundraising']];
