// WordPress guest render â†’ static document.
//  - Stylesheets: each run of adjacent <link rel=stylesheet> becomes one minified, hashed file
//    (runs never cross an inline <style>, so the cascade order is unchanged). Async stylesheets
//    (media="print" onload swap) are bundled the same way and stay async.
//  - Head clean-up: tags only WordPress itself uses (RSD, wlwmanifest, shortlink, generator,
//    REST/oEmbed discovery, emoji loader) and media-modal templates.
//  - Images below the first two get loading="lazy" + decoding="async".
//  - Scripts are left exactly as WordPress printed them in static mode (lean rules, Leo on click,
//    tags later and the visit beacon are already applied there), so behaviour matches the live page.
import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import path from 'node:path';
import { parse } from 'node-html-parser';
import { transform as esbuild } from 'esbuild';
import { fetchText, SITE } from './wp.mjs';

const cssCache = new Map();   // url â†’ minified css (per build)

// Plan D (connected member sites) passes its own site, fetcher and asset URL; the defaults keep the hub build unchanged.
const DEFAULTS = { site: SITE, fetchText, assetHref: (hash) => '/_static/' + hash + '.css' };

function absolutize(css, base) {
  return css.replace(/url\(\s*(['"]?)([^'")]+)\1\s*\)/g, (m, q, u) => {
    if (/^(data:|https?:|\/\/|#)/i.test(u)) return m;
    try { return 'url(' + q + new URL(u, base).href + q + ')'; } catch { return m; }
  }).replace(/@import\s+(['"])([^'"]+)\1/g, (m, q, u) => (/^(https?:|\/\/)/.test(u) ? m : '@import ' + q + new URL(u, base).href + q));
}

async function cssOf(href, o = DEFAULTS) {
  const url = new URL(href, o.site + '/').href;
  if (cssCache.has(url)) return cssCache.get(url);
  const raw = absolutize(await o.fetchText(url), url);
  const { code } = await esbuild(raw, { loader: 'css', minify: true, logLevel: 'silent' }).catch(() => ({ code: raw }));
  cssCache.set(url, code);
  return code;
}

export function resetCache() { cssCache.clear(); }

async function writeBundle(outDir, parts, o = DEFAULTS) {
  const css = parts.join('\n');
  const hash = crypto.createHash('sha256').update(css).digest('hex').slice(0, 16);
  const rel = o.assetHref(hash);
  await fs.mkdir(path.join(outDir, '_static'), { recursive: true });
  const file = path.join(outDir, '_static', hash + '.css');
  await fs.writeFile(file, css, { flag: 'w' });
  return { rel, bytes: Buffer.byteLength(css) };
}

const isAsync = (el) => (el.getAttribute('media') || '') === 'print' && /this\.media/.test(el.getAttribute('onload') || '');

export async function transform(html, { assetsDir, stats, site, fetchText: fetchCss, assetHref } = {}) {
  const o = { site: site || DEFAULTS.site, fetchText: fetchCss || DEFAULTS.fetchText, assetHref: assetHref || DEFAULTS.assetHref };
  const SITE = o.site;   // shadows the hub default inside this build
  const root = parse(html, { comment: false, blockTextElements: { script: true, noscript: true, style: true, pre: true, textarea: true } });
  const head = root.querySelector('head');
  if (!head) throw new Error('no <head>');

  // 1. Head clean-up.
  for (const sel of ['link[rel="EditURI"]', 'link[rel="wlwmanifest"]', 'link[rel="shortlink"]', 'meta[name="generator"]',
    'link[rel="https://api.w.org/"]', 'link[type="application/json+oembed"]', 'link[type="text/xml+oembed"]',
    'link[rel="alternate"][type="application/json"]', 'script#wp-emoji-settings', 'style#wp-emoji-styles-inline-css']) {
    for (const el of root.querySelectorAll(sel)) { el.remove(); stats.removed++; }
  }
  for (const el of root.querySelectorAll('script')) {
    const t = el.getAttribute('type') || '';
    if (t === 'text/html' && /^tmpl-/.test(el.getAttribute('id') || '')) { el.remove(); stats.removed++; continue; }
    if (!el.getAttribute('src') && /_wpemojiSettings|wp-emoji-release/.test(el.text)) { el.remove(); stats.removed++; }
  }

  // 2. Stylesheet runs â†’ bundles. Walk head + body in document order.
  const links = root.querySelectorAll('link[rel="stylesheet"], style');
  let run = [], runAsync = null;
  const flush = async () => {
    if (!run.length) return;
    const group = run; run = [];
    const parts = [];
    for (const el of group) {
      const href = el.getAttribute('href');
      try { parts.push(await cssOf(href, o)); }
      catch (e) { stats.warnings.push('CSS kept as link: ' + href + ' (' + e.message + ')'); parts.push('@import url("' + new URL(href, SITE + '/').href + '");'); }
    }
    if (!parts.join('').trim()) { for (const el of group) el.remove(); return; }   // nothing but empty files
    const b = await writeBundle(assetsDir, parts, o);
    stats.cssFiles += group.length; stats.cssBundles++; stats.cssBytes += b.bytes;
    const first = group[0];
    const media = first.getAttribute('media');
    const tag = runAsync
      ? '<link rel="stylesheet" href="' + b.rel + '" media="print" onload="this.media=\'all\'"><noscript><link rel="stylesheet" href="' + b.rel + '"></noscript>'
      : '<link rel="stylesheet" href="' + b.rel + '"' + (media && media !== 'all' ? ' media="' + media + '"' : '') + '>';
    first.replaceWith(tag);
    for (const el of group.slice(1)) el.remove();
    // A <noscript> twin printed by the async swap is now redundant.
  };
  for (const el of links) {
    if (el.tagName === 'STYLE') { await flush(); continue; }
    const href = el.getAttribute('href') || '';
    const media = el.getAttribute('media') || 'all';
    const asyncSwap = isAsync(el);
    const crossOrigin = /^(https?:)?\/\//.test(href) && !href.startsWith(SITE) && !href.startsWith('//' + new URL(SITE).host);
    // Different loading mode, media query or a third-party file (fonts) ends the run.
    if (crossOrigin || (run.length && (asyncSwap !== runAsync || (!asyncSwap && media !== (run[0].getAttribute('media') || 'all'))))) await flush();
    if (crossOrigin) continue;
    if (!run.length) runAsync = asyncSwap;
    run.push(el);
  }
  await flush();
  // Old noscript fallbacks for links we bundled.
  for (const ns of root.querySelectorAll('noscript')) {
    if (/^\s*<link[^>]+rel=['"]stylesheet['"][^>]*>\s*$/i.test(ns.innerHTML) && !/\/_static\/|__GEND_STATIC_ASSETS__/.test(ns.innerHTML)) { ns.remove(); }
  }

  // 3. Images: lazy below the fold (the first two are likely above it).
  let n = 0;
  for (const img of root.querySelectorAll('img')) {
    n++;
    if (n <= 2 || img.getAttribute('loading')) continue;
    img.setAttribute('loading', 'lazy');
    if (!img.getAttribute('decoding')) img.setAttribute('decoding', 'async');
    stats.lazyImages++;
  }

  // 4. Marker for debugging (which build served this page).
  head.insertAdjacentHTML('afterbegin', '<meta name="gend-static" content="' + stats.buildId + '">');
  let out = root.toString();
  if (!/^\s*<!doctype/i.test(out)) out = '<!DOCTYPE html>' + out;
  return out;
}
