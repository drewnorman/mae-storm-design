<?php

// From the checkout, pipe this file to wp eval-file - [apply] in the running container.
if (!defined('WP_CLI') || !WP_CLI) {
  exit;
}
if ($args !== [] && $args !== ['apply']) {
  WP_CLI::error('Expected no argument for preview, or apply to save.');
}
$apply = $args === ['apply'];
$updates = [];

$find = static function (string $slug, string $type = 'mae_case_study'): WP_Post {
  $post = get_page_by_path($slug, OBJECT, [$type]);
  if (!$post) {
    WP_CLI::error("Missing $type: $slug.");
  }
  return $post;
};

$conference = $find('ndvh-conference');
$old = 'Conference on Domestic Violence';
$new = '2026 National Conference on Domestic Violence';
$headline = get_post_meta($conference->ID, 'mae_hero_headline', true);
$changes = [];
if ($conference->post_title === $old) {
  $changes['post_title'] = $new;
} elseif ($conference->post_title !== $new) {
  WP_CLI::warning('Keeping the custom conference title.');
}
if ($headline === $old) {
  $changes['meta_input'] = ['mae_hero_headline' => $new];
} elseif ($headline !== '' && $headline !== $new) {
  WP_CLI::warning('Keeping the custom conference headline.');
}
$updates[$conference->ID] = $changes;

// Match exactly one block. Return null for unrelated blocks and [] for an existing treatment.
$update_block = static function (WP_Post $post, callable $edit) use (&$updates): void {
  $matches = 0;
  $changed = false;
  $content = traverse_and_serialize_blocks(parse_blocks($post->post_content), static function (&$block) use ($edit, &$matches, &$changed) {
    $patch = $edit($block);
    if ($patch !== null) {
      ++$matches;
      if ($patch) {
        $block['attrs'] = $patch + $block['attrs'];
        $changed = true;
      }
    }
  });
  if ($matches !== 1) {
    WP_CLI::error("Expected one matching block on $post->post_name, found $matches.");
  }
  $updates[$post->ID] = $changed ? ['post_content' => $content] : [];
};

$email = $find('lils-legacy-challenge-fundraising-email', 'attachment');
$update_block($find('lils-legacy-challenge'), static function ($block) use ($email) {
  $attrs = $block['attrs'];
  if ($block['blockName'] !== 'mae-storm-design/media' || empty($attrs['expandable']) || ($attrs['mediaId'] ?? null) !== $email->ID) {
    return null;
  }
  $label = trim($attrs['expandLabel'] ?? '');
  if ($label !== '' && $label !== 'View full email') {
    WP_CLI::warning('Keeping the custom fundraising email label.');
  }
  return $label === '' ? ['expandLabel' => 'View full email'] : [];
});

$update_block($find('teen-dating-abuse-helpline-campaign'), static function ($block) {
  if ($block['blockName'] !== 'mae-storm-design/layout' || count($block['innerBlocks']) !== 2) {
    return null;
  }
  foreach ($block['innerBlocks'] as $child) {
    if ($child['blockName'] !== 'mae-storm-design/media' || ($child['attrs']['slot'] ?? '') !== 'logo') {
      return null;
    }
  }
  $classes = trim($block['attrs']['className'] ?? '');
  return in_array('mae-parent-logos', preg_split('/\s+/', $classes), true) ? [] : ['className' => trim("$classes mae-parent-logos")];
});

$privacy_id = (int) get_option('wp_page_for_privacy_policy');
$privacy = $privacy_id ? get_post($privacy_id) : null;
if (!$privacy || $privacy->post_type !== 'page') {
  WP_CLI::error('Missing the configured privacy page.');
}
$contact = 'contact us at <a href="mailto:info@maestorm.design">info@maestorm.design</a>';
$copy = preg_replace(
  '~contact us through the <a\b[^>]*\shref="(?:https?://[^/"]+)?/start-your-project/"[^>]*>Start Your Project form</a>~',
  $contact,
  $privacy->post_content,
  -1,
  $count,
);
if ($count + substr_count($privacy->post_content, $contact) !== 1) {
  WP_CLI::error('Expected one matching privacy contact. Review the saved paragraph.');
}
$updates[$privacy->ID] = $count ? ['post_content' => $copy] : [];

// Finish checking all targets before the first write.
foreach ($updates as $id => $changes) {
  $slug = get_post_field('post_name', $id);
  if (!$changes) {
    WP_CLI::log("Unchanged: $slug");
    continue;
  }
  WP_CLI::log(($apply ? 'Updating ' : 'Would update ') . $slug . ' (' . implode(', ', array_keys($changes)) . ')');
  if ($apply) {
    $result = wp_update_post(wp_slash(['ID' => $id] + $changes), true);
    if (is_wp_error($result)) {
      WP_CLI::error($result->get_error_message());
    }
  }
}
