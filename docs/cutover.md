# Mae Storm Design production cutover and rollback

Canonical WordPress URL is `https://maestorm.design`. Caddy serves HTTPS on the
shared Recipes VM, with Eats at `127.0.0.1:8080` and Design at
`127.0.0.1:8081`. Design stores its database, uploads and release records under
`/var/lib/shared/mae-storm-design`. OpenTofu setup and review are documented in
[the separate Design state root](../infra/production/README.md).

## Legacy URL inventory

The [Squarespace sitemap](https://www.maestormdesign.com/sitemap.xml) and live
responses on November 30, 2026 identify these paths.

| Current path | Cutover destination |
| --- | --- |
| `/` | `/` |
| `/home`, `/home/` | `/`, the current canonical path |
| `/home/presentations` | `/case-studies/` |
| `/home/blog-headers` | `/case-studies/` |
| `/home/hand-lettering` | `/case-studies/` |
| `/home/motion-graphics` | `/case-studies/` |
| `/home/live-events` | `/case-studies/` |
| `/home/email` | `/case-studies/` |
| `/home/print` | `/case-studies/` |
| `/home/websites` | `/case-studies/` |
| `/home/social-media` | `/case-studies/` |
| `/sitemap.xml`, `/wp-sitemap.xml` | `/sitemap_index.xml` |
| `/robots.txt` | `/robots.txt` |

The [Design Caddy snippet](../deploy/caddy/mae-storm-design.caddy) applies
these 301s on the canonical host and its aliases. Verify every mapped URL
with encoded and repeated query parameters and check the published case study
URLs in Yoast’s `/mae_case_study-sitemap.xml`.

## Mailgun and DNS ownership

Confirm where the two Design zones are managed before making changes. The
Squarespace website records below do not establish who the registrar is.
Leave `maestorm.com` at Porkbun and the Eats service unchanged.

Verify a dedicated sending subdomain such as `mg.maestormdesign.com` in
Mailgun using its supplied SPF and DKIM records. Check DMARC alignment
for the send-only address `info@maestormdesign.com`. Leave the root MX
records alone. No inbound routes or mailbox are needed for this address.
Use a monitored inbox for the WordPress administration email. Replies to
inquiry notifications go to the submitter.
Create domain SMTP credentials in the selected region. See
[Mailgun SMTP setup](https://documentation.mailgun.com/docs/mailgun/user-manual/sending-messages/send-smtp).
Keep newsletter delivery outside WordPress. Forminator stores signups and
inquiries under **Submissions** even when delivery fails. Check there
regularly, especially after a free plan limit or a failed notification.
Password resets also depend on the same quota. There is no local mail fallback.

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

For a production build, run `scripts/fonts/install-clash-display.sh` and
stage the licensed `gotham-book.woff2` in `themes/mae-storm-design/assets/fonts/`.
A clean Git checkout uses fallback fonts.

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

1. Confirm the approved privacy copy, licensed Gotham Book webfont,
   remaining social profile URLs, and real inquiry inbox. Setup supplies Instagram
   and LinkedIn. The Helpline palette includes its lettering in the artwork.
   Review the populated pages and artwork against the Figma frames at the specified
   widths before selecting the release.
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
   `LOGGED_IN_SALT`, `NONCE_SALT`, with the optional group `mailgun_region`
   (`us` or `eu`), `mailgun_user`, and `mailgun_password`. Supply all three
   to enable authenticated STARTTLS on port 587. Without them mail is disabled.
   Rehydrate the secret and recreate the WordPress container after changes.
   Set the WordPress site email address to the intended inquiry inbox.
   Generate each WordPress password and salt separately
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
   curl -fsS -H 'Host: maestorm.design' -H 'X-Forwarded-Proto: https' \
     http://127.0.0.1:8081/wp-login.php
   ```

5. For a fresh installation, seed the page layouts after the first deploy. Copy the approved
   privacy text into the running container before running the setup command. Run
   WP-CLI as `www-data` so WordPress can write to the Media Library.

   ```sh
   sudo podman cp approved-privacy.blocks mae-storm-design:/tmp/approved-privacy.blocks
   sudo podman exec --user www-data mae-storm-design wp mae setup \
     --privacy=/tmp/approved-privacy.blocks
   ```

   Populate artwork from the approved CMS data. Database and uploads belong to
   the same content snapshot. For a fresh database, import the artwork into the
   Media Library and assign the images in Site Identity, Social profiles, the
   Media and Palette Comparison blocks, and the case hero and featured image
   fields. Run `wp mae media optimize` after import. Check the rendered pages
   while signed out. A code deploy alone does not populate images.

   When promoting a populated local snapshot, restore it to an isolated
   database and uploads directory first. In that copy, review a serialized-safe
   WP-CLI URL search-replace with `--dry-run --skip-columns=guid` before
   switching local URLs to the canonical HTTPS origin. Set the public site
   title and email, provision the production administrator, and retire local
   development logins. The initializer preserves users in an existing database.
   Run `wp mae setup` to fill missing settings. Verify the WordPress
   administration email as the inquiry destination and test password reset
   and a real inquiry with the submitter as Reply-To after Mailgun activation.
   Check stored signups and inquiries, canonical URLs, social previews, the
   published privacy page and the designed 404 response. Verify the four
   portfolio links and sitemap entries in order on the index (Gala, Helpline,
   Conference, Lil’s Legacy). On previously seeded sites, publish Lil’s Legacy
   and append its card if absent. Enable carousel navigation on the final
   two-image Helpline and Conference layouts. In the Helpline Palette
   Comparison block, select the imported Original and New palette images.
   Setup preserves editor changes.

   For existing sites with the portfolio artwork assigned, preview the one-time
   update from the reviewed checkout after deploying the new theme and plugin.
   It checks the conference title and headline, Lil’s fundraising email label,
   the Helpline parent logos, and the privacy contact before saving anything.

   ```sh
   sudo podman exec -i --user www-data mae-storm-design wp eval-file - < scripts/production/update-portfolio.php
   ```

   Review the preview and any warnings about custom text. To save the matching
   edits, repeat the command with `apply` after the dash.

   ```sh
   sudo podman exec -i --user www-data mae-storm-design wp eval-file - apply < scripts/production/update-portfolio.php
   ```

   Repeat the preview to confirm there are no pending changes.

   Start the first Design backup with
   `sudo systemctl start --no-block mae-storm-design-backup.service`. Check both origins
   during the backup and under concurrent requests. On the VM, use a small
   parallel load that exercises both homepages and static assets. For example:

   ```sh
   set -e
   for request in {1..20}; do
     curl -fsS --max-time 8 https://eats.maestorm.com/ -o /dev/null &
     eats=$!
     curl -fsS --max-time 8 -H 'Host: maestorm.design' -H 'X-Forwarded-Proto: https' \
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
   curl -fsS https://maestorm.design/sitemap_index.xml -o /dev/null
   curl -fsS https://eats.maestorm.com/ -o /dev/null
   ```

   The HTTPS aliases should return 301 to the canonical HTTPS URL. Legacy
   `/home` should go to `/?ref=one%2Ftwo&ref=three`, and other alias
   requests should carry their existing paths unless covered by an approved
   mapping. Canonical HTTP should upgrade to HTTPS. Check all approved legacy
   paths, frontend and editor assets, editor login and a media upload before enabling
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
