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
  var skip = '.gsb-live,[data-gsb-in],[data-gsb-scroll],[data-gsb-pin],[class*="marquee"],[aria-hidden="true"]';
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
