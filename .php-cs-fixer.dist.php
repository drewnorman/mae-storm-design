<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$dirs = array_filter(
  [__DIR__ . '/themes', __DIR__ . '/plugins', __DIR__ . '/local', __DIR__ . '/scripts'],
  'is_dir',
);

$finder = Finder::create()
  ->in($dirs)
  ->exclude(['build', 'dist', 'vendor'])
  ->append([__FILE__, __DIR__ . '/.twig-cs-fixer.dist.php']);

return (new Config())
  ->setIndent('  ')
  ->setUsingCache(false)
  ->setRules(['@PER-CS' => true])
  ->setFinder($finder);
