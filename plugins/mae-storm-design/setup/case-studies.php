<?php

declare(strict_types=1);

namespace MaeStormDesign;

$closing = $this->closing('light');
$entries = [];
foreach (['gala', 'helpline', 'conference', 'lil'] as $case) {
  $entry = require __DIR__ . '/case-' . $case . '.php';
  if (isset($entry['card'])) {
    $entries[] = $entry['card'];
  }
}
return $this->post(
  'page',
  'case-studies',
  'Case Studies',
  'publish',
  self::design('case-studies-collection', ['items' => $entries]) . $closing,
  self::hero(['headline' => 'Case Studies']),
);
