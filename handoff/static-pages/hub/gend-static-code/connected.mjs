// Plan D: one build for one connected member site.
//   manifest (signed GET to the site) -> render each path as a guest, desktop + mobile (signed render header)
//   -> lib/transform.mjs (CSS bundles, trimmed head, lazy images) -> Astro (same passthrough page as the hub build)
//   -> zip: build.json, pages/{d,m}/<key>.html, assets/<hash>.css   (key = first 32 hex of sha256(path))
// Incremental jobs re-render only changed / new / modified paths and carry the rest over from the previous build of
// the same install (kept on this volume); without a previous build they run full. The plugin always gets a full bundle.
import { spawn } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import path from 'node:path';
import { siteManifest, renderSitePage, cssFetcher } from './lib/site.mjs';
import { transform, resetCache } from './lib/transform.mjs';
import { writeZip } from './lib/zip.mjs';

export const ASSET_MARK = '__GEND_STATIC_ASSETS__/';
const PAGE_CONCURRENCY = Number(process.env.GS_CONNECTED_PAGE_CONCURRENCY || 2);
const JOB_BUDGET_MS = Number(process.env.GS_CONNECTED_JOB_MINUTES || 30) * 60000;

export const pathKey = (p) => crypto.createHash('sha256').update(p).digest('hex').slice(0, 32);
export const newBuildId = () => new Date().toISOString().replace(/[-:]/g, '').replace(/\..+/, '') + '-' + crypto.randomBytes(3).toString('hex');

function run(cmd, args, env) {
  return new Promise((resolve, reject) => {
    const p = spawn(cmd, args, { env: { ...process.env, ...env }, stdio: ['ignore', 'pipe', 'pipe'] });
    let out = '';
    p.stdout.on('data', (d) => { out += d; });
    p.stderr.on('data', (d) => { out += d; });
    p.on('close', (code) => (code === 0 ? resolve(out) : reject(new Error(cmd + ' exited ' + code + ': ' + out.slice(-800)))));
  });
}

async function pool(items, n, fn) {
  let i = 0;
  await Promise.all(Array.from({ length: Math.min(n, items.length) }, async () => { while (i < items.length) { const it = items[i++]; await fn(it); } }));
}

async function readJson(file) { try { return JSON.parse(await fs.readFile(file, 'utf8')); } catch { return null; } }

/**
 * @param {object} job { install_id, job_id, site, mode, changed[], limit, exp, key }
 * @param {object} o   { root: install folder, log, render?: (job, path, variant) => html (tests), astro?: bool }
 * @returns {Promise<{build:string, started_at:number, size:number, pages:number, failed:Array}>}
 */
export async function buildConnected(job, o) {
  const log = o.log || (() => {});
  const render = o.render || renderSitePage;
  const t0 = Date.now();
  const started_at = Math.floor(t0 / 1000);
  if (job.exp * 1000 < t0 + 60000) throw new Error('job key expired before the build started');
  const build = newBuildId();
  const work = path.join(o.root, 'work-' + build);
  const out = path.join(o.root, 'builds', build);
  await fs.mkdir(work, { recursive: true });
  await fs.mkdir(path.join(out, 'pages', 'd'), { recursive: true });
  await fs.mkdir(path.join(out, 'pages', 'm'), { recursive: true });
  await fs.mkdir(path.join(out, 'assets'), { recursive: true });
  try {
    resetCache();
    const manifest = await (o.manifest ? o.manifest(job) : siteManifest(job, job.limit));
    log(job.install_id + ' manifest: ' + manifest.length + ' pages');
    const prevId = (await readJson(path.join(o.root, 'current.json')))?.build;
    const prev = prevId ? await readJson(path.join(o.root, 'builds', prevId, 'build.json')) : null;
    const prevByPath = new Map((prev?.pages || []).map((p) => [p.path, p]));
    const changed = new Set(job.changed || []);
    const incremental = job.mode === 'incremental' && prev;
    const todo = []; const keep = [];
    for (const p of manifest) {
      const was = prevByPath.get(p.path);
      if (incremental && was && !changed.has(p.path) && (p.modified || 0) <= (was.modified || 0)) keep.push({ ...was, modified: p.modified });
      else todo.push(p);
    }
    log(job.install_id + ' ' + (incremental ? 'incremental' : 'full') + ': render ' + todo.length + ', keep ' + keep.length);

    // Carried-over pages and their CSS.
    for (const p of keep) {
      for (const v of ['d', 'm']) {
        const src = path.join(o.root, 'builds', prevId, 'pages', v, p.key + '.html');
        await fs.copyFile(src, path.join(out, 'pages', v, p.key + '.html')).catch(() => {});
      }
    }

    // Render + transform.
    const stats = { buildId: build, pages: 0, failed: [], removed: 0, cssFiles: 0, cssBundles: 0, cssBytes: 0, lazyImages: 0, warnings: [], bytes: 0 };
    const opts = { assetsDir: work, stats, site: job.site.replace(/\/+$/, ''), fetchText: cssFetcher(job), assetHref: (h) => ASSET_MARK + h + '.css' };
    const rendered = { d: [], m: [] };
    const failed = new Map();
    for (const v of ['d', 'm']) {
      await pool(todo, PAGE_CONCURRENCY, async (p) => {
        if (failed.has(p.path)) return;
        if (Date.now() - t0 > JOB_BUDGET_MS || job.exp * 1000 < Date.now() + 30000) { failed.set(p.path, 'build time budget used up'); return; }
        try {
          const html = await transform(await render(job, p.path, v), opts);
          // Astro gets the hex key as its slug: real paths with %-encoded (non-ASCII) segments make Astro fail the
          // whole run (NoMatchingStaticPathFound). The plugin looks pages up by the same key.
          rendered[v].push({ slug: pathKey(p.path), path: p.path, html });
        } catch (e) {
          failed.set(p.path, String(e.message || e).slice(0, 200));
        }
      });
    }

    // Astro writes <slug>/index.html for each page, exactly as the hub build does.
    for (const v of ['d', 'm']) {
      const ok = rendered[v].filter((r) => !failed.has(r.path));
      if (!ok.length) continue;
      if (o.astro === false) {
        for (const r of ok) { await fs.mkdir(path.join(work, v, r.slug), { recursive: true }); await fs.writeFile(path.join(work, v, r.slug, 'index.html'), r.html); }
      } else {
        const dataFile = path.join(work, '.data-' + v + '.json');
        await fs.writeFile(dataFile, JSON.stringify(ok.map(({ slug, html }) => ({ slug, html }))));
        await run(process.execPath, ['node_modules/astro/bin/astro.mjs', 'build', '--silent'], { BM_DATA_FILE: dataFile, BM_OUT_DIR: path.join(work, v), ASTRO_TELEMETRY_DISABLED: '1' });
      }
      for (const r of ok) {
        try {
          const html = await fs.readFile(path.join(work, v, r.slug, 'index.html'));
          await fs.writeFile(path.join(out, 'pages', v, pathKey(r.path) + '.html'), html);
        } catch { failed.set(r.path, 'Astro wrote no page'); }
      }
    }

    // Pages: a page needs at least its desktop copy (a missing mobile copy just falls back to WordPress on phones).
    const pages = [];
    for (const p of keep) pages.push({ path: p.path, key: p.key, modified: p.modified || 0 });
    for (const p of todo) {
      const key = pathKey(p.path);
      const dOk = await fs.stat(path.join(out, 'pages', 'd', key + '.html')).then(() => true, () => false);
      if (failed.has(p.path) || !dOk) {
        await fs.rm(path.join(out, 'pages', 'd', key + '.html'), { force: true });
        await fs.rm(path.join(out, 'pages', 'm', key + '.html'), { force: true });
        continue;
      }
      pages.push({ path: p.path, key, modified: p.modified || 0 });
    }
    if (!pages.length) throw new Error('no page built: ' + ([...failed.values()][0] || 'empty manifest'));

    // Assets: new bundles from this run plus the previous build's, then only those a page still references.
    const assetSrc = [path.join(work, '_static')];
    if (incremental) assetSrc.push(path.join(o.root, 'builds', prevId, 'assets'));
    const referenced = new Set();
    for (const v of ['d', 'm']) {
      for (const f of await fs.readdir(path.join(out, 'pages', v))) {
        const html = await fs.readFile(path.join(out, 'pages', v, f), 'utf8');
        for (const m of html.matchAll(/__GEND_STATIC_ASSETS__\/([0-9a-f]{16})\.css/g)) referenced.add(m[1]);
      }
    }
    for (const h of referenced) {
      for (const dir of assetSrc) {
        if (await fs.copyFile(path.join(dir, h + '.css'), path.join(out, 'assets', h + '.css')).then(() => true, () => false)) break;
      }
    }

    const failedList = [...failed.entries()].map(([p, error]) => ({ path: p, error }));
    const meta = { build, install_id: job.install_id, site: job.site, started_at, mode: incremental ? 'incremental' : 'full', pages, failed: failedList.slice(0, 200) };
    await fs.writeFile(path.join(out, 'build.json'), JSON.stringify(meta));

    // Zip (names from fixed patterns only).
    const entries = [{ name: 'build.json', data: JSON.stringify(meta) }];
    for (const v of ['d', 'm']) for (const f of (await fs.readdir(path.join(out, 'pages', v))).sort()) entries.push({ name: 'pages/' + v + '/' + f, data: await fs.readFile(path.join(out, 'pages', v, f)) });
    for (const f of (await fs.readdir(path.join(out, 'assets'))).sort()) entries.push({ name: 'assets/' + f, data: await fs.readFile(path.join(out, 'assets', f)) });
    const zipFile = path.join(o.root, build + '.zip');
    await writeZip(zipFile, entries);
    const size = (await fs.stat(zipFile)).size;

    // Point "current" at this build, keep the newest tree + two zips.
    await fs.writeFile(path.join(o.root, 'current.json.tmp'), JSON.stringify({ build }));
    await fs.rename(path.join(o.root, 'current.json.tmp'), path.join(o.root, 'current.json'));
    for (const d of (await fs.readdir(path.join(o.root, 'builds'))).filter((d) => d !== build)) await fs.rm(path.join(o.root, 'builds', d), { recursive: true, force: true });
    const zips = (await fs.readdir(o.root)).filter((f) => /\.zip$/.test(f)).sort();
    for (const z of zips.slice(0, Math.max(0, zips.length - 2))) await fs.rm(path.join(o.root, z), { force: true });
    log(job.install_id + ' built ' + build + ': ' + pages.length + ' pages, ' + failedList.length + ' dynamic, ' + Math.round(size / 1024) + ' KB, ' + (Date.now() - t0) + ' ms');
    return { build, started_at, size, pages: pages.length, failed: failedList.slice(0, 50) };
  } catch (e) {
    await fs.rm(out, { recursive: true, force: true });
    throw e;
  } finally {
    await fs.rm(work, { recursive: true, force: true });
  }
}
