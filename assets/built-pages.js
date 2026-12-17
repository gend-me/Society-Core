/* Built pages: glass cards lean toward the pointer and a light follows it. The page is complete without this. */
(function () {
  // Whoever can edit this page can fill its image spots from the chat. Visitors never get these buttons.
  var edit = window.GEND_UC_SPOTS;
  function controls(detail, noteText) {
    var send = function (extra) { window.dispatchEvent(new CustomEvent('gend-uc-image', { detail: Object.assign({}, detail, extra) })); };
    var tools = document.createElement('div');
    tools.className = 'gs-slot-tools';
    if (noteText) {
      var note = document.createElement('small');
      note.textContent = noteText;
      tools.appendChild(note);
    }
    var row = document.createElement('div');
    [['Create image', 'image'], ['Create video', 'video']].forEach(function (pair) {
      var create = document.createElement('button');
      create.type = 'button';
      create.textContent = pair[0];
      create.addEventListener('click', function () { send({ kind: pair[1] }); });
      row.appendChild(create);
    });
    var upload = document.createElement('label');
    upload.textContent = 'Upload';
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/png,image/jpeg,image/webp,video/mp4,video/webm';
    input.hidden = true;
    input.addEventListener('change', function () { if (input.files[0]) send({ file: input.files[0] }); });
    upload.appendChild(input);
    row.appendChild(upload);
    tools.appendChild(row);
    return tools;
  }
  (edit ? document.querySelectorAll('.gs-image-slot[data-slot]') : []).forEach(function (spot) {
    var idea = spot.dataset.idea || '';
    spot.removeAttribute('aria-hidden');
    spot.appendChild(controls({ group: edit.group, page: edit.page, slot: Number(spot.dataset.slot), idea: idea }, idea));
  });
  // Dark sections can carry an image or film behind them.
  (edit ? document.querySelectorAll('.gs-page section.gs-sec-hero,.gs-page section.gs-sec-band') : []).forEach(function (section) {
    var heading = section.querySelector('h1,h2');
    if (!heading) return;
    var detail = { group: edit.group, page: edit.page, section: heading.textContent, idea: heading.textContent };
    var tools = controls(detail, '');
    tools.classList.add('gs-slot-tools--section');
    var scene = document.createElement('button');
    scene.type = 'button';
    scene.textContent = 'Scroll scene';
    scene.addEventListener('click', function () { window.dispatchEvent(new CustomEvent('gend-uc-image', { detail: Object.assign({}, detail, { kind: 'scene' }) })); });
    tools.firstChild.appendChild(scene);
    section.appendChild(tools);
  });
  // A sub-site admin's content can't keep playsinline, and phones need it to play a page's film.
  document.querySelectorAll('.gs-page video[autoplay]').forEach(function (film) {
    film.playsInline = true;
    film.muted = true;
    if (film.play) film.play().catch(function () {});
  });
  // Design DNA: only what CSS can't do. A moving strip for logos (motion "lively") and for quotes with the marquee
  // variant, with a pause button; figures that count up (motion "lively"). Nothing moves for anyone who asked for less.
  var dna = document.body.classList;
  var still = dna.contains('gs-dna-motion-none') || window.matchMedia('(prefers-reduced-motion:reduce)').matches;
  function lists(selector) {
    var found = [];
    document.querySelectorAll(selector).forEach(function (item) {
      if (found.indexOf(item.parentElement) < 0) found.push(item.parentElement);
    });
    return found;
  }
  function marquee(list) {
    if (list.closest('.gs-marquee') || list.children.length < 2) return;
    var wrap = document.createElement('div');
    wrap.className = 'gs-marquee';
    list.parentNode.insertBefore(wrap, list);
    wrap.appendChild(list);
    Array.prototype.slice.call(list.children).forEach(function (item) {
      var copy = item.cloneNode(true);
      copy.setAttribute('aria-hidden', 'true');
      copy.setAttribute('inert', '');
      copy.removeAttribute('id');
      copy.querySelectorAll('[id]').forEach(function (el) { el.removeAttribute('id'); });
      list.appendChild(copy);
    });
    list.classList.add('gs-marquee-track');
    list.style.setProperty('--gs-marquee-time', Math.max(20, list.children.length * 3) + 's');
    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'gs-marquee-toggle';
    toggle.textContent = 'Pause';
    toggle.addEventListener('click', function () {
      var paused = wrap.classList.toggle('is-paused');
      toggle.textContent = paused ? 'Play' : 'Pause';
    });
    wrap.parentNode.insertBefore(toggle, wrap.nextSibling);
  }
  if (!still) {
    lists('.gs-sec-quotes.gs-v-marquee .gs-quote').forEach(marquee);
    if (dna.contains('gs-dna-motion-lively')) lists('.gs-sec-logos .gs-logo').forEach(function (list) { if (list.children.length >= 4) marquee(list); });
  }
  if (!still && dna.contains('gs-dna-motion-lively') && 'IntersectionObserver' in window) {
    var counting = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        counting.unobserve(entry.target);
        var el = entry.target;
        var text = el.textContent;
        var m = text.match(/^(\D*?)(\d[\d,]*(?:\.\d+)?)(.*)$/);
        if (!m) return;
        var target = parseFloat(m[2].replace(/,/g, ''));
        // A year or a plain small number reads better as it is.
        if (!isFinite(target) || target < 10 || (!m[1] && !m[3] && /^(19|20)\d\d$/.test(m[2]))) return;
        var places = (m[2].split('.')[1] || '').length;
        var grouped = m[2].indexOf(',') >= 0;
        var start = null;
        function frame(now) {
          if (start === null) start = now;
          var t = Math.min(1, (now - start) / 1400);
          var value = target * (1 - Math.pow(1 - t, 3));
          var shown = grouped ? value.toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places }) : value.toFixed(places);
          el.textContent = t < 1 ? m[1] + shown + m[3] : text;
          if (t < 1) window.requestAnimationFrame(frame);
        }
        window.requestAnimationFrame(frame);
        // A tab in the background gets no frames: the real figure is back in any case.
        window.setTimeout(function () { el.textContent = text; }, 1800);
      });
    }, { threshold: 0.6 });
    document.querySelectorAll('.gs-page .gs-stat-num').forEach(function (el) { counting.observe(el); });
  }
  if (dna.contains('gs-dna-motion-none')) return;
  if (!window.matchMedia('(hover:hover) and (pointer:fine) and (prefers-reduced-motion:no-preference)').matches) return;
  var limit = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--wp--custom--gs--tilt'));
  if (isNaN(limit)) limit = 7;
  document.addEventListener('pointermove', function (e) {
    var card = e.target.closest ? e.target.closest('.gs-page-cards li') : null;
    if (!card) return;
    var box = card.getBoundingClientRect();
    var x = (e.clientX - box.left) / box.width;
    var y = (e.clientY - box.top) / box.height;
    card.style.setProperty('--gs-mx', Math.round(x * 100) + '%');
    card.style.setProperty('--gs-my', Math.round(y * 100) + '%');
    card.style.setProperty('--gs-ry', ((x - 0.5) * limit * 2).toFixed(2) + 'deg');
    card.style.setProperty('--gs-rx', ((0.5 - y) * limit * 2).toFixed(2) + 'deg');
  }, { passive: true });
  document.addEventListener('pointerout', function (e) {
    var card = e.target.closest ? e.target.closest('.gs-page-cards li') : null;
    if (!card || (e.relatedTarget && card.contains(e.relatedTarget))) return;
    card.style.removeProperty('--gs-ry');
    card.style.removeProperty('--gs-rx');
  }, { passive: true });
})();

/* 2026-12-12 (owner): designed pages (.gx-page) get the motion every art direction asks for, without each build having
   to write it: headings, text, cards, pictures and buttons rise in one after another as they scroll in, and pictures in
   a clipping frame settle from a slight zoom. Only with JavaScript, only for visitors who haven't asked for less
   motion, never on a page whose style guide turned motion off; without it every element is simply there. */
(function () {
  var pages = document.querySelectorAll('.gx-page');
  if (!pages.length || document.body.classList.contains('gs-dna-motion-none')) return;
  if (!('IntersectionObserver' in window) || !window.matchMedia('(prefers-reduced-motion:no-preference)').matches) return;
  // What counts as one block: a heading, a paragraph, a picture, a button row, or anything named as a card, item,
  // tile, stat, step, panel, quote or note. A block inside a block moves with it.
  var unit = /(^|[\s-])(card|item|tile|stat|step|panel|quote|note|actions|cta|btn|figure|media|visual|bar|list)(s|[\s-]|$)/i;
  var tags = { H1: 1, H2: 1, H3: 1, H4: 1, P: 1, FIGURE: 1, UL: 1, OL: 1, DL: 1, BLOCKQUOTE: 1, HR: 1 };
  var skip = '.gsb-live,[data-gsb-in],[data-gsb-scroll],[data-gsb-pin],[class*="marquee"],[aria-hidden="true"],' +
    // R39: slides, stacked pictures and story frames show or hide by their component, never by this layer.
    '[data-gx-track] > *,[data-gx="slideshow"] > *,[data-gx="compare"] > *,[data-gx-story-frame]';
  var cleanup = function (el) {
    el.classList.remove('gx-rv', 'gx-rv-in');
    el.style.removeProperty('--gx-rv-d');
  };
  var seen = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting) return;
      seen.unobserve(entry.target);
      var el = entry.target;
      el.classList.add('gx-rv-in');
      // Once in, the element is plain again, so its own hover and transitions work as designed.
      var delay = parseFloat(el.style.getPropertyValue('--gx-rv-d')) || 0;
      window.setTimeout(function () { cleanup(el); }, delay * 1000 + 900);
    });
  }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
  pages.forEach(function (page) {
    page.querySelectorAll(':scope > section').forEach(function (section) {
      var picked = [];
      var walk = function (node) {
        Array.prototype.forEach.call(node.children, function (el) {
          if (picked.length >= 80 || el.matches(skip) || el.tagName === 'STYLE' || el.tagName === 'SCRIPT') return;
          var pos = getComputedStyle(el).position;
          if (pos === 'sticky' || pos === 'fixed') return;
          if (pos === 'absolute') { if (el.tagName === 'FIGURE') walk(el); return; }
          if (tags[el.tagName] || unit.test(el.className && el.className.baseVal === undefined ? el.className : '')) {
            if (el.tagName === 'UL' || el.tagName === 'OL') {
              // A list of several items enters item by item; a short one as a whole.
              if (el.children.length >= 3 && el.children.length <= 12) { Array.prototype.forEach.call(el.children, function (li) { picked.push(li); }); return; }
            }
            picked.push(el);
            return;
          }
          walk(el);
        });
      };
      walk(section);
      // One after another within the same parent (80 ms apart, at most 6 steps), so a row of cards sweeps in.
      var count = new Map();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      picked.forEach(function (el) {
        // What is already on screen when the page opens stays as it is: hiding it now would make it flash
        // (the opening section plays its own entrance on load).
        var box = el.getBoundingClientRect();
        if (box.top < vh && box.bottom > 0) return;
        var n = count.get(el.parentElement) || 0;
        count.set(el.parentElement, n + 1);
        el.style.setProperty('--gx-rv-d', (Math.min(n, 5) * 0.08).toFixed(2) + 's');
        el.classList.add('gx-rv');
        if (el.tagName === 'FIGURE' || el.querySelector(':scope > img')) {
          var o = getComputedStyle(el).overflow;
          if (o === 'hidden' || o === 'clip') el.classList.add('gx-rv-zoom');
        }
        seen.observe(el);
      });
    });
    // Pictures in a frame that clips zoom gently on hover; frames that don't clip keep still.
    page.querySelectorAll('figure,[class*="media"],[class*="visual"]').forEach(function (frame) {
      if (!frame.querySelector(':scope > img')) return;
      var o = getComputedStyle(frame).overflow;
      if (o === 'hidden' || o === 'clip') frame.classList.add('gx-zoom');
    });
  });
  // Printing shows everything.
  window.addEventListener('beforeprint', function () { document.querySelectorAll('.gx-rv').forEach(cleanup); });
})();

/* R39 2026-12-15 (owner): premium components for designed pages (.gx-page). The section designer writes plain markup
   with data-gx attributes (work/test/README.md lists them) and this brings it to life: carousel, hero slideshow,
   marquee, before/after, lightbox gallery, counters, parallax, scroll story and exit animations. Every page is
   complete without it. Nothing moves by itself for visitors who asked for less motion or on a page whose style guide
   turned motion off (gs-dna-motion-none); buttons, keys and swipes keep working for everyone. */
(function () {
  var reduce = window.matchMedia('(prefers-reduced-motion:reduce)');
  var hasIO = 'IntersectionObserver' in window;
  function still() { return reduce.matches || document.body.classList.contains('gs-dna-motion-none'); }
  function make(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function kids(node, sel) { return Array.prototype.filter.call(node.children, function (c) { return !sel || c.matches(sel); }); }
  var paths = { prev: 'M15 5l-7 7 7 7', next: 'M9 5l7 7-7 7', pause: 'M9 5v14M15 5v14', play: 'M8 5l11 7-11 7z', close: 'M6 6l12 12M18 6L6 18' };
  function icon(name) { return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' + paths[name] + '"/></svg>'; }
  function button(cls, label, name) {
    var b = make('button', 'gx-btn ' + cls);
    b.type = 'button';
    b.setAttribute('aria-label', label);
    if (name) b.innerHTML = icon(name);
    return b;
  }
  // A labelled wrapper needs a role for its label to count.
  function label(node, role, roledesc, fallback) {
    if (!node.getAttribute('role')) node.setAttribute('role', role);
    if (roledesc) node.setAttribute('aria-roledescription', roledesc);
    if (fallback && !node.hasAttribute('aria-label') && !node.hasAttribute('aria-labelledby')) node.setAttribute('aria-label', fallback);
  }
  function slideRoles(slides) {
    slides.forEach(function (s, i) {
      s.setAttribute('role', 'group');
      s.setAttribute('aria-roledescription', 'slide');
      if (!s.hasAttribute('aria-label')) s.setAttribute('aria-label', (i + 1) + ' of ' + slides.length);
    });
  }
  function dotButtons(box, count, go) {
    box.textContent = '';
    for (var i = 0; i < count; i++) {
      var d = button('gx-dot', 'Show slide ' + (i + 1));
      d.addEventListener('click', go.bind(null, i));
      box.appendChild(d);
    }
  }
  function markDots(box, at) {
    Array.prototype.forEach.call(box.children, function (d, i) {
      if (i === at) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current');
    });
  }

  // An autoplay clock. It waits while the pointer or focus is on the component, while the tab is hidden or the
  // component is off screen, and for good once the visitor uses the controls (until they press Play again).
  function autoplay(areas, seconds, advance, toggle, what) {
    var stopped = false, seen = true, timer = 0;
    function held() { return areas.some(function (a) { return a.gxHover || a.gxFocus; }); }
    function arm() { window.clearTimeout(timer); timer = window.setTimeout(tick, seconds * 1000); }
    function tick() { if (!stopped && seen && !held() && !document.hidden) advance(); arm(); }
    function paint() {
      toggle.setAttribute('aria-label', (stopped ? 'Play ' : 'Pause ') + what);
      toggle.innerHTML = icon(stopped ? 'play' : 'pause');
    }
    toggle.addEventListener('click', function () { stopped = !stopped; paint(); arm(); });
    areas.forEach(function (a) {
      a.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') a.gxHover = true; });
      a.addEventListener('pointerleave', function () { a.gxHover = false; });
      // Focus on the Play button itself doesn't hold the clock, or pressing Play would do nothing.
      a.addEventListener('focusin', function (e) { a.gxFocus = e.target !== toggle; });
      a.addEventListener('focusout', function (e) { if (!a.contains(e.relatedTarget)) a.gxFocus = false; });
    });
    if (hasIO) new IntersectionObserver(function (en) { seen = en[en.length - 1].isIntersecting; }).observe(areas[0]);
    paint();
    arm();
    return function () { if (!stopped) { stopped = true; paint(); } };
  }

  // One rAF-throttled scroll listener for everything that follows the scroll (parallax, hero exit). Each "mover"
  // runs only while its box is near the viewport.
  var movers = [], queued = false, nearIO = null;
  function runMovers() {
    queued = false;
    var vh = window.innerHeight;
    movers = movers.filter(function (m) { return m.box.isConnected; });
    movers.forEach(function (m) { if (m.near) m.run(vh); });
  }
  function queue() { if (!queued) { queued = true; window.requestAnimationFrame(runMovers); } }
  function addMover(box, run, size) {
    if (!nearIO) {
      nearIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { e.target.gxMovers.forEach(function (m) { m.near = e.isIntersecting; }); });
        queue();
      }, { rootMargin: '25% 0px' });
      window.addEventListener('scroll', queue, { passive: true });
      window.addEventListener('resize', function () { movers.forEach(function (m) { if (m.size) m.size(); }); queue(); }, { passive: true });
    }
    var m = { box: box, run: run, size: size, near: false };
    if (size) size();
    movers.push(m);
    (box.gxMovers = box.gxMovers || []).push(m);
    nearIO.observe(box);
  }

  // 1. Carousel: a scroll-snap row (CSS) plus prev/next, dots (or "3 / 9"), arrow keys and optional autoplay.
  function carousel(root) {
    var track = root.querySelector('[data-gx-track]');
    var slides = track ? kids(track) : [];
    if (slides.length < 2) return false;
    var n = slides.length, loop = root.hasAttribute('data-gx-loop'), at = 0, step = 1, count = 0, dotted = null, used = null;
    label(root, 'region', 'carousel', 'Carousel');
    if (/^(UL|OL)$/.test(track.tagName)) track.setAttribute('role', 'presentation');
    slideRoles(slides);
    var prev = root.querySelector('[data-gx-prev]'), next = root.querySelector('[data-gx-next]');
    var bar = make('div', 'gx-ctl'), dots = make('div', 'gx-dots');
    if (!prev) { prev = button('gx-prev', 'Previous slide', 'prev'); bar.appendChild(prev); }
    bar.appendChild(dots);
    if (!next) { next = button('gx-next', 'Next slide', 'next'); bar.appendChild(next); }
    root.appendChild(bar);
    function go(i, byVisitor) {
      if (byVisitor && used) used();
      if (i < 0) i = loop || !byVisitor ? count - 1 : 0;
      if (i >= count) i = loop || !byVisitor ? 0 : count - 1;
      track.scrollTo({ left: i * step, behavior: still() ? 'auto' : 'smooth' });
    }
    function sync() {
      at = Math.max(0, Math.min(count - 1, Math.round(track.scrollLeft / step)));
      if (dotted) markDots(dots, at); else dots.textContent = (at + 1) + ' / ' + count;
      prev.setAttribute('aria-disabled', !loop && at === 0 ? 'true' : 'false');
      next.setAttribute('aria-disabled', !loop && at >= count - 1 ? 'true' : 'false');
    }
    function measure() {
      step = slides[1].offsetLeft - slides[0].offsetLeft || track.clientWidth || 1;
      var per = Math.max(1, Math.round((track.clientWidth + step - slides[0].offsetWidth) / step));
      var c = Math.max(1, n - per + 1);
      // Dots while they fit beside the arrows (44 px each), otherwise "3 / 9".
      var fit = c * 44 + 120 <= root.clientWidth;
      if (c !== count || fit !== dotted) {
        count = c;
        dotted = fit;
        if (fit) dotButtons(dots, c, function (i) { go(i, true); }); else dots.textContent = '';
        dots.className = fit ? 'gx-dots' : 'gx-dots gx-of';
        dots.setAttribute('aria-live', fit ? 'off' : 'polite');
      }
      // Everything fits: nothing to move, but the bar keeps its space so nothing below jumps.
      bar.classList.toggle('gx-idle', count < 2);
      sync();
    }
    prev.addEventListener('click', function () { go(at - 1, true); });
    next.addEventListener('click', function () { go(at + 1, true); });
    var q = false;
    track.addEventListener('scroll', function () {
      if (q) return;
      q = true;
      window.requestAnimationFrame(function () { q = false; sync(); });
    }, { passive: true });
    track.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse' && used) used(); }, { passive: true });
    root.addEventListener('keydown', function (e) {
      if (/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || e.target.isContentEditable) return;
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        go(at + (e.key === 'ArrowRight' ? 1 : -1), true);
      }
    });
    if ('ResizeObserver' in window) new ResizeObserver(measure).observe(track); else window.addEventListener('resize', measure);
    measure();
    var secs = parseFloat(root.getAttribute('data-gx-autoplay'));
    if (secs > 0 && !still()) {
      var toggle = button('gx-play', '', 'pause');
      bar.appendChild(toggle);
      used = autoplay([root], Math.max(2, secs), function () { go(at + 1, false); }, toggle, 'carousel');
    }
  }

  // 2. Slideshow: stacked slides crossfade (CSS); dots, a pause button and an optional Ken Burns zoom.
  function slideshow(root) {
    var slides = kids(root, '[data-gx-slide]');
    if (slides.length < 2) return false;
    var n = slides.length, at = -1, secs = Math.max(2, parseFloat(root.getAttribute('data-gx-interval')) || 6), used = null, tidy = 0;
    label(root, 'region', 'carousel', 'Slideshow');
    slideRoles(slides);
    // The reveal layer's hover zoom would fight the Ken Burns zoom.
    slides.forEach(function (s) { s.classList.remove('gx-zoom'); });
    root.style.setProperty('--gx-ss-t', secs + 's');
    if (root.hasAttribute('data-gx-kenburns') && !still()) root.classList.add('gx-kb');
    var bar = make('div', 'gx-ctl gx-ss-ctl'), dots = make('div', 'gx-dots');
    bar.appendChild(dots);
    function show(i) {
      i = (i + n) % n;
      if (i === at) return;
      slides.forEach(function (s, k) {
        // The slide that was showing stays underneath until the new one has faded in.
        s.classList.toggle('is-prev', k === at);
        s.classList.toggle('is-active', k === i);
        if (k === i) s.removeAttribute('aria-hidden'); else s.setAttribute('aria-hidden', 'true');
      });
      at = i;
      markDots(dots, i);
      window.clearTimeout(tidy);
      tidy = window.setTimeout(function () { slides.forEach(function (s) { s.classList.remove('is-prev'); }); }, 1300);
    }
    dotButtons(dots, n, function (i) { if (used) used(); show(i); });
    // A background layer (absolutely placed) puts its controls in its section so the hero's text can't cover them.
    var host = getComputedStyle(root).position === 'absolute' && root.offsetParent === root.parentElement ? root.parentElement : root;
    host.appendChild(bar);
    show(0);
    if (!still()) {
      var toggle = button('gx-play', '', 'pause');
      bar.appendChild(toggle);
      used = autoplay([root, bar], secs, function () { show(at + 1); }, toggle, 'slideshow');
    }
  }

  // 3. Marquee: the items are copied (hidden from screen readers, inert) and the row slides one copy's width, forever.
  function marquee(root) {
    var track = root.querySelector('[data-gx-track]');
    var items = track ? kids(track) : [];
    if (items.length < 2 || still()) return false;
    if (root.hasAttribute('aria-label')) label(root, 'group');
    var speed = Math.max(5, parseFloat(root.getAttribute('data-gx-speed')) || 40), width = 0;
    function copySet() {
      items.forEach(function (item) {
        var c = item.cloneNode(true);
        c.setAttribute('data-gx-clone', '');
        c.setAttribute('aria-hidden', 'true');
        c.setAttribute('inert', '');
        c.removeAttribute('id');
        c.querySelectorAll('[id]').forEach(function (x) { x.removeAttribute('id'); });
        track.appendChild(c);
      });
    }
    function layout() {
      kids(track, '[data-gx-clone]').forEach(function (c) { track.removeChild(c); });
      copySet();
      var d = track.children[items.length].offsetLeft - items[0].offsetLeft;
      if (d <= 0) return;
      // Enough copies that the strip never shows a gap at any point of the loop.
      for (var sets = 2; sets < 1 + Math.ceil(root.clientWidth / d) && sets < 12; sets++) copySet();
      track.style.setProperty('--gx-mq-d', -d + 'px');
      track.style.setProperty('--gx-mq-t', (d / speed).toFixed(2) + 's');
    }
    root.classList.add('gx-mq-on');
    layout();
    var redo = function () { if (root.clientWidth !== width) { width = root.clientWidth; layout(); } };
    if ('ResizeObserver' in window) new ResizeObserver(redo).observe(root);
    // Logos that arrive late change the widths.
    items.forEach(function (item) { item.querySelectorAll('img').forEach(function (img) { if (!img.complete) img.addEventListener('load', layout); }); });
    var toggle = button('gx-play gx-mq-btn', 'Pause moving strip', 'pause');
    toggle.addEventListener('click', function () {
      var paused = root.classList.toggle('is-paused');
      toggle.setAttribute('aria-label', (paused ? 'Play' : 'Pause') + ' moving strip');
      toggle.innerHTML = icon(paused ? 'play' : 'pause');
    });
    root.appendChild(toggle);
  }

  // 4. Before/after: the pictures stack (CSS) and a real range input clips the "after" one.
  function compare(root) {
    var before = root.querySelector(':scope > [data-gx-before]'), after = root.querySelector(':scope > [data-gx-after]');
    if (!before || !after) return false;
    if (root.hasAttribute('aria-label')) label(root, 'group');
    var range = make('input', 'gx-cmp-range');
    range.type = 'range';
    range.min = '0';
    range.max = '100';
    range.step = '1';
    range.value = '50';
    range.setAttribute('aria-label', (root.getAttribute('aria-label') || 'Before and after') + ', comparison slider');
    var handle = make('span', 'gx-cmp-handle');
    handle.setAttribute('aria-hidden', 'true');
    handle.innerHTML = '<span class="gx-cmp-knob"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 6l-6 6 6 6M15 6l6 6-6 6"/></svg></span>';
    function set() {
      var v = Number(range.value);
      root.style.setProperty('--gx-pos', v + '%');
      range.setAttribute('aria-valuetext', v + '% before, ' + (100 - v) + '% after');
    }
    range.addEventListener('input', set);
    root.appendChild(handle);
    root.appendChild(range);
    set();
  }

  // 5. Lightbox: one shared <dialog> for every gallery on the page.
  var box = null, boxImg, boxCap, boxCount, boxPrev, boxNext, boxList = [], boxAt = 0, boxOpener = null;
  function largest(img) {
    if (img.getAttribute('data-gx-full')) return img.getAttribute('data-gx-full');
    var best = img.currentSrc || img.src, size = 0;
    (img.getAttribute('srcset') || '').split(',').forEach(function (part) {
      var bits = part.trim().split(/\s+/), w = parseFloat(bits[1]) || 1;
      if (bits[0] && w > size) { size = w; best = bits[0]; }
    });
    return best;
  }
  function boxShow(i) {
    var n = boxList.length;
    boxAt = (i + n) % n;
    var img = boxList[boxAt], fig = img.closest('figure'), cap = fig && fig.querySelector('figcaption');
    var text = cap ? cap.textContent.trim() : '';
    // The picture already on the page shows at once; the largest version replaces it once it has loaded.
    var big = largest(img), shown = img.currentSrc || img.src;
    boxImg.src = shown;
    if (big !== shown) {
      var pre = new Image();
      pre.onload = function () { if (boxList[boxAt] === img && box.open) boxImg.src = big; };
      pre.src = big;
    }
    // With no caption the alt text becomes the caption, so it isn't read twice.
    boxImg.alt = text ? img.alt || '' : '';
    boxCap.textContent = text || img.alt || '';
    boxCap.hidden = !boxCap.textContent;
    boxCount.textContent = n > 1 ? (boxAt + 1) + ' / ' + n : '';
    boxPrev.hidden = boxNext.hidden = n < 2;
  }
  function lightboxDialog() {
    if (box) return;
    box = make('dialog', 'gx-lb');
    box.setAttribute('aria-label', 'Picture viewer');
    var close = button('gx-lb-close', 'Close', 'close');
    boxPrev = button('gx-lb-prev', 'Previous picture', 'prev');
    boxNext = button('gx-lb-next', 'Next picture', 'next');
    boxCount = make('p', 'gx-lb-count');
    boxCount.setAttribute('aria-live', 'polite');
    var fig = make('figure', 'gx-lb-fig');
    boxImg = make('img');
    boxImg.decoding = 'async';
    boxCap = make('figcaption');
    fig.appendChild(boxImg);
    fig.appendChild(boxCap);
    [close, boxCount, fig, boxPrev, boxNext].forEach(function (x) { box.appendChild(x); });
    close.addEventListener('click', function () { box.close(); });
    boxPrev.addEventListener('click', function () { boxShow(boxAt - 1); });
    boxNext.addEventListener('click', function () { boxShow(boxAt + 1); });
    box.addEventListener('keydown', function (e) {
      if (boxList.length < 2 || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
      e.preventDefault();
      boxShow(boxAt + (e.key === 'ArrowRight' ? 1 : -1));
    });
    // A click on the dark area around the picture closes it (Esc closes it natively).
    box.addEventListener('click', function (e) { if (e.target === box) box.close(); });
    box.addEventListener('close', function () { if (boxOpener && boxOpener.isConnected) boxOpener.focus(); });
    document.body.appendChild(box);
  }
  function lightbox(root) {
    var imgs = [];
    root.querySelectorAll('figure').forEach(function (f) { var img = f.querySelector('img'); if (img) imgs.push(img); });
    if (!imgs.length) return false;
    if (root.hasAttribute('aria-label')) label(root, 'group');
    imgs.forEach(function (img, i) {
      img.tabIndex = 0;
      img.setAttribute('role', 'button');
      img.setAttribute('aria-haspopup', 'dialog');
      img.setAttribute('aria-label', 'Open larger picture' + (img.alt ? ': ' + img.alt : ''));
      function open(e) {
        e.preventDefault();
        lightboxDialog();
        boxList = imgs;
        boxOpener = img;
        boxShow(i);
        if (!box.open) box.showModal();
      }
      img.addEventListener('click', open);
      img.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') open(e); });
    });
  }

  // 6. Counter: counts up once it is half in view. The final text holds the width while the moving figure sits on
  // top (hidden from screen readers, which get the final text); the original markup comes back at the end.
  var counting = null;
  function counter(node) {
    var target = parseFloat(node.getAttribute('data-gx-count'));
    if (!isFinite(target) || still() || !hasIO) return false;
    var places = Math.max(0, Math.min(6, parseInt(node.getAttribute('data-gx-decimals'), 10) || 0));
    var pre = node.getAttribute('data-gx-prefix') || '', post = node.getAttribute('data-gx-suffix') || '';
    var html = node.innerHTML, text = node.textContent, grouped = /\d,\d/.test(text);
    function fmt(v) { return pre + (grouped ? v.toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places }) : v.toFixed(places)) + post; }
    var ghost = make('span', 'gx-cnt-ghost'), live = make('span', 'gx-cnt-live'), sr = make('span', 'gx-vh');
    ghost.textContent = sr.textContent = text;
    ghost.setAttribute('aria-hidden', 'true');
    live.setAttribute('aria-hidden', 'true');
    live.textContent = fmt(0);
    node.textContent = '';
    [ghost, live, sr].forEach(function (x) { node.appendChild(x); });
    node.classList.add('gx-cnt');
    var over = false;
    function done() { if (over) return; over = true; node.innerHTML = html; node.classList.remove('gx-cnt'); }
    node.gxRun = function () {
      var start = null;
      function frame(now) {
        if (over) return;
        if (start === null) start = now;
        var t = Math.min(1, (now - start) / 1400);
        live.textContent = fmt(target * (1 - Math.pow(1 - t, 3)));
        if (t < 1) window.requestAnimationFrame(frame); else done();
      }
      window.requestAnimationFrame(frame);
      // A tab in the background gets no frames: the real figure comes back in any case.
      window.setTimeout(done, 2000);
    };
    if (!counting) {
      counting = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { counting.unobserve(e.target); e.target.gxRun(); } });
      }, { threshold: 0.5 });
    }
    counting.observe(node);
  }

  // 7. Parallax: moves with the scroll by its distance from the middle of the screen. A picture in a clipping frame
  // is enlarged just enough (at most 1.3x) that its edges never show, and its movement is held inside that margin.
  function parallax(node) {
    var f = Math.max(-0.5, Math.min(0.5, parseFloat(node.getAttribute('data-gx-parallax')) || 0));
    if (!f || still() || !hasIO) return false;
    var frame = node.parentElement, clip = /hidden|clip/.test(getComputedStyle(frame).overflow), slack = Infinity;
    function size() {
      if (!clip) return;
      var fh = frame.clientHeight, h = node.offsetHeight || fh;
      var want = Math.abs(f) * (window.innerHeight + fh) / 2;
      var s = Math.min(1.3, Math.max(1, (fh + 2 * want) / h));
      slack = Math.max(0, (h * s - fh) / 2);
      node.style.scale = s > 1.001 ? s.toFixed(3) : '';
    }
    addMover(frame, function (vh) {
      var r = frame.getBoundingClientRect();
      var y = Math.max(-slack, Math.min(slack, -(r.top + r.height / 2 - vh / 2) * f));
      node.style.translate = '0 ' + y.toFixed(1) + 'px';
    }, size);
  }

  // 8. Scroll story: the step crossing the middle of the screen and its frame get .is-active. Without JavaScript
  // every frame shows in normal flow (README).
  function story(root) {
    var steps = Array.prototype.slice.call(root.querySelectorAll('[data-gx-step]'));
    var frames = Array.prototype.slice.call(root.querySelectorAll('[data-gx-story-frame]'));
    if (steps.length < 2 || !hasIO) return false;
    function pick(i) {
      var fi = Math.min(i, frames.length - 1);
      steps.forEach(function (s, k) { s.classList.toggle('is-active', k === i); });
      frames.forEach(function (fr, k) {
        fr.classList.toggle('is-active', k === fi);
        if (k === fi) fr.removeAttribute('aria-hidden'); else fr.setAttribute('aria-hidden', 'true');
      });
    }
    pick(0);
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) pick(steps.indexOf(e.target)); });
    }, { rootMargin: '-45% 0px -45% 0px' });
    steps.forEach(function (s) { io.observe(s); });
  }

  // 9. Exit animations. Blocks of a [data-gx-exit] section get .gx-out once they have left through the top band of
  // the screen, and lose it when they come back (CSS does the motion). The hero kind follows the scroll instead.
  var exitTags = /^(H[1-6]|P|FIGURE|UL|OL|DL|BLOCKQUOTE|IMG|PICTURE|VIDEO|FORM|TABLE)$/;
  var exitUnit = /(^|[\s-])(card|item|tile|stat|step|panel|quote|note|actions|cta|btn|button|figure|media|visual)(s|[\s-]|$)/i;
  var exitIO = null;
  function exitBlocks(node, out) {
    kids(node).forEach(function (el) {
      if (out.length >= 60 || /^(STYLE|SCRIPT)$/.test(el.tagName) || el.matches('.gx-ctl')) return;
      var pos = getComputedStyle(el).position;
      if (pos === 'absolute' || pos === 'fixed' || pos === 'sticky') return;
      if (el.hasAttribute('data-gx') || exitTags.test(el.tagName) || exitUnit.test(typeof el.className === 'string' ? el.className : '')) out.push(el);
      else exitBlocks(el, out);
    });
    return out;
  }
  function heroExit(section) {
    // The content fades, shrinks to 0.96 and blurs a little; background layers (placed absolutely, no text) stay.
    // 2026-12-16 (owner, Above Haircutz Contact): fading the whole content box by the hero's own position still dimmed
    // cards and lines at the bottom of a tall hero while they were being read. Each block now fades by its own
    // position: it stays fully visible until its bottom edge enters the top 30% of the screen and is gone when that
    // edge reaches the top. Nothing in the reading area below that band is ever faded.
    // 2026-12-16 (owner, Sojnocki home on phones): designs also key wrapper styles on the section's --gx-exit (for
    // example .gx-home-s1-content{opacity:calc(1 - var(--gx-exit))}). That value used to be the MOST advanced block,
    // so once the eyebrow at the top began to leave, the whole wrapper faded and the buttons went invisible mid-screen.
    // The section value is now the LEAST advanced visible block: it only rises once every block, the lowest included,
    // is inside the top band, so nothing keyed on it can dim a block that is still being read.
    var blocks = [];
    kids(section).forEach(function (c) {
      if (/^(STYLE|SCRIPT)$/.test(c.tagName) || c.matches('[data-gx="slideshow"],.gx-ctl')) return;
      var pos = getComputedStyle(c).position;
      if ((pos !== 'absolute' && pos !== 'fixed') || c.querySelector('h1,h2,h3,p')) exitBlocks(c, blocks);
    });
    if (!blocks.length) return;
    blocks.forEach(function (b) { b.classList.add('gx-exit-c'); b.gxP = -1; });
    var last = -1;
    addMover(section, function () {
      var vh = window.innerHeight || 1, band = vh * 0.3, any = 1, seen = 0;
      blocks.forEach(function (b) {
        var r = b.getBoundingClientRect(), bottom = r.bottom;
        var p = Math.round(Math.max(0, Math.min(1, (band - bottom) / band)) * 100) / 100;
        if (r.height > 0) { seen = 1; if (p < any) any = p; }
        if (p === b.gxP) return;
        b.gxP = p;
        b.style.setProperty('--gx-exit', p);
        b.classList.toggle('gx-exiting', p > 0);
      });
      if (!seen) any = 0;
      if (any === last) return;
      last = any;
      section.style.setProperty('--gx-exit', any);
      section.classList.toggle('gx-exiting', any > 0);
    });
  }
  function exit(section) {
    if (still() || !hasIO) return false;
    if (section.getAttribute('data-gx-exit') === 'hero') return heroExit(section);
    if (!exitIO) {
      exitIO = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
          var b = e.target, out = !e.isIntersecting && e.boundingClientRect.top < (e.rootBounds ? e.rootBounds.top : 0);
          if (out === !!b.gxOut) return;
          b.gxOut = out;
          // The transition class lives only while a block leaves or returns, so the design's own transitions stay.
          window.clearTimeout(b.gxOutT);
          b.classList.add('gx-ex-t');
          b.classList.toggle('gx-out', out);
          if (!out) b.gxOutT = window.setTimeout(function () { b.classList.remove('gx-ex-t'); }, 700);
        });
      }, { rootMargin: '-15% 0px 0px 0px' });
    }
    exitBlocks(section, []).forEach(function (b) { exitIO.observe(b); });
  }

  var parts = [
    ['[data-gx="carousel"]', carousel], ['[data-gx="slideshow"]', slideshow], ['[data-gx="marquee"]', marquee],
    ['[data-gx="compare"]', compare], ['[data-gx="lightbox"]', lightbox], ['[data-gx="story"]', story],
    ['[data-gx-count]', counter], ['[data-gx-parallax]', parallax], ['[data-gx-exit]', exit]
  ];
  function init() {
    if (!document.body) return;
    parts.forEach(function (part, k) {
      document.querySelectorAll('.gx-page ' + part[0]).forEach(function (node) {
        var flag = 'gxOn' + k;
        if (node[flag]) return;
        node[flag] = true;
        try {
          // data-gx-ready switches the CSS from the no-script layout to the working one.
          if (part[1](node) !== false && node.hasAttribute('data-gx')) node.setAttribute('data-gx-ready', '');
        } catch (err) {
          if (window.console) window.console.warn('gx component', part[0], err);
        }
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  // Profile pages swap their content in place.
  document.addEventListener('gdc:pjax-load', init);
  window.addEventListener('gdc:pjax-load', init);
})();

/* Media fit (2026-12-17): pictures keep their own shape. A picture drawn at a different shape from its file (stretched)
   is cropped to its box instead; a video card whose thumbnail is a different shape from its frame (a 16:9 video in a
   tall Shorts card, a Short in a wide card) takes the thumbnail's shape, so there is no empty block and no title text
   cut off. Leave a picture or frame alone with data-gx-fit="keep" (on it or an ancestor). Records what it changed in
   window.__gxFit. No motion is involved. */
(function () {
  var VIDEO = '[data-yt],[data-video],[data-vimeo],[data-tiktok],[data-youtube],a[href*="youtube.com/"],a[href*="youtu.be/"],a[href*="vimeo.com/"],a[href*="tiktok.com/"]';
  var log = window.__gxFit = window.__gxFit || [];
  function name(el) { return el.tagName.toLowerCase() + (typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : ''); }
  // The box the picture sits in: the nearest ancestor (up to 3 up) that holds nothing else in flow (overlays such as a
  // play mark or a label are absolutely placed), and is bigger than the picture or crops it.
  function frameOf(img) {
    var node = img, best = null;
    for (var d = 0; d < 3; d++) {
      var p = node.parentElement; if (!p || p === document.body || p.classList.contains('gx-page')) break;
      var other = false;
      for (var i = 0; i < p.childNodes.length && !other; i++) {
        var c = p.childNodes[i]; if (c === node) continue;
        if (c.nodeType === 3) { if (c.textContent.trim()) other = true; continue; }
        if (c.nodeType !== 1 || /^(SOURCE|SCRIPT|STYLE|NOSCRIPT|TEMPLATE)$/.test(c.tagName)) continue;
        var cs = getComputedStyle(c); if (cs.display === 'none' || /absolute|fixed/.test(cs.position)) continue;
        var r = c.getBoundingClientRect(); if (r.width >= 2 && r.height >= 2) other = true;
      }
      if (other) break;
      var pcs = getComputedStyle(p); if (/absolute|fixed/.test(pcs.position)) break; // a slide on a stage: its shape is the stage's
      if (pcs.display !== 'inline') best = p;
      node = p;
    }
    return best;
  }
  // YouTube's hqdefault/sddefault/mqdefault/0.jpg thumbnails are 4:3 files with black bars around a 16:9 picture.
  function natural(img) {
    var rn = img.naturalWidth / img.naturalHeight, u = img.currentSrc || img.src || '';
    if (/(ytimg\.com|img\.youtube\.com)\/vi(_webp)?\//.test(u) && /\/(hq|sd|mq)?default\.|\/[0-3]\.jpg/.test(u) && Math.abs(rn / (4 / 3) - 1) < 0.04) return 16 / 9;
    return rn;
  }
  function check(img, acts) {
    if (!img.naturalWidth || !img.naturalHeight || img.closest('[data-gx-fit="keep"]') || img.__gxFitDone) return;
    // Slideshows, reels and marquees share one stage shape on purpose; an absolutely placed picture fills a designed box.
    if (img.closest('[data-gx="slideshow"],[data-gx="marquee"],[data-gx="story"],[data-gx="compare"]') || /absolute|fixed/.test(getComputedStyle(img).position)) return;
    if (/\.svg(\?|$)/i.test(img.currentSrc || img.src || '')) return;
    var r = img.getBoundingClientRect(); if (r.width < 60 || r.height < 60) return;
    var cs = getComputedStyle(img), rn = natural(img), rb = r.width / r.height;
    var tol = Math.max(0.03, 2 / r.width + 2 / r.height);
    var video = img.closest(VIDEO);
    if (video) {
      var fr = frameOf(img); if (!fr || fr.closest('[data-gx-fit="keep"]')) return;
      var f = fr.getBoundingClientRect(); if (f.width < 60 || f.height < 60) return;
      var rf = f.width / f.height;
      // The same limits as gend.me's styling check: an empty block of 20% or more of the frame, or a crop that keeps
      // under 55% of a side (65% when a portrait thumbnail sits in a landscape frame or the other way round).
      var iw = Math.max(0, Math.min(r.right, f.right) - Math.max(r.left, f.left)), ih = Math.max(0, Math.min(r.bottom, f.bottom) - Math.max(r.top, f.top));
      var empty = 1 - (iw * ih) / (f.width * f.height);
      var keep = Math.min(cs.objectFit === 'cover' ? Math.min(rb / rn, rn / rb) : 1, iw / r.width, ih / r.height);
      var shape = function (x) { return x > 1.15 ? 'l' : x < 0.87 ? 'p' : 's'; };
      var flip = shape(rn) !== shape(rf) && shape(rn) !== 's' && shape(rf) !== 's';
      if (empty >= 0.2 || keep < 0.55 || (flip && keep < 0.65)) { acts.push([fr, 'frame', img]); return; }
      if (cs.objectFit === 'fill' && Math.abs(rb / rn - 1) > tol) acts.push([img, 'cover']);
      return;
    }
    if (cs.objectFit === 'fill' && Math.abs(rb / rn - 1) > tol) acts.push([img, 'cover']);
  }
  function apply(acts) {
    acts.forEach(function (a) {
      var el = a[0];
      if (a[1] === 'cover') {
        el.style.objectFit = 'cover'; el.__gxFitDone = true;
        log.push({ fix: 'cover', el: name(el), file: (el.currentSrc || el.src || '').split('/').pop() });
      } else {
        var img = a[2], rn = natural(img), ratio = rn === 16 / 9 ? '16 / 9' : img.naturalWidth + ' / ' + img.naturalHeight;
        el.style.aspectRatio = ratio; el.style.height = 'auto'; el.style.minHeight = '0'; el.style.maxHeight = 'none';
        // A tall thumbnail in a wide column would make a card taller than the screen: keep it within 85% of the screen.
        if (el.getBoundingClientRect().width / rn > window.innerHeight * 0.85) { el.style.maxWidth = 'calc(85vh * ' + rn.toFixed(4) + ')'; el.style.marginLeft = 'auto'; el.style.marginRight = 'auto'; }
        img.style.width = '100%'; img.style.height = '100%'; img.style.objectFit = 'cover'; img.style.maxHeight = 'none';
        img.__gxFitDone = true; el.setAttribute('data-gx-fitted', ratio.replace(/\s/g, ''));
        log.push({ t: Math.round(performance.now()), fix: 'frame', el: name(el), ratio: ratio, file: (img.currentSrc || img.src || '').split('/').pop() });
      }
    });
  }
  var pending = false;
  function run() {
    pending = false;
    var acts = [];
    document.querySelectorAll('.gx-page img').forEach(function (img) { if (img.naturalWidth) check(img, acts); });
    if (acts.length) apply(acts);
  }
  function soon() { if (!pending) { pending = true; window.requestAnimationFrame(run); } }
  function start() {
    if (!document.querySelector('.gx-page')) return;
    soon();
    // Lazy pictures: check each as it loads.
    document.addEventListener('load', function (e) { var t = e.target; if (t && t.tagName === 'IMG' && t.closest('.gx-page')) soon(); }, true);
    var tm; window.addEventListener('resize', function () { clearTimeout(tm); tm = setTimeout(soon, 200); });
    // A video card in a sideways row (a carousel or scroller) is laid out and loaded only when it comes into view.
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.target.__gxFitDone) io.unobserve(e.target); else if (e.isIntersecting) { soon(); setTimeout(soon, 350); } }); }, { rootMargin: '200px' });
      // Sections drawn only near the screen (content-visibility:auto) have no layout until then.
      document.addEventListener('contentvisibilityautostatechange', soon, true);
      document.querySelectorAll('.gx-page img').forEach(function (img) { if (img.closest(VIDEO)) io.observe(img); });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  window.addEventListener('load', soon);
  document.addEventListener('gdc:pjax-load', soon);
})();
