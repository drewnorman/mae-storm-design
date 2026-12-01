<?php

declare(strict_types=1);

namespace MaeStormDesign;

$services = '';
foreach ([
  'Brand Identity & Strategy' => 'Your organization has a story to share. Your visual identity should give that story a consistent presence.',
  'Event Experiences' => 'Your event should feel intentional from the moment attendees encounter it. Let’s create an experience worth talking about.',
  'Digital Marketing' => 'Your audience should be able to find you and recognize you across every platform they encounter your brand.',
] as $title => $copy) {
  $services .= self::design('card', [], self::heading($title, 3) . self::paragraph($copy));
}
$body = self::design(
  'section',
  ['width' => 'narrow', 'className' => 'mae-services'],
  self::heading('What your brand needs', 2, 'mae-service-title')
  . self::design('cards', ['variant' => 'services'], $services)
  . self::button('Tell me more', '/about/', style: 'arrow', justify: 'right'),
);
$body .= self::design(
  'section',
  ['width' => 'narrow', 'alignment' => 'center'],
  self::heading('Partners in Meaningful Work')
  . self::design(
    'layout',
    ['variant' => 'logos'],
    self::design('media', ['slot' => 'logo'])
    . self::design('media', ['slot' => 'logo'])
    . self::design('media', ['slot' => 'logo']),
  ),
);
$body .= $this->newsletter() . $this->closing('stories');
return $this->post('page', 'homepage', 'Home', 'publish', $body, self::hero([
  'headline' => 'Unforgettable Experiences', 'copy' => 'For moments that matter',
  'link_one_text' => 'Start Your Project', 'link_one_url' => '/start-your-project/',
  'link_two_text' => 'View Work', 'link_two_url' => '/case-studies/',
]));
