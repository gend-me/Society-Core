# Plan D: deploy, rollback, test plan

Nothing here has been run against production. Every step below needs the owner's go-ahead. Record every hub change with `record-deploy.sh` (CLAUDE.md). Infrastructure changes are recorded with a summary and no file list.

## 0. Before anything

- Owner decisions:
  - the limits per plan (100/12, 300/24, 1000/48; rank 0 not included);
  - the pilot sites;
  - the privacy wording: gend.me now keeps copies of a connected site's public pages.
- Unit checks, all green on 2026-12-26:
  - `php tests/static-pages/run.php` (plugin, 61 checks);
  - `php new/hub-tests/run.php <hub file> <plugin dir>` (20 checks);
  - `APP=<assembled tree> PHP=php PLUGIN=<plugin dir> node --test new/builder-tests/connected.test.mjs` (4 tests, including the PHP interop run: header, signature, unpack, tamper and serve).
  - The real Astro step was also run once by hand with a `%C3%A9` path.
- The drift check: compare the live hub files with `live/` before step 4.

| File | md5 when pulled (2026-12-26) |
|---|---|
| `gdc-install-plan-loader.php` | `2ba7ad34be8cf59f2d0bf92eacb84f5b` |
| `gdc-install-feature-packages.php` | `b7721118…` (unchanged by this work) |
| `class-self-hosted-helper.php` | `4d892a19a39487006a0841fcada4d34a` (unchanged) |

If the loader differs, merge the one new line onto the live file. Never overwrite it.

## 1. Bucket (infra)

1. Create a private bucket `gend-static-bundles`: uniform access, no public access prevention exceptions, same region as the cluster.
2. Add a lifecycle rule that deletes `static/` objects older than 7 days. This is a safety net; the hub already keeps only 2 per site.
3. Grant the hub's node or service identity (whatever `GDC_Billing_Client::get_token()` returns) `roles/storage.objectAdmin` **on this bucket only**. The feature-packages bucket stays read-only for the hub.
4. `wp site option update gdc_static_bundles_bucket gend-static-bundles` (on a WordPress pod, `--url=https://gend.me`).
5. Record: `record-deploy.sh "Infra: private bucket gend-static-bundles + hub objectAdmin for Plan D static bundles"`.

## 2. Secrets (infra)

1. Builder secret: generate 32 random bytes as hex **on the operator machine**. Create the k8s Secret `gend-static-connected-secret` (key `secret`) in `wp-hub`, using `--from-file` or stdin. Never echo it, and never paste it into a prompt.
2. Give the same value to the hub as `GDC_STATIC_BUILDER_SECRET`, through the mechanism that already feeds wp-config constants from k8s Secrets. Do not use a site option.
3. Optional: set `GDC_STATIC_KEK` (32 random bytes) the same way. Without it, the site secrets are encrypted with a key derived from the auth salt. If the salt changes, sites re-register on their own (409 `static_rekey`).
4. Record the infra change (summary only).

## 3. Builder

1. Build the ConfigMap from the live files plus the new ones. The hub's own `gend-static-code` is NOT changed.
   ```
   mkdir cm && cp live/gend-static-code/* cm/ && cp new/gend-static-code/* cm/
   kubectl get configmap gend-static-code -n wp-hub -o jsonpath='{.data.package-lock\.json}' > cm/package-lock.json
   kubectl create configmap gend-static-connected-code -n wp-hub --from-file=cm/ --dry-run=client -o yaml | kubectl apply -f -
   ```
   `install.sh` turns `lib__site.mjs` into `lib/site.mjs`, and so on. `new/gend-static-code/lib__transform.mjs` replaces the live copy **only inside this ConfigMap**.
2. `kubectl apply -f new/k8s/gend-static-connected.yaml`, then `kubectl rollout status deploy/gend-static-connected -n wp-hub`.
3. Check:
   - From a WordPress pod: `curl -s http://gend-static-connected.wp-hub.svc.cluster.local:8091/healthz` returns `{"ok":true,...}`.
   - Without the header, `/connected/status?install=x` returns 401.
   - From any other pod (for example the broker), the API times out (NetworkPolicy).
4. Record: `record-deploy.sh "Infra: gend-static-connected builder (Deployment, Service, NetworkPolicy, ConfigMap) for Plan D"`.

## 4. Hub PHP

Use `C:\tmp\livepull\sec-2026-10-18\fixes\deploy.sh` with this manifest, in this order (the new file first, then the loader that requires it):

| Local | Live (`wp-content/`) |
|---|---|
| `new/plugins/vendor-app-manager/inc/integrations/gdc-install-static-pages.php` | `plugins/vendor-app-manager/inc/integrations/gdc-install-static-pages.php` (new) |
| `new/plugins/vendor-app-manager/inc/integrations/gdc-install-plan-loader.php` | `plugins/vendor-app-manager/inc/integrations/gdc-install-plan-loader.php` |

The script handles the temporary name, `php -l` on the pod, a rollback copy in `gdc-private/`, `mv -f`, checksums, 200 checks and the deploy record. Afterwards:
- `wp gdc-static status <unknown>` returns "Unknown install".
- `GET /wp-json/gdc-app-manager/v1/install/x/static/latest` without a token returns 401.
- Key pages still return 200, and there are no PHP fatals in the log.

Do the same on both WordPress pods, or the shared volume as the script does. The global switch stays **off**: `gdc_static_connected_enabled` is not set, which means off.

Also push the two hub files to the vendor-app-manager repository as a PR (live-to-GitHub sync rule).

## 5. Plugin

- The draft PR `feat/static-pages-connected` goes to review, then the owner decides on merge and release (version bump plus the signed release through the existing workflow).
- Until then, test by installing `dist/full/gend-society.zip` built from the branch (`node bin/build-dist.js`) on the test site only.

## 6. Test plan (test-tunnel site)

**Site.**
- A fresh WordPress on the owner's machine behind `cloudflared tunnel --url` (the two existing connected installs #212/#218 are trycloudflare tunnels).
- Use pretty permalinks, the Twenty-Twenty-Five theme, about 10 pages and posts, and one page with a non-ASCII slug (`/café/`).
- No Docker (SSD note).

**Connect and enable.**
1. Install the branch zip, then Connect and approve on gend.me.
2. On the hub: `wp gdc-static pilot add <install_id>`, and give the install a dashboard plan of rank 1 or higher (`gdc_dashboard_plan_id` meta override on the test membership).
3. On the site, GenD page > Fast pages > Switch on. Expect "first build takes a few minutes".
4. On the hub: `wp gdc-static status <id>` shows `on=1`, `secret=set`, and the job queued then done. The builder `/connected/log` shows the pages.

**Serving.** Check with `curl -sI`:

| Request | Expected |
|---|---|
| `/`, `/about/` and `/caf%C3%A9/` as a guest | `X-GenD-Static: HIT` |
| A mobile UA | The mobile copy (`<meta name="gend-static">` present) |
| With cookie `wordpress_logged_in_x=1`, `woocommerce_items_in_cart=1` or `wp-postpass_x=1` | No HIT |
| `?s=x` or `?p=1` | No HIT; `?utm_source=x` is a HIT |
| POST, `/wp-admin/`, `/wp-json/`, `/feed/` | Never a HIT |
| A page not in the build | WordPress (and the blog-manager page cache, if installed: `X-BM-Cache`) |
| A repeat request with `If-None-Match` | 304 |

**Edits.**
1. Edit `/about/`. Straight away `/about/` has no HIT (stale), and other pages still HIT.
2. About 1–3 minutes later, `/about/` is a HIT with the new text (incremental: the builder log shows "render 3", meaning about plus home plus posts page).
3. Change the menu: no page is a HIT until the full rebuild lands.
4. Rename a slug: the old path is no longer a HIT.

**Switches.**
- Pause: no HIT at once. Resume: HIT.
- `define('GEND_SOCIETY_STATIC_DISABLE', true)` in wp-config: no HIT.
- `wp gdc-static kill <id>`: within one poll the site stops (the panel says "Paused by gend.me"). `--lift` restores it.
- Turn off: the drop-in is gone, `uploads/gend-static` is gone, and the hub status shows `on` empty with bucket objects deleted.

**Security probes.**
- `GET /wp-json/gs/v1/static/manifest`: with no header, 403; with a header older than 5 minutes, 403; with a header for another install, 403.
- Replace the bucket object with a modified zip: the plugin logs "refused (sha256)" and the old build stays live.
- Re-serve an older build manifest: "refused (older)".
- Set the test membership's `gdc_external_url` to a host that resolves to 10.x: the builder job fails with "non-public address".
- From inside the builder pod, `wget http://wordpress.wp-hub.svc.cluster.local` must fail (NetworkPolicy).

**Measure.** Lighthouse mobile, 3 runs each, on `/` and one post: page cache only vs static. Record LCP, TBT and the transfer size. If the gain is small, say so before marketing it.

**Uninstall.** Delete the plugin: the drop-in, `uploads/gend-static`, the `gend_society_static_*` options and the cron hooks are all gone.

## 7. Rollback

| Layer | How | Effect |
|---|---|---|
| One site, now | GenD page > Pause, or `GEND_SOCIETY_STATIC_DISABLE` | Instant; WordPress answers |
| One site, from gend.me | `wp gdc-static kill <install_id>` | At the site's next poll (hourly; every 2 minutes during a build) |
| Every site | `wp gdc-static global off` (or `wp site option delete gdc_static_connected_enabled`) and empty the pilot list | `latest` answers `kill: true`; sites stop at their next poll |
| Hub code | Restore the loader from the `gdc-private/` rollback copy (the new file then never loads), and record the deploy | **Do the global kill first and wait an hour.** Without the routes, sites keep serving their last build until it is 20 hours old. |
| Builder | `kubectl delete -f new/k8s/gend-static-connected.yaml`, `kubectl delete configmap gend-static-connected-code`, and delete the Secret | Builds stop; already-installed builds age out within 20 hours |
| Bucket | Delete the `static/` objects (the lifecycle rule also removes them) | |
| Plugin | Ship the next release without the module, or the site admin clicks Turn off | |

## 8. Remaining work (estimate)

| Item | Effort |
|---|---|
| Pilot on the tunnel site, fixes found there | 1–2 days |
| Owner decisions above; privacy page wording | 0.5 day |
| Infra steps 1–3 with the owner present | 0.5 day |
| blog-manager: verify `X-BM-Static` before bypassing the page cache (pre-existing hole) | 0.5 day |
| Marketing/readme wording once measured | 0.5 day |
| Optional: a faster kill (push from hub), multisite support, a per-site exclude list in the panel | 2–3 days |
