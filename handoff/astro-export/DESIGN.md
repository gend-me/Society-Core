# Export as an Astro project: design

Branch `feat/astro-export` on gend-me/Society-Core, built 2026-12-28 from `main` @ 1e7d852 (plugin 1.9.46, not bumped).
Owner decision 2026-12-28: build a real Astro export first. Results and the proof run are in [DEPLOY.md](DEPLOY.md).

## 1. What it is

A card on the GenD page, under Fast pages, that turns the pages selected for fast pages into an **Astro 7 project**
(`"astro": "^7.5.0"`; proven with astro 7.5.3) and offers it as a zip download. Each exported page is the exact HTML
WordPress rendered for a logged-out desktop visitor, split into an `.astro` page file, a `head.html` and a
`body.html`; the stylesheets are combined by the fast-pages transform into `public/_gend/css/<hash>.css`; the images,
fonts, scripts and other files the pages use are copied under `public/` at their original root-relative paths. The
README inside the zip explains how to run it (`npm install`, `npm run dev`, `npm run build`), which pages were
exported, which stayed on WordPress and why, and what to do about forms, search, comments and WooCommerce.

Everything runs on the member's own server: no gend.me route, nothing copied off the site, no extra accounting (the
compute meter already counts the PHP batches and the loopback renders, exactly as for fast pages).

## 2. Files

| File | Role |
|---|---|
| `inc/static-export-transform.php` | Pure functions, no WordPress calls: route mapping, head/body split, same-origin URL rewriting (href/src/srcset/data-src/data-srcset/poster/style url()/form action), asset collection, the project file renderers (page, Base.astro, astro.config.mjs, package.json, tsconfig.json, .gitignore, README.md), the writer allow-list, the caps. |
| `inc/static-export.php` | The job (option state, WP-Cron / Action Scheduler batches sharing the fast-pages lock), the export folder, the single writer, copying with caps, zip (ZipArchive, PclZip fallback), the admin-post handler (build / cancel / delete / download), the panel, disconnect and deactivation cleanup. |
| `inc/bootstrap/manifest.php` | `inc/static-export.php` registered as a module (tier `updater`, needs `standalone`, right after `inc/static-pages.php`); the transform as a partial `loaded_by` it. Never in the wordpress.org build. |
| `tests/static-export/run.php` | 225 unit checks without WordPress (routes, allow-lists, split, URL map, srcset, rewriting, collection, project files, README, writer, copying with caps, assembling a fixture page, zip, removal, cleanup, availability, start/cancel/delete-all). Run by `compliance.yml`. |
| `bin/dist/full.exclude`, `bin/dist/wporg.exclude` | `tests/static-export/` never shipped. |
| `readme.txt` | `= Unreleased =` changelog entry (full build only). |

The module returns early when `gend_society_static_render()` does not exist (fast pages not loaded), so it can never
run without the render, the lock and the selection it depends on.

## 3. The job

```
build (panel, POST admin-post.php, nonce + manage_options)
  └─ option gend_society_static_export_job { id: 16 hex, phase: plan, media, ... }  → schedule gend_society_static_export_run
run (one batch: ≤ 8 pages or 20 s; filters gend_society_static_export_batch_size / _batch_seconds / _batch_pause)
  ├─ lock: gend_society_static_lock(true)  (the fast-pages lock; taken → retry in 60 s, so the two never render together)
  ├─ not connected any more → delete everything, stop
  ├─ plan     pages = fast-pages selection (gend_society_static_candidates) or, when the selection was never saved,
  │           the fast-pages default (home + published pages, no posts); cap 2000 pages; excluded ones listed with
  │           their reason; fixed files written (astro.config.mjs, package.json, tsconfig.json, .gitignore, Base.astro)
  ├─ render   per page: gend_society_static_render(path, desktop) → same refusals as fast pages (cookies, no-store,
  │           noindex, not 200 HTML, PHP tags) → gend_society_static_transform (CSS combined to /_gend/css, nothing
  │           inlined, no script defer) → src/content/<key>/raw.html → files the page and its CSS use copied
  │           under public/ (allow-listed types, inside wp-content or wp-includes only, ≤ 25 MB a file, ≤ 300 MB in all)
  ├─ assemble (≤ 32 pages a batch) with the final page set and copied-file set known: links rewritten
  │           (exported page or copied file → root-relative; anything else on the site → absolute; other sites,
  │           fragments, mailto, data: untouched; form actions → absolute; meta content, scripts, comments,
  │           templates, textareas never touched); page split → head.html + body.html + src/pages/<route>.astro;
  │           copied and combined stylesheets get their url() rewritten the same way; raw.html removed
  └─ zip      README.md + export.json written; <id>.zip beside the folder (images/fonts/media stored, text deflated),
              folder removed, older zips removed, state.last recorded, job option deleted
```

State lives in `gend_society_static_export_state` (last export, last error, the media option, 25 event lines) and
`gend_society_static_export_job` (the running job), both non-autoloaded.

## 4. Where things are written

```
uploads/gend-static/                 (fast pages; .htaccess re-created by gend_society_static_base_dir() when missing)
  export/                            .htaccess "Require all denied" + empty index.html
    <16 hex>/                        the project while it is built
    <16 hex>.zip                     the finished export (only the latest is kept)
```

One writer, `gend_society_static_export_write()`, with an allow-list of the project's own shape
(`gend_society_static_export_file_ok()`): the fixed root files, `src/layouts/Base.astro`, `src/pages/<safe
segments>.astro`, `src/content/<32 hex>/(raw|head|body).html`, `public/_gend/css/<16 hex>.css`, and
`public/<same-origin path>` only when the path is made of safe characters and ends in an allowed type (images, fonts,
css, js, media, pdf, json, xml, txt and the like). Never `.php`, `.phtml`, `.phar`, `.htaccess`, `.html` under
`public/`, dot files, `..`, backslashes or absolute paths. Text files are refused when they contain `<?php` or `<?=`.
Binary copies go through `copy()` only after the same allow-list and a realpath check inside `wp-content` or
`wp-includes` (symlinks resolved, the resolved name re-checked). The remover only removes `export/<16 hex>` folders
inside the export folder; cleanup only touches `<16 hex>`, `<16 hex>.zip` and `<16 hex>.zip.<8>.tmp` names.

Routes: `/` → `src/pages/index.astro`, `/about/` → `src/pages/about.astro`, `/blog/a-post/` →
`src/pages/blog/a-post.astro`; a last segment named `index` becomes `index-page` (it would answer the parent route);
a segment that is not plain ASCII (`[A-Za-z0-9._-]`, not starting with a dot) becomes `u-<10 hex of sha256>`; two
paths that map to the same file get a deterministic `-<6 hex>` suffix. The Astro site is built with
`trailingSlash: 'always'` and `build.format: 'directory'`, so every exported address stays the same.

## 5. Page fidelity

`src/layouts/Base.astro` renders the document shell only: doctype, `<html lang dir class>`, charset, viewport (the
page's own content), `<title>`, description, canonical (`new URL(path, Astro.site)`), then `<slot name="head" />`,
then `<body class>` with the default slot. The page file imports `head.html` and `body.html` with `?raw` and injects
them with `<Fragment set:html>`, so inline scripts, inline styles, JSON-LD, nonces, Open Graph, feeds and icons pass
through byte for byte (only the five tags the layout renders itself, plus the WordPress generator meta, are taken out
of the head). Page metadata travels as one ASCII JSON line in the frontmatter (`JSON_HEX_TAG | JSON_HEX_AMP`), so no
title can break the frontmatter fence or the script context.

Desktop renders only (noted in the README). CSS handles phones as it did on WordPress.

## 6. Panel (GenD page, under Fast pages, `#gs-astro-export`)

Copy: "Export the pages you selected above as an Astro project: the same pages as files you can run with npm run
dev, deploy anywhere and keep editing in WordPress. Images and files the pages use are included. Pages that stay
dynamic are listed in the README." Then: how many pages are selected (or that nothing is selected, or that the
fast-pages default is used because fast pages were never switched on), the option "Include images and files the
pages use" (default on, remembered), **Build export** / **Build export again**, progress ("Building: x of y pages
rendered", "writing the project files", "zipping", bytes so far, the cap notice), **Cancel**, the last export (date,
pages, files, zip size, seconds, CPU seconds), the limits reached if any, **Download (size zip, date)** as a POST
form, **Delete export**, "Pages that stay on WordPress, and why" with reasons, and a description line with the
limits. Errors from the job show as an inline error notice.

Every action is a POST to `admin-post.php?action=gend_society_static_export` with `check_admin_referer(
'gend_society_static_export' )` and `manage_options`; the download streams the zip with `readfile()` after the same
checks (no URL to the file exists anywhere in the page; the export folder denies direct reads on Apache, and on nginx
the 16-hex name is the only handle). No REST route, no AJAX handler.

## 7. Security checklist (CLAUDE.md, 2026-10-18 review)

| Item | Answer |
|---|---|
| Network-level actions require `manage_network` | There are none: the export is a site-level feature; the multisite network kill switch for fast pages is not touched. |
| REST `permission_callback` matches what it does | No REST route is added. |
| AJAX handlers verify a nonce and a capability | No AJAX handler is added. The one admin-post handler checks `manage_options` first, then `check_admin_referer( 'gend_society_static_export' )`, then dispatches on a `sanitize_key`'d `do`. |
| Every id from the request is checked against the caller | The request carries no ids: build/cancel/delete/download act on the site's own single export; the download path comes from the option state and must match `^[0-9a-f]{16}$` and be a regular file (not a link) inside the export folder. |
| Prices and amounts computed on the server | Not applicable (no money). |
| Signed tokens: pinned algorithm, verified signature, expiry, `hash_equals` | The loopback render reuses fast pages' HMAC header unchanged (`gend_society_static_render()`); nothing new is signed. |
| Never put secrets or tokens in pages, scripts, logs or API responses | The panel prints counts, dates, sizes and page paths only. The export contains what a logged-out visitor already receives; pages that set cookies, are private, noindex or password protected are refused by the render check and listed. The install token is never read by this module except through `gend_society_static_connected()`. |
| Files written | One writer with an allow-list of the project's own shape; never `.php/.phtml/.phar/.htaccess`; text files refused when they contain `<?php`/`<?=`; binaries copied only from `wp-content`/`wp-includes` after realpath and type checks; 25 MB / 300 MB / 2000 pages caps; export folder has its own deny-all `.htaccess`; `uploads/gend-static/.htaccess` is re-created whenever missing. |
| Cleanup | Disconnect (same option hooks as fast pages, priority 101), deactivation (network-wide loops sites), uninstall (`gend_society_uninstall_static()` removes the whole `uploads/gend-static` tree and `gend_society_*` options) and the panel's Delete export remove the zip, the folder, the job and the options. Turning fast pages **off** keeps the export (the owner may want it afterwards); the parent folder's `.htaccess` is restored on the next export action. |
| Privacy Policy | Unchanged: nothing new is collected, shared or kept beyond the member's own uploads folder; nothing is sent to gend.me. |

## 8. Decisions and deviations to confirm

- **Export works with fast pages off** (connection still required). When the page selection was never saved the
  export takes the fast-pages default (home + published pages, no posts) and the panel says so and points at the
  Fast pages switch to pick pages.
- **Form `action` attributes are rewritten to absolute** (the WordPress origin) rather than root-relative, so search,
  comment and contact forms keep posting to WordPress from the static site. The directive listed `action` among the
  attributes to make root-relative; root-relative would break every form on a static host. The README explains.
- **`<meta content>`** (og:url, og:image) is never rewritten, as specified; feeds, oEmbed, RSD and `wp-json` links
  stay absolute to WordPress.
- **Pages with query strings** keep root-relative links only when the query is tracking (`utm_*`, `fbclid`, `gclid`,
  `msclkid`); any other query (`?s=`, `?p=`, `?replytocom=`) goes back to WordPress.
- **Combined CSS is never inlined** in the export (`inline_max = 0`), so every stylesheet is an editable file.
- **Caps**: 25 MB a file (larger files keep their WordPress address), 300 MB an export (copying stops, links fall back
  to WordPress, README and panel say so), 2000 pages (the rest are left out and reported). Batches: 8 renders or 20 s,
  32 assembles, 10 s pause; one zip step.
- Only the latest zip is kept; a new build replaces it when it finishes (the old one stays downloadable meanwhile).
- The zip root folder is `<host>-astro/`; the download file name is `<host>-astro-export-<yyyymmdd>.zip`.
