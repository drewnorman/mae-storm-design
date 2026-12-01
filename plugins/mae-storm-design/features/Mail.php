<?php

declare(strict_types=1);

namespace MaeStormDesign;

final class Mail implements Feature
{
  public function register_hooks(): void
  {
    // Never fall through to PHP mail, including when credentials are absent.
    add_filter('pre_wp_mail', static fn($result) => self::host() ? $result : false);
    add_action('phpmailer_init', [$this, 'configure'], PHP_INT_MAX);
    add_filter('forminator_form_get_admin_email_recipients', [$this, 'site_inbox'], 10, 4);
  }

  public function site_inbox(array $recipients, array $notification, array $data, $form): array
  {
    if (($notification['slug'] ?? '') === Forms::INQUIRY_NOTIFICATION
      && (int) ($form->id ?? 0) === (int) (get_option('mae_design_forms', [])['inquiry'] ?? 0)) {
      $inbox = sanitize_email(get_option('admin_email', ''));
      return $inbox !== '' ? [$inbox] : [];
    }
    return $recipients;
  }

  private static function host(): ?string
  {
    if (!getenv('MAE_STORM_DESIGN_MAILGUN_USER') || !getenv('MAE_STORM_DESIGN_MAILGUN_PASSWORD')) {
      return null;
    }
    return match (getenv('MAE_STORM_DESIGN_MAILGUN_REGION')) {
      'us' => 'smtp.mailgun.org',
      'eu' => 'smtp.eu.mailgun.org',
      default => null,
    };
  }

  public function configure(\PHPMailer\PHPMailer\PHPMailer $mailer): void
  {
    $mailer->isSMTP();
    $mailer->Host = self::host();
    $mailer->Timeout = 10;
    $mailer->Port = 587;
    $mailer->SMTPAuth = true;
    $mailer->SMTPSecure = $mailer::ENCRYPTION_STARTTLS;
    $mailer->Username = getenv('MAE_STORM_DESIGN_MAILGUN_USER');
    $mailer->Password = getenv('MAE_STORM_DESIGN_MAILGUN_PASSWORD');
    $mailer->Sender = 'info@maestormdesign.com';
    $mailer->setFrom($mailer->Sender, 'Mae Storm Design', false);
  }
}
