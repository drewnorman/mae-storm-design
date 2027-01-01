<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Blocks implements Feature
{
  public function register_hooks(): void
  {
    add_action('init', [$this, 'register_blocks']);
    add_filter('block_categories_all', static function (array $categories): array {
      $categories[] = ['slug' => 'mae-storm-design', 'title' => __('Mae Storm Design', 'mae-storm-design')];
      return $categories;
    });
    add_filter('allowed_block_types_all', [$this, 'hide_utility_blocks'], 10, 2);
  }

  public function hide_utility_blocks($allowed, $context)
  {
    if (($context->post->ID ?? 0) === (int) get_option('mae_design_404_page') && !empty($context->post->ID)) {
      return [];
    }
    return $allowed;
  }

  public function register_blocks(): void
  {
    $root = dirname(__DIR__);
    $asset = $root . '/build/index.asset.php';
    $editor = 'mae-storm-design-editor';
    if (is_readable($asset)) {
      $build = require $asset;
      wp_register_script($editor, plugins_url('build/index.js', $root . '/mae-storm-design.php'), $build['dependencies'], $build['version'], ['in_footer' => true]);
    }

    $string = static fn(string $default = ''): array => ['type' => 'string', 'default' => $default];
    $array = ['type' => 'array', 'default' => []];
    $id = ['type' => 'integer', 'default' => 0];
    $toggle = ['type' => 'boolean', 'default' => false];
    $blocks = [
      'section' => ['Section', ['surface' => $string(), 'alignment' => $string(), 'width' => $string()]],
      'layout' => ['Layout', ['variant' => $string('equal'), 'gap' => $string(), 'alignItems' => $string(), 'keepColumns' => $toggle, 'carousel' => $toggle]],
      'cards' => ['Cards', ['variant' => $string('services')]],
      'card' => ['Card', []],
      'content-media-split' => ['Content / Media Split', ['variant' => $string('content-first'), 'surface' => $string(), 'gap' => $string(), 'padding' => $string()]],
      'callout' => ['Callout', ['variant' => $string('light')]],
      'media' => ['Media', [
        'mediaId' => $id, 'slot' => $string('full'), 'displayWidth' => $string(), 'crop' => $string(), 'outset' => $toggle, 'expandable' => $toggle,
        'expandLabel' => $string(),
        'focalPoint' => ['type' => 'object', 'default' => ['x' => .5, 'y' => .5]],
      ]],
      'palette-comparison' => ['Palette Comparison', [
        'original' => $array, 'revised' => $array, 'originalImageId' => $id, 'revisedImageId' => $id, 'presentation' => $string('swatches'),
      ]],
      'case-studies-collection' => ['Case Studies Collection', ['items' => $array]],
      'form' => ['Form', ['formType' => $string('inquiry'), 'formId' => $id]],
    ];
    foreach ($blocks as $name => [$title, $attributes]) {
      register_block_type('mae-storm-design/' . $name, [
        'api_version' => 3,
        'title' => $title,
        'category' => 'mae-storm-design',
        'attributes' => $attributes,
        'supports' => ['html' => false],
        'editor_script_handles' => wp_script_is($editor, 'registered') ? [$editor] : [],
        'render_callback' => static fn($attrs, $inner) => self::render($name, $attrs, $inner),
      ]);
    }
    if (wp_script_is($editor, 'registered')) {
      wp_add_inline_script($editor, 'window.maeDesignEditor = ' . wp_json_encode([
        'blocks' => $blocks,
        'hero' => array_keys(Content::HERO),
        'brand' => array_keys(Content::BRAND),
        'formIds' => get_option('mae_design_forms', []),
      ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }
  }

  private static function render(string $name, array $attrs, string $inner): string
  {
    $class = 'mae-' . $name;
    $tag = 'div';
    $wrapper = [];
    switch ($name) {
      case 'section':
        $class .= self::modifier($class, $attrs['width'], ['compact', 'narrow', 'bleed']);
        if ($attrs['alignment'] === 'center') {
          $class .= ' mae-centered';
        }
        break;
      case 'layout':
        $class .= self::modifier($class, $attrs['variant'], ['equal', 'wide-first', 'three', 'logos', 'stack']);
        $class .= self::modifier('mae-align', $attrs['alignItems'], ['start']);
        if ($attrs['carousel'] && $attrs['variant'] === 'equal') {
          $class .= ' mae-carousel';
        } elseif ($attrs['keepColumns']) {
          $class .= ' mae-layout--keep-columns';
        }
        break;
      case 'cards':
        $class .= self::modifier($class, $attrs['variant'], ['services', 'numbered']);
        $tag = $attrs['variant'] === 'numbered' ? 'ol' : 'ul';
        break;
      case 'card':
        $tag = 'li';
        break;
      case 'content-media-split':
        $class .= self::modifier($class, $attrs['variant'], ['content-first', 'media-first', 'asymmetric']);
        $class .= self::modifier('mae-padding', $attrs['padding'], ['roomy']);
        break;
      case 'callout':
        $class .= self::modifier($class, $attrs['variant'], ['light', 'stories']);
        break;
      case 'media':
        $inner = self::media($attrs);
        if ($inner !== '' && $attrs['expandable']) {
          $class .= ' mae-media--expandable';
          $url = wp_get_attachment_url($attrs['mediaId']);
          $label = trim($attrs['expandLabel']);
          $inner = '<a class="mae-expand" href="' . esc_url($url) . '">' . $inner
            . '<span>' . esc_html($label !== '' ? $label : __('View full image', 'mae-storm-design')) . '</span></a>';
        }
        $class .= self::modifier($class, $attrs['slot'], ['logo']);
        $class .= self::modifier('mae-media-width', $attrs['displayWidth'], ['small', 'medium', 'large']);
        if ($attrs['outset']) {
          $class .= ' mae-media--outset';
        }
        $crop = self::modifier('mae-media-crop', $attrs['crop'], ['landscape', 'wide']);
        if ($crop !== '') {
          $class .= ' mae-media--crop' . $crop;
          $x = self::position($attrs['focalPoint']['x'] ?? null);
          $y = self::position($attrs['focalPoint']['y'] ?? null);
          $wrapper['style'] = "--media-position: {$x}% {$y}%";
        }
        $tag = 'figure';
        break;
      case 'form':
        $form_type = $attrs['formType'] === 'newsletter' ? 'newsletter' : 'inquiry';
        $id = $attrs['formId'] ?: (int) (get_option('mae_design_forms', [])[$form_type] ?? 0);
        $inner = $id && get_post_type($id) === 'forminator_forms' && get_post_status($id) === 'publish' && shortcode_exists('forminator_form')
          ? do_shortcode('[forminator_form id="' . $id . '"]') : '';
        $class .= ' mae-form--' . $form_type;
        break;
      case 'palette-comparison':
        $inner = self::palette($attrs['original'], __('Original palette', 'mae-storm-design'), $attrs['originalImageId'], $attrs['presentation'])
          . self::palette($attrs['revised'], __('New palette', 'mae-storm-design'), $attrs['revisedImageId'], $attrs['presentation']);
        break;
      case 'case-studies-collection':
        $inner = self::collection($attrs['items']);
        break;
    }
    if ($inner === '') {
      return '';
    }
    $has_services = $name === 'section'
      && array_intersect(['mae-services', 'design-services'], explode(' ', $attrs['className'] ?? '')) !== [];
    if ($has_services || ($name === 'callout' && $attrs['variant'] === 'light')) {
      $inner .= '<span class="mae-gradient-bar" aria-hidden="true"></span>';
    }
    $class .= self::modifier('mae-surface', $attrs['surface'] ?? '', ['brand', 'muted', 'newsletter']);
    $class .= self::modifier('mae-gap', $attrs['gap'] ?? '', ['compact', 'roomy']);
    return '<' . $tag . ' ' . get_block_wrapper_attributes($wrapper + ['class' => $class]) . '>' . $inner . '</' . $tag . '>';
  }

  private static function position(mixed $value): float
  {
    return is_numeric($value) ? 100 * min(1, max(0, (float) $value)) : 50;
  }

  private static function modifier(string $base, string $value, array $choices): string
  {
    return in_array($value, $choices, true) ? ' ' . $base . '--' . $value : '';
  }

  /** @return array<string, string> */
  private static function breakpoints(): array
  {
    static $breakpoints;
    return $breakpoints ??= json_decode(
      file_get_contents(__DIR__ . '/../breakpoints.json'),
      true,
      flags: JSON_THROW_ON_ERROR,
    );
  }

  private static function media(array $attributes): string
  {
    $breakpoints = self::breakpoints();
    $sizes = match ($attributes['slot']) {
      'third' => sprintf('(width < %s) 100vw, 34vw', $breakpoints['sm']),
      'half' => sprintf('(width < %s) 100vw, 56vw', $breakpoints['lg']),
      'logo' => 'min(34vw, 260px)',
      default => '100vw',
    };
    $sizes = match ($attributes['displayWidth']) {
      'small' => '210px',
      'medium' => 'min(100vw, 441px)',
      'large' => 'min(100vw, 512px)',
      default => $sizes,
    };
    return Media::picture($attributes['mediaId'], $sizes);
  }

  private static function palette(array $swatches, string $title, int $image_id, string $presentation): string
  {
    $groups = ['primary' => '', 'secondary' => '', 'other' => ''];
    foreach ($swatches as $swatch) {
      if (!is_array($swatch) || !is_string($swatch['color'] ?? null) || !is_string($swatch['label'] ?? null)) {
        continue;
      }
      $color = sanitize_hex_color($swatch['color']);
      if ($color) {
        $hex = substr($color, 1);
        if (strlen($hex) === 3) {
          $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $rgb = array_map('hexdec', str_split($hex, 2));
        $cmyk = self::text($swatch, 'cmyk');
        $label = trim($swatch['label']);
        $group = 'other';
        if (preg_match('/^(primary|secondary)\s+(.+)$/i', $label, $parts)) {
          $group = strtolower($parts[1]);
          $label = $parts[2];
        }
        $groups[$group] .= '<li><span class="mae-swatch" style="--swatch:' . esc_attr($color) . '" aria-hidden="true"></span>'
          . '<span>' . esc_html($label) . '</span><small>' . esc_html(strtoupper($color)) . '</small>'
          . '<small>RGB ' . esc_html(implode(' ', $rgb)) . '</small>'
          . ($cmyk === '' ? '' : '<small>CMYK ' . esc_html($cmyk) . '</small>') . '</li>';
      }
    }
    $headings = ['primary' => __('Primary', 'mae-storm-design'), 'secondary' => __('Secondary', 'mae-storm-design'), 'other' => __('Other colors', 'mae-storm-design')];
    $result = '';
    foreach ($groups as $group => $items) {
      if ($items !== '') {
        $result .= '<div class="mae-palette-row"><h4>' . esc_html($headings[$group]) . '</h4><ul>' . $items . '</ul></div>';
      }
    }
    $breakpoints = self::breakpoints();
    if ($presentation === 'artwork' || $result === '') {
      $picture = Media::picture($image_id, sprintf('(width < %s) 100vw, min(50vw, 520px)', $breakpoints['sm']));
      if ($picture !== '') {
        return '<div>' . $picture . '</div>';
      }
    }
    return $result === '' ? '' : '<div><h3>' . esc_html($title) . '</h3>' . $result . '</div>';
  }

  private static function collection(array $items): string
  {
    $result = '';
    foreach ($items as $item) {
      if (!is_array($item) || !is_numeric($item['id'] ?? null)) {
        continue;
      }
      $post = get_post((int) $item['id']);
      if (!$post || $post->post_type !== Content::CASE_STUDY || $post->post_status !== 'publish' || $post->post_password !== '') {
        continue;
      }
      $title = self::text($item, 'title') ?: get_the_title($post);
      $lead = self::text($item, 'lead');
      $summary = self::text($item, 'summary') ?: $post->post_excerpt;
      $title_id = wp_unique_id('design-case-title-');
      $result .= '<article><a class="mae-case-link" href="' . esc_url(get_permalink($post)) . '" aria-labelledby="' . esc_attr($title_id) . '">'
        . Media::picture((int) get_post_thumbnail_id($post), 'min(100vw, 1091px)', false, '')
        . '<div class="mae-case-link__copy">'
        . ($lead !== '' ? '<p class="mae-lead">' . esc_html($lead) . '</p>' : '')
        . '<h2 id="' . esc_attr($title_id) . '">' . esc_html($title) . '</h2>'
        . ($summary !== '' ? '<p>' . esc_html($summary) . '</p>' : '');
      $labels = array_filter(array_map('trim', explode(',', self::text($item, 'labels'))));
      if ($labels) {
        $result .= '<ul class="mae-case-labels"><li>' . implode('</li><li>', array_map('esc_html', $labels)) . '</li></ul>';
      }
      $result .= '</div></a></article>';
    }
    return $result;
  }

  private static function text(array $item, string $key): string
  {
    return is_string($item[$key] ?? null) ? trim($item[$key]) : '';
  }
}
