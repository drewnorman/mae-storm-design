data "google_compute_instance" "shared" {
  name = "mae-storm-eats-production"
  zone = var.zone
}

locals {
  host_identity = "serviceAccount:${one(data.google_compute_instance.shared.service_account).email}"
  domain        = "maestormdesign.com"
}

resource "google_secret_manager_secret" "wordpress" {
  secret_id           = "mae-storm-design-production"
  deletion_protection = true
  replication {
    auto {}
  }
}

resource "google_secret_manager_secret_iam_member" "host_wordpress" {
  secret_id = google_secret_manager_secret.wordpress.id
  role      = "roles/secretmanager.secretAccessor"
  member    = local.host_identity
}

resource "google_storage_bucket" "backups" {
  name                        = "${var.project_id}-mae-storm-design-backups"
  location                    = var.region
  force_destroy               = false
  uniform_bucket_level_access = true
  public_access_prevention    = "enforced"

  lifecycle_rule {
    condition { age = 90 }
    action { type = "Delete" }
  }
}

resource "google_storage_bucket_iam_member" "host_uploads" {
  bucket = google_storage_bucket.backups.name
  role   = "roles/storage.objectCreator"
  member = local.host_identity
}

resource "google_storage_bucket_iam_member" "host_integrity_checks" {
  bucket = google_storage_bucket.backups.name
  role   = "roles/storage.objectViewer"
  member = local.host_identity
}

resource "google_monitoring_uptime_check_config" "https" {
  display_name = "Mae Storm Design HTTPS"
  timeout      = "10s"
  period       = "60s"

  http_check {
    path         = "/wp-login.php"
    port         = 443
    use_ssl      = true
    validate_ssl = true
  }

  monitored_resource {
    type = "uptime_url"
    labels = {
      host       = local.domain
      project_id = var.project_id
    }
  }
}

resource "google_monitoring_notification_channel" "operator" {
  display_name = "Mae Storm Design operator"
  type         = "email"
  labels       = { email_address = var.operator_email }
}

resource "google_monitoring_alert_policy" "uptime" {
  display_name = "Mae Storm Design HTTPS unavailable"
  combiner     = "OR"
  enabled      = var.alerts_enabled

  conditions {
    display_name = "HTTPS probes failed"
    condition_threshold {
      filter          = "metric.type = \"monitoring.googleapis.com/uptime_check/check_passed\" AND resource.type = \"uptime_url\" AND metric.label.check_id = \"${google_monitoring_uptime_check_config.https.uptime_check_id}\""
      comparison      = "COMPARISON_GT"
      threshold_value = 1
      duration        = "120s"
      aggregations {
        alignment_period     = "60s"
        per_series_aligner   = "ALIGN_NEXT_OLDER"
        cross_series_reducer = "REDUCE_COUNT_FALSE"
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.operator.name]
}

resource "google_logging_metric" "backup_success" {
  name   = "mae_storm_design_backup_success"
  filter = "logName = \"projects/${var.project_id}/logs/mae-storm-design-backup\" AND severity = \"INFO\" AND resource.type = \"global\""
  metric_descriptor {
    metric_kind = "DELTA"
    value_type  = "INT64"
  }
}

resource "google_monitoring_alert_policy" "backup" {
  display_name = "Mae Storm Design backup missing"
  combiner     = "OR"
  enabled      = var.alerts_enabled

  conditions {
    display_name = "No successful backup for 23.5 hours"
    condition_absent {
      filter   = "metric.type = \"logging.googleapis.com/user/${google_logging_metric.backup_success.name}\" AND resource.type = \"global\""
      duration = "84600s"
    }
  }

  notification_channels = [google_monitoring_notification_channel.operator.name]
}
