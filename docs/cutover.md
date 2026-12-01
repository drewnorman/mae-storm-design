# Mae Storm Design production cutover and rollback

Canonical WordPress URL is `https://maestormdesign.com`. Caddy serves HTTPS on the
shared Recipes VM, with Eats at `127.0.0.1:8080` and Design at
`127.0.0.1:8081`. Design stores its database, uploads and release records under
`/var/lib/shared/mae-storm-design`. OpenTofu setup and review are documented in
[the separate Design state root](../infra/production/README.md).

## Legacy URL inventory

The [Squarespace sitemap](https://www.maestormdesign.com/sitemap.xml) and live
responses on November 30, 2026 identify these paths. Keep the ten landing and
portfolio destinations accounted for when the Figma routes are approved.

| Current path | Cutover destination |
| --- | --- |
| `/` | `/` |
| `/home`, `/home/` | `/`, the current canonical path |
| `/home/presentations` | Preserve or map to the approved replacement |
| `/home/blog-headers` | Preserve or map to the approved replacement |
| `/home/hand-lettering` | Preserve or map to the approved replacement |
| `/home/motion-graphics` | Preserve or map to the approved replacement |
| `/home/live-events` | Preserve or map to the approved replacement |
| `/home/email` | Preserve or map to the approved replacement |
| `/home/print` | Preserve or map to the approved replacement |
| `/home/websites` | Preserve or map to the approved replacement |
| `/home/social-media` | Preserve or map to the approved replacement |
| `/sitemap.xml` | `/wp-sitemap.xml` |
| `/robots.txt` | `/robots.txt` |

The [Design Caddy snippet](../deploy/caddy/mae-storm-design.caddy) maps the
known home and sitemap changes and preserves the whole request URI for other
alias requests. Add approved destination mappings to its shared redirect
snippet. Before launch, verify each legacy destination returns its intended
content and that changed URLs preserve encoded queries, including repeated
parameters. The portfolio destination list is pending Figma Editor access.

## DNS snapshot

Authoritative answers from `ns-cloud-a1.googledomains.com` on November 30,
2026 had TTL 14,400 seconds for the records below. The two domains shared
the same `ns-cloud-a1` through `ns-cloud-a4.googledomains.com` nameserver set.
The four public names had no IPv6 addresses. Export both zones from the
provider and recheck the records before launch to capture any intervening
changes.

| Name | Type | Previous value |
| --- | --- | --- |
| `maestorm.design` | A | `198.185.159.144`, `198.185.159.145`, `198.49.23.144`, `198.49.23.145` |
| `www.maestorm.design` | CNAME | `ext-sq.squarespace.com.` |
| `maestormdesign.com` | A | `198.185.159.144`, `198.185.159.145`, `198.49.23.144`, `198.49.23.145` |
| `www.maestormdesign.com` | CNAME | `ext-sq.squarespace.com.` |

Keep both Squarespace bindings and the site available through the rollback
window. Lower the four TTLs in advance and wait at least the previous TTL
before replacing records.

## Rehearse both sites locally

Build and smoke-test the Design image with Podman. Run the shared-host drill
with a checkout of the Recipes proxy branch.

```sh
podman build --file Containerfile --build-arg "APP_REVISION=$(git rev-parse HEAD)" \
  --tag localhost/mae-storm-design:release-smoke .
CONTAINER_ENGINE=podman scripts/release/smoke.sh localhost/mae-storm-design:release-smoke
tests/shared-host.sh /path/to/recipes/shared-proxy-checkout localhost/mae-storm-design:release-smoke
```

The drill runs the deploy and rollback scripts against disposable WordPress,
MariaDB, and Caddy containers. It exercises HTTPS with a local CA, restarts
Caddy using its persistent configuration and TLS storage, and checks a
restored WordPress database and uploads directory. The test supplies a local
adapter for host systemd commands.

## First live activation

1. Confirm the approved portfolio routes, launch content and redirect table.
   Use the tag workflow's `IMAGE_DIGEST` and `GIT_SHA` output to select the
   verified release. Make the package pullable on the VM using the operator's
   approved registry access. Keep digest+SHA for the Design rollback target.
2. Review fresh Design and Recipes plans. The November 30 Design plan listed
   10 additions and no changes or deletions. The Recipes proxy branch plan at
   `4aab7b372ec53f47df922f9b97ca7866e4d13e6e` updated the existing VM in
   place, changing only the `mae-storm-eats-bootstrap-ref` and
   `startup-script` metadata keys. The disk, IP and firewall had no actions.
   Follow `docs/operations.md#shared-https-proxy` on that Recipes branch to
   persist the Caddy root, install the independent Quadlet, and perform a
   controlled reboot. Verify Eats HTTPS immediately after the migration.
3. Apply the reviewed Design resources and add the secret version using the
   operator's credentials. The secret value is a JSON object with exactly
   `db_password`, `db_root_password`, `admin_password`, `admin_user`,
   `admin_email`, and the eight WordPress keys `AUTH_KEY`, `SECURE_AUTH_KEY`,
   `LOGGED_IN_KEY`, `NONCE_KEY`, `AUTH_SALT`, `SECURE_AUTH_SALT`,
   `LOGGED_IN_SALT`, `NONCE_SALT`. Generate each password and salt separately
   with URL-safe random characters. Save the initial login in the team
   password store and use the operator account to add the payload without
   printing it or putting it in shell history. Subsequent changes to the
   secret alone do not change existing MariaDB or WordPress passwords.
4. Connect through IAP using existing OS Login operator access. Copy the
   reviewed Design checkout at the approved revision to the host. Run the
   following from the checkout. `install.sh` checks the shared disk mount and
   that 8081 is available before installing Design-only units. Pass the real
   project and bucket from the Design plan. The previously observed VM was
   `mae-storm-eats-production` in `personal-drewnorman739/us-central1-a`.

   ```sh
   gcloud compute ssh mae-storm-eats-production --project "$PROJECT_ID" \
     --zone us-central1-a --tunnel-through-iap
   sudo ./scripts/production/install.sh "$PROJECT_ID" "$DESIGN_BACKUP_BUCKET"
   sudo /opt/mae-storm-design/bin/deploy.sh "$IMAGE_DIGEST" "$GIT_SHA"
   curl -fsS -H 'Host: maestormdesign.com' -H 'X-Forwarded-Proto: https' \
     http://127.0.0.1:8081/wp-login.php
   ```

5. Start the first Design backup with
   `sudo systemctl start --no-block mae-storm-design-backup.service`. Check both origins
   during the backup and under concurrent requests. On the VM, use a small
   parallel load that exercises both homepages and static assets. For example:

   ```sh
   set -e
   for request in {1..20}; do
     curl -fsS --max-time 8 https://eats.maestorm.com/ -o /dev/null &
     eats=$!
     curl -fsS --max-time 8 -H 'Host: maestormdesign.com' -H 'X-Forwarded-Proto: https' \
       http://127.0.0.1:8081/ -o /dev/null &
     design=$!
     wait "$eats"
     wait "$design"
   done
   sudo systemctl show mae-storm-design-backup.service -p ActiveState -p Result
   sudo journalctl -u mae-storm-design-backup.service -n 30 --no-pager
   sudo systemctl enable --now mae-storm-design-backup.timer
   ```

   In addition to HTTP success, confirm the expected page body and asset
   URLs, successful upload, and acceptable host memory, disk and latency.
   Run a restore into an isolated database and uploads directory using the
   procedure below.
6. Install the Design Caddy drop-in after origin acceptance. Validate before
   reload. Existing Caddy remains the sole listener on the HTTPS port.

   ```sh
   site=/var/lib/shared/caddy/sites/mae-storm-design.caddy
   sudo install -m 0644 deploy/caddy/mae-storm-design.caddy "$site.pending"
   sudo mv -T -- "$site.pending" "$site"
   sudo podman exec mae-storm-eats-proxy caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
   sudo podman exec mae-storm-eats-proxy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile
   curl -fsS https://eats.maestorm.com/ -o /dev/null
   ```

   Run the reload only after validation succeeds. If either command fails on
   first activation, remove the Design drop-in and validate the Eats-only
   configuration before another reload. For later updates, stage a copy of
   the current drop-in outside `sites/` so it can be restored.

7. Resolve the VM IP from the Design state output or a fresh Compute Engine
   read. The observed value on November 30 was `34.58.227.141`. Set both apex
   A records to that address and each `www` CNAME to its corresponding apex.
   Leave the rest of both zones as captured. Once DNS resolves to the VM and
   Caddy obtains certificates, verify certificate validity and response
   behavior on all four names.

   ```sh
   for host in maestorm.design maestormdesign.com www.maestorm.design www.maestormdesign.com; do
     curl -fsS -D - -o /dev/null "https://$host/home?ref=one%2Ftwo&ref=three"
     curl -fsS -D - -o /dev/null "http://$host/home?ref=one%2Ftwo&ref=three"
     curl -fsSL -o /dev/null "https://$host/"
   done
   curl -fsS https://maestormdesign.com/wp-sitemap.xml -o /dev/null
   curl -fsS https://eats.maestorm.com/ -o /dev/null
   ```

   The HTTPS aliases should return 301 to the canonical HTTPS URL. Legacy
   `/home` should go to `/?ref=one%2Ftwo&ref=three`, and other alias
   requests should carry their existing paths unless covered by an approved
   mapping. Canonical HTTP should upgrade to HTTPS. Check all approved legacy
   paths, both bundles, editor login and a media upload before enabling
   Design's alert policies.

## Roll back Design

- **Release regression.** Run `sudo /opt/mae-storm-design/bin/rollback.sh`
  to redeploy the previous digest recorded after a successful deployment.
  An explicit `IMAGE_DIGEST GIT_SHA` selects a known compatible release. The
  script smoke-tests the Design origin. Confirm both sites through HTTPS.
  Image rollback assumes the existing database schema is compatible. If the
  failed release changed it incompatibly, recover a matching backup and
  inspect it before promoting it.
- **First cutover or DNS regression.** Restore all four records from the
  pre-launch zone export or the table above. Verify Squarespace response and
  HTTPS on both domains. Keep the former Design route alive while the cutover
  records are still cached. After expiry, remove only
  `/var/lib/shared/caddy/sites/mae-storm-design.caddy`, validate and reload
  Caddy, and verify Eats. Stop Design and its timer if withdrawing it from
  service. To prevent a subsequent reboot from starting it, also remove
  `/var/lib/shared/mae-storm-design/releases/launch-enabled`.
- **Retain recovery material.** Keep the last known good release digest,
  installed operations revision, database/uploads archives and exported DNS
  records together in the operator's recovery log.

## Verify a backup restore

Use operator read access to copy the chosen archive from the backup bucket
into a root-only staging path. Start a separate MariaDB container with a fresh
volume, no published port, the production MariaDB image from the Design
Quadlet and the label `org.maestorm.design.restore=true`. Supply a temporary
root password and `MARIADB_DATABASE=wordpress` for the recovery instance.
Once its health check passes, invoke:

```sh
sudo /opt/mae-storm-design/bin/restore.sh /path/to/backup.tar.gz \
  mae-storm-design-recovery /var/lib/shared/mae-storm-design-recovery-uploads
```

Verify the expected WordPress options, latest content and example uploads
against the source of the backup. Check permissions when mounting the restored
uploads into a recovery WordPress container. Production promotion of a
recovery requires taking Design writes offline, preserving the live data for
a revert, and switching both the database and uploads together. Scheduled
backups use a consistent MariaDB transaction and capture uploads during the
same run. For a synchronized migration snapshot, stop Design writes during
the backup.
