<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class CaseStudyLayouts
{
  private const NS = 'mae-storm-design/';

  // Older content stored these choices as custom classes instead of block attributes.
  private const PRESETS = [
    'case-brand-mark' => ['displayWidth' => 'large'],
    'case-photo-pair' => ['gap' => 'compact'],
    'case-photo--auction' => ['focalPoint' => ['x' => .5, 'y' => .24]],
    'case-photo--reception' => ['focalPoint' => ['x' => .5, 'y' => .52]],
    'case-stage' => ['crop' => 'wide', 'outset' => true, 'focalPoint' => ['x' => .5, 'y' => 0]],
    'case-gallery--asymmetric' => ['variant' => 'wide-first', 'alignItems' => 'start'],
    'collateral-split' => ['variant' => 'asymmetric', 'gap' => 'roomy'],
    'identity-panel' => ['padding' => 'roomy'],
  ];

  /**
   * Convert saved case study layout classes to editor settings.
   *
   * ## OPTIONS
   *
   * [--dry-run]
   * : List case studies that would change without saving them.
   */
  public static function run(array $args, array $options): void
  {
    $dry_run = isset($options['dry-run']);
    $posts = get_posts([
      'post_type' => Content::CASE_STUDY,
      'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
      'numberposts' => -1,
    ]);
    foreach ($posts as $post) {
      $blocks = parse_blocks($post->post_content);
      if (!self::upgrade($blocks)) {
        continue;
      }
      if (!$dry_run) {
        $id = wp_update_post(wp_slash(['ID' => $post->ID, 'post_content' => serialize_blocks($blocks)]), true);
        if (is_wp_error($id)) {
          \WP_CLI::error($id->get_error_message());
        }
      }
      \WP_CLI::log(($dry_run ? 'Would update ' : 'Updated ') . $post->post_name);
    }
    \WP_CLI::success('Case study layout check complete.');
  }

  private static function upgrade(array &$blocks): bool
  {
    $changed = false;
    foreach ($blocks as &$block) {
      $changed = self::upgrade($block['innerBlocks']) || $changed;
      $class_name = $block['attrs']['className'] ?? null;
      if (!str_starts_with($block['blockName'] ?? '', self::NS) || !is_string($class_name) || trim($class_name) === '') {
        continue;
      }
      $classes = preg_split('/\s+/', trim($class_name));
      $original = $classes;
      foreach ($classes as $index => $class) {
        $preset = preg_replace('/^(mae|design)-/', '', $class, 1);
        if ($preset === $class || !isset(self::PRESETS[$preset])) {
          continue;
        }
        $variant = $block['attrs']['variant'] ?? '';
        if (($preset === 'collateral-split' && $variant === 'media-first') || ($preset === 'case-gallery--asymmetric' && $variant === 'equal')) {
          unset($block['attrs']['variant']);
        }
        $block['attrs'] += self::PRESETS[$preset];
        self::upgrade_children($block['innerBlocks'], $preset);
        unset($classes[$index]);
      }
      if ($classes !== $original) {
        if ($classes) {
          $block['attrs']['className'] = implode(' ', $classes);
        } else {
          unset($block['attrs']['className']);
        }
        $changed = true;
      }
    }
    return $changed;
  }

  private static function upgrade_children(array &$children, string $preset): void
  {
    if ($preset === 'case-photo-pair') {
      self::add_to_media($children, ['crop' => 'landscape']);
    }
    if (in_array($preset, ['identity-panel', 'collateral-split'], true) && ($children[0]['blockName'] ?? null) === self::NS . 'section') {
      $children[0]['attrs'] += ['width' => 'compact'];
    }
    if ($preset !== 'identity-panel' || ($children[1]['blockName'] ?? null) !== self::NS . 'section' || $children[1]['attrs']) {
      return;
    }
    $media = &$children[1];
    $media['blockName'] = self::NS . 'layout';
    $media['attrs'] = ['variant' => 'stack', 'gap' => 'roomy'];
    self::add_to_media($media['innerBlocks'], ['displayWidth' => 'medium']);
    foreach ($media['innerBlocks'] as &$row) {
      if ($row['blockName'] === self::NS . 'layout') {
        $row['attrs'] += ['keepColumns' => true];
        self::add_to_media($row['innerBlocks'], ['displayWidth' => 'small']);
      }
    }
  }

  private static function add_to_media(array &$blocks, array $attrs): void
  {
    foreach ($blocks as &$block) {
      if ($block['blockName'] === self::NS . 'media') {
        $block['attrs'] += $attrs;
      }
    }
  }
}
