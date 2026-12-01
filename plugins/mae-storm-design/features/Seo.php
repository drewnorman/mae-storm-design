<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Seo implements Feature
{
  private const DESCRIPTIONS = [
    'homepage' => 'Mae Storm Design creates brand identities, event experiences and digital campaigns for nonprofits, universities and organizations with a story to share.',
    'case-studies' => 'Explore Mae Storm Design’s branding, fundraising and event design work for Texas McCombs, the National Domestic Violence Hotline and Love is Respect.',
    'about' => 'See how Mae Storm Design works with your team to clarify your goals, develop a creative direction and bring your brand or event to life.',
    'start-your-project' => 'Tell Mae Storm Design about your organization, your goals and the brand, event or digital campaign you have in mind.',
    'privacy-policy' => 'Learn how Mae Storm Design handles information shared through this website, including project inquiries and newsletter signups.',
    '30th-anniversary-gala' => 'See how Mae Storm Design brought three decades of the National Domestic Violence Hotline’s work to life through gala invitations, programs and event graphics.',
    'teen-dating-abuse-helpline-campaign' => 'Explore the accessible identity, color palette and outreach materials created for the National Teen Dating Abuse Helpline and Love is Respect.',
    'ndvh-conference' => 'See how Austin’s music and Western heritage shaped the Amplifying Hope identity for the National Domestic Violence Hotline’s conference.',
    'lils-legacy-challenge' => 'Explore Lil’s Legacy Challenge, a Texas McCombs fundraising campaign connecting alumni through email, social graphics and print for 40 Hours for the Forty Acres.',
  ];

  public function register_hooks(): void
  {
    add_filter('wpseo_frontend_presentation', static function ($presentation) {
      if (!is_singular(['page', Content::CASE_STUDY]) || post_password_required()) {
        return $presentation;
      }
      $post = get_queried_object();
      if (!$presentation->meta_description) {
        $copy = $post->post_excerpt ?: get_post_meta($post->ID, 'mae_hero_copy', true);
        $copy = $copy ?: wp_strip_all_tags(strip_shortcodes($post->post_content));
        $presentation->meta_description = wp_html_excerpt($copy, 155, '…') ?: self::DESCRIPTIONS['homepage'];
      }
      return $presentation;
    });
  }

  public static function seed(): void
  {
    if (!class_exists(\WPSEO_Options::class)) {
      return;
    }
    if (!\WPSEO_Options::get('og_default_image') && !\WPSEO_Options::get('og_default_image_id')) {
      \WPSEO_Options::set('og_default_image', get_theme_file_uri('assets/social.jpg'));
    }
    if (!\WPSEO_Options::get('company_name')) {
      \WPSEO_Options::set('company_name', 'Mae Storm Design');
    }
    foreach (self::DESCRIPTIONS as $slug => $description) {
      $post = get_page_by_path($slug, OBJECT, ['page', Content::CASE_STUDY]);
      if (!$post) {
        continue;
      }
      $title = match ($slug) {
        'homepage' => 'Mae Storm Design %%sep%% Brand Identity & Event Design',
        'about' => 'Our Design Process %%sep%% Mae Storm Design',
        default => '%%title%% %%sep%% Mae Storm Design',
      };
      foreach (['title' => $title, 'metadesc' => $description] as $key => $value) {
        $meta = '_yoast_wpseo_' . $key;
        if (!get_post_meta($post->ID, $meta, true)) {
          update_post_meta($post->ID, $meta, $value);
        }
      }
    }
  }
}
