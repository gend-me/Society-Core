// Plan D: talking to a member's own WordPress site from inside the cluster, safely.
//
// The builder runs next to gend.me's own services, so every request to a member site is treated as hostile input:
//  - only the site's own origin (scheme, host, port 80/443) given by the hub job, which took it from the install
//    record proved at connect; never a URL from a page, a redirect or a manifest;
//  - DNS is resolved HERE, every address is checked against private / loopback / link-local / CGNAT / multicast /
//    metadata ranges, and the socket connects to the checked address (no DNS-rebinding window);
//  - redirects are NOT followed (a 3xx is a failed page), bodies are capped, every request has a timeout;
//  - the per-job key signs X-GenD-Static (the member site's plugin verifies it); the site secret never comes here.
// The Kubernetes NetworkPolicy of the connected builder also blocks cluster ranges (defence in depth).
import crypto from 'node:crypto';
import dns from 'node:dns/promises';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';

export const UA = {
  d: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 GenDStatic/1 (+https://gend.me/)',
  m: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36 GenDStatic/1 (+https://gend.me/)',
};
const MAX_HTML = 4 * 1024 * 1024;
const MAX_CSS = 3 * 1024 * 1024;
const MAX_JSON = 2 * 1024 * 1024;
const ALLOWED_COOKIES = /^(bm_first_post|bm_funnel_sid)=/i;

const V4_BLOCK = [
  ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16], ['172.16.0.0', 12],
  ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.88.99.0', 24], ['192.168.0.0', 16], ['198.18.0.0', 15], ['198.51.100.0', 24],
  ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
];
const v4int = (ip) => ip.split('.').reduce((a, o) => (a << 8) + Number(o), 0) >>> 0;

/** Is this address public (routable on the internet)? */
export function isPublicAddress(ip) {
  if (net.isIPv4(ip)) {
    const n = v4int(ip);
    return !V4_BLOCK.some(([base, bits]) => ((n ^ v4int(base)) >>> (32 - bits)) === 0);
  }
  if (net.isIPv6(ip)) {
    const l = ip.toLowerCase();
    const mapped = l.match(/^::ffff:(\d+\.\d+\.\d+\.\d+)$/);
    if (mapped) return isPublicAddress(mapped[1]);
    if (l === '::' || l === '::1') return false;
    if (/^f[cd]/.test(l)) return false;              // fc00::/7 unique local
    if (/^fe[89ab]/.test(l)) return false;           // fe80::/10 link local
    if (/^ff/.test(l)) return false;                 // multicast
    if (/^64:ff9b:/.test(l)) return false;           // NAT64 (could reach v4 private)
    if (/^2001:0?db8:/.test(l)) return false;        // documentation
    return true;
  }
  return false;
}

/** The job's origin, checked: http(s), no credentials, port 80/443 (or the scheme default). */
export function siteOrigin(site) {
  const u = new URL(site);
  if (!['http:', 'https:'].includes(u.protocol) || u.username || u.password) throw new Error('site URL not allowed');
  if (u.port && !['80', '443'].includes(u.port)) throw new Error('site port not allowed');
  if (net.isIP(u.hostname.replace(/^\[|\]$/g, ''))) throw new Error('site must be a host name');
  return u;
}

async function resolvePublic(host) {
  const addrs = await dns.lookup(host, { all: true, verbatim: true });
  if (!addrs.length) throw new Error('no address for ' + host);
  for (const a of addrs) if (!isPublicAddress(a.address)) throw new Error(host + ' resolves to a non-public address');
  return addrs[0];
}

/** X-GenD-Static header value for one request: v1.<job>.<exp>.<t>.<hmac(jobKey, purpose|t)>. */
export function signHeader(job, purpose, now = Math.floor(Date.now() / 1000)) {
  const t = String(now);
  return 'v1.' + job.job_id + '.' + job.exp + '.' + t + '.' + crypto.createHmac('sha256', job.key).update(purpose + '|' + t).digest('hex');
}

/**
 * GET one URL on the job's site. Resolves and pins a public address, no redirects, capped body.
 * @returns {Promise<{status:number, headers:object, body:string}>}
 */
export async function siteGet(job, url, { purpose = 'render', variant = 'd', accept = 'text/html,*/*', max = MAX_HTML, timeout = 60000, signed = true } = {}) {
  const origin = siteOrigin(job.site);
  const u = new URL(url, origin);
  if (u.origin !== origin.origin) throw new Error('refused off-site URL ' + u.origin);
  const addr = await resolvePublic(u.hostname);
  const mod = u.protocol === 'https:' ? https : http;
  const headers = {
    'User-Agent': UA[variant] || UA.d, Accept: accept, 'Accept-Encoding': 'identity', 'Cache-Control': 'no-cache', Pragma: 'no-cache',
  };
  if (signed) {
    headers['X-GenD-Static'] = signHeader(job, purpose);
    headers['X-BM-Static'] = 'connected';   // blog-manager's page cache skips any request carrying this header
  }
  return new Promise((resolve, reject) => {
    const req = mod.request(u, {
      method: 'GET', headers, timeout,
      lookup: (_h, _o, cb) => cb(null, addr.address, addr.family),   // connect to the address we checked
      servername: u.hostname,
    }, (res) => {
      const chunks = []; let size = 0;
      res.on('data', (c) => { size += c.length; if (size > max) { req.destroy(new Error('response too large: ' + u.pathname)); return; } chunks.push(c); });
      res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks).toString('utf8') }));
      res.on('error', reject);
    });
    req.on('timeout', () => req.destroy(new Error('timeout after ' + timeout + ' ms: ' + u.pathname)));
    req.on('error', reject);
    req.end();
  });
}

/** The site's signed manifest: { pages: [ {path, id, modified} ] }. Tries /wp-json/ then the ?rest_route= form. */
export async function siteManifest(job, limit) {
  siteOrigin(job.site);
  const base = job.site.replace(/\/+$/, '');
  let last = '';
  for (const url of [base + '/wp-json/gs/v1/static/manifest?limit=' + limit, base + '/?rest_route=/gs/v1/static/manifest&limit=' + limit]) {
    const r = await siteGet(job, url, { purpose: 'manifest', accept: 'application/json', max: MAX_JSON, timeout: 30000 });
    if (r.status === 200) {
      let j; try { j = JSON.parse(r.body); } catch { throw new Error('manifest is not JSON'); }
      if (!j || j.v !== 1 || j.install_id !== job.install_id || !Array.isArray(j.pages)) throw new Error('manifest does not belong to this install');
      const pages = [];
      for (const p of j.pages.slice(0, limit)) {
        if (!p || typeof p.path !== 'string' || !/^\/[^\s?#\\]*$/.test(p.path) || p.path.includes('..') || p.path.includes('//') || p.path.length > 1024) continue;
        pages.push({ path: p.path, modified: Number(p.modified) || 0 });
      }
      return pages;
    }
    last = 'manifest HTTP ' + r.status;
  }
  throw new Error(last);
}

/** Guest render of one path (desktop or mobile) through the site's static-render mode. */
export async function renderSitePage(job, path, variant) {
  const r = await siteGet(job, job.site.replace(/\/+$/, '') + path, { purpose: 'render', variant });
  if (r.status !== 200) throw new Error('HTTP ' + r.status + (r.headers.location ? ' (redirects: stays dynamic)' : ''));
  const ct = String(r.headers['content-type'] || '');
  if (!/text\/html/i.test(ct)) throw new Error('not HTML (' + ct.slice(0, 40) + ')');
  const cookies = [].concat(r.headers['set-cookie'] || []);
  const bad = cookies.find((c) => !ALLOWED_COOKIES.test(c));
  if (bad) throw new Error('sets a cookie (' + bad.split('=')[0].slice(0, 40) + '): not safe to serve statically');
  if (/\bprivate\b|\bno-store\b/i.test(String(r.headers['cache-control'] || '')) && !r.headers['x-gend-static-render']) {
    throw new Error('the page says it must not be cached');
  }
  if (!/<\/html>/i.test(r.body)) throw new Error('incomplete document');
  if (/<\?php|<\?=/i.test(r.body)) throw new Error('contains PHP tags');
  return r.body;
}

/** CSS of the site itself (cross-origin stylesheets are left as links by the transform). */
export function cssFetcher(job) {
  return async (url) => {
    const r = await siteGet(job, url, { accept: 'text/css,*/*', max: MAX_CSS, timeout: 30000, signed: false });
    if (r.status !== 200) throw new Error('GET ' + url + ' HTTP ' + r.status);
    return r.body;
  };
}
