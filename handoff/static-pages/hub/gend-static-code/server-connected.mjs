// Plan D connected builder API (cluster-internal only: Service without Ingress, NetworkPolicy lets only the hub's
// WordPress pods in). Runs as its own Deployment (gend-static-connected) from the same ConfigMap as the hub builder, so
// member builds never slow down gend.me's own static build or its nginx.
//
//   POST /connected/build   {install_id, job_id, site, mode, changed[], limit, exp, key}   queue (one per install; merged)
//   GET  /connected/status?install=<id>                                                    {state, job_id, error, bundle}
//   GET  /connected/bundle?install=<id>&build=<build>                                      the zip
//   POST /connected/forget  {install_id}                                                   delete that install's files
//   GET  /healthz
// Every call but /healthz needs X-GenD-Builder: <t>.<hmac(GS_CONNECTED_SECRET, "connected|t|sha256(body)")>, 5-minute window.
import crypto from 'node:crypto';
import fs from 'node:fs';
import fsp from 'node:fs/promises';
import http from 'node:http';
import path from 'node:path';
import { buildConnected } from './connected.mjs';
import { siteOrigin } from './lib/site.mjs';

const PORT = Number(process.env.PORT || 8091);
const ROOT = path.join(process.env.BM_SITE_DIR || '/site', 'connected');
const SECRET = process.env.GS_CONNECTED_SECRET || '';
const MAX_QUEUE = Number(process.env.GS_CONNECTED_MAX_QUEUE || 200);
const KEEP_DAYS = 14;

const queue = [];                 // install ids in FIFO order
const pending = new Map();        // install id -> job (queued, not started)
let active = null;                // { job, startedAt }
const logs = [];
const log = (l) => { const line = new Date().toISOString().slice(11, 19) + ' ' + l; logs.push(line); if (logs.length > 300) logs.shift(); console.log(line); };

export function verifyBuilderHeader(value, body, secret = SECRET, now = Math.floor(Date.now() / 1000)) {
  if (!secret || typeof value !== 'string' || !/^\d{10}\.[0-9a-f]{64}$/.test(value)) return false;
  const [t, sig] = value.split('.');
  if (Math.abs(now - Number(t)) > 300) return false;
  const want = crypto.createHmac('sha256', secret).update('connected|' + t + '|' + crypto.createHash('sha256').update(body).digest('hex')).digest('hex');
  return crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(want));
}

export function validJob(j) {
  if (!j || typeof j !== 'object') return 'body';
  if (typeof j.install_id !== 'string' || !/^[a-z0-9-]{8,64}$/.test(j.install_id)) return 'install_id';
  if (typeof j.job_id !== 'string' || !/^[a-z0-9]{8,40}$/.test(j.job_id)) return 'job_id';
  try { siteOrigin(String(j.site)); } catch { return 'site'; }
  if (!['full', 'incremental'].includes(j.mode)) return 'mode';
  if (!Array.isArray(j.changed) || j.changed.length > 200 || j.changed.some((p) => typeof p !== 'string' || !/^\/[^\s?#\\]*$/.test(p) || p.includes('..'))) return 'changed';
  if (!Number.isInteger(j.limit) || j.limit < 1 || j.limit > 2000) return 'limit';
  if (!Number.isInteger(j.exp) || j.exp * 1000 < Date.now() || j.exp * 1000 > Date.now() + 3 * 3600 * 1000) return 'exp';
  if (typeof j.key !== 'string' || !/^[0-9a-f]{64}$/.test(j.key)) return 'key';
  return '';
}

const dirOf = (install) => path.join(ROOT, install);
async function writeStatus(install, s) {
  await fsp.mkdir(dirOf(install), { recursive: true });
  await fsp.writeFile(path.join(dirOf(install), 'status.json.tmp'), JSON.stringify(s));
  await fsp.rename(path.join(dirOf(install), 'status.json.tmp'), path.join(dirOf(install), 'status.json'));
}
async function readStatus(install) {
  try { return JSON.parse(await fsp.readFile(path.join(dirOf(install), 'status.json'), 'utf8')); } catch { return null; }
}

function enqueue(job) {
  const q = pending.get(job.install_id);
  if (q) {
    // One pending build per install: the newest key wins, full beats incremental, changed paths are merged.
    const mode = q.mode === 'full' || job.mode === 'full' ? 'full' : 'incremental';
    pending.set(job.install_id, { ...job, mode, changed: mode === 'full' ? [] : [...new Set([...q.changed, ...job.changed])].slice(0, 200) });
    return queue.indexOf(job.install_id) + 1;
  }
  if (queue.length >= MAX_QUEUE) return -1;
  pending.set(job.install_id, job);
  queue.push(job.install_id);
  return queue.length;
}

async function work() {
  if (active || !queue.length) return;
  const install = queue.shift();
  const job = pending.get(install);
  pending.delete(install);
  if (!job) return setImmediate(work);
  active = { job, startedAt: Date.now() };
  await writeStatus(install, { state: 'building', job_id: job.job_id, at: Date.now(), bundle: (await readStatus(install))?.bundle || null });
  try {
    const b = await buildConnected(job, { root: dirOf(install), log });
    await writeStatus(install, { state: 'done', job_id: job.job_id, at: Date.now(), bundle: b });
  } catch (e) {
    const error = String(e.message || e).slice(0, 300);
    log(install + ' FAILED: ' + error);
    const prev = await readStatus(install);
    await writeStatus(install, { state: 'failed', job_id: job.job_id, at: Date.now(), error, bundle: prev?.bundle || null });
  } finally {
    active = null;
    setImmediate(work);
  }
}

async function prune() {
  try {
    for (const d of await fsp.readdir(ROOT)) {
      const st = await fsp.stat(path.join(ROOT, d)).catch(() => null);
      if (st && Date.now() - st.mtimeMs > KEEP_DAYS * 86400000 && !pending.has(d) && active?.job.install_id !== d) await fsp.rm(path.join(ROOT, d), { recursive: true, force: true });
    }
  } catch {}
}

const server = http.createServer((req, res) => {
  const send = (code, body) => { res.writeHead(code, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }); res.end(JSON.stringify(body)); };
  const u = new URL(req.url, 'http://x');
  if (u.pathname === '/healthz') return send(200, { ok: true, active: !!active, queued: queue.length });
  let body = '';
  req.on('data', (c) => { body += c; if (body.length > 65536) req.destroy(); });
  req.on('end', async () => {
    if (!verifyBuilderHeader(req.headers['x-gend-builder'], body)) return send(401, { error: 'unauthorized' });
    const install = u.searchParams.get('install') || '';
    if (req.method === 'POST' && u.pathname === '/connected/build') {
      let j; try { j = JSON.parse(body); } catch { return send(400, { error: 'json' }); }
      const bad = validJob(j);
      if (bad) return send(400, { error: 'invalid ' + bad });
      const job = { install_id: j.install_id, job_id: j.job_id, site: j.site, mode: j.mode, changed: j.changed, limit: j.limit, exp: j.exp, key: j.key };
      const position = enqueue(job);
      if (position < 0) return send(503, { error: 'queue full' });
      const prev = await readStatus(job.install_id);
      await writeStatus(job.install_id, { state: 'queued', job_id: job.job_id, at: Date.now(), bundle: prev?.bundle || null });
      setImmediate(work);
      return send(202, { accepted: true, position });
    }
    if (!/^[a-z0-9-]{8,64}$/.test(install) && u.pathname !== '/connected/forget' && u.pathname !== '/connected/log') return send(400, { error: 'install' });
    if (req.method === 'GET' && u.pathname === '/connected/status') {
      const s = (await readStatus(install)) || { state: 'idle' };
      if (s.state === 'queued' && !pending.has(install)) s.state = 'idle';           // lost by a restart
      if (s.state === 'building' && active?.job.install_id !== install) s.state = 'idle';
      return send(200, s);
    }
    if (req.method === 'GET' && u.pathname === '/connected/bundle') {
      const build = u.searchParams.get('build') || '';
      if (!/^[0-9]{8}T[0-9]{6}-[a-z0-9]{4,12}$/.test(build)) return send(400, { error: 'build' });
      const file = path.join(dirOf(install), build + '.zip');
      const st = await fsp.stat(file).catch(() => null);
      if (!st) return send(404, { error: 'not found' });
      res.writeHead(200, { 'Content-Type': 'application/zip', 'Content-Length': st.size, 'Cache-Control': 'no-store' });
      return fs.createReadStream(file).pipe(res);
    }
    if (req.method === 'POST' && u.pathname === '/connected/forget') {
      let j; try { j = JSON.parse(body); } catch { return send(400, { error: 'json' }); }
      if (typeof j.install_id !== 'string' || !/^[a-z0-9-]{8,64}$/.test(j.install_id)) return send(400, { error: 'install' });
      pending.delete(j.install_id);
      const i = queue.indexOf(j.install_id); if (i >= 0) queue.splice(i, 1);
      if (active?.job.install_id !== j.install_id) await fsp.rm(dirOf(j.install_id), { recursive: true, force: true });
      return send(200, { ok: true });
    }
    if (req.method === 'GET' && u.pathname === '/connected/log') return send(200, { active: active ? { install: active.job.install_id, since: active.startedAt } : null, queued: queue.length, log: logs.slice(-60) });
    send(404, { error: 'not found' });
  });
});

if (process.argv[1]?.endsWith('server-connected.mjs')) {
  if (!SECRET) { console.error('GS_CONNECTED_SECRET is not set'); process.exit(1); }
  fs.mkdirSync(ROOT, { recursive: true });
  server.listen(PORT, () => log('connected builder listening on ' + PORT));
  setInterval(prune, 6 * 3600 * 1000);
}
