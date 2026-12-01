<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Forms
{
  public const INQUIRY_NOTIFICATION = 'notification-mae-design-inquiry';
  private const INQUIRY_SUBMIT_TEXT = 'Get in Touch';
  private const PLACEHOLDERS_APPLIED = '_mae_design_form_placeholders_v1';

  public static function seed(): void
  {
    if (!class_exists(\Forminator_API::class)) {
      \WP_CLI::error('Activate Forminator before setting up content.');
    }
    \Forminator_API::initialize(true);
    $ids = get_option('mae_design_forms', []);
    foreach (['inquiry' => 'Project inquiry', 'newsletter' => 'Newsletter signup'] as $type => $name) {
      $newsletter = $type === 'newsletter';
      $first = self::field('name-1', 'name', 'First Name', !$newsletter, 6);
      $email = self::field('email-1', 'email', 'Email Address', true, $newsletter ? 6 : 12, [
        'validation' => true, 'placeholder' => $newsletter ? 'Email Address' : 'Email',
      ]);
      $rows = $newsletter ? [[$first, $email]] : [
        [$first, self::field('name-2', 'name', 'Last Name', false, 6)],
        [$email],
        [self::field('textarea-1', 'textarea', 'What are you looking to accomplish?', true, 12, ['input_type' => 'paragraph'])],
      ];
      $id = (int) ($ids[$type] ?? 0);
      if (!$id || get_post_type($id) !== 'forminator_forms') {
        $existing = get_page_by_path(sanitize_title($name), OBJECT, 'forminator_forms');
        $id = $existing && $existing->post_type === 'forminator_forms' ? $existing->ID : 0;
      }
      if ($id) {
        self::update_saved_form($id, $rows, $newsletter);
        $ids[$type] = $id;
        update_option('mae_design_forms', $ids, false);
        continue;
      }
      $fields = [];
      foreach ($rows as $index => $row) {
        $fields[] = ['wrapper_id' => 'wrapper-mae-' . $index, 'fields' => $row];
      }
      $settings = \Forminator_Custom_Form_Admin::get_default_settings($name, [
        'enable-ajax' => 'true',
        'validation-inline' => true,
        'honeypot' => '1',
        'store_submissions' => '1',
        'use_ajax_load' => '0',
        'submission-behaviour' => 'behaviour-hide',
        'thankyou-message' => $newsletter ? 'Thank you for signing up!' : 'Thank you for sharing your project. We’ll be in touch soon.',
        'submitData' => [
          'custom-submit-text' => $newsletter ? 'Submit' : self::INQUIRY_SUBMIT_TEXT,
          'custom-invalid-form-message' => 'Please review the highlighted fields.',
        ],
      ]);
      $notifications = $newsletter ? [] : [[
        'slug' => self::INQUIRY_NOTIFICATION,
        'label' => 'Site inbox',
        'type' => 'default',
        'email-recipients' => 'default',
        'recipients' => get_option('admin_email'),
        'replyto-email' => '{email-1}',
        'email-subject' => 'New Mae Storm Design project inquiry',
        'email-editor' => '<p>A new inquiry was submitted on {site_url}.</p>{all_fields}',
      ]];
      $id = \Forminator_Custom_Form_Admin::update(0, $name, 'publish', (object) compact('settings', 'fields', 'notifications'));
      $ids[$type] = Setup::check_id($id, 'Forminator form ' . $name);
      update_post_meta($id, self::PLACEHOLDERS_APPLIED, 1);
      update_option('mae_design_forms', $ids, false);
    }
  }

  private static function update_saved_form(int $id, array $rows, bool $newsletter): void
  {
    $update_fields = !get_post_meta($id, self::PLACEHOLDERS_APPLIED, true);
    if (!$update_fields && $newsletter) {
      return;
    }
    $key = \Forminator_Base_Form_Model::META_KEY;
    $saved = get_post_meta($id, $key, true);
    $updated = $saved;
    if ($update_fields) {
      if (!is_array($saved['fields'] ?? null)) {
        \WP_CLI::error('Missing field definitions for form ' . $id);
      }
      $updated['fields'] = self::with_field_prompts($saved['fields'], $rows, $newsletter);
    }
    if (!$newsletter && ($saved['settings']['submitData']['custom-submit-text'] ?? '') === 'Start Your Project') {
      $updated['settings']['submitData']['custom-submit-text'] = self::INQUIRY_SUBMIT_TEXT;
    }
    // Compare the original definition so a concurrent editor save can be retried.
    if ($updated !== $saved && !update_post_meta($id, $key, wp_slash($updated), $saved)) {
      \WP_CLI::error('Could not update form ' . $id . '. Rerun setup to retry.');
    }
    if ($update_fields) {
      update_post_meta($id, self::PLACEHOLDERS_APPLIED, 1);
    }
  }

  private static function with_field_prompts(array $saved_fields, array $rows, bool $newsletter): array
  {
    $defaults = array_column(array_merge(...$rows), null, 'element_id');
    $fields = [];
    foreach ($saved_fields as $field) {
      $slug = $field['element_id'];
      if ($newsletter && $slug === 'consent-1' && $field['type'] === 'consent') {
        continue;
      }
      $default = $defaults[$slug] ?? null;
      if ($default && $field['type'] === $default['type'] && ($field['placeholder'] ?? '') === '') {
        $label = $field['field_label'] ?? '';
        $field['placeholder'] = $label && $label !== $default['field_label'] ? $label : $default['placeholder'];
      }
      $fields[] = $field;
    }
    return $fields;
  }

  private static function field(string $id, string $type, string $label, bool $required, int $width, array $additional = []): array
  {
    return $additional + [
      'element_id' => $id, 'type' => $type, 'field_label' => $label, 'placeholder' => $label,
      'required' => $required ? 'true' : false, 'cols' => (string) $width,
    ];
  }
}
