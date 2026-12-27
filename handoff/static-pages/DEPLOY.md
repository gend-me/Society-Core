# Fast pages: release steps and test plan (plugin only)

Fast pages now run entirely on the member's own WordPress server (owner decision 2026-12-26), so **nothing is deployed to gend.me**. There is no hub change, no bucket, no k8s, no secrets, and no `record-deploy.sh` entry for the hub. The earlier hub plan (bucket, `gend-static-connected` builder, `install/{id}/static/*` routes) is abandoned. Its files in `C:\tmp\livepull\pland-1226\` stay on disk for reference only and must not be deployed.

Every step below still needs the owner's go-ahead: merging, releasing and choosing pilot sites.

## 0. Checks (green on 2026-12-26)

- `php tests/static-pages/run.php`: 158 checks. Locally: `C:\tmp\php\php.exe tests/static-pages/run.php` (portable PHP 8.3 with zip and sodium).
- `node bin/build-dist.js`: both zips OK. The wporg zip contains no `inc/static-*.php` (the `updater` tier is forbidden there). Locally put PHP on PATH first: `PATH="/c/tmp/php:$PATH" node bin/build-dist.js`.
- `vendor/bin/phpcs --standard=phpcs.xml.dist dist/full/gend-society` and `dist/wporg/gend-society`: clean.
- CI (`compliance.yml`) runs all three.

## 1. Test plan on a local WordPress (before release)

**Run on 2026-12-26** on a copy of the Plan C SQLite bed: WordPress 7.1.4, Twenty Twenty-Five, `php -S localhost:8953`, full-build zip. The bed is at `C:\tmp\livepull\static-bed-1226\` and the driver script is `bedtest/step.php <step>`. The PHP built-in server handles one request at a time, so builds were driven from the CLI (WP-Cron is not used there).

| Step | Result |
|---|---|
| 0. Not connected | "Connect to gend.me to use fast pages." Connected: available. |
| 1. Switch on | Test render OK, drop-in written. Default selection: home + 4 pages; the 2 posts not selected; the 3 excluded pages not selected. |
| 2. First build | 1 batch, 5 pages, 5.6 s (0.17 CPU s), one variant, 2 combined CSS files. Excluded with reasons: `[woocommerce_my_account]` page, Yoast noindex, password-protected. |
| 3. Guest hits | `/`, `/about-us/` and `?utm_source=` return HIT. No HIT for: `?s=`, an unselected post, excluded pages, a logged-in cookie, GPTBot, POST. A direct read of the pages folder returns 404. |
| 9. Look | Headless Chrome screenshots of the static and dynamic `/about-us/` are byte-identical. |
| 5. Edit | No HIT at once (page + home stale). After 1 batch: HIT with the edited text. |
| 3b. Selection | Add a post and remove a page: the removed page stops serving at once and its file is deleted; the added post HITs. A forged excluded key (`p19`) and an unknown key (`p999`) were dropped. A new page with auto off: not selected, no HIT. With auto on: selected, HIT. |
| 6. Site-wide (tagline) | `stale_all` set, no HIT. Full build: HIT again, previous build kept. |
| 3c. Disconnect | Drop-in, `uploads/gend-static` and every `gend_society_static_*` option removed. No HIT. |
| 14. Deactivate | Same cleanup. Reactivated fine. No PHP fatals in `debug.log`. |

Found and fixed during the run:
- The `/account` exclusion prefix matched `/account-area/`. Prefixes now match whole path segments.
- The selection survived Turn off. It is now removed with the other options.

Not run on the bed: WooCommerce, blog-manager, LiteSpeed or WP Super Cache, multisite, the defer switch in a browser, nonce-page aging, and 300+ page load. Those steps below remain.


Use a throwaway local site, never a member site or gend.me. Docker is off on the owner machine (failing SSD), so use Local, XAMPP or `php -S` with a MySQL you already have. You need a single site, pretty permalinks, the full-build zip `dist/full/gend-society.zip` installed and active, and ideally WooCommerce and blog-manager too.

0. **Connection.** On an unconnected site, the panel shows "Connect to gend.me to use fast pages." and no Switch on button. Connect (or set `gend_society_install_token` and `gend_society_install_id` on a test bed).
1. **Switch on.** On the GenD page, click "Fast pages" > "Switch on fast pages".
   - Expect: the notice "Fast pages are on".
   - Expect: `wp-content/mu-plugins/gend-society-static.php` exists and carries `gend-society-static-dropin v2`.
   - Expect: `uploads/gend-static/.htaccess` exists.
   - With plain permalinks, switching on is refused with the permalinks message.
2. **First build.** Run `wp cron event run gend_society_static_run` a few times, or wait for visits.
   - Expect: the panel shows progress "building: x of y", then "Serving" and the last build line.
   - Expect: `uploads/gend-static/b*/pages/d/*.html` and `assets/*.css`.
   - Expect: no `.php` anywhere under `uploads/gend-static`.
3. **Guest hit.**
   - `curl -sI https://local.test/about/` returns `X-GenD-Static: HIT`.
   - With a `wordpress_logged_in_x=1` cookie, `?s=x` or POST, there is no HIT.
   - `?utm_source=x` still returns HIT.
   - A user agent containing `GPTBot` gets no HIT.
3b. **Selection.**
    - After the first switch-on, the home page and pages are ticked and posts are not; a post never HITs.
    - Tick a post and save: it HITs after its batch. Untick a page and save: no HIT at once, and its file is deleted after the batch.
    - Publish a new page with "Include new pages automatically" off: not selected, no HIT. Tick the box, publish another page: it is selected and HITs.
    - Forged POST with `selected=p<cart page id>,p999999`: those keys are dropped.
3c. **Disconnect.** Delete `gend_society_install_token`: the drop-in, `uploads/gend-static` and the `gend_society_static_*` options are gone at once, and the panel shows the connect message.
4. **Exclusions.** WooCommerce cart, checkout and account, a page with Yoast noindex, and a page with `[woocommerce_my_account]` must be greyed in the selection list with their reason and never HIT.
5. **Edit.** Update /about/.
   - Expect: the next request has no HIT (stale at once).
   - After the path batch runs, the page HITs again with the new content.
   - Trash a page: no HIT, then a 404 from WordPress.
6. **Site-wide change.** Change the menu.
   - Expect: no page HITs and the status says "Rebuilding after a site-wide change".
   - After the full build: HIT again, and the old build folder is kept as "previous".
7. **Mobile.**
   - With a theme that outputs the same HTML for phones: "one copy for desktop and mobile".
   - With a theme or plugin that varies by `wp_is_mobile()`: two copies. A mobile user agent gets `pages/m/`.
8. **Forms.** A page with a guest form (contact form with a nonce) is written as `*.n.html`.
   - Submitting from the static copy works.
   - Set the file's mtime back 11 hours: no HIT.
9. **CSS.** Compare a static page with the dynamic one (log in, or add `?x=1`). They should look the same on desktop and mobile. View source: adjacent theme and plugin `<link>` tags are now one `gs-static-*` link or `<style>`, and cross-origin fonts are untouched.
10. **Defer switch.** Tick it and save. Expect a full rebuild, `defer` only on scripts after the last inline script, and no console errors.
11. **Caches.**
    - With blog-manager's cache on: HIT pages carry no `X-BM-Cache` header. After an edit (stale), blog-manager may answer `X-BM-Cache: HIT`, which is expected.
    - With WP Super Cache or LiteSpeed: renders are not stored (`DONOTCACHEPAGE`).
12. **Kill switches.**
    - Pause: no HIT. Resume: HIT.
    - `define('GEND_SOCIETY_STATIC_DISABLE', true)`: no HIT.
    - Roll back: the previous build serves.
    - Clear copies: no HIT until Rebuild.
13. **Load.** With 300+ posts, watch one batch:
    - at most 8 pages or 20 s;
    - the next batch about 10 s later;
    - never two batches at once (the `gend_society_static_lock` option).
    - On a connected install, the hourly compute report includes the batch and render CPU (`wp option list --search='gend_society_compute_*'`).
14. **Deactivate the plugin.** The drop-in, `uploads/gend-static` and the `gend_society_static_*` options are gone. Reactivate and the panel shows "Switch on" again.
15. **Uninstall** (delete the plugin): same as step 14, on every site of a network.
16. **Multisite** (optional): a sub-site admin can switch their own site on. Only a super admin sees and can use the network switch. A forged POST `do=network_off` from a sub-site admin returns 403.

## 2. Release (plugin only)

1. The owner reviews draft PR #228 and approves the merge. Merge with the usual Society-Core flow.
2. Release the GenD Society plugin as usual (version bump, `node bin/build-dist.js`, publish the full-build zip through the normal update channel). The wordpress.org zip is unchanged by this feature.
3. Pilot: switch it on for 1–3 connected sites chosen by the owner. Before switching on, measure TTFB, LCP and TBT on 3 pages, then measure again one day later.
4. No hub deploy means nothing to record in the hub deploy log. If a gend.me web app (container) ever runs it, nothing changes on the hub either: the build runs in that site's own container.

## 3. Rollback

- **One site:** Pause (instant), Roll back to the previous build, or Turn off (deletes everything).
- **Every site of a host:** add `define( 'GEND_SOCIETY_STATIC_DISABLE', true );` to wp-config.php.
- **Plugin level:** ship a GenD Society release without the module. Deactivating removes the drop-in, and an orphaned drop-in is inert once the plugin is gone (it checks `active_plugins` and that the serve file exists).
