<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Media implements Feature
{
  private const QUALITY = 90;
  private const FORMATS = ['avif' => 'image/avif', 'webp' => 'image/webp'];

  public function register_hooks(): void
  {
    add_filter('render_block_core/image', [$this, 'image_block'], 10, 2);
    add_filter('wp_calculate_image_srcset', [$this, 'include_original'], 10, 5);
    add_filter('wp_generate_attachment_metadata', [$this, 'schedule'], 10, 2);
    add_action('mae_optimize_image', [$this, 'generate']);
    add_action('delete_attachment', [$this, 'remove_alternatives']);
    if (defined('WP_CLI') && WP_CLI) {
      \WP_CLI::add_command('mae media optimize', [$this, 'optimize']);
    }
  }

  public function schedule(array $metadata, int $id): array
  {
    if (wp_attachment_is_image($id) && !wp_next_scheduled('mae_optimize_image', [$id])) {
      wp_schedule_single_event(time(), 'mae_optimize_image', [$id]);
    }
    return $metadata;
  }

  // WordPress caps the display copy at 2560px on either axis, even for tall artwork.
  public function include_original(array $sources, array $size, string $src, array $meta, int $id): array
  {
    if (empty($meta['original_image']) || !str_ends_with(pathinfo($meta['file'], PATHINFO_FILENAME), '-scaled')
      || !isset($sources[$meta['width']]) || !wp_image_matches_ratio($meta['width'], $meta['height'], ...$size)) {
      return $sources;
    }
    $path = wp_get_original_image_path($id);
    $url = wp_get_original_image_url($id);
    $original = $path && is_readable($path) ? wp_getimagesize($path) : false;
    if ($url && $original && $original[0] > $meta['width'] && wp_image_matches_ratio($original[0], $original[1], $meta['width'], $meta['height'])) {
      $sources[$original[0]] = ['url' => $url, 'descriptor' => 'w', 'value' => $original[0]];
    }
    return $sources;
  }

  public static function picture(int $id, string $sizes, bool $eager = false, ?string $alt = null): string
  {
    if (!$id || !wp_attachment_is_image($id)) {
      return '';
    }
    $attrs = ['sizes' => $sizes, 'loading' => $eager ? 'eager' : 'lazy', 'decoding' => 'async'];
    if ($eager) {
      $attrs['fetchpriority'] = 'high';
    }
    if ($alt !== null) {
      $attrs['alt'] = $alt;
    }
    $image = wp_get_attachment_image($id, 'full', false, $attrs);
    return $image ? self::wrap($id, $image, $sizes, $eager) : '';
  }

  public function image_block(string $html, array $block): string
  {
    $id = (int) ($block['attrs']['id'] ?? 0);
    if (!$id || str_contains($html, '<picture') || !wp_attachment_is_image($id)) {
      return $html;
    }
    // Preserve the editor's alt text, classes, link, caption and lightbox attributes.
    return preg_replace_callback('/<img\b[^>]*>/i', static function (array $match) use ($id): string {
      $tag = new \WP_HTML_Tag_Processor($match[0]);
      if (!$tag->next_tag('img')) {
        return $match[0];
      }
      $sizes = $tag->get_attribute('sizes') ?: '100vw';
      return self::wrap($id, $match[0], $sizes, $tag->get_attribute('loading') !== 'lazy');
    }, $html, 1);
  }

  private static function wrap(int $id, string $image, string $sizes, bool $eager): string
  {
    $metadata = wp_get_attachment_metadata($id);
    $path = get_attached_file($id);
    $full = wp_get_attachment_image_src($id, 'full');
    $sources = '';
    if (!$eager && !str_starts_with($sizes, 'auto')) {
      $sizes = 'auto, ' . $sizes;
    }
    if ($metadata && $path && $full) {
      $candidates = wp_calculate_image_srcset([$full[1], $full[2]], $full[0], $metadata, $id);
      $entries = $candidates ? explode(', ', $candidates) : [$full[0] . ' ' . $full[1] . 'w'];
      foreach (self::FORMATS as $extension => $mime) {
        $alternatives = [];
        foreach ($entries as $entry) {
          [$url, $width] = explode(' ', $entry, 2);
          $filename = rawurldecode(wp_basename((string) wp_parse_url($url, PHP_URL_PATH)));
          if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === $extension) {
            $alternatives[] = $entry;
          } elseif ($filename === basename($filename) && is_file(dirname($path) . '/' . $filename . '.mae.' . $extension)) {
            $alternate_url = preg_replace('/(?=[?#]|$)/', '.mae.' . $extension, $url, 1);
            $alternatives[] = $alternate_url . ' ' . $width;
          }
        }
        if (count($alternatives) === count($entries)) {
          $sources .= '<source type="' . esc_attr($mime) . '" srcset="' . esc_attr(implode(', ', $alternatives)) . '" sizes="' . esc_attr($sizes) . '">';
        }
      }
    }
    return '<picture>' . $sources . $image . '</picture>';
  }

  private static function files(int $id): array
  {
    $main = get_attached_file($id);
    if (!$main) {
      return [];
    }
    $metadata = wp_get_attachment_metadata($id);
    $variants = array_column($metadata['sizes'] ?? [], 'file');
    if (!empty($metadata['original_image'])) {
      $variants[] = $metadata['original_image'];
    }
    return array_unique([$main, ...array_map(static fn($file) => dirname($main) . '/' . basename($file), $variants)]);
  }

  public function remove_alternatives(int $id): void
  {
    wp_clear_scheduled_hook('mae_optimize_image', [$id]);
    foreach (self::files($id) as $file) {
      foreach (array_keys(self::FORMATS) as $extension) {
        wp_delete_file($file . '.mae.' . $extension);
      }
    }
  }

  /** Generate AVIF and WebP alternatives. Optionally pass attachment IDs. */
  public function optimize(array $args): void
  {
    $unsupported = array_filter(self::FORMATS, static fn($mime) => !wp_image_editor_supports(['mime_type' => $mime]));
    if ($unsupported) {
      \WP_CLI::error('Missing image editor support for ' . implode(', ', $unsupported));
    }
    $errors = 0;
    $created = 0;
    $page = 1;
    do {
      $ids = $args ? array_map('absint', $args) : get_posts([
        'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image',
        'fields' => 'ids', 'posts_per_page' => 100, 'paged' => $page++, 'orderby' => 'ID', 'order' => 'ASC',
      ]);
      foreach ($ids as $id) {
        if (!wp_attachment_is_image($id)) {
          \WP_CLI::warning('Invalid image attachment ' . $id);
          ++$errors;
          continue;
        }
        [$count, $failed] = $this->generate($id);
        $created += $count;
        $errors += $failed;
      }
    } while (!$args && count($ids) === 100);
    if ($errors) {
      \WP_CLI::error(sprintf('Generated %d alternatives with %d errors.', $created, $errors));
    }
    \WP_CLI::success(sprintf('Generated %d alternatives.', $created));
  }

  public function generate(int $id): array
  {
    $created = $errors = 0;
    $refresh = get_post_meta($id, '_mae_image_quality', true) !== (string) self::QUALITY;
    foreach (self::files($id) as $file) {
      $type = wp_check_filetype($file)['type'];
      if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true)) {
        continue;
      }
      foreach (self::FORMATS as $extension => $mime) {
        $target = $file . '.mae.' . $extension;
        if ($type === $mime || (!$refresh && is_file($target) && filemtime($target) >= filemtime($file))) {
          continue;
        }
        $editor = wp_get_image_editor($file);
        if (!is_wp_error($editor)) {
          $editor->set_quality(self::QUALITY);
        }
        $temporary = dirname($file) . '/mae-' . wp_generate_uuid4() . '.' . $extension;
        $result = is_wp_error($editor) ? $editor : $editor->save($temporary, $mime);
        if (is_wp_error($result) || !rename($temporary, $target)) {
          wp_delete_file($temporary);
          error_log('Could not generate ' . basename($target));
          ++$errors;
          continue;
        }
        ++$created;
      }
    }
    if (!$errors && $created) {
      update_post_meta($id, '_mae_image_quality', self::QUALITY);
    }
    return [$created, $errors];
  }
}
