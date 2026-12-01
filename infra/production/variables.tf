variable "project_id" {
  type        = string
  description = "Google Cloud project containing the Recipes VM and Design resources."
}

variable "region" {
  type    = string
  default = "us-central1"
}

variable "zone" {
  type    = string
  default = "us-central1-a"
}

variable "operator_email" {
  type        = string
  description = "Operator mailbox for Design uptime and backup alerts."
}

variable "alerts_enabled" {
  type        = bool
  default     = false
  description = "Enable Design alert policies after launch and the first backup."
}
