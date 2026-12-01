<?php

declare(strict_types=1);

namespace MaeStormDesign;

$steps = '';
foreach ([
  'Clarify' => 'We’ll discuss your goals, challenges, and what success looks like to identify the opportunity and determine the best path forward.',
  'Create' => 'We’ll present our recommended approach, walk through the options and investment, and help you choose what best supports your goals.',
  'Activate' => 'We’ll finalize the details, align on timelines and expectations, and make sure everything is in place before we get to work.',
] as $title => $copy) {
  $steps .= self::design('card', [], self::heading($title) . self::paragraph($copy));
}
return $this->post('page', 'about', 'About', 'publish', self::design('cards', ['variant' => 'numbered'], $steps)
  . $this->newsletter() . $this->closing('stories'), self::hero([
    'headline' => 'The Process', 'copy' => 'Developing a unique approach tailored for each project',
  ]));
