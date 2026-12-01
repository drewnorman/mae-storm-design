<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use TwigCsFixer\Config\Config;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\Twig;

$finder = Finder::create()
  ->files()
  ->name('*.twig')
  ->in(__DIR__ . '/themes/mae-storm-design/views');

return (new Config('Mae Storm Design'))
  ->setRuleset((new Ruleset())->addStandard(new Twig()))
  ->setFinder($finder)
  ->setCacheFile(null);
