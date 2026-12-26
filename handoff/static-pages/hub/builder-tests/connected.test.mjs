// Plan D builder checks (node:test). Run against an assembled builder tree (what install.sh makes in /app):
//   APP=<tree> PHP=<php binary> PLUGIN=<GenD Society checkout> node --test connected.test.mjs
// The PHP interop checks prove the plugin accepts what this builder makes (signed header, zip layout) and refuses
// a tampered bundle. Never contacts a real site: manifest and render are stubbed.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { pathToFileURL, fileURLToPath } from 'node:url';

const APP = process.env.APP;
const imp = (rel) => import(pathToFileURL(path.join(APP, rel)).href);
const { isPublicAddress, siteOrigin, signHeader } = await imp('lib/site.mjs');
const { buildConnected, pathKey } = await imp('connected.mjs');
const { verifyBuilderHeader, validJob } = await imp('server-connected.mjs');
const HERE = path.dirname(fileURLToPath(import.meta.url));

test('public address filter', () => {
  for (const ip of ['10.1.2.3', '127.0.0.1', '169.254.169.254', '172.20.0.1', '192.168.1.1', '100.64.0.1', '0.0.0.0', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '224.0.0.1']) assert.equal(isPublicAddress(ip), false, ip);
  for (const ip of ['8.8.8.8', '104.16.1.1', '2606:4700::1111', '::ffff:8.8.8.8']) assert.equal(isPublicAddress(ip), true, ip);
});

test('site origin rules', () => {
  assert.equal(siteOrigin('https://example.com/').host, 'example.com');
  for (const bad of ['ftp://x.com', 'https://u:p@x.com', 'https://x.com:8080', 'http://10.0.0.1/', 'https://[::1]/']) assert.throws(() => siteOrigin(bad), bad);
});

test('builder API header + job validation', () => {
  const secret = 's'.repeat(40); const t = Math.floor(Date.now() / 1000); const body = '{"a":1}';
  const sig = crypto.createHmac('sha256', secret).update('connected|' + t + '|' + crypto.createHash('sha256').update(body).digest('hex')).digest('hex');
  assert.equal(verifyBuilderHeader(t + '.' + sig, body, secret), true);
  assert.equal(verifyBuilderHeader(t + '.' + sig, body + ' ', secret), false, 'body bound');
  assert.equal(verifyBuilderHeader((t - 400) + '.' + sig, body, secret), false, 'window');
  const good = { install_id: '6f1c1d0e-1111-4222-8333-944455556666', job_id: 'abcdefgh1234', site: 'https://example.com', mode: 'full', changed: [], limit: 10, exp: t + 3000, key: 'a'.repeat(64) };
  assert.equal(validJob(good), '');
  assert.equal(validJob({ ...good, site: 'http://127.0.0.1' }), 'site');
  assert.equal(validJob({ ...good, changed: ['/../x'] }), 'changed');
  assert.equal(validJob({ ...good, exp: t + 5 * 3600 }), 'exp');
  assert.equal(validJob({ ...good, limit: 5000 }), 'limit');
});

const install = '6f1c1d0e-1111-4222-8333-944455556666';
const secret = crypto.randomBytes(32).toString('base64url');
const exp = Math.floor(Date.now() / 1000) + 3000;
const jobId = 'job' + crypto.randomBytes(5).toString('hex');
const key = crypto.createHmac('sha256', secret).update('gend-static-job|v1|' + install + '|' + jobId + '|' + exp).digest('hex');
const job = { install_id: install, job_id: jobId, site: 'https://member.example', mode: 'full', changed: [], limit: 50, exp, key };

const page = (title, v) => `<!DOCTYPE html><html><head><title>${title}</title><link rel="stylesheet" href="https://member.example/wp-content/themes/t/style.css"><link rel="stylesheet" href="https://fonts.example/f.css"></head><body><h1>${title} ${v}</h1><img src="a.jpg"><img src="b.jpg"><img src="c.jpg"></body></html>`;
let renders = 0;
const fake = {
  astro: false,
  log: () => {},
  manifest: async () => [{ path: '/', modified: 1 }, { path: '/about/', modified: 1 }, { path: '/blog/hello/', modified: 1 }, { path: '/cookie/', modified: 1 }],
  render: async (_j, p, v) => { renders++; if (p === '/cookie/') throw new Error('sets a cookie (PHPSESSID)'); return page(p, v); },
};

test('full + incremental build, zip accepted by the plugin (PHP interop)', async (t) => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'gs-conn-'));
  // Same-site CSS goes through cssFetcher(job): member.example does not resolve, so the transform keeps it as @import.
  const b1 = await buildConnected(job, { ...fake, root });
  assert.equal(b1.pages, 3);
  assert.equal(b1.failed.length, 1);
  assert.match(b1.failed[0].error, /cookie/);
  const zip1 = path.join(root, b1.build + '.zip');
  const tree = path.join(root, 'builds', b1.build);
  const meta = JSON.parse(await fs.readFile(path.join(tree, 'build.json'), 'utf8'));
  assert.deepEqual(meta.pages.map((p) => p.key).sort(), ['/', '/about/', '/blog/hello/'].map(pathKey).sort());
  const html = await fs.readFile(path.join(tree, 'pages', 'm', pathKey('/about/') + '.html'), 'utf8');
  assert.match(html, /\/about\/ m/);
  assert.match(html, /fonts\.example/, 'cross-origin CSS stays a link');
  assert.match(html, /loading="lazy"/);

  // Incremental: only /about/ re-rendered, the rest carried over.
  const before = renders;
  await new Promise((r) => setTimeout(r, 1100)); // build ids are per second
  const b2 = await buildConnected({ ...job, mode: 'incremental', changed: ['/about/'] }, { ...fake, root });
  assert.equal(renders - before, 3, '/about/ d+m re-rendered, the failed /cookie/ retried (desktop fails, mobile skipped)');
  assert.equal(b2.pages, 3);
  const zip2 = path.join(root, b2.build + '.zip');
  assert.ok(await fs.stat(zip2));

  if (!process.env.PHP || !process.env.PLUGIN) { t.diagnostic('PHP interop skipped (set PHP and PLUGIN)'); return; }
  const header = signHeader(job, 'render');
  const out = execFileSync(process.env.PHP, [path.join(HERE, 'interop.php'), process.env.PLUGIN, zip2, b2.build, install, secret, header], { encoding: 'utf8' });
  t.diagnostic(out.trim());
  assert.match(out, /HEADER OK/);
  assert.match(out, /VERIFY OK/);
  assert.match(out, /UNPACK OK 3/);
  assert.match(out, /TAMPER REFUSED/);
  assert.match(out, /SERVE FILE OK/);
  await fs.rm(root, { recursive: true, force: true });
});
