<?php

declare(strict_types=1);

namespace MaeStormDesign;

return $this->post('page', 'design-error-page', 'Design error screen', 'private', '', self::hero([
  'lead' => '404 Error', 'headline' => 'Wrong Place. Right Time.',
  'copy' => 'The page you’re looking for isn’t here, but the rest of the experience is still on.',
  'link_one_text' => 'Start Your Project', 'link_one_url' => '/start-your-project/',
  'link_two_text' => 'View Work', 'link_two_url' => '/case-studies/',
]));
