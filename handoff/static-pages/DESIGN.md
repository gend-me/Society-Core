# Fast pages for connected WordPress sites (built on the member's own server)

Status: built and unit-tested, **not released**. Branch `feat/static-pages-connected` (GenD Society plugin, draft PR #228).

**Owner decision 2026-12-26:** the build runs entirely on the member's own WordPress server. Nothing runs on gend.me: no hub builder, no hub routes, no bucket, no signed bundles, no copies of member pages on gend.me, no gend.me cost. Astro is not used (shared hosting cannot run Node); the same job is done in PHP inside the plugin.

**Owner decisions 2026-12-26 (round 2):**
1. **A gend.me connection is required.** Fast pages only work while the site holds an install token and install id. Otherwise the panel says "Connect to gend.me to use fast pages." Disconnecting (the token or id option is removed or emptied) switches fast pages off at once and deletes the copies, the drop-in and the options. The hourly job and every batch check again.
2. **Each site selects its pages.** There is no page-count cap, only the hidden batch and concurrency limits (section 4).

**Abandoned:** the first version (gend.me builds with Astro, the plugin pulls Ed25519-signed bundles). Its hub files stay on disk in `C:\tmp\livepull\pland-1226\` (`live\` and `new\`) for reference only. They were never deployed and must not be. The PR no longer contains them (`handoff/static-pages/hub/` was removed).

## 1. Flow

```
GenD page (manage_options + nonce): "Switch on fast pages"
  -> test render of the home page (loopback) must pass
  -> write mu-plugin drop-in, queue a full build
WP-Cron / Action Scheduler: gend_society_static_run   (one batch at a time: lock, <= 8 pages, <= 20 s)
  plan:   candidates = the pages the owner selected that are not excluded (exclusions listed with reasons)
          desktop vs mobile render of the home page: identical -> 1 variant, else 2
  render: for each path: loopback GET https://<home host><path>?gs_static_render=<t>
            headers X-GenD-Static-Render: v1.<t>.<HMAC(key, "render|v1|t|path")>, X-BM-Static, Cache-Control: no-cache
            no cookies (logged-out guest), no redirects, 15 s timeout, 4 MB cap
          the site itself (plugins_loaded): verifies the HMAC -> DONOTCACHEPAGE, no admin bar, blog-manager cache off,
            answers X-GenD-Static-Render: ok
          refuse: not 200, no "ok" header (a cache answered), not HTML, Set-Cookie, private/no-store, incomplete,
            PHP tags, robots noindex
          transform (PHP): adjacent same-origin CSS -> one hashed file (or inline if <= 8 KB); optional safe defer
          write uploads/gend-static/<build>/pages/{d|m}/<sha256(path)[:32]>[.n].html (temp + rename)
  finish: full build -> ONE option write (gend_society_static_live) switches to the new folder; previous kept
mu-plugin drop-in: guest GET -> pages/{d|m}/<key>.html, else WordPress
```

## 2. Files

| File | Tier / loading | What it does |
|---|---|---|
| `inc/static-pages.php` | `updater`, needs `standalone` (full build only) | Switching on and off, render key + loopback render, candidates and exclusions, the batch runner, stale marking, build-render mode, the panel on the GenD page, deactivation cleanup. |
| `inc/static-transform.php` | partial (loaded by the module) | Pure functions: CSS combine/minify/url rewrite, safe script defer, nonce and noindex detection, variant comparison. |
| `inc/static-serve.php` | partial (module and drop-in) | Early serve: guest-only rules, path to sha256 key lookup, variants, nonce-page age, render header verify (pure). |
| `wp-content/mu-plugins/gend-society-static.php` | written at runtime, marked `gend-society-static-dropin v2` | Serves before plugins load (so before blog-manager's `BM_Speed_Cache::serve()`). Inert unless GenD Society is active (site or network). Only a file carrying our mark is ever replaced or deleted. If mu-plugins is not writable, the module serves at include time instead. |
| `uninstall.php` | | Removes the drop-in (our mark only), `uploads/gend-static`, cron and Action Scheduler events; options go with the `gend_society_` prefix sweep. |
| `tests/static-pages/run.php` + CI step | | 156 checks, run in `compliance.yml`, excluded from both zips. |

The wordpress.org zip excludes all three files (`forbiddenTiers: updater`); checked by `node bin/build-dist.js`.

## 3. What is built, and what is not (visible on the GenD page)

**Selection (per site, owner decision).** The panel lists every eligible page: the home page (when it shows latest posts) and every published entry of the copied types (`page` and `post`, filter `gend_society_static_post_types`). Each has a checkbox. The list has a search box, a type filter, "Select all shown" and "Select none shown". Excluded pages are greyed out with their reason and cannot be ticked.

- **Default on first switch-on:** the home page and every published page are selected; posts are not. The panel states this default.
- **Only selected pages are built and served.** Saving a new selection stops serving removed pages at once (they are marked stale, then their copies are deleted) and builds added pages in the background.
- **New pages are not added automatically** unless "Include new pages and posts automatically" is ticked (off by default). When it is ticked, the first publish of a page or post adds it to the selection.
- The selection is stored as keys (`home`, `p<post id>`) in the non-autoloaded option `gend_society_static_selection`, so a slug change keeps the page selected. Posted keys are validated against the eligible, non-excluded list (`gend_society_static_parse_selection`). They are sent as one comma list, so `max_input_vars` never truncates a large site.
- **No page-count limit.** Only the batch limits apply.

Stays dynamic, shown greyed with the reason:

| Reason | Rule |
|---|---|
| cart, checkout or account page | WooCommerce cart/checkout/my-account ids, EDD purchase/success/history pages |
| excluded path | prefixes `/cart /checkout /my-account /account /login /log-in /register /sign-up /signup /lost-password /reset-password /wp- /members/ /groups/ /activity/ /forums/ /order-pay /order-received /sso`, plus blog-manager's `cache_exclude`; filter `gend_society_static_excludes` |
| noindex | `_bm_noindex`, Yoast, Rank Math meta, or a robots `noindex` meta in the rendered page (covers "Discourage search engines") |
| shows something personal | shortcodes/blocks such as `woocommerce_cart`, `woocommerce_checkout`, `woocommerce_my_account`, `edd_checkout`, `pmpro_account`, `mepr-login-form`, `bbp-login`, `wp:woocommerce/cart`, `wp:loginout`; filter `gend_society_static_personal_shortcodes` |
| password protected / not published | post status and password |
| any other rule | filter `gend_society_static_exclude_reason( $reason, $path, $post_id )` |
| render refusals | redirects, HTTP errors, "a cache in front answered", not HTML, sets a cookie for guests, marked private (`nocache_headers()`), incomplete, PHP tags, too large |

**Forms and nonces.** A guest nonce is the same for every guest, so a form that works for a logged-out visitor also works from a static copy, as long as the nonce is still valid. A nonce made at the end of a 12-hour tick is only good for 12 more hours. Pages that carry a nonce are written as `<key>.n.html`. The drop-in serves them only while the file is less than 10 hours old (by mtime). The hourly job re-renders them after 6 hours.

## 4. Rebuilds and load on cheap hosting

- **Post save, publish, unpublish, trash, slug change** (copied post types only): that path plus the home page and the posts page are marked stale. Pages that are not selected are only dropped, never built in the autoloaded live record. The drop-in stops serving them at once, and a path rebuild is queued (30-second debounce). Each path is rendered once more, written into the live folder, and un-staled if it was not edited again meanwhile. A page that became excluded or fails is deleted, so it stays dynamic.
- **Site-wide changes** set `stale_all`, which stops all serving, and queue a full build. These are menus, theme switch, Customizer, `sidebars_widgets`, `widget_*`, `theme_mods_*`, block templates, template parts, global styles, navigation and synced patterns, site title or tagline, icon or logo, front or posts page, permalinks, GenD style tokens, site CSS or brand kit, fast pages settings, blog-manager speed fixes, and plugin, theme or core upgrades, activations and deactivations.
- **Daily refresh:** a full build every 24 hours (filter `gend_society_static_refresh_after`). The current build keeps serving until the new one switches in.
- **Load limits:**
  - One batch at a time (an atomic `add_option` lock that expires after 180 s).
  - At most 8 pages and 20 seconds per batch, with a 10-second pause between batches (filters `gend_society_static_batch_size`, `_batch_seconds`, `_batch_pause`).
  - One loopback at a time with a 15 s timeout (`gend_society_static_render_timeout`).
  - WP-Cron, or Action Scheduler (group `gend-society`) when it is installed.
  - A 300-page selection with one variant is about 38 batches.
- **Compute meter:**
  - Every batch and every loopback render is an ordinary PHP request with GenD Society loaded. `inc/compute-meter.php` already measures each one (getrusage from `init` to `shutdown` on a connected install, cgroup sampling in a container) and sends it in the hourly CPU seconds report.
  - The build adds nothing to the meter itself, so nothing is counted twice. It also keeps its own batch CPU total, which the panel shows.
  - Static hits exit in the drop-in before the meter loads, so they cost no metered CPU.

## 5. Serving rules (all must hold)

- On, not paused, not `stale_all`, `GEND_SOCIETY_STATIC_DISABLE` not set, and on multisite the network has not switched fast pages off.
- The build is less than 8 days old. It is normally refreshed daily.
- The request is a GET or HEAD, and is not admin, AJAX, cron, CLI, REST or XML-RPC. The path is not `wp-*`, `.php`, `.xml`, `.txt`, `.json` or a feed.
- There is no log-in, cart, session, comment-author or post-password cookie (the blog-manager list plus WooCommerce, EDD and `PHPSESSID`). The blog-manager consent rule (`gm_consent` without `_cc_cid`) also applies.
- The query string is empty or holds only `utm_*` and ad click ids.
- There is no `X-GenD-Static-Render`, `X-BM-Static` or `X-BM-Speed-Scan` header, and the user agent is not an AI crawler (the blog-manager list) and not empty.
- The path is in the build and not stale. A nonce page must be less than 10 hours old.

Responses carry `X-GenD-Static: HIT`, `Cache-Control: no-cache`, `Vary: Cookie, User-Agent` and an ETag (304 supported). Views are counted with 1-byte appends to `hits-YYYYMMDD.log`, so there is no database write.

**No double caching with blog-manager.** The drop-in answers before `BM_Speed_Cache::serve()`, so blog-manager never stores or serves a view that has a static copy. Renders send `X-BM-Static`, which blog-manager's cache skips, and force `bm_speed_fixes['cache'] = 0`. Blog-manager's speed fixes are **not** forced on during renders: the static page is what the site's own settings produce.

## 6. Admin panel (GenD page, `#gs-fast-pages`)

- **Status:** Serving, Paused, Rebuilding after a site-wide change, Waiting for the first build, or Off by the constant or network, plus the build progress.
- **Last build:** time, pages, seconds, CPU seconds, and whether there is one copy or separate desktop and mobile copies.
- **Pages served:** today and over the last 7 days. The last problem is shown when there is one.
- **Pages to make fast:** the selection list (section 3), with "Include new pages automatically".
- **Pages that stay dynamic:** every excluded or failed path with its reason.
- **Actions:**
  - Rebuild now, Pause or Resume (the kill switch), Roll back to the previous build, Clear copies, and Turn off (deletes everything).
  - The setting "Defer scripts where it is safe". It is off by default and saving it triggers a rebuild.
- Every action goes through `admin-post.php` with `check_admin_referer('gend_society_static')` and `current_user_can('manage_options')`. These are this site's own settings.
- On multisite, the network switch ("Switch fast pages off on every site" or "Allow") requires `manage_network`, and is refused outright on a single site.

**Deactivation** removes the drop-in, every copy, the options and the cron events. A network deactivation does this on every site. **Uninstall** does the same through `uninstall.php`.

## 7. Security review (CLAUDE.md checklist)

| Checklist item | How this design meets it |
|---|---|
| Network-level actions require `manage_network`; `manage_options` never authorises them | The only network-level action is the multisite switch `gend_society_static_network_off`, a site option. It requires `manage_network` plus the nonce, and is refused on a single site. Everything else is the current site's own setting (`manage_options`). |
| Every REST route's `permission_callback` matches what it does | No REST routes. The old `gs/v1/static/manifest` route is gone. |
| AJAX handlers verify a nonce and a capability or ownership; check every id against the caller | There is no AJAX. The admin-post handler checks the capability (as above) and `check_admin_referer`. The only ids it takes are the selection keys, and each one is checked against this site's own eligible, non-excluded pages. `do` is `sanitize_key`'d and matched against a fixed list, and `defer_js` is read as a boolean. |
| Prices, totals, payers and amounts computed on the server; balance moves lock, debit first | There is no money. The build runs on the member's server at no gend.me cost. |
| Signed tokens: pinned algorithm, verified signature, required expiry; compare secrets with `hash_equals` | The render header is HMAC-SHA256 only (format `v1.<t>.<64 hex>`, anything else is refused). The key is derived as `HMAC(wp_salt('auth'), "gend-society-static-render\|v1\|<home>")`. The signature is bound to the request path, has a required ±300 s window, and is compared with `hash_equals`. A forged or missing header only means the request is rendered normally by WordPress: the header grants nothing except "don't store this in page caches". |
| Never put secrets or tokens in pages, scripts, logs or API responses | The key is never stored, logged or sent; only per-request signatures are sent, to the site itself. Pages are copied from guest renders without cookies, so no personal token can be inside. Guest nonces are public by nature and age out (section 3). |
| No path traversal | No file path is ever built from a slug or the request. Every page file is `sha256(path)[:32]` (so non-ASCII slugs are fine), and the request path is hashed into a key at serve time. The single writer `gend_society_static_write()` only accepts `pages/[dm]/<32 hex>(.n)?.html`, `assets/<16 hex>.css` and `build.json`, inside a folder named `b<14 digits>-<6 [a-z0-9]>`. Removal (`gend_society_static_rmdir`) only deletes such folders directly under `uploads/gend-static`, resolved with realpath, without following links. Stylesheets are read only when the URL is same-origin, ends in `.css`, has no `..`, resolves (realpath) inside `wp-content`, `wp-includes` or `ABSPATH`, and is at most 1 MB. |
| Never write `.php` files | `.php` is not in the writer allow-list. Content containing `<?php` or `<?=` is refused, because some hosts run `.html` through PHP. `uploads/gend-static/.htaccess` denies `php`, `phtml`, `phar`, `html`, `json` and `log` and listings on Apache, so pages are only handed out by the drop-in, by known key. The drop-in is the only PHP file written; its content is fixed (two `var_export`ed paths). |
| Files under uploads protected | The drop-in serves only keys of the live build, and only to eligible guests. The `.htaccess` blocks direct reads of page files on Apache. On nginx, page files can be read directly if someone guesses the build id and the key: they are guest-visible HTML only, so nothing is exposed that the page itself does not show. |
| Privacy | Nothing leaves the site. Only guest-visible HTML is stored, on the member's own server. Cookie-setting pages are refused, and logged-in or cart visitors never get a copy. The hit counter is a byte count. **No Privacy Policy change is needed** for gend.me, because gend.me collects or keeps nothing new. The previous plan's DPA note (gend.me keeping page copies) no longer applies. |

**Trust note.** The trust boundary is now the member's own server, the same one that runs WordPress. gend.me holds no signing key for this feature, and a gend.me compromise cannot push pages to member sites through it.

## 8. Known limits

- **Loopback required.** Some hosts block a site from requesting itself, or resolve its own hostname to a private address that is not served. The switch-on test render catches this and shows the reason.
- **Host or CDN page caches.**
  - The unique `?gs_static_render=` arg makes most caches miss.
  - Caches that ignore query strings answer without our `X-GenD-Static-Render: ok` header. Those pages are then refused, not served stale.
  - On such hosts, fewer or no pages get built. The panel says why.
- **Plain permalinks** (`?p=`) cannot be served, so switching on is refused until pretty permalinks are on.
- **Visitor cookies:** pages that set cookies for guests stay dynamic (some consent, language and session plugins). The panel lists them.
- **Path encoding:** the key is the exact request path, so `%c3` and `%C3` differ. WordPress emits uppercase, and a hand-typed lowercase URL just falls back to WordPress.
- **Theme output by device:** detection compares one page (the home page). A theme that differs only on other templates gets one variant. Filter `gend_society_static_check_mobile` = false always uses one variant.
- **Scripts:** the defer switch only defers scripts that no inline script follows, so the gain is small by design. There is no critical-CSS extraction: only small combined runs (8 KB or less, `gend_society_static_inline_css_max`) are inlined.
- **Pre-existing, outside this change:** blog-manager's `BM_Speed_Cache::request_cacheable()` skips its cache for any `X-BM-Static` header, unverified. Fast pages relies on that bypass for renders.
