// R39 premium components: behaviour check in real headless Chrome over CDP (Node 22, no packages).
// Usage: node check.mjs   (prints PASS/FAIL per check, writes screenshots to ./shots/)
import { spawn } from 'node:child_process';
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, '..', '..');   // the plugin root: assets/ and tests/
const SHOTS = path.join(HERE, 'shots');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
let PORT = 9300 + Math.floor(Math.random() * 500);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
fs.mkdirSync(SHOTS, { recursive: true });

// A tiny static server for the work folder.
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.jpg': 'image/jpeg', '.png': 'image/png' };
const server = http.createServer((req, res) => {
  const file = path.join(ROOT, decodeURIComponent(new URL(req.url, 'http://x').pathname));
  if (blockJs && file.endsWith('built-pages.js')) { res.writeHead(503); return res.end(); }
  if (!file.startsWith(ROOT) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) { res.writeHead(req.url === '/favicon.ico' ? 204 : 404); return res.end(); }
  res.writeHead(200, { 'content-type': types[path.extname(file)] || 'application/octet-stream', 'cache-control': 'no-store' });
  fs.createReadStream(file).pipe(res);
});
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const URL_DEMO = `http://127.0.0.1:${server.address().port}/tests/premium-components/components.html`;

const results = [], errors = [], profiles = [];
let blockJs = false; // when set, the server refuses built-pages.js (a script that failed to load)
let ws, chrome, nextId = 1;
const pending = new Map(), listeners = [];
function stop() {
  try { ws && ws.close(); } catch {}
  try { chrome && chrome.kill(); } catch {}
}
function finish(code) {
  stop();
  server.close();
  setTimeout(() => { for (const p of profiles) { try { fs.rmSync(p, { recursive: true, force: true }); } catch {} } process.exit(code); }, 800);
}
// Start headless Chrome (extra flags optional) and connect to its first page.
async function launch(extra = []) {
  PORT++;
  const profile = path.join(os.tmpdir(), `cdp-${PORT}`);
  profiles.push(profile);
  chrome = spawn(CHROME, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`, '--no-first-run', '--no-default-browser-check',
    '--disable-background-timer-throttling', '--disable-renderer-backgrounding', '--window-size=1280,900', ...extra, 'about:blank'], { stdio: 'ignore' });
  let target;
  for (let i = 0; i < 50 && !target; i++) {
    await sleep(200);
    try { target = (await (await fetch(`http://127.0.0.1:${PORT}/json/list`)).json()).find((t) => t.type === 'page'); } catch {}
  }
  if (!target) throw new Error('Chrome did not start');
  ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((r, j) => { ws.onopen = r; ws.onerror = j; });
  ws.onmessage = (m) => {
    const msg = JSON.parse(m.data);
    if (msg.id && pending.has(msg.id)) {
      const p = pending.get(msg.id); pending.delete(msg.id);
      return msg.error ? p.reject(new Error(msg.error.message)) : p.resolve(msg.result);
    }
    if (msg.method === 'Runtime.exceptionThrown') errors.push(msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text);
    if (msg.method === 'Runtime.consoleAPICalled' && (msg.params.type === 'error' || msg.params.type === 'warning')) errors.push('console.' + msg.params.type + ': ' + msg.params.args.map((a) => a.value ?? a.description).join(' '));
    if (msg.method === 'Log.entryAdded' && msg.params.entry.level === 'error') errors.push('log: ' + msg.params.entry.text + ' ' + (msg.params.entry.url || ''));
    for (const l of listeners.slice()) if (l.method === msg.method) { listeners.splice(listeners.indexOf(l), 1); l.resolve(msg.params); }
  };
  await send('Page.enable');
  await send('Runtime.enable');
  await send('Log.enable');
}
// Never hang: the whole run gets five minutes.
setTimeout(() => { console.log('FAIL  whole run timed out'); finish(1); }, 300000).unref();

function send(method, params = {}) {
  const id = nextId++;
  ws.send(JSON.stringify({ id, method, params }));
  return new Promise((resolve, reject) => {
    pending.set(id, { resolve, reject });
    setTimeout(() => { if (pending.delete(id)) reject(new Error(`timeout: ${method}`)); }, 20000);
  });
}
function once(method, ms = 20000) {
  return new Promise((resolve, reject) => {
    const l = { method, resolve };
    listeners.push(l);
    setTimeout(() => { const i = listeners.indexOf(l); if (i >= 0) { listeners.splice(i, 1); reject(new Error(`timeout waiting for ${method}`)); } }, ms);
  });
}
// Every evaluate races a 20 s timer.
async function ev(expr) {
  const r = await Promise.race([
    send('Runtime.evaluate', { expression: `(async () => { ${expr} })()`, awaitPromise: true, returnByValue: true }),
    sleep(20000).then(() => { throw new Error('evaluate timeout'); }),
  ]);
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
  return r.result.value;
}
function check(name, ok, info = '') {
  results.push({ name, ok: !!ok });
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${info ? '  (' + info + ')' : ''}`);
}
async function safe(name, fn) {
  try { await fn(); } catch (e) { check(name, false, 'error: ' + e.message); }
}
async function key(k, code, vk) {
  for (const type of ['keyDown', 'keyUp']) await send('Input.dispatchKeyEvent', { type, key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk });
}
async function load(width, height, mobile, reduced) {
  await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: mobile ? 2 : 1, mobile });
  await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: reduced ? 'reduce' : 'no-preference' }] });
  const loaded = once('Page.loadEventFired', 30000);
  await send('Page.navigate', { url: URL_DEMO });
  await loaded;
  await ev(`await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 8000); })));`);
  await sleep(600);
}
const scrollTo = (sel, offset = 0) => ev(`const el = document.querySelector(${JSON.stringify(sel)}); window.scrollTo(0, el.getBoundingClientRect().top + scrollY - ${offset}); await new Promise(r => setTimeout(r, 50)); return scrollY;`);

async function shots(tag) {
  for (const id of ['hero', 'logos', 'stats', 'work', 'compare', 'gallery', 'band', 'story', 'close']) {
    await scrollTo('#' + id, id === 'hero' ? 0 : 140);
    await ev(`window.scrollBy(0, 1); window.scrollBy(0, -1);`);
    await sleep(1300);
    const { data } = await send('Page.captureScreenshot', { format: 'jpeg', quality: 70 });
    fs.writeFileSync(path.join(SHOTS, `${id}-${tag}.jpg`), Buffer.from(data, 'base64'));
  }
}

try {
  await launch();

  // ---------- Desktop, motion allowed ----------
  await load(1280, 900, false, false);

  await safe('slideshow advances after its interval', async () => {
    const r = await ev(`const at = () => [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active'));
      const change = async () => { const a = at(); const t0 = performance.now(); while (at() === a && performance.now() - t0 < 5000) await new Promise(r => setTimeout(r, 50)); return [a, at(), performance.now()]; };
      const first = await change(); const second = await change();
      return { from: first[0], to: first[1], next: second[1], gap: Math.round(second[2] - first[2]) };`);
    check('slideshow advances after its interval', r.to === (r.from + 1) % 3 && r.next === (r.to + 1) % 3 && Math.abs(r.gap - 3000) < 400, `${r.from} -> ${r.to} -> ${r.next}, ${r.gap} ms apart (interval 3 s)`);
  });
  await safe('slideshow pause button stops it', async () => {
    const r = await ev(`const b = document.querySelector('#hero .gx-ss-ctl .gx-play'); b.click(); const at = [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active')); return { at, label: b.getAttribute('aria-label') };`);
    await sleep(7000);
    const after = await ev(`return [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active'));`);
    check('slideshow pause button stops it', r.at === after && r.label === 'Play slideshow', `index ${r.at} -> ${after}, label "${r.label}"`);
    await ev(`document.querySelector('#hero .gx-ss-ctl .gx-play').click(); document.activeElement.blur();`);
  });
  await safe('slideshow controls are on top (clickable)', async () => {
    const r = await ev(`const b = document.querySelector('#hero .gx-ss-ctl .gx-dot'); const x = b.getBoundingClientRect(); const hit = document.elementFromPoint(x.left + x.width / 2, x.top + x.height / 2); return hit === b || b.contains(hit);`);
    check('slideshow controls are on top (clickable)', r);
  });
  await safe('counter reaches its value', async () => {
    await scrollTo('#stats', 100);
    await sleep(350);
    const mid = await ev(`return document.querySelector('#stats [data-gx-count] .gx-cnt-live')?.textContent || null;`);
    await sleep(2000);
    const r = await ev(`return [...document.querySelectorAll('#stats [data-gx-count]')].map(e => e.textContent);`);
    check('counter reaches its value', JSON.stringify(r) === JSON.stringify(['1,250+', '98%', '4.9', '$15M']), `mid-count "${mid}", final ${r.join(' | ')}`);
  });

  await safe('hero exit follows the scroll', async () => {
    await ev(`window.scrollTo(0, 300);`);
    await sleep(400);
    const v = await ev(`const h = document.getElementById('hero'); return { v: parseFloat(h.style.getPropertyValue('--gx-exit')), on: h.classList.contains('gx-exiting'), op: getComputedStyle(h.querySelector('.gx-exit-c')).opacity };`);
    check('hero exit follows the scroll', v.v > 0 && v.v < 1 && v.on && Number(v.op) < 1, `--gx-exit ${v.v}, opacity ${v.op}`);
    await ev(`window.scrollTo(0, 0);`);
    await sleep(300);
  });

  await safe('marquee clone is aria-hidden', async () => {
    await scrollTo('#logos', 300);
    const r = await ev(`const c = [...document.querySelectorAll('#logos [data-gx-clone]')]; return { n: c.length, ok: c.length > 0 && c.every(x => x.getAttribute('aria-hidden') === 'true' && x.hasAttribute('inert')), orig: document.querySelectorAll('#logos [data-gx-track] > :not([data-gx-clone])').length };`);
    const t1 = await ev(`return parseFloat(getComputedStyle(document.querySelector('#logos [data-gx-track]')).translate);`);
    await sleep(500);
    const t2 = await ev(`return parseFloat(getComputedStyle(document.querySelector('#logos [data-gx-track]')).translate);`);
    check('marquee clone is aria-hidden', r.ok, `${r.orig} items, ${r.n} clones`);
    check('marquee moves', t2 !== t1 && t2 < 0, `translate ${t1} -> ${t2}`);
  });

  await safe('carousel next button scrolls the track', async () => {
    await scrollTo('#work', 100);
    await sleep(900);
    const r = await ev(`const c = document.querySelector('#work [data-gx="carousel"]'); const t = c.querySelector('[data-gx-track]'); t.scrollTo({ left: 0, behavior: 'instant' }); await new Promise(r => setTimeout(r, 200)); const a = t.scrollLeft; const prevDis = c.querySelector('.gx-prev').getAttribute('aria-disabled'); c.querySelector('.gx-next').click(); await new Promise(r => setTimeout(r, 900)); return { a, b: t.scrollLeft, prevDis, dots: c.querySelectorAll('.gx-dot').length, role: c.getAttribute('role'), rd: c.getAttribute('aria-roledescription'), slide: t.children[0].getAttribute('aria-label'), current: [...c.querySelectorAll('.gx-dot')].findIndex(d => d.getAttribute('aria-current') === 'true'), play: c.querySelector('.gx-play')?.getAttribute('aria-label') };`);
    check('carousel next button scrolls the track', r.b > r.a, `scrollLeft ${r.a} -> ${r.b}, dot ${r.current}`);
    check('carousel a11y (region, slide labels, prev disabled at start, autoplay paused after use)', r.role === 'region' && r.rd === 'carousel' && r.slide === '1 of 6' && r.prevDis === 'true' && r.play === 'Play carousel', JSON.stringify(r));
  });
  await safe('carousel arrow keys', async () => {
    const a = await ev(`const c = document.querySelector('#work [data-gx="carousel"]'); c.querySelector('.gx-next').focus(); return c.querySelector('[data-gx-track]').scrollLeft;`);
    await key('ArrowRight', 'ArrowRight', 39);
    await sleep(900);
    const b = await ev(`return document.querySelector('#work [data-gx-track]').scrollLeft;`);
    check('carousel arrow keys', b > a, `${a} -> ${b}`);
  });

  await safe('compare range changes the clip', async () => {
    await scrollTo('#compare', 100);
    const r = await ev(`const c = document.querySelector('#compare [data-gx="compare"]'); const after = c.querySelector('[data-gx-after]'); const before = getComputedStyle(after).clipPath; const range = c.querySelector('input[type=range]'); range.value = 20; range.dispatchEvent(new Event('input', { bubbles: true })); return { before, after: getComputedStyle(after).clipPath, label: range.getAttribute('aria-label'), vt: range.getAttribute('aria-valuetext') };`);
    check('compare range changes the clip', /50%/.test(r.before) && /20%/.test(r.after), `${r.before} -> ${r.after}; "${r.label}" / "${r.vt}"`);
    await ev(`const range = document.querySelector('#compare input[type=range]'); range.value = 50; range.dispatchEvent(new Event('input', { bubbles: true }));`);
  });

  await safe('lightbox opens a dialog, Esc closes it, focus returns', async () => {
    await scrollTo('#gallery', 100);
    await ev(`document.querySelector('#gallery figure img').focus();`);
    await key('Enter', 'Enter', 13);
    await ev(`const t0 = performance.now(); while (performance.now() - t0 < 8000) { const i = document.querySelector('dialog.gx-lb img'); if (i && /1200\\/1800/.test(i.src) && i.complete) break; await new Promise(r => setTimeout(r, 100)); }`);
    await sleep(400);
    const open = await ev(`const d = document.querySelector('dialog.gx-lb'); return { open: !!(d && d.open), inside: !!(d && d.contains(document.activeElement)), src: d && d.querySelector('img').getAttribute('src'), cap: d && d.querySelector('figcaption').textContent, count: d && d.querySelector('.gx-lb-count').textContent };`);
    if (!process.env.NO_LB_SHOT) {
      const { data } = await send('Page.captureScreenshot', { format: 'jpeg', quality: 70 });
      fs.writeFileSync(path.join(SHOTS, 'lightbox-1280.jpg'), Buffer.from(data, 'base64'));
    }
    await key('ArrowRight', 'ArrowRight', 39);
    const moved = await ev(`return document.querySelector('dialog.gx-lb .gx-lb-count').textContent;`);
    await key('Escape', 'Escape', 27);
    await sleep(400);
    const closed = await ev(`const d = document.querySelector('dialog.gx-lb'); return { open: d.open, back: document.activeElement === document.querySelector('#gallery figure img') };`);
    check('lightbox opens a dialog, Esc closes it, focus returns', open.open && open.inside && !closed.open && closed.back, `open ${open.open}, focus inside ${open.inside}, largest src ${/1200\/1800/.test(open.src)}, caption "${open.cap}", ${open.count} -> ${moved}, closed ${!closed.open}, focus back ${closed.back}`);
  });

  await safe('parallax moves the picture', async () => {
    await scrollTo('#band', 500);
    await sleep(200);
    const a = await ev(`return document.querySelector('[data-gx-parallax]').style.translate;`);
    await ev(`window.scrollBy(0, 300);`);
    await sleep(200);
    const b = await ev(`const i = document.querySelector('[data-gx-parallax]'); return i.style.translate + ' scale ' + i.style.scale;`);
    check('parallax moves the picture', a && a !== b.split(' scale')[0], `${a} -> ${b}`);
  });

  await safe('story frame follows the step', async () => {
    const r = await ev(`const steps = document.querySelectorAll('#story [data-gx-step]'); const s = steps[1].getBoundingClientRect(); window.scrollTo(0, s.top + scrollY + s.height / 2 - innerHeight / 2); await new Promise(r => setTimeout(r, 300)); return [...document.querySelectorAll('#story [data-gx-story-frame]')].map(f => f.classList.contains('is-active') + ':' + getComputedStyle(f).visibility);`);
    await sleep(700);
    check('story frame follows the step', r[1] === 'true:visible' && r[0].startsWith('false'), r.join(' '));
  });

  await safe('exit adds .gx-out after scrolling past', async () => {
    await scrollTo('#work', -200);
    await sleep(300);
    const out = await ev(`return { n: document.querySelectorAll('#stats .gx-out').length, total: [...document.querySelectorAll('#stats *')].filter(e => e.gxOut !== undefined).length };`);
    await scrollTo('#stats', 100);
    await sleep(300);
    const back = await ev(`return document.querySelectorAll('#stats .gx-out').length;`);
    check('exit adds .gx-out after scrolling past', out.n > 0 && back === 0, `${out.n} blocks out after scrolling past, ${back} after scrolling back`);
  });

  await shots('1280');

  // ---------- Phone width ----------
  await load(390, 844, true, false);
  await safe('phone: carousel shows one slide, controls fit', async () => {
    await scrollTo('#work', 100);
    const r = await ev(`const c = document.querySelector('#work [data-gx="carousel"]'); const t = c.querySelector('[data-gx-track]'); const bar = c.querySelector('.gx-ctl').getBoundingClientRect(); return { per: Math.round(t.clientWidth / t.children[0].getBoundingClientRect().width), barW: Math.round(bar.width), cw: c.clientWidth, overflow: document.documentElement.scrollWidth > innerWidth };`);
    check('phone: carousel shows one slide, controls fit', r.per === 1 && r.barW <= r.cw && !r.overflow, JSON.stringify(r));
  });
  await shots('390');

  // ---------- Reduced motion ----------
  await load(1280, 900, false, true);
  await safe('reduced motion: no autoplay, content visible', async () => {
    const a = await ev(`return { ss: [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active')), car: document.querySelector('#work [data-gx-track]').scrollLeft };`);
    await sleep(6500);
    const r = await ev(`
      const ss = [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active'));
      const hidden = [];
      for (const sec of document.querySelectorAll('.gx-page > section')) {
        sec.scrollIntoView(); await new Promise(r => setTimeout(r, 120));
        for (const el of sec.querySelectorAll('h1,h2,h3,p,li,span,figure:not([data-gx-slide]):not([data-gx-story-frame])')) {
          if (el.closest('[data-gx-slide]:not(.is-active),[data-gx-story-frame]:not(.is-active)')) continue;
          let n = el, op = 1; while (n && n !== document) { op *= Number(getComputedStyle(n).opacity); n = n.parentNode; if (n === document) break; }
          if (op < 0.5 && !el.closest('.nf-step')) hidden.push(el.tagName + ':' + el.textContent.trim().slice(0, 20));
        }
      }
      return { ss, car: document.querySelector('#work [data-gx-track]').scrollLeft, kb: document.querySelector('#hero [data-gx="slideshow"]').classList.contains('gx-kb'),
        play: document.querySelectorAll('.gx-play').length, clones: document.querySelectorAll('[data-gx-clone]').length, wraps: getComputedStyle(document.querySelector('#logos [data-gx-track]')).flexWrap,
        counts: [...document.querySelectorAll('[data-gx-count]')].map(e => e.textContent).join(' | '), rv: document.querySelectorAll('.gx-rv').length, out: document.querySelectorAll('.gx-out,.gx-exiting').length,
        para: document.querySelector('[data-gx-parallax]').style.translate, hidden };`);
    const ok = a.ss === 0 && r.ss === 0 && a.car === 0 && r.car === 0 && !r.kb && r.play === 0 && r.clones === 0 && r.wraps === 'wrap' && r.rv === 0 && r.out === 0 && !r.para && r.hidden.length === 0;
    check('reduced motion: no autoplay, content visible', ok, JSON.stringify(r));
  });
  await safe('reduced motion: manual controls still work', async () => {
    const r = await ev(`document.querySelectorAll('#hero .gx-ss-ctl .gx-dot')[2].click(); const c = document.querySelector('#work [data-gx="carousel"]'); c.querySelector('.gx-next').click(); await new Promise(r => setTimeout(r, 300)); return { ss: [...document.querySelectorAll('#hero [data-gx-slide]')].findIndex(s => s.classList.contains('is-active')), car: c.querySelector('[data-gx-track]').scrollLeft };`);
    check('reduced motion: manual controls still work', r.ss === 2 && r.car > 0, JSON.stringify(r));
  });

  check('no console errors', errors.length === 0, errors.slice(0, 5).join(' || '));

  // ---------- JavaScript on, but built-pages.js failed to load ----------
  blockJs = true;
  await load(1280, 900, false, false);
  blockJs = false;
  await safe('script failed to load: content still visible', async () => {
    const r = await ev(`const vis = (e) => getComputedStyle(e).visibility === 'visible' && getComputedStyle(e).opacity !== '0';
      return { ready: document.querySelectorAll('[data-gx-ready]').length, clip: getComputedStyle(document.querySelector('[data-gx-after]')).clipPath,
        frame1: vis(document.querySelector('[data-gx-story-frame]')), slide1: vis(document.querySelector('[data-gx-slide]')), mq: getComputedStyle(document.querySelector('[data-gx="marquee"]')).overflowX,
        counts: [...document.querySelectorAll('[data-gx-count]')].map(e => e.textContent).join(' | '), track: getComputedStyle(document.querySelector('#work [data-gx-track]')).overflowX };`);
    check('script failed to load: content still visible', r.ready === 0 && /50%/.test(r.clip) && r.frame1 && r.slide1 && r.mq === 'auto' && r.track === 'auto', JSON.stringify(r));
  });

  // ---------- No script at all (a browser with JavaScript turned off) ----------
  stop();
  await launch(['--blink-settings=scriptEnabled=false']);
  await load(1280, 900, false, false);
  await safe('no script: plain layouts, everything visible', async () => {
    const r = await ev(`const vis = (e) => getComputedStyle(e).visibility === 'visible' && getComputedStyle(e).opacity !== '0';
      const f = [...document.querySelectorAll('#compare figure')].map(x => Math.round(x.getBoundingClientRect().left));
      return { scripting: matchMedia('(scripting:enabled)').matches, compare: f, frames: [...document.querySelectorAll('[data-gx-story-frame]')].map(vis), slides: [...document.querySelectorAll('[data-gx-slide]')].map(vis),
        ready: document.querySelectorAll('[data-gx-ready]').length, wraps: getComputedStyle(document.querySelector('#logos [data-gx-track]')).flexWrap, track: getComputedStyle(document.querySelector('#work [data-gx-track]')).overflowX };`);
    check('no script: plain layouts, everything visible', !r.scripting && r.ready === 0 && r.compare[0] !== r.compare[1] && r.frames.every(Boolean) && r.slides.join() === 'true,false,false' && r.wraps === 'wrap' && r.track === 'auto', JSON.stringify(r));
    for (const id of ['compare', 'story']) {
      await ev(`const el = document.getElementById('${id}'); window.scrollTo(0, el.getBoundingClientRect().top + scrollY - 140);`);
      await sleep(300);
      const { data } = await send('Page.captureScreenshot', { format: 'jpeg', quality: 70 });
      fs.writeFileSync(path.join(SHOTS, `${id}-nojs-1280.jpg`), Buffer.from(data, 'base64'));
    }
  });

  const failed = results.filter((r) => !r.ok).length;
  console.log(`\n${results.length - failed}/${results.length} passed. Screenshots: ${SHOTS}`);
  finish(failed ? 1 : 0);
} catch (e) {
  console.log('FAIL  run aborted: ' + e.message);
  finish(1);
}
