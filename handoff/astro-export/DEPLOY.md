# Export as an Astro project: proof run and checks (2026-12-28)

Branch `feat/astro-export` (from `main` @ 1e7d852, plugin 1.9.46, version not bumped). Design: [DESIGN.md](DESIGN.md).
Nothing was deployed anywhere; the hub was not touched. No release was tagged.

## 1. Local harness (the fast-pages bed, handoff/static-pages/DEPLOY.md §1)

Bed: `C:\tmp\livepull\static-bed-1226\` (WordPress 7.1.4 on SQLite, Twenty Twenty-Five, demo site "Maple Street
Studio", `C:/tmp/php/php.exe -S localhost:8953 -t wordpress`, PHP 8.3.36 with zip). The plugin folder was replaced
with this worktree's files (the old 1.9.45 copy kept as `plugins/gend-society.old-1.9.45`). Drivers: `bedtest/step.php`
(fast pages) and the new `bedtest/export.php` (`avail | start [0] | run | state | cancel | delete | download |
disconnect`).

Run, in order:

| Step | Result |
|---|---|
| `step.php connect`, `step.php on`, `step.php run` | fast pages on, build `b20261228152926-7qtcxm`: 7 pages, 3 excluded (account area: personal shortcode; hidden-from-search: noindex; secret page: password). |
| `export.php avail` | available; 7 pages from the saved fast-pages selection (`default: false`). |
| `export.php start 1`, `export.php run` | **one batch, 4.7 s wall, 0.3 CPU s: 7 pages, 2 files (two theme fonts), 2 combined stylesheets, zip 306,739 bytes**, id `a239a839b4df1f62`, folder removed, only `<id>.zip` + deny `.htaccess` + `index.html` left in `uploads/gend-static/export/`; lock released (`null`). |
| `export.php download > dl.zip` | streamed 306,739 bytes; sha256 identical to the zip on disk. |
| GenD page in headless Chrome | both cards render; Download button shows "300 KB zip, December 28, 2026"; "Pages that stay on WordPress, and why (3)" lists the three reasons. |
| `export.php disconnect` (install token deleted) | export folder, state option and the whole `uploads/gend-static` tree gone (fast pages switched themselves off too). |
| `step.php connect` again, `export.php avail` | fast pages off and no selection saved → the export falls back to the fast-pages default: the same 7 pages. |

## 2. The exported project builds with real Astro 7

Unzipped to a scratch folder (`localhost-astro/`), then:

```
npm install            added 188 packages; node_modules/astro/package.json → 7.5.3
npm run build          [build] 7 page(s) built in 1.05s, Complete!
                       dist/index.html, dist/about-us/index.html, dist/live-page/…, dist/live-page-2/…,
                       dist/new-page-a/…, dist/new-page-b/…, dist/sample-page/…,
                       dist/_gend/css/<2 hashes>.css, dist/wp-content/themes/twentytwentyfive/assets/fonts/… (2 woff2)
npm run preview --port 4322   page 200, combined CSS 200, copied font 200
```

Contents of the zip (root folder `localhost-astro/`): `.gitignore`, `README.md`, `astro.config.mjs`
(`site: "http://localhost:8953/"`, `trailingSlash: 'always'`, `build: { format: 'directory' }`), `export.json`,
`package.json` (`"astro": "^7.5.0"`), `tsconfig.json`, `src/layouts/Base.astro`, 7 × `src/pages/*.astro`,
7 × `src/content/<key>/{head,body}.html`, `public/_gend/css/*.css`, `public/wp-content/themes/…/fonts/*.woff2`.

What stayed absolute in the built HTML (checked with grep): feeds, `wp-json`, RSD, oEmbed links, `og:url`, the
canonical (`http://localhost:8953/<page>/`, as `site` says), and `/*# sourceURL=… */` comments inside WordPress's
inline block styles. Everything else the pages use is root-relative and shipped.

## 3. Screenshots: WordPress vs the Astro preview (1440×1000, DPR 1.25, logged out)

`C:/tmp/livepull/stratview-1227/calc/shots/`

| WordPress (`http://localhost:8953/…`) | Astro preview (`http://127.0.0.1:4322/…`) | Pixel diff (threshold 16/255) |
|---|---|---|
| `astro-wp-home.png` | `astro-astro-home.png` | 0 px |
| `astro-wp-about.png` | `astro-astro-about.png` | 0 px |
| `astro-wp-sample.png` | `astro-astro-sample.png` | 0 px over threshold (a 1-px blockquote rule differs by less) |

(A first WordPress capture was taken while the test browser was still logged in from the GenD page shots; the admin
bar's 32 px `html` margin made every page sit 40 px lower. Recaptured logged out: identical.)

Guide captures (1600×900) in the same folder: `guide--fast-pages-panel.png` (Fast pages card: Serving, last build,
pages served, the selection with greyed "stays dynamic" rows), `guide--astro-export-panel.png` (the export card with
a finished export, the Download button and the "Pages that stay on WordPress" list open), `guide--astro-export-tree.png`
(Chrome's `file://` listing of the clean unzipped project).

## 4. Repository checks

| Check | Result |
|---|---|
| `php tests/static-export/run.php` | 225/225 passed |
| `php tests/static-pages/run.php` | 158/158 passed (unchanged) |
| `php bin/check-manifest.php` | OK (183 modules, 19 partials) |
| `node bin/build-dist.js` | full: 674 files, 10.88 MB; wporg: 267 files, 1.34 MB; wporg has neither `inc/static-export*.php` nor `tests/static-export/` |
| `phpcs --standard=phpcs.xml.dist dist/full/gend-society` | clean |
| `phpcs --standard=phpcs.xml.dist dist/wporg/gend-society` | clean |
| `php -l` on both new files | no syntax errors |

CI (`compliance.yml`) gained the step `php tests/static-export/run.php` after the fast-pages one.

## 5. Not covered here

- Action Scheduler path (the bed has none; WP-Cron single events are used, the same code path as fast pages).
- The PclZip fallback (the bed's PHP has ZipArchive). The code path is the same one WordPress core uses for plugin zips.
- The 300 MB / 25 MB caps on real files (unit-tested with a pre-filled byte counter; the bed's media is small).
- A site with images in its content: the bed pages have none, so only fonts were copied. The collection and copy of
  images, srcset candidates, lazy `data-src`, posters and video are unit-tested against fixture HTML.
- Multisite.

## 6. To run it again

1. Start the bed: `cd C:\tmp\livepull\static-bed-1226 && C:/tmp/php/php.exe -S localhost:8953 -t wordpress`.
2. Copy the plugin: from the worktree, `tar --exclude=.git --exclude=node_modules --exclude=dist --exclude=vendor --exclude=handoff --exclude=tests -cf - . | (cd …/plugins/gend-society && tar -xf -)`.
3. `php bedtest/step.php connect`, optionally `on` + `run`; `php bedtest/export.php start 1`, `php bedtest/export.php run`.
4. Unzip `wordpress/wp-content/uploads/gend-static/export/<id>.zip` into an empty folder, `npm install`, `npm run build`,
   `npm run preview -- --port 4322`, screenshots with `C:/tmp/livepull/stratview-1227/pub/demoshot.mjs` (test Chrome on CDP 9362).
