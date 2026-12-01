output "production_vm" {
  value = data.google_compute_instance.shared.name
}

output "production_ip" {
  value = one(one(data.google_compute_instance.shared.network_interface).access_config).nat_ip
}

output "secret_name" {
  value = google_secret_manager_secret.wordpress.secret_id
}

output "backup_bucket" {
  value = google_storage_bucket.backups.name
}
