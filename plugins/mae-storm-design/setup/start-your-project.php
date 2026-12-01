<?php

declare(strict_types=1);

namespace MaeStormDesign;

return $this->post('page', 'start-your-project', 'Start Your Project', 'publish', self::design('form', ['formType' => 'inquiry']), self::hero([
  'headline' => 'Start Your Project',
  'copy' => "The most impactful experiences are built through collaboration. We work with organizations to translate their stories into cohesive brand and event experiences that feel authentic and memorable.\n\nLet’s create an experience.",
]));
