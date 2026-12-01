# Design production state

This root uses the existing `drew-infra-tofu-state` backend with prefix
`mae-storm-design/prod`. Set `TF_VAR_project_id` to the existing Google Cloud
project and `TF_VAR_operator_email` to the Design alert recipient. Region and
zone default to `us-central1` and `us-central1-a`. The existing Recipes VM
supplies its attached service account and external IP through a data lookup.

```sh
tofu -chdir=infra/production init
tofu -chdir=infra/production validate
tofu -chdir=infra/production plan -out=design-production.tfplan
tofu -chdir=infra/production show design-production.tfplan
```

The first plan should create only the Design secret, backup bucket, scoped
grants, uptime check, notification channel, log metric and two alert policies.
To review the proposed resource addresses and actions directly:

```sh
tofu -chdir=infra/production show -json design-production.tfplan |
  jq -r '.resource_changes[] | select(.mode == "managed") |
         [.address, (.change.actions | join(","))] | @tsv'
```

The Recipes root owns the VM, data disk, IP and firewall. Review any separate
Recipes bootstrap plan there. Design's host access uses the VM's existing
service identity. The bucket grants it object creation and read access for uploads and their
verification. Backup expiration is controlled by the bucket lifecycle. Use
the operator's recovery credentials to download an archive. Add the secret
payload outside OpenTofu, then enable the alert policies only after the
canonical site and the first uploaded backup are healthy. The initial plan
uses disabled alert policies.
