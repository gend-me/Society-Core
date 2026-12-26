# Plan D: fast static pages for connected WordPress sites

Status: built and tested locally, **not deployed**. Branch `feat/static-pages-connected` (GenD Society plugin). Hub-side files are in `C:\tmp\livepull\pland-1226\new\`, next to the live copies they change in `live\`.

Chosen variant: **gend.me builds, the plugin serves.** The member's site stays on its own hosting. There is no DNS change and nothing moves. This uses the same pipeline as gend.me's own static pages: a snapshot of the WordPress guest HTML with bundled and trimmed CSS, written by Astro through `<Fragment set:html>`. It does not rewrite the site into components.

## 1. Flow

```
Member site (GenD Society, full build)         gend.me hub (vendor-app-manager)          gend-static-connected (k8s)
-------------------------------------         ---------------------------------         ---------------------------
GenD page: "Switch on fast pages"
  secret S = 32 random bytes (option)
  POST install/{id}/static/enable {S, home} ->  check token, plan, home origin ==
                                                gdc_external_url; store S encrypted
  POST install/{id}/static/build            ->  budget + 10-min full limit;
     {reason, changed[]}                        job, exp<=3h,
                                                K = HMAC(S,"gend-static-job|v1|id|job|exp")
                                                POST /connected/build {site,K,...}    -> queue (1 per install, merged)
                                                                                         GET site/wp-json/gs/v1/static/manifest
  manifest route: verify X-GenD-Static     <-------------------------------------------  X-GenD-Static: v1.job.exp.t.HMAC(K,"manifest|t")
                                                                                         GET site/<path> (desktop + mobile)
  render mode: verify header; no static,   <-------------------------------------------  X-GenD-Static: ...HMAC(K,"render|t"), X-BM-Static
  no page cache, speed fixes on                                                          transform -> Astro -> zip (fixed names)
WP-Cron poll:
  GET install/{id}/static/latest            ->  builder done? fetch zip, sha256,
                                                Ed25519 sign (hub key), put in
                                                private bucket, keep 2
                                            <-  {kill, job, build:{sha256,size,
                                                 created_at,signature,package_url}}
  GET install/{id}/static/download?build=   ->  stream from bucket
  verify sha256 + Ed25519 (bound to install id, newer than live, < 20 h old)
  unpack allow-listed entries -> uploads/gend-static/<build>/ ; one option write = live
mu-plugin drop-in: guest GET -> pages/{d|m}/<sha256(path)[:32]>.html, else WordPress
```

## 2. Builder side (hub)

| Piece | File | What it does |
|---|---|---|
| Routes and finalising | `new/plugins/vendor-app-manager/inc/integrations/gdc-install-static-pages.php` | `enable`, `disable`, `build`, `latest`, `download` under `gdc-app-manager/v1/install/{id}/static/`. Install-token auth through `gdc_self_hosted_route_install()`, the same as the feature packages. Connected memberships only. |
| Loader line | `new/.../gdc-install-plan-loader.php` | One extra line, `file_exists`-guarded. |
| Transform patch | `new/gend-static-code/lib__transform.mjs` | Optional `site`, `fetchText` and `assetHref`. The defaults reproduce today's hub build byte for byte (diff in `live/` vs `new/`). |
| Safe fetch | `new/gend-static-code/lib__site.mjs` | Origin pinned to the job site. DNS is resolved and checked against private, loopback, link-local, CGNAT, multicast and metadata ranges, and the socket connects to the checked address. No redirects, capped bodies, timeouts. Signs `X-GenD-Static`. |
| Build | `new/gend-static-code/connected.mjs` | Full or incremental build with fixed zip names. Astro gets the hex key as its slug, because %-encoded (non-ASCII) slugs make Astro fail the whole run. A page is refused if it sets a cookie (other than the beacon cookies), is not 200 HTML, says `private` or `no-store`, is incomplete, or contains PHP tags. |
| Zip | `new/gend-static-code/lib__zip.mjs` | Dependency-free writer that only accepts the allow-listed names. |
| API and queue | `new/gend-static-code/server-connected.mjs` | HMAC-signed API (body hash included, 5-minute window), one pending job per install (merged), a FIFO worker, a 30-minute job budget, status on disk, cleanup after 14 days. |
| k8s | `new/k8s/gend-static-connected.yaml` | Its own Deployment, ConfigMap and Service, plus a NetworkPolicy: ingress only from `app=wordpress`, egress only to DNS and the public internet on 80/443. The hub's `gend-static` is untouched. |

**Limits per plan** (effective dashboard plan rank; site option `gdc_static_connected_limits` overrides):

| Plan | Included | Pages | Builds per day |
|---|---|---|---|
| Connected (free, rank 0) | No (402) | | |
| content-builder | Yes | 100 | 12 |
| store-owner | Yes | 300 | 24 |
| social-connector | Yes | 1000 | 48 |

A full build runs at most once every 10 minutes, and incremental builds count against the daily budget. **The owner has not confirmed these numbers.**

**Failure handling:**
- A page that fails stays dynamic and is listed with its reason on the GenD page.
- A failed job leaves the previous build live.
- A builder restart loses the queue: `latest` notices the idle state after 15 minutes and marks the job failed, and the plugin asks again on the next edit or on its hourly check.
- If gend.me can no longer decrypt S (salt or KEK change), it answers `409 static_rekey`, and the plugin registers S again and retries once.

**Incremental rebuild:**
1. On the site, `save_post` / `transition_post_status`, a slug change and trash mark the post's path (plus home and the posts page) stale **at once**, so those paths fall back to WordPress.
2. A debounced 60-second WP-Cron event sends `changed[]`.
3. The builder re-renders only changed, new or newer-modified paths and carries the rest over from the previous build of the same install.
4. Global changes mark everything stale and send a full build. These are menus, theme, Customizer, site title or tagline, logo or icon, front-page settings, permalinks, style tokens, plugin activation or deactivation, and upgrades.

## 3. Plugin side (GenD Society, full build)

| File | Tier / loading | What it does |
|---|---|---|
| `inc/static-pages.php` | `updater`, needs `standalone` (full build only, like `feature-installer.php`) | Switching on and off, hub calls, poll and install, stale marking, the signed manifest route `gs/v1/static/manifest`, build-render mode, and the panel on the GenD page. |
| `inc/static-serve.php` | partial (loaded by the module and by the drop-in) | Early serve: guest-only rules, the path to sha256 key lookup, and the device split. |
| `wp-content/mu-plugins/gend-society-static.php` | written at runtime, marked, removed when switched off or uninstalled | Serves **before** blog-manager loads, so `BM_Speed_Cache::serve()` never answers a page that has a static copy, and the two layers never cache the same view twice. A miss falls through to the page cache, then to WordPress. If mu-plugins is not writable, the module serves at include time instead; the page cache, which loads earlier, may answer first. |
| `inc/pages/welcome.php` | 1 line | Adds `do_action('gend_society_welcome_sections')` so the panel sits on the GenD page. |
| `uninstall.php` | | Removes the drop-in (only if it carries our mark), `uploads/gend-static`, and the cron hooks. |
| `tests/static-pages/run.php` + CI step | | 61 checks, run in `compliance.yml`. |

**Why the full build and not a feature-installer package:**
- The code decides, before plugins load, what a visitor receives, and it installs remote-built content. wordpress.org guideline 8 and our own wporg build rules (`forbiddenTiers: updater`) keep that out of the wporg zip.
- It needs the connect identity: the install id, the token, and the hub public key stored at connect.
- It needs an mu-plugin drop-in that must stay version-locked with the serve code.
- A separate package would need its own trust path and update cadence for no gain. The `updater` tier is exactly "full build, standalone only".

**Serving rules (all must hold):**
- On, not paused, not killed by gend.me, and `GEND_SOCIETY_STATIC_DISABLE` is not set.
- The build is less than 20 hours old. Guest nonces live 12–24 hours, and the hourly check asks for a full rebuild after 12 hours.
- The request is a GET or HEAD, and is not admin, AJAX, cron, CLI, REST or XML-RPC.
- The path does not start with `wp-*` and does not end in `.php`, `.xml`, `.txt` or `.json`, and is not a feed.
- There is no log-in, cart, session, comment-author or post-password cookie (the blog-manager list plus the WooCommerce, EDD and `PHPSESSID` cookies).
- The query string is empty or holds only `utm_*` and ad click ids.
- The request is not a verified build render.
- The path is in the build and not stale.

Responses carry `X-GenD-Static: HIT`, `Cache-Control: no-cache`, `Vary: Cookie, User-Agent` and an ETag (304 supported). Pages served are counted with a 1-byte append to `hits-YYYYMMDD.log`, so there is no database write per view.

**Admin panel** (GenD page, `manage_options`, nonce on every action):
- Status, last build (date, pages, pages that stay dynamic and why), and pages served today and over 7 days.
- Rebuild now, Pause serving (kill switch), Resume, and Turn off (deletes the copies and tells gend.me).

## 4. Security review (CLAUDE.md checklist)

| Checklist item | How this design meets it |
|---|---|
| Network-level actions require `manage_network`; `manage_options` never authorises them | Nothing here is network-level. The plugin refuses multisite outright. Site admins (`manage_options`) only switch their own site's fast pages. The hub global switch and per-site kill are network options set through WP-CLI or `kubectl exec` (operators only); there is no REST or AJAX path to them. |
| Every REST route's `permission_callback` matches what it does; `__return_true` only for public reads or token/HMAC/signature-verified callbacks | **Plugin `gs/v1/static/manifest`:** the callback verifies the HMAC header (per-job key, purpose-bound, 5-minute timestamp, `exp` of 3 hours or less, `hash_equals`). Without it the answer is 403. It returns only public paths and timestamps. **Hub `install/{id}/static/*`:** `__return_true` with the install token verified inside (`gdc_self_hosted_route_install`), plan entitlement, and connected-membership-only checks, the same pattern as `features/{slug}/package`. |
| AJAX handlers verify a nonce and a capability or ownership check; check every id against the caller | There is no AJAX. Admin actions go through `admin-post.php` with `check_admin_referer('gend_society_static')` and `current_user_can('manage_options')`. Ids: the hub derives the install from the token; the `build` query on download must `hash_equals` the install's own latest build; the site URL always comes from the install record, never from the request. |
| Prices, totals, payers and amounts computed on the server; balance moves lock, debit first | There is no money movement. Plan limits and entitlement are computed on the hub from the effective plan. The site's view of the limits is informational only. |
| Signed tokens: pinned algorithm, verified signature, required expiry; secrets compared with `hash_equals` | **Bundles:** Ed25519 only (sodium), with the key pinned at connect (`gend_society_gend_pubkey`). The message is domain-separated (`gend-static-bundle\|v1\|install\|build\|sha256\|size\|created_at`), bound to this install, and the build must be under 20 hours old and newer than the live one (no rollback or replay). The sha256 and the exact size are checked before unzip. **Headers:** HMAC-SHA256 only, required `exp` (3 hours or less) and `t` (±300 s), `hash_equals`. **Builder API:** HMAC with the body hash, ±300 s, `timingSafeEqual`. |
| Never put secrets or tokens in pages, scripts, logs or API responses | S is stored in a non-autoloaded option, sent once over TLS with the install token, and encrypted at rest on the hub (secretbox; KEK `GDC_STATIC_KEK` or derived from the auth salt). The builder only receives per-job keys. No route returns S or K. `wp gdc-static status` prints "set" or "missing". Logs carry install id, build id, sizes and counts only. The builder secret is a k8s Secret plus a wp-config constant, never an option or a response. |
| Signed bundles | Covered above. Nothing unsigned is ever unpacked. |
| No path traversal on unpack | `extractTo()` is never used. Entries must match `^(build\.json\|pages/[dm]/[0-9a-f]{32}\.html\|assets/[0-9a-f]{16}\.css)$`, so one bad name rejects the whole bundle **before anything is written**. Output paths are built from the matched pattern only. Every `build.json` page row must be a clean path whose sha256 key equals its file. The swap uses temp-folder `rename`, and the delete helper refuses folders outside `uploads/gend-static`. Serving never builds a path from the request: it hashes the request path into a key. |
| No PHP files in bundles | There is no `.php` (or any other extension) in the allow-list. HTML containing `<?php` or `<?=` is refused on both the builder and the plugin. `uploads/gend-static/.htaccess` denies `.php`, `.phtml`, `.phar` and listings (Apache), and nothing executable is ever written. |
| Permission callbacks | Covered above. |
| Nonces on admin actions | Covered above. |
| Bundle bombs | The plugin caps the zip at 200 MB, each entry at 4 MB (streamed, the header size is not trusted), the total at 400 MB, and the count at 12,000 entries and 2,000 pages. The builder caps pages at 4 MB, CSS at 3 MB and the manifest at 2 MB. |
| SSRF from inside the cluster | The site is the connect-proved origin only. Code-level and NetworkPolicy blocks cover private, metadata and cluster ranges. DNS is pinned and no redirects are followed. Cross-origin CSS is never fetched (it stays a `<link>`). |
| Personal data | Only guest-visible HTML is fetched. Cookie-setting pages are refused, logged-in and cart visitors never get a static copy, and no visitor data is collected (the hit counter is a byte count). **No Privacy Policy change is needed** because no new data about visitors is collected. However, the member's public pages are now **copied and stored by gend.me** (2 bundles per site in a private bucket). The DPA/privacy page for connected sites should say so (owner action). |

**Trust note:** a hub compromise could sign a malicious bundle, which is HTML and JS served on the member's domain. The same hub key already authorises `grant-admin-access` on every connected site, so this adds no new trust. It is still broader than the feature packages, which CI signs offline. Mitigations: a per-site kill, a global kill, the bundle age limit, and the no-rollback rule.

**Pre-existing, outside this change:** blog-manager's `BM_Speed_Cache::request_cacheable()` skips the page cache for **any** `X-BM-Static` header value, unverified. Anyone can force uncached renders on every web app and on gend.me with one header. The builder relies on this bypass (it sends `X-BM-Static: connected`). Recommended fix in blog-manager: bypass only when `BM_Speed_Static::verify()` or `gend_society_static_is_build_render()` passes.

## 5. Plan C overlap (feat/connected-site-ai-edit)

- **Channel:** this feature is self-contained. Hub to site uses `X-GenD-Static`, an HMAC with a per-job key derived from a per-site secret, through `gend_society_static_verify_header()`. Site to hub uses the existing install-token routes. Bundle signatures reuse the hub Ed25519 key already pinned at connect, the same as `support-access.php`.
- **If Plan C adds a general signed hub-to-site request** (likely Ed25519 with `gend_society_gend_pubkey`, issued_at and install_id like support access), the two can merge by:
  - replacing the per-site HMAC on the manifest route with that verifier, and keeping per-job HMAC keys only for renders, which need a cheap check on every page;
  - or moving the site secret registration into Plan C's provisioning.
- **Shared touch points to reconcile:**
  - both resolve the install from a group or membership;
  - both may add REST routes under `gs/v1` (no name clash: `static/*`);
  - both may add a `rest_authentication_errors` lift (ours matches only a verified `X-GenD-Static` manifest header);
  - both rely on `gdc_external_url` as the proved site origin.

## 6. Known limits

- **Multisite** connected installs are refused for now.
- **Plain permalinks** (`?p=`) cannot be served, because query strings bypass.
- **Edge caches:** a CDN or host page cache in front of the member site may give the builder a stale copy. The builder sends `Cache-Control: no-cache` and the plugin sends `no-store` on render, but full-page CDNs can ignore both.
- **Visitor cookies:** pages that set cookies for guests stay dynamic (for example some consent, language and session plugins). The panel lists them.
- **Path encoding:** the path key is the exact request path, so `%c3` and `%C3` are different keys. WordPress emits uppercase, so a hand-typed lowercase URL just falls back to WordPress.
- **Payoff measurement:** on most hosts the gain over a good page cache is TTFB plus lighter CSS. LCP and TBT should be measured on a pilot site before selling it.
