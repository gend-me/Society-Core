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
